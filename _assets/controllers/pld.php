<?php

/**
 * Cumplimiento LFPIORPI: clientes débito con anticipos >= 645 UMA por operación,
 * expediente por RFC con documentos en la NAS, vigencia por documento e historial.
 *
 * Spec: docs/superpowers/specs/2026-12-03-pld-cumplimiento-lfpiorpi-design.md
 * Rutas: routes/pld.php. Permiso: docs/sql/pld_cumplimiento_permisos.sql
 *
 * Cada método público valida el permiso por su cuenta (mientras exista el fallback
 * de rutas antiguas, /pld/<método> también llegaría aquí sin pasar por routes/pld.php).
 */
class Pld
{
    public const PERMISO = 118;   // Cumplimiento LFPIORPI - Ver

    private const RFC_RE = '/^[A-Z&Ñ0-9]{12,13}$/u';

    private $twig;
    private $route;
    private PldExpedientesModel $model;

    public function __construct($twig)
    {
        $this->twig = $twig;
        $this->route = 'views/pld/';
        $this->model = new PldExpedientesModel();
    }

    // ---------------------------------------------------------------- Páginas

    public function index(): void
    {
        $this->exigirPermiso(false);
        $hoy = new DateTimeImmutable('today');
        $umbrales = PldCumplimiento::tablaUmbrales($this->model->umas());
        $vigente = array_values(array_filter($umbrales, fn($u) => $u['desde'] <= $hoy->format('Y-m-d')));
        echo $this->twig->render($this->route . 'index.html', [
            'umbrales' => $umbrales,
            'uma_vigente' => end($vigente) ?: null,
            'mes_default' => (new DateTimeImmutable('first day of last month'))->format('Y-m'),
            'anio_actual' => (int)date('Y'),
            'catalogos' => ['instrumentos' => PldCumplimiento::INSTRUMENTOS, 'monedas' => PldCumplimiento::MONEDAS],
            'tableros_csrf' => (string)($_SESSION['tableros_csrf'] ?? ''),
        ]);
    }

    /** JSON del mes: umbral, UMA, fecha límite del aviso, filas por RFC con su estado y resumen. */
    public function mes(string $mes): void
    {
        $this->exigirPermiso();
        try {
            PldCumplimiento::rangoMes($mes);
            $uma = $this->model->umaDelMes($mes);
            $umbral = PldCumplimiento::umbralPesos($uma);
            $grupos = PldCumplimiento::agruparOperaciones($this->model->operacionesMes($mes), $umbral);
            $catalogo = $this->model->catalogoDocumentos();
            $hoy = new DateTimeImmutable('today');

            $tipos = array_column($this->model->expedientes(), 'tipo_persona', 'rfc');
            $resumen = ['clientes' => count($grupos), 'sin_expediente' => 0, 'incompleto' => 0, 'por_actualizar' => 0,
                        'completo' => 0, 'gestionado_fuera' => 0, 'rfc_generico' => 0, 'rfc_invalido' => 0];
            foreach ($grupos as &$g) {
                // RFC vacío o mal formado: no hay expediente posible hasta corregirlo en el catálogo de clientes
                $est = $g['rfc_valido'] ? $this->estadoDeRfc($g['rfc'], $catalogo, $hoy)
                                        : ['estado' => 'rfc_invalido', 'faltan' => [], 'por_actualizar' => [], 'datos_faltantes' => [], 'id_vencida' => false];
                $g['estado'] = $g['rfc_generico'] ? 'rfc_generico' : $est['estado'];
                $regfis = current(array_filter(array_map(fn($o) => trim((string)($o['regfis'] ?? '')), $g['operaciones']))) ?: null;
                $g['persona'] = PldCumplimiento::tipoPersona($g['rfc'], $regfis, $tipos[$g['rfc']] ?? null);
                $g['tipo_persona'] = $g['persona']['tipo'];
                $g['faltan'] = $est['faltan'];
                $g['por_actualizar'] = $est['por_actualizar'];
                $g['datos_faltantes'] = $est['datos_faltantes'];
                $g['id_vencida'] = $est['id_vencida'];
                $resumen[$g['estado']]++;
            }
            unset($g);

            $mesCerrado = $mes < $hoy->format('Y-m');
            $this->json([
                'status' => 'success',
                'mes' => $mes,
                'mes_cerrado' => $mesCerrado,
                'uma' => $uma,
                'umbral' => $umbral,
                'limite_aviso' => PldCumplimiento::limiteAviso($mes),
                'informe_en_cero' => $mesCerrado && $grupos === [],
                'nombres' => $this->nombresDocumentos($catalogo),
                'filas' => $grupos,
                'resumen' => $resumen,
            ]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** JSON de todos los expedientes con su estado (vigilancia de vencimientos, independiente del mes). */
    public function todos(): void
    {
        $this->exigirPermiso();
        try {
            $catalogo = $this->model->catalogoDocumentos();
            $hoy = new DateTimeImmutable('today');
            $filas = [];
            foreach ($this->model->expedientes() as $e) {
                $est = PldCumplimiento::estadoExpediente($e, $catalogo, $this->model->documentosVigentes((int)$e['id']), $hoy);
                $filas[] = [
                    'rfc' => $e['rfc'], 'razon_social' => $e['razon_social'], 'tipo_persona' => $e['tipo_persona'],
                ] + $est;
            }
            $this->json(['status' => 'success', 'nombres' => $this->nombresDocumentos($catalogo), 'filas' => $filas]);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** JSON del año: matriz cliente × mes (Avisos y Eventos) y renglones de Control de avisos. */
    public function anual(int $anio): void
    {
        $this->exigirPermiso();
        try {
            if ($anio < 2022 || $anio > (int)date('Y')) {
                throw new InvalidArgumentException('Año fuera de rango');
            }
            $umbrales = [];
            for ($m = 1; $m <= 12; $m++) {
                $umbrales[$m] = PldCumplimiento::umbralPesos($this->model->umaDelMes(sprintf('%d-%02d', $anio, $m)));
            }
            $filas = PldCumplimiento::resumenAnual($this->model->operacionesRango("$anio-01-01", "$anio-12-31"), $umbrales);

            $captura = $this->model->hayControlAvisos();
            $guardado = $captura ? $this->model->controlAvisos($anio) : [];
            $pagos = $captura ? $this->model->liquidaciones() : [];
            $catalogo = $this->model->catalogoDocumentos();
            $hoy = new DateTimeImmutable('today');
            $expedientes = [];
            $control = [];
            $tipos = array_column($this->model->expedientes(), 'tipo_persona', 'rfc');
            foreach ($filas as &$f) {
                $f['persona'] = PldCumplimiento::tipoPersona($f['rfc'], $f['regfis'], $tipos[$f['rfc']] ?? null);
                foreach ($f['avisos'] as $a) {
                    $mes = sprintf('%d-%02d', $anio, $a['mes']);
                    $expedientes[$f['clave']] ??= $f['rfc_valido'] ? $this->estadoDeRfc($f['rfc'], $catalogo, $hoy)['estado'] : 'rfc_invalido';
                    $c = $guardado[$f['codemp'] . '|' . $f['clave'] . '|' . $mes] ?? null;
                    foreach ($a['facturas'] as &$fac) {
                        $fac['pagos'] = $pagos[$fac['codgas'] . '|' . $fac['tip'] . '|' . $fac['nro']] ?? [];
                    }
                    unset($fac);
                    $control[] = [
                        'codemp' => $f['codemp'], 'entidad' => $f['entidad'], 'clave' => $f['clave'], 'rfc' => $f['rfc'],
                        'cliente' => $f['cliente'], 'mes' => $mes, 'limite' => PldCumplimiento::limiteAviso($mes),
                        'deposito' => $f['dep'][$a['mes'] - 1], 'deposito_sub' => $f['dep_sub'][$a['mes'] - 1], 'n_ops' => $a['n_ops'], 'subtotal' => $a['subtotal'],
                        'iva' => round($a['total'] - $a['subtotal'], 2), 'total' => $a['total'], 'facturas' => $a['facturas'],
                        'expediente' => $expedientes[$f['clave']], 'estatus' => PldCumplimiento::estatusAviso($c),
                        'fecha_envio' => $c['fecha_envio'] ?? '', 'folio_acuse' => $c['folio_acuse'] ?? '',
                        'folio_portal' => $c['folio_portal'] ?? '', 'observaciones' => $c['observaciones'] ?? '',
                        'num_tarjetas' => $c['num_tarjetas'] ?? '', 'referencia' => $c['referencia'] ?? '',
                    ];
                }
                $f['meses_aviso'] = array_column($f['avisos'], 'n_ops', 'mes') ?: new stdClass();
                unset($f['avisos']);
            }
            unset($f);
            usort($control, fn($a, $b) => [$a['mes'], $a['entidad'], $a['cliente']] <=> [$b['mes'], $b['entidad'], $b['cliente']]);

            $this->json(['status' => 'success', 'anio' => $anio, 'captura' => $captura, 'filas' => $filas, 'control' => $control]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /**
     * JSON de la pestaña Expedientes: clientes cuya suma de algún mes llega al umbral en el año,
     * más los que ya tienen expediente, con el avance documento por documento.
     */
    public function matriz_expedientes(int $anio): void
    {
        $this->exigirPermiso();
        try {
            if ($anio < 2022 || $anio > (int)date('Y')) {
                throw new InvalidArgumentException('Año fuera de rango');
            }
            $umbrales = [];
            for ($m = 1; $m <= 12; $m++) {
                $umbrales[$m] = PldCumplimiento::umbralPesos($this->model->umaDelMes(sprintf('%d-%02d', $anio, $m)));
            }
            $ops = $this->model->operacionesRango("$anio-01-01", "$anio-12-31");
            $clientes = [];
            $sinRfc = [];
            foreach (PldCumplimiento::resumenAnual($ops, $umbrales) as $f) {
                if (!$f['avisos']) {
                    continue;
                }
                $meses = array_column($f['avisos'], 'mes');
                if (!$f['rfc_valido'] || PldCumplimiento::rfcGenerico($f['rfc'])) {
                    $sinRfc[] = ['cliente' => $f['cliente'], 'meses' => $meses];
                    continue;
                }
                $cl = $clientes[$f['rfc']] ?? ['cliente' => $f['cliente'], 'entidades' => [], 'meses' => [], 'supero' => true, 'regfis' => ''];
                $cl['regfis'] = $cl['regfis'] ?: $f['regfis'];
                $cl['entidades'][] = $f['entidad'];
                $cl['meses'] = array_values(array_unique(array_merge($cl['meses'], $meses)));
                $clientes[$f['rfc']] = $cl;
            }
            $expedientes = array_column($this->model->expedientes(), null, 'rfc');
            foreach ($expedientes as $rfc => $e) {
                $clientes[$rfc] ??= ['cliente' => $e['razon_social'], 'entidades' => [], 'meses' => [], 'supero' => false,
                    'regfis' => current(array_filter(array_map(fn($c) => trim((string)($c['regfis'] ?? '')), $this->model->cuentasPorRfc((string)$rfc)))) ?: ''];
            }

            $catalogo = $this->model->catalogoDocumentos();
            $columnas = ['fisica' => [], 'moral' => [], 'derecho_publico' => []];
            foreach ($catalogo as $d) {
                if (isset($columnas[$d['aplica_a']])) {
                    $columnas[$d['aplica_a']][] = ['codigo' => $d['codigo'], 'nombre' => $d['nombre'], 'obligatorio' => (int)$d['obligatorio']];
                }
            }
            $hoy = new DateTimeImmutable('today');
            $filas = ['fisica' => [], 'moral' => [], 'derecho_publico' => []];
            $otros = 0;
            foreach ($clientes as $rfc => $c) {
                $rfc = (string)$rfc;
                $e = $expedientes[$rfc] ?? null;
                $persona = PldCumplimiento::tipoPersona($rfc, $c['regfis'], $e['tipo_persona'] ?? null);
                // Con expediente, la tabla sigue su tipo: los documentos pedidos dependen de él
                $tipo = $e['tipo_persona'] ?? $persona['tipo'];
                if (!isset($columnas[$tipo])) {
                    $otros++;
                    continue;
                }
                $vigentes = $e ? $this->model->documentosVigentes((int)$e['id']) : [];
                $est = PldCumplimiento::estadoExpediente($e, $catalogo, $vigentes, $hoy);
                $docs = [];
                $aplican = 0;
                $tiene = 0;
                foreach ($columnas[$tipo] as $col) {
                    $si = isset($vigentes[$col['codigo']]);
                    // Un opcional sin subir (CSF) no cuenta como faltante
                    $na = isset($est['no_aplica'][$col['codigo']]) || (!$col['obligatorio'] && !$si);
                    $docs[$col['codigo']] = $na ? 'na' : ($si ? 'si' : 'no');
                    $aplican += $na ? 0 : 1;
                    $tiene += (!$na && $si) ? 1 : 0;
                }
                $filas[$tipo][] = [
                    'rfc' => $rfc, 'cliente' => $c['cliente'], 'entidades' => array_values(array_unique($c['entidades'])),
                    'docs' => $docs, 'avance' => $aplican ? (int)round($tiene * 100 / $aplican) : 0,
                    'estado' => $est['estado'], 'supero' => $c['supero'], 'meses' => $c['meses'], 'persona' => $persona,
                    // Solo los documentos que se piden: un sobrante de otro tipo de persona no debe marcarlo vencido
                ] + PldCumplimiento::vigenciaExpediente(array_intersect_key($vigentes, array_filter($docs, fn($d) => $d === 'si')), $hoy);
            }
            foreach ($filas as &$lista) {
                usort($lista, fn($a, $b) => strcmp((string)$a['cliente'], (string)$b['cliente']));
            }
            unset($lista);
            $this->json(['status' => 'success', 'columnas' => $columnas, 'filas' => $filas, 'otros' => $otros, 'sin_rfc' => $sinRfc]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** JSON con cada anticipo del mes (Detalle CFDI). */
    public function detalle(string $mes): void
    {
        $this->exigirPermiso();
        try {
            $r = PldCumplimiento::rangoMes($mes);
            $umbral = PldCumplimiento::umbralPesos($this->model->umaDelMes($mes));
            $ops = array_values(array_filter(
                $this->model->operacionesRango($r['desde'], $r['hasta']),
                fn($o) => !in_array($o['codcli'], PldCumplimiento::CODCLI_PRUEBA, true)
            ));
            usort($ops, fn($a, $b) => [$a['fecha'], $a['entidad'], $a['nro']] <=> [$b['fecha'], $b['entidad'], $b['nro']]);
            $captura = $this->model->hayControlAvisos();
            $pagos = $captura ? $this->model->liquidaciones() : [];
            $conAviso = PldCumplimiento::sobreUmbralMensual($ops, $umbral);
            foreach ($ops as &$o) {
                $o['aviso'] = isset($conAviso[PldCumplimiento::claveAviso($o)]);
                $o['pagos'] = $pagos[$o['codgas'] . '|' . $o['tip'] . '|' . $o['nro']] ?? [];
            }
            unset($o);
            $this->json(['status' => 'success', 'umbral' => $umbral, 'captura' => $captura, 'filas' => $ops]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** Guarda fecha de envío, acuse, folio y observaciones de un aviso (razón social + cliente + mes). */
    public function control_guardar(): void
    {
        $this->exigirPermiso();
        $this->exigirPost();
        try {
            foreach (['codemp', 'clave', 'mes', 'fecha_envio', 'folio_acuse', 'folio_portal', 'observaciones', 'num_tarjetas', 'referencia'] as $c) {
                if (!is_string($_POST[$c] ?? '')) {
                    throw new InvalidArgumentException('Datos inválidos');
                }
            }
            $codemp = (int)($_POST['codemp'] ?? 0);
            $clave = PldCumplimiento::normalizarRfc($_POST['clave'] ?? '');
            $mes = $_POST['mes'] ?? '';
            PldCumplimiento::rangoMes($mes);
            if ($codemp <= 0 || !preg_match('/^([A-Z&Ñ0-9]{12,13}|SINRFC-\d+)$/u', $clave)) {
                throw new InvalidArgumentException('Aviso no identificado');
            }
            $tarjetas = trim($_POST['num_tarjetas'] ?? '');
            if ($tarjetas !== '' && (!ctype_digit($tarjetas) || strlen($tarjetas) > 7)) {
                throw new InvalidArgumentException('El número de tarjetas debe ser un entero');
            }
            if (!$this->model->hayControlAvisos()) {
                throw new RuntimeException('Falta crear la tabla de control de avisos (docs/sql/pld_avisos_control.sql)');
            }
            $this->model->guardarControlAviso($codemp, $clave, $mes, $_POST, $this->userId());
            $this->json(['status' => 'success', 'estatus' => PldCumplimiento::estatusAviso($_POST)]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** Guarda los datos de liquidación (pagos) de un anticipo. */
    public function liquidacion_guardar(): void
    {
        $this->exigirPermiso();
        $this->exigirPost();
        try {
            foreach (['codgas', 'tip', 'nro', 'pagos'] as $c) {
                if (!is_string($_POST[$c] ?? null)) {
                    throw new InvalidArgumentException('Datos inválidos');
                }
            }
            $codgas = filter_var($_POST['codgas'], FILTER_VALIDATE_INT);
            $nro = filter_var($_POST['nro'], FILTER_VALIDATE_INT);
            $tip = trim($_POST['tip']);
            $pagos = json_decode($_POST['pagos'], true);
            if ($codgas === false || $codgas < 0 || $nro === false || $nro <= 0 || !preg_match('/^[A-Za-z0-9]{1,5}$/', $tip) || !is_array($pagos)) {
                throw new InvalidArgumentException('Operación no identificada');
            }
            $pagos = PldCumplimiento::validarLiquidacion($pagos, new DateTimeImmutable('today'));
            if (!$this->model->hayControlAvisos()) {
                throw new RuntimeException('Falta crear las tablas de avisos (docs/sql/pld_avisos_control.sql)');
            }
            $this->model->guardarLiquidacion($codgas, $tip, $nro, $pagos, $this->userId());
            $this->json(['status' => 'success', 'pagos' => $pagos]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** HTML del expediente (vista parcial): modal, o panel lateral con ?vista=panel. */
    public function expediente(): void
    {
        $this->exigirPermiso(false);
        $rfc = PldCumplimiento::normalizarRfc(is_string($_GET['rfc'] ?? null) ? $_GET['rfc'] : '');
        if (!preg_match(self::RFC_RE, $rfc)) {
            http_response_code(422);
            echo 'RFC inválido';
            exit;
        }
        $exp = $this->model->expedientePorRfc($rfc);
        $catalogo = $this->model->catalogoDocumentos();
        $vigentes = $exp ? $this->model->documentosVigentes((int)$exp['id']) : [];
        $estado = PldCumplimiento::estadoExpediente($exp, $catalogo, $vigentes, new DateTimeImmutable('today'));
        $cuentas = $this->model->cuentasPorRfc($rfc);
        $tipo = $exp['tipo_persona'] ?? PldCumplimiento::tipoPersonaPorRfc($rfc);

        echo $this->twig->render($this->route . 'modals/expediente.html', [
            'rfc' => $rfc,
            'expediente' => $exp,
            'razon_social' => $exp['razon_social'] ?? ($cuentas[0]['cliente'] ?? ''),
            'cuentas' => $cuentas,
            'tipo_persona' => $tipo,
            'rfc_generico' => PldCumplimiento::rfcGenerico($rfc),
            'documentos' => array_values(array_filter($catalogo, fn($d) => $d['aplica_a'] === $tipo)),
            'vigentes' => $vigentes,
            'estado' => $estado,
            'hoy' => date('Y-m-d'),
            'panel' => ($_GET['vista'] ?? '') === 'panel',
        ]);
    }

    // ------------------------------------------------------------ Expediente

    /** Crea el expediente si no existe, o actualiza sus datos. */
    public function expediente_guardar(): void
    {
        $this->exigirPermiso();
        $this->exigirPost();
        try {
            $rfc = PldCumplimiento::normalizarRfc((string)($_POST['rfc'] ?? ''));
            if (!preg_match(self::RFC_RE, $rfc)) {
                throw new InvalidArgumentException('RFC inválido');
            }
            $d = $this->camposExpediente($_POST);
            if (trim((string)($d['razon_social'] ?? '')) === '') {
                throw new InvalidArgumentException('La razón social es obligatoria');
            }
            $exp = $this->model->expedientePorRfc($rfc);
            if ($exp) {
                $this->model->actualizarExpediente((int)$exp['id'], $d, $this->userId());
                $id = (int)$exp['id'];
            } else {
                $id = $this->model->crearExpediente($d + ['rfc' => $rfc], $this->userId());
            }
            $this->json(['status' => 'success', 'expediente_id' => $id]);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    // ------------------------------------------------------------ Documentos

    /** Sube un documento (o su reemplazo). multipart: expediente_id, tipo_codigo, archivo, fecha_emision, fecha_vencimiento, motivo. */
    public function documento_subir(): void
    {
        $this->exigirPermiso();
        $this->exigirPost();
        try {
            $exp = $this->model->expedientePorId((int)($_POST['expediente_id'] ?? 0));
            if (!$exp) {
                throw new InvalidArgumentException('Expediente no encontrado');
            }
            $tipoCodigo = (string)($_POST['tipo_codigo'] ?? '');
            $permitidos = array_column(array_filter($this->model->catalogoDocumentos(), fn($d) => $d['aplica_a'] === $exp['tipo_persona']), 'codigo');
            if (!in_array($tipoCodigo, $permitidos, true)) {
                throw new InvalidArgumentException('Ese documento no corresponde al tipo de persona del expediente');
            }
            $f = $_FILES['archivo'] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                throw new InvalidArgumentException($this->errorSubida((int)($f['error'] ?? UPLOAD_ERR_NO_FILE)));
            }
            if (trim((string)($_POST['fecha_vencimiento'] ?? '')) === '') {
                throw new InvalidArgumentException('Indica hasta cuándo está vigente el documento');
            }
            $motivo = trim((string)($_POST['motivo'] ?? ''));
            if ($motivo === '' && isset($this->model->documentosVigentes((int)$exp['id'])[$tipoCodigo])) {
                throw new InvalidArgumentException('Indica el motivo del reemplazo');
            }

            $archivo = PldArchivos::guardar((string)$f['tmp_name'], (string)$exp['rfc'], $tipoCodigo, basename((string)$f['name']), true);
            $docId = $this->model->agregarDocumento((int)$exp['id'], $tipoCodigo, $archivo, [
                'fecha_emision' => $_POST['fecha_emision'] ?? null,
                'fecha_vencimiento' => $_POST['fecha_vencimiento'] ?? null,
            ], $this->userId(), $motivo !== '' ? $motivo : null);
            $this->json(['status' => 'success', 'documento_id' => $docId]);
        } catch (InvalidArgumentException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (PldNasException $e) {
            // NAS caída o sin permiso: sin respaldo local, el usuario reintenta más tarde
            error_log('PLD subir documento: ' . $e->getMessage());
            $this->json(['status' => 'error', 'message' => 'No se pudo guardar el documento en el servidor de archivos (NAS). Intenta de nuevo más tarde; no se guardó nada.'], 503);
        } catch (RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** Descarga (o visualiza con ?ver=1) una versión de un documento. Verifica la integridad con sha256. */
    public function documento_descargar(int $id): void
    {
        $this->exigirPermiso(false);
        $doc = $this->model->documentoPorId($id);
        $ruta = $doc ? PldArchivos::resolver((string)$doc['ruta_nas']) : null;
        if (!$doc || $ruta === null) {
            http_response_code(404);
            echo 'Documento no encontrado';
            exit;
        }
        if (!hash_equals((string)$doc['sha256'], (string)hash_file('sha256', $ruta))) {
            error_log("PLD: sha256 no coincide en documento $id ({$doc['ruta_nas']})");
            http_response_code(500);
            echo 'El archivo no pasó la verificación de integridad';
            exit;
        }
        $ver = ($_GET['ver'] ?? '') === '1';
        $this->model->registrarAcceso($this->userId(), $id, $ver ? 've_documento' : 'descarga_documento');

        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: ' . $doc['mime_type']);
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: ' . ($ver ? 'inline' : 'attachment') . "; filename*=UTF-8''" . rawurlencode((string)$doc['nombre_archivo']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        if (strpos((string)$doc['mime_type'], 'image/') === 0) {
            // El visor de PDF del navegador no funciona bajo sandbox ni con default-src 'none'; el PDF se sirve con MIME validado + nosniff.
            header("Content-Security-Policy: sandbox; default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:");
        }
        readfile($ruta);
        exit;
    }

    /** Baja lógica de la versión vigente (no borra nada). */
    public function documento_baja(): void
    {
        $this->exigirPermiso();
        $this->exigirPost();
        try {
            $this->model->bajaDocumento((int)($_POST['documento_id'] ?? 0), (string)($_POST['motivo'] ?? ''), $this->userId());
            $this->json(['status' => 'success']);
        } catch (InvalidArgumentException | RuntimeException $e) {
            $this->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    /** JSON con todas las versiones de un documento (sin rutas internas ni hash). */
    public function documento_historial(int $expediente_id, string $tipo): void
    {
        $this->exigirPermiso();
        try {
            $filas = array_map(function ($d) {
                unset($d['ruta_nas'], $d['sha256']);
                return $d;
            }, $this->model->historialDocumento($expediente_id, $tipo));
            $this->json(['status' => 'success', 'versiones' => $filas]);
        } catch (Throwable $e) {
            $this->falla($e);
        }
    }

    // --------------------------------------------------------------- Helpers

    private function estadoDeRfc(string $rfc, array $catalogo, DateTimeImmutable $hoy): array
    {
        $exp = $this->model->expedientePorRfc($rfc);
        $vigentes = $exp ? $this->model->documentosVigentes((int)$exp['id']) : [];
        return PldCumplimiento::estadoExpediente($exp, $catalogo, $vigentes, $hoy);
    }

    /** codigo => nombre legible (un mismo código tiene el mismo nombre en todos los tipos de persona). */
    private function nombresDocumentos(array $catalogo): array
    {
        $n = [];
        foreach ($catalogo as $d) {
            $n[$d['codigo']] = $d['nombre'];
        }
        return $n;
    }

    /** Solo los campos del formulario del expediente que existen en la petición. */
    private function camposExpediente(array $in): array
    {
        $campos = ['razon_social', 'tipo_persona', 'poderes_en_acta', 'representante_nombre', 'representante_rfc_curp',
                   'representante_fecha_nacimiento', 'id_tipo', 'id_autoridad', 'id_numero', 'id_vencimiento', 'actividad',
                   'domicilio_coincide_id'];
        $d = [];
        foreach ($campos as $c) {
            if (array_key_exists($c, $in)) {
                if (!is_string($in[$c])) {
                    throw new InvalidArgumentException('Datos inválidos en el formulario');
                }
                $d[$c] = trim($in[$c]);
            }
        }
        if (!array_key_exists('poderes_en_acta', $in)) {
            $d['poderes_en_acta'] = 0;   // casilla desmarcada no viaja en el formulario
        }
        if (!array_key_exists('domicilio_coincide_id', $in)) {
            $d['domicilio_coincide_id'] = 0;
        }
        return $d;
    }

    private function errorSubida(int $codigo): string
    {
        return match ($codigo) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'El archivo excede el tamaño máximo permitido (10 MB)',
            UPLOAD_ERR_NO_FILE => 'Selecciona un archivo',
            default => 'No se pudo recibir el archivo, intenta de nuevo',
        };
    }

    private function userId(): int
    {
        return (int)($_SESSION['tg_user']['Id'] ?? 0);
    }

    private function exigirPermiso(bool $json = true): void
    {
        if (authorized(self::PERMISO)) {
            return;
        }
        http_response_code(403);
        if ($json) {
            $this->json(['status' => 'error', 'message' => 'No tienes permiso para esta sección'], 403);
        }
        echo 'No tienes permiso para acceder a esta sección';
        exit;
    }

    /** Valida CSRF de las peticiones POST (header X-CSRF-Token contra la sesión). */
    private function exigirPost(): void
    {
        $esperado = $_SESSION['tableros_csrf'] ?? '';
        $recibido = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($esperado) || $esperado === '' || !is_string($recibido) || !hash_equals($esperado, $recibido)) {
            $this->json(['status' => 'error', 'message' => 'Token CSRF inválido. Recarga la página.'], 403);
        }
    }

    private function falla(Throwable $e): void
    {
        error_log('PLD: ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine());
        $this->json(['status' => 'error', 'message' => 'Ocurrió un error inesperado. Intenta de nuevo.'], 500);
    }

    private function json(array $data, int $codigo = 200): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($codigo);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        exit;
    }
}

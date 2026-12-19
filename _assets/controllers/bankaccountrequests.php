<?php

/**
 * Alta de cuenta bancaria de proveedores (cuelga de Pagos extraordinarios).
 *
 * Sin permiso de entrada: todo usuario con sesión solicita y ve las solicitudes. Tesorería (109) aprueba o
 * rechaza y, al aprobar, la cuenta pasa a TG.dbo.CatalogosCuentasBancarias.
 * Tesorería también puede rechazar una ya aprobada (la cuenta se desactiva del catálogo) y, cuando la
 * corrigen (su dueño o Tesorería; vuelve a pendiente), volver a aprobarla: se actualiza la misma fila del catálogo.
 * Un número de cuenta repetido bloquea el guardado (ver BankAccountRequestsModel::cuenta_registrada).
 *
 * Rutas: /pagos-extraordinarios/alta-cuenta/...  (routes/bankaccountrequests.php)
 * Schema: docs/sql/alta_cuenta_bancaria_schema.sql
 */
class BankAccountRequests
{
    /** Permiso de Tesorería (mismo que el pago de pagos extraordinarios). */
    private const PERM_TESORERIA = 109;

    /** Recibe el aviso de cada solicitud nueva que llega a Tesorería. */
    private const DESTINATARIO_NUEVAS = 'susana.pantoja@totalgas.com';
    /** Copia oculta (CCO) del mismo aviso. */
    private const COPIA_OCULTA_NUEVAS = 'alejandro.martinez@totalgas.com';

    private const LIM_CUENTA    = 50;
    private const LIM_PROVEEDOR = 200;
    private const LIM_COMENTARIO = 400;
    private const LIM_DIRECCION  = 300;


    private const ESTATUS = [
        BankAccountRequestsModel::ST_PENDIENTE => 'Pendiente de Tesorería',
        BankAccountRequestsModel::ST_APROBADA  => 'Aprobada',
        BankAccountRequestsModel::ST_RECHAZADA => 'Rechazada',
        BankAccountRequestsModel::ST_BORRADOR  => 'Borrador (falta carátula)',
    ];

    public $twig;
    public $route;
    public BankAccountRequestsModel $model;
    public ExtraPaymentCatalogModel $catalogModel;

    public function __construct($twig)
    {
        // Sin permiso de entrada (2026-11-17): todo usuario con sesión solicita y ve todas las solicitudes.
        // Solo aprobar/rechazar exige el 109 (Tesorería), en la ruta y en solicitud_para_decidir().
        $this->twig        = $twig;
        $this->route        = 'views/bankaccountrequests/';
        $this->model        = new BankAccountRequestsModel();
        $this->catalogModel = new ExtraPaymentCatalogModel();
    }

    /* ===================================================================== */
    /* Helpers                                                               */
    /* ===================================================================== */

    private function es_ajax(): bool
    {
        return (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest');
    }

    private function user_id(): int
    {
        return (int) ($_SESSION['tg_user']['Id'] ?? 0);
    }

    private function es_tesoreria(): bool
    {
        return authorized(self::PERM_TESORERIA);
    }

    private function es_propia(array $req): bool
    {
        return (int) $req['user_id'] === $this->user_id();
    }

    /** Todos ven todas las solicitudes; el borrador (sin carátula) es privado de su dueño, salvo Tesorería (109). */
    private function puede_ver(array $req): bool
    {
        if ((int) $req['status'] === BankAccountRequestsModel::ST_BORRADOR) {
            return $this->es_propia($req) || $this->es_tesoreria();
        }
        return true;
    }

    /** Respuesta de error: JSON (AJAX/POST) o texto plano (vistas). */
    private function fail(int $code, string $message, bool $json): void
    {
        http_response_code($code);
        if ($json) {
            json_output(['success' => false, 'message' => $message]);
        }
        echo $message;
        exit;
    }

    /** pagadores_por_solicitud() tolerando que el script aún no se haya corrido (entonces vacío). */
    private function pagadores_seguro(array $ids): array
    {
        try {
            return $this->model->pagadores_por_solicitud($ids);
        } catch (Throwable $e) {
            return [];
        }
    }

    /** Razones sociales de una solicitud; si no tiene en la tabla, su empresa_cod de siempre. */
    private function pagadores_de(array $req, array $mapa): array
    {
        return $mapa[(int) $req['id']] ?? [['cod' => (int) $req['empresa_cod'], 'den' => (string) ($req['empresa'] ?? $req['empresa_cod'])]];
    }

    private function texto($value, int $limite): string
    {
        if (!is_scalar($value)) {
            return '';
        }
        return mb_substr(trim((string) $value), 0, $limite);
    }

    /* ===================================================================== */
    /* Vistas                                                                */
    /* ===================================================================== */

    /** Total de solicitudes pendientes para el icono del header. Solo Tesorería (109); la ruta también lo exige. */
    public function alertas(): void
    {
        json_output(['total' => $this->es_tesoreria() ? $this->model->count_pendientes() : 0]);
    }

    /** Lista: todas (los borradores, solo los propios; Tesorería ve los de todos). Los filtros corren en el navegador. */
    public function index(): void
    {
        $es_tesoreria = $this->es_tesoreria();
        $solicitudes  = $this->model->list_visible($this->user_id(), $es_tesoreria);
        $pagadores    = $this->pagadores_seguro(array_column($solicitudes, 'id'));
        foreach ($solicitudes as &$s) {
            $s['es_propia'] = $this->es_propia($s);
            $s['pagadores'] = $this->pagadores_de($s, $pagadores);
            $s['busqueda']  = mb_strtolower('#' . $s['id'] . ' ' . $s['proveedor'] . ' ' . $s['num_cuenta'] . ' ' . ($s['clabe'] ?? '') . ' ' . $s['banco'] . ' ' . $s['solicitante']
                . ' ' . implode(' ', array_column($s['pagadores'], 'den')));
        }
        unset($s);
        $estatus = self::ESTATUS;
        $conteo  = array_count_values(array_map('intval', array_column($solicitudes, 'status')));  // contador de cada pestaña
        echo $this->twig->render($this->route . 'index.html', compact('solicitudes', 'es_tesoreria', 'estatus', 'conteo'));
    }

    /** Formulario de nueva solicitud. */
    public function form(): void
    {
        $empresas      = $this->catalogModel->empresas();
        $bancos        = $this->model->banks();
        $monedas       = array_keys(BankAccountRequestsModel::DIVISAS);
        $departamentos = BankAccountRequestsModel::DEPARTAMENTOS;
        $nombre        = $_SESSION['tg_user']['Nombre'] ?? ($_SESSION['tg_user']['Usuario'] ?? '');
        $editando      = false;
        echo $this->twig->render($this->route . 'form.html', compact(
            'empresas', 'bancos', 'monedas', 'departamentos', 'nombre', 'editando'
        ));
    }

    /** Detalle: datos, avisos de duplicado y, para Tesorería, aprobar / rechazar. */
    public function detail($id): void
    {
        $solicitud = $this->model->get((int) $id);
        if (!$solicitud || !$this->puede_ver($solicitud)) {
            // Misma respuesta para inexistente y ajena: no revela ids.
            $this->fail(403, 'No tiene acceso a esta solicitud.', false);
        }
        $solicitud['pagadores'] = $this->pagadores_de($solicitud, $this->pagadores_seguro([(int) $solicitud['id']]));
        $duplicados   = $this->model->duplicates(BankAccountRequestsModel::catalog_key($solicitud), (int) $solicitud['id']);
        $puede_aprobar  = BankAccountRequestsModel::es_aprobable($solicitud) && $this->es_tesoreria();
        $puede_rechazar = BankAccountRequestsModel::es_rechazable($solicitud) && $this->es_tesoreria();
        $puede_decidir  = $puede_aprobar || $puede_rechazar;
        $puede_subir   = (int) $solicitud['status'] === BankAccountRequestsModel::ST_BORRADOR && $this->es_propia($solicitud);
        // Quien la capturó y Tesorería (109) pueden corregirla en borrador, pendiente o rechazada (una aprobada hay que rechazarla primero).
        $puede_editar  = BankAccountRequestsModel::es_editable($solicitud) && ($this->es_propia($solicitud) || $this->es_tesoreria());
        $estatus      = self::ESTATUS;
        echo $this->twig->render($this->route . 'detail.html', compact('solicitud', 'duplicados', 'puede_decidir', 'puede_aprobar', 'puede_rechazar', 'puede_subir', 'puede_editar', 'estatus'));
    }

    /** JSON de aviso mientras se captura: la misma regla que bloquea al guardar. */
    public function check(): void
    {
        $limpia = fn($k) => preg_replace('/\D+/', '', $this->texto($_GET[$k] ?? '', 40));
        $clabe  = $limpia('clabe');
        $cuenta = $limpia('cuenta');
        $banco  = $this->texto($_GET['banco'] ?? '', 100);
        $msg = $this->model->cuenta_registrada($clabe, $cuenta, $banco, (int) ($_GET['excepto'] ?? 0));  // al editar, la solicitud no choca consigo misma
        json_output(['mensaje' => $msg !== null ? str_replace(' No se guardó la solicitud.', '', $msg) : null]);
    }

    /* ===================================================================== */
    /* Captura                                                               */
    /* ===================================================================== */

    /** Valida la captura. Devuelve [datos, error]. */
    private function validar(): array
    {
        // Razones sociales que pueden pagar a esta cuenta (selección múltiple).
        $pagadores = [];
        foreach ((array) ($_POST['empresa_cods'] ?? []) as $cod) {
            if (is_scalar($cod) && ctype_digit((string) $cod) && (int) $cod > 0) {
                $pagadores[(int) $cod] = (int) $cod;
            }
        }
        $d = [
            'pagadores'         => array_values($pagadores),
            // La primera elegida queda como razón social de la solicitud (columna existente, NOT NULL).
            'empresa_cod'       => $pagadores ? (int) reset($pagadores) : 0,
            'banco'             => $this->texto($_POST['banco'] ?? '', 100),
            'moneda'            => $this->texto($_POST['moneda'] ?? '', 10),
            'num_cuenta'        => preg_replace('/\s+/', '', $this->texto($_POST['num_cuenta'] ?? '', self::LIM_CUENTA)),
            'clabe'             => preg_replace('/\s+/', '', $this->texto($_POST['clabe'] ?? '', 40)),
            'routing_number'    => preg_replace('/\s+/', '', $this->texto($_POST['routing_number'] ?? '', 40)),
            'proveedor'         => $this->texto($_POST['proveedor'] ?? '', self::LIM_PROVEEDOR),
            'departamento'      => $this->texto($_POST['departamento'] ?? '', 40),
        ];

        $empresas = array_map('intval', array_column($this->catalogModel->empresas(), 'cod'));
        if (!$d['pagadores']) {
            return [$d, 'Seleccione al menos una razón social que pueda pagar a esta cuenta.'];
        }
        foreach ($d['pagadores'] as $cod) {
            if (!in_array($cod, $empresas, true)) {
                return [$d, 'Una de las razones sociales elegidas no existe; recargue la página.'];
            }
        }
        $banco = $this->model->bank_by_name($d['banco']);
        if (!$banco) {
            return [$d, 'Seleccione un banco del catálogo.'];
        }
        $d['clave_banco'] = (string) $banco['clave_transfer'];
        if (!isset(BankAccountRequestsModel::DIVISAS[$d['moneda']])) {
            return [$d, 'Seleccione la moneda.'];
        }
        // El tipo de cuenta ya no se pide: siempre cuenta externa.
        $d['tipo_cuenta'] = 'EXTRNA';
        // PESOS = cuenta mexicana (cuenta + CLABE); DOLARES = cuenta americana (account number + routing number).
        if ($d['moneda'] === 'DOLARES') {
            if (!preg_match('/^\d{4,17}$/', $d['num_cuenta'])) {
                return [$d, 'Escriba el account number (solo números, de 4 a 17 dígitos).'];
            }
            if (!BankAccountRequestsModel::aba_valido($d['routing_number'])) {
                return [$d, 'El routing number debe ser de 9 dígitos y válido (revise que no haya un dígito mal escrito).'];
            }
            $d['clabe'] = '';
        } else {
            if (!preg_match('/^\d{6,20}$/', $d['num_cuenta'])) {
                return [$d, 'La cuenta es obligatoria y debe ser numérica (de 6 a 20 dígitos).'];
            }
            if (!preg_match('/^\d{18}$/', $d['clabe'])) {
                return [$d, 'La CLABE es obligatoria y debe tener 18 dígitos.'];
            }
            $d['routing_number'] = '';
        }
        if ($d['proveedor'] === '') {
            return [$d, 'Escriba el nombre del proveedor.'];
        }
        $direccion = $this->texto($_POST['direccion'] ?? '', self::LIM_DIRECCION);
        // La dirección solo es obligatoria en cuentas en dólares (la pide el banco para transferencias internacionales).
        if ($direccion === '' && $d['moneda'] === 'DOLARES') {
            return [$d, 'Escriba la dirección completa del proveedor (obligatoria en cuentas en dólares).'];
        }
        // Los datos del layout bancario (beneficiario, plaza, sucursal…) ya no se piden al solicitante;
        // las columnas siguen en la tabla y se llenan con los valores fijos del Excel.
        $d += [
            'plaza_banxico' => '01001', 'sucursal' => '1234', 'tipo_cuenta_cod' => '40',
            'benef_app_paterno' => '', 'benef_app_materno' => '', 'benef_log' => $d['proveedor'],
            'benef_direccion' => $direccion, 'benef_ciudad' => 'MEXICO',
        ];
        if (!in_array($d['departamento'], BankAccountRequestsModel::DEPARTAMENTOS, true)) {
            return [$d, 'Seleccione el departamento.'];
        }
        return [$d, null];
    }

    public function save(): void
    {
        $faltante = $this->model->esquema_faltante();
        if ($faltante !== null) {
            json_output(['success' => false, 'message' => 'No se puede guardar todavía: ' . $faltante . ' No se guardó nada.']);
        }
        [$d, $error] = $this->validar();
        if ($error !== null) {
            json_output(['success' => false, 'message' => $error]);
        }
        $repetida = $this->model->cuenta_registrada($d['clabe'], $d['num_cuenta'], $d['banco']);
        if ($repetida !== null) {
            json_output(['success' => false, 'message' => $repetida]);
        }
        $hayArchivo =!empty($_FILES['caratula']) && is_array($_FILES['caratula'])
            && ($_FILES['caratula']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        // Sin carátula se guarda como borrador; con ella pasa directo a Tesorería.
        $id = $this->model->create($d, $this->user_id(), $hayArchivo ? BankAccountRequestsModel::ST_PENDIENTE : BankAccountRequestsModel::ST_BORRADOR);
        if ($id <= 0) {
            json_output(['success' => false, 'message' => 'No se pudo guardar la solicitud.']);
        }
        if (!$hayArchivo) {
            json_output(['success' => true, 'id' => $id, 'message' => 'Solicitud guardada como borrador. Suba la carátula para enviarla a Tesorería.']);
        }
        $err = $this->guardar_caratula($id, $_FILES['caratula']);
        if ($err !== null) {
            // No se pierde lo capturado: queda como borrador y se avisa del archivo.
            $this->model->to_borrador($id);
            json_output(['success' => true, 'id' => $id, 'warning' => true,
                'message' => 'Solicitud guardada como borrador, pero la carátula no se pudo subir: ' . $err]);
        }
        $this->notificar_nueva_solicitud($id);
        json_output(['success' => true, 'id' => $id, 'message' => 'Solicitud enviada a Tesorería.']);
    }

    /** Carga la solicitud para editarla: su dueño o Tesorería (109), y solo si es borrador, está pendiente o fue rechazada. */
    private function solicitud_para_editar(int $id, bool $json)
    {
        $req = $this->model->get($id);
        if (!$req || !($this->es_propia($req) || $this->es_tesoreria())) {
            $this->fail(403, 'No tiene acceso a esta solicitud.', $json);
        }
        if (!BankAccountRequestsModel::es_editable($req)) {
            $this->fail(409, 'La solicitud ya está aprobada y no se puede editar: pida a Tesorería que la rechace para poder corregirla.', $json);
        }
        return $req;
    }

    /** Formulario de edición: el mismo de la alta, con los datos actuales. */
    public function edit($id): void
    {
        $solicitud = $this->solicitud_para_editar((int) $id, false);
        $solicitud['pagadores'] = $this->pagadores_de($solicitud, $this->pagadores_seguro([(int) $solicitud['id']]));
        $pagadores_sel = array_map('intval', array_column($solicitud['pagadores'], 'cod'));
        $empresas      = $this->catalogModel->empresas();
        $bancos        = $this->model->banks();
        $monedas       = array_keys(BankAccountRequestsModel::DIVISAS);
        $departamentos = BankAccountRequestsModel::DEPARTAMENTOS;
        $nombre        = $solicitud['solicitante'] ?? '';
        $editando      = true;
        echo $this->twig->render($this->route . 'form.html', compact(
            'empresas', 'bancos', 'monedas', 'departamentos', 'nombre', 'solicitud', 'pagadores_sel', 'editando'
        ));
    }

    /** Guarda la edición. Una carátula nueva reemplaza a la anterior; un borrador con carátula pasa a Tesorería; una rechazada corregida vuelve a pendiente. */
    public function update($id): void
    {
        $req = $this->solicitud_para_editar((int) $id, true);
        $id  = (int) $req['id'];

        $faltante = $this->model->esquema_faltante();
        if ($faltante !== null) {
            json_output(['success' => false, 'message' => 'No se puede guardar todavía: ' . $faltante . ' No se guardó nada.']);
        }
        [$d, $error] = $this->validar();
        if ($error !== null) {
            json_output(['success' => false, 'message' => $error]);
        }
        $repetida = $this->model->cuenta_registrada($d['clabe'], $d['num_cuenta'], $d['banco'], $id);
        if ($repetida !== null) {
            json_output(['success' => false, 'message' => str_replace('No se guardó la solicitud.', 'No se guardaron los cambios.', $repetida)]);
        }
        $hayArchivo = !empty($_FILES['caratula']) && is_array($_FILES['caratula'])
            && ($_FILES['caratula']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if (!$this->model->update_data($id, $d)) {
            $this->fail(409, 'La solicitud ya cambió de estado o no se pudo guardar; recargue la página.', true);
        }

        // Una rechazada corregida vuelve a pendiente (lo hace update_data): se avisa a Tesorería.
        $reenviada = (int) $req['status'] === BankAccountRequestsModel::ST_RECHAZADA;
        $aviso = '';
        if ($reenviada) {
            $this->notificar_nueva_solicitud($id, true);
            $aviso = ' La solicitud corregida volvió a Tesorería.';
        }
        if ($hayArchivo) {
            $rutaAnterior = (string) ($req['file_path'] ?? '');
            $err = $this->guardar_caratula($id, $_FILES['caratula']);
            if ($err !== null) {
                json_output(['success' => true, 'id' => $id, 'warning' => true,
                    'message' => 'Cambios guardados' . $aviso . ', pero la carátula nueva no se pudo subir (se conserva la anterior): ' . $err]);
            }
            $this->borrar_caratula_anterior($id, $rutaAnterior);
            if ((int) $req['status'] === BankAccountRequestsModel::ST_BORRADOR && $this->model->submit($id)) {
                $this->notificar_nueva_solicitud($id);
                $aviso = ' La solicitud se envió a Tesorería.';
            }
        }
        json_output(['success' => true, 'id' => $id, 'message' => 'Cambios guardados.' . $aviso]);
    }

    /** Si la carátula nueva quedó en otra ruta (otra extensión o mes), quita el archivo viejo. Nunca rompe el guardado. */
    private function borrar_caratula_anterior(int $id, string $rutaAnterior): void
    {
        try {
            $actual = $this->model->get($id);
            if ($rutaAnterior === '' || !$actual || (string) $actual['file_path'] === $rutaAnterior) {
                return;
            }
            $raiz = realpath(__DIR__ . '/../../' . BankAccountRequestsModel::UPLOAD_BASE);
            $ruta = realpath(__DIR__ . '/../../' . $rutaAnterior);
            if ($raiz && $ruta && is_file($ruta) && strncmp($ruta, $raiz . DIRECTORY_SEPARATOR, strlen($raiz) + 1) === 0) {
                @unlink($ruta);
            }
        } catch (Throwable $e) {
            error_log('BankAccountRequests::borrar_caratula_anterior(#' . $id . '): ' . $e->getMessage());
        }
    }

    /** Asunto y cuerpo HTML del aviso de solicitud nueva. Todo texto de usuario va escapado. */
    private function armar_aviso_nueva(array $s, bool $reenvio = false): array
    {
        $id = (int) $s['id'];
        $e = fn($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        $cuenta = BankAccountRequestsModel::catalog_key($s);
        $cuentaMask = strlen($cuenta) > 4 ? str_repeat('*', strlen($cuenta) - 4) . substr($cuenta, -4) : $cuenta;
        $link = rtrim(URL, '/\\') . Router::reverse('bankaccounts.detail', ['id' => $id]);

        $intro = $reenvio
            ? '<p>La solicitud de alta de cuenta bancaria <strong>#' . $id . '</strong> fue rechazada, se corrigió y vuelve a quedar pendiente de Tesorería.</p>'
            : '<p>Se registró una nueva solicitud de alta de cuenta bancaria <strong>#' . $id . '</strong>.</p>';
        $body = $intro
            . '<ul>'
            . '<li>Proveedor: ' . $e($s['proveedor'] ?? '') . '</li>'
            . '<li>Banco: ' . $e($s['banco'] ?? '') . '</li>'
            . '<li>Cuenta: ' . $e($cuentaMask) . ' (' . $e($s['moneda'] ?? '') . ')</li>'
            . '<li>Empresa: ' . $e($s['empresa'] ?? '') . '</li>'
            . '<li>Departamento: ' . $e($s['departamento'] ?? '') . '</li>'
            . '<li>Solicitante: ' . $e($s['solicitante'] ?? '') . '</li>'
            . '</ul>'
            . '<p><a href="' . $e($link) . '">Abrir la solicitud</a></p>';

        return [($reenvio ? 'Solicitud corregida de alta de cuenta bancaria #' : 'Nueva solicitud de alta de cuenta bancaria #') . $id, $body];
    }

    /**
     * Avisa por correo a DESTINATARIO_NUEVAS que entró una solicitud (ya pendiente, con carátula).
     * Nunca rompe el flujo: si el correo falla solo se registra en el log.
     */
    private function notificar_nueva_solicitud(int $id, bool $reenvio = false): void
    {
        try {
            $s = $this->model->get($id);
            if (!$s) {
                return;
            }
            [$asunto, $body] = $this->armar_aviso_nueva($s, $reenvio);

            $err = null;
            if (!send_mail_with_fallback($asunto, $body,
                    [self::DESTINATARIO_NUEVAS], 'totalgasdesarrollo@gmail.com', false, false, $err, [self::COPIA_OCULTA_NUEVAS])) {
                error_log('BankAccountRequests: no se pudo enviar el aviso de la solicitud #' . $id . ': ' . (is_scalar($err) ? $err : ''));
            }
        } catch (Throwable $ex) {
            error_log('BankAccountRequests::notificar_nueva_solicitud(#' . $id . '): ' . $ex->getMessage());
        }
    }

    /** Guarda el archivo tolerando excepciones. Devuelve null o el mensaje de error. */
    private function guardar_caratula(int $id, array $file): ?string
    {
        try {
            return $this->model->save_caratula($id, $file);
        } catch (Throwable $e) {
            error_log('BankAccountRequests::guardar_caratula(#' . $id . '): ' . $e->getMessage());
            return 'No se pudo guardar la carátula.';
        }
    }

    /** Sube la carátula de un borrador propio y lo envía a Tesorería. */
    public function upload($id): void
    {
        $req = $this->model->get((int) $id);
        if (!$req || !$this->es_propia($req)) {
            $this->fail(403, 'No tiene acceso a esta solicitud.', true);
        }
        if ((int) $req['status'] !== BankAccountRequestsModel::ST_BORRADOR) {
            $this->fail(409, 'La solicitud ya no es un borrador, recargue la página.', true);
        }
        if (empty($_FILES['caratula']) || ($_FILES['caratula']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            json_output(['success' => false, 'message' => 'Seleccione la carátula del estado de cuenta.']);
        }
        // Mientras era borrador alguien pudo registrar la misma cuenta.
        $repetida = $this->model->cuenta_registrada((string) $req['clabe'], (string) $req['num_cuenta'], (string) $req['banco'], (int) $req['id']);
        if ($repetida !== null) {
            json_output(['success' => false, 'message' => str_replace('No se guardó la solicitud.', 'No se envió a Tesorería.', $repetida)]);
        }
        $err = $this->guardar_caratula((int) $req['id'], $_FILES['caratula']);
        if ($err !== null) {
            json_output(['success' => false, 'message' => $err]);
        }
        if (!$this->model->submit((int) $req['id'])) {
            $this->fail(409, 'La solicitud ya cambió de estado, recargue la página.', true);
        }
        $this->notificar_nueva_solicitud((int) $req['id']);
        json_output(['success' => true, 'message' => 'Carátula adjunta: la solicitud se envió a Tesorería.']);
    }

    /* ===================================================================== */
    /* Tesorería                                                             */
    /* ===================================================================== */

    /** Carga la solicitud y exige 109 + que el estatus permita la acción ('aprobar': pendiente o rechazada; 'rechazar': pendiente o aprobada). */
    private function solicitud_para_decidir(int $id, string $accion = 'aprobar')
    {
        if (!$this->es_tesoreria()) {
            $this->fail(403, 'No tiene permiso para aprobar o rechazar altas de cuenta.', true);
        }
        $req = $this->model->get($id);
        if (!$req) {
            $this->fail(404, 'La solicitud no existe.', true);
        }
        $permitida = match ($accion) {
            'rechazar'  => BankAccountRequestsModel::es_rechazable($req),
            'cualquiera' => BankAccountRequestsModel::es_aprobable($req) || BankAccountRequestsModel::es_rechazable($req),
            default     => BankAccountRequestsModel::es_aprobable($req),
        };
        if (!$permitida) {
            $this->fail(409, 'La solicitud ya cambió de estado, recargue la página.', true);
        }
        return $req;
    }

    /** Parcial (sin layout) del modal Aprobar / Rechazar que se abre desde la lista. */
    public function decision_modal($id): void
    {
        $solicitud  = $this->solicitud_para_decidir((int) $id, 'cualquiera');
        $solicitud['pagadores'] = $this->pagadores_de($solicitud, $this->pagadores_seguro([(int) $solicitud['id']]));
        $duplicados = $this->model->duplicates(BankAccountRequestsModel::catalog_key($solicitud), (int) $solicitud['id']);
        $puede_aprobar  = BankAccountRequestsModel::es_aprobable($solicitud);
        $puede_rechazar = BankAccountRequestsModel::es_rechazable($solicitud);
        echo $this->twig->render($this->route . 'modals/decision.html', compact('solicitud', 'duplicados', 'puede_aprobar', 'puede_rechazar'));
    }

    public function approve($id): void
    {
        $req = $this->solicitud_para_decidir((int) $id);

        $comentario = $this->texto($_POST['comentario'] ?? '', self::LIM_COMENTARIO);

        $res = $this->model->approve($req, $this->user_id(), $comentario !== '' ? $comentario : null);
        if (!$res['success']) {
            http_response_code(409);
        }
        json_output($res);
    }

    public function reject($id): void
    {
        $req = $this->solicitud_para_decidir((int) $id, 'rechazar');

        $comentario = $this->texto($_POST['comentario'] ?? '', self::LIM_COMENTARIO);
        if ($comentario === '') {
            json_output(['success' => false, 'message' => 'Escriba el motivo del rechazo.']);
        }
        if (!$this->model->reject((int) $req['id'], $this->user_id(), $comentario)) {
            $this->fail(409, 'La solicitud ya cambió de estado, recargue la página.', true);
        }
        json_output(['success' => true, 'message' => 'Solicitud rechazada.']);
    }

    /** Sirve la carátula solo a quien puede ver la solicitud; nunca como estático. */
    public function caratula($id): void
    {
        $req = $this->model->get((int) $id);
        if (!$req || !$this->puede_ver($req) || (string) $req['file_path'] === '') {
            $this->fail(404, 'Documento no encontrado', false);
        }

        $raiz = realpath(__DIR__ . '/../../' . BankAccountRequestsModel::UPLOAD_BASE);
        $ruta = realpath(__DIR__ . '/../../' . $req['file_path']);
        if (!$raiz || !$ruta || !is_file($ruta) || strncmp($ruta, $raiz . DIRECTORY_SEPARATOR, strlen($raiz) + 1) !== 0) {
            $this->fail(404, 'Archivo no encontrado', false);
        }

        $ext  = strtolower((string) $req['file_extension']);
        $mime = match ($ext) {
            'pdf'         => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            default       => 'application/octet-stream',
        };
        $nombre = preg_replace('/[^A-Za-z0-9._-]+/', '_', (string) $req['original_filename']) ?: ('caratula.' . $ext);

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: inline; filename="' . $nombre . '"');
        header('Content-Length: ' . filesize($ruta));
        readfile($ruta);
        exit;
    }
}

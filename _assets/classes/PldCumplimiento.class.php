<?php
declare(strict_types=1);

/**
 * Lógica pura del módulo Cumplimiento LFPIORPI (art. 17 fr. II inciso b: tarjetas
 * prepagadas, aviso por operación >= 645 UMA). Sin BD ni disco: solo reglas.
 */
final class PldCumplimiento
{
    public const UMBRAL_UMAS = 645;

    /** Cuentas de prueba (RFC genérico) que nunca cuentan como cliente real. */
    public const CODCLI_PRUEBA = [402300001, 402300002];

    /** Vigencia por defecto de un documento (meses desde la carga) si no se capturó su fecha. */
    public const MESES_ACTUALIZACION = 12;

    /** Años de vencida a partir de los cuales la identificación ya no sirve. */
    public const ANIOS_ID_VENCIDA = 2;

    private const RFC_GENERICOS = ['XAXX010101000', 'XAXX010101001', 'XEXX010101000'];

    /** Documentos de identificación: su fecha de vencimiento también cuenta (misma regla de 2 años). */
    private const DOCS_IDENTIFICACION = ['identificacion', 'identificacion_representante', 'identificacion_servidor'];

    private const RFC_RE = '/^[A-Z&Ñ0-9]{12,13}$/u';

    private const DATOS_MORAL = [
        'representante_nombre', 'representante_rfc_curp', 'representante_fecha_nacimiento',
        'id_tipo', 'id_autoridad', 'id_numero', 'id_vencimiento',
    ];

    public static function umbralPesos(float $uma): float
    {
        return round(self::UMBRAL_UMAS * $uma, 2);
    }

    /** @return array{desde:string,hasta:string} */
    public static function rangoMes(string $mes): array
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) {
            throw new InvalidArgumentException("Mes inválido: '$mes' (se espera AAAA-MM)");
        }
        $ini = new DateTimeImmutable($mes . '-01');
        return ['desde' => $ini->format('Y-m-d'), 'hasta' => $ini->modify('last day of this month')->format('Y-m-d')];
    }

    /** Día 17 del mes siguiente (fecha límite del aviso). */
    public static function limiteAviso(string $mes): string
    {
        self::rangoMes($mes);
        return (new DateTimeImmutable($mes . '-17'))->modify('first day of next month')->format('Y-m') . '-17';
    }

    public static function normalizarRfc(string $rfc): string
    {
        return mb_strtoupper((string)preg_replace('/\s+/u', '', trim($rfc)), 'UTF-8');
    }

    /** Forma válida de RFC (12 o 13 caracteres alfanuméricos, con & y Ñ), ya normalizado. */
    public static function rfcValido(string $rfc): bool
    {
        return (bool)preg_match(self::RFC_RE, $rfc);
    }

    public static function rfcGenerico(string $rfc): bool
    {
        return in_array(self::normalizarRfc($rfc), self::RFC_GENERICOS, true);
    }

    /** UMA diaria publicada por INEGI, por fecha de inicio de vigencia (1 de febrero). pld_uma tiene prioridad. */
    public const UMA_HISTORICA = [
        '2021-02-01' => 89.62, '2022-02-01' => 96.22, '2023-02-01' => 103.74,
        '2024-02-01' => 108.57, '2025-02-01' => 113.14, '2026-02-01' => 117.31,
    ];

    /** Días antes de la actualización anual en que el expediente se marca "Por vencer". */
    public const DIAS_ALERTA_VENCIMIENTO = 30;

    /**
     * @param array<string,float> $deBd vigente_desde => valor
     * @return array<int,array<string,mixed>> una fila por año de vigencia
     */
    public static function tablaUmbrales(array $deBd = []): array
    {
        $umas = array_replace(self::UMA_HISTORICA, $deBd);
        ksort($umas);
        $filas = [];
        foreach ($umas as $desde => $uma) {
            $anio = (int)substr($desde, 0, 4);
            $base = self::umbralPesos((float)$uma);
            $filas[] = [
                'anio' => $anio, 'uma' => (float)$uma, 'umbral' => $base, 'con_iva' => round($base * 1.08, 2),
                'desde' => $desde, 'hasta' => ($anio + 1) . '-01-31',
            ];
        }
        return $filas;
    }

    /** Hasta qué día (incluido) vale un documento: la fecha capturada al subirlo o, sin ella, un año. */
    public static function venceDocumento(array $doc): ?string
    {
        $vence = substr(trim((string)($doc['fecha_vencimiento'] ?? '')), 0, 10);
        if ($vence !== '') {
            return $vence;
        }
        $subido = substr((string)($doc['subido_at'] ?? ''), 0, 10);
        return $subido === '' ? null
            : (new DateTimeImmutable($subido))->modify('+' . self::MESES_ACTUALIZACION . ' months')->format('Y-m-d');
    }

    /**
     * Semáforo del expediente: manda el documento que vence primero.
     *
     * @return array{ultima:?string,proxima:?string,dias:?int,semaforo:string}
     */
    public static function vigenciaExpediente(array $docsVigentes, DateTimeImmutable $hoy): array
    {
        $fechas = array_filter(array_map(fn($d) => substr((string)($d['subido_at'] ?? ''), 0, 10), $docsVigentes));
        if (!$fechas) {
            return ['ultima' => null, 'proxima' => null, 'dias' => null, 'semaforo' => 'sin_registro'];
        }
        $ultima = max($fechas);
        $proxima = new DateTimeImmutable(min(array_filter(array_map([self::class, 'venceDocumento'], $docsVigentes))));
        $dias = (int)$hoy->setTime(0, 0)->diff($proxima)->format('%r%a');
        $semaforo = $dias < 0 ? 'vencida' : ($dias <= self::DIAS_ALERTA_VENCIMIENTO ? 'por_vencer' : 'vigente');
        return ['ultima' => $ultima, 'proxima' => $proxima->format('Y-m-d'), 'dias' => $dias, 'semaforo' => $semaforo];
    }

    /** 'moral' (12), 'fisica' (13); 'otro' para genéricos, extranjero o longitud rara. */
    public static function tipoPersonaPorRfc(string $rfc): string
    {
        $r = self::normalizarRfc($rfc);
        if (self::rfcGenerico($r)) {
            return 'otro';
        }
        return match (mb_strlen($r, 'UTF-8')) {
            12 => 'moral',
            13 => 'fisica',
            default => 'otro',
        };
    }

    /**
     * Deja solo operaciones cuyo importe SIN IVA es >= umbral (sin cuentas de prueba) y las agrupa
     * por RFC normalizado. 'monto', 'mayor' y 'suma' son totales con IVA (lo que se reporta en el aviso).
     *
     * @param array<int,array<string,mixed>> $ops filas rfc, codcli, cliente, fecha, codgas, tip, nro, uuid, subtotal, monto
     * @return array<int,array<string,mixed>> ordenado por 'mayor' desc
     */
    public static function agruparOperaciones(array $ops, float $umbral): array
    {
        $conAviso = self::sobreUmbralMensual($ops, $umbral);
        $porRfc = [];
        foreach ($ops as $op) {
            $monto = round((float)$op['monto'], 2);
            if (!isset($conAviso[self::claveAviso($op)])) {
                continue;
            }
            $rfc = self::normalizarRfc((string)$op['rfc']);
            $op['rfc'] = $rfc;
            $op['monto'] = $monto;
            // RFC vacío o mal formado: no se mezclan clientes distintos, cada cuenta es su propia fila
            $clave = self::rfcValido($rfc) ? $rfc : 'SINRFC-' . (int)$op['codcli'];
            $porRfc[$clave][] = $op;
        }

        $filas = [];
        foreach ($porRfc as $clave => $lista) {
            $rfc = $lista[0]['rfc'];
            $recientes = $lista;
            usort($recientes, fn($a, $b) => strcmp((string)$b['fecha'], (string)$a['fecha']));
            $cuentas = array_values(array_unique(array_map(fn($o) => (int)$o['codcli'], $lista)));
            sort($cuentas);
            $montos = array_map(fn($o) => $o['monto'], $lista);
            usort($lista, fn($a, $b) => [$a['fecha'], $a['codgas'], $a['tip'], $a['nro']] <=> [$b['fecha'], $b['codgas'], $b['tip'], $b['nro']]);
            $filas[] = [
                'rfc' => (string)$rfc,
                'razon_social' => (string)$recientes[0]['cliente'],
                'cuentas' => $cuentas,
                'n_ops' => count($lista),
                'mayor' => max($montos),
                'suma' => round(array_sum($montos), 2),
                'suma_sub' => round(array_sum(array_map(fn($o) => (float)$o['subtotal'], $lista)), 2),
                'rfc_valido' => self::rfcValido((string)$rfc),
                'rfc_generico' => self::rfcGenerico((string)$rfc),
                'operaciones' => $lista,
            ];
        }
        usort($filas, fn($a, $b) => $b['suma'] <=> $a['suma']);
        return $filas;
    }

    /** Razón social + cliente (RFC válido o, sin él, la cuenta): la unidad a la que se le suma el mes. */
    public static function claveAviso(array $op): string
    {
        $rfc = self::normalizarRfc((string)$op['rfc']);
        return (int)($op['codemp'] ?? 0) . '|' . (self::rfcValido($rfc) ? $rfc : 'SINRFC-' . (int)$op['codcli']);
    }

    /**
     * Criterio de aviso: la SUMA de los anticipos del mes, sin IVA, de un cliente con una razón social
     * llega al umbral. $ops deben ser de un solo mes; las cuentas de prueba no cuentan.
     * @return array<string,true> claveAviso() de los que llegan
     */
    public static function sobreUmbralMensual(array $ops, float $umbral): array
    {
        $sumas = [];
        foreach ($ops as $op) {
            if (in_array((int)$op['codcli'], self::CODCLI_PRUEBA, true)) {
                continue;
            }
            $k = self::claveAviso($op);
            $sumas[$k] = ($sumas[$k] ?? 0.0) + (float)$op['subtotal'];
        }
        return array_map(fn() => true, array_filter($sumas, fn($s) => round($s, 2) >= round($umbral, 2)));
    }

    /**
     * Matriz anual (razón social + cliente × 12 meses) a partir de todas las operaciones del año.
     * Cliente = RFC válido o, sin él, la cuenta. Un mes "genera aviso" si la suma de sus
     * operaciones, sin IVA, llega al umbral de ese mes; el aviso incluye todas las del mes. 'dep' y los totales van con IVA.
     *
     * @param array<int,array<string,mixed>> $ops filas de operacionesRango
     * @param array<int,float> $umbrales mes (1-12) => umbral en pesos
     * @return array<int,array<string,mixed>> ordenado por razón social y cliente
     */
    public static function resumenAnual(array $ops, array $umbrales): array
    {
        $filas = [];
        foreach ($ops as $op) {
            if (in_array((int)$op['codcli'], self::CODCLI_PRUEBA, true)) {
                continue;
            }
            $rfc = self::normalizarRfc((string)$op['rfc']);
            $clave = self::rfcValido($rfc) ? $rfc : 'SINRFC-' . (int)$op['codcli'];
            $k = (int)$op['codemp'] . '|' . $clave;
            $m = (int)substr((string)$op['fecha'], 5, 2);
            if (!isset($filas[$k])) {
                $filas[$k] = [
                    'codemp' => (int)$op['codemp'], 'entidad' => (string)$op['entidad'], 'clave' => $clave,
                    'rfc' => $rfc, 'rfc_valido' => self::rfcValido($rfc), 'cliente' => (string)$op['cliente'], 'ultima' => '', 'regfis' => '',
                    'dep' => array_fill(0, 12, 0.0), 'dep_sub' => array_fill(0, 12, 0.0), 'ev' => array_fill(0, 12, 0), 'avisos' => [],
                ];
            }
            $f = &$filas[$k];
            if ((string)$op['fecha'] >= $f['ultima']) {
                $f['ultima'] = (string)$op['fecha'];
                $f['cliente'] = (string)$op['cliente'];
            }
            if ($f['regfis'] === '') {
                $f['regfis'] = trim((string)($op['regfis'] ?? ''));
            }
            $f['dep'][$m - 1] = round($f['dep'][$m - 1] + (float)$op['monto'], 2);
            $f['dep_sub'][$m - 1] = round($f['dep_sub'][$m - 1] + (float)$op['subtotal'], 2);
            $f['ev'][$m - 1]++;
            // Se junta todo el mes; al final se descartan los meses cuya suma no llega al umbral
            $a = $f['avisos'][$m] ?? ['mes' => $m, 'n_ops' => 0, 'subtotal' => 0.0, 'total' => 0.0, 'facturas' => []];
            $a['n_ops']++;
            $a['subtotal'] = round($a['subtotal'] + (float)$op['subtotal'], 2);
            $a['total'] = round($a['total'] + (float)$op['monto'], 2);
            $a['facturas'][] = [
                'codgas' => (int)($op['codgas'] ?? 0), 'tip' => $op['tip'], 'nro' => $op['nro'],
                'fecha' => (string)$op['fecha'], 'monto' => (float)$op['monto'],
            ];
            $f['avisos'][$m] = $a;
            unset($f);
        }
        foreach ($filas as &$f) {
            unset($f['ultima']);
            $f['avisos'] = array_filter($f['avisos'], fn($a) => $a['subtotal'] >= round($umbrales[$a['mes']], 2));
            ksort($f['avisos']);
            $f['avisos'] = array_values($f['avisos']);
            $f['total'] = round(array_sum($f['dep']), 2);
            $f['total_sub'] = round(array_sum($f['dep_sub']), 2);
            $f['eventos'] = array_sum($f['ev']);
        }
        unset($f);
        $filas = array_values($filas);
        usort($filas, fn($a, $b) => [$a['entidad'], $a['cliente']] <=> [$b['entidad'], $b['cliente']]);
        return $filas;
    }

    /** c_RegimenFiscal del SAT según a quién se le puede asignar; 610 y 626 valen para ambas. */
    private const REGIMEN_MORAL = ['601', '603', '620', '622', '623', '624'];
    private const REGIMEN_FISICA = ['605', '606', '607', '608', '611', '612', '614', '615', '616', '621', '625', '629', '630'];
    private const REGIMEN_AMBOS = ['610', '626'];

    /**
     * Tipo de persona y de dónde salió. Manda ControlGas (régimen fiscal); sin régimen, el expediente
     * capturado en TG; sin ninguno, el largo del RFC.
     * @return array{tipo:string,origen:string,nota:string} origen: cg | tg | rfc | '' (RFC genérico o inválido)
     */
    public static function tipoPersona(string $rfc, ?string $regfis, ?string $tipoExpediente): array
    {
        if (!self::rfcValido($rfc) || self::rfcGenerico($rfc)) {
            return ['tipo' => '', 'origen' => '', 'nota' => ''];
        }
        $porRfc = self::tipoPersonaPorRfc($rfc);
        $reg = trim((string)$regfis);
        $porRegimen = in_array($reg, self::REGIMEN_MORAL, true) ? 'moral'
            : (in_array($reg, self::REGIMEN_FISICA, true) ? 'fisica'
            : (in_array($reg, self::REGIMEN_AMBOS, true) ? $porRfc : null));

        // Derecho público y "otro" no se pueden deducir de ControlGas
        if (in_array($tipoExpediente, ['derecho_publico', 'otro'], true)) {
            return ['tipo' => $tipoExpediente, 'origen' => 'tg', 'nota' => ''];
        }
        if ($porRegimen !== null) {
            $notas = [];
            if ($porRegimen !== $porRfc) {
                $notas[] = "el régimen $reg no corresponde con el RFC";
            }
            if ($tipoExpediente !== null && $tipoExpediente !== $porRegimen) {
                $notas[] = 'el expediente en TG dice otra cosa';
            }
            return ['tipo' => $porRegimen, 'origen' => 'cg', 'nota' => implode('; ', $notas)];
        }
        return $tipoExpediente !== null
            ? ['tipo' => $tipoExpediente, 'origen' => 'tg', 'nota' => '']
            : ['tipo' => $porRfc, 'origen' => 'rfc', 'nota' => ''];
    }

    /** Catálogos UIF tal como vienen en la plantilla oficial de tarjetas prepagadas (SPPLD). */
    public const INSTRUMENTOS = [
        1 => 'Efectivo', 2 => 'Tarjeta de Crédito', 3 => 'Tarjeta de Debito', 4 => 'Tarjeta de Prepago',
        5 => 'Cheque Nominativo', 6 => 'Cheque de Caja', 7 => 'Cheques de Viajero', 8 => 'Transferencia Interbancaria',
        9 => 'Transferencia Misma Institución', 10 => 'Transferencia Internacional', 11 => 'Orden de Pago', 12 => 'Giro',
        13 => 'Oro o Platino Amonedados', 14 => 'Plata Amonedada',
    ];
    public const MONEDAS = [1 => 'Peso mexicano', 2 => 'Dólar estadounidense', 3 => 'Euro'];
    public const MAX_PAGOS = 20;

    /**
     * Datos de liquidación de una operación. Una lista vacía significa borrar la captura.
     * @return array<int,array{fecha_pago:string,instrumento:int,moneda:int,monto:float}>
     * @throws InvalidArgumentException
     */
    public static function validarLiquidacion(array $pagos, DateTimeImmutable $hoy): array
    {
        if (count($pagos) > self::MAX_PAGOS) {
            throw new InvalidArgumentException('Demasiados pagos para una operación');
        }
        $limpios = [];
        foreach (array_values($pagos) as $i => $p) {
            $n = 'Pago ' . ($i + 1) . ': ';
            $fecha = is_array($p) && is_string($p['fecha_pago'] ?? null) ? $p['fecha_pago'] : '';
            $d = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha) {
                throw new InvalidArgumentException($n . 'fecha de pago inválida');
            }
            if ($fecha > $hoy->format('Y-m-d')) {
                throw new InvalidArgumentException($n . 'la fecha no puede ser posterior a hoy');
            }
            $instrumento = filter_var($p['instrumento'] ?? null, FILTER_VALIDATE_INT);
            if ($instrumento === false || !isset(self::INSTRUMENTOS[$instrumento])) {
                throw new InvalidArgumentException($n . 'elige el instrumento monetario');
            }
            $moneda = filter_var($p['moneda'] ?? null, FILTER_VALIDATE_INT);
            if ($moneda === false || !isset(self::MONEDAS[$moneda])) {
                throw new InvalidArgumentException($n . 'moneda inválida');
            }
            $monto = is_numeric($p['monto'] ?? null) ? round((float)$p['monto'], 2) : 0.0;
            if ($monto <= 0 || $monto > 999999999999.99) {
                throw new InvalidArgumentException($n . 'monto inválido');
            }
            $limpios[] = ['fecha_pago' => $fecha, 'instrumento' => $instrumento, 'moneda' => $moneda, 'monto' => $monto];
        }
        return $limpios;
    }

    /** Estatus del aviso según lo capturado en Control de avisos. */
    public static function estatusAviso(?array $c): string
    {
        if (trim((string)($c['folio_acuse'] ?? '')) !== '') {
            return 'presentado';
        }
        return trim((string)($c['fecha_envio'] ?? '')) !== '' ? 'enviado' : 'pendiente';
    }

    /**
     * Documentos que no se le piden a este expediente, con el porqué. Persona física (RCG Anexo 3):
     * la CSF vigente cubre CURP/cédula y domicilio; el comprobante tampoco se pide si el domicilio
     * es el de la identificación.
     * @return array<string,string> codigo => motivo
     */
    public static function documentosNoAplican(array $expediente, array $docsVigentes, DateTimeImmutable $hoy): array
    {
        $tipo = (string)($expediente['tipo_persona'] ?? '');
        $no = [];
        if (!empty($expediente['poderes_en_acta'])) {
            $no['poderes'] = 'Los poderes constan en el acta';
        }
        if ($tipo !== 'fisica') {
            return $no;
        }
        $csf = $docsVigentes['constancia_situacion_fiscal'] ?? null;
        if ($csf !== null && (string)self::venceDocumento($csf) >= $hoy->format('Y-m-d')) {
            $no['curp_o_cedula'] = 'Lo cubre la CSF';
            $no['comprobante_domicilio'] = 'Lo cubre la CSF';
        } elseif (!empty($expediente['domicilio_coincide_id'])) {
            $no['comprobante_domicilio'] = 'El domicilio es el de la identificación';
        }
        return $no;
    }

    /**
     * Estado del expediente de un RFC.
     *
     * @param ?array<string,mixed> $expediente fila de pld_expedientes (null = no existe)
     * @param array<int,array<string,mixed>> $catalogo filas codigo, nombre, aplica_a, obligatorio
     * @param array<string,array<string,mixed>> $docsVigentes codigo => [subido_at, fecha_vencimiento]
     * @return array{estado:string,faltan:string[],por_actualizar:string[],datos_faltantes:string[],id_vencida:bool,no_aplica:array<string,string>}
     */
    public static function estadoExpediente(?array $expediente, array $catalogo, array $docsVigentes, DateTimeImmutable $hoy): array
    {
        $vacio = ['faltan' => [], 'por_actualizar' => [], 'datos_faltantes' => [], 'id_vencida' => false, 'no_aplica' => []];
        if ($expediente === null) {
            return ['estado' => 'sin_expediente'] + $vacio;
        }
        $tipo = (string)($expediente['tipo_persona'] ?? '');
        if ($tipo === 'otro') {
            return ['estado' => 'gestionado_fuera'] + $vacio;
        }

        $noAplica = self::documentosNoAplican($expediente, $docsVigentes, $hoy);
        $faltan = [];
        $porActualizar = [];

        foreach ($catalogo as $doc) {
            if ($doc['aplica_a'] !== $tipo || empty($doc['obligatorio'])) {
                continue;
            }
            $codigo = (string)$doc['codigo'];
            if (isset($noAplica[$codigo])) {
                continue;
            }
            if (!isset($docsVigentes[$codigo])) {
                $faltan[] = $codigo;
                continue;
            }
            $vence = self::venceDocumento($docsVigentes[$codigo]);
            if ($vence !== null && $vence < $hoy->format('Y-m-d')) {
                $porActualizar[] = $codigo;
            }
        }

        $datosFaltantes = [];
        if ($tipo === 'moral') {
            foreach (self::DATOS_MORAL as $campo) {
                if (trim((string)($expediente[$campo] ?? '')) === '') {
                    $datosFaltantes[] = $campo;
                }
            }
        }

        // Identificación vencida hace 2 años o más: dato del expediente (solo moral) o fecha del documento de identificación vigente
        $fechasId = [];
        if ($tipo === 'moral') {
            $fechasId[] = (string)($expediente['id_vencimiento'] ?? '');
        }
        foreach ($catalogo as $doc) {
            $codigo = (string)$doc['codigo'];
            if ($doc['aplica_a'] === $tipo && in_array($codigo, self::DOCS_IDENTIFICACION, true) && isset($docsVigentes[$codigo])) {
                $fechasId[] = (string)($docsVigentes[$codigo]['fecha_vencimiento'] ?? '');
            }
        }
        $idVencida = false;
        foreach ($fechasId as $venc) {
            if (trim($venc) !== '' && (new DateTimeImmutable($venc))->modify('+' . self::ANIOS_ID_VENCIDA . ' years') <= $hoy->setTime(0, 0)) {
                $idVencida = true;
            }
        }

        $estado = ($faltan || $datosFaltantes || $idVencida) ? 'incompleto' : ($porActualizar ? 'por_actualizar' : 'completo');
        return [
            'estado' => $estado,
            'faltan' => $faltan,
            'por_actualizar' => $porActualizar,
            'datos_faltantes' => $datosFaltantes,
            'id_vencida' => $idVencida,
            'no_aplica' => $noAplica,
        ];
    }
}

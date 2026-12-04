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

    /** Meses desde la carga tras los cuales un documento pide actualización. */
    public const MESES_ACTUALIZACION = 12;

    /** Años de vencida a partir de los cuales la identificación ya no sirve. */
    public const ANIOS_ID_VENCIDA = 2;

    /** Documentos que no se alertan por antigüedad anual (los rige su propia vigencia de 3 meses). */
    private const SIN_ALERTA_ANUAL = ['comprobante_domicilio'];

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
     * Deja solo operaciones >= umbral (sin cuentas de prueba) y las agrupa por RFC normalizado.
     *
     * @param array<int,array<string,mixed>> $ops filas rfc, codcli, cliente, fecha, codgas, tip, nro, uuid, monto
     * @return array<int,array<string,mixed>> ordenado por 'mayor' desc
     */
    public static function agruparOperaciones(array $ops, float $umbral): array
    {
        $porRfc = [];
        foreach ($ops as $op) {
            $monto = round((float)$op['monto'], 2);
            if ($monto < round($umbral, 2) || in_array((int)$op['codcli'], self::CODCLI_PRUEBA, true)) {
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
                'rfc_valido' => self::rfcValido((string)$rfc),
                'rfc_generico' => self::rfcGenerico((string)$rfc),
                'operaciones' => $lista,
            ];
        }
        usort($filas, fn($a, $b) => $b['mayor'] <=> $a['mayor']);
        return $filas;
    }

    /**
     * Estado del expediente de un RFC.
     *
     * @param ?array<string,mixed> $expediente fila de pld_expedientes (null = no existe)
     * @param array<int,array<string,mixed>> $catalogo filas codigo, nombre, aplica_a, obligatorio
     * @param array<string,array<string,mixed>> $docsVigentes codigo => [subido_at, fecha_vencimiento]
     * @return array{estado:string,faltan:string[],por_actualizar:string[],datos_faltantes:string[],id_vencida:bool}
     */
    public static function estadoExpediente(?array $expediente, array $catalogo, array $docsVigentes, DateTimeImmutable $hoy): array
    {
        $vacio = ['faltan' => [], 'por_actualizar' => [], 'datos_faltantes' => [], 'id_vencida' => false];
        if ($expediente === null) {
            return ['estado' => 'sin_expediente'] + $vacio;
        }
        $tipo = (string)($expediente['tipo_persona'] ?? '');
        if ($tipo === 'otro') {
            return ['estado' => 'gestionado_fuera'] + $vacio;
        }

        $poderesEnActa = !empty($expediente['poderes_en_acta']);
        $faltan = [];
        $porActualizar = [];
        $limite = $hoy->setTime(0, 0)->modify('-' . self::MESES_ACTUALIZACION . ' months');

        foreach ($catalogo as $doc) {
            if ($doc['aplica_a'] !== $tipo || empty($doc['obligatorio'])) {
                continue;
            }
            $codigo = (string)$doc['codigo'];
            if ($codigo === 'poderes' && $poderesEnActa) {
                continue;
            }
            if (!isset($docsVigentes[$codigo])) {
                $faltan[] = $codigo;
                continue;
            }
            if (in_array($codigo, self::SIN_ALERTA_ANUAL, true)) {
                continue;
            }
            $subido = (new DateTimeImmutable((string)$docsVigentes[$codigo]['subido_at']))->setTime(0, 0);
            if ($subido <= $limite) {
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
        ];
    }
}

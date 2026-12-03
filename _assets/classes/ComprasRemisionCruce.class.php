<?php
/**
 * Cruce remisión (leída del correo de la estación) <-> factura de combustible del registro de compras.
 * Sin acceso a BD: recibe la factura y las remisiones candidatas y decide.
 *
 * Llave por proveedor (medida en factura vs remisión, 2026-12-01):
 *   Tesoro / Premier / AEMSA: BOL en FacturasRecibidas.Remision (solo dígitos) + misma estación.
 *   MGC: RP de Pemex (único, sin estación) y, si no, pedido + misma estación.
 *   Petrotal: no aplica (su Remision es el permiso del proveedor).
 *
 * Diseño: docs/superpowers/specs/2026-12-01-compras-remisiones-r3-cruce-design.md
 * Prueba: php tests/ComprasRemisionCruceTest.php
 */
class ComprasRemisionCruce
{
    public const RFC_MGC      = 'MME141110IJ9';
    public const RFC_PETROTAL = 'PET180213L66';

    /** Solo estos documentos sirven de llave (no la captura de ControlGas ni la tira de la estación). */
    private const TIPOS_VALIDOS   = ['carta_porte_pemex', 'remision_proveedor'];
    private const ESTADOS_VALIDOS = ['leida', 'por_revisar'];
    private const PRIORIDAD_TIPO  = ['carta_porte_pemex' => 0, 'remision_proveedor' => 1];

    /** Solo dígitos (5 a 12) de un BOL; null si trae "/" (RP completo, permiso) o no cumple. 'RP-1270652' => '1270652'. */
    public static function normalizarBol(?string $v): ?string
    {
        $v = trim((string)$v);
        if ($v === '' || strpos($v, '/') !== false) {
            return null;
        }
        $d = preg_replace('/\D/', '', $v);
        $n = strlen($d);
        return ($n >= 5 && $n <= 12) ? $d : null;
    }

    /**
     * RP de Pemex como llave "TAD-dd/mm/aaaa-consecutivo". El segmento del medio (65750) se ignora a propósito:
     * el OCR lo lee mal y no distingue la entrega (TAD + fecha + consecutivo sí).
     */
    public static function normalizarRp(?string $v): ?string
    {
        if (!preg_match('/(\d{3})\s*-\s*\d+\s*-\s*(\d{1,2})\s*\/\s*(\d{1,2})\s*\/\s*(\d{4})\s*-\s*(\d+)/', (string)$v, $m)) {
            return null;
        }
        return sprintf('%s-%02d/%02d/%s-%s', $m[1], (int)$m[2], (int)$m[3], $m[4], $m[5]);
    }

    /** Consecutivo final de un RP ("1267929" de RP-612-65750-21/11/2026-1267929), con el largo de un BOL (5 a 12); null si no es RP. */
    public static function consecutivoRp(?string $v): ?string
    {
        $rp = self::normalizarRp($v);
        if ($rp === null) {
            return null;
        }
        $c = substr($rp, strrpos($rp, '-') + 1);
        return self::normalizarBol($c);
    }

    /** Pedido Pemex: solo dígitos (4 a 8) o null. */
    private static function normalizarPedido(?string $v): ?string
    {
        $d = preg_replace('/\D/', '', (string)$v);
        $n = strlen($d);
        return ($n >= 4 && $n <= 8) ? $d : null;
    }

    /**
     * @param array $factura   proveedor_rfc, remision, no_pedido, est_codgas
     * @param array $remisiones filas de compras_remisiones: id, codgas, tipo, estado, bol, bol_candidatos (coma),
     *                          bol_asunto, pedido, remision_rp, correo_fecha (+ lo que se quiera mostrar)
     * @return array ['estado' => ligada|varias|ninguna|sin_llave|no_aplica, 'remision' => ?array, 'candidatas' => int,
     *                'por' => exacta|candidato|rp|pedido|null, 'ids' => int[]]
     *         sin_llave = la factura no trae nada con qué cruzar (no es falta de remisión: no genera aviso).
     *         por = rp_bol (MGC): el consecutivo del RP de la factura es el BOL de la remisión de la misma estación.
     *         por = 'candidato' cuando solo se ligó porque el correo lista ese BOL: no se deben copiar los datos de esa remisión.
     *         ids = todas las remisiones que reclama esta factura (sirve para saber cuáles quedan sin factura).
     */
    public static function cruzar(array $factura, array $remisiones): array
    {
        $vacio = ['estado' => 'ninguna', 'remision' => null, 'candidatas' => 0, 'por' => null, 'ids' => []];
        $rfc   = (string)($factura['proveedor_rfc'] ?? '');
        if ($rfc === self::RFC_PETROTAL) {
            return ['estado' => 'no_aplica'] + $vacio;
        }

        $est = isset($factura['est_codgas']) && $factura['est_codgas'] !== '' ? (int)$factura['est_codgas'] : null;
        $mgc = $rfc === self::RFC_MGC;
        if (!self::tieneLlave($factura, $mgc, $est)) {
            return ['estado' => 'sin_llave'] + $vacio;
        }

        $validas = array_values(array_filter($remisiones, fn($r) =>
            in_array($r['tipo'] ?? '', self::TIPOS_VALIDOS, true) && in_array($r['estado'] ?? '', self::ESTADOS_VALIDOS, true)));
        [$coinciden, $por] = $mgc ? self::coincidenMgc($factura, $validas, $est) : self::coincidenPorBol($factura, $validas, $est);
        if (!$coinciden) {
            return $vacio;
        }

        // Una remisión = un BOL primario. Archivos del mismo correo (carta porte + remisión del proveedor) comparten BOL
        // o no traen (null, no cuenta); BOL primarios distintos = más de una candidata: no se adivina.
        $bols = [];
        foreach ($coinciden as $r) {
            $b = self::normalizarBol($r['bol'] ?? null);
            if ($b !== null) {
                $bols[$b] = true;
            }
        }
        $candidatas = max(1, count($bols));
        if (count($bols) > 1) {
            return ['estado' => 'varias', 'candidatas' => $candidatas] + $vacio;
        }

        usort($coinciden, fn($a, $b) =>
            [self::PRIORIDAD_TIPO[$a['tipo']] ?? 9, $b['correo_fecha'] ?? ''] <=> [self::PRIORIDAD_TIPO[$b['tipo']] ?? 9, $a['correo_fecha'] ?? '']);
        $ids = array_map(fn($r) => (int)$r['id'], $coinciden);
        sort($ids);
        return ['estado' => 'ligada', 'remision' => $coinciden[0], 'candidatas' => $candidatas, 'por' => $por, 'ids' => $ids];
    }

    /**
     * Aviso «factura sin remisión»: solo si la factura tenía llave y no apareció remisión, ya pasaron $dias desde la descarga
     * y la descarga es posterior al arranque de la lectura de remisiones (antes no hay remisiones que cruzar).
     */
    public static function avisoSinRemision(string $estado, string $fechaDescarga, string $hoy, int $dias, string $inicio): bool
    {
        return $estado === 'ninguna'
            && $fechaDescarga >= $inicio
            && $fechaDescarga <= date('Y-m-d', strtotime($hoy . " -$dias days"));
    }

    private static function tieneLlave(array $factura, bool $mgc, ?int $est): bool
    {
        if ($mgc) {
            return self::normalizarRp($factura['remision'] ?? null) !== null
                || ($est !== null && self::normalizarPedido($factura['no_pedido'] ?? null) !== null);
        }
        return $est !== null && self::normalizarBol($factura['remision'] ?? null) !== null;
    }

    /** @return array [coincidencias, por] */
    private static function coincidenPorBol(array $factura, array $validas, ?int $est): array
    {
        $bol = self::normalizarBol($factura['remision'] ?? null);
        $deLaEstacion = array_values(array_filter($validas, fn($r) => (int)($r['codgas'] ?? 0) === $est));
        // Un correo con dos BOL lista el del otro como candidato: manda el BOL primario exacto y solo si no hay se usan los candidatos.
        $exactas = array_values(array_filter($deLaEstacion, fn($r) => self::normalizarBol($r['bol'] ?? null) === $bol));
        if ($exactas) {
            return [$exactas, 'exacta'];
        }
        $porCandidato = array_values(array_filter($deLaEstacion, function ($r) use ($bol) {
            $llaves = [self::normalizarBol($r['bol_asunto'] ?? null)];
            foreach (explode(',', (string)($r['bol_candidatos'] ?? '')) as $c) {
                $llaves[] = self::normalizarBol($c);
            }
            return in_array($bol, $llaves, true);
        }));
        return [$porCandidato, 'candidato'];
    }

    /** @return array [coincidencias, por] */
    private static function coincidenMgc(array $factura, array $validas, ?int $est): array
    {
        $rp = self::normalizarRp($factura['remision'] ?? null);
        if ($rp !== null) {
            $porRp = array_values(array_filter($validas, fn($r) => self::normalizarRp($r['remision_rp'] ?? null) === $rp));
            if ($porRp) {
                return [$porRp, 'rp'];
            }
            // En la carta porte de Pemex el BOL es el consecutivo final del RP (RP-612-…-1267929 → BOL 1267929). Sirve cuando
            // el lector no alcanzó a leer el RP completo, pero sí el BOL. Solo en la misma estación (el consecutivo solo no
            // distingue el TAD) y solo con el BOL primario, nunca con los candidatos del asunto.
            $consecutivo = self::consecutivoRp($factura['remision'] ?? null);
            if ($consecutivo !== null && $est !== null) {
                $porBol = array_values(array_filter($validas, fn($r) =>
                    (int)($r['codgas'] ?? 0) === $est && self::normalizarBol($r['bol'] ?? null) === $consecutivo));
                if ($porBol) {
                    return [$porBol, 'rp_bol'];
                }
            }
        }
        $pedido = self::normalizarPedido($factura['no_pedido'] ?? null);
        if ($pedido === null || $est === null) {
            return [[], null];
        }
        return [array_values(array_filter($validas, fn($r) =>
            (int)($r['codgas'] ?? 0) === $est && self::normalizarPedido($r['pedido'] ?? null) === $pedido)), 'pedido'];
    }
}

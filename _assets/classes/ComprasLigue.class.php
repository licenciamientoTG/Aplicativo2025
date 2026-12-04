<?php
/**
 * Planeador del ligue remisión <-> factura del registro de compras. Sin acceso a BD:
 * recibe facturas, remisiones y los enlaces ya guardados y decide qué enlaces nuevos agregar.
 * Las reglas de coincidencia viven solo en ComprasRemisionCruce; aquí se decide qué se puede tocar.
 *
 * Modelo: un enlace = (remisión, UUID de la factura). Una factura puede tener varias remisiones (carta porte + remisión del
 * proveedor) y una remisión varias facturas (una pipa facturada en dos facturas con el mismo BOL).
 *
 * Reglas de oro (el automático nunca las rompe):
 *   - No toca enlaces existentes: solo agrega. Nunca quita ni cambia uno.
 *   - Una remisión ligada a mano, o descartada a mano (marca manual_sin), no recibe enlaces automáticos.
 *   - Una factura que un usuario tocó (algún enlace manual o algún par quitado) no recibe enlaces automáticos hasta que se
 *     «devuelva al automático».
 *   - Un par que el usuario quitó (origen 'quitada') no se vuelve a ligar ni cuenta como candidata de esa factura.
 *   - Llaves fuertes (exacta, rp, rp_bol) pueden compartir una remisión entre varias facturas. Las débiles (pedido,
 *     candidato) nunca comparten ni se agregan a una remisión que ya tiene enlaces; si dos facturas la reclaman solo
 *     con llave débil, no se liga a ninguna y la remisión queda marcada 'disputada'.
 *
 * Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md
 * Prueba: php tests/ComprasLigueTest.php
 */
final class ComprasLigue
{
    /** Ventana de fechas del correo respecto a la fecha de la factura (días antes / después). */
    public const VENTANA_ANTES   = 7;
    public const VENTANA_DESPUES = 21;

    /** Marcas de compras_remisiones.LigaMarca que el automático reintenta (la remisión sigue libre). */
    public const MARCAS_REINTENTABLES = ['varias', 'disputada'];

    /** Causas de una remisión sin factura, en el orden en que se muestran en el panel. */
    public const CAUSAS = ['sin_factura', 'varias', 'disputada', 'por_revisar', 'sin_leer', 'otro_documento', 'manual_sin'];

    /** Llaves que pueden compartir una remisión entre varias facturas. */
    private const LLAVES_FUERTES = ['exacta', 'rp', 'rp_bol'];
    private const TIPOS_VALIDOS  = ['carta_porte_pemex', 'remision_proveedor'];

    /**
     * @param array $facturas   filas del registro: uuid, fecha (Y-m-d), est_codgas, remision, no_pedido, proveedor_rfc, origen
     * @param array $remisiones filas de compras_remisiones (llaves de ComprasRemisionCruce) + liga_marca (?string)
     * @param array $ligues     enlaces guardados: [['remision_id' => int, 'uuid' => string, 'origen' => string], ...]
     *                          origen: exacta|rp|rp_bol|candidato|pedido (automático), manual, quitada (par bloqueado)
     * @return array ['ligar' => [['uuid','remision_id','origen']], 'varias' => int[], 'disputadas' => int[],
     *                'resumen' => ['facturas_ligadas','remisiones_ligadas','ligues','varias','disputadas']]
     *         varias = ids de remisiones sin enlaces que por sí solas cruzan con una factura con más de una candidata.
     */
    public static function planear(array $facturas, array $remisiones, array $ligues = []): array
    {
        $porRem   = [];  // remision_id => [enlaces vigentes]
        $pares    = [];  // "id|uuid" => true (vigentes y quitados)
        $previas  = [];  // uuid => [remision_id] (automáticos vigentes)
        $manualFac = []; // uuid => true
        $manualRem = []; // remision_id => true
        foreach ($ligues as $l) {
            $id = (int)$l['remision_id'];
            $u  = (string)$l['uuid'];
            $pares["$id|$u"] = true;
            if ($l['origen'] === 'quitada') {
                $manualFac[$u] = true; // el usuario ya tocó esta factura: el automático no le agrega más
                continue;
            }
            $porRem[$id][] = $l;
            if ($l['origen'] === 'manual') {
                $manualFac[$u]  = true;
                $manualRem[$id] = true;
            } else {
                $previas[$u][] = $id;
            }
        }

        $todas       = [];  // id => remisión (para resolver previas fuera de ventana)
        $porEstacion = [];  // codgas => [id => remisión elegible]
        $porRp       = [];  // llave RP => [id => remisión elegible]
        foreach ($remisiones as $r) {
            $id = (int)$r['id'];
            $todas[$id] = $r;
            if (($r['liga_marca'] ?? null) === 'manual_sin' || isset($manualRem[$id])) {
                continue;
            }
            $porEstacion[(int)($r['codgas'] ?? 0)][$id] = $r;
            $rp = ComprasRemisionCruce::normalizarRp($r['remision_rp'] ?? null);
            if ($rp !== null) {
                $porRp[$rp][$id] = $r;
            }
        }

        $reclamos = [];  // remision_id => [[uuid, por], ...]
        $varias   = [];
        foreach ($facturas as $f) {
            $uuid = (string)($f['uuid'] ?? '');
            $fecha = (string)($f['fecha'] ?? '');
            if ($uuid === '' || $fecha === '' || ($f['origen'] ?? 'factura') !== 'factura' || isset($manualFac[$uuid])) {
                continue;
            }
            $desde = date('Y-m-d', strtotime($fecha . ' -' . self::VENTANA_ANTES . ' days'));
            $hasta = date('Y-m-d', strtotime($fecha . ' +' . self::VENTANA_DESPUES . ' days'));

            $est  = isset($f['est_codgas']) && $f['est_codgas'] !== '' ? (int)$f['est_codgas'] : null;
            $pool = $est !== null ? ($porEstacion[$est] ?? []) : [];
            if (($f['proveedor_rfc'] ?? '') === ComprasRemisionCruce::RFC_MGC) {
                $rp = ComprasRemisionCruce::normalizarRp($f['remision'] ?? null);
                if ($rp !== null && isset($porRp[$rp])) {
                    $pool += $porRp[$rp];
                }
            }
            $candidatas = [];
            foreach ($pool as $id => $r) {
                $dia = substr((string)($r['correo_fecha'] ?? ''), 0, 10);
                $quitada = isset($pares["$id|$uuid"]) && !in_array($uuid, array_column($porRem[$id] ?? [], 'uuid'), true);
                if ($dia >= $desde && $dia <= $hasta && !$quitada) {
                    $candidatas[$id] = $r;
                }
            }
            if (!$candidatas) {
                continue;
            }
            $propias = [];
            foreach ($previas[$uuid] ?? [] as $id) {
                if (isset($todas[$id])) {
                    $propias[$id] = $todas[$id];
                }
            }

            $cruce = ComprasRemisionCruce::cruzar($f, array_values($propias + $candidatas));
            if ($cruce['estado'] === 'ligada') {
                foreach ($cruce['ids'] as $id) {
                    if (isset($candidatas[$id]) && !isset($pares["$id|$uuid"])) {
                        $reclamos[$id][] = [$uuid, (string)$cruce['por']];
                    }
                }
            } elseif ($cruce['estado'] === 'varias') {
                foreach ($candidatas as $id => $r) {
                    if (empty($porRem[$id]) && ComprasRemisionCruce::cruzar($f, [$r])['estado'] === 'ligada') {
                        $varias[$id] = true;
                    }
                }
            }
        }

        $ligar = [];
        $disputadas = [];
        ksort($reclamos);
        foreach ($reclamos as $id => $claims) {
            $fuertes = array_values(array_filter($claims, fn($c) => in_array($c[1], self::LLAVES_FUERTES, true)));
            if ($fuertes) {
                $vistos = [];
                foreach ($fuertes as [$u, $por]) {
                    if (!isset($vistos[$u])) {
                        $vistos[$u] = true;
                        $ligar[] = ['uuid' => $u, 'remision_id' => $id, 'origen' => $por];
                    }
                }
                continue;
            }
            if (!empty($porRem[$id])) {
                continue; // solo hay llave débil y la remisión ya tiene facturas: no se agrega
            }
            $uuids = array_values(array_unique(array_column($claims, 0)));
            if (count($uuids) > 1) {
                $disputadas[] = $id;
                continue;
            }
            $ligar[] = ['uuid' => $uuids[0], 'remision_id' => $id, 'origen' => $claims[0][1]];
        }
        $reclamadas = array_flip(array_keys($reclamos));
        $variasIds = array_values(array_filter(array_keys($varias), fn($id) => !isset($reclamadas[$id])));
        sort($variasIds);

        return [
            'ligar'      => $ligar,
            'varias'     => $variasIds,
            'disputadas' => $disputadas,
            'resumen'    => [
                'facturas_ligadas'   => count(array_unique(array_column($ligar, 'uuid'))),
                'remisiones_ligadas' => count(array_unique(array_column($ligar, 'remision_id'))),
                'ligues'             => count($ligar),
                'varias'             => count($variasIds),
                'disputadas'         => count($disputadas),
            ],
        ];
    }

    /**
     * Al guardar el selector de remisiones de una factura: compara las remisiones que tiene ligadas con las que el usuario dejó
     * marcadas. Solo cuenta lo que el selector mostró ($mostrados): un enlace que no salió en la lista (otra estación, otra fecha,
     * lista aún cargando o con error) ni se quita ni se agrega. Los ids se normalizan (enteros positivos en número o texto de
     * dígitos, sin repetir; arreglos y basura se ignoran).
     * @return array ['agregar' => int[], 'quitar' => int[]]
     */
    public static function diferenciaManual(array $actuales, array $deseados, array $mostrados): array
    {
        $norm = fn(array $v) => array_values(array_unique(array_filter(
            array_map(fn($i) => (is_int($i) || (is_string($i) && ctype_digit($i))) ? (int)$i : 0, $v), fn($i) => $i > 0)));
        $a = $norm($actuales);
        $m = $norm($mostrados);
        $d = array_values(array_intersect($norm($deseados), $m));
        return ['agregar' => array_values(array_diff($d, $a)), 'quitar' => array_values(array_diff(array_intersect($a, $m), $d))];
    }

    /**
     * De las remisiones ligadas a una factura (filas de ComprasLigueModel::ligadasPorUuid) elige la que se muestra:
     * primero las ligadas a mano, luego las de llave fuerte (exacta, rp, rp_bol) antes que las débiles (pedido, candidato),
     * luego carta porte antes que remisión del proveedor y por último el correo más reciente.
     * @return array|null ['principal' => fila, 'origen' => string, 'manual' => bool, 'ids' => int[]] o null si no hay filas
     */
    public static function resumirEnlaces(array $filas): ?array
    {
        if (!$filas) {
            return null;
        }
        $prio  = ['carta_porte_pemex' => 0, 'remision_proveedor' => 1];
        $clave = fn($f) => [
            ($f['origen'] ?? '') === 'manual' ? 0 : (in_array($f['origen'] ?? '', self::LLAVES_FUERTES, true) ? 1 : 2),
            $prio[$f['tipo'] ?? ''] ?? 9,
        ];
        usort($filas, fn($a, $b) => array_merge($clave($a), [$b['correo_fecha'] ?? '']) <=> array_merge($clave($b), [$a['correo_fecha'] ?? '']));
        $ids = array_map(fn($f) => (int)$f['id'], $filas);
        sort($ids);
        return [
            'principal' => $filas[0],
            'origen'    => (string)($filas[0]['origen'] ?? ''),
            'manual'    => in_array('manual', array_column($filas, 'origen'), true),
            'ids'       => $ids,
        ];
    }

    /**
     * Estado de una factura sin remisión ligada (para la pantalla cuando se lee lo guardado):
     * no_aplica (Petrotal) | sin_llave (no trae con qué cruzar) | ninguna.
     */
    public static function estadoSinLigue(array $factura): string
    {
        return ComprasRemisionCruce::cruzar($factura, [])['estado'];
    }

    /**
     * Estado de una factura SIN enlaces guardados, mirando las remisiones marcadas varias/disputada: si alguna cruzaría con ella
     * (misma estación o RP completo de MGC, dentro de la ventana de fechas) la factura es 'varias' (ambigua: la remisión sí llegó) en
     * lugar de 'ninguna'. Sin ambiguas, igual que estadoSinLigue.
     * @param array $ambiguas remisiones con liga_marca varias/disputada (llaves de ComprasRemisionCruce)
     */
    public static function estadoSinEnlace(array $factura, array $ambiguas): string
    {
        $estado = self::estadoSinLigue($factura);
        if ($estado !== 'ninguna' || !$ambiguas) {
            return $estado;
        }
        $fecha = (string)($factura['fecha'] ?? '');
        if ($fecha === '') {
            return $estado;
        }
        $desde = date('Y-m-d', strtotime($fecha . ' -' . self::VENTANA_ANTES . ' days'));
        $hasta = date('Y-m-d', strtotime($fecha . ' +' . self::VENTANA_DESPUES . ' days'));
        $est   = isset($factura['est_codgas']) && $factura['est_codgas'] !== '' ? (int)$factura['est_codgas'] : null;
        $rp    = ($factura['proveedor_rfc'] ?? '') === ComprasRemisionCruce::RFC_MGC ? ComprasRemisionCruce::normalizarRp($factura['remision'] ?? null) : null;
        $pool  = array_values(array_filter($ambiguas, function ($r) use ($est, $rp, $desde, $hasta) {
            $dia = substr((string)($r['correo_fecha'] ?? ''), 0, 10);
            $aqui = ($est !== null && (int)($r['codgas'] ?? 0) === $est)
                || ($rp !== null && ComprasRemisionCruce::normalizarRp($r['remision_rp'] ?? null) === $rp);
            return $aqui && $dia >= $desde && $dia <= $hasta;
        }));
        return ($pool && in_array(ComprasRemisionCruce::cruzar($factura, $pool)['estado'], ['ligada', 'varias'], true)) ? 'varias' : $estado;
    }

    /**
     * Por qué una remisión sin factura sigue sin ligar (panel «Remisiones por ligar»):
     * manual_sin | disputada | varias | sin_leer | por_revisar | otro_documento | sin_factura
     */
    public static function causa(array $r): string
    {
        $liga = (string)($r['liga_marca'] ?? '');
        if (in_array($liga, ['manual_sin', 'disputada', 'varias'], true)) {
            return $liga;
        }
        $estado = (string)($r['estado'] ?? '');
        if ($estado === 'sin_leer') {
            return 'sin_leer';
        }
        if ($estado === 'por_revisar') {
            return 'por_revisar';
        }
        if (!in_array((string)($r['tipo'] ?? ''), self::TIPOS_VALIDOS, true)) {
            return 'otro_documento';
        }
        return 'sin_factura';
    }
}

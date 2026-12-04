<?php
/**
 * Planeador del ligue remisión <-> factura del registro de compras. Sin acceso a BD:
 * recibe facturas y remisiones (con su ligue actual) y decide qué remisión libre se liga a qué factura.
 * Las reglas de coincidencia viven solo en ComprasRemisionCruce; aquí se decide qué se puede tocar.
 *
 * Reglas de oro (el automático nunca las rompe):
 *   - Solo toma remisiones LIBRES: sin uuid_factura y liga_origen en null, 'varias' o 'disputada'.
 *     Lo ligado, 'manual' y 'manual_sin' no se toca.
 *   - Una factura con alguna remisión ligada a mano no recibe nada automático.
 *   - Si dos facturas reclaman la misma remisión libre, no se liga a ninguna (queda 'disputada').
 *   - Si una factura ya tiene remisiones ligadas, estas cuentan en el cruce: una libre con otro BOL no se agrega.
 *
 * Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md
 * Prueba: php tests/ComprasLigueTest.php
 */
final class ComprasLigue
{
    /** Ventana de fechas del correo respecto a la fecha de la factura (días antes / después). */
    public const VENTANA_ANTES   = 7;
    public const VENTANA_DESPUES = 21;

    /** Marcas de LigaOrigen que el automático reintenta (la remisión sigue libre). */
    public const MARCAS_REINTENTABLES = ['varias', 'disputada'];

    private const TIPOS_VALIDOS = ['carta_porte_pemex', 'remision_proveedor'];

    /**
     * @param array $facturas   filas del registro: uuid, fecha (Y-m-d), est_codgas, remision, no_pedido, proveedor_rfc, origen
     * @param array $remisiones filas de compras_remisiones (llaves de ComprasRemisionCruce) + uuid_factura, liga_origen
     * @return array ['ligar' => [['uuid','remision_id','origen']], 'varias' => int[], 'disputadas' => int[],
     *                'resumen' => ['facturas_ligadas','remisiones_ligadas','varias','disputadas']]
     *         varias = ids de remisiones que por sí solas cruzan con una factura que tiene más de una candidata.
     */
    public static function planear(array $facturas, array $remisiones): array
    {
        $libres     = [];   // id => remisión libre
        $porEstacion = [];  // codgas => [id => remisión libre]
        $porRp      = [];   // llave RP => [id => remisión libre]
        $deFactura  = [];   // uuid => remisiones ya ligadas a esa factura
        $manuales   = [];   // uuid => true (alguna remisión ligada a mano)

        foreach ($remisiones as $r) {
            $uuid = (string)($r['uuid_factura'] ?? '');
            $liga = $r['liga_origen'] ?? null;
            if ($uuid !== '') {
                $deFactura[$uuid][] = $r;
                if ($liga === 'manual') {
                    $manuales[$uuid] = true;
                }
                continue;
            }
            if ($liga !== null && $liga !== '' && !in_array($liga, self::MARCAS_REINTENTABLES, true)) {
                continue; // manual_sin u otra marca definitiva
            }
            $id = (int)$r['id'];
            $libres[$id] = $r;
            $porEstacion[(int)($r['codgas'] ?? 0)][$id] = $r;
            $rp = ComprasRemisionCruce::normalizarRp($r['remision_rp'] ?? null);
            if ($rp !== null) {
                $porRp[$rp][$id] = $r;
            }
        }

        $reclamos = [];  // remision_id => [[uuid, origen], ...]
        $varias   = [];
        $facturasLigadas = [];

        foreach ($facturas as $f) {
            $uuid = (string)($f['uuid'] ?? '');
            if ($uuid === '' || ($f['origen'] ?? 'factura') !== 'factura' || isset($manuales[$uuid])) {
                continue;
            }
            $fecha = (string)($f['fecha'] ?? '');
            if ($fecha === '') {
                continue;
            }
            $desde = date('Y-m-d', strtotime($fecha . ' -' . self::VENTANA_ANTES . ' days'));
            $hasta = date('Y-m-d', strtotime($fecha . ' +' . self::VENTANA_DESPUES . ' days'));

            $est = isset($f['est_codgas']) && $f['est_codgas'] !== '' ? (int)$f['est_codgas'] : null;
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
                if ($dia >= $desde && $dia <= $hasta) {
                    $candidatas[$id] = $r;
                }
            }
            $previas = $deFactura[$uuid] ?? [];
            if (!$candidatas) {
                continue;
            }

            $cruce = ComprasRemisionCruce::cruzar($f, array_merge($previas, array_values($candidatas)));
            if ($cruce['estado'] === 'ligada') {
                $nuevas = false;
                foreach ($cruce['ids'] as $id) {
                    if (isset($candidatas[$id])) {
                        $reclamos[$id][] = [$uuid, (string)$cruce['por']];
                        $nuevas = true;
                    }
                }
                if ($nuevas) {
                    $facturasLigadas[$uuid] = true;
                }
            } elseif ($cruce['estado'] === 'varias') {
                foreach ($candidatas as $id => $r) {
                    if (ComprasRemisionCruce::cruzar($f, [$r])['estado'] === 'ligada') {
                        $varias[$id] = true;
                    }
                }
            }
        }

        $ligar = [];
        $disputadas = [];
        ksort($reclamos);
        foreach ($reclamos as $id => $claims) {
            $uuids = array_unique(array_column($claims, 0));
            if (count($uuids) > 1) {
                $disputadas[] = $id;
                continue;
            }
            $ligar[] = ['uuid' => $claims[0][0], 'remision_id' => $id, 'origen' => $claims[0][1]];
        }
        $reclamadas = array_flip(array_keys($reclamos));
        $variasIds = array_values(array_filter(array_keys($varias), fn($id) => !isset($reclamadas[$id])));
        sort($variasIds);

        // Facturas realmente ligadas = las que conservan al menos una remisión nueva
        $conLigue = array_unique(array_column($ligar, 'uuid'));
        return [
            'ligar'      => $ligar,
            'varias'     => $variasIds,
            'disputadas' => $disputadas,
            'resumen'    => [
                'facturas_ligadas'   => count($conLigue),
                'remisiones_ligadas' => count($ligar),
                'varias'             => count($variasIds),
                'disputadas'         => count($disputadas),
            ],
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
     * Por qué una remisión sin factura sigue sin ligar (panel «Remisiones por ligar»):
     * manual_sin | disputada | varias | sin_leer | por_revisar | otro_documento | sin_factura
     */
    public static function causa(array $r): string
    {
        $liga = (string)($r['liga_origen'] ?? '');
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

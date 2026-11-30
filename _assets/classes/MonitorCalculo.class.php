<?php

/**
 * Lógica pura del monitor de tanques (sin base de datos ni globales):
 * fondo por tanque, agrupación por producto, DTE (días de autonomía) y nivel.
 * Probada en tests/MonitorCalculoTest.php.
 */
class MonitorCalculo
{
    /** Fondeo (litros) cuando el tanque no tiene un fondo válido configurado. */
    public const FONDEO_DEFAULT = 3000.0;

    /** Un fondo configurado mayor a este porcentaje de la capacidad máxima se considera dato basura. */
    public const FONDO_MAX_PCT = 0.15;

    /** Límites de DTE (días): urgente, atender y revisar (inclusivos). */
    public const DTE_URGENTE = 2.5;
    public const DTE_ATENDER = 4.0;
    public const DTE_REVISAR = 7.0;

    /**
     * Autonomía simulada: ventana de perfil (días terminando ayer), mínimo de observaciones por
     * día de la semana, mínimo de días con dato en la ventana y tope de la simulación.
     */
    public const AUT_DIAS_VENTANA = 42;
    public const AUT_MIN_OBS_DOW = 3;
    public const AUT_MIN_DIAS = 14;
    public const AUT_TOPE_DIAS = 14;

    /** Niveles de peor a mejor. */
    public const ORDEN = ['CRITICO', 'URGENTE', 'ATENDER', 'REVISAR', 'OPTIMO'];

    /** Diesel, Premium o Regular; si no se reconoce, el nombre tal cual ('Otro' si viene vacío). */
    public static function familiaProducto(string $nombre): string
    {
        $n = mb_strtolower($nombre);
        if (str_contains($n, 'diesel')) {
            return 'Diesel';
        }
        if (str_contains($n, 'premium') || str_contains($n, 'super')) {
            return 'Premium';
        }
        if (str_contains($n, 'regular') || str_contains($n, 'magna') || str_contains($n, 'maxima')) {
            return 'Regular';
        }
        return $nombre !== '' ? $nombre : 'Otro';
    }

    /** Fondo configurado si es válido (>0 y ≤ 15% de la capacidad máxima); si no, el default. */
    public static function fondoTanque(?float $capfon, float $capmax): float
    {
        if ($capfon !== null && $capfon > 0 && $capfon <= $capmax * self::FONDO_MAX_PCT) {
            return $capfon;
        }
        return self::FONDEO_DEFAULT;
    }

    /** Nivel de surtido: CRITICO si no pasa del fondeo; luego por DTE; SIN_DATO si no hay venta. */
    public static function nivel(float $volumen, float $fondeo, ?float $dte): string
    {
        if ($volumen <= $fondeo) {
            return 'CRITICO';
        }
        if ($dte === null) {
            return 'SIN_DATO';
        }
        if ($dte <= self::DTE_URGENTE) {
            return 'URGENTE';
        }
        if ($dte <= self::DTE_ATENDER) {
            return 'ATENDER';
        }
        if ($dte <= self::DTE_REVISAR) {
            return 'REVISAR';
        }
        return 'OPTIMO';
    }

    /**
     * Cruza la telemetría (vw_tank_info) con la configuración (SG12.dbo.Tanques, tank_id = cod).
     *
     * @return array<int, array<string, mixed>>
     */
    public static function normalizarTanques(array $telemetria, array $config): array
    {
        $porCodigo = [];
        foreach ($config as $c) {
            $porCodigo[(int)($c['cod'] ?? 0)] = $c;
        }

        $tanques = [];
        foreach ($telemetria as $t) {
            $id = (int)($t['tank_id'] ?? 0);
            $c = $porCodigo[$id] ?? null;

            $volumen = (float)($t['current_volume'] ?? 0);
            $capOperativa = (float)($t['CapacidadOpe'] ?? 0);
            $capNominal = (float)($t['capmax'] ?? 0);
            $capfon = ($c !== null && isset($c['capfon'])) ? (float)$c['capfon'] : null;
            $fondo = $c !== null ? self::fondoTanque($capfon, $capNominal) : self::FONDEO_DEFAULT;

            $tanques[] = [
                'tank_id' => $id,
                'codigo' => $id,
                'den' => $c !== null ? (string)($c['den'] ?? '') : '',
                'producto' => self::familiaProducto((string)($t['product_name'] ?? '')),
                'volumen' => $volumen,
                'cap_operativa' => $capOperativa,
                'cap_nominal' => $capNominal,
                'fondo' => $fondo,
                'minimo' => $c !== null ? (float)($c['volmin'] ?? 0) : 0.0,
                'util' => max($volumen - $fondo, 0.0),
                'ullage' => max($capOperativa - $volumen, 0.0),
                'porcentaje' => $capOperativa > 0 ? round($volumen / $capOperativa * 100, 1) : null,
                'venta_dia' => isset($t['average_daily_sales']) ? (float)$t['average_daily_sales'] : null,
                'activo' => $c === null || (int)($c['est'] ?? 0) === 0,
            ];
        }
        return $tanques;
    }

    /**
     * Agrupa los tanques activos por familia de producto.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function agruparProductos(array $tanques): array
    {
        $grupos = [];
        foreach ($tanques as $t) {
            if (empty($t['activo'])) {
                continue;
            }
            $familia = (string)$t['producto'];
            if (!isset($grupos[$familia])) {
                $grupos[$familia] = [
                    'producto' => $familia, 'tanques' => 0, 'volumen' => 0.0, 'cap_operativa' => 0.0,
                    'cap_nominal' => 0.0, 'fondeo' => 0.0, 'minimo' => 0.0, 'util' => 0.0, 'ullage' => 0.0,
                    'venta_dia' => null,
                ];
            }
            $g = &$grupos[$familia];
            $g['tanques']++;
            $g['volumen'] += (float)$t['volumen'];
            $g['cap_operativa'] += (float)$t['cap_operativa'];
            $g['cap_nominal'] += (float)$t['cap_nominal'];
            $g['fondeo'] += (float)$t['fondo'];
            $g['minimo'] += (float)$t['minimo'];
            $g['ullage'] += (float)$t['ullage'];
            // La venta diaria es del producto (la telemetría la repite por tanque): MAX, no suma
            if ($t['venta_dia'] !== null) {
                $g['venta_dia'] = max((float)$g['venta_dia'], (float)$t['venta_dia']);
            }
            unset($g);
        }

        foreach ($grupos as &$g) {
            // Utilizable del producto = Σvolumen − Σfondeo (misma base que el nivel CRITICO)
            $g['util'] = max($g['volumen'] - $g['fondeo'], 0.0);
            $dte =($g['venta_dia'] !== null && $g['venta_dia'] > 0) ? $g['util'] / $g['venta_dia'] : null;
            $g['porcentaje'] = $g['cap_operativa'] > 0 ? round($g['volumen'] / $g['cap_operativa'] * 100, 1) : null;
            // El nivel se decide con el DTE sin redondear; el redondeo es solo para mostrar
            $g['nivel'] = self::nivel($g['volumen'], $g['fondeo'], $dte);
            $g['dte'] = $dte !== null ? round($dte, 1) : null;
            $g['bajo_minimo'] = $g['minimo'] > 0 && $g['volumen'] < $g['minimo'];
        }
        unset($g);

        return $grupos;
    }

    /** El peor nivel según ORDEN; ignora SIN_DATO (si no queda ninguno, SIN_DATO). */
    public static function peor(array $niveles): string
    {
        foreach (self::ORDEN as $nivel) {
            if (in_array($nivel, $niveles, true)) {
                return $nivel;
            }
        }
        return 'SIN_DATO';
    }

    /**
     * Venta diaria de una familia de producto: suma por fecha las filas cuyo producto
     * (normalizado con trim + familiaProducto) pertenece a la familia.
     *
     * @param array<int, array{fecha: string, producto: string, litros: float}> $filas
     * @return array<int, array{fecha: string, litros: float}> ordenado por fecha ascendente
     */
    public static function ventasPorFamilia(array $filas, string $familia): array
    {
        $porDia = [];
        foreach ($filas as $f) {
            if (self::familiaProducto(trim((string)($f['producto'] ?? ''))) !== $familia) {
                continue;
            }
            $fecha = (string)$f['fecha'];
            $porDia[$fecha] = ($porDia[$fecha] ?? 0.0) + (float)$f['litros'];
        }
        ksort($porDia);

        $ventas = [];
        foreach ($porDia as $fecha => $litros) {
            $ventas[] = ['fecha' => (string)$fecha, 'litros' => $litros];
        }
        return $ventas;
    }

    /** Mediana de una lista de números (promedio de los dos centrales si es par); null si está vacía. */
    private static function mediana(array $valores): ?float
    {
        $n = count($valores);
        if ($n === 0) {
            return null;
        }
        sort($valores);
        $mitad = intdiv($n, 2);
        return $n % 2 === 1
            ? (float)$valores[$mitad]
            : ((float)$valores[$mitad - 1] + (float)$valores[$mitad]) / 2;
    }

    /** Ventas dentro de la ventana de perfil: [hoy − AUT_DIAS_VENTANA, hoy − 1], en el orden recibido. */
    private static function ventasEnVentana(array $ventas, string $hoy): array
    {
        $h = new DateTimeImmutable($hoy);
        $desde = $h->modify('-' . self::AUT_DIAS_VENTANA . ' days')->format('Y-m-d');
        $hasta = $h->modify('-1 day')->format('Y-m-d');

        return array_values(array_filter(
            $ventas,
            static fn(array $v): bool => $v['fecha'] >= $desde && $v['fecha'] <= $hasta
        ));
    }

    /**
     * Perfil de venta por día de la semana (ISO 1=lunes … 7=domingo): mediana de los últimos
     * AUT_DIAS_VENTANA días terminando ayer. Con menos de AUT_MIN_OBS_DOW observaciones en un
     * día de la semana usa la mediana global de la ventana y lo marca como estimado.
     *
     * `dias_con_dato` = filas de venta dentro de la ventana (cualquier fila, incluso con 0 L).
     *
     * @return array{perfil: array<int, ?float>, estimado: array<int, bool>, dias_con_dato: int, ultimo_dia: ?string, suficiente: bool}
     */
    public static function perfilSemanal(array $ventas, string $hoy): array
    {
        $enVentana = self::ventasEnVentana($ventas, $hoy);

        $porDow = [1 => [], 2 => [], 3 => [], 4 => [], 5 => [], 6 => [], 7 => []];
        $todos = [];
        $ultimo = null;
        foreach ($enVentana as $v) {
            $litros = (float)$v['litros'];
            $porDow[(int)(new DateTimeImmutable($v['fecha']))->format('N')][] = $litros;
            $todos[] = $litros;
            if ($ultimo === null || $v['fecha'] > $ultimo) {
                $ultimo = $v['fecha'];
            }
        }

        $global = self::mediana($todos);
        $perfil = [];
        $estimado = [];
        foreach ($porDow as $dow => $obs) {
            if (count($obs) >= self::AUT_MIN_OBS_DOW) {
                $perfil[$dow] = self::mediana($obs);
                $estimado[$dow] = false;
            } else {
                $perfil[$dow] = $global;
                $estimado[$dow] = $global !== null;
            }
        }

        $diasConDato = count($enVentana);
        return [
            'perfil' => $perfil,
            'estimado' => $estimado,
            'dias_con_dato' => $diasConDato,
            'ultimo_dia' => $ultimo,
            'suficiente' => $diasConDato >= self::AUT_MIN_DIAS && array_sum(array_map('floatval', $perfil)) > 0,
        ];
    }

    /**
     * Simula el consumo del utilizable día por día desde hoy (el día de hoy se descuenta completo),
     * con tope de AUT_TOPE_DIAS. `dias` es fraccionario; `agota` es la fecha en que se acaba.
     *
     * @param array<int, ?float> $perfil litros por día ISO (null cuenta 0)
     * @return array{dias: ?float, tope: bool, agota: ?string}
     */
    public static function simularAutonomia(float $util, array $perfil, string $hoy): array
    {
        $h = new DateTimeImmutable($hoy);
        if ($util <= 0) {
            return ['dias' => 0.0, 'tope' => false, 'agota' => $h->format('Y-m-d')];
        }

        $suma = 0.0;
        for ($dow = 1; $dow <= 7; $dow++) {
            $suma += (float)($perfil[$dow] ?? 0);
        }
        if ($suma <= 0) {
            return ['dias' => null, 'tope' => false, 'agota' => null];
        }

        $restante = $util;
        for ($i = 0; $i < self::AUT_TOPE_DIAS; $i++) {
            $consumo = (float)($perfil[(int)$h->modify("+$i days")->format('N')] ?? 0);
            if ($consumo > 0 && $restante <= $consumo) {
                $dias = $i + $restante / $consumo;
                $agota = $h->modify('+' . max((int)ceil($dias) - 1, 0) . ' days')->format('Y-m-d');
                return ['dias' => $dias, 'tope' => false, 'agota' => $agota];
            }
            $restante -= $consumo;
        }
        return ['dias' => (float)self::AUT_TOPE_DIAS, 'tope' => true, 'agota' => null];
    }

    /**
     * Autonomía de un producto agrupado (agruparProductos) con su venta diaria de la familia.
     * 'sin_dato' cuando hay menos de AUT_MIN_DIAS filas de venta en la ventana, o cuando la
     * suma del perfil semanal es 0 (todas las filas con 0 L). `dias_con_dato` cuenta las filas de
     * venta de la ventana (cualquier fila, incluso con 0 L), no solo los días con litros.
     *
     * @return array<string, mixed>
     */
    public static function autonomiaProducto(array $producto, array $ventas, string $hoy): array
    {
        $volumen = (float)$producto['volumen'];
        $fondeo = (float)$producto['fondeo'];
        $util = (float)$producto['util'];

        $p = self::perfilSemanal($ventas, $hoy);
        $ayer = (new DateTimeImmutable($hoy))->modify('-1 day')->format('Y-m-d');

        $res = [
            'estado' => 'ok',
            'dias' => null,
            'tope' => false,
            'agota' => null,
            'nivel' => 'SIN_DATO',
            'datos_al' => ($p['ultimo_dia'] !== null && $p['ultimo_dia'] < $ayer) ? $p['ultimo_dia'] : null,
            'estimado' => in_array(true, $p['estimado'], true),
            'dias_con_dato' => $p['dias_con_dato'],
            'perfil' => $p['perfil'],
            'ultimos' => array_slice(self::ventasEnVentana($ventas, $hoy), -14),
            'hoy' => $hoy,
            'motivo' => null,
        ];

        if ($util <= 0) {
            $res['dias'] = 0.0;
            $res['agota'] = $hoy;
            $res['nivel'] = self::nivel($volumen, $fondeo, 0.0);
            return $res;
        }

        if (!$p['suficiente']) {
            $res['estado'] = 'sin_dato';
            $res['nivel'] = self::nivel($volumen, $fondeo, null);
            // Historial suficiente pero perfil en 0 (todas las filas con 0 L) vs historial corto
            $res['motivo'] = $p['dias_con_dato'] >= self::AUT_MIN_DIAS
                ? 'Sin venta en las últimas ' . (int)(self::AUT_DIAS_VENTANA / 7) . ' semanas'
                : 'Menos de ' . self::AUT_MIN_DIAS . ' días de venta registrada';
            return $res;
        }

        $sim = self::simularAutonomia($util, $p['perfil'], $hoy);
        $res['dias'] = $sim['dias'] !== null ? round($sim['dias'], 1) : null;
        $res['tope'] = $sim['tope'];
        $res['agota'] = $sim['agota'];
        // El nivel se decide con los días sin redondear; el redondeo es solo para mostrar
        $res['nivel'] = self::nivel($volumen, $fondeo, $sim['dias']);
        return $res;
    }

    /** Totales de la estación a partir de sus productos agrupados. */
    public static function resumenEstacion(array $productos): array
    {
        $inventario = 0.0;
        $capacidad = 0.0;
        $ullage = 0.0;
        $venta = 0.0;
        $dtes = [];
        $niveles = [];
        foreach ($productos as $p) {
            $inventario += (float)$p['volumen'];
            $capacidad += (float)$p['cap_operativa'];
            $ullage += (float)$p['ullage'];
            $venta += (float)($p['venta_dia'] ?? 0);
            if ($p['dte'] !== null) {
                $dtes[] = (float)$p['dte'];
            }
            $niveles[] = (string)$p['nivel'];
        }

        return [
            'nivel' => self::peor($niveles),
            'inventario' => $inventario,
            'capacidad' => $capacidad,
            'ocupacion' => $capacidad > 0 ? round($inventario / $capacidad * 100, 1) : null,
            'ullage' => $ullage,
            'venta_dia' => $venta,
            'autonomia' => $dtes ? round(array_sum($dtes) / count($dtes), 1) : null,
        ];
    }
}

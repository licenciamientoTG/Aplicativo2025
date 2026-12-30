<?php
/**
 * Base Volumetricos (PostgreSQL): guarda los reportes mensuales del SAT y los
 * vuelve a leer. Tablas: docs/sql/2026-12-24_volumetricos_postgres_tablas.sql
 *
 * La conexión sale de _assets/classes/volumetricos_local_config.php (no se
 * versiona; copiar volumetricos_local_config.example.php). Los errores salen
 * como excepción; el controlador decide qué se le muestra al usuario.
 */
class VolumetricosModel
{
    private const LOTE = 4000;

    /** Se guarda en existencia_final cuando el XML trae un número imposible: marca el reporte "con error". */
    public const EXISTENCIA_INVALIDA = '999999999999999.999';

    /** Columna => tipo SQL, para insertar por lotes con json_to_recordset. */
    private const COLS_MOVIMIENTO = [
        'reporte_producto_id' => 'integer', 'tipo' => 'char(1)', 'rfc' => 'varchar(30)', 'nombre' => 'varchar(250)',
        'permiso_proveedor' => 'varchar(30)', 'cfdi_uuid' => 'varchar(36)', 'tipo_cfdi' => 'varchar(10)',
        'fecha_transaccion' => 'timestamptz(0)', 'fecha_transaccion_zona' => 'smallint',
        'volumen' => 'numeric(18,3)', 'um' => 'varchar(4)',
        'precio_compra' => 'numeric(18,3)', 'precio_venta_publico' => 'numeric(18,3)', 'precio_venta' => 'numeric(18,3)',
    ];
    private const COLS_BITACORA = [
        'numero_registro' => 'integer', 'fecha_evento' => 'timestamptz(0)', 'fecha_evento_zona' => 'smallint',
        'usuario' => 'varchar(100)', 'tipo_evento' => 'smallint', 'descripcion' => 'varchar(1000)',
        'componente' => 'varchar(250)', 'es_alarma' => 'boolean',
    ];

    /** timestamptz no conserva la zona del XML: cada una va también en su columna *_zona. */
    private const FECHAS = ['fecha_reporte', 'fecha_medicion', 'fecha_transaccion', 'fecha_evento'];

    /** Columnas numeric(18,3) => cómo se le dicen al usuario. */
    private const NUMEROS = [
        'producto' => [
            'existencia_final' => 'la existencia final', 'transporte_tarifa' => 'la tarifa de transporte',
            'rec_volumen' => 'el volumen recibido', 'rec_importe' => 'el importe de recepciones',
            'ent_volumen' => 'el volumen entregado', 'ent_importe' => 'el importe de entregas',
        ],
        'movimiento' => [
            'volumen' => 'el volumen', 'precio_compra' => 'el precio de compra',
            'precio_venta_publico' => 'el precio de venta al público', 'precio_venta' => 'el precio de venta',
        ],
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? self::conectar();
    }

    private static function conectar(): PDO
    {
        $archivo = dirname(__DIR__) . '/classes/volumetricos_local_config.php';
        if (!is_file($archivo)) throw new LogicException('Falta _assets/classes/volumetricos_local_config.php');
        $c = require $archivo;
        $db = new PDO(
            "pgsql:host={$c['host']};port={$c['port']};dbname={$c['database']};sslmode=require;connect_timeout=10",
            $c['username'], $c['password'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
        );
        $db->exec("SET TIME ZONE 'America/Ciudad_Juarez'"); // hora de subido_en
        return $db;
    }

    public function buscarPorHuella(string $sha256): ?array
    {
        return $this->filas(
            "SELECT id, archivo_nombre, archivo_ruta, num_permiso, to_char(periodo, 'YYYY-MM-DD') AS periodo FROM reporte WHERE archivo_sha256 = ?", [$sha256]
        )[0] ?? null;
    }

    /** Datos para descargar el original. archivo_ruta es null en los reportes anteriores a la NAS. */
    public function archivo(int $id): ?array
    {
        return $this->filas('SELECT archivo_nombre, archivo_ruta, archivo_sha256 FROM reporte WHERE id = ?', [$id])[0] ?? null;
    }

    public function ponerRuta(int $id, string $ruta): void
    {
        $this->ejecutar('UPDATE reporte SET archivo_ruta = ? WHERE id = ?', [$ruta, $id]);
    }

    /**
     * Guarda un XML completo, o nada si algo falla.
     *
     * @param array $estaciones permiso CRE (mayúsculas) => código de estación
     * @param callable $archivar fn(string $permiso, string $periodo): string. Guarda el original y
     *        regresa su ruta. Se llama al final, antes del commit: si falla no queda nada en la base,
     *        y si lo que falla es el commit, al reintentar se reutiliza el mismo archivo.
     */
    public function guardar(string $ruta, string $sha256, string $nombre, int $usuario, array $estaciones, callable $archivar): array
    {
        $propia = !$this->db->inTransaction();
        if ($propia) $this->db->beginTransaction();
        try {
            $res = $this->guardarEnTransaccion($ruta, $sha256, $nombre, $usuario, $estaciones, $archivar);
            if ($propia) $this->db->commit();
            return $res;
        } catch (Throwable $e) {
            if ($propia && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function guardarEnTransaccion(string $ruta, string $sha256, string $nombre, int $usuario, array $estaciones, callable $archivar): array
    {
        $id = 0;
        $enc = [];
        $periodo = null;
        $movs = $bits = $invalidas = [];
        $n = ['movimiento' => 0, 'bitacora' => 0, 'alarmas' => 0, 'productos' => 0];

        // El producto llega después de sus movimientos: se reserva su renglón al
        // ver el primero y se completa al final.
        $productoId = null;
        $reservar = function () use (&$productoId, &$id): int {
            return $productoId ??= $this->insertar('reporte_producto', ['reporte_id' => $id, 'clave_producto' => '?']);
        };

        foreach (VolumetricoXml::leer($ruta) as [$clase, $d]) {
            $d = self::conZona($d);
            $d = self::revisarNumeros($clase, $d);
            switch ($clase) {
                case 'encabezado':
                    $enc = $d;
                    $enc['num_permiso'] = strtoupper(trim($enc['num_permiso']));
                    // vigente = 0 hasta el final: así no choca con la versión anterior del mes.
                    $id = $this->insertar('reporte', $enc + [
                        'archivo_nombre' => $nombre,
                        'archivo_uuid' => preg_match('/^M_([0-9A-F]{8}(?:-[0-9A-F]{4}){3}-[0-9A-F]{12})_/i', $nombre, $m) ? $m[1] : null,
                        'archivo_sha256' => $sha256,
                        'archivo_tamano' => filesize($ruta),
                        'periodo' => '1900-01-01', // provisional: la fecha viene en los productos
                        'codigo_estacion' => $estaciones[$enc['num_permiso']] ?? null,
                        'vigente' => 0,
                        'subido_por' => $usuario,
                    ]);
                    break;

                case 'movimiento':
                    $d['reporte_producto_id'] = $reservar();
                    $movs[] = $d;
                    $n['movimiento']++;
                    if (count($movs) >= self::LOTE) $this->insertarLote('movimiento', self::COLS_MOVIMIENTO, $id, $movs);
                    break;

                case 'producto':
                    $pid = $reservar();
                    $cols = array_keys($d);
                    $this->ejecutar(
                        'UPDATE reporte_producto SET ' . implode(', ', array_map(static fn($c) => "$c = ?", $cols)) . ' WHERE id = ?',
                        [...array_values($d), $pid]
                    );
                    $periodo ??= isset($d['fecha_medicion']) ? substr($d['fecha_medicion'], 0, 7) : null;
                    $productoId = null;
                    $n['productos']++;
                    if (($d['existencia_final'] ?? null) === self::EXISTENCIA_INVALIDA) {
                        $invalidas[] = $d['marca_comercial'] ?? $d['clave_producto'] ?? 'un producto';
                    }
                    break;

                case 'bitacora':
                    $bits[] = $d;
                    $n['bitacora']++;
                    $n['alarmas'] += $d['es_alarma'];
                    if (count($bits) >= self::LOTE) $this->insertarLote('bitacora', self::COLS_BITACORA, $id, $bits);
                    break;
            }
        }
        $this->insertarLote('movimiento', self::COLS_MOVIMIENTO, $id, $movs);
        $this->insertarLote('bitacora', self::COLS_BITACORA, $id, $bits);

        if ($periodo === null && preg_match('/_(\d{4}-\d{2})-\d{2}_/', $nombre, $m)) $periodo = $m[1];
        if ($periodo === null) throw new RuntimeException('No se pudo saber de qué mes es el archivo.');

        foreach (['movimiento', 'bitacora'] as $t) {
            $hay = (int) $this->filas("SELECT COUNT(*) AS n FROM $t WHERE reporte_id = ?", [$id])[0]['n'];
            if ($hay !== $n[$t]) throw new RuntimeException("Se leyeron {$n[$t]} renglones de $t pero se guardaron $hay.");
        }

        $this->ejecutar(
            'UPDATE reporte SET periodo = ?, total_movimientos = ?, total_eventos_bitacora = ?, total_alarmas = ? WHERE id = ?',
            [$periodo . '-01', $n['movimiento'], $n['bitacora'], $n['alarmas'], $id]
        );
        $vigente = $this->definirVigente($id, $enc['num_permiso'], $periodo . '-01');
        $this->ponerRuta($id, $archivar($enc['num_permiso'], $periodo));

        return ['id' => $id, 'periodo' => $periodo, 'vigente' => $vigente, 'invalidas' => $invalidas] + $n;
    }

    /** Del mismo permiso y mes queda vigente el generado más recientemente. */
    private function definirVigente(int $id, string $permiso, string $periodo): bool
    {
        // Dos cargas del mismo permiso y mes se deciden una después de la otra.
        $this->filas('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ["$permiso|$periodo"]);
        $ganador = (int) $this->filas(
            'SELECT id FROM reporte
             WHERE num_permiso = ? AND periodo = ? AND (vigente OR id = ?)
             ORDER BY fecha_reporte DESC, id DESC LIMIT 1',
            [$permiso, $periodo, $id]
        )[0]['id'];
        $this->ejecutar(
            'UPDATE reporte SET vigente = false, reemplazado_por = ? WHERE num_permiso = ? AND periodo = ? AND id <> ? AND (vigente OR id = ?)',
            [$ganador, $permiso, $periodo, $ganador, $id]
        );
        $this->ejecutar('UPDATE reporte SET vigente = true WHERE id = ?', [$ganador]);
        return $ganador === $id;
    }

    /* ------------------------------------------------------------------ */
    /* Lectura                                                             */
    /* ------------------------------------------------------------------ */

    /** Reportes vigentes del año, con sus productos, para el tablero. */
    public function reportesDelAnio(int $anio): array
    {
        $rango = [sprintf('%04d-01-01', $anio), sprintf('%04d-01-01', $anio + 1)];
        $reportes = [];
        foreach ($this->filas(
            "SELECT r.id, r.codigo_estacion, r.num_permiso, r.mes, r.archivo_nombre, r.total_alarmas,
                    CASE WHEN r.archivo_ruta IS NULL THEN 0 ELSE 1 END AS con_original,
                    to_char(" . self::horaLocal('r.fecha_reporte') . ", 'YYYY-MM-DD HH24:MI') AS generado, to_char(r.subido_en, 'YYYY-MM-DD HH24:MI') AS subido_en,
                    (SELECT COUNT(*) FROM reporte v WHERE v.num_permiso = r.num_permiso AND v.periodo = r.periodo) AS versiones
             FROM reporte r WHERE r.vigente AND r.periodo >= ? AND r.periodo < ?", $rango
        ) as $r) {
            $reportes[$r['id']] = $r + ['productos' => []];
        }
        foreach ($this->filas(
            "SELECT p.*, COALESCE(e.volumen, 0) AS ent_vol_cfdi
             FROM reporte_producto p
             INNER JOIN reporte r ON r.id = p.reporte_id
             LEFT JOIN (SELECT m.reporte_producto_id, SUM(m.volumen) AS volumen
                        FROM movimiento m INNER JOIN reporte x ON x.id = m.reporte_id
                        WHERE m.tipo = 'E' AND x.vigente AND x.periodo >= ? AND x.periodo < ?
                        GROUP BY m.reporte_producto_id) e ON e.reporte_producto_id = p.id
             WHERE r.vigente AND r.periodo >= ? AND r.periodo < ? ORDER BY p.id", [...$rango, ...$rango]
        ) as $p) {
            $p['existencia_invalida'] = self::esInvalida($p['existencia_final']);
            if ($p['existencia_invalida']) $p['existencia_final'] = null;
            $reportes[$p['reporte_id']]['productos'][] = $p;
        }
        return array_values($reportes);
    }

    /** Compras (recepciones) de un reporte, en el orden del XML. */
    public function compras(int $id): array
    {
        return $this->filas(
            "SELECT " . self::iso('m.fecha_transaccion') . " AS fecha, COALESCE(p.marca_comercial, p.clave_producto) AS combustible,
                    m.nombre AS proveedor, m.rfc, m.cfdi_uuid AS cfdi, m.precio_compra, m.volumen
             FROM movimiento m INNER JOIN reporte_producto p ON p.id = m.reporte_producto_id
             WHERE m.reporte_id = ? AND m.tipo = 'R' ORDER BY m.id", [$id]
        );
    }

    /** Reconstruye el XML de un reporte en $fh. Regresa el nombre del archivo, o null si no existe. */
    public function escribirXml(int $id, $fh): ?string
    {
        $enc = $this->filas(
            'SELECT *, ' . self::iso('fecha_reporte') . ' AS fecha_iso FROM reporte WHERE id = ?', [$id]
        )[0] ?? null;
        if (!$enc) return null;
        $enc['fecha_reporte'] = $enc['fecha_iso'];

        $productos = $this->filas(
            'SELECT *, ' . self::iso('fecha_medicion') . ' AS fecha_iso FROM reporte_producto WHERE reporte_id = ? ORDER BY id', [$id]
        );
        foreach ($productos as &$p) {
            $p['fecha_medicion'] = $p['fecha_iso'];
            if (self::esInvalida($p['existencia_final'])) $p['existencia_final'] = null; // la marca no es un dato del XML
        }
        unset($p);

        $movimientos = function (int $productoId, string $tipo) use ($id): Generator {
            $st = $this->db->prepare(
                'SELECT rfc, nombre, permiso_proveedor, cfdi_uuid, tipo_cfdi, precio_compra,
                        precio_venta_publico, precio_venta, ' . self::iso('fecha_transaccion') . ' AS fecha_transaccion, volumen, um
                 FROM movimiento WHERE reporte_id = ? AND tipo = ? AND reporte_producto_id = ? ORDER BY id'
            );
            $st->execute([$id, $tipo, $productoId]);
            while ($m = $st->fetch(PDO::FETCH_ASSOC)) yield $m;
        };
        $bitacora = (function () use ($id): Generator {
            $st = $this->db->prepare(
                'SELECT numero_registro, ' . self::iso('fecha_evento') . ' AS fecha_evento, usuario, tipo_evento, descripcion, componente
                 FROM bitacora WHERE reporte_id = ? ORDER BY id'
            );
            $st->execute([$id]);
            while ($b = $st->fetch(PDO::FETCH_ASSOC)) yield $b;
        })();

        VolumetricoXml::escribir($fh, $enc, $productos, $movimientos, $bitacora);
        return $enc['archivo_nombre'];
    }

    /**
     * Agrega a cada fecha su columna *_zona, en minutos respecto a UTC. Sin
     * zona se toma como UTC, para no depender de la configuración del servidor.
     */
    private static function conZona(array $d): array
    {
        foreach (self::FECHAS as $c) {
            if (!isset($d[$c])) continue;
            $d[$c] = trim($d[$c]);
            if (preg_match('/([+-])(\d{2}):?(\d{2})$/', substr($d[$c], 10), $m)) {
                $d[$c . '_zona'] = ($m[1] === '-' ? -1 : 1) * ((int) $m[2] * 60 + (int) $m[3]);
            } else {
                if (!preg_match('/Z$/i', $d[$c])) $d[$c] .= 'Z';
                $d[$c . '_zona'] = 0;
            }
        }
        return $d;
    }

    /**
     * Algunos XML traen números imposibles (existencias de -5E+30 litros).
     * PostgreSQL los rechaza, pero sin decir de qué producto son. La existencia
     * se cambia por la marca de error; en ventas y compras se rechaza el archivo,
     * porque descuadraría los totales.
     */
    private static function revisarNumeros(string $clase, array $d): array
    {
        foreach (self::NUMEROS[$clase] ?? [] as $c => $nombre) {
            if (!isset($d[$c])) continue;
            $v = trim((string) $d[$c]);
            if (is_numeric($v) && abs((float) $v) < 1e15) continue;
            if ($c === 'existencia_final') {
                $d[$c] = self::EXISTENCIA_INVALIDA;
                continue;
            }
            $de = $clase === 'producto'
                ? ($d['marca_comercial'] ?? $d['clave_producto'] ?? 'un producto')
                : 'el CFDI ' . ($d['cfdi_uuid'] ?? '(sin folio)');
            throw new RuntimeException("El XML trae un número imposible: $nombre de $de es " . mb_substr($v, 0, 60, 'UTF-8') . '. No se guardó nada; hay que pedir el archivo corregido.');
        }
        return $d;
    }

    private static function esInvalida($existencia): bool
    {
        return $existencia !== null && (float) $existencia === (float) self::EXISTENCIA_INVALIDA;
    }

    /** SQL: la hora como venía en el XML, sin zona. */
    private static function horaLocal(string $col): string
    {
        return "($col AT TIME ZONE 'UTC' + {$col}_zona * interval '1 minute')";
    }

    /** SQL: la fecha como venía en el XML: 2025-09-30T23:59:59-06:00 */
    private static function iso(string $col): string
    {
        $z = "{$col}_zona";
        return "to_char(" . self::horaLocal($col) . ", 'YYYY-MM-DD\"T\"HH24:MI:SS') || CASE WHEN $z < 0 THEN '-' ELSE '+' END"
            . " || lpad((abs($z) / 60)::text, 2, '0') || ':' || lpad((abs($z) % 60)::text, 2, '0')";
    }

    /* ------------------------------------------------------------------ */
    /* SQL                                                                 */
    /* ------------------------------------------------------------------ */
    private function filas(string $sql, array $params): array
    {
        $st = $this->db->prepare($sql);
        $st->execute($params);
        return $st->fetchAll(PDO::FETCH_ASSOC);
    }

    private function ejecutar(string $sql, array $params): void
    {
        $this->db->prepare($sql)->execute($params);
    }

    /** Las columnas salen de los mapas de esta clase y de VolumetricoXml, nunca del usuario. */
    private function insertar(string $tabla, array $datos): int
    {
        return (int) $this->filas(
            "INSERT INTO $tabla (" . implode(', ', array_keys($datos)) . ') VALUES ('
            . implode(', ', array_fill(0, count($datos), '?')) . ') RETURNING id',
            array_values($datos)
        )[0]['id'];
    }

    /** Inserta en el orden del arreglo y lo vacía. */
    private function insertarLote(string $tabla, array $cols, int $reporteId, array &$filas): void
    {
        if (!$filas) return;
        $lista = implode(', ', array_keys($cols));
        // PostgreSQL también rechaza los textos largos, pero sin decir en qué columna.
        $tipos = ['_n integer'];
        foreach ($cols as $c => $tipo) {
            $tipos[] = "$c $tipo";
            if (preg_match('/char\((\d+)\)$/', $tipo, $m)) {
                foreach ($filas as $f) {
                    if (isset($f[$c]) && mb_strlen((string) $f[$c], 'UTF-8') > (int) $m[1]) {
                        throw new RuntimeException("Un valor de $c es más largo de lo que se puede guardar ({$m[1]} caracteres).");
                    }
                }
            }
        }
        foreach ($filas as $i => &$f) $f['_n'] = $i;
        unset($f);
        $this->ejecutar(
            "INSERT INTO $tabla (reporte_id, $lista)
             SELECT ?::integer, $lista FROM json_to_recordset(?::json) AS j(" . implode(', ', $tipos) . ') ORDER BY _n',
            [$reporteId, json_encode($filas, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]
        );
        $filas = [];
    }
}

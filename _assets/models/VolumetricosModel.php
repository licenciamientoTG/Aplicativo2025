<?php
/**
 * Base Volumetricos: guarda los reportes mensuales del SAT y los vuelve a leer.
 *
 * Usa una conexión aparte (no la compartida de los demás modelos) para que su
 * transacción y su base no interfieran con nada más. Los errores salen como
 * excepción; el controlador decide qué se le muestra al usuario.
 */
class VolumetricosModel
{
    private const LOTE = 4000;

    /** Columna => tipo SQL, para insertar por lotes con OPENJSON. */
    private const COLS_MOVIMIENTO = [
        'reporte_producto_id' => 'INT', 'tipo' => 'CHAR(1)', 'rfc' => 'VARCHAR(13)', 'nombre' => 'NVARCHAR(250)',
        'permiso_proveedor' => 'VARCHAR(30)', 'cfdi_uuid' => 'VARCHAR(36)', 'tipo_cfdi' => 'VARCHAR(10)',
        'fecha_transaccion' => 'DATETIMEOFFSET(0)', 'volumen' => 'DECIMAL(18,3)', 'um' => 'VARCHAR(4)',
        'precio_compra' => 'DECIMAL(18,3)', 'precio_venta_publico' => 'DECIMAL(18,3)', 'precio_venta' => 'DECIMAL(18,3)',
    ];
    private const COLS_BITACORA = [
        'numero_registro' => 'INT', 'fecha_evento' => 'DATETIMEOFFSET(0)', 'usuario' => 'NVARCHAR(100)',
        'tipo_evento' => 'SMALLINT', 'descripcion' => 'NVARCHAR(1000)', 'componente' => 'NVARCHAR(250)', 'es_alarma' => 'BIT',
    ];

    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?? MySqlPdoHandler::getInstance()->createIsolatedConnection('Volumetricos');
    }

    public function buscarPorHuella(string $sha256): ?array
    {
        return $this->filas(
            'SELECT id, archivo_nombre, archivo_ruta, num_permiso, CONVERT(CHAR(10), periodo, 120) AS periodo FROM dbo.reporte WHERE archivo_sha256 = ?', [$sha256]
        )[0] ?? null;
    }

    /** Datos para descargar el original. archivo_ruta es null en los reportes anteriores a la NAS. */
    public function archivo(int $id): ?array
    {
        return $this->filas('SELECT archivo_nombre, archivo_ruta, archivo_sha256 FROM dbo.reporte WHERE id = ?', [$id])[0] ?? null;
    }

    public function ponerRuta(int $id, string $ruta): void
    {
        $this->ejecutar('UPDATE dbo.reporte SET archivo_ruta = ? WHERE id = ?', [$ruta, $id]);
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
        $movs = $bits = [];
        $n = ['movimiento' => 0, 'bitacora' => 0, 'alarmas' => 0, 'productos' => 0];

        // El producto llega después de sus movimientos: se reserva su renglón al
        // ver el primero y se completa al final.
        $productoId = null;
        $reservar = function () use (&$productoId, &$id): int {
            return $productoId ??= $this->insertar('reporte_producto', ['reporte_id' => $id, 'clave_producto' => '?']);
        };

        foreach (VolumetricoXml::leer($ruta) as [$clase, $d]) {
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
                        'UPDATE dbo.reporte_producto SET ' . implode(', ', array_map(static fn($c) => "$c = ?", $cols)) . ' WHERE id = ?',
                        [...array_values($d), $pid]
                    );
                    $periodo ??= isset($d['fecha_medicion']) ? substr($d['fecha_medicion'], 0, 7) : null;
                    $productoId = null;
                    $n['productos']++;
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
            $hay = (int) $this->filas("SELECT COUNT(*) AS n FROM dbo.$t WHERE reporte_id = ?", [$id])[0]['n'];
            if ($hay !== $n[$t]) throw new RuntimeException("Se leyeron {$n[$t]} renglones de $t pero se guardaron $hay.");
        }

        $this->ejecutar(
            'UPDATE dbo.reporte SET periodo = ?, total_movimientos = ?, total_eventos_bitacora = ?, total_alarmas = ? WHERE id = ?',
            [$periodo . '-01', $n['movimiento'], $n['bitacora'], $n['alarmas'], $id]
        );
        $vigente = $this->definirVigente($id, $enc['num_permiso'], $periodo . '-01');
        $this->ponerRuta($id, $archivar($enc['num_permiso'], $periodo));

        return ['id' => $id, 'periodo' => $periodo, 'vigente' => $vigente] + $n;
    }

    /** Del mismo permiso y mes queda vigente el generado más recientemente. */
    private function definirVigente(int $id, string $permiso, string $periodo): bool
    {
        $ganador = (int) $this->filas(
            'SELECT TOP 1 id FROM dbo.reporte WITH (UPDLOCK, HOLDLOCK)
             WHERE num_permiso = ? AND periodo = ? AND (vigente = 1 OR id = ?)
             ORDER BY fecha_reporte DESC, id DESC',
            [$permiso, $periodo, $id]
        )[0]['id'];
        $this->ejecutar(
            'UPDATE dbo.reporte SET vigente = 0, reemplazado_por = ? WHERE num_permiso = ? AND periodo = ? AND id <> ? AND (vigente = 1 OR id = ?)',
            [$ganador, $permiso, $periodo, $ganador, $id]
        );
        $this->ejecutar('UPDATE dbo.reporte SET vigente = 1 WHERE id = ?', [$ganador]);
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
            'SELECT r.id, r.codigo_estacion, r.num_permiso, MONTH(r.periodo) AS mes, r.archivo_nombre, r.total_alarmas,
                    CASE WHEN r.archivo_ruta IS NULL THEN 0 ELSE 1 END AS con_original,
                    CONVERT(VARCHAR(16), r.fecha_reporte, 120) AS generado, CONVERT(VARCHAR(16), r.subido_en, 120) AS subido_en,
                    (SELECT COUNT(*) FROM dbo.reporte v WHERE v.num_permiso = r.num_permiso AND v.periodo = r.periodo) AS versiones
             FROM dbo.reporte r WHERE r.vigente = 1 AND r.periodo >= ? AND r.periodo < ?', $rango
        ) as $r) {
            $reportes[$r['id']] = $r + ['productos' => []];
        }
        foreach ($this->filas(
            "SELECT p.*, COALESCE(e.volumen, 0) AS ent_vol_cfdi
             FROM dbo.reporte_producto p
             INNER JOIN dbo.reporte r ON r.id = p.reporte_id
             LEFT JOIN (SELECT m.reporte_producto_id, SUM(m.volumen) AS volumen
                        FROM dbo.movimiento m INNER JOIN dbo.reporte x ON x.id = m.reporte_id
                        WHERE m.tipo = 'E' AND x.vigente = 1 AND x.periodo >= ? AND x.periodo < ?
                        GROUP BY m.reporte_producto_id) e ON e.reporte_producto_id = p.id
             WHERE r.vigente = 1 AND r.periodo >= ? AND r.periodo < ? ORDER BY p.id", [...$rango, ...$rango]
        ) as $p) {
            $reportes[$p['reporte_id']]['productos'][] = $p;
        }
        return array_values($reportes);
    }

    /** Compras (recepciones) de un reporte, en el orden del XML. */
    public function compras(int $id): array
    {
        return $this->filas(
            "SELECT CONVERT(VARCHAR(33), m.fecha_transaccion, 126) AS fecha, COALESCE(p.marca_comercial, p.clave_producto) AS combustible,
                    m.nombre AS proveedor, m.rfc, m.cfdi_uuid AS cfdi, m.precio_compra, m.volumen
             FROM dbo.movimiento m INNER JOIN dbo.reporte_producto p ON p.id = m.reporte_producto_id
             WHERE m.reporte_id = ? AND m.tipo = 'R' ORDER BY m.id", [$id]
        );
    }

    /** Reconstruye el XML de un reporte en $fh. Regresa el nombre del archivo, o null si no existe. */
    public function escribirXml(int $id, $fh): ?string
    {
        $enc = $this->filas(
            'SELECT *, CONVERT(VARCHAR(33), fecha_reporte, 126) AS fecha_iso FROM dbo.reporte WHERE id = ?', [$id]
        )[0] ?? null;
        if (!$enc) return null;
        $enc['fecha_reporte'] = $enc['fecha_iso'];
        foreach (['latitud', 'longitud'] as $c) $enc[$c] = self::decimal($enc[$c]);

        $productos = $this->filas(
            'SELECT *, CONVERT(VARCHAR(33), fecha_medicion, 126) AS fecha_iso FROM dbo.reporte_producto WHERE reporte_id = ? ORDER BY id', [$id]
        );
        foreach ($productos as &$p) {
            $p['fecha_medicion'] = $p['fecha_iso'];
            foreach (['existencia_final', 'rec_volumen', 'rec_importe', 'transporte_tarifa', 'ent_volumen', 'ent_importe'] as $c) $p[$c] = self::decimal($p[$c]);
        }
        unset($p);

        $movimientos = function (int $productoId, string $tipo) use ($id): Generator {
            $st = $this->db->prepare(
                'SELECT rfc, nombre, permiso_proveedor, cfdi_uuid, tipo_cfdi, precio_compra,
                        precio_venta_publico, precio_venta, CONVERT(VARCHAR(33), fecha_transaccion, 126) AS fecha_transaccion, volumen, um
                 FROM dbo.movimiento WHERE reporte_id = ? AND tipo = ? AND reporte_producto_id = ? ORDER BY id'
            );
            $st->execute([$id, $tipo, $productoId]);
            while ($m = $st->fetch(PDO::FETCH_ASSOC)) {
                foreach (['precio_compra', 'precio_venta_publico', 'precio_venta', 'volumen'] as $c) $m[$c] = self::decimal($m[$c]);
                yield $m;
            }
        };
        $bitacora = (function () use ($id): Generator {
            $st = $this->db->prepare(
                'SELECT numero_registro, CONVERT(VARCHAR(33), fecha_evento, 126) AS fecha_evento, usuario, tipo_evento, descripcion, componente
                 FROM dbo.bitacora WHERE reporte_id = ? ORDER BY id'
            );
            $st->execute([$id]);
            while ($b = $st->fetch(PDO::FETCH_ASSOC)) yield $b;
        })();

        VolumetricoXml::escribir($fh, $enc, $productos, $movimientos, $bitacora);
        return $enc['archivo_nombre'];
    }

    /** SQL Server regresa los decimales menores a 1 sin el cero: ".500" / "-.500". */
    private static function decimal(?string $v): ?string
    {
        return $v === null ? null : preg_replace('/^(-?)\./', '${1}0.', $v);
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
            "INSERT INTO dbo.$tabla (" . implode(', ', array_keys($datos)) . ') OUTPUT INSERTED.id VALUES ('
            . implode(', ', array_fill(0, count($datos), '?')) . ')',
            array_values($datos)
        )[0]['id'];
    }

    /** Inserta en el orden del arreglo y lo vacía. */
    private function insertarLote(string $tabla, array $cols, int $reporteId, array &$filas): void
    {
        if (!$filas) return;
        $lista = implode(', ', array_keys($cols));
        // CAST corta en silencio los textos largos: por eso el largo se revisa antes.
        $select = $with = [];
        foreach ($cols as $c => $tipo) {
            $select[] = "CAST(j.$c AS $tipo)";
            $with[] = "$c NVARCHAR(4000) '$.$c'";
            if (preg_match('/CHAR\((\d+)\)$/', $tipo, $m)) {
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
            "INSERT INTO dbo.$tabla (reporte_id, $lista)
             SELECT ?, " . implode(', ', $select) . ' FROM OPENJSON(?) WITH (_n INT, ' . implode(', ', $with) . ') j ORDER BY j._n',
            [$reporteId, json_encode($filas, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]
        );
        $filas = [];
    }
}

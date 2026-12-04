<?php
/**
 * Ligue guardado remisión <-> factura (registro de compras). Un enlace = (remisión, UUID de la factura) en
 * TG.dbo.compras_remision_factura; la marca de la remisión (varias / disputada / manual_sin) va en
 * compras_remisiones.LigaMarca. La decisión de qué liga con qué vive en ComprasLigue (puro) y las reglas de
 * coincidencia en ComprasRemisionCruce.
 *
 * Esquema: docs/sql/compras_ligue_remisiones_2026-12-03.sql (lo corre el usuario; hasta entonces disponible() es false).
 * Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md
 */
class ComprasLigueModel extends Model
{
    /** Desde cuándo se liga (el día que el lector de remisiones empezó a funcionar). Lo anterior no se reprocesa. */
    public const DESDE = '2026-11-21';

    /** Días hacia atrás que mira por default el proceso automático (acota el costo de cada corrida). */
    public const VENTANA_DIAS = 90;

    /** Tablas (las pruebas las cambian por temporales). */
    protected const REMISIONES = 'TG.dbo.compras_remisiones';
    protected const ENLACES    = 'TG.dbo.compras_remision_factura';

    private const TIPOS = "'carta_porte_pemex','remision_proveedor'";

    private ?bool $ok = null;

    /** true si ya se corrió docs/sql/compras_ligue_remisiones_2026-12-03.sql (tabla de enlaces y LigaMarca). */
    public function disponible(): bool
    {
        if ($this->ok === null) {
            $r = $this->sql->selectSafe("SELECT
                CASE WHEN OBJECT_ID('TG.dbo.compras_remision_factura','U') IS NOT NULL
                      AND COL_LENGTH('TG.dbo.compras_remisiones','LigaMarca') IS NOT NULL THEN 1 ELSE 0 END AS ok");
            $this->ok = !empty($r) && (int)$r[0]['ok'] === 1;
        }
        return $this->ok;
    }

    /** Fecha Y-m-d validada como literal SQL ('2026-10-01'). Lanza InvalidArgumentException si no es válida. */
    private function fechaSql(string $f): string
    {
        $d = DateTime::createFromFormat('Y-m-d', $f);
        if (!$d || $d->format('Y-m-d') !== $f) {
            throw new InvalidArgumentException("Fecha inválida: $f");
        }
        return "'" . $f . "'";
    }

    /** Lista de ids enteros positivos para un IN (...); lanza si queda vacía. */
    private function listaIds(array $ids): string
    {
        $v = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
        if (!$v) {
            throw new InvalidArgumentException('Sin ids');
        }
        return implode(',', $v);
    }

    /**
     * Ejecuta una escritura con parámetros enlazados. Devuelve las filas afectadas o false si falló (error al log, sin die).
     * @return int|false
     */
    private function ejecutar(string $query, array $params)
    {
        try {
            $st = $this->sql->getConnection()->prepare($query);
            $st->execute($params);
            $n = $st->rowCount();
            $st->closeCursor();
            return $n;
        } catch (Throwable $e) {
            error_log('ComprasLigueModel: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Remisiones que el planeador necesita (válidas, correo desde $desde) con su marca.
     * Llaves de ComprasRemisionCruce + liga_marca, nombre, estacion, fecha.
     * @return array|false
     */
    public function remisionesParaLigue(string $desde)
    {
        if (!$this->disponible()) {
            return false;
        }
        $d = $this->fechaSql($desde);
        return $this->sql->selectSafe("
            SELECT r.Id AS id, r.Codgas AS codgas, r.TipoDocumento AS tipo, r.Estado AS estado, r.Bol AS bol,
                   r.BolCandidatos AS bol_candidatos, r.BolAsunto AS bol_asunto, r.Pedido AS pedido, r.RemisionRp AS remision_rp,
                   r.Placas AS placas, r.Transportista AS transportista, r.NombreOriginal AS nombre,
                   CONVERT(varchar(19), r.CorreoFecha, 120) AS correo_fecha,
                   CONVERT(varchar(10), r.CorreoFecha, 23) AS fecha, e.Nombre AS estacion, r.LigaMarca AS liga_marca
            FROM " . static::REMISIONES . " r WITH (NOLOCK)
            LEFT JOIN TG.dbo.Estaciones e ON e.Codigo = r.Codgas
            WHERE r.CorreoFecha >= $d
              AND r.TipoDocumento IN (" . self::TIPOS . ") AND r.Estado IN ('leida','por_revisar')");
    }

    /**
     * Enlaces guardados de remisiones con correo desde $desde (incluye los 'quitada').
     * @return array|false  [['remision_id' => int, 'uuid' => string, 'origen' => string], ...]
     */
    public function liguesParaLigue(string $desde)
    {
        if (!$this->disponible()) {
            return false;
        }
        $d = $this->fechaSql($desde);
        $rows = $this->sql->selectSafe("
            SELECT l.RemisionId AS remision_id, l.UuidFactura AS uuid, l.Origen AS origen
            FROM " . static::ENLACES . " l WITH (NOLOCK)
            JOIN " . static::REMISIONES . " r WITH (NOLOCK) ON r.Id = l.RemisionId
            WHERE r.CorreoFecha >= $d");
        if ($rows === false) {
            return false;
        }
        return array_map(fn($x) => ['remision_id' => (int)$x['remision_id'], 'uuid' => $x['uuid'], 'origen' => $x['origen']], $rows);
    }

    /**
     * Agrega los enlaces que decidió el planeador. Cada INSERT lleva sus guardas (si entre la lectura y la escritura alguien
     * ligó a mano la remisión o la factura, descartó la remisión o ya existe el par, no se escribe). Devuelve cuántos se agregaron.
     * @param array $ligar [['uuid','remision_id','origen'], ...]
     */
    public function aplicarLigues(array $ligar, string $por = 'ligue-auto'): int
    {
        $e = static::ENLACES;
        $n = 0;
        foreach ($ligar as $l) {
            $id = (int)$l['remision_id'];
            $u  = (string)$l['uuid'];
            $af = $this->ejecutar(
                "INSERT INTO $e (RemisionId, UuidFactura, Origen, LigadoPor)
                 SELECT ?, ?, ?, ?
                 WHERE NOT EXISTS (SELECT 1 FROM $e WHERE RemisionId = ? AND UuidFactura = ?)
                   AND NOT EXISTS (SELECT 1 FROM $e WHERE UuidFactura = ? AND Origen IN ('manual','quitada'))
                   AND NOT EXISTS (SELECT 1 FROM $e WHERE RemisionId = ? AND Origen = 'manual')
                   AND NOT EXISTS (SELECT 1 FROM " . static::REMISIONES . " WHERE Id = ? AND LigaMarca = 'manual_sin')",
                [$id, $u, (string)$l['origen'], $por, $id, $u, $u, $id, $id]);
            $n += $af === false ? 0 : (int)$af;
        }
        return $n;
    }

    /** Marca remisiones sin enlaces como 'varias' o 'disputada' (siguen libres; el automático las reintenta). */
    public function marcar(array $ids, string $marca): void
    {
        if (!in_array($marca, ComprasLigue::MARCAS_REINTENTABLES, true) || !$ids) {
            return;
        }
        $this->ejecutar(
            "UPDATE r SET LigaMarca = ? FROM " . static::REMISIONES . " r
              WHERE r.Id IN (" . $this->listaIds($ids) . ")
                AND (r.LigaMarca IS NULL OR r.LigaMarca IN ('varias','disputada'))
                AND NOT EXISTS (SELECT 1 FROM " . static::ENLACES . " l WHERE l.RemisionId = r.Id)",
            [$marca]);
    }

    /**
     * Quita las marcas 'varias'/'disputada' que ya no aplican (la remisión dejó de ser ambigua o ya se ligó) en remisiones
     * con correo desde $desde, salvo las de $conservar. Devuelve cuántas filas cambiaron.
     */
    public function soltarMarcas(array $conservar, string $desde): int
    {
        $d    = $this->fechaSql($desde);
        $excl = $conservar ? 'AND r.Id NOT IN (' . $this->listaIds($conservar) . ')' : '';
        $af = $this->ejecutar(
            "UPDATE r SET LigaMarca = NULL FROM " . static::REMISIONES . " r
              WHERE r.LigaMarca IN (?, ?) AND r.CorreoFecha >= $d $excl",
            ComprasLigue::MARCAS_REINTENTABLES);
        return $af === false ? 0 : (int)$af;
    }

    /**
     * Escribe el origen de un par remisión–factura en una sola sentencia (MERGE con HOLDLOCK: no deja un hueco entre borrar e
     * insertar donde el proceso automático pueda meter el mismo par). true si quedó escrito.
     */
    private function fijarEnlace(int $remisionId, string $uuid, string $origen, ?string $usuario): bool
    {
        $usuario = $usuario === null ? null : mb_substr($usuario, 0, 100);
        return $this->ejecutar(
            "MERGE " . static::ENLACES . " WITH (HOLDLOCK) AS t
             USING (SELECT CAST(? AS BIGINT) AS r, CAST(? AS VARCHAR(50)) AS u) AS s ON t.RemisionId = s.r AND t.UuidFactura = s.u
             WHEN MATCHED THEN UPDATE SET Origen = ?, LigadoPor = ?, LigadoEn = SYSDATETIME()
             WHEN NOT MATCHED THEN INSERT (RemisionId, UuidFactura, Origen, LigadoPor) VALUES (s.r, s.u, ?, ?);",
            [$remisionId, $uuid, $origen, $usuario, $origen, $usuario]) !== false;
    }

    /**
     * Liga a mano: agrega (o convierte) el enlace de cada remisión con la factura; cambia aunque la remisión ya tuviera
     * otras facturas o un par 'quitada'. La remisión pierde su marca. Devuelve false si algún paso falló.
     */
    public function ligarManual(string $uuid, array $remisionIds, ?string $usuario): bool
    {
        $ok = true;
        foreach (explode(',', $this->listaIds($remisionIds)) as $id) {
            $ok = $this->fijarEnlace((int)$id, $uuid, 'manual', $usuario) && $ok;
            $ok = $this->ejecutar("UPDATE r SET LigaMarca = NULL FROM " . static::REMISIONES . " r WHERE r.Id = ?", [(int)$id]) !== false && $ok;
        }
        return $ok;
    }

    /** Quita a mano el enlace remisión–factura y bloquea el par ('quitada'): el automático no lo vuelve a ligar. false si falló. */
    public function quitarEnlace(int $remisionId, string $uuid, ?string $usuario): bool
    {
        return $this->fijarEnlace($remisionId, $uuid, 'quitada', $usuario);
    }

    /** «Devolver al automático»: borra el par (manual o quitada) y el automático vuelve a considerarlo. */
    public function soltarEnlace(int $remisionId, string $uuid): void
    {
        $this->ejecutar(
            "DELETE FROM " . static::ENLACES . " WHERE RemisionId = ? AND UuidFactura = ? AND Origen IN ('manual','quitada')",
            [$remisionId, $uuid]);
    }

    /** Descarta a mano una remisión sin factura (no es de ninguna): el automático no la toca. */
    public function descartar(int $remisionId): void
    {
        $this->ejecutar("UPDATE r SET LigaMarca = 'manual_sin' FROM " . static::REMISIONES . " r WHERE r.Id = ?", [$remisionId]);
    }

    /** Quita el descarte: la remisión vuelve a ser candidata del automático. */
    public function quitarDescarte(int $remisionId): void
    {
        $this->ejecutar("UPDATE r SET LigaMarca = NULL FROM " . static::REMISIONES . " r WHERE r.Id = ? AND r.LigaMarca = 'manual_sin'", [$remisionId]);
    }

    /**
     * Remisiones (cualquier tipo y estado) con correo en [$desde, $hasta] que no tienen factura: panel «Remisiones por ligar».
     * Nunca antes de DESDE. Cada fila trae su causa (ComprasLigue::causa) y va ordenada por causa y fecha.
     * @return array|false
     */
    public function remisionesPorLigar(string $desde, string $hasta)
    {
        if (!$this->disponible()) {
            return false;
        }
        $d = $this->fechaSql(max($desde, self::DESDE));
        $h = $this->fechaSql($hasta);
        $rows = $this->sql->selectSafe("
            SELECT r.Id AS id, r.TipoDocumento AS tipo, r.Estado AS estado, r.Bol AS bol, r.NombreOriginal AS nombre,
                   CONVERT(varchar(10), r.CorreoFecha, 23) AS fecha, e.Nombre AS estacion, r.LigaMarca AS liga_marca
            FROM " . static::REMISIONES . " r WITH (NOLOCK)
            LEFT JOIN TG.dbo.Estaciones e ON e.Codigo = r.Codgas
            WHERE r.CorreoFecha >= $d AND r.CorreoFecha < DATEADD(day, 1, $h)
              AND NOT EXISTS (SELECT 1 FROM " . static::ENLACES . " l WITH (NOLOCK) WHERE l.RemisionId = r.Id AND l.Origen <> 'quitada')
            ORDER BY r.CorreoFecha, r.Id");
        if ($rows === false) {
            return false;
        }
        $orden = array_flip(ComprasLigue::CAUSAS);
        foreach ($rows as &$x) {
            $x['id']    = (int)$x['id'];
            $x['causa'] = ComprasLigue::causa($x);
        }
        unset($x);
        usort($rows, fn($a, $b) => [$orden[$a['causa']], $a['fecha'], $a['id']] <=> [$orden[$b['causa']], $b['fecha'], $b['id']]);
        return $rows;
    }

    /** UUID tal como está guardado en FacturasRecibidas (mayúsculas/minúsculas del CFDI) o null si la factura no existe. */
    public function uuidFactura(string $uuid): ?string
    {
        $r = $this->sql->selectSafe("SELECT TOP 1 f.UUID AS uuid FROM TG.dbo.FacturasRecibidas f WITH (NOLOCK) WHERE f.UUID = ?", [$uuid]);
        return !empty($r) ? (string)$r[0]['uuid'] : null;
    }

    /** Remisiones vigentes de una factura: [['id' => int, 'origen' => string], ...] (sin los pares 'quitada'). */
    public function remisionesDeFactura(string $uuid): array
    {
        $r = $this->sql->selectSafe(
            "SELECT l.RemisionId AS id, l.Origen AS origen FROM " . static::ENLACES . " l WITH (NOLOCK)
              WHERE l.UuidFactura = ? AND l.Origen <> 'quitada' ORDER BY l.RemisionId", [$uuid]);
        return $r === false ? [] : array_map(fn($x) => ['id' => (int)$x['id'], 'origen' => $x['origen']], $r);
    }

    /**
     * «Devolver al automático» una factura: borra sus enlaces manuales y los pares quitados; el proceso automático la vuelve a evaluar.
     * Los enlaces automáticos no se tocan.
     */
    public function soltarFactura(string $uuid): void
    {
        $this->ejecutar("DELETE FROM " . static::ENLACES . " WHERE UuidFactura = ? AND Origen IN ('manual','quitada')", [$uuid]);
    }

    /**
     * Remisiones que se pueden ligar a mano a una factura (selector): válidas, de la estación de la factura (o de todas con
     * $ampliar) y con correo cerca de su fecha. Cada una trae las facturas a las que ya está ligada y si lo está a esta.
     * Orden: las de esta factura, luego las libres, luego las ya ligadas a otra; dentro, por fecha.
     * @return array|false
     */
    public function candidatasParaFactura(string $uuid, string $fecha, ?int $codgas, bool $ampliar = false)
    {
        $dias  = $ampliar ? 45 : ComprasLigue::VENTANA_DESPUES;
        $antes = $ampliar ? 45 : ComprasLigue::VENTANA_ANTES;
        $d = $this->fechaSql(date('Y-m-d', strtotime($fecha . " -$antes days")));
        $h = $this->fechaSql(date('Y-m-d', strtotime($fecha . " +$dias days")));
        $params = [];
        $filtroEst = '';
        if (!$ampliar && $codgas !== null) {
            $filtroEst = 'AND r.Codgas = ?';
            $params[] = $codgas;
        }
        $cols = "r.Id AS id, r.Codgas AS codgas, r.TipoDocumento AS tipo, r.Estado AS estado, r.Bol AS bol,
                   r.NombreOriginal AS nombre, CONVERT(varchar(10), r.CorreoFecha, 23) AS fecha, e.Nombre AS estacion";
        $f = $this->fechaSql($fecha);
        $rows = $this->sql->selectSafe("
            SELECT TOP 300 $cols
            FROM " . static::REMISIONES . " r WITH (NOLOCK)
            LEFT JOIN TG.dbo.Estaciones e ON e.Codigo = r.Codgas
            WHERE r.CorreoFecha >= $d AND r.CorreoFecha < DATEADD(day, 1, $h) $filtroEst
              AND r.TipoDocumento IN (" . self::TIPOS . ") AND r.Estado IN ('leida','por_revisar')
            ORDER BY ABS(DATEDIFF(day, r.CorreoFecha, $f)), r.Id", $params);
        if ($rows === false) {
            return false;
        }
        // Lo que la factura ya tiene ligado se muestra siempre (aunque caiga fuera de la estación, la ventana, el tipo o el estado):
        // si no, el usuario no podría verlo ni conservarlo al guardar.
        $propias = $this->sql->selectSafe("
            SELECT $cols
            FROM " . static::ENLACES . " l WITH (NOLOCK)
            JOIN " . static::REMISIONES . " r WITH (NOLOCK) ON r.Id = l.RemisionId
            LEFT JOIN TG.dbo.Estaciones e ON e.Codigo = r.Codgas
            WHERE l.UuidFactura = ? AND l.Origen <> 'quitada'", [$uuid]);
        if ($propias === false) {
            return false;
        }
        $vistos = array_flip(array_map(fn($x) => (int)$x['id'], $rows));
        foreach ($propias as $x) {
            if (!isset($vistos[(int)$x['id']])) {
                $rows[] = $x;
            }
        }
        $porRem = [];
        if ($rows) {
            $ids = implode(',', array_map(fn($x) => (int)$x['id'], $rows));
            $en = $this->sql->selectSafe("
                SELECT l.RemisionId AS rid, l.UuidFactura AS uuid, l.Origen AS origen, f.Serie AS serie, f.Folio AS folio
                FROM " . static::ENLACES . " l WITH (NOLOCK)
                LEFT JOIN TG.dbo.FacturasRecibidas f WITH (NOLOCK) ON f.UUID = l.UuidFactura
                WHERE l.RemisionId IN ($ids) AND l.Origen <> 'quitada'");
            foreach ($en === false ? [] : $en as $x) {
                $porRem[(int)$x['rid']][] = ['uuid' => $x['uuid'], 'origen' => $x['origen'], 'folio' => trim(($x['serie'] ?? '') . ' ' . ($x['folio'] ?? ''))];
            }
        }
        foreach ($rows as &$x) {
            $x['id']       = (int)$x['id'];
            $x['facturas'] = $porRem[$x['id']] ?? [];
            $x['propia']   = (bool)array_filter($x['facturas'], fn($f) => strcasecmp($f['uuid'], $uuid) === 0);
        }
        unset($x);
        usort($rows, fn($a, $b) =>
            [$a['propia'] ? 0 : ($a['facturas'] ? 2 : 1), $a['fecha'], $a['id']] <=> [$b['propia'] ? 0 : ($b['facturas'] ? 2 : 1), $b['fecha'], $b['id']]);
        return $rows;
    }

    /**
     * Remisiones marcadas varias/disputada con correo en [$desde, $hasta] (llaves del cruce): la pantalla las usa para mostrar
     * «varias candidatas» en las facturas sin enlace en vez de «sin remisión».
     * @return array|false
     */
    public function remisionesAmbiguas(string $desde, string $hasta)
    {
        if (!$this->disponible()) {
            return false;
        }
        $d = $this->fechaSql($desde);
        $h = $this->fechaSql($hasta);
        return $this->sql->selectSafe("
            SELECT r.Id AS id, r.Codgas AS codgas, r.TipoDocumento AS tipo, r.Estado AS estado, r.Bol AS bol,
                   r.BolCandidatos AS bol_candidatos, r.BolAsunto AS bol_asunto, r.Pedido AS pedido, r.RemisionRp AS remision_rp,
                   CONVERT(varchar(19), r.CorreoFecha, 120) AS correo_fecha, r.LigaMarca AS liga_marca
            FROM " . static::REMISIONES . " r WITH (NOLOCK)
            WHERE r.LigaMarca IN ('varias','disputada') AND r.CorreoFecha >= $d AND r.CorreoFecha < DATEADD(day, 1, $h)
              AND r.TipoDocumento IN (" . self::TIPOS . ") AND r.Estado IN ('leida','por_revisar')");
    }

    /** Enlaces vigentes y marca de una remisión: ['marca' => ?string, 'enlaces' => [['uuid','origen'], ...]] o null si no existe. */
    public function ligueDeRemision(int $id): ?array
    {
        $r = $this->sql->selectSafe("SELECT r.LigaMarca AS marca FROM " . static::REMISIONES . " r WITH (NOLOCK) WHERE r.Id = ?", [$id]);
        if (empty($r)) {
            return null;
        }
        $e = $this->sql->selectSafe(
            "SELECT l.UuidFactura AS uuid, l.Origen AS origen FROM " . static::ENLACES . " l WITH (NOLOCK)
              WHERE l.RemisionId = ? AND l.Origen <> 'quitada' ORDER BY l.UuidFactura", [$id]);
        return ['marca' => $r[0]['marca'], 'enlaces' => $e === false ? [] : $e];
    }

    /**
     * Remisiones ligadas a facturas con fecha en [$desde, $hasta], agrupadas por UUID de factura (sin los pares 'quitada').
     * Cualquier tipo y estado: un ligue manual puede ser de un documento que el automático no usaría.
     * @return array|false  UUID EN MAYÚSCULAS => [filas con las llaves de la remisión + origen y ligado_por del enlace]
     */
    public function ligadasPorUuid(string $desde, string $hasta)
    {
        if (!$this->disponible()) {
            return false;
        }
        $d = $this->fechaSql($desde);
        $h = $this->fechaSql($hasta);
        $rows = $this->sql->selectSafe("
            SELECT l.UuidFactura AS uuid_factura, l.Origen AS origen, l.LigadoPor AS ligado_por,
                   r.Id AS id, r.Codgas AS codgas, r.TipoDocumento AS tipo, r.Estado AS estado,
                   r.Bol AS bol, r.Placas AS placas, r.Transportista AS transportista, r.NombreOriginal AS nombre,
                   CONVERT(varchar(19), r.CorreoFecha, 120) AS correo_fecha
            FROM " . static::ENLACES . " l WITH (NOLOCK)
            JOIN " . static::REMISIONES . " r WITH (NOLOCK) ON r.Id = l.RemisionId
            WHERE l.Origen <> 'quitada' AND l.UuidFactura IN (
                SELECT f.UUID FROM TG.dbo.FacturasRecibidas f WITH (NOLOCK)
                WHERE f.Fecha >= $d AND f.Fecha < DATEADD(day, 1, $h))");
        if ($rows === false) {
            return false;
        }
        $por = [];
        foreach ($rows as $x) {
            $por[strtoupper($x['uuid_factura'])][] = $x;
        }
        return $por;
    }
}

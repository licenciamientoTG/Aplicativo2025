<?php
/**
 * Ligue guardado remisión <-> factura (registro de compras). Lee y escribe TG.dbo.compras_remisiones
 * (UuidFactura = UUID de la factura; LigaOrigen / LigadoPor / LigadoEn). La decisión de qué liga con qué
 * vive en ComprasLigue (puro) y las reglas de coincidencia en ComprasRemisionCruce.
 *
 * Esquema: docs/sql/compras_ligue_remisiones_2026-12-03.sql (lo corre el usuario; hasta entonces disponible() es false).
 * Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md
 */
class ComprasLigueModel extends Model
{
    /** Desde cuándo se liga (el día que el lector de remisiones empezó a funcionar). Lo anterior no se reprocesa. */
    public const DESDE = '2026-11-21';

    /** Tabla de remisiones (las pruebas la cambian por una temporal). */
    protected const TABLA = 'TG.dbo.compras_remisiones';

    private const TIPOS  = "'carta_porte_pemex','remision_proveedor'";
    private const LIBRE  = "r.UuidFactura IS NULL AND (r.LigaOrigen IS NULL OR r.LigaOrigen IN ('varias','disputada'))";

    private ?bool $ok = null;

    /** true si ya se corrió docs/sql/compras_ligue_remisiones_2026-12-03.sql (las 3 columnas). */
    public function disponible(): bool
    {
        if ($this->ok === null) {
            $r = $this->sql->selectSafe("SELECT
                CASE WHEN COL_LENGTH('TG.dbo.compras_remisiones','LigaOrigen') IS NOT NULL
                      AND COL_LENGTH('TG.dbo.compras_remisiones','LigadoPor')  IS NOT NULL
                      AND COL_LENGTH('TG.dbo.compras_remisiones','LigadoEn')   IS NOT NULL THEN 1 ELSE 0 END AS ok");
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
     * Remisiones que el planeador necesita (válidas, correo desde $desde) con su ligue actual.
     * Llaves de ComprasRemisionCruce + uuid_factura, liga_origen, ligado_por, ligado_en, nombre, estacion, fecha.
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
                   CONVERT(varchar(10), r.CorreoFecha, 23) AS fecha, e.Nombre AS estacion,
                   r.UuidFactura AS uuid_factura, r.LigaOrigen AS liga_origen, r.LigadoPor AS ligado_por,
                   CONVERT(varchar(19), r.LigadoEn, 120) AS ligado_en
            FROM " . static::TABLA . " r WITH (NOLOCK)
            LEFT JOIN TG.dbo.Estaciones e ON e.Codigo = r.Codgas
            WHERE r.CorreoFecha >= $d
              AND r.TipoDocumento IN (" . self::TIPOS . ") AND r.Estado IN ('leida','por_revisar')");
    }

    /**
     * Escribe los ligues que decidió el planeador. Solo toca remisiones todavía libres (guard en el WHERE: si alguien
     * la ligó a mano entre la lectura y la escritura, no se pisa). Devuelve cuántas filas cambiaron.
     * @param array $ligar [['uuid','remision_id','origen'], ...]
     */
    public function aplicarLigues(array $ligar, string $por = 'ligue-auto'): int
    {
        $n = 0;
        foreach ($ligar as $l) {
            $af = $this->sql->updateSafe(
                "UPDATE r SET UuidFactura = ?, LigaOrigen = ?, LigadoPor = ?, LigadoEn = SYSDATETIME()
                   FROM " . static::TABLA . " r WHERE r.Id = ? AND " . self::LIBRE,
                [(string)$l['uuid'], (string)$l['origen'], $por, (int)$l['remision_id']]);
            $n += $af === false ? 0 : (int)$af;
        }
        return $n;
    }

    /** Marca remisiones libres como 'varias' o 'disputada' (siguen libres; el automático las reintenta). */
    public function marcar(array $ids, string $marca): void
    {
        if (!in_array($marca, ComprasLigue::MARCAS_REINTENTABLES, true) || !$ids) {
            return;
        }
        $this->sql->updateSafe(
            "UPDATE r SET LigaOrigen = ? FROM " . static::TABLA . " r
              WHERE r.Id IN (" . $this->listaIds($ids) . ") AND " . self::LIBRE,
            [$marca]);
    }

    /**
     * Quita las marcas 'varias'/'disputada' que ya no aplican (la remisión dejó de ser ambigua) en remisiones libres
     * con correo desde $desde, salvo las de $conservar. Devuelve cuántas filas cambiaron.
     */
    public function soltarMarcas(array $conservar, string $desde): int
    {
        $d    = $this->fechaSql($desde);
        $excl = $conservar ? 'AND r.Id NOT IN (' . $this->listaIds($conservar) . ')' : '';
        $af = $this->sql->updateSafe(
            "UPDATE r SET LigaOrigen = NULL FROM " . static::TABLA . " r
              WHERE r.UuidFactura IS NULL AND r.LigaOrigen IN (?, ?) AND r.CorreoFecha >= $d $excl",
            ComprasLigue::MARCAS_REINTENTABLES);
        return $af === false ? 0 : (int)$af;
    }

    /** Liga a mano (cambia aunque ya estuviera ligada a otra factura). */
    public function ligarManual(string $uuid, array $remisionIds, ?string $usuario): void
    {
        $this->sql->updateSafe(
            "UPDATE r SET UuidFactura = ?, LigaOrigen = 'manual', LigadoPor = ?, LigadoEn = SYSDATETIME()
               FROM " . static::TABLA . " r WHERE r.Id IN (" . $this->listaIds($remisionIds) . ")",
            [$uuid, $usuario]);
    }

    /** Desliga a mano: queda sin factura y el automático ya no la toca ('manual_sin'). */
    public function desligarManual(int $id, ?string $usuario): void
    {
        $this->sql->updateSafe(
            "UPDATE r SET UuidFactura = NULL, LigaOrigen = 'manual_sin', LigadoPor = ?, LigadoEn = SYSDATETIME()
               FROM " . static::TABLA . " r WHERE r.Id = ?",
            [$usuario, $id]);
    }

    /** La remisión vuelve a ser candidata del automático (sin factura, sin marca). */
    public function devolverAlAutomatico(int $id): void
    {
        $this->sql->updateSafe(
            "UPDATE r SET UuidFactura = NULL, LigaOrigen = NULL, LigadoPor = NULL, LigadoEn = NULL
               FROM " . static::TABLA . " r WHERE r.Id = ?",
            [$id]);
    }

    /** Ligue actual de una remisión: ['uuid_factura','liga_origen'] o null si no existe. */
    public function ligueDeRemision(int $id): ?array
    {
        $r = $this->sql->selectSafe(
            "SELECT r.UuidFactura AS uuid_factura, r.LigaOrigen AS liga_origen
               FROM " . static::TABLA . " r WITH (NOLOCK) WHERE r.Id = ?", [$id]);
        return !empty($r) ? $r[0] : null;
    }

    /**
     * Remisiones ligadas a facturas con fecha en [$desde, $hasta], agrupadas por UUID de factura. Cualquier tipo y estado
     * (un ligue manual puede ser de un documento que el automático no usaría).
     * @return array|false  uuid => [filas]
     */
    public function ligadasPorUuid(string $desde, string $hasta)
    {
        if (!$this->disponible()) {
            return false;
        }
        $d = $this->fechaSql($desde);
        $h = $this->fechaSql($hasta);
        $rows = $this->sql->selectSafe("
            SELECT r.UuidFactura AS uuid_factura, r.Id AS id, r.Codgas AS codgas, r.TipoDocumento AS tipo, r.Estado AS estado,
                   r.Bol AS bol, r.Placas AS placas, r.Transportista AS transportista, r.NombreOriginal AS nombre,
                   r.LigaOrigen AS liga_origen, r.LigadoPor AS ligado_por,
                   CONVERT(varchar(19), r.CorreoFecha, 120) AS correo_fecha
            FROM " . static::TABLA . " r WITH (NOLOCK)
            WHERE r.UuidFactura IN (
                SELECT f.UUID COLLATE DATABASE_DEFAULT FROM TG.dbo.FacturasRecibidas f WITH (NOLOCK)
                WHERE f.Fecha >= $d AND f.Fecha < DATEADD(day, 1, $h))");
        if ($rows === false) {
            return false;
        }
        $por = [];
        foreach ($rows as $x) {
            $por[$x['uuid_factura']][] = $x;
        }
        return $por;
    }
}

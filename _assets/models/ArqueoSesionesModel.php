<?php

/**
 * Sesiones de arqueo simultáneo Dollar2Go.
 * Tabla: [TG].[dbo].[arqueo_sesiones]
 * Ciclo de estado: programado -> abierto -> cerrado (cerrado es inmutable).
 */
class ArqueoSesionesModel extends Model
{
    /**
     * Lista las sesiones de un tipo ('simultaneo' | 'mensual'), DESC por
     * fecha, con el conteo de cajas completadas vs total.
     */
    public function all(string $tipo = 'simultaneo'): array
    {
        $query = "
            SELECT  s.id,
                    s.nombre,
                    s.fecha,
                    s.estado,
                    s.tipo,
                    s.created_by,
                    s.closed_by,
                    s.closed_at,
                    s.created_at,
                    (SELECT COUNT(*) FROM [TG].[dbo].[arqueo_cajas] c
                        WHERE c.sesion_id = s.id) AS total_cajas,
                    (SELECT COUNT(*) FROM [TG].[dbo].[arqueo_cajas] c
                        WHERE c.sesion_id = s.id AND c.estado = 'completado') AS cajas_completadas
            FROM [TG].[dbo].[arqueo_sesiones] s
            WHERE s.deleted_at IS NULL AND s.tipo = ?
            ORDER BY s.fecha DESC, s.id DESC;
        ";
        return $this->sql->select($query, [$tipo]) ?: [];
    }

    public function find($id)
    {
        $rows = $this->sql->select(
            "SELECT * FROM [TG].[dbo].[arqueo_sesiones] WHERE id = ? AND deleted_at IS NULL;",
            [$id]
        );
        return $rows ? $rows[0] : false;
    }

    /**
     * Crea la sesión y devuelve su id. Simultáneo nace 'programado';
     * mensual nace 'abierto' (lo decide el controlador).
     */
    public function create(string $nombre, string $fecha, int $created_by, string $tipo = 'simultaneo', string $estado = 'programado')
    {
        $query = "
            INSERT INTO [TG].[dbo].[arqueo_sesiones]
                ([nombre],[fecha],[estado],[tipo],[created_by],[created_at])
            VALUES (?, ?, ?, ?, ?, GETDATE());
        ";
        return $this->sql->insert($query, [$nombre, $fecha, $estado, $tipo, $created_by]);
    }

    /**
     * Cambia el estado de la sesión. Para 'cerrado' guarda quién y cuándo.
     */
    public function set_estado(int $id, string $estado, ?int $user_id = null): bool
    {
        if ($estado === 'cerrado') {
            $query = "
                UPDATE [TG].[dbo].[arqueo_sesiones]
                SET [estado] = 'cerrado', [closed_by] = ?, [closed_at] = GETDATE()
                WHERE id = ?;
            ";
            return (bool) $this->sql->update($query, [$user_id, $id]);
        }

        $query = "UPDATE [TG].[dbo].[arqueo_sesiones] SET [estado] = ? WHERE id = ?;";
        return (bool) $this->sql->update($query, [$estado, $id]);
    }

    /**
     * Soft delete: marca la sesión como eliminada (all()/find() ya no la ven).
     */
    public function soft_delete(int $id, int $user_id): bool
    {
        $query = "
            UPDATE [TG].[dbo].[arqueo_sesiones]
            SET [deleted_at] = GETDATE(), [deleted_by] = ?
            WHERE id = ? AND deleted_at IS NULL;
        ";
        return (bool) $this->sql->update($query, [$user_id, $id]);
    }

    /**
     * Número de cajas que aún NO están completadas en la sesión.
     */
    public function count_pendientes(int $sesion_id): int
    {
        $rows = $this->sql->select(
            "SELECT COUNT(*) AS n FROM [TG].[dbo].[arqueo_cajas]
             WHERE sesion_id = ? AND estado <> 'completado';",
            [$sesion_id]
        );
        return $rows ? (int) $rows[0]['n'] : 0;
    }
}

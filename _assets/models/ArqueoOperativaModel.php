<?php

/**
 * Auditoría operativa de los arqueos MENSUALES (checklist por sucursal).
 * Tablas: [TG].[dbo].[arqueo_op_items] (catálogo),
 *         [TG].[dbo].[arqueo_op_auditorias] (una por sesión + sucursal),
 *         [TG].[dbo].[arqueo_op_detalle] (resultado por punto).
 * Schema: docs/sql/arqueo_operativa.sql
 */
class ArqueoOperativaModel extends Model
{
    const SECCIONES = ['operativa', 'imagen', 'mobiliario', 'seguridad', 'legal'];
    const RESULTADOS = ['cumple', 'no_cumple', 'no_aplica', 'pendiente'];

    /** Puntos activos del catálogo, en el orden del formato. */
    public function items(): array
    {
        return $this->sql->select(
            "SELECT id, seccion, grupo, orden, descripcion, puntos
             FROM [TG].[dbo].[arqueo_op_items]
             WHERE activo = 1
             ORDER BY CASE seccion WHEN 'operativa' THEN 1 WHEN 'imagen' THEN 2
                                   WHEN 'mobiliario' THEN 3 WHEN 'seguridad' THEN 4 ELSE 5 END,
                      orden, id;"
        ) ?: [];
    }

    public function find(int $sesion_id, int $sucursal_id)
    {
        $rows = $this->sql->select(
            "SELECT * FROM [TG].[dbo].[arqueo_op_auditorias] WHERE sesion_id = ? AND sucursal_id = ?;",
            [$sesion_id, $sucursal_id]
        );
        return $rows ? $rows[0] : false;
    }

    /** Detalle de una auditoría indexado por item_id. */
    public function detalle(int $auditoria_id): array
    {
        $rows = $this->sql->select(
            "SELECT item_id, puntos, resultado, hallazgo
             FROM [TG].[dbo].[arqueo_op_detalle] WHERE auditoria_id = ?;",
            [$auditoria_id]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['item_id']] = $r;
        }
        return $out;
    }

    /** Todas las auditorías de la sesión con sus calificaciones: [sucursal_id => fila]. */
    public function by_sesion(int $sesion_id): array
    {
        $rows = $this->sql->select(
            "SELECT sucursal_id, cajero_nombre, auditor_nombre, fecha, cal_operativa, cal_imagen,
                    cal_mobiliario, cal_seguridad, cal_legal, cal_final, pendientes
             FROM [TG].[dbo].[arqueo_op_auditorias] WHERE sesion_id = ?;",
            [$sesion_id]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['sucursal_id']] = $r;
        }
        return $out;
    }

    /** Calificación final y pendientes de cada sucursal de la sesión: [sucursal_id => fila]. */
    public function resumen_by_sesion(int $sesion_id): array
    {
        $rows = $this->sql->select(
            "SELECT sucursal_id, cal_final, pendientes
             FROM [TG].[dbo].[arqueo_op_auditorias] WHERE sesion_id = ?;",
            [$sesion_id]
        ) ?: [];
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['sucursal_id']] = $r;
        }
        return $out;
    }

    /**
     * Inserta o actualiza el encabezado y reemplaza el detalle completo.
     * Debe llamarse dentro de una transacción abierta por el controlador.
     * Devuelve el id de la auditoría o false.
     */
    public function guardar(int $sesion_id, int $sucursal_id, array $enc, array $cal, array $detalle, ?int $user_id)
    {
        $existente = $this->find($sesion_id, $sucursal_id);
        $params_cal = [
            $cal['operativa'], $cal['imagen'], $cal['mobiliario'], $cal['seguridad'], $cal['legal'],
            $cal['final'], $cal['pendientes'],
        ];

        if ($existente) {
            $id = (int) $existente['id'];
            $ok = $this->sql->update(
                "UPDATE [TG].[dbo].[arqueo_op_auditorias] SET
                    cajero_nombre = ?, encargado_nombre = ?, auditor_nombre = ?, fecha = CAST(? AS DATE),
                    cal_operativa = ?, cal_imagen = ?, cal_mobiliario = ?, cal_seguridad = ?, cal_legal = ?,
                    cal_final = ?, pendientes = ?, updated_by = ?, updated_at = GETDATE()
                 WHERE id = ?;",
                array_merge(
                    [$enc['cajero_nombre'], $enc['encargado_nombre'], $enc['auditor_nombre'], $enc['fecha']],
                    $params_cal,
                    [$user_id, $id]
                )
            );
            if (!$ok) {
                return false;
            }
            $this->sql->delete("DELETE FROM [TG].[dbo].[arqueo_op_detalle] WHERE auditoria_id = ?;", [$id]);
        } else {
            $id = $this->sql->insert(
                "INSERT INTO [TG].[dbo].[arqueo_op_auditorias]
                    (sesion_id, sucursal_id, cajero_nombre, encargado_nombre, auditor_nombre, fecha,
                     cal_operativa, cal_imagen, cal_mobiliario, cal_seguridad, cal_legal, cal_final, pendientes,
                     created_by, updated_by)
                 VALUES (?, ?, ?, ?, ?, CAST(? AS DATE), ?, ?, ?, ?, ?, ?, ?, ?, ?);",
                array_merge(
                    [$sesion_id, $sucursal_id, $enc['cajero_nombre'], $enc['encargado_nombre'], $enc['auditor_nombre'], $enc['fecha']],
                    $params_cal,
                    [$user_id, $user_id]
                )
            );
            if (!$id) {
                return false;
            }
            $id = (int) $id;
        }

        foreach ($detalle as $d) {
            $ok = $this->sql->insert(
                "INSERT INTO [TG].[dbo].[arqueo_op_detalle] (auditoria_id, item_id, puntos, resultado, hallazgo)
                 VALUES (?, ?, ?, ?, ?);",
                [$id, $d['item_id'], $d['puntos'], $d['resultado'], $d['hallazgo']]
            );
            if (!$ok) {
                return false;
            }
        }
        return $id;
    }
}

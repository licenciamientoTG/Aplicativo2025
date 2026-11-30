<?php
class MonitorModel extends Model {

    /**
     * Estaciones activas para el monitor de tanques. Servidor/BaseDatos solo se
     * usan para saber si la estación tiene telemetría; no se exponen al cliente.
     */
    function get_estaciones(): array {
        $rows = $this->sql->select(
            "SELECT Codigo, Nombre, Estacion, Ciudad, grupo, estructura, lat, lng, Servidor, BaseDatos
             FROM [TG].[dbo].[Estaciones]
             WHERE activa = 1 AND Codigo > 0
             ORDER BY Codigo"
        );
        $estaciones = [];
        foreach ($rows as $row) {
            $estaciones[] = [
                'codigo' => (int)$row['Codigo'],
                'nombre' => $row['Nombre'],
                'estacion' => $row['Estacion'],
                'ciudad' => $row['Ciudad'],
                'tag' => $row['grupo'],
                'zona' => $row['estructura'],
                'lat' => ($row['lat'] === null || $row['lat'] === '') ? null : (float)$row['lat'],
                'lng' => ($row['lng'] === null || $row['lng'] === '') ? null : (float)$row['lng'],
                'tiene_telemetria' => trim((string)($row['Servidor'] ?? '')) !== ''
                    && trim((string)($row['BaseDatos'] ?? '')) !== '',
            ];
        }
        return $estaciones;
    }

    /**
     * Venta diaria por producto de una estación (snapshot merma_diaria, suma de turnos)
     * entre dos fechas Y-m-d inclusive.
     *
     * Usa selectSafe: select() hace die() ante un error de BD y tumbaría la petición.
     * Un resultado vacío legítimo devuelve []; un error de consulta lanza RuntimeException.
     *
     * @return array<int, array{fecha: string, producto: string, litros: float}>
     * @throws RuntimeException si la consulta falla
     */
    function get_ventas_diarias(int $codgas, string $desde, string $hasta): array {
        $rows = $this->sql->selectSafe(
            "SELECT CONVERT(varchar(10), fecha, 23) AS fecha, producto, SUM(ventas_reales) AS litros
             FROM [TG].[dbo].[merma_diaria]
             WHERE codgas = ? AND fecha >= ? AND fecha <= ?
             GROUP BY fecha, producto
             ORDER BY fecha",
            [$codgas, $desde, $hasta]
        );
        if ($rows === false) {
            throw new RuntimeException('No se pudo consultar las ventas diarias');
        }
        $ventas = [];
        foreach ($rows as $row) {
            $ventas[] = [
                'fecha' => (string)$row['fecha'],
                'producto' => (string)($row['producto'] ?? ''),
                'litros' => (float)($row['litros'] ?? 0),
            ];
        }
        return $ventas;
    }
}

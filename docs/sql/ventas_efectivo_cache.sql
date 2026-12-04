/*
  Cache mensual del dashboard de efectivo.
  Afecta solo a TG. No modifica SG12 ni crea índices.
  Reejecutable en SQL Server / DBeaver.
  Compatibilidad: la aplicación accede a la tabla con nombre de tres partes
  [TG].[dbo].[ventas_efectivo_cache] desde la conexión central.
  Datos: agregados derivados por fecha y turno; no almacena despachos fuente.
*/
IF OBJECT_ID(N'dbo.ventas_efectivo_cache', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.ventas_efectivo_cache
    (
        anio int NOT NULL,
        mes tinyint NOT NULL,
        payload_json nvarchar(max) NOT NULL,
        actualizado_utc datetime2(0) NOT NULL,
        CONSTRAINT CK_ventas_efectivo_cache_mes CHECK (mes BETWEEN 1 AND 12)
    );
END;

/* Rollback (elimina únicamente el contenido derivado de esta caché):
DROP TABLE dbo.ventas_efectivo_cache;
*/

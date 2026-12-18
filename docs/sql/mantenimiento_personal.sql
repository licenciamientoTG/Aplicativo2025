USE [TG];
IF OBJECT_ID(N'dbo.MantenimientoCambioEstacion', N'U') IS NULL
BEGIN
 CREATE TABLE dbo.MantenimientoCambioEstacion (Id int IDENTITY PRIMARY KEY, UsuarioId int NOT NULL, Origen int NOT NULL, Destino int NOT NULL, ActorId int NOT NULL, OcurridoEn datetime2 NOT NULL CONSTRAINT DF_MantenimientoCambioEstacion_Fecha DEFAULT SYSDATETIME(), CONSTRAINT CK_MantenimientoCambioEstacion_Distinta CHECK (Origen<>Destino));
 CREATE INDEX IX_MantenimientoCambioEstacion_Usuario ON dbo.MantenimientoCambioEstacion(UsuarioId,Id DESC);
END;
-- La tabla conserva el historial de cambios posteriores a su instalación.

-- Ejecutar en TG antes de habilitar la emisión de folios.
USE TG;
SET XACT_ABORT ON;
BEGIN TRY
BEGIN TRANSACTION;
IF OBJECT_ID('dbo.BitacoraMantenimientoFolioSecuencia','U') IS NULL
    CREATE TABLE dbo.BitacoraMantenimientoFolioSecuencia (
        Estacion int NOT NULL PRIMARY KEY,
        UltimoFolio bigint NOT NULL CHECK (UltimoFolio >= 0)
    );
IF OBJECT_ID('dbo.BitacoraMantenimientoEmision','U') IS NULL
    CREATE TABLE dbo.BitacoraMantenimientoEmision (
        Id bigint IDENTITY(1,1) NOT NULL PRIMARY KEY,
        Estacion int NOT NULL,
        FechaDesde date NOT NULL,
        FechaHasta date NOT NULL,
        UsuarioId int NOT NULL,
        EmitidoEn datetime2 NOT NULL DEFAULT SYSDATETIME(),
        PrimerFolio bigint NOT NULL,
        UltimoFolio bigint NOT NULL,
        CantidadRegistros int NOT NULL,
        CHECK (FechaDesde <= FechaHasta AND PrimerFolio > 0 AND UltimoFolio >= PrimerFolio AND CantidadRegistros >= 0)
    );
IF OBJECT_ID('dbo.BitacoraMantenimientoFolioPagina','U') IS NULL
    CREATE TABLE dbo.BitacoraMantenimientoFolioPagina (
        EmisionId bigint NOT NULL REFERENCES dbo.BitacoraMantenimientoEmision(Id),
        Folio bigint NOT NULL,
        Tipo varchar(10) NOT NULL CHECK (Tipo IN ('principal','anexo')),
        RegistroId int NULL,
        PRIMARY KEY (EmisionId,Folio),
        CHECK ((Tipo='principal' AND RegistroId IS NULL) OR (Tipo='anexo' AND RegistroId IS NOT NULL))
    );

IF OBJECT_ID('dbo.BitacoraMantenimientoFolioDetalle','U') IS NULL
    CREATE TABLE dbo.BitacoraMantenimientoFolioDetalle (
        EmisionId bigint NOT NULL,
        Folio bigint NOT NULL,
        RegistroId int NOT NULL,
        Orden int NOT NULL CHECK (Orden > 0),
        PRIMARY KEY (EmisionId,Folio,Orden),
        FOREIGN KEY (EmisionId,Folio) REFERENCES dbo.BitacoraMantenimientoFolioPagina(EmisionId,Folio)
    );
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID('dbo.BitacoraMantenimientoRegistro') AND name='IX_BitacoraRegistro_Folios')
    CREATE INDEX IX_BitacoraRegistro_Folios ON dbo.BitacoraMantenimientoRegistro(Estacion,FechaBitacora,Id);
COMMIT TRANSACTION;
END TRY
BEGIN CATCH
    IF @@TRANCOUNT > 0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;

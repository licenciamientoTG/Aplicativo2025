-- /pld → Control de avisos: seguimiento de la presentación de cada aviso
-- (razón social + cliente + mes). Idempotente.
USE [TG];
GO

IF OBJECT_ID('dbo.pld_avisos_control') IS NULL
CREATE TABLE dbo.pld_avisos_control (
    codemp          INT           NOT NULL,   -- razón social que emitió (SG12.Gasolineras.codemp)
    cliente_clave   VARCHAR(20)   NOT NULL,   -- RFC, o SINRFC-<codcli>
    mes             CHAR(7)       NOT NULL,   -- AAAA-MM
    fecha_envio     DATE          NULL,
    folio_acuse     NVARCHAR(60)  NULL,
    folio_portal    NVARCHAR(60)  NULL,
    observaciones   NVARCHAR(500) NULL,
    actualizado_por INT           NOT NULL,
    actualizado_at  DATETIME      NOT NULL DEFAULT GETDATE(),
    CONSTRAINT PK_pld_avisos_control PRIMARY KEY (codemp, cliente_clave, mes)
);
GO

-- UMA 2024: sin ella no se puede consultar el año 2025 (enero 2025 aún usa la de 2024)
INSERT INTO dbo.pld_uma (vigente_desde, valor)
SELECT '2024-02-01', 108.57
WHERE NOT EXISTS (SELECT 1 FROM dbo.pld_uma WHERE vigente_desde = '2024-02-01');
GO

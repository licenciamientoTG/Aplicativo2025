-- PLD persona física (RCG Anexo 3, DOF 07/08/2026):
--  * renglón propio para la Constancia de Situación Fiscal (opcional; si está vigente cubre CURP/cédula y domicilio)
--  * casilla "el domicilio coincide con el de la identificación" (no se pide comprobante)
-- Correr ANTES de subir el código. Idempotente.
USE [TG];
GO

IF COL_LENGTH('dbo.pld_expedientes', 'domicilio_coincide_id') IS NULL
    ALTER TABLE dbo.pld_expedientes ADD domicilio_coincide_id BIT NOT NULL
        CONSTRAINT DF_pld_expedientes_domicilio_id DEFAULT 0;
GO

INSERT INTO dbo.pld_doc_tipos (codigo, nombre, aplica_a, obligatorio)
SELECT 'constancia_situacion_fiscal', N'Constancia de Situación Fiscal (CSF)', 'fisica', 0
WHERE NOT EXISTS (SELECT 1 FROM dbo.pld_doc_tipos WHERE codigo = 'constancia_situacion_fiscal' AND aplica_a = 'fisica');
GO

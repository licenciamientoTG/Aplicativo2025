-- TG6: razón social por cliente (spec 2026-12-02-tg6-razon-social-cliente-design.md)
-- Agrega la columna; NO la llena. La carga inicial es:  php tools/tg6_razon_social.php --aplicar
-- (vista previa sin escribir:  php tools/tg6_razon_social.php)
-- Razón social = TG.dbo.Estaciones.codemp (SG12.dbo.Empresas.cod) cuando el cliente consume en una sola.
IF COL_LENGTH('TGV2.dbo.ClientesTG6', 'razon_social_cod') IS NULL
    ALTER TABLE [TGV2].[dbo].[ClientesTG6] ADD razon_social_cod INT NULL;

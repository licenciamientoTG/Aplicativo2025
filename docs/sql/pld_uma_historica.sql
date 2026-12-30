-- PLD: UMA diaria para consultar desde 2022 (la de 2021 rige hasta el 31/01/2022). Idempotente.
USE [TG];
GO

INSERT INTO dbo.pld_uma (vigente_desde, valor)
SELECT v.vigente_desde, v.valor
FROM (VALUES ('2021-02-01', 89.62), ('2022-02-01', 96.22), ('2023-02-01', 103.74)) AS v(vigente_desde, valor)
WHERE NOT EXISTS (SELECT 1 FROM dbo.pld_uma u WHERE u.vigente_desde = v.vigente_desde);
GO

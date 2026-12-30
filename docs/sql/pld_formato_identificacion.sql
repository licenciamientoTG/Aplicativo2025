-- PLD: "Formato de identificación del cliente", documento obligatorio en persona física y moral. Idempotente.
USE [TG];
GO

INSERT INTO dbo.pld_doc_tipos (codigo, nombre, aplica_a, obligatorio)
SELECT 'formato_identificacion', N'Formato de identificación del cliente', v.aplica_a, 1
FROM (VALUES ('fisica'), ('moral')) AS v(aplica_a)
WHERE NOT EXISTS (SELECT 1 FROM dbo.pld_doc_tipos t WHERE t.codigo = 'formato_identificacion' AND t.aplica_a = v.aplica_a);
GO

/*
  Remisiones R3 (cruce remisión <-> factura). Base: TG. Lo corre el usuario; es idempotente.
  Diseño: docs/superpowers/specs/2026-12-01-compras-remisiones-r3-cruce-design.md
  Qué agrega:
    - FacturasRecibidas.NoPedido      pedido Pemex de la factura MGC (NoOrden de la addenda / "No. de Orden")
    - compras_remisiones.Pedido       pedido leído en la carta porte (número de pedido)
    - compras_remisiones.RemisionRp   RP de Pemex leído en Observaciones (RP-617-65750-30/11/2026-860042)
  Y rellena Pedido de las remisiones ya leídas desde CamposJson.
*/
USE TG;
GO

IF COL_LENGTH('dbo.FacturasRecibidas', 'NoPedido') IS NULL
    ALTER TABLE dbo.FacturasRecibidas ADD NoPedido VARCHAR(30) NULL;
GO
IF COL_LENGTH('dbo.compras_remisiones', 'Pedido') IS NULL
    ALTER TABLE dbo.compras_remisiones ADD Pedido VARCHAR(30) NULL;
GO
IF COL_LENGTH('dbo.compras_remisiones', 'RemisionRp') IS NULL
    ALTER TABLE dbo.compras_remisiones ADD RemisionRp VARCHAR(60) NULL;
GO

/* Sin índices: el cruce se arma en PHP con el rango de fechas y nada consulta por estas columnas. Los índices filtrados
   exigen QUOTED_IDENTIFIER ON en toda escritura (sqlcmd sin -I, SP viejos) y agregarían costo a FacturasRecibidas.
   Si se corrió una versión anterior de este script que los creó, se quitan aquí. */
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_factrec_nopedido' AND object_id = OBJECT_ID('dbo.FacturasRecibidas'))
    DROP INDEX IX_factrec_nopedido ON dbo.FacturasRecibidas;
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_comprem_pedido' AND object_id = OBJECT_ID('dbo.compras_remisiones'))
    DROP INDEX IX_comprem_pedido ON dbo.compras_remisiones;
IF EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_comprem_rp' AND object_id = OBJECT_ID('dbo.compras_remisiones'))
    DROP INDEX IX_comprem_rp ON dbo.compras_remisiones;
GO

/* Relleno de Pedido desde lo que ya leyó Gemini (solo dígitos, 4 a 8) */
UPDATE r
   SET Pedido = x.p
  FROM dbo.compras_remisiones r
 CROSS APPLY (
        SELECT MAX(CASE WHEN JSON_VALUE(d.value, '$.pedido') NOT LIKE '%[^0-9]%'
                         AND LEN(JSON_VALUE(d.value, '$.pedido')) BETWEEN 4 AND 8
                        THEN JSON_VALUE(d.value, '$.pedido') END) AS p
          FROM OPENJSON(CASE WHEN ISJSON(r.CamposJson) = 1 THEN r.CamposJson END, '$.documentos') d
       ) x
 WHERE r.Pedido IS NULL
   AND r.CamposJson IS NOT NULL
   AND ISJSON(r.CamposJson) = 1
   AND x.p IS NOT NULL;
GO

/* Verificación */
SELECT (SELECT COUNT(*) FROM dbo.compras_remisiones WHERE Pedido IS NOT NULL) AS remisiones_con_pedido,
       COL_LENGTH('dbo.FacturasRecibidas', 'NoPedido')        AS col_nopedido,
       COL_LENGTH('dbo.compras_remisiones', 'RemisionRp')     AS col_rp;
GO

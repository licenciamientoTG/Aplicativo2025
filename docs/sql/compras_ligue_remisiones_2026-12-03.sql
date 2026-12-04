/*
  Ligue guardado remisión <-> factura (compras de combustible). Base: TG. Lo corre el usuario; es idempotente.
  Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md

  El ligue se guarda en compras_remisiones.UuidFactura (ya existe, vacía): el UUID de la factura (FacturasRecibidas.UUID).
  Qué agrega a TG.dbo.compras_remisiones:
    - LigaOrigen  NULL = nunca procesada por el ligue.
                  Automático: rp, rp_bol, exacta, candidato, pedido (la regla del cruce que ligó).
                  Manual:     manual (con UuidFactura)  |  manual_sin (el usuario la desligó o dijo que no es de ninguna factura).
                  Marcas que el automático reintenta en cada corrida: varias (hay más de una candidata), disputada (dos facturas
                  la reclaman). Siguen "libres": UuidFactura NULL.
    - LigadoPor   'ligue-auto' o el nombre del usuario que ligó.
    - LigadoEn    cuándo se escribió el ligue.

  El proceso automático (cron\ligar_remisiones.php) solo toma remisiones con UuidFactura NULL y LigaOrigen NULL / varias / disputada.
  Lo manual y lo ya ligado no se toca. El historial de cambios manuales queda en compras_audit_log.
*/
USE TG;
GO

IF COL_LENGTH('dbo.compras_remisiones', 'LigaOrigen') IS NULL
    ALTER TABLE dbo.compras_remisiones ADD LigaOrigen VARCHAR(20) NULL;
GO
IF COL_LENGTH('dbo.compras_remisiones', 'LigadoPor') IS NULL
    ALTER TABLE dbo.compras_remisiones ADD LigadoPor VARCHAR(100) NULL;
GO
IF COL_LENGTH('dbo.compras_remisiones', 'LigadoEn') IS NULL
    ALTER TABLE dbo.compras_remisiones ADD LigadoEn DATETIME2(0) NULL;
GO

/* El panel «Remisiones por ligar» y el proceso automático filtran por LigaOrigen y fecha del correo. */
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_comprem_liga' AND object_id = OBJECT_ID('dbo.compras_remisiones'))
    CREATE INDEX IX_comprem_liga ON dbo.compras_remisiones (LigaOrigen, CorreoFecha);
GO

/* Verificación: las 3 columnas existen y la tabla sigue sin ligues (hasta que corra el proceso) */
SELECT COL_LENGTH('dbo.compras_remisiones', 'LigaOrigen') AS LigaOrigen,
       COL_LENGTH('dbo.compras_remisiones', 'LigadoPor')  AS LigadoPor,
       COL_LENGTH('dbo.compras_remisiones', 'LigadoEn')   AS LigadoEn,
       (SELECT COUNT(*) FROM dbo.compras_remisiones)                              AS remisiones,
       (SELECT COUNT(UuidFactura) FROM dbo.compras_remisiones)                    AS con_uuid_factura,
       (SELECT COUNT(*) FROM sys.indexes WHERE name = 'IX_comprem_liga')          AS indice;
GO

/*
  Ligue guardado remisión <-> factura (compras de combustible). Base: TG. Lo corre el usuario; es idempotente.
  Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md

  Un enlace = (remisión, UUID de la factura). Es muchos a muchos porque pasa en la práctica: una factura tiene varias
  remisiones (carta porte + remisión del proveedor) y una remisión puede tener varias facturas (una pipa facturada en dos
  facturas con el mismo BOL: 33 casos en 21-30 nov). Por eso NO se usa compras_remisiones.UuidFactura (queda sin uso).

  Qué crea:
    - TG.dbo.compras_remision_factura  los enlaces. Origen:
        automático:  exacta | rp | rp_bol | candidato | pedido  (la regla del cruce que ligó)
        manual:      manual   (lo ligó un usuario; el automático ya no toca esa remisión ni esa factura)
        quitada:     un usuario quitó este par; el automático no lo vuelve a ligar
    - compras_remisiones.LigaMarca  marca de la remisión (sin enlaces):
        varias      hay más de una candidata para la factura (el automático reintenta en cada corrida)
        disputada   dos facturas la reclaman solo con llave débil (pedido/candidato); reintenta
        manual_sin  un usuario la descartó: no es de ninguna factura; el automático no la toca

  El historial de cambios manuales queda en compras_audit_log. El proceso automático solo AGREGA enlaces
  (cron\ligar_remisiones.php): nunca quita ni cambia uno.
*/
USE TG;
GO

IF OBJECT_ID('dbo.compras_remision_factura', 'U') IS NULL
    CREATE TABLE dbo.compras_remision_factura (
        RemisionId  BIGINT       NOT NULL,
        UuidFactura VARCHAR(50)  NOT NULL,
        Origen      VARCHAR(20)  NOT NULL,
        LigadoPor   VARCHAR(100) NULL,
        LigadoEn    DATETIME2(0) NOT NULL CONSTRAINT DF_comprem_fac_en DEFAULT SYSDATETIME(),
        CONSTRAINT PK_compras_remision_factura PRIMARY KEY (RemisionId, UuidFactura)
    );
GO

/* La pantalla busca por UUID de factura; el panel y el proceso, por remisión (cubierto por la PK). */
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = 'IX_comprem_fac_uuid' AND object_id = OBJECT_ID('dbo.compras_remision_factura'))
    CREATE INDEX IX_comprem_fac_uuid ON dbo.compras_remision_factura (UuidFactura) INCLUDE (RemisionId, Origen);
GO

IF COL_LENGTH('dbo.compras_remisiones', 'LigaMarca') IS NULL
    ALTER TABLE dbo.compras_remisiones ADD LigaMarca VARCHAR(20) NULL;
GO

/* Verificación: existen la tabla y la columna, sin enlaces todavía (hasta que corra el proceso) */
SELECT OBJECT_ID('dbo.compras_remision_factura', 'U')                    AS tabla_enlaces,
       COL_LENGTH('dbo.compras_remisiones', 'LigaMarca')                 AS LigaMarca,
       (SELECT COUNT(*) FROM dbo.compras_remision_factura)               AS enlaces,
       (SELECT COUNT(*) FROM dbo.compras_remisiones)                     AS remisiones;
GO

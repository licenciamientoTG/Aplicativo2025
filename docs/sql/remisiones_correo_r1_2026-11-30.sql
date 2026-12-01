/*
  Remisiones por correo, fase R1 (descarga a la NAS, sin leer el contenido).
  Base: TG. Lo corre el usuario; es idempotente (se puede volver a correr).
  Diseño: docs/superpowers/specs/2026-11-05-compras-remisiones-correo-design.md (§5.3)
  Código: ApiER api/remisiones_correo/
*/
USE TG;
GO

/* 1. Un renglón por correo revisado (dedupe por Buzon + GmailId) */
IF OBJECT_ID('dbo.RemisionesCorreoMensajes') IS NULL
BEGIN
    CREATE TABLE dbo.RemisionesCorreoMensajes (
        Id          INT IDENTITY(1,1) CONSTRAINT PK_RemisionesCorreoMensajes PRIMARY KEY,
        Buzon       VARCHAR(100)  NOT NULL,
        GmailId     VARCHAR(32)   NOT NULL,
        Codgas      INT           NULL,            -- estación (Estaciones.Codigo) según el remitente
        Remitente   VARCHAR(150)  NULL,
        Asunto      VARCHAR(300)  NULL,
        BolAsunto   VARCHAR(60)   NULL,            -- BOL que trae el asunto ("BOL 1269667"), a veces dos
        FechaCorreo DATETIME2(0)  NULL,            -- hora local de Juárez
        Adjuntos    INT           NOT NULL CONSTRAINT DF_RemCorMsj_Adj DEFAULT 0,
        Estado      VARCHAR(25)   NOT NULL,        -- descargado / omitido / sin_adjunto / sin_estacion / error
        Detalle     VARCHAR(500)  NULL,
        Creado      DATETIME2(0)  NOT NULL CONSTRAINT DF_RemCorMsj_Creado DEFAULT SYSDATETIME()
    );
    CREATE UNIQUE INDEX UX_RemCorMsj_Gmail ON dbo.RemisionesCorreoMensajes (Buzon, GmailId);
    CREATE INDEX IX_RemCorMsj_Estacion ON dbo.RemisionesCorreoMensajes (Codgas, FechaCorreo);
END
GO

/* 2. Un renglón por archivo guardado en la NAS. R1 solo llena lo del correo y el archivo;
      las columnas de lectura (R2) quedan en NULL y Estado = 'sin_leer'. */
IF OBJECT_ID('dbo.compras_remisiones') IS NULL
BEGIN
    CREATE TABLE dbo.compras_remisiones (
        Id              BIGINT IDENTITY(1,1) CONSTRAINT PK_compras_remisiones PRIMARY KEY,
        -- origen (R1)
        Buzon           VARCHAR(100)  NOT NULL,
        GmailId         VARCHAR(32)   NOT NULL,
        Codgas          INT           NULL,
        NombreOriginal  VARCHAR(260)  NULL,
        Mime            VARCHAR(100)  NULL,
        Bytes           INT           NULL,
        EnLinea         BIT           NOT NULL CONSTRAINT DF_comprem_enlinea DEFAULT 0,  -- pegado en el cuerpo (capturas)
        HashArchivo     CHAR(64)      NOT NULL,    -- SHA-256 del contenido
        RutaArchivo     VARCHAR(400)  NOT NULL,    -- lógica: combustible\remisiones\<estación>\<AAAA-MM>\...
        BolAsunto       VARCHAR(60)   NULL,
        CorreoRemitente VARCHAR(150)  NULL,
        CorreoAsunto    VARCHAR(300)  NULL,
        CorreoFecha     DATETIME2(0)  NULL,
        -- lectura (R2): solo campos concretos, no se guarda el texto OCR
        Estado          VARCHAR(20)   NOT NULL CONSTRAINT DF_comprem_estado DEFAULT 'sin_leer',
                                                    -- sin_leer / por_revisar / ligada / sin_factura / descartada
        TipoDocumento   VARCHAR(30)   NULL,        -- carta_porte_pemex / tira / remision_proveedor / cfdi_carta_porte / captura_controlgas / incremento / otro
        Bol             VARCHAR(30)   NULL,
        BolCandidatos   VARCHAR(200)  NULL,
        FolioRemision   VARCHAR(40)   NULL,
        FechaDescarga   DATE          NULL,
        Producto        VARCHAR(40)   NULL,
        Litros          DECIMAL(14,3) NULL,
        Monto           DECIMAL(14,2) NULL,
        Transportista   VARCHAR(120)  NULL,
        Placas          VARCHAR(40)   NULL,
        CamposJson      NVARCHAR(MAX) NULL,        -- campos que devolvió Gemini (auditoría)
        LeidoCon        VARCHAR(12)   NULL,        -- tesseract / gemini / ambos / manual
        -- cruce (R3)
        UuidFactura     VARCHAR(40)   NULL,
        Nrotrn          INT           NULL,        -- recepción de ControlGas
        -- control
        Creado          DATETIME2(0)  NOT NULL CONSTRAINT DF_comprem_creado DEFAULT SYSDATETIME(),
        UpdatedBy       VARCHAR(100)  NULL,
        Updated         DATETIME2(0)  NULL
    );
    CREATE UNIQUE INDEX UX_comprem_archivo ON dbo.compras_remisiones (Buzon, GmailId, HashArchivo);
    CREATE INDEX IX_comprem_bol     ON dbo.compras_remisiones (Bol);
    CREATE INDEX IX_comprem_estac   ON dbo.compras_remisiones (Codgas, CorreoFecha);
    CREATE INDEX IX_comprem_factura ON dbo.compras_remisiones (UuidFactura);
    CREATE INDEX IX_comprem_estado  ON dbo.compras_remisiones (Estado);
END
GO

/* 3. Semáforo por estación: último correo recibido y último ciclo bueno (lo lee el monitoreo) */
IF OBJECT_ID('dbo.RemisionesCorreoEstado') IS NULL
BEGIN
    CREATE TABLE dbo.RemisionesCorreoEstado (
        Codgas        INT          NOT NULL CONSTRAINT PK_RemisionesCorreoEstado PRIMARY KEY,
        Email         VARCHAR(150) NULL,
        UltimoCorreo  DATETIME2(0) NULL,
        UltimoCicloOk DATETIME2(0) NULL
    );
END
GO

/* Verificación */
SELECT t.name,
       (SELECT COUNT(*) FROM sys.columns c WHERE c.object_id = t.object_id) AS columnas
  FROM sys.tables t
 WHERE t.name IN ('RemisionesCorreoMensajes', 'compras_remisiones', 'RemisionesCorreoEstado');
GO

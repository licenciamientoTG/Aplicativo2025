-- docs/sql/pld_cumplimiento_schema.sql
-- Módulo Cumplimiento LFPIORPI (/pld/): expedientes por RFC, documentos con historial
-- de versiones, UMA por vigencia y bitácora de accesos. Los archivos viven en la NAS
-- (\\192.168.0.15\ClientesPLD\); aquí solo metadatos. Nada se borra: reemplazar un
-- documento marca el anterior vigente = 0.
-- Spec: docs/superpowers/specs/2026-12-03-pld-cumplimiento-lfpiorpi-design.md
-- Idempotente: se puede correr más de una vez.
USE [TG];
GO

IF OBJECT_ID('dbo.pld_expedientes') IS NULL
BEGIN
CREATE TABLE dbo.pld_expedientes (
    id                              INT IDENTITY(1,1) PRIMARY KEY,
    rfc                             VARCHAR(16)   NOT NULL,
    razon_social                    NVARCHAR(255) NULL,
    tipo_persona                    VARCHAR(20)   NOT NULL,      -- fisica | moral | derecho_publico | otro
    riesgo                          VARCHAR(10)   NULL,          -- reservado: enfoque basado en riesgo (RCG 2027)
    poderes_en_acta                 BIT           NOT NULL DEFAULT 0,
    representante_nombre            NVARCHAR(255) NULL,
    representante_rfc_curp          VARCHAR(20)   NULL,
    representante_fecha_nacimiento  DATE          NULL,
    id_tipo                         NVARCHAR(60)  NULL,
    id_autoridad                    NVARCHAR(120) NULL,
    id_numero                       NVARCHAR(60)  NULL,
    id_vencimiento                  DATE          NULL,
    actividad                       NVARCHAR(255) NULL,
    creado_por                      INT           NULL,
    creado_at                       DATETIME      NOT NULL DEFAULT GETDATE(),
    actualizado_at                  DATETIME      NULL,
    CONSTRAINT UQ_pld_expedientes_rfc UNIQUE (rfc),
    CONSTRAINT CK_pld_expedientes_tipo CHECK (tipo_persona IN ('fisica','moral','derecho_publico','otro'))
);
END
GO

IF OBJECT_ID('dbo.pld_doc_tipos') IS NULL
BEGIN
CREATE TABLE dbo.pld_doc_tipos (
    id          INT IDENTITY(1,1) PRIMARY KEY,
    codigo      VARCHAR(40)   NOT NULL,
    nombre      NVARCHAR(120) NOT NULL,
    aplica_a    VARCHAR(20)   NOT NULL,                          -- fisica | moral | derecho_publico
    obligatorio BIT           NOT NULL DEFAULT 1,
    CONSTRAINT UQ_pld_doc_tipos UNIQUE (codigo, aplica_a)
);
END
GO

-- Catálogo de documentos del expediente (RCG art. 12, Anexos 3, 4 y 4 Bis)
INSERT INTO dbo.pld_doc_tipos (codigo, nombre, aplica_a, obligatorio)
SELECT v.codigo, v.nombre, v.aplica_a, 1
FROM (VALUES
    ('acta_constitutiva',            N'Acta constitutiva y modificaciones',                 'moral'),
    ('cedula_fiscal',                N'Cédula de identificación fiscal (RFC)',              'moral'),
    ('comprobante_domicilio',        N'Comprobante de domicilio (máx. 3 meses)',            'moral'),
    ('poderes',                      N'Poderes del representante legal',                    'moral'),
    ('identificacion_representante', N'Identificación oficial del representante',           'moral'),
    ('constancia_beneficiario',      N'Constancia de beneficiario controlador',             'moral'),
    ('identificacion',               N'Identificación oficial vigente',                     'fisica'),
    ('curp_o_cedula',                N'CURP o cédula de identificación fiscal',             'fisica'),
    ('comprobante_domicilio',        N'Comprobante de domicilio (máx. 3 meses)',            'fisica'),
    ('constancia_beneficiario',      N'Constancia de beneficiario controlador',             'fisica'),
    ('identificacion_servidor',      N'Identificación del servidor público',                'derecho_publico'),
    ('facultades_nombramiento',      N'Nombramiento o facultades del servidor público',     'derecho_publico'),
    ('comprobante_domicilio',        N'Comprobante de domicilio (máx. 3 meses)',            'derecho_publico'),
    ('cedula_fiscal',                N'Cédula de identificación fiscal (RFC)',              'derecho_publico')
) AS v(codigo, nombre, aplica_a)
WHERE NOT EXISTS (SELECT 1 FROM dbo.pld_doc_tipos t WHERE t.codigo = v.codigo AND t.aplica_a = v.aplica_a);
GO

IF OBJECT_ID('dbo.pld_documentos') IS NULL
BEGIN
CREATE TABLE dbo.pld_documentos (
    id                INT IDENTITY(1,1) PRIMARY KEY,
    expediente_id     INT           NOT NULL,
    tipo_codigo       VARCHAR(40)   NOT NULL,
    ruta_nas          NVARCHAR(400) NOT NULL,                    -- relativa a la raíz del recurso: <RFC>\<tipo>\<archivo>
    nombre_archivo    NVARCHAR(255) NOT NULL,
    mime_type         VARCHAR(100)  NOT NULL,
    tamano            INT           NOT NULL,
    sha256            CHAR(64)      NOT NULL,
    fecha_emision     DATE          NULL,
    fecha_vencimiento DATE          NULL,
    subido_por        INT           NULL,
    subido_at         DATETIME      NOT NULL DEFAULT GETDATE(),
    vigente           BIT           NOT NULL DEFAULT 1,
    reemplazado_at    DATETIME      NULL,
    reemplazado_por   INT           NULL,
    motivo_reemplazo  NVARCHAR(255) NULL,
    CONSTRAINT FK_pld_documentos_expediente FOREIGN KEY (expediente_id) REFERENCES dbo.pld_expedientes (id)
);
CREATE INDEX IX_pld_documentos_vigente ON dbo.pld_documentos (expediente_id, tipo_codigo, vigente);
END
GO

IF OBJECT_ID('dbo.pld_uma') IS NULL
BEGIN
CREATE TABLE dbo.pld_uma (
    vigente_desde DATE          NOT NULL PRIMARY KEY,
    valor         DECIMAL(10,2) NOT NULL
);
END
GO

INSERT INTO dbo.pld_uma (vigente_desde, valor)
SELECT v.vigente_desde, v.valor
FROM (VALUES ('2025-02-01', 113.14), ('2026-02-01', 117.31)) AS v(vigente_desde, valor)
WHERE NOT EXISTS (SELECT 1 FROM dbo.pld_uma u WHERE u.vigente_desde = v.vigente_desde);
GO

IF OBJECT_ID('dbo.pld_bitacora') IS NULL
BEGIN
CREATE TABLE dbo.pld_bitacora (
    id            INT IDENTITY(1,1) PRIMARY KEY,
    usuario_id    INT          NOT NULL,
    expediente_id INT          NULL,
    documento_id  INT          NULL,
    accion        VARCHAR(40)  NOT NULL,   -- alta_expediente|edita_expediente|sube_documento|reemplaza_documento|baja_documento|ve_documento|descarga_documento
    detalle       NVARCHAR(500) NULL,
    creado_at     DATETIME     NOT NULL DEFAULT GETDATE()
);
CREATE INDEX IX_pld_bitacora_expediente ON dbo.pld_bitacora (expediente_id, creado_at);
END
GO

/* =============================================================================
   Volumetricos — base de datos de los volumétricos mensuales del SAT
   (Controles Volumétricos, formato Covol / Anexo 21, archivos M_..._EXO_XML.xml)

   Servidor: 192.168.0.6 (SQL Server 2019 Standard). Misma intercalación y
   modelo de recuperación que TG.

   Estructura del XML y por qué se guarda así (análisis de 2 archivos de
   Díaz Gas, EDS-0015 sep-2025 y EDS-0017 ene-2023, misma estructura):

     ControlesVolumetricos (encabezado)  -> reporte            1 por archivo
       PRODUCTO (3: Regular/Premium/Diésel) -> reporte_producto  resumen del mes
         RECEPCIONES/ENTREGAS/Complemento/NACIONAL/CFDIs -> movimiento
       BITACORA/BITACORAMENSUAL          -> bitacora

   - Cada NACIONAL trae UN despacho; el UUID del CFDI NO es único (una factura
     global ampara hasta ~1,700 despachos). Por eso movimiento lleva su propia
     llave y cfdi_uuid solo va indexado.
   - Se guarda TODO, despacho por despacho: un renglón de movimiento por cada
     NACIONAL del XML, sin agrupar.
   - Transporte (Complemento_Expendio/TERMINALALMYDIST) viene por producto, no
     por recepción: va en reporte_producto. No todos los productos lo traen.
   - Los nombres del SAT engañan; se guardan los tres campos tal cual vienen
     y "importe" se calcula:
       Recepción: PrecioCompra           = importe total del CFDI
       Entrega:   PrecioDeVentaAlPublico = importe del despacho
                  PrecioVenta            = precio por litro
                  PrecioCompra           = costo por litro
   - Las fechas cambian de zona horaria (-06:00 / -07:00): datetimeoffset.
   - La fecha de transacción de una entrega es la del CFDI (facturas globales
     del mes siguiente); el mes del reporte va siempre en reporte.periodo.
   - Un mismo mes puede regenerarse (el de ene-2023 se generó en feb-2025):
     solo una versión vigente por permiso y periodo; las anteriores se
     conservan con vigente = 0.
   - En la base solo van los datos del XML, con su nombre, tamaño y huella (para
     detectar duplicados). El original se guarda comprimido en la NAS; su ruta
     la agrega 2026-12-23_volumetricos_archivo_ruta.sql.
   - Sin borrado en cascada: los reportes no se borran, se reemplazan.
     codigo_estacion y subido_por apuntan a TG (Estaciones.Codigo,
     Usuario.Id) sin FK, porque es otra base.

   Requiere la base creada con 2026-12-21_volumetricos_base.sql.
   Ejecutado el 2026-12-22 en 192.168.0.6.
   El script se puede correr más de una vez (no recrea lo que ya existe).
   ============================================================================= */

USE [Volumetricos];
GO

/* -----------------------------------------------------------------------------
   reporte: un renglón por archivo cargado (encabezado del XML)
   ----------------------------------------------------------------------------- */
IF OBJECT_ID(N'dbo.reporte', N'U') IS NULL
CREATE TABLE dbo.reporte (
    id                          INT IDENTITY(1,1)  NOT NULL CONSTRAINT PK_reporte PRIMARY KEY,

    -- Archivo
    archivo_nombre              NVARCHAR(260)      NOT NULL,
    archivo_uuid                UNIQUEIDENTIFIER   NULL,      -- el GUID del nombre M_<uuid>_...
    archivo_sha256              CHAR(64)           NOT NULL,  -- huella del XML: el mismo archivo no se carga dos veces
    archivo_tamano              BIGINT             NOT NULL,  -- bytes del XML sin comprimir

    -- Encabezado (ControlesVolumetricos)
    version_formato             VARCHAR(10)        NULL,      -- Version
    rfc_contribuyente           VARCHAR(13)        NOT NULL,  -- RfcContribuyente
    rfc_representante_legal     VARCHAR(13)        NULL,      -- RfcRepresentanteLegal
    rfc_proveedor               VARCHAR(13)        NULL,      -- RfcProveedor (software)
    tipo_caracter               VARCHAR(30)        NULL,      -- Caracter/TipoCaracter
    modalidad_permiso           VARCHAR(10)        NULL,      -- Caracter/ModalidadPermiso
    num_permiso                 VARCHAR(30)        NOT NULL,  -- Caracter/NumPermiso (PL/xxxxx/EXP/ES/aaaa)
    clave_instalacion           VARCHAR(30)        NULL,      -- ClaveInstalacion (EDS-0015)
    descripcion_instalacion     NVARCHAR(250)      NULL,      -- DescripcionInstalacion
    latitud                     DECIMAL(10,7)      NULL,
    longitud                    DECIMAL(10,7)      NULL,
    num_pozos                   SMALLINT           NULL,
    num_tanques                 SMALLINT           NULL,
    num_ductos_entrada_salida   SMALLINT           NULL,
    num_ductos_transporte       SMALLINT           NULL,
    num_dispensarios            SMALLINT           NULL,
    fecha_reporte               DATETIMEOFFSET(0)  NOT NULL,  -- FechaYHoraReporteMes (cuándo se generó)

    -- Periodo que reporta: día 1 del mes (de FechaYHoraEstaMedicionMes)
    periodo                     DATE               NOT NULL,
    anio                        AS (YEAR(periodo)) PERSISTED,
    mes                         AS (MONTH(periodo)) PERSISTED,

    -- Liga con el aplicativo
    codigo_estacion             INT                NULL,      -- TG.dbo.Estaciones.Codigo (por PermisoCRE)

    -- Versiones del mismo mes
    vigente                     BIT                NOT NULL CONSTRAINT DF_reporte_vigente DEFAULT (1),
    reemplazado_por             INT                NULL CONSTRAINT FK_reporte_reemplazo REFERENCES dbo.reporte(id),

    -- Totales precalculados para el tablero (evitan contar millones de renglones)
    total_movimientos           INT                NOT NULL CONSTRAINT DF_reporte_tmov DEFAULT (0),
    total_eventos_bitacora      INT                NOT NULL CONSTRAINT DF_reporte_tbit DEFAULT (0),
    total_alarmas               INT                NOT NULL CONSTRAINT DF_reporte_tala DEFAULT (0),

    -- Auditoría
    subido_por                  INT                NOT NULL,  -- TG.dbo.Usuario.Id
    subido_en                   DATETIME2(0)       NOT NULL CONSTRAINT DF_reporte_subido DEFAULT (SYSDATETIME()),

    CONSTRAINT UQ_reporte_sha256 UNIQUE (archivo_sha256),
    CONSTRAINT CK_reporte_periodo CHECK (DAY(periodo) = 1)
);
GO

-- Solo una versión vigente por estación (permiso) y mes.
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'UX_reporte_permiso_periodo_vigente')
    CREATE UNIQUE INDEX UX_reporte_permiso_periodo_vigente
        ON dbo.reporte (num_permiso, periodo) WHERE vigente = 1;
GO
-- Tablero estaciones x meses.
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'IX_reporte_periodo')
    CREATE INDEX IX_reporte_periodo
        ON dbo.reporte (periodo, vigente)
        INCLUDE (num_permiso, codigo_estacion, rfc_contribuyente, fecha_reporte, total_alarmas);
GO
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'IX_reporte_estacion')
    CREATE INDEX IX_reporte_estacion ON dbo.reporte (codigo_estacion, periodo);
GO

/* -----------------------------------------------------------------------------
   reporte_producto: resumen mensual por producto (PRODUCTO/REPORTEDEVOLUMENMENSUAL)
   ----------------------------------------------------------------------------- */
IF OBJECT_ID(N'dbo.reporte_producto', N'U') IS NULL
CREATE TABLE dbo.reporte_producto (
    id                          INT IDENTITY(1,1)  NOT NULL CONSTRAINT PK_reporte_producto PRIMARY KEY,
    reporte_id                  INT                NOT NULL CONSTRAINT FK_rp_reporte REFERENCES dbo.reporte(id),

    clave_producto              VARCHAR(4)         NOT NULL,  -- ClaveProducto (PR07 gasolina, PR03 diésel)
    clave_subproducto           VARCHAR(4)         NULL,      -- ClaveSubProducto (SP16, SP17, SP18)
    marca_comercial             NVARCHAR(100)      NULL,      -- MarcaComercial (T-Maxima Regular)
    octanaje                    TINYINT            NULL,      -- Gasolina/ComposOctanajeGasolina
    combustible_no_fosil        VARCHAR(2)         NULL,      -- Gasolina|Diesel/...ConCombustibleNoFosil (Sí/No)

    -- CONTROLDEEXISTENCIAS
    existencia_final            DECIMAL(18,3)      NULL,      -- VolumenExistenciasMes
    fecha_medicion              DATETIMEOFFSET(0)  NULL,      -- FechaYHoraEstaMedicionMes

    -- RECEPCIONES
    rec_total                   INT                NULL,      -- TotalRecepcionesMes
    rec_volumen                 DECIMAL(18,3)      NULL,      -- SumaVolumenRecepcionMes
    rec_um                      VARCHAR(4)         NULL,      -- UM03 = litros
    rec_documentos              INT                NULL,      -- TotalDocumentosMes
    rec_importe                 DECIMAL(18,3)      NULL,      -- ImporteTotalRecepcionesMensual

    -- RECEPCIONES/.../TERMINALALMYDIST/Transporte
    transporte_permiso          VARCHAR(30)        NULL,      -- PermisoTransporte
    transporte_vehiculo         VARCHAR(30)        NULL,      -- ClaveDeVehiculo
    transporte_tarifa           DECIMAL(18,3)      NULL,      -- TarifaDeTransporte

    -- ENTREGAS
    ent_total                   INT                NULL,      -- TotalEntregasMes
    ent_volumen                 DECIMAL(18,3)      NULL,      -- SumaVolumenEntregadoMes
    ent_um                      VARCHAR(4)         NULL,
    ent_documentos              INT                NULL,      -- TotalDocumentosMes
    ent_importe                 DECIMAL(18,3)      NULL,      -- ImporteTotalEntregasMes

    CONSTRAINT UQ_rp_reporte_producto UNIQUE (reporte_id, clave_producto, clave_subproducto)
);
GO

/* -----------------------------------------------------------------------------
   movimiento: recepciones y entregas del complemento (NACIONAL/CFDIs)
   ----------------------------------------------------------------------------- */
IF OBJECT_ID(N'dbo.movimiento', N'U') IS NULL
CREATE TABLE dbo.movimiento (
    id                          BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_movimiento PRIMARY KEY,
    reporte_id                  INT                NOT NULL CONSTRAINT FK_mov_reporte REFERENCES dbo.reporte(id),
    reporte_producto_id         INT                NOT NULL CONSTRAINT FK_mov_producto REFERENCES dbo.reporte_producto(id),
    tipo                        CHAR(1)            NOT NULL CONSTRAINT CK_mov_tipo CHECK (tipo IN ('R', 'E')), -- R = recepción, E = entrega

    -- NACIONAL
    rfc                         VARCHAR(13)        NULL,      -- RfcClienteOProveedor
    nombre                      NVARCHAR(250)      NULL,      -- NombreClienteOProveedor
    permiso_proveedor           VARCHAR(30)        NULL,      -- PermisoProveedor

    -- CFDIs
    cfdi_uuid                   VARCHAR(36)        NULL,      -- CFDI, como texto para respetar mayúsculas/minúsculas (se repite: facturas globales)
    tipo_cfdi                   VARCHAR(10)        NULL,      -- TipoCFDI
    fecha_transaccion           DATETIMEOFFSET(0)  NULL,      -- FechaYHoraTransaccion
    volumen                     DECIMAL(18,3)      NULL,      -- VolumenDocumentado/ValorNumerico
    um                          VARCHAR(4)         NULL,      -- VolumenDocumentado/UM
    precio_compra               DECIMAL(18,3)      NULL,      -- PrecioCompra (R: importe; E: costo por litro)
    precio_venta_publico        DECIMAL(18,3)      NULL,      -- PrecioDeVentaAlPublico (E: importe del despacho)
    precio_venta                DECIMAL(18,3)      NULL,      -- PrecioVenta (E: precio por litro)
    importe                     AS (CASE tipo WHEN 'R' THEN precio_compra ELSE precio_venta_publico END) PERSISTED
);
GO

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'IX_mov_reporte')
    CREATE INDEX IX_mov_reporte ON dbo.movimiento (reporte_id, tipo) INCLUDE (reporte_producto_id, volumen, importe);
GO
-- "¿Qué despachos ampara esta factura?"
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'IX_mov_cfdi')
    CREATE INDEX IX_mov_cfdi ON dbo.movimiento (cfdi_uuid) INCLUDE (reporte_id, tipo, volumen, importe);
GO
-- "¿Cuánto le vendimos / compramos a este RFC?"
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'IX_mov_rfc')
    CREATE INDEX IX_mov_rfc ON dbo.movimiento (rfc, tipo) INCLUDE (reporte_id, fecha_transaccion, volumen, importe);
GO

/* -----------------------------------------------------------------------------
   bitacora: eventos del mes (BITACORA/BITACORAMENSUAL)
   ----------------------------------------------------------------------------- */
IF OBJECT_ID(N'dbo.bitacora', N'U') IS NULL
CREATE TABLE dbo.bitacora (
    id                          BIGINT IDENTITY(1,1) NOT NULL CONSTRAINT PK_bitacora PRIMARY KEY,
    reporte_id                  INT                NOT NULL CONSTRAINT FK_bit_reporte REFERENCES dbo.reporte(id),
    numero_registro             INT                NULL,      -- NumeroRegistro
    fecha_evento                DATETIMEOFFSET(0)  NULL,      -- FechaYHoraEvento
    usuario                     NVARCHAR(100)      NULL,      -- UsuarioResponsable (no siempre viene)
    tipo_evento                 SMALLINT           NULL,      -- TipoEvento
    descripcion                 NVARCHAR(1000)     NULL,      -- DescripcionEvento (tal cual, con acentos dañados de origen)
    componente                  NVARCHAR(250)      NULL,      -- IdentificacionComponenteAlarma (no siempre viene)
    es_alarma                   BIT                NOT NULL CONSTRAINT DF_bit_alarma DEFAULT (0) -- descripción con "|Alarma|"
);
GO

IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE name = N'IX_bit_reporte')
    CREATE INDEX IX_bit_reporte ON dbo.bitacora (reporte_id, es_alarma) INCLUDE (tipo_evento, fecha_evento);
GO

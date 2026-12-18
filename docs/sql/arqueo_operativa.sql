/* ============================================================================
   Auditoría operativa MENSUAL (checklist por sucursal: Operativa, Imagen,
   Mobiliario, Seguridad y Legal). Solo aplica a sesiones de arqueo 'mensual'.
   Base de datos: TG (SQL Server). Idempotente.

   - arqueo_op_items       : catálogo de puntos (tomado de AUDITORIA OPERATIVA JULIO.xlsx)
   - arqueo_op_auditorias  : una por sesión + sucursal (encabezado y calificaciones)
   - arqueo_op_detalle     : resultado de cada punto (cumple / no_cumple / no_aplica / pendiente)

   Calificación de sección = puntos cumplidos / puntos evaluados * 100
   (no_aplica y pendiente no cuentan). Promedio final = promedio de las 5 secciones.
   ============================================================================ */

USE [TG];
GO

IF OBJECT_ID('[TG].[dbo].[arqueo_op_items]', 'U') IS NULL
BEGIN
    CREATE TABLE [TG].[dbo].[arqueo_op_items] (
        [id]          INT IDENTITY(1,1) NOT NULL,
        [seccion]     VARCHAR(12)       NOT NULL,
        [grupo]       NVARCHAR(80)      NULL,
        [orden]       INT               NOT NULL,
        [descripcion] NVARCHAR(600)     NOT NULL,
        [puntos]      INT               NOT NULL,
        [activo]      BIT               NOT NULL CONSTRAINT [DF_arqueo_op_items_activo] DEFAULT (1),
        CONSTRAINT [PK_arqueo_op_items] PRIMARY KEY CLUSTERED ([id]),
        CONSTRAINT [CK_arqueo_op_items_seccion]
            CHECK ([seccion] IN ('operativa','imagen','mobiliario','seguridad','legal'))
    );
END
GO

IF OBJECT_ID('[TG].[dbo].[arqueo_op_auditorias]', 'U') IS NULL
BEGIN
    CREATE TABLE [TG].[dbo].[arqueo_op_auditorias] (
        [id]               INT IDENTITY(1,1) NOT NULL,
        [sesion_id]        INT               NOT NULL,
        [sucursal_id]      INT               NOT NULL,
        [cajero_nombre]    NVARCHAR(120)     NULL,
        [encargado_nombre] NVARCHAR(120)     NULL,
        [auditor_nombre]   NVARCHAR(120)     NULL,
        [fecha]            DATE              NULL,
        [cal_operativa]    DECIMAL(6,2)      NULL,
        [cal_imagen]       DECIMAL(6,2)      NULL,
        [cal_mobiliario]   DECIMAL(6,2)      NULL,
        [cal_seguridad]    DECIMAL(6,2)      NULL,
        [cal_legal]        DECIMAL(6,2)      NULL,
        [cal_final]        DECIMAL(6,2)      NULL,
        [pendientes]       INT               NOT NULL CONSTRAINT [DF_arqueo_op_aud_pend] DEFAULT (0),
        [created_by]       INT               NULL,
        [created_at]       DATETIME          NOT NULL CONSTRAINT [DF_arqueo_op_aud_created] DEFAULT (GETDATE()),
        [updated_by]       INT               NULL,
        [updated_at]       DATETIME          NOT NULL CONSTRAINT [DF_arqueo_op_aud_updated] DEFAULT (GETDATE()),
        CONSTRAINT [PK_arqueo_op_auditorias] PRIMARY KEY CLUSTERED ([id]),
        CONSTRAINT [FK_arqueo_op_aud_sesion] FOREIGN KEY ([sesion_id])
            REFERENCES [TG].[dbo].[arqueo_sesiones] ([id]) ON DELETE CASCADE,
        CONSTRAINT [UQ_arqueo_op_aud_sesion_suc] UNIQUE ([sesion_id], [sucursal_id])
    );
END
GO

IF OBJECT_ID('[TG].[dbo].[arqueo_op_detalle]', 'U') IS NULL
BEGIN
    CREATE TABLE [TG].[dbo].[arqueo_op_detalle] (
        [id]           INT IDENTITY(1,1) NOT NULL,
        [auditoria_id] INT               NOT NULL,
        [item_id]      INT               NOT NULL,
        [puntos]       INT               NOT NULL,
        [resultado]    VARCHAR(10)       NOT NULL CONSTRAINT [DF_arqueo_op_det_res] DEFAULT ('pendiente'),
        [hallazgo]     NVARCHAR(300)     NULL,
        CONSTRAINT [PK_arqueo_op_detalle] PRIMARY KEY CLUSTERED ([id]),
        CONSTRAINT [FK_arqueo_op_det_aud] FOREIGN KEY ([auditoria_id])
            REFERENCES [TG].[dbo].[arqueo_op_auditorias] ([id]) ON DELETE CASCADE,
        CONSTRAINT [FK_arqueo_op_det_item] FOREIGN KEY ([item_id])
            REFERENCES [TG].[dbo].[arqueo_op_items] ([id]),
        CONSTRAINT [UQ_arqueo_op_det] UNIQUE ([auditoria_id], [item_id]),
        CONSTRAINT [CK_arqueo_op_det_res]
            CHECK ([resultado] IN ('cumple','no_cumple','no_aplica','pendiente'))
    );
END
GO

/* Catálogo inicial (44 puntos; Operativa 100, Imagen 105, Mobiliario 100, Seguridad 100, Legal 100) */
IF NOT EXISTS (SELECT 1 FROM [TG].[dbo].[arqueo_op_items])
BEGIN
    INSERT INTO [TG].[dbo].[arqueo_op_items] ([seccion],[grupo],[orden],[descripcion],[puntos]) VALUES
    ('operativa', N'Área de cajas', 1, N'Computadora PC: Sistemas, windows, microsoft y tipo de ambio actualizado en pantallas', 5),
    ('operativa', N'Área de cajas', 2, N'Arqueo: Diferiencias mayor-menores a $100 M.N y su equivalente en Dolar (faltantes o sobrantes) Firmas autorizadas', 30),
    ('operativa', N'Área de cajas', 3, N'Soporte de gastos: vales con firma completas y autorizadas.', 10),
    ('operativa', N'Área de cajas', 4, N'Correo neumatico: Buen funcionamiento y en buen estado.', 5),
    ('operativa', N'Área de cajas', 5, N'Cajones de billetes: Billetes ordenados por denominacion y que cumpla con tope maximo', 5),
    ('operativa', N'Área de cajas', 6, N'Inventario excel: Que lo tengan actualizado al dia con sus insumos y su efectivo.', 10),
    ('operativa', N'Área de cajas', 7, N'Seguros: Conocimiento y procedimiento en cancelaciones y actualizacion de bitacora', 10),
    ('operativa', N'Área de cajas', 8, N'Puntualidad y asistencia: Verificar si el cajero (a) llega puntual a su horarrio', 25),
    ('imagen', N'Imagen del personal', 1, N'UNIFORME COMPLETO CAJERO : Playera polo, pantalón Indistinto, chamarra. Solo portar el uniforme autorizado con logotipo de Dollar2go', 20),
    ('imagen', N'Imagen del personal', 2, N'UNIFORME COMPLETO BANDERERO: Chaleco antireflejante', 10),
    ('imagen', N'Imagen del personal', 3, N'UNIFORME LIMPIO, EN BUENAS CONDICIONES.', 5),
    ('imagen', N'Imagen del personal', 4, N'HIGIENE PERSONAL BANDERERO', 5),
    ('imagen', N'Imagen exterior', 5, N'Zona perimetral limpia, sin basura.', 10),
    ('imagen', N'Imagen exterior', 6, N'Jardín limpio, libre de maleza. ** sucursales no aplica (municipio, plutarco)', 10),
    ('imagen', N'Imagen exterior', 7, N'Tejaban de servicio limpio y pintura en buen estado si aplica (malecon, waterfil, lopez mateos, gomez morin, misiones)', 5),
    ('imagen', N'Imagen exterior', 8, N'Ventanas y puertas limpias', 10),
    ('imagen', N'Imagen exterior', 9, N'Lonas y banderolas de publicidad bien colocados, no rotas', 5),
    ('imagen', N'Imagen exterior', 10, N'Lobby clientes, area limpia.', 10),
    ('imagen', N'Imagen exterior', 11, N'Piso de estacionamiento limpio', 5),
    ('imagen', N'Imagen exterior', 12, N'Banqueta, líneas de estacionamiento y transito de acuerdo a las reglas de transito, en buen estado.', 10),
    ('mobiliario', N'Mobiliario', 1, N'Computadora PC: Se encuentre en buen estado', 10),
    ('mobiliario', N'Mobiliario', 2, N'Cajas fuertes en buen estado y limpias.', 5),
    ('mobiliario', N'Mobiliario', 3, N'Herramientas: calculadora, sumadora impresora, impresora tickets en buen funcionamiento', 5),
    ('mobiliario', N'Mobiliario', 4, N'Correo de neumatico, botoneras, capsulas y estacion de dinero en buen estado. si aplica (lopez malecon, gomez waterfill)', 5),
    ('mobiliario', N'Mobiliario', 5, N'Pantallas leds prendidas y limpias (funcionales sin daño, visible tipo de cambio y anuncios actualizados) confirmar si la lampara esta fundida o desprogramada.', 20),
    ('mobiliario', N'Mobiliario', 6, N'Interfon, funcionable.', 15),
    ('mobiliario', N'Mobiliario', 7, N'Acrilico de Monedas: Ordenado y en buen estado', 5),
    ('mobiliario', N'Mobiliario', 8, N'Microondas, refrigerador, dispensador de agua en buenas condiciones y limpio', 10),
    ('mobiliario', N'Mobiliario', 9, N'Minisplit funcionando correctamente.', 10),
    ('mobiliario', N'Mobiliario', 10, N'Sillas, sillones, escritorios limpios y en buen estado.', 10),
    ('mobiliario', N'Mobiliario', 11, N'Iluminación sin lamparas fundidas y/o desprogramadas', 5),
    ('seguridad', N'Puntos de seguridad y control operativos', 1, N'Boton de Panico: Especificar la ubicación y en que situaciones se preciona.', 10),
    ('seguridad', N'Puntos de seguridad y control operativos', 2, N'Extintores: Que es esten con fecha vigente, y esten cargados correctamente', 10),
    ('seguridad', N'Puntos de seguridad y control operativos', 3, N'Puntos de seguridad en caso de un siniestro que el cajero(a): Mencione el protocolo establecido', 20),
    ('seguridad', N'Puntos de seguridad y control operativos', 4, N'Señalitica: Que se encuentre visible, y alarma contra incendio funionando', 10),
    ('seguridad', N'Puntos de seguridad y control operativos', 5, N'Camaras: Que se encuentren las pantallas visibles en cada centro cambiario', 10),
    ('seguridad', N'Puntos de seguridad y control operativos', 6, N'Acceso: Que tenga acceso en la sucursal en la que esta.', 40),
    ('legal', N'Documentos legales', 1, N'Numero de registro de Sucursal: Que se encuentre legible y en buen estado', 20),
    ('legal', N'Documentos legales', 2, N'Vigencia de documento : Que se encuentre legible y en buen estado', 15),
    ('legal', N'Documentos legales', 3, N'Licencia de funcionamiento: Se encuentre legible y en buen estado', 20),
    ('legal', N'Documentos legales', 4, N'Constancia de Situacion Fiscal: Sociedad Correcta y legible', 15),
    ('legal', N'Documentos legales', 5, N'Ticket de transaccion: Que corresponda a la direccion del centro cambiario', 10),
    ('legal', N'Documentos legales', 6, N'Oficio de Renovacion: Solo aplica FRONTERAS UNIDAS S.A DE C.V', 10),
    ('legal', N'Documentos legales', 7, N'Oficio de Registro: Aplica en todas', 10);
END
GO

SELECT [seccion], COUNT(*) AS puntos_en_lista, SUM([puntos]) AS puntos_posibles
FROM [TG].[dbo].[arqueo_op_items] GROUP BY [seccion];
GO

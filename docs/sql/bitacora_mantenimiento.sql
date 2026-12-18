USE [TG];
BEGIN TRY
BEGIN TRANSACTION;
CREATE TABLE [TG].[dbo].[BitacoraMantenimientoPrograma] (
 Id int IDENTITY PRIMARY KEY, Estacion int NOT NULL, Actividad nvarchar(500) NOT NULL,
 FechaProgramada date NOT NULL, FechaOriginal date NOT NULL, FirmasRequeridas tinyint NOT NULL CHECK (FirmasRequeridas IN (1,2)),
 Proveedor nvarchar(200) NULL, ResponsableTipo varchar(20) NOT NULL CHECK (ResponsableTipo IN ('mantenimiento','encargado','proveedor')), ResponsableUsuarioId int NULL REFERENCES [dbo].[Usuario](Id), ResponsableMantenimiento nvarchar(200) NULL, ResponsableEncargado nvarchar(200) NULL, CreadoPor int NOT NULL, CreadoEn datetime2 NOT NULL DEFAULT SYSDATETIME(),
 ActivadoEn datetime2 NULL,
 CONSTRAINT CK_BitacoraProveedorFirma CHECK ((ResponsableTipo='proveedor' AND Proveedor IS NOT NULL AND FirmasRequeridas=1 AND ResponsableUsuarioId IS NULL) OR (ResponsableTipo<>'proveedor' AND Proveedor IS NULL AND ResponsableUsuarioId IS NOT NULL))
);
CREATE INDEX IX_BitacoraPrograma_EstacionFecha ON [TG].[dbo].[BitacoraMantenimientoPrograma](Estacion, FechaProgramada);
CREATE TABLE [TG].[dbo].[BitacoraMantenimientoFirma] (
 Id int IDENTITY PRIMARY KEY, ProgramaId int NOT NULL REFERENCES [dbo].[BitacoraMantenimientoPrograma](Id),
 UsuarioId int NOT NULL, NombreUsuario nvarchar(500) NOT NULL CHECK (LEN(LTRIM(RTRIM(NombreUsuario))) > 0), FechaReal date NOT NULL, Proveedor nvarchar(200) NULL,
 FirmadoEn datetime2 NOT NULL DEFAULT SYSDATETIME(), CONSTRAINT UQ_BitacoraFirma UNIQUE (ProgramaId, UsuarioId)
);
CREATE TABLE [TG].[dbo].[BitacoraMantenimientoRegistro] (
 Id int IDENTITY PRIMARY KEY, Estacion int NOT NULL, ProgramaId int NULL REFERENCES [dbo].[BitacoraMantenimientoPrograma](Id),
 Actividad nvarchar(500) NOT NULL, FechaBitacora date NOT NULL, FechaReal date NOT NULL,
 Proveedor nvarchar(200) NULL, CapturadoPor int NOT NULL, NombreCapturado nvarchar(500) NOT NULL CHECK (LEN(LTRIM(RTRIM(NombreCapturado))) > 0), CreadoEn datetime2 NOT NULL DEFAULT SYSDATETIME()
);
CREATE UNIQUE INDEX UX_BitacoraRegistro_Programa ON [TG].[dbo].[BitacoraMantenimientoRegistro](ProgramaId) WHERE ProgramaId IS NOT NULL;
CREATE INDEX IX_BitacoraRegistro_EstacionFecha ON [TG].[dbo].[BitacoraMantenimientoRegistro](Estacion, FechaBitacora);
EXEC('CREATE TRIGGER [dbo].[TR_BitacoraRegistro_Inmutable] ON [dbo].[BitacoraMantenimientoRegistro] INSTEAD OF UPDATE, DELETE AS BEGIN THROW 51000, ''Los registros de bitácora son inmutables.'', 1; END');
EXEC('CREATE TRIGGER [dbo].[TR_BitacoraFirma_Inmutable] ON [dbo].[BitacoraMantenimientoFirma] INSTEAD OF UPDATE, DELETE AS BEGIN THROW 51000, ''Las firmas son inmutables.'', 1; END');
IF NOT EXISTS (SELECT 1 FROM [TG].[dbo].[tg_permissions] WHERE [action]='read' AND [department]='Operaciones' AND [description]='Bitacora mantenimiento - consultar')
 INSERT INTO [TG].[dbo].[tg_permissions] ([action],[department],[description],[status],[updated_at],[created_at]) VALUES ('read','Operaciones','Bitacora mantenimiento - consultar',1,GETDATE(),GETDATE());
IF NOT EXISTS (SELECT 1 FROM [TG].[dbo].[tg_permissions] WHERE [action]='create' AND [department]='Operaciones' AND [description]='Bitacora mantenimiento - capturar')
 INSERT INTO [TG].[dbo].[tg_permissions] ([action],[department],[description],[status],[updated_at],[created_at]) VALUES ('create','Operaciones','Bitacora mantenimiento - capturar',1,GETDATE(),GETDATE());
/* Ejecutar conectado a TG. No se asignan permisos automáticamente. Rollback: deshabilitar acceso; respaldar datos y eliminar trigger, índices y tablas en orden inverso solo con autorización. El rollback destruye la bitácora. */


/* Programación: perfil activo 'Jefe mantenimiento'. Ejecución: perfiles activos 'Jefe mantenimiento' y 'mantenimiento'. El despliegue debe verificar que existan y que estén asignados; este script no crea perfiles ni asignaciones. */

COMMIT TRANSACTION;
END TRY
BEGIN CATCH
 IF @@TRANCOUNT > 0 ROLLBACK TRANSACTION;
 THROW;
END CATCH;

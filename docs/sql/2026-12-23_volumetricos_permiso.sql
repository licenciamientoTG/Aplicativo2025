/* Volumétricos SAT (/volumetricos/): permiso para ver, cargar y descargar.
   El id que regrese el SELECT final va en Volumetricos::PERMISO
   (_assets/controllers/volumetricos.php); el menú lo toma de ahí.
   Después hay que asignarlo a los usuarios desde el administrador de permisos.
   Se puede correr más de una vez. */
USE [TG];
GO
IF NOT EXISTS (SELECT 1 FROM [TG].[dbo].[tg_permissions] WHERE [department] = 'Contabilidad' AND [description] = 'Volumétricos SAT - Ver y cargar')
    INSERT INTO [TG].[dbo].[tg_permissions] ([action],[department],[description],[status],[updated_at],[created_at])
    VALUES ('read','Contabilidad','Volumétricos SAT - Ver y cargar',1,GETDATE(),GETDATE());
GO
SELECT [id],[action],[department],[description] FROM [TG].[dbo].[tg_permissions] WHERE [description] = 'Volumétricos SAT - Ver y cargar';
GO

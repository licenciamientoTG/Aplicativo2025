/* Cumplimiento LFPIORPI (/pld/): permiso para ver el módulo.
   El id que se genere va en la constante Pld::PERMISO (_assets/controllers/pld.php),
   en los permission: de routes/pld.php y en el sidebar (esperado 118; confirmar con el
   SELECT final). Después hay que asignarlo al rol desde el administrador de permisos. */
USE [TG];
GO
IF NOT EXISTS (SELECT 1 FROM [TG].[dbo].[tg_permissions] WHERE [department] = 'Administración' AND [description] = 'Cumplimiento LFPIORPI - Ver')
    INSERT INTO [TG].[dbo].[tg_permissions] ([action],[department],[description],[status],[updated_at],[created_at])
    VALUES ('read','Administración','Cumplimiento LFPIORPI - Ver','1',GETDATE(),GETDATE());
GO
SELECT [id],[action],[department],[description] FROM [TG].[dbo].[tg_permissions] WHERE [description] LIKE 'Cumplimiento LFPIORPI%';
GO

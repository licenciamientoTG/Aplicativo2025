/* ============================================================================
   Arqueos MENSUALES (los hace una sola persona, sin invitar a nadie)
   Base de datos: TG (SQL Server)

   - arqueo_sesiones.tipo      : 'simultaneo' (existentes) | 'mensual'
   - arqueo_cajas.fecha_arqueo : día en que se contó cada caja (mensual: cada
                                 sucursal va un día distinto)
   - Permiso nuevo arqueo_mensual: acceso total a los mensuales (incluye
     eliminar, siempre borrado lógico). NO da acceso a los simultáneos.

   Idempotente. Después de correrlo, verifica que el id del permiso sea 119
   (constante PERM_MENSUAL en _assets/controllers/arqueo.php y authorized(119)
   en views/layouts/sidebar.html). Si fuera otro, ajusta esos dos lugares.
   ============================================================================ */

USE [TG];
GO

IF COL_LENGTH('[TG].[dbo].[arqueo_sesiones]', 'tipo') IS NULL
BEGIN
    ALTER TABLE [TG].[dbo].[arqueo_sesiones]
        ADD [tipo] VARCHAR(12) NOT NULL
            CONSTRAINT [DF_arqueo_sesiones_tipo] DEFAULT ('simultaneo');
END
GO
IF NOT EXISTS (SELECT 1 FROM sys.check_constraints WHERE name = 'CK_arqueo_sesiones_tipo')
    ALTER TABLE [TG].[dbo].[arqueo_sesiones]
        ADD CONSTRAINT [CK_arqueo_sesiones_tipo] CHECK ([tipo] IN ('simultaneo','mensual'));
GO

IF COL_LENGTH('[TG].[dbo].[arqueo_cajas]', 'fecha_arqueo') IS NULL
    ALTER TABLE [TG].[dbo].[arqueo_cajas] ADD [fecha_arqueo] DATE NULL;
GO

/* Permiso: mismo patrón que arqueo_admin / arqueo_capturar (ids 73 / 74). */
IF NOT EXISTS (SELECT 1 FROM [TG].[dbo].[tg_permissions] WHERE [description] = 'arqueo_mensual')
    INSERT INTO [TG].[dbo].[tg_permissions] ([action],[department],[description],[status],[updated_at],[created_at])
    VALUES ('update','Operaciones','arqueo_mensual','1',GETDATE(),GETDATE());
GO

SELECT [id],[action],[department],[description],[status]
FROM [TG].[dbo].[tg_permissions] WHERE [description] = 'arqueo_mensual';
SELECT [tipo], COUNT(*) AS sesiones FROM [TG].[dbo].[arqueo_sesiones] GROUP BY [tipo];
GO

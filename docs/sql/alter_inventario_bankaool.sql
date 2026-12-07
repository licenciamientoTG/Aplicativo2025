/* Agrega Bankaool a los tipos permitidos del inventario central de terminales.
   No modifica registros existentes. Ejecutar en DBeaver contra TG. */
USE [TG];

IF OBJECT_ID(N'[dbo].[inv_urovo_terminales]', N'U') IS NULL
    THROW 51000, 'No existe dbo.inv_urovo_terminales en TG.', 1;

IF EXISTS (
    SELECT 1 FROM sys.check_constraints
    WHERE [parent_object_id] = OBJECT_ID(N'[dbo].[inv_urovo_terminales]')
      AND [name] = N'CK_inv_urovo_terminales_tipo_terminal'
)
    ALTER TABLE [dbo].[inv_urovo_terminales] DROP CONSTRAINT [CK_inv_urovo_terminales_tipo_terminal];

ALTER TABLE [dbo].[inv_urovo_terminales] WITH CHECK
    ADD CONSTRAINT [CK_inv_urovo_terminales_tipo_terminal]
    CHECK ([tipo_terminal] IN ('urovo','verifone','bankaool'));

ALTER TABLE [dbo].[inv_urovo_terminales]
    CHECK CONSTRAINT [CK_inv_urovo_terminales_tipo_terminal];

/* Soft delete de transacciones de pago (payment_transactions).
   Al eliminar un ANTICIPO desde /payment/payment_list, su pago (transacción)
   se marca is_deleted = 1 en lugar de borrarse. Lote y comprobantes no se tocan.

   Ejecutar UNA VEZ en TG, ANTES de subir el código. Es idempotente.
   Sin esta columna, eliminar un anticipo que ya tiene pago devuelve un error
   pidiendo correr este script (no borra nada). */
USE [TG];
GO

IF COL_LENGTH('dbo.payment_transactions', 'is_deleted') IS NULL
    ALTER TABLE [dbo].[payment_transactions] ADD [is_deleted] BIT NOT NULL CONSTRAINT DF_payment_transactions_is_deleted DEFAULT 0;
GO

IF COL_LENGTH('dbo.payment_transactions', 'deleted_at') IS NULL
    ALTER TABLE [dbo].[payment_transactions] ADD [deleted_at] DATETIME NULL;
GO

IF COL_LENGTH('dbo.payment_transactions', 'deleted_by') IS NULL
    ALTER TABLE [dbo].[payment_transactions] ADD [deleted_by] INT NULL;
GO

SELECT COLUMN_NAME, DATA_TYPE, IS_NULLABLE
FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_NAME = 'payment_transactions' AND COLUMN_NAME IN ('is_deleted','deleted_at','deleted_by');
GO

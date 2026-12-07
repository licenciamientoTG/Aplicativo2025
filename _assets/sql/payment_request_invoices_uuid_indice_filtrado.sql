/* Libera de verdad las facturas que se quitan de una requisición (soft delete).

   PROBLEMA: idx_payment_request_invoices_uuid es UNIQUE sobre uuid y cuenta
   también las filas con is_deleted = 1. Una factura quitada de un pago (o de un
   pago eliminado) aparece "disponible" en las pantallas (filtran is_deleted = 0),
   pero al volver a ligarla (pago nuevo o anticipo) el INSERT truena con
   "Cannot insert duplicate key row ... idx_payment_request_invoices_uuid"
   (caso FF-1515 / FF-1538, quitadas de la requisición 1935 y aplicadas al
   anticipo 2108).

   SOLUCIÓN: el índice sigue siendo único pero solo para filas activas:
   WHERE is_deleted = 0 AND uuid IS NOT NULL. Las filas borradas se conservan
   como historial y ya no estorban.

   Ejecutar UNA VEZ en TG. Es idempotente. Primero muestra la definición actual. */
USE [TG];
GO

SELECT i.name, i.is_unique, i.has_filter, i.filter_definition
FROM sys.indexes i
WHERE i.object_id = OBJECT_ID('dbo.payment_request_invoices')
  AND i.name = 'idx_payment_request_invoices_uuid';
GO

IF EXISTS (SELECT 1 FROM sys.indexes
           WHERE object_id = OBJECT_ID('dbo.payment_request_invoices')
             AND name = 'idx_payment_request_invoices_uuid'
             AND (has_filter = 0 OR filter_definition NOT LIKE '%is_deleted%'))
BEGIN
    BEGIN TRAN;
    DROP INDEX [idx_payment_request_invoices_uuid] ON [dbo].[payment_request_invoices];
    CREATE UNIQUE NONCLUSTERED INDEX [idx_payment_request_invoices_uuid]
        ON [dbo].[payment_request_invoices] ([uuid])
        WHERE [is_deleted] = 0 AND [uuid] IS NOT NULL;
    COMMIT;
    PRINT 'Indice recreado como filtrado (solo filas activas).';
END
ELSE
    PRINT 'Sin cambios: el indice ya es filtrado por is_deleted o no existe.';
GO

SELECT i.name, i.is_unique, i.has_filter, i.filter_definition
FROM sys.indexes i
WHERE i.object_id = OBJECT_ID('dbo.payment_request_invoices')
  AND i.name = 'idx_payment_request_invoices_uuid';
GO

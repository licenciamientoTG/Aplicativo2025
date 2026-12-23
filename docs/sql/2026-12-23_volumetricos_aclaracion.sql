/* Volumetricos: aclaración del SAT por producto ("Sin Recepciones" / "Sin Entregas").
   Viene en Complemento_Expendio/ACLARACION/Aclaracion cuando el producto no tuvo
   movimientos en el mes. Sin estas columnas, esos archivos no se pueden guardar.
   Se puede correr más de una vez. */
USE [Volumetricos];
GO
IF COL_LENGTH(N'dbo.reporte_producto', N'rec_aclaracion') IS NULL
    ALTER TABLE dbo.reporte_producto ADD rec_aclaracion NVARCHAR(600) NULL;
IF COL_LENGTH(N'dbo.reporte_producto', N'ent_aclaracion') IS NULL
    ALTER TABLE dbo.reporte_producto ADD ent_aclaracion NVARCHAR(600) NULL;
GO
SELECT COL_LENGTH(N'dbo.reporte_producto', N'rec_aclaracion') AS rec_aclaracion,
       COL_LENGTH(N'dbo.reporte_producto', N'ent_aclaracion') AS ent_aclaracion;
GO

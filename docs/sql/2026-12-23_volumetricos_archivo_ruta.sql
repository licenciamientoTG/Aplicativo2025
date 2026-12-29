/* Volumetricos: ruta del XML original en la NAS.
   Relativa a \\192.168.0.15\Volumetricos\ : <año>\<estación>\<nombre>.xml.gz
   NULL = reporte guardado antes de este cambio; la descarga se reconstruye desde
   la base hasta que se vuelva a subir el mismo archivo.
   Ejecutado el 2026-12-23 en 192.168.0.6. Se puede correr más de una vez. */
USE [Volumetricos];
GO
IF COL_LENGTH(N'dbo.reporte', N'archivo_ruta') IS NULL
    ALTER TABLE dbo.reporte ADD archivo_ruta NVARCHAR(400) NULL;
GO
SELECT COUNT(*) AS reportes, COUNT(archivo_ruta) AS con_original FROM dbo.reporte;
GO

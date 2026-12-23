/* =============================================================================
   Volumetricos — base de datos de los volumétricos mensuales del SAT
   (Controles Volumétricos, formato Covol / Anexo 21).

   Paso 1: solo la base, vacía. Las tablas van en
   2026-12-21_volumetricos_tablas.sql.

   Servidor: 192.168.0.6 (SQL Server 2019 Standard). Misma intercalación y
   modelo de recuperación que TG. Se puede correr más de una vez.
   ============================================================================= */

IF DB_ID(N'Volumetricos') IS NULL
BEGIN
    CREATE DATABASE [Volumetricos] COLLATE Modern_Spanish_CI_AS;
END
GO

ALTER DATABASE [Volumetricos] SET RECOVERY FULL;
GO

-- Ejecutar en TG tras revisar y respaldar. No incorpora usuarios existentes.
USE [TG];
-- Jefaturas se asignan por superadministradores, por Estaciones.Zona.
IF OBJECT_ID('dbo.tg_jefes_zona', 'U') IS NULL
    CREATE TABLE dbo.tg_jefes_zona (
        usuario_id int NOT NULL,
        zona int NOT NULL,
        asignado_por int NOT NULL,
        asignado_en datetime2 NOT NULL DEFAULT SYSDATETIME(),
        CONSTRAINT PK_tg_jefes_zona PRIMARY KEY (usuario_id, zona)
    );
IF OBJECT_ID('dbo.tg_encargados_control', 'U') IS NULL
    CREATE TABLE dbo.tg_encargados_control (
        usuario_id int NOT NULL PRIMARY KEY
    );
IF OBJECT_ID('dbo.tg_encargados_historial', 'U') IS NULL
BEGIN
    CREATE TABLE dbo.tg_encargados_historial (
        id bigint IDENTITY PRIMARY KEY,
        usuario_id int NOT NULL,
        estacion_id int NOT NULL,
        inicio datetime2 NOT NULL,
        fin datetime2 NULL,
        actor_inicio_id int NOT NULL,
        actor_fin_id int NULL,
        CONSTRAINT CK_encargados_intervalo CHECK (fin IS NULL OR fin >= inicio)
    );
    CREATE UNIQUE INDEX UX_encargados_intervalo_abierto ON dbo.tg_encargados_historial(usuario_id) WHERE fin IS NULL;
END;

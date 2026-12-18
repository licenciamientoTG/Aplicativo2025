-- Revisar perfiles y políticas antes de ejecutar. No asigna usuarios ni permisos.
USE [TG];
IF NOT EXISTS (SELECT 1 FROM dbo.Perfil WHERE Nombre='Jefe mantenimiento')
    INSERT INTO dbo.Perfil (Nombre,SuperUser,AdminUser,FechaRegistro,PermiteConsultarUnaEstacion,PermiteConsultarMultiplesEstaciones,PermiteConsultarTodasEstaciones)
    VALUES ('Jefe mantenimiento',0,0,GETDATE(),0,0,0);
IF NOT EXISTS (SELECT 1 FROM dbo.Perfil WHERE Nombre='mantenimiento')
    INSERT INTO dbo.Perfil (Nombre,SuperUser,AdminUser,FechaRegistro,PermiteConsultarUnaEstacion,PermiteConsultarMultiplesEstaciones,PermiteConsultarTodasEstaciones)
    VALUES ('mantenimiento',0,0,GETDATE(),0,0,0);

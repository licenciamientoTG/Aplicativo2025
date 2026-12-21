# Bitácora de mantenimiento: instalación y verificación

Los cambios de aplicación requieren revisar y aplicar los siguientes scripts en TG, en este orden:

1. `docs/sql/perfiles_mantenimiento.sql` crea los perfiles de jefe y personal de mantenimiento si faltan. Asignar estos perfiles a los usuarios autorizados mediante el proceso administrativo correspondiente.
2. `docs/sql/encargados_control.sql` crea las asignaciones de jefes de zona y el historial de encargados. Los superadministradores registran las jefaturas en `/zonemanagers/index`. La zona se obtiene de `Estaciones.Zona`.
3. `docs/sql/mantenimiento_personal.sql` contiene la tabla histórica del flujo anterior de cambios de estación. El directorio actual no requiere esa tabla ni asigna una estación fija; si ya existe, se conserva su historial.
4. `docs/sql/bitacora_mantenimiento.sql` crea las tablas, restricciones y permisos para la bitácora. Ejecutar una sola vez en una base revisada; el script es transaccional, pero no es repetible después de una ejecución exitosa.

Configurar una tarea de Windows que ejecute diariamente `php cron/bitacora_mantenimiento.php` después de medianoche. El proceso activa los pre-registros del mes y recupera los pendientes de meses anteriores; volver a ejecutarlo no duplica actividades.

Incorporar encargados existentes desde `/stationmanagers/index`. Su historial empieza en la incorporación; no se infieren fechas anteriores. Los cambios externos a la aplicación que escriban directamente en SQL quedan fuera del historial. Los historiales de jefatura utilizan la zona actual de cada estación.

Antes de habilitar en producción, verificar en un entorno de prueba las migraciones, altas y bajas, accesos por zona, cambios de estación de encargados, firmas de cada tipo de responsable, cambio de mes, recuperación del programador y la impresión de 15 renglones. El personal de mantenimiento puede trabajar en cualquier estación y no necesita una asignación en `UsuarioEstacion` para usar este módulo.

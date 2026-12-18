# Control de encargados

La pantalla está en `/stationmanagers/index` y la asignación de jefaturas en `/zonemanagers/index`. Antes de habilitarlas, revisar y aplicar `docs/sql/encargados_control.sql` en TG. Solo los usuarios activos con perfil `Super Administrador` y bandera SuperUser pueden asignar o quitar jefes. La asignación otorga acceso a las estaciones cuya columna `Estaciones.Zona` coincide; estaciones con zona 0 o nula solo son accesibles para superadministradores.

Los superadministradores tienen acceso a todas las zonas. Los usuarios existentes deben incorporarse explícitamente; el historial empieza en ese momento y no reconstruye asignaciones anteriores. Incorporarlos no altera sus permisos. El historial por zona refleja la zona actual de cada estación, no cambios históricos en la zona de la estación.

Alta, baja, reactivación y movimiento actualizan el intervalo en una transacción. La baja conserva UsuarioEstacion. La página existente de cambios de estación sincroniza el historial de usuarios incorporados. La edición general de usuarios bloquea modificaciones de usuarios incorporados; otros procesos externos que escriban directamente en SQL no están interceptados. No ejecutar la migración ni habilitar la pantalla sin validar estos caminos y la sesión en el entorno de destino.

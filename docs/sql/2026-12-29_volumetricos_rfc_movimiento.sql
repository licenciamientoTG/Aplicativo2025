/* =============================================================================
   Volumetricos (PostgreSQL, 192.168.0.39) - rfc de los movimientos.

   Algunos XML traen en RfcClienteOProveedor un valor de más de 13 caracteres
   (p. ej. una CURP recortada a 16). Se guarda tal como viene, para que el XML
   reconstruido sea igual al original.
   Correr ANTES de publicar el código. Solo amplía el límite: no cambia datos.
   ============================================================================= */

ALTER TABLE movimiento ALTER COLUMN rfc TYPE varchar(30);

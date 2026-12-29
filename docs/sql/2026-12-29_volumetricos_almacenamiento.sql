/* =============================================================================
   Volumetricos (PostgreSQL, 192.168.0.39) - terminal de almacenamiento.

   Algunos XML traen en RECEPCIONES, antes de Transporte, el bloque
   TERMINALALMYDIST/Almacenamiento con la terminal de donde salió el producto.
   Correr ANTES de publicar el código que lo lee. Se puede repetir.
   ============================================================================= */

ALTER TABLE reporte_producto
    ADD COLUMN IF NOT EXISTS almacen_terminal varchar(250),   -- TerminalAlmYDist
    ADD COLUMN IF NOT EXISTS almacen_permiso  varchar(30);    -- PermisoAlmYDist

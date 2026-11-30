# Monitor de tanques (Abastos) — diseño

Fecha: 2026-11-27 · Estado: **aprobado por el usuario** (sin commit)

## Intención y por qué
Al usuario le gustó cómo está acomodado BRAVO TANK MONITOR (carpeta `Downloads\monitor`): semáforo de
autonomía por estación, mapa, planificador de surtido, tabla desplegable de tanques y tanques en cilindro.
Quiere esa experiencia dentro del aplicativo, en el sidebar de **Abastos**, pero con **nuestras estaciones**
y nuestros datos. El objetivo es que Abastos vea de un vistazo qué estación necesita pipa y en cuántos días.

## Metas
- Sección **Monitor** en Abastos con 4 pestañas: **Mapa Geoespacial**, **Surtido Sugerido**, **Vista Detallada**, **Datos por EDS**.
- Semáforo de autonomía idéntico al de Bravo (misma regla, mismos umbrales).
- Datos en vivo de las ~37 estaciones con telemetría (`vw_tank_info`), sin tablas nuevas de datos.
- Filtros por **tag** (grupo), **zona**, **producto** y estado.

## No-metas / anti-metas
- **Sin** temperatura, altura de sonda ni agua (alertas "Water"/"Low Temp", ALTURA/TEMP del cilindro): `vw_tank_info` no los trae. Decisión del usuario: no se ponen.
- **Sin** vista restringida por usuario (decisión del usuario, "por ahora"): acceso solo por permiso del módulo.
- **Sin** auto-refresh ni persistencia/histórico: solo botón Actualizar y hora de última carga.
- No escribe nada en ninguna base de estación ni en TG (solo lectura).
- Anti-meta: que el monitor sature los servidores de estación — la carga va limitada a 6 consultas en paralelo.
- No se copia nada del código de Bravo (React/Firebase); solo el diseño visual y la regla de negocio.

## Restricciones
- PHP MVC + Twig + jQuery, sin bundler ni build. Rutas explícitas en `routes/monitor.php`; links con `url('monitor.x')`.
- Permiso: **reutiliza el 32** (Ver módulo de Abastos), verificado con `authorized(32)` dentro del controlador (patrón de `merma`).
- Datos de telemetría: `TanquesModel::get_tank_info_estacion($codgas)` (OPENQUERY a `vw_tank_info`, `selectSafe`, ya usado en `/supply/scheduling`). Columnas: `tank_id, product_id, station_id, CapacidadOpe, product_name, station_name, capmax, current_volume, total_sales, average_daily_sales`.
- Configuración del tanque: `SG12.dbo.Tanques` (`cod, den, est, capmax, capope, caputi, capfon, volmin, codprd`), cruzada con la telemetría por `codgas + tank_id = cod` (mismo cruce que `TanquesModel::merge_tanque_info`, hoy privado y que solo trae `cod, den, est`). Se agrega un método público nuevo en `TanquesModel` que devuelva esa configuración de una estación (1 consulta barata a TG/SG12 central, no a la estación). `get_tank_info_estacion` no se modifica para no afectar `/supply/scheduling`.
- `total_sales` y `average_daily_sales` son **del producto** y vienen repetidos en cada tanque del mismo producto: se toma MAX por producto, no suma (mismo criterio que `scheduling_inventory_station`).
- Coordenadas: `TG.dbo.Estaciones.lat/lng` (ya cargadas, 38 estaciones; **Colosio (199) es aproximada**). Fuente: catálogo CRE por `PermisoCRE`. Script: `docs/sql/estaciones_coordenadas.sql`.
- Tags (sin tabla nueva): `Estaciones.grupo` (TG, Gasomex, SMA, TSA, FORMULAGAS) = tag; `Estaciones.estructura` (ZONA 1–4) = zona; `Estaciones.Ciudad` entra al buscador.
- Estaciones listadas: `activa = 1 AND Codigo > 0`. Las que no tengan servidor/telemetría (p. ej. Colosio) aparecen en mapa y tabla como "Sin telemetría" y **no cuentan** en totales ni semáforo.

## Regla de negocio (estructura de Bravo, con los datos reales de nuestros tanques)
Revisado `/supply/inventory` y `SG12.dbo.Tanques` (2026-11-27). Hallazgos que cambian la regla:
- Cada tanque trae su configuración real en `SG12.dbo.Tanques`: `capmax` (nominal), `capope` (operativa ≈ 90%), `caputi` (útil ≈ 85%), **`capfon` (fondo ≈ 5%)** y **`volmin` (volumen mínimo ≈ 25%)**. Ej. Maxima 70,148 L: capope 63,133 · capfon 3,507 · volmin 17,537. Usarlos es más fiel que el "3,000 L" fijo de Bravo (que solo era una aproximación).
- `/supply/inventory` marca tanques **Activo/Inactivo** (`Tanques.est`, 0 = activo; hoy 106 de 109). Un tanque inactivo **no debe contar** en volumen, capacidad, fondeo ni nº de tanques (caso conocido: tanque 78 Gemela Grande inhabilitado).
- `/supply/inventory` calcula días como volumen/venta **por tanque** con la venta del **producto**; en estaciones con 2 tanques del mismo producto eso subestima los días. El monitor calcula por **producto** (suma de tanques activos).
- Colores de % de esa vista: <10% rojo, <30% ámbar, resto verde. Se reutilizan en las barras de nivel de tanque.
- Dato sucio: `capfon` va de −62,994 a 49,969 (hay valores absurdos). Se usa solo si `0 < capfon ≤ 15% de capmax`; si no, **fallback 3,000 L** (el valor de Bravo).

Por **estación + producto** (Regular / Premium / Diesel, agrupado igual que `scheduling_inventory_station`), solo tanques **activos**:
- `fondeo = Σ capfon` de sus tanques (con el fallback de arriba). **Es lo que significa "realmente por acabarse".**
- `útil bombeable = volumen − fondeo`.
- `DTE (autonomía, días) = (volumen − fondeo) / venta_diaria_promedio` (la venta es la del producto, MAX).
- Nivel: **Crítico** si volumen ≤ fondeo · **Urgente** DTE ≤ 2.5 · **Atender** ≤ 4 · **Revisar** ≤ 7 · **Óptimo** > 7.
- Marca adicional **"bajo mínimo"** cuando volumen < Σ `volmin` (≈ 25%): se muestra como chip/línea punteada, no cambia el nivel.
- Sin venta diaria (0/NULL): nivel "Sin dato" (gris), se muestra % de llenado.
- Nivel de **estación** = el peor de sus productos.
- **% llenado y ullage usan `capope`** (capacidad operativa, coherente con `/supply/inventory` y `/supply/scheduling`; es hasta donde realmente se puede llenar). `capmax` se muestra como "nominal" en la tarjeta del tanque. (Bravo usa la nominal: sus porcentajes serán distintos a los de esta captura.)
- Totales de estación: inventario, capacidad, % ocupación, ullage, venta total/día, autonomía promedio.

## Enfoques considerados
1. **Una página con 4 pestañas y una sola carga de datos compartida (elegido).** Una ruta `/monitor/`; el JS pide estación por estación (6 en paralelo, dibuja conforme responden, patrón de scheduling) y las 4 pestañas leen el mismo conjunto. Ventaja: los 4 tableros coinciden siempre y se consulta una sola vez. Costo: un JS mediano.
2. 4 rutas/páginas independientes, cada una con su propia consulta. Más simple por pantalla, pero consulta 4 veces a las estaciones y los números pueden diferir entre pestañas. Descartado.
3. Snapshot en tabla TG por cron (como merma). Rápido de abrir, pero agrega tabla, cron y datos con retraso; el monitor pide "tiempo real". Descartado por ahora (puede ser una mejora si la carga en vivo resulta lenta).

Mapa (decidido con el usuario): **Leaflet + OpenStreetMap**, sin llave ni costo. Capas: Calle (OSM), Claro (Carto), Satélite (Esri), Relieve (OpenTopoMap). Leaflet y markercluster se guardan localmente en `_assets/` (sin CDN). Si no gusta, se migra a Google Maps (ver "Si migramos a Google Maps").

## Diseño
**Archivos nuevos**
- `routes/monitor.php`: `monitor/` (GET, página), `monitor/estaciones/` (GET, JSON), `monitor/inventario/<int:codgas>/` (GET, JSON). Nombres `monitor.index|estaciones|inventario`.
- `_assets/controllers/monitor.php` (clase `Monitor`): `index`, `estaciones`, `inventario`. `authorized(32)` en cada uno; `session_write_close()` en `inventario` (como scheduling) para no serializar las peticiones paralelas.
- `_assets/models/MonitorModel.php`: lista de estaciones activas con `lat, lng, grupo, estructura, Ciudad, Nombre, Estacion`.
- `_assets/classes/MonitorCalculo.php`: clase pura (sin BD) con agrupación por producto, fondeo, DTE y nivel. Testeable.
- `views/monitor/index.html` (Twig): cabecera, pestañas y contenedores; **vistas parciales** de las pestañas si crecen (patrón modales/parciales del proyecto).
- `_assets/js/monitor.js`, `_assets/css/monitor.css` (estilo claro slate + colores de nivel; reutilizar convenciones de `merma.css`), `_assets/vendor/leaflet/` (+ markercluster).
- `tests/MonitorCalculoTest.php` (sin framework, como los demás): niveles, fondeo por `capfon` y su fallback (nulo, ≤0, absurdo), exclusión de tanques inactivos, MAX de venta por producto, "bajo mínimo", sin venta, estación = peor producto.
- Se edita `views/layouts/sidebar.html`: entrada "Monitor de tanques" dentro de `authorized(32)` (ABASTOS), visible sin requerir el 33.

**Endpoints**
- `/monitor/estaciones/` → `[{codigo, nombre, estacion, lat, lng, tag, zona, ciudad, tiene_telemetria}]`.
- `/monitor/inventario/<codgas>/` → tanques normalizados + `productos` (volumen, capacidad, ullage, venta_dia, dte, nivel, nº tanques) + `estacion` (nivel, totales). Error de una estación = `{success:false,message}` y ese renglón queda "Sin conexión" con botón reintentar; no afecta a las demás.

**Pestañas** (réplica del acomodo de Bravo)
- **Mapa**: barra de filtros (Tag, Producto, capa de mapa, Centrar, Actualizar, Pantalla completa), 5 tarjetas de nivel + total EDS (clic filtra el mapa), mapa con pines coloreados por nivel y agrupados, leyenda del semáforo, lista lateral de estaciones (clic centra) con chip de alerta por producto.
- **Surtido Sugerido**: tarjetas por nivel con conteo por producto, búsqueda + combustible + zona + tag, filtros rápidos (≤4 d, Fondeo, ≤2.5 d, …, Todos), orden por criticidad, tabla (estación, combustible, tanques, inventario, inv − fondeo, venta/día, DTE, % nivel, ullage, "Ver tanques"), **Copiar reporte** y **Exportar CSV**.
- **Vista Detallada**: filtros (búsqueda, tag, estado), tabla de estaciones con chips "Reg 87: 2.2 d" y nº de tanques; fila desplegable con tabla de tanques (volumen, capacidad, % con barra, venta diaria). Sin columnas de agua/alertas de sonda.
- **Datos por EDS**: selector de estación (A–Z, tag), tarjetas por producto con volumen/capacidad/% y chip de autonomía, 6 KPIs (inventario, capacidad, % ocupación, ullage, venta día, autonomía promedio), tanques en **cilindro** (nivel %, litros, capacidad operativa y nominal, espacio libre, útil bombeable = volumen − `capfon`, venta diaria, DTE; código y denominación del tanque como en `/supply/inventory`). El cilindro dibuja dos líneas de referencia: **fondo** (`capfon`, rojo) y **mínimo** (`volmin`, punteada). Sin altura/temp/agua. Sin "Histórico Diario" (no hay datos históricos aquí).

## Parte que decide el builder
- Detalle visual (espaciados, tipografía, iconos con Feather como el resto del app), textos finos, orden exacto de columnas.
- Si la carga en vivo tarda demasiado (>20 s), agregar caché corto en servidor (p. ej. 2 min) — no requiere decisión del usuario.
- Nombres de los chips de tag (`#TG`, `#Gasomex`…) y formato de coordenadas.

## Si migramos a Google Maps (solo si Leaflet no gusta)
Crear proyecto en Google Cloud → habilitar **Maps JavaScript API** → crear **API key** y restringirla por referrer HTTP al dominio del aplicativo y a esa sola API → activar facturación (hay crédito mensual gratuito). Cambio acotado a `monitor.js` y la vista. Se darán los pasos detallados si se decide.

## Confirmado por el usuario (2026-11-27)
- `capfon` = fondo (lo que ya no se bombea) y `volmin` = mínimo operativo para pedir pipa: **confirmado**.
- Umbrales de días: **los de Bravo (2.5 / 4 / 7)**, constantes en `MonitorCalculo` (`/supply/inventory` usa 1 y 3; si se prefieren, es cambiar dos constantes).

## Pendientes conocidos
- Colosio (199): coordenada aproximada; sin servidor de telemetría.
- Probar en navegador (no se levanta el servidor desde aquí: lo prueba el usuario).
- Sin commit hasta que el usuario lo pida.

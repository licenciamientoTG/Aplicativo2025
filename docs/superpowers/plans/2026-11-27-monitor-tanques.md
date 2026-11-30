# Monitor de tanques (Abastos) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Sección "Monitor de tanques" en Abastos (`/monitor/`) con 4 pestañas (Mapa, Surtido Sugerido, Vista Detallada, Datos por EDS) sobre el inventario en vivo de las estaciones.

**Architecture:** El cálculo de niveles vive en una clase PHP pura (`MonitorCalculo`) que recibe telemetría (`vw_tank_info`) + configuración del tanque (`SG12.dbo.Tanques`) y devuelve tanques normalizados, resumen por producto y nivel. El controlador `Monitor` expone 3 rutas (página + 2 JSON). El navegador pide estación por estación (6 en paralelo) y las 4 pestañas leen el mismo estado compartido.

**Tech Stack:** PHP 8 MVC + Twig, jQuery, SQL Server (PDO sqlsrv / OPENQUERY), Leaflet 1.9.4 + markercluster 1.5.3 (locales, sin CDN), tests sin framework (`php tests/X.php`, `node tests/x.js`).

**Spec:** `docs/superpowers/specs/2026-11-27-monitor-tanques-design.md` (leerlo antes de empezar).

## Global Constraints
- Permiso: `authorized(32)` (Ver módulo de Abastos), verificado dentro del controlador; las rutas van **sin** `permission:` (igual que `routes/merma.php`).
- Solo lectura: nada se escribe en TG ni en bases de estación.
- Constantes de negocio (exactas): fondeo fallback **3,000 L**; `capfon` válido solo si `0 < capfon ≤ 15% de capmax`; niveles por DTE: Urgente **≤ 2.5**, Atender **≤ 4**, Revisar **≤ 7**, Óptimo **> 7**; Crítico si `volumen ≤ fondeo`; "bajo mínimo" si `volumen < Σ volmin`.
- Solo tanques **activos** (`SG12.dbo.Tanques.est = 0`) cuentan en volumen, capacidad, fondeo y nº de tanques. Venta diaria por producto = **MAX** entre tanques (no suma).
- % llenado y ullage con `CapacidadOpe`; `capmax` solo se muestra como "nominal".
- Barras de % por tanque: `< 10` rojo, `< 30` ámbar, resto verde.
- Sin temperatura/altura/agua, sin vista por usuario, sin auto-refresh, sin histórico.
- Máx. **6** consultas de estación en paralelo en el navegador.
- Enlaces por nombre: `{{ url('monitor.x') }}` en Twig y `routeUrl('monitor.x', {...})` en JS; nunca URLs a mano.
- **No escribir credenciales en ningún archivo del repo** (las de BD están en `_assets/classes/common/MySqlPdoHandler.class.php`; para consultas `sqlcmd` de verificación usar esas, sin copiarlas a documentos ni al historial de commits).
- **No hacer commit ni push por cuenta propia** (regla del proyecto: solo cuando el usuario lo pida). El árbol ya tiene cambios ajenos (`views/payment/*`); no tocarlos. No levantar el servidor PHP: las pruebas de navegador las hace el usuario.
- Archivos con tildes/ñ: editar con Edit/Write (UTF-8), nunca con PowerShell `Set-Content`.

## Review Focus
- Estación sin telemetría o caída (Colosio, Praxedis, timeout): no rompe la carga de las demás, queda "Sin telemetría/Sin conexión" y fuera de totales (test de `pool`, Task 4).
- Tanque inactivo (`est ≠ 0`) con volumen grande: no entra a ningún total (test Task 1).
- Producto sin venta diaria (0 o NULL): sin división entre cero, nivel `SIN_DATO` (test Task 1).
- `capfon` sucio (NULL, 0, negativo, > 15% de capmax): cae al fallback 3,000 L (test Task 1).
- Estación sin `lat/lng` (NULL, 0 o texto): aparece en lista y tablas pero no se pinta pin (test Task 4 `tieneCoordenadas`).

## File Structure
| Archivo | Responsabilidad |
|---|---|
| `_assets/classes/MonitorCalculo.class.php` (nuevo) | Lógica pura de negocio, sin BD |
| `tests/MonitorCalculoTest.php` (nuevo) | Pruebas de la clase anterior |
| `_assets/models/TanquesModel.php` (modif.) | + `get_config_tanques()` |
| `_assets/models/MonitorModel.php` (nuevo) | Lista de estaciones activas con tag/zona/coords |
| `_assets/controllers/monitor.php` (nuevo) | `index`, `estaciones`, `inventario` |
| `routes/monitor.php` (nuevo) | 3 rutas |
| `views/layouts/sidebar.html` (modif.) | Entrada "Monitor de tanques" en ABASTOS |
| `views/monitor/index.html` (nuevo) | Cascarón: cabecera, filtros, pestañas, contenedores |
| `_assets/css/monitor.css` (nuevo) | Estilos (claro slate, colores de nivel) |
| `_assets/vendor/leaflet/` (nuevo) | Leaflet + markercluster locales |
| `_assets/js/monitor_util.js` (nuevo) | Helpers puros (pool, CSV, formatos, niveles, coords) |
| `tests/monitor_util_test.js` (nuevo) | Pruebas de los helpers |
| `_assets/js/monitor.js` (nuevo) | Estado compartido, carga, filtros, pestañas |
| `_assets/js/monitor_mapa.js`, `monitor_surtido.js`, `monitor_detalle.js`, `monitor_eds.js` (nuevos) | Una pestaña cada uno |

---

### Task 1: `MonitorCalculo` (lógica pura) con pruebas

**Files:**
- Create: `_assets/classes/MonitorCalculo.class.php`
- Test: `tests/MonitorCalculoTest.php`

**Interfaces:**
- Produces (todos `public static`, el autoload los encuentra por nombre `MonitorCalculo`):
  - consts: `FONDEO_DEFAULT = 3000.0`, `FONDO_MAX_PCT = 0.15`, `DTE_URGENTE = 2.5`, `DTE_ATENDER = 4.0`, `DTE_REVISAR = 7.0`, `ORDEN = ['CRITICO','URGENTE','ATENDER','REVISAR','OPTIMO']` (de peor a mejor).
  - `familiaProducto(string $nombre): string` → `'Diesel'|'Premium'|'Regular'`, o el nombre tal cual / `'Otro'` si vacío (misma regla que `Supply::scheduling_inventory_station`: diesel; premium o super; regular, magna o maxima; en minúsculas).
  - `fondoTanque(?float $capfon, float $capmax): float`
  - `nivel(float $volumen, float $fondeo, ?float $dte): string` → uno de `ORDEN` o `'SIN_DATO'`.
  - `normalizarTanques(array $telemetria, array $config): array` → lista de tanques con claves: `tank_id:int, codigo:int, den:string, producto:string(familia), volumen:float, cap_operativa:float, cap_nominal:float, fondo:float, minimo:float, util:float (volumen−fondo, mín. 0), ullage:float (cap_operativa−volumen, mín. 0), porcentaje:?float (1 decimal, sobre cap_operativa), venta_dia:?float, activo:bool`. `$telemetria` = filas de `vw_tank_info` (`tank_id, product_name, CapacidadOpe, capmax, current_volume, average_daily_sales`); `$config` = filas de `SG12.dbo.Tanques` (`cod, den, est, capfon, volmin`), cruce `tank_id = cod`. Sin fila de config: `activo=true`, `den=''`, `fondo=3000`, `minimo=0`.
  - `agruparProductos(array $tanques): array` → mapa familia → `['producto','tanques'(int activos),'volumen','cap_operativa','cap_nominal','fondeo','minimo','util','ullage','porcentaje'(?float),'venta_dia'(?float MAX),'dte'(?float, 1 decimal),'nivel','bajo_minimo'(bool)]`. Ignora tanques `activo=false`. `dte` se redondea solo para mostrar; `nivel` se decide con el valor sin redondear.
  - `peor(array $niveles): string` → el peor según `ORDEN`; ignora `'SIN_DATO'`; si no queda ninguno → `'SIN_DATO'`.
  - `resumenEstacion(array $productos): array` → `['nivel','inventario','capacidad'(Σ cap_operativa),'ocupacion'(?float 1 decimal),'ullage','venta_dia'(Σ),'autonomia'(?float: promedio simple de los `dte` no nulos, 1 decimal)]`.

- [ ] **Step 1: Escribir `tests/MonitorCalculoTest.php`** (formato de `tests/support.php`: `require __DIR__.'/support.php'; require __DIR__.'/../_assets/classes/MonitorCalculo.class.php'; check(...); finish();`). Casos, con estos valores exactos:
  - `familiaProducto`: `'T-Maxima Regular'→'Regular'`, `'T-Super Premium'→'Premium'`, `'T.Super Premium'→'Premium'`, `'Diesel'→'Diesel'`, `'Magna'→'Regular'`, `''→'Otro'`.
  - `fondoTanque`: `(3507.0, 70148.0)=3507.0`; `(null,70148.0)`, `(0.0,70148.0)`, `(-62994.0,70148.0)`, `(49969.0,70148.0)` y `(10501.0,70000.0)` → `3000.0`; `(10500.0,70000.0)=10500.0` (límite 15% válido).
  - `nivel`: `(3500,3500,null)→CRITICO`; `(3000,3500,5.0)→CRITICO`; `(9000,3500,null)→SIN_DATO`; DTE `2.5→URGENTE`, `2.5001→ATENDER`, `4.0→ATENDER`, `4.01→REVISAR`, `7.0→REVISAR`, `7.01→OPTIMO` (con volumen>fondeo).
  - `normalizarTanques`: telemetría `{tank_id:9, product_name:'T-Maxima Regular', CapacidadOpe:63133, capmax:70148, current_volume:25787, average_daily_sales:10359}` + config `{cod:9, den:'T-Maxima Regular', est:0, capfon:3507, volmin:17537}` → `activo=true, fondo=3507.0, minimo=17537.0, porcentaje=40.8 (25787/63133), util=22280.0, ullage=37346.0, producto='Regular'`. Con `est:1` → `activo=false`. Sin fila de config → `activo=true, fondo=3000.0, minimo=0.0, den=''`.
  - `agruparProductos` (Regular: T1 vol 20000 capope 63000 capmax 70000 fondo 3500 minimo 17500 venta 12000; T2 vol 10000 capope 36000 capmax 40000 fondo 2000 minimo 10000 venta 12000; T3 **inactivo** vol 99999 capope 50000 fondo 1000 venta 12000): `tanques=2, volumen=30000, cap_operativa=99000, cap_nominal=110000, fondeo=5500, minimo=27500, util=24500, ullage=69000, porcentaje=30.3, venta_dia=12000 (no 24000), dte=2.0, nivel='URGENTE', bajo_minimo=false`. Con T1 vol 17000 → `volumen=27000, bajo_minimo=true, dte=1.8`. Con `venta_dia=null` en todos → `dte=null, nivel='SIN_DATO'`. Con `venta_dia=0` → igual (sin división entre cero). Volumen ≤ fondeo con venta 0 → `CRITICO`.
  - `peor(['ATENDER','URGENTE','SIN_DATO'])='URGENTE'`; `peor(['SIN_DATO'])='SIN_DATO'`; `peor([])='SIN_DATO'`.
  - `resumenEstacion` con P1 `{volumen:30000,cap_operativa:99000,ullage:69000,venta_dia:12000,dte:2.0,nivel:'URGENTE'}`, P2 `{volumen:10000,cap_operativa:40000,ullage:30000,venta_dia:5000,dte:3.0,nivel:'ATENDER'}`, P3 `{volumen:500,cap_operativa:20000,ullage:19500,venta_dia:null,dte:null,nivel:'SIN_DATO'}` → `inventario=40500, capacidad=159000, ocupacion=25.5, ullage=118500, venta_dia=17000, autonomia=2.5, nivel='URGENTE'`. `resumenEstacion([])` → `nivel='SIN_DATO'`, `ocupacion=null`, `autonomia=null`, sumas 0.
- [ ] **Step 2: Correr y ver que falla** — `php tests/MonitorCalculoTest.php` → error de archivo/clase inexistente.
- [ ] **Step 3: Implementar `MonitorCalculo`** con las firmas de Interfaces. Un solo paso de redondeo al final de cada campo; `porcentaje` y `ocupacion` con `round(x, 1)`; evitar división entre cero devolviendo `null`.
- [ ] **Step 4: Correr** — `php tests/MonitorCalculoTest.php` → todas las líneas `ok`, termina sin `FALLA`.

---

### Task 2: Capa de datos (`TanquesModel` + `MonitorModel`)

**Files:**
- Modify: `_assets/models/TanquesModel.php` (agregar método después de `get_tank_info_estacion`, ~línea 114)
- Create: `_assets/models/MonitorModel.php`

**Interfaces:**
- Produces:
  - `TanquesModel::get_config_tanques(int $codgas): array` → filas `cod, den, est, capmax, capope, caputi, capfon, volmin` de `SG12.dbo.Tanques WHERE codgas = ?` (consulta parametrizada vía `$this->sql->select`). No modificar `get_tank_info_estacion` ni `merge_tanque_info`.
  - `MonitorModel extends Model`: `get_estaciones(): array` → `SELECT Codigo, Nombre, Estacion, Ciudad, grupo, estructura, lat, lng, Servidor, BaseDatos FROM [TG].[dbo].[Estaciones] WHERE activa = 1 AND Codigo > 0 ORDER BY Codigo`, devolviendo por fila: `codigo:int, nombre, estacion, ciudad, tag (grupo), zona (estructura), lat:?float, lng:?float, tiene_telemetria:bool` (`Servidor` y `BaseDatos` no vacíos tras `trim`). No expone `Servidor/BaseDatos` al cliente.

- [ ] **Step 1: Validar el SQL (solo lectura)** con `sqlcmd` contra `192.168.0.6` usando las credenciales de `MySqlPdoHandler.class.php` (no copiarlas a ningún archivo): `SELECT cod,den,est,capmax,capope,caputi,capfon,volmin FROM SG12.dbo.Tanques WHERE codgas=3` → 2 filas (cod 8 y 9); y `SELECT COUNT(*) FROM TG.dbo.Estaciones WHERE activa=1 AND Codigo>0` → **38** (37 con telemetría + Colosio 199 sin servidor).
- [ ] **Step 2: Implementar** ambos métodos según Interfaces.
- [ ] **Step 3: Verificar sintaxis** — `php -l _assets/models/TanquesModel.php` y `php -l _assets/models/MonitorModel.php` → `No syntax errors detected`.

---

### Task 3: Controlador, rutas y sidebar

**Files:**
- Create: `_assets/controllers/monitor.php`, `routes/monitor.php`
- Modify: `views/layouts/sidebar.html` (dentro del bloque `authorized(32)` de ABASTOS, junto a la entrada de `/supply/scheduling` ~línea 205; la entrada va **fuera** del submenú "Reportes" para que no exija el permiso 33)

**Interfaces:**
- Consumes: `MonitorCalculo::*` (Task 1), `TanquesModel::get_tank_info_estacion(int): ?array` y `get_config_tanques(int): array` (Task 2), `MonitorModel::get_estaciones()`.
- Produces (contratos que consume el JS):
  - `GET monitor/` → `Monitor::index()`, nombre `monitor.index`, renderiza `views/monitor/index.html` (solo el cascarón; los datos llegan por las dos rutas JSON).
  - `GET monitor/estaciones/` → `Monitor::estaciones()`, nombre `monitor.estaciones`: `{success:true, estaciones:[{codigo,nombre,estacion,ciudad,tag,zona,lat,lng,tiene_telemetria}]}`.
  - `GET monitor/inventario/<int:codgas>/` → `Monitor::inventario(int $codgas)`, nombre `monitor.inventario`: éxito `{success:true, codigo, estacion:<resumenEstacion>, productos:<agruparProductos>, tanques:<normalizarTanques>}`; error `{success:false, message}` (sin servidor: `'La estación no tiene telemetría'`; excepción de conexión: el mensaje de la excepción o `'Sin conexión con la estación'`).
- Cada método abre con `authorized(32)` (misma negativa que usa `Merma::analisis`; copiarla). `inventario` y `estaciones` hacen `header('Content-Type: application/json')` y `session_write_close()` antes de consultar (patrón de `scheduling_inventory_station`), y responden con `json_output(...)`.

- [ ] **Step 1: Crear `routes/monitor.php`** con `group('monitor/', [...])` y las 3 rutas (`methods: ['GET']`, sin `permission:`, sin `alias`).
- [ ] **Step 2: Crear el controlador** `class Monitor` (constructor `__construct($twig)` instancia `MonitorModel` y `TanquesModel`).
- [ ] **Step 3: Agregar la entrada del sidebar** "Monitor de tanques" con `href="{{ url('monitor.index') }}"` e ícono feather `activity`, con el mismo markup `sidebar-item/sidebar-link` de sus vecinos.
- [ ] **Step 4: Verificar** — `php -l _assets/controllers/monitor.php`; `php tools/routes.php lint` → sin conflictos ni nombres desconocidos; `php tools/routes.php list` muestra las 3 rutas de `monitor`; `php tests/RouterTest.php` → sin `FALLA`.

---

### Task 4: Cascarón de la página, Leaflet local y helpers JS

**Files:**
- Create: `views/monitor/index.html`, `_assets/css/monitor.css`, `_assets/js/monitor_util.js`, `_assets/js/monitor.js`, `_assets/vendor/leaflet/` (leaflet.js, leaflet.css, images/, leaflet.markercluster.js, MarkerCluster.css, MarkerCluster.Default.css)
- Test: `tests/monitor_util_test.js`

**Interfaces:**
- Produces `window.MonitorUtil` (también `module.exports` para node):
  - `NIVELES`: `{CRITICO:{label:'Crítico',color:'#DC2626',orden:0}, URGENTE:{'Urgente','#EA580C',1}, ATENDER:{'Atender','#CA8A04',2}, REVISAR:{'Revisar','#16A34A',3}, OPTIMO:{'Óptimo','#0284C7',4}, SIN_DATO:{'Sin dato','#94A3B8',5}}`.
  - `pool(items: any[], limit: number, worker: (item)=>Promise): Promise<void>` — nunca más de `limit` workers a la vez; un worker que rechaza **no** detiene a los demás.
  - `toCsv(rows: any[][], headers: string[]): string` — separador `,`, escapa `"`, comas y saltos de línea, antepone BOM `﻿`, líneas con `\r\n`.
  - `tieneCoordenadas(est): boolean` — `true` solo si `lat` y `lng` son números finitos (acepta strings numéricos) distintos de 0.
  - `fmtL(n): string` (`25,787`, `—` si null), `fmtDias(d): string` (`2.2 d`, `—` si null), `colorBarra(pct): string` (`<10` rojo `#DC2626`, `<30` ámbar `#CA8A04`, resto verde `#16A34A`).
- Produces `window.Monitor` (en `monitor.js`): `Monitor.state = {estaciones:[], inv:{[codigo]:{estado:'cargando'|'ok'|'error'|'sin_telemetria', data?, message?}}, filtros:{tag:'',zona:'',producto:'',texto:'',estado:''}, cargadoEn:null}`; `Monitor.cargarTodo(): Promise` (pide `/monitor/estaciones/`, luego `MonitorUtil.pool(estacionesConTelemetria, 6, cargarEstacion)`); `Monitor.cargarEstacion(codigo): Promise` (usa `routeUrl('monitor.inventario', {codgas: codigo})`, timeout 60 s; errores → estado `error`/`sin_telemetria`, nunca lanza); `Monitor.estacionesFiltradas(): est[]` (aplica filtros tag, zona, texto sobre código/nombre/ciudad/tag, y estado de la estación); `Monitor.registrarTab(nombre, {render:()=>void})`; `Monitor.render()` repinta la pestaña activa y los indicadores comunes; pestaña activa en `location.hash` (`#mapa|#surtido|#detalle|#eds`, default `#mapa`). Cada vez que llega una estación se llama `Monitor.render()` con un debounce de ~150 ms.

- [ ] **Step 1: Escribir `tests/monitor_util_test.js`** (assert nativo de node, `require('../_assets/js/monitor_util.js')`): `pool` con 10 items y límite 3 registra pico de concurrencia ≤ 3 y procesa los 10; con un worker que rechaza el item 4, los otros 9 terminan y `pool` resuelve; `toCsv([['a,b','x"y','l1\nl2']], ['c1','c2','c3'])` empieza con `﻿`, y contiene `"a,b"`, `"x""y"` y `"l1\nl2"`; `tieneCoordenadas`: `{lat:31.7,lng:-106.4}`→true, `{lat:'31.7',lng:'-106.4'}`→true, `{lat:null,lng:-106}`→false, `{lat:0,lng:0}`→false, `{lat:'abc',lng:1}`→false; `colorBarra(9.9)` rojo, `(10)` ámbar, `(29.9)` ámbar, `(30)` verde; `fmtL(25787.4)==='25,787'`, `fmtL(null)==='—'`, `fmtDias(2.2)==='2.2 d'` (el servidor ya manda 1 decimal), `fmtDias(null)==='—'`.
- [ ] **Step 2: Correr** — `node tests/monitor_util_test.js` → falla (módulo inexistente).
- [ ] **Step 3: Implementar `monitor_util.js`** (patrón UMD mínimo: asigna `window.MonitorUtil` y, si existe `module`, `module.exports`). Correr de nuevo → todo pasa.
- [ ] **Step 4: Descargar Leaflet local** — con `curl -L -o` desde `https://unpkg.com/leaflet@1.9.4/dist/` (`leaflet.js`, `leaflet.css`, `images/marker-icon.png`, `marker-icon-2x.png`, `marker-shadow.png`, `layers.png`, `layers-2x.png`) y `https://unpkg.com/leaflet.markercluster@1.5.3/dist/` (`leaflet.markercluster.js`, `MarkerCluster.css`, `MarkerCluster.Default.css`) hacia `_assets/vendor/leaflet/`. Verificar con `ls -la _assets/vendor/leaflet` que ningún archivo pese 0 bytes.
- [ ] **Step 5: Crear `views/monitor/index.html`** extendiendo `views/layouts/base.html` (`title`, `menutitle` = "Monitor de tanques"). Bloque `mycss`: enlaces a `leaflet.css`, `MarkerCluster.css`, `MarkerCluster.Default.css` y `monitor.css` (mismo tipo de `<link>` que usa `views/merma/analisis.html`). Contenido: barra de estado ("N estaciones · actualizado hh:mm"), filtros comunes (Tag, Zona, Producto, texto), navegación de 4 pestañas (`#mapa`, `#surtido`, `#detalle`, `#eds`) y 4 contenedores `<section id="tab-mapa|tab-surtido|tab-detalle|tab-eds">`. Bloque `myjs`: `leaflet.js`, `leaflet.markercluster.js`, `monitor_util.js`, `monitor.js` y los 4 JS de pestaña con `{{ js_v('...') }}`; los scripts de pestaña se agregan en sus tareas. Los selectores de Tag/Zona se llenan desde `/monitor/estaciones/` (valores únicos de `tag` y `zona`).
- [ ] **Step 6: Implementar `monitor.js` y `monitor.css`** según Interfaces. CSS: fondo `#F8FAFC`, tarjetas blancas con borde `#E2E8F0`, chips de nivel con los colores de `NIVELES`, tabs tipo píldora; mantener el sidebar del aplicativo (no ocultarlo).
- [ ] **Step 7: Verificar** — `node tests/monitor_util_test.js` pasa; `php tools/routes.php lint` sigue limpio (revisa los `routeUrl()` de `monitor.js`).

---

### Task 5: Pestaña Mapa Geoespacial

**Files:**
- Create: `_assets/js/monitor_mapa.js` (+ estilos en `monitor.css`)
- Modify: `views/monitor/index.html` (script y contenido de `#tab-mapa`)

**Interfaces:**
- Consumes: `Monitor.state`, `Monitor.estacionesFiltradas()`, `Monitor.registrarTab`, `MonitorUtil.NIVELES/tieneCoordenadas/fmtDias`.
- Produces: `Monitor.registrarTab('mapa', {render})`.

- [ ] **Step 1: Implementar** — `#tab-mapa` con: barra (Tag, Producto Todos/Regular/Premium/Diesel, capa de mapa **Calle (OSM) / Claro (Carto) / Satélite (Esri) / Relieve (OpenTopoMap)** con sus URLs de tiles estándar y atribución, botones Centrar, Actualizar → `Monitor.cargarTodo()`, Pantalla completa → `requestFullscreen` del contenedor); 6 tarjetas (Total EDS con % llenado global, Crítico, Urgente, Atender, Revisar, Óptimo; contadores por nivel de **estación**; clic en una tarjeta filtra el mapa y la lista, otro clic la quita); mapa Leaflet con `fitBounds` de los pines (vista inicial norte de México), `markerClusterGroup`, pines coloreados con `NIVELES[nivel].color` (estaciones sin telemetría en `SIN_DATO`; **sin coordenadas: no se pinta pin**), popup con nombre, nivel y chips por producto; leyenda "Semáforo de suministro" con los 5 niveles; lista lateral "Estaciones en monitoreo" (contador, tarjeta con código, nombre, ciudad, chip de nivel y alerta por producto en nivel Crítico/Urgente/Atender, clic centra y abre popup). El filtro de producto cambia el nivel usado por estación al del producto elegido. El mapa se crea una sola vez (al primer `render`) y `invalidateSize()` al mostrarse la pestaña.
- [ ] **Step 2: Verificar** — `node --check _assets/js/monitor_mapa.js`; `php tools/routes.php lint`. Revisión visual: la hace el usuario en `http://localhost:8001/monitor/#mapa` (ver Task 9).

---

### Task 6: Pestaña Surtido Sugerido

**Files:**
- Create: `_assets/js/monitor_surtido.js`
- Modify: `views/monitor/index.html`, `monitor.css`

**Interfaces:**
- Consumes: igual que Task 5 + `MonitorUtil.toCsv/fmtL/fmtDias`.
- Produces: `Monitor.registrarTab('surtido', {render})`; badge rojo del tab = nº de productos en `CRITICO` o `URGENTE`.

- [ ] **Step 1: Implementar** — encabezado "Planificador de surtido sugerido por autonomía" con fórmula `(Inventario − Fondeo) / Venta diaria`, botones **Copiar reporte** (texto plano, una línea por renglón: `Estación | Producto | Inv L | DTE | Nivel`, vía `navigator.clipboard.writeText`), **Exportar CSV** (`toCsv`, nombre `surtido_sugerido_AAAA-MM-DD.csv`) y Actualizar; 5 tarjetas por nivel con conteo y chips por producto; filtros: búsqueda, combustible, zona, tag; filtros rápidos **Requieren surtido (≤ 4 d)** (niveles CRITICO/URGENTE/ATENDER, activo por defecto), Fondeo (Crítico), ≤ 2.5 d, ≤ 4 d, ≤ 7 d, > 7 d, Todos; orden por criticidad (`NIVELES.orden`, luego DTE ascendente) o por estación; tabla con una fila por **estación + producto**: estación (código, nombre, tag), combustible, nº tanques, inventario, **inv − fondeo** (`util`), venta diaria prom., DTE con chip de color, % nivel, espacio libre (ullage) y botón "Ver tanques" que cambia a `#eds` con esa estación seleccionada. Borde izquierdo de cada fila con el color del nivel.
- [ ] **Step 2: Verificar** — `node --check _assets/js/monitor_surtido.js`.

---

### Task 7: Pestaña Vista Detallada

**Files:**
- Create: `_assets/js/monitor_detalle.js`
- Modify: `views/monitor/index.html`, `monitor.css`

**Interfaces:** consumes lo mismo; produces `Monitor.registrarTab('detalle', {render})`.

- [ ] **Step 1: Implementar** — título "Directorio operativo y tabular de estaciones"; panel plegable "Filtros y búsqueda de estaciones" (texto, tag, estado = Todos/Crítico/…/Sin conexión) con contador "Mostrando N de M"; tabla de estaciones ordenable por código o nombre: código, nombre + `#tag`, chips de autonomía por producto (`Reg 87: 2.2d`, color del nivel), estado ("Activa", "Cargando…", "Sin conexión" con botón reintentar → `Monitor.cargarEstacion`, "Sin telemetría"), nº de tanques activos, botón **Ver/Ocultar tanques**. Fila desplegable con tabla de tanques: tanque (código + denominación + badge Activo/Inactivo), producto, volumen, capacidad operativa, % llenado con barra (`MonitorUtil.colorBarra`), venta diaria del producto, chip **"Bajo mínimo"** cuando el tanque tiene `volumen < minimo`, y DTE del producto. Los tanques inactivos se listan atenuados y fuera de los totales. Sin columnas de agua ni alertas de sonda.
- [ ] **Step 2: Verificar** — `node --check _assets/js/monitor_detalle.js`.

---

### Task 8: Pestaña Datos por EDS (tanques en cilindro)

**Files:**
- Create: `_assets/js/monitor_eds.js`
- Modify: `views/monitor/index.html`, `monitor.css`

**Interfaces:** consumes lo mismo; produces `Monitor.registrarTab('eds', {render})` y `Monitor.seleccionarEstacion(codigo)` (usado por "Ver tanques" de Task 6; se guarda en `Monitor.state.edsCodigo`).

- [ ] **Step 1: Implementar** — selector de estación (A–Z / por código, respeta filtro de tag), botón Actualizar la estación; sección **Consolidado por producto** (tarjeta por Regular/Premium/Diesel: tanques, volumen actual sumado, ocupación %, capacidad operativa, chip de autonomía con nivel); 6 KPIs: Total inventario, Capacidad instalada (operativa), % ocupación, Ullage consolidado, Venta total día, Autonomía promedio (`estacion.*`); **Monitoreo gráfico de tanques**: una tarjeta por tanque activo con cilindro (div con altura = `porcentaje`, color por producto: Regular verde `#009559`, Premium rojo `#DC2626`, Diesel oscuro `#0F172A`), marca de % grande y litros, **línea roja a la altura de `fondo`** y **línea punteada a la altura de `minimo`** (ambas como % de `cap_operativa`), y pie con: Capacidad operativa y nominal, Espacio libre (ullage), Útil bombeable (`util`), Venta diaria, Autonomía (DTE del producto), badges de producto y de nivel. Tanques inactivos: tarjeta gris con "Inactivo", sin cilindro de nivel. Sin altura/temp/agua ni "Histórico Diario".
- [ ] **Step 2: Verificar** — `node --check _assets/js/monitor_eds.js`.

---

### Task 9: Verificación integral y entrega

**Files:** ninguno nuevo.

- [ ] **Step 1: Pruebas automáticas** — `php tests/MonitorCalculoTest.php`, `node tests/monitor_util_test.js`, `php tests/RouterTest.php`, `php tools/routes.php lint` → todo en verde y sin FALLA.
- [ ] **Step 2: Sintaxis** — `php -l` de los PHP nuevos/modificados y `node --check` de los 6 JS nuevos.
- [ ] **Step 3: Humo de datos contra la BD** (solo lectura, sin levantar servidor) — script CLI desechable en el scratchpad (no en el repo) que cargue `header.class.php` + autoload, llame a `TanquesModel::get_tank_info_estacion(3)`, `get_config_tanques(3)` y `MonitorCalculo::normalizarTanques/agruparProductos/resumenEstacion`, e imprima el JSON. Esperado en la estación 3: Regular con `fondeo = 3507` y Premium con `fondeo = 2009` (los `capfon` de sus tanques activos), ambos con `nivel` distinto de `SIN_DATO`. Si el bootstrap no carga por CLI, omitir este paso y anotarlo en el resumen; el usuario valida en navegador.
- [ ] **Step 4: Resumen al usuario** con: archivos creados/modificados (lista completa, por la regla de deploy manual), la checklist de navegador para `http://localhost:8001/monitor/` (4 pestañas cargan; las 37 estaciones con telemetría responden; Colosio sale "Sin telemetría" y su pin es aproximado; filtro por tag; Exportar CSV; el mapa muestra pines de Juárez y Aguascalientes; cilindros con línea de fondo y mínimo) y una propuesta de commit (lista de archivos) **sin ejecutarlo** hasta que el usuario lo pida. Mencionar que si Leaflet no convence, el paso a Google Maps está descrito en el spec.

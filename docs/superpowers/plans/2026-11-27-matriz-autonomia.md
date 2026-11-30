# Matriz de autonomía Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pestaña "Matriz de autonomía" en `/monitor/`: por estación y producto, cuántos días y hasta qué fecha dura el inventario simulando la venta real por día de la semana (últimas 6 semanas de `merma_diaria`).

**Architecture:** El cálculo vive en `MonitorCalculo` (PHP puro, con pruebas). El endpoint existente `inventario()` suma una clave `autonomia` a cada producto (una consulta extra a `TG.dbo.merma_diaria` por estación; el JS ya carga las estaciones en paralelo). La pestaña nueva solo presenta `state.inv[...].data.productos[p].autonomia`. No hay ruta nueva.

**Tech Stack:** PHP 8 sin framework (pruebas con `tests/support.php`), SQL Server vía `$this->sql->select`, jQuery sin bundler, node para pruebas JS.

**Spec:** `docs/superpowers/specs/2026-11-27-matriz-autonomia-design.md` (aprobado por el usuario: "vamos con la 2"). Decisión de este plan sobre lo que el spec dejó al builder: el cálculo final va en el servidor dentro de `inventario()` (no hay endpoint `/monitor/autonomia/`), porque ahí ya están volumen y fondeo.

## Global Constraints

- Textos de interfaz en español; sin dependencias nuevas (jQuery ya está, no hay bundler).
- Permiso 32, ya verificado con `authorized(32)` en el controlador; no se agregan rutas.
- Ventana de perfil: 42 días terminando AYER (`hoy − 42` … `hoy − 1`); mediana por día de la semana (ISO 1=lunes … 7=domingo); mínimo 3 observaciones por día de la semana, si no: mediana global de la ventana y marca `estimado`; mínimo 14 días con dato en la ventana, si no: SIN_DATO.
- Simulación: el día de hoy se descuenta completo; tope 14 días (`>14 d`).
- Niveles: se reutiliza `MonitorCalculo::nivel($volumen, $fondeo, $dias)` (≤2.5 urgente, ≤4 atender, ≤7 revisar, >7 óptimo; CRITICO si volumen ≤ fondeo).
- Producto = familia (`MonitorCalculo::familiaProducto`): Regular, Premium, Diesel. Los nombres en `merma_diaria` son sucios (`'   T-Maxima Regular'`, `' Gasolina Premium Mayor o Igual a 91 Octanos'`, `'MAXIMA'`, `'DIESEL'`): siempre normalizar con `familiaProducto(trim(...))`.
- Todo texto que venga de BD se escapa antes de ir a HTML (`esc`).
- No levantar el servidor PHP. Se commitea SOLO en la rama local `matriz-autonomia` de este worktree (para poder revisar cada tarea); nunca push ni merge a main (lo pide el usuario aparte). No credenciales en el repo ni en prompts. Editar con Edit/Write, nunca con `Set-Content`. Lectura de BD autorizada (solo SELECT).
- Scripts de prueba contra BD van en el scratchpad (fuera del repo): `C:\Users\ALEJAN~1.MAR\AppData\Local\Temp\claude\b7c9274fda4a4aa9\a05349b3-9156-43f6-9518-69ed15b88ff4\scratchpad`. Patrón de arranque: `$_SERVER['DOCUMENT_ROOT']='C:/Users/alejandro.martinez/Desktop/codigo/AplicativoPhp'; $_SERVER['REQUEST_URI']='/'; chdir($_SERVER['DOCUMENT_ROOT']); require '_assets/classes/header.class.php'; require '_assets/classes/php_functions.php'; require '_assets/classes/autoload.php';`.
- Datos reales de referencia: `merma_diaria(fecha date, codgas int = Estaciones.Codigo, codprd, producto, turno, ventas_reales float, ...)`, varios turnos por día (sumar); sin filas duplicadas por (fecha, codgas, codprd, turno). Estaciones 3, 40 y 199 llevan 1–3 días de atraso.

## Review Focus

1. Producto o estación sin ventas suficientes (< 14 días) → "—" / SIN_DATO, nunca "0 días" ni error de división por cero (Tasks 1 y 3).
2. Volumen ≤ fondeo → 0 días y CRITICO aunque no haya ventas (Task 1).
3. Un día de la semana con < 3 observaciones o ventas todas en 0 → fallback y marca "estimado", sin ciclo infinito (Task 1).
4. Datos atrasados (último día < ayer) → la celda muestra "datos al DD/MM" (Tasks 1 y 4).
5. Falla de la consulta a `merma_diaria` no rompe `inventario()`; estación sin telemetría / con error no muestra "0 días" (Tasks 2 y 3).

## Estructura de archivos

- Modificar `_assets/classes/MonitorCalculo.class.php` — perfil semanal, simulación, autonomía por producto.
- Modificar `tests/MonitorCalculoTest.php` — pruebas de lo anterior.
- Modificar `_assets/models/MonitorModel.php` — `get_ventas_diarias`.
- Modificar `_assets/controllers/monitor.php` — agrega `autonomia` en `inventario()`.
- Crear `_assets/js/monitor_autonomia.js` — lógica pura (exportable a node) + pestaña.
- Crear `tests/monitor_autonomia_test.js`.
- Modificar `_assets/js/monitor.js` (TABS y `estacionesFiltradas`), `views/monitor/index.html`, `_assets/css/monitor.css`.

---

### Task 1: Cálculo de autonomía en MonitorCalculo

**Files:**
- Modify: `_assets/classes/MonitorCalculo.class.php`
- Test: `tests/MonitorCalculoTest.php` (agregar al final, antes de `finish()`)

**Interfaces:**
- Consumes: `familiaProducto(string): string`, `nivel(float $volumen, float $fondeo, ?float $dte): string` (existentes); un producto de `agruparProductos` (usa `volumen`, `fondeo`, `util`).
- Produces (todos `public static` en `MonitorCalculo`):
  - constantes `AUT_DIAS_VENTANA = 42`, `AUT_MIN_OBS_DOW = 3`, `AUT_MIN_DIAS = 14`, `AUT_TOPE_DIAS = 14`.
  - `ventasPorFamilia(array $filas, string $familia): array` — `$filas` = `[['fecha'=>'Y-m-d','producto'=>string,'litros'=>float], ...]`; devuelve `[['fecha'=>'Y-m-d','litros'=>float], ...]` ordenado por fecha asc, sumando por día solo las filas cuya `familiaProducto(trim(producto))` es `$familia`.
  - `perfilSemanal(array $ventas, string $hoy): array` — `$ventas` = salida de `ventasPorFamilia`; devuelve `['perfil'=>[1..7 => ?float], 'estimado'=>[1..7 => bool], 'dias_con_dato'=>int, 'ultimo_dia'=>?string, 'suficiente'=>bool]`. Solo cuenta fechas en `[hoy−42d, hoy−1d]`. `suficiente` = `dias_con_dato >= 14` y la suma del perfil > 0.
  - `simularAutonomia(float $util, array $perfil, string $hoy): array` — devuelve `['dias'=>?float, 'tope'=>bool, 'agota'=>?string]`.
  - `autonomiaProducto(array $producto, array $ventas, string $hoy): array` — devuelve `['estado'=>'ok'|'sin_dato', 'dias'=>?float (1 decimal), 'tope'=>bool, 'agota'=>?string, 'nivel'=>string, 'datos_al'=>?string, 'estimado'=>bool, 'dias_con_dato'=>int, 'perfil'=>[1..7=>?float], 'ultimos'=>[['fecha','litros'],...] (hasta 14, asc), 'hoy'=>string, 'motivo'=>?string]`.

- [ ] **Step 1: Escribir las pruebas que fallan** en `tests/MonitorCalculoTest.php`. Usar `hoy = '2026-11-27'` (viernes, ISO 5). Helper de prueba `ventasFixture(string $hoy, array $perfilDow, int $dias = 42, int $terminaHaceDias = 1): array` que genera un día por fecha desde `hoy − ($dias + $terminaHaceDias − 1)` hasta `hoy − $terminaHaceDias` con `litros = $perfilDow[ISO dow]`. Perfil base `P = [1=>8000.0,2=>8000.0,3=>8000.0,4=>8000.0,5=>16000.0,6=>16000.0,7=>4000.0]`. Casos:
  - `ventasPorFamilia`: tres filas del 2026-11-26 (`'   T-Maxima Regular'` 1000, `' Gasolina Regular Menor a 91 Octanos'` 500, `'Diesel Automotriz'` 300) → Regular = `[['fecha'=>'2026-11-26','litros'=>1500.0]]`, Diesel = 300.0; nombre `'MAXIMA'` cuenta como Regular.
  - `perfilSemanal` con fixture P a 42 días: `perfil[5] === 16000.0`, `perfil[7] === 4000.0`, `dias_con_dato === 42`, `ultimo_dia === '2026-11-26'`, `suficiente`, ningún `estimado`. Con un viernes atípico (90000 en el viernes más reciente): `perfil[5]` sigue en `16000.0` (mediana).
  - `perfilSemanal` con solo 14 días (2 obs por día de la semana): `estimado[d]` verdadero en los 7, `suficiente` verdadero, `perfil[d]` igual a la mediana global. Con 10 días: `suficiente` falso. Sin ventas: `ultimo_dia === null`, `suficiente` falso. Fechas fuera de la ventana (hoy, anteriores a hoy−42) no cuentan.
  - `simularAutonomia($util, P, '2026-11-27')`: util 20000 → `dias 1.25`, `agota '2026-11-28'`; util 40000 → `dias 3.5`, `agota '2026-11-30'`; util 16000 → `dias 1.0`, `agota '2026-11-27'`; util 0 → `dias 0.0`, `agota '2026-11-27'`; util 1e9 → `dias 14.0`, `tope` verdadero, `agota null`; perfil con todo 0 y util 5000 → `dias null`, `tope` falso, `agota null`.
  - `autonomiaProducto` con producto `['volumen'=>43000.0,'fondeo'=>3000.0,'util'=>40000.0]` y fixture P: `estado 'ok'`, `dias 3.5`, `nivel 'ATENDER'`, `agota '2026-11-30'`, `datos_al null`, `hoy '2026-11-27'`, `count(ultimos) === 14`. Mismo producto con ventas que terminan 2026-11-23 (`terminaHaceDias = 4`): `datos_al === '2026-11-23'`. Con `volumen 3000 / fondeo 3000 / util 0` y ventas vacías: `estado 'ok'`, `dias 0.0`, `nivel 'CRITICO'`. Con util 40000 y ventas vacías: `estado 'sin_dato'`, `nivel 'SIN_DATO'`, `dias null`, `motivo` no nulo. Con util 1e9 (volumen 1e9+3000): `tope` verdadero y `nivel 'OPTIMO'`.

- [ ] **Step 2: Correr y ver que falla.** `php tests/MonitorCalculoTest.php` → FALLA/error "Call to undefined method" en las pruebas nuevas.

- [ ] **Step 3: Implementar** las cuatro funciones y las constantes en `MonitorCalculo` con las firmas de arriba. Notas que el builder no puede deducir: fechas con `DateTimeImmutable` (`'Y-m-d'`), día ISO con `format('N')`; mediana = promedio de los dos centrales si es par; `simularAutonomia` recorre 14 días desde hoy restando el perfil del día de la semana (nulo cuenta 0); si `util <= 0` → `dias 0.0`; si la suma del perfil ≤ 0 → `dias null`; al agotarse el día `i`, `dias = i + restante / consumoDelDia`; `agota = hoy + max(ceil(dias) − 1, 0)` días; sin agotarse en 14 días → `dias 14.0`, `tope true`, `agota null`. `autonomiaProducto`: si `util <= 0` → ok, 0.0 y `nivel(volumen, fondeo, 0.0)`; si el perfil no es `suficiente` → `sin_dato` con `nivel(volumen, fondeo, null)` y `motivo` ("Menos de 14 días de venta registrada"); `nivel` se calcula con los días SIN redondear, `dias` se devuelve redondeado a 1 decimal; `datos_al` solo si `ultimo_dia < hoy − 1`; `estimado` = algún día de la semana estimado; `ultimos` = los últimos 14 registros de la ventana (con fecha y litros).

- [ ] **Step 4: Correr y ver que pasa.** `php tests/MonitorCalculoTest.php` → "Todo bien" (todas las pruebas previas siguen en verde). `php -l _assets/classes/MonitorCalculo.class.php`.

- [ ] **Step 5: Commit** en la rama `matriz-autonomia` (solo los archivos de esta tarea): `git add _assets/classes/MonitorCalculo.class.php tests/MonitorCalculoTest.php` y mensaje `Matriz de autonomia: calculo de perfil semanal y simulacion en MonitorCalculo`.

---

### Task 2: Consulta de ventas y `autonomia` en `inventario()`

**Files:**
- Modify: `_assets/models/MonitorModel.php`
- Modify: `_assets/controllers/monitor.php`

**Interfaces:**
- Consumes: Task 1 (`ventasPorFamilia`, `autonomiaProducto`, `AUT_DIAS_VENTANA`).
- Produces: `MonitorModel::get_ventas_diarias(int $codgas, string $desde, string $hasta): array` → `[['fecha'=>'Y-m-d','producto'=>string,'litros'=>float], ...]`. Y en la respuesta de `/monitor/inventario/<codgas>/`, cada `productos[<familia>]` gana la clave `autonomia` (salida de `autonomiaProducto`, o `null` si falló la consulta de ventas). Los demás campos no cambian.

- [ ] **Step 1: Implementar `get_ventas_diarias`** en `MonitorModel`: un solo SELECT parametrizado sobre `[TG].[dbo].[merma_diaria]` con `WHERE codgas = ? AND fecha >= ? AND fecha <= ?`, `GROUP BY fecha, producto`, `SUM(ventas_reales) AS litros`, fecha entregada como `CONVERT(varchar(10), fecha, 23)`; castear `litros` a float y `fecha` a string.

- [ ] **Step 2: Integrar en `Monitor::inventario()`** después de `agruparProductos`: `hoy = date('Y-m-d')`, `desde = hoy − MonitorCalculo::AUT_DIAS_VENTANA días`, `hasta = hoy − 1 día`. Una sola llamada a `get_ventas_diarias` dentro de su propio `try/catch (Throwable)` (loguear con `error_log('monitor autonomia ' . $codgas . ': ' ...)`); si falla o devuelve error, `autonomia = null` para todos los productos y `inventario()` responde igual que antes. Por producto: `autonomiaProducto($p, ventasPorFamilia($filas, $familia), $hoy)`. Actualizar el docblock de la clase.

- [ ] **Step 3: Verificar con datos reales (solo lectura).** Script en el scratchpad (`recon5.php`, patrón de arranque de las restricciones) que, para las estaciones 2, 6 y 40, llame `get_ventas_diarias`, arme `ventasPorFamilia` por familia y muestre `perfil`, `dias`, `agota`, `datos_al`, `estado` de cada producto con un `util` de ejemplo (p. ej. 30000). Esperado: perfiles distintos por día de la semana en la estación 2; estación 40 con `datos_al` `2026-11-23`; ningún Warning. Reportar la salida resumida. Además `php -l` de ambos archivos y `php tests/MonitorCalculoTest.php`.

- [ ] **Step 4: Commit** en la rama `matriz-autonomia` (`MonitorModel.php` y `monitor.php`): `Matriz de autonomia: consulta de ventas y clave autonomia en inventario()`.

---

### Task 3: Lógica pura de la matriz (JS, sin DOM) y sus pruebas

**Files:**
- Create: `_assets/js/monitor_autonomia.js`
- Create: `tests/monitor_autonomia_test.js`

**Interfaces:**
- Consumes: `Monitor.state.inv[codigo]` = `{estado:'ok', data:{productos:{Regular:{nivel, dte, autonomia, ...}}}}`, o `{estado:'error'|'cargando'|'sin_telemetria', message}`; `MonitorUtil.NIVELES` (`orden` de cada nivel).
- Produces: el archivo es un IIFE que expone las funciones puras en `module.exports` (node) o en `window.MonitorAutonomia` (navegador) ANTES de tocar jQuery/DOM; en node (`typeof window === 'undefined'`) termina ahí. Funciones:
  - `construirFilas(estaciones, inv, producto)` → una fila por estación: `{codigo:String, nombre, tag, estado:'ok'|'cargando'|'error'|'sin_telemetria', message, celdas:{Regular, Premium, Diesel}, peor:string|null, minDias:number|null}`. `celda` = `{producto, estado:'ok'|'sin_dato'|'sin_calculo', nivel, nivelActual, dteActual, dias, tope, agota, datosAl, estimado, hoy, cambio:'mejora'|'empeora'|'igual'|null, aut}` o `null` si la estación no tiene ese producto. `sin_calculo` = `autonomia === null` (falló la consulta de ventas); su `nivel` es `nivelActual`. `producto` ('' = todos) deja solo esa columna. `cambio` compara el orden del nivel de autonomía contra `nivelActual` (más lejos de CRITICO = `mejora`) y es `null` si alguno es `SIN_DATO`. `peor` = peor nivel entre las celdas (ignora SIN_DATO), `minDias` = menor `dias` entre celdas ok.
  - `ordenar(filas, criterio)` — `'criticidad'`: por `peor` (orden de `NIVELES`, filas sin `peor` al final), luego `minDias` asc, luego código; `'estacion'`: por código numérico.
  - `resumenCambios(filas)` → `{mejora:n, empeora:n, igual:n, sinDato:n}` contando celdas.
  - `textoDias(celda)` → `'Fondeo'` si nivel CRITICO; `'>14 d'` si `tope`; `'3.5 d'`; `'—'` si `estado === 'sin_dato'`.
  - `textoAgota(agota, hoy)` → `'hoy'`, `'mañana'`, `'lun 30/11'` (día abreviado en español con fecha `dd/mm`, calculado con `Date.UTC` para no depender de la zona horaria), `''` si `agota` es null.
  - `filasCsv(filas)` y `csvHeaders`: una fila por estación + producto con columnas `Estación, Producto, Días (autonomía), Se agota, Nivel autonomía, Días (monitor), Nivel monitor, Cambio, Datos al`.

- [ ] **Step 1: Escribir `tests/monitor_autonomia_test.js`** (mismo estilo que `tests/monitor_util_test.js`: `node:assert/strict`, `test(nombre, fn)`, corrida final con resumen y `process.exit(1)` si falla). Estaciones de ejemplo: 2 (`Gemela Grande`, ok: Regular `nivel 'REVISAR'`, `dte 4.1`, autonomía `{estado:'ok', dias:3.5, tope:false, agota:'2026-11-30', nivel:'ATENDER', datos_al:null, estimado:false, hoy:'2026-11-27'}`; Diesel con `autonomia:null`), 3 (`estado:'error'`), 199 (`estado:'sin_telemetria'`), 6 (ok, Premium con autonomía `{estado:'sin_dato', nivel:'SIN_DATO', dias:null}` y nivel actual `OPTIMO`). Casos:
  - celda Regular de la 2: `cambio === 'empeora'`, `nivel === 'ATENDER'`, `nivelActual === 'REVISAR'`; celda Diesel: `estado === 'sin_calculo'` y `nivel` igual al actual; Premium de la 6: `cambio === null`.
  - estaciones en error / sin telemetría: fila con ese `estado`, `celdas` vacías de datos (todas `null`), `peor === null`, nunca días.
  - filtro `producto = 'Regular'` deja solo esa celda.
  - `ordenar('criticidad')` pone la estación con peor nivel primero y las filas sin `peor` al final; `ordenar('estacion')` ordena por código numérico (2 antes de 10).
  - `resumenCambios` cuenta bien; `textoDias`: ok 3.5 → `'3.5 d'`, tope → `'>14 d'`, CRITICO → `'Fondeo'`, sin_dato → `'—'`; `textoAgota('2026-11-30','2026-11-27') === 'lun 30/11'`, `('2026-11-27','2026-11-27') === 'hoy'`, `('2026-11-28','2026-11-27') === 'mañana'`, `(null, ...) === ''`.
  - `filasCsv` no emite filas de estaciones sin datos y respeta `csvHeaders.length`.

- [ ] **Step 2: Correr y ver que falla.** `node tests/monitor_autonomia_test.js` → error (módulo no existe).

- [ ] **Step 3: Implementar las funciones puras** en `_assets/js/monitor_autonomia.js` con las firmas de arriba, usando `MonitorUtil.NIVELES` (en node: `require('./monitor_util.js')`; en navegador: `window.MonitorUtil`). Sin jQuery ni DOM en este task.

- [ ] **Step 4: Correr y ver que pasa.** `node tests/monitor_autonomia_test.js` y `node tests/monitor_util_test.js` → todo en verde.

- [ ] **Step 5: Commit** en la rama `matriz-autonomia` (`monitor_autonomia.js` y su prueba): `Matriz de autonomia: logica pura de la matriz y pruebas`.

---

### Task 4: Pestaña "Matriz de autonomía" (HTML, JS de render, CSS, wiring)

**Files:**
- Modify: `_assets/js/monitor_autonomia.js` (parte del navegador, a continuación de la lógica pura)
- Modify: `_assets/js/monitor.js`
- Modify: `views/monitor/index.html`
- Modify: `_assets/css/monitor.css`

**Interfaces:**
- Consumes: Task 3 (todas las funciones puras); `window.Monitor` (`state`, `estacionesFiltradas`, `registrarTab`, `cargarTodo`, `reintentar`, `seleccionarEstacion` si existe); `MonitorUtil` (`fmtL`, `toCsv`, `NIVELES`).
- Produces: pestaña `#autonomia` registrada con `Monitor.registrarTab('autonomia', {render})`.

- [ ] **Step 1: `monitor.js`.** Agregar `'autonomia'` a `TABS` (después de `'detalle'`, antes de `'eds'`). Cambiar `Monitor.estacionesFiltradas` para aceptar `opts` opcional: con `opts.ignorarNivel === true` NO aplica el filtro de estado cuando el valor es un nivel (`U.NIVELES[f.estado]`); los estados de carga (`ok`, `error`, `sin_telemetria`, `cargando`) se siguen aplicando. Las otras pestañas no cambian.

- [ ] **Step 2: `index.html`.** Enlace de pestaña `<li><a href="#autonomia" data-tab="autonomia" role="tab"><i class="fas fa-calendar-day"></i> Matriz de autonomía</a></li>` entre "Vista detallada" y "Datos por EDS"; `<section id="tab-autonomia" class="mon-pane" data-tab="autonomia">` con: encabezado (título, fórmula en una línea: "Simulación día por día con la venta mediana de cada día de la semana (últimas 6 semanas). El día de hoy se descuenta completo."), botones Exportar CSV y Actualizar, tarjetas de resumen (`#monAutResumen`: mejoran / empeoran / igual respecto al monitor), selector de orden (`criticidad` | `estacion`), tabla `#monAutBody` (columnas: Estación, Regular, Premium, Diesel), nota `#monAutNota` y panel de detalle `#monAutDetalle`. Agregar `<script src="{{ js_v('monitor_autonomia.js') }}"></script>` después de `monitor_detalle.js`.

- [ ] **Step 3: Render** en `monitor_autonomia.js` (bloque del navegador): `calcular()` usa `M.estacionesFiltradas({ignorarNivel:true})`, filtra por el valor de Estado cuando es un nivel contra `fila.peor`, construye filas con `M.state.filtros.producto`, ordena y devuelve también el número de estaciones sin datos. Cada celda muestra: chip de color (`mon-chip mon-chip-<nivel>`) con `textoDias`, debajo `textoAgota` ("se agota mié 02/12"), "datos al DD/MM" si `datosAl`, "estimado" si `estimado`, y si `cambio` es `mejora`/`empeora` una línea pequeña "▲ monitor: Atender 3.3 d" / "▼ monitor: …" con el nivel y DTE actuales. Estaciones `cargando` → "Cargando…", `error` → mensaje + botón "Reintentar" (`M.reintentar`), `sin_telemetria` → "Sin telemetría". Celda `null` → "—". Clic en una celda (`data-codigo`, `data-producto`) abre el panel `#monAutDetalle` con: perfil por día de la semana (7 barras en L/día, marcando los `estimado`), los últimos 14 días (barras), `util` usado y el número de días con dato; botón para cerrar y botón "Ver tanques" que va a `#eds` como en Surtido. Todo texto de BD pasa por `esc`. Eventos delegados acotados a `#tab-autonomia`. Exportar CSV con `U.toCsv(filasCsv(...), csvHeaders)` y nombre `matriz_autonomia_<YYYY-MM-DD>.csv`. Registrar con `M.registrarTab('autonomia', {render: render})`; `render` termina sin error si falta `#monAutBody`.

- [ ] **Step 4: CSS** en `monitor.css` con prefijo `mon-aut-` (tabla como `mon-sur-tabla`, celda compacta, barras del detalle con ancho proporcional y la clase de color del nivel, panel de detalle, tarjetas de resumen); reutilizar `mon-chip-*`, `mon-btn`, `mon-card`. Responsivo: tabla con scroll horizontal en pantallas angostas.

- [ ] **Step 5: Verificar.** `node tests/monitor_autonomia_test.js`, `node tests/monitor_util_test.js`, `php tests/MonitorCalculoTest.php`, `php -l _assets/controllers/monitor.php`; `node --check` de los tres JS tocados. Comprobar con Grep que `monitor.js` TABS incluye `'autonomia'` y que el id de cada sección/elemento usado en el JS existe en `index.html`. NO levantar el servidor: la prueba en navegador la hace el usuario en `http://localhost:8001/monitor/#autonomia`.

- [ ] **Step 6: Commit** en la rama `matriz-autonomia` (los 4 archivos de esta tarea): `Matriz de autonomia: pestana en /monitor/`. Al terminar, listar los archivos tocados (regla de deploy manual).

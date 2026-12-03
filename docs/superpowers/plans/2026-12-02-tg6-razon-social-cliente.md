# TG6 razón social por cliente — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Guardar en `ClientesTG6` la razón social de cada cliente que consume en una sola razón social, mostrarla como columna en las 3 tablas de consumo de TG6 y filtrarlas con un select.

**Architecture:** Una columna nueva `razon_social_cod` en `TGV2.dbo.ClientesTG6`. Una clase pura (`Tg6RazonSocial`) genera el SQL de la regla; el modelo la usa en `sync_month` y en un CLI de carga inicial. Las consultas de las tablas devuelven código y nombre. El filtro es del lado del navegador (DataTables `ext.search`), igual que el de estatus.

**Tech Stack:** PHP 8 sin framework (pruebas = scripts `php tests/X.php`), SQL Server vía PDO `sqlsrv`, Twig, DataTables, JS plano (pruebas con `node tests/x_test.js`).

**Spec:** `docs/superpowers/specs/2026-12-02-tg6-razon-social-cliente-design.md`

## Global Constraints

- Estación → razón social: `SG12.dbo.Despachos.codgas` = `TG.dbo.Estaciones.Codigo`, y `TG.dbo.Estaciones.codemp` es la razón (igual que `SG12.dbo.Gasolineras.codemp`; ya se verificó que coinciden en las 41 filas). Nombre: `SG12.dbo.Empresas.den`.
- Ventana de la regla: despachos desde `2024-01-01` (`dateToInt('2024-01-01')` = 45291).
- Regla: razón = la única `codemp` en todos los despachos del cliente en la ventana; 2 o más, sin despachos, o alguna estación sin empresa → `NULL`.
- Solo se llena donde `razon_social_cod IS NULL`; nunca se sobrescribe un valor.
- Pestaña por RFC: razón del RFC = la de sus cuentas si las no-NULL son todas iguales; si difieren → sin asignar.
- Columna y select solo en las 3 tablas: `#comsumption_credit_count_table`, `#comsumption_credit_client_table`, `#comsumption_debit_table`. Nada en "Vta vs Emp Histórico" ni pestaña nueva.
- Select: "Todas" (valor `''`), cada razón con clientes asignados, "Sin asignar" (valor `'0'`).
- Archivos PHP con BOM+CRLF: conservar el formato de cada archivo existente que se edite (revisar el diff, que sea inserción limpia).
- No levantar el servidor PHP; no escribir en la BD sin autorización explícita del usuario (el DDL y la carga inicial los corre el usuario o con su OK).
- Español en comentarios, mensajes y commits.

## Review Focus

- Cliente con despachos en una estación sin empresa o fuera de `TG.dbo.Estaciones` (ej. 199 COLOSIO, `codemp` NULL) más otra con empresa → debe quedar `NULL`, no asignado a la que sí tiene empresa.
- Cliente ya asignado que luego consume en otra razón → el valor no cambia al volver a correr el llenado.
- RFC con una cuenta asignada y otra `NULL` → toma la asignada; RFC con dos cuentas de razones distintas → "Sin asignar".
- Filtro activo + resumen de arriba (Verde/Naranja/Rojo, "N clientes", meta del mes): deben reflejar solo las filas filtradas; la meta del mes es de toda la empresa, así que con filtro activo no se muestra.
- Cliente sin razón (`null`, `undefined`, `0`, `''`) → cae en "Sin asignar", no en "Todas" ni en una razón.

---

### Task 1: Regla SQL (`Tg6RazonSocial`), DDL y prueba

**Files:**
- Create: `_assets/classes/Tg6RazonSocial.class.php`
- Create: `docs/sql/clientes_tg6_razon_social.sql`
- Test: `tests/Tg6RazonSocialTest.php`

**Interfaces:**
- Produces: `Tg6RazonSocial::DESDE = '2024-01-01'` y `Tg6RazonSocial::updateSql(int $desdeInt, string $clientesSql = ''): string` (UPDATE listo para ejecutar; `$clientesSql` es un SELECT de una columna con los `cod` a considerar, vacío = todos los de `ClientesTG6`) y `Tg6RazonSocial::previewSql(int $desdeInt, string $clientesSql = ''): string` (SELECT con `COUNT(*) AS por_llenar`, mismas condiciones, sin escribir).

- [ ] **Step 1: Escribir la prueba** `tests/Tg6RazonSocialTest.php` (`require __DIR__ . '/support.php'` y la clase; termina con `exit($GLOBALS['failures'] ? 1 : 0)`). Con `$sql = preg_replace('/\s+/', ' ', Tg6RazonSocial::updateSql(45291))` verifica:
  - contiene `UPDATE t SET t.razon_social_cod`, `FROM [TGV2].[dbo].[ClientesTG6] t` y `WHERE t.razon_social_cod IS NULL` (nunca sobrescribe);
  - contiene `d.fchtrn >= 45291`;
  - usa `LEFT JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = d.codgas` y `ISNULL(e.codemp, -1)` con `HAVING COUNT(DISTINCT ISNULL(e.codemp, -1)) = 1 AND MIN(ISNULL(e.codemp, -1)) <> -1` (estación sin empresa invalida al cliente);
  - sin `$clientesSql` no hay `d.codcli IN`; con `updateSql(45291, 'SELECT 7 AS cod')` sí contiene `d.codcli IN (SELECT 7 AS cod)`;
  - `previewSql(45291)` contiene `COUNT(*) AS por_llenar` y no contiene `UPDATE`.

- [ ] **Step 2: Correr** `php tests/Tg6RazonSocialTest.php` → falla (clase inexistente).

- [ ] **Step 3: Implementar** `Tg6RazonSocial` en `_assets/classes/Tg6RazonSocial.class.php` (clase `final`, métodos estáticos). El subselect `x` agrupa por `d.codcli` sobre `[SG12].[dbo].[Despachos] d (NOLOCK)`; `updateSql` une `x.codcli = t.cod` y asigna `x.emp`; `previewSql` cuenta las mismas filas con `t.razon_social_cod IS NULL`.

- [ ] **Step 4: Correr** la prueba → todas `ok`.

- [ ] **Step 5: DDL.** `docs/sql/clientes_tg6_razon_social.sql`: `IF COL_LENGTH('TGV2.dbo.ClientesTG6','razon_social_cod') IS NULL ALTER TABLE [TGV2].[dbo].[ClientesTG6] ADD razon_social_cod INT NULL;`, con comentario de que la carga inicial es el CLI de la Task 2. NO se ejecuta aquí.

- [ ] **Step 6: Commit** (`Tg6RazonSocial.class.php`, prueba y SQL): `feat(tg6): regla SQL de razón social por cliente`.

---

### Task 2: Modelo (sync_month, carga inicial, consultas) y CLI

**Files:**
- Modify: `_assets/models/CreDebMensualModel.php` (`sync_month` ~l.219-243; `comsumption_credit_count_table` ~l.290-404; `comsumption_credit_client_table` ~l.406-500; métodos nuevos)
- Create: `tools/tg6_razon_social.php`

**Interfaces:**
- Consumes: `Tg6RazonSocial::updateSql/previewSql`.
- Produces en `CreDebMensualModel`: `fill_razon_social(?string $clientesSql = null): int` (ejecuta `updateSql`, devuelve filas afectadas), `preview_razon_social(): int`, `razones_sociales(): array` (`[['cod'=>int,'den'=>string], …]` de las razones con al menos un cliente en `ClientesTG6`, ordenadas por `den`). Las filas de `comsumption_credit_count_table($columnData,$type)` y `comsumption_credit_client_table(...)` traen además `razon_social_cod` (int|null) y `razon_social` (string|null).

- [ ] **Step 1: `sync_month`.** Dentro de la transacción, después del `UPDATE fecha_ingreso`, llamar `fill_razon_social($monthClients)` (reutiliza el SELECT `$monthClients` ya armado).

- [ ] **Step 2: Implementar** `fill_razon_social`, `preview_razon_social` (usa `previewSql`, lee `por_llenar`) y `razones_sociales` (`ClientesTG6 t JOIN [SG12].[dbo].[Empresas] e ON e.cod = t.razon_social_cod`, `DISTINCT`). `desdeInt` = `dateToInt(Tg6RazonSocial::DESDE)`.

- [ ] **Step 3: Consulta por cuenta** (`comsumption_credit_count_table`): agregar `razon_social_cod` y `razon_social` a la lista de columnas de `$selectColumns` (después de `nombre_asesor`), al CTE `PivotedData`, y al subselect `SourceTable` como `t2.razon_social_cod` y `emp.den AS razon_social` con `LEFT JOIN [SG12].[dbo].[Empresas] emp ON emp.cod = t2.razon_social_cod`. Crédito y débito comparten este método.

- [ ] **Step 4: Consulta por RFC** (`comsumption_credit_client_table`): en el subselect `tc` (agrupado por `s.rfc`) agregar `CASE WHEN COUNT(DISTINCT t.razon_social_cod) = 1 THEN MIN(t.razon_social_cod) END AS razon_social_cod`; unir `Empresas` por ese código para el nombre; agregar ambas columnas a `$selectColumns` (`tc.razon_social_cod`, `emp.den AS razon_social`). `COUNT(DISTINCT)` ignora NULL, que es la regla (cuentas NULL no cuentan).

- [ ] **Step 5: CLI** `tools/tg6_razon_social.php`, mismo arranque que `cron/debit_snapshot_diario.php` (header, php_functions, autoload). Sin argumentos: imprime `preview_razon_social()` y las razones actuales, sin escribir. Con `--aplicar`: llama `fill_razon_social()` e imprime filas afectadas y el reparto por razón.

- [ ] **Step 6: Verificar sin escribir.** `php -l` de ambos archivos. Con sqlcmd de solo lectura, correr `Tg6RazonSocial::previewSql()` contra la BD **sin la columna aún** no sirve: validar en su lugar el SELECT interno `x` (el `GROUP BY/HAVING`) y confirmar ≈1,878 clientes de `ConsumoCreditoDebitoMensual` en una sola razón (cifra del análisis; tolerancia por clientes nuevos).

- [ ] **Step 7: Commit:** `feat(tg6): modelo y CLI de razón social por cliente`.

---

### Task 3: Controlador y Excel

**Files:**
- Modify: `_assets/controllers/direction.php` (`tg6()` l.84-127; `consumption_rows` l.510-523; `client_rows` l.581-594; `excel_consumption_sheet` l.1417-1419)

**Interfaces:**
- Consumes: filas del modelo con `razon_social_cod`, `razon_social`; `razones_sociales()`.
- Produces: cada fila JSON de las 3 tablas con `razon_social_cod` (int|null) y `razon_social` (string, `''` si no hay); variable Twig `razones` (lo que devuelve `razones_sociales()`).

- [ ] **Step 1:** En `consumption_rows` y `client_rows`, agregar al `$entry`: `'razon_social_cod' => isset($row['razon_social_cod']) ? (int)$row['razon_social_cod'] : null` y `'razon_social' => trim((string)($row['razon_social'] ?? ''))`.
- [ ] **Step 2:** En `tg6()`, calcular `$razones = $this->CreDebMensualModel->razones_sociales();` y pasarlo en el `compact` del `render`.
- [ ] **Step 3: Excel.** En `excel_consumption_sheet`, agregar `['Razón social', 'razon_social']` a `$lead`: después de `Asesor` en las hojas por cuenta y después de `Nombre` en la de RFC. El resto de columnas se calcula con `count($lead)`, no requiere más cambios; revisar que el ancho de columna (`getColumnDimension`) siga cayendo en "Nombre".
- [ ] **Step 4: Verificar:** `php -l _assets/controllers/direction.php`; revisar que el diff sea inserción limpia (BOM/CRLF).
- [ ] **Step 5: Commit:** `feat(tg6): razón social en filas JSON y Excel`.

---

### Task 4: Filtro y columna en pantalla

**Files:**
- Create: `_assets/js/direction/tg6_razon.js`
- Test: `tests/tg6_razon_test.js`
- Modify: `views/direction/tg6/tg6.html` (macro `month_range` l.64-91; los 3 `{{ ui.month_range(months) }}`; los 3 `<thead>`; carga de scripts l.587)
- Modify: `_assets/js/direction/tg6.js` (`dynamicColumns` l.305-376; `tg6RenderStatus` l.239; handlers `xhr.dt`/status/risk l.272-293)

**Interfaces:**
- Produces (`tg6_razon.js`, mismo patrón UMD que `_assets/js/monitor_util.js`, global `Tg6Razon`): `Tg6Razon.match(selected: string, cod: number|null|undefined): boolean` (`''` → todos; `'0'` → solo sin razón: `null`, `undefined`, `0`, `''`; otro valor → coincide si `String(cod) === selected`) y `Tg6Razon.filterRows(rows: object[], selected: string): object[]` (filtra por `row.razon_social_cod`).

- [ ] **Step 1: Prueba** `tests/tg6_razon_test.js` (patrón de `tests/monitor_util_test.js`, `node:assert/strict`), con estas aserciones:
  - `match('', 5) === true` y `match('', null) === true`;
  - `match('5', 5) === true`, `match('5', 6) === false`, `match('5', null) === false`;
  - `match('0', null) === true`, `match('0', undefined) === true`, `match('0', 0) === true`, `match('0', '') === true`, `match('0', 5) === false`;
  - `filterRows([{razon_social_cod:1},{razon_social_cod:null},{razon_social_cod:2}], '0').length === 1` y `filterRows(rows, '').length === 3`.
- [ ] **Step 2:** `node tests/tg6_razon_test.js` → falla. **Step 3:** implementar `_assets/js/direction/tg6_razon.js`. **Step 4:** pasa.
- [ ] **Step 5: Vista.** Cargar `tg6_razon.js` antes de `tg6.js` (con `js_v(...)`, como `tg6.js`). Cambiar el macro a `month_range(months, razones)`: agregar un `<select class="form-select form-select-sm tg6-razon">` con la etiqueta "Razón social" y opciones Todas (`''`), cada `razon.cod`/`razon.den` y "Sin asignar" (`0`); actualizar los 3 llamados a `ui.month_range(months, razones)`; el texto "Aplica a las 3 tablas" sigue valiendo. En los 3 `<thead>` agregar `<th>Razón social</th>` justo después de `<th>Asesor</th>`. No tocar la pestaña `VtaVsVenHistoric`.
- [ ] **Step 6: JS.** En `dynamicColumns`, después de la columna `nombre_asesor`, agregar `{ 'data': 'razon_social', 'className': 'text-start text-nowrap', 'render': v => v || '<span class="tg6-muted">Sin asignar</span>' }` (visible también en `#CreditClient`; el orden por `totalCols - 5` y `fixedColumns` no cambian porque cuentan desde el final y desde la izquierda). Variable `let tg6RazonSel = ''`. Registrar un `$.fn.dataTable.ext.search.push` que, para las `TG6_TABLES`, devuelva `Tg6Razon.match(tg6RazonSel, rowData.razon_social_cod)`. Handler `change` de `.tg6-razon`: sincronizar el valor en los 3 selects, actualizar `tg6RazonSel`, y para cada tabla ya creada: `tg6RenderStatus(sel, ...)` y `table.draw()`.
- [ ] **Step 7: Resumen respeta el filtro.** `tg6RenderStatus` debe recibir las filas ya filtradas con `Tg6Razon.filterRows(rows, tg6RazonSel)` en sus 4 llamadores (`xhr.dt`, click de estatus, click de riesgo, cambio de razón). Cuando `tg6RazonSel !== ''` no mostrar la meta del mes: poner `<span class="tg6-muted">Meta del mes: solo sin filtro de razón social</span>`.
- [ ] **Step 8: Verificar:** `node tests/tg6_razon_test.js` pasa; `node --check _assets/js/direction/tg6.js`; `php tests/RouteUsageTest.php` y `php tools/routes.php lint` siguen igual (no cambian rutas). **La verificación en navegador la hace el usuario** (no se levanta el servidor): lista de qué mirar abajo.
- [ ] **Step 9: Commit:** `feat(tg6): columna y filtro de razón social en las 3 tablas`.

---

### Task 5: Entrega y puesta en marcha (con el usuario)

- [ ] **Step 1:** Listar al usuario los archivos tocados (regla de deploy manual) y pedirle OK para correr el DDL (`docs/sql/clientes_tg6_razon_social.sql`).
- [ ] **Step 2:** Con su OK, correr el DDL y luego `php tools/tg6_razon_social.php` (vista previa) y, si cuadra con ≈1,878, `php tools/tg6_razon_social.php --aplicar`.
- [ ] **Step 3:** Pedirle revisar en `/direction/tg6`: columna en las 3 tablas, select sincronizado entre pestañas, totales de meses recalculados al filtrar, "Sin asignar" (~590 con consumo reciente + mixtos), resumen sin la meta con filtro activo, y el Excel con la columna.
- [ ] **Step 4:** Actualizar la memoria del proyecto (módulo TG6 razón social: estado y pendiente de los mixtos/sin despachos).

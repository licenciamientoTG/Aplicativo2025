# Ligue guardado remisión ↔ factura — Plan de implementación

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

> **Nota de ejecución (2026-12-04):** al correr el proceso en seco con datos reales se vio que una pipa se factura en dos facturas con el mismo BOL, así que el ligue se guardó en una tabla de enlaces muchos a muchos (`compras_remision_factura`) y `LigaMarca`, no en `UuidFactura`/`LigaOrigen`. Las tareas 1–6 se construyeron así; ver el diseño actualizado (spec) para el modelo vigente. Nombres vigentes del modelo: `liguesParaLigue`, `aplicarLigues`, `marcar`, `soltarMarcas`, `ligarManual`, `quitarEnlace`, `soltarEnlace`, `soltarFactura`, `descartar`, `quitarDescarte`, `remisionesDeFactura`, `candidatasParaFactura`; endpoints `ligue_candidatas/guardar/automatico/descartar`.

**Goal:** Guardar el ligue remisión↔factura en `compras_remisiones.UuidFactura` con un proceso programado, ligue manual desde la pantalla y un panel de remisiones por ligar.

**Architecture:** Una clase pura `ComprasLigue::planear()` decide qué remisión va a qué factura reutilizando `ComprasRemisionCruce::cruzar()`. `ComprasLigueModel` lee/escribe en BD. `cron/ligar_remisiones.php` orquesta (seco por default, `--aplicar` escribe). La pantalla (`conRemisiones`) pasa a leer lo guardado, con respaldo al cálculo actual mientras no exista el SQL.

**Tech Stack:** PHP 8.2 (MVC propio, Twig), SQL Server vía `MySqlPdoHandler` (`selectSafe`/`update`/`insert`), DataTables + jQuery + Bootstrap 5, pruebas sin framework (`tests/support.php`: `check()`, `finish()`).

**Spec:** `docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md`

## Global Constraints

- Los scripts SQL los **corre el usuario** (no ejecutar `ALTER` contra producción desde la sesión). Las lecturas de BD sí se pueden hacer.
- Una sola implementación de las reglas de cruce: `_assets/classes/ComprasRemisionCruce.class.php`. No copiarlas.
- Fecha de corte `ComprasLigueModel::DESDE = '2026-11-21'`; ventana de correo por factura `[fecha − 7 d, fecha + 21 d]`.
- El automático solo toma remisiones con `UuidFactura IS NULL` y `LigaOrigen` en `NULL`, `'varias'` o `'disputada'`. Nunca toca `manual`, `manual_sin` ni lo ya ligado.
- Permisos: ver = 112, editar = 113 (`Compras::PERM_VER` / `PERM_EDITAR`). Los endpoints de escritura usan `prepararEscritura()`.
- Archivos PHP/JS/HTML con BOM+CRLF existentes: editar con la herramienta Edit, **nunca** con `Set-Content` de PowerShell (mojibake). Escapar todo dato en JS con `escHtml`.
- Rutas nuevas en `routes/compras.php` con `name:` y `methods:`; en JS usar `routeUrl('compras.x')`, no URLs a mano.
- Cada tarea termina con commit. Commits a `main` desde un worktree limpio basado en `origin/main` (la copia de trabajo está en otra rama con cambios ajenos).

## Review Focus

- Dos facturas reclaman la misma remisión libre → ninguna se liga, remisión marcada `disputada` (Task 1).
- Factura con ligue **manual** nunca recibe remisiones automáticas, aunque aparezcan nuevas (Task 1).
- Remisión desligada a mano (`manual_sin`) no vuelve a ligarse sola (Task 1 y 3).
- Remisión de otra estación o fuera de la ventana de fechas no se liga (Task 1).
- Corrida sin `--aplicar` no escribe nada, y dos corridas simultáneas no se pisan (Task 4).
- Pantalla con el SQL aún sin correr sigue funcionando con el cálculo actual (Task 5).

---

### Task 1: Planeador puro `ComprasLigue`

**Files:**
- Create: `_assets/classes/ComprasLigue.class.php`
- Create: `tests/ComprasLigueTest.php` (mismo estilo que `tests/ComprasRemisionCruceTest.php`: `require support.php`, helpers `fact()`/`rem()`, termina con `finish()`)

**Interfaces:**
- Consumes: `ComprasRemisionCruce::cruzar(array $factura, array $remisiones): array` (devuelve `estado`, `ids`, `por`), `ComprasRemisionCruce::normalizarRp(?string): ?string`, `ComprasRemisionCruce::RFC_MGC`.
- Produces:
  - `ComprasLigue::VENTANA_ANTES = 7`, `ComprasLigue::VENTANA_DESPUES = 21`.
  - `ComprasLigue::planear(array $facturas, array $remisiones): array`. `$facturas`: filas del registro con `uuid`, `fecha` (Y-m-d), `est_codgas`, `remision`, `no_pedido`, `proveedor_rfc`, `origen = 'factura'`. `$remisiones`: las llaves de `rem()` más `uuid_factura` (?string) y `liga_origen` (?string). Devuelve `['ligar' => [['uuid'=>string,'remision_id'=>int,'origen'=>string], …], 'varias' => int[] (ids de remisión candidatas), 'disputadas' => int[] (ids), 'resumen' => ['facturas_ligadas'=>int,'remisiones_ligadas'=>int,'varias'=>int,'disputadas'=>int]]`.
  - `ComprasLigue::causa(array $remision): string` → `'manual_sin' | 'disputada' | 'varias' | 'sin_leer' | 'por_revisar' | 'otro_documento' | 'sin_factura'` (para el panel).

- [ ] **Step 1: Escribir las pruebas que fallan** en `tests/ComprasLigueTest.php`. Cada una con su nombre y aserción, usando datos tipo `rem(['id'=>1,'codgas'=>7,'bol'=>'1267929','uuid_factura'=>null,'liga_origen'=>null,'correo_fecha'=>'2026-11-30 10:00:00'])` y `fact(['uuid'=>'AAA','fecha'=>'2026-11-28','remision'=>'1267929'])`:
  - `libre liga a la factura por BOL (Tesoro)`: `ligar == [['uuid'=>'AAA','remision_id'=>1,'origen'=>'exacta']]`.
  - `carta porte y remisión con el mismo BOL ligan las dos`: `ligar` tiene los ids 1 y 2.
  - `remisión ya ligada (uuid_factura) no se toca` y `liga_origen manual / manual_sin no se toca`: `ligar == []`.
  - `factura con ligue manual no recibe automáticas`: una remisión con `liga_origen='manual', uuid_factura='AAA'` más otra libre con el mismo BOL → `ligar == []`.
  - `factura con ligue automático previo recibe la libre nueva`: remisión 1 ligada auto a 'AAA' (`liga_origen='exacta'`), remisión 2 libre mismo BOL → `ligar` solo contiene la 2.
  - `otra estación no liga` (`codgas` ≠ `est_codgas`) y `fuera de ventana no liga` (correo 2026-12-30 con factura 2026-11-28; y correo 2026-11-10).
  - `MGC liga por RP aunque la estación difiera`, y `MGC liga por consecutivo del RP = BOL (rp_bol)` (`origen == 'rp_bol'`).
  - `dos facturas reclaman la misma remisión: no se liga y queda disputada`: `ligar == []`, `disputadas == [1]`.
  - `varias candidatas: no liga y las marca`: dos remisiones de BOL distinto que cruzan con la misma factura → `ligar == []`, `varias == [1,2]`.
  - `remisión con liga_origen 'varias' o 'disputada' sigue siendo candidata libre`.
  - `causa()`: un caso por valor devuelto (`estado='sin_leer'` → `sin_leer`; `estado='por_revisar'` → `por_revisar`; `tipo='otro'` → `otro_documento`; `leida` con tipo válido → `sin_factura`; `liga_origen='manual_sin'`/`'disputada'`/`'varias'` ganan sobre las demás).

- [ ] **Step 2: Correr y ver que falla**

Run: `php tests/ComprasLigueTest.php`
Expected: error fatal `Class "ComprasLigue" not found`.

- [ ] **Step 3: Implementar `ComprasLigue`** en `_assets/classes/ComprasLigue.class.php` (`final class`, métodos estáticos). Algoritmo que las firmas no determinan: (a) libres = remisiones con `uuid_factura` vacío y `liga_origen` en null/`varias`/`disputada`; (b) uuids con ligue manual = `uuid_factura` de remisiones con `liga_origen === 'manual'`, esas facturas se saltan; (c) por factura: candidatas = libres de su estación (`codgas == est_codgas`) más, si es MGC y trae RP, libres con el mismo `normalizarRp(remision_rp)` de cualquier estación; filtrar por ventana comparando `substr(correo_fecha,0,10)` contra `fecha ∓ ventana`; llamar `ComprasRemisionCruce::cruzar($factura, $candidatas)`; `ligada` → reclamar `ids` con `origen = por`; `varias` → acumular los ids de candidatas que coinciden (usar `cruzar` ya excluye; para los ids tomar las candidatas con BOL primario normalizado presente — basta cualquier criterio estable, documentarlo); (d) si un `remision_id` es reclamado por ≥2 facturas distintas, sacarlo de `ligar` y ponerlo en `disputadas`; (e) indexar candidatas por estación para no recorrer F×R.

- [ ] **Step 4: Correr y ver que pasa**

Run: `php tests/ComprasLigueTest.php && php tests/ComprasRemisionCruceTest.php`
Expected: todas `ok`, termina con `Todo bien`.

- [ ] **Step 5: Commit**

```bash
git add _assets/classes/ComprasLigue.class.php tests/ComprasLigueTest.php
git commit -m "Ligue remisiones: planeador puro ComprasLigue con pruebas"
```

---

### Task 2: Script SQL y modelo `ComprasLigueModel`

**Files:**
- Create: `docs/sql/compras_ligue_remisiones_2026-12-03.sql` (idempotente, estilo de `docs/sql/remisiones_r3_cruce_2026-12-01.sql`: `IF COL_LENGTH(...) IS NULL ALTER TABLE ... ADD ...`)
- Create: `_assets/models/ComprasLigueModel.php` (`class ComprasLigueModel extends Model`)
- Modify: `_assets/models/ComprasRegistroModel.php` — agregar método público `facturasParaLigar(string $desde, string $hasta)`

**Interfaces:**
- Consumes: `Model::$sql` (`selectSafe`, `update`), `ComprasRegistroModel::listarFacturas()` (privado hoy).
- Produces:
  - SQL: en `TG.dbo.compras_remisiones` agrega `LigaOrigen VARCHAR(20) NULL`, `LigadoPor VARCHAR(100) NULL`, `LigadoEn DATETIME2(0) NULL` y `CREATE INDEX IX_comprem_liga ON dbo.compras_remisiones (LigaOrigen, CorreoFecha)`. No altera `UuidFactura`.
  - `ComprasRegistroModel::facturasParaLigar(string $desde, string $hasta): array|false` → `listarFacturas($desde, $hasta, [])` (solo filas con `origen = 'factura'`).
  - `ComprasLigueModel::DESDE = '2026-11-21'`.
  - `ComprasLigueModel::disponible(): bool` (existen las 3 columnas; cache por instancia).
  - `ComprasLigueModel::remisionesParaLigue(string $desde): array|false` → filas con llaves de `rem()` + `uuid_factura`, `liga_origen`, `ligado_por`, `ligado_en`, `nombre`, `estacion`; tipos `carta_porte_pemex`/`remision_proveedor`, estados `leida`/`por_revisar`, `CorreoFecha >= $desde`.
  - `ComprasLigueModel::aplicarLigues(array $ligar, string $por = 'ligue-auto'): int` → `UPDATE ... SET UuidFactura, LigaOrigen, LigadoPor, LigadoEn=SYSDATETIME() WHERE Id=? AND UuidFactura IS NULL AND (LigaOrigen IS NULL OR LigaOrigen IN ('varias','disputada'))`; devuelve cuántos intentó.
  - `ComprasLigueModel::marcar(array $ids, string $marca): void` (`$marca` = `varias`|`disputada`; mismo guard; no cambia `UuidFactura`).
  - `ComprasLigueModel::ligarManual(string $uuid, array $remisionIds, ?string $usuario): void` (fija `UuidFactura=$uuid, LigaOrigen='manual'`, sin guard: cambia aunque ya estuviera ligada); `desligarManual(int $id, ?string $usuario): void` (`UuidFactura=NULL, LigaOrigen='manual_sin'`); `devolverAlAutomatico(int $id): void` (los tres campos a NULL); `ligueDeRemision(int $id): ?array` (`uuid_factura`, `liga_origen`).
  - `ComprasLigueModel::ligadasPorUuid(string $desde, string $hasta): array|false` → mapa `uuid => [filas de remisión con las llaves de remisionesDelRango + liga_origen, ligado_por]` para facturas con `Fecha` en el rango.

- [ ] **Step 1: Escribir el SQL** con las 3 columnas e índice, comentarios en español y una consulta de verificación al final (`SELECT COUNT(*), COUNT(LigaOrigen) ...`).
- [ ] **Step 2: Implementar `ComprasLigueModel`** con las firmas de arriba. Parámetros siempre enlazados (`?`); ids con `(int)`; `DESDE` y fechas validadas como en `ComprasRegistroModel::fechaSql`. Todas las lecturas con `WITH (NOLOCK)` y `selectSafe` (devuelve `false` si falla).
- [ ] **Step 3: Agregar `facturasParaLigar`** en `ComprasRegistroModel` (una línea que delega a `listarFacturas`).
- [ ] **Step 4: Verificar lectura con la BD real (solo lectura)** con un script en el scratchpad que haga `new ComprasLigueModel()` y llame `disponible()` (esperado `false` antes de que el usuario corra el SQL) y `remisionesParaLigue('2026-11-21')`: debe fallar con gracia (devolver `false`, sin die) si las columnas no existen. Después de que el usuario corra el SQL: `disponible() === true`.

Run: `php <scratchpad>/ligue_modelo.php`
Expected: `disponible=false` y sin error fatal antes del SQL.

- [ ] **Step 5: Commit** (`docs/sql/...`, `ComprasLigueModel.php`, `ComprasRegistroModel.php`).

---

### Task 3: Script programado `cron/ligar_remisiones.php`

**Files:**
- Create: `cron/ligar_remisiones.php` (mismo arranque que `cron/debit_snapshot_diario.php`: `$_SERVER['DOCUMENT_ROOT']`, `chdir`, `header.class.php`, `php_functions.php`, autoload de clases/modelos)

**Interfaces:**
- Consumes: `ComprasLigueModel` (Task 2), `ComprasRegistroModel::facturasParaLigar`, `ComprasLigue::planear` (Task 1).
- Produces: línea de comandos `php cron\ligar_remisiones.php [--aplicar] [--desde=AAAA-MM-DD] [--hasta=AAAA-MM-DD]`; código de salida 0 ok, 1 error, 2 candado ocupado. Bitácora por `echo` con marca de hora (la tarea redirige a `logs\ligar_remisiones.log`).

- [ ] **Step 1: Implementar el script.** Flujo: salir con mensaje si `!ComprasLigueModel::disponible()` (código 1); tomar candado (`flock` sobre `sys_get_temp_dir()/ligar_remisiones.lock`, `LOCK_EX|LOCK_NB`; si está ocupado imprimir y salir 2); `desde` default `ComprasLigueModel::DESDE`, `hasta` default hoy; facturas = `facturasParaLigar(desde − 7 días, hasta)` filtradas a `origen === 'factura'`; remisiones = `remisionesParaLigue(desde)`; `$plan = ComprasLigue::planear(...)`; imprimir `resumen` y las primeras 20 líneas `uuid ← remision_id (origen)`; solo con `--aplicar`: `aplicarLigues($plan['ligar'])`, `marcar($plan['varias'], 'varias')`, `marcar($plan['disputadas'], 'disputada')`.
- [ ] **Step 2: Corrida en seco contra la BD real** (después de que el usuario corra el SQL). Run: `php cron/ligar_remisiones.php --desde=2026-11-21`. Expected: imprime resumen con ~124+ facturas MGC ligadas en 21–30 nov y **0 filas modificadas** (verificar con `SELECT COUNT(UuidFactura) FROM TG.dbo.compras_remisiones` = 0).
- [ ] **Step 3: Probar el candado.** Con una terminal con el script bloqueado (agregar `sleep` temporal por flag oculto `--espera=30` solo para la prueba) lanzar una segunda: debe imprimir que hay otra corrida y salir con 2.
- [ ] **Step 4: Commit** (`cron/ligar_remisiones.php`).

---

### Task 4: La pantalla lee el ligue guardado

**Files:**
- Modify: `_assets/models/ComprasRegistroModel.php` (`conRemisiones`, ~176-225)
- Modify: `_assets/js/compras.js` (`remisionLeida`, ~34-52)
- Test: `tests/ComprasLigueTest.php` (agregar casos de la función pura) y verificación manual con `medir_mgc.php`

**Interfaces:**
- Consumes: `ComprasLigueModel::disponible()`, `::ligadasPorUuid($desde,$hasta)`.
- Produces: cada renglón de factura agrega `remision_origen` (`manual`/regla/null) y `remision_manual` (bool); `remision_estado` ∈ `ligada|ninguna|sin_llave|no_aplica` (ya no `varias` cuando se lee lo guardado). Un método puro `ComprasLigue::estadoSinLigue(array $factura): string` que devuelve `ComprasRemisionCruce::cruzar($factura, [])['estado']` (`sin_llave`/`no_aplica`/`ninguna`).

- [ ] **Step 1: Prueba** en `tests/ComprasLigueTest.php`: `estadoSinLigue` devuelve `no_aplica` para Petrotal, `sin_llave` para factura sin BOL, `ninguna` para factura con BOL.
- [ ] **Step 2: Implementar** `estadoSinLigue` y modificar `conRemisiones`: si `ComprasLigueModel::disponible()` → para cada factura buscar su `uuid` en `ligadasPorUuid`; con ligue: `remision_estado='ligada'`, campos `remision_id/bol/placas/transportista` de la remisión de mayor prioridad (carta porte primero, correo más reciente), más `remision_origen` y `remision_manual`; sin ligue: `remision_estado = estadoSinLigue($r)`; el aviso sigue siendo `ComprasRemisionCruce::avisoSinRemision(...)`. Si no está disponible → comportamiento actual sin cambios.
- [ ] **Step 3: JS** — `remisionLeida`: cuando `r.remision_manual` mostrar un pequeño distintivo «manual» junto al BOL (título «Ligada a mano»); sin romper `t === 'filter'/'sort'`.
- [ ] **Step 4: Verificar.** Con el SQL corrido y el relleno aplicado (Task 7), correr `php <scratchpad>/medir_mgc.php 2026-11-21 2026-11-30`: los conteos de `ligada` por proveedor coinciden con la corrida en seco de Task 3. Antes del SQL: la pantalla y `medir_mgc.php` dan los números de hoy (MGC 124 ligadas).
- [ ] **Step 5: Commit.**

---

### Task 5: Panel «Remisiones por ligar»

**Files:**
- Modify: `_assets/models/ComprasLigueModel.php` — `remisionesPorLigar(string $desde, string $hasta): array|false`
- Modify: `_assets/controllers/compras.php` — reemplazar `remisiones_sin_factura()` por `remisiones_por_ligar()`
- Modify: `routes/compras.php` — ruta `remisiones-por-ligar/` con `name: 'compras.remisiones_por_ligar'`, `methods: ['GET']`; quitar la vieja (y `alias`: ninguno, es ruta nueva)
- Modify: `_assets/models/ComprasRegistroModel.php` — quitar `remisionesSinFactura` (queda sin uso)
- Modify: `views/compras/registro.html` (modal `#mdlSinFactura`, botón `#btnSinFactura`) y `_assets/js/compras.js` (~444-462)

**Interfaces:**
- Consumes: `ComprasLigue::causa()` (Task 1).
- Produces: `ComprasLigueModel::remisionesPorLigar(...)` → filas `id, fecha, estacion, bol, tipo, nombre, estado, causa, liga_origen` de remisiones con `CorreoFecha` en `[desde, hasta]` (y `>= DESDE`), `UuidFactura IS NULL`, **todos** los tipos y estados; ordenadas por causa y fecha. Endpoint JSON `{data: [...], resumen: {causa: n}}`, permiso 112.

- [ ] **Step 1: Implementar** modelo + controlador + ruta (permiso 112, mismo patrón de error 500/403 que el método actual).
- [ ] **Step 2: Vista** — renombrar botón y modal a «Remisiones por ligar»; la tabla agrega columna «Causa» con etiquetas en español (`sin_leer` «Sin leer», `por_revisar` «Por revisar», `otro_documento` «Otro documento», `sin_factura` «Leída sin factura», `varias` «Varias candidatas», `disputada` «Disputada», `manual_sin` «Sin factura (manual)») y un resumen por causa arriba; sin tocar el patrón `escHtml`.
- [ ] **Step 3: Verificar** con `php tests/RouterTest.php` y `php tools/routes.php lint` (sin rutas rotas ni nombres desconocidos: `compras.remisiones_sin_factura` ya no debe aparecer en JS ni Twig; buscar con Grep).
- [ ] **Step 4: Verificar el endpoint** con un script CLI que llame `remisionesPorLigar('2026-11-21','2026-12-03')` y compare el total por causa contra un `SELECT` de conteo directo.
- [ ] **Step 5: Commit.**

---

### Task 6: Ligue manual (selector, ligar, desligar)

**Files:**
- Modify: `_assets/controllers/compras.php` — endpoints `ligue_candidatas` (GET), `ligue_guardar` (POST), `ligue_quitar` (POST), `ligue_automatico` (POST)
- Modify: `routes/compras.php` — `ligue/candidatas/`, `ligue/guardar/`, `ligue/quitar/`, `ligue/automatico/` con nombres `compras.ligue_candidatas`, etc.
- Modify: `_assets/models/ComprasLigueModel.php` — `candidatasParaFactura(string $uuid): array|false`
- Modify: `views/compras/registro.html` y `_assets/js/compras.js` — modal selector y botones en la columna «Remisión leída»

**Interfaces:**
- Consumes: `ComprasLigueModel::ligarManual/desligarManual/devolverAlAutomatico/ligueDeRemision`, `ComprasRegistroModel::auditar(string $tipo, string $clave, string $accion, ?string $campo, $antes, $despues, ?int $userId, ?string $userNombre)` (tabla `compras_audit_log`, `accion` ≤ 20 chars), `Compras::prepararEscritura()`.
- Produces:
  - `ComprasLigueModel::candidatasParaFactura(string $uuid): array|false` → remisiones válidas de la estación de la factura con correo en la ventana, cada una con `id, fecha, bol, tipo, nombre, uuid_factura, liga_origen` (libres primero; las ligadas a otra factura marcadas).
  - `POST ligue_guardar`: `uuid` + `remision_ids[]` → `ligarManual`; responde `{ok:true}`. `POST ligue_quitar`: `id` → `desligarManual`. `POST ligue_automatico`: `id` → `devolverAlAutomatico`. Los tres validan `uuid` con la regex de `guardar_celda` (`/^[0-9A-F-]{30,50}$/`) y que la factura exista (`facturaExiste`), y registran en `compras_audit_log` con `tipo 'F'`, `clave = uuid`, `accion` `LIGAR`/`DESLIGAR`/`AUTO`, `campo 'remision'`, antes/después = ids de remisión.
  - Si una remisión que se liga a mano estaba ligada a otra factura, el cambio se audita también para la factura anterior (`DESLIGAR`).

- [ ] **Step 1: Pruebas de la parte pura** (si hay lógica nueva, p. ej. ordenar libres primero) en `tests/ComprasLigueTest.php`; los endpoints se verifican con un script CLI en el scratchpad que simula sesión (`$_SESSION['tg_user']`) y llama a los métodos del modelo (no al controlador).
- [ ] **Step 2: Implementar modelo + endpoints** con validación de entrada (ids enteros positivos, máximo 20 por llamada) y `fallo(codigo, mensaje)` en errores.
- [ ] **Step 3: UI.** En la columna «Remisión leída», si `puedeEditar`: renglón ligado → menú con «Cambiar», «Desligar» y, si era manual, «Devolver al automático»; renglón sin ligue → «Ligar remisión». El selector es un modal con tabla de `candidatasParaFactura` (checkbox por remisión, las ya ligadas a otra con aviso) y botón Guardar; al guardar recargar la tabla (`tabla.ajax.reload`). Patrón de modales del proyecto (vista parcial vía fetch si el resto del módulo lo usa; si no, el HTML en `registro.html` como los demás modales).
- [ ] **Step 4: Verificar en navegador** (lo hace el usuario; el servidor PHP local NO se levanta): ligar a mano una factura sin remisión, cambiar uno mal ligado, desligar y confirmar que el cron en seco no los vuelve a proponer.
- [ ] **Step 5: Commit.**

---

### Task 7: Despliegue y relleno inicial

**Files:**
- Modify: `docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md` (corregir las decisiones que cambiaron al planear: marcas `varias`/`disputada` reintentables; historial vía `compras_audit_log`; la columna del registro ya no distingue `varias`)
- Memoria: actualizar `compras-remisiones-r3-cruce.md`

- [ ] **Step 1:** El usuario corre `docs/sql/compras_ligue_remisiones_2026-12-03.sql`. Confirmar con `ComprasLigueModel::disponible() === true`.
- [ ] **Step 2:** El usuario sube el código a producción (192.168.0.3, `C:\inetpub\wwwroot\TG_PHP`); listar los archivos tocados al terminar.
- [ ] **Step 3:** Corrida en seco en el servidor: `C:\php\php.exe cron\ligar_remisiones.php --desde=2026-11-21`; revisar resumen contra lo medido (MGC ~124 ligadas 21–30 nov).
- [ ] **Step 4:** Relleno inicial con `--aplicar`; verificar `SELECT LigaOrigen, COUNT(*) FROM TG.dbo.compras_remisiones GROUP BY LigaOrigen`.
- [ ] **Step 5:** Crear la tarea `sya_ligar_remisiones` en 192.168.0.3 (cada 15 min; `cmd /d /c C:\php\php.exe cron\ligar_remisiones.php --aplicar >> logs\ligar_remisiones.log 2>&1`; carpeta `C:\inetpub\wwwroot\TG_PHP`; cuenta `alejandro.martinez`) vía CIM/DCOM (ver memoria `servidor-192-168-0-3-tareas-cim-dcom`); la contraseña la da el usuario en el chat y no se guarda.
- [ ] **Step 6:** Verificar que la tarea corrió (`LastRunTime`/`LastTaskResult`, log) y que el panel muestra lo esperado. Actualizar la memoria y commitear spec + plan.

---

## Self-review (hecho)

- **Cobertura del spec:** datos y SQL (T2), proceso automático con candado y `--aplicar` (T3), planeador con reglas manual/disputada/varias/ventana (T1), pantalla lee lo guardado con respaldo (T4), panel por causa (T5), ligue/cambio/desligue manual y auditoría (T6), orden de despliegue y tarea programada (T7). La remisión «devolver al automático» está en T6.
- **Desvíos del spec** (anotados en T7 para corregir el documento): el historial sí existe vía `compras_audit_log`; `varias` y `disputada` son marcas reintentables en `LigaOrigen`; en la columna del registro una factura ambigua se ve como «pendiente/sin remisión» y la ambigüedad se ve en el panel.
- **Consistencia de nombres:** `ComprasLigue::planear/causa/estadoSinLigue`, `ComprasLigueModel::DESDE/disponible/remisionesParaLigue/aplicarLigues/marcar/ligarManual/desligarManual/devolverAlAutomatico/ligueDeRemision/ligadasPorUuid/remisionesPorLigar/candidatasParaFactura`, `ComprasRegistroModel::facturasParaLigar`, rutas `compras.remisiones_por_ligar` y `compras.ligue_*`.
- **Proporción:** código solo donde las firmas no determinan el resultado (algoritmo del planeador).

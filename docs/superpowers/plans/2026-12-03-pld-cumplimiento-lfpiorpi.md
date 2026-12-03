# Cumplimiento LFPIORPI — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Módulo "Cumplimiento LFPIORPI" en el sidebar de Administración: vista mensual de clientes débito con anticipos ≥ 645 UMA por operación, expediente por RFC con documentos en la NAS, alertas de 12 meses e historial de versiones.

**Architecture:** Controlador nuevo `Pld` (+ `routes/pld.php`) con lógica pura en `PldCumplimiento`, almacenamiento en la NAS en `PldArchivos`, y acceso a datos en `PldExpedientesModel` (lectura de `SG12`, escritura en `TG`). Las operaciones se calculan en vivo desde `SG12` por mes; los expedientes y el historial viven en tablas `pld_*` de `TG`; los archivos en `\\192.168.0.15\ClientesPLD\<RFC>\<tipo>\`.

**Tech Stack:** PHP 8 MVC propio, Twig, SQL Server (PDO sqlsrv), jQuery/Bootstrap en `_assets/js`, pruebas sin framework (`php tests/XTest.php` con `tests/support.php`).

**Spec:** `docs/superpowers/specs/2026-12-03-pld-cumplimiento-lfpiorpi-design.md` (leer antes de empezar; manda sobre este plan salvo la decisión marcada "Desvío" abajo).

## Global Constraints

- Umbral = **645 × UMA** del mes; UMA 2026 = **$117.31** → **$75,664.95**; UMA 2025 = $113.14. Comparación **`>=`**, por **operación** (documento `codgas`+`tip`+`nro`), nunca suma mensual.
- Fecha límite del aviso: **día 17 del mes siguiente**. Mes sin operaciones = "Informe en cero".
- Alerta "Por actualizar": documento vigente subido hace **12 meses o más** (por documento, desde `subido_at`). Identificación inválida si venció hace **2 años o más**. El comprobante de domicilio no se alerta por antigüedad anual.
- Archivos: PDF/JPG/PNG, **máx. 10 MB**, MIME y extensión validados, `sha256` guardado. Nada se borra: reemplazar marca el anterior `vigente=0`. Sin respaldo local si la NAS falla.
- Permiso nuevo en `TG.dbo.tg_permissions` (`read`, `Administración`, "Cumplimiento LFPIORPI - Ver"); id esperado **118** (máximo hoy 117); si sale otro, cambiar la constante `Pld::PERMISO` y los `permission:` de `routes/pld.php`.
- Rutas explícitas en `routes/pld.php`, enlaces con `url('pld.<nombre>')`; todo HTML dinámico en JS escapado con `escHtml`; POST con header `X-CSRF-Token` validado contra `$_SESSION['tableros_csrf']` (ya se inicializa en `index.php:68`).
- Convenciones: modelos extienden `Model` y usan nombres completos `[TG].dbo.` / `[SG12].dbo.`; las pruebas con BD escriben solo dentro de una transacción con `rollBack()`; nunca levantar el servidor PHP; no usar PowerShell `Set-Content` para editar archivos del repo (mojibake).
- Escrituras en BD de producción y en la NAS fuera de pruebas **solo con autorización explícita del usuario en el chat**.
- **Desvío del spec (decidido al planear):** el spec dice "excluir RFC genérico". Aquí NO se excluyen: un cliente con RFC genérico y anticipos ≥ umbral se muestra con estado `rfc_generico` (hay que identificarlo). Solo se excluyen los `codcli` de prueba `402300001` y `402300002`. Actualizar la línea correspondiente del spec en la Tarea 0.

## Review Focus

1. Operación exactamente igual al umbral ($75,664.95) debe aparecer; $75,664.94 no. (Tarea 1)
2. Mismo RFC escrito con minúsculas/espacios en dos cuentas → una sola fila, cuentas juntas. (Tarea 1)
3. Archivo con extensión engañosa (`.pdf` que es otro MIME), mayor a 10 MB, o RFC/tipo con `..\` → se rechaza y no se escribe nada en la NAS. (Tarea 3)
4. NAS caída → la subida falla sin escribir en otra carpeta ni crear fila; falla de BD después de escribir → se borra el archivo huérfano. (Tareas 3 y 4)
5. Reemplazar el mismo documento dos veces → 3 versiones en el historial, una sola vigente, rutas distintas (nunca se pisa un archivo). (Tarea 4)
6. Mes sin UMA cargada en `pld_uma` → error claro, nunca se calcula con otra UMA en silencio. (Tareas 4 y 5)

## File Structure

| Archivo | Responsabilidad |
|---|---|
| `_assets/classes/PldCumplimiento.class.php` | Lógica pura: umbral, rango de mes, fecha límite, tipo de persona por RFC, agrupar operaciones por RFC, estado del expediente. Sin BD ni disco. |
| `_assets/classes/PldArchivos.class.php` | Guardar/resolver/borrar-huérfano de archivos en la raíz NAS; valida tipo, tamaño y rutas. |
| `_assets/models/PldExpedientesModel.php` | Operaciones del mes (SG12, solo lectura), UMA, catálogo, expedientes, documentos, historial, bitácora (TG). |
| `_assets/controllers/pld.php` | Clase `Pld`: páginas y endpoints; permisos y CSRF. |
| `routes/pld.php` | Rutas del módulo. |
| `views/pld/index.html`, `views/pld/modals/expediente.html` | Pantalla mensual y modal del expediente. |
| `_assets/js/pld.js` | Interacción de la pantalla. |
| `views/layouts/sidebar.html` | Entrada del menú. |
| `docs/sql/pld_cumplimiento_schema.sql`, `docs/sql/pld_cumplimiento_permisos.sql` | Tablas, semillas y permiso. |
| `tests/PldCumplimientoTest.php`, `tests/PldArchivosTest.php`, `tests/PldExpedientesModelTest.php`, `tests/PldRoutesTest.php` | Pruebas. |

---

### Task 0: Rama aislada y documentos

**Files:** Modify: `docs/superpowers/specs/2026-12-03-pld-cumplimiento-lfpiorpi-design.md`; los dos documentos (spec y este plan) se copian a la rama nueva.

- [ ] **Step 1:** Desde el repo principal: `git worktree add .claude/worktrees/pld-cumplimiento -b pld-cumplimiento main`. Todo el trabajo siguiente ocurre en ese worktree (`cd .claude/worktrees/pld-cumplimiento`).
- [ ] **Step 2:** Copiar al worktree el spec y este plan (están sin commit en la rama `tg6-razon-social`). En el spec, reemplazar "excluir RFC genérico" (secciones 3 y 6) por: "no se excluye; se marca `rfc_generico`; solo se excluyen `codcli` 402300001 y 402300002".
- [ ] **Step 3:** Commit: `git add docs/superpowers && git commit -m "docs: spec y plan de Cumplimiento LFPIORPI"`.

---

### Task 1: Lógica pura `PldCumplimiento`

**Files:** Create: `_assets/classes/PldCumplimiento.class.php`; Test: `tests/PldCumplimientoTest.php`

**Interfaces — Produces** (todo `public static`):
- `umbralPesos(float $uma): float` — `round(645 * $uma, 2)`.
- `rangoMes(string $mes): array` — `['desde'=>'Y-m-01','hasta'=>'Y-m-último']`; `InvalidArgumentException` si `$mes` no cumple `^\d{4}-(0[1-9]|1[0-2])$`.
- `limiteAviso(string $mes): string` — `'Y-m-d'` del día 17 del mes siguiente (diciembre → enero del año siguiente).
- `normalizarRfc(string $rfc): string` — `strtoupper(trim(...))`, sin espacios internos.
- `tipoPersonaPorRfc(string $rfc): string` — `'moral'` (12), `'fisica'` (13), `'otro'` para genéricos (`XAXX010101000`, `XAXX010101001`), extranjero `XEXX010101000` o longitud rara.
- `rfcGenerico(string $rfc): bool`.
- `CODCLI_PRUEBA = [402300001, 402300002]`.
- `agruparOperaciones(array $ops, float $umbral): array` — entrada: filas `['rfc','codcli','cliente','fecha','codgas','tip','nro','uuid','monto']`; descarta `monto < $umbral` y `CODCLI_PRUEBA`; salida ordenada por `mayor` desc: `['rfc','razon_social','cuentas'=>int[],'n_ops'=>int,'mayor'=>float,'suma'=>float,'rfc_generico'=>bool,'operaciones'=>array]`; `razon_social` = `cliente` de la operación más reciente.
- `estadoExpediente(?array $expediente, array $catalogo, array $docsVigentes, DateTimeImmutable $hoy): array` — devuelve `['estado'=>..., 'faltan'=>string[], 'por_actualizar'=>string[], 'datos_faltantes'=>string[], 'id_vencida'=>bool]`. `estado` ∈ `sin_expediente`, `gestionado_fuera` (tipo `otro`), `incompleto`, `por_actualizar`, `completo`. `$expediente` trae `tipo_persona` (`fisica|moral|derecho_publico|otro`), `poderes_en_acta`, `representante_nombre`, `representante_rfc_curp`, `representante_fecha_nacimiento`, `id_tipo`, `id_autoridad`, `id_numero`, `id_vencimiento`, `actividad`. `$catalogo` = filas `['codigo','nombre','aplica_a','obligatorio']`. `$docsVigentes` = mapa `codigo => ['subido_at','fecha_vencimiento']`. Precedencia: `incompleto` (docs obligatorios faltantes —sin `poderes` si `poderes_en_acta`—, datos del representante faltantes solo en `moral`, o `id_vencida`) > `por_actualizar` > `completo`.

- [ ] **Step 1: Escribir `tests/PldCumplimientoTest.php`** (formato `require __DIR__.'/support.php'; check(...)`; termina con `finish()`), con estas aserciones:
  - `umbralPesos(117.31) == 75664.95`; `umbralPesos(113.14) == 72975.30`.
  - `rangoMes('2026-02')` = 2026-02-01 → 2026-02-28; `rangoMes('2026-13')` y `rangoMes('2026-2')` lanzan `InvalidArgumentException`.
  - `limiteAviso('2026-11') == '2026-12-17'`; `limiteAviso('2026-12') == '2027-01-17'`.
  - `tipoPersonaPorRfc('TRA150709IB0')=='moral'`, `('VIRM700522JZ8')=='fisica'`, `('XAXX010101000')=='otro'`, `('XEXX010101000')=='otro'`, `('ABC')=='otro'`.
  - Review Focus 1: operación de 75664.95 con umbral 75664.95 entra; 75664.94 no.
  - Review Focus 2: dos filas con RFC `' hce190101ab1 '` y `'HCE190101AB1'` y distinto `codcli` → una fila, `cuentas` con 2 elementos, `n_ops` 2, `suma` correcta, `razon_social` = la de la fecha más reciente.
  - `CODCLI_PRUEBA` excluidos; RFC `XAXX010101000` con operación grande aparece con `rfc_generico == true`.
  - `estadoExpediente`: `null` → `sin_expediente`; tipo `otro` → `gestionado_fuera`; moral con todos los docs y datos, subidos hace 3 meses → `completo`; un doc subido hace 12 meses exactos → `por_actualizar` y lo lista; falta un doc → `incompleto` aunque otro esté viejo; moral sin `id_numero` → `incompleto` con `datos_faltantes` ['id_numero']; `id_vencimiento` hace 2 años y 1 día → `id_vencida` y `incompleto`; hace 1 año 11 meses → no vencida; `poderes_en_acta=1` → no exige `poderes`; física sin datos de representante → no los exige.
- [ ] **Step 2:** Correr `php tests/PldCumplimientoTest.php` → FALLA (clase no existe).
- [ ] **Step 3:** Implementar la clase con las firmas de arriba (sin dependencias; fechas con `DateTimeImmutable`).
- [ ] **Step 4:** Correr la prueba → todo `ok`, sin `FALLA`.
- [ ] **Step 5:** `git add _assets/classes/PldCumplimiento.class.php tests/PldCumplimientoTest.php && git commit -m "feat(pld): lógica pura de umbral, agrupación y estado de expediente"`.

---

### Task 2: Esquema SQL, semillas y permiso

**Files:** Create: `docs/sql/pld_cumplimiento_schema.sql`, `docs/sql/pld_cumplimiento_permisos.sql`

**Interfaces — Produces** (tablas en `[TG].dbo`, todas con `IF OBJECT_ID(...) IS NULL`; sin DELETE en el código):
- `pld_expedientes`: `id` IDENTITY PK, `rfc` VARCHAR(16) UNIQUE NOT NULL, `razon_social` NVARCHAR(255), `tipo_persona` VARCHAR(20) NOT NULL (`fisica|moral|derecho_publico|otro`), `riesgo` VARCHAR(10) NULL, `poderes_en_acta` BIT DEFAULT 0, `representante_nombre` NVARCHAR(255), `representante_rfc_curp` VARCHAR(20), `representante_fecha_nacimiento` DATE, `id_tipo` NVARCHAR(60), `id_autoridad` NVARCHAR(120), `id_numero` NVARCHAR(60), `id_vencimiento` DATE, `actividad` NVARCHAR(255), `creado_por` INT, `creado_at` DATETIME DEFAULT GETDATE(), `actualizado_at` DATETIME.
- `pld_doc_tipos`: `id` IDENTITY PK, `codigo` VARCHAR(40), `nombre` NVARCHAR(120), `aplica_a` VARCHAR(20), `obligatorio` BIT, UNIQUE(`codigo`,`aplica_a`). Semillas (aplica_a → códigos): **moral** `acta_constitutiva`, `cedula_fiscal`, `comprobante_domicilio`, `poderes`, `identificacion_representante`, `constancia_beneficiario`; **fisica** `identificacion`, `curp_o_cedula`, `comprobante_domicilio`, `constancia_beneficiario`; **derecho_publico** `identificacion_servidor`, `facultades_nombramiento`, `comprobante_domicilio`, `cedula_fiscal`; todos obligatorios, con nombres legibles en español.
- `pld_documentos`: `id` IDENTITY PK, `expediente_id` INT FK, `tipo_codigo` VARCHAR(40), `ruta_nas` NVARCHAR(400), `nombre_archivo` NVARCHAR(255), `mime_type` VARCHAR(100), `tamano` INT, `sha256` CHAR(64), `fecha_emision` DATE NULL, `fecha_vencimiento` DATE NULL, `subido_por` INT, `subido_at` DATETIME DEFAULT GETDATE(), `vigente` BIT DEFAULT 1, `reemplazado_at` DATETIME NULL, `reemplazado_por` INT NULL, `motivo_reemplazo` NVARCHAR(255) NULL; índice (`expediente_id`,`tipo_codigo`,`vigente`).
- `pld_uma`: `vigente_desde` DATE PK, `valor` DECIMAL(10,2). Semillas: `2025-02-01`→113.14, `2026-02-01`→117.31.
- `pld_bitacora`: `id` IDENTITY PK, `usuario_id` INT, `expediente_id` INT NULL, `documento_id` INT NULL, `accion` VARCHAR(40) (`alta_expediente|edita_expediente|sube_documento|reemplaza_documento|baja_documento|ve_documento|descarga_documento`), `detalle` NVARCHAR(500) NULL, `creado_at` DATETIME DEFAULT GETDATE().
- Permiso: mismo formato que `docs/sql/compras_permisos.sql` (`IF NOT EXISTS` por `department`+`description`), terminando con un SELECT que muestra el id asignado.

- [ ] **Step 1:** Escribir ambos scripts (un solo batch por archivo, `USE [TG]; GO` al inicio, como `debit_clients_cierre_schema.sql`).
- [ ] **Step 2:** **Pedir autorización al usuario** y correr con `sqlcmd` (credenciales de `MySqlPdoHandler`); verificar con `SELECT COUNT(*) FROM [TG].dbo.pld_doc_tipos` = 14 y `SELECT * FROM [TG].dbo.pld_uma` = 2 filas; anotar el id del permiso; si no es 118, aplicar la nota de Global Constraints.
- [ ] **Step 3:** Commit `docs/sql/pld_cumplimiento_*.sql`.
- [ ] **Step 4:** Recordar al usuario asignar el permiso a su rol desde el administrador de permisos.

---

### Task 3: `PldArchivos` (NAS)

**Files:** Create: `_assets/classes/PldArchivos.class.php`; Test: `tests/PldArchivosTest.php`

**Interfaces — Produces** (`public static`):
- `const RAIZ = '\\\\192.168.0.15\\ClientesPLD\\'`, `MAX_BYTES = 10485760`, `EXTENSIONES = ['pdf'=>'application/pdf','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png']`.
- `setRaiz(?string $dir = null): void` (para pruebas; sin argumento restablece `RAIZ`), `disponible(): bool` (`is_dir` de la raíz).
- `guardar(string $origen, string $rfc, string $tipoDoc, string $nombreOriginal, bool $esSubido = true): array` → `['ruta_nas','sha256','tamano','mime','nombre_archivo']`. Valida: raíz disponible (si no, `RuntimeException('NAS no disponible')`), RFC `^[A-Z&Ñ0-9]{12,13}$`, tipo `^[a-z_]{3,40}$`, extensión en `EXTENSIONES`, tamaño ≤ `MAX_BYTES`, MIME real (`finfo`) igual al de la extensión; si algo falla lanza `InvalidArgumentException` **antes de escribir**. Ruta: `<RFC>\<tipoDoc>\<YYYYMMDD-HHMMSS>_<sha8>.<ext>`; crea carpetas; escritura atómica (`$esSubido` → `AttachmentsPath::guardarSubido`; si es `false` → copia a `.tmp` + `rename`). Si el destino existe, agrega sufijo `-2`, `-3`… (nunca pisa).
- `resolver(string $rutaNas): ?string` — ruta absoluta si existe y está dentro de la raíz; `null` si trae `..`, es absoluta, o no existe.
- `borrarHuerfano(string $rutaNas): void` — borra el archivo solo si queda dentro de la raíz.

- [ ] **Step 1:** Escribir `tests/PldArchivosTest.php` usando `PldArchivos::setRaiz(sys_get_temp_dir().'/pld_test_'.uniqid().'\\')` y archivos creados en esa carpeta temporal (con `$esSubido=false`). Aserciones: PDF válido se guarda y `resolver` lo devuelve; `sha256` coincide con `hash_file`; guardar dos veces el mismo contenido no pisa (rutas distintas); Review Focus 3: archivo `.pdf` con contenido de texto plano → `InvalidArgumentException` y la carpeta del RFC no existe; archivo de 10 MB + 1 → rechazado; RFC `'..\\X'` y tipo `'../x'` → rechazados; `resolver('..\\..\\x')` y `resolver('C:\\x')` → `null`; Review Focus 4: `setRaiz` apuntando a carpeta inexistente → `RuntimeException`, y no se crea nada; `borrarHuerfano` no borra fuera de la raíz. Limpiar la carpeta temporal al final.
- [ ] **Step 2:** Correr → FALLA. **Step 3:** Implementar. **Step 4:** Correr → todo `ok`.
- [ ] **Step 5:** Commit `feat(pld): almacenamiento de documentos en la NAS`.
- [ ] **Step 6 (solo lectura, con tu usuario de desarrollo):** `php -r` mínimo que llame `PldArchivos::disponible()` con la raíz real y muestre `true`; no escribe.

---

### Task 4: `PldExpedientesModel`

**Files:** Create: `_assets/models/PldExpedientesModel.php`; Test: `tests/PldExpedientesModelTest.php` (arranque como `tests/ConciliacionCobrosGuardadoModelTest.php`: `chdir`, `header.class.php`, `php_functions.php`, autoload, `support.php`)

**Interfaces — Produces** (clase `PldExpedientesModel extends Model`; `$userId` = `$_SESSION['tg_user']['Id']`):
- `umaDelMes(string $mes): float` — último `pld_uma.vigente_desde <= primer día del mes`; si no hay, `RuntimeException("Falta la UMA vigente para $mes en pld_uma")`.
- `operacionesMes(string $mes, float $umbral): array` — filas de `agruparOperaciones` (`rfc` normalizado con `UPPER(LTRIM(RTRIM(C.rfc)))`, `codcli`, `cliente`, `fecha` 'Y-m-d' desde `CAST(t1.fch AS DATETIME)-1`, `codgas`, `estacion` (`Gasolineras.abr`), `tip`, `nro`, `uuid` = `DocumentosC.satuid`, `monto`). Mismas reglas de anticipo que `DebitClientsCierreModel::calcularDia` (`#ant`), agrupando por documento (`codgas`,`tip`,`nro`) con `HAVING SUM(mtoori+mtoiva)/100.0 >= ?`; solo `Clientes.tipval = 4 AND codest <> -1`; fechas con `dateToInt()`.
- `catalogoDocumentos(): array`; `expedientePorRfc(string $rfc): ?array`; `expedientes(): array` (todos, para la vista de vigilancia).
- `crearExpediente(array $d, int $userId): int`; `actualizarExpediente(int $id, array $d, int $userId): void` (ambos escriben bitácora).
- `documentosVigentes(int $expedienteId): array` (mapa `codigo => fila` con `subido_at`, `fecha_vencimiento`, `id`, `nombre_archivo`); `historialDocumento(int $expedienteId, string $tipoCodigo): array` (todas las versiones, más nueva primero).
- `agregarDocumento(int $expedienteId, string $tipoCodigo, array $archivo, array $meta, int $userId, ?string $motivo): int` — `$archivo` = salida de `PldArchivos::guardar`; `$meta` = `['fecha_emision'=>?,'fecha_vencimiento'=>?]`. En una transacción: marca el vigente anterior del mismo tipo (`vigente=0`, `reemplazado_at/por`, `motivo`), inserta el nuevo, bitácora (`sube_documento` o `reemplaza_documento`). Si falla el insert: `rollBack()`, `PldArchivos::borrarHuerfano($archivo['ruta_nas'])` y se relanza.
- `bajaDocumento(int $docId, string $motivo, int $userId): void` (`vigente=0`, sin borrar); `documentoPorId(int $id): ?array`; `registrarAcceso(int $userId, int $docId, string $accion): void` (`ve_documento|descarga_documento`).

- [ ] **Step 1:** Escribir la prueba. **Solo lectura:** `umaDelMes('2026-11') == 117.31`, `umaDelMes('2025-03') == 113.14`; Review Focus 6: `umaDelMes('2024-01')` lanza `RuntimeException`; `operacionesMes('2026-11', 75664.95)`: todas `monto >= 75664.95`, y tras `agruparOperaciones` ~19 clientes con 53 operaciones y suma ≈ $14,627,991.00 (valores medidos el 2026-12-03; si difieren, investigar antes de seguir, no ajustar la prueba a ciegas). **Escritura dentro de transacción con `rollBack()`** (RFC ficticio `ZZZ990101AAA`, `PldArchivos::setRaiz` a carpeta temporal): crear expediente; subir `acta_constitutiva`; Review Focus 5: reemplazarla dos veces → 3 versiones en `historialDocumento`, una sola vigente, 3 rutas distintas; `bajaDocumento` deja 0 vigentes sin borrar filas; fallo forzado del insert (tipo_codigo de 41 caracteres) → rollBack y el archivo huérfano ya no existe (Review Focus 4).
- [ ] **Step 2:** Correr → FALLA. **Step 3:** Implementar. **Step 4:** Correr → todo `ok` y verificar con un `SELECT COUNT(*) FROM [TG].dbo.pld_expedientes WHERE rfc='ZZZ990101AAA'` = 0 (rollback efectivo).
- [ ] **Step 5:** Commit `feat(pld): modelo de expedientes, documentos y operaciones del mes`.

---

### Task 5: Controlador y rutas

**Files:** Create: `_assets/controllers/pld.php`, `routes/pld.php`; Test: `tests/PldRoutesTest.php` (patrón de `tests/BankAccountRequestsRoutesTest.php`)

**Interfaces — Produces:** clase `Pld` (`public const PERMISO = 118;`, constructor `($twig)`, `$this->route = 'views/pld/'`). Rutas (grupo `pld/`, todas `permission: 118`, sin `alias`):

| name | método HTTP | URL | método de `Pld` |
|---|---|---|---|
| `pld.index` | GET | `` | `index()` — página con selector de mes |
| `pld.mes` | GET | `mes/<str:mes>/` | `mes(string $mes)` — JSON: `umbral`, `uma`, `limite_aviso`, `filas[]` (cada una con `estado`, `faltan`, `operaciones`), `resumen` (conteos por estado) |
| `pld.todos` | GET | `expedientes/` | `todos()` — JSON de todos los expedientes con estado (vigilancia de vencimientos) |
| `pld.expediente` | GET | `expediente/<str:rfc>/` | `expediente(string $rfc)` — HTML del modal (vista parcial) |
| `pld.expediente_guardar` | POST | `expediente/guardar/` | `expediente_guardar()` |
| `pld.documento_subir` | POST | `documento/subir/` | `documento_subir()` (multipart: `expediente_id`, `tipo_codigo`, `archivo`, `fecha_emision`, `fecha_vencimiento`, `motivo`) |
| `pld.documento_descargar` | GET | `documento/<int:id>/` | `documento_descargar(int $id)` |
| `pld.documento_baja` | POST | `documento/baja/` | `documento_baja()` |
| `pld.documento_historial` | GET | `documento/historial/<int:expediente_id>/<str:tipo>/` | `documento_historial(...)` — JSON |

Declarar `documento/subir/`, `documento/baja/` y `documento/historial/...` **antes** de `documento/<int:id>/`.

- [ ] **Step 1:** Escribir `tests/PldRoutesTest.php`: cargar `routes/pld.php` y comprobar que cada nombre de la tabla existe, que todas llevan `permission` 118, y que los POST declaran `methods: ['POST']`. Correr → FALLA.
- [ ] **Step 2:** Crear `routes/pld.php` y `_assets/controllers/pld.php`. Reglas del controlador: `exigirPermiso()` al inicio de cada método (`authorized(self::PERMISO)`, si no 403); los POST validan CSRF con `hash_equals($_SESSION['tableros_csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'])`; respuestas JSON `{status:'success'|'error', ...}` con `ob_clean()` + `exit` como `income.php`; `mes()` calcula `umbral = PldCumplimiento::umbralPesos(umaDelMes(mes))`, agrupa, y a cada fila le pega `estadoExpediente` (RFC genérico → estado `rfc_generico`); `RuntimeException` de UMA faltante regresa `status:error` con el mensaje; `documento_subir` usa `PldArchivos::guardar` y luego `agregarDocumento`, y devuelve error legible si la NAS no responde; `documento_descargar` resuelve la ruta con `PldArchivos::resolver`, verifica `sha256`, registra `descarga_documento` y envía con `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store`; `expediente()` registra `ve_documento` solo al abrir/visualizar un documento, no el modal.
- [ ] **Step 3:** `php -l _assets/controllers/pld.php routes/pld.php`; `php tests/PldRoutesTest.php` → `ok`; `php tools/routes.php lint` sin errores nuevos.
- [ ] **Step 4:** Commit `feat(pld): controlador y rutas`.

---

### Task 6: Vistas, JS y menú

**Files:** Create: `views/pld/index.html`, `views/pld/modals/expediente.html`, `_assets/js/pld.js`; Modify: `views/layouts/sidebar.html` (bloque ADMINISTRACIÓN, junto a la línea 270)

**Interfaces — Consumes:** las rutas de la Tarea 5 vía `url('pld.…')` en Twig y `routeUrl('pld.…', {…})` en JS (nunca URLs a mano).

- [ ] **Step 1:** `views/pld/index.html` (`{% extends "views/layouts/base.html" %}`, bloques `title`, `menutitle` = "Cumplimiento LFPIORPI", `content`): selector de mes (`input type=month`, por omisión el mes anterior), encabezado con UMA, umbral y fecha límite del aviso ("Informe en cero" cuando no hay filas), tarjetas-resumen que filtran (clientes en el criterio, sin expediente, incompletos, por actualizar, completos, gestionados fuera), buscador por RFC/nombre, tabla (una fila por RFC: cliente y RFC, n.º de cuentas, operaciones ≥ umbral, mayor operación, badge de estado, botón Abrir) con fila expandible por operación (fecha, estación, folio `tip-nro`, UUID, monto, cuenta), y un conmutador "Ver todos los expedientes" que usa `pld.todos`. Pasar `csrf` (`$_SESSION['tableros_csrf']`) desde `Pld::index` a la vista, en un `<meta name="csrf">`.
- [ ] **Step 2:** `views/pld/modals/expediente.html`: encabezado (RFC, razón social, selector de tipo de persona con propuesta por RFC), formulario de datos del representante (solo `moral`) y casilla `poderes_en_acta`, lista de documentos requeridos del tipo con estado (Falta / Vigente con fecha / Por actualizar), y por documento: Ver/Descargar, Reemplazar (archivo + fecha emisión + vencimiento + motivo) e Historial. Estados con las etiquetas del spec (Completo, Incompleto, Por actualizar, Sin expediente, Gestionado fuera, RFC genérico).
- [ ] **Step 3:** `_assets/js/pld.js`: `escHtml` en todo texto dinámico (patrón `bankaccountrequests.js`), carga de `pld.mes` al cambiar el mes, filtros por tarjeta y buscador, expandir operaciones, abrir el modal con `$.get(routeUrl('pld.expediente',{rfc}))`, `FormData` para subir (header `X-CSRF-Token`), refrescar la fila al guardar, mensajes de error del servidor con `alertify.error`.
- [ ] **Step 4:** Sidebar: dentro de `{% if authorized(7) %}` y **fuera** del `{% if authorized(8) %}`, agregar `{% if authorized(118) %}<li class="sidebar-item"><a class="sidebar-link" href="{{ url('pld.index') }}"><i data-feather="shield"></i><span class="align-middle">Cumplimiento LFPIORPI</span></a></li>{% endif %}` (reordenando el cierre `{% endif %} {% endif %}` de la línea 270 para que cada `if` cierre correctamente).
- [ ] **Step 5:** Verificar sin servidor: `php tools/routes.php lint` (no debe marcar `url('pld.…')` desconocidos), `node --check _assets/js/pld.js`, y validar la sintaxis Twig con un script PHP corto que compile `views/pld/index.html` y el modal con el entorno Twig del proyecto. La verificación visual la hace el usuario en el navegador (queda como pendiente explícito).
- [ ] **Step 6:** Commit `feat(pld): pantalla mensual, modal de expediente y menú`.

---

### Task 7: Verificación y entrega

- [ ] **Step 1:** Correr completo: `php tests/PldCumplimientoTest.php`, `php tests/PldArchivosTest.php`, `php tests/PldExpedientesModelTest.php`, `php tests/PldRoutesTest.php`, `php tests/RouterTest.php`, `php tools/routes.php lint`. Todo `ok`; reportar la salida real.
- [ ] **Step 2:** Revisión final de la rama con `superpowers:requesting-code-review` (foco: SQL parametrizado, permisos y CSRF en cada endpoint, rutas de archivo, escape de HTML).
- [ ] **Step 3:** Listar al usuario los archivos a subir manualmente al servidor 192.168.0.3 (nuevos y modificados: `_assets/classes/PldCumplimiento.class.php`, `PldArchivos.class.php`, `_assets/models/PldExpedientesModel.php`, `_assets/controllers/pld.php`, `routes/pld.php`, `views/pld/**`, `_assets/js/pld.js`, `views/layouts/sidebar.html`) y los pasos previos (SQL de la Tarea 2 ya corrido, permiso asignado a su rol).
- [ ] **Step 4:** Actualizar la memoria `pld-aviso-sat-clientes-debito.md` con el estado (rama, commits, pendientes de navegador).

---

### Task 8: Seguridad de la NAS e IIS (antes de terminar, con autorización del usuario)

Durante el desarrollo se usa la cuenta `TOTALGAS\alejandro.martinez` (Control total, y "Todos: Control total" aún vigente en `\\192.168.0.15\ClientesPLD`). Antes de poner el módulo en uso:

- [ ] **Step 1 (decisión del usuario):** confirmar el modelo de permisos final. Propuesta de mínimo privilegio: quitar "Todos"; crear un grupo AD propio `NAS_ClientesPLD_IIS` con la cuenta de equipo `TOTALGAS\SERVIDORAPLICAC$` y darle **Modificar** (se necesita borrar/renombrar porque la escritura es `.tmp` + rename); un grupo o lista corta de administradores con Control total; nadie más. Evaluar cifrado SMB del recurso y enumeración basada en acceso, si el NAS los soporta. Reusar `NAS_Facturas_IIS` es una alternativa más simple pero da a ese grupo acceso a documentos que no son facturas.
- [ ] **Step 2:** Con autorización expresa, aplicar los permisos (herencia cortada, sin "Todos"), luego `klist -li 0x3e7 purge` en el servidor de aplicaciones (consola elevada) y reciclar el pool `TG_PHP`.
- [ ] **Step 3:** Prueba desde IIS con un script temporal (como `test_nas_facturas.php` en el plan de la NAS): `PldArchivos::guardar` de un PDF de prueba bajo el RFC ficticio `ZZZ990101AAA`, `resolver`, lectura con `fopen`, y borrado de ese archivo de prueba; el usuario lo sube, lo abre una vez y lo borra del servidor.
- [ ] **Step 4:** Confirmar con la cuenta de desarrollo que ya no hay acceso de más (probar que un usuario sin permiso recibe "Acceso denegado") y, si el usuario decide, quitar la escritura de la cuenta personal dejándola solo como administrador.
- [ ] **Step 5:** Registrar en la memoria el modelo de permisos final y la fecha.

# Compras R3: cruce remisión ↔ factura — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Que cada factura de combustible de `/compras/registro` muestre su remisión leída del correo (BOL, placas, transportista, enlace al archivo) y avise cuando falta una de las dos.

**Architecture:** El cruce se calcula al abrir el registro (en PHP, sin job): una clase pura `ComprasRemisionCruce` normaliza llaves y elige candidata; `ComprasRegistroModel` consulta `compras_remisiones` y fusiona. Dos cambios previos en ApiER hacen que MGC tenga llave (RP y pedido leídos del PDF de la factura y de la carta porte) y las columnas nuevas las crea el usuario con un script SQL.

**Tech Stack:** PHP 8 sin framework de pruebas (`php tests/X.php`, helper `tests/support.php`), Twig, jQuery/DataTables; ApiER Django + pyodbc + PyMuPDF (`python -m unittest`).

**Spec:** `docs/superpowers/specs/2026-12-01-compras-remisiones-r3-cruce-design.md` (antecesor: `2026-11-05-compras-remisiones-correo-design.md`). Dos repos: AplicativoPhp (este) y `C:\Users\alejandro.martinez\Desktop\codigo\ApiER` (commits y deploy aparte).

## Global Constraints

- Los scripts SQL los corre el usuario; el código nuevo debe tolerar que aún no existan las columnas (`COL_LENGTH`) y no romper el registro.
- Orden de salida a producción: 1) SQL (Task 1), 2) ApiER (Tasks 2–4, deploy manual SFTP + `deploy.sh`), 3) PHP.
- Los datos de la remisión **nunca pisan** lo capturado a mano (`bol`, `placas`, `transportista` de `compras_factura_datos`): solo rellenan vacíos.
- Hay candidata única o no se liga: varias remisiones con **BOL distinto** → `varias`, no se liga.
- Petrotal (`PET180213L66`) queda fuera del cruce (su `Remision` es el permiso `H/22730/COM/2019`, repetido en todas sus facturas).
- MGC (`MME141110IJ9`): RP completo primero, luego pedido + misma estación. Tesoro/Premier/AEMSA: BOL (solo dígitos) + misma estación. Premier `RP-1270652` ⇒ `1270652`. **No** se quita ningún prefijo `02`/`029` (medido: AEMSA liga 94 % sin quitarlo; corrige el spec).
- Solo cuentan remisiones con `TipoDocumento IN ('carta_porte_pemex','remision_proveedor')` y `Estado IN ('leida','por_revisar')`.
- Permiso para ver el registro y el archivo: 112 (`authorized(112)`). Sin acentos en nombres de columnas/claves JSON.
- No editar archivos con PowerShell `Set-Content` (mojibake); no levantar el servidor PHP; responder en español.
- Aviso «factura sin remisión»: `DIAS_AVISO_SIN_REMISION = 3` (**mi supuesto**, pendiente de Abastos; constante única en el modelo).

## Review Focus

1. Factura MGC sin RP ni pedido (1 de 40 PDF): queda `ninguna`, sin error ni aviso falso — Task 5.
2. Dos remisiones con el mismo BOL pero de estaciones distintas, o factura sin estación con llave BOL: no liga — Task 5.
3. Un correo con 2 archivos de la misma pipa (carta porte + tira) no cuenta como `varias` — Task 5.
4. SQL aún no corrido (sin `NoPedido`/`Pedido`/`RemisionRp`): `listar()` sigue funcionando y devuelve `remision_estado = null` — Task 6.
5. Remisión leída con BOL de captura ControlGas o `por_revisar` sin BOL: no se usa como llave — Task 5.

---

### Task 1: Script SQL (lo corre el usuario)

**Files:**
- Create: `docs/sql/remisiones_r3_cruce_2026-12-01.sql`

**Interfaces:**
- Produces: `TG.dbo.FacturasRecibidas.NoPedido VARCHAR(30) NULL`; `TG.dbo.compras_remisiones.Pedido VARCHAR(30) NULL`, `.RemisionRp VARCHAR(60) NULL`; índices `IX_comprem_pedido (Pedido)`, `IX_comprem_rp (RemisionRp)`, `IX_factrec_nopedido (NoPedido)`.

- [ ] **Step 1:** Escribir el script idempotente (`IF COL_LENGTH(...) IS NULL ALTER TABLE ... ADD`, igual estilo que `docs/sql/remisiones_correo_r1_2026-11-30.sql`) con las 3 columnas y 3 índices.
- [ ] **Step 2:** En el mismo script, backfill de `compras_remisiones.Pedido` desde `CamposJson`: `UPDATE r SET Pedido = x.p FROM compras_remisiones r CROSS APPLY (SELECT MAX(JSON_VALUE(d.value,'$.pedido')) p FROM OPENJSON(r.CamposJson,'$.documentos') d) x WHERE r.Pedido IS NULL AND x.p IS NOT NULL` (solo dígitos; los pedidos no numéricos se ignoran). Cerrar con un `SELECT` de verificación (cuántas filas con `Pedido`).
- [ ] **Step 3:** Verificar sintaxis leyendo con `sqlcmd` solo `SELECT` equivalente (sin ejecutar ALTER): `SELECT COUNT(*) ... OPENJSON` debe devolver ≈ 230 filas con pedido (hoy 234 documentos).
- [ ] **Step 4:** Pedir al usuario que corra el script y confirme el `SELECT` final. Commit: `git add docs/sql/remisiones_r3_cruce_2026-12-01.sql`.

### Task 2: Extractor de facturas MGC lee RP y pedido (ApiER)

**Files:**
- Modify: `api/pdf_extractors/extractors.py` (`extract_with_profile_mcg`, línea ~228; hoy `Remision` queda `""`)
- Create: `api/pdf_extractors/tests_mgc.py`

**Interfaces:**
- Produces (en `extractors.py`): `extraer_rp_mgc(texto: str) -> str` (devuelve `""` si no hay) y `extraer_pedido_mgc(texto: str) -> str`; `extract_with_profile_mcg` pone `data["Remision"] = rp` y `data["NoPedido"] = pedido`.

- [ ] **Step 1: Pruebas** (`python -m unittest api.pdf_extractors.tests_mgc -v`) con texto real: 
  - `extraer_rp_mgc("... PESOS 56/100 M.N. )\nRP-617-65750-30/11/2026-860042\n Permiso ...") == "RP-617-65750-30/11/2026-860042"`;
  - sin la línea «RP-» pero con `No. ORDEN\n612-65750-01/12/2026-1271151\n FACTURADO A` ⇒ `"RP-612-65750-01/12/2026-1271151"` (siempre con prefijo `RP-`);
  - texto sin ninguno ⇒ `""`;
  - `extraer_pedido_mgc("...MU�OZ ACOSTA\n56667\n30\n11\n2026\nDatos Operativos 30/11/2026") == "56667"` y con `Boleta de Aforo` vacía entre medias; sin bloque ⇒ `""`.
- [ ] **Step 2:** Correr y ver que fallan (funciones inexistentes).
- [ ] **Step 3:** Implementar las dos funciones (regex `RP-\d{3}-\d+-\d{2}/\d{2}/\d{4}-\d+`; respaldo `No\. ORDEN\s+(\d{3}-\d+-\d{2}/\d{2}/\d{4}-\d+)`; pedido = `(\d{4,7})\s+\d{2}\s+\d{2}\s+20\d{2}\s+Datos\s+Operativos`) y llamarlas dentro de `extract_with_profile_mcg` sobre `full_text`. Respaldo XML no se implementa aquí (el pipeline es solo PDF).
- [ ] **Step 4:** Correr las pruebas; además comprobar contra los PDF reales: `python -c` sobre `//192.168.0.15/FacturasProveedores/combustible/mcg/procesadas/1C7019AB_D74B_4821_B461_ADF87669B1D3.pdf` ⇒ RP `RP-617-65750-30/11/2026-860042`, pedido `56667`. Esperado: 39 de 40 PDF recientes con RP.
- [ ] **Step 5:** Commit (ApiER): `git add api/pdf_extractors/extractors.py api/pdf_extractors/tests_mgc.py`.

### Task 3: Importador guarda `NoPedido` + comando de relleno histórico (ApiER)

**Files:**
- Modify: `api/modelos/ImportadorFacturas.py` (`INSERT_FACTURA`, `UPDATE_FACTURA`, `CAMPOS_CLAVE`, `obtener_factura_por_uuid`, `normalizar` con `d["NoPedido"] = (d.get("NoPedido") or "")[:30]`, y los dos sitios que arman parámetros, líneas ~157 y ~225)
- Create: `api/facturas_correo/management/commands/completar_mgc.py`
- Test: `api/facturas_correo/tests.py`

**Interfaces:**
- Consumes: Task 1 (columna `NoPedido`), Task 2 (`data["NoPedido"]`).
- Produces: comando `python manage.py completar_mgc [--desde YYYY-MM-DD] [--limite N] [--aplicar]` (sin `--aplicar` = solo cuenta y lista, no escribe).

- [ ] **Step 1: Prueba** `test_campos_completables_incluye_nopedido`: con `ImportadorFacturas.campos_completables(object(), {"NoPedido": None, "Remision": ""}, {"NoPedido": "56667", "Remision": "RP-617-65750-30/11/2026-860042"})` ⇒ contiene `"NoPedido"` y `"Remision"`; con `NoPedido` ya lleno en BD no aparece.
- [ ] **Step 2:** Correr, ver que falla (`NoPedido` no está en `CAMPOS_CLAVE`).
- [ ] **Step 3:** Agregar `NoPedido` a las dos sentencias SQL, a `CAMPOS_CLAVE` y al SELECT/dict de `obtener_factura_por_uuid`. Ojo: ajustar el número de `?` de `INSERT_FACTURA`.
- [ ] **Step 4:** Correr las pruebas de `api.facturas_correo` (las existentes deben seguir pasando).
- [ ] **Step 5:** Implementar `completar_mgc`: selecciona `FacturasRecibidas` con `EmisorRfc='MME141110IJ9'`, `Remision` vacía, `Fecha >= --desde` (default `2026-10-01`), y por cada una resuelve el PDF con `RutaArchivo` bajo `NAS_MOUNT` y llama `importar_pdf(ruta, 'mcg', nombre, forzar=False)` (que ya completa `Remision`/`NoPedido` por `campos_completables`). Reporta contadores (`completadas`, `sin_rp`, `sin_pdf`, `errores`). Sin `--aplicar` solo extrae y cuenta.
- [ ] **Step 6:** Probar en la PC contra la NAS (UNC) con `--limite 20` sin `--aplicar`; esperado ≥ 90 % `con_rp`.
- [ ] **Step 7:** Commit (ApiER). Después de deploy, correr con `--aplicar` en el 109 (pedir autorización al usuario; escribe en `FacturasRecibidas`).

### Task 4: Lector de remisiones saca RP y pedido a columnas (ApiER)

**Files:**
- Modify: `api/remisiones_correo/lector.py` (`PROMPT`, `Lectura`, `combinar`), `api/remisiones_correo/registro.py` (`guardar_lectura`), `api/remisiones_correo/leer.py` (las dos llamadas a `guardar_lectura`, líneas ~136 y ~177)
- Test: `api/remisiones_correo/tests_lector.py`

**Interfaces:**
- Produces: `Lectura.pedido: Optional[str]`, `Lectura.remision_rp: Optional[str]`; `registro.guardar_lectura(..., placas, campos_json, leido_con, pedido: Optional[str] = None, remision_rp: Optional[str] = None) -> bool` (los dos nuevos al final, con default, para no romper llamadas); constante `PATRON_RP = re.compile(r'RP-?\s*(\d{3}-\d+-\d{2}/\d{2}/\d{4}-\d+)')`.

- [ ] **Step 1: Pruebas** en `tests_lector.py` (clase `PedidoYRp`): `combinar([], 'Observaciones: RP-617-65750-30/11/2026-860042 ; 30/11/2026', [carta(bol=None, pedido='56667', numero_embarque='388529')])` ⇒ `lec.remision_rp == 'RP-617-65750-30/11/2026-860042'` y `lec.pedido == '56667'`; pedido con texto («56 667») ⇒ solo dígitos `'56667'`; sin RP en el texto ⇒ `remision_rp is None`.
- [ ] **Step 2:** Correr `python -m unittest api.remisiones_correo.tests_lector -v`; fallan las nuevas.
- [ ] **Step 3:** Implementar: `PROMPT` pide además `"remision_rp"` (cadena `RP-…` de Observaciones) en cada documento; `combinar` toma el RP primero de Tesseract (`PATRON_RP`) y si no de `d0.get('remision_rp')`, normalizado a `RP-<dígitos…>`; pedido = `_solo_digitos` del `pedido` de `d0` (4–7 dígitos; ajustar el rango porque `_solo_digitos` exige ≥ 5 y el pedido puede tener 5).
- [ ] **Step 4:** Extender `guardar_lectura` (`Pedido = ?, RemisionRp = ?` en el `UPDATE`, truncados a 30/60) y pasar los valores desde `leer.py`. Como las columnas pueden no existir, envolver: si `COL_LENGTH` no existe, no incluirlas (una consulta cacheada por proceso).
- [ ] **Step 5:** Correr todas las pruebas del paquete; commit (ApiER). Tras deploy, las lecturas nuevas traen `Pedido`/`RemisionRp`; el histórico solo `Pedido` (Task 1). Re-leer cartas porte históricas para tener su RP queda como decisión aparte.

### Task 5: Clase pura `ComprasRemisionCruce`

**Files:**
- Create: `_assets/classes/ComprasRemisionCruce.class.php`, `tests/ComprasRemisionCruceTest.php`

**Interfaces:**
- Produces:
  - `ComprasRemisionCruce::normalizarBol(?string $v): ?string` — solo dígitos (5–12) de un valor sin `/`; `null` si no cumple. `'RP-1270652'` ⇒ `'1270652'`; `'H/22730/COM/2019'` ⇒ `null`; `'RP-617-65750-30/11/2026-860042'` ⇒ `null`.
  - `normalizarRp(?string $v): ?string` — `'617-65750-30/11/2026-860042'` y `'RP-617-65750-30/11/2026-860042'` ⇒ `'617-65750-30/11/2026-860042'`; si no tiene esa forma ⇒ `null`.
  - `cruzar(array $factura, array $remisiones): array` — `$factura` con `proveedor_rfc`, `remision`, `no_pedido`, `est_codgas`; cada remisión con `id, codgas, tipo, estado, bol, bol_candidatos, bol_asunto, pedido, remision_rp, placas, transportista, correo_fecha, ruta`. Devuelve `['estado' => 'ligada'|'varias'|'ninguna'|'no_aplica', 'remision' => ?array, 'candidatas' => int]`.

- [ ] **Step 1: Pruebas** (`php tests/ComprasRemisionCruceTest.php`, con `check(nombre, bool)` de `tests/support.php`), una por línea del Review Focus y de las reglas:
  - Tesoro: factura `remision='451322236'`, est 7 + remisión `bol='451322236'`, `codgas=7`, `tipo='carta_porte_pemex'` ⇒ `ligada`.
  - Premier: `'RP-1270652'` + `bol_candidatos='1270652,99999999'` ⇒ `ligada`.
  - Mismo BOL en otra estación ⇒ `ninguna`; factura sin `est_codgas` con llave BOL ⇒ `ninguna`.
  - MGC por RP: `remision='RP-617-65750-30/11/2026-860042'` + remisión `remision_rp='RP-617-65750-30/11/2026-860042'` ⇒ `ligada` aunque `codgas` difiera/ falte (el RP es único).
  - MGC sin RP, `no_pedido='56667'`, misma estación, remisión `pedido='56667'` ⇒ `ligada`; otra estación ⇒ `ninguna`; MGC sin RP ni pedido ⇒ `ninguna`.
  - Dos archivos del mismo correo con mismo BOL (carta porte + `remision_proveedor`) ⇒ `ligada`, `candidatas=1`; dos remisiones con BOL distinto ⇒ `varias`, `remision=null`.
  - Petrotal (`PET180213L66`, `remision='H/22730/COM/2019'`) ⇒ `no_aplica`.
  - Remisión `tipo='captura_controlgas'` o `tira_estacion` ⇒ ignorada.
  - Cuando hay varias candidatas del mismo BOL se elige la de mayor prioridad de tipo (`carta_porte_pemex` > `remision_proveedor`) y, en empate, la más reciente.
- [ ] **Step 2:** Correr; fallan (clase inexistente).
- [ ] **Step 3:** Implementar la clase (métodos estáticos, sin acceso a BD). Constantes `RFC_MGC`, `RFC_PETROTAL`, `TIPOS_VALIDOS`, `PRIORIDAD_TIPO`.
- [ ] **Step 4:** Correr hasta verde y `php -l` sobre el archivo. Commit: `git add _assets/classes/ComprasRemisionCruce.class.php tests/ComprasRemisionCruceTest.php`.

### Task 6: `ComprasRegistroModel` integra remisiones y avisos

**Files:**
- Modify: `_assets/models/ComprasRegistroModel.php` (`listar`, `listarFacturas` SELECT, `armarRenglon`, `listarManuales` sin cambios)

**Interfaces:**
- Consumes: `ComprasRemisionCruce::cruzar` (Task 5).
- Produces en cada renglón de factura: `remision_estado` (`ligada|varias|ninguna|no_aplica|null`), `remision_id` (?int), `remision_aviso` (bool, «factura sin remisión»); `bol`, `placas`, `transportista` se rellenan desde la remisión solo si estaban vacíos; los manuales llevan `remision_estado = null`. Nuevo método público `remisionesSinFactura(string $desde, string $hasta): array|false` (lista `id, fecha, estacion, bol, tipo, ruta_ok`). Constante `private const DIAS_AVISO_SIN_REMISION = 3`.

- [ ] **Step 1:** Añadir `remisionesDisponibles(): bool` (cache como `capturaV2`) que verifica con `COL_LENGTH` que existan `FacturasRecibidas.NoPedido`, `compras_remisiones.Pedido` y `.RemisionRp` y la tabla `compras_remisiones`.
- [ ] **Step 2:** En `listarFacturas`, agregar al SELECT `f.NoPedido` si `remisionesDisponibles()` o `NULL AS NoPedido`; `armarRenglon` expone `no_pedido`.
- [ ] **Step 3:** Implementar `conRemisiones(array $rows, string $desde, string $hasta): array` privado: una consulta a `TG.dbo.compras_remisiones WITH (NOLOCK)` con `CorreoFecha` entre `desde -7 días` y `hasta +20 días` (fechas como literales vía `fechaSql`, sin parámetros), solo tipos válidos y estados `leida/por_revisar`; agrupa por `Codgas`; llama `cruzar` por factura; rellena campos vacíos; calcula `remision_aviso` (`ninguna` y `fecha_descarga` anterior a hoy − `DIAS_AVISO_SIN_REMISION`, y proveedor ≠ Petrotal). Llamarlo en `listar()` justo antes de `enriquecer`. Si `remisionesDisponibles()` es falso, devolver los renglones tal cual con `remision_estado = null`.
- [ ] **Step 4:** Implementar `remisionesSinFactura`: reutiliza `listarFacturas` del rango ampliado y las remisiones del mismo rango; devuelve las que ninguna factura ligó (`estado='ligada'`).
- [ ] **Step 5: Verificación** con un script en el scratchpad (no en el repo) que instancia el modelo contra la BD (`sqlcmd` solo SELECT, ya autorizado): rango 2026-11-21..2026-11-30 ⇒ el conteo por proveedor debe parecerse a lo medido (Tesoro ≈ 79 % `ligada`, AEMSA ≈ 94 %, MGC > 0 tras el relleno de Task 3, Petrotal `no_aplica`). Con las columnas aún no creadas, `listar` no debe lanzar excepción. `php -l` del modelo.
- [ ] **Step 6:** Commit: `git add _assets/models/ComprasRegistroModel.php`.

### Task 7: Endpoint para abrir el archivo de la remisión

**Files:**
- Modify: `_assets/controllers/compras.php`, `routes/compras.php`

**Interfaces:**
- Produces: ruta `compras/remision/<int:id>/` (nombre `compras.remision_archivo`, GET) → `Compras::remision_archivo($id)`; `compras/remisiones-sin-factura/` (nombre `compras.remisiones_sin_factura`, GET, JSON) → `Compras::remisiones_sin_factura()`.

- [ ] **Step 1:** `remision_archivo(int $id)`: exige `authorized(112)` (si no, 404 como `registro`), busca `RutaArchivo` y `Mime` en `compras_remisiones` por `Id`, resuelve con `AttachmentsPath::resolver($ruta)` (si `null` ⇒ 404; usa `fueraDeBase` ⇒ 403) y entrega el archivo en línea (`Content-Type` del `Mime`, `Content-Disposition: inline`). Sin rutas del disco en el mensaje de error.
- [ ] **Step 2:** `remisiones_sin_factura()` devuelve `json_output(['data' => ...])` con el rango de `$this->rango()`.
- [ ] **Step 3:** Declarar ambas rutas y correr `php tools/routes.php lint` (debe salir sin conflictos ni handlers faltantes).
- [ ] **Step 4:** Commit: `git add _assets/controllers/compras.php routes/compras.php`.

### Task 8: Columna «Remisión», avisos y modal de remisiones sin factura

**Files:**
- Modify: `_assets/js/compras.js` (definición de columnas `COLS`, perfiles `captura` y `completa`, render), `views/compras/registro.html` (leyenda + botón), `_assets/css/compras.css` (solo si hace falta)

**Interfaces:**
- Consumes: `remision_estado`, `remision_id`, `remision_aviso` (Task 6), `routeUrl('compras.remision_archivo', {id})`, `routeUrl('compras.remisiones_sin_factura')` (Task 7).

- [ ] **Step 1:** Columna `remision` («Remisión»): `ligada` ⇒ icono/enlace al archivo (`target=_blank`) con `title` del BOL; `varias` ⇒ etiqueta amarilla «varias»; `ninguna` ⇒ vacío y, si `remision_aviso`, etiqueta roja «sin remisión»; `no_aplica`/`null` ⇒ vacío. Todo texto que venga de datos pasa por `escHtml`. Agregar la columna a los perfiles Captura y Completa.
- [ ] **Step 2:** Botón «Remisiones sin factura» en `registro.html` que hace `fetch(routeUrl('compras.remisiones_sin_factura') + rango)` y pinta una tabla simple en un modal Bootstrap (estación, fecha, BOL, enlace al archivo); sin datos ⇒ mensaje «Sin remisiones pendientes».
- [ ] **Step 3: Verificación:** compilar la sintaxis con `node --check _assets/js/compras.js`; el usuario prueba en navegador (no levantar servidor PHP): perfiles, filtros, scroll y sticky siguen igual; en noviembre se ven enlaces para Tesoro/Premier/AEMSA y MGC (tras Task 3 aplicado).
- [ ] **Step 4:** Commit: `git add _assets/js/compras.js views/compras/registro.html`.

### Task 9: Documentación y cierre

**Files:**
- Modify: `docs/compras_combustible_tecnica.html` (§17/§18: R3 ya con llaves por proveedor; MGC por RP y pedido; Petrotal pendiente), `docs/superpowers/specs/2026-12-01-compras-remisiones-r3-cruce-design.md` (quitar la mención al prefijo `02`/`029` de AEMSA)

- [ ] **Step 1:** Actualizar las dos secciones con la tabla medida de proveedores y el estado de cada fase.
- [ ] **Step 2:** Listar al usuario los archivos tocados por repo (regla de deploy manual: ApiER por SFTP + `deploy.sh`; PHP vía commit/pull) y los pasos que corre él: SQL de Task 1, `completar_mgc --aplicar` de Task 3.
- [ ] **Step 3:** Commit: `git add docs/compras_combustible_tecnica.html docs/superpowers/specs/2026-12-01-compras-remisiones-r3-cruce-design.md docs/superpowers/plans/2026-12-01-compras-remisiones-r3-cruce.md`.

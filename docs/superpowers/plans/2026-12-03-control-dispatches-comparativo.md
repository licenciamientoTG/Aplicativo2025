# Comparativo de facturación (corporativo vs estación) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pestaña "Comparativo" en `/income/control_dispatches` que genera, en segundo plano y vía ApiER, un Excel despacho por despacho con el estado de facturación en corporativo vs estación.

**Architecture:** App Django aislada `api/comparativo_facturacion/` en el ApiER (109). Un `manage.py` lanzado como proceso aparte consulta cada estación por `OPENQUERY` desde `192.168.0.6` con un pool de hilos, escribe un archivo temporal por estación, arma el `.xlsx` y deja `estado.json` en disco. PHP solo hace de intermediario (`curl`) y la pestaña consulta el avance cada pocos segundos.

**Tech Stack:** Python 3 / Django 5.2 / DRF / pyodbc / openpyxl (ApiER); PHP 8 + Twig + jQuery (AplicativoPhp). Tests: `python manage.py test api.comparativo_facturacion` y `php tests/ComparativoApiTest.php`.

**Spec:** `docs/superpowers/specs/2026-12-03-control-dispatches-comparativo-design.md`

## Global Constraints

- Solo lectura en BD (`SELECT` con `NOLOCK`); nada se escribe en SG12/TG ni en estaciones.
- Llave del despacho `(codgas, nrotrn)`; rango por `fchtrn`; filtro común `mto <> 0 AND tiptrn NOT IN (65, 74)`.
- Estación: `nrofac <> 0` en su `Despachos`; documento por `nro = nrofac AND codgas = codgas`. Corporativo: `nrofac <> 0` en `SG12.Despachos`; documento por `nro = nrofac AND codgas = gasfac`, con `t1.nrofac <> 0` **dentro del `ON`**.
- UUID: `satuid` del despacho si existe, si no el del documento; `CAST(... AS VARCHAR(36))` en SQL.
- Folio: `str(nro)[3:]` con serie por rango (Z 2100000000–2499999999, T 2000000000–2099999999, K 1900000000–1999999999, C 1100000000–1199999999, I 1700000000–1799999999, E 1300000000–1399999999); fuera de rango, el número tal cual.
- Fechas enteras SG12: `fch = (fecha - 1900-01-01).days + 1` (2026-11-01 → 46326).
- Estación se consulta solo por `OPENQUERY([<Servidor>], '<consulta>')` con comillas duplicadas y `[<BaseDatos>].dbo.Tabla`; consulta interna < 8,000 caracteres (la nuestra debe medir < 2,000).
- Hilos: `COMPARATIVO_HILOS` (por defecto 8); un solo trabajo a la vez; estado en disco con latido; `interrumpido` si el latido tiene más de 120 s; limpieza de trabajos a 7 días; Excel en `write_only`, hoja de detalle partida a 1,000,000 filas.
- Carpeta de trabajos del servidor: `/var/lib/apier/comparativo` (se crea una vez con `sudo`, dueño `www-data`). No usar `/tmp` (Apache tiene `PrivateTmp`).
- Interprete del proceso aparte: `COMPARATIVO_PYTHON` (por defecto `<BASE_DIR>/env/bin/python`); bajo mod_wsgi `sys.executable` no sirve.
- Archivos con CRLF en AplicativoPhp: editar sin reescribir fines de línea; no editar con `Set-Content`.
- El deploy del ApiER y la subida del Aplicativo los hace el usuario o yo **solo cuando lo pida**; esta fase termina con la lista de archivos tocados.

## Review Focus

1. Estación con error vs estación sin datos: el error debe llegar a *Avisos* y no confundirse con 0 filas (Task 6).
2. `nrofac = 0` unido por error al documento 0 del corporativo: no debe verse como facturado (Tasks 2 y 3).
3. Valores nulos (`satuid`, cliente, importe) y despachos que existen en un solo lado: no deben romper ni desaparecer (Task 2).
4. Dos peticiones de inicio a la vez: la segunda recibe 409 (Task 7).
5. `job_id` con caracteres raros o rango invertido / mayor a 92 días: se rechazan antes de tocar disco o red (Tasks 7 y 9).
6. Trabajo cuyo proceso murió (deploy, reinicio): el estado sale `interrumpido`, no queda "corriendo" para siempre (Task 4).

---

## File Structure

ApiER (`C:\Users\alejandro.martinez\Desktop\codigo\ApiER`, rama `master`):
- Create `api/comparativo_facturacion/__init__.py`, `apps.py` — registro de la app.
- Create `api/comparativo_facturacion/formatos.py` — folio, fechas y horas de SG12.
- Create `api/comparativo_facturacion/clasificar.py` — cruce y estados.
- Create `api/comparativo_facturacion/consultas.py` — SQL y lectura de corporativo/estación.
- Create `api/comparativo_facturacion/trabajo.py` — estado en disco, candado, limpieza.
- Create `api/comparativo_facturacion/excel.py` — arma el `.xlsx`.
- Create `api/comparativo_facturacion/ejecutor.py` — pool de hilos y orquestación.
- Create `api/comparativo_facturacion/views.py` — iniciar / estado / descargar.
- Create `api/comparativo_facturacion/management/commands/comparativo_facturacion.py`.
- Create `api/comparativo_facturacion/tests.py`.
- Modify `myproject/settings.py` (INSTALLED_APPS + 3 ajustes), `api/urls.py` (3 rutas).

AplicativoPhp:
- Create `_assets/classes/ComparativoApi.class.php` — validaciones y cliente HTTP del ApiER.
- Create `tests/ComparativoApiTest.php`.
- Create `_assets/js/income/ComparativoDespachos.js`.
- Modify `_assets/controllers/income.php` (3 acciones), `views/income/control_dispatches.html` (pestaña + `<script>`).

---

### Task 1: Esqueleto de la app y formatos de SG12

**Files:** Create `api/comparativo_facturacion/{__init__,apps,formatos}.py`, `tests.py`; Modify `myproject/settings.py`.

**Interfaces — Produces** (`formatos.py`):
- `folio(nro: int) -> str`
- `fch_a_fecha(fch: int) -> datetime.date`
- `fecha_a_fch(fecha: datetime.date) -> int`
- `hra_a_hhmm(hratrn: int) -> str`  (`32 → "00:32"`, `1405 → "14:05"`)

- [ ] **Step 1: Tests** en `tests.py` (clase `Formatos`): `folio(2100005341) == "Z 0005341"`, `folio(2000000123) == "T 0000123"`, `folio(1900049223) == "K 0049223"`, `folio(1100000001) == "C 0000001"`, `folio(1700105109) == "I 0105109"`, `folio(1300103534) == "E 0103534"`, `folio(2500000000) == "2500000000"`, `folio(123) == "123"`; `fecha_a_fch(date(2026,11,1)) == 46326`; `fch_a_fecha(46342) == date(2026,11,17)`; `hra_a_hhmm(32) == "00:32"`.
- [ ] **Step 2:** `python manage.py test api.comparativo_facturacion.tests.Formatos -v 2` → FALLA (módulo no existe).
- [ ] **Step 3:** Crear la app (`apps.py` con `name='api.comparativo_facturacion'`, `label='comparativo_facturacion'`, sin modelos, igual que `remisiones_correo`), registrarla en `INSTALLED_APPS` y agregar a `settings.py`: `COMPARATIVO_DIR` (env, por defecto `/var/lib/apier/comparativo`; en Windows `BASE_DIR/media/comparativo`), `COMPARATIVO_HILOS` (env, 8), `COMPARATIVO_PYTHON` (env, `BASE_DIR/env/bin/python` si existe, si no `sys.executable`). Implementar `formatos.py`.
- [ ] **Step 4:** Mismo comando → PASA. Además `python manage.py check` → sin errores.
- [ ] **Step 5: Commit** `feat(comparativo): app, ajustes y formatos de SG12` (solo los archivos de esta tarea).

---

### Task 2: Cruce y clasificación

**Files:** Create `api/comparativo_facturacion/clasificar.py`; Test `tests.py` (clase `Clasificar`).

**Interfaces — Consumes:** `formatos.folio`, `fch_a_fecha`, `hra_a_hhmm`.
**Produces** (`clasificar.py`):
- Constantes `ESTADOS = ('Facturado en ambos', 'Solo en estación', 'Solo en corporativo', 'Sin facturar')`, `EXISTE_EN = ('Ambos', 'Solo estación', 'Solo corporativo')`, `MODOS = ('facturado', 'no_facturado', 'todo')`.
- `unir(codgas: int, estacion: str, filas_est: list[dict], filas_corp: list[dict]) -> list[dict]` — filas de entrada con llaves `nrotrn, fchtrn, hratrn, producto, mto, nrofac, gasfac, satuid, doc_nro, doc_uuid, cliente` (la del corporativo puede omitir `fchtrn/hratrn`; la fecha y hora se toman de la estación y, si el despacho solo existe en corporativo, de la fila corporativa, que sí las trae). Devuelve filas con llaves `codgas, estacion, fecha (str ISO), hora, despacho, producto, importe_estacion, importe_corporativo, estado, existe_en, folio_estacion, uuid_estacion, cliente_estacion, folio_corporativo, uuid_corporativo, cliente_corporativo`, ordenadas por `(fecha, hora, despacho)`.
- `pasa_modo(estado: str, modo: str) -> bool`.

Reglas: facturado en un lado ⇔ `nrofac != 0` (aunque `doc_nro` venga 0 o `None`); UUID = `satuid` si no es vacío/`None`, si no `doc_uuid`; folio = `folio(nrofac)` si está facturado, si no `""`; nulos de cliente/UUID/importe salen como `""`/`0`; despacho presente en un solo lado → ese lado decide el estado y `existe_en` lo indica.

- [ ] **Step 1: Tests** (nombres y aserciones): `test_cuatro_estados` (4 pares con `nrofac` sí/no → los 4 estados), `test_nrofac_cero_con_doc_cero_no_es_facturado` (corp `nrofac=0, doc_nro=0` → `Sin facturar` y `folio_corporativo == ""`), `test_producto_se_conserva`, `test_uuid_prefiere_el_del_despacho`, `test_uuid_cae_al_del_documento`, `test_nulos_no_rompen`, `test_solo_en_estacion_existe_en` (despacho solo en estación facturado → `estado == 'Solo en estación'`, `existe_en == 'Solo estación'`), `test_solo_en_corporativo_sin_factura` (→ `Sin facturar`, `existe_en == 'Solo corporativo'`), `test_orden`, `test_modos` (`pasa_modo('Sin facturar','facturado') is False`; `pasa_modo('Solo en estación','facturado') is True`; `pasa_modo('Sin facturar','no_facturado') is True`; `todo` siempre `True`).
- [ ] **Step 2:** correr `python manage.py test api.comparativo_facturacion.tests.Clasificar` → FALLA.
- [ ] **Step 3:** Implementar `clasificar.py` con diccionarios por `nrotrn` (sin duplicar filas: si una llave se repite en un lado, gana la primera).
- [ ] **Step 4:** mismo comando → PASA.
- [ ] **Step 5: Commit** `feat(comparativo): cruce y clasificación de facturación`.

---

### Task 3: Consultas SQL y lectura de corporativo / estación

**Files:** Create `api/comparativo_facturacion/consultas.py`; Test `tests.py` (clase `Consultas`).

**Interfaces — Consumes:** `settings`/`api.db_connections.CONTROLGASTG_CONN_STR`, `api.modelos.estaciones_despachos.EstacionDespachos().estaciones()`.
**Produces** (`consultas.py`):
- `lista_estaciones(codgas: int = 0) -> list[dict]` (llaves `Servidor, BaseDatos, Codigo, Nombre`; `codgas=0` = todas; lanza `ValueError` si el filtro no existe).
- `sql_estacion(base_datos: str, codgas: int, fch_desde: int, fch_hasta: int) -> str` (consulta interna).
- `sql_corporativo(codgas: int, fch_desde: int, fch_hasta: int) -> str`.
- `envolver_openquery(servidor: str, inner: str) -> str` (duplica comillas).
- `traer_estacion(est: dict, fch_desde: int, fch_hasta: int) -> list[dict]` y `traer_corporativo(codgas: int, fch_desde: int, fch_hasta: int) -> list[dict]` — **lanzan la excepción** de `pyodbc`; no devuelven `[]` ante errores.
- `validar_nombre_sql(valor: str) -> str` — acepta `^[A-Za-z0-9_.\-]+$`, si no `ValueError` (se aplica a `Servidor` y `BaseDatos`).

Columnas de ambas consultas: `nrotrn, fchtrn, hratrn, producto (Productos.den), mto, nrofac, gasfac, satuid, doc_nro, doc_uuid, cliente`; el corporativo une `DocumentosC` con `t1.nrofac<>0 AND t1.nrofac=t3.nro AND t1.gasfac=t3.codgas`, la estación con `t1.nrofac<>0 AND t1.nrofac=t3.nro AND t1.codgas=t3.codgas`. La prueba de referencia ya funcionó así (6,950 filas en 0.2 s, Gemela Grande, 1–7 nov 2026).

- [ ] **Step 1: Tests:** `test_sql_estacion_guarda_nrofac_en_on` (la cadena contiene `t1.nrofac<>0 AND t1.nrofac=t3.nro`), `test_sql_corporativo_une_por_gasfac` (contiene `t1.gasfac=t3.codgas` y no `t1.codgas=t3.codgas` en el `JOIN`), `test_sql_corta` (`len(sql_estacion('SG12_41882020', 2, 46326, 46332)) < 2000`), `test_filtros_comunes` (ambas contienen `t1.mto<>0` y `NOT IN (65,74)`), `test_envolver_duplica_comillas`, `test_nombre_invalido_rechazado` (`validar_nombre_sql("x'; DROP")` lanza `ValueError`), `test_traer_propaga_errores` (con `unittest.mock.patch('pyodbc.connect', side_effect=pyodbc.Error('x'))` la llamada lanza `pyodbc.Error`), `test_traer_estacion_devuelve_diccionarios` (mock de cursor con `description` y `fetchall`).
- [ ] **Step 2:** correr `...tests.Consultas` → FALLA.
- [ ] **Step 3:** Implementar. Las conexiones usan `pyodbc.connect(CONTROLGASTG_CONN_STR, timeout=...)` y `with`, igual que el resto del ApiER, pero **sin** `try/except` que trague.
- [ ] **Step 4:** → PASA.
- [ ] **Step 5 (verificación real, solo lectura):** script de una línea `python manage.py shell -c "..."` que llame `traer_estacion` y `traer_corporativo` para Gemela Grande 46326–46332 y `unir`; esperado: **3,937 / 2,629 / 337 / 47** en los cuatro estados (si no cuadra, no seguir).
- [ ] **Step 6: Commit** `feat(comparativo): consultas por OPENQUERY y lectura corporativo/estación`.

---

### Task 4: Estado del trabajo en disco

**Files:** Create `api/comparativo_facturacion/trabajo.py`; Test `tests.py` (clase `Trabajo`, usa `tempfile`).

**Interfaces — Produces** (`trabajo.py`; `base` = carpeta de trabajos, por defecto `settings.COMPARATIVO_DIR`):
- `nuevo_job_id() -> str` (32 hex).
- `job_id_valido(job_id: str) -> bool` (`^[0-9a-f]{32}$`).
- `ruta_trabajo(job_id: str, base: str | None = None) -> pathlib.Path` (lanza `ValueError` si el id no es válido).
- `escribir_estado(job_id: str, datos: dict, base=None) -> None` (atómico: escribe `estado.tmp` y `os.replace`; agrega `latido` ISO).
- `leer_estado(job_id: str, base=None, ahora=None) -> dict | None` (`None` si no existe; si `estado == 'corriendo'` y el latido tiene > 120 s, devuelve `estado = 'interrumpido'`).
- `limpiar_viejos(base=None, dias: int = 7, ahora=None) -> int` (borra carpetas con `estado.json` más viejo; devuelve cuántas).
- `tomar_candado(base=None)` -> objeto con `.liberar()` o `None` si ya hay otro trabajo (con `fcntl.flock` no bloqueante en `<base>/activo.lock`; en Windows, sin `fcntl`, siempre concede).
- `hay_trabajo_activo(base=None) -> bool`.

- [ ] **Step 1: Tests:** `test_id_invalido_rechazado` (`ruta_trabajo('../x')` lanza `ValueError`), `test_estado_ida_y_vuelta`, `test_escritura_atomica` (no queda `estado.tmp`), `test_latido_viejo_es_interrumpido` (estado `corriendo` con latido de hace 3 min → `interrumpido`; de hace 10 s → `corriendo`), `test_listo_no_se_marca_interrumpido`, `test_limpiar_borra_solo_viejos`, `test_candado_exclusivo` (segundo `tomar_candado` devuelve `None`; tras `.liberar()` vuelve a conceder; omitir en Windows con `skipIf(os.name == 'nt')`).
- [ ] **Step 2:** correr `...tests.Trabajo` → FALLA.
- [ ] **Step 3:** Implementar.
- [ ] **Step 4:** → PASA.
- [ ] **Step 5: Commit** `feat(comparativo): estado en disco, candado y limpieza`.

---

### Task 5: Excel

**Files:** Create `api/comparativo_facturacion/excel.py`; Test `tests.py` (clase `Excel`).

**Interfaces — Consumes:** claves de fila de `clasificar.unir`; `ESTADOS`.
**Produces:** `escribir_excel(ruta: str, archivos_jsonl: list[str], avisos: list[dict], max_filas: int = 1_000_000) -> dict` — lee cada `.jsonl` (una fila de detalle por línea) y escribe con `openpyxl.Workbook(write_only=True)`: hoja **Resumen** (`Estación, Estado, Despachos, Importe`, una fila por estación × estado con datos), hoja **Detalle** (partida en `Detalle 2`, … al llegar a `max_filas`), hoja **Avisos** (`Código, Estación, Mensaje`; siempre existe). Encabezados del detalle, en este orden: `Estación, Fecha, Hora, Despacho, Producto, Importe estación, Importe corporativo, Estado, Existe en, Folio estación, UUID estación, Cliente estación, Folio corporativo, UUID corporativo, Cliente corporativo`. Devuelve `{estado: {'despachos': n, 'importe': x}}` agregado sobre todas las estaciones (para el resumen en pantalla).

- [ ] **Step 1: Tests:** `test_hojas_y_encabezados` (abre con `openpyxl.load_workbook(read_only=True)`; hojas `Resumen`, `Detalle`, `Avisos`; fila 1 del detalle igual al orden anterior), `test_conteos_resumen` (2 estaciones, 3 filas → totales y devuelto), `test_parte_el_detalle` (con `max_filas=2` y 5 filas hay `Detalle` y `Detalle 2` y `Detalle 3`), `test_avisos_se_escriben`, `test_sin_filas` (aún crea las tres hojas).
- [ ] **Step 2:** correr `...tests.Excel` → FALLA.
- [ ] **Step 3:** Implementar leyendo línea por línea (no cargar todo en memoria).
- [ ] **Step 4:** → PASA.
- [ ] **Step 5: Commit** `feat(comparativo): generación del Excel`.

---

### Task 6: Ejecutor y comando

**Files:** Create `api/comparativo_facturacion/ejecutor.py`, `management/commands/comparativo_facturacion.py` (+ `__init__.py` de `management/` y `commands/`); Test `tests.py` (clase `Ejecutor`).

**Interfaces — Consumes:** Tasks 2–5.
**Produces** (`ejecutor.py`):
- `correr_trabajo(job_id: str, base: str | None = None, hilos: int | None = None, lista_estaciones=consultas.lista_estaciones, traer_est=consultas.traer_estacion, traer_corp=consultas.traer_corporativo) -> str` — lee `params` (`from`, `until` ISO; `codgas`; `modo`) de `estado.json`, procesa cada estación en un pool de hilos (`hilos` o `settings.COMPARATIVO_HILOS`), por estación: `traer_*` → `unir` → filtra con `pasa_modo` → escribe `est_<codgas>.jsonl`; actualiza `hechas/total` y latido tras cada estación; una excepción en una estación se guarda en `avisos` (`{codgas, estacion, mensaje}`) **sin detener las demás**; al final llama `escribir_excel` a `<job>/resultado.xlsx`, guarda `resumen` y marca `listo`; si **todas** fallaron marca `error`. Devuelve el estado final.
- `arrancar(job_id: str, base: str | None = None, tomar_candado=trabajo.tomar_candado, **kw) -> int` — limpia viejos, toma el candado y llama `correr_trabajo`; devuelve el código de salida (0 listo, 1 error, 2 ocupado).
- Comando `manage.py comparativo_facturacion --job <id>` (lo usa la vista) y modo manual `--desde AAAA-MM-DD --hasta AAAA-MM-DD [--estacion N] [--modo facturado|no_facturado|todo] [--salida CARPETA]` que crea el trabajo y lo corre en primer plano (para pruebas locales). Siempre: `limpiar_viejos` y `tomar_candado` al empezar (el comando es el único que toma el candado; la vista solo consulta `hay_trabajo_activo`). Si el candado ya está tomado (dos inicios casi simultáneos), el comando marca su propio trabajo como `error` con el mensaje `Hay otro trabajo en curso` y termina con código 2.

- [ ] **Step 1: Tests** (con funciones falsas inyectadas, sin red): `test_estacion_con_error_va_a_avisos_y_el_resto_sigue` (3 estaciones, una lanza `RuntimeError('timeout')` → `avisos` con ese mensaje, `estado == 'listo'`, `hechas == total == 3`), `test_estacion_sin_datos_no_es_aviso` (traer devuelve `[]` → sin aviso), `test_todas_fallan_es_error`, `test_modo_no_facturado_filtra`, `test_resultado_xlsx_existe_y_resumen`, `test_candado_ocupado_marca_error` (con `tomar_candado` falso devolviendo `None`), `test_respeta_hilos` (con `hilos=1` no hay ejecución concurrente: el falso registra el máximo de llamadas simultáneas).
- [ ] **Step 2:** correr `...tests.Ejecutor` → FALLA.
- [ ] **Step 3:** Implementar. Fechas a enteros con `formatos.fecha_a_fch`; nombre de estación = `est['Nombre']`.
- [ ] **Step 4:** → PASA.
- [ ] **Step 5 (verificación real, solo lectura):** `python manage.py comparativo_facturacion --desde 2026-11-01 --hasta 2026-11-07 --estacion 2 --modo todo --salida <carpeta temporal>`; abrir el `.xlsx`: hoja Resumen con 3,937 / 2,629 / 337 / 47. Luego un día con **todas** las estaciones: anotar duración, errores en *Avisos* y uso de memoria.
- [ ] **Step 6: Commit** `feat(comparativo): ejecutor en hilos y comando manage.py`.

---

### Task 7: Endpoints HTTP

**Files:** Create `api/comparativo_facturacion/views.py`; Modify `api/urls.py`; Test `tests.py` (clase `Vistas`, con `rest_framework.test.APIRequestFactory`/`APIClient`, `override_settings(COMPARATIVO_DIR=<tmp>)`).

**Interfaces — Produces** (rutas bajo `/api/`):
- `POST comparativo/iniciar/` — cuerpo `from`, `until` (`AAAA-MM-DD`), `codgas` (entero ≥ 0), `modo` (de `MODOS`). Valida (rango invertido o > 92 días → 400 con `detail`); si `hay_trabajo_activo()` → **409** `{detail, job_id_activo}`; si no, crea carpeta y `estado.json` (`estado: 'en_cola'`, `params`), lanza `subprocess.Popen([COMPARATIVO_PYTHON, 'manage.py', 'comparativo_facturacion', '--job', job_id], cwd=BASE_DIR, start_new_session=True, stdout/stderr → <job>/proceso.log)` y responde **202** `{job_id}`.
- `GET comparativo/estado/<job_id>/` — `{estado, hechas, total, errores (lista de avisos), resumen, params}`; id inválido → 400; inexistente → 404.
- `GET comparativo/descargar/<job_id>/` — `FileResponse` del `.xlsx` con `Content-Disposition: attachment; filename="comparativo_<desde>_<hasta>.xlsx"`; si no está `listo` → 409; id inválido → 400.
- La vista de inicio recibe el lanzamiento como dependencia sustituible (`lanzar=_lanzar_proceso`) para probarla sin ejecutar nada.

- [ ] **Step 1: Tests:** `test_iniciar_valida` (fecha mala, `until < from`, 93 días, modo desconocido, `codgas=-1` → 400), `test_iniciar_crea_y_lanza` (con `lanzar` falso: 202, existe `estado.json` con `en_cola`), `test_segundo_inicio_da_409` (candado tomado), `test_estado_id_invalido_400`, `test_estado_inexistente_404`, `test_descargar_no_listo_409`, `test_descargar_listo_envia_xlsx`.
- [ ] **Step 2:** correr `...tests.Vistas` → FALLA.
- [ ] **Step 3:** Implementar y registrar las 3 rutas en `api/urls.py` junto a las de `TG_php`.
- [ ] **Step 4:** → PASA; `python manage.py check` limpio; suite completa `python manage.py test api.comparativo_facturacion` verde.
- [ ] **Step 5: Commit** `feat(comparativo): endpoints iniciar, estado y descargar`.

---

### Task 8: Cliente PHP y validaciones

**Files:** Create `_assets/classes/ComparativoApi.class.php`, `tests/ComparativoApiTest.php`.

**Interfaces — Produces** (`ComparativoApi`, métodos estáticos):
- `validarParametros(array $post): ?array` → `['from' => 'AAAA-MM-DD', 'until' => ..., 'codgas' => int, 'modo' => string]` o `null` si es inválido (fechas reales, `until >= from`, máximo **92 días**, `codgas` entero ≥ 0, `modo` ∈ `facturado|no_facturado|todo`).
- `jobIdValido(string $id): bool` (`/^[0-9a-f]{32}$/`).
- `llamar(string $metodo, string $ruta, array $datos = [], int $timeout = 30): array` → `['status' => int, 'body' => string]` por `curl` a `http://192.168.0.109:82/api/comparativo/<ruta>` (conexión 5 s); sin excepciones: un fallo de red da `status 0`.
- `const URL_BASE = 'http://192.168.0.109:82/api/comparativo/'`.

- [ ] **Step 1: Test** (estilo `tests/DespachosSqlTest.php`, función `check()`): fechas válidas ok; `2026-02-30` → `null`; `until < from` → `null`; rango de 93 días → `null` y de 92 → ok; `codgas` `'-1'`, `'abc'`, `'1.5'` → `null`; modo `'x'` → `null`; `jobIdValido('../etc')` falso y `jobIdValido(str_repeat('a', 32))` verdadero.
- [ ] **Step 2:** `php tests/ComparativoApiTest.php` → FALLA.
- [ ] **Step 3:** Implementar la clase (autoload por `_assets/classes/<Clase>.class.php`).
- [ ] **Step 4:** → todas las pruebas `ok`; `php -l` limpio.
- [ ] **Step 5: Commit** `feat(comparativo): validaciones y cliente HTTP del ApiER`.

---

### Task 9: Acciones del controlador, pestaña y JS

**Files:** Modify `_assets/controllers/income.php`, `views/income/control_dispatches.html`; Create `_assets/js/income/ComparativoDespachos.js`.

**Interfaces — Consumes:** `ComparativoApi`; `$this->gasolinerasModel->get_active_stations()` (lista `stations` ya disponible en la vista).
**Produces** (métodos de `Income`, mismo estilo legacy `/income/<método>` que las demás acciones de Control de Despachos):
- `comparativo_iniciar(): void` (POST) — `ComparativoApi::validarParametros($_POST)`; inválido → 400 JSON `{error}`; si no, `llamar('POST', 'iniciar/', …)` y reenvía status y cuerpo.
- `comparativo_estado(): void` (GET `job_id`) — `jobIdValido` o 400; reenvía el estado.
- `comparativo_descargar(): void` (GET `job_id`) — valida y entrega el `.xlsx` con las cabeceras del ApiER (`curl` con `timeout 300`); si el ApiER no responde 200, devuelve el mensaje y el código.
- Pestaña **Comparativo** (después de "Diario - Estaciones"): inputs `from2`, `until2`, `codgas2` (lista de estaciones + "Todas" con valor 0), `modo2` (Facturado / No facturado / Todo), botón `comparativo_generar`; zona de avance (barra), botón `comparativo_descargar`, tabla de resumen por estado y lista de errores por estación. `ComparativoDespachos.js` expone `iniciarComparativo()`, consulta `comparativo_estado` cada 3 s hasta `listo|error|interrumpido`, deshabilita el botón mientras corre (y muestra el mensaje del 409 si ya hay un trabajo) y usa los mismos estilos de la pestaña Diario - Estaciones.

- [ ] **Step 1:** Implementar las 3 acciones reutilizando `ComparativoApi` (sin construir URLs con datos del usuario más allá del `job_id` validado). `php -l _assets/controllers/income.php`.
- [ ] **Step 2:** Agregar la pestaña (botón en el `nav-tabs` y `tab-pane`) y el `<script src>` del nuevo JS, cuidando los fines de línea CRLF. Verificar que el `id` de la pestaña no colisione con los existentes.
- [ ] **Step 3:** Implementar `ComparativoDespachos.js`; `node --check _assets/js/income/ComparativoDespachos.js`.
- [ ] **Step 4 (verificación local, sin levantar el servidor PHP — lo hace el usuario):** pedir al usuario abrir `/income/control_dispatches` con el ApiER local corriendo y ejecutar: una estación / una semana (resumen igual a 3,937 / 2,629 / 337 / 47, Excel descargable); dos clics seguidos (409 visible); rango de 93 días (rechazo). Anotar resultado.
- [ ] **Step 5: Commit** `feat(comparativo): pestaña Comparativo en Control de Despachos`.

---

### Task 10: Preparación del servidor y entrega

**Files:** ninguno de código; resultado: lista de entrega.

- [ ] **Step 1:** Push del ApiER a `master` (origen `ApiER2`). **Pedir confirmación puntual antes** (regla del usuario sobre deploy).
- [ ] **Step 2 (en el 109, con SSH autorizado, tras la mejora de hardware de esta noche):** verificar que `apache2`, los cron de `/etc/cron.d/apier_*` y `/swagger/` están bien después del reinicio; crear una vez `sudo mkdir -p /var/lib/apier/comparativo && sudo chown www-data:www-data /var/lib/apier/comparativo && sudo chmod 2775 ...`; correr `./deploy.sh`.
- [ ] **Step 3 (humo en el 109):** `curl` a `iniciar/` con una estación y un día, consultar `estado/` hasta `listo`, descargar el `.xlsx`; repetir el inicio mientras corre → 409; ejecutar **un deploy en medio de un trabajo** y comprobar que el proceso sobrevive o el estado queda `interrumpido` (si el proceso muere con `reload`, activar el plan B: cron de `www-data` cada minuto con `flock`, descrito en el diseño).
- [ ] **Step 4:** Entregar al usuario "Para subir al servidor": (a) ApiER — archivos tocados y qué cambió (listar los de *File Structure*), el `sudo` de una sola vez; (b) AplicativoPhp — archivos tocados, que él sube por GitHub y **después** del ApiER; (c) recordatorio de que nada está en producción hasta que él lo confirme.
- [ ] **Step 5:** Actualizar la memoria del proyecto (`comparativo-facturacion-control-despachos.md` + línea en `MEMORY.md`) con estado y pendientes.

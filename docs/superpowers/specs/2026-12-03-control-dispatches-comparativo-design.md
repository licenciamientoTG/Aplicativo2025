# Pestaña "Comparativo" en /income/control_dispatches — diseño (v3)

Fecha: 2026-12-03 · Estado: para aprobación · Tamaño: proyecto
v2: rehecho tras revisar el ApiER (código y servidor 192.168.0.109) y probar la consulta real.
v3: decisión del usuario (2026-12-03): **se construye en el ApiER del 109**; esta noche se amplían sus características (RAM a 16 GB; disco por revisar). Se estudió montar una API nueva en el 192.168.0.3 (Windows/IIS); queda como alternativa futura, ver "Alternativas".

## Intención

Quien concilia necesita saber, despacho por despacho, qué dice el **corporativo** (SG12) y qué dice **la estación** (su SQL Server local) sobre la facturación. El caso que más importa: un despacho **facturado en la estación pero no en el corporativo**. Hoy solo hay conteos por día (`sp_comparacion_despachos_facturados` y los endpoints `estacion_despachos_*_porcentaje` del ApiER, llamados desde `administration.php`), sin detalle ni importes.

Evidencia (Gemela Grande, 1–7 nov 2026, 6,950 despachos presentes en ambos lados):

| Facturado en estación | Facturado en corporativo | Despachos |
|---|---|---|
| Sí | Sí | 3,937 |
| **Sí** | **No** | **2,629** |
| No | Sí | 337 |
| No | No | 47 |

## Qué se pidió

Pestaña **Comparativo** después de "Diario - Estaciones": rango de fechas, una estación o todas, modo **Facturado / No facturado / Todo**. Resultado en **Excel** (no cards), con **UUID, folio de la estación y cliente** en el detalle. Las consultas corren en el **ApiER (Python) como trabajo en segundo plano con varios hilos**. Se desarrolla en local, se sube con commit/push y el servidor lo baja con `deploy.sh`.

## Metas

- Excel con una fila por despacho y el estado de facturación de cada lado.
- Funciona con todas las estaciones y rangos largos sin que el navegador ni IIS esperen la consulta completa.
- Los números coinciden con Diario y Diario - Estaciones para el mismo despacho.

## No metas

- No escribe nada en ninguna base (solo `SELECT` con `NOLOCK`).
- No toca las pestañas ni las consultas existentes, ni los endpoints de conteo del ApiER.
- Sin gráficas ni cards de detalle; en pantalla solo avance y un resumen corto.

## Anti-metas

Que corporativo y estación calculen "facturado" con reglas distintas a las de las pestañas actuales y el Comparativo las contradiga.

## Definiciones

- **Llave del despacho:** `(codgas, nrotrn)`. **Rango:** `fchtrn` del despacho (como la pestaña Diario). Filtro común: `mto <> 0 AND tiptrn NOT IN (65, 74)`.
- **Facturado en estación:** `nrofac <> 0` en `Despachos` de la base de la estación. Folio, UUID y cliente de su `DocumentosC` (`nro = nrofac AND codgas = codgas`) y `Clientes`.
- **Facturado en corporativo:** `nrofac <> 0` en `SG12.Despachos`. Folio, UUID y cliente de `SG12.DocumentosC` unido por **`nro = nrofac AND codgas = gasfac`** (estación que factura; 0 = corporativo) **con la condición `nrofac <> 0` dentro del `ON`**. Con `codgas` los despachos de crédito y débito quedan sin factura; sin la condición, un `nrofac = 0` se une al documento 0 y parece facturado (se vio en la prueba).
- **UUID:** `satuid` del despacho si existe, si no el del documento (regla de `dispatchesCte`). Se convierte con `CAST(... AS VARCHAR(36))` en la consulta.
- **Folio con serie:** igual que `DespachosSql::folio()`: `2100005341 → "Z 0005341"` (serie por rango: Z 2.1–2.499 mil millones, T 2.0–2.099, K 1.9–1.999, C 1.1–1.199, I 1.7–1.799, E 1.3–1.399; el resto va tal cual). Se formatea en Python, no en SQL.
- **Estado:** (1) facturado en ambos, (2) **solo en estación**, (3) solo en corporativo, (4) sin facturar en ninguno, (5) el despacho existe en un solo lado.
- **Modo:** *Facturado* = 1, 2, 3; *No facturado* = 4; *Todo* = todos. El 5 aparece en *Todo* y en *Facturado* si está facturado donde existe.

## Cómo trabaja hoy el ApiER (lo que se reutiliza)

- **Nunca se conecta directo a las estaciones.** Toda conexión `pyodbc` va a `192.168.0.6` (`CONTROLGASTG_CONN_STR`, usuario `cguser`) y a cada estación se llega con `SELECT * FROM OPENQUERY([<Servidor>], '<consulta>')`, con comillas duplicadas y el nombre de la base antepuesto (`[<BaseDatos>].dbo.Tabla`).
- **Lista de estaciones:** `EstacionDespachos().estaciones()` (`TG.dbo.Estaciones` + `Gasolineras`; excluye códigos 0, 4 y 20).
- **Paralelismo:** `ThreadPoolExecutor(max_workers=40)` por estación dentro de la petición; las peticiones pueden durar hasta 30 min (`Timeout 1800` de Apache). Hoy los métodos **tragan los errores y devuelven `[]`**, así que una estación caída se ve igual que una sin datos. Para el Comparativo eso no sirve: hay que distinguirlas.
- **Trabajos largos:** cron de `www-data` con `flock` y `timeout`, comandos `manage.py` en apps (`api/remisiones_correo/...`), log en `/var/log/apier/`, archivos de candado.
- **Deploy:** commit+push a `master` (origin ApiER2) y, en el 109, `cd /var/www/html/ApiER && ./deploy.sh` (`git pull --ff-only`, `manage.py check`, `systemctl reload apache2`, prueba `/swagger/`; rollback `git reset --hard $(cat .deploy_anterior)`). Se niega si el servidor tiene cambios sin commit. Se entra por SSH con `desarrollador`; la contraseña se lee de `ApiER/.vscode/sftp.json` (ignorado por git), no se copia a otro lado.

## Prueba hecha (solo lectura)

La consulta de la estación **vía `OPENQUERY` desde `192.168.0.6`**, para Gemela Grande del 1 al 7 de nov, devolvió **6,950 filas en 0.2 s** (la conexión directa tardó 2.6 s) y la clasificación coincide exactamente con la tabla de arriba. La consulta interna mide ~520 caracteres (límite de `OPENQUERY`: 8,000), así que hay margen; los campos con formato (folio, fecha) se resuelven en Python para no inflarla.

## Restricciones del servidor 109 (hoy y tras la mejora de esta noche)

- 4 CPU y 3.9 GB de RAM con ~1.7 GB libres; un proceso de Apache ya usa ~700 MB.
- `apire_app` (mod_wsgi, puerto 82) corre con **un proceso de daemon** y los hilos por defecto. Como el trabajo corre en un proceso aparte, el daemon solo atiende las llamadas cortas (iniciar, estado, descargar) y **no hace falta tocar la configuración de Apache**.
- **Mejora acordada:** RAM a 16 GB esta noche (la VM se reinicia). El disco (`/` al 84 %, 10 GB libres) se revisa aparte; la limpieza a 7 días y los Excel pequeños lo cuidan mientras tanto. Con 16 GB el tope de hilos pasa a ser configurable (por defecto 8) y se permite 1 trabajo a la vez (configurable).
- `/var/www/html/ApiER` pertenece a `desarrollador` y `www-data` **no puede escribir** ahí; la carpeta `media/` no existe; Apache tiene **`PrivateTmp=yes`**, así que `/tmp` es privado del servicio. `/var/log/apier` sí es escribible por `www-data`.

## Dónde se construye (decisión) y alternativas

- **Elegido: ApiER en el 109**, como app Django aislada (`api/comparativo_facturacion/`) con su propio comando y su lógica separada de las vistas existentes. Motivo: el deploy y el acceso ya están probados (`deploy.sh`, SSH), los patrones de `OPENQUERY`/`flock`/`manage.py` ya existen y es lo más rápido de entregar. Al aislarla, moverla a otro servidor después es copiar la carpeta.
- **Alternativa futura:** API propia (`ApiTareas`) en el 192.168.0.3 (Windows, 16 CPU, Python 3.12 y waitress ya instalados, escuchando en `127.0.0.1` y llamada por PHP; IIS delante solo con ARR). Descartada por ahora por costo de montar infraestructura nueva.

## Enfoque elegido y alternativas

1. Todo en PHP: no aguanta todas las estaciones y rangos largos. Descartado.
2. **Trabajo en segundo plano en el ApiER (elegido):** PHP lanza el trabajo, consulta el avance y descarga el `.xlsx`.
3. Mixta (PHP para chicos, Python para grandes): dos lógicas que pueden dar números distintos. Descartado.

## Diseño

### ApiER

- **App nueva** `api/comparativo_facturacion/` con su comando `manage.py` (misma estructura que `remisiones_correo`) y registrada en `INSTALLED_APPS`. Las rutas se agregan en `api/urls.py`.
- **Endpoints:**
  - `POST` inicio (`from`, `until`, `codgas`, `modo`): valida, crea `job_id` (UUID), lanza el trabajo y responde `{job_id}`. Si ya hay un trabajo corriendo, responde que está ocupado (un trabajo a la vez por la RAM).
  - `GET` estado: `{estado: corriendo|listo|error|interrumpido, hechas, total, errores_por_estacion, resumen}`.
  - `GET` descarga del `.xlsx` cuando está listo.
- **Cómo corre el trabajo:** la vista lanza `env/bin/python manage.py comparativo_facturacion --job <id>` como proceso aparte (`Popen`, sesión nueva), no como hilo. Así sobrevive al `reload` del deploy (a verificar en la prueba) y no ocupa el único daemon. Alternativa si el proceso muere con el deploy: la vista solo escribe la solicitud y un cron de `www-data` cada minuto la toma con `flock`, como `ciclo_remisiones`.
- **Dentro del trabajo:** pool de hilos **acotado (propuesta: 8, configurable)**, no 40. Cada tarea hace, para una estación, la consulta al corporativo y la de la estación por `OPENQUERY`, cruza por la llave, clasifica y escribe sus filas en un archivo temporal por estación. Al final arma el `.xlsx` leyendo esos archivos en modo `write_only` de `openpyxl` (no se guarda todo en memoria). Si el detalle pasa de ~1,000,000 filas se reparte en varias hojas.
- **Errores por estación:** una estación que falla (conexión, timeout, servidor vinculado caído) se registra en `errores_por_estacion` y en la hoja *Avisos* con el motivo, sin tumbar el resto. No se reutilizan los métodos existentes porque tragan los errores.
- **Estado en disco:** `estado.json` (escritura atómica, con latido cada pocos segundos; si el latido tiene más de 2 minutos, el estado se muestra como `interrumpido`) y `resultado.xlsx` en `/var/lib/apier/comparativo/<job_id>/`. La carpeta se crea **una sola vez** en el servidor con `sudo` y dueño `www-data`. El propio comando borra trabajos de más de 7 días.
- **Excel:** hojas *Resumen* (estación × estado: despachos e importe), *Detalle* y *Avisos*. Columnas del detalle: estación, fecha, hora, despacho, producto, importe estación, importe corporativo, estado, y por cada lado **folio, UUID y cliente**.

### Aplicativo PHP

- Pestaña **Comparativo** en `views/income/control_dispatches.html`: fechas, estación (misma lista que las otras pestañas, con "Todas"), modo, botón **Generar**, barra de avance, botón **Descargar Excel**, resumen corto por estado y lista de estaciones con error.
- Tres acciones en `income.php` (iniciar, estado, descarga). PHP llama al ApiER por `curl` a `http://192.168.0.109:82/api/...` (como `administration.php`), valida fechas y estación con `controlDispatchesFilters()` y reenvía el archivo; el navegador nunca habla directo con el ApiER.
- Permiso: el mismo de `control_dispatches`. JS en `_assets/js/income/ControlDispaches.js`: iniciar, consultar el estado cada pocos segundos, mostrar avance y errores.

## Flujo de trabajo y entrega

1. Se desarrolla en local, en `ApiER` y en `AplicativoPhp`, y se prueba en local contra `192.168.0.6` (solo lectura) con una estación y una semana.
2. Commit y push del ApiER a `master`; **el deploy lo hago por SSH solo cuando el usuario lo pida**, con confirmación de la acción: `./deploy.sh` y la creación única de `/var/lib/apier/comparativo`.
3. El Aplicativo lo sube el usuario por GitHub (pull en 192.168.0.3). Orden: primero el ApiER, después el Aplicativo (si no, la pestaña llamaría a endpoints que todavía no existen).
4. Al terminar se entrega la lista de archivos tocados y qué cambió en cada uno, y los pasos que corre el usuario aparte.

## Riesgos

1. **El trabajo muere con el deploy.** Mitigación: proceso aparte + estado `interrumpido`; plan B con cron.
2. **Carga sobre `192.168.0.6` y las estaciones** por los hilos: tope de 8 hilos, `NOLOCK`, solo lectura.
3. **RAM del 109:** archivos temporales por estación y Excel en modo `write_only`; un solo trabajo a la vez.
4. **Excel muy grande** (muchos días y todas las estaciones): varias hojas; si aún es pesado, se ofrece CSV.
5. **Disco** (`/` al 84 %, 10 GB libres): limpieza a 7 días.

## Pruebas

- Una estación, una semana: las cifras del Excel igualan la tabla de arriba y las pestañas Diario / Diario - Estaciones.
- Todas las estaciones, un día y luego un mes: termina, el avance sube, una estación apagada aparece en *Avisos* sin tumbar el resto.
- *Facturado* y *No facturado* son subconjuntos consistentes de *Todo*.
- Deploy en medio de un trabajo: queda `interrumpido` o termina, y no deja el candado atorado.
- Folio en Python contra `DespachosSql::folio()` con casos de cada serie.

## Decisiones que quedan al constructor

Nombres exactos de rutas y endpoints; si el proceso aparte o el cron según la prueba de deploy; estilo del Excel; número final de hilos.

## Mis decisiones (no confirmadas por el usuario)

- Estado 5 (despacho solo en un lado) e importe de ambos lados en el detalle.
- Hoja *Avisos* y tope de 8 hilos; un solo trabajo a la vez.
- Carpeta `/var/lib/apier/comparativo` (una vez, con `sudo`) en lugar de `/tmp` o dentro del repo, por `PrivateTmp` y permisos.
- Estado en disco con latido; limpieza a 7 días.
- Consultas por `OPENQUERY` como el resto del ApiER, no conexión directa.

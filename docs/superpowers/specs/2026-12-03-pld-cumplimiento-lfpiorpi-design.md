# Cumplimiento LFPIORPI — expedientes de clientes débito (diseño)

Fecha: 2026-12-03 · Estado: **pendiente de aprobación** · Fase 1 de 2

## 1. Intención y por qué

La autoridad (SAT/UIF, LFPIORPI art. 17 fr. II inciso b) exige a TotalGas, por vender y abonar saldo a tarjetas prepagadas (clientes "débito"), lo siguiente cuando un cliente hace un **anticipo (abono de recursos) igual o mayor a 645 UMA por operación** ($75,664.95 con la UMA 2026 de $117.31):

1. **Identificar** al cliente: integrar un expediente único con sus datos y documentos (Reglas de Carácter General, art. 12, Anexos 3 y 4, texto del DOF 07/08/2026).
2. **Avisar** al SAT a más tardar el día 17 del mes siguiente (o informe en cero si no hubo).
3. Verificar y actualizar los expedientes **al menos una vez al año** (art. 21 de las Reglas).

Hoy no existe nada en el sistema para esto. El usuario necesita, **cada mes**, ver qué clientes cayeron en el criterio, saber si ya tienen expediente, subirles los documentos que falten, y que el sistema le avise cuando un expediente cumpla un año para actualizarlo, conservando el historial de lo anterior.

Este documento cubre la **fase 1: control de expedientes**. La fase 2 (generar el archivo/plantilla del aviso para el portal SPPLD) queda fuera de este diseño.

## 2. Metas, no metas y anti-metas

**Metas**
- Vista mensual: clientes débito con al menos una operación ≥ umbral en el mes elegido.
- Expediente por cliente (por RFC), creado una sola vez y reutilizado los meses siguientes.
- Lista de documentos requerida según tipo de persona, con estado por documento (falta / vigente / por actualizar).
- Alerta cuando un documento o el expediente cumple 12 meses, y cuando la identificación está vencida.
- Historial completo: al reemplazar un documento el anterior se conserva, con quién lo subió, cuándo y por qué.
- Menú en Administración llamado **"Cumplimiento LFPIORPI"**, protegido por un permiso nuevo.

**No metas (fase 1)**
- Generar el aviso para el SPPLD (fase 2).
- Clasificación de riesgo por cliente (la reforma la exige desde el 1-mar-2027): solo se deja un campo reservado.
- Consulta de listas UIF / personas políticamente expuestas.
- Clientes extranjeros (Anexos 5, 6) y fideicomisos (Anexo 8): se marcan "otro" y se gestionan fuera.
- Lectura automática (OCR) de los documentos, correos de alerta, WhatsApp.
- Alta en el SPPLD, manual de políticas internas, capacitación (obligaciones de la empresa, no del cliente).

**Anti-metas**
- Que la pantalla muestre "cumplido" cuando falta algo. Un expediente solo es "Completo" si están todos los documentos requeridos, vigentes y sin vencer.
- Borrar documentos. Nada se borra físicamente; se da de baja y queda en el historial.
- Que cualquier sesión vea los documentos: INE, CURP y domicilios son datos personales.

## 3. Restricciones y hechos del sistema

- Los clientes débito están en `SG12.dbo.Clientes` (`tipval = 4 AND codest <> -1`, 4,826 hoy). Todos tienen RFC (2,807 de 12 caracteres = morales; 2,015 de 13 = físicas). Un RFC genérico no se excluye: se marca `rfc_generico` (hay que identificarlo). Solo se excluyen los `codcli` de prueba 402300001 y 402300002.
- Un mismo cliente puede tener varias cuentas (varios `codcli`, por ejemplo "HUMO Z" y "HUMO D"). El expediente es **por RFC**, no por `codcli`.
- Anticipos: misma regla que la foto diaria (`DebitClientsCierreModel`): `SG12.DocumentosC` + `Documentos`, `mtoiva > 0`, `codprd` fuera de (1,2,3,-64,179,180,181,192,193), `mto > 100`, `flgcon <> 141`, monto = `mtoori + mtoiva` / 100. La **operación** es el documento (`codgas`, `tip`, `nro`), no el total diario: la foto (`debit_clients_cierre`) solo guarda la suma por día y arranca el 10-nov-2026, así que no sirve como fuente.
- Hay trabajo previo de agosto 2026 sobre este mismo tema ("PLD Prepago", `docs/sql/pld_1_verificacion_facturas_debito.sql`, `pld_2_mapeo_movimientos_debito_2021_2026.sql`, `pld_3_tarjetas_debito_activas.sql`). La consulta 1 ya extrae cada anticipo con el mismo criterio y trae el **UUID fiscal** (`DocumentosC.satuid`); se reutiliza como identificador de la operación en la vista y, en la fase 2, en el aviso. La consulta 3 (tarjetas físicas activas) quedó con pendientes y no se usa en esta fase.
- `fch` de ControlGas = días desde 1900-01-01 + 1 (`dateToInt()`).
- Permisos: tabla `TG.dbo.tg_permissions` (id máximo hoy: 117; el nuevo sería 118, se confirma al insertarlo). El sidebar usa `authorized(id)`; las rutas declaran `permission:`. El menú Administración está dentro de `authorized(7)`.
- Rutas explícitas en `routes/administration.php` (un archivo por controlador); links con `url('nombre')`.
- Archivos: las facturas recibidas ya viven en la NAS `\\192.168.0.15\FacturasProveedores\combustible\<proveedor>\…` (la clase `AttachmentsPath` escribe con `.tmp` + rename y resuelve rutas). La identidad de IIS (`IIS APPPOOL\TG_PHP`, que sale a la red como la cuenta de equipo `TOTALGAS\SERVIDORAPLICAC$`) escribe ahí por pertenecer al grupo AD `NAS_Facturas_IIS`. Medido el 2026-12-03 (solo lectura): `combustible` y `prueba` tienen herencia cortada y permisos solo para ese grupo y tres usuarios administradores. **La raíz `FacturasProveedores` todavía tiene "Todos: Control total"** (la fase 5 del plan de la NAS, que lo quita, sigue pendiente), por eso los documentos personales no pueden ir sueltos en la raíz ni heredar de ella.
- En la NAS aparte de `FacturasProveedores` existen otros recursos compartidos (por ejemplo `Juridico`); no se usan en este diseño.
- Sin framework de pruebas: las pruebas son scripts `tests/*Test.php` ejecutables con `php`.
- Escritura en BD de producción requiere autorización explícita del usuario por cada script.

## 4. Enfoques considerados

| | A. Metadatos en BD `TG`, archivos en la NAS, en una carpeta propia (**elegido por el usuario**) | B. Datos y archivos en BD `TG` (`varbinary(max)`) | C. Extender la tabla Clientes de ControlGas |
|---|---|---|---|
| Qué es | Tablas nuevas en `TG` con la ruta, hash y tamaño; el archivo va a la NAS, en su propio recurso compartido `\\192.168.0.15\ClientesPLD` | Todo dentro de la BD | Columnas/tablas dentro de `SG12` |
| A favor | Mismo esquema que ya usan las facturas recibidas (misma NAS, mismo grupo de IIS, escritura atómica `.tmp` + rename); la BD no crece | Un solo respaldo; sin permisos de carpeta | Cerca del dato del cliente |
| En contra | Hay que crear la carpeta con permisos restringidos; si la NAS no responde no se puede subir ni ver (no se guarda en otro lado) | La BD crece (cada INE ~1 MB) | `SG12` es de ControlGas: no se debe escribir ahí |
| Decisión | **Elegido** (el usuario pidió usar la NAS como las facturas) | Descartado | Descartado |

Para la vista mensual: calcularla **en vivo** desde `SG12` en cada consulta (una corrida de noviembre completo tardó segundos) en vez de guardar una tabla mensual. Más simple y siempre al día; si algún día pesa, se agrega un cache.

## 5. Diseño

### 5.1 Menú y permiso
- Nuevo elemento en el sidebar de ADMINISTRACIÓN: **"Cumplimiento LFPIORPI"**, visible solo con `authorized(<id nuevo>)`.
- Un permiso nuevo: `read` / `Administración` / "Cumplimiento LFPIORPI - Ver". Por ahora ese mismo permiso cubre ver y subir/reemplazar documentos (el usuario pidió "un permiso para verlo por ahora"). Separar lectura de edición queda para después.
- Script `docs/sql/pld_cumplimiento_permisos.sql` en el formato de `compras_permisos.sql`. El usuario asigna el permiso a los roles.

### 5.2 Vista mensual (pantalla principal)

```
Cumplimiento LFPIORPI · Clientes débito          Mes: [ nov 2026 ▾ ]   UMA $117.31 · Umbral $75,664.95
Aviso al SAT a más tardar el 17-dic-2026

 [19 clientes en el criterio] [11 sin expediente] [5 incompletos] [3 por actualizar]
 [Todos] [Sin expediente] [Incompletos] [Por actualizar] [Completos]        Buscar RFC / nombre

 Cliente (RFC)              Cuentas  Ops ≥ umbral  Mayor operación  Estado expediente      Acción
 RUNNER LINE (TRA…)             1        3          $1,700,000       ● Completo             Ver
 HUMO CONSTRUCCIONES (HCE…)     2        1            $200,000       ● Incompleto (3/6)     Subir documentos
 TRANSQUIMICA (TBI…)            1        1            $200,000       ● Por actualizar 14 m  Actualizar
 …                                                                  (fila expandible: cada operación: fecha, estación, folio, UUID, monto, cuenta)
```

- Selector de mes; por omisión el último mes cerrado. Un mes sin operaciones ≥ umbral muestra "Informe en cero".
- Una fila por RFC (cuentas consolidadas); se expande para ver cada operación (fecha, estación, folio, monto, `codcli`).
- Tarjetas-resumen que también funcionan como filtro.
- Opción para ver todos los expedientes existentes, aunque ese mes no hayan tenido operaciones (para vigilar vencimientos).

### 5.3 Expediente del cliente (modal o página)
- Encabezado: RFC, razón social, tipo de persona (física / moral / moral de derecho público / otro), riesgo (reservado, vacío).
- Datos del representante (personas morales): nombre completo, RFC o CURP, fecha de nacimiento, identificación (tipo, autoridad que la emite, número) y actividad o giro. Domicilio y correo se leen de `Clientes`, solo lectura.
- **Lista de documentos requeridos** según tipo, cada uno con estado, fecha de carga, quién lo subió y botones Ver, Reemplazar e Historial:
  - Persona moral (Anexo 4): acta constitutiva con su inscripción · cédula fiscal / constancia de situación fiscal · comprobante de domicilio (máx. 3 meses de emisión; también sirve la constancia de situación fiscal) · poderes del representante (si no están en el acta) · identificación oficial del representante · constancia de beneficiario controlador firmada.
  - Persona física (Anexo 3): identificación oficial · CURP o cédula fiscal · comprobante de domicilio (si la identificación no lo trae o no coincide) · constancia de beneficiario controlador firmada.
  - Persona moral de derecho público (Anexo 4 Bis): identificación del servidor público, documento de sus facultades o nombramiento, comprobante de domicilio, cédula fiscal.
- Historial por documento: versiones anteriores con fecha, usuario y motivo del reemplazo; descargables, nunca borradas.

### 5.4 Reglas de estado y alertas
- **Falta**: documento requerido sin versión vigente.
- **Por actualizar**: la versión vigente se subió hace 12 meses o más (art. 21: verificación anual). Para el comprobante de domicilio no se exige actualizarlo cada año: solo registrar su fecha de emisión; si el cliente cae otra vez en el criterio y está de más de 3 meses, se muestra un aviso informativo.
- **Identificación vencida**: se captura la fecha de vencimiento; es válida si está vigente o venció hace menos de 2 años (regla del Anexo).
- **Completo**: todos los documentos requeridos presentes, ninguno en "Por actualizar" ni identificación vencida.
- El expediente se hereda: si el cliente ya está "Completo", el mes siguiente aparece en la vista sin pedir nada.
- El aviso de actualización aparece en la columna de estado, en la tarjeta "Por actualizar" y en la vista de todos los expedientes. No se envía correo en esta fase.

### 5.5 Datos (esquema nuevo en `TG`)
- `pld_expedientes`: id, rfc (único), razon_social, tipo_persona, riesgo (NULL, reservado), representante_* (nombre, rfc_curp, fecha_nacimiento, id_tipo, id_autoridad, id_numero, id_vencimiento), actividad, creado_por / creado_at, actualizado_at.
- `pld_doc_tipos` (catálogo): codigo, nombre, aplica_a (física / moral / derecho público), obligatorio, regla de vigencia (anual / máx. 3 meses de emisión / vencimiento propio).
- `pld_documentos`: id, expediente_id, tipo_codigo, ruta_nas (ruta lógica relativa a la raíz de `ClientesPLD\`, como `<RFC>\<tipo>\<fecha>_<sha8>.<ext>`; nunca el nombre original en la ruta), nombre_archivo (el original, solo para mostrar), mime_type, tamano, sha256, fecha_emision, fecha_vencimiento, subido_por, subido_at, vigente (bit), reemplazado_at, reemplazado_por, motivo_reemplazo.
- `pld_uma`: vigente_desde, valor (2025-02-01 → 113.14; 2026-02-01 → 117.31). El umbral de un mes = 645 × UMA vigente al mes.
- `pld_bitacora`: quién, cuándo, qué (alta de expediente, carga, reemplazo, baja, edición de datos).
- Reemplazar = marcar el anterior `vigente = 0` y registrar la fecha, el usuario y el motivo; insertar el nuevo. No hay DELETE.

### 5.6 Código
- Controlador: métodos nuevos en `Administration` (`_assets/controllers/administration.php`) y sus rutas en `routes/administration.php`, todas con el permiso nuevo. Las descargas de archivos van por el controlador, nunca por una ruta pública.
- Modelo `PldExpedientesModel` (consultas a `SG12` de solo lectura + CRUD en `TG`).
- Clase de lógica pura `PldCumplimiento` (umbral por UMA, consolidación por RFC, estado del expediente) con `tests/PldCumplimientoTest.php`.
- Vista Twig `views/administration/pld_cumplimiento.html` + parciales de modal para el expediente (patrón de modales por vista parcial); JS en `_assets/js/`.
- Subida: PDF, JPG, PNG; máximo 10 MB; extensión y MIME validados; se guarda el hash. Si hay token CSRF en el patrón de las subidas existentes, se usa.
- Almacenamiento en la NAS: clase nueva `PldArchivos` con su propia raíz `\\192.168.0.15\ClientesPLD\` (reutiliza `AttachmentsPath::guardarSubido` para la escritura atómica y valida que la ruta no se salga de la raíz, sin segmentos `..`). Estructura `<RFC>\<tipo_doc>\`. La descarga la sirve el controlador (lee con `fopen`, porque `is_readable()` da falso negativo en UNC con la identidad de IIS), verifica el hash, y registra en la bitácora. **Si la NAS no responde, no se guarda en ninguna otra carpeta**: la subida falla con un mensaje claro (a diferencia de las facturas, que sí tienen respaldo local, aquí no se esparcen datos personales por el servidor).
- **Ubicación decidida por el usuario (2026-12-03): recurso compartido propio `\\192.168.0.15\ClientesPLD`, no dentro de `FacturasProveedores`.** El usuario ya lo creó (en la lista de recursos aparece como `CLientesPLD`; Windows no distingue mayúsculas). Estructura dentro: `<RFC>\<tipo_doc>\`. Pendientes de permisos, que se resuelven fuera del código: (a) la cuenta de equipo `TOTALGAS\SERVIDORAPLICAC$` (por el grupo `NAS_Facturas_IIS` o uno nuevo) necesita **modificar** en el recurso, igual que en `combustible`, para que IIS pueda escribir y leer; (b) el usuario administrador y quien construya necesitan acceso para probar; (c) nadie más, sin "Todos". El 2026-12-03 la cuenta del usuario recibe "Acceso denegado" al abrirlo (todavía sin permisos asignados). Hasta que (a) esté probado con una escritura real desde IIS, el módulo no se pone en uso. Raíz configurable en una sola constante de `PldArchivos`.
- Todo el HTML dinámico se escapa (`escHtml`), como en el módulo de arqueo.

## 6. Qué decidió el usuario y qué decidí yo

**Decidió el usuario:** operaciones por anticipo (no suma mensual); fase 1 solo control de expedientes; vive en Administración con el título "Cumplimiento LFPIORPI" y un permiso para verlo; expediente reutilizable mes a mes; alerta a 1 año; historial de versiones.

**Decidió el usuario (2026-12-03, después de la revisión):** sin carga masiva inicial; los documentos se guardan en la NAS como las facturas recibidas.

**Decidió el usuario:** los documentos van en el recurso `\\192.168.0.15\ClientesPLD`, no en `FacturasProveedores`.

**Mis decisiones (a revisar):** sin respaldo local si la NAS cae; expediente por RFC con cuentas consolidadas; vista calculada en vivo; un solo permiso; "operación" = documento de anticipo; comparación `≥` umbral; RFC genérico no se excluye, se marca `rfc_generico` (solo se excluyen `codcli` 402300001 y 402300002); no exigir actualización anual del comprobante de domicilio; sin correos.

### 6.1 Decisiones tomadas tras la revisión del constructor (mías, a revisar)

- **El reloj de 12 meses cuenta desde la fecha de subida, por documento.** Reemplazar un documento reinicia el reloj solo de ese documento; "Por actualizar" aparece cuando cualquiera de los vigentes cumple 12 meses. La fecha de emisión se guarda aparte, como dato (importa para el comprobante de domicilio y la identificación).
- **Tipos "derecho público" y "otro":** el RFC solo propone física o moral (12 o 13 caracteres). Quien crea el expediente puede cambiar el tipo (derecho público, otro, extranjero). Los marcados "otro" aparecen en la vista con el estado **"Gestionado fuera"**, se cuentan aparte en las tarjetas y no entran en el filtro "Completos".
- **Los datos del representante cuentan para "Completo"** en personas morales (nombre, RFC o CURP, fecha de nacimiento, tipo, autoridad y número de identificación). Si faltan, el expediente es "Incompleto" aunque estén todos los documentos.
- **Sin cifrado de columna** (igual que el resto del sistema). Sí se registra en la bitácora cada **descarga o consulta** de un documento, además de altas, cargas, reemplazos, bajas y ediciones.
- **Varias cuentas por RFC:** la razón social mostrada es la de la cuenta con la operación más reciente del mes (decisión del constructor si hay un criterio mejor).

## 7. Riesgos y pendientes de confirmar fuera del sistema

- **Definición de "operación".** Se toma cada documento de anticipo. Si el usuario deposita varias veces el mismo día o una factura agrupa varios abonos, convendría confirmar con legal / la autoridad si se suman. Hoy hay 19 clientes en noviembre por operación y 67 por suma mensual.
- Confirmar con compliance que el esquema débito de TotalGas es "comercialización de tarjetas prepagadas" y que la empresa ya está dada de alta en el SPPLD, con representante y manual de políticas (90 días tras el alta).
- Las reglas se reformaron (DOF 07/08/2026, en vigor el 30-nov-2026); la clasificación de riesgo obliga desde el 1-mar-2027. El catálogo de documentos debe poder ajustarse sin tocar código (por eso `pld_doc_tipos` es tabla).
- La UMA cambia cada febrero (DOF en enero): hay que insertar el valor nuevo en `pld_uma`; si falta, la pantalla debe avisarlo, no calcular con el valor viejo en silencio.

## 8. Lo que queda al constructor

Nombres exactos de rutas, columnas y estilos; formato del modal; detalle de la consulta de operaciones y su rendimiento (índices de `fch`); orden y paginación; textos de la interfaz; el script SQL de tablas y semillas (catálogo de documentos y UMA), que se entrega para que el usuario lo corra y no se ejecuta sin su autorización.

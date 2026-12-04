# Ligue guardado remisión ↔ factura (compras de combustible)

Fecha: 2026-12-03 · Estado: construido, pendiente de despliegue y prueba en navegador · Módulo: `/compras/registro` (permisos 112 ver, 113 editar)
Plan: `docs/superpowers/plans/2026-12-03-compras-ligue-remisiones.md`

## Intención y por qué

Hasta ahora el ligue entre una remisión leída del correo (`TG.dbo.compras_remisiones`) y su factura (`TG.dbo.FacturasRecibidas`)
se **calculaba cada vez que se abría la pantalla** (`ComprasRegistroModel::conRemisiones()` con `ComprasRemisionCruce`) y no se guardaba.
Se guarda para:

1. **Ver qué remisiones no se están leyendo o no se están ligando bien** (antes solo se veían las «leídas sin factura»).
2. **Velocidad**: la pantalla deja de cruzar miles de renglones en cada carga.
3. **Que el ligue automático sea estable**: nunca toca lo ya ligado, y el usuario puede corregir a mano uno mal ligado.
4. Que el ligue se intente **solo**, sin que nadie abra la pantalla, y solo desde una fecha de corte (lo anterior es basura que quizá nunca ligue).

La llave guardada es el **UUID de la factura** (`FacturasRecibidas.UUID`, único, llave de negocio usada en el resto del sistema).

## Metas

- Guardar el ligue con su origen (qué regla o si fue manual), quién y cuándo.
- Un proceso programado que liga lo pendiente cada ~15 min usando las reglas ya probadas de `ComprasRemisionCruce`.
- Ligue / cambio / desligue manual desde la pantalla (permiso 113), con auditoría en `compras_audit_log`.
- Un panel que muestre lo que no ligó, separado por causa.

## No metas

- Ligar Petrotal automáticamente (no tiene llave; sigue «no aplica» hasta R2b; sí se puede ligar a mano).
- Pasar las reglas a Python / ligar dentro del lector de ApiER (descartado, ver Enfoques).
- Validar litros, montos o producto entre remisión y factura.
- Reprocesar remisiones anteriores a la fecha de corte.

## Anti-metas (sería un fracaso aunque «funcione»)

- Que el proceso automático pise un ligue manual o quite/cambie uno existente (solo **agrega** enlaces).
- Que un par quitado a mano vuelva a ligarse solo.
- Que la pantalla muestre un ligue distinto al guardado.
- Que un enlace débil (solo pedido o BOL candidato del correo) se agregue a una remisión que otra factura ya reclama con llave exacta.

## Restricciones

- Los scripts SQL los corre el usuario. Las reglas del cruce viven en una sola implementación (`ComprasRemisionCruce`, PHP).
- El script corre como tarea programada en 192.168.0.3 (`sya_*`, `C:\php\php.exe cron\...php`). La ruta HTTP no sirve para cron porque `index.php` exige sesión.
- Windows/CRLF: no editar archivos con PowerShell `Set-Content` (mojibake).

## Enfoques considerados

| | Qué es | A favor | En contra |
|---|---|---|---|
| **A (elegido)** | Script PHP programado cada ~15 min con `ComprasRemisionCruce` | Una sola implementación de las reglas, ya con pruebas; sin tocar ApiER | El ligue tarda hasta 15 min (irrelevante: remisión y factura llegan con días de diferencia) |
| B | Pasar las reglas a Python y ligar dentro del lector de ApiER | Inmediato al leer | Dos copias de las reglas que ya cambiaron dos veces esta semana |
| C | Ligar al abrir la pantalla | Lo más fácil | Un GET que escribe en BD; depende de que alguien abra la pantalla |

## Diseño

### Datos (`docs/sql/compras_ligue_remisiones_2026-12-03.sql`, lo corre el usuario)

**Cambio respecto a la primera versión del diseño:** el ligue no va en `compras_remisiones.UuidFactura` (1 remisión → 1 factura). La
corrida en seco con datos reales (21–30 nov) mostró que **una pipa se factura en dos facturas con el mismo BOL** (33 casos: Tesoro 30,
AEMSA 2…). Por eso es una tabla de enlaces muchos a muchos. `UuidFactura` y `Nrotrn` de `compras_remisiones` quedan sin uso.

`TG.dbo.compras_remision_factura` (PK `RemisionId, UuidFactura`; índice por `UuidFactura`):

| Columna | Uso |
|---|---|
| `RemisionId` BIGINT | `compras_remisiones.Id` |
| `UuidFactura` VARCHAR(50) | `FacturasRecibidas.UUID` tal como está guardado (los de Premier vienen en minúsculas) |
| `Origen` VARCHAR(20) | Automático: `exacta`, `rp`, `rp_bol`, `candidato`, `pedido`. Manual: `manual`. **`quitada`** = un usuario quitó este par y no debe volver a ligarse |
| `LigadoPor`, `LigadoEn` | `ligue-auto` o el nombre del usuario; cuándo |

`compras_remisiones.LigaMarca` VARCHAR(20): marca de la remisión **sin enlaces**: `varias` (más de una candidata), `disputada` (dos facturas
la reclaman solo con llave débil), `manual_sin` (un usuario la descartó: no es de ninguna factura). `varias` y `disputada` las reintenta el
proceso en cada corrida; `manual_sin` bloquea al automático.

### Reglas del planeador (`ComprasLigue::planear`, clase pura con `tests/ComprasLigueTest.php`)

- Solo **agrega** enlaces; nunca quita ni cambia. Una factura que un usuario tocó (algún enlace manual o algún par quitado) y una remisión ligada a mano o descartada no reciben nada automático, hasta que la factura se «devuelva al automático».
- Para cada factura (tipo I de combustible), candidatas = remisiones de su estación (más las del mismo RP si es MGC) con correo en
  `[fecha − 7 d, fecha + 21 d]`; las ya ligadas a esa factura cuentan en el cruce (una libre con otro BOL no se agrega: no se adivina).
  Un par `quitada` ni se liga ni cuenta como candidata de esa factura.
- **Llaves fuertes** (`exacta`, `rp`, `rp_bol`) pueden compartir una remisión entre varias facturas. **Llaves débiles** (`pedido`, `candidato`)
  nunca comparten ni se agregan a una remisión que ya tiene enlaces; si dos facturas la reclaman solo con llave débil → `disputada`.
- Si una factura tiene varias candidatas con BOL distinto → no se liga y las candidatas se marcan `varias`.

### Proceso automático (`cron/ligar_remisiones.php`)

`php cron\ligar_remisiones.php [--aplicar] [--desde=AAAA-MM-DD] [--hasta=AAAA-MM-DD]`. Sin `--aplicar` solo imprime (en seco). `--desde`
default `ComprasLigueModel::DESDE = '2026-11-21'` (el día que el lector empezó a funcionar). Candado (`flock` en el directorio temporal): si hay
otra corrida sale con código 2; sin el SQL sale con 1. Los INSERT llevan sus guardas (si entre la lectura y la escritura alguien ligó a mano, no se pisa).
Tras escribir, retira las marcas `varias`/`disputada` que ya no aplican.

### Pantalla

- `ComprasRegistroModel::conRemisiones()` lee los enlaces guardados (`ComprasLigueModel::ligadasPorUuid`); mientras el SQL no exista cae al
  cálculo anterior. Una factura muestra la carta porte (o lo ligado a mano) como principal; la ambigüedad («varias candidatas») ya no se ve en la
  fila: se ve en el panel.
- Con permiso 113 y el SQL corrido, cada fila trae un botón: **selector** con las remisiones de la estación en la ventana (o todas las estaciones y
  ±45 días), más lo que la factura ya tiene ligado aunque caiga fuera: marcar = ligar a mano, desmarcar = quitar (el par queda bloqueado; solo se quita lo que el selector mostró), «Devolver al automático» borra lo manual y lo quitado de esa factura. Guardar es todo o nada.
- El botón «Remisiones sin factura» pasó a **«Remisiones por ligar»**: remisiones desde `DESDE` sin factura, con chips por causa (leída sin factura,
  varias candidatas, disputada, por revisar, sin leer, otro documento, descartada). «Otro documento» y «descartada» vienen ocultas (son ~300 tiras,
  capturas e incrementos que nunca ligan). Con permiso 113 se puede **descartar** una remisión o quitar el descarte.
- Toda escritura manual se audita en `compras_audit_log` (`LIGAR`, `DESLIGAR`, `AUTO` por factura; `DESCARTAR`, `QUITAR_DESCARTE` por remisión).

### Orden de despliegue

1. El usuario corre el SQL. 2. Subir el código (la pantalla sigue calculando mientras no haya enlaces guardados; el panel cae al cálculo viejo si el SQL no corrió).
3. `php cron\ligar_remisiones.php` en seco y revisar. 4. `--aplicar` (relleno inicial desde `DESDE`). 5. Crear la tarea `sya_ligar_remisiones` cada 15 min. 6. Probar en navegador.

## Resultado medido (corrida en seco real, 21–30 nov, tablas temporales)

Facturas con enlace: Tesoro 122, MGC 116, Premier 42, AEMSA 31 (la pantalla antigua mostraba 124/124/43/31). Las ~11 menos son facturas que el
cálculo antiguo ligaba por **pedido o candidato** a una remisión que otra factura ya reclama con RP/BOL exacto (otra pipa del mismo pedido): ahora
quedan «sin remisión», que es lo correcto. Una remisión disputada de verdad. Segunda corrida: 0 enlaces nuevos (idempotente).

## Calls míos que el usuario debe revisar

1. Fecha de corte `2026-11-21` (inicio real del lector) en vez del 01-nov que usa el aviso.
2. **Enlaces muchos a muchos** (tabla nueva) en lugar de `UuidFactura` único: lo exigen los datos (una pipa, dos facturas).
3. Llaves débiles nunca comparten ni se agregan a una remisión ya ligada; dos facturas solo con llave débil → ninguna se liga.
4. Una factura con ligue automático previo solo recibe remisiones **adicionales**; si el lector mejora y el cruce apuntaría a otra, no cambia solo (se corrige a mano).
5. Desligar bloquea el **par** remisión–factura, no la remisión (la remisión puede ligar a otra factura). «Descartar» sí bloquea la remisión completa.
6. Frecuencia cada 15 minutos, sin correo de alerta en la primera versión (solo log y panel). Por default mira como máximo 90 días atrás (`--desde` explícito para rellenos).
7. Una factura tocada por un usuario queda bloqueada para el automático (aunque solo haya desmarcado una remisión): hay que «devolverla al automático» para que reciba más.
8. Desde el panel no se puede «ligar a una factura»: se liga desde la fila de la factura (el panel solo descarta / quita el descarte).

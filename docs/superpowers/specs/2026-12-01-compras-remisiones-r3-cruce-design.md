# Compras: R3 — cruce remisión ↔ factura (diseño aprobado 2026-12-01)

Continúa `2026-11-05-compras-remisiones-correo-design.md` (§5.3 cruce, fase R3). Estado previo: R1 (descarga) y R2a (lectura de BOL y tipo) ya corren en ApiER; `compras_remisiones` tiene ~485 archivos leídos.

## Intención y por qué
Quitar la captura manual de remisiones en `/compras/registro`: cada factura debe mostrar su remisión (BOL, placas, transportista, enlace al archivo) y avisar cuando falta una de las dos. El cruce depende de que la factura y la remisión compartan un identificador; este análisis midió cuál sirve por proveedor.

## Hallazgos (medidos 2026-12-01, facturas de combustible desde 2026-11-21, 518)
| Proveedor | Facturas | `FacturasRecibidas.Remision` | Ligan por BOL (misma estación) |
|---|---|---|---|
| Tesoro | 172 | BOL limpio (`451320629`) | 136 (79 %) |
| Premier | 63 | `RP-1270427` | 44 (70 %) |
| AEMSA | 34 | folio del BOL | 32 (94 %) |
| MGC | 178 | **vacío siempre** (el extractor lo deja vacío a propósito) | — |
| Petrotal | 71 | permiso `H/22730/COM/2019` (no es BOL) | 0 |

MGC (caso real, Puertecito 30/11): la carta porte Pemex trae Embarque `388529` (= BOL del asunto), Pedido `56667` y en Observaciones el **RP** `RP-617-65750-30/11/2026-860042`. La factura MGC trae el mismo RP en el PDF («No. ORDEN» y debajo del importe en letra; 39 de 40 PDF recientes) y el pedido como `NoOrden` en la addenda del XML (96 %). `pm:NREMISION` (RP) solo viene en 22 % de los XML, por eso el RP se lee del PDF y el XML es respaldo. El BOL/embarque no aparece en la factura.
Cruce de prueba por pedido (MGC, últimos 6 días): 41 de 86 facturas con remisión leída; las cartas porte leídas traen pedido en 234 de 292.

## Metas / no metas
- Meta: ligar remisión ↔ factura para Tesoro, Premier, AEMSA (por BOL) y MGC (por RP, luego pedido + fecha); mostrarlo en `/compras/registro` con avisos.
- No meta: Petrotal (necesita estación + fecha + litros, depende de R2b); comparar contra el BOL capturado en ControlGas (segunda etapa, requiere OPENQUERY); litros confiables (R2b).
- Anti-meta: que un dato de la remisión pise lo capturado a mano; ligar cuando hay más de una candidata.

## Enfoques considerados
- **A (elegido): cruce al abrir el registro**, en `ComprasRegistroModel`, sin escribir el vínculo. Simple, nada se desactualiza si se corrige un BOL.
- B: job que guarda `UuidFactura` en `compras_remisiones`. Descartado por ahora (otro proceso que mantener); las columnas `UuidFactura`/`Nrotrn` quedan para cuando haga falta.

## Diseño
1. **Normalización de llave** (una sola clase PHP, `ComprasRemisionCruce`): BOL = solo dígitos (`RP-1270652` ⇒ `1270652`); no se quita ningún prefijo de AEMSA (medido: liga 94 % sin quitarlo). MGC compara el RP como TAD + fecha + consecutivo, **ignorando el segmento del medio** (el OCR lo lee mal: `68750` por `65750`).
2. **Reglas**: misma estación; 1 sola candidata → liga; varias → `por_revisar`, no se liga; ninguna y pasados N días de la descarga → aviso «factura sin remisión» (N pendiente con Abastos); remisión sin factura → aviso «remisión sin factura». Datos de la remisión solo rellenan campos vacíos.
3. **Lector de facturas MGC (ApiER, `extract_with_profile_mcg`)**: `Remision` = RP leído del PDF (respaldo `pm:NREMISION` del XML, sin el sufijo «EMITIDA POR …»); nuevo campo `NoPedido` = `NoOrden` del XML. Backfill de históricas con `backfill_faltantes.py`.
4. **Lector de remisiones (`api/remisiones_correo/lector.py`)**: extraer el RP de Observaciones de la carta porte y guardar `Pedido` y `RemisionRp` en columnas propias (hoy el pedido solo vive en `CamposJson`).
5. **Cambios de BD (los corre el usuario)**:
   - `ALTER TABLE TG.dbo.FacturasRecibidas ADD NoPedido VARCHAR(30) NULL;`
   - `ALTER TABLE TG.dbo.compras_remisiones ADD Pedido VARCHAR(30) NULL, RemisionRp VARCHAR(60) NULL;` + índices por `Pedido` y `RemisionRp`.
6. **Registro**: columna «Remisión» (BOL, placas, transportista, enlace al archivo) y los avisos; ruta de descarga del archivo con permiso 112.

## Lo que decide quien construya
Nombre exacto de columnas/índices, formato visual de avisos, estrategia de backfill por lotes, pruebas (con casos reales: Puertecito 30/11 `388529` / pedido `56667` / RP `…860042`).

## Pendientes con Abastos
N días para «factura sin remisión»; confirmar si hay remisiones que no pasan por el grupo `remisiones@`.

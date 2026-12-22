# /pld: pestañas de avisos (réplica del Excel) — aprobado 2026-12-21

## Para qué
Sustituir el "Tablero PLD Prepago 2026" (Excel) por datos en vivo de ControlGas, sin sus errores
de captura (columna "Mes" distinta a la fecha, suma mensual como criterio).

## Enfoques
1. **En vivo desde ControlGas (elegido):** sin recaptura; los totales cuadran entre pestañas.
2. Subir el Excel: conserva sus errores y exige cargarlo cada vez.

## Pestañas
| Pestaña | Buscador | Contenido |
|---|---|---|
| Expedientes | mes + Buscar | Pantalla previa |
| Avisos | año + Buscar | Razón social × cliente × Ene–Dic: depósito (con IVA); rojo si el mes tiene una operación >= umbral |
| Eventos por mes | año | Igual, con número de movimientos |
| Control de avisos | año | Un renglón por razón social, cliente y mes con aviso; captura de envío, acuse, folio y observaciones |
| Detalle CFDI | mes + Buscar | Cada anticipo del mes |

## Reglas
- Aviso **por operación**, importe **sin IVA** >= 645 UMA del mes.
- Razón social = empresa de la estación que emitió el anticipo.
- Cliente = RFC (sin RFC válido, la cuenta).
- Estatus: Presentado (hay acuse), Enviado - falta acuse (hay fecha de envío), Pendiente.
- Forma de cobro: fuera, sin fuente identificada.
- Captura en `TG.dbo.pld_avisos_control` (`docs/sql/pld_avisos_control.sql`, lo corre el usuario
  o se autoriza). Sin la tabla, la pestaña funciona en solo lectura.

## Fuera de alcance
XML del aviso SPPLD, carga del Excel, exportación.

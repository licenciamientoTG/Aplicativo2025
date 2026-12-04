# Aviso SAT de tarjetas prepagadas (TPP): campos requeridos vs. lo que tenemos

Análisis del 2026-12-04 para la **fase 2** del módulo Cumplimiento LFPIORPI (generar el XML del aviso).
Fuente: portal SPPLD, página de [Tarjetas de Prepago y Cupones](https://sppld.sat.gob.mx/pld/interiores/tarjetas_prepagadas.html).

- Formato vigente **hasta el 31-may-2027**: `tpp.xsd` (copia en `docs/pld/sat/tpp.xsd`), ejemplo `docs/pld/sat/ejemplo_tpp.xml`,
  instructivo `https://www.pld.hacienda.gob.mx/work/models/PLD/documentos/instructivos/instructivo_tpp.xlsx`.
- **Desde el 1-jun-2027** cambia a `tpp2.xsd` / `instructivo_tpp2.xlsx` (reforma DOF 24/09/2026). El generador debe soportar ambos.
- El aviso se presenta en el portal SPPLD como **archivo XML** validado contra el XSD. El informe en cero tiene su propia plantilla Excel.
- Namespace: `http://www.uif.shcp.gob.mx/recepcion/tpp`. Fechas `AAAAMMDD`, monto `\d{1,14}\.\d{2}`, textos en MAYÚSCULAS sin acentos.

## Estructura

```
archivo > informe (mes_reportado AAAAMM, sujeto_obligado{clave_sujeto_obligado=RFC de TotalGas, clave_actividad=TPP})
  > aviso* (0 si es informe en cero)
      referencia_aviso (1-14 A-Z0-9), prioridad (1 normal), alerta{tipo_alerta catálogo UIF}
      persona_aviso (la persona del aviso; una por persona): tipo_persona{fisica|moral|fideicomiso}, tipo_domicilio, telefono
      dueno_beneficiario* (opcional)
      detalle_operaciones > datos_operacion+ { fecha_operacion, codigo_postal (SEPOMEX), tipo_operacion (catálogo),
                                                cantidad (tarjetas/cupones), datos_liquidacion+ { fecha_pago, instrumento_monetario (catálogo),
                                                moneda (catálogo), monto_operacion } }
```

Supuesto a confirmar: **un aviso por cliente (RFC) y mes**, con una `datos_operacion` por cada operación ≥ umbral (el ejemplo oficial trae varias operaciones en un aviso).

## Cobertura

| Campo XML | ¿Lo tenemos? | Nota |
|---|---|---|
| `mes_reportado` | Sí | El mes de la pantalla. |
| `clave_sujeto_obligado` | Falta configurarlo | RFC de quien realiza la actividad. Ojo: ¿qué razón social de TotalGas está dada de alta en SPPLD? |
| `clave_actividad` | Constante | `TPP` |
| `referencia_aviso` | Se genera | Ej. `PLD` + AAMM + consecutivo (máx. 14). |
| `prioridad` | Constante | `1` (24 h con operaciones = `2`, otro caso). |
| `tipo_alerta` | **Falta catálogo** | Código del catálogo UIF para el aviso normal por umbral. |
| `persona_moral.denominacion_razon`, `rfc` | Sí | Del expediente / cliente. |
| `persona_moral.fecha_constitucion` | **No** | Instructivo la marca obligatoria. Habría que capturarla (viene en el acta). |
| `pais_nacionalidad` | **No** | Se puede asumir MX para nacionales; falta campo para extranjeros. |
| `giro_mercantil` / `actividad_economica` | **Parcial** | Tenemos texto libre; el SAT pide código de 7 dígitos del catálogo UIF. |
| `representante_apoderado` (moral) | **Parcial** | Tenemos nombre en un solo campo (hay que separar nombre / apellido paterno / materno), fecha de nacimiento y RFC o CURP (un solo campo; separar por longitud). |
| `persona_fisica` | **Parcial** | Falta separar nombre y apellidos, fecha de nacimiento, CURP y país. |
| `tipo_domicilio` (colonia, calle, núm. ext., CP) | **No** | Solo guardamos el comprobante como archivo; los datos no están estructurados. |
| `telefono` (número, correo) | **No** | El instructivo lo marca obligatorio para persona física o moral. |
| `dueno_beneficiario` | **No estructurado** | Es opcional en el XSD; guardamos la constancia como archivo, no los datos. |
| `fecha_operacion`, `fecha_pago` | Sí | Fecha del documento de anticipo (ControlGas). |
| `monto_operacion` | Sí | Importe + IVA del documento. |
| `codigo_postal` de la operación | **Falta decidir** | CP SEPOMEX del lugar de la operación; muchos anticipos salen con estación "(TODAS)". |
| `tipo_operacion` | **Falta catálogo** | Código UIF (comercialización / abono de recursos). |
| `cantidad` | **Falta definir** | Cantidad de tarjetas o cupones comercializados; para un abono, ¿1? Confirmar con legal. |
| `instrumento_monetario` | **Falta** | Catálogo UIF (efectivo, transferencia, cheque…). Habría que saber cómo pagó el cliente cada anticipo. |
| `moneda` | **Falta catálogo** | Código UIF para pesos mexicanos. |

## Pendientes antes de construir la fase 2

1. Bajar los **catálogos UIF** (tipo de alerta, tipo de operación, instrumento monetario, moneda, actividad económica/giro, país) del portal; no vienen en el instructivo.
2. Ampliar el expediente: nombres separados, fecha de constitución, país, domicilio estructurado, teléfono/correo, CURP, beneficiario controlador, giro con código.
3. Definir con legal: `cantidad`, un aviso por cliente-mes, si varios abonos del mismo día son una operación, y el RFC que presenta el aviso.
4. Resolver de dónde sale `instrumento_monetario` de cada anticipo.
5. Validar el XML generado contra `tpp.xsd` antes de entregarlo (y contra `tpp2.xsd` desde 2027-06-01).

## Catálogos UIF (descargados 2026-12-04)

Salen de la hoja oculta `Combos` de la plantilla `tarjetasprepago.zip` (TarjetasPrepago_v4_3.xlsm) del SPPLD. Copias en `docs/pld/sat/catalogos/*.csv`.

| Campo XML | Valor para nuestro caso | Catálogo |
|---|---|---|
| `prioridad` | `1` (Normal) | `prioridad.csv` |
| `tipo_alerta` | `100` (Sin alerta). No se permite `100` si la prioridad es 2 | `tipo_alerta.csv` (17 alertas 2301–2316 y 9999 «Otra») |
| `tipo_operacion` | `231` (Comercialización de tarjetas prepagadas, carga o recarga) | `tipo_operacion.csv` |
| `moneda` | `1` (Peso mexicano) | `moneda.csv` (184) |
| `instrumento_monetario` | **depende de cómo pagó el cliente**: 1 Efectivo, 5 Cheque nominativo, 8 Transferencia interbancaria, 9 Transferencia misma institución… | `instrumento_monetario.csv` (16) |
| `pais_nacionalidad` | `MX` para nacionales | `pais.csv` (249) |
| `actividad_economica` (persona física) | código de 7 dígitos; `1000000` = No aplica | `actividad_economica_persona_fisica.csv` (167) |
| `giro_mercantil` (persona moral) | código de 7 dígitos; `1000000` = No aplica | `giro_mercantil_persona_moral.csv` (136) |
| `codigo_postal` (operación y domicilio) | debe existir en SEPOMEX | `codigos_postales.csv` (31,942) |

`cantidad` y `fecha_pago` no tienen catálogo. Con esto ya solo quedan abiertos `cantidad`, el CP de la operación y el instrumento de pago.

## Cambios del formato nuevo (`instructivo_tpp2.xlsx`, vigente desde 2027-06-01)

El `tpp2.xsd` todavía no está publicado (la URL del SAT devuelve una página de error); el instructivo sí. Diferencias contra el vigente:

- **Nuevos obligatorios:** en persona moral `naturaleza_juridica`, `tipo_persona_moral` (y `otro_pm` opcional); en cada liquidación `forma_pago` y `pago_por_tercero` («¿el pago lo realizó un tercero?»); en el beneficiario controlador `total_fg_juridicas`.
- **Quitados:** `exento` y los tipos persona moral / fideicomiso del beneficiario (queda solo persona física).
- **Renombres:** `dueno_beneficiario` pasa a `beneficiario_controlador`; «Apellido paterno/materno» pasa a «Primer/Segundo apellido» (misma etiqueta XML); `descripcion_alerta` exige mínimo 15 caracteres.

Conclusión: conviene capturar desde ahora la naturaleza jurídica y el tipo de persona moral, y registrar quién pagó cada anticipo (cliente o tercero) y la forma de pago.

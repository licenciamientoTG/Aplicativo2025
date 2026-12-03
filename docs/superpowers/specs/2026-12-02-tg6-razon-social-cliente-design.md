# TG6: razón social por cliente y filtro (diseño corto)

Fecha: 2026-12-02 · Pantalla: `/direction/tg6/` · Estado: APROBADO 2026-12-02 (columna + select solo en las 3 tablas de reporte; nada en "Vta vs Emp Histórico"; sin pestaña nueva)

## Intención

En TG6 cada cliente (crédito y débito) debe quedar ligado a una de nuestras razones
sociales según **en qué estaciones consume**, para poder filtrar las tablas de consumo
por razón social.

## Lo que se decidió en la conversación

- Es **un campo que se llena** por cliente (no se parte el consumo entre razones).
- **Por ahora solo clientes que consumen en una única razón social.** Los que consumen en
  2 o más se analizan después y quedan sin asignar.

## Análisis (despachos de 2024-01-01 al 2026-12-02, 2,471 clientes TG6)

- Estación → razón social: `SG12.dbo.Despachos.codgas` → `TG.dbo.Estaciones.codemp`
  (idéntico a `SG12.dbo.Gasolineras.codemp`, verificado en las 41 filas; es el que ya usa
  el código) → `SG12.dbo.Empresas`. Los códigos 1–23 coinciden con `TG.dbo.razones_sociales_pago`.
- 1,878 clientes consumen en una sola razón (se asignan ahora); 90 en 2 a 5 (después);
  503 sin despachos desde 2024 (después).
- Todos los despachos recientes caen en una estación con empresa (sin huérfanos).
- Consulta de referencia: ~12–17 s sobre 151 M de filas, por eso no se calcula en cada
  carga de pantalla.

## Alcance

**Sí**
- Columna `razon_social_cod INT NULL` en `TGV2.dbo.ClientesTG6` (junto a asesor y zona).
- Carga inicial por SQL y llenado automático en `CreDebMensualModel::sync_month` solo
  para clientes con la columna en NULL.
- Columna "Razón social" y filtro "Razón social" (Todas / cada razón / Sin asignar) en las
  3 tablas de consumo (crédito por cuenta, crédito por RFC, débito por cuenta). Los totales
  de cada mes ya se recalculan con las filas visibles.

**No (por ahora)**
- Clientes en 2+ razones, clientes sin despachos desde 2024.
- Pantalla para asignar a mano, columna de origen auto/manual.
- Partir los litros de un cliente entre razones.

## Regla de asignación

Razón social de un cliente = la única `Gasolineras.codemp` que aparece en todos sus
despachos desde 2024-01-01. Si hay 2 o más, o no hay despachos, queda NULL.

## Enfoques considerados

1. **Campo en `ClientesTG6`, llenado en la sincronización (elegido).** Rápido, un JOIN,
   igual que asesor y zona.
2. Calcularlo en cada consulta: 12–17 s por carga, descartado.
3. Agregar `codemp` a `ConsumoCreditoDebitoMensual` y partir el consumo: más exacto en
   totales pero cambia los pivotes; no es lo que se pidió.

## Mis llamadas (corregibles)

- Nunca se pisa un valor ya asignado; solo se llena donde hay NULL. Si un cliente asignado
  luego consume en otra razón, no cambia hasta que se analicen los mixtos.
- Pestaña por RFC: la razón del RFC es la de sus cuentas; si las cuentas asignadas
  difieren entre sí queda "Sin asignar"; las cuentas en NULL no cuentan.
- El filtro es del lado del navegador (como el de estatus) y aplica a las 3 tablas a la vez.
- La carga inicial es un script en `docs/sql/`; se corre solo con tu autorización.
- El Excel de TG6 (`excel_tg6`) se revisa al implementar para incluir la columna.

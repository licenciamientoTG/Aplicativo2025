# TG6 fase 2: sync hasta ayer, razón principal de mixtos, asignar razón social — Plan

> **For agentic workers:** REQUIRED SUB-SKILL: superpowers:executing-plans (inline, aprobado por el usuario). Steps con checkbox.

**Goal:** (1) el mes en curso se sincroniza solo hasta ayer; (2) los clientes con 2+ razones reciben la de más litros; (3) botón "Asignar razón social" para asignar y reasignar a mano.

**Architecture:** Lógica pura en clases (`Tg6Sync`, `Tg6RazonSocial`) con pruebas PHP; modelo `CreDebMensualModel` + controlador `Direction` con 2 rutas nuevas; modal en `tg6.html` + `tg6.js` copiando el patrón de "Asignar asesor".

**Spec:** `docs/superpowers/specs/2026-12-02-tg6-razon-social-cliente-design.md` + decisiones del usuario del 2026-12-03 (en este plan).

## Global Constraints

- Decisiones del usuario 2026-12-03: "Sincronizar el mes en curso solo hasta ayer"; "a los 88 que tienen una razón principal dales esa"; botón "Asignar razón social" con buscar por nombre/RFC/código, marcar varios, elegir razón, columna "dónde consume" (ej. `DIAZ GAS 70 % · Gasomex 30 %`), filtro "solo sin razón" y poder reasignar uno que ya tiene.
- NO se toca: la fórmula de proyección ni la meta (solo cambia el corte del sync).
- Razón principal = la `TG.dbo.Estaciones.codemp` con más litros desde `2024-01-01` (empate: menor `codemp`); estaciones sin empresa no cuentan.
- La asignación manual manda: el llenado automático solo toca `razon_social_cod IS NULL`.
- Nombres cortos en pantalla con `Tg6RazonSocial::nombreCorto`.
- Archivos: respetar CRLF/LF de cada archivo editado (helper `crlf_edit.py`); commits por ruta; rama `tg6-razon-social`; sin push ni servidor PHP.
- Escribir en BD solo lo que el usuario pidió: asignar la razón principal a los mixtos (previa vista previa).

## Review Focus

- Día 1 del mes: no hay días cerrados → el sync del mes en curso no borra nada y avisa.
- Mes pasado y mes futuro: el sync del pasado sigue hasta fin de mes; el futuro sigue rechazado.
- Reasignar un cliente que ya tiene razón no puede dejarlo sin razón ni asignar una razón inexistente (validar contra `Empresas` con estaciones).
- Búsqueda con texto raro (`%`, comillas) no rompe el SQL (parámetros).
- "Dónde consume" de un cliente sin despachos: vacío, no error; porcentajes menores a 1 % se muestran como `<1 %`.
- Asignar a un cliente sin fila en `ClientesTG6` la crea (igual que asesor).

---

### Task 1: Sync del mes en curso solo hasta ayer
**Files:** Create `_assets/classes/Tg6Sync.class.php`, `tests/Tg6SyncTest.php`; Modify `_assets/controllers/direction.php` (`sync_consumption`), `views/direction/tg6/tg6.html` (texto del modal de sync).
**Interfaces:** Produces `Tg6Sync::hasta(DateTimeInterface $mes, DateTimeInterface $hoy): ?DateTimeImmutable` — fin de mes, o ayer si es el mes de `$hoy`; `null` si el mes es futuro o no hay días cerrados (día 1 del mes en curso).
- [ ] Prueba (RED): mes pasado → último día; mes en curso el 03 → día 02; mes en curso el 01 → null; mes futuro → null; mes en curso el último día → ayer.
- [ ] Implementar `Tg6Sync::hasta`; `sync_consumption` la usa y, si es null, responde `{success:false, message}` sin tocar la BD (mensaje distinto para futuro y para "aún no hay días cerrados").
- [ ] Texto del modal: "(hasta ayer si es el mes en curso)".
- [ ] Verificar: pruebas verdes; `php -l`.

### Task 2: Razón principal de los mixtos
**Files:** Modify `_assets/classes/Tg6RazonSocial.class.php`, `tests/Tg6RazonSocialTest.php`, `_assets/models/CreDebMensualModel.php`, `tools/tg6_razon_social.php`.
**Interfaces:** Produces `Tg6RazonSocial::updatePrincipalSql(int $desdeInt, string $clientesSql=''): string`, `previewPrincipalSql(...)` (misma forma que `updateSql/previewSql`), `Tg6RazonSocial::dondeConsume(array $filas): string` (`$filas` = `[['emp'=>int,'den'=>string,'litros'=>float],…]` → `"DIAZ GAS 70 % · Gasomex 30 %"`, por litros desc, `<1 %` si menos de 1, `''` si vacío/0 litros) y en el modelo `fill_principal_razon_social(?string $clientesSql=null): void`, `preview_principal_razon_social(?string $clientesSql=null): int`.
- [ ] Pruebas (RED) del SQL (solo NULL, ROW_NUMBER por litros desc y `codemp` asc, excluye `codemp IS NULL`, ventana, filtro de clientes) y de `dondeConsume` (70/30, `<1 %`, vacío, nombre corto).
- [ ] Implementar; CLI: `--principal` hace vista previa y con `--aplicar` escribe, acotado a los clientes con consumo en 2025-2026 (los de las tablas).
- [ ] Verificar vista previa ≈ 88 y, ya con la instrucción del usuario, aplicar; reparto por razón; segunda vista previa = 0.

### Task 3: Backend de "Asignar razón social"
**Files:** Modify `_assets/models/CreDebMensualModel.php`, `_assets/controllers/direction.php`, `routes/direction.php`.
**Interfaces:** Produces modelo `razones_asignables(): array` (`[['cod','den']]`, Empresas con estación), `search_clients_razon(string $q, int $tipo, bool $soloSin): array` (cada fila: `cod, den, rfc, razon_cod, razon_social, donde`; máx. 100), `assign_razon_social(array $clientIds, int $razonCod, int $tipo): int`; rutas `direction.search_clients_razon` y `direction.assign_razon_social` (POST). Respuestas: `{data:[…]}` y `{success,updated,message}`.
- [ ] `assign_razon_social`: valida que `$razonCod` esté en `razones_asignables()` (si no, Exception), da de alta en `ClientesTG6` los que no tengan fila y hace UPDATE (misma forma que `assign_advisor`, en transacción), devuelve cuántos clientes válidos.
- [ ] `search_clients_razon`: mismo filtro de clientes y búsqueda parametrizada que `search_clients`; `$soloSin` agrega `t.razon_social_cod IS NULL`; el campo `donde` sale de una consulta agrupada a `Despachos` solo para los clientes devueltos, armado con `Tg6RazonSocial::dondeConsume`.
- [ ] Controlador + rutas; `php tests/RouterTest.php` y `RouteUsageTest.php` verdes.
- [ ] Verificar contra la BD en solo lectura: búsqueda con `q=''` y con `%`, `soloSin`, y que `donde` coincida con el análisis.

### Task 4: Pantalla
**Files:** Modify `views/direction/tg6/tg6.html`, `_assets/js/direction/tg6.js`.
- [ ] Botón `#btn_assign_razon` "Asignar razón social" junto a "Asignar asesor"; modal con tipo (Crédito/Débito), buscador, casilla "solo sin razón" (marcada por defecto), tabla (check, código, nombre, RFC, razón actual, dónde consume), select de razón (de `razones_asignables`, nombres cortos) y botón "Asignar (n)".
- [ ] JS: copia del patrón del asesor (búsqueda con retardo, marcar todos, asignar), al terminar recarga las 3 tablas (`ajax.reload`) y vuelve a buscar.
- [ ] Verificar: `node --check`, plantilla Twig compila, pruebas verdes. Navegador: lo revisa el usuario.

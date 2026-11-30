# Matriz de autonomía (Monitor de tanques) — Diseño

Fecha: 2026-11-27 · Estado: APROBADO E IMPLEMENTADO (aplicado en main sin commit, 2026-11-27; falta prueba en navegador) · Tamaño: cambio pequeño-mediano (una pestaña + un cálculo + un endpoint)

## Intención

El monitor hoy marca una estación "Crítica/Urgente" con `DTE = (volumen − fondeo) / venta_diaria`, donde `venta_diaria` es un solo promedio (`average_daily_sales` de `vw_tank_info`, ventana desconocida). La venta real varía mucho por día de la semana (ej. estación 2, Regular: 9.5k–21.9k L/día), así que un promedio puede exagerar o minimizar el riesgo.

Objetivo: una matriz **estación × producto** que diga, con la venta real por día de la semana, **cuántos días y hasta qué fecha le dura el inventario**, para distinguir lo realmente crítico de lo que aguanta varios días.

## Alcance

- **Meta:** autonomía realista por estación y producto, con fecha de agotamiento y color.
- **No-metas:** no considera pipas/llegadas (ni programadas ni por cadencia histórica); no pronostica demanda con modelos estadísticos; no reemplaza el DTE actual del monitor.
- **Anti-meta:** un número "preciso" que oculte datos viejos o faltantes. Si el dato es atrasado o escaso, se dice.

## Enfoques considerados

1. Promedio 14 días + escenario pico (simple; pierde el calendario).
2. **Simulación día por día con perfil por día de la semana (elegido; recomendado por Claude, el usuario delegó la elección).**
3. Promedio ponderado reciente (reacciona a tendencia; ignora día de la semana).

## Diseño (enfoque 2)

**Fuente de ventas:** `TG.dbo.merma_diaria` (`ventas_reales` por estación, producto, día; hay varios turnos → sumar por día). Base central, sin OPENQUERY. Nombres de producto inconsistentes → normalizar a Regular/Premium/Diesel (mismo criterio que `MonitorModel`).

**Perfil por día de la semana:** por (estación, producto, día de la semana) = mediana de `ventas_reales` de las últimas 6 semanas completas (hasta ayer). Mediana, no promedio, para que un día atípico no mueva el perfil. Si un día de la semana tiene < 3 observaciones, se usa la mediana global del producto en la ventana y la celda se marca "estimado".

**Simulación:** partiendo de `volumen − fondeo` actual (los mismos que ya calcula `MonitorCalculo`), se resta el perfil de hoy (la fracción restante del día no se modela: se descuenta el día completo → postura conservadora), luego mañana, etc., hasta que el saldo ≤ 0. Resultado: `dias` (decimal, con fracción del último día proporcional) y `fecha_agotamiento`. Tope de 14 días (">14").

**Nivel:** se aplican los mismos cortes del monitor (≤2.5 urgente, ≤4 atender, ≤7 revisar, >7 óptimo; ya con CRITICO si volumen ≤ fondeo) a `dias` de la simulación. En la celda se muestra también el DTE actual del monitor para comparar y se señala cuando el nivel cambia.

**Datos atrasados:** si el último día en `merma_diaria` de la estación es anterior a ayer, la celda muestra "datos al DD/MM" (estaciones 3, 40, 199 hoy). Si no hay ventas suficientes (< 14 días en la ventana) → SIN_DATO.

**Backend:** método nuevo en `MonitorModel` (consulta de ventas diarias, una sola para todas las estaciones) y en `MonitorCalculo` (función pura `simular_autonomia(volumen_util, perfil_por_dow, hoy)` + tests, como el resto de la clase). Sin endpoint nuevo (decisión del plan, 2026-11-27): `/monitor/inventario/<codgas>/` suma una clave `autonomia` a cada producto, calculada en el servidor con el volumen y fondeo que ya tiene y una consulta a `merma_diaria` de esa estación. Así el cálculo queda en un solo lugar y el JS solo presenta; si la consulta de ventas falla, el inventario sigue funcionando y la celda muestra el nivel del monitor.

**Frontend:** pestaña nueva "Matriz de autonomía" en `/monitor/`: tabla estaciones × (Regular, Premium, Diesel); celda = días + fecha de agotamiento + color; clic abre el detalle con la venta diaria usada (perfil por día de la semana y últimos 14 días). Filtro por etiqueta y exportar CSV, igual que las otras pestañas. Estaciones sin telemetría → "Sin telemetría".

## Restricciones

Responder en español; no levantar servidor PHP; sin commit/push salvo petición; sin credenciales en repo; lectura de BD autorizada; listar archivos tocados al final (deploy manual); revisor (Opus) antes de commit.

## Lo que queda al builder

Forma exacta del endpoint, nombres de funciones, estilos de celda, redondeo, manejo de la fracción del último día, formato del CSV.

## Riesgos conocidos

- La ventana de 6 semanas puede incluir feriados/promociones; la mediana lo amortigua.
- No considera pipas: una estación marcada urgente puede tener pipa en camino. Es intencional (alcance A); se puede añadir después como columna.
- `merma_diaria` puede traer el día en curso incompleto; se usa solo hasta ayer.

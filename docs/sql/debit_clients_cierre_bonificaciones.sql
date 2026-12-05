-- docs/sql/debit_clients_cierre_bonificaciones.sql
-- Foto débito (2026-12-04): las bonificaciones (notas de crédito, MovimientosAnl
-- tipopr=1 tipmov=1 tipope=6) suben el debsdo de ControlGas pero la foto no las
-- contaba: el saldo calculado quedaba constantemente por debajo del saldo
-- sistema y cada NC nueva aparecía como "dif. sin explicar".
--   bonificaciones_dia         = NC con fecha del día (suma al saldo calculado)
--   bonificaciones_post_cierre = NC con fecha posterior al día ya capturadas a la
--                                hora de la lectura (se restan del cierre, como
--                                anticipos_post_cierre); NULL en días recuperados
-- Efecto único al primer cierre tras el deploy: ajuste_retro_* de cada cliente
-- absorbe sus NC históricas (el calculado pasa a incluirlas). Es esperado.
-- Correr ANTES de subir DebitClientsCierreModel.php (el INSERT las incluye).
USE TG;
GO
IF COL_LENGTH('dbo.debit_clients_cierre', 'bonificaciones_dia') IS NULL
    ALTER TABLE dbo.debit_clients_cierre ADD
        bonificaciones_dia DECIMAL(18,2) NOT NULL
            CONSTRAINT DF_debit_cierre_bonif_dia DEFAULT 0;  -- filas históricas: 0
GO
IF COL_LENGTH('dbo.debit_clients_cierre', 'bonificaciones_post_cierre') IS NULL
    ALTER TABLE dbo.debit_clients_cierre ADD
        bonificaciones_post_cierre DECIMAL(18,2) NULL;
GO

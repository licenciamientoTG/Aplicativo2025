-- Coordenadas de estaciones (lat/lng) para el modulo Monitor de tanques (Abastos).
-- Fuente: catalogo abierto de la CRE cruzado por PermisoCRE (puntos de la estacion).
-- Colosio (199) no tiene permiso en Estaciones: coordenada APROXIMADA (OpenStreetMap, calle Monte Blanco); corregir con link de Google Maps.
-- Idempotente. Solo agrega 2 columnas NULL y llena lat/lng; no modifica ningun otro dato.

USE [TG];
GO
IF COL_LENGTH('dbo.Estaciones','lat') IS NULL ALTER TABLE dbo.Estaciones ADD lat DECIMAL(9,6) NULL;
IF COL_LENGTH('dbo.Estaciones','lng') IS NULL ALTER TABLE dbo.Estaciones ADD lng DECIMAL(9,6) NULL;
GO
BEGIN TRAN;
UPDATE dbo.Estaciones SET lat=31.746300, lng=-106.426200 WHERE Codigo=2; -- 07 Gemela Grande
UPDATE dbo.Estaciones SET lat=21.917970, lng=-102.297300 WHERE Codigo=3; -- 19 Aguascalientes
UPDATE dbo.Estaciones SET lat=31.742640, lng=-106.480900 WHERE Codigo=5; -- 02 Lerdo
UPDATE dbo.Estaciones SET lat=31.719470, lng=-106.451400 WHERE Codigo=6; -- 05 Lopez Mateos
UPDATE dbo.Estaciones SET lat=31.746200, lng=-106.425300 WHERE Codigo=7; -- 06 Gemela Chica
UPDATE dbo.Estaciones SET lat=31.720300, lng=-106.473300 WHERE Codigo=8; -- 09 Municipio Libre
UPDATE dbo.Estaciones SET lat=31.676290, lng=-106.476700 WHERE Codigo=9; -- 10 Aztecas
UPDATE dbo.Estaciones SET lat=31.683140, lng=-106.407400 WHERE Codigo=10; -- 11 Misiones
UPDATE dbo.Estaciones SET lat=31.627910, lng=-106.348900 WHERE Codigo=11; -- 12 Puerto de palos
UPDATE dbo.Estaciones SET lat=31.642690, lng=-106.407000 WHERE Codigo=12; -- 13 Miguel de la madrid
UPDATE dbo.Estaciones SET lat=31.601780, lng=-106.385900 WHERE Codigo=13; -- 14 Permuta
UPDATE dbo.Estaciones SET lat=31.597130, lng=-106.382400 WHERE Codigo=14; -- 15 Electrolux
UPDATE dbo.Estaciones SET lat=31.620130, lng=-106.440100 WHERE Codigo=15; -- 16 Aeron utica
UPDATE dbo.Estaciones SET lat=31.607300, lng=-106.362500 WHERE Codigo=16; -- 17 Custodia
UPDATE dbo.Estaciones SET lat=31.765210, lng=-106.515400 WHERE Codigo=17; -- 18 Anapra
UPDATE dbo.Estaciones SET lat=26.931940, lng=-105.649100 WHERE Codigo=18; -- 04 Parral
UPDATE dbo.Estaciones SET lat=28.200650, lng=-105.471300 WHERE Codigo=19; -- 03 Delicias
UPDATE dbo.Estaciones SET lat=31.711070, lng=-106.445700 WHERE Codigo=21; -- 08 Plutarco
UPDATE dbo.Estaciones SET lat=31.700680, lng=-106.424900 WHERE Codigo=22; -- 20 Tecnol¢gico
UPDATE dbo.Estaciones SET lat=31.679820, lng=-106.388400 WHERE Codigo=23; -- 21 Ej‚rcito Nacional
UPDATE dbo.Estaciones SET lat=31.686830, lng=-106.374700 WHERE Codigo=24; -- 22 Sat‚lite
UPDATE dbo.Estaciones SET lat=31.733310, lng=-106.423900 WHERE Codigo=25; -- 23 Las fuentes
UPDATE dbo.Estaciones SET lat=31.726550, lng=-106.425100 WHERE Codigo=26; -- 24 Clara
UPDATE dbo.Estaciones SET lat=31.549840, lng=-106.348800 WHERE Codigo=27; -- 25 Solis
UPDATE dbo.Estaciones SET lat=31.581300, lng=-106.332300 WHERE Codigo=28; -- 26 Santiago Troncoso
UPDATE dbo.Estaciones SET lat=31.698260, lng=-106.443400 WHERE Codigo=29; -- 27 Jarudo
UPDATE dbo.Estaciones SET lat=31.747380, lng=-106.448700 WHERE Codigo=30; -- 28 Hermanos Escobar
UPDATE dbo.Estaciones SET lat=30.623970, lng=-106.514700 WHERE Codigo=31; -- 29 Villa Ahumada
UPDATE dbo.Estaciones SET lat=21.870030, lng=-102.310300 WHERE Codigo=32; -- 30 El casta¤o
UPDATE dbo.Estaciones SET lat=31.527970, lng=-106.474500 WHERE Codigo=33; -- 31 Travel Center
UPDATE dbo.Estaciones SET lat=20.901460, lng=-100.704900 WHERE Codigo=34; -- 32 Picachos
UPDATE dbo.Estaciones SET lat=20.930810, lng=-100.745400 WHERE Codigo=35; -- 33 Ventanas
UPDATE dbo.Estaciones SET lat=21.893890, lng=-102.312500 WHERE Codigo=36; -- 34 San Rafael
UPDATE dbo.Estaciones SET lat=21.961140, lng=-102.271900 WHERE Codigo=37; -- 35 Puertecito
UPDATE dbo.Estaciones SET lat=21.959240, lng=-102.342600 WHERE Codigo=38; -- 36 Jesus Maria
UPDATE dbo.Estaciones SET lat=21.898480, lng=-102.279100 WHERE Codigo=39; -- 37 Gabriela Mistral
UPDATE dbo.Estaciones SET lat=31.373790, lng=-106.011500 WHERE Codigo=40; -- 38 PRAXEDIS
UPDATE dbo.Estaciones SET lat=21.927967, lng=-102.301422 WHERE Codigo=199; -- COLOSIO (aproximada)
COMMIT;
GO
SELECT COUNT(*) AS con_coordenadas FROM dbo.Estaciones WHERE activa=1 AND Codigo>0 AND lat IS NOT NULL;
GO

<?php
class MovimientosTanModel extends Model{

    function sp_obtener_recepciones_combustible($fchtrn, $codgas, $codprd) {
        $params = array(
            'ip_server'    => $this->linked_server[$codgas],
            'database'     => $this->short_databases[$codgas],
            'fchtrn'       => dateToInt($fchtrn),
            'codgas'       => $codgas,
            'codprd'       => $codprd
        );

        $query = "
        SELECT *
            FROM OPENQUERY(" . $params['ip_server'] . ", '
                SELECT
                    M.nrotrn,CONVERT(DATE, DATEADD(DAY, -1, M.fchtrn)) AS fecha,
                    CAST(CONVERT(TIME, DATEADD(MINUTE, M.hratrn % 100, DATEADD(HOUR, M.hratrn / 100, 0))) AS TIME(0)) AS hora,
                    M.volrec AS VolumenRecibido,
                    M.fchtrn,T.den, T.codprd,M.nroitm,M.tiptrn,M.vol,M.volCxT,M.volh2o,M.tipdoc,M.nrodoc, M.nroarc,M.nroarcrec,M.nrotrnrec,
                    M.codgas,M.codtan,M.hratrn,
                    D.nro AS nrodoc_documentos,
                    D.can VolumenFacturado,D.pre,D.mto,D.mtoiva,D.mtoiie,DC.txtref,
                    DC.logfch,DC.satdat,DC.codopr ProveedorId,
	                P.nropcc ProveedorCRE, P.rfc ProveedorRfc, P.den ProveedorNombre
                FROM " . $params['database'] . ".[MovimientosTan] M
                    LEFT JOIN " . $params['database'] . ".[Tanques] T ON M.codtan = T.cod AND M.codgas = T.codgas
                    LEFT JOIN " . $params['database'] . ".[Documentos] D ON M.nrodoc = D.nro AND M.codgas = D.codgas AND D.tip = 1 AND D.nroitm = 1
                    LEFT JOIN " . $params['database'] . ".[DocumentosC] DC ON M.nrodoc = DC.nro AND M.codgas = DC.codgas AND DC.tip = 1
                    LEFT JOIN " . $params['database'] . ".[Proveedores] P ON DC.codopr = P.cod
                WHERE
                    M.nroitm NOT IN (0,1,3,4)
                    AND M.tiptrn = 3
                    AND M.fchtrn = " . $params['fchtrn'] . "
                    AND M.codgas = " . $params['codgas'] . "
                    AND (" . $params['codprd'] . " = 0 OR T.codprd = " . $params['codprd'] . ")
                ORDER BY
                    M.nrotrn DESC
            ');
        ";

        return $this->sql->select($query);
    }

    function buscarPorUUID($uuidsCadena) : array | false {
        $query = "
            SELECT
                t1.nro AS Documento,
                t3.abr Estacion,
                CONVERT(DATE, DATEADD(DAY, -1, t1.fch)) AS Fecha,
                t4.den Proveedor,
                t1.satuid,
                t1.satdat,
                t1.txtref,
                -- 🔹 FACTURA (entre @F: y @R: o @V:)
                LTRIM(RTRIM(
                    SUBSTRING(
                        CAST(t1.txtref AS VARCHAR(MAX)),
                        CHARINDEX('@F:', CAST(t1.txtref AS VARCHAR(MAX))) + 3,
                        CASE 
                            WHEN CHARINDEX('@R:', CAST(t1.txtref AS VARCHAR(MAX))) > 0 
                                THEN CHARINDEX('@R:', CAST(t1.txtref AS VARCHAR(MAX))) - (CHARINDEX('@F:', CAST(t1.txtref AS VARCHAR(MAX))) + 3)
                            WHEN CHARINDEX('@V:', CAST(t1.txtref AS VARCHAR(MAX))) > 0 
                                THEN CHARINDEX('@V:', CAST(t1.txtref AS VARCHAR(MAX))) - (CHARINDEX('@F:', CAST(t1.txtref AS VARCHAR(MAX))) + 3)
                            ELSE LEN(CAST(t1.txtref AS VARCHAR(MAX)))
                        END
                    )
                )) AS Factura,
                -- 🔹 REMISIÓN (entre @R: y @V:)
                LTRIM(RTRIM(
                    SUBSTRING(
                        CAST(t1.txtref AS VARCHAR(MAX)),
                        CHARINDEX('@R:', CAST(t1.txtref AS VARCHAR(MAX))) + 3,
                        CASE 
                            WHEN CHARINDEX('@V:', CAST(t1.txtref AS VARCHAR(MAX))) > 0 
                                THEN CHARINDEX('@V:', CAST(t1.txtref AS VARCHAR(MAX))) - (CHARINDEX('@R:', CAST(t1.txtref AS VARCHAR(MAX))) + 3)
                            ELSE LEN(CAST(t1.txtref AS VARCHAR(MAX)))
                        END
                    )
                )) AS Remision,
                -- 🔹 VEHÍCULO (desde @V: hasta el final)
                LTRIM(RTRIM(
                    SUBSTRING(
                        CAST(t1.txtref AS VARCHAR(MAX)),
                        CHARINDEX('@V:', CAST(t1.txtref AS VARCHAR(MAX))) + 3,
                        LEN(CAST(t1.txtref AS VARCHAR(MAX)))
                    )
                )) AS Vehiculo,
                ISNULL(t2.VolRecibido, 0) AS VolRecibido,  -- 🔥 AQUÍ ESTÁ EL CAMBIO
                t1.codgas,
                t1.fch
            FROM [SG12].[dbo].[DocumentosC] t1
                LEFT JOIN (
                    SELECT nrodoc, codgas, VolRecibido
                    FROM (
                        SELECT 
                            nrodoc,
                            codgas,
                            SUM(volrec) AS VolRecibido,
                            ROW_NUMBER() OVER (
                                PARTITION BY nrodoc, codgas 
                                ORDER BY 
                                    CASE WHEN tiptrn = 3 THEN 1 WHEN tiptrn = 4 THEN 2 ELSE 3 END
                            ) AS rn
                        FROM [SG12].[dbo].[MovimientosTan]
                        WHERE tiptrn IN (3,4)
                        AND nrodoc > 0
                        GROUP BY nrodoc, codgas, tiptrn
                    ) AS t
                    WHERE rn = 1
                ) t2 ON t1.codgas = t2.codgas AND t1.nro = t2.nrodoc
                LEFT JOIN [SG12].[dbo].[Gasolineras] t3 ON t1.codgas = t3.cod
                LEFT JOIN [SG12].[dbo].[Proveedores] t4 ON t1.codopr = t4.cod
            WHERE t1.satuid IN ({$uuidsCadena});
        ";
        return ($rs=$this->sql->select($query, [])) ? $rs : false ;

    }

    /**
     * Reporte Abastos → Incrementos: cada incremento (tiptrn 3) del día con su
     * lectura inicial (tiptrn 2), las facturas asignadas (tiptrn 4, sin importar
     * cuándo se capturaron), su validación en DocumentosC y una alerta de
     * telemedición. Lee SG12 central, no las estaciones.
     *
     * @param int $fchCG Fecha ControlGas (días desde 1899-12-31), ver dateToInt().
     * @return list<array<string,mixed>>
     */
    public function incrementos_por_dia(int $fchCG): array
    {
        $query = "
            WITH inc AS (
                SELECT  mt.codgas, mt.nrotrn, mt.nrotan, mt.codtan, mt.fchtrn, mt.hratrn,
                        mt.vol, mt.volCxT, mt.volrec, mt.nrodoc,
                        -- la misma descarga registrada varias veces (falla de telemedición)
                        ROW_NUMBER() OVER (PARTITION BY mt.codgas, mt.codtan, mt.hratrn, ROUND(mt.vol, 0)
                                           ORDER BY mt.nrotrn) AS rn_dup
                FROM SG12.dbo.MovimientosTan AS mt
                WHERE mt.fchtrn = ?
                  AND mt.tiptrn = 3
            )
            SELECT
                i.codgas,
                TRIM(g.abr)                                                          AS Estacion,
                i.nrotan                                                             AS Tanque,
                TRIM(p.den)                                                          AS Producto,
                i.nrotrn                                                             AS FolioIncremento,
                CONVERT(varchar(10), DATEADD(DAY, i.fchtrn, '18991231'), 23)         AS Fecha,
                CASE WHEN ini.hratrn >= 0
                     THEN STUFF(RIGHT('0000' + CAST(ini.hratrn AS varchar(4)), 4), 3, 0, ':') END AS HoraInicio,
                CASE WHEN i.hratrn >= 0
                     THEN STUFF(RIGHT('0000' + CAST(i.hratrn AS varchar(4)), 4), 3, 0, ':') END   AS HoraFin,
                ROUND(ini.vol, 2)                                                    AS VolumenInicial,
                ROUND(i.vol, 2)                                                      AS VolumenFinal,
                ROUND(i.volrec, 2)                                                   AS Incremento,
                CASE WHEN ini.volCxT > 0 AND i.volCxT > 0
                     THEN ROUND(i.volCxT - ini.volCxT, 2) END                        AS IncrementoCxT,
                ISNULL(doc.NumFacturas, 0)                                           AS NumFacturas,
                doc.Facturas,
                ROUND(doc.VolumenFacturado, 2)                                       AS VolumenFacturado,
                ROUND(i.volrec - ISNULL(doc.VolumenFacturado, 0), 2)                 AS VolumenSinFactura,
                fac.FacturasEnDocumentosC,
                fac.FacturasConCFDI,
                CASE
                    WHEN ISNULL(doc.NumFacturas, 0) = 0 AND ISNULL(i.nrodoc, 0) <> 0
                         THEN 'REVISAR: FACTURA SOLO EN INCREMENTO'
                    WHEN ISNULL(doc.NumFacturas, 0) = 0                     THEN 'SIN FACTURA'
                    WHEN ABS(i.volrec - doc.VolumenFacturado) < 1           THEN 'CON FACTURA'
                    WHEN doc.VolumenFacturado < i.volrec                    THEN 'FACTURA PARCIAL'
                    ELSE 'FACTURADO DE MAS'
                END                                                                  AS EstadoCompra,
                CASE
                    WHEN i.volrec <= 0 OR i.volrec > ISNULL(t.capmax, 100000) THEN 'VOLUMEN INVALIDO'
                    WHEN i.rn_dup > 1                                         THEN 'DUPLICADO'
                    WHEN ini.vol IS NULL                                      THEN 'SIN LECTURA INICIAL'
                    WHEN i.volrec < 2000                                      THEN 'MENOR A 2,000 L'
                END                                                                  AS Alerta
            FROM inc AS i
            LEFT JOIN SG12.dbo.Gasolineras AS g ON g.cod = i.codgas
            LEFT JOIN SG12.dbo.Tanques     AS t ON t.cod = i.codtan
            LEFT JOIN SG12.dbo.Productos   AS p ON p.cod = t.codprd
            -- lectura inicial (tiptrn 2) de la misma transacción
            OUTER APPLY (
                SELECT TOP 1 m2.hratrn, m2.vol, m2.volCxT
                FROM SG12.dbo.MovimientosTan AS m2
                WHERE m2.nrotrn = i.nrotrn AND m2.codgas = i.codgas AND m2.tiptrn = 2
                ORDER BY m2.nroitm
            ) AS ini
            -- facturas asignadas (tiptrn 4), sin importar la fecha en que se capturaron
            OUTER APPLY (
                SELECT COUNT(*)                                                       AS NumFacturas,
                       STRING_AGG(CAST(m4.nrodoc AS varchar(12)), ', ')
                           WITHIN GROUP (ORDER BY m4.nrodoc)                          AS Facturas,
                       SUM(m4.volrec)                                                 AS VolumenFacturado
                FROM SG12.dbo.MovimientosTan AS m4
                WHERE m4.nrotrn = i.nrotrn AND m4.codgas = i.codgas AND m4.tiptrn = 4
                  AND ISNULL(m4.nrodoc, 0) <> 0 AND m4.volrec > 0
            ) AS doc
            -- validación contra la factura de compra
            OUTER APPLY (
                SELECT COUNT(DISTINCT dc.nro)                                         AS FacturasEnDocumentosC,
                       COUNT(DISTINCT CASE WHEN ISNULL(LTRIM(RTRIM(dc.satuid)), '') <> ''
                                           THEN dc.nro END)                           AS FacturasConCFDI
                FROM SG12.dbo.MovimientosTan AS m4
                JOIN SG12.dbo.DocumentosC    AS dc
                  ON dc.codgas = m4.codgas AND dc.tip = m4.tipdoc AND dc.nro = m4.nrodoc
                WHERE m4.nrotrn = i.nrotrn AND m4.codgas = i.codgas AND m4.tiptrn = 4
                  AND ISNULL(m4.nrodoc, 0) <> 0 AND m4.volrec > 0
            ) AS fac
            ORDER BY i.codgas, i.nrotan, ini.hratrn;
        ";
        return $this->sql->select($query, [$fchCG]) ?: [];
    }

    /**
     * Lo capturado en ControlGas de una factura de compra asignada a un
     * incremento: la asignación (MovimientosTan tiptrn 4), el encabezado
     * (DocumentosC) y sus renglones (Documentos). Mismo tratamiento que
     * ClientesModel::get_factura_detalle(): importes de Documentos en
     * centavos y nroitm <= 0 es renglón contable, no concepto.
     *
     * @return array|null|false null = la factura no está asignada a ese incremento; false = falló la consulta
     */
    public function factura_de_incremento(int $codgas, int $nrotrn, int $nro): array|null|false
    {
        $asig = $this->sql->selectSafe("
            SELECT m.tipdoc, SUM(m.volrec) AS volrec
              FROM SG12.dbo.MovimientosTan m WITH (NOLOCK)
             WHERE m.codgas = ? AND m.nrotrn = ? AND m.nrodoc = ? AND m.tiptrn = 4
             GROUP BY m.tipdoc;", [$codgas, $nrotrn, $nro]);
        if ($asig === false) return false;
        if (!$asig) return null;
        $tip = (int)$asig[0]['tipdoc'];

        $cab = $this->sql->selectSafe("
            SELECT c.nro, c.codgas, c.codopr,
                   CONVERT(varchar(10), DATEADD(day, c.fch - 1, '19000101'), 23) AS fecha,
                   CONVERT(varchar(19), c.lognew, 120) AS creada,
                   CONVERT(varchar(19), c.logfch, 120) AS modificada,
                   CAST(c.txtref AS nvarchar(1000)) AS txtref,
                   c.satuid,
                   TRIM(g.abr) AS estacion,
                   pr.den AS proveedor, pr.rfc AS proveedor_rfc, pr.nropcc AS proveedor_cre
              FROM SG12.dbo.DocumentosC c WITH (NOLOCK)
              LEFT JOIN SG12.dbo.Gasolineras g WITH (NOLOCK) ON g.cod = c.codgas
              LEFT JOIN SG12.dbo.Proveedores pr WITH (NOLOCK) ON pr.cod = c.codopr
             WHERE c.nro = ? AND c.tip = ? AND c.codgas = ?;", [$nro, $tip, $codgas]);
        if ($cab === false) return false;

        // PK_Documentos explícito: Documentos es un heap de ~112M filas y sin la pista el optimizador escanea
        $lineas = $this->sql->selectSafe("
            SELECT d.nroitm, d.codprd, p.den AS producto, d.can, d.pre,
                   d.mto / 100.0 AS importe, d.mtoiva / 100.0 AS iva, d.mtoiie / 100.0 AS ieps
              FROM SG12.dbo.Documentos d WITH (NOLOCK, INDEX(PK_Documentos))
              LEFT JOIN SG12.dbo.Productos p WITH (NOLOCK) ON p.cod = d.codprd
             WHERE d.nro = ? AND d.tip = ? AND d.codgas = ?
             ORDER BY d.nroitm;", [$nro, $tip, $codgas]);
        if ($lineas === false) return false;

        $conceptos = [];
        $subtotal = $iva = $ieps = $total = 0.0;
        foreach ($lineas as $l) {
            $total += (float)$l['importe'];
            if ((int)$l['nroitm'] <= 0) continue;
            $conceptos[] = [
                'Producto' => $l['producto'] !== null ? trim($l['producto']) : ('Producto ' . $l['codprd']),
                'Cantidad' => round((float)$l['can'], 3),
                'Precio'   => round((float)$l['pre'], 4),
                'Importe'  => round((float)$l['importe'], 2),
                'IVA'      => round((float)$l['iva'], 2),
                'IEPS'     => round((float)$l['ieps'], 2),
            ];
            $subtotal += (float)$l['importe'];
            $iva      += (float)$l['iva'];
            $ieps     += (float)$l['ieps'];
        }

        $c = $cab[0] ?? null;
        $txtref = $c ? trim((string)$c['txtref']) : '';

        return [
            'Factura'        => $nro,
            'CodigoEstacion' => $codgas,
            'Incremento'     => $nrotrn,
            'VolumenAsignado'=> round((float)$asig[0]['volrec'], 2),
            'EnDocumentosC'  => $c !== null,
            'Estacion'       => $c['estacion'] ?? null,
            'Fecha'          => $c['fecha'] ?? null,
            'Creada'         => $c['creada'] ?? null,
            'Modificada'     => $c['modificada'] ?? null,
            'Proveedor'      => isset($c['proveedor']) ? trim($c['proveedor']) : null,
            'ProveedorRFC'   => isset($c['proveedor_rfc']) ? trim($c['proveedor_rfc']) : null,
            'ProveedorCRE'   => isset($c['proveedor_cre']) ? trim((string)$c['proveedor_cre']) : null,
            'UUID'           => $c ? (trim((string)$c['satuid']) ?: null) : null,
            // txtref de compras: "@F:<factura proveedor> @R:<remisión> @V:<vehículo>"
            'FacturaProveedor' => self::campoTxtref($txtref, 'F'),
            'Remision'       => self::campoTxtref($txtref, 'R'),
            'Vehiculo'       => self::campoTxtref($txtref, 'V'),
            'Referencia'     => $txtref === '' ? null : $txtref,
            'Conceptos'      => $conceptos,
            'Subtotal'       => round($subtotal, 2),
            'IVA'            => round($iva, 2),
            'IEPS'           => round($ieps, 2),
            'Total'          => round($total, 2),
        ];
    }

    /** Valor de una marca @X: del txtref (hasta la siguiente marca @Y:), o null. */
    private static function campoTxtref(string $txt, string $marca): ?string
    {
        if (!preg_match('/@' . $marca . ':(.*?)(?=@[A-Z]:|$)/s', $txt, $m)) return null;
        $v = trim($m[1]);
        return $v === '' ? null : $v;
    }
}
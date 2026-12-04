<?php
class ClientesModel extends Model{

    public $cod;
    public $den;
    public $dom;
    public $col;
    public $del;
    public $ciu;
    public $est;
    public $tel;
    public $fax;
    public $rfc;
    public $tipval;
    public $mtoasg;
    public $mtodis;
    public $mtorep;
    public $cndpag;
    public $diarev;
    public $horrev;
    public $diapag;
    public $horpag;
    public $cto;
    public $obs;
    public $codext;
    public $datcon;
    public $codpos;
    public $pto;
    public $ptosdo;
    public $debsdo;
    public $cresdo;
    public $fmtexp;
    public $arcexp;
    public $polcor;
    public $ultcor;
    public $debnro;
    public $crenro;
    public $debglo;
    public $codtip;
    public $codzon;
    public $codgrp;
    public $codest;
    public $logusu;
    public $logfch;
    public $lognew;
    public $pai;
    public $correo;
    public $dattik;
    public $ptodebacu; 
    public $ptodebfch;
    public $ptocreacu;
    public $ptocrefch;
    public $ptovenacu;
    public $ptovenfch;
    public $domnroext;
    public $domnroint;
    public $datvar;
    public $nroctapag;
    public $tipopepag;
    public $cveest;
    public $cvetra;
    public $geodat;
    public $geolat;
    public $geolng;
    public $taxext;
    public $taxextid;
    public $bcomn1cod;
    public $bcomn1den;
    public $bcomn1cta;
    public $bcomn2cod;
    public $bcomn2den;
    public $bcomn2cta;
    public $bcome1cod;
    public $bcome1den;
    public $bcome1cta;
    public $bcome2cod;
    public $bcome2den;
    public $bcome2cta;
    public $perfis;
    public $perfisnom;
    public $perfisapp;
    public $perfisapm;
    public $curp;
    public $codrefban;
    public $paisat;
    public $satuso;
    public $replegden;
    public $replegrfc;
    public $regfis;
    public $densat;
    public $fchsyn;

    /**
     * @return array|false
     * @throws Exception
     */
    public function get_clients() : array|false {
        $query = 'SELECT cod, abr, den, dom, col FROM Gasolineras ORDER BY abr;';
        return $this->sql->select($query) ?: false ;
    }



    public function get_clients_debit($status) : array|false {

        $query_status = '';
        if ($status== 0){
            $query_status = ' ';
        } elseif ($status == 1) {
            $query_status = ' AND t1.codest = 1';
        } elseif ($status == 2) {
            $query_status = ' AND t1.codest =  0';
        } else {
            return false;
        }
        $query = 'SELECT
                    t1.cod,
                    t1.den,
                    t1.tipval,
                    case
                        When t1.codest = 1  then \'suspendido\'
                        When t1.codest =  0 then \'Activo\'
                        else \'NA\'
                        end as [status],
                    t1.dom,
                    t1.rfc, t1.debsdo
                    FROM [SG12].[dbo].[Clientes] t1
                    where
                    tipval = 4 '. $query_status;
        $params = [];
        return $this->sql->select($query, $params) ?: false ;
    }

    public function get_clients_credit($status) : array|false {
        $query_status = '';
        if ($status == 0) {
            $query_status = ' ';
        } elseif ($status == 1) {
            $query_status = ' AND t1.codest = 1';
        } elseif ($status == 2) {
            $query_status = ' AND t1.codest = 0';
        } else {
            return false;
        }
        $query = 'SELECT
                    t1.cod,
                    t1.den,
                    t1.tipval,
                    CASE
                        WHEN t1.codest = 1 THEN \'Suspendido\'
                        WHEN t1.codest = 0 THEN \'Activo\'
                        ELSE \'NA\'
                    END AS [status],
                    t1.dom,
                    t1.rfc,
                    t1.cresdo,
                    t1.mtoasg,
                    t1.cndpag
                FROM [SG12].[dbo].[Clientes] t1
                WHERE tipval = 3' . $query_status . '
                ORDER BY t1.den';
        return $this->sql->select($query, []) ?: false;
    }

    /**
     * Filtro de consumo propio (TG.dbo.clientes_consumo_propio) sobre la columna de cliente $col.
     * $propio: 'incluir' (sin filtro), 'excluir' (sin consumo propio), 'solo' (solo consumo propio).
     */
    private function consumoPropioFilter(string $propio, string $col) : string {
        $exists = "EXISTS (SELECT 1 FROM [TG].dbo.clientes_consumo_propio cpf WHERE cpf.codcli = {$col} AND cpf.activo = 1)";
        return match ($propio) {
            'excluir' => "AND NOT {$exists}",
            'solo'    => "AND {$exists}",
            default   => '',
        };
    }

    /**
     * Crédito: un despacho cobrado con terminal bancaria (Despachos.rut = 'SBT:...') sin vehículo ni tarjeta del cliente
     * no es consumo a crédito (se pagó con tarjeta bancaria; el cliente solo quedó asignado al facturar). Solo tipval 3.
     */
    private function pagoBancarioFilter(int $tipval, string $alias) : string {
        return $tipval === 3 ? 'AND NOT ' . self::pagoBancarioCond($alias) : '';
    }

    /** Condición SQL (entre paréntesis) del despacho cobrado con terminal bancaria. Única definición: la usa también ConciliacionVentaModel. */
    public static function pagoBancarioCond(string $alias) : string {
        return "(ISNULL({$alias}.rut, '') LIKE 'SBT:%' AND {$alias}.nroveh = 0 AND {$alias}.tar = 0)";
    }

    /**
     * $empresa: 0 = todas, -1 = estaciones sin razón social, >0 = SG12.Empresas.cod.
     * $propio: 'incluir' | 'excluir' | 'solo' (ver consumoPropioFilter). Categoria = categoría de consumo propio o ''.
     */
    public function get_dispatches_by_client(int $from, int $until, int $tipval, int $codcli = 0, int $empresa = 0, string $propio = 'incluir') : array|false {
        $cli_filter = $codcli > 0 ? "AND t1.codcli = {$codcli}" : '';
        $propio_filter = $this->consumoPropioFilter($propio, 't1.codcli');
        $sbt_filter = $this->pagoBancarioFilter($tipval, 't1');
        $query = "SELECT
                    t2.den AS Cliente,
                    t1.codcli,
                    CAST(CONVERT(VARCHAR(10), CAST(t1.fchtrn AS DATETIME) - 1, 23) AS VARCHAR(10)) AS Fecha,
                    t1.hratrn,
                    t1.nrotur,
                    CAST(CONVERT(VARCHAR(10), CAST(t1.fchcor AS DATETIME) - 1, 23) AS VARCHAR(10)) AS FechaCorte,
                    t1.nrotrn,
                    t1.can   AS Litros,
                    t1.mto   AS Monto,
                    t4.abr   AS Estacion,
                    ISNULL(EMP.den, '(Sin razón social)') AS RazonSocial,
                    t3.den as producto,
                    ISNULL(CP.categoria, '') AS Categoria,
                    t1.nroveh,
                    ISNULL(VEH.den, '') AS Vehiculo,
                    ISNULL(VEH.tar, '') AS Tarjeta
                FROM [SG12].[dbo].[Despachos] t1 WITH (NOLOCK)
                LEFT JOIN [SG12].[dbo].[Clientes]    t2 ON t1.codcli = t2.cod
                OUTER APPLY (
                    SELECT TOP (1) cv.den, cv.tar
                    FROM [SG12].[dbo].[ClientesVehiculos] cv WITH (NOLOCK)
                    WHERE cv.codcli = t1.codcli AND cv.nroveh = t1.nroveh
                ) VEH
                LEFT JOIN [SG12].[dbo].[Gasolineras] t4 ON t1.codgas = t4.cod
                LEFT JOIn [SG12].[dbo].[Productos] t3 on t1.codprd = t3.cod
                LEFT JOIN [TG].dbo.Estaciones E WITH (NOLOCK) ON E.Codigo = t1.codgas
                LEFT JOIN [SG12].dbo.Empresas EMP WITH (NOLOCK) ON EMP.cod = E.codemp
                LEFT JOIN [TG].dbo.clientes_consumo_propio CP ON CP.codcli = t1.codcli AND CP.activo = 1
                WHERE t1.fchcor BETWEEN {$from} AND {$until}   -- fecha de corte (igual que ValesR.fch); Fecha mostrada = fchtrn
                    AND t1.codcli > 0
                    AND t2.tipval = {$tipval}
                    {$sbt_filter}
                    AND (? = 0 OR (? = -1 AND EMP.cod IS NULL) OR EMP.cod = ?)
                    {$cli_filter}
                    {$propio_filter}
                ORDER BY t2.den, t1.fchtrn, t1.hratrn";
        return $this->sql->select($query, [$empresa, $empresa, $empresa]) ?: false;
    }

    /**
     * Consumos sumados por cliente (un renglón por cliente, todas sus razones sociales juntas),
     * comparados contra lo que entró en los cortes (SG12.ValesR, mismo origen que Ingresos / Venta por Rubro).
     * Despachos y ValesR se filtran ambos por fecha de corte (Despachos.fchcor = ValesR.fch); PrimerConsumo/UltimoConsumo siguen siendo fchtrn.
     * Cuenta los clientes que solo aparecen de un lado (FULL JOIN), p. ej. PUBLICO EN GENERAL débito sin corte.
     * Un despacho de un cliente que hoy es de otro tipo también entra si su corte lo cobró con el valor del tipo pedido.
     * $tipval: 4 = débito (valor 127), 3 = crédito (valor 28). $codcli: 0 = todos.
     * $empresa: 0 = todas, -1 = estaciones sin razón social, >0 = SG12.Empresas.cod.
     * $propio: 'incluir' | 'excluir' | 'solo' (ver consumoPropioFilter). Categoria = categoría de consumo propio o ''.
     */
    public function get_dispatches_summary_by_client(int $from, int $until, int $tipval = 4, int $codcli = 0, int $empresa = 0, string $propio = 'incluir') : array|false {
        $codval = $tipval === 3 ? 28 : 127;
        $propio_d = $this->consumoPropioFilter($propio, 't1.codcli');
        $propio_r = $this->consumoPropioFilter($propio, 'r.codcli');
        $sbt_d = $this->pagoBancarioFilter($tipval, 't1');
        // El FULL JOIN contra Clientes/CP en una sola consulta hacía que SQL Server eligiera un plan
        // de minutos (222 s medidos en crédito/Diaz Gas, 1 mes). Cada parte tarda ~1-3 s por separado,
        // así que se consultan por separado y se unen en PHP.
        // Despachos: #vx se materializa aparte y se usa con EXISTS. Con el CTE + LEFT JOIN ... OR vx.nrotrn IS NOT NULL
        // el optimizador no podía usar índices en Despachos: en débito (tipval 4) la consulta pasaba de 400 s con
        // paralelismo 16 (2026-12-04, medido con SG12 ya en nivel de compatibilidad 150). Con tabla temporal: ~5 s.
        $qd = "SET NOCOUNT ON;
                DECLARE @d int = ?, @h int = ?, @cli int = ?, @emp int = ?;
                DROP TABLE IF EXISTS #vx;
                -- despachos de clientes que hoy son de otro tipo pero el corte cobró con este valor (ValesR.sec = -nrotrn)
                SELECT DISTINCT vr.codgas, -vr.sec AS nrotrn
                  INTO #vx
                  FROM [SG12].[dbo].[ValesR] vr WITH (NOLOCK)
                  JOIN [SG12].[dbo].[Clientes] vc ON vc.cod = vr.codcli
                 WHERE vr.fch BETWEEN @d - 1 AND @h + 1
                   AND vr.codval = {$codval}
                   AND vc.tipval <> {$tipval}
                OPTION (RECOMPILE);

                SELECT
                    t1.codcli,
                    COUNT(DISTINCT EMP.cod) AS RazonesSociales,
                    COUNT(DISTINCT t1.codgas) AS Estaciones,
                    COUNT(*) AS Despachos,
                    SUM(t1.can) AS Litros,
                    SUM(t1.mto) AS Monto,
                    MIN(t1.fchtrn) AS PrimerFch,
                    MAX(t1.fchtrn) AS UltimoFch
                FROM [SG12].[dbo].[Despachos] t1 WITH (NOLOCK)
                JOIN [SG12].[dbo].[Clientes] t2 ON t1.codcli = t2.cod
                LEFT JOIN [TG].dbo.Estaciones E WITH (NOLOCK) ON E.Codigo = t1.codgas
                LEFT JOIN [SG12].dbo.Empresas EMP WITH (NOLOCK) ON EMP.cod = E.codemp
                WHERE t1.fchcor BETWEEN @d AND @h   -- fecha de corte, igual que ValesR.fch (un despacho de 23:59 pertenece al corte del día siguiente)
                    AND t1.codcli > 0
                    AND (t2.tipval = {$tipval} OR EXISTS (SELECT 1 FROM #vx vx WHERE vx.codgas = t1.codgas AND vx.nrotrn = t1.nrotrn))
                    {$sbt_d}
                    AND (@cli = 0 OR t1.codcli = @cli)
                    AND (@emp = 0 OR (@emp = -1 AND EMP.cod IS NULL) OR EMP.cod = @emp)
                    {$propio_d}
                GROUP BY t1.codcli
                OPTION (RECOMPILE);

                DROP TABLE IF EXISTS #vx;";
        $qr = "SELECT r.codcli, SUM(r.mto) AS MontoCortes
                FROM [SG12].[dbo].[ValesR] r WITH (NOLOCK)
                LEFT JOIN [TG].dbo.Estaciones E WITH (NOLOCK) ON E.Codigo = r.codgas
                LEFT JOIN [SG12].dbo.Empresas EMP WITH (NOLOCK) ON EMP.cod = E.codemp
                WHERE r.fch BETWEEN ? AND ?
                    AND r.codval = ?
                    AND (? = 0 OR r.codcli = ?)
                    AND (? = 0 OR (? = -1 AND EMP.cod IS NULL) OR EMP.cod = ?)
                    {$propio_r}
                GROUP BY r.codcli";
        $d = $this->sql->select($qd, [$from, $until, $codcli, $empresa]) ?: [];
        $r = $this->sql->select($qr, [
            $from, $until, $codval, $codcli, $codcli, $empresa, $empresa, $empresa,
        ]) ?: [];

        $byCli = [];
        foreach ($d as $x) { $byCli[(int)$x['codcli']]['d'] = $x; }
        foreach ($r as $x) { $byCli[(int)$x['codcli']]['r'] = $x; }
        if (!$byCli) { return false; }

        $ids = implode(',', array_map('intval', array_keys($byCli)));
        $names = [];
        foreach ($this->sql->select("SELECT c.cod, c.den, ISNULL(CP.categoria, '') AS categoria
                FROM [SG12].[dbo].[Clientes] c
                LEFT JOIN [TG].dbo.clientes_consumo_propio CP ON CP.codcli = c.cod AND CP.activo = 1
                WHERE c.cod IN ({$ids})") ?: [] as $x) { $names[(int)$x['cod']] = $x; }
        $cats = [];
        foreach ($this->sql->select("SELECT codcli, categoria FROM [TG].dbo.clientes_consumo_propio
                WHERE activo = 1 AND codcli IN ({$ids})") ?: [] as $x) { $cats[(int)$x['codcli']] = (string)$x['categoria']; }

        $fmt = static fn($f) => $f ? date('Y-m-d', strtotime('1900-01-01 +' . ((int)$f - 1) . ' days') ?: 0) : null;
        $out = [];
        foreach ($byCli as $id => $p) {
            $dd = $p['d'] ?? null;
            $monto = $dd ? (float)$dd['Monto'] : 0.0;
            $cortes = isset($p['r']) ? (float)$p['r']['MontoCortes'] : 0.0;
            $out[] = [
                'codcli' => $id,
                'Cliente' => $names[$id]['den'] ?? '(Cliente ' . $id . ')',
                'RazonesSociales' => $dd ? (int)$dd['RazonesSociales'] : 0,
                'Estaciones' => $dd ? (int)$dd['Estaciones'] : 0,
                'Despachos' => $dd ? (int)$dd['Despachos'] : 0,
                'Litros' => number_format($dd ? (float)$dd['Litros'] : 0, 3, '.', ''),
                'Monto' => number_format($monto, 2, '.', ''),
                'MontoCortes' => number_format($cortes, 2, '.', ''),
                'Diferencia' => number_format($monto - $cortes, 2, '.', ''),
                'PrimerConsumo' => $dd ? $fmt($dd['PrimerFch']) : null,
                'UltimoConsumo' => $dd ? $fmt($dd['UltimoFch']) : null,
                'Categoria' => $cats[$id] ?? '',
            ];
        }
        usort($out, static fn($a, $b) => (float)$b['Monto'] <=> (float)$a['Monto']);
        return $out;
    }

    /**
     * Cortes (estación + fecha de corte + turno) donde los despachos de un cliente no cuadran contra SG12.ValesR.
     * Aquí ambos lados van por fecha de corte (Despachos.fchcor = ValesR.fch) para comparar corte contra corte.
     * $tipval: 4 = débito (valor 127), 3 = crédito (valor 28). $empresa igual que en get_dispatches_summary_by_client.
     */
    public function get_cortes_diff_by_client(int $from, int $until, int $tipval, int $codcli, int $empresa = 0) : array|false {
        $codval = $tipval === 3 ? 28 : 127;
        $query = "WITH d AS (
                    SELECT t1.codgas, t1.fchcor AS fch, t1.nrotur, COUNT(*) AS Despachos, SUM(t1.mto) AS Monto
                    FROM [SG12].[dbo].[Despachos] t1 WITH (NOLOCK)
                    LEFT JOIN [TG].dbo.Estaciones E WITH (NOLOCK) ON E.Codigo = t1.codgas
                    LEFT JOIN [SG12].dbo.Empresas EMP WITH (NOLOCK) ON EMP.cod = E.codemp
                    WHERE t1.fchcor BETWEEN ? AND ?
                        AND t1.codcli = ?
                        AND (? = 0 OR (? = -1 AND EMP.cod IS NULL) OR EMP.cod = ?)
                    GROUP BY t1.codgas, t1.fchcor, t1.nrotur
                ), r AS (
                    SELECT r.codgas, r.fch, r.nrotur, SUM(r.mto) AS MontoCortes
                    FROM [SG12].[dbo].[ValesR] r WITH (NOLOCK)
                    LEFT JOIN [TG].dbo.Estaciones E WITH (NOLOCK) ON E.Codigo = r.codgas
                    LEFT JOIN [SG12].dbo.Empresas EMP WITH (NOLOCK) ON EMP.cod = E.codemp
                    WHERE r.fch BETWEEN ? AND ?
                        AND r.codcli = ?
                        AND r.codval = ?
                        AND (? = 0 OR (? = -1 AND EMP.cod IS NULL) OR EMP.cod = ?)
                    GROUP BY r.codgas, r.fch, r.nrotur
                )
                SELECT
                    CONVERT(VARCHAR(10), CAST(COALESCE(d.fch, r.fch) AS DATETIME) - 1, 23) AS FechaCorte,
                    COALESCE(d.nrotur, r.nrotur) AS Turno,
                    G.abr AS Estacion,
                    ISNULL(d.Despachos, 0) AS Despachos,
                    CAST(ISNULL(d.Monto, 0) AS decimal(18,2)) AS Monto,
                    CAST(ISNULL(r.MontoCortes, 0) AS decimal(18,2)) AS MontoCortes,
                    CAST(ISNULL(d.Monto, 0) - ISNULL(r.MontoCortes, 0) AS decimal(18,2)) AS Diferencia
                FROM d
                FULL JOIN r ON r.codgas = d.codgas AND r.fch = d.fch AND r.nrotur = d.nrotur
                LEFT JOIN [SG12].[dbo].[Gasolineras] G ON G.cod = COALESCE(d.codgas, r.codgas)
                WHERE ABS(ISNULL(d.Monto, 0) - ISNULL(r.MontoCortes, 0)) >= 0.01
                ORDER BY COALESCE(d.fch, r.fch), G.abr, COALESCE(d.nrotur, r.nrotur)";
        return $this->sql->select($query, [
            $from, $until, $codcli, $empresa, $empresa, $empresa,
            $from, $until, $codcli, $codval, $empresa, $empresa, $empresa,
        ]) ?: false;
    }

    /**
     * @param $codcli
     * @param $tar
     * @return int|false
     * @throws Exception
     */
    public function findClientForm($codcli, $tar) : int|false {
        // Si código de cliente esta vacio
        if (!empty($codcli)) {
            $query = 'SELECT TOP (1) * FROM [SG12].[dbo].[Clientes] WHERE cod = ?;';
            return ($rs=$this->sql->select($query, [$codcli])) ? $rs[0]['cod'] : false ;
        }

        if (!empty($tar)) {
            $query = 'SELECT TOP (1) t1.* FROM [SG12].[dbo].[Clientes] t1 LEFT JOIN [SG12].[dbo].[ClientesVehiculos] t2 ON t1.cod = codcli WHERE tar = ?;';
            return ($rs=$this->sql->select($query, [$tar])) ? $rs[0]['cod'] : false ;
        }
        return false;
    }

    /**
     * @param $codcli
     * @return array|false
     * @throws Exception
     */
    function getClient($codcli) : array|false {
        $query = 'SELECT TOP (1) cod, den Nombre, dom Domicilio, col colonia, ciu Ciudad, est Estado, rfc, correo, CASE tipval
                        WHEN 3 THEN N\'CRÉDITO\'
                        WHEN 4 THEN N\'DÉBITO\'
                        ELSE \'OTRO\'
                    END AS Tipo
                FROM [SG12].[dbo].[Clientes] WHERE cod = ?;
                ';
        return ($rs=$this->sql->select($query, [$codcli])) ? $rs[0] : false ;
    }

    function search_client($den) {
        $query = "SELECT cod, den FROM [dbo].[Clientes] WHERE tipval IN (3,4) AND den LIKE '%{$den}%'";
        return $this->sql->select($query);
    }

    function search_credit_and_debits_clients() {
        $query = "SELECT cod, den FROM [SG12].[dbo].[Clientes] WHERE tipval IN (3,4);";
        return $this->sql->select($query);
    }

    function get_debit_clients_list() : array {
        $query = "SELECT cod, den FROM [SG12].[dbo].[Clientes] WHERE tipval = 4 and codest =0  ORDER BY den;";
        return $this->sql->select($query) ?: [];
    }
    function get_credit_clients_list() : array {
        $query = "SELECT cod, den FROM [SG12].[dbo].[Clientes] WHERE tipval = 3 and codest =0  ORDER BY den;";
        return $this->sql->select($query) ?: [];
    }

    /**
     * Crédito y débito en una sola lista, cada renglón etiquetado con su tipo.
     * Para pantallas con un único <select> de cliente (ej. Expediente de
     * facturas) donde el tipo es informativo y no un filtro previo.
     */
    function get_credit_debit_clients_list() : array {
        $query = "SELECT cod, den,
                         CASE tipval WHEN 3 THEN N'Crédito' ELSE N'Débito' END AS tipo
                  FROM [SG12].[dbo].[Clientes]
                  WHERE tipval IN (3,4) AND codest = 0
                  ORDER BY den;";
        return $this->sql->select($query) ?: [];
    }

    /* ===================================================================== */
    /* Clientes de contado (/operations/clientes_contado)                    */
    /* No se replican a SG12, se leen y editan directamente en la estación   */
    /* vía linked server (mismo patrón que MermaDiariaModel::get_cortes_fisicos). */
    /* ===================================================================== */

    /** Servidor (linked server) y base de datos de una estación. */
    public function get_estacion_conexion(int $codgas) : ?array {
        $rs = $this->sql->selectSafe(
            'SELECT Servidor, BaseDatos, Nombre FROM [TG].[dbo].[Estaciones] WHERE Codigo = ?;',
            [$codgas]);
        return ($rs && !empty($rs[0]['Servidor']) && !empty($rs[0]['BaseDatos'])) ? $rs[0] : null;
    }

    /**
     * Límite de filas que se traen en una sola llamada de search_contado_por_estacion().
     * La tabla Clientes de cada estación tiene ~230k filas de tipval=0
     * (facturación de mostrador acumulada desde 2022); traerla completa
     * revienta la memoria de PHP (se confirmó en producción: fatal error de
     * memoria agotada al dejar el término vacío). 5000 es holgado para
     * cualquier búsqueda real y sigue siendo una red de seguridad, no un
     * límite que el usuario vaya a alcanzar filtrando por nombre/RFC/código.
     */
    public const CONTADO_MAX_ROWS = 5000;

    /**
     * Estatus (Clientes.codest) que existen en las estaciones para clientes de
     * contado. Revisado 2026-11-23 en las estaciones 2, 3, 5 y en SG12: solo
     * aparecen 0, 1 y -1 (-1 = dado de baja, ~125k de ~234k filas).
     */
    public const CONTADO_ESTATUS = [
        0  => 'Activo',
        1  => 'Suspendido',
        -1 => 'Deshabilitado',
    ];

    /**
     * Busca clientes con tipval distinto de 3 (Crédito) y 4 (Débito) en UNA
     * estación, por nombre/RFC/código. El filtro y el TOP van en la consulta
     * remota, no en PHP, porque la tabla jamás se debe traer completa (ver
     * CONTADO_MAX_ROWS). Con $termino vacío, regresa los últimos registrados
     * (por logfch) hasta el límite. $estatus (clave de CONTADO_ESTATUS) filtra
     * en la consulta remota para que el TOP aplique después del filtro;
     * null = todos.
     *
     * @return array|false false = error de conexión/consulta en la estación
     */
    public function search_contado_por_estacion(string $servidor, string $baseDatos, string $termino, ?int $estatus = null) : array|false {
        $top     = self::CONTADO_MAX_ROWS;
        $columnas = "cod, den, dom, rfc, regfis, codpos, tel, correo, tipval, logfch, codest,
                    CASE WHEN codest = 1 THEN 'Suspendido' WHEN codest = 0 THEN 'Activo'
                         WHEN codest = -1 THEN 'Deshabilitado' ELSE 'NA' END AS estatus";
        $select = "SELECT TOP {$top} {$columnas}
                  FROM [{$baseDatos}].dbo.Clientes
                  WHERE tipval NOT IN (3,4)";
        if ($estatus !== null && array_key_exists($estatus, self::CONTADO_ESTATUS)) {
            $select .= " AND codest = {$estatus}"; // int validado contra la lista
        }

        if ($termino === '') {
            $inner = $select . " ORDER BY logfch DESC";
        } else {
            // Escapa para el literal T-SQL interno (nivel 1); el wrap de OPENQUERY
            // de abajo vuelve a escapar TODO $inner (nivel 2, incluye este term).
            $term = str_replace("'", "''", $termino);
            $inner = $select .
                " AND (den LIKE '%{$term}%' OR rfc LIKE '%{$term}%' OR CAST(cod AS VARCHAR(20)) LIKE '%{$term}%')
                  ORDER BY den";
        }

        $query = sprintf(
            "SELECT * FROM OPENQUERY([%s], '%s');",
            $servidor,
            str_replace("'", "''", $inner)
        );
        return $this->sql->selectSafe($query);
    }

    /**
     * Última factura (DocumentosC tip=3, incluidas las canceladas) de cada cliente, en
     * cualquier estación: el cliente de contado puede facturar fuera de la
     * estación donde se dio de alta. Usa IX_DocumentosCOpr (codopr, fch, codgas)
     * (con pista explícita) y un TOP 1 por cliente. Los códigos (enteros ya validados) se cargan a
     * una tabla temporal en bloques de 1000 (límite de VALUES); SG12 está en
     * compatibilidad 110, así que no hay STRING_SPLIT ni OPENJSON.
     *
     * @param int[] $codigos
     * @return array<int, array{Factura:int, Fecha:string, CodigoEstacion:int, Estacion:string, Cancelada:bool}> por código de cliente;
     *         false = falló la consulta (la búsqueda de clientes sigue funcionando sin la columna)
     */
    public function get_ultima_factura_por_cliente(array $codigos) : array|false {
        $codigos = array_values(array_unique(array_filter(array_map('intval', $codigos))));
        if (!$codigos) return [];

        $inserts = '';
        foreach (array_chunk($codigos, 1000) as $bloque) {
            $inserts .= 'INSERT INTO #k (cod) VALUES (' . implode('),(', $bloque) . ");\n";
        }

        $query = "
            SET NOCOUNT ON;
            DROP TABLE IF EXISTS #k;
            CREATE TABLE #k (cod int NOT NULL PRIMARY KEY);
            {$inserts}
            -- 1) Última factura por cliente. INDEX(IX_DocumentosCOpr) explícito: sin
            --    la pista el optimizador cambia de plan según el filtro (de ~1 s a
            --    45-80 s con 5000 clientes, medido 2026-11-27). txtref (text) se lee
            --    después, solo para las facturas elegidas.
            DROP TABLE IF EXISTS #f;
            SELECT k.cod, f.nro, f.codgas, f.fch
              INTO #f
              FROM #k k
             CROSS APPLY (
                   SELECT TOP 1 c.nro, c.codgas, c.fch
                     FROM [SG12].dbo.DocumentosC c WITH (NOLOCK, INDEX(IX_DocumentosCOpr))
                    WHERE c.codopr = k.cod AND c.tip = 3
                    ORDER BY c.fch DESC, c.nro DESC
             ) f;

            -- 2) Cancelada o no, solo para esas facturas (por PK)
            SELECT f.cod, f.nro, f.codgas,
                   CONVERT(varchar(10), DATEADD(day, f.fch - 1, '19000101'), 23) AS fecha,
                   CASE WHEN f.codgas = 0 THEN 'Corporativo' ELSE e.Nombre END AS estacion,
                   CASE WHEN CAST(c.txtref AS varchar(20)) LIKE '@N:CANCELAD%' THEN 1 ELSE 0 END AS cancelada
              FROM #f f
              JOIN [SG12].dbo.DocumentosC c WITH (NOLOCK) ON c.nro = f.nro AND c.tip = 3 AND c.codgas = f.codgas
              LEFT JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = f.codgas;
            DROP TABLE IF EXISTS #k, #f;";
        $rs = $this->sql->selectSafe($query);
        if ($rs === false) return false;

        $out = [];
        foreach ($rs as $r) {
            $out[(int)$r['cod']] = [
                'Factura'        => (int)$r['nro'],
                'Fecha'          => $r['fecha'],
                'CodigoEstacion' => (int)$r['codgas'],
                'Estacion'       => $r['estacion'] ?? ('Estación ' . $r['codgas']),
                'Cancelada'      => (bool)$r['cancelada'],
            ];
        }
        return $out;
    }

    /** Claves de c_UsoCFDI que aparecen en facturas de mostrador (las demás se muestran solo con la clave). */
    private const USO_CFDI = [
        'G01' => 'Adquisición de mercancías',
        'G02' => 'Devoluciones, descuentos o bonificaciones',
        'G03' => 'Gastos en general',
        'I08' => 'Otra maquinaria y equipo',
        'S01' => 'Sin efectos fiscales',
        'CP01' => 'Pagos',
        'P01' => 'Por definir',
    ];

    private const METODO_PAGO = [
        'PUE' => 'Pago en una sola exhibición',
        'PPD' => 'Pago en parcialidades o diferido',
    ];

    /**
     * Detalle completo de una factura de venta (DocumentosC tip=3 + conceptos
     * de Documentos). Importes en Documentos vienen en centavos; el importe de
     * cada concepto (mto) ya incluye IEPS y el IVA va aparte (mtoiva). La línea
     * nroitm = -1 es el renglón contable del IVA, no un concepto. Las facturas
     * canceladas no conservan conceptos en Documentos.
     *
     * @return array|null|false null = no existe; false = falló la consulta
     */
    public function get_factura_detalle(int $codgas, int $nro) : array|null|false {
        $cab = $this->sql->selectSafe("
            SELECT c.nro, c.codgas, c.codopr,
                   CONVERT(varchar(10), DATEADD(day, c.fch - 1, '19000101'), 23) AS fecha,
                   CONVERT(varchar(10), DATEADD(day, c.vto - 1, '19000101'), 23) AS vencimiento,
                   CONVERT(varchar(19), c.lognew, 120) AS creada,
                   CONVERT(varchar(19), c.logfch, 120) AS modificada,
                   CAST(c.txtref AS nvarchar(1000)) AS txtref,
                   c.satuid, c.satuso, c.satmdp,
                   CASE WHEN c.codgas = 0 THEN 'Corporativo' ELSE e.Nombre END AS estacion,
                   cl.den AS cliente, cl.rfc AS cliente_rfc,
                   em.den AS empresa, em.rfc AS empresa_rfc
              FROM [SG12].dbo.DocumentosC c WITH (NOLOCK)
              LEFT JOIN [TG].[dbo].[Estaciones] e ON e.Codigo = c.codgas
              LEFT JOIN [SG12].dbo.Clientes cl WITH (NOLOCK) ON cl.cod = c.codopr
              LEFT JOIN [SG12].dbo.Empresas em WITH (NOLOCK) ON em.cod = c.codemp
             WHERE c.nro = ? AND c.tip = 3 AND c.codgas = ?;", [$nro, $codgas]);
        if ($cab === false) return false;
        if (!$cab) return null;
        $c = $cab[0];

        // PK_Documentos explícito: Documentos es un heap de ~112M filas y sin la pista el optimizador escanea
        $lineas = $this->sql->selectSafe("
            SELECT d.nroitm, d.codprd, p.den AS producto, d.can, d.pre,
                   d.mto / 100.0 AS importe, d.mtoiva / 100.0 AS iva, d.mtoiie / 100.0 AS ieps
              FROM [SG12].dbo.Documentos d WITH (NOLOCK, INDEX(PK_Documentos))
              LEFT JOIN [SG12].dbo.Productos p WITH (NOLOCK) ON p.cod = d.codprd
             WHERE d.nro = ? AND d.tip = 3 AND d.codgas = ?
             ORDER BY d.nroitm;", [$nro, $codgas]);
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

        $txtref = trim((string)$c['txtref']);
        $cancelada = stripos($txtref, '@N:CANCELAD') === 0;
        $nota = trim(preg_replace('/^@N:/', '', $txtref));
        $uso = trim((string)$c['satuso']);
        $mdp = trim((string)$c['satmdp']);

        return [
            'Factura'        => (int)$c['nro'],
            'CodigoEstacion' => (int)$c['codgas'],
            'Estacion'       => $c['estacion'] ?? ('Estación ' . $c['codgas']),
            'Fecha'          => $c['fecha'],
            'Vencimiento'    => $c['vencimiento'],
            'Creada'         => $c['creada'],
            'Modificada'     => $c['modificada'],
            'CodigoCliente'  => (int)$c['codopr'],
            'Cliente'        => $c['cliente'] !== null ? trim($c['cliente']) : null,
            'ClienteRFC'     => $c['cliente_rfc'] !== null ? trim($c['cliente_rfc']) : null,
            'Empresa'        => $c['empresa'] !== null ? trim($c['empresa']) : null,
            'EmpresaRFC'     => $c['empresa_rfc'] !== null ? trim($c['empresa_rfc']) : null,
            'UUID'           => trim((string)$c['satuid']) ?: null,
            'UsoCFDI'        => $uso === '' ? null : trim($uso . ' - ' . (self::USO_CFDI[$uso] ?? ''), ' -'),
            'MetodoPago'     => $mdp === '' ? null : trim($mdp . ' - ' . (self::METODO_PAGO[$mdp] ?? ''), ' -'),
            'Cancelada'      => $cancelada,
            'Nota'           => $nota === '' ? null : $nota,
            'Conceptos'      => $conceptos,
            // Sin conceptos (cancelada) no hay desglose: el total sale de lo que quede en Documentos
            'Subtotal'       => round($subtotal, 2),
            'IVA'            => round($iva, 2),
            'IEPS'           => round($ieps, 2),
            'Total'          => round($total, 2),
        ];
    }

    /** Valores actuales (den/rfc/regfis/codpos/correo/codest) de un cliente en la estación, para capturar el "anterior" antes de editar. */
    public function get_cliente_contado_actual(array $est, int $cod) : ?array {
        $inner = "SELECT cod, den, rfc, regfis, codpos, correo, codest FROM [{$est['BaseDatos']}].dbo.Clientes WHERE cod = {$cod}";
        $query = sprintf("SELECT * FROM OPENQUERY([%s], '%s');", $est['Servidor'], str_replace("'", "''", $inner));
        $rs = $this->sql->selectSafe($query);
        return ($rs && count($rs) === 1) ? $rs[0] : null;
    }

    /**
     * Edita razón social/RFC/régimen fiscal/código postal/correo/estatus de un cliente de contado.
     * Política todo o nada: primero se actualiza la estación (fuente de
     * verdad); si la réplica a SG12 falla, se revierte la estación y no queda
     * ningún cambio aplicado. Solo se registra en la bitácora cuando ambos
     * lados quedaron correctos.
     */
    public function update_cliente_contado(int $codgas, int $cod, string $den, string $rfc, ?string $regfis, string $codpos, ?string $correo, int $codest, int $usuario) : array {
        $est = $this->get_estacion_conexion($codgas);
        if (!$est) {
            return ['success' => false, 'message' => 'Estación sin servidor/base de datos configurados.'];
        }

        $actual = $this->get_cliente_contado_actual($est, $cod);
        if (!$actual) {
            return ['success' => false, 'message' => 'No se identificó exactamente un cliente con ese código en la estación.'];
        }

        // Correo vacío sobre uno que ya era NULL: se conserva NULL en vez de escribir ''.
        $correo = ($correo === '' && $actual['correo'] === null) ? null : $correo;
        // Igual con el régimen: sin elegir sobre uno que era NULL se queda NULL.
        $regfis = ($regfis === '' && $actual['regfis'] === null) ? null : $regfis;

        $inner = "SELECT cod, den, rfc, regfis, codpos, correo, codest FROM [{$est['BaseDatos']}].dbo.Clientes WHERE cod = {$cod}";
        $updateSql = sprintf("UPDATE OPENQUERY([%s], '%s') SET den = ?, rfc = ?, regfis = ?, codpos = ?, correo = ?, codest = ?;",
            $est['Servidor'], str_replace("'", "''", $inner));

        // 1) Estación (updateSafe: no debe morir el proceso si la estación no responde)
        $okEstacion = $this->sql->updateSafe($updateSql, [$den, $rfc, $regfis, $codpos, $correo, $codest]);
        if ($okEstacion === false) {
            return ['success' => false, 'message' => 'No se pudo actualizar el cliente en la estación. No se realizó ningún cambio.'];
        }
        if ($okEstacion === 0) {
            // get_cliente_contado_actual ya confirmó que la fila existía: si
            // el UPDATE no tocó ninguna, algo la borró/cambió entre medio.
            return ['success' => false, 'message' => 'El cliente ya no se encontró en la estación al momento de guardar. No se realizó ningún cambio.'];
        }

        // 2) Corporativo. rowCount() = 0 (sin error) significa que SG12 aún
        // no tiene este cliente replicado desde la estación — se trata igual
        // que un fallo real: no queda ningún cambio a medias.
        $okSg12 = $this->sql->updateSafe(
            'UPDATE [SG12].[dbo].[Clientes] SET den = ?, rfc = ?, regfis = ?, codpos = ?, correo = ?, codest = ? WHERE cod = ?;',
            [$den, $rfc, $regfis, $codpos, $correo, $codest, $cod]
        );

        if (!$okSg12) {
            $noReplicadoAun = ($okSg12 === 0);

            // Compensar: regresar la estación a sus valores anteriores
            $revertOk = $this->sql->updateSafe($updateSql, [$actual['den'], $actual['rfc'], $actual['regfis'], $actual['codpos'], $actual['correo'], $actual['codest']]);
            if ($revertOk === false) {
                error_log("update_cliente_contado: INCONSISTENCIA codgas={$codgas} cod={$cod} — SG12 falló y la reversión en la estación también falló. Requiere corrección manual.");
                return ['success' => false, 'message' => 'Error crítico: el corporativo no se actualizó y tampoco se pudo revertir el cambio en la estación. Contacte a sistemas.'];
            }

            $motivo = $noReplicadoAun
                ? 'Este cliente todavía no está replicado en el corporativo (SG12).'
                : 'No se pudo actualizar el corporativo.';
            return ['success' => false, 'message' => "{$motivo} El cambio fue revertido en la estación. No se guardó nada."];
        }

        // Ambos lados OK: bitácora por cada campo que realmente cambió
        $cambios = [
            'den'    => [$actual['den'], $den],
            'rfc'    => [$actual['rfc'], $rfc],
            'regfis' => [$actual['regfis'], $regfis],
            'codpos' => [$actual['codpos'], $codpos],
            'correo' => [$actual['correo'], $correo],
            'codest' => [$actual['codest'], $codest],
        ];
        foreach ($cambios as $campo => [$anterior, $nuevo]) {
            if ((string)$anterior === (string)$nuevo) continue;
            try {
                // Los dos UPDATE reales ya quedaron aplicados: un fallo aquí
                // (p. ej. la tabla de bitácora aún no existe) no debe tumbar
                // la respuesta de éxito, solo queda sin registrar.
                $this->sql->insert(
                    'INSERT INTO [TG].[dbo].[clientes_contado_log]
                        (usuario, codgas, cod, campo, valor_anterior, valor_nuevo, sg12_sync)
                     VALUES (?, ?, ?, ?, ?, ?, 1);',
                    [$usuario, $codgas, $cod, $campo, $anterior, $nuevo]
                );
            } catch (Throwable $e) {
                error_log("update_cliente_contado: no se pudo escribir bitácora ({$campo}, cod={$cod}): " . $e->getMessage());
            }
        }

        return ['success' => true, 'message' => 'Cliente actualizado correctamente en la estación y en el corporativo.'];
    }

// Para el reporte de antiguedad de saldos

// Obtiene opciones para el <select> de estaciones
    public function get_gasolineras(): array
    {
        $query = "SELECT cod, den FROM [SG12].dbo.Gasolineras WHERE ISNULL(codest,0) <> -1 and cod not in (0,4,20) ORDER BY den";
        return $this->sql->select($query, []) ?: [];
    }

// Reporte estricto: CtaDde=CtaHta y GasDde=GasHta (SIN rangos)
public function get_balance_age(int $cta, int $gas): array|false
{
    $sql = <<<SQL
SET NOCOUNT ON;

DROP TABLE IF EXISTS #MovPen;

CREATE TABLE #MovPen (
  codopr INT NULL, nrocta INT NULL, codgas INT NULL, tipope TINYINT NULL,
  nroope INT NULL, tipmov TINYINT NULL, tipant TINYINT NULL, nroant INT NULL,
  tipopr TINYINT NULL, fchope INT NULL, fchvto INT NULL, mtoopeori FLOAT NULL,
  mtoopecnv FLOAT NULL, mtopenori FLOAT NULL, tipref TINYINT NULL, nroref INT NULL,
  gasori INT NULL
);

INSERT INTO #MovPen
EXEC [SG12].dbo.sp_SelMovPen
  @Tip    = 1,
  @OprDde = 0,
  @OprHta = 2147483647,
  @CtaDde = ?,
  @CtaHta = ?,
  @GasDde = ?,
  @GasHta = ?;

;WITH Base AS (
  SELECT
    M.codopr,
    M.codgas,
    M.tipope,
    M.mtopenori,
    CONVERT(date, DATEADD(DAY, M.fchope - 1, '19000101')) AS fchope_dt,
    CONVERT(date, DATEADD(DAY, M.fchvto - 1, '19000101')) AS fchvto_dt,
    C.den    AS Cliente,
    C.mtoasg AS Credito,
    C.cndpag AS [cond. pago],
    G.den    AS Estacion
  FROM #MovPen AS M
  LEFT JOIN [SG12].dbo.Clientes    AS C ON C.cod = M.codopr
  LEFT JOIN [SG12].dbo.Gasolineras AS G ON G.cod = M.codgas
  WHERE C.codest <> -1
    AND C.tipval = 3
    AND C.cod NOT IN (37106,37173)          -- excluir clientes
    AND M.tipope <> 101
    -- Excluir solo negativos con fchope <= 2022-09-30
    AND NOT (
      M.mtopenori < 0
      AND CONVERT(date, DATEADD(DAY, M.fchope - 1, '19000101')) <= '2022-09-30'
    )
),
Ultimos AS (
  SELECT
    B.codopr,
    B.codgas,
    MAX(CASE WHEN B.tipope = 3 THEN B.fchope_dt END)      AS max_fchope_deb,
    MAX(CASE WHEN B.tipope IN (4,6) THEN B.fchope_dt END) AS max_fchope_cred
  FROM Base B
  GROUP BY B.codopr, B.codgas
),
Resultados AS (
  SELECT
    B.codopr,
    B.Cliente,
    B.codgas,
    B.Estacion,
    CONVERT(varchar(10), U.max_fchope_deb , 23) AS [ult. deb.],
    CONVERT(varchar(10), U.max_fchope_cred, 23) AS [ult. cred.],
    MAX(B.Credito)      AS Credito,
    MAX(B.[cond. pago]) AS [cond. pago],

    -- Saldo actual
    SUM(B.mtopenori/100.0) AS [Saldo actual],

    -- Por vencer
    SUM(CASE 
          WHEN B.fchvto_dt >= CAST(GETDATE() AS date) THEN B.mtopenori/100.0
          ELSE 0
        END) AS [Por vencer],

    -- Buckets vencidos
    SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 1 AND 15
             THEN B.mtopenori/100.0 ELSE 0 END) AS [1-15],

    SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 16 AND 30
             THEN B.mtopenori/100.0 ELSE 0 END) AS [16-30],

    SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 31 AND 45
             THEN B.mtopenori/100.0 ELSE 0 END) AS [31-45],

    SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) > 45
             THEN B.mtopenori/100.0 ELSE 0 END) AS [45+],

    -- Total vencido
    (
      SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 1 AND 15
               THEN B.mtopenori/100.0 ELSE 0 END)
    + SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 16 AND 30
               THEN B.mtopenori/100.0 ELSE 0 END)
    + SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 31 AND 45
               THEN B.mtopenori/100.0 ELSE 0 END)
    + SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) > 45
               THEN B.mtopenori/100.0 ELSE 0 END)
    ) AS [Total vencido],

    -- % de vencimiento = Total vencido / Crédito
    CASE
      WHEN NULLIF(MAX(B.Credito),0) IS NULL THEN NULL
      ELSE (
        (
          SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 1 AND 15
                   THEN B.mtopenori/100.0 ELSE 0 END)
        + SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 16 AND 30
                   THEN B.mtopenori/100.0 ELSE 0 END)
        + SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 31 AND 45
                   THEN B.mtopenori/100.0 ELSE 0 END)
        + SUM(CASE WHEN DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) > 45
                   THEN B.mtopenori/100.0 ELSE 0 END)
        ) / NULLIF(MAX(B.Credito),0)
      ) * 100.0
    END AS [% de vencimiento]
  FROM Base B
  LEFT JOIN Ultimos U ON U.codopr = B.codopr AND U.codgas = B.codgas
  GROUP BY B.codopr, B.Cliente, B.codgas, B.Estacion, U.max_fchope_deb, U.max_fchope_cred
)
SELECT *
FROM Resultados
WHERE [Saldo actual] > 0
ORDER BY codopr, codgas;

DROP TABLE IF EXISTS #MovPen;
SQL;

    // Orden de parámetros: CtaDde, CtaHta, GasDde, GasHta (estrictos)
    $params = [$cta, $cta, $gas, $gas];
    return $this->sql->select($sql, $params) ?: false;
}


public function get_balance_age_detalle(int $cta, int $gas): array|false
{
    $sql = <<<SQL
SET NOCOUNT ON;

DROP TABLE IF EXISTS #MovPen;

CREATE TABLE #MovPen (
  codopr INT NULL, nrocta INT NULL, codgas INT NULL, tipope TINYINT NULL,
  nroope INT NULL, tipmov TINYINT NULL, tipant TINYINT NULL, nroant INT NULL,
  tipopr TINYINT NULL, fchope INT NULL, fchvto INT NULL, mtoopeori FLOAT NULL,
  mtoopecnv FLOAT NULL, mtopenori FLOAT NULL, tipref TINYINT NULL, nroref INT NULL,
  gasori INT NULL
);

INSERT INTO #MovPen
EXEC [SG12].dbo.sp_SelMovPen
  @Tip    = 1,
  @OprDde = 0,
  @OprHta = 2147483647,
  @CtaDde = ?,
  @CtaHta = ?,
  @GasDde = ?,
  @GasHta = ?;

;WITH Base AS (
  SELECT
    M.codopr,
    M.codgas,
    M.tipope,
    M.nroope,
    M.mtopenori,
    CONVERT(date, DATEADD(DAY, M.fchope - 1, '19000101')) AS fchope_dt,
    CONVERT(date, DATEADD(DAY, M.fchvto - 1, '19000101')) AS fchvto_dt,
    C.den    AS Cliente,
    C.mtoasg AS Credito,
    C.cndpag AS [cond. pago],
    C.correo AS correo,
    G.den    AS Estacion
  FROM #MovPen AS M
  LEFT JOIN [SG12].dbo.Clientes    AS C ON C.cod = M.codopr
  LEFT JOIN [SG12].dbo.Gasolineras AS G ON G.cod = M.codgas
  WHERE C.codest <> -1
    AND C.tipval = 3
    AND C.cod NOT IN (37106,37173)          -- excluir clientes
    AND M.tipope <> 101
    -- Excluir solo negativos con fchope <= 2022-09-30
    AND NOT (
      M.mtopenori < 0
      AND CONVERT(date, DATEADD(DAY, M.fchope - 1, '19000101')) <= '2022-09-30'
    )
),
-- Mantener únicamente (cliente, estación) con saldo > 0
SaldosPositivos AS (
  SELECT
    B.codopr,
    B.codgas
  FROM Base B
  GROUP BY B.codopr, B.codgas
  HAVING SUM(B.mtopenori/100.0) > 0
),
Detalles AS (
  SELECT
    B.codopr,
    B.codgas,
    B.Cliente,
    B.Estacion,
    B.[cond. pago],
    B.Credito,
    B.nroope,
    (B.nroope - 1700000000) AS nrofac,
    B.fchope_dt,
    B.fchvto_dt,
    B.correo,
    CAST(B.mtopenori/100.0 AS decimal(18,2)) AS [Saldo actual],
    CAST(CASE WHEN B.fchvto_dt >= CAST(GETDATE() AS date)
              THEN B.mtopenori/100.0 ELSE 0 END AS decimal(18,2)) AS [Por vencer],
    CAST(CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
               AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 1 AND 15
              THEN B.mtopenori/100.0 ELSE 0 END AS decimal(18,2)) AS [1-15],
    CAST(CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
               AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 16 AND 30
              THEN B.mtopenori/100.0 ELSE 0 END AS decimal(18,2)) AS [16-30],
    CAST(CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
               AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 31 AND 45
              THEN B.mtopenori/100.0 ELSE 0 END AS decimal(18,2)) AS [31-45],
    CAST(CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
               AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) > 45
              THEN B.mtopenori/100.0 ELSE 0 END AS decimal(18,2)) AS [45+],
    CAST((
          CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
                 AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 1 AND 15
               THEN B.mtopenori/100.0 ELSE 0 END
        + CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
                 AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 16 AND 30
               THEN B.mtopenori/100.0 ELSE 0 END
        + CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
                 AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) BETWEEN 31 AND 45
               THEN B.mtopenori/100.0 ELSE 0 END
        + CASE WHEN B.fchvto_dt < CAST(GETDATE() AS date)
                 AND DATEDIFF(DAY, B.fchvto_dt, CAST(GETDATE() AS date)) > 45
               THEN B.mtopenori/100.0 ELSE 0 END
        ) AS decimal(18,2)) AS [Total vencido]
  FROM Base B
  INNER JOIN SaldosPositivos SP
          ON SP.codopr = B.codopr
         AND SP.codgas = B.codgas
)
SELECT *
FROM Detalles
ORDER BY codopr, Cliente, codgas, Estacion, fchope_dt, fchvto_dt;

DROP TABLE IF EXISTS #MovPen;
SQL;

    // Orden de parámetros: CtaDde, CtaHta, GasDde, GasHta (estrictos)
    $params = [$cta, $cta, $gas, $gas];
    return $this->sql->select($sql, $params) ?: false;
}

// ── Estado de cuenta ────────────────────────────────────────────────────────

/**
 * Movimientos de un cliente de crédito en el periodo (fechas internas int).
 * Fuente: MovimientosAnl, mismos filtros que sp_SelMovPen / antigüedad de saldos.
 */
public function get_account_statement_credit(int $from, int $until, int $codcli) : array|false {
    $query = "
        SELECT
            M.tipope,
            G.den AS Estacion,
            CONVERT(varchar(10), DATEADD(DAY, M.fchope - 1, '19000101'), 23) AS Fecha,
            CONVERT(varchar(10), DATEADD(DAY, M.fchvto - 1, '19000101'), 23) AS Vencimiento,
            CASE WHEN M.tipope = 3      THEN 'CARGO (factura)'
                 WHEN M.tipope IN (4,6) THEN 'ABONO (pago / nota de crédito)'
                 ELSE 'OTRO (' + CAST(M.tipope AS varchar) + ')' END AS Movimiento,
            CASE
              WHEN M.nroope BETWEEN 1100000000 AND 1199999999 THEN 'C ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1200000000 AND 1299999999 THEN 'D ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1300000000 AND 1399999999 THEN 'E ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1500000000 AND 1599999999 THEN 'G ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1700000000 AND 1799999999 THEN 'I ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1900000000 AND 1999999999 THEN 'K ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 2000000000 AND 2099999999 THEN 'T ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 2100000000 AND 2499999999 THEN 'Z ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              ELSE CAST(M.nroope AS varchar(10))
            END AS Documento,
            CAST(M.mtoopeori/100.0 AS decimal(18,2)) AS Importe,
            CAST(M.mtopenori/100.0 AS decimal(18,2)) AS Pendiente,
            CASE WHEN M.mtopenori = 0            THEN 'Saldado'
                 WHEN M.mtopenori = M.mtoopeori  THEN 'Sin aplicar'
                 ELSE 'Parcial' END AS Estatus,
            CASE
              WHEN ISNULL(M.nroref, 0) = 0 THEN ''
              WHEN M.nroref BETWEEN 1100000000 AND 1199999999 THEN 'C ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              WHEN M.nroref BETWEEN 1200000000 AND 1299999999 THEN 'D ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              WHEN M.nroref BETWEEN 1300000000 AND 1399999999 THEN 'E ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              WHEN M.nroref BETWEEN 1500000000 AND 1599999999 THEN 'G ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              WHEN M.nroref BETWEEN 1700000000 AND 1799999999 THEN 'I ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              WHEN M.nroref BETWEEN 1900000000 AND 1999999999 THEN 'K ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              WHEN M.nroref BETWEEN 2000000000 AND 2099999999 THEN 'T ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              WHEN M.nroref BETWEEN 2100000000 AND 2499999999 THEN 'Z ' + SUBSTRING(CAST(M.nroref AS varchar(10)),4,10)
              ELSE CAST(M.nroref AS varchar(10))
            END AS Referencia
        FROM [SG12].dbo.MovimientosAnl M WITH (NOLOCK)
        LEFT JOIN [SG12].dbo.Gasolineras G ON G.cod = M.codgas
        WHERE M.tipopr = 1
          AND M.tipmov = 1
          AND M.tipope <> 101
          AND M.codopr = ?
          AND M.fchope BETWEEN ? AND ?
        ORDER BY M.fchope, M.nroope";
    return $this->sql->select($query, [$codcli, $from, $until]) ?: false;
}

/**
 * Saldo inicial (movimientos previos al periodo) y saldo oficial de un cliente de crédito.
 * EXPERIMENTO: el saldo inicial solo considera movimientos del año de la fecha "Desde"
 * (corte al 1 de enero) — ignora el histórico anterior.
 */
public function get_initial_balance_credit(int $from, int $codcli) : array|false {
    $query = "
        DECLARE @Desde INT = ?;
        DECLARE @IniAnio INT = DATEDIFF(dd, 0, DATEFROMPARTS(YEAR(DATEADD(DAY, @Desde - 1, '19000101')), 1, 1)) + 1;

        SELECT
            (SELECT CAST(ISNULL(SUM(mtoopeori),0)/100.0 AS decimal(18,2))
               FROM [SG12].dbo.MovimientosAnl WITH (NOLOCK)
              WHERE tipopr = 1 AND tipmov = 1 AND tipope <> 101
                AND codopr = ?
                AND fchope >= @IniAnio AND fchope < @Desde) AS SaldoInicial,
            C.cresdo AS SaldoSistema,
            C.den    AS Cliente
        FROM [SG12].dbo.Clientes C
        WHERE C.cod = ?";
    return ($rs = $this->sql->select($query, [$from, $codcli, $codcli])) ? $rs[0] : false;
}

/**
 * Movimientos de un cliente de débito en el periodo (fechas internas int).
 * Abonos = facturas de anticipo (DocumentosC/Documentos); cargos = consumos (Despachos).
 */
public function get_account_statement_debit(int $from, int $until, int $codcli) : array|false {
    $query = "
        SELECT Fecha, Movimiento, Detalle, Estacion, Monto FROM (
            SELECT
                CONVERT(varchar(10), DATEADD(DAY, t1.fch - 1, '19000101'), 23) AS Fecha,
                t1.fch AS fchint,
                0 AS hra, 0 AS nrot,
                'ABONO (anticipo)' AS Movimiento,
                'Anticipo ' + CAST(t1.nro AS varchar(12)) AS Detalle,
                G.den AS Estacion,
                CAST(SUM(t2.mtoori + t2.mtoiva)/100.0 AS decimal(18,2)) AS Monto
            FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
            JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
              ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
            LEFT JOIN [SG12].dbo.Gasolineras G ON t1.codgas = G.cod
            WHERE t2.codopr = ?
              AND t1.fch BETWEEN ? AND ?
              AND t2.mtoiva > 0
              AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
              AND t2.mto > 100
              AND ISNULL(t1.flgcon, 0) <> 141   -- excluir facturas de anticipo canceladas
            GROUP BY t1.fch, t1.nro, G.den

            UNION ALL

            SELECT
                CONVERT(varchar(10), CAST(d.fchtrn AS datetime) - 1, 23),
                d.fchtrn,
                d.hratrn, d.nrotrn,
                'CARGO (consumo)',
                ISNULL(p.den,'') + ' / trn ' + CAST(d.nrotrn AS varchar(12)),
                g.abr,
                CAST(-d.mto AS decimal(18,2))   -- Despachos.mto ya viene en pesos
            FROM [SG12].dbo.Despachos d WITH (NOLOCK)
            LEFT JOIN [SG12].dbo.Productos   p ON d.codprd = p.cod
            LEFT JOIN [SG12].dbo.Gasolineras g ON d.codgas = g.cod
            WHERE d.codcli = ?
              AND d.fchtrn BETWEEN ? AND ?

            UNION ALL

            -- Bonificaciones: notas de crédito abiertas (sin aplicar a factura) que ControlGas suma al saldo.
            -- Son saldo a favor, no depósitos: van aparte de los anticipos para no romper la conciliación con bancos.
            SELECT
                CONVERT(varchar(10), DATEADD(DAY, m.fchope - 1, '19000101'), 23),
                m.fchope,
                0, m.nroope,
                'BONIFICACION (NC)',
                'NC ' + CAST(m.nroope AS varchar(12)) + ISNULL(' - ' + NULLIF(LTRIM(RTRIM(
                    CASE WHEN CAST(dc.txtref AS varchar(500)) LIKE '@N:%'
                         THEN SUBSTRING(CAST(dc.txtref AS varchar(500)), 4, CHARINDEX('@', CAST(dc.txtref AS varchar(500)) + '@', 4) - 4)
                         ELSE CAST(dc.txtref AS varchar(500)) END)), ''), ''),
                ISNULL(gb.den, ''),
                CAST(-m.mtoopeori/100.0 AS decimal(18,2))
            FROM [SG12].dbo.MovimientosAnl m WITH (NOLOCK)
            LEFT JOIN [SG12].dbo.DocumentosC dc WITH (NOLOCK)
              ON dc.nro = m.nroope AND dc.tip = 6 AND dc.codgas = m.codgas
            LEFT JOIN [SG12].dbo.Gasolineras gb ON gb.cod = m.codgas
            WHERE m.codopr = ?
              AND m.tipopr = 1 AND m.tipmov = 1 AND m.tipope = 6
              AND m.mtoopeori <> 0
              AND m.fchope BETWEEN ? AND ?
        ) X
        ORDER BY fchint, Movimiento, hra, nrot";
    return $this->sql->select($query, [$codcli, $from, $until, $codcli, $from, $until, $codcli, $from, $until]) ?: false;
}

/**
 * Resumen del periodo para TODOS los clientes de crédito con movimientos:
 * saldo inicial, cargos, consumos (despachos), abonos y saldo final por cliente.
 * Consumos viene de Despachos (lo despachado); Cargos de MovimientosAnl (lo
 * facturado) — si difieren hay consumo pendiente de facturar.
 */
public function get_account_summary_credit(int $from, int $until) : array|false {
    $query = "
        DECLARE @Hoy INT = DATEDIFF(dd, 0, CAST(GETDATE() AS date)) + 1;
        DECLARE @Desde INT = ?;
        DECLARE @Hasta INT = ?;
        -- EXPERIMENTO: el saldo inicial solo considera movimientos del año de \"Desde\"
        DECLARE @IniAnio INT = DATEDIFF(dd, 0, DATEFROMPARTS(YEAR(DATEADD(DAY, @Desde - 1, '19000101')), 1, 1)) + 1;

        ;WITH Mov AS (
            SELECT M.codopr, M.tipope, M.fchope, M.fchvto, M.mtoopeori, M.mtopenori
            FROM [SG12].dbo.MovimientosAnl M WITH (NOLOCK)
            JOIN [SG12].dbo.Clientes C ON C.cod = M.codopr
            WHERE M.tipopr = 1 AND M.tipmov = 1 AND M.tipope <> 101
              AND C.tipval = 3 AND C.codest <> -1
        ),
        SaldoIni AS (
            SELECT codopr, SUM(mtoopeori)/100.0 AS SaldoInicial
            FROM Mov WHERE fchope >= @IniAnio AND fchope < @Desde GROUP BY codopr
        ),
        Det AS (
            SELECT codopr,
                   SUM(CASE WHEN tipope = 3      THEN mtoopeori/100.0 ELSE 0 END) AS Cargos,
                   SUM(CASE WHEN tipope IN (4,6) THEN mtoopeori/100.0 ELSE 0 END) AS Abonos,
                   SUM(mtoopeori/100.0) AS Neto
            FROM Mov WHERE fchope BETWEEN @Desde AND @Hasta
            GROUP BY codopr
        ),
        Con AS (
            SELECT d.codcli, CAST(SUM(d.mto) AS decimal(18,2)) AS Consumos
            FROM [SG12].dbo.Despachos d WITH (NOLOCK)
            WHERE d.fchtrn BETWEEN @Desde AND @Hasta AND d.codcli > 0
            GROUP BY d.codcli
        ),
        Pen AS (   -- partidas abiertas HOY, clasificadas por su fecha de vencimiento
            SELECT codopr,
                   SUM(CASE WHEN fchvto >= @Hoy THEN mtopenori/100.0 ELSE 0 END) AS PorVencer,
                   SUM(CASE WHEN fchvto <  @Hoy THEN mtopenori/100.0 ELSE 0 END) AS Vencido
            FROM Mov WHERE mtopenori <> 0
            GROUP BY codopr
        )
        SELECT
            C.cod AS CodCliente,
            C.den AS Cliente,
            CAST(ISNULL(SI.SaldoInicial,0) AS decimal(18,2)) AS SaldoInicial,
            CAST(ISNULL(D.Cargos,0)  AS decimal(18,2)) AS Cargos,
            ISNULL(Co.Consumos,0)                      AS Consumos,
            CAST(ISNULL(D.Abonos,0)  AS decimal(18,2)) AS Abonos,
            -- Abonos viene con signo negativo: positiva = consumió más de lo que pagó
            CAST(ISNULL(Co.Consumos,0) + ISNULL(D.Abonos,0) AS decimal(18,2)) AS Diferencia,
            CAST(ISNULL(SI.SaldoInicial,0) + ISNULL(D.Neto,0) AS decimal(18,2)) AS SaldoFinal,
            C.cresdo AS SaldoSistema,
            CAST(ISNULL(P.PorVencer,0) AS decimal(18,2)) AS PorVencer,
            CAST(ISNULL(P.Vencido,0)   AS decimal(18,2)) AS Vencido
        FROM [SG12].dbo.Clientes C
        LEFT JOIN Det D       ON D.codopr  = C.cod
        LEFT JOIN SaldoIni SI ON SI.codopr = C.cod
        LEFT JOIN Con Co      ON Co.codcli = C.cod
        LEFT JOIN Pen P       ON P.codopr  = C.cod
        WHERE C.tipval = 3 AND C.codest <> -1
          AND (D.codopr IS NOT NULL OR Co.codcli IS NOT NULL)
        ORDER BY C.den";
    return $this->sql->select($query, [$from, $until]) ?: false;
}

/** Facturas vencidas HOY de un cliente de crédito (partidas abiertas con vencimiento pasado). */
public function get_client_overdue(int $codcli) : array|false {
    $query = "
        SELECT
            CONVERT(varchar(10), DATEADD(DAY, M.fchope - 1, '19000101'), 23) AS Fecha,
            CONVERT(varchar(10), DATEADD(DAY, M.fchvto - 1, '19000101'), 23) AS Vencimiento,
            CASE
              WHEN M.nroope BETWEEN 1100000000 AND 1199999999 THEN 'C ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1200000000 AND 1299999999 THEN 'D ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1300000000 AND 1399999999 THEN 'E ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1500000000 AND 1599999999 THEN 'G ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1700000000 AND 1799999999 THEN 'I ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 1900000000 AND 1999999999 THEN 'K ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 2000000000 AND 2099999999 THEN 'T ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              WHEN M.nroope BETWEEN 2100000000 AND 2499999999 THEN 'Z ' + SUBSTRING(CAST(M.nroope AS varchar(10)),4,10)
              ELSE CAST(M.nroope AS varchar(10))
            END AS Documento,
            G.den AS Estacion,
            CAST(M.mtoopeori/100.0 AS decimal(18,2)) AS Importe,
            CAST(M.mtopenori/100.0 AS decimal(18,2)) AS Pendiente,
            DATEDIFF(DAY, DATEADD(DAY, M.fchvto - 1, '19000101'), CAST(GETDATE() AS date)) AS DiasVencido
        FROM [SG12].dbo.MovimientosAnl M WITH (NOLOCK)
        LEFT JOIN [SG12].dbo.Gasolineras G ON G.cod = M.codgas
        WHERE M.tipopr = 1 AND M.tipmov = 1 AND M.tipope <> 101
          AND M.codopr = ?
          AND M.mtopenori <> 0
          AND M.fchvto < DATEDIFF(dd, 0, CAST(GETDATE() AS date)) + 1
        ORDER BY M.fchvto, M.nroope";
    return $this->sql->select($query, [$codcli]) ?: false;
}

/**
 * Resumen del periodo para TODOS los clientes de débito con movimientos:
 * anticipos y consumos del periodo (sin saldo inicial, para no recorrer
 * todo el histórico de Despachos) más la bolsa oficial.
 */
public function get_account_summary_debit(int $from, int $until) : array|false {
    $query = "
        ;WITH Ant AS (
            SELECT t2.codopr, CAST(SUM(t2.mtoori + t2.mtoiva)/100.0 AS decimal(18,2)) AS Anticipos
            FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
            JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
              ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
            WHERE t1.fch BETWEEN ? AND ?
              AND t2.mtoiva > 0
              AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
              AND t2.mto > 100
              AND t2.codopr <> 0
              AND ISNULL(t1.flgcon, 0) <> 141   -- excluir facturas de anticipo canceladas
            GROUP BY t2.codopr
        ),
        Con AS (
            SELECT d.codcli AS codopr, CAST(SUM(d.mto) AS decimal(18,2)) AS Consumos
            FROM [SG12].dbo.Despachos d WITH (NOLOCK)
            WHERE d.fchtrn BETWEEN ? AND ? AND d.codcli > 0
            GROUP BY d.codcli
        ),
        Bon AS (   -- notas de crédito abiertas (bonificaciones): ControlGas las suma al saldo
            SELECT m.codopr, CAST(SUM(-m.mtoopeori)/100.0 AS decimal(18,2)) AS Bonificaciones
            FROM [SG12].dbo.MovimientosAnl m WITH (NOLOCK)
            WHERE m.fchope BETWEEN ? AND ?
              AND m.tipopr = 1 AND m.tipmov = 1 AND m.tipope = 6 AND m.mtoopeori <> 0
            GROUP BY m.codopr
        ),
        Veh AS (
            SELECT codcli, CAST(SUM(debsdo) AS decimal(18,2)) AS SaldoVehiculos
            FROM [SG12].dbo.ClientesVehiculos WITH (NOLOCK)
            GROUP BY codcli
        )
        SELECT
            C.cod AS CodCliente,
            C.den AS Cliente,
            ISNULL(A.Anticipos,0) AS Anticipos,
            ISNULL(B.Bonificaciones,0) AS Bonificaciones,
            ISNULL(Co.Consumos,0) AS Consumos,
            CAST(ISNULL(A.Anticipos,0) + ISNULL(B.Bonificaciones,0) - ISNULL(Co.Consumos,0) AS decimal(18,2)) AS Diferencia,
            C.debsdo AS SaldoSistema,
            ISNULL(V.SaldoVehiculos,0) AS SaldoVehiculos
        FROM [SG12].dbo.Clientes C
        LEFT JOIN Ant A  ON A.codopr  = C.cod
        LEFT JOIN Con Co ON Co.codopr = C.cod
        LEFT JOIN Bon B  ON B.codopr  = C.cod
        LEFT JOIN Veh V  ON V.codcli  = C.cod
        WHERE C.tipval = 4 AND C.codest <> -1
          AND (A.codopr IS NOT NULL OR Co.codopr IS NOT NULL OR B.codopr IS NOT NULL)
        ORDER BY C.den";
    return $this->sql->select($query, [$from, $until, $from, $until, $from, $until]) ?: false;
}

/**
 * Calcula la foto del día para todos los clientes débito activos y la
 * compara contra las filas vigentes de TG.dbo.debit_clients_snapshot:
 * abre una fila nueva solo si cambió saldo_inicial, anticipos_dia,
 * consumos_dia, saldo_final, saldo_sistema o saldo_vehiculos.
 * Ver docs/superpowers/specs/2026-09-17-debit-clients-snapshot-design.md
 */
public function refresh_debit_snapshot(string $fecha) : array {
    $t0 = microtime(true);
    $this->sql->connect('TG');

    $hoy = dateToInt($fecha);

    $query = "
        DECLARE @Hoy INT = ?;

        ;WITH Ini AS (
            SELECT t2.codopr, CAST(SUM(t2.mtoori + t2.mtoiva)/100.0 AS decimal(18,2)) AS AnticiposIni
            FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
            JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
              ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
            WHERE t1.fch < @Hoy
              AND t2.mtoiva > 0
              AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
              AND t2.mto > 100
              AND t2.codopr <> 0
              AND ISNULL(t1.flgcon, 0) <> 141
            GROUP BY t2.codopr
        ),
        ConIni AS (
            SELECT d.codcli AS codopr, CAST(SUM(d.mto) AS decimal(18,2)) AS ConsumosIni
            FROM [SG12].dbo.Despachos d WITH (NOLOCK)
            WHERE d.fchtrn < @Hoy AND d.codcli > 0
            GROUP BY d.codcli
        ),
        Dia AS (
            SELECT t2.codopr, CAST(SUM(t2.mtoori + t2.mtoiva)/100.0 AS decimal(18,2)) AS AnticiposDia
            FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
            JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
              ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
            WHERE t1.fch = @Hoy
              AND t2.mtoiva > 0
              AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
              AND t2.mto > 100
              AND t2.codopr <> 0
              AND ISNULL(t1.flgcon, 0) <> 141
            GROUP BY t2.codopr
        ),
        ConDia AS (
            SELECT d.codcli AS codopr, CAST(SUM(d.mto) AS decimal(18,2)) AS ConsumosDia
            FROM [SG12].dbo.Despachos d WITH (NOLOCK)
            WHERE d.fchtrn = @Hoy AND d.codcli > 0
            GROUP BY d.codcli
        ),
        Veh AS (
            SELECT codcli, CAST(SUM(debsdo) AS decimal(18,2)) AS SaldoVehiculos
            FROM [SG12].dbo.ClientesVehiculos WITH (NOLOCK)
            GROUP BY codcli
        )
        SELECT
            C.cod AS codcli,
            C.den AS cliente,
            CAST(ISNULL(I.AnticiposIni,0) - ISNULL(CI.ConsumosIni,0) AS decimal(18,2)) AS saldo_inicial,
            ISNULL(D.AnticiposDia,0) AS anticipos_dia,
            ISNULL(CD.ConsumosDia,0) AS consumos_dia,
            CAST(ISNULL(I.AnticiposIni,0) - ISNULL(CI.ConsumosIni,0) + ISNULL(D.AnticiposDia,0) - ISNULL(CD.ConsumosDia,0) AS decimal(18,2)) AS saldo_final,
            CAST(C.debsdo AS decimal(18,2)) AS saldo_sistema,
            ISNULL(V.SaldoVehiculos,0) AS saldo_vehiculos
        FROM [SG12].dbo.Clientes C
        LEFT JOIN Ini I     ON I.codopr  = C.cod
        LEFT JOIN ConIni CI ON CI.codopr = C.cod
        LEFT JOIN Dia D     ON D.codopr  = C.cod
        LEFT JOIN ConDia CD ON CD.codopr = C.cod
        LEFT JOIN Veh V     ON V.codcli  = C.cod
        WHERE C.tipval = 4 AND C.codest <> -1
        ORDER BY C.den";

    $calculado = $this->sql->select($query, [$hoy]) ?: [];

    $vigentes = $this->sql->select(
        "SELECT id, codcli, fecha_desde, saldo_inicial, anticipos_dia, consumos_dia, saldo_final, saldo_sistema, saldo_vehiculos
         FROM [TG].dbo.debit_clients_snapshot WHERE fecha_hasta IS NULL"
    ) ?: [];
    $vigentesPorCliente = [];
    foreach ($vigentes as $v) {
        $vigentesPorCliente[(int)$v['codcli']] = $v;
    }

    $nuevos = $actualizados = $sinCambio = 0;
    $ayer = date('Y-m-d', strtotime($fecha . ' -1 day'));

    $this->sql->beginTransaction();
    try {
        foreach ($calculado as $row) {
            $codcli = (int)$row['codcli'];
            $actual = $vigentesPorCliente[$codcli] ?? null;

            if ($actual === null) {
                $this->sql->insert(
                    "INSERT INTO [TG].dbo.debit_clients_snapshot
                        (codcli, cliente, fecha_desde, fecha_hasta, saldo_inicial, anticipos_dia, consumos_dia, saldo_final, saldo_sistema, saldo_vehiculos)
                     VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)",
                    [$codcli, $row['cliente'], $fecha,
                     $row['saldo_inicial'], $row['anticipos_dia'], $row['consumos_dia'],
                     $row['saldo_final'], $row['saldo_sistema'], $row['saldo_vehiculos']]
                );
                $nuevos++;
                continue;
            }

            $sinCambios = abs((float)$actual['saldo_inicial']   - (float)$row['saldo_inicial'])   < 0.005
                       && abs((float)$actual['anticipos_dia']   - (float)$row['anticipos_dia'])   < 0.005
                       && abs((float)$actual['consumos_dia']    - (float)$row['consumos_dia'])    < 0.005
                       && abs((float)$actual['saldo_final']     - (float)$row['saldo_final'])     < 0.005
                       && abs((float)$actual['saldo_sistema']   - (float)$row['saldo_sistema'])   < 0.005
                       && abs((float)$actual['saldo_vehiculos'] - (float)$row['saldo_vehiculos']) < 0.005;

            if ($sinCambios) {
                $sinCambio++;
                continue;
            }

            // Si la fila vigente ya es de hoy (segunda corrida del mismo día
            // con datos que cambiaron entre medio), no se puede cerrar +
            // reabrir: el UNIQUE (codcli, fecha_desde) rechazaría el INSERT
            // porque ya existe una fila (codcli, hoy). En ese caso se
            // actualiza la fila de hoy in place en vez de versionarla.
            if ($actual['fecha_desde'] === $fecha) {
                $affected = $this->sql->updateSafe(
                    "UPDATE [TG].dbo.debit_clients_snapshot
                        SET cliente = ?, saldo_inicial = ?, anticipos_dia = ?, consumos_dia = ?, saldo_final = ?, saldo_sistema = ?, saldo_vehiculos = ?, updated_at = GETDATE()
                     WHERE id = ?",
                    [$row['cliente'], $row['saldo_inicial'], $row['anticipos_dia'], $row['consumos_dia'],
                     $row['saldo_final'], $row['saldo_sistema'], $row['saldo_vehiculos'],
                     $actual['id']]
                );
                if ($affected === false) {
                    throw new Exception("No se pudo actualizar la fila de hoy del cliente $codcli");
                }
                $actualizados++;
                continue;
            }

            $affected = $this->sql->updateSafe(
                "UPDATE [TG].dbo.debit_clients_snapshot SET fecha_hasta = ? WHERE id = ?",
                [max($ayer, $actual['fecha_desde']), $actual['id']]
            );
            if ($affected === false) {
                throw new Exception("No se pudo cerrar la vigencia del cliente $codcli");
            }
            $this->sql->insert(
                "INSERT INTO [TG].dbo.debit_clients_snapshot
                    (codcli, cliente, fecha_desde, fecha_hasta, saldo_inicial, anticipos_dia, consumos_dia, saldo_final, saldo_sistema, saldo_vehiculos)
                 VALUES (?, ?, ?, NULL, ?, ?, ?, ?, ?, ?)",
                [$codcli, $row['cliente'], $fecha,
                 $row['saldo_inicial'], $row['anticipos_dia'], $row['consumos_dia'],
                 $row['saldo_final'], $row['saldo_sistema'], $row['saldo_vehiculos']]
            );
            $actualizados++;
        }
        $this->sql->commit();
    } catch (Throwable $e) {
        $this->sql->rollBack();
        throw $e;
    }

    return [
        'nuevos'       => $nuevos,
        'actualizados' => $actualizados,
        'sin_cambio'   => $sinCambio,
        'duracion_seg' => round(microtime(true) - $t0, 1),
    ];
}

/** Facturas de anticipo de un cliente de débito en el periodo (para el drill-down del resumen). */
public function get_client_anticipos(int $from, int $until, int $codcli) : array|false {
    $query = "
        SELECT
            CONVERT(varchar(10), DATEADD(DAY, t1.fch - 1, '19000101'), 23) AS Fecha,
            t1.nro AS Factura,
            G.den AS Estacion,
            CAST(SUM(t2.mtoori)/100.0 AS decimal(18,2)) AS Subtotal,
            CAST(SUM(t2.mtoiva)/100.0 AS decimal(18,2)) AS IVA,
            CAST(SUM(t2.mtoori + t2.mtoiva)/100.0 AS decimal(18,2)) AS Total
        FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
        JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
          ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
        LEFT JOIN [SG12].dbo.Gasolineras G ON t1.codgas = G.cod
        WHERE t2.codopr = ?
          AND t1.fch BETWEEN ? AND ?
          AND t2.mtoiva > 0
          AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
          AND t2.mto > 100
          AND ISNULL(t1.flgcon, 0) <> 141   -- excluir facturas de anticipo canceladas
        GROUP BY t1.fch, t1.nro, G.den
        ORDER BY t1.fch, t1.nro";
    return $this->sql->select($query, [$codcli, $from, $until]) ?: false;
}

/**
 * Reporte de facturas de anticipo de clientes de débito en el periodo.
 * $codcli = 0 → todos los clientes débito. Mismos criterios que get_client_anticipos().
 */
public function get_debit_anticipos_report(int $from, int $until, int $codcli = 0, int $empresa = 0) : array|false {
    $query = "
        SELECT
            C.cod AS codcli,
            C.den AS Cliente,
            C.rfc AS RFC,
            CONVERT(varchar(10), DATEADD(DAY, t1.fch - 1, '19000101'), 23) AS Fecha,
            t1.nro AS Factura,
            G.den AS Estacion,
            ISNULL(EMP.den, '(Sin razón social)') AS RazonSocial,
            CAST(SUM(t2.mtoori)/100.0 AS decimal(18,2)) AS Subtotal,
            CAST(SUM(t2.mtoiva)/100.0 AS decimal(18,2)) AS IVA,
            CAST(SUM(t2.mtoori + t2.mtoiva)/100.0 AS decimal(18,2)) AS Total
        FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
        JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
          ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
        JOIN [SG12].dbo.Clientes C WITH (NOLOCK) ON C.cod = t2.codopr
        LEFT JOIN [SG12].dbo.Gasolineras G ON t1.codgas = G.cod
        LEFT JOIN [TG].dbo.Estaciones E WITH (NOLOCK) ON E.Codigo = t1.codgas
        LEFT JOIN [SG12].dbo.Empresas EMP WITH (NOLOCK) ON EMP.cod = E.codemp
        WHERE C.tipval = 4
          AND (? = 0 OR t2.codopr = ?)
          AND (? = 0 OR (? = -1 AND EMP.cod IS NULL) OR EMP.cod = ?)
          AND t1.fch BETWEEN ? AND ?
          AND t2.mtoiva > 0
          AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
          AND t2.mto > 100
          AND ISNULL(t1.flgcon, 0) <> 141   -- excluir facturas de anticipo canceladas
        GROUP BY C.cod, C.den, C.rfc, t1.fch, t1.nro, G.den, EMP.den
        ORDER BY C.den, t1.fch, t1.nro";
    return $this->sql->select($query, [$codcli, $codcli, $empresa, $empresa, $empresa, $from, $until]) ?: false;
}

/** Razones sociales (SG12.dbo.Empresas) que tienen estaciones asignadas, para filtros. */
public function get_station_companies() : array {
    return $this->sql->select("
        SELECT EMP.cod, EMP.den
        FROM [SG12].dbo.Empresas EMP WITH (NOLOCK)
        WHERE EXISTS (SELECT 1 FROM [TG].dbo.Estaciones E WITH (NOLOCK) WHERE E.codemp = EMP.cod AND E.Codigo <> 0)
        ORDER BY EMP.den", []) ?: [];
}

/** Saldo inicial (anticipos menos consumos previos al periodo) y bolsa oficial de un cliente de débito. */
public function get_initial_balance_debit(int $from, int $codcli) : array|false {
    $query = "
        SELECT
            (SELECT CAST(ISNULL(SUM(t2.mtoori + t2.mtoiva),0)/100.0 AS decimal(18,2))
               FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
               JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
                 ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
              WHERE t2.codopr = ? AND t1.fch < ?
                AND t2.mtoiva > 0
                AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
                AND t2.mto > 100
                AND ISNULL(t1.flgcon, 0) <> 141)
          + (SELECT CAST(ISNULL(SUM(-m.mtoopeori),0)/100.0 AS decimal(18,2))   -- bonificaciones (NC abiertas)
               FROM [SG12].dbo.MovimientosAnl m WITH (NOLOCK)
              WHERE m.codopr = ? AND m.tipopr = 1 AND m.tipmov = 1 AND m.tipope = 6
                AND m.mtoopeori <> 0 AND m.fchope < ?)
          - (SELECT CAST(ISNULL(SUM(d.mto),0) AS decimal(18,2))
               FROM [SG12].dbo.Despachos d WITH (NOLOCK)
              WHERE d.codcli = ? AND d.fchtrn < ?) AS SaldoInicial,
            C.debsdo AS SaldoSistema,
            C.den    AS Cliente
        FROM [SG12].dbo.Clientes C
        WHERE C.cod = ?";
    return ($rs = $this->sql->select($query, [$codcli, $from, $codcli, $from, $codcli, $from, $codcli])) ? $rs[0] : false;
}

/** Clientes débito activos con saldo global (bolsa compartida) en negativo. */
public function get_debit_negative_global_balance() : array|false {
    $query = "
        SELECT C.cod AS CodCliente, C.den AS Cliente, C.debsdo AS SaldoGlobal
        FROM [SG12].dbo.Clientes C
        WHERE C.tipval = 4 AND C.codest = 0 AND C.debglo = 1 AND C.debsdo < 0
        ORDER BY C.debsdo ASC";
    return $this->sql->select($query) ?: false;
}

/** Vehículos con saldo individual en negativo, de clientes débito SIN bolsa global. */
public function get_debit_negative_vehicle_balance() : array|false {
    $query = "
        SELECT C.cod AS CodCliente, C.den AS Cliente, V.tar AS Tarjeta, V.den AS Vehiculo, V.debsdo AS SaldoVehiculo
        FROM [SG12].dbo.ClientesVehiculos V WITH (NOLOCK)
        JOIN [SG12].dbo.Clientes C ON C.cod = V.codcli
        WHERE C.tipval = 4 AND C.codest = 0 AND ISNULL(C.debglo, 0) = 0 AND V.debsdo < 0
        ORDER BY V.debsdo ASC";
    return $this->sql->select($query) ?: false;
}

/** Última factura de anticipo (carga) de cada cliente débito activo. NULL si nunca ha cargado. */
public function get_debit_last_topup() : array|false {
    $query = "
        ;WITH Ult AS (
            SELECT t2.codopr, MAX(t1.fch) AS UltimaFch
            FROM [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
            JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
              ON t1.nro = t2.nro AND t1.codgas = t2.codgas AND t1.tip = t2.tip
            WHERE t2.mtoiva > 0
              AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
              AND t2.mto > 100
              AND t2.codopr <> 0
              AND ISNULL(t1.flgcon, 0) <> 141
            GROUP BY t2.codopr
        )
        SELECT
            C.cod AS CodCliente,
            C.den AS Cliente,
            C.debsdo AS SaldoGlobal,
            CASE WHEN U.UltimaFch IS NOT NULL
                 THEN CONVERT(varchar(10), DATEADD(DAY, U.UltimaFch - 1, '19000101'), 23)
                 ELSE NULL END AS UltimaCarga,
            CASE WHEN U.UltimaFch IS NOT NULL
                 THEN DATEDIFF(DAY, DATEADD(DAY, U.UltimaFch - 1, '19000101'), CAST(GETDATE() AS date))
                 ELSE NULL END AS DiasSinCargar
        FROM [SG12].dbo.Clientes C
        LEFT JOIN Ult U ON U.codopr = C.cod
        WHERE C.tipval = 4 AND C.codest = 0
        ORDER BY UltimaCarga ASC";
    return $this->sql->select($query) ?: false;
}

/** Foto vigente (más reciente) de todos los clientes débito, para el tab "Estado de Cuenta Foto". */
public function get_debit_snapshot() : array|false {
    $this->sql->connect('TG');
    $query = "
        SELECT codcli, cliente, fecha_desde, saldo_inicial, anticipos_dia,
               consumos_dia, saldo_final, saldo_sistema, saldo_vehiculos
        FROM [TG].dbo.debit_clients_snapshot
        WHERE fecha_hasta IS NULL
        ORDER BY cliente";
    return $this->sql->select($query) ?: false;
}

    /** Clientes clasificados como consumo propio (activos), débito y crédito. */
    public function get_consumo_propio_list() : array|false {
        $query = "SELECT cp.codcli, c.den AS cliente, c.tipval, cp.categoria, CONVERT(VARCHAR(16), cp.created_at, 120) AS alta
                  FROM [TG].dbo.clientes_consumo_propio cp
                  LEFT JOIN [SG12].dbo.Clientes c ON c.cod = cp.codcli
                  WHERE cp.activo = 1
                  ORDER BY c.tipval DESC, cp.categoria, c.den";
        return $this->sql->select($query) ?: false;
    }

    /** Busca clientes débito/crédito (por nombre o código) que aún no son consumo propio. */
    public function search_consumo_propio_candidates(string $q) : array|false {
        // Cada palabra debe aparecer (en cualquier orden) y -, ., , cuentan como espacio: "c financiera" encuentra "C-FINANCIERA"
        $palabras = array_slice(preg_split('/[\s\-.,]+/u', $q, -1, PREG_SPLIT_NO_EMPTY), 0, 6);
        $params   = [];
        $likes    = '';
        foreach ($palabras as $p) {
            $likes   .= " AND REPLACE(REPLACE(REPLACE(c.den, '-', ' '), '.', ' '), ',', ' ') LIKE ?";
            $params[] = '%' . $p . '%';
        }
        $params[] = $q;
        $query = "SELECT TOP 50 c.cod, c.den, c.tipval
                  FROM [SG12].dbo.Clientes c
                  WHERE c.tipval IN (3,4) AND ((1 = 1 {$likes}) OR CAST(c.cod AS VARCHAR(12)) = ?)
                    AND NOT EXISTS (SELECT 1 FROM [TG].dbo.clientes_consumo_propio cp WHERE cp.codcli = c.cod AND cp.activo = 1)
                  ORDER BY c.den";
        return $this->sql->select($query, $params) ?: false;
    }

    /** Clasifica (o reactiva) un cliente débito/crédito como consumo propio. */
    public function save_consumo_propio(int $codcli, string $categoria) : bool {
        $existe = $this->sql->select("SELECT 1 AS ok FROM [SG12].dbo.Clientes WHERE cod = ? AND tipval IN (3,4)", [$codcli]);
        if (!$existe) return false;
        $afectadas = $this->sql->updateSafe(
            "UPDATE [TG].dbo.clientes_consumo_propio SET categoria = ?, activo = 1 WHERE codcli = ?",
            [$categoria, $codcli]
        );
        if ($afectadas === false) return false;
        if ($afectadas === 0) {
            return (bool)$this->sql->insert(
                "INSERT INTO [TG].dbo.clientes_consumo_propio (codcli, categoria) VALUES (?, ?)",
                [$codcli, $categoria]
            );
        }
        return true;
    }

    /** Quita la clasificación (activo = 0; no borra el renglón). */
    public function remove_consumo_propio(int $codcli) : bool {
        return $this->sql->updateSafe(
            "UPDATE [TG].dbo.clientes_consumo_propio SET activo = 0 WHERE codcli = ?",
            [$codcli]
        ) !== false;
    }

}

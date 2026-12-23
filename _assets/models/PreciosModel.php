<?php
class PreciosModel extends Model{
    public $codprd;
    public $codgas;
    public $fch;
    public $hra;
    public $pre;
    public $preesp;
    public $cos;
    public $iva;
    public $ptoeqv;
    public $preprd;
    public $preree;
    public $prefid;
    public $preespprd;
    public $preespree;
    public $preespfid;
    public $cosprd;
    public $cosrec;
    public $cosrece;
    public $cosbnf;
    public $cosbnfe;
    public $cosimp;
    public $preiie;
    public $preiig;
    public $codpza;
    public $codcpo;
    public $logusu;
    public $logfch;
    public $ptopre;
    public $preiigfac;
    public $pretiepsg;
    public $ivaexento;
    public $premin;
    public $premax;
    public $porcom;
    public $fchsyn;

    /**
     * Guarda un precio en la central (SG12) y luego en la estación.
     * No lanza excepción: devuelve qué escritura se logró, para que una
     * estación con falla no detenga a las demás. Si falla la central, no se
     * intenta la estación.
     *
     * @return array{SG12: bool, station: bool}
     */
    function capture_prices($codprd, $fch, $hour, $pre, $iva, $codgas, $ieps) : array {
        if (empty($this->databases[$codgas])) {
            return ['SG12' => false, 'station' => false];
        }

        if (in_array($codgas, [33, 34, 35, 36, 37, 38, 39])) { // Travel, Picachos, Ventanas, San Rafael, Puertecito, Jesús María, Gabriela Mistral
            if ($codprd == 179) {
                $codprd = 192;
            } elseif ($codprd == 180) {
                $codprd = 193;
            }
        }

        // Query for SG12 database
        $query_SG12 = "
            INSERT INTO [SG12].[dbo].[Precios] ([codprd],[codgas],[fch],[hra],[pre],[preesp],[cos],[iva],[ptoeqv],[preprd],[preree],[prefid],[preespprd],[preespree],[preespfid],[cosprd],[cosrec],[cosrece],[cosbnf],[cosbnfe],[cosimp],[preiie],[preiig],[codpza]
                       ,[codcpo],[logusu],[logfch],[ptopre],[preiigfac],[pretiepsg],[ivaexento],[premin],[premax],[porcom])
            VALUES
                       (?,?,?,?,?,0,0,?,0,0,0,0,0,0,0,0,0,0,0,0,?,?,0,0,0,?,GETDATE(),0,0,0,0,0,0,0);
        ";
        $params_SG12 = [$codprd, $codgas, $fch, $hour, $pre, $iva, $ieps, $ieps, $_SESSION['tg_user']['Id']];

        // Execute the first query
        try {
            $this->sql->insert($query_SG12, $params_SG12);
        } catch (Exception $e) {
            return ['SG12' => false, 'station' => false];
        }

        // Query for specific station database
        $query_station = "
            INSERT INTO {$this->databases[$codgas]}.[Precios] ([codprd],[codgas],[fch],[hra],[pre],[preesp],[cos],[iva],[ptoeqv],[preprd],[preree],[prefid],[preespprd],[preespree],[preespfid],[cosprd],[cosrec],[cosrece],[cosbnf],[cosbnfe],[cosimp],[preiie],[preiig],[codpza]
                       ,[codcpo],[logusu],[logfch],[ptopre],[preiigfac],[pretiepsg],[ivaexento],[premin],[premax],[porcom])
            VALUES
                       (?,?,?,?,?,0,0,?,0,0,0,0,0,0,0,0,0,0,0,0,?,?,0,0,0,?,GETDATE(),0,0,0,0,0,0,0);
        ";
        $params_station = [$codprd, $codgas, $fch, $hour, $pre, $iva, $ieps, $ieps, $_SESSION['tg_user']['Id']];

        // Execute the second query
        try {
            $this->sql->insert($query_station, $params_station);
        } catch (Exception $e) {
            return ['SG12' => true, 'station' => false];
        }

        return ['SG12' => true, 'station' => true];
    }

    function delete_price($codprd, $codgas, $fch, $hra) {
        $params = [$codprd, $codgas, $fch, $hra];

        $query = "DELETE FROM [SG12].[dbo].[Precios] WHERE codprd = ? AND codgas = ? AND fch = ? AND hra = ?;";
        $this->sql->delete($query, $params);

        $query2 = "DELETE FROM {$this->databases[$codgas]}.[Precios] WHERE codprd = {$codprd} AND codgas = {$codgas} AND fch = {$fch} AND hra = {$hra};";
        $this->sql->delete($query2, $params);

        return true;
    }

    function update_price($codprd, $codgas, $fch, $hra, $pre) : bool {
        $params = [$pre, $codprd, $codgas, $fch, $hra];
        $sql = "UPDATE [SG12].[dbo].[Precios]SET [pre] = ? WHERE [codprd] = ? AND [codgas] = ? AND [fch] = ? AND [hra] = ?;";
        $this->sql->update($sql, $params);

        $sql2 = "UPDATE {$this->databases[$codgas]}.[Precios] SET [pre] = ? WHERE [codprd] = ? AND [codgas] = ? AND [fch] = ? AND [hra] = ?;";
        $this->sql->update($sql2, $params);
        return true;
    }

    function get_today_schedules() : array | false {
        $today = dateToInt(date('Y-m-d'));
        $query = "SELECT
                        t2.abr Estacion,
                        CASE
                            WHEN t1.codprd = 179 THEN 'T-Maxima Regular'
                            WHEN t1.codprd = 180 THEN 'T-Super Premium'
                            WHEN t1.codprd = 181 THEN 'Diesel Automotriz'
                            WHEN t1.codprd = 192 THEN 'Gasolina regular menor a 91 octanos'
                            WHEN t1.codprd = 193 THEN 'Gasolina premiu mayor o igual a 91 octanos'
                        END AS Producto,
                        SUBSTRING(CONVERT(CHAR(5), t1.hra + 10000), 2, 2) + ':' + SUBSTRING(CONVERT(CHAR(5), t1.hra + 10000), 4, 2) Hora,
                        t1.pre Precio
                    FROM
                        [SG12].[dbo].[Precios] t1
                        LEFT JOIN [SG12].[dbo].[Gasolineras] t2 ON t1.codgas = t2.cod
                    WHERE
                        t1.codprd IN (179,180,181,192,193) AND
                        t1.fch = {$today}";
        return ($rs=$this->sql->select($query, [])) ? $rs : false ;
    }

    function getTomorrowSchedules() : array | false {
        $today = dateToInt(date('Y-m-d')) + 1;
        $query = "SELECT
                        t2.abr Estacion,
                        CASE
                            WHEN t1.codprd = 179 THEN 'T-Maxima Regular'
                            WHEN t1.codprd = 180 THEN 'T-Super Premium'
                            WHEN t1.codprd = 181 THEN 'Diesel Automotriz'
                            WHEN t1.codprd = 192 THEN 'Gasolina regular menor a 91 octanos'
                            WHEN t1.codprd = 193 THEN 'Gasolina premiu mayor o igual a 91 octanos'
                        END AS Producto,
                        SUBSTRING(CONVERT(CHAR(5), t1.hra + 10000), 2, 2) + ':' + SUBSTRING(CONVERT(CHAR(5), t1.hra + 10000), 4, 2) Hora,
                        t1.pre Precio
                    FROM
                        [SG12].[dbo].[Precios] t1
                        LEFT JOIN [SG12].[dbo].[Gasolineras] t2 ON t1.codgas = t2.cod
                    WHERE
                        t1.codprd IN (179,180,181,192,193) AND
                        t1.fch = {$today}";
        return ($rs=$this->sql->select($query, [])) ? $rs : false ;
    }

    function get_today_prices() {
        $query = "
            SELECT 
                t2.abr,
                TRIM(t3.den) AS Producto,
                t1.pre,
                CONVERT(date, DATEADD(DAY, t1.fch, '1899-12-31')) AS Fecha,
                t1.hra,
                t1.codgas,
                t1.codprd,
                t1.fch
            FROM [SG12].[dbo].[Precios] t1
            INNER JOIN (
                SELECT 
                    codgas, 
                    codprd, 
                    MAX(fch) AS max_fch
                FROM [SG12].[dbo].[Precios]
                WHERE codprd IN (179, 180, 181, 192, 193)
                GROUP BY codgas, codprd
            ) ult ON t1.codgas = ult.codgas 
                AND t1.codprd = ult.codprd 
                AND t1.fch = ult.max_fch
            LEFT JOIN [SG12].[dbo].[Gasolineras] t2 ON t1.codgas = t2.cod
            LEFT JOIN [SG12].[dbo].[Productos] t3 ON t1.codprd = t3.cod
            WHERE t1.codprd IN (179, 180, 181, 192, 193) AND t1.codgas <> 0
            ORDER BY t1.codgas, t1.codprd;
        ";

        return ($rs=$this->sql->select($query, [])) ? $rs : false ;
    }

    /**
     * Estaciones para el histórico. No sondea el puerto 1433 (a diferencia de
     * get_active_station_TG) porque el histórico vive en SG12 y una estación
     * fuera de línea también debe poder consultarse. Sin COLOSIO (199): no tiene ControlGas.
     */
    function get_history_stations() : array {
        $query = "SELECT Codigo, Nombre FROM [TG].[dbo].[Estaciones] WHERE activa = 1 AND Codigo > 0 AND Codigo <> 199 ORDER BY Nombre;";
        return $this->sql->select($query, []) ?: [];
    }

    /**
     * Cambios de precio de combustibles entre dos fechas (enteros fch, inclusivos)
     * para las estaciones dadas.
     */
    function get_price_history(array $codgas, int $from, int $until) : array {
        $in = implode(',', array_fill(0, count($codgas), '?'));
        $query = "SELECT t1.codgas, t1.codprd, t1.fch, t1.hra, t1.pre
                    FROM [SG12].[dbo].[Precios] t1
                   WHERE t1.codprd IN (179,180,181,192,193)
                     AND t1.codgas IN ({$in})
                     AND t1.fch BETWEEN ? AND ?
                   ORDER BY t1.codgas, t1.codprd, t1.fch, t1.hra;";
        return $this->sql->select($query, array_merge($codgas, [$from, $until])) ?: [];
    }

    /**
     * Último precio registrado antes de $from por estación y producto: el precio
     * con el que arranca el periodo consultado.
     */
    function get_prices_before(array $codgas, int $from) : array {
        $in = implode(',', array_fill(0, count($codgas), '?'));
        $query = "SELECT codgas, codprd, fch, hra, pre
                    FROM (
                        SELECT t1.codgas, t1.codprd, t1.fch, t1.hra, t1.pre,
                               ROW_NUMBER() OVER (PARTITION BY t1.codgas, t1.codprd ORDER BY t1.fch DESC, t1.hra DESC) AS rn
                          FROM [SG12].[dbo].[Precios] t1
                         WHERE t1.codprd IN (179,180,181,192,193)
                           AND t1.codgas IN ({$in})
                           AND t1.fch < ?
                    ) x
                   WHERE rn = 1;";
        return $this->sql->select($query, array_merge($codgas, [$from])) ?: [];
    }
}




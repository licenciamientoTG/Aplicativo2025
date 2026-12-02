<?php

/**
 * Movimientos bancarios del módulo Tesorería (/tesoreria/...).
 * Tabla: TG.dbo.movimientos_bancarios (una fila por movimiento del estado
 * de cuenta; dedup por huella SHA1 con índice UNIQUE).
 * Schema: docs/sql/tesoreria_schema.sql
 * Spec:   docs/superpowers/specs/2026-07-22-tesoreria-movimientos-bancos-design.md
 *
 * Un parser por banco, todos estáticos para poder probarlos por CLI:
 *   SANTANDER  TXT de ancho fijo (630 chars/línea) de Enlace Santander: el
 *              diario, el que se sube todos los días
 *   SANTANDER  CSV de "Consulta de movimientos > Chequeras", otra pantalla
 *   (Chequeras) del mismo portal para bajar un periodo ya cerrado.
 *   SANTANDER  CSV de "Movimientos SPEI detallados", tercera pantalla del
 *   (SPEI)     mismo portal: mismos movimientos que Chequeras (misma
 *              descripción carácter por carácter, confirmado contra BD
 *              real) pero con la contraparte completa en columnas propias.
 *              Los tres traen los MISMOS movimientos cuando se traslapan;
 *              se guardan igual, con banco SANTANDER, y la dedup cruzada la
 *              hace la llave natural de llave_natural() (folio de cada
 *              export no es comparable con los otros, se usa cuenta+fecha+
 *              hora+importes+saldo corrido) más la huella (Chequeras y SPEI
 *              comparten el mismo esquema de huella por tener la misma
 *              descripción). upload_movimientos() prueba los tres parsers en
 *              orden hasta que uno reconoce el archivo, sin que el usuario
 *              tenga que elegir cuál de los tres está subiendo.
 *   AFIRME     ".xls" que en realidad es texto separado por tabs
 *   INBURSA    .xlsx real (Estado de Cuenta Individual), un archivo por cuenta
 *   BBVA       ".xls" que en realidad es SpreadsheetML 2003, un archivo por
 *              cuenta y en orden inverso (del más reciente al más viejo)
 *   BANKAOOL   .xlsx real que NO trae la cuenta: se captura al subir
 *   VANTAGE    .xls binario (OLE2/BIFF) de verdad, en dólares, en orden
 *              inverso y con la cuenta enmascarada a 4 dígitos
 *   BANREGIO   CSV real; el más completo: la cabecera trae cuenta, CLABE,
 *              razón social y RFC, y la descripción trae la contraparte
 *   MIFEL      CSV con BOM, en orden inverso y con pie legal después de los
 *              datos; la cabecera declara el saldo final para cuadrar
 *   BANORTE    CSV de Cuentas de Cheques; trae folio consecutivo del banco
 *              y la contraparte dentro de la descripción detallada
 *   BANORTE    TXT de ancho fijo (95 chars) del Estado de Cuenta Electrónico
 *   (EDC)      Especial Diario: las mismas cuentas y movimientos que el CSV,
 *              pero las 19 en un solo archivo. Se guarda igual, con banco
 *              BANORTE, y la dedup contra lo que subió el CSV la hace la
 *              llave natural de llave_natural()
 */
class MovimientosBancariosModel extends Model
{
    /**
     * Parsea el TXT de movimientos de Enlace Santander sin tocar BD
     * (estático para poder probarlo por CLI).
     *
     * Layout por línea (offsets 0-based, ancho fijo 630):
     *   0-15 cuenta · 16-23 fecha MMDDAAAA · 24-27 hora HHMM · 28-31 sucursal
     *   32-35 clave transacción · 36-75 descripción · 76 signo · 77-90 importe
     *   (2 decimales implícitos) · 91-104 saldo · 105-112 referencia
     *   113-202 concepto · 203-242 banco contraparte · 243-262 cuenta contraparte
     *   263-302 nombre contraparte · 383-499 zona RFC/clave de rastreo
     *   500-629 descripción larga
     *
     * @return array ['movimientos' => array[], 'errores' => string[]]
     */
    public static function parse_santander_txt(string $contenido): array
    {
        $movimientos = [];
        $errores     = [];

        foreach (preg_split('/\r\n|\r|\n/', $contenido) as $i => $linea) {
            $num = $i + 1;
            if (trim($linea) === '') continue;
            if (strlen($linea) < 500) {
                $errores[] = "Línea $num: largo inválido (" . strlen($linea) . ' caracteres)';
                continue;
            }

            $mes  = substr($linea, 16, 2);
            $dia  = substr($linea, 18, 2);
            $anio = substr($linea, 20, 4);
            if (!ctype_digit($mes . $dia . $anio) || !checkdate((int)$mes, (int)$dia, (int)$anio)) {
                $errores[] = "Línea $num: fecha inválida (" . substr($linea, 16, 8) . ')';
                continue;
            }

            $signo   = substr($linea, 76, 1);
            $importe = substr($linea, 77, 14);
            $saldo   = substr($linea, 91, 14);
            if (!in_array($signo, ['+', '-']) || !ctype_digit($importe) || !ctype_digit($saldo)) {
                $errores[] = "Línea $num: importe/saldo inválido";
                continue;
            }
            $monto = (float)$importe / 100;

            // RFC y clave de rastreo vienen en posiciones que varían entre
            // abonos y cargos SPEI: se extraen por forma del token.
            $rfc = $rastreo = null;
            $tokens = preg_split('/\s+/', trim(substr($linea, 383, 117))) ?: [];
            foreach ($tokens as $t) {
                if ($rfc === null && preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{0,3}$/u', $t)) {
                    $rfc = $t;
                } elseif (strlen($t) >= 18 && ($rastreo === null || strlen($t) > strlen($rastreo))) {
                    $rastreo = $t;
                }
            }

            // Huella sobre los campos crudos: resubir el mismo archivo (o dos
            // archivos traslapados) produce huellas idénticas → dedup en BD.
            $huella = sha1('SANTANDER|' . substr($linea, 0, 203));

            $movimientos[] = [
                'banco'              => 'SANTANDER',
                'cuenta'             => self::campo($linea, 0, 16),
                'fecha'              => "$anio-$mes-$dia",
                'hora'               => substr($linea, 24, 2) . ':' . substr($linea, 26, 2),
                'sucursal'           => self::campo($linea, 28, 4),
                'clave_trans'        => self::campo($linea, 32, 4),
                'descripcion'        => self::campo($linea, 36, 40),
                'cargo'              => $signo === '-' ? $monto : null,
                'abono'              => $signo === '+' ? $monto : null,
                'saldo'              => (float)$saldo / 100,
                'referencia'         => self::campo($linea, 105, 8),
                'concepto'           => self::campo($linea, 113, 90),
                'banco_contraparte'  => self::campo($linea, 203, 40),
                'cuenta_contraparte' => self::campo($linea, 243, 20),
                'nombre_contraparte' => self::campo($linea, 263, 40),
                'rfc_contraparte'    => $rfc,
                'clave_rastreo'      => $rastreo,
                'descripcion_larga'  => self::campo($linea, 500, 130),
                'huella'             => $huella,
            ];
        }

        // Aviso no bloqueante: la cadena de saldos delata movimientos que el
        // banco omitió del export, sin depender de comparar contra nada más
        // (ver santander_huecos() en el controlador para revisar un rango
        // completo). No detiene la importación: solo se suma a los avisos
        // del modal de resultado.
        $rotas = self::roturas_cadena_saldos($movimientos);
        if ($rotas) {
            $errores[] = 'La cadena de saldos no cierra en ' . count($rotas) . ' de '
                       . (count($movimientos) - 1) . ' movimientos: probablemente faltan movimientos en el archivo';
        }

        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => ['cuadra' => $movimientos ? !$rotas : null],
        ];
    }

    /**
     * Parsea el CSV de "Consulta de movimientos > Chequeras" de Santander
     * (distinto del TXT diario de Enlace: mismo banco, otra pantalla del
     * portal, para descargar un periodo ya cerrado en vez del día a día).
     *
     * Cabecera de 8 líneas antes de los datos:
     *   1 Usuario · 2 Último acceso · 3-4 título de la consulta ·
     *   5 Contrato: NNN RAZÓN SOCIAL · 6 Cuenta: NNN,Total de cargos: ... ·
     *   7 Periodo de: DD/MM/AAAA al DD/MM/AAAA,Total de abonos: ... ·
     *   8 encabezado de columnas
     * Columnas (línea 8): Fecha,Hora,Sucursal,Descripcion,Importe Cargo,
     * Importe Abono,Saldo,Referencia,Concepto,Descripcion Larga.
     *
     * Particularidades:
     *  - Fecha/Sucursal vienen entre apóstrofos y la fecha en DDMMAAAA
     *    (formato Excel-como-texto), a diferencia del MMDDAAAA del TXT.
     *  - Referencia y Concepto NO son comparables con los del TXT diario: son
     *    folios de sistemas distintos para el mismo movimiento (confirmado
     *    contra BD real, ningún substring calza). Por eso NO entran a la
     *    huella ni a la llave natural — ver llave_natural().
     *  - La cuenta no viene por fila: se toma de la línea 6 ("Cuenta: NNN,...").
     *
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_santander_chequeras_csv(string $contenido): array
    {
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);
        $lineas = preg_split('/\r\n|\r|\n/', $contenido);

        if (count($lineas) < 9 || stripos($lineas[2] ?? '', 'Consulta de movimientos') === false) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout de Consulta de movimientos > Chequeras de Santander'], 'info' => []];
        }

        $cuenta = '';
        if (preg_match('/Cuenta:\s*(\d+)/u', $lineas[5] ?? '', $mc)) $cuenta = $mc[1];

        $enc = str_getcsv($lineas[7] ?? '');
        $enc = array_map(fn($x) => self::limpia(mb_strtoupper((string)$x)), $enc);
        if (($enc[0] ?? '') !== 'FECHA' || !in_array('IMPORTE CARGO', $enc, true)
            || !in_array('IMPORTE ABONO', $enc, true) || !in_array('REFERENCIA', $enc, true)) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout de Consulta de movimientos > Chequeras de Santander'], 'info' => []];
        }

        $fh = fopen('php://memory', 'r+');
        fwrite($fh, implode("\n", array_slice($lineas, 8)));
        rewind($fh);
        $filas = [];
        while (($c = fgetcsv($fh, 0, ',')) !== false) $filas[] = $c;
        fclose($fh);

        $movimientos = [];
        $errores     = [];
        // trim("'"): el banco envuelve algunas columnas en comillas simples de
        // forma inconsistente entre líneas del MISMO archivo — Cuenta/Fecha/
        // Sucursal siempre, pero Saldo/Importe a veces también (confirmado
        // 2026-09-21: 36 de 281 filas de un export real traían el saldo como
        // "'10738466.42"). Sin el trim, (float)"'10738466.42" da 0.0 sin
        // ningún error/aviso — el cargo/abono de esa línea sigue siendo
        // válido, así que pasaba la validación y el saldo se perdía en
        // silencio, rompiendo en cascada la cadena de saldos del resto del
        // día para todos los movimientos posteriores.
        $importe = function ($v) {
            $v = str_replace(['$', ',', ' '], '', trim((string)$v, " \t\n\r\0\x0B'"));
            return ($v === '' || $v === '-') ? 0.0 : (float)$v;
        };

        foreach ($filas as $n => $c) {
            $linea = $n + 9;
            if (count($c) < 8) continue;

            $fechaRaw = trim(self::limpia((string)$c[0]), "'");
            if ($fechaRaw === '') continue;

            if (!preg_match('#^(\d{2})(\d{2})(\d{4})$#', $fechaRaw, $mf)
                || !checkdate((int)$mf[2], (int)$mf[1], (int)$mf[3])) {
                $errores[] = "Línea $linea: fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = "$mf[3]-$mf[2]-$mf[1]";

            $hora  = self::limpia((string)($c[1] ?? ''));
            $desc  = self::limpia((string)($c[3] ?? ''));
            $cargo = $importe($c[4] ?? 0);
            $abono = $importe($c[5] ?? 0);
            $saldo = $importe($c[6] ?? 0);
            if ($cargo == 0.0 && $abono == 0.0) {
                $errores[] = "Línea $linea: movimiento sin cargo ni abono ($desc)";
                continue;
            }

            // Referencia/Concepto de este export no son el mismo folio que el
            // TXT diario (ver docblock): se guardan igual como texto libre,
            // pero no entran a huella/llave_natural.
            $movimientos[] = [
                'banco'              => 'SANTANDER',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => $hora !== '' ? $hora : null,
                'sucursal'           => mb_substr(trim(self::limpia((string)($c[2] ?? '')), "'"), 0, 10) ?: null,
                'descripcion'        => mb_substr($desc, 0, 150),
                'cargo'              => $cargo > 0 ? $cargo : null,
                'abono'              => $abono > 0 ? $abono : null,
                'saldo'              => $saldo,
                'referencia'         => mb_substr(self::limpia((string)($c[7] ?? '')), 0, 40),
                'concepto'           => mb_substr(self::limpia((string)($c[8] ?? '')), 0, 120) ?: null,
                'descripcion_larga'  => mb_substr(self::limpia((string)($c[9] ?? '')), 0, 400) ?: null,
                'huella'             => sha1('SANTANDER_CSV|' . implode('|', [
                    $cuenta, $fecha, $hora, $desc,
                    sprintf('%.2f', $cargo), sprintf('%.2f', $abono), sprintf('%.2f', $saldo),
                ])),
            ];
        }

        // Aviso no bloqueante, mismo criterio que parse_santander_txt: la
        // cadena de saldos delata movimientos que el banco omitió del
        // export. Así se detectó el caso real que motivó este parser: 4
        // "DEPOSITO SALVO BUEN COBRO" ausentes del TXT diario rompían la
        // cadena por exactamente su importe.
        $rotas = self::roturas_cadena_saldos($movimientos);
        if ($rotas) {
            $errores[] = 'La cadena de saldos no cierra en ' . count($rotas) . ' de '
                       . (count($movimientos) - 1) . ' movimientos: probablemente faltan movimientos en el archivo';
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'saldo_inicial' => $movimientos
                    ? $movimientos[0]['saldo'] - ($movimientos[0]['abono'] ?? 0) + ($movimientos[0]['cargo'] ?? 0)
                    : null,
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? !$rotas : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Parsea el CSV "Movimientos SPEI detallados" de Santander: tercera
     * pantalla del portal con los MISMOS movimientos que el TXT diario y el
     * CSV de Chequeras (mismas fechas/horas/saldos, confirmado contra BD
     * real), pero con la contraparte completa desglosada en columnas propias
     * en vez de embebida en el concepto.
     *
     * Sin cabecera previa (el encabezado de columnas es la línea 1), 21
     * columnas:
     *   Cuenta · Fecha · Hora · Sucursal · Descripcion · Cargo/Abono (+/-) ·
     *   Importe · Saldo · Referencia · Concepto · Banco Participante ·
     *   Clabe Beneficiario · Nombre Beneficiario · Cta Ordenante ·
     *   Nombre Ordenante · Codigo Devolucion · Causa Devolucion ·
     *   RFC Beneficiario · RFC Ordenante · Clave de Rastreo ·
     *   Descripcion Larga
     *
     * Particularidades:
     *  - Cuenta/Fecha/Sucursal vienen entre apóstrofos (Excel-como-texto,
     *    igual que Chequeras) y la fecha en DDMMAAAA.
     *  - Cargo/Abono es una columna de signo aparte ('+'/'-') en vez de dos
     *    columnas de importe: el importe siempre viene positivo.
     *  - Mismo caso que Chequeras: Referencia/Concepto no son comparables
     *    con los del TXT diario, así que no entran a huella ni a llave
     *    natural — ver llave_natural(). La contraparte (banco/cuenta/nombre/
     *    RFC) y la clave de rastreo sí se guardan: información que Chequeras
     *    no trae.
     *  - Cargo puede ser beneficiario o RFC beneficiario según el signo: en
     *    un abono la contraparte es quien envía (columna "Nombre Ordenante"
     *    trae la razón social propia, no la contraparte real — se usa
     *    Nombre/RFC Ordenante solo en abono, Beneficiario solo en cargo).
     *
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_santander_spei_csv(string $contenido): array
    {
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);

        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $contenido);
        rewind($fh);
        $filas = [];
        while (($c = fgetcsv($fh, 0, ',')) !== false) $filas[] = $c;
        fclose($fh);

        $enc = array_map(fn($x) => self::limpia(mb_strtoupper(ltrim((string)$x, "'"))), $filas[0] ?? []);
        if (($enc[0] ?? '') !== 'CUENTA' || !in_array('CARGO/ABONO', $enc, true)
            || !in_array('IMPORTE', $enc, true) || !in_array('CLAVE DE RASTREO', $enc, true)) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout de Movimientos SPEI detallados de Santander'], 'info' => []];
        }

        $movimientos = [];
        $errores     = [];
        $dato    = fn($v) => trim(self::limpia((string)$v), "'");
        // trim("'"): mismo problema que parse_santander_chequeras_csv — el
        // banco envuelve Saldo en comillas simples de forma inconsistente
        // entre líneas, y sin quitarlas (float)"'123.45" da 0.0 en silencio.
        $importe = function ($v) {
            $v = str_replace(['$', ',', ' '], '', trim((string)$v, " \t\n\r\0\x0B'"));
            return ($v === '' || $v === '-') ? 0.0 : (float)$v;
        };

        foreach (array_slice($filas, 1) as $n => $c) {
            $linea = $n + 2;
            if (count($c) < 8) continue;

            $cuenta   = $dato($c[0] ?? '');
            $fechaRaw = $dato($c[1] ?? '');
            if ($cuenta === '' && $fechaRaw === '') continue;

            if (!preg_match('#^(\d{2})(\d{2})(\d{4})$#', $fechaRaw, $mf)
                || !checkdate((int)$mf[2], (int)$mf[1], (int)$mf[3])) {
                $errores[] = "Línea $linea: fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = "$mf[3]-$mf[2]-$mf[1]";

            $hora   = self::limpia((string)($c[2] ?? ''));
            $desc   = self::limpia((string)($c[4] ?? ''));
            $signo  = trim((string)($c[5] ?? ''));
            $monto  = $importe($c[6] ?? 0);
            $saldo  = $importe($c[7] ?? 0);
            if (!in_array($signo, ['+', '-'], true) || $monto == 0.0) {
                $errores[] = "Línea $linea: movimiento sin cargo ni abono ($desc)";
                continue;
            }
            $cargo = $signo === '-' ? $monto : null;
            $abono = $signo === '+' ? $monto : null;

            $movimientos[] = [
                'banco'              => 'SANTANDER',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => $hora !== '' ? $hora : null,
                'sucursal'           => mb_substr($dato($c[3] ?? ''), 0, 10) ?: null,
                'descripcion'        => mb_substr($desc, 0, 150),
                'cargo'              => $cargo,
                'abono'              => $abono,
                'saldo'              => $saldo,
                'referencia'         => mb_substr(self::limpia((string)($c[8] ?? '')), 0, 40),
                'concepto'           => mb_substr(self::limpia((string)($c[9] ?? '')), 0, 120) ?: null,
                'banco_contraparte'  => mb_substr(self::limpia((string)($c[10] ?? '')), 0, 60) ?: null,
                'cuenta_contraparte' => mb_substr($dato($c[11] ?? ''), 0, 30) ?: null,
                // Beneficiario en un cargo (salió de la cuenta), Ordenante en
                // un abono (llegó a la cuenta) — el otro lado del par es la
                // cuenta propia, no la contraparte.
                'nombre_contraparte' => mb_substr(self::limpia((string)($cargo !== null ? ($c[12] ?? '') : ($c[14] ?? ''))), 0, 60) ?: null,
                'rfc_contraparte'    => mb_substr(self::limpia((string)($cargo !== null ? ($c[17] ?? '') : ($c[18] ?? ''))), 0, 15) ?: null,
                'clave_rastreo'      => mb_substr($dato($c[19] ?? ''), 0, 40) ?: null,
                'descripcion_larga'  => mb_substr(self::limpia((string)($c[20] ?? '')), 0, 400) ?: null,
                // Misma huella que Chequeras (SANTANDER_CSV): son la misma
                // fuente lógica (Consulta de movimientos de Santander) en dos
                // layouts; comparten prefijo para que un mismo movimiento
                // exportado por cualquiera de los dos produzca la misma
                // huella y no se dupliquen entre sí, además de la llave
                // natural que ya los cruza contra el TXT.
                'huella'             => sha1('SANTANDER_CSV|' . implode('|', [
                    $cuenta, $fecha, $hora, $desc,
                    sprintf('%.2f', $cargo ?? 0), sprintf('%.2f', $abono ?? 0), sprintf('%.2f', $saldo),
                ])),
            ];
        }

        $rotas = self::roturas_cadena_saldos($movimientos);
        if ($rotas) {
            $errores[] = 'La cadena de saldos no cierra en ' . count($rotas) . ' de '
                       . (count($movimientos) - 1) . ' movimientos: probablemente faltan movimientos en el archivo';
        }

        $cuentas = array_unique(array_column($movimientos, 'cuenta'));
        $fechas  = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => implode(', ', $cuentas),
                'saldo_inicial' => $movimientos
                    ? $movimientos[0]['saldo'] - ($movimientos[0]['abono'] ?? 0) + ($movimientos[0]['cargo'] ?? 0)
                    : null,
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? !$rotas : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Parsea el export de movimientos de Afirme: texto con cabecera
     * (Windows-1252), separado por tabs en el ".xls" viejo o por comas en el
     * ".csv" que Afirme empezó a entregar después. Columnas:
     * Concepto | Fecha (DD/MM/AA) | Referencia | Cargo | Abono | Saldo |
     * Cuenta | Código | No. Secuencia.
     *
     * La secuencia es un consecutivo global del export (cruza días) y es el
     * orden real de aplicación al saldo; los movimientos se devuelven
     * ordenados por cuenta+secuencia para que el id de BD conserve ese orden.
     * La huella NO incluye la secuencia: se renumera desde 1 en cada export,
     * y con ella dos exports traslapados duplicarían movimientos.
     * Tampoco incluye la referencia: Afirme la reporta en '0' en el export
     * del día y la corrige a su valor real (folio TPV) en exports
     * posteriores del mismo movimiento — incluirla generó 25 duplicados
     * reales en BD (limpiados 2026-09-01) porque el dedup por huella no
     * detectaba que era el mismo movimiento.
     *
     * @return array ['movimientos' => array[], 'errores' => string[]]
     */
    public static function parse_afirme_tsv(string $contenido): array
    {
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        // Algunos exports de Afirme traen BOM UTF-8 al inicio (\xEF\xBB\xBF):
        // sin quitarlo, la primera línea empieza con esos 3 bytes invisibles
        // y el check de cabecera de abajo (que exige que la línea EMPIECE con
        // "Concepto,Fecha") falla aunque el resto del archivo esté bien.
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);

        $movimientos = [];
        $errores     = [];
        $headerVisto = false;
        $delim       = "\t";

        foreach (preg_split('/\r\n|\r|\n/', $contenido) as $i => $linea) {
            $num = $i + 1;
            if (trim($linea) === '') continue;

            if (!$headerVisto) {
                if (stripos($linea, "Concepto\tFecha") === 0) {
                    $delim = "\t";
                } elseif (stripos($linea, 'Concepto,Fecha') === 0) {
                    $delim = ',';
                } else {
                    return ['movimientos' => [], 'errores' =>
                        ['El archivo no tiene la cabecera esperada de Afirme (Concepto, Fecha, Referencia...)']];
                }
                $headerVisto = true;
                continue;
            }

            $c = array_map('trim', explode($delim, $linea));
            if (count($c) < 9) {
                $errores[] = "Línea $num: columnas insuficientes (" . count($c) . ' de 9)';
                continue;
            }
            [$concepto, $fechaRaw, $referencia, $cargoRaw, $abonoRaw, $saldoRaw, $cuenta, $codigo, $secuencia] = $c;

            if (!preg_match('#^(\d{2})/(\d{2})/(\d{2,4})$#', $fechaRaw, $f)) {
                $errores[] = "Línea $num: fecha inválida ($fechaRaw)";
                continue;
            }
            $anio = strlen($f[3]) === 2 ? 2000 + (int)$f[3] : (int)$f[3];
            if (!checkdate((int)$f[2], (int)$f[1], $anio)) {
                $errores[] = "Línea $num: fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = sprintf('%04d-%s-%s', $anio, $f[2], $f[1]);

            $cargo = (float)str_replace(',', '', $cargoRaw);
            $abono = (float)str_replace(',', '', $abonoRaw);
            $saldo = (float)str_replace(',', '', $saldoRaw);
            if (!is_numeric(str_replace(',', '', $cargoRaw)) || !is_numeric(str_replace(',', '', $abonoRaw))
                || !is_numeric(str_replace(',', '', $saldoRaw))) {
                $errores[] = "Línea $num: importe/saldo inválido";
                continue;
            }

            // Sobre el concepto truncado a 150 (lo que de verdad se guarda en
            // "descripcion"): usar el crudo aquí desalinearía la huella del
            // registro con la de BD para los SPEI, que superan ese límite.
            $huella = sha1('AFIRME|' . implode('|', [
                $cuenta, $fecha, mb_substr($concepto, 0, 150), $codigo,
                sprintf('%.2f', $cargo), sprintf('%.2f', $abono), sprintf('%.2f', $saldo),
            ]));

            // Los movimientos normales caben sin problema en descripcion
            // (NVARCHAR(150)), pero los SPEI traen rastreo/CLABE/RFC pegados
            // al concepto y se van hasta 200+: se truncan para no romper el
            // INSERT y el texto completo va aparte en descripcion_larga.
            $movimientos[] = [
                'banco'              => 'AFIRME',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => null,
                'sucursal'           => null,
                'clave_trans'        => $codigo,
                'descripcion'        => mb_substr($concepto, 0, 150),
                'cargo'              => $cargo > 0 ? $cargo : null,
                'abono'              => $abono > 0 ? $abono : null,
                'saldo'              => $saldo,
                'referencia'         => $referencia,
                'concepto'           => null,
                'banco_contraparte'  => '',
                'cuenta_contraparte' => '',
                'nombre_contraparte' => '',
                'rfc_contraparte'    => null,
                'clave_rastreo'      => null,
                'descripcion_larga'  => mb_strlen($concepto) > 150 ? mb_substr($concepto, 0, 400) : null,
                'secuencia'          => (int)$secuencia,
                'huella'             => $huella,
            ];
        }

        if (!$headerVisto) {
            $errores[] = 'Archivo vacío o sin cabecera de Afirme';
        }

        // Normalmente secuencia ascendente = orden cronológico ascendente
        // (fila con secuencia menor es la más vieja), pero el export de
        // 2026-09-08 llegó con la secuencia invertida (secuencia 0 era el
        // movimiento más reciente, no el más antiguo) sin avisar del cambio
        // de layout. Se detecta por cuenta probando cuál de los dos órdenes
        // hace que la cadena de saldos cierre mejor — ver
        // orden_secuencia_afirme().
        $porCuenta = [];
        foreach ($movimientos as $m) $porCuenta[$m['cuenta']][] = $m;

        $movimientos = [];
        foreach ($porCuenta as $lista) {
            $movimientos = array_merge($movimientos, self::orden_secuencia_afirme($lista));
        }

        return ['movimientos' => $movimientos, 'errores' => $errores];
    }

    /**
     * Ordena los movimientos de UNA cuenta de Afirme por secuencia. La
     * secuencia NO es un consecutivo global que cruza días como decía el
     * docblock original de parse_afirme_tsv: se reinicia periódicamente
     * (visto en la cuenta 11621009097 — cada archivo, e incluso cada día
     * dentro de un mismo archivo, puede volver a empezar en 0/1). Ordenar
     * toda la cuenta junta por secuencia global mezcla movimientos de fechas
     * distintas que casualmente comparten número de secuencia.
     *
     * Se ordena entonces por fecha (que sí es confiable) y, DENTRO de cada
     * fecha, por secuencia en la dirección (ascendente o descendente) que
     * haga que la cadena de saldos de ese día tenga menos roturas. Con 2 o
     * menos movimientos en el día no hay suficiente cadena para decidir: se
     * deja ascendente.
     *
     * @param array[] $lista movimientos de una sola cuenta, cualquier orden
     * @return array[] la misma lista, por fecha asc y secuencia en la dirección ganadora dentro de cada fecha
     */
    private static function orden_secuencia_afirme(array $lista): array
    {
        $porFecha = [];
        foreach ($lista as $m) $porFecha[$m['fecha']][] = $m;
        ksort($porFecha);

        $resultado = [];
        foreach ($porFecha as $dia) {
            $asc = $dia;
            usort($asc, fn($a, $b) => $a['secuencia'] <=> $b['secuencia']);
            if (count($asc) > 2) {
                $desc      = array_reverse($asc);
                $rotasAsc  = count(self::roturas_cadena_saldos($asc));
                $rotasDesc = count(self::roturas_cadena_saldos($desc));
                if ($rotasDesc < $rotasAsc) $asc = $desc;
            }
            $resultado = array_merge($resultado, $asc);
        }
        return $resultado;
    }

    /**
     * Parsea el "Estado de Cuenta Individual" de Inbursa: un .xlsx real, una
     * hoja, un archivo POR CUENTA (a diferencia de Santander y Afirme, que
     * traen la cuenta en cada renglón, aquí viene en la cabecera).
     *
     *   A3  Razón social: ...            A4  Cuenta: <CLABE 18 dígitos>
     *   A6  Moneda: NACIONAL             A7  Fecha Inicial dd/mm/aaaa  Fecha Fin dd/mm/aaaa
     *   A9  encabezados                  A10..N  movimientos
     *   Columnas: A Fecha · B Referencia · C Ref. Externa · D Referencia Leyenda
     *   E Ref. Numérica · F Movimiento · G Cargo · H Abono · I Saldo
     *   J Ordenante · K Clave de Rastreo
     *
     * Se saltan dos filas que no son movimientos:
     *  - "Totales": son fórmulas (=sum(...)), no valores.
     *  - "SALDO INICIAL": no tiene cargo ni abono, y con archivos de rangos
     *    traslapados entraría con id mayor que los movimientos reales de ese
     *    día, rompiendo el orden (fecha, id) del que depende la cadena de
     *    saldos y, con ella, el saldo final del panel de cuentas. Su valor se
     *    devuelve en 'info' para poder cuadrar contra el archivo.
     *
     * @param string $ruta Ruta al .xlsx (PhpSpreadsheet necesita un archivo)
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_inbursa_xlsx(string $ruta): array
    {
        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);   // sin estilos y sin calcular fórmulas
            $hoja = $reader->load($ruta)->getActiveSheet();
        } catch (Exception $e) {
            return ['movimientos' => [], 'errores' => ['No se pudo leer el archivo como .xlsx: ' . $e->getMessage()], 'info' => []];
        }

        // La cabecera identifica el layout: sin ella no es un estado de cuenta
        // de Inbursa y se aborta antes de interpretar nada.
        if (stripos(self::celda($hoja, 'B1'), 'Estado de Cuenta') === false
            || strcasecmp(self::celda($hoja, 'A9'), 'Fecha') !== 0
            || stripos(self::celda($hoja, 'F9'), 'Movimiento') === false) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout del Estado de Cuenta Individual de Inbursa'], 'info' => []];
        }

        if (!preg_match('/Cuenta:\s*(\d+)/', self::celda($hoja, 'A4'), $mc)) {
            return ['movimientos' => [], 'errores' =>
                ['No se encontró el número de cuenta en la cabecera (celda A4)'], 'info' => []];
        }
        $cuenta = $mc[1];

        preg_match('/Razón social:\s*(.+)$/u', self::celda($hoja, 'A3'), $mr);
        preg_match('/Moneda:\s*(.+)$/u',       self::celda($hoja, 'A6'), $mm);

        $movimientos  = [];
        $errores      = [];
        $saldoInicial = null;
        $ultimoSaldo  = null;
        $sumCargos    = 0.0;
        $sumAbonos    = 0.0;

        for ($f = 10; $f <= $hoja->getHighestRow(); $f++) {
            $movimiento = self::celda($hoja, "F$f");
            if ($movimiento === '') continue;
            if (strcasecmp($movimiento, 'Totales') === 0) continue;
            if (strcasecmp($movimiento, 'SALDO INICIAL') === 0) {
                $saldoInicial = self::monto($hoja, "I$f");
                continue;
            }

            $fechaRaw = self::celda($hoja, "A$f");
            if (!preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $fechaRaw, $mf)
                || !checkdate((int)$mf[2], (int)$mf[1], (int)$mf[3])) {
                $errores[] = "Fila $f: fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = "$mf[3]-$mf[2]-$mf[1]";

            $cargo = self::monto($hoja, "G$f");
            $abono = self::monto($hoja, "H$f");
            $saldo = self::monto($hoja, "I$f");
            if ($cargo == 0.0 && $abono == 0.0) {
                $errores[] = "Fila $f: movimiento sin cargo ni abono ($movimiento)";
                continue;
            }

            $referencia = self::limpia(self::celda($hoja, "B$f"));   // polimórfica: rastreo, RFC+nombre, No. de cheque o folio
            $ordenante  = self::limpia(self::celda($hoja, "J$f"));

            // En las domiciliaciones el Ordenante viene vacío y la referencia
            // trae "RFC   NOMBRE": de ahí sale la contraparte.
            $rfc = null;
            if ($ordenante === '' && $referencia !== '') {
                $tokens = preg_split('/\s+/', $referencia) ?: [];
                if (preg_match('/^[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{0,3}$/u', $tokens[0] ?? '')) {
                    $rfc       = array_shift($tokens);
                    $ordenante = implode(' ', $tokens);
                }
            }

            $sumCargos += $cargo;
            $sumAbonos += $abono;
            $ultimoSaldo = $saldo;

            $movimientos[] = [
                'banco'              => 'INBURSA',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => null,
                'sucursal'           => null,
                'clave_trans'        => mb_substr(self::celda($hoja, "C$f"), 0, 10) ?: null,
                'descripcion'        => mb_substr($movimiento, 0, 60),
                'cargo'              => $cargo > 0 ? $cargo : null,
                'abono'              => $abono > 0 ? $abono : null,
                'saldo'              => $saldo,
                'referencia'         => mb_substr(self::celda($hoja, "E$f"), 0, 20),
                'concepto'           => mb_substr(self::celda($hoja, "D$f"), 0, 120),
                'banco_contraparte'  => '',
                'cuenta_contraparte' => '',
                'nombre_contraparte' => mb_substr($ordenante, 0, 60),
                'rfc_contraparte'    => $rfc,
                'clave_rastreo'      => mb_substr(self::celda($hoja, "K$f"), 0, 40) ?: null,
                'descripcion_larga'  => mb_substr($referencia, 0, 150),
                // El saldo entra a la huella: cambia tras cada movimiento, así
                // que dos filas del mismo día por el mismo importe no colisionan.
                'huella'             => sha1('INBURSA|' . implode('|', [
                    $cuenta, $fecha, $referencia, self::celda($hoja, "D$f"),
                    self::celda($hoja, "E$f"), $movimiento,
                    sprintf('%.2f', $cargo), sprintf('%.2f', $abono), sprintf('%.2f', $saldo),
                ])),
            ];
        }

        // El archivo trae saldo inicial y saldos corridos: si la cadena no
        // cierra, se leyó mal o el archivo viene incompleto. Es un aviso, no
        // un bloqueo: los movimientos igual se importan.
        $cuadra = null;
        if ($saldoInicial !== null && $ultimoSaldo !== null) {
            $cuadra = abs(($saldoInicial + $sumAbonos - $sumCargos) - $ultimoSaldo) < 0.01;
            if (!$cuadra) {
                $errores[] = sprintf(
                    'La cadena de saldos no cuadra: %s + %s - %s = %s, pero el último saldo es %s',
                    number_format($saldoInicial, 2), number_format($sumAbonos, 2),
                    number_format($sumCargos, 2),
                    number_format($saldoInicial + $sumAbonos - $sumCargos, 2),
                    number_format($ultimoSaldo, 2)
                );
            }
        }

        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'razon_social'  => trim($mr[1] ?? ''),
                'moneda'        => trim($mm[1] ?? ''),
                'saldo_inicial' => $saldoInicial,
                'saldo_final'   => $ultimoSaldo,
                'cargos'        => $sumCargos,
                'abonos'        => $sumAbonos,
                'cuadra'        => $cuadra,
            ],
        ];
    }

    /**
     * Parsea el reporte de movimientos de BBVA: un ".xls" que en realidad es
     * SpreadsheetML 2003 (XML de Excel). Tres hojas, los datos en Hoja1, y
     * un archivo POR CUENTA (la cuenta va en la cabecera, como Inbursa).
     *
     *   A1  Cuenta · B1 <número de cuenta>
     *   A2  Fecha Operación · Concepto · Referencia · Referencia Ampliada ·
     *       Cargo · Abono · Saldo
     *   A3..N  movimientos, sin fila de totales ni de saldo inicial
     *
     * Dos particularidades frente a los otros bancos:
     *
     *  - La fecha es un SERIAL de Excel (46232 = 2026-07-29), no texto.
     *  - El archivo viene del movimiento MÁS RECIENTE al más viejo. Las filas
     *    se invierten antes de devolverlas para que el id de BD quede en el
     *    orden real de aplicación al saldo: get_movimientos ordena por
     *    (fecha, id) y get_saldos_finales toma (fecha DESC, id DESC), así que
     *    conservar el orden del archivo haría que el saldo final del panel
     *    fuera el del primer movimiento del día en vez del último.
     *
     * @param string $ruta Ruta al archivo (PhpSpreadsheet lee desde disco)
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_bbva_xml(string $ruta): array
    {
        try {
            $libro = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xml')->load($ruta);
            $hoja  = $libro->getSheetByName('Hoja1') ?: $libro->getSheet(0);
        } catch (Exception $e) {
            return ['movimientos' => [], 'errores' =>
                ['No se pudo leer el archivo como reporte de BBVA: ' . $e->getMessage()], 'info' => []];
        }

        if (stripos(self::celda($hoja, 'A1'), 'Cuenta') !== 0
            || stripos(self::celda($hoja, 'A2'), 'Fecha') !== 0
            || strcasecmp(self::celda($hoja, 'E2'), 'Cargo') !== 0
            || strcasecmp(self::celda($hoja, 'F2'), 'Abono') !== 0
            || strcasecmp(self::celda($hoja, 'G2'), 'Saldo') !== 0) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout del reporte de movimientos de BBVA'], 'info' => []];
        }

        $cuenta = self::celda($hoja, 'B1');
        if ($cuenta === '') {
            return ['movimientos' => [], 'errores' =>
                ['No se encontró el número de cuenta en la cabecera (celda B1)'], 'info' => []];
        }

        $movimientos = [];
        $errores     = [];

        for ($f = 3; $f <= $hoja->getHighestRow(); $f++) {
            $concepto = self::celda($hoja, "B$f");
            $fechaRaw = self::celda($hoja, "A$f");
            if ($concepto === '' && $fechaRaw === '') continue;

            $fecha = self::fecha_bbva($fechaRaw);
            if ($fecha === null) {
                $errores[] = "Fila $f: fecha inválida ($fechaRaw)";
                continue;
            }

            $cargo = self::monto($hoja, "E$f");
            $abono = self::monto($hoja, "F$f");
            $saldo = self::monto($hoja, "G$f");
            if ($cargo == 0.0 && $abono == 0.0) {
                $errores[] = "Fila $f: movimiento sin cargo ni abono ($concepto)";
                continue;
            }

            $referencia = self::limpia(self::celda($hoja, "C$f"));
            $ampliada   = self::limpia(self::celda($hoja, "D$f"));

            $movimientos[] = [
                'banco'              => 'BBVA',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => null,
                'sucursal'           => null,
                'clave_trans'        => null,
                'descripcion'        => mb_substr($concepto, 0, 60),
                'cargo'              => $cargo > 0 ? $cargo : null,
                'abono'              => $abono > 0 ? $abono : null,
                'saldo'              => $saldo,
                'referencia'         => mb_substr($referencia, 0, 20),
                'concepto'           => mb_substr($ampliada, 0, 120),
                'banco_contraparte'  => '',
                'cuenta_contraparte' => '',
                'nombre_contraparte' => '',
                'rfc_contraparte'    => null,
                'clave_rastreo'      => null,
                'descripcion_larga'  => null,
                'huella'             => sha1('BBVA|' . implode('|', [
                    $cuenta, $fecha, $concepto, $referencia, $ampliada,
                    sprintf('%.2f', $cargo), sprintf('%.2f', $abono), sprintf('%.2f', $saldo),
                ])),
            ];
        }

        // Del más reciente al más viejo -> orden cronológico
        $movimientos = array_reverse($movimientos);

        // Ya en orden, cada saldo debe salir del anterior. Si la cadena no
        // cierra, el archivo viene incompleto o se leyó mal: se avisa sin
        // bloquear la importación.
        $rotas = 0;
        for ($i = 1; $i < count($movimientos); $i++) {
            $esperado = $movimientos[$i - 1]['saldo']
                      + ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            if (abs($esperado - $movimientos[$i]['saldo']) > 0.011) $rotas++;
        }
        if ($rotas > 0) {
            $errores[] = "La cadena de saldos no cierra en $rotas de "
                       . (count($movimientos) - 1) . ' movimientos';
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'razon_social'  => '',
                'moneda'        => '',
                'saldo_inicial' => null,   // BBVA no lo declara
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? ($rotas === 0) : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Tipos de operación del layout nuevo de Bankaool (ver
     * parse_bankaool_xlsx_v2) que representan un CARGO. Todo lo que no
     * empate cae como abono, salvo que no empate con nada reconocido de la
     * lista de abonos tampoco — ver BANKAOOL_V2_ABONOS.
     */
    private const BANKAOOL_V2_CARGOS = [
        'CARGO POR SPEI', 'COMISION POR SPEI', 'COMISION MANEJO BANCA ELECTR', 'IVA',
        'RETIRO', 'PAGO', 'TRASPASO ENVIADO', 'DOMICILIACION', 'PENALIZACION',
    ];

    /** Tipos de operación del layout nuevo que representan un ABONO. */
    private const BANKAOOL_V2_ABONOS = [
        'DEPOSITO', 'ABONO POR', 'ABONO SPEI', 'TRASPASO RECIBIDO',
    ];

    /**
     * Clasifica el "Tipo de operación" del layout nuevo de Bankaool como
     * cargo o abono. A diferencia del layout viejo (un solo Monto con
     * signo), aquí el Monto siempre viene positivo y el signo hay que
     * inferirlo del tipo de operación — no hay otra señal en el archivo.
     * Un tipo no reconocido devuelve null: se reporta como error de fila en
     * vez de adivinar mal en silencio.
     */
    private static function bankaool_v2_signo(string $tipo): ?bool
    {
        $t = mb_strtoupper($tipo);
        foreach (self::BANKAOOL_V2_CARGOS as $clave) if (mb_strpos($t, $clave) !== false) return true;
        foreach (self::BANKAOOL_V2_ABONOS as $clave) if (mb_strpos($t, $clave) !== false) return false;
        return null;
    }

    /**
     * Huella común a los dos layouts de Bankaool (v1 y v2): solo los campos
     * que ambos traen IGUALES para el mismo movimiento real. Bankaool
     * reexporta un movimiento ya reportado con textos y columnas distintas
     * según el layout usado (v1 describe desde el banco emisor y trae saldo;
     * v2 describe desde la contraparte y no trae saldo) — descripcion,
     * concepto y saldo NO entran a la huella por eso; cuenta+fecha+hora+
     * referencia+monto firmado sí basta (verificado contra los 986
     * movimientos ya importados: nunca colisiona más de 2 filas, y las 135
     * colisiones de 2 son siempre el mismo movimiento real en ambos
     * layouts).
     */
    private static function huella_bankaool(string $cuenta, string $fecha, string $hora, string $referencia, float $montoFirmado): string
    {
        return sha1('BANKAOOL|' . implode('|', [$cuenta, $fecha, $hora, trim($referencia), sprintf('%.2f', $montoFirmado)]));
    }

    /**
     * Parsea el export de movimientos de Bankaool. Bankaool tiene dos
     * layouts en circulación (mismo banco, mismo botón de subida — ver
     * BANCOS en el controlador): se detecta cuál es por sus encabezados y se
     * despacha al parser correspondiente.
     *
     * @param string $ruta   Ruta al .xlsx
     * @param string $cuenta Cuenta a la que pertenece el archivo
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_bankaool_xlsx(string $ruta, string $cuenta = ''): array
    {
        $cuenta = trim($cuenta);

        // Layout v3: .xls antiguo (BIFF2) sin encabezados que SÍ trae la
        // cuenta. Se detecta por los bytes de cabecera antes de abrirlo con
        // PhpSpreadsheet (que no lo reconoce); v1 y v2 siguen igual.
        $celdas = self::leer_biff2($ruta);
        if ($celdas !== null) return self::parse_bankaool_xls_v3($celdas, $cuenta);

        if ($cuenta === '') {
            return ['movimientos' => [], 'errores' =>
                ['El archivo de Bankaool no incluye la cuenta: hay que capturarla al subirlo'], 'info' => []];
        }

        try {
            $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $hoja = $reader->load($ruta)->getActiveSheet();
        } catch (Exception $e) {
            return ['movimientos' => [], 'errores' =>
                ['No se pudo leer el archivo como .xlsx: ' . $e->getMessage()], 'info' => []];
        }

        $esV1 = strcasecmp(self::celda($hoja, 'A1'), 'Fecha') === 0
            && stripos(self::celda($hoja, 'B1'), 'Descrip') === 0
            && strcasecmp(self::celda($hoja, 'D1'), 'Monto') === 0
            && strcasecmp(self::celda($hoja, 'E1'), 'Saldo') === 0;
        if ($esV1) return self::parse_bankaool_xlsx_v1($hoja, $cuenta);

        $esV2 = stripos(self::celda($hoja, 'A1'), 'Fecha') === 0
            && stripos(self::celda($hoja, 'B1'), 'Hora') === 0
            && stripos(self::celda($hoja, 'C1'), 'Tipo') === 0
            && strcasecmp(self::celda($hoja, 'F1'), 'Monto') === 0;
        if ($esV2) return self::parse_bankaool_xlsx_v2($hoja, $cuenta);

        return ['movimientos' => [], 'errores' =>
            ['El archivo no tiene el layout del export de movimientos de Bankaool'], 'info' => []];
    }

    /**
     * Layout original de Bankaool, encabezados en la fila 1:
     *
     *   Fecha · Descripción · Referencia · Monto · Saldo · Clave Rastreo
     *
     * Tres particularidades:
     *
     *  - NO trae el número de cuenta en ningún lado (ni cabecera, ni renglón,
     *    ni nombre de archivo), así que se recibe por parámetro: el modal de
     *    subida lo pide cuando el banco es Bankaool.
     *  - Un solo campo Monto con signo (negativo = cargo, positivo = abono),
     *    en vez de dos columnas.
     *  - La fecha es un serial de Excel CON HORA, así que a diferencia de
     *    Afirme, Inbursa y BBVA aquí sí se llena la columna hora.
     */
    private static function parse_bankaool_xlsx_v1($hoja, string $cuenta): array
    {
        $movimientos = [];
        $errores     = [];

        for ($f = 2; $f <= $hoja->getHighestRow(); $f++) {
            $descripcion = self::limpia(self::celda($hoja, "B$f"));
            $fechaRaw    = self::celda($hoja, "A$f");
            if ($descripcion === '' && $fechaRaw === '') continue;

            if (!is_numeric($fechaRaw) || (float)$fechaRaw <= 0) {
                $errores[] = "Fila $f: fecha inválida ($fechaRaw)";
                continue;
            }
            $momento = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$fechaRaw);

            $monto = self::monto($hoja, "D$f");
            if ($monto == 0.0) {
                $errores[] = "Fila $f: movimiento en cero ($descripcion)";
                continue;
            }

            // La descripción trae la contraparte; sin extraerla se perdería,
            // porque Bankaool no manda columnas de contraparte.
            $cuentaContra = preg_match('/Cuenta:\s*(\d{10,18})/', $descripcion, $mc) ? $mc[1] : '';
            $nombreContra = preg_match('/^\w+ POR SPEI\s*-\s*(.+?)\s*-\s*\S+$/u', $descripcion, $mn)
                          ? trim($mn[1]) : '';

            $saldo = self::monto($hoja, "E$f");

            $movimientos[] = [
                'banco'              => 'BANKAOOL',
                'cuenta'             => $cuenta,
                'fecha'              => $momento->format('Y-m-d'),
                'hora'               => $momento->format('H:i'),
                'sucursal'           => null,
                'clave_trans'        => null,
                'descripcion'        => mb_substr($descripcion, 0, 150),
                'cargo'              => $monto < 0 ? abs($monto) : null,
                'abono'              => $monto > 0 ? $monto : null,
                'saldo'              => $saldo,
                'referencia'         => mb_substr(self::celda($hoja, "C$f"), 0, 20),
                'concepto'           => null,
                'banco_contraparte'  => '',
                'cuenta_contraparte' => mb_substr($cuentaContra, 0, 30),
                'nombre_contraparte' => mb_substr($nombreContra, 0, 60),
                'rfc_contraparte'    => null,
                'clave_rastreo'      => mb_substr(self::limpia(self::celda($hoja, "F$f")), 0, 40) ?: null,
                'descripcion_larga'  => null,
                // Huella compartida con v2 (ver parse_bankaool_xlsx_v2): solo
                // cuenta+fecha+hora+referencia+monto con signo, los únicos
                // campos que ambos layouts traen igual para el mismo
                // movimiento real. NO incluye descripcion/concepto/saldo:
                // Bankaool re-exporta el mismo movimiento con textos y
                // columnas distintas según el layout (v1 describe desde el
                // banco emisor, v2 desde la contraparte, y solo v1 trae
                // saldo), así que incluirlos rompía el dedup y duplicaba 135
                // movimientos al resubir en el otro formato (detectado
                // 2026-09-15).
                'huella'             => self::huella_bankaool($cuenta, $momento->format('Y-m-d'), $momento->format('H:i'), self::celda($hoja, "C$f"), $monto),
            ];
        }

        // El archivo viene en orden cronológico; se verifica que cada saldo
        // salga del anterior para detectar un export incompleto.
        $rotas = 0;
        for ($i = 1; $i < count($movimientos); $i++) {
            $delta = ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            if (abs(($movimientos[$i - 1]['saldo'] + $delta) - $movimientos[$i]['saldo']) > 0.011) $rotas++;
        }
        if ($rotas > 0) {
            $errores[] = "La cadena de saldos no cierra en $rotas de "
                       . (count($movimientos) - 1) . ' movimientos';
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'razon_social'  => '',
                'moneda'        => '',
                'saldo_inicial' => null,   // Bankaool no lo declara
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? ($rotas === 0) : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Layout nuevo de Bankaool (visto por primera vez 2026-09-08), encabezados
     * en la fila 1:
     *
     *   Fecha movimiento · Hora movimiento · Tipo de operación ·
     *   Nombre del tercero · Concepto · Monto · Referencia · Clave Rastreo
     *
     * Diferencias contra el layout viejo (v1):
     *
     *  - Fecha y hora vienen separadas y como TEXTO ("07 sep. 2026",
     *    "16:33 h"), no como serial de Excel.
     *  - Monto siempre viene positivo: el signo se infiere del "Tipo de
     *    operación" (ver bankaool_v2_signo) porque el archivo no lo trae de
     *    otra forma.
     *  - No trae columna Saldo: no hay cadena de saldos que verificar, así
     *    que 'cuadra' queda null (no aplica) en vez de true/false.
     */
    private static function parse_bankaool_xlsx_v2($hoja, string $cuenta): array
    {
        $meses = [
            'ene' => 1, 'feb' => 2, 'mar' => 3, 'abr' => 4, 'may' => 5, 'jun' => 6,
            'jul' => 7, 'ago' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dic' => 12,
        ];

        $movimientos = [];
        $errores     = [];

        for ($f = 2; $f <= $hoja->getHighestRow(); $f++) {
            $fechaRaw = self::limpia(self::celda($hoja, "A$f"));
            $tipo     = self::limpia(self::celda($hoja, "C$f"));
            if ($fechaRaw === '' && $tipo === '') continue;

            if (!preg_match('/^(\d{1,2})\s+([a-záéíóú]{3})\.?\s+(\d{4})$/ui', $fechaRaw, $mf) || !isset($meses[mb_strtolower($mf[2])])) {
                $errores[] = "Fila $f: fecha inválida ($fechaRaw)";
                continue;
            }
            $horaRaw = self::limpia(self::celda($hoja, "B$f"));
            $hora    = preg_match('/^(\d{1,2}):(\d{2})/', $horaRaw, $mh) ? sprintf('%02d:%02d', $mh[1], $mh[2]) : '00:00';
            $fecha   = sprintf('%04d-%02d-%02d', $mf[3], $meses[mb_strtolower($mf[2])], $mf[1]);

            $monto = self::monto($hoja, "F$f");
            if ($monto == 0.0) {
                $errores[] = "Fila $f: movimiento en cero ($tipo)";
                continue;
            }

            $esCargo = self::bankaool_v2_signo($tipo);
            if ($esCargo === null) {
                $errores[] = "Fila $f: tipo de operación no reconocido ($tipo), no se pudo determinar cargo o abono";
                continue;
            }

            $descripcion = self::limpia(self::celda($hoja, "D$f"));
            $concepto    = self::limpia(self::celda($hoja, "E$f"));

            // La descripción trae la contraparte en los SPEI, igual que v1.
            $cuentaContra = preg_match('/Cuenta:\s*(\d{10,18})/', $descripcion, $mc) ? $mc[1] : '';
            $nombreContra = preg_match('/^\w+ POR SPEI\s*-\s*(.+?)\s*-\s*\S+$/u', $descripcion, $mn)
                          ? trim($mn[1]) : '';

            $referencia   = self::limpia(self::celda($hoja, "G$f"));
            $claveRastreo = self::limpia(self::celda($hoja, "H$f"));

            $movimientos[] = [
                'banco'              => 'BANKAOOL',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => $hora,
                'sucursal'           => null,
                'clave_trans'        => null,
                'descripcion'        => mb_substr($descripcion, 0, 150),
                'cargo'              => $esCargo ? $monto : null,
                'abono'              => $esCargo ? null : $monto,
                'saldo'              => null,   // este layout no trae saldo
                'referencia'         => mb_substr($referencia, 0, 20),
                'concepto'           => mb_substr($concepto, 0, 150) ?: null,
                'banco_contraparte'  => '',
                'cuenta_contraparte' => mb_substr($cuentaContra, 0, 30),
                'nombre_contraparte' => mb_substr($nombreContra, 0, 60),
                'rfc_contraparte'    => null,
                'clave_rastreo'      => $claveRastreo ?: null,
                'descripcion_larga'  => null,
                // Ver comentario de huella en parse_bankaool_xlsx_v1: misma
                // fórmula, compartida a propósito para que el mismo
                // movimiento re-exportado en el otro layout se reconozca
                // como duplicado.
                'huella'             => self::huella_bankaool($cuenta, $fecha, $hora, $referencia, $esCargo ? -$monto : $monto),
            ];
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'razon_social'  => '',
                'moneda'        => '',
                'saldo_inicial' => null,
                'saldo_final'   => null,   // este layout no trae saldo
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => null,   // no hay saldo con qué verificar la cadena
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Lector mínimo de .xls BIFF2 (Excel 2.x), el formato en que Bankaool
     * exporta el layout v3. PhpSpreadsheet no lo reconoce (ningún lector dice
     * canRead), así que se leen a mano los únicos registros que trae con
     * datos: INTEGER (0x02), NUMBER (0x03) y LABEL (0x04).
     *
     * @return array<int, array<int, string|float>>|null  filas[fila][columna]
     *         (base 0), o null si el archivo no es BIFF2
     */
    private static function leer_biff2(string $ruta): ?array
    {
        $d = @file_get_contents($ruta);
        // BOF (0x0009), longitud 4, versión BIFF2 (0x0002)
        if ($d === false || strncmp($d, "\x09\x00\x04\x00\x02\x00", 6) !== 0) return null;

        $filas = [];
        $n = strlen($d);
        for ($i = 0; $i + 4 <= $n; ) {
            $tipo = ord($d[$i]) | (ord($d[$i + 1]) << 8);
            $len  = ord($d[$i + 2]) | (ord($d[$i + 3]) << 8);
            $dato = substr($d, $i + 4, $len);
            $i += 4 + $len;
            if ($tipo === 0x000A) break;   // EOF
            if ($tipo !== 0x0002 && $tipo !== 0x0003 && $tipo !== 0x0004) continue;
            if (strlen($dato) < 8) continue;

            $f = ord($dato[0]) | (ord($dato[1]) << 8);
            $c = ord($dato[2]) | (ord($dato[3]) << 8);
            // fila(2) columna(2) atributos(3) y luego el valor
            if ($tipo === 0x0002) {
                $v = (float)(ord($dato[7]) | (ord($dato[8] ?? "\0") << 8));
            } elseif ($tipo === 0x0003) {
                $v = unpack('e', substr($dato, 7, 8))[1] ?? 0.0;
            } else {
                // Texto en Windows-1252: sin convertir salen rotos los acentos
                $v = mb_convert_encoding(substr($dato, 8, ord($dato[7])), 'UTF-8', 'Windows-1252');
            }
            $filas[$f][$c] = $v;
        }
        ksort($filas);
        return $filas;
    }

    /**
     * Layout v3 de Bankaool (visto 2026-12-02, archivo "VILLA1.xls"): .xls
     * BIFF2 SIN encabezados y de 37 columnas. A diferencia de v1 y v2 trae la
     * cuenta, el signo explícito y saldo con segundos. Columnas (base 0):
     *
     *   0 id del movimiento · 3 fecha-hora "dd/mm/aaaa hh:mm:ss[.mmm]" ·
     *   4 D=cargo / C=abono · 6 tipo de operación · 7 cargo · 8 abono ·
     *   9 saldo · 10 referencia · 17 descripción larga · 23 CLABE ·
     *   26 número de cuenta
     *
     * La huella es la MISMA de v1/v2 (huella_bankaool): el mismo movimiento ya
     * cargado desde otro layout se reconoce como duplicado.
     *
     * @param array $filas   salida de leer_biff2()
     * @param string $cuenta Cuenta elegida en el modal; vacía si no eligió una
     */
    private static function parse_bankaool_xls_v3(array $filas, string $cuenta): array
    {
        $vacio = fn(array $errores) => ['movimientos' => [], 'errores' => $errores, 'info' => []];
        $txt = function (array $fila, int $c): string {
            $v = $fila[$c] ?? '';
            if (is_float($v)) $v = ($v == floor($v)) ? (string)(int)$v : (string)$v;
            return self::limpia(str_replace("\xC2\xA0", ' ', (string)$v));
        };

        $primera = reset($filas) ?: [];
        $esV3 = isset($primera[3], $primera[4], $primera[26])
            && preg_match('#^\d{2}/\d{2}/\d{4} \d{2}:\d{2}#', (string)$primera[3])
            && in_array($primera[4], ['D', 'C'], true);
        if (!$esV3) {
            return $vacio(['El archivo .xls no tiene el layout del export de movimientos de Bankaool']);
        }

        // La cuenta sale del propio archivo (columna 26); si en el
        // modal se eligió otra, se rechaza en vez de cargar movimientos en la
        // cuenta equivocada.
        $cuentaArchivo = $txt($primera, 26);
        if ($cuentaArchivo === '') return $vacio(['El archivo no trae el número de cuenta']);
        if ($cuenta !== '' && $cuenta !== $cuentaArchivo) {
            return $vacio(["El archivo es de la cuenta $cuentaArchivo pero seleccionaste la $cuenta"]);
        }
        $cuenta = $cuentaArchivo;

        $movimientos = [];
        $errores     = [];
        foreach ($filas as $idx => $fila) {
            $f = $idx + 1;
            if (!preg_match('#^(\d{2})/(\d{2})/(\d{4}) (\d{2}):(\d{2})#', (string)($fila[3] ?? ''), $m)) {
                $errores[] = "Fila $f: fecha inválida (" . ($fila[3] ?? '') . ')';
                continue;
            }
            $fecha = "$m[3]-$m[2]-$m[1]";
            $hora  = "$m[4]:$m[5]";

            $cargo = (float)($fila[7] ?? 0);
            $abono = (float)($fila[8] ?? 0);
            $dc    = $txt($fila, 4);
            if (!(($dc === 'D' && $cargo > 0 && $abono == 0.0) || ($dc === 'C' && $abono > 0 && $cargo == 0.0))) {
                $errores[] = "Fila $f: tipo $dc no coincide con cargo/abono ($cargo / $abono)";
                continue;
            }
            $monto = $dc === 'D' ? -$cargo : $abono;

            $descripcion = $txt($fila, 17);
            if ($descripcion === '') $descripcion = $txt($fila, 6);
            $referencia  = $txt($fila, 10);

            $cuentaContra = preg_match('/Cuenta:\s*(\d{10,18})/', $descripcion, $mc) ? $mc[1] : '';
            $nombreContra = preg_match('/^\w+ POR SPEI\s*-\s*(.+?)\s*-\s*\S+$/u', $descripcion, $mn)
                          ? trim($mn[1]) : '';

            $movimientos[] = [
                'banco'              => 'BANKAOOL',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => $hora,
                'sucursal'           => null,
                'clave_trans'        => null,
                'descripcion'        => mb_substr($descripcion, 0, 150),
                'cargo'              => $dc === 'D' ? $cargo : null,
                'abono'              => $dc === 'C' ? $abono : null,
                'saldo'              => (float)($fila[9] ?? 0),
                'referencia'         => mb_substr($referencia, 0, 20),
                'concepto'           => mb_substr($txt($fila, 6), 0, 150) ?: null,
                'banco_contraparte'  => '',
                'cuenta_contraparte' => mb_substr($cuentaContra, 0, 30),
                'nombre_contraparte' => mb_substr($nombreContra, 0, 60),
                'rfc_contraparte'    => null,
                'clave_rastreo'      => null,
                'descripcion_larga'  => null,
                'huella'             => self::huella_bankaool($cuenta, $fecha, $hora, $referencia, $monto),
            ];
        }

        // Archivo en orden cronológico: cada saldo debe salir del anterior.
        $rotas = 0;
        for ($i = 1; $i < count($movimientos); $i++) {
            $delta = ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            if (abs(($movimientos[$i - 1]['saldo'] + $delta) - $movimientos[$i]['saldo']) > 0.011) $rotas++;
        }
        if ($rotas > 0) {
            $errores[] = "La cadena de saldos no cierra en $rotas de " . (count($movimientos) - 1) . ' movimientos';
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'razon_social'  => $txt($primera, 22),
                'moneda'        => '',
                'saldo_inicial' => null,
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? ($rotas === 0) : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Parsea el AccountHistory de Vantage Bank: un .xls binario de verdad
     * (OLE2/BIFF), a diferencia de Afirme y BBVA que solo usan esa extensión.
     * Hoja Sheet1, encabezados en la fila 1 y datos desde la 2:
     *
     *   Account Number · Post Date · Check · Description · Debit · Credit ·
     *   Status · Balance
     *
     * Particularidades:
     *
     *  - La cuenta viene ENMASCARADA a 4 dígitos (5577) y se guarda así: el
     *    archivo no da el número completo. El catálogo debe darse de alta con
     *    ese mismo valor para que el saldo agrupe por empresa.
     *  - Viene del movimiento MÁS RECIENTE al más viejo, como BBVA: las filas
     *    se invierten para que el id de BD quede en el orden real de
     *    aplicación al saldo.
     *  - Es un banco de EEUU: los importes son dólares. La moneda no se
     *    guarda aquí, la toma el panel de saldos de la Divisa del catálogo.
     *  - El saldo puede ser negativo (sobregiro).
     *
     * @param string $ruta Ruta al .xls
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_vantage_xls(string $ruta): array
    {
        try {
            $libro = \PhpOffice\PhpSpreadsheet\IOFactory::createReader('Xls')->load($ruta);
            $hoja  = $libro->getSheetByName('Sheet1') ?: $libro->getSheet(0);
        } catch (Exception $e) {
            return ['movimientos' => [], 'errores' =>
                ['No se pudo leer el archivo como .xls de Vantage: ' . $e->getMessage()], 'info' => []];
        }

        if (stripos(self::celda($hoja, 'A1'), 'Account') !== 0
            || stripos(self::celda($hoja, 'B1'), 'Post Date') !== 0
            || strcasecmp(self::celda($hoja, 'E1'), 'Debit')   !== 0
            || strcasecmp(self::celda($hoja, 'F1'), 'Credit')  !== 0
            || strcasecmp(self::celda($hoja, 'H1'), 'Balance') !== 0) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout del AccountHistory de Vantage Bank'], 'info' => []];
        }

        $movimientos = [];
        $errores     = [];
        $pendientes  = 0;

        for ($f = 2; $f <= $hoja->getHighestRow(); $f++) {
            $cuenta      = self::celda($hoja, "A$f");
            $descripcion = self::limpia(self::celda($hoja, "D$f"));
            if ($cuenta === '' && $descripcion === '') continue;

            $fechaRaw = self::celda($hoja, "B$f");
            if (!is_numeric($fechaRaw) || (float)$fechaRaw <= 0) {
                $errores[] = "Fila $f: fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$fechaRaw)->format('Y-m-d');

            $cargo = self::monto($hoja, "E$f");
            $abono = self::monto($hoja, "F$f");
            if ($cargo == 0.0 && $abono == 0.0) {
                $errores[] = "Fila $f: movimiento sin cargo ni abono ($descripcion)";
                continue;
            }

            $estatus = self::celda($hoja, "G$f");
            if ($estatus !== '' && strcasecmp($estatus, 'Posted') !== 0) $pendientes++;

            // La contraparte solo existe dentro de la descripción de los giros
            $contraparte = preg_match('/^WIRE (?:TRANSFER|FEE)\s+(?:FROM\s+|TO\s+)?(.+?)(?:\s*MENOMXMT|\s+\d)/u',
                                      $descripcion, $mc) ? trim($mc[1]) : '';

            $saldo = self::monto($hoja, "H$f");

            $movimientos[] = [
                'banco'              => 'VANTAGE',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => null,
                'sucursal'           => null,
                'clave_trans'        => null,
                'descripcion'        => mb_substr($descripcion, 0, 150),
                'cargo'              => $cargo > 0 ? $cargo : null,
                'abono'              => $abono > 0 ? $abono : null,
                'saldo'              => $saldo,
                'referencia'         => mb_substr(self::celda($hoja, "C$f"), 0, 20),   // No. de cheque
                // El estatus se conserva para poder identificar después los
                // movimientos que se importaron sin confirmar por el banco.
                'concepto'           => mb_substr($estatus, 0, 120),
                'banco_contraparte'  => '',
                'cuenta_contraparte' => '',
                'nombre_contraparte' => mb_substr($contraparte, 0, 60),
                'rfc_contraparte'    => null,
                'clave_rastreo'      => null,
                'descripcion_larga'  => null,
                'huella'             => sha1('VANTAGE|' . implode('|', [
                    $cuenta, $fecha, self::celda($hoja, "C$f"), $descripcion,
                    sprintf('%.2f', $cargo), sprintf('%.2f', $abono), sprintf('%.2f', $saldo),
                ])),
            ];
        }

        // Del más reciente al más viejo -> orden cronológico
        $movimientos = array_reverse($movimientos);

        $rotas = 0;
        for ($i = 1; $i < count($movimientos); $i++) {
            $delta = ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            if (abs(($movimientos[$i - 1]['saldo'] + $delta) - $movimientos[$i]['saldo']) > 0.011) $rotas++;
        }
        if ($rotas > 0) {
            $errores[] = "La cadena de saldos no cierra en $rotas de "
                       . (count($movimientos) - 1) . ' movimientos';
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => implode(', ', array_unique(array_column($movimientos, 'cuenta'))),
                'razon_social'  => '',
                'moneda'        => 'DOLAR AMERICANO',
                'saldo_inicial' => null,
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? ($rotas === 0) : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
                'pendientes'    => $pendientes,
            ],
        ];
    }

    /**
     * Parsea el reporte de movimientos de Banregio: un CSV de verdad (UTF-8,
     * separado por comas). Es el archivo más completo de todos los bancos.
     *
     * Cabecera (9 líneas, la primera columna vacía):
     *   CUENTA: 066001530012 · CLABE: 058164660015300120 · razón social ·
     *   RFC · domicilio · Fecha inicio / Fecha fin
     * Luego los encabezados y los movimientos:
     *   Fecha · Descripción · Referencia · Cargo · Abonos · Saldo · Clasificación
     *
     * Se parsea con fgetcsv y no partiendo por comas: la razón social de la
     * cabecera es "DIAZ GAS, S.A. DE C.V." y esa coma interna partiría la
     * línea en tres campos.
     *
     * La descripción de los SPEI trae la contraparte completa, separada por
     * puntos, y de ahí salen cuatro columnas que ningún otro banco llena
     * salvo Santander:
     *   YUWM447 SPEI. BANORTE. 072164006015009472. DIAZ GAS SA DE CV.
     *   8846APR2202607075509271085. 0000007. TRASPASO ENTRE CUENTAS
     *   folio         banco     cuenta CLABE       nombre     clave rastreo
     *
     * La fila "Saldo Inicial" se salta por el mismo motivo que en Inbursa: no
     * es un movimiento y con archivos traslapados rompería el orden del que
     * depende la cadena de saldos.
     *
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_banregio_csv(string $contenido): array
    {
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);

        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $contenido);
        rewind($fh);
        $filas = [];
        while (($c = fgetcsv($fh, 0, ',')) !== false) $filas[] = $c;
        fclose($fh);

        // Los encabezados marcan dónde empiezan los datos; lo de arriba es
        // la cabecera con los datos de la cuenta.
        $iEnc = null;
        foreach ($filas as $i => $c) {
            if (strcasecmp(trim((string)($c[0] ?? '')), 'Fecha') === 0 && in_array('Saldo', $c, true)) {
                $iEnc = $i;
                break;
            }
        }
        if ($iEnc === null) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout del reporte de movimientos de Banregio'], 'info' => []];
        }

        $cabecera = '';
        foreach (array_slice($filas, 0, $iEnc) as $c) $cabecera .= implode(',', $c) . "\n";

        if (!preg_match('/CUENTA:\s*(\S+)/u', $cabecera, $mc)) {
            return ['movimientos' => [], 'errores' =>
                ['No se encontró el número de cuenta en la cabecera'], 'info' => []];
        }
        $cuenta = $mc[1];
        preg_match('/CLABE:\s*(\S+)/u', $cabecera, $mcl);

        // La razón social va en la línea siguiente a la CLABE. Se localiza por
        // posición y no por "la línea sin etiqueta": la primera de la cabecera
        // es el título "Saldo", que tampoco lleva etiqueta.
        // Sus campos se vuelven a unir con coma porque "DIAZ GAS, S.A. DE C.V."
        // trae una y el CSV la partió.
        $razon = '';
        foreach (array_slice($filas, 0, $iEnc) as $j => $c) {
            $etiqueta = self::limpia((string)($c[1] ?? ''));
            if (stripos($etiqueta, 'CLABE:') === 0 && isset($filas[$j + 1])) {
                $razon = self::limpia(implode(', ', array_slice($filas[$j + 1], 1)));
                break;
            }
        }

        $movimientos  = [];
        $errores      = [];
        $saldoInicial = null;
        $importe = fn($v) => (float)str_replace(['$', ',', ' '], '', trim((string)$v));

        foreach (array_slice($filas, $iEnc + 1) as $n => $c) {
            $linea       = $iEnc + $n + 2;
            $fechaRaw    = trim((string)($c[0] ?? ''));
            $descripcion = self::limpia((string)($c[1] ?? ''));
            if ($fechaRaw === '' && $descripcion === '') continue;

            if (stripos($descripcion, 'Saldo Inicial') !== false) {
                $saldoInicial = $importe($c[5] ?? 0);
                continue;
            }
            if (!preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $fechaRaw, $mf)
                || !checkdate((int)$mf[2], (int)$mf[1], (int)$mf[3])) {
                $errores[] = "Línea $linea: fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = "$mf[3]-$mf[2]-$mf[1]";

            $cargo = $importe($c[3] ?? 0);
            $abono = $importe($c[4] ?? 0);
            $saldo = $importe($c[5] ?? 0);
            if ($cargo == 0.0 && $abono == 0.0) {
                $errores[] = "Línea $linea: movimiento sin cargo ni abono ($descripcion)";
                continue;
            }

            // El guion bajo es un prefijo del propio archivo, no parte del dato
            $referencia = ltrim(self::limpia((string)($c[2] ?? '')), '_');
            $clasific   = self::limpia((string)($c[6] ?? ''));

            $contraparte = self::contraparte_banregio($descripcion);

            $movimientos[] = [
                'banco'              => 'BANREGIO',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => null,
                'sucursal'           => null,
                'clave_trans'        => mb_substr($contraparte['folio'], 0, 10) ?: null,
                'descripcion'        => mb_substr($descripcion, 0, 150),
                'cargo'              => $cargo > 0 ? $cargo : null,
                'abono'              => $abono > 0 ? $abono : null,
                'saldo'              => $saldo,
                'referencia'         => mb_substr($referencia, 0, 40),
                // La Clasificación es la categoría con la que el banco agrupa
                // el movimiento; sirve para conciliar y no cabe en clave_trans.
                'concepto'           => mb_substr($clasific, 0, 120),
                'banco_contraparte'  => mb_substr($contraparte['banco'], 0, 60),
                'cuenta_contraparte' => mb_substr($contraparte['cuenta'], 0, 30),
                'nombre_contraparte' => mb_substr($contraparte['nombre'], 0, 60),
                'rfc_contraparte'    => null,
                'clave_rastreo'      => mb_substr($contraparte['rastreo'], 0, 40) ?: null,
                'descripcion_larga'  => null,
                'huella'             => sha1('BANREGIO|' . implode('|', [
                    $cuenta, $fecha, $descripcion, $referencia,
                    sprintf('%.2f', $cargo), sprintf('%.2f', $abono), sprintf('%.2f', $saldo),
                ])),
            ];
        }

        // El archivo viene en orden cronológico y declara el saldo inicial:
        // se verifica que la cadena cierre para detectar un export incompleto.
        $rotas = 0;
        for ($i = 1; $i < count($movimientos); $i++) {
            $delta = ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            if (abs(($movimientos[$i - 1]['saldo'] + $delta) - $movimientos[$i]['saldo']) > 0.011) $rotas++;
        }
        $cuadra = null;
        if ($saldoInicial !== null && $movimientos) {
            $delta  = ($movimientos[0]['abono'] ?? 0) - ($movimientos[0]['cargo'] ?? 0);
            if (abs(($saldoInicial + $delta) - $movimientos[0]['saldo']) > 0.011) $rotas++;
            $cuadra = ($rotas === 0);
        }
        if ($rotas > 0) {
            $errores[] = "La cadena de saldos no cierra en $rotas de " . count($movimientos) . ' movimientos';
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'clabe'         => $mcl[1] ?? '',
                'razon_social'  => $razon,
                'moneda'        => '',
                'saldo_inicial' => $saldoInicial,
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $cuadra,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Parsea el reporte de movimientos de Mifel: un CSV con BOM UTF-8.
     *
     *   1  Mifel Empresas | Reporte de movimientos: Cuenta 01600408972
     *   4  Saldo total (MXN):,$33758.32     (y disponible / retenido / tránsito)
     *   9  Fecha · Descripción · Folio · Referencia · Cargo (MXN) · Abono (MXN)
     *      · Saldo total (MXN) · RFC · IVA(MXN) · Cheque
     *   10..N  movimientos
     *   N+2..  pie legal del banco
     *
     * Particularidades:
     *
     *  - Es el único archivo con contenido DESPUÉS de los datos (tres líneas
     *    de pie legal), así que se corta en la primera fila cuyo primer campo
     *    no sea una fecha.
     *  - Viene del movimiento MÁS RECIENTE al más viejo, como BBVA y Vantage:
     *    las filas se invierten para que el id de BD quede en el orden real de
     *    aplicación al saldo.
     *  - Referencia, RFC, IVA y Cheque vienen con los rellenos "-" y
     *    "No aplica"; se tratan como vacío en vez de guardarlos literalmente.
     *    El identificador real del movimiento es el Folio.
     *  - La cabecera declara el saldo total, que debe coincidir con el del
     *    último movimiento: es una verificación cruzada contra el banco que
     *    ningún otro export ofrece tan directa.
     *
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_mifel_csv(string $contenido): array
    {
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);

        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $contenido);
        rewind($fh);
        $filas = [];
        while (($c = fgetcsv($fh, 0, ',')) !== false) $filas[] = $c;
        fclose($fh);

        $iEnc = null;
        foreach ($filas as $i => $c) {
            if (strcasecmp(trim((string)($c[0] ?? '')), 'Fecha') === 0
                && stripos(implode(',', $c), 'Saldo') !== false) {
                $iEnc = $i;
                break;
            }
        }
        if ($iEnc === null) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout del reporte de movimientos de Mifel'], 'info' => []];
        }

        $cabecera = '';
        foreach (array_slice($filas, 0, $iEnc) as $c) $cabecera .= implode(',', $c) . "\n";

        if (!preg_match('/Cuenta\s+(\S+)/u', $cabecera, $mc)) {
            return ['movimientos' => [], 'errores' =>
                ['No se encontró el número de cuenta en la cabecera'], 'info' => []];
        }
        $cuenta = $mc[1];

        $importe    = fn($v) => (float)str_replace(['$', ',', ' '], '', trim((string)$v));
        // "-" y "No aplica" son rellenos del propio reporte, no datos
        $dato       = function ($v) {
            $v = self::limpia((string)$v);
            return ($v === '' || $v === '-' || strcasecmp($v, 'No aplica') === 0) ? '' : $v;
        };
        $saldoDeclarado = preg_match('/Saldo total \(MXN\):,\$?\s*([\d.,]+)/u', $cabecera, $ms)
                        ? $importe($ms[1]) : null;

        $movimientos = [];
        $errores     = [];

        foreach (array_slice($filas, $iEnc + 1) as $n => $c) {
            $fechaRaw = trim((string)($c[0] ?? ''));
            // El pie legal del banco va después de los movimientos: en cuanto
            // una fila no empieza con fecha, se acabaron los datos.
            if (!preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $fechaRaw, $mf)) break;
            if (!checkdate((int)$mf[2], (int)$mf[1], (int)$mf[3])) {
                $errores[] = 'Línea ' . ($iEnc + $n + 2) . ": fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = "$mf[3]-$mf[2]-$mf[1]";

            $cargo = $importe($c[4] ?? 0);
            $abono = $importe($c[5] ?? 0);
            $saldo = $importe($c[6] ?? 0);
            $descripcion = self::limpia((string)($c[1] ?? ''));
            if ($cargo == 0.0 && $abono == 0.0) {
                $errores[] = 'Línea ' . ($iEnc + $n + 2) . ": movimiento sin cargo ni abono ($descripcion)";
                continue;
            }

            $folio = $dato($c[2] ?? '');
            $rfc   = $dato($c[7] ?? '');

            $movimientos[] = [
                'banco'              => 'MIFEL',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'hora'               => null,
                'sucursal'           => null,
                'clave_trans'        => null,
                'descripcion'        => mb_substr($descripcion, 0, 150),
                'cargo'              => $cargo > 0 ? $cargo : null,
                'abono'              => $abono > 0 ? $abono : null,
                'saldo'              => $saldo,
                // El Folio es el identificador real; la columna Referencia
                // siempre trae "-".
                'referencia'         => mb_substr($folio, 0, 40),
                'concepto'           => null,
                'banco_contraparte'  => '',
                'cuenta_contraparte' => '',
                'nombre_contraparte' => '',
                'rfc_contraparte'    => $rfc !== '' ? mb_substr($rfc, 0, 15) : null,
                'clave_rastreo'      => null,
                'descripcion_larga'  => null,
                'huella'             => sha1('MIFEL|' . implode('|', [
                    $cuenta, $fecha, $descripcion, $folio,
                    sprintf('%.2f', $cargo), sprintf('%.2f', $abono), sprintf('%.2f', $saldo),
                ])),
            ];
        }

        // Del más reciente al más viejo -> orden cronológico
        $movimientos = array_reverse($movimientos);

        $rotas = 0;
        for ($i = 1; $i < count($movimientos); $i++) {
            $delta = ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            if (abs(($movimientos[$i - 1]['saldo'] + $delta) - $movimientos[$i]['saldo']) > 0.011) $rotas++;
        }
        if ($rotas > 0) {
            $errores[] = "La cadena de saldos no cierra en $rotas de "
                       . (count($movimientos) - 1) . ' movimientos';
        }

        // El saldo que declara la cabecera debe ser el del último movimiento
        $saldoFinal = $movimientos ? end($movimientos)['saldo'] : null;
        $coincide   = null;
        if ($saldoDeclarado !== null && $saldoFinal !== null) {
            $coincide = abs($saldoDeclarado - $saldoFinal) < 0.01;
            if (!$coincide) {
                $errores[] = sprintf(
                    'El saldo del último movimiento (%s) no coincide con el saldo total que declara el archivo (%s)',
                    number_format($saldoFinal, 2), number_format($saldoDeclarado, 2));
            }
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => $cuenta,
                'razon_social'  => '',
                'moneda'        => '',
                'saldo_inicial' => null,   // Mifel declara el final, no el inicial
                'saldo_final'   => $saldoFinal,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? ($rotas === 0 && $coincide !== false) : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
            ],
        ];
    }

    /**
     * Parsea el CSV "Cuentas de Cheques" de Banorte: BOM UTF-8, todo
     * entrecomillado, 13 columnas y una sola cuenta por archivo.
     *
     *   CUENTA · FECHA DE OPERACIÓN · FECHA · REFERENCIA · DESCRIPCIÓN ·
     *   COD. TRANSAC · SUCURSAL · DEPÓSITOS · RETIROS · SALDO · MOVIMIENTO ·
     *   DESCRIPCIÓN DETALLADA · CHEQUE
     *
     * Particularidades:
     *
     *  - La cuenta viene con un apóstrofo delante ('0601500947): es el truco
     *    de Excel para forzar texto, no parte del dato.
     *  - MOVIMIENTO es el folio del banco, consecutivo y sin huecos: entra a
     *    la huella y sirve para detectar movimientos faltantes.
     *  - Las dos fechas son la misma en todo el archivo; se usa FECHA.
     *  - DESCRIPCIÓN DETALLADA llega a 304 caracteres y trae la contraparte
     *    de los SPEI, que se extrae a sus columnas. Por eso descripcion_larga
     *    se amplió a 400.
     *
     * Se llama "Cheques Banorte" porque más adelante entran otras cuentas del
     * mismo banco con otro layout.
     *
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_banorte_cheques_csv(string $contenido): array
    {
        if (!mb_check_encoding($contenido, 'UTF-8')) {
            $contenido = mb_convert_encoding($contenido, 'UTF-8', 'Windows-1252');
        }
        $contenido = preg_replace('/^\xEF\xBB\xBF/', '', $contenido);

        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $contenido);
        rewind($fh);
        $filas = [];
        while (($c = fgetcsv($fh, 0, ',')) !== false) $filas[] = $c;
        fclose($fh);

        // Sin acentos: el portal no siempre los manda igual.
        $norm = fn($x) => strtr(self::limpia(mb_strtoupper((string)$x)),
                                ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
        $enc = array_map($norm, $filas[0] ?? []);
        if (!in_array('CUENTA', $enc, true) || !in_array('DEPOSITOS', $enc, true)
            || !in_array('RETIROS', $enc, true) || !in_array('MOVIMIENTO', $enc, true)) {
            return ['movimientos' => [], 'errores' =>
                ['El archivo no tiene el layout de Cuentas de Cheques de Banorte'], 'info' => []];
        }

        // Columnas por NOMBRE de encabezado, con la posición clásica de
        // respaldo. Bug 2026-10-02 (cuenta 0185322470): un export trajo
        // MOVIMIENTO y DESCRIPCIÓN DETALLADA en orden invertido; leídas por
        // posición, el folio cayó en descripcion_larga, secuencia quedó NULL,
        // llave_natural() no pudo cruzar contra el TXT y se duplicaron 175
        // movimientos.
        $pos = array_flip($enc);
        $col = fn(string $nombre, int $default) => $pos[$nombre] ?? $default;
        $iCuenta  = $col('CUENTA', 0);
        $iFechaOp = $col('FECHA DE OPERACION', 1);
        $iFecha   = $col('FECHA', 2);
        $iRef     = $col('REFERENCIA', 3);
        $iDesc    = $col('DESCRIPCION', 4);
        $iCod     = $col('COD. TRANSAC', 5);
        $iSuc     = $col('SUCURSAL', 6);
        $iDep     = $col('DEPOSITOS', 7);
        $iRet     = $col('RETIROS', 8);
        $iSaldo   = $col('SALDO', 9);
        $iFolio   = $col('MOVIMIENTO', 10);
        $iDetalle = $col('DESCRIPCION DETALLADA', 11);

        $movimientos = [];
        $errores     = [];
        $cuentas     = [];
        // '-' es el vacío de este export
        $dato    = function ($v) { $v = self::limpia((string)$v); return $v === '-' ? '' : $v; };
        $importe = function ($v) {
            $v = str_replace(['$', ',', ' '], '', trim((string)$v));
            return ($v === '-' || $v === '') ? 0.0 : (float)$v;
        };

        foreach (array_slice($filas, 1) as $n => $c) {
            $linea = $n + 2;
            if (count($c) < 12) continue;

            $cuenta = ltrim(self::limpia((string)($c[$iCuenta] ?? '')), "'");
            $fechaRaw = self::limpia((string)($c[$iFecha] ?? ''));
            if ($cuenta === '' && $fechaRaw === '') continue;

            if (!preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $fechaRaw, $mf)
                || !checkdate((int)$mf[2], (int)$mf[1], (int)$mf[3])) {
                $errores[] = "Línea $linea: fecha inválida ($fechaRaw)";
                continue;
            }
            $fecha = "$mf[3]-$mf[2]-$mf[1]";

            // FECHA DE OPERACIÓN (columna B) puede venir distinta de FECHA
            // (columna C, la de aplicación/liquidación): se guarda aparte en
            // vez de descartarla. Si no valida, no bloquea el movimiento.
            $fechaOperacionRaw = self::limpia((string)($c[$iFechaOp] ?? ''));
            $fechaOperacion = null;
            if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $fechaOperacionRaw, $mfo)
                && checkdate((int)$mfo[2], (int)$mfo[1], (int)$mfo[3])) {
                $fechaOperacion = "$mfo[3]-$mfo[2]-$mfo[1]";
            }

            $deposito = $importe($c[$iDep] ?? 0);
            $retiro   = $importe($c[$iRet] ?? 0);
            $saldo    = $importe($c[$iSaldo] ?? 0);
            $desc     = self::limpia((string)($c[$iDesc] ?? ''));
            if ($deposito == 0.0 && $retiro == 0.0) {
                $errores[] = "Línea $linea: movimiento sin depósito ni retiro ($desc)";
                continue;
            }

            $detalle = self::limpia((string)($c[$iDetalle] ?? ''));
            $cp      = self::contraparte_banorte($detalle);
            $folio   = $dato($c[$iFolio] ?? '');
            $cuentas[$cuenta] = true;

            $movimientos[] = [
                'banco'              => 'BANORTE',
                'cuenta'             => $cuenta,
                'fecha'              => $fecha,
                'fecha_operacion'    => $fechaOperacion,
                'hora'               => $cp['hora'] !== '' ? $cp['hora'] : null,
                'sucursal'           => mb_substr($dato($c[$iSuc] ?? ''), 0, 10) ?: null,
                'clave_trans'        => mb_substr($dato($c[$iCod] ?? ''), 0, 10) ?: null,
                'descripcion'        => mb_substr($desc, 0, 150),
                'cargo'              => $retiro   > 0 ? $retiro   : null,
                'abono'              => $deposito > 0 ? $deposito : null,
                'saldo'              => $saldo,
                'referencia'         => mb_substr($dato($c[$iRef] ?? ''), 0, 40),
                'concepto'           => mb_substr($cp['concepto'], 0, 120) ?: null,
                'banco_contraparte'  => mb_substr($cp['banco'], 0, 60),
                'cuenta_contraparte' => mb_substr($cp['cuenta'], 0, 30),
                'nombre_contraparte' => mb_substr($cp['nombre'], 0, 60),
                'rfc_contraparte'    => $cp['rfc'] !== '' ? mb_substr($cp['rfc'], 0, 15) : null,
                'clave_rastreo'      => $cp['rastreo'] !== '' ? mb_substr($cp['rastreo'], 0, 40) : null,
                'descripcion_larga'  => mb_substr($detalle, 0, 400) ?: null,
                // El folio del banco entra a la huella: es único por cuenta y
                // hace imposible que dos movimientos iguales se confundan.
                'huella'             => sha1('BANORTE|' . implode('|', [
                    $cuenta, $fecha, $folio, $desc,
                    sprintf('%.2f', $deposito), sprintf('%.2f', $retiro), sprintf('%.2f', $saldo),
                ])),
                'secuencia'          => is_numeric($folio) ? (int)$folio : null,
            ];
        }

        // Sin folio no hay llave natural: el mismo movimiento ya subido por el
        // TXT de Banorte entraría otra vez. Mejor no importar nada.
        if ($movimientos && !array_filter($movimientos, fn($m) => $m['secuencia'] !== null)) {
            return ['movimientos' => [], 'errores' => [
                'Ningún movimiento trae folio numérico en la columna MOVIMIENTO: sin él no se puede '
                . 'detectar si ya se subió por el TXT y se duplicaría. Revisa el encabezado del archivo.',
            ], 'info' => []];
        }

        $rotas = 0;
        for ($i = 1; $i < count($movimientos); $i++) {
            $delta = ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            if (abs(($movimientos[$i - 1]['saldo'] + $delta) - $movimientos[$i]['saldo']) > 0.011) $rotas++;
        }
        if ($rotas > 0) {
            $errores[] = "La cadena de saldos no cierra en $rotas de "
                       . (count($movimientos) - 1) . ' movimientos';
        }

        // El folio del banco es consecutivo: un hueco significa que al export
        // le faltan movimientos del rango.
        $folios = array_filter(array_column($movimientos, 'secuencia'), fn($v) => $v !== null);
        $huecos = 0;
        if (count($folios) > 1) {
            $huecos = (max($folios) - min($folios) + 1) - count($folios);
            if ($huecos > 0) {
                $errores[] = "Faltan $huecos movimientos en la numeración del banco (folios "
                           . min($folios) . ' a ' . max($folios) . ')';
            }
        }

        $fechas = array_column($movimientos, 'fecha');
        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'        => implode(', ', array_keys($cuentas)),
                'razon_social'  => '',
                'moneda'        => '',
                // El export no lo declara: se deduce del primer movimiento
                'saldo_inicial' => $movimientos
                    ? $movimientos[0]['saldo'] - ($movimientos[0]['abono'] ?? 0) + ($movimientos[0]['cargo'] ?? 0)
                    : null,
                'saldo_final'   => $movimientos ? end($movimientos)['saldo'] : null,
                'cargos'        => array_sum(array_column($movimientos, 'cargo')),
                'abonos'        => array_sum(array_column($movimientos, 'abono')),
                'cuadra'        => $movimientos ? ($rotas === 0 && $huecos === 0) : null,
                'desde'         => $fechas ? min($fechas) : null,
                'hasta'         => $fechas ? max($fechas) : null,
                'folios'        => $folios ? min($folios) . '-' . max($folios) : '',
            ],
        ];
    }

    /**
     * Parsea el TXT "Estado de Cuenta Electrónico Especial Diario" de Banorte
     * (interconexión bancaria). Es el MISMO movimiento que trae el CSV de
     * Cuentas de Cheques, en otro formato: se guarda igual con banco BANORTE y
     * la dedup cruzada la resuelve llave_natural() en insert_bulk().
     *
     * Ancho fijo de 95 caracteres, multicuenta, con cinco tipos de registro
     * (offsets 0-based; el layout del banco los numera desde 1):
     *
     *   11  abre cuenta   25-34 cuenta · 35-40 fecha inicial AAMMDD · 41-46 fecha
     *                     final · 47 clave saldo (1=deudor) · 48-61 saldo inicial
     *                     (2 decimales implícitos) · 62-64 divisa (484=MXN,
     *                     840=USD) · 66-91 nombre abreviado
     *   22  movimiento    6-9 oficina · 10-15 fecha de operación · 16-21 fecha
     *                     valor · 22-26 UTC · 27 clave (1=cargo, 2=abono) ·
     *                     28-41 importe · 42-51 no. de documento/cheque ·
     *                     52-81 referencia · 82-94 folio del banco
     *   23  complemento   4-79 concepto, hasta 5 por movimiento
     *   33  cierra cuenta 35-39 # abonos · 40-53 importe abonos · 54-58 # cargos ·
     *                     59-72 importe cargos · 73 clave saldo · 74-87 saldo final
     *   88  fin de fichero  20-25 total de registros
     *
     * Tres cosas que el layout del banco no dice y el archivo real sí hace:
     *
     *  - El campo 82-94 que el .doc declara "Libre" trae el folio consecutivo
     *    del banco, el mismo que el CSV publica como MOVIMIENTO.
     *  - El archivo cierra con un byte 0x1A (Ctrl-Z, fin de archivo de DOS) en
     *    su propia línea, que no cuenta como registro para el 88.
     *  - El texto sustituye : - ( ) _ por espacios, así que la contraparte
     *    necesita su propio extractor (contraparte_banorte_txt).
     *
     * El movimiento no trae saldo: se acumula desde el saldo inicial del 11 y
     * tiene que caer en el saldo final que declara el 33 de cada cuenta.
     *
     * @return array ['movimientos' => array[], 'errores' => string[], 'info' => array]
     */
    public static function parse_banorte_edc_txt(string $contenido): array
    {
        $lineas = preg_split('/\r\n|\r|\n/', $contenido);

        $movimientos = [];
        $errores     = [];
        $cuentas     = [];
        $registros   = 0;      // para cuadrar contra el total que declara el 88
        $declarados  = null;
        $abierta     = null;   // cuenta abierta por el último 11
        $ultimo      = -1;     // índice del último 22, al que se le cuelgan sus 23

        // AAMMDD → AAAA-MM-DD
        $fecha = function (string $v): ?string {
            if (!preg_match('/^(\d{2})(\d{2})(\d{2})$/', $v, $m)) return null;
            return checkdate((int)$m[2], (int)$m[3], 2000 + (int)$m[1])
                ? '20' . $m[1] . '-' . $m[2] . '-' . $m[3] : null;
        };
        // 14 dígitos con dos decimales implícitos; la clave 1 es saldo deudor
        $monto = function (string $v, string $clave = '2'): ?float {
            $v = trim($v);
            if ($v === '' || !ctype_digit($v)) return null;
            return ($clave === '1' ? -1 : 1) * ((float)$v) / 100;
        };

        foreach ($lineas as $n => $cruda) {
            $linea = rtrim($cruda, "\r\n");
            // línea vacía o el Ctrl-Z final: no son registros
            if (trim($linea, " \t\x1A\x00") === '') continue;
            $num  = $n + 1;
            $tipo = substr($linea, 0, 2);

            if (!in_array($tipo, ['11', '22', '23', '33', '88'], true)) {
                $errores[] = "Línea $num: tipo de registro desconocido ($tipo)";
                continue;
            }
            $registros++;

            if ($tipo === '11') {
                if ($abierta !== null) {
                    $errores[] = "Línea $num: la cuenta {$abierta['cuenta']} quedó sin su registro de cierre";
                }
                $cuenta = self::campo($linea, 25, 10);
                $saldo  = $monto(substr($linea, 48, 14), substr($linea, 47, 1));
                if ($cuenta === '' || $saldo === null) {
                    $errores[] = "Línea $num: cabecera de cuenta ilegible";
                    $abierta = null;
                    continue;
                }
                $abierta = [
                    'cuenta'  => $cuenta,
                    'nombre'  => self::campo($linea, 66, 26),
                    'divisa'  => self::campo($linea, 62, 3),
                    'inicial' => $saldo,
                    'saldo'   => $saldo,   // saldo corrido, arranca en el inicial
                    'cargos'  => 0.0,
                    'abonos'  => 0.0,
                    'n_cargos' => 0,
                    'n_abonos' => 0,
                ];
                $ultimo = -1;
                continue;
            }

            if ($tipo === '88') {
                $declarados = (int)trim(substr($linea, 20, 6));
                continue;
            }

            if ($abierta === null) {
                $errores[] = "Línea $num: registro $tipo fuera de una cuenta abierta";
                continue;
            }

            if ($tipo === '22') {
                $fv = $fecha(substr($linea, 16, 6));   // fecha valor → columna fecha
                $fo = $fecha(substr($linea, 10, 6));   // fecha de operación
                $clave  = substr($linea, 27, 1);
                $imp    = $monto(substr($linea, 28, 14));
                if ($fv === null || $imp === null || !in_array($clave, ['1', '2'], true)) {
                    $errores[] = "Línea $num: movimiento ilegible (fecha, importe o clave de cargo/abono)";
                    continue;
                }
                $cargo = $clave === '1' ? $imp : null;
                $abono = $clave === '2' ? $imp : null;
                $abierta['saldo'] += ($abono ?? 0) - ($cargo ?? 0);
                $abierta['cargos'] += $cargo ?? 0;
                $abierta['abonos'] += $abono ?? 0;
                $abierta[$cargo !== null ? 'n_cargos' : 'n_abonos']++;

                $folio = ltrim(self::campo($linea, 82, 13), '0');
                $movimientos[] = [
                    'banco'           => 'BANORTE',   // el layout es otro, el banco es el mismo
                    'cuenta'          => $abierta['cuenta'],
                    'divisa'          => $abierta['divisa'],
                    'fecha'           => $fv,
                    'fecha_operacion' => $fo,
                    'sucursal'        => self::campo($linea, 6, 4) ?: null,
                    // Los últimos 3 dígitos del UTC son la clave de transacción
                    // que publica el CSV, ceros incluidos ("000").
                    'clave_trans'     => self::campo($linea, 22, 5) !== ''
                                         ? substr(self::campo($linea, 22, 5), -3) : null,
                    'descripcion'     => mb_substr(self::campo($linea, 52, 30), 0, 150),
                    'documento'       => self::campo($linea, 42, 10),
                    'cargo'           => $cargo,
                    'abono'           => $abono,
                    'saldo'           => round($abierta['saldo'], 2),
                    'secuencia'       => is_numeric($folio) ? (int)$folio : null,
                    'detalle'         => [],
                    'linea'           => $num,
                ];
                $ultimo = count($movimientos) - 1;
                continue;
            }

            if ($tipo === '23') {
                if ($ultimo < 0) {
                    $errores[] = "Línea $num: complemento sin movimiento al que pertenecer";
                    continue;
                }
                $texto = self::campo($linea, 4, 76);
                if ($texto !== '') $movimientos[$ultimo]['detalle'][] = $texto;
                continue;
            }

            // 33: cierra la cuenta y valida lo acumulado contra lo que declara
            $cta = $abierta['cuenta'];
            $nAbonos = (int)trim(substr($linea, 35, 5));
            $nCargos = (int)trim(substr($linea, 54, 5));
            $iAbonos = $monto(substr($linea, 40, 14));
            $iCargos = $monto(substr($linea, 59, 14));
            $final   = $monto(substr($linea, 74, 14), substr($linea, 73, 1));

            if ($final === null) {
                $errores[] = "Línea $num: cierre de la cuenta $cta ilegible";
            } else {
                if ($nAbonos !== $abierta['n_abonos'] || $nCargos !== $abierta['n_cargos']) {
                    $errores[] = "Cuenta $cta: el archivo declara $nAbonos abonos y $nCargos cargos, "
                               . "pero trae {$abierta['n_abonos']} y {$abierta['n_cargos']}";
                }
                if ($iAbonos !== null && abs($iAbonos - $abierta['abonos']) > 0.005) {
                    $errores[] = "Cuenta $cta: la suma de abonos no coincide con la declarada por el banco";
                }
                if ($iCargos !== null && abs($iCargos - $abierta['cargos']) > 0.005) {
                    $errores[] = "Cuenta $cta: la suma de cargos no coincide con la declarada por el banco";
                }
                if (abs($abierta['saldo'] - $final) > 0.005) {
                    $errores[] = "Cuenta $cta: el saldo corrido termina en "
                               . number_format($abierta['saldo'], 2) . ' y el banco declara '
                               . number_format($final, 2);
                }
            }
            $cuentas[$cta] = [
                'nombre'  => $abierta['nombre'],
                'divisa'  => $abierta['divisa'],
                'inicial' => $abierta['inicial'],
                'final'   => $final ?? $abierta['saldo'],
                'cargos'  => $abierta['cargos'],
                'abonos'  => $abierta['abonos'],
            ];
            $abierta = null;
            $ultimo  = -1;
        }

        if ($abierta !== null) {
            $errores[] = "La cuenta {$abierta['cuenta']} quedó sin su registro de cierre";
        }
        if ($declarados === null) {
            $errores[] = 'El archivo no trae el registro de fin de fichero (88): puede estar incompleto';
        } elseif ($declarados !== $registros) {
            $errores[] = "El archivo declara $declarados registros y se leyeron $registros";
        }

        // Lo que depende de los complementos se arma al final, cuando el
        // movimiento ya tiene todos sus 23 pegados.
        foreach ($movimientos as &$m) {
            // El primer complemento arranca con la referencia del banco en su
            // propio hueco ("0000000017     , DE LA CUENTA..."): es la columna
            // REFERENCIA del CSV, que tampoco la deja dentro de la descripción
            // detallada. Se separa igual aquí.
            $ref = '';
            if (isset($m['detalle'][0]) && preg_match('/^(\d{4,20})\s+(.*)$/s', $m['detalle'][0], $mr)) {
                $ref = $mr[1];
                $m['detalle'][0] = $mr[2];
            }
            $detalle = trim(implode(' ', array_filter($m['detalle'], fn($d) => trim($d) !== '')));
            $cp      = self::contraparte_banorte_txt($detalle);
            unset($m['detalle'], $m['linea']);

            // Sin referencia en el complemento, la del banco es el número de
            // documento (los cheques la traen ahí).
            if ($ref === '') $ref = $m['documento'];
            unset($m['documento']);

            $m['hora']               = $cp['hora'] !== '' ? $cp['hora'] : null;
            $m['referencia']         = mb_substr($ref, 0, 40);
            $m['concepto']           = mb_substr($cp['concepto'], 0, 120) ?: null;
            $m['banco_contraparte']  = mb_substr($cp['banco'], 0, 60);
            $m['cuenta_contraparte'] = mb_substr($cp['cuenta'], 0, 30);
            $m['nombre_contraparte'] = mb_substr($cp['nombre'], 0, 60);
            $m['rfc_contraparte']    = $cp['rfc'] !== '' ? mb_substr($cp['rfc'], 0, 15) : null;
            $m['clave_rastreo']      = $cp['rastreo'] !== '' ? mb_substr($cp['rastreo'], 0, 40) : null;
            $m['descripcion_larga']  = mb_substr($detalle, 0, 400) ?: null;
            // La huella es la de este archivo; la dedup contra lo que subió el
            // CSV la hace insert_bulk() con la llave natural.
            $m['huella'] = sha1('BANORTE_TXT|' . implode('|', [
                $m['cuenta'], $m['fecha'], (string)$m['secuencia'],
                sprintf('%.2f', $m['cargo'] ?? 0), sprintf('%.2f', $m['abono'] ?? 0),
            ]));
        }
        unset($m);

        // El TXT puede traer cuentas en pesos y en dólares mezcladas: sumarlas
        // en una sola cifra daría un número que no significa nada, así que el
        // resumen se separa un bloque de totales por cada moneda presente.
        $fechas    = array_column($movimientos, 'fecha');
        $usd       = array_keys(array_filter($cuentas, fn($c) => $c['divisa'] === '840'));
        $porMoneda = [];
        foreach ($cuentas as $c) {
            $mon = $c['divisa'] === '840' ? 'USD' : 'MXN';
            if (!isset($porMoneda[$mon])) {
                $porMoneda[$mon] = ['saldo_inicial' => 0.0, 'saldo_final' => 0.0, 'cargos' => 0.0, 'abonos' => 0.0];
            }
            $porMoneda[$mon]['saldo_inicial'] += $c['inicial'];
            $porMoneda[$mon]['saldo_final']   += $c['final'];
            $porMoneda[$mon]['cargos']        += $c['cargos'];
            $porMoneda[$mon]['abonos']        += $c['abonos'];
        }

        return [
            'movimientos' => $movimientos,
            'errores'     => $errores,
            'info'        => [
                'cuenta'       => count($cuentas) . ' cuenta' . (count($cuentas) === 1 ? '' : 's')
                                  . ' · ' . count($movimientos) . ' movimientos',
                'razon_social' => '',
                'moneda'       => $usd ? 'MXN y USD' : 'MXN',
                'cuadra'       => $movimientos ? empty($errores) : null,
                'desde'        => $fechas ? min($fechas) : null,
                'hasta'        => $fechas ? max($fechas) : null,
                'cuentas_usd'  => $usd,
                'por_moneda'   => $porMoneda,
            ],
        ];
    }

    /**
     * Contraparte del complemento (23) del TXT de Banorte. Es el mismo texto
     * que la DESCRIPCIÓN DETALLADA del CSV pero sin puntuación: el TXT cambia
     * : - ( ) _ por espacios, así que las regex de contraparte_banorte() no
     * enganchan y hacen falta estas, que separan por palabra clave.
     *
     *  enviado:  <ref> =REFERENCIA  CTA/CLABE  <clabe>, BEM SPEI BCO <n>
     *            BENEF <nombre>  DATO NO VERIF POR ESTA INST , <concepto>
     *            CVE RASTREO  <clave> RFC  <rfc> IVA  <n> <BANCO> HORA LIQ  hh mm ss
     *  recibido: SPEI RECIBIDO, BCO <n> <BANCO>  HR LIQ  hh mm ss DEL CLIENTE
     *            <nombre> DE LA CLABE <clabe>  CON RFC <rfc> CONCEPTO  <texto>
     *            REFERENCIA  <n> CVE RAST  <clave>
     *
     * @return array{banco:string,cuenta:string,nombre:string,rfc:string,rastreo:string,concepto:string,hora:string}
     */
    private static function contraparte_banorte_txt(string $detalle): array
    {
        $r = ['banco'=>'', 'cuenta'=>'', 'nombre'=>'', 'rfc'=>'', 'rastreo'=>'',
              'concepto'=>'', 'hora'=>''];
        if (trim($detalle) === '') return $r;

        $tomar = function (string $re) use ($detalle) {
            return preg_match($re, $detalle, $m) ? trim($m[1]) : '';
        };

        $r['cuenta'] = $tomar('#(?:CTA/CLABE|DE LA CLABE|A LA CLABE)\s+(\d{10,18})#u');
        $r['rfc']    = $tomar('#\bRFC\s+([A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{0,3})#u');
        // En los recibidos la clave de rastreo lleva espacios dentro
        // ("BE 14807591 260817"), así que corre hasta el RFC o el fin del texto.
        $r['rastreo'] = $tomar('#CVE\s+RAST(?:REO)?\s+(.+?)(?:\s+RFC\s|\s*$)#u');
        // hh mm ss donde el CSV pone hh:mm:ss
        $r['hora'] = preg_match('#H(?:ORA|R)\s+LIQ\s+(\d{2})\s+(\d{2})#u', $detalle, $m)
            ? "$m[1]:$m[2]" : '';

        // Recibido: el concepto va entre CONCEPTO y la referencia o la clave
        $r['concepto'] = $tomar('#\bCONCEPTO\s+(.+?)(?:\s+REFERENCIA\s|\s+CVE\s+RAST|\s*$)#u');
        // Enviado: va suelto entre la leyenda del beneficiario y CVE RASTREO
        if ($r['concepto'] === '') {
            $r['concepto'] = $tomar('#DATO NO VERIF[^,]*,\s*(.+?)\s+CVE\s+RAST#u');
        }

        $r['nombre'] = $tomar('#\bBENEF\s+(.+?)\s+DATO NO VERIF#u');
        if ($r['nombre'] === '') $r['nombre'] = $tomar('#\bBENEF\s+([^,]+)#u');
        if ($r['nombre'] === '') $r['nombre'] = $tomar('#DEL CLIENTE\s+(.+?)\s+DE LA CLABE#u');

        // El banco va justo antes de la hora de liquidación en los dos formatos
        $r['banco'] = $tomar('#(?:IVA\s+[\d.]+|BCO\s+\d+)\s+([A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ .]{2,29}?)\s+H(?:ORA|R)\s+LIQ#u');

        return $r;
    }

    /**
     * Extrae la contraparte de la DESCRIPCIÓN DETALLADA de Banorte, que usa
     * dos formatos según la dirección del SPEI:
     *
     *  enviado:  =REFERENCIA CTA/CLABE: <clabe>, BEM SPEI, BCO:<n> BENEF:<nombre>
     *            (DATO NO VERIFICADO...), <concepto>, CVE RASTREO: <clave>
     *            RFC: <rfc>, IVA: <n> <BANCO> HORA LIQ: <hh:mm:ss>
     *  recibido: SPEI RECIBIDO, BCO:<n> <BANCO> HR LIQ: <hh:mm:ss>, DEL CLIENTE
     *            <nombre>, DE LA CLABE <clabe> CON RFC <rfc>, CONCEPTO: <texto>,
     *            REFERENCIA: <n> CVE RAST: <clave>
     *
     * Lo que no sea un SPEI (comisiones, pagos, traspasos) no trae nada que
     * extraer y devuelve todo vacío.
     *
     * @return array{banco:string,cuenta:string,nombre:string,rfc:string,rastreo:string,concepto:string,hora:string}
     */
    private static function contraparte_banorte(string $detalle): array
    {
        $r = ['banco'=>'', 'cuenta'=>'', 'nombre'=>'', 'rfc'=>'', 'rastreo'=>'', 'concepto'=>'', 'hora'=>''];
        if ($detalle === '') return $r;

        $tomar = function (string $re) use ($detalle) {
            return preg_match($re, $detalle, $m) ? trim($m[1]) : '';
        };

        // CLABE de la contraparte, en cualquiera de las dos redacciones
        $r['cuenta']  = $tomar('#(?:CTA/CLABE:|DE LA CLABE|A LA CLABE)\s*(\d{10,18})#u');
        $r['rastreo'] = $tomar('#CVE\s*RAST(?:REO)?:?\s*([A-Z0-9]{10,})#u');
        $r['rfc']     = $tomar('#RFC:?\s*([A-Z&Ñ]{3,4}\d{6}[A-Z0-9]{0,3})#u');
        $r['concepto'] = $tomar('#CONCEPTO:\s*([^,]+)#u');
        $r['hora']    = $tomar('#H(?:ORA|R)\s*LIQ:\s*(\d{2}:\d{2})#u');

        // Enviado: el beneficiario va tras BENEF: y termina en el paréntesis
        // de la leyenda "(DATO NO VERIFICADO...)"
        $r['nombre'] = $tomar('#BENEF:\s*([^(,]+)#u');
        if ($r['nombre'] === '') $r['nombre'] = $tomar('#DEL CLIENTE\s+([^,]+)#u');

        // El banco va justo antes de la hora de liquidación en los dos formatos
        $r['banco'] = $tomar('#(?:IVA:\s*[\d.]+|BCO:\s*\d+)\s+([A-ZÁÉÍÓÚÑ][A-ZÁÉÍÓÚÑ .]{2,29}?)\s+H(?:ORA|R)\s*LIQ:#u');

        return $r;
    }

    /**
     * Saca la contraparte de la descripción de Banregio, que en los SPEI trae
     * los datos separados por puntos. En los movimientos que no son SPEI
     * (pagos de crédito, cargos) no hay nada que extraer y se devuelve vacío.
     *
     * @return array{folio:string,banco:string,cuenta:string,nombre:string,rastreo:string}
     */
    private static function contraparte_banregio(string $descripcion): array
    {
        $vacio = ['folio' => '', 'banco' => '', 'cuenta' => '', 'nombre' => '', 'rastreo' => ''];
        if (stripos($descripcion, 'SPEI') === false) return $vacio;

        $p = array_map('trim', explode('.', $descripcion));
        if (count($p) < 4) return $vacio;

        // El primer segmento es "FOLIO SPEI"; el folio es lo que va antes
        $folio = trim(preg_replace('/\s*SPEI\s*$/i', '', $p[0]));

        return [
            'folio'   => preg_match('/^[A-Z0-9]{4,10}$/i', $folio) ? $folio : '',
            'banco'   => $p[1],
            'cuenta'  => ctype_digit($p[2]) ? $p[2] : '',
            'nombre'  => $p[3],
            'rastreo' => isset($p[4]) && preg_match('/^[A-Z0-9]{10,}$/i', $p[4]) ? $p[4] : '',
        ];
    }

    /**
     * Fecha de BBVA: normalmente un serial de Excel (46232), con dd/mm/aaaa
     * como respaldo por si el export cambia a texto.
     */
    private static function fecha_bbva(string $v): ?string
    {
        if (is_numeric($v) && (float)$v > 0) {
            return \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$v)->format('Y-m-d');
        }
        if (preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $v, $m) && checkdate((int)$m[2], (int)$m[1], (int)$m[3])) {
            return "$m[3]-$m[2]-$m[1]";
        }
        return null;
    }

    /**
     * Texto de una celda. Las celdas de texto de Inbursa son inlineStr y
     * PhpSpreadsheet puede devolverlas como RichText en vez de string.
     */
    private static function celda($hoja, string $ref): string
    {
        $v = $hoja->getCell($ref)->getValue();
        if ($v instanceof \PhpOffice\PhpSpreadsheet\RichText\RichText) {
            $v = $v->getPlainText();
        }
        // Bankaool rellena las celdas vacías con NBSP (U+00A0), que trim() no
        // quita: sin esto una celda "vacía" se guardaría como un espacio duro
        // en vez de NULL.
        return trim(str_replace("\xC2\xA0", ' ', (string)$v));
    }

    /** Importe de una celda; vacío o no numérico cuenta como 0. */
    private static function monto($hoja, string $ref): float
    {
        $v = str_replace([',', '$', ' '], '', self::celda($hoja, $ref));
        return is_numeric($v) ? (float)$v : 0.0;
    }

    /** Colapsa las corridas de espacios con las que Inbursa rellena las celdas. */
    private static function limpia(string $v): string
    {
        return trim(preg_replace('/\s+/', ' ', $v));
    }

    /**
     * Roturas en la cadena de saldos de una lista de movimientos ya
     * ordenada cronológicamente: cuenta cuántas veces saldo_anterior +
     * abono - cargo no llega al saldo del siguiente movimiento. Cada rotura
     * es indicio de un movimiento que el export omitió entre ambos —así se
     * detectaron los 4 "DEPOSITO SALVO BUEN COBRO" que motivaron este
     * chequeo (ver santander_huecos() en el controlador).
     *
     * @param array[] $movimientos con 'saldo', 'cargo', 'abono'
     * @return array[] una entrada por rotura: ['anterior' => movimiento,
     *   'actual' => movimiento, 'diferencia' => float]
     */
    private static function roturas_cadena_saldos(array $movimientos): array
    {
        $roturas = [];
        for ($i = 1; $i < count($movimientos); $i++) {
            $delta = ($movimientos[$i]['abono'] ?? 0) - ($movimientos[$i]['cargo'] ?? 0);
            $esperado = $movimientos[$i - 1]['saldo'] + $delta;
            $diferencia = $movimientos[$i]['saldo'] - $esperado;
            if (abs($diferencia) > 0.011) {
                $roturas[] = [
                    'anterior'   => $movimientos[$i - 1],
                    'actual'     => $movimientos[$i],
                    'diferencia' => $diferencia,
                ];
            }
        }
        return $roturas;
    }

    /** Extrae un campo de ancho fijo, recortado y normalizado a UTF-8. */
    private static function campo(string $linea, int $ini, int $len): string
    {
        $v = trim(substr($linea, $ini, $len));
        if ($v !== '' && !mb_check_encoding($v, 'UTF-8')) {
            $v = mb_convert_encoding($v, 'UTF-8', 'Windows-1252');
        }
        return $v;
    }

    /**
     * Segunda llave de dedup, para los bancos que publican el MISMO movimiento
     * en dos archivos con formatos distintos, donde la huella (que se calcula
     * distinto en cada parser) nunca coincide entre ellos:
     *
     *  - BANORTE: el CSV de Cuentas de Cheques y el TXT de interconexión.
     *    El TXT escribe la descripción sin puntuación y no trae saldo, así
     *    que la huella no los reconoce como el mismo movimiento. Lo único
     *    idéntico entre ambos es cuenta + fecha + folio del banco + importes,
     *    y el folio es único por cuenta: esa es la llave.
     *
     *  - SANTANDER: el TXT diario de Enlace y los CSV de "Consulta de
     *    movimientos > Chequeras" y "Movimientos SPEI detallados" (otras dos
     *    pantallas del mismo portal, para periodos ya cerrados). Aquí NO hay
     *    folio comparable: la Referencia de cada export es un folio de
     *    sistema distinto para el mismo movimiento (confirmado contra BD
     *    real: ningún substring calza entre ellos). La llave es cuenta +
     *    fecha + HORA (solo HH, sin minutos) + importes + saldo corrido.
     *
     *    Los minutos se descartan a propósito: un mismo movimiento puede
     *    venir con la hora desfasada un minuto entre dos exports (caso real
     *    2026-09-01, cuenta 65505528588: 12:44 en un CSV vs 12:45 en el TXT
     *    para el mismo cargo/saldo — se habría duplicado sin este ajuste).
     *    cuenta+fecha+cargo+abono+saldo corrido, SIN hora, casi siempre basta
     *    (verificado: solo 2 colisiones en 17,055 movimientos reales de
     *    Santander, ambas de movimientos legítimamente distintos que
     *    coinciden en importe/saldo por casualidad), así que se necesita algo
     *    de hora para separarlos — pero el minuto exacto no es confiable
     *    entre exports. HH es el punto medio: separa esas 2 colisiones (verificado
     *    0 colisiones con este criterio) y absorbe el desfase de minuto.
     *
     * Devuelve null —y entonces solo manda la huella, como siempre— cuando el
     * banco no es ninguno de los dos anteriores, o le falta el dato que arma
     * su llave (folio en Banorte, hora/saldo en Santander). Es deliberado: en
     * los bancos cuya secuencia se renumera en cada export (Afirme) o que no
     * la traen, dos movimientos legítimamente iguales del mismo día se
     * perderían si se les aplicara esta lógica.
     */
    private static function llave_natural(
        ?string $banco, ?string $cuenta, ?string $fecha, $secuencia, $cargo, $abono,
        ?string $hora = null, $saldo = null, ?string $referencia = null
    ): ?string {
        $banco = strtoupper(trim((string)$banco));

        if ($banco === 'BANORTE') {
            if ($secuencia === null || $secuencia === '' || !is_numeric($secuencia)) return null;
            return implode('|', [
                'BANORTE', trim((string)$cuenta), substr((string)$fecha, 0, 10),
                (int)$secuencia,
                sprintf('%.2f', (float)$cargo),
                sprintf('%.2f', (float)$abono),
            ]);
        }

        if ($banco === 'SANTANDER') {
            if ($hora === null || $hora === '' || $saldo === null || $saldo === '') return null;
            return implode('|', [
                'SANTANDER', trim((string)$cuenta), substr((string)$fecha, 0, 10), substr(trim($hora), 0, 2),
                sprintf('%.2f', (float)$cargo),
                sprintf('%.2f', (float)$abono),
                sprintf('%.2f', (float)$saldo),
            ]);
        }

        // Bankaool: el layout v3 (.xls) trae la fecha desfasada un día en
        // algunos SPEI respecto a v1, así que la fecha NO entra a la llave;
        // hora+saldo corrido+importes+referencia bastan para identificar el
        // movimiento. v2 no trae saldo y queda fuera (solo huella).
        if ($banco === 'BANKAOOL') {
            if ($hora === null || $hora === '' || $saldo === null || $saldo === '') return null;
            return implode('|', [
                'BANKAOOL', trim((string)$cuenta), substr(trim($hora), 0, 5),
                sprintf('%.2f', (float)$cargo),
                sprintf('%.2f', (float)$abono),
                sprintf('%.2f', (float)$saldo),
                trim((string)$referencia),
            ]);
        }

        return null;
    }

    /**
     * Inserta los movimientos parseados saltando los que ya existen (huella
     * UNIQUE, más la llave natural de llave_natural() para Banorte y
     * Santander, que publican el mismo movimiento en dos formatos de
     * archivo distintos). Todo o nada: un error de BD hace rollback.
     *
     * @return array ['insertados' => int, 'duplicados' => int]
     */
    public function insert_bulk(array $movimientos, string $archivo, ?int $usuario): array
    {
        if (empty($movimientos)) return ['insertados' => 0, 'duplicados' => 0, 'completados' => 0];

        $fechas = array_column($movimientos, 'fecha');
        // Un día antes del mínimo: Bankaool v3 trae algunos SPEI con la fecha
        // un día después que v1; la llave natural (sin fecha) solo los
        // reconoce si esas filas están cargadas aquí.
        $existentes = $this->sql->select(
            'SELECT id, huella, banco, cuenta, CONVERT(varchar(10), fecha, 23) AS fecha,
                    secuencia, cargo, abono, hora, saldo, ' . implode(', ', array_diff(self::CAMPOS_COMPLETABLES, ['hora', 'saldo'])) . '
             FROM [TG].[dbo].[movimientos_bancarios] WHERE fecha BETWEEN DATEADD(day, -1, CAST(? AS date)) AND ?;',
            [min($fechas), max($fechas)]
        ) ?: [];
        // strtolower(): la columna huella es UNIQUE con collation
        // case-insensitive (Modern_Spanish_CI_AS — SQL Server no distingue
        // 'abc' de 'ABC' al comparar ni al aplicar el índice), pero
        // isset()/array key de PHP SÍ distingue mayúsculas de minúsculas.
        // Bug encontrado 2026-09-21: las 851 huellas de BANKAOOL en BD están
        // en MAYÚSCULAS (origen anterior a sha1(), que siempre da
        // minúsculas), así que ningún movimiento de ese banco se reconocía
        // como duplicado aquí — el único motivo por el que no se duplicaban
        // datos es que el INSERT then tronaba contra el índice UNIQUE real
        // (case-insensitive) y hacía rollback de TODA la importación, sin
        // guardar ni los movimientos nuevos legítimos. Normalizar a
        // minúsculas en PHP hace que esta comparación coincida con lo que
        // SQL Server ya considera "igual".
        //
        // Los valores son el índice de la fila en $existentes (para poder
        // completarla, ver completa_existente()); -1 = insertado en esta misma
        // llamada, que no se completa.
        $vistas = [];
        foreach ($existentes as $i => $e) $vistas[strtolower($e['huella'])] = $i;

        // Llaves naturales de lo ya guardado en el rango, calculadas igual que
        // las de los movimientos entrantes.
        $llaves = [];
        foreach ($existentes as $i => $e) {
            $l = self::llave_natural($e['banco'], $e['cuenta'], $e['fecha'],
                                     $e['secuencia'], $e['cargo'], $e['abono'], $e['hora'], $e['saldo'], $e['referencia'] ?? null);
            if ($l !== null) $llaves[$l] = $i;
        }

        $insertados = $duplicados = $completados = 0;
        // cuenta+fecha de Santander/Afirme tocadas en este insert: al terminar
        // se renumera orden_dia solo para esas (ver
        // recalcula_orden_dia_santander / recalcula_orden_dia_afirme).
        $diasSantander = [];
        $diasAfirme    = [];
        $this->sql->beginTransaction();
        try {
            foreach ($movimientos as $m) {
                $llave = self::llave_natural($m['banco'], $m['cuenta'], $m['fecha'],
                                             $m['secuencia'] ?? null, $m['cargo'] ?? 0, $m['abono'] ?? 0,
                                             $m['hora'] ?? null, $m['saldo'] ?? null, $m['referencia'] ?? null);
                $huellaCmp = strtolower($m['huella']);
                $previo = $vistas[$huellaCmp] ?? ($llave !== null ? ($llaves[$llave] ?? null) : null);
                if ($previo !== null) {
                    $duplicados++;
                    if ($previo >= 0 && $this->completa_existente($existentes[$previo], $m)) $completados++;
                    continue;
                }
                $vistas[$huellaCmp] = -1;   // dedup también dentro del mismo archivo
                if ($llave !== null) $llaves[$llave] = -1;
                $this->sql->insert(
                    'INSERT INTO [TG].[dbo].[movimientos_bancarios]
                     (banco, cuenta, fecha, fecha_operacion, hora, sucursal, clave_trans, descripcion,
                      cargo, abono, saldo, referencia, concepto, banco_contraparte,
                      cuenta_contraparte, nombre_contraparte, rfc_contraparte,
                      clave_rastreo, descripcion_larga, huella, secuencia,
                      archivo_origen, created_by)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?);',
                    [
                        $m['banco'], $m['cuenta'], $m['fecha'], $m['fecha_operacion'] ?? null,
                        $m['hora'], $m['sucursal'] ?? null,
                        $m['clave_trans'] ?? null, $m['descripcion'], $m['cargo'], $m['abono'],
                        $m['saldo'], $m['referencia'] ?? null, $m['concepto'] ?? null, $m['banco_contraparte'] ?? null,
                        $m['cuenta_contraparte'] ?? null, $m['nombre_contraparte'] ?? null, $m['rfc_contraparte'] ?? null,
                        $m['clave_rastreo'] ?? null, $m['descripcion_larga'] ?? null, $m['huella'],
                        $m['secuencia'] ?? null, $archivo, $usuario,
                    ]
                );
                $insertados++;
                $banco = strtoupper(trim((string)$m['banco']));
                if ($banco === 'SANTANDER') {
                    $diasSantander[$m['cuenta'] . '|' . $m['fecha']] = [$m['cuenta'], $m['fecha']];
                } elseif ($banco === 'AFIRME') {
                    $diasAfirme[$m['cuenta'] . '|' . $m['fecha']] = [$m['cuenta'], $m['fecha']];
                }
            }
            foreach ($diasSantander as [$cuenta, $fecha]) {
                self::recalcula_orden_dia_santander($this->sql, $cuenta, $fecha);
            }
            foreach ($diasAfirme as [$cuenta, $fecha]) {
                self::recalcula_orden_dia_afirme($this->sql, $cuenta, $fecha);
            }
            $this->sql->commit();
        } catch (Exception $e) {
            $this->sql->rollBack();
            throw $e;
        }
        return ['insertados' => $insertados, 'duplicados' => $duplicados, 'completados' => $completados];
    }

    /**
     * Campos informativos que un segundo archivo del mismo movimiento puede
     * aportar cuando el primero los dejó vacíos (p. ej. el TXT de Banorte no
     * trae la contraparte de los depósitos que el CSV sí, o el layout v2 de
     * Bankaool no trae saldo). Quedan fuera a propósito los que identifican
     * el movimiento —fecha, importes, descripción, huella, secuencia—: el
     * match ya dice que son el mismo, y secuencia/orden_dia los usan las
     * renumeraciones por banco.
     */
    private const CAMPOS_COMPLETABLES = [
        'fecha_operacion', 'hora', 'sucursal', 'clave_trans', 'saldo', 'referencia',
        'concepto', 'banco_contraparte', 'cuenta_contraparte', 'nombre_contraparte',
        'rfc_contraparte', 'clave_rastreo', 'descripcion_larga',
    ];

    /**
     * Completa la fila ya guardada $e con lo que trae el movimiento entrante
     * $m, SOLO en los campos que $e tiene vacíos (NULL o ''). Nunca
     * sobrescribe un dato existente. Actualiza $e por referencia para que un
     * tercer match en el mismo archivo no repita el UPDATE.
     *
     * @return bool true si se completó algún campo
     */
    private function completa_existente(array &$e, array $m): bool
    {
        $vacio = fn($v) => $v === null || trim((string)$v) === '';
        $set = [];
        foreach (self::CAMPOS_COMPLETABLES as $campo) {
            if ($vacio($e[$campo] ?? null) && !$vacio($m[$campo] ?? null)) {
                $set[$campo] = $m[$campo];
            }
        }
        if (!$set) return false;

        $this->sql->update(
            'UPDATE [TG].[dbo].[movimientos_bancarios] SET '
            . implode(', ', array_map(fn($c) => "$c = ?", array_keys($set)))
            . ' WHERE id = ?;',
            [...array_values($set), $e['id']]
        );
        $e = array_merge($e, $set);
        return true;
    }

    /**
     * Renumera orden_dia para una cuenta+fecha de Santander después de
     * insertar movimientos nuevos ahí, para que refleje el orden real de
     * aplicación al saldo (mismo criterio y misma evidencia que ya documenta
     * get_movimientos(): "verificado 2026-07-23... 0 roturas por orden de
     * archivo vs 11 por hora" — el id de inserción SÍ es ese orden real
     * dentro de un mismo archivo, la hora truncada a minutos NO).
     *
     * Por eso el id manda DENTRO de cada archivo_origen. Solo cuando el día
     * mezcla más de un archivo (TXT + CSV, el único caso real — ver
     * llave_natural()) se usa la hora para intercalar sus movimientos entre
     * sí, con el TXT antes que el CSV en empate porque es la fuente diaria
     * de siempre y el CSV solo rellena huecos.
     *
     * Antes esto ordenaba TODO el día por hora, con el id solo como
     * desempate: bug encontrado 2026-09-21 (análisis de roturas de cadena en
     * Santander tras importar 16 TXT de agosto/septiembre) — reordenaba días
     * de un solo archivo que ya cerraban bien por id, rompiendo su cadena de
     * saldos en cada reimport (87% de las roturas activas en ese momento
     * eran de este origen, verificado reordenando por id). Un intento previo
     * de agrupar por archivo completo (MIN(hora) por archivo) regresionaba el
     * caso puntual de docs/sql/backfill_orden_dia_santander.sql, cuenta
     * 65505339719: ahí un movimiento del CSV cae, por su hora real, ENTRE dos
     * movimientos del TXT del mismo día, no antes ni después del bloque
     * completo. Intercalar por hora real (no por bloque) resuelve ambos
     * casos sin regresión, verificado contra BD real.
     *
     * Segundo paso (2026-11-26): cuando el día mezcla archivos y el orden por
     * hora deja roturas, se prueba también el orden que dicta la propia
     * cadena de saldos (ajusta_orden_dia_santander_por_cadena) y se queda el
     * que tenga menos roturas. Caso real: el 3/11/2026 (2/11 inhábil) el
     * banco asentó fin de semana y lunes con fecha 3/11; los CSV bajados el
     * 2/11 traían horas de sábado/domingo/lunes y al intercalarlos por hora
     * con el TXT del día se rompió la cadena en 7 cuentas sin faltar
     * ningún movimiento.
     */
    private static function recalcula_orden_dia_santander($db, string $cuenta, string $fecha): void
    {
        // n_archivo/n_total (CTE base): "hay más de un archivo_origen ese
        // día" no se puede evaluar con un CASE dentro del ORDER BY del
        // ROW_NUMBER() (SQL Server no anida funciones de ventana), así que se
        // materializa antes. n_archivo < n_total ⇔ ese archivo no es el único
        // del día. Un CTE tampoco puede ir dentro del subquery de un JOIN
        // (";WITH" solo es válido al inicio del statement): por eso el
        // ROW_NUMBER() sale en un segundo CTE (ordenado) encadenado al
        // primero, y el JOIN referencia ese CTE directo, no un subquery.
        $db->update(
            ";WITH base AS (
                 SELECT id, hora, archivo_origen,
                        COUNT(*) OVER (PARTITION BY archivo_origen) AS n_archivo,
                        COUNT(*) OVER () AS n_total
                 FROM [TG].[dbo].[movimientos_bancarios]
                 WHERE banco = 'SANTANDER' AND cuenta = ? AND fecha = ?
             ),
             ordenado AS (
                 SELECT id, ROW_NUMBER() OVER (ORDER BY
                     CASE WHEN n_archivo < n_total THEN hora END,
                     CASE WHEN n_archivo < n_total
                          THEN CASE WHEN archivo_origen LIKE '%.csv' THEN 1 ELSE 0 END END,
                     id
                 ) AS rn
                 FROM base
             )
             UPDATE m SET orden_dia = d.rn
             FROM [TG].[dbo].[movimientos_bancarios] m
             JOIN ordenado d ON d.id = m.id;",
            [$cuenta, $fecha]
        );

        self::ajusta_orden_dia_santander_por_cadena($db, $cuenta, $fecha);
    }

    /**
     * Segundo paso de recalcula_orden_dia_santander(): solo para días que
     * mezclan más de un archivo_origen (TXT + CSV) y cuyo orden por hora
     * dejó roturas en la cadena de saldos. Calcula el orden que dicta la
     * cadena (orden_por_cadena_saldos) y lo aplica únicamente si deja
     * MENOS roturas que el orden actual; si no mejora (p.ej. falta un
     * movimiento de verdad) deja el orden por hora como estaba. Los días de
     * un solo archivo no se tocan: ahí el id ya es el orden real.
     */
    private static function ajusta_orden_dia_santander_por_cadena($db, string $cuenta, string $fecha): void
    {
        $filas = $db->select(
            "SELECT id, archivo_origen, cargo, abono, saldo
             FROM [TG].[dbo].[movimientos_bancarios]
             WHERE banco = 'SANTANDER' AND cuenta = ? AND fecha = ?
             ORDER BY orden_dia, id;",
            [$cuenta, $fecha]
        ) ?: [];
        if (count($filas) < 2) return;
        if (count(array_unique(array_column($filas, 'archivo_origen'))) < 2) return;

        foreach ($filas as &$f) {
            $f['cargo'] = $f['cargo'] !== null ? (float)$f['cargo'] : null;
            $f['abono'] = $f['abono'] !== null ? (float)$f['abono'] : null;
            $f['saldo'] = (float)$f['saldo'];
        }
        unset($f);

        // Cierre del día anterior (último movimiento por orden de aplicación):
        // es el saldo desde el que arranca la cadena de este día.
        $previo = $db->select(
            "SELECT TOP 1 saldo FROM [TG].[dbo].[movimientos_bancarios]
             WHERE banco = 'SANTANDER' AND cuenta = ? AND fecha < ?
             ORDER BY fecha DESC, ISNULL(orden_dia, id) DESC, id DESC;",
            [$cuenta, $fecha]
        );
        $saldoPrevio = $previo ? (float)$previo[0]['saldo'] : null;

        $actual = self::roturas_orden_con_previo($filas, $saldoPrevio);
        if ($actual === 0) return;

        $cadena = self::orden_por_cadena_saldos($filas, $saldoPrevio);
        if (self::roturas_orden_con_previo($cadena, $saldoPrevio) >= $actual) return;

        foreach ($cadena as $i => $f) {
            if ($f['id'] === $filas[$i]['id']) continue;   // ya estaba en esa posición
            $db->update(
                'UPDATE [TG].[dbo].[movimientos_bancarios] SET orden_dia = ? WHERE id = ?;',
                [$i + 1, $f['id']]
            );
        }
    }

    /** Roturas de la cadena de saldos de $filas (en ese orden), contando el arranque desde $saldoPrevio. */
    private static function roturas_orden_con_previo(array $filas, ?float $saldoPrevio): int
    {
        if ($saldoPrevio !== null) {
            array_unshift($filas, ['saldo' => $saldoPrevio, 'cargo' => null, 'abono' => null]);
        }
        return count(self::roturas_cadena_saldos($filas));
    }

    /**
     * Ordena los movimientos de UN día según la cadena de saldos: el
     * siguiente es el que, restando su efecto a su saldo, da el saldo del
     * anterior (saldo_previo = saldo - abono + cargo). Arranca en $saldoPrevio
     * (cierre del día anterior). Si la cadena se corta (movimiento faltante),
     * continúa con la fila cuyo saldo previo no es saldo de ninguna otra
     * restante —el arranque del siguiente tramo— para no perder filas. En
     * empates respeta el orden en que llegaron ($filas).
     *
     * @param array[] $filas cada una con id, cargo, abono, saldo (float|null)
     * @return array[] las mismas filas, reordenadas
     */
    public static function orden_por_cadena_saldos(array $filas, ?float $saldoPrevio): array
    {
        $cent = fn($v) => (int)round($v * 100);
        $previoDe = fn(array $f) => $cent($f['saldo'] - ($f['abono'] ?? 0) + ($f['cargo'] ?? 0));

        $porPrevio = [];      // saldo previo (centavos) => índices en orden de llegada
        $conSaldo  = [];      // saldo (centavos) => cuántas filas restantes lo tienen
        foreach ($filas as $k => $f) {
            $porPrevio[$previoDe($f)][] = $k;
            $c = $cent($f['saldo']);
            $conSaldo[$c] = ($conSaldo[$c] ?? 0) + 1;
        }

        $usada = [];
        $res   = [];
        $saldo = $saldoPrevio !== null ? $cent($saldoPrevio) : null;
        $n     = count($filas);

        while (count($res) < $n) {
            $k = null;
            if ($saldo !== null && !empty($porPrevio[$saldo])) {
                while ($porPrevio[$saldo]) {
                    $cand = array_shift($porPrevio[$saldo]);
                    if (!isset($usada[$cand])) { $k = $cand; break; }
                }
            }
            if ($k === null) {
                // Arranque o hueco: fila restante cuyo saldo previo no es el saldo de otra restante.
                foreach ($filas as $i => $f) {
                    if (isset($usada[$i])) continue;
                    $p     = $previoDe($f);
                    $otros = ($conSaldo[$p] ?? 0) - ($cent($f['saldo']) === $p ? 1 : 0);
                    if ($otros <= 0) { $k = $i; break; }
                }
                if ($k === null) {
                    foreach ($filas as $i => $f) {
                        if (!isset($usada[$i])) { $k = $i; break; }
                    }
                }
            }
            $usada[$k] = true;
            $res[]     = $filas[$k];
            $c         = $cent($filas[$k]['saldo']);
            $conSaldo[$c]--;
            $saldo     = $c;
        }
        return $res;
    }

    /**
     * Renumera orden_dia para una cuenta+fecha de Afirme después de insertar
     * movimientos nuevos ahí: normalmente el id de inserción ya coincide con
     * el orden cronológico (secuencia ascendente = orden de aplicación al
     * saldo, ver parse_afirme_tsv), pero el export puede llegar con la
     * secuencia invertida sin avisar (visto por primera vez 2026-09-08 —
     * ver orden_secuencia_afirme). Mismo criterio aquí: se prueban ambas
     * direcciones de secuencia sobre lo que ya quedó en BD ese día y se usa
     * la que tenga menos roturas en la cadena de saldos.
     */
    private static function recalcula_orden_dia_afirme($db, string $cuenta, string $fecha): void
    {
        $filas = $db->select(
            "SELECT id, secuencia, cargo, abono, saldo
             FROM [TG].[dbo].[movimientos_bancarios]
             WHERE banco = 'AFIRME' AND cuenta = ? AND fecha = ? AND secuencia IS NOT NULL
             ORDER BY id;",
            [$cuenta, $fecha]
        ) ?: [];
        if (count($filas) < 2) return;

        foreach ($filas as &$f) {
            $f['cargo'] = $f['cargo'] !== null ? (float)$f['cargo'] : null;
            $f['abono'] = $f['abono'] !== null ? (float)$f['abono'] : null;
            $f['saldo'] = (float)$f['saldo'];
        }
        unset($f);

        $ordenado = self::orden_secuencia_afirme($filas);

        $rn = 1;
        foreach ($ordenado as $f) {
            $db->update(
                'UPDATE [TG].[dbo].[movimientos_bancarios] SET orden_dia = ? WHERE id = ?;',
                [$rn, $f['id']]
            );
            $rn++;
        }
    }

    /**
     * Aplica recalcula_orden_dia_afirme() a las fechas indicadas de una
     * cuenta. Expone bajo demanda, desde el botón "Corregir" del card
     * "¿Faltan movimientos de Afirme?" (ver huecos_afirme), el mismo
     * recálculo que insert_bulk ya hace automáticamente para las cuentas
     * tocadas por un import — para las que quedaron mal alineadas por
     * haberse importado antes de que ese fix existiera.
     *
     * @param string[] $fechas 'Y-m-d'
     * @return int cuántas fechas se recalcularon
     */
    public function corregir_orden_afirme(string $cuenta, array $fechas): int
    {
        $n = 0;
        foreach (array_unique($fechas) as $fecha) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) continue;
            self::recalcula_orden_dia_afirme($this->sql, $cuenta, $fecha);
            $n++;
        }
        return $n;
    }

    /**
     * Movimientos filtrados. $filtros: desde, hasta (obligatorios),
     * cuenta, tipo ('cargo'|'abono'), q (texto libre).
     *
     * $cuentasPermitidas: si viene no vacío, restringe SIEMPRE a esas cuentas
     * sin importar lo que traiga $filtros['cuenta'] (perfiles con permiso
     * acotado, p.ej. Crédito, ver Tesoreria::CUENTAS_PERFIL_CREDITO).
     */
    public function get_movimientos(array $filtros, ?array $cuentasPermitidas = null): array
    {
        $where  = 'WHERE fecha BETWEEN ? AND ?';
        $params = [$filtros['desde'], $filtros['hasta']];

        if ($cuentasPermitidas !== null) {
            if (!$cuentasPermitidas) return [];
            $ph      = implode(',', array_fill(0, count($cuentasPermitidas), '?'));
            $where  .= " AND cuenta IN ($ph)";
            array_push($params, ...$cuentasPermitidas);
        }
        if (!empty($filtros['cuenta'])) {
            $where   .= ' AND cuenta = ?';
            $params[] = $filtros['cuenta'];
        }
        if (($filtros['tipo'] ?? '') === 'cargo') $where .= ' AND cargo IS NOT NULL';
        if (($filtros['tipo'] ?? '') === 'abono') $where .= ' AND abono IS NOT NULL';
        if (!empty($filtros['q'])) {
            $where .= ' AND (concepto LIKE ? OR nombre_contraparte LIKE ? OR descripcion LIKE ?
                             OR referencia LIKE ? OR cuenta_contraparte LIKE ?)';
            $like   = '%' . $filtros['q'] . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }

        // fecha ASC + id ASC (formato estado de cuenta): días viejos arriba y
        // el saldo final como última fila. El id conserva el orden de línea
        // del archivo, que es el orden real de aplicación al saldo (la hora
        // NO lo es: el banco registra movimientos con hora de operación pero
        // los aplica después; verificado 2026-07-23 contra el TXT del 20/07 —
        // 0 roturas de cadena de saldo en orden de archivo vs 11 por hora).
        //
        // ISNULL(orden_dia, id): en Santander el id deja de ser ese orden
        // real cuando dos archivos de origen distinto traen el mismo día en
        // momentos distintos (el TXT diario y el CSV de Consulta de
        // movimientos > Chequeras) — ver orden_dia en tesoreria_schema.sql y
        // recalcula_orden_dia_santander(). El resto de bancos no tiene
        // orden_dia (NULL) y sigue ordenando por id exactamente como antes.
        //
        // Se proyectan solo las columnas que la tabla muestra: el resultado
        // viaja como JSON al DataTable y un SELECT * arrastraba huella,
        // archivo_origen y created_* sin que nadie los use.
        $query = "SELECT id, banco, cuenta, fecha, fecha_operacion, hora, sucursal, descripcion,
                         cargo, abono, saldo, referencia, concepto, clave_rastreo,
                         descripcion_larga, nombre_contraparte, banco_contraparte,
                         cuenta_contraparte, clave_trans, secuencia, comentario
                  FROM [TG].[dbo].[movimientos_bancarios]
                  $where ORDER BY fecha, ISNULL(orden_dia, id), id;";
        return $this->sql->select($query, $params) ?: [];
    }

    /**
     * Movimientos de UNA cuenta Banorte para el layout .cba de One Goal
     * (Accounting::exportar_cba_banorte). Difiere de get_movimientos() en dos
     * puntos, ambos para reproducir el "Convertidor Bancos" de Contabilidad:
     * - el rango es por fecha de OPERACIÓN (es la que ellos pegan en las dos
     *   columnas de fecha); los CSV viejos sin fecha_operacion caen a fecha.
     * - orden por secuencia (folio "Movimiento" de Banorte), que es el orden
     *   del estado de cuenta.
     * Sin secuencia solo existen los SALDO INICIAL de ALTA MANUAL, que no son
     * movimientos del banco y el Excel tampoco trae.
     */
    public function get_movimientos_cba_banorte(string $cuenta, string $desde, string $hasta): array
    {
        $query = "SELECT ISNULL(fecha_operacion, fecha) AS fecha_operacion, referencia, descripcion,
                         sucursal, abono, cargo, saldo, secuencia, descripcion_larga
                  FROM [TG].[dbo].[movimientos_bancarios]
                  WHERE banco = 'BANORTE' AND cuenta = ? AND secuencia IS NOT NULL
                    AND ISNULL(fecha_operacion, fecha) BETWEEN ? AND ?
                  ORDER BY secuencia, id;";
        return $this->sql->select($query, [$cuenta, $desde, $hasta]) ?: [];
    }

    /**
     * Guarda el comentario libre de un movimiento (edición inline con lápiz
     * en la tabla, permiso 93). $cuenta se pasa para que el controlador
     * pueda validarla contra cuentas_permitidas() antes de llamar aquí, pero
     * el UPDATE la vuelve a filtrar por id+cuenta para no depender solo de
     * esa validación previa.
     */
    public function update_comentario(int $id, string $cuenta, string $comentario): bool
    {
        $query = 'UPDATE [TG].[dbo].[movimientos_bancarios] SET comentario = ? WHERE id = ? AND cuenta = ?;';
        $afectadas = $this->sql->updateSafe($query, [$comentario !== '' ? $comentario : null, $id, $cuenta]);
        return $afectadas !== false && $afectadas > 0;
    }

    /* ===================================================================== */
    /* Alerta "Hacienda te devuelve"                                         */
    /* ===================================================================== */

    /**
     * Texto con el que el SAT/Tesorería de la Federación rotula sus
     * devoluciones. Confirmado 2026-11-26 contra BD: en Santander (TXT y CSV)
     * y en Banorte (CSV y TXT) viene en `concepto` (en Banorte también en
     * descripcion_larga); `descripcion` de Santander solo dice "AB TRANSF SPEI".
     */
    private const PATRON_DEVOLUCION_HACIENDA = '%HACIENDA TE DEVUELVE%';

    /**
     * La alerta solo valida devoluciones desde esta fecha (a petición del
     * usuario, 2026-11-26): lo anterior no cuenta para el globo, ni sale en el
     * modal ni en el select de meses.
     */
    public const DEVOLUCIONES_HACIENDA_DESDE = '2026-11-01';

    /**
     * WHERE común de la alerta (alias m). Solo abonos. $despuesDeId > 0 limita
     * a lo que entró después de ese id (el PK clusterizado hace que el rango
     * por id se resuelva antes que el LIKE). null = el perfil no ve ninguna
     * cuenta.
     */
    private function where_devolucion_hacienda(
        ?array $cuentasPermitidas, int $despuesDeId, array &$params, ?string $desde = null, ?string $hastaExcl = null
    ): ?string {
        if ($cuentasPermitidas !== null && !$cuentasPermitidas) return null;

        $params = [];
        $where  = '1 = 1';
        if ($despuesDeId > 0) {
            $where   .= ' AND m.id > ?';
            $params[] = $despuesDeId;
        }
        // Piso de la alerta: nada anterior a DEVOLUCIONES_HACIENDA_DESDE
        $where   .= ' AND m.fecha >= ?';
        $params[] = self::DEVOLUCIONES_HACIENDA_DESDE;
        // Rango de fechas [desde, hastaExcl): para ver un mes
        if ($desde !== null && $hastaExcl !== null) {
            $where   .= ' AND m.fecha >= ? AND m.fecha < ?';
            array_push($params, $desde, $hastaExcl);
        }
        $where   .= ' AND m.abono IS NOT NULL AND (m.concepto LIKE ? OR m.descripcion_larga LIKE ?)';
        array_push($params, self::PATRON_DEVOLUCION_HACIENDA, self::PATRON_DEVOLUCION_HACIENDA);
        if ($cuentasPermitidas !== null) {
            $where .= ' AND m.cuenta IN (' . implode(',', array_fill(0, count($cuentasPermitidas), '?')) . ')';
            array_push($params, ...$cuentasPermitidas);
        }
        return $where;
    }

    /**
     * Cuántas devoluciones hay (después de $despuesDeId), su suma y el id
     * mayor. false si la consulta falla.
     *
     * @return array|false ['n' => int, 'monto' => float, 'max_id' => int]
     */
    public function resumen_devoluciones_hacienda(
        ?array $cuentasPermitidas, int $despuesDeId = 0, ?string $desde = null, ?string $hastaExcl = null
    ) {
        $params = [];
        $where  = $this->where_devolucion_hacienda($cuentasPermitidas, $despuesDeId, $params, $desde, $hastaExcl);
        if ($where === null) return ['n' => 0, 'monto' => 0.0, 'max_id' => 0];

        $r = $this->sql->selectSafe(
            "SELECT COUNT(*) AS n, ISNULL(SUM(m.abono), 0) AS monto, ISNULL(MAX(m.id), 0) AS max_id
             FROM [TG].[dbo].[movimientos_bancarios] m WHERE $where;",
            $params
        );
        if ($r === false || !$r) return false;
        return ['n' => (int)$r[0]['n'], 'monto' => (float)$r[0]['monto'], 'max_id' => (int)$r[0]['max_id']];
    }

    /**
     * Devoluciones, de la más reciente a la más vieja, con la razón social del
     * catálogo. $limite acota la respuesta (hoy son ~9 al mes).
     */
    public function get_devoluciones_hacienda(
        ?array $cuentasPermitidas, int $limite = 500, ?string $desde = null, ?string $hastaExcl = null
    ): array {
        $params = [];
        $where  = $this->where_devolucion_hacienda($cuentasPermitidas, 0, $params, $desde, $hastaExcl);
        if ($where === null) return [];

        $limite = max(1, min($limite, 2000));
        return $this->sql->selectSafe(
            "SELECT TOP ($limite) m.id, m.banco, m.cuenta, m.fecha, m.hora, m.abono,
                    m.concepto, m.descripcion_larga, m.clave_rastreo, c.Descripcion AS empresa
             FROM [TG].[dbo].[movimientos_bancarios] m
             LEFT JOIN [TG].[dbo].[CatalogosCuentasBancarias] c ON c.CuentaLocal = m.cuenta
             WHERE $where
             ORDER BY m.fecha DESC, m.id DESC;",
            $params
        ) ?: [];
    }

    /**
     * Devoluciones nuevas (id > $despuesDeId) agrupadas por mes (yyyy-MM) de
     * su fecha. Es barata a propósito: el rango por id (PK clusterizado) deja
     * solo lo reciente antes de aplicar el LIKE, así que NO crece con el
     * histórico de la tabla (antes se agrupaba todo el histórico por mes: un
     * escaneo completo en cada apertura del modal).
     *
     * @return array<string,int> ['2026-11' => 3, ...]
     */
    public function nuevas_por_mes_devoluciones_hacienda(?array $cuentasPermitidas, int $despuesDeId): array
    {
        $params = [];
        $where  = $this->where_devolucion_hacienda($cuentasPermitidas, $despuesDeId, $params);
        if ($where === null) return [];

        $r = $this->sql->selectSafe(
            "SELECT CONVERT(CHAR(7), m.fecha, 23) AS mes, COUNT(*) AS n
             FROM [TG].[dbo].[movimientos_bancarios] m
             WHERE $where
             GROUP BY CONVERT(CHAR(7), m.fecha, 23);",
            $params
        ) ?: [];
        $out = [];
        foreach ($r as $f) $out[$f['mes']] = (int)$f['n'];
        return $out;
    }

    /**
     * Último id de movimiento que el usuario ya vio para ese tipo de alerta.
     * null = nunca ha abierto la alerta; false = no se pudo leer (p. ej. la
     * tabla de docs/sql/tesoreria_alertas_vistas.sql aún no existe).
     *
     * @return int|null|false
     */
    public function get_ultimo_visto(int $usuario, string $tipo)
    {
        $r = $this->sql->selectSafe(
            'SELECT ultimo_id_visto FROM [TG].[dbo].[movimientos_alertas_vistas] WHERE usuario_id = ? AND tipo = ?;',
            [$usuario, $tipo]
        );
        if ($r === false) return false;
        return $r ? (int)$r[0]['ultimo_id_visto'] : null;
    }

    /** Guarda (sin retroceder nunca) hasta qué id vio el usuario. */
    public function set_ultimo_visto(int $usuario, string $tipo, int $ultimoId): bool
    {
        $afectadas = $this->sql->updateSafe(
            'MERGE [TG].[dbo].[movimientos_alertas_vistas] AS t
             USING (SELECT CAST(? AS INT) AS usuario_id, CAST(? AS NVARCHAR(40)) AS tipo, CAST(? AS INT) AS id) AS s
                ON t.usuario_id = s.usuario_id AND t.tipo = s.tipo
             WHEN MATCHED THEN UPDATE SET
                  ultimo_id_visto = CASE WHEN s.id > t.ultimo_id_visto THEN s.id ELSE t.ultimo_id_visto END,
                  actualizado = GETDATE()
             WHEN NOT MATCHED THEN INSERT (usuario_id, tipo, ultimo_id_visto) VALUES (s.usuario_id, s.tipo, s.id);',
            [$usuario, $tipo, $ultimoId]
        );
        return $afectadas !== false;
    }

    /** Id más alto de movimientos_bancarios (punto de partida de la alerta). */
    public function max_id_movimientos(): int
    {
        $r = $this->sql->selectSafe('SELECT ISNULL(MAX(id), 0) AS m FROM [TG].[dbo].[movimientos_bancarios];');
        return $r ? (int)$r[0]['m'] : 0;
    }

    /**
     * Último saldo conocido de cada cuenta al corte de una fecha (el último
     * movimiento aplicado = fecha DESC, id DESC dentro de cada cuenta).
     * Incluye la fecha de ese movimiento: si es anterior al corte, la cuenta
     * no tuvo movimientos ese día y el saldo viene de un día previo.
     *
     * El día de hoy nunca está cerrado: si el corte pedido es hoy, se recorta
     * al día anterior para todas las cuentas por igual. Con corte a una fecha
     * pasada no cambia nada (ese día ya está cerrado).
     *
     * El LEFT JOIN al catálogo trae la empresa (Descripcion) y la divisa para
     * agrupar los saldos por empresa. Es match exacto de CuentaLocal a
     * propósito: no hay CuentaLocal duplicada en el catálogo, así que el join
     * no puede duplicar filas de saldo ni inflar los totales. Las cuentas sin
     * match salen con descripcion NULL y la vista las manda al grupo
     * "SIN CATÁLOGO" en vez de esconderlas tras un match difuso.
     */
    public function get_saldos_finales(string $hasta, ?array $cuentasPermitidas = null): array
    {
        if ($hasta === date('Y-m-d')) {
            $hasta = date('Y-m-d', strtotime($hasta . ' -1 day'));
        }

        $cuentaFilter = '';
        $params = [$hasta];
        if ($cuentasPermitidas !== null) {
            if (!$cuentasPermitidas) return [];
            $ph = implode(',', array_fill(0, count($cuentasPermitidas), '?'));
            $cuentaFilter = " AND cuenta IN ($ph)";
            array_push($params, ...$cuentasPermitidas);
        }

        $query = "SELECT t.banco, t.cuenta, t.fecha, t.saldo,
                         c.Descripcion AS descripcion,
                         c.Divisa      AS divisa,
                         c.Tipo        AS tipo
                  FROM (
                      SELECT banco, cuenta, fecha, saldo,
                             ROW_NUMBER() OVER (PARTITION BY banco, cuenta
                                                ORDER BY fecha DESC, id DESC) AS rn
                      FROM [TG].[dbo].[movimientos_bancarios]
                      WHERE fecha <= ?$cuentaFilter
                  ) t
                  LEFT JOIN [TG].[dbo].[CatalogosCuentasBancarias] c
                         ON c.CuentaLocal = t.cuenta
                  WHERE t.rn = 1 ORDER BY t.cuenta;";
        return $this->sql->select($query, $params) ?: [];
    }

    /**
     * Cuentas distintas presentes en la tabla (para el filtro).
     * $cuentasPermitidas restringe el selector a esas cuentas (perfiles
     * acotados, p.ej. Crédito).
     */
    public function get_cuentas(?array $cuentasPermitidas = null): array
    {
        if ($cuentasPermitidas !== null) {
            if (!$cuentasPermitidas) return [];
            $ph    = implode(',', array_fill(0, count($cuentasPermitidas), '?'));
            $query = "SELECT DISTINCT m.banco, m.cuenta, c.Descripcion AS descripcion
                      FROM [TG].[dbo].[movimientos_bancarios] m
                      LEFT JOIN [TG].[dbo].[CatalogosCuentasBancarias] c ON c.CuentaLocal = m.cuenta
                      WHERE m.cuenta IN ($ph) ORDER BY m.banco, m.cuenta;";
            return $this->sql->select($query, $cuentasPermitidas) ?: [];
        }
        $query = 'SELECT DISTINCT m.banco, m.cuenta, c.Descripcion AS descripcion
                  FROM [TG].[dbo].[movimientos_bancarios] m
                  LEFT JOIN [TG].[dbo].[CatalogosCuentasBancarias] c ON c.CuentaLocal = m.cuenta
                  ORDER BY m.banco, m.cuenta;';
        return $this->sql->select($query) ?: [];
    }

    /**
     * Diagnóstico "¿faltan movimientos de Santander en este rango?": recorre
     * cada cuenta de Santander con movimientos en el rango y busca roturas
     * en su cadena de saldos (mismo chequeo que se hace al parsear un
     * archivo nuevo, aplicado aquí a lo que ya está en BD). Una rotura no
     * prueba que falte un movimiento —el banco puede corregir un saldo por
     * otra razón—, pero en la práctica es la señal más confiable sin tener
     * el archivo del banco a la mano.
     *
     * $cuentasPermitidas restringe a esas cuentas (mismo criterio que
     * get_cuentas), para que un perfil acotado no vea cuentas fuera de lo
     * que ya le corresponde en la tabla de movimientos.
     *
     * @return array[] una entrada por cuenta con roturas: ['cuenta' => ...,
     *   'descripcion' => ..., 'roturas' => array de
     *   ['fecha' => ..., 'hora' => ..., 'descripcion' => ..., 'diferencia' => float]]
     *   Cuentas sin roturas no aparecen en el resultado.
     */
    public function huecos_santander(string $desde, string $hasta, ?array $cuentasPermitidas = null): array
    {
        return $this->huecos_por_banco('SANTANDER', $desde, $hasta, $cuentasPermitidas);
    }

    /**
     * Mismo diagnóstico que huecos_santander() pero para Afirme, con un paso
     * extra: cada cuenta+fecha con roturas se vuelve a probar con el orden
     * alternativo de secuencia (ver orden_secuencia_afirme) antes de
     * reportarla. Si ese reorden elimina las roturas, el día quedó así
     * porque se importó antes del fix de recalcula_orden_dia_afirme (o algo
     * más lo desalineó) — es "orden de import", no un movimiento faltante,
     * y se marca 'corregible' => true para que la vista ofrezca corregirlo
     * con un clic en vez de alarmar como si faltara un archivo del banco.
     * Las roturas que persisten en ambos órdenes si son la señal real de
     * posible movimiento faltante (o, como en la cuenta 11621009097, una
     * colisión de secuencia entre dos exports distintos del mismo día).
     */
    public function huecos_afirme(string $desde, string $hasta, ?array $cuentasPermitidas = null): array
    {
        $resultado = $this->huecos_por_banco('AFIRME', $desde, $hasta, $cuentasPermitidas);
        foreach ($resultado as &$cuenta) {
            $cuenta['corregible'] = $this->afirme_rotura_es_de_orden($cuenta['cuenta'], $cuenta['roturas']);
        }
        unset($cuenta);
        return $resultado;
    }

    /**
     * true si TODAS las fechas con rotura de esta cuenta dejan de tener
     * rotura al reordenar su secuencia con orden_secuencia_afirme (o sea:
     * un recalcula_orden_dia_afirme() las arreglaría). Si alguna fecha sigue
     * rota en ambos órdenes, no es solo un problema de orden y se reporta
     * como posible movimiento faltante de verdad.
     */
    private function afirme_rotura_es_de_orden(string $cuenta, array $roturas): bool
    {
        $fechas = array_unique(array_column($roturas, 'fecha'));
        foreach ($fechas as $fecha) {
            $filas = $this->sql->select(
                'SELECT secuencia, cargo, abono, saldo
                 FROM [TG].[dbo].[movimientos_bancarios]
                 WHERE banco = \'AFIRME\' AND cuenta = ? AND fecha = ? AND secuencia IS NOT NULL',
                [$cuenta, $fecha]
            ) ?: [];
            if (count($filas) < 2) return false;

            foreach ($filas as &$f) {
                $f['cargo'] = $f['cargo'] !== null ? (float)$f['cargo'] : null;
                $f['abono'] = $f['abono'] !== null ? (float)$f['abono'] : null;
                $f['saldo'] = (float)$f['saldo'];
            }
            unset($f);

            if (self::roturas_cadena_saldos(self::orden_secuencia_afirme($filas))) return false;
        }
        return true;
    }

    /**
     * Implementación común de huecos_santander()/huecos_afirme(): recorre
     * cada cuenta del banco con movimientos en el rango, en el orden real de
     * aplicación al saldo (fecha + orden_dia, o id si no hay orden_dia), y
     * reporta las que tienen roturas en su cadena de saldos.
     */
    private function huecos_por_banco(string $banco, string $desde, string $hasta, ?array $cuentasPermitidas = null): array
    {
        if ($cuentasPermitidas !== null && !$cuentasPermitidas) return [];

        $where  = 'WHERE m.banco = ? AND m.fecha BETWEEN ? AND ?';
        $params = [$banco, $desde, $hasta];
        if ($cuentasPermitidas !== null) {
            $ph      = implode(',', array_fill(0, count($cuentasPermitidas), '?'));
            $where  .= " AND m.cuenta IN ($ph)";
            array_push($params, ...$cuentasPermitidas);
        }

        // Mismo orden que get_movimientos(): fecha + orden_dia (o id si no
        // hay orden_dia), que es el orden real de aplicación al saldo.
        $query = "SELECT m.cuenta, m.fecha, m.hora, m.descripcion, m.cargo, m.abono, m.saldo,
                         c.Descripcion AS descripcion_cuenta
                  FROM [TG].[dbo].[movimientos_bancarios] m
                  LEFT JOIN [TG].[dbo].[CatalogosCuentasBancarias] c ON c.CuentaLocal = m.cuenta
                  $where ORDER BY m.cuenta, m.fecha, ISNULL(m.orden_dia, m.id), m.id;";
        $filas = $this->sql->select($query, $params) ?: [];

        $porCuenta = [];
        foreach ($filas as $f) {
            $porCuenta[$f['cuenta']]['descripcion'] ??= trim((string)($f['descripcion_cuenta'] ?? ''));
            $porCuenta[$f['cuenta']]['movimientos'][] = $f;
        }

        $resultado = [];
        foreach ($porCuenta as $cuenta => $datos) {
            $roturas = self::roturas_cadena_saldos($datos['movimientos']);
            if (!$roturas) continue;

            // Detalle completo de ambos lados del salto (no solo el
            // movimiento donde se detectó la rotura): la vista necesita el
            // saldo y la hora de ANTES para poder decir "busca en el estado
            // de cuenta oficial entre esta hora y esta otra", que es la
            // pregunta real que se hace quien revisa el card.
            $resultado[] = [
                'cuenta'      => $cuenta,
                'descripcion' => $datos['descripcion'],
                'roturas'     => array_map(fn($r) => [
                    'fecha'            => substr((string)$r['actual']['fecha'], 0, 10),
                    'hora'             => $r['actual']['hora'],
                    'descripcion'      => trim((string)$r['actual']['descripcion']),
                    'diferencia'       => round($r['diferencia'], 2),
                    'hora_anterior'    => $r['anterior']['hora'],
                    'descripcion_anterior' => trim((string)$r['anterior']['descripcion']),
                    'saldo_anterior'   => round((float)$r['anterior']['saldo'], 2),
                    'saldo_esperado'   => round((float)$r['anterior']['saldo']
                                              + ($r['actual']['abono'] ?? 0) - ($r['actual']['cargo'] ?? 0), 2),
                    'saldo_declarado'  => round((float)$r['actual']['saldo'], 2),
                    'cargo'            => $r['actual']['cargo'] !== null ? round((float)$r['actual']['cargo'], 2) : null,
                    'abono'            => $r['actual']['abono'] !== null ? round((float)$r['actual']['abono'], 2) : null,
                ], $roturas),
            ];
        }

        // Más roturas primero: las cuentas que probablemente más necesitan
        // revisión van arriba.
        usort($resultado, fn($a, $b) => count($b['roturas']) <=> count($a['roturas']));

        return $resultado;
    }

    /**
     * Relación cuentas bancarias <-> movimientos: solo las descripciones
     * (razón social/cuenta del catálogo) que tienen al menos un movimiento,
     * con el conteo. Alimenta el filtro "Descripción" del reporte de
     * Contabilidad (/accounting/movimientos_bancos), que consulta por
     * descripción en vez de por cuenta exacta.
     *
     * Las cuentas sin match en el catálogo (Descripcion NULL) se agrupan
     * bajo su propio número de cuenta, para no perderlas del filtro.
     */
    public function get_cuentas_con_movimientos(): array
    {
        $query = "SELECT COALESCE(c.Descripcion, m.cuenta) AS descripcion,
                         COUNT(*) AS n_movimientos
                  FROM [TG].[dbo].[movimientos_bancarios] m
                  LEFT JOIN [TG].[dbo].[CatalogosCuentasBancarias] c ON c.CuentaLocal = m.cuenta
                  GROUP BY COALESCE(c.Descripcion, m.cuenta)
                  ORDER BY descripcion;";
        return $this->sql->select($query) ?: [];
    }

    /**
     * Cuentas (CuentaLocal) que corresponden a una Descripcion del catálogo,
     * para resolver el filtro "Descripción" a la lista de cuentas que hay
     * que consultar en movimientos_bancarios.
     */
    public function get_cuentas_por_descripcion(string $descripcion): array
    {
        $query = "SELECT DISTINCT m.cuenta
                  FROM [TG].[dbo].[movimientos_bancarios] m
                  LEFT JOIN [TG].[dbo].[CatalogosCuentasBancarias] c ON c.CuentaLocal = m.cuenta
                  WHERE COALESCE(c.Descripcion, m.cuenta) = ?;";
        return array_column($this->sql->select($query, [$descripcion]) ?: [], 'cuenta');
    }
}

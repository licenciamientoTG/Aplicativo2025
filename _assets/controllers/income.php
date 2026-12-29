<?php
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use OpenSpout\Common\Entity\Row as SpoutRow;
use OpenSpout\Common\Entity\Style\Style as SpoutStyle;
use OpenSpout\Writer\XLSX\Options as SpoutXlsxOptions;
use OpenSpout\Writer\XLSX\Writer as SpoutXlsxWriter;

require_once('./_assets/classes/code128.php');
require_once('./_assets/models/EfcConciliacionModel.php');
require_once('./_assets/models/EfcAnaliticosModel.php');

class Income{
    public $twig;
    public $route;
    public DespachosModel $despachosModel;
    public GasolinerasModel $gasolinerasModel;
    public EstacionesModel $estacionesModel;
    public ClientesVehiculosModel $vehiclesModel;
    public ClientesModel $clientesModel;
    public InterlogicPaymentsModel $kioskos;
    public IngresosModel $ingresosModel;
    public ValesRModel $valesR;
    public DocumentosModel $documentosModel;
    Public FacturasModel $FacturasModel;
    public EfcConciliacionModel $efcConciliacion;
    public EfcAnaliticosModel $efcAnaliticos;

    /** Pantalla de ajuste horario Banorte (permiso declarado en routes/income.php). */
    public function bank_hour_shift_page(): void {
        echo $this->twig->render($this->route . 'bank_hour_shift.html');
    }

    /** Preview de un ajuste horario Banorte; no escribe archivos persistentes ni accede a BD. */
    public function bank_hour_shift_preview(): void {
        try {
            [$book, $tempPath, $columns, $offset] = $this->bankHourShiftLoad();
            $sheet = $book->getActiveSheet();
            $items = $this->bankHourShiftRows($sheet, $columns, $offset);
            $book->disconnectWorksheets();
            @unlink($tempPath);
            json_output(['status' => 'success', 'total' => $items['total'], 'offset' => $offset, 'preview' => array_slice($items['preview'], 0, 20)]);
        } catch (\Throwable $e) {
            if (isset($tempPath)) @unlink($tempPath);
            http_response_code(400);
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Descarga un XLSX compacto con columnas Banorte seleccionadas y originales de fecha/hora. */
    public function bank_hour_shift_download(): void {
        $tempPath = null;
        $outputPath = null;
        try {
            [$book, $tempPath, $columns, $offset] = $this->bankHourShiftLoad();
            $source = $book->getActiveSheet();
            $adjustedSuffix = $this->bankHourShiftSuffix($offset);
            $dateAdjustedHeader = 'Fecha Transacción' . $adjustedSuffix;
            $timeAdjustedHeader = 'Hora de Transacción' . $adjustedSuffix;
            $headers = ['Afiliación','Nombre de Afiliación','Moneda','Estatus de Transacción','Tipo transaccion','Número de Control','Monto de Transacción Signo',$dateAdjustedHeader,'Código Autorización','Referencia','Fecha Aplicación',$timeAdjustedHeader,'Fecha Transacción Original','Hora de Transacción Original'];
            $out = new Spreadsheet();
            $target = $out->getActiveSheet();
            $target->setTitle('Banorte');
            foreach ($headers as $i => $label) {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
                $target->setCellValue($col . '1', $label);
                $target->getStyle($col . '1')->getFont()->setBold(true);
            }
            $rows = $this->bankHourShiftRows($source, $columns, $offset, static function (array $item, int $index) use ($target, $headers, $dateAdjustedHeader, $timeAdjustedHeader): void {
                $targetRow = $index + 1;
                foreach ($headers as $i => $label) {
                    $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
                    $valueLabel = $label === $dateAdjustedHeader ? 'Fecha Transacción' : ($label === $timeAdjustedHeader ? 'Hora de Transacción' : $label);
                    $value = $item[$valueLabel] ?? null;
                    if (is_string($value)) $target->setCellValueExplicit($col . $targetRow, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                    else $target->setCellValue($col . $targetRow, $value);
                }
                if (($item['Fecha Transacción Original'] ?? null) !== ($item['Fecha Transacción'] ?? null)) {
                    $target->getStyle('A' . $targetRow . ':N' . $targetRow)
                        ->getFill()
                        ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                        ->getStartColor()
                        ->setARGB('FFFFF8E8');
                }
            });
            $target->getStyle('M1:N' . $target->getHighestRow())
                ->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()
                ->setARGB('FFFFF2CC');
            $originalBase = pathinfo(basename((string)($_FILES['report_file']['name'] ?? 'reporte_banorte.xlsx')), PATHINFO_FILENAME);
            $safeOriginalBase = trim((string)preg_replace('/[^A-Za-z0-9._-]+/', '_', $originalBase), '._-');
            if ($safeOriginalBase === '') $safeOriginalBase = 'reporte_banorte';
            $outName = 'Banorte_ajustado_' . ($offset >= 0 ? '+' : '') . $offset . 'h_' . $safeOriginalBase . '.xlsx';
            $outputPath = tempnam(sys_get_temp_dir(), 'banorte_out_');
            if ($outputPath === false) throw new \RuntimeException('No se pudo preparar el archivo de salida.');
            if (!@unlink($outputPath)) throw new \RuntimeException('No se pudo preparar el archivo de salida.');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($out))->save($outputPath);
            $out->disconnectWorksheets();
            $book->disconnectWorksheets();
            @unlink($tempPath);
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="' . $outName . '"');
            header('Content-Length: ' . filesize($outputPath));
            header('Cache-Control: no-store, no-cache, must-revalidate');
            readfile($outputPath);
            @unlink($outputPath);
        } catch (\Throwable $e) {
            if ($tempPath) @unlink($tempPath);
            if ($outputPath) @unlink($outputPath);
            if (!headers_sent()) {
                http_response_code(400);
                header('Content-Type: application/json; charset=UTF-8');
            }
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
    }

    /** Carga XLSX por upload temporal, descubre encabezados y valida esquema requerido. */
    private function bankHourShiftLoad(): array {
        $tempPath = null;
        try {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') throw new \InvalidArgumentException('Método no permitido.');
            $offsetRaw = $_POST['offset'] ?? '-1';
            if (!is_scalar($offsetRaw) || !preg_match('/^-?\d+$/', (string)$offsetRaw)) throw new \InvalidArgumentException('El ajuste debe ser un número entero de horas.');
            $offset = (int)$offsetRaw;
            if ($offset < -24 || $offset > 24) throw new \InvalidArgumentException('El ajuste permitido es de -24 a 24 horas.');
            $upload = $_FILES['report_file'] ?? null;
            if (!$upload || !is_array($upload)) throw new \InvalidArgumentException('Selecciona un archivo XLSX de Banorte.');
            if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                $code = (int)($upload['error'] ?? UPLOAD_ERR_NO_FILE);
                $messages = [UPLOAD_ERR_INI_SIZE=>'El archivo excede el tamaño permitido por el servidor.', UPLOAD_ERR_FORM_SIZE=>'El archivo excede el tamaño permitido.', UPLOAD_ERR_PARTIAL=>'La carga quedó incompleta.', UPLOAD_ERR_NO_FILE=>'Selecciona un archivo XLSX.', UPLOAD_ERR_NO_TMP_DIR=>'No está disponible el directorio temporal.', UPLOAD_ERR_CANT_WRITE=>'No se pudo guardar la carga.', UPLOAD_ERR_EXTENSION=>'El servidor rechazó la carga.'];
                throw new \InvalidArgumentException($messages[$code] ?? 'Error al recibir el archivo.');
            }
            if (($upload['size'] ?? 0) < 1 || $upload['size'] > 20 * 1024 * 1024) throw new \InvalidArgumentException('El archivo debe pesar entre 1 byte y 20 MB.');
            if (strtolower(pathinfo((string)($upload['name'] ?? ''), PATHINFO_EXTENSION)) !== 'xlsx') throw new \InvalidArgumentException('Solo se aceptan archivos .xlsx.');
            if (!is_uploaded_file($upload['tmp_name'] ?? '')) throw new \InvalidArgumentException('La carga del archivo no es válida.');
            $tempPath = tempnam(sys_get_temp_dir(), 'banorte_');
            if ($tempPath === false || !move_uploaded_file($upload['tmp_name'], $tempPath)) throw new \RuntimeException('No se pudo preparar el archivo de forma temporal.');
            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(false);
            $reader->setIncludeCharts(false);
            $book = $reader->load($tempPath);
            $sheet = $book->getActiveSheet();
            $headerRow = null;
            $columns = [];
            $wanted = $this->bankHourShiftHeaderMap();
            foreach ($sheet->getRowIterator(1, min(30, max(1, $sheet->getHighestRow()))) as $row) {
                $found = [];
                foreach ($row->getCellIterator() as $cell) {
                    $key = $this->bankHourShiftNormalize((string)$cell->getValue());
                    if (isset($wanted[$key])) $found[$wanted[$key]] = $cell->getColumn();
                }
                if (isset($found['Fecha Transacción'], $found['Hora de Transacción'])) { $headerRow = $row->getRowIndex(); $columns = $found; break; }
            }
            if ($headerRow === null) throw new \InvalidArgumentException('No se encontraron los encabezados "Fecha Transacción" y "Hora de Transacción".');
            foreach (['Afiliación','Nombre de Afiliación','Moneda','Estatus de Transacción','Tipo transaccion','Número de Control','Monto de Transacción Signo','Fecha Transacción','Código Autorización','Referencia','Fecha Aplicación','Hora de Transacción'] as $required) {
                if (!isset($columns[$required])) throw new \InvalidArgumentException('Falta la columna requerida "' . $required . '" en el XLSX de Banorte.');
            }
            $columns['_headerRow'] = $headerRow;
            return [$book, $tempPath, $columns, $offset];
        } catch (\Throwable $e) {
            if ($tempPath) @unlink($tempPath);
            throw $e;
        }
    }

    private function bankHourShiftHeaderMap(): array {
        $labels = ['Afiliación','Nombre de Afiliación','Moneda','Estatus de Transacción','Tipo transaccion','Número de Control','Monto de Transacción Signo','Fecha Transacción','Código Autorización','Referencia','Fecha Aplicación','Hora de Transacción'];
        $map = [];
        foreach ($labels as $label) $map[$this->bankHourShiftNormalize($label)] = $label;
        foreach (['Fecha Transacción_atrasada', 'Fecha Transacción_Adelantada'] as $alias) $map[$this->bankHourShiftNormalize($alias)] = 'Fecha Transacción';
        foreach (['Hora de Transacción_atrasada', 'Hora de Transacción_Adelantada'] as $alias) $map[$this->bankHourShiftNormalize($alias)] = 'Hora de Transacción';
        return $map;
    }

    private function bankHourShiftSuffix(int $offset): string {
        return $offset < 0 ? '_atrasada' : ($offset > 0 ? '_Adelantada' : '');
    }

    private function bankHourShiftNormalize(string $value): string {
        $value = trim($value);
        $value = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $value) ?: $value;
        return strtolower(preg_replace('/[^a-z0-9]/i', '', $value));
    }

    /** Convierte fechas/horas Excel o texto a valores normalizados y genera preview/salida. */
    private function bankHourShiftRows($sheet, array $columns, int $offset, ?callable $onRow = null): array {
        $labels = ['Afiliación','Nombre de Afiliación','Moneda','Estatus de Transacción','Tipo transaccion','Número de Control','Monto de Transacción Signo','Fecha Transacción','Código Autorización','Referencia','Fecha Aplicación','Hora de Transacción'];
        $dateCol = $columns['Fecha Transacción']; $timeCol = $columns['Hora de Transacción']; $start = $columns['_headerRow'] + 1;
        $preview = []; $total = 0;
        for ($r = $start; $r <= $sheet->getHighestRow(); $r++) {
            $sourceRow = [];
            foreach ($labels as $label) $sourceRow[$label] = $sheet->getCell($columns[$label] . $r)->getValue();
            if (!array_filter($sourceRow, static fn($v) => $v !== null && $v !== '')) continue;
            $dateRaw = $sheet->getCell($dateCol . $r)->getValue(); $timeRaw = $sheet->getCell($timeCol . $r)->getValue();
            try {
                $date = is_numeric($dateRaw) ? \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$dateRaw) : new \DateTimeImmutable(trim((string)$dateRaw));
                if (is_numeric($timeRaw)) {
                    $seconds = (int)round(((float)$timeRaw - floor((float)$timeRaw)) * 86400);
                    $time = (new \DateTimeImmutable('2000-01-01'))->setTime(0,0)->modify('+' . $seconds . ' seconds');
                } else {
                    $time = new \DateTimeImmutable('2000-01-01 ' . trim((string)$timeRaw));
                }
                if ($dateRaw === null || $dateRaw === '' || $timeRaw === null || $timeRaw === '') throw new \RuntimeException();
                $combined = new \DateTimeImmutable($date->format('Y-m-d') . ' ' . $time->format('H:i:s'));
                $adjusted = $combined->modify(($offset >= 0 ? '+' : '') . $offset . ' hours');
            } catch (\Throwable $e) {
                throw new \InvalidArgumentException('La fila ' . $r . ' tiene una Fecha Transacción o Hora de Transacción vacía o inválida. Corrige ese dato y vuelve a cargar el archivo.');
            }
            $fechaOriginal = $combined->format('Y-m-d'); $horaOriginal = $combined->format('H:i:s');
            $fechaAjustada = $adjusted->format('Y-m-d'); $horaAjustada = $adjusted->format('H:i:s');
            $sourceRow['Fecha Transacción Original'] = $fechaOriginal;
            $sourceRow['Hora de Transacción Original'] = $horaOriginal;
            $sourceRow['Fecha Transacción'] = $fechaAjustada;
            $sourceRow['Hora de Transacción'] = $horaAjustada;
            $total++;
            if ($onRow !== null) $onRow($sourceRow, $total);
            if (count($preview) < 20) $preview[] = ['fecha_original'=>$fechaOriginal, 'hora_original'=>$horaOriginal, 'fecha_ajustada'=>$fechaAjustada, 'hora_ajustada'=>$horaAjustada];
        }
        if ($total === 0) throw new \InvalidArgumentException('El archivo no contiene transacciones para ajustar.');
        return ['total'=>$total, 'preview'=>$preview];
    }

    /**
     * Columnas que devuelve [TG].[dbo].[sp_expediente_facturas_por_estación_y_cliente],
     * en el orden exacto del SP. Es la ÚNICA definición: la plantilla arma el
     * <thead> recorriéndola y el JS arma su array `columns` desde el mismo JSON,
     * así que agregar una columna al SP es agregar un renglón aquí y nada más.
     *
     * 'key' debe coincidir letra por letra con el nombre que emite el SP.
     * 'type' solo controla el formato en pantalla:
     *   text (default) | int | dec2 | dec3 | money | date
     * 'show' => true marca las columnas visibles al abrir la pantalla. Las
     * demás siguen ahí: el usuario las prende desde el botón "Columnas"
     * (colvis) y el Excel exporta lo que quede visible. Sin 'show' una
     * columna nace oculta, que es lo correcto para las 51 del SP.
     *
     * Ojo: las columnas "lista" (CodigosProducto, MontosContables, etc.) son
     * cadenas separadas por comas — SIEMPRE text, nunca numérico.
     *
     * El SP devuelve un renglón por DESPACHO, no por factura: las columnas
     * de factura (UUID, MontoTotalDet, CantMovContables...) se repiten en
     * cada renglón del mismo NumeroFactura. Por eso el orden por omisión es
     * NumeroFactura + FolioDespacho, para que los despachos de una factura
     * queden juntos.
     */
    private const EXPEDIENTE_COLUMNS = [
        ['key' => 'NumeroFactura',     'label' => 'Núm. Factura',        'type' => 'int', 'show' => true],
        ['key' => 'tip',               'label' => 'Tip',                 'type' => 'int'],
        ['key' => 'codgas',            'label' => 'Codgas',              'type' => 'int'],
        ['key' => 'FechaDoc',          'label' => 'Fecha Doc',           'type' => 'date'],
        ['key' => 'FechaVto',          'label' => 'Fecha Vto',           'type' => 'date'],
        ['key' => 'FchControlGas',     'label' => 'Fch ControlGas',      'type' => 'int'],
        ['key' => 'tipopr',            'label' => 'Tipopr',              'type' => 'int'],
        ['key' => 'codopr',            'label' => 'Codopr',              'type' => 'int'],
        ['key' => 'codmda',            'label' => 'Codmda',              'type' => 'int'],
        ['key' => 'subope',            'label' => 'Subope',              'type' => 'int'],
        ['key' => 'flgcon',            'label' => 'Flgcon',              'type' => 'int'],
        ['key' => 'nrotur',            'label' => 'Nrotur',              'type' => 'int'],
        ['key' => 'nroref',            'label' => 'Nroref',              'type' => 'int'],
        ['key' => 'tipref',            'label' => 'Tipref',              'type' => 'int'],
        ['key' => 'txtref',            'label' => 'Texto Referencia',    'type' => 'text'],
        ['key' => 'codemp',            'label' => 'Codemp',              'type' => 'int'],
        ['key' => 'satext',            'label' => 'SAT Ext',             'type' => 'text'],
        ['key' => 'satnro',            'label' => 'SAT Nro',             'type' => 'text'],
        ['key' => 'satser',            'label' => 'SAT Serie',           'type' => 'text'],
        ['key' => 'UUID',              'label' => 'UUID',                'type' => 'text'],
        ['key' => 'satdat',            'label' => 'SAT Dat',             'type' => 'text'],
        ['key' => 'satmdp',            'label' => 'Método Pago',         'type' => 'text'],
        ['key' => 'satnpa',            'label' => 'SAT Npa',             'type' => 'text'],
        ['key' => 'satuso',            'label' => 'Uso CFDI',            'type' => 'text'],
        ['key' => 'TotalLineas',       'label' => 'Total Líneas',        'type' => 'int'],
        ['key' => 'NroCta',            'label' => 'Nro Cta',             'type' => 'text'],
        ['key' => 'CodigosProducto',    'label' => 'Códigos Producto',    'type' => 'text', 'show' => true],
        ['key' => 'VolumenTotal',      'label' => 'Volumen Total',       'type' => 'dec3'],
        ['key' => 'MontoTotalDet',     'label' => 'Monto Total Det',     'type' => 'money'],
        ['key' => 'MontoIVA',          'label' => 'Monto IVA',           'type' => 'money'],
        ['key' => 'MontoIIE',          'label' => 'Monto IIE',           'type' => 'money'],
        ['key' => 'MontoIIG',          'label' => 'Monto IIG',           'type' => 'money'],
        ['key' => 'FolioDespacho',     'label' => 'Folio Despacho',      'type' => 'int', 'show' => true],
        ['key' => 'FechaDespacho',     'label' => 'Fecha Despacho',      'type' => 'date', 'show' => true],
        ['key' => 'VolumenDespachado', 'label' => 'Volumen Despachado',  'type' => 'dec3', 'show' => true],
        ['key' => 'MontoDespachado',   'label' => 'Monto Despachado',    'type' => 'money', 'show' => true],
        ['key' => 'CodigoVehiculo',    'label' => 'Cód. Vehículo',       'type' => 'int'],
        ['key' => 'CodigoClienteVehiculo', 'label' => 'Cód. Cliente Veh.', 'type' => 'int'],
        ['key' => 'TarjetaVehiculo',   'label' => 'Tarjeta',             'type' => 'text'],
        ['key' => 'PlacaVehiculo',     'label' => 'Placa',               'type' => 'text', 'show' => true],
        ['key' => 'OdometroVehiculo',  'label' => 'Odómetro',            'type' => 'int', 'show' => true],
        ['key' => 'CantAplicaciones',  'label' => 'Cant. Aplicaciones',  'type' => 'int'],
        ['key' => 'MontoAplicado',     'label' => 'Monto Aplicado',      'type' => 'money'],
        ['key' => 'TiposAplicacion',   'label' => 'Tipos Aplicación',    'type' => 'text'],
        ['key' => 'GasesAplicacion',   'label' => 'Gases Aplicación',    'type' => 'text'],
        ['key' => 'AddEndasPositivas', 'label' => 'Addendas Positivas',  'type' => 'text'],
        ['key' => 'AddEndasNegativas', 'label' => 'Addendas Negativas',  'type' => 'text'],
        ['key' => 'CantMovContables',  'label' => 'Cant. Mov. Contables','type' => 'int'],
        ['key' => 'CuentasContables',  'label' => 'Cuentas Contables',   'type' => 'text'],
        ['key' => 'MontosContables',   'label' => 'Montos Contables',    'type' => 'text'],
        ['key' => 'TiposMovimiento',   'label' => 'Tipos Movimiento',    'type' => 'text'],
    ];

    /**
     * Catálogo de combustibles para el TXT posicional de vales.
     *
     * 'codprd' son los mismos códigos que MermaDiariaModel::FAMILIAS (cada
     * familia trae varios porque las estaciones no usan el mismo código).
     * 'texto' se compara contra el nombre del producto (sin acentos y en
     * mayúsculas, por coincidencia parcial) porque CodigosProducto no siempre
     * trae el número: en varias estaciones llega como "Diesel Automotriz" o
     * "T-Maxima Regular".
     * 'digito' es lo que el receptor del archivo espera en la posición 10:
     * 1 = magna, 3 = diesel, según la documentación del propio TXT.
     * 'nombre' se escribe tal cual en las últimas 20 posiciones.
     *
     * OJO: el nombre de DIESEL es provisional; el archivo de ejemplo solo
     * documentaba MAGNA. PREMIUM tampoco venía documentado (ni su dígito ni
     * su nombre) — se dejó el 2 por simetría con codprd.
     */
    private const EXPEDIENTE_TXT_PRODUCTOS = [
        'magna'   => ['codprd' => [1, 179, 192], 'texto' => ['MAGNA', 'MAXIMA', 'REGULAR'], 'digito' => '1', 'nombre' => 'MAGNA V.A.'],
        'diesel'  => ['codprd' => [3, 181],      'texto' => ['DIESEL'],                      'digito' => '3', 'nombre' => 'DIESEL V.A.'],
        'premium' => ['codprd' => [2, 180, 193], 'texto' => ['PREMIUM', 'SUPER'],            'digito' => '2', 'nombre' => 'PREMIUM V.A.'],
    ];

    /**
     * @param $twig
     */
    public function __construct($twig) {
        $this->despachosModel   = new DespachosModel;
        $this->gasolinerasModel = new GasolinerasModel;
        $this->estacionesModel  = new EstacionesModel;
        $this->vehiclesModel    = new ClientesVehiculosModel;
        $this->kioskos          = new InterlogicPaymentsModel;
        $this->ingresosModel    = new IngresosModel;
        $this->valesR           = new ValesRModel;
        $this->documentosModel  = new DocumentosModel;
        $this->clientesModel    = new ClientesModel;
        $this->FacturasModel    = new FacturasModel;
        $this->efcConciliacion  = new EfcConciliacionModel;
        $this->efcAnaliticos    = new EfcAnaliticosModel;
        $this->twig             = $twig;
        $this->route            = 'views/income/';

    }

    /**
     * @return void
     * @throws Exception
     */
    public function duplicate_dispatches() : void {
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])) {
            $from = $_GET['from'] ?? false;
            $until = $_GET['until'] ?? false;
            $interval = $_GET['interval'] ?? false;
            $codgas = $_GET['codgas'] ?? 0;
            $clientName = $_GET['clientName'] ?? false;
            $stations = $this->gasolinerasModel->get_stations();
            echo $this->twig->render($this->route . 'duplicate_dispatches.html', compact('from', 'until', 'interval', 'codgas', 'clientName', 'stations'));
        }
    }
    function cash_sales(){
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            $stations = $this->gasolinerasModel->get_active_stations();
            echo $this->twig->render($this->route . 'cash_sales.html', compact('stations'));
        }
    }

    function values_report(){
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            $stations = $this->gasolinerasModel->get_active_stations();
            $valores = $this->ingresosModel->get_valores_list();
            echo $this->twig->render($this->route . 'values_report.html', compact('stations', 'valores'));
        }
    }

    public function values_report_table() {
        set_time_limit(0);
        ini_set('max_execution_time', 0);

        $data = [];
        $codgas = !empty($_POST['codgas']) ? (int)$_POST['codgas'] : null;
        $from = $_POST['fromDate'];
        $until = $_POST['untilDate'];
        $codVal = isset($_POST['codVal']) && trim($_POST['codVal']) !== '' ? trim($_POST['codVal']) : null;

        if ($ingresos = $this->ingresosModel->sp_obtener_ingresos_por_estacion($codgas, $from, $until, $codVal)) {
            foreach ($ingresos as $ingreso) {
                $data[] = array(
                    'CodigoEstacion' => $ingreso['CodigoEstacion'],
                    'Estacion'       => $ingreso['Estacion'],
                    'Fecha'          => $ingreso['Fecha'],
                    'Isla'           => $ingreso['Isla'],
                    'Turno'          => intdiv((int)$ingreso['Turno'], 10),
                    'Valor'          => $ingreso['Valor'],
                    'Cantidad'       => round($ingreso['Cantidad'], 3),
                    'Monto'          => round($ingreso['Monto'], 2),
                );
            }
        }

        json_output(array("data" => $data));
    }

    function dolar_sales() {
        echo $this->twig->render($this->route . 'dolar_sales.html');
    }

    public function clients(){
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            // STANDBY 2026-11-11: aquí solo se muestra "Estado de Cuenta Foto" (ver clients.html); las pestañas
            // débito/crédito viven en clients_debit()/clients_credit(), así que no se cargan los catálogos.
            // $clientes_debit = $this->clientesModel->get_debit_clients_list();
            // $clientes_credit = $this->clientesModel->get_credit_clients_list();
            // $empresas = $this->clientesModel->get_station_companies();
            echo $this->twig->render($this->route . 'clients.html', ['modo' => 'todos', 'clientes_debit' => [], 'clientes_credit' => [], 'empresas' => []]);
        }
    }

    /** Ingresos > Conciliación clientes > Clientes débito: solo las pestañas débito de clients.html (sin la Foto). */
    public function clients_debit() : void {
        echo $this->twig->render($this->route . 'clients.html', [
            'modo'            => 'debito',
            'clientes_debit'  => $this->clientesModel->get_debit_clients_list(),
            'clientes_credit' => [],
            'empresas'        => $this->clientesModel->get_station_companies(),
        ]);
    }

    /** Ingresos > Conciliación clientes > Clientes crédito: solo las pestañas crédito de clients.html. */
    public function clients_credit() : void {
        echo $this->twig->render($this->route . 'clients.html', [
            'modo'            => 'credito',
            'clientes_debit'  => [],
            'clientes_credit' => $this->clientesModel->get_credit_clients_list(),
            'empresas'        => $this->clientesModel->get_station_companies(),
        ]);
    }

    /**
     * Ingresos > Conciliación: venta a clientes de crédito vs facturación de
     * ControlGas y cobranza vs banco (ConciliacionVentaModel + ConciliacionCobros).
     * Va bajo el permiso 14 de Reportes (routes/income.php), sin permiso propio.
     * Diseño: docs/superpowers/specs/2026-10-24-conciliacion-venta-credito-design.md
     */
    public function conciliation() : void {
        echo $this->twig->render($this->route . 'conciliation.html', [
            'mes'      => date('Y-m', strtotime('first day of last month')),
            'empresas' => $this->clientesModel->get_station_companies(),
        ]);
    }

    /** Ingresos > Valeras: consumo de valeras del corte por día, razón social, estación y concepto (permiso 14, routes/income.php). */
    public function valeras() : void {
        echo $this->twig->render($this->route . 'valeras.html', [
            'desde'    => date('Y-m-01'),
            'hasta'    => date('Y-m-d'),
            'empresas' => $this->clientesModel->get_station_companies(),
        ]);
    }

    /** POST: {data: [{fecha, empresa, estacion, concepto, monto}]}; una fila por día, razón social, estación y valera. */
    public function valeras_daily() : void {
        set_time_limit(300);
        $valid = fn($f) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$f) && strtotime($f) !== false;
        $desde = $valid($_POST['desde'] ?? '') ? $_POST['desde'] : date('Y-m-01');
        $hasta = $valid($_POST['hasta'] ?? '') ? $_POST['hasta'] : date('Y-m-d');
        if ($hasta < $desde) [$desde, $hasta] = [$hasta, $desde];

        $data = [];
        foreach ((new ValerasModel)->consumo_diario(dateToInt($desde), dateToInt($hasta), $this->conciliationEmpresa()) as $r) {
            $data[] = [
                'fecha'    => $r['fecha'],
                'empresa'  => $r['empresa'],
                'estacion' => $r['estacion'],
                'concepto' => $r['concepto'],
                'monto'    => round((float)$r['monto'], 2),
            ];
        }
        json_output(['data' => $data]);
    }

    /** POST: una fila por cliente de crédito con venta, cortes y lo facturado de sus despachos del mes. */
    public function conciliation_sales() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        $data = [];
        foreach ((new ConciliacionVentaModel)->venta_por_cliente($from, $until, $this->conciliationEmpresa()) as $r) {
            $categoria = trim((string)$r['categoria']);
            $clase     = $categoria === '' ? 'Venta' : ($categoria === 'Bonificaciones' ? 'Bonificación' : 'Consumo propio');
            $monto     = round((float)$r['monto'], 2);
            $facturado = round((float)$r['facturado_mes'] + (float)$r['facturado_despues'], 2);
            $sin       = round((float)$r['sin_factura'], 2);
            $cancelada = round((float)$r['factura_cancelada'], 2);

            if ($clase !== 'Venta')               $estatus = $facturado > 0 ? 'Facturado' : 'No se factura';
            elseif (abs($monto - $facturado) < 0.01) $estatus = 'Facturado';
            elseif ($cancelada > 0)               $estatus = 'Factura cancelada';
            elseif ($facturado == 0)              $estatus = 'Sin facturar';
            else                                  $estatus = 'Pendiente de facturar';

            $data[] = [
                'codcli'            => (int)$r['codcli'],
                'cliente'           => $r['cliente'],
                'clase'             => $clase,
                'categoria'         => $categoria,
                'despachos'         => (int)$r['despachos'],
                'litros'            => round((float)$r['litros'], 3),
                'monto'             => $monto,
                'cortes'            => round((float)$r['cortes'], 2),
                'monto_cortes'      => round($monto - (float)$r['cortes'], 2),
                'facturado_mes'     => round((float)$r['facturado_mes'], 2),
                'facturado_despues' => round((float)$r['facturado_despues'], 2),
                'facturado'         => $facturado,
                'sin_factura'       => $sin,
                'n_sin_factura'     => (int)$r['n_sin_factura'],
                'factura_cancelada' => $cancelada,
                'facturas'          => (int)$r['facturas'],
                'diferencia'        => round($monto - $facturado, 2),
                'estatus'           => $estatus,
            ];
        }
        json_output(['data' => $data]);
    }

    /** POST (codcli): despachos del cliente en el mes con su factura (modal del desglose). */
    public function conciliation_client_dispatches() : void {
        [$from, $until, , $hasta] = $this->conciliationRange();
        $codcli = (int)($_POST['codcli'] ?? 0);
        if ($codcli <= 0) json_output(['data' => []]);
        $rows = (new ConciliacionVentaModel)->despachos_cliente($from, $until, $this->conciliationEmpresa(), $codcli);
        json_output(['data' => $this->filasDespachosFactura($rows, $hasta)]);
    }

    /** POST (codcli): despachos del cliente contra sus vales del corte (ValesR), con la diferencia de cada uno. */
    public function conciliation_client_cuts() : void {
        [$from, $until] = $this->conciliationRange();
        $codcli = (int)($_POST['codcli'] ?? 0);
        if ($codcli <= 0) json_output(['data' => []]);
        $rows = (new ConciliacionVentaModel)->despachos_vs_cortes($from, $until, $this->conciliationEmpresa(), $codcli);
        json_output(['data' => $this->filasDespachosVsCortes($rows, $codcli)]);
    }

    /**
     * Consumos Débito/Crédito de /income/clients, modal "Cortes que no cuadran": mismos tabs que el modal de
     * Conciliación crédito pero con rango libre (from/until) y tipval 4 = débito (vale 127) / 3 = crédito (vale 28).
     * POST codcli, from, until, tipval, empresa.
     */
    private function clientsCutsParams() : array {
        $from    = $this->createDateTime($_POST['from']  ?? date('Y-m-01'));
        $until   = $this->createDateTime($_POST['until'] ?? date('Y-m-d'));
        $tipval  = (int)($_POST['tipval'] ?? 4) === 3 ? 3 : 4;
        return [
            dateToInt($from->format('Y-m-d')), dateToInt($until->format('Y-m-d')), $until->format('Y-m-d'),
            (int)($_POST['codcli'] ?? 0), (int)($_POST['empresa'] ?? 0),
            $tipval === 3 ? ConciliacionVentaModel::CODVAL_CREDITO : self::CODVAL_DEBITO_CORTES,
        ];
    }

    /** ValesR.codval del débito (prepago) en los cortes. */
    private const CODVAL_DEBITO_CORTES = 127;

    /** POST: despachos del cliente con su factura (tab "Despachos y factura"). */
    public function clients_dispatches_invoice() : void {
        [$from, $until, $hasta, $codcli, $empresa] = $this->clientsCutsParams();
        if ($codcli <= 0) json_output(['data' => []]);
        $rows = (new ConciliacionVentaModel)->despachos_cliente($from, $until, $empresa, $codcli);
        json_output(['data' => $this->filasDespachosFactura($rows, $hasta)]);
    }

    /** POST: despachos del cliente contra los vales del corte, uno a uno (tab "Despachos vs corte (ValesR)"). */
    public function clients_dispatches_vs_cuts() : void {
        [$from, $until, , $codcli, $empresa, $codval] = $this->clientsCutsParams();
        if ($codcli <= 0) json_output(['data' => []]);
        $rows = (new ConciliacionVentaModel)->despachos_vs_cortes($from, $until, $empresa, $codcli, $codval);
        json_output(['data' => $this->filasDespachosVsCortes($rows, $codcli)]);
    }

    /** Filas del modal "Despachos y factura" (conciliación crédito y Consumos de /income/clients). */
    private function filasDespachosFactura(array $rows, string $hasta) : array {
        $data = [];
        foreach ($rows as $r) {
            $hora = str_pad((string)$r['hratrn'], 4, '0', STR_PAD_LEFT);
            // Cobrado con terminal bancaria: no es consumo a crédito, no suma al Monto del desglose
            if ((int)$r['pago_bancario'] === 1)     $estado = 'Pagado con tarjeta bancaria';
            elseif ((int)$r['nrofac'] === 0)        $estado = 'Sin factura';
            elseif ($r['cancelada'] === null)      $estado = 'Factura no encontrada';
            elseif ((int)$r['cancelada'] === 1)     $estado = 'Factura cancelada';
            elseif ($r['fecha_factura'] > $hasta)   $estado = 'Facturado después';
            else                                    $estado = 'Facturado';
            $data[] = [
                'estacion'      => trim((string)$r['estacion']),
                'despacho'      => $r['nrotrn'],
                'fecha'         => $r['fecha'],
                'hora'          => substr($hora, 0, 2) . ':' . substr($hora, 2, 2),
                'turno'         => $this->conciliationTurno($r['nrotur']),
                'producto'      => trim((string)$r['producto']),
                'litros'        => round((float)$r['litros'], 3),
                'monto'         => round((float)$r['monto'], 2),
                'factura'       => (int)$r['nrofac'] ? get_invoice_series((int)$r['nrofac']) : '',
                'emitida_en'    => trim((string)$r['estacion_factura']),
                'fecha_factura' => $r['fecha_factura'] ?? '',
                'uuid'          => $r['satuid'] ?? '',
                'estado'        => $estado,
            ];
        }
        return $data;
    }

    /** Filas del modal "Despachos vs corte (ValesR)": un renglón por despacho/vale con su estado. */
    private function filasDespachosVsCortes(array $rows, int $codcli) : array {
        $data = [];
        foreach ($rows as $r) {
            $tieneDesp = $r['monto_despacho'] !== null;
            // Vale cargado al cliente en el corte, pero en Control Gas el despacho es de otro cliente o de contado (codcli 0):
            // ese despacho no entra a los consumos del cliente, así que todo el vale es diferencia
            $cliDesp = $tieneDesp ? (int)$r['cli_despacho'] : null;
            $otroCliente = $tieneDesp && $cliDesp !== $codcli;
            $tieneVale = $r['monto_vale'] !== null;
            $montoDesp = $tieneDesp ? round((float)$r['monto_despacho'], 2) : 0.0;
            $montoVale = $tieneVale ? round((float)$r['monto_vale'], 2) : 0.0;
            // Despacho de $0 sin vale: no mueve nada, no se lista
            if ($tieneDesp && !$tieneVale && abs($montoDesp) < 0.005) continue;
            // Cobrado con terminal bancaria y sin vale: no es crédito, no cuenta en la diferencia
            $bancario = $tieneDesp && !$tieneVale && (int)$r['pago_bancario'] === 1;
            if ($bancario)                                $estado = 'Pagado con tarjeta bancaria';
            elseif ($otroCliente)                         $estado = 'Despacho de otro cliente';
            elseif (!$tieneVale)                          $estado = 'Despacho sin vale';
            elseif (!$tieneDesp)                          $estado = 'Vale sin despacho';
            elseif ((int)$r['n_vales'] > 1)               $estado = 'Vale duplicado';
            elseif (abs($montoDesp - $montoVale) >= 0.01) $estado = 'Monto distinto';
            else                                          $estado = 'Cuadra';
            $hora = $r['hratrn'] === null ? '' : str_pad((string)$r['hratrn'], 4, '0', STR_PAD_LEFT);
            $data[] = [
                'estacion'        => trim((string)$r['estacion']),
                'despacho'        => $r['nrotrn'],
                'fecha'           => $r['fecha'],
                'hora'            => $hora === '' ? '' : substr($hora, 0, 2) . ':' . substr($hora, 2, 2),
                'producto'        => trim((string)$r['producto']),
                'litros'          => $tieneDesp ? round((float)$r['litros'], 3) : null,
                'monto_despacho'  => $montoDesp,
                'turno_despacho'  => $this->conciliationTurno($r['turno_despacho']),
                'turno_vale'      => $this->conciliationTurno($r['turno']),
                'monto_vale'      => $montoVale,
                'diferencia'      => $bancario ? 0.0 : round(($otroCliente ? 0.0 : $montoDesp) - $montoVale, 2),
                'cliente_despacho'=> $otroCliente ? ($cliDesp === 0 ? 'Sin cliente (contado)' : (string)$cliDesp) : '',
                'estado'          => $estado,
            ];
        }
        return $data;
    }

    /** POST: folios de crédito cuyo despacho y vale del corte no cuadran, con el corte (estación + fecha + turno). */
    public function conciliation_cuts_diff() : void {
        set_time_limit(300);
        [$from, $until, $desde, $hasta] = $this->conciliationRange();
        $data = [];
        foreach ((new ConciliacionVentaModel)->cortes_con_diferencia($from, $until, $this->conciliationEmpresa()) as $r) {
            $enD = (int)$r['en_rango_d'] === 1;
            $enV = (int)$r['en_rango_v'] === 1;
            $tieneVale = $r['mto_v'] !== null;
            $mtoD = $enD ? (float)$r['mto_d'] : ($r['mto_o'] !== null ? (float)$r['mto_o'] : 0.0);
            $mtoV = $tieneVale ? (float)$r['mto_v'] : 0.0;
            $hayDespacho = $enD || $r['mto_o'] !== null;
            // Cobrado con terminal bancaria y sin vale: no es crédito (el Desglose venta ya no lo suma), diferencia 0
            $bancario = $enD && !$tieneVale && (int)$r['pago_bancario'] === 1;
            if ($bancario) {
                $estado = 'Pagado con tarjeta bancaria';
            } elseif (!$hayDespacho) {
                $estado = (int)$r['manual'] === 1 ? 'Vale manual sin despacho' : 'Vale con producto sin despacho';
            } elseif (!$enD) {
                $estado = ($r['fecha_despacho'] >= $desde && $r['fecha_despacho'] <= $hasta) ? 'Despacho de otro cliente' : 'Despacho de otro mes';
            } elseif (!$tieneVale) {
                if (abs($mtoD) < 0.005) continue;   // despacho de $0 sin vale: no mueve nada, no se lista
                $estado = 'Despacho sin vale';
            } elseif ((int)$r['n_vales'] > 1) {
                $estado = 'Vale duplicado';
            } elseif (abs($mtoD - $mtoV) >= 0.01) {
                $estado = 'Monto distinto';
            } elseif (!$enV) {
                $estado = 'Vale en otro mes';
            } else {
                $estado = 'Cuadra en otro corte';
            }
            $hora = $r['hra'] === null ? '' : str_pad((string)$r['hra'], 4, '0', STR_PAD_LEFT);
            $data[] = [
                'estacion'       => trim((string)$r['estacion']),
                'fecha_corte'    => $r['fecha_corte'],
                'turno'          => $this->conciliationTurno($r['turno']),
                'codcli'         => (int)$r['codcli'],
                'cliente'        => trim((string)$r['cliente']),
                'folio'          => $r['nrotrn'],
                'fecha_despacho' => $hayDespacho ? $r['fecha_despacho'] : '',
                'hora'           => $hora === '' ? '' : substr($hora, 0, 2) . ':' . substr($hora, 2, 2),
                'producto'       => trim((string)$r['producto']),
                'monto_despacho' => $hayDespacho ? round($mtoD, 2) : null,
                'corte_vale'     => $tieneVale ? $r['fecha_vale'] . ' T' . $this->conciliationTurno($r['turno_vale']) : '',
                'monto_vale'     => $tieneVale ? round($mtoV, 2) : null,
                // Solo lo que cae en el mes: despacho por su fecha, vale por la fecha del corte
                'diferencia'     => $bancario ? 0.0 : round(($enD ? $mtoD : 0.0) - ($enV ? $mtoV : 0.0), 2),
                'estado'         => $estado,
            ];
        }
        json_output(['data' => $data]);
    }

    /** POST: facturas de crédito del mes (por fecha) y de cualquier fecha con despachos del mes. */
    public function conciliation_invoices() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        $data = [];
        foreach ((new ConciliacionVentaModel)->facturas($from, $until, $this->conciliationEmpresa()) as $r) {
            $fch       = (int)$r['fch'];
            $despachos = (int)$r['despachos'];
            $delMes    = (int)$r['despachos_mes'];
            if ($r['cancelada'] === null)        $periodo = 'No encontrada';
            elseif ((int)$r['cancelada'] === 1)  $periodo = 'Cancelada';
            elseif ($despachos === 0)            $periodo = 'Sin despachos';
            elseif ($delMes === 0)               $periodo = 'Despachos de otro mes';
            elseif ($delMes < $despachos)        $periodo = 'Mezcla de meses';
            elseif ($fch > $until)               $periodo = 'Emitida después';
            else                                 $periodo = 'Del mes';

            $total = round((float)$r['total'], 2);
            $data[] = [
                'factura'         => get_invoice_series((int)$r['nro']),
                'estacion'        => trim((string)$r['estacion']),
                'fecha'           => $r['fecha'] ?? '',
                'en_mes'          => $fch >= $from && $fch <= $until,
                'tipo'            => trim((string)$r['tipo']),
                'codcli'          => $r['codopr'],
                'cliente'         => $r['cliente'],
                'total'           => $total,
                'despachos'       => $despachos,
                'monto_despachos' => round((float)$r['monto_despachos'], 2),
                'despachos_mes'   => $delMes,
                'monto_mes'       => round((float)$r['monto_mes'], 2),
                'monto_otros'     => round((float)$r['monto_despachos'] - (float)$r['monto_mes'], 2),
                'ajuste'          => $despachos ? round($total - (float)$r['monto_despachos'], 2) : 0,
                'despacho_desde'  => $r['despacho_desde'] ?? '',
                'despacho_hasta'  => $r['despacho_hasta'] ?? '',
                'cfdi'            => $r['cancelada'] === null ? '' : ((int)$r['cancelada'] === 1 ? 'Cancelada' : (trim((string)$r['satuid']) === '' ? 'Sin timbrar' : 'Timbrada')),
                'periodo'         => $periodo,
                'uuid'            => $r['satuid'] ?? '',
                'referencia'      => $this->txtrefTexto((string)$r['txtref']),
            ];
        }
        json_output(['data' => $data]);
    }

    /**
     * POST (mes, empresa): cobros del mes con el depósito del banco que les corresponde, guardados en
     * TG.dbo.conciliacion_cobros_* (docs/superpowers/specs/2026-11-17-conciliacion-cobros-manual-design.md).
     * La primera vez guarda el cruce automático; después lee los grupos guardados y solo cruza los cobros
     * nuevos. El cruce corre con los cobros de todas las estaciones y luego se filtra la razón social,
     * porque un MOV puede juntar cobros de varias.
     */
    public function conciliation_payments() : void {
        set_time_limit(300);
        [$from, $until, $desde, $hasta] = $this->conciliationRange();
        $mes      = substr($desde, 0, 7);
        $empresa  = $this->conciliationEmpresa();
        $model    = new ConciliacionVentaModel;
        $guardado = new ConciliacionCobrosGuardadoModel;
        $cobros   = $this->conciliationConMov($model->cobros($from, $until));

        // Primera vez: se guarda el cruce automático. Si otro usuario guardó el mes antes, se lee lo suyo.
        $mesFila = $guardado->mesGuardado($mes);
        if ($mesFila === null) {
            $grupos = ConciliacionCobrosGuardado::gruposDesdeCruce($this->conciliationCruce($model, $guardado, $cobros, $desde, $hasta), $mes);
            $this->conciliationTransaccion($guardado, $mes, function () use ($guardado, $grupos, $mes) {
                if ($guardado->mesGuardado($mes) !== null) return false;
                if (!$guardado->reservarMes($mes, $this->conciliationUsuario())) return false;
                $this->conciliationGuardarLibres($guardado, $grupos, $mes);
                return true;
            });
            $mesFila = $guardado->mesGuardado($mes);
        }

        // Cobros nuevos (capturados después de guardar): solo ellos, contra los movimientos que siguen libres
        $grupos = $guardado->gruposActivos($mes);
        $nuevos = ConciliacionCobrosGuardado::cobrosSinGrupo($cobros, $grupos);
        if ($nuevos) {
            $gruposNuevos = ConciliacionCobrosGuardado::gruposDesdeCruce($this->conciliationCruce($model, $guardado, $nuevos, $desde, $hasta), $mes);
            $this->conciliationTransaccion($guardado, $mes, fn() => $this->conciliationGuardarLibres($guardado, $gruposNuevos, $mes) > 0);
            $grupos = $guardado->gruposActivos($mes);
        }

        // Solo se pintan los grupos con cobros de este mes (o sin cobros, con su depósito en el mes): los que salen
        // en el mes solo por el depósito o una factura de un cobro de otro mes no suman a "Cobros del mes"
        $delMes = ConciliacionCobrosGuardado::gruposDelMes($grupos, $mes);

        // Datos frescos de lo ligado: cobros de otros meses (de los grupos que se pintan), movimientos y facturas.
        // Un cobro de este mes que no está en $cobros ya no existe en ControlGas: no se vuelve a buscar.
        $cobrosPorClave = $empresaGas = [];
        foreach ($cobros as $c) {
            $cobrosPorClave[ConciliacionCobrosGuardado::claveDoc((int)$c['codgas'], (int)$c['nro'])] = $c;
            $empresaGas[(int)$c['codgas']] = $c['empresa'];
        }
        $otrosMeses = $movIds = $clavesF = [];
        foreach ($grupos as $g) {
            foreach ($g['items'] as $it) {
                if ($it['tipo'] === 'M') $movIds[] = (int)$it['movimiento_id'];
            }
        }
        foreach ($delMes as $g) {
            foreach ($g['items'] as $it) {
                if ($it['tipo'] === 'M') continue;
                $k = ConciliacionCobrosGuardado::claveDoc((int)$it['codgas'], (int)$it['nro']);
                if ($it['tipo'] === 'F') $clavesF[$k] = $k;
                elseif ((string)$it['mes'] !== $mes && !isset($cobrosPorClave[$k])) $otrosMeses[$k] = $k;
            }
        }
        if ($otrosMeses) {
            foreach ($this->conciliationConMov($model->cobrosPorClave(array_values($otrosMeses))) as $c) {
                $cobrosPorClave[ConciliacionCobrosGuardado::claveDoc((int)$c['codgas'], (int)$c['nro'])] = $c;
            }
        }
        $movPorId = [];
        foreach ($guardado->movimientosPorId($movIds) as $m) $movPorId[(int)$m['id']] = $m;
        $facturasPorClave = [];
        if ($clavesF) {
            foreach ($model->facturasPorClave(array_values($clavesF)) as $f) {
                $facturasPorClave[ConciliacionCobrosGuardado::claveDoc((int)$f['codgas'], (int)$f['nro'])] = $f;
            }
        }

        // Alertas por grupo (nunca bloquean)
        $otros   = ConciliacionCobrosContexto::otrosGrupos($grupos);
        $cuentas = ConciliacionCobrosContexto::cuentasEstacion($grupos, $movPorId);
        $alertas = [];
        foreach ($delMes as $g) {
            $alertas[(int)$g['id']] = ConciliacionAlertas::deGrupo($g, [
                'cobros'          => $cobrosPorClave,
                'movs'            => $movPorId,
                'facturas'        => ConciliacionCobrosContexto::facturasDelGrupo($g, $facturasPorClave),
                'otrosGrupos'     => $otros[(int)$g['id']] ?? [],
                'cuentasEstacion' => $cuentas,
                'mes'             => $mes,
            ]);
        }

        $data = [];
        foreach (ConciliacionCobrosGuardado::filasDesdeGrupos($delMes, $cobrosPorClave, $movPorId, $facturasPorClave, $mes) as $r) {
            $sinCobro = $r['codgas'] === null;
            // Razón social: la del cobro; en un grupo sin cobros, la de la estación de sus facturas (si no se sabe, sale en todas)
            $emp = $sinCobro ? null : ($r['empresa'] ?? ($empresaGas[(int)$r['codgas']] ?? null));
            if ($sinCobro) {
                foreach ($r['items_guardados'] as $it) {
                    if ($it['tipo'] === 'F' && isset($empresaGas[(int)$it['codgas']])) { $emp = $empresaGas[(int)$it['codgas']]; break; }
                }
            }
            if ($empresa !== 0 && !($sinCobro && $emp === null) && ($emp === null ? -1 : (int)$emp) !== $empresa) continue;
            $c = $sinCobro ? [] : ($cobrosPorClave[ConciliacionCobrosGuardado::claveDoc((int)$r['codgas'], (int)$r['nro'])] ?? []);
            $borrado = !$sinCobro && $r['borrado'];   // cobro del mes que ya no existe en ControlGas: sale con su monto guardado
            $tags = $this->txtrefTags((string)$r['txtref']);
            $facturas = [];
            if ($sinCobro) {
                $facturas[] = (string)$r['facturas'];
            } else {
                foreach (array_filter(explode(',', (string)$r['facturas'])) as $f) {
                    [$nro, $mto] = array_pad(explode(':', $f), 2, 0);
                    $facturas[] = get_invoice_series((int)$nro) . ' ($' . number_format((float)$mto, 2) . ')';
                }
            }
            $data[] = [
                'estacion'        => trim((string)$r['estacion']),
                'cobro'           => $sinCobro ? null : (int)$r['nro'],
                'fecha'           => $r['fecha'],
                'codcli'          => $r['codopr'],
                'cliente'         => $r['cliente'] ?? '',
                'saldo_linea'     => ($c['saldo_linea'] ?? null) === null ? null : round((float)$c['saldo_linea'], 2),
                'tipo'            => trim((string)$r['tipo']),
                'forma_pago'      => self::CONCILIATION_FORMAS_PAGO[$tags['M'] ?? ''] ?? ($tags['M'] ?? ''),
                'ordenante'       => trim($tags['B'] ?? ''),
                'banco_ordenante' => self::CONCILIATION_BANCOS[$tags['K'] ?? ''] ?? ($tags['K'] ?? ''),
                'monto'           => $r['monto'],
                'mov'             => $r['mov'],
                'facturas'        => implode(', ', $facturas),
                'estatus'         => $r['estatus'],
                'cobros_mov'      => $r['cobros_mov'],
                'monto_mov'       => $r['monto_mov'],
                'deposito_id'     => $r['deposito_id'],
                'banco'           => $r['banco'] ?? '',
                'cuenta'          => $r['cuenta'] ?? '',
                'fecha_banco'     => $r['fecha_banco'] ?? '',
                'secuencia_banco' => $r['secuencia_banco'],
                'abono'           => $r['abono'] === null ? null : round((float)$r['abono'], 2),
                'diferencia'      => $r['diferencia'],
                'candidatos'      => $r['candidatos'],
                'contraparte'     => trim((string)$r['contraparte']),
                'rfc_contraparte' => trim((string)$r['rfc_contraparte']),
                'detalle_banco'   => trim((string)$r['detalle_banco']),
                'uuid'            => $r['satuid'] ?? '',
                'referencia'      => $this->txtrefTexto((string)$r['txtref']),
                'grupo_id'        => $r['grupo_id'],
                'origen'          => $r['origen'],
                'alertas'         => $borrado ? array_merge($alertas[(int)$r['grupo_id']] ?? [], ['El cobro ya no existe en ControlGas'])
                                                : ($alertas[(int)$r['grupo_id']] ?? []),
                'comentario'      => $r['comentario'],
                'tiene_mov'       => (bool)$r['tiene_mov'],
                'borrado'         => $borrado,
            ];
        }
        json_output(['data' => $data, 'guardado' => [
            'en'             => $mesFila['guardado_en'] ?? null,
            'por'            => $mesFila['guardado_por'] ?? null,
            'recalculado_en' => $mesFila['recalculado_en'] ?? null,
            'recalculado_por' => $mesFila['recalculado_por'] ?? null,
        ]]);
    }

    /**
     * POST (mes): reintento diario de los grupos auto pendientes del mes (ConciliacionCobrosGuardado::REINTENTAR),
     * lo llama la vista sola después de pintar. Solo el primer llamado del día cruza: si reintento_fecha ya es hoy
     * regresa cambios 0 sin cruzar. El plan es ConciliacionCobrosGuardado::planReintento (bolsa sin los fijos;
     * un depósito junta cobros de varios grupos viejos; no se rehacen grupos con cobros cancelados o borrados).
     * tomarReintento, las bajas y los grupos nuevos van en la misma transacción con candado: si se deshace,
     * el día no se gasta.
     */
    public function conciliation_payments_retry() : void {
        set_time_limit(300);
        [, , $desde, $hasta] = $this->conciliationRange();
        $mes      = substr($desde, 0, 7);
        $guardado = new ConciliacionCobrosGuardadoModel;
        $sinCambios = ['cambios' => 0, 'detalle' => []];
        $fila = $guardado->mesGuardado($mes);
        if ($fila === null || $fila['reintento_fecha'] === date('Y-m-d')) { json_output($sinCambios); return; }

        $pendientes = array_values(array_filter($guardado->gruposActivos($mes), fn($g) => $g['origen'] === 'auto' && $g['mes'] === $mes
            && in_array($g['estatus'], ConciliacionCobrosGuardado::REINTENTAR, true)));
        $claves = $actuales = $antes = [];
        foreach ($pendientes as $g) {
            $dep = null;
            foreach ($g['items'] as $it) {
                if ($it['tipo'] === 'M') { $actuales[(int)$it['movimiento_id']] = true; $dep ??= (int)$it['movimiento_id']; }
            }
            foreach ($g['items'] as $it) {
                if ($it['tipo'] !== 'C') continue;
                $k = ConciliacionCobrosGuardado::claveDoc((int)$it['codgas'], (int)$it['nro']);
                $claves[] = $k;
                $antes[$k] = ['estatus' => $g['estatus'], 'deposito_id' => $dep];
            }
        }
        $plan = ['cruce' => [], 'componentes' => []];
        if ($claves) {
            $model = new ConciliacionVentaModel;
            $cobros = $this->conciliationConMov($model->cobrosPorClave($claves));
            $depositos = $this->conciliationDepositos($model, $cobros, $desde, $hasta);
            $fijosDb = $guardado->movimientosOcupadosEntre(
                array_merge(array_map(fn($d) => (int)$d['id'], $depositos), array_keys($actuales)),
                array_map(fn($g) => (int)$g['id'], $pendientes)
            );
            $actualesPorId = [];
            foreach ($actuales ? $guardado->movimientosPorId(array_keys($actuales)) : [] as $m) $actualesPorId[(int)$m['id']] = $m;
            $plan = ConciliacionCobrosGuardado::planReintento($pendientes, $cobros, $depositos, $actualesPorId, $fijosDb, $mes);
        }

        // Dentro del candado: marca el día y aplica los componentes que siguen sin conflicto (los que chocan con
        // un movimiento que otra sesión ocupó se quedan como estaban; el resto sí se guarda)
        $hechos = [];
        $ok = $this->conciliationTransaccion($guardado, $mes, function () use ($guardado, $plan, $mes, &$hechos) {
            if (!$guardado->tomarReintento($mes)) return false;
            $comps = $plan['componentes'];
            if (!$comps) return true;
            $movs = array_keys(ConciliacionCobrosGuardado::movimientosOcupados(array_merge(...array_column($comps, 'nuevos'))));
            $ocupados = $guardado->movimientosOcupadosEntre($movs, array_merge(...array_column($comps, 'bajas')));
            $comps = ConciliacionCobrosGuardado::componentesSinConflicto($comps, $ocupados);
            if (!$comps) return true;
            $bajas = array_merge(...array_column($comps, 'bajas'));
            if ($guardado->darDeBaja($bajas, $this->conciliationUsuario()) !== count($bajas)) return false;
            $guardado->guardarGrupos(array_merge(...array_column($comps, 'nuevos')), $mes, 'sistema');
            $hechos = $comps;
            return true;
        });
        if (!$ok || !$hechos) { json_output($sinCambios); return; }

        $cruce = $plan['cruce'];
        $rehechos = [];
        foreach (array_merge(...array_column($hechos, 'nuevos')) as $g) {
            foreach ($g['items'] as $it) {
                if ($it['tipo'] === 'C') $rehechos[ConciliacionCobrosGuardado::claveDoc((int)$it['codgas'], (int)$it['nro'])] = true;
            }
        }
        $detalle = [];
        foreach ($cruce as $r) {
            $k = ConciliacionCobrosGuardado::claveDoc((int)$r['codgas'], (int)$r['nro']);
            $a = $antes[$k] ?? null;
            if ($a === null || !isset($rehechos[$k])) continue;
            $dep = ($r['deposito_id'] ?? null) === null ? null : (int)$r['deposito_id'];
            if ($r['estatus'] === $a['estatus'] && $dep === $a['deposito_id']) continue;
            $detalle[] = ['nro' => (int)$r['nro'], 'antes' => $a['estatus'], 'despues' => $r['estatus']];
        }
        json_output(['cambios' => count($detalle), 'detalle' => $detalle]);
    }

    /**
     * POST (mes): "Recalcular automático". Da de baja los grupos auto creados desde el mes y vuelve a cruzar
     * los cobros del mes que no están en otros grupos (manuales o de otro mes), contra los movimientos que no
     * ocupa ningún otro grupo activo. Nunca toca los manuales.
     */
    public function conciliation_recalculate() : void {
        set_time_limit(300);
        [$from, $until, $desde, $hasta] = $this->conciliationRange();
        $mes      = substr($desde, 0, 7);
        $guardado = new ConciliacionCobrosGuardadoModel;
        if ($guardado->mesGuardado($mes) === null) {
            json_output(['ok' => false, 'error' => 'El mes todavía no se ha guardado']);
            return;
        }
        $model = new ConciliacionVentaModel;
        $esAutoDelMes = fn($g) => $g['origen'] === 'auto' && $g['mes'] === $mes;
        $activos = $guardado->gruposActivos($mes);
        $autoIds = array_map(fn($g) => (int)$g['id'], array_values(array_filter($activos, $esAutoDelMes)));
        $fijos = array_values(array_filter($activos, fn($g) => !$esAutoDelMes($g)));
        $cobros = ConciliacionCobrosGuardado::cobrosSinGrupo($this->conciliationConMov($model->cobros($from, $until)), $fijos);
        $grupos = ConciliacionCobrosGuardado::gruposDesdeCruce($this->conciliationCruce($model, $guardado, $cobros, $desde, $hasta, $autoIds), $mes);
        $usuario = $this->conciliationUsuario();
        $ok = $this->conciliationTransaccion($guardado, $mes, function () use ($guardado, $grupos, $mes, $usuario, $esAutoDelMes, $autoIds) {
            // Dentro del candado: si otra sesión cambió los grupos auto del mes mientras se cruzaba, no se escribe
            $ahora = array_map(fn($g) => (int)$g['id'], array_values(array_filter($guardado->gruposActivos($mes), $esAutoDelMes)));
            if ($ahora != $autoIds) return false;
            if ($guardado->bajaAutoDelMes($mes, $usuario) !== count($autoIds)) return false;
            $this->conciliationGuardarLibres($guardado, $grupos, $mes);
            $guardado->marcarRecalculado($mes, $usuario);
            return true;
        });
        json_output($ok ? ['ok' => true] : ['ok' => false, 'error' => 'La conciliación del mes cambió mientras se recalculaba; intenta de nuevo']);
    }

    /** POST (mes, cuentas[]): abonos del mes de esas cuentas que no están en ningún grupo activo (ocupa = 1). */
    public function conciliation_unmatched_deposits() : void {
        [, , $desde, $hasta] = $this->conciliationRange();
        $cuentas = array_slice(array_map('strval', (array)($_POST['cuentas'] ?? [])), 0, 50);
        json_output(['data' => (new ConciliacionCobrosGuardadoModel)->depositosSinConciliar($desde, $hasta, $cuentas)]);
    }

    /**
     * POST (mes, grupo_id o movimiento_id opcionales): vista parcial del modal de conciliación manual
     * (views/income/modals/conciliation_manual.html). Precarga los items del grupo activo o el movimiento;
     * sin ninguno abre vacío ("Conciliar desde banco").
     */
    public function conciliation_manual_modal() : void {
        [, , $desde, $hasta] = $this->conciliationRange();
        $mes      = substr($desde, 0, 7);
        $guardado = new ConciliacionCobrosGuardadoModel;
        $grupoId  = (int)($_POST['grupo_id'] ?? 0);
        $movId    = (int)($_POST['movimiento_id'] ?? 0);
        $grupo = $error = null;
        $items = [];
        if ($grupoId > 0) {
            foreach ($guardado->gruposActivos($mes) as $g) {
                if ($g['id'] === $grupoId) { $grupo = $g; break; }
            }
            if ($grupo === null) $error = 'Esta conciliación ya no está activa (otro usuario la cambió). Recarga el tab.';
            else $items = $grupo['items'];
        } elseif ($movId > 0) {
            $items = [['tipo' => 'M', 'codgas' => null, 'nro' => null, 'movimiento_id' => $movId, 'monto' => 0, 'ocupa' => 1]];
        }
        // Seleccionados = items con ocupa = 1. La referencia de una Diferencia (ocupa = 0) va aparte como sugerida:
        // ese depósito puede ocuparlo un Cuadra y no debe tomarse sin que el usuario lo elija.
        $filas = $sugeridos = [];
        if ($items) {
            [$cobros, $movs, $facturas] = $this->conciliationManualDatos($guardado, $items);
            foreach ($items as $it) {
                $k = $it['tipo'] === 'M' ? (int)$it['movimiento_id'] : ConciliacionCobrosGuardado::claveDoc((int)$it['codgas'], (int)$it['nro']);
                $r = ['C' => $cobros, 'M' => $movs, 'F' => $facturas][$it['tipo']][$k] ?? null;
                // lo que ya no existe se muestra con el monto guardado, para que se pueda quitar
                $fila = $r !== null ? $this->conciliationManualFila($it['tipo'], $r) : [
                    'tipo' => $it['tipo'], 'codgas' => $it['codgas'], 'nro' => $it['nro'], 'movimiento_id' => $it['movimiento_id'],
                    'monto' => round((float)$it['monto'], 2), 'existe' => false,
                ];
                if ((int)$it['ocupa'] === 1) $filas[] = $fila;
                else $sugeridos[] = $fila;
            }
        }
        $flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
        echo $this->twig->render($this->route . 'modals/conciliation_manual.html', [
            'mes'            => $mes,
            'desde'          => $desde,
            'hasta'          => $hasta,
            'grupo'          => $grupo,
            'error'          => $error,
            'items_json'     => json_encode($filas, $flags),
            'sugeridos_json' => json_encode($sugeridos, $flags),
        ]);
    }

    /** POST (importe, importe_min, importe_max, desde, hasta, cuenta, secuencia, texto): abonos del banco para el modal. */
    public function conciliation_search_movements() : void {
        $f = [];
        foreach (['importe', 'importe_min', 'importe_max', 'secuencia'] as $k) {
            $v = trim((string)($_POST[$k] ?? ''));
            if ($v !== '' && is_numeric($v)) $f[$k] = $v;
        }
        foreach (['desde', 'hasta'] as $k) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST[$k] ?? ''))) $f[$k] = $_POST[$k];
        }
        $cuenta = preg_replace('/[^0-9A-Za-z]/', '', (string)($_POST['cuenta'] ?? ''));
        if ($cuenta !== '') $f['cuenta'] = $cuenta;
        $texto = mb_substr(trim((string)($_POST['texto'] ?? '')), 0, 100);
        if ($texto !== '') $f['texto'] = $texto;
        $data = array_map(fn($m) => $this->conciliationManualFila('M', $m) + [
            'grupo_id'  => $m['grupo_id'] === null ? null : (int)$m['grupo_id'],
            'origen'    => $m['origen'],
            'mes_grupo' => $m['mes_grupo'],
        ], (new ConciliacionCobrosGuardadoModel)->buscarMovimientos($f));
        json_output(['data' => $data]);
    }

    /** POST (mes, folio, cliente, importe, mov): cobros de Cobranza del mes y ±1 mes, con el grupo activo que los ocupa. */
    public function conciliation_search_payments() : void {
        [, , $desde] = $this->conciliationRange();
        $from  = dateToInt(date('Y-m-01', strtotime($desde . ' -1 month')));
        $until = dateToInt(date('Y-m-t', strtotime($desde . ' +1 month')));
        $importe = trim((string)($_POST['importe'] ?? ''));
        $f = [
            'folio'   => (int)($_POST['folio'] ?? 0),
            'cliente' => mb_substr(trim((string)($_POST['cliente'] ?? '')), 0, 100),
            'importe' => is_numeric($importe) ? $importe : '',
            'mov'     => (int)($_POST['mov'] ?? 0),
        ];
        $filas = array_map(fn($c) => $this->conciliationManualFila('C', $c),
            $this->conciliationConMov((new ConciliacionVentaModel)->buscarCobros($f, $from, $until)));
        json_output(['data' => $this->conciliationManualAnotar(new ConciliacionCobrosGuardadoModel, $filas)]);
    }

    /** POST (folio, cliente, importe, desde, hasta, codgas): facturas (sin folio ni fechas, últimos 3 meses), con el grupo activo que las ocupa. */
    public function conciliation_search_invoices() : void {
        $importe = trim((string)($_POST['importe'] ?? ''));
        $f = [
            'folio'   => mb_substr(trim((string)($_POST['folio'] ?? '')), 0, 20),
            'cliente' => mb_substr(trim((string)($_POST['cliente'] ?? '')), 0, 100),
            'importe' => is_numeric($importe) ? $importe : '',
            'codgas'  => (int)($_POST['codgas'] ?? 0),
        ];
        foreach (['desde', 'hasta'] as $k) {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($_POST[$k] ?? ''))) $f[$k] = $_POST[$k];
        }
        $filas = array_map(fn($r) => $this->conciliationManualFila('F', $r), (new ConciliacionVentaModel)->buscarFacturas($f));
        json_output(['data' => $this->conciliationManualAnotar(new ConciliacionCobrosGuardadoModel, $filas)]);
    }

    /**
     * POST (mes, items JSON, grupo_id opcional): alertas y totales de la conciliación manual antes de guardar.
     * No escribe nada. Avisa de los items que ya ocupan otros grupos activos (al guardar se dan de baja);
     * el grupo que se está editando no cuenta.
     */
    public function conciliation_manual_preview() : void {
        [, , $desde] = $this->conciliationRange();
        $mes      = substr($desde, 0, 7);
        $grupoId  = (int)($_POST['grupo_id'] ?? 0);
        $guardado = new ConciliacionCobrosGuardadoModel;
        try {
            $items = ConciliacionCobrosManual::items($_POST['items'] ?? '');
            [$cobros, $movs, $facturas] = $this->conciliationManualDatos($guardado, $items);
            $completos = ConciliacionCobrosManual::completar($items, $cobros, $movs, $facturas);
        } catch (InvalidArgumentException $e) {
            $this->conciliationManualError($e->getMessage());
            return;
        }
        $grupo = ['id' => 0] + ConciliacionCobrosManual::grupo($completos, null);
        $porMes = $this->conciliationManualGrupos($guardado, array_merge([$mes], array_column($completos, 'mes')));
        $otros = [];
        $cl = ConciliacionCobrosManual::claves($items);
        $ocupan = array_values(array_diff($items ? $guardado->gruposQueOcupan($cl['C'], $cl['M'], $cl['F']) : [], [$grupoId]));
        if ($ocupan) {
            $ocupantes = $this->conciliationManualOcupantes($porMes);
            foreach ($completos as $it) {
                $o = $ocupantes[ConciliacionCobrosManual::claveItem($it)] ?? null;
                if ($o !== null && in_array($o['id'], $ocupan, true)) $otros[ConciliacionCobrosManual::claveItem($it)] = $o;
            }
        }
        json_output([
            'alertas' => $this->conciliationManualAlertas($guardado, $grupo, $mes, $porMes[$mes] ?? [], $cobros, $movs, $facturas, $otros),
            'totales' => ConciliacionCobrosManual::totales($completos, $cobros, $movs, $facturas),
        ]);
    }

    /**
     * POST (mes, items JSON, comentario, grupo_id opcional): guarda la conciliación manual. Nunca se bloquea:
     * en la transacción del mes da de baja los grupos activos que ocupan alguno de los items y el grupo que se
     * edita, y crea el grupo manual (ocupa = 1). Montos y mes de cada item salen de BD, no del POST.
     * Los cobros que quedan sin grupo vuelven al cruce automático en la siguiente carga del tab.
     */
    public function conciliation_manual_save() : void {
        [, , $desde] = $this->conciliationRange();
        $mes      = substr($desde, 0, 7);
        $grupoId  = (int)($_POST['grupo_id'] ?? 0);
        $guardado = new ConciliacionCobrosGuardadoModel;
        try {
            $items = ConciliacionCobrosManual::items($_POST['items'] ?? '');
            if (!$items) throw new InvalidArgumentException('Elige al menos un cobro, movimiento o factura');
            $comentario = ConciliacionCobrosManual::comentario($_POST['comentario'] ?? '');
            [$cobros, $movs, $facturas] = $this->conciliationManualDatos($guardado, $items);
            $grupo = ConciliacionCobrosManual::grupo(ConciliacionCobrosManual::completar($items, $cobros, $movs, $facturas), $comentario);
        } catch (InvalidArgumentException $e) {
            $this->conciliationManualError($e->getMessage());
            return;
        }
        // El grupo que se edita solo cuenta si sigue activo (puede ser de otro mes); sus meses entran al candado
        $editado = $guardado->grupoPorId($grupoId);
        if ($editado !== null && !$editado['activo']) $editado = null;
        $meses = ConciliacionCobrosManual::mesesABloquear($mes, $grupo['items'], $editado);
        $cl = ConciliacionCobrosManual::claves($items);
        $usuario = $this->conciliationUsuario();
        $nuevoId = 0;
        $ok = $this->conciliationTransaccion($guardado, $meses, function () use ($guardado, $cl, $editado, $grupo, $mes, $usuario, &$nuevoId) {
            $bajas = $guardado->gruposQueOcupan($cl['C'], $cl['M'], $cl['F']);
            if ($editado !== null && ($guardado->grupoPorId($editado['id'])['activo'] ?? false)) $bajas[] = $editado['id'];
            $bajas = array_values(array_unique($bajas));
            if ($guardado->darDeBaja($bajas, $usuario) !== count($bajas)) return false;
            $nuevoId = $guardado->guardarGrupos([$grupo], $mes, $usuario)[0];
            return true;
        });
        if (!$ok) {
            http_response_code(409);
            json_output(['error' => 'La conciliación cambió mientras la editabas; vuelve a abrirla']);
            return;
        }
        $grupo['id'] = $nuevoId;
        $porMes = $this->conciliationManualGrupos($guardado, [$mes]);
        json_output([
            'ok'       => true,
            'grupo_id' => $nuevoId,
            'alertas'  => $this->conciliationManualAlertas($guardado, $grupo, $mes, $porMes[$mes] ?? [], $cobros, $movs, $facturas, []),
        ]);
    }

    /**
     * POST (grupo_id): deshace una conciliación manual activa (activo = 0), con el candado de los meses de sus
     * items. Sus cobros vuelven al cruce automático.
     */
    public function conciliation_manual_undo() : void {
        $grupoId  = (int)($_POST['grupo_id'] ?? 0);
        $guardado = new ConciliacionCobrosGuardadoModel;
        $grupo = $guardado->grupoPorId($grupoId);
        if ($grupo === null || !$grupo['activo'] || $grupo['origen'] !== 'manual') {
            $this->conciliationManualError('Solo se puede deshacer una conciliación manual activa');
            return;
        }
        $usuario = $this->conciliationUsuario();
        $meses = ConciliacionCobrosManual::mesesABloquear((string)$grupo['mes'], $grupo['items'], null);
        $ok = $this->conciliationTransaccion($guardado, $meses, fn() => $guardado->darDeBaja([$grupoId], $usuario) === 1);
        if (!$ok) {
            $this->conciliationManualError('La conciliación ya se había deshecho');
            return;
        }
        json_output(['ok' => true]);
    }

    private function conciliationManualError(string $mensaje) : void {
        http_response_code(400);
        json_output(['error' => $mensaje]);
    }

    /** Datos frescos de los items: [cobros "codgas|nro" => fila, movimientos id => fila, facturas "codgas|nro" => fila]. */
    private function conciliationManualDatos(ConciliacionCobrosGuardadoModel $guardado, array $items) : array {
        $cl = ConciliacionCobrosManual::claves($items);
        $model = new ConciliacionVentaModel;
        $cobros = $movs = $facturas = [];
        if ($cl['C']) {
            foreach ($this->conciliationConMov($model->cobrosPorClave($cl['C'])) as $c) {
                $cobros[ConciliacionCobrosGuardado::claveDoc((int)$c['codgas'], (int)$c['nro'])] = $c;
            }
        }
        if ($cl['M']) {
            foreach ($guardado->movimientosPorId($cl['M']) as $m) $movs[(int)$m['id']] = $m;
        }
        if ($cl['F']) {
            foreach ($model->facturasPorClave($cl['F']) as $f) {
                $facturas[ConciliacionCobrosGuardado::claveDoc((int)$f['codgas'], (int)$f['nro'])] = $f;
            }
        }
        return [$cobros, $movs, $facturas];
    }

    /** Fila del modal (resultado de búsqueda o seleccionado) con la clave del item y los datos a mostrar. */
    private function conciliationManualFila(string $tipo, array $r) : array {
        if ($tipo === 'M') {
            return [
                'tipo' => 'M', 'codgas' => null, 'nro' => null, 'movimiento_id' => (int)$r['id'],
                'banco'       => trim((string)$r['banco']),
                'cuenta'      => trim((string)$r['cuenta']),
                'fecha'       => $r['fecha'],
                'secuencia'   => $r['secuencia'],
                'monto'       => round((float)$r['abono'], 2),
                'contraparte' => trim((string)$r['nombre_contraparte']),
                'rfc'         => trim((string)$r['rfc_contraparte']),
                'detalle'     => trim((string)$r['detalle']),
                'existe'      => true,
            ];
        }
        if ($tipo === 'C') {
            $facturas = [];
            foreach (array_filter(explode(',', (string)$r['facturas'])) as $f) {
                [$nro, $mto] = array_pad(explode(':', $f), 2, 0);
                $facturas[] = get_invoice_series((int)$nro) . ' ($' . number_format((float)$mto, 2) . ')';
            }
            return [
                'tipo' => 'C', 'codgas' => (int)$r['codgas'], 'nro' => (int)$r['nro'], 'movimiento_id' => null,
                'estacion'  => trim((string)$r['estacion']),
                'fecha'     => $r['fecha'],
                'cliente'   => trim((string)$r['cliente']),
                'monto'     => round((float)$r['monto'], 2),
                'mov'       => $r['mov'],
                'cancelado' => (int)$r['cancelado'] === 1,
                'facturas'  => implode(', ', $facturas),
                'existe'    => true,
            ];
        }
        return [
            'tipo' => 'F', 'codgas' => (int)$r['codgas'], 'nro' => (int)$r['nro'], 'movimiento_id' => null,
            'folio'     => (string)$r['folio'],
            'fecha'     => $r['fecha'],
            'cliente'   => trim((string)$r['cliente']),
            'monto'     => round((float)$r['total'], 2),
            'cancelada' => (int)$r['cancelada'] === 1,
            'pagada'    => round((float)$r['pagada'], 2),
            'existe'    => true,
        ];
    }

    /** Grupos activos de esos meses ('Y-m'), una consulta por mes: [mes => grupos]. */
    private function conciliationManualGrupos(ConciliacionCobrosGuardadoModel $guardado, array $meses) : array {
        $out = [];
        foreach (array_unique($meses) as $m) {
            if (preg_match('/^\d{4}-\d{2}$/', (string)$m)) $out[$m] = $guardado->gruposActivos($m);
        }
        return $out;
    }

    /** Item ('C|codgas|nro', 'M|id', 'F|codgas|nro') => grupo activo que lo ocupa (ocupa = 1): id, origen, mes. */
    private function conciliationManualOcupantes(array $gruposPorMes) : array {
        $out = [];
        foreach ($gruposPorMes as $grupos) {
            foreach ($grupos as $g) {
                foreach ($g['items'] as $it) {
                    if ((int)$it['ocupa'] === 1) $out[ConciliacionCobrosManual::claveItem($it)] ??= ['id' => (int)$g['id'], 'origen' => (string)$g['origen'], 'mes' => $g['mes']];
                }
            }
        }
        return $out;
    }

    /** Filas de cobros o facturas con grupo_id / origen / mes_grupo del grupo activo que las ocupa (o null). */
    private function conciliationManualAnotar(ConciliacionCobrosGuardadoModel $guardado, array $filas) : array {
        if (!$filas) return [];
        $ocupantes = $this->conciliationManualOcupantes(
            $this->conciliationManualGrupos($guardado, array_map(fn($r) => substr((string)$r['fecha'], 0, 7), $filas))
        );
        return array_map(function ($r) use ($ocupantes) {
            $o = $ocupantes[ConciliacionCobrosManual::claveItem($r)] ?? null;
            return $r + ['grupo_id' => $o['id'] ?? null, 'origen' => $o['origen'] ?? null, 'mes_grupo' => $o['mes'] ?? null];
        }, $filas);
    }

    /**
     * Alertas de un grupo manual (ConciliacionAlertas::deGrupo) con datos frescos. Las cuentas que "suele usar"
     * cada estación salen de los grupos activos del mes ($delMes); $otros = items que ocupan otros grupos.
     */
    private function conciliationManualAlertas(ConciliacionCobrosGuardadoModel $guardado, array $grupo, string $mes, array $delMes,
                                               array $cobros, array $movs, array $facturas, array $otros) : array {
        $movMes = $movs;
        $faltan = [];
        foreach ($delMes as $g) {
            foreach ($g['items'] as $it) {
                if ($it['tipo'] === 'M' && (int)$it['ocupa'] === 1 && !isset($movMes[(int)$it['movimiento_id']])) $faltan[(int)$it['movimiento_id']] = true;
            }
        }
        foreach ($faltan ? $guardado->movimientosPorId(array_keys($faltan)) : [] as $m) $movMes[(int)$m['id']] = $m;
        return ConciliacionAlertas::deGrupo($grupo, [
            'cobros'          => $cobros,
            'movs'            => $movs,
            'facturas'        => ConciliacionCobrosContexto::facturasDelGrupo($grupo, $facturas),
            'otrosGrupos'     => $otros,
            'cuentasEstacion' => ConciliacionCobrosContexto::cuentasEstacion($delMes, $movMes),
            'mes'             => $mes,
        ]);
    }

    /** Cobros con su MOV (ConciliacionCobros::movDeTxtref) en la columna mov. */
    private function conciliationConMov(array $cobros) : array {
        return array_map(function ($r) {
            $r['mov'] = ConciliacionCobros::movDeTxtref((string)$r['txtref']);
            return $r;
        }, $cobros);
    }

    /** Bolsa de depósitos para esos cobros, con la misma ventana que el cruce de siempre (sin quitar ocupados). */
    private function conciliationDepositos(ConciliacionVentaModel $model, array $cobros, string $desde, string $hasta) : array {
        if (!$cobros) return [];
        $dias = fn(string $fecha, int $n) => date('Y-m-d', strtotime($fecha . sprintf(' %+d days', $n)));
        return $model->depositos(
            array_column($cobros, 'mov'),
            array_column($cobros, 'monto'),
            $dias($desde, -ConciliacionCobros::DIAS_ANTES), $dias($hasta, ConciliacionCobros::DIAS_DESPUES),
            $dias($desde, -ConciliacionCobros::DIAS_IMPORTE), $dias($hasta, ConciliacionCobros::DIAS_IMPORTE)
        );
    }

    /**
     * Cruce de esos cobros contra la bolsa sin los movimientos que ya ocupa (ocupa = 1) algún grupo activo
     * de cualquier mes, salvo los grupos de $excluirGrupos (los que se van a rehacer).
     */
    private function conciliationCruce(ConciliacionVentaModel $model, ConciliacionCobrosGuardadoModel $guardado, array $cobros, string $desde, string $hasta, array $excluirGrupos = []) : array {
        $depositos = $this->conciliationDepositos($model, $cobros, $desde, $hasta);
        $ocupados = $guardado->movimientosOcupadosEntre(array_map(fn($d) => (int)$d['id'], $depositos), $excluirGrupos);
        if ($ocupados) $depositos = array_values(array_filter($depositos, fn($d) => !isset($ocupados[(int)$d['id']])));
        return ConciliacionCobros::conciliar($cobros, $depositos);
    }

    /**
     * Dentro del candado (conciliationTransaccion): guarda solo los grupos cuyos cobros siguen sin grupo y cuyos movimientos
     * (ocupa = 1) siguen libres, releídos sin NOLOCK. Devuelve cuántos guardó.
     */
    private function conciliationGuardarLibres(ConciliacionCobrosGuardadoModel $guardado, array $grupos, string $mes) : int {
        if (!$grupos) return 0;
        $libres = ConciliacionCobrosGuardado::gruposLibres(
            $grupos,
            $guardado->gruposActivos($mes),
            $guardado->movimientosOcupadosEntre(array_keys(ConciliacionCobrosGuardado::movimientosOcupados($grupos)))
        );
        if ($libres) $guardado->guardarGrupos($libres, $mes, 'sistema');
        return count($libres);
    }

    /**
     * Corre $fn en una transacción con el candado global de la conciliación de cobros (bloquear): un grupo
     * de un mes puede ocupar un depósito de otro, así que todos los que escriben se forman en el mismo.
     * $meses ya no cambia el candado (se deja la firma). Commit si regresa true, rollBack si regresa false o lanza.
     */
    private function conciliationTransaccion(ConciliacionCobrosGuardadoModel $guardado, string|array $meses, callable $fn) : bool {
        $guardado->sql->beginTransaction();
        try {
            $guardado->bloquear();
            $ok = (bool)$fn();
            if ($ok) $guardado->sql->commit();
            else $guardado->sql->rollBack();
            return $ok;
        } catch (Throwable $e) {
            $guardado->sql->rollBack();
            throw $e;
        }
    }

    /** Correo del usuario en sesión (o 'sistema'). */
    private function conciliationUsuario() : string {
        $correo = trim((string)($_SESSION['tg_user']['Correo'] ?? ''));
        return $correo !== '' ? $correo : 'sistema';
    }

    /** POST (cuentas[]): movimientos del mes de las cuentas que recibieron cobros. */
    public function conciliation_bank() : void {
        [, , $desde, $hasta] = $this->conciliationRange();
        $cuentas = array_slice(array_map('strval', (array)($_POST['cuentas'] ?? [])), 0, 50);
        $data = array_map(fn($r) => [
            'id'          => (int)$r['id'],
            'banco'       => $r['banco'],
            'cuenta'      => $r['cuenta'],
            'fecha'       => $r['fecha'],
            'fecha_operacion' => $r['fecha_operacion'] ?? '',
            'secuencia'   => $r['secuencia'],
            'descripcion' => trim((string)$r['descripcion']),
            'referencia'  => trim((string)$r['referencia']),
            'abono'       => round((float)$r['abono'], 2),
            'cargo'       => round((float)$r['cargo'], 2),
            'saldo'       => $r['saldo'] === null ? null : round((float)$r['saldo'], 2),
            'contraparte' => trim((string)$r['nombre_contraparte']),
            'rfc'         => trim((string)$r['rfc_contraparte']),
            'detalle'     => trim((string)$r['detalle']),
        ], (new ConciliacionVentaModel)->movimientos_banco($desde, $hasta, $cuentas));
        json_output(['data' => $data]);
    }

    /** POST: el mismo "Resumen por cliente" de Clientes > Consumos Crédito (hoja Venta aplicativo). */
    public function conciliation_app_sales() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        json_output(['data' => (new ConciliacionVentaModel)->consumos_por_cliente($from, $until, $this->conciliationEmpresa())]);
    }

    /** POST: despachos de crédito de clientes de consumo propio y bonificaciones (hoja Consumos propios). */
    public function conciliation_own_consumption() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        $rows = $this->clientesModel->get_dispatches_by_client($from, $until, 3, 0, $this->conciliationEmpresa(), 'solo');
        json_output(['data' => $rows ?: []]);
    }

    /**
     * Ingresos > Conciliación débito (prepago): venta a clientes de débito vs facturación de consumos (Serie E).
     * Permiso 14 (routes/income.php). Diseño: docs/superpowers/specs/2026-11-08-conciliacion-debito-design.md
     */
    public function conciliation_debit() : void {
        echo $this->twig->render($this->route . 'conciliation_debit.html', [
            'mes'      => date('Y-m', strtotime('first day of last month')),
            'empresas' => $this->clientesModel->get_station_companies(),
        ]);
    }

    /** POST: una fila por cliente de débito con consumos, cortes y lo facturado en Serie E por periodo. */
    public function conciliation_debit_sales() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        $empresa = $this->conciliationEmpresa();
        $consumos = $this->clientesModel->get_dispatches_summary_by_client($from, $until, 4, 0, $empresa, 'incluir') ?: [];
        json_output(['data' => ConciliacionDebito::ventaPorCliente($consumos, $this->conciliationDebitFacturas())]);
    }

    /** POST: el mismo "Resumen por cliente" de Clientes > Consumos Débito. */
    public function conciliation_debit_consumption() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        json_output(['data' => $this->clientesModel->get_dispatches_summary_by_client($from, $until, 4, 0, $this->conciliationEmpresa(), 'incluir') ?: []]);
    }

    /** POST: despachos de débito de clientes de consumo propio y bonificaciones. */
    public function conciliation_debit_own() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        json_output(['data' => $this->clientesModel->get_dispatches_by_client($from, $until, 4, 0, $this->conciliationEmpresa(), 'solo') ?: []]);
    }

    /** POST: facturas Serie E del mes (y las del mes siguiente que son de consumos del mes), una fila por factura con su Periodo. */
    public function conciliation_debit_invoices() : void {
        set_time_limit(300);
        $subopes = [44 => 'Facturación Consumos', 18 => 'Facturación Débito Tarjetas'];
        $data = [];
        foreach ($this->conciliationDebitFacturas() as $r) {
            $data[] = [
                'factura'    => get_invoice_series((int)$r['nro']),
                'fecha'      => $r['fecha'],
                'codcli'     => (int)$r['codcli'],
                'cliente'    => trim((string)$r['cliente']),
                'tipo'       => $subopes[(int)$r['subope']] ?? ('Subope ' . (int)$r['subope']),
                'total'      => round((float)$r['total'], 2),
                'cfdi'       => (int)$r['cancelada'] === 1 ? 'Cancelada' : (trim((string)$r['satuid']) === '' ? 'Sin timbrar' : 'Timbrada'),
                'periodo'    => $r['periodo'],
                'uuid'       => $r['satuid'] ?? '',
                'referencia' => $this->txtrefTexto((string)$r['txtref']),
            ];
        }
        json_output(['data' => $data]);
    }

    /** POST: despachos de débito del mes sin factura (nrofac = 0). */
    public function conciliation_debit_pending() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        $data = [];
        foreach ((new ConciliacionDebitoModel)->despachos_pendientes($from, $until, $this->conciliationEmpresa()) as $r) {
            $hora = str_pad((string)$r['hratrn'], 4, '0', STR_PAD_LEFT);
            $data[] = [
                'fecha'     => $r['fecha'],
                'hora'      => substr($hora, 0, 2) . ':' . substr($hora, 2, 2),
                'nrotrn'    => $r['nrotrn'],
                'estacion'  => trim((string)$r['estacion']),
                'producto'  => trim((string)$r['producto']),
                'litros'    => round((float)$r['litros'], 3),
                'monto'     => round((float)$r['monto'], 2),
                'codcli'    => (int)$r['codcli'],
                'cliente'   => trim((string)$r['cliente']),
                'clase'     => ConciliacionDebito::clasePorCategoria((string)$r['categoria']),
                'categoria' => trim((string)$r['categoria']),
            ];
        }
        json_output(['data' => $data]);
    }

    /**
     * POST: facturas de anticipo vigentes del mes con el cobro aplicado y su estatus (Con cobro / Sin cobro), más las canceladas
     * (estatus Cancelada, sin importe: ya no conservan líneas). `partidas` = card B del Resumen (ConciliacionDebito::partidasAnticipos).
     */
    public function conciliation_debit_anticipos() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        $empresa = $this->conciliationEmpresa();
        $model = new ConciliacionDebitoModel;
        $data = [];
        foreach ($model->anticipos($from, $until, $empresa) as $r) {
            $data[] = [
                'factura'        => get_invoice_series((int)$r['Factura']),
                'nro'            => (int)$r['Factura'],
                'fecha'          => $r['Fecha'],
                'codcli'         => (int)$r['codcli'],
                'cliente'        => trim((string)$r['Cliente']),
                'estacion'       => trim((string)$r['Estacion']),
                'razon_social'   => $r['RazonSocial'],
                'subtotal'       => round((float)$r['Subtotal'], 2),
                'iva'            => round((float)$r['IVA'], 2),
                'total'          => round((float)$r['Total'], 2),
                'cobro_aplicado' => $r['cobro_aplicado'],
                'estatus'        => $r['estatus'],
                'cobro_posterior' => $r['cobro_posterior'] ?? '',
            ];
        }
        $vigentes = $data;
        $canceladas = $model->anticipos_cancelados($from, $until, $empresa);
        foreach ($canceladas as $r) {
            $data[] = [
                'factura' => get_invoice_series((int)$r['nro']), 'nro' => (int)$r['nro'], 'fecha' => $r['fecha'],
                'codcli' => (int)$r['codcli'], 'cliente' => trim((string)$r['cliente']), 'estacion' => '', 'razon_social' => '',
                'subtotal' => null, 'iva' => null, 'total' => null, 'cobro_aplicado' => null, 'estatus' => 'Cancelada', 'cobro_posterior' => '',
            ];
        }
        usort($data, fn($a, $b) => [$a['fecha'], $a['nro']] <=> [$b['fecha'], $b['nro']]);
        $cobros = $model->cobros_prepago($from, $until, $empresa);
        $porFactura = ConciliacionDebito::cobrosPorFactura($cobros, array_column($vigentes, 'nro'));
        $partidas = ConciliacionDebito::partidasAnticipos(
            array_map(fn($a) => ['Factura' => $a['nro'], 'Total' => $a['total'], 'cobro_aplicado' => $a['cobro_aplicado'], 'estatus' => $a['estatus']], $vigentes),
            $porFactura, count($canceladas), array_sum(array_column($cobros, 'monto'))
        );
        json_output(['data' => $data, 'partidas' => $partidas]);
    }

    /** POST: monto anticipado por cliente en el mes y su saldo actual (Clientes.debsdo). */
    public function conciliation_debit_anticipos_clients() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        json_output(['data' => (new ConciliacionDebitoModel)->anticipos_clientes($from, $until, $this->conciliationEmpresa())]);
    }

    /**
     * POST: cobros prepago del mes, una fila por factura que pagan (DocumentosA / Referencia) y si esa factura
     * es un anticipo del mes (Sí | No | Sin factura en referencia).
     */
    public function conciliation_debit_payment_invoices() : void {
        set_time_limit(300);
        [$from, $until] = $this->conciliationRange();
        $empresa = $this->conciliationEmpresa();
        $model = new ConciliacionDebitoModel;
        $nros = array_map(fn($a) => (int)$a['Factura'], $model->anticipos($from, $until, $empresa));
        $data = [];
        foreach (ConciliacionDebito::cobrosPorFactura($model->cobros_prepago($from, $until, $empresa), $nros) as $r) {
            $data[] = [
                'cobro'               => $r['cobro'],
                'fecha'               => $r['fecha'],
                'codcli'              => $r['codcli'],
                'cliente'             => $r['cliente'],
                'monto_cobro'         => $r['monto'],
                'factura'             => $r['nro_factura'] === null ? '' : get_invoice_series($r['nro_factura']),
                'importe'             => $r['importe'],
                'existe_en_anticipos' => $r['existe_en_anticipos'],
            ];
        }
        json_output(['data' => $data]);
    }

    /**
     * POST: cobros prepago (subope 19) del mes con el depósito de 2791 / 0956 que les corresponde. Misma forma de fila que
     * conciliation_payments (crédito) y estatus extra Efectivo, Depositado en mes anterior, Consumo propio, No localizado
     * (ConciliacionDebito::estatusCruce). El cruce corre con todos los cobros y luego se filtra la razón social.
     * El cálculo vive en ConciliacionDebitoModel::cruce_prepago (lo usa también tools/conciliacion_debito_validar.php).
     */
    public function conciliation_debit_payments() : void {
        set_time_limit(300);
        [$from, $until, $desde, $hasta] = $this->conciliationRange();
        $empresa = $this->conciliationEmpresa();
        $data = [];
        foreach ((new ConciliacionDebitoModel)->cruce_prepago($from, $until, $desde, $hasta) as $r) {
            $emp = $r['empresa'] === null ? -1 : (int)$r['empresa'];
            if ($empresa !== 0 && $emp !== $empresa) continue;
            $tags = $this->txtrefTags((string)$r['txtref']);
            $facturas = [];
            foreach (array_filter(explode(',', (string)$r['facturas'])) as $f) {
                [$nro, $mto] = array_pad(explode(':', $f), 2, 0);
                $facturas[] = get_invoice_series((int)$nro) . ' ($' . number_format((float)$mto, 2) . ')';
            }
            $data[] = [
                'estacion'        => trim((string)$r['estacion']),
                'cobro'           => (int)$r['nro'],
                'fecha'           => $r['fecha'],
                'codcli'          => $r['codopr'],
                'cliente'         => $r['cliente'] ?? '',
                'tipo'            => trim((string)$r['tipo']),
                'forma_pago'      => self::CONCILIATION_FORMAS_PAGO[$tags['M'] ?? ''] ?? ($tags['M'] ?? ''),
                'ordenante'       => trim($tags['B'] ?? ''),
                'banco_ordenante' => self::CONCILIATION_BANCOS[$tags['K'] ?? ''] ?? ($tags['K'] ?? ''),
                'monto'           => $r['monto'],
                'mov'             => $r['mov'],
                'facturas'        => implode(', ', $facturas),
                'estatus'         => $r['estatus'],
                'cobros_mov'      => $r['cobros_mov'],
                'monto_mov'       => $r['monto_mov'],
                'deposito_id'     => $r['deposito_id'],
                'banco'           => $r['banco'] ?? '',
                'cuenta'          => $r['cuenta'] ?? '',
                'fecha_banco'     => $r['fecha_banco'] ?? '',
                'secuencia_banco' => $r['secuencia_banco'],
                'abono'           => $r['abono'] === null ? null : round((float)$r['abono'], 2),
                'diferencia'      => $r['diferencia'],
                'candidatos'      => $r['candidatos'],
                'contraparte'     => trim((string)$r['contraparte']),
                'rfc_contraparte' => trim((string)$r['rfc_contraparte']),
                'detalle_banco'   => trim((string)$r['detalle_banco']),
                'uuid'            => $r['satuid'] ?? '',
                'referencia'      => $this->txtrefTexto((string)$r['txtref']),
            ];
        }
        json_output(['data' => $data]);
    }

    /**
     * POST (cuenta = 0186932791 | 0601500956): movimientos del mes de esa cuenta con su clasificación (Cobro prepago, Cobro crédito,
     * Traspaso entre cuentas, Retiro, No identificado). Prepago = depósitos ligados por el cruce de débito; crédito = por el de crédito.
     */
    public function conciliation_debit_bank() : void {
        set_time_limit(300);
        [$from, $until, $desde, $hasta] = $this->conciliationRange();
        $cuenta = (string)($_POST['cuenta'] ?? '');
        if (!in_array($cuenta, ConciliacionDebitoModel::CUENTAS_DEBITO, true)) {
            json_output(['data' => [], 'error' => 'Cuenta no válida']);
            return;
        }
        json_output(['data' => (new ConciliacionDebitoModel)->movimientos_clasificados($from, $until, $desde, $hasta, $cuenta)]);
    }

    /** Facturas Serie E del mes del POST ya clasificadas por periodo (descarta las que no son del mes; ver ConciliacionDebito::clasificarFacturas). */
    private function conciliationDebitFacturas() : array {
        [$from, $until, $desde] = $this->conciliationRange();
        $facturas = (new ConciliacionDebitoModel)->facturas_serie_e($from, $until, $this->conciliationEmpresa());
        return ConciliacionDebito::clasificarFacturas($facturas, substr($desde, 0, 7));
    }

    /** Forma de pago SAT (@M: del cobro). */
    private const CONCILIATION_FORMAS_PAGO = [
        '01' => 'Efectivo', '02' => 'Cheque', '03' => 'Transferencia', '04' => 'Tarjeta de crédito', '28' => 'Tarjeta de débito',
    ];
    /** Banco del ordenante (@K: del cobro), clave SPEI. */
    private const CONCILIATION_BANCOS = [
        '002' => 'BANAMEX', '012' => 'BBVA', '014' => 'SANTANDER', '021' => 'HSBC', '030' => 'BAJIO', '036' => 'INBURSA',
        '044' => 'SCOTIABANK', '058' => 'BANREGIO', '062' => 'AFIRME', '072' => 'BANORTE', '127' => 'AZTECA', '137' => 'BANCOPPEL',
    ];

    /** Mes del POST ('Y-m') → [desde int, hasta int, desde 'Y-m-d', hasta 'Y-m-d']. */
    private function conciliationRange() : array {
        $mes = preg_match('/^\d{4}-\d{2}$/', $_POST['mes'] ?? '') ? $_POST['mes'] : date('Y-m', strtotime('first day of last month'));
        $desde = $mes . '-01';
        $hasta = date('Y-m-t', strtotime($desde));
        return [dateToInt($desde), dateToInt($hasta), $desde, $hasta];
    }

    /** ControlGas guarda el turno como 11, 21, 31, 41: el turno real es el primer dígito (1, 2, 3, 4). */
    private function conciliationTurno(mixed $nrotur) : string {
        return $nrotur === null || $nrotur === '' ? '' : substr((string)(int)$nrotur, 0, 1);
    }

    /** Razón social del POST: 0 = todas, -1 = sin razón social, >0 = SG12.Empresas.cod. */
    private function conciliationEmpresa() : int {
        return (int)($_POST['empresa'] ?? 0);
    }

    /** Etiquetas "@X:valor" del txtref de ControlGas (B ordenante, N nota, M forma de pago, K banco…). */
    private function txtrefTags(string $txtref) : array {
        $tags = [];
        foreach (explode('@', $txtref) as $parte) {
            if (strlen($parte) >= 2 && $parte[1] === ':') $tags[$parte[0]] = trim(substr($parte, 2));
        }
        return $tags;
    }

    /** Texto legible del txtref: la nota (@N:) sin las demás etiquetas. */
    private function txtrefTexto(string $txtref) : string {
        $tags = $this->txtrefTags($txtref);
        return $tags['N'] ?? trim($txtref, "@ \r\n");
    }

// === Dentro de class Income ===

// Reemplaza/Agrega este método
// Reemplaza este método dentro de class Income
public function balance_age_send_mail(){
    if (!preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
        return json_output(['status'=>'error','message'=>'Método no permitido']);
    }

    // POST
    $sentTo   = $_POST['sentTo']   ?? '';
    $subject  = $_POST['subject']  ?? 'Balance por Cliente/Estación';
    $filename = $_POST['filename'] ?? '';
    $file_b64 = $_POST['file_b64'] ?? '';  // Excel en base64 (opcional)
    $cta      = (int)($_POST['cta'] ?? 0);
    $gas      = (int)($_POST['gas'] ?? 0);

    // NUEVO: mensaje opcional del formulario
    $body     = (string)($_POST['body'] ?? ' ');

    // Normaliza y valida correos (acepta ; o ,) y restringe a @totalgas.com
    $rawList = str_replace(',', ';', (string)$sentTo);
    $to = array_values(array_unique(array_filter(
        array_map('trim', explode(';', $rawList)),
        function($e){ return $e && filter_var($e, FILTER_VALIDATE_EMAIL) && preg_match('/@totalgas\.com$/i', $e); }
    )));
    if (!$to) return json_output(['status'=>'error','message'=>'Ingrese al menos un correo @totalgas.com válido.']);

    // Mensaje dinámico fin de mes (sin cambios)
    $fechaActual   = new DateTime();
    $diaActual     = (int)$fechaActual->format('d');
    $ultimoDiaMes  = (int)$fechaActual->format('t');

    // Envío (con o sin adjunto)
    $from = 'totalgasdesarrollo@gmail.com';
    $ok   = false;
    $tmp  = null;

    // Si viene un dataURL, quítale el prefijo
    if (!empty($file_b64) && strpos($file_b64, 'base64,') !== false) {
        $file_b64 = explode('base64,', $file_b64, 2)[1] ?? $file_b64;
    }

    if (!empty($file_b64) && !empty($filename)) {
        $safeName = preg_replace('/[^\w\.\-]+/', '_', $filename);
        $tmp = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $safeName;
        $bytes = @file_put_contents($tmp, base64_decode($file_b64, true));
        if ($bytes === false) {
            return json_output(['status'=>'error','message'=>'No se pudo procesar el archivo adjunto.']);
        }

        // Captura la salida del PHPMailer para depurar sin romper el JSON
        ob_start();
        $ok = @send_mail_with_fallback($subject, $body, $to, $from, $tmp);
        $mailerOut = trim(ob_get_clean());

        @unlink($tmp);
    } else {
        ob_start();
        $ok = @send_mail_with_fallback($subject, $body, $to, $from);
        $mailerOut = trim(ob_get_clean());
    }

    if ($ok) {
        return json_output([
            'status'  => 'success',
            'message' => !empty($filename) ? 'Correo enviado correctamente con adjunto.' : 'Correo enviado correctamente.'
        ]);
    }

    // Error controlado (HTTP 200, pero con status=error)
    return json_output([
        'status'  => 'error',
        'message' => 'No se pudo enviar el correo.',
        'mailer'  => $mailerOut
    ]);
}

/**
 * Construye una tabla HTML compacta para el TAB "Totales"
 */




public function balance_age()
{
    // Catálogo de cuentas
    $cuentas = [
        101032000 => '101032000 - Facturas x cobrar',
        101032001 => '101032001 - Facturas X Cobrar Administrativas',
        101032004 => '101032004 - Facturas X Cobrar Arrendamiento',
    ];

    // === Filtrar gasolineras permitidas ===
    $permitidas = [2, 24, 26, 29, 31];

    // Lee todas y filtra por los códigos permitidos
    $gas_all = $this->clientesModel->get_gasolineras(); // [['cod'=>..,'den'=>..],...]
    $gasolineras = array_values(array_filter($gas_all, function ($g) use ($permitidas) {
        return in_array((int)$g['cod'], $permitidas, true);
    }));

    // Lee filtros SIN default (para no disparar consulta)
    $cta_sel = isset($_REQUEST['cta']) ? (int)$_REQUEST['cta'] : null;
    $gas_sel = isset($_REQUEST['gas']) ? (int)$_REQUEST['gas'] : null;

    // ¿El usuario ya dio "Consultar"?
    $submitted = ($cta_sel !== null && $gas_sel !== null);

    $rows     = [];
    $rows_det = [];   // <<-- NUEVO (para la pestaña Facturas)

    if ($submitted) {
        // Valida selección contra catálogos ya filtrados
        $validCta = array_key_exists($cta_sel, $cuentas);
        $validGas = in_array(
            $gas_sel,
            array_map('intval', array_column($gasolineras, 'cod')),
            true
        );

        if ($validCta && $validGas) {
            $rows     = $this->clientesModel->get_balance_age($cta_sel, $gas_sel) ?: [];
            $rows_det = $this->clientesModel->get_balance_age_detalle($cta_sel, $gas_sel) ?: []; // <<-- NUEVO
        } else {
            $submitted = false;
        }
    }

    $user_email = $_SESSION['tg_user']['Correo'] ?? '';

    echo $this->twig->render($this->route . 'balance_age.html', [
        'rows'        => $rows,
        'rows_det'    => $rows_det,     // <<-- NUEVO
        'cuentas'     => $cuentas,
        'gasolineras' => $gasolineras,
        'cta_sel'     => $cta_sel,
        'gas_sel'     => $gas_sel,
        'submitted'   => $submitted,
        'user_email'  => $user_email,  
    ]);
}



    public function cash_sales_table() {
        $data = [];
        $from = dateToInt($_POST['fromDate']);   // Asume que es un entero tipo fecha (e.g. 45747)
        $until = dateToInt($_POST['untilDate']);
        if ($ventas = $this->ingresosModel->get_cash_sales($from, $until, $_POST['codgas'])) {
            foreach ($ventas as $venta) {
                $data[] = array(
                    'CodigoGasolinera'   => $venta['CodigoGasolinera'],
                    'Fecha'              => $venta['Fecha'],
                    'Gasolinera'           => $venta['Gasolinera'],
                    'Turno'              => $venta['Turno'],
                    'Mn'                 => round($venta['Mn'], 2),
                    'Dolares'            => round($venta['Dolares'], 2),
                    'Dolares2'            => round($venta['Dolares2'], 2),
                    'Morralla'           => round($venta['Morralla'], 2),
                    'Cheques'             => round($venta['Cheques'], 2),
                    'INTERL - Efectivo'  => round($venta['INTERL - Efectivo'], 2),
                );
            }
        }
     
        json_output(array("data" => $data));
    }

    public function clients_debit_table() {
        $data = [];
        if ($clients = $this->clientesModel->get_clients_debit($_POST['status'])) {
            foreach ($clients as $client) {
                $data[] = array(
                    'cod'    => $client['cod'],
                    'den'    => $client['den'],
                    'status' => $client['status'],
                    'dom'    => $client['dom'],
                    'rfc'    => $client['rfc'],
                    'debsdo' => $client['debsdo'],
                );
            }
        }
        json_output(array("data" => $data));
    }

    /** Tab "Vehículos Crédito" de /income/clients-credit/: límites de litros y saldos por vehículo. */
    public function clients_credit_vehicles() : void {
        $codcli = (int)($_POST['codcli'] ?? 0);
        $data = $codcli > 0 ? ($this->vehiclesModel->getCreditVehiclesByClient($codcli) ?: []) : [];
        json_output(['data' => $data]);
    }

    public function client_vehicles_balance() : void {
        set_time_limit(300);
        ini_set('max_execution_time', 300);
        $data = [];
        $codcli = (int)($_POST['codcli'] ?? 0);

        // ligero=1 (modal "Vehículos y saldo"): solo tarjeta, vehículo y saldo, sin última carga/consumo
        if (!empty($_POST['ligero']) && $codcli > 0) {
            json_output(['data' => $this->vehiclesModel->getVehiclesByClient($codcli) ?: []]);
            return;
        }

        if ($vehicles = $this->vehiclesModel->getVehiclesBalanceByClient($codcli)) {
            foreach ($vehicles as $v) {
                $data[] = [
                    'codcli'       => $v['codcli'],
                    'tar'          => $v['tar'],
                    'den'          => $v['den'],
                    'debsdo'       => $v['debsdo'],
                    'cliente'      => $v['cliente'],
                    'debglo'       => $v['debglo'],
                    'saldo_global'        => $v['saldo_global'],
                    'ultima_carga'        => $v['ultima_carga'],
                    'ultima_carga_serie'  => $v['ultima_carga_serie'],
                    'ultima_carga_folio'  => $v['ultima_carga_folio'],
                    'ultimo_consumo'      => $v['ultimo_consumo'],
                    'ultimo_consumo_serie'=> $v['ultimo_consumo_serie'],
                    'ultimo_consumo_folio'=> $v['ultimo_consumo_folio'],
                ];
            }
        }
        json_output(["data" => $data]);
    }

    public function debit_dashboard_table() : void {
        json_output([
            'saldo_global_negativo' => $this->clientesModel->get_debit_negative_global_balance() ?: [],
            'vehiculos_negativos'   => $this->clientesModel->get_debit_negative_vehicle_balance() ?: [],
            'ultima_carga'          => $this->clientesModel->get_debit_last_topup() ?: [],
            'factura_global_mal_ligada' => $this->vehiclesModel->getClientsWithMisroutedGlobalInvoice() ?: [],
        ]);
    }

    public function clients_credit_table() : void {
        $data = [];
        if ($clients = $this->clientesModel->get_clients_credit($_POST['status'] ?? 0)) {
            foreach ($clients as $client) {
                $data[] = [
                    'cod'     => $client['cod'],
                    'den'     => $client['den'],
                    'status'  => $client['status'],
                    'dom'     => $client['dom'],
                    'rfc'     => $client['rfc'],
                    'cresdo'  => $client['cresdo'],
                    'mtoasg'  => $client['mtoasg'],
                    'cndpag'  => $client['cndpag'],
                ];
            }
        }
        json_output(["data" => $data]);
    }

    public function clients_list() : void {
        $rows = $this->clientesModel->search_credit_and_debits_clients();
        json_output($rows ?: []);
    }

    public function clients_dispatches_table() : void {
        $from   = $this->createDateTime($_POST['from']  ?? date('Y-m-d', strtotime('-30 days')));
        $until  = $this->createDateTime($_POST['until'] ?? date('Y-m-d'));
        $tipval = (int)($_POST['tipval']  ?? 4);
        $codcli = (int)($_POST['codcli']  ?? 0);
        $empresa = (int)($_POST['empresa'] ?? 0);
        $propio = $this->consumoPropioParam();

        $data = [];
        if ($rows = $this->clientesModel->get_dispatches_by_client(
            dateToInt($from->format('Y-m-d')),
            dateToInt($until->format('Y-m-d')),
            $tipval,
            $codcli,
            $empresa,
            $propio
        )) {
            foreach ($rows as $r) {
                $data[] = [
                    'Cliente'  => $r['Cliente'],
                    'codcli'   => $r['codcli'],
                    'Fecha'    => $r['Fecha'],
                    'hratrn'   => $r['hratrn'],
                    'Turno'    => $this->conciliationTurno($r['nrotur']),
                    'FechaCorte' => $r['FechaCorte'],
                    'nrotrn'   => $r['nrotrn'],
                    'Litros'   => $r['Litros'],
                    'Monto'    => $r['Monto'],
                    'Estacion' => $r['Estacion'],
                    'RazonSocial' => $r['RazonSocial'],
                    'producto' => $r['producto'],
                    'Categoria' => $r['Categoria'],
                    'nroveh'   => $r['nroveh'],
                    'Vehiculo' => $r['Vehiculo'],
                    'Tarjeta'  => $r['Tarjeta'],
                ];
            }
        }
        json_output(["data" => $data]);
    }

    /** Consumos sumados por cliente. POST /income/clients_dispatches_by_client (tipval 4=débito/3=crédito, codcli=0 → todos, empresa=0 → todas). */
    public function clients_dispatches_by_client() : void {
        $from    = $this->createDateTime($_POST['from']  ?? date('Y-m-01'));
        $until   = $this->createDateTime($_POST['until'] ?? date('Y-m-d'));
        $tipval  = (int)($_POST['tipval']  ?? 4) === 3 ? 3 : 4;
        $codcli  = (int)($_POST['codcli']  ?? 0);
        $empresa = (int)($_POST['empresa'] ?? 0);

        $rows = $this->clientesModel->get_dispatches_summary_by_client(
            dateToInt($from->format('Y-m-d')),
            dateToInt($until->format('Y-m-d')),
            $tipval,
            $codcli,
            $empresa,
            $this->consumoPropioParam()
        );
        json_output(['data' => $rows ?: []]);
    }

    /** Catálogo de consumo propio (débito y crédito). POST /income/consumo_propio_list */
    public function consumo_propio_list() : void {
        json_output(['data' => $this->clientesModel->get_consumo_propio_list() ?: []]);
    }

    /** Buscador de clientes por clasificar. POST /income/consumo_propio_search (q = nombre o código). */
    public function consumo_propio_search() : void {
        $q = trim((string)($_POST['q'] ?? ''));
        if (mb_strlen($q) < 2) json_output(['data' => []]);
        json_output(['data' => $this->clientesModel->search_consumo_propio_candidates($q) ?: []]);
    }

    /** Clasifica un cliente. POST /income/consumo_propio_save (codcli, categoria). */
    public function consumo_propio_save() : void {
        $codcli    = (int)($_POST['codcli'] ?? 0);
        $categoria = trim((string)($_POST['categoria'] ?? ''));
        if ($codcli <= 0 || $categoria === '' || mb_strlen($categoria) > 60) {
            json_output(['status' => 'error', 'message' => 'Cliente y categoría (máx. 60 caracteres) son obligatorios.']);
        }
        $ok = $this->clientesModel->save_consumo_propio($codcli, $categoria);
        json_output($ok ? ['status' => 'ok'] : ['status' => 'error', 'message' => 'No se pudo clasificar (¿es cliente débito/crédito?).']);
    }

    /** Quita la clasificación. POST /income/consumo_propio_remove (codcli). */
    public function consumo_propio_remove() : void {
        $codcli = (int)($_POST['codcli'] ?? 0);
        $ok = $codcli > 0 && $this->clientesModel->remove_consumo_propio($codcli);
        json_output($ok ? ['status' => 'ok'] : ['status' => 'error', 'message' => 'No se pudo quitar la clasificación.']);
    }

    /** Filtro de consumo propio (TG.dbo.clientes_consumo_propio): incluir (default) | excluir | solo. */
    private function consumoPropioParam() : string {
        $propio = $_POST['propio'] ?? 'incluir';
        return in_array($propio, ['incluir', 'excluir', 'solo'], true) ? $propio : 'incluir';
    }

    /** Cortes donde despachos ≠ ValesR para un cliente. POST /income/clients_cortes_diff (tipval 4=débito/3=crédito). */
    public function clients_cortes_diff() : void {
        $from    = $this->createDateTime($_POST['from']  ?? date('Y-m-01'));
        $until   = $this->createDateTime($_POST['until'] ?? date('Y-m-d'));
        $tipval  = (int)($_POST['tipval']  ?? 4) === 3 ? 3 : 4;
        $codcli  = (int)($_POST['codcli']  ?? 0);
        $empresa = (int)($_POST['empresa'] ?? 0);

        if ($codcli <= 0) {
            json_output(['data' => []]);
            return;
        }
        $rows = $this->clientesModel->get_cortes_diff_by_client(
            dateToInt($from->format('Y-m-d')),
            dateToInt($until->format('Y-m-d')),
            $tipval,
            $codcli,
            $empresa
        );
        json_output(['data' => $rows ?: []]);
    }

    public function client_anticipos_table() : void {
        $codcli = (int)($_POST['codcli'] ?? 0);
        $from   = $this->createDateTime($_POST['from']  ?? date('Y-01-01'));
        $until  = $this->createDateTime($_POST['until'] ?? date('Y-m-d'));

        if ($codcli <= 0) {
            json_output(['data' => []]);
            return;
        }

        $rows = $this->clientesModel->get_client_anticipos(
            dateToInt($from->format('Y-m-d')),
            dateToInt($until->format('Y-m-d')),
            $codcli
        );
        json_output(['data' => $rows ?: []]);
    }

    /** Reporte de anticipos de clientes débito. POST /income/debit_anticipos_table (codcli=0 → todos). */
    public function debit_anticipos_table() : void {
        $codcli = (int)($_POST['codcli'] ?? 0);
        $from   = $this->createDateTime($_POST['from']  ?? date('Y-m-01'));
        $until  = $this->createDateTime($_POST['until'] ?? date('Y-m-d'));

        $rows = $this->clientesModel->get_debit_anticipos_report(
            dateToInt($from->format('Y-m-d')),
            dateToInt($until->format('Y-m-d')),
            $codcli,
            (int)($_POST['empresa'] ?? 0)
        );
        json_output(['data' => $rows ?: []]);
    }

    public function client_overdue_table() : void {
        $codcli = (int)($_POST['codcli'] ?? 0);
        if ($codcli <= 0) {
            json_output(['data' => []]);
            return;
        }
        json_output(['data' => $this->clientesModel->get_client_overdue($codcli) ?: []]);
    }

    public function account_statement_table() : void {
        $tipo   = ($_POST['tipo'] ?? 'credit') === 'debit' ? 'debit' : 'credit';
        $codcli = (int)($_POST['codcli'] ?? 0);
        $from   = $this->createDateTime($_POST['from']  ?? date('Y-01-01'));
        $until  = $this->createDateTime($_POST['until'] ?? date('Y-m-d'));

        if ($codcli < 0 || !isset($_POST['codcli'])) {
            json_output(['data' => [], 'summary' => null]);
            return;
        }

        $fromInt  = dateToInt($from->format('Y-m-d'));
        $untilInt = dateToInt($until->format('Y-m-d'));

        // codcli = 0 → resumen de todos los clientes con movimientos en el periodo
        if ($codcli === 0) {
            $rows = ($tipo === 'debit')
                ? $this->clientesModel->get_account_summary_debit($fromInt, $untilInt)
                : $this->clientesModel->get_account_summary_credit($fromInt, $untilInt);
            json_output(['data' => $rows ?: [], 'summary' => null]);
            return;
        }

        if ($tipo === 'debit') {
            $ini  = $this->clientesModel->get_initial_balance_debit($fromInt, $codcli);
            $rows = $this->clientesModel->get_account_statement_debit($fromInt, $untilInt, $codcli) ?: [];
        } else {
            $ini  = $this->clientesModel->get_initial_balance_credit($fromInt, $codcli);
            $rows = $this->clientesModel->get_account_statement_credit($fromInt, $untilInt, $codcli) ?: [];
        }

        $saldo  = $ini ? (float)$ini['SaldoInicial'] : 0.0;
        $cargos = $abonos = $bonif = 0.0;
        $data   = [];
        foreach ($rows as $r) {
            $monto = (float)($r['Importe'] ?? $r['Monto']);
            $esCargo = ($tipo === 'debit')
                ? strpos($r['Movimiento'], 'CARGO') === 0
                : (int)($r['tipope'] ?? 0) === 3;
            // Débito: las bonificaciones (notas de crédito) suben el saldo pero no cuentan como anticipo
            if ($tipo === 'debit' && strpos($r['Movimiento'], 'BONIFICACION') === 0) { $bonif += $monto; }
            elseif ($esCargo) { $cargos += $monto; }
            else { $abonos += $monto; }
            $saldo += $monto;
            $r['SaldoCorrido'] = round($saldo, 2);
            unset($r['tipope']);
            $data[] = $r;
        }

        json_output([
            'data'    => $data,
            'summary' => [
                'cliente'       => $ini['Cliente'] ?? '',
                'saldo_inicial' => $ini ? round((float)$ini['SaldoInicial'], 2) : 0,
                'cargos'        => round($cargos, 2),
                'abonos'        => round($abonos, 2),
                'bonificaciones' => round($bonif, 2),
                'saldo_final'   => round($saldo, 2),
                'saldo_sistema' => $ini ? round((float)$ini['SaldoSistema'], 2) : 0,
            ],
        ]);
    }

    /**
     * ¿La petición viene del cron con token válido? Mismo patrón que
     * Merma::isCron() en _assets/controllers/merma.php.
     */
    private function isCronDebitSnapshot(): bool
    {
        $token = $_POST['cron_token'] ?? $_GET['cron_token'] ?? null;
        return defined('CRON_SECRET') && $token === CRON_SECRET;
    }

    /**
     * Genera el cierre de ayer de clientes débito (TG.dbo.debit_clients_cierre)
     * y crédito (TG.dbo.credit_clients_cierre). Solo ejecutable por CLI (Tarea
     * Programada) con cron_token válido — nunca por HTTP/sesión, para que
     * el token nunca viaje en una request ni quede en logs de IIS, y para
     * que ningún usuario autenticado dispare esta transacción de ~100s
     * desde el navegador. Ver cron/debit_snapshot_diario.php.
     */
    public function debit_snapshot_refresh(): void
    {
        set_time_limit(0);
        if (PHP_SAPI !== 'cli' || !$this->isCronDebitSnapshot()) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        // Foto v2: siempre el cierre de AYER (el cierre se reconstruye con la
        // lectura de esta mañana); los días que falten los recupera procesar().
        // La v1 (ClientesModel::refresh_debit_snapshot) ya no se llena.
        // Spec: docs/superpowers/specs/2026-11-11-debit-clients-cierre-diario-design.md
        $ayer = date('Y-m-d', strtotime('-1 day'));
        // Cada foto en su propio try y su propia transacción: si débito truena
        // (aunque sea antes de empezar, p. ej. sin conexión a TG) crédito igual corre.
        // Spec crédito: docs/superpowers/specs/2026-11-12-credit-clients-cierre-diario-design.md
        $correr = function (string $clase) use ($ayer): array {
            try {
                return (new $clase)->procesar($ayer);
            } catch (Throwable $e) {
                return ['success' => false, 'dias' => [], 'mensaje' => mb_substr($e->getMessage(), 0, 1000)];
            }
        };
        $debito  = $correr(DebitClientsCierreModel::class);
        $credito = $correr(CreditClientsCierreModel::class);
        $resumen = ['success' => $debito['success'] && $credito['success'], 'debito' => $debito, 'credito' => $credito];
        // Aviso por correo SOLO si algo falló o se saltaron días
        self::avisarFallaFoto($ayer, $resumen);
        if (PHP_SAPI === 'cli') {
            // Corrida por Task Scheduler: evita el warning "headers already
            // sent" de json_output() (ya hubo un echo previo) — mismo criterio
            // que Merma::sync_diario().
            echo json_encode($resumen) . PHP_EOL;
            exit($resumen['success'] ? 0 : 1);
        }
        json_output($resumen);
    }

    /**
     * Lee la foto vigente de clientes débito (sin recalcular). Tab "Estado
     * de Cuenta Foto" de /income/clients. POST /income/debit_snapshot_table
     */
    public function debit_snapshot_table(): void
    {
        // Foto v2 (TG.dbo.debit_clients_cierre): estado de cada cliente en el día pedido (default ayer)
        $fecha = $_POST['fecha'] ?? date('Y-m-d', strtotime('-1 day'));
        if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            json_output(['data' => [], 'fecha' => null, 'message' => 'Fecha inválida']);
            return;
        }
        $this->snapshot_table_output(new DebitClientsCierreModel, $fecha);
    }

    /**
     * Foto de clientes crédito (TG.dbo.credit_clients_cierre) en el día pedido
     * (default ayer). Tab "Estado de Cuenta Foto Crédito" de /income/clients.
     * POST /income/credit_snapshot_table
     */
    public function credit_snapshot_table(): void
    {
        $fecha = $_POST['fecha'] ?? date('Y-m-d', strtotime('-1 day'));
        if (!is_string($fecha) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            json_output(['data' => [], 'fecha' => null, 'message' => 'Fecha inválida']);
            return;
        }
        $this->snapshot_table_output(new CreditClientsCierreModel, $fecha);
    }

    /** Respuesta común de las dos fotos: filas del día + última corrida + aviso si no está procesado. */
    private function snapshot_table_output(DebitClientsCierreModel $model, string $fecha): void
    {
        $ultima = $model->ultimaCorridaOk();
        $salida = ['data' => $model->fotoDelDia($fecha), 'fecha' => $fecha, 'ultima_corrida' => $ultima];
        if (!$salida['data'] && !$model->diaProcesado($fecha)) {
            $salida['message'] = "El cierre del $fecha no está procesado (última corrida: " . ($ultima ?? 'ninguna') . ').';
        }
        json_output($salida);
    }

    /** A quién avisa la tarea de las fotos cuando falla. */
    const FOTO_ALERTA_CORREOS = ['alejandro.martinez@totalgas.com'];

    /**
     * Correo de aviso de la tarea sya_debit_snapshot_diario: solo si una foto
     * falló o se saltaron días (mensaje). Con $error (fatal de PHP capturado
     * en cron/debit_snapshot_diario.php) avisa aunque no haya resumen.
     * Nunca lanza: un fallo del correo no debe tumbar la corrida.
     */
    public static function avisarFallaFoto(string $dia, ?array $resumen, ?string $error = null): void
    {
        $partes = [];
        foreach (['debito' => 'Débito', 'credito' => 'Crédito'] as $k => $titulo) {
            $r = $resumen[$k] ?? null;
            if ($r === null || (($r['success'] ?? false) && empty($r['mensaje']))) {
                continue;
            }
            $estado = ($r['success'] ?? false) ? 'terminó con aviso' : 'FALLÓ';
            $dias = implode('', array_map(fn($d) => '<li>' . htmlspecialchars($d['fecha'] ?? '?') . ': '
                . (!empty($d['ok']) ? 'ok' : 'error — ' . htmlspecialchars((string)($d['mensaje'] ?? ''))) . '</li>', $r['dias'] ?? []));
            $partes[] = "<h3>Foto $titulo: $estado</h3>"
                . (!empty($r['mensaje']) ? '<p>' . htmlspecialchars((string)$r['mensaje']) . '</p>' : '')
                . ($dias ? "<ul>$dias</ul>" : '');
        }
        if ($error !== null) {
            $partes[] = '<h3>La tarea se detuvo con un error de PHP</h3><pre>' . htmlspecialchars($error) . '</pre>';
        }
        if (!$partes) {
            return;
        }
        $html = '<p>La tarea programada <b>sya_debit_snapshot_diario</b> (servidor 192.168.0.3) tuvo un problema '
              . 'con el cierre del <b>' . htmlspecialchars($dia) . '</b>.</p>' . implode('', $partes)
              . '<p>Bitácoras: TG.dbo.debit_clients_cierre_runs y credit_clients_cierre_runs. '
              . 'Log: C:\\inetpub\\wwwroot\\TG_PHP\\logs\\debit_snapshot_diario.log. '
              . 'Los días que falten se recuperan solos en la siguiente corrida (hasta 31).</p>';
        try {
            $err = null;
            if (!send_mail("⚠ Foto de clientes: falla en el cierre del $dia", $html, self::FOTO_ALERTA_CORREOS, MAIL_FROM, false, false, $err)) {
                error_log("avisarFallaFoto: no se pudo enviar el correo: $err");
            }
        } catch (Throwable $e) {
            error_log('avisarFallaFoto: ' . $e->getMessage());
        }
    }

    /**
     * Estado de cuenta (pestaña "Estado de cuenta" de /income/clients-debit/ y
     * -credit/): por cliente en un rango, solo con las fotos.
     * POST desde, hasta ('Y-m-d').
     */
    public function debit_statement(): void
    {
        $this->statement_output(new DebitClientsCierreModel);
    }

    public function credit_statement(): void
    {
        $this->statement_output(new CreditClientsCierreModel);
    }

    /** Día por día de un cliente en el rango. POST codcli, desde, hasta. */
    public function debit_statement_detail(): void
    {
        $this->statement_detail_output(new DebitClientsCierreModel);
    }

    public function credit_statement_detail(): void
    {
        $this->statement_detail_output(new CreditClientsCierreModel);
    }

    /**
     * Rango pedido acotado a lo que tiene fotos: desde >= primera corrida OK,
     * hasta <= última corrida OK. Regresa [desde, hasta, primera, ultima, aviso]
     * o null con fechas inválidas.
     */
    private function statement_rango(DebitClientsCierreModel $model): ?array
    {
        $ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
        $desde = $_POST['desde'] ?? null;
        $hasta = $_POST['hasta'] ?? null;
        if (!$ok($desde) || !$ok($hasta) || $desde > $hasta) {
            return null;
        }
        $primera = $model->primeraCorridaOk();
        $ultima  = $model->ultimaCorridaOk();
        $avisos = [];
        if ($primera !== null && $desde < $primera) {
            $avisos[] = "Hay fotos desde el $primera; se tomó ese día como inicio.";
            $desde = $primera;
        }
        if ($ultima !== null && $hasta > $ultima) {
            $avisos[] = "El último cierre procesado es el $ultima; se tomó como fin.";
            $hasta = $ultima;
        }
        return [$desde, max($desde, $hasta), $primera, $ultima, implode(' ', $avisos)];
    }

    private function statement_output(DebitClientsCierreModel $model): void
    {
        $rango = $this->statement_rango($model);
        if ($rango === null) {
            json_output(['data' => [], 'message' => 'Rango de fechas inválido']);
            return;
        }
        [$desde, $hasta, $primera, $ultima, $aviso] = $rango;
        json_output([
            'data'            => $ultima === null ? [] : $model->estadoCuenta($desde, $hasta),
            'desde'           => $desde,
            'hasta'           => $hasta,
            'primera_corrida' => $primera,
            'ultima_corrida'  => $ultima,
            'message'         => $ultima === null ? 'Todavía no hay fotos procesadas.' : $aviso,
        ]);
    }

    private function statement_detail_output(DebitClientsCierreModel $model): void
    {
        $codcli = filter_var($_POST['codcli'] ?? null, FILTER_VALIDATE_INT);
        $rango  = $this->statement_rango($model);
        if ($codcli === false || $rango === null) {
            json_output(['data' => [], 'message' => 'Cliente o rango inválido']);
            return;
        }
        [$desde, $hasta] = $rango;
        // Tope de un año de días para el detalle
        if ((strtotime($hasta) - strtotime($desde)) / 86400 > 366) {
            $desde = date('Y-m-d', strtotime($hasta . ' -366 day'));
        }
        json_output(['data' => $model->detalleCliente((int)$codcli, $desde, $hasta), 'desde' => $desde, 'hasta' => $hasta]);
    }

    /**
     * @return void
     * @throws Exception
     */
    function datatables_duplicate_dispatches() : void {

        $data = [];
        $interval = $_REQUEST['interval'] ?? false;
        $client = isset($_REQUEST['client']) && trim($_REQUEST['client']) !== '' ? trim($_REQUEST['client']) : 0;

        $from = $this->createDateTime($_REQUEST['from']);

        $until = $this->createDateTime($_REQUEST['until']);

        $dispatches[] = $this->despachosModel->sp_obtener_despachos_duplicados(dateToInt($from->format('Y-m-d')), dateToInt($until->format('Y-m-d')), $interval, $_GET['codgas'], $client);

        foreach ($dispatches as $despachos) {
            // Variable para almacenar el índice de la fila anterior que necesita ser actualizada
            $indiceFilaAnterior = null;
            foreach ($despachos as $indice => $despacho) {
                $data[] = array(
                    'Fecha'          => $despacho['Fecha'],
                    'Hora'  => date("H:i", strtotime($despacho['hora_formateada'])),
                    'Despacho'       => $despacho['Despacho'],
                    'codcliente'     => $despacho['codcli'],
                    'Cliente'        => $despacho['Cliente'],
                    'Tipo'           => $despacho['Tipo'],
                    'Placas'         => $despacho['Placas'],
                    'Tarjeta'        => $despacho['Tarjeta'],
                    'Grupo'          => $despacho['Grupo'],
                    'Descripcion'    => $despacho['Descripcion'],
                    'Cant despacho'  => $despacho['can'],
                    'Monto despacho' => $despacho['mto'],
                    'Forma pago'     => $despacho['Tipo'],
                    'Producto'       => $despacho['Producto'],
                    'Estación'       => $despacho['Estacion'],
                    'Bomba'          => $despacho['Bomba'],
                    'Check'          => $despacho['check'],
                );

                // Comprobar si el valor del campo "Check" en esta iteración es 1
                if ($despacho['check'] == 1) {
                    // Actualizar el valor del campo "Check" en la fila anterior si existe
                    if ($indiceFilaAnterior !== null) {
                        $data[$indiceFilaAnterior]['Check'] = 1;
                    }
                }

                // Actualizar el índice de la fila anterior con el índice actual para la siguiente iteración
                $indiceFilaAnterior = $indice;
            }
        }
        json_output(array("data" => $data));
    }

    /**
     * @param $dateString
     * @return DateTime|null
     */
    function createDateTime($dateString): ?DateTime
    {
        try {
            return new DateTime($dateString);
        } catch (Exception $e) {
            echo 'Se produjo un error al crear el objeto DateTime: ' . $e->getMessage();
            return null; // Otra opción es lanzar una nueva excepción aquí en lugar de devolver null.
        }
    }

    /**
     * @return void
     * @throws Exception
     */
    function credit_debit_dispatches() : void {
        $from = $_GET['from'] ?? false;
        $until = $_GET['until'] ?? false;
        $codgas = $_GET['codgas'] ?? false;
        $client_type = $_GET['client_type'] ?? 0;
        $stations = $this->gasolinerasModel->get_stations();
        $clientName = $_GET['clientName'] ?? false;
        echo $this->twig->render($this->route . 'credit_debit_dispatches.html', compact('stations', 'from', 'until', 'codgas', 'clientName', 'client_type'));
    }  
    function pending_cancellation_invoices(){
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'pending_cancellation_invoices.html');
        }
    }
    function pending_cancellation_invoices_table(){
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $data = [];
        if ($rows = $this->documentosModel->cancelacion_en_proceso_debito($_POST['tipo_cliente'] ?? 'debito')) {
            foreach ($rows as $r) {
                $data[] = [
                    'fecha'             => $r['fecha'],
                    'factura'           => $r['factura'],
                    'codcli'            => $r['codcli'],
                    'cliente'           => $r['cliente'],
                    'rfc'               => $r['rfc'],
                    'uuid'              => $r['uuid'],
                    'subtotal'          => round((float)$r['subtotal'], 2),
                    'iva'               => round((float)$r['iva'], 2),
                    'total'             => round((float)$r['total'], 2),
                    'aplicado'          => round(-1 * (float)$r['aplicado'], 2),
                    'motivo'            => $r['motivo'],
                    'estado'            => (int)$r['estado'],
                    'primera_solicitud' => $r['primera_solicitud'],
                    'ultima_consulta'   => $r['ultima_consulta'],
                    'dias_en_proceso'   => (int)$r['dias_en_proceso'],
                    'intentos'          => (int)$r['intentos'],
                    'usuario'           => $r['usuario'],
                ];
            }
        }
        json_output(array("data" => $data));
    }
    function relation_invoice_advance(){
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'relation_invoice_advance.html');
        }
    }
    function relation_invoice_advance_table(){
        ini_set('memory_limit', '512M');
        set_time_limit(300);
        $data = [];
        $from = dateToInt($_POST['from']);
        $until = dateToInt($_POST['until']);
        if ($facturas = $this->documentosModel->relation_invoice_advance($from, $until)) {

            foreach ($facturas as $factura) {
                $data[] = array(
                    'fecha'             => $factura['fecha'],
                    'vigencia'          => $factura['vigencia'],
                    'vencimiento'       => $factura['vencimiento'],
                    'factura'           => $factura['factura'],
                    'factura_anticipo'  => $factura['factura_anticipo'],
                    'monto_aplicado'    => round($factura['monto_aplicado'],2),
                    'client'            => $factura['client'],
                    'UUID'              => $factura['UUID'],
                    'uid_anticipo'      => $factura['uid_anticipo'],
                    'monto_original'    => round($factura['monto_original'],2),
                    'txt_anticipo'      => $factura['txt_anticipo'],
                    'monto'              => round($factura['monto'],2),
                    'mtoiva'             => round($factura['mtoiva'],2),
                    'mto_fact_e'          => round($factura['mto_fact_e'],2),
                    'mto_iva_e'          => round($factura['mto_iva_e'],2),
                    'mto_total_e'          => round($factura['mto_total_e'],2),
                    // 'concepto_anticipo' => $factura['concepto_anticipo'],
                );
            }
        }
        json_output(array("data" => $data));
    }

function invoice_client_desp(){
    ini_set('memory_limit', '512M');
    set_time_limit(300);

    $data  = [];
    $from  = dateToInt($_POST['from']);
    $until = dateToInt($_POST['until']);

    if ($rows = $this->despachosModel->invoice_client_desp($from, $until)) {
        foreach ($rows as $r) {
        $data[] = [
            'fecha'       => $r['fecha'],
            'codcli'      => $r['codcli'],
            'cliente'     => $r['den'],
            'monto'       => (float)$r['monto'],
            'n_despachos' => (int)$r['n_despachos'],   // <<<<<< nuevo
            'estacion'    => $r['abr'],
            'factura'     => $r['factura'],
            'metodo_pago' => $r['metodo_pago'],
        ];

        }
    }
    json_output(['data' => $data]);
}



    function relation_credit_table(){
        $data = [];
        $from = dateToInt($_POST['from']);
        $until = dateToInt($_POST['until']);
    
        if ($facturas = $this->documentosModel->relation_credit_table($from, $until)) {
            foreach ($facturas as $factura) {
                $data[] = array(
                    'fecha'             => $factura['fecha'],
                    'vigencia'          => $factura['vigencia'],
                    'vencimiento'       => $factura['vencimiento'],
                    'factura'           => $factura['factura'],
                    'factura_anticipo'  => $factura['factura_anticipo'],
                    'monto_aplicado'    => round($factura['monto_aplicado'],2),
                    'client'            => $factura['client'],
                    'UUID'              => $factura['UUID'],
                    'uid_anticipo'      => $factura['uid_anticipo'],
                    'monto_original'    => round(floatval($factura['monto_original']),2),
                    'txt_anticipo'      => $factura['txt_anticipo'],
                    'txt_note_credit' => $factura['txt_note_credit'],
                    'monto_iva' => $factura['monto_iva'],
                    'monto_sub' => $factura['monto_sub'],
                );
            }
        }
        json_output(array("data" => $data));
    }
    function dispatches_clients_credit(){
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'dispatches_clients_credit.html');
        }
    }
    function dispatches_credit_client_table(){
        $data = [];
        $from = $this->createDateTime($_POST['from']);
        $until = $this->createDateTime($_POST['until']);
        if ($despachos = $this->despachosModel->get_credit_dispatches($from->format('d-m-Y'), $until->format('d-m-Y'))) {
            foreach ($despachos as $despacho) {
                $data[] = array(
                    'date'       => $despacho['date'],
                    'station'    => $despacho['station'],
                    'cod_client' => $despacho['cod_client'],
                    'client'     => $despacho['client'],
                    'product'    => $despacho['product'],
                    'dispatch'   => $despacho['dispatch'],
                    'import'     => $despacho['import'],
                    'series'     => $despacho['series'],
                    'nrofac'     => $despacho['nrofac'],
                    'can'        => $despacho['can'],
                   
                );
            }
        }
        json_output(array("data" => $data));
    }

    /**
     * @return void
     * @throws Exception
     */
    function datatables_credit_debit() : void {
        $data = [];
        $from = $this->createDateTime($_REQUEST['from']);
        $until = $this->createDateTime($_REQUEST['until']);
        $codgas = $_REQUEST['codgas'];
        $client_type = $_REQUEST['client_type'];
        $client = isset($_REQUEST['client']) && trim($_REQUEST['client']) !== '' ? trim($_REQUEST['client']) : '0';

        if ($despachos = $this->despachosModel->get_credit_and_debit_dispatches(dateToInt($from->format('Y-m-d')), dateToInt($until->format('Y-m-d')), $codgas, $client, $client_type)) {
            foreach ($despachos as $despacho) {
                $data[] = array(
                    'Fecha'          => $despacho['Fecha'],
                    'Hora'           => date("H:i", strtotime($despacho['hora_formateada'])),
                    'Despacho'       => $despacho['Despacho'],
                    'codcliente'     => $despacho['codcli'],
                    'Cliente'        => $despacho['Cliente'],
                    'Tipo'           => $despacho['Tipo'],
                    'Placas'         => $despacho['Placas'],
                    'Tarjeta'        => $despacho['Tarjeta'],
                    'Grupo'          => $despacho['Grupo'],
                    'Descripcion'    => $despacho['Descripcion'],
                    'Cant despacho'  => $despacho['can'],
                    'Monto despacho' => $despacho['mto'],
                    'Forma pago'     => $despacho['Tipo'],
                    'Producto'       => $despacho['Producto'],
                    'Estación'       => $despacho['Estación'],
                    'Bomba'          => $despacho['Bomba'],
                    'Factura'        => $despacho['Factura'],
                    'UUID'           => $despacho['UUID'],
                    'RFC'            => $despacho['RFC']
                );
            }
        }        
        json_output(array("data" => $data));
    }

    /**
     * @return void
     */
    function vehicles() : void {
        echo $this->twig->render($this->route . 'vehicles.html');
    }

    /**
     * @return void
     * @throws Exception
     */
    function datatables_vehicles() : void {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);
        $data = [];
        if ($vehicles = $this->vehiclesModel->get_vehicles()) {
            foreach ($vehicles as $vehicle) {
                $data[] = array(
                    'CodCliente'  => ((is_null($vehicle['codcli']) or empty(trim($vehicle['codcli']))) ? '<b class="text-danger">Sin CodCliente</b>' : trim($vehicle['codcli']) ),
                    'Cliente'     => ((is_null($vehicle['Cliente']) or empty(trim($vehicle['Cliente']))) ? '<b class="text-danger">Sin Nombre</b>' : trim($vehicle['Cliente']) ),
                    'Tarjeta'     => ((is_null($vehicle['tar']) or empty(trim($vehicle['tar']))) ? '<b class="text-danger">Sin Tarjeta</b>' : trim($vehicle['tar']) ),
                    'Placas'      => ((is_null($vehicle['plc']) or empty(trim($vehicle['plc']))) ? '<b class="text-danger">Sin Placas</b>' : trim($vehicle['plc']) ),
                    'Económico'   => ((is_null($vehicle['nroeco']) or empty($vehicle['nroeco'])) ? '<b class="text-danger">Sin # Económico</b>' : trim($vehicle['nroeco']) ),
                    'Vehículo'    => $vehicle['nroveh'],
                    'Grupo'       => $vehicle['grp'],
                    'Descripcion' => $vehicle['den'],
                    'Status'      => $vehicle['est'],
                    'Saldo'       => (float)($vehicle['Saldo'] ?? 0),
                    'Tipval'      => (int)($vehicle['Tipval'] ?? 0),
                );
            }
        }
        json_output(array("data" => $data));
    }

    function kioskos() {
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])){
            $from = isset($_GET['from']) ? $_GET['from'] : date('Y-m-d', strtotime('-1 day'));
            $until = isset($_GET['until']) ? $_GET['until'] : date('Y-m-d', strtotime('-1 day'));
            echo $this->twig->render($this->route . 'kioskos.html', compact('from', 'until'));
        } else {
            $from = $_POST['from'] ?? false;
            $until = $_POST['until'] ?? false;
            echo $this->twig->render($this->route . 'kioskos.html', compact('from', 'until'));
        }
    }

    function datatables_kioskos() {
        $data = [];
        $from = $_POST['from'] ?? false;
        $until = $_POST['until'] ?? false;
        if ($registers = $this->kioskos->get_rows($from, $until)) {
            foreach ($registers AS $register) {
                $actions = '<a href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#ticketModal" data-id="'. $register['id'] .'" class="btn btn-info btn-sm"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-printer align-middle me-2"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg> Ticket</a>';
                $data[] = array(
                    'FECHA'         => $register['fecha'],
                    'HORA'          => date('H:i:s', strtotime($register['hora'])),
                    'NO_DESPACHO'   => $register['numDespacho'],
                    'IMPORTE'       => $register['totalVenta'],
                    'REF_BANCARIA'  => $register['Referencia'],
                    'NO_TARJETA'    => $register['no_tarjeta'],
                    'AUTORIZACION'  => $register['Autorizacion'],
                    'AFI_BANCARIA'  => $register['afiliacion_bancaria'],
                    'ACCIONES'      => $actions
                );
            }
        }
        json_output(array("data" => $data));
    }

    function get_voucher($id) {
        $voucher = $this->kioskos->get_voucher($id);
        json_output(array("voucher" => $voucher['voucher_tarjeta'], "despacho" => $voucher['numDespacho']));
    }

//    Desarrollo del día 2024-03-06
    function diffs() : void {
        $from = $_GET['from'] ?? false;
        $until = $_GET['until'] ?? false;
        $codgas = $_GET['codgas'] ?? false;
        $stations = $this->gasolinerasModel->get_stations();
        echo $this->twig->render($this->route . 'diffs.html', compact('from', 'until', 'codgas', 'stations'));
    }

    function datatables_diffs($from, $until, $codgas) : void {
        $data = [];
        if ($rows = $this->despachosModel->sp_obtener_diferencias_por_valor(dateToInt($from), dateToInt($until), $codgas)) {
            foreach ($rows as $diff) {
                $actions = '<a href="/income/diff_analisys/'. $diff['fch'] .'/'. $diff['codgas'] .'/'. round($diff['totalCorte'], 2) .'/'. round($diff['totalDespachado'], 2) .'/'. round($diff['totalValesR'], 2) .'/'. $diff['totalDiff'] .'"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-eye align-middle me-2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></a>';
                $data[] = array(
                    'FECHA'         => $diff['Fecha'],
                    'ESTACION'      => $diff['Gasolinera'],
                    'TOTALCORTE'    => round($diff['totalCorte'], 2),
                    'TOTALDESPACHOS'=> round($diff['totalDespachado'], 2),
                    'TOTALCONSUMOS' => round($diff['totalValesR'], 2),
                    'DIFERENCIA'    => $diff['totalDiff'],
                    'ACCIONES'      => $actions
                );
            }
        }
        json_output(array("data" => $data));
    }

    function diff_analisys($fch, $codgas, $totalCorte, $totalDespachado, $totalValesR, $real_diff) : void {
        $fecha = intToDate($fch);
        
        $station = str_replace(' ', '_', $this->gasolinerasModel->get_station_by_code($codgas)[0]['abr']);

        echo $this->twig->render($this->route . 'diff_analysis.html', compact(  'fch', 'codgas', 'totalCorte', 'totalDespachado', 'totalValesR', 'real_diff', 'fecha', 'station'));
    }

    function datatables_diff_analysis($fch, $codgas)
    {
        $data = [];
        if ($dispatches = $this->despachosModel->get_mark_dispatches_by_island_shift($fch, $codgas)) {
            foreach ($dispatches as $dispatch) {

                $factura = get_invoice_series($dispatch['Factura']);
                $data[] = array(
                    'DESPACHO'     => $dispatch['Despacho'],
                    'HORA'         => date("H:i", strtotime($dispatch['Hora'])),
                    'CLIENTE'      => $dispatch['Cliente'],
                    'TIPO'         => $dispatch['Tipo'],
                    'TARJETA'      => $dispatch['tar'],
                    'PRODUCTO'     => $dispatch['Producto'],
                    'FACTURA'      => $factura,
                    'PRECIO'       => number_format($dispatch['Precio'], 2),
                    'MONTO'        => $dispatch['Monto'],
                    'DATOS'        => (empty($dispatch['Valor']) ? 'N/A' : $dispatch['Valor']),
                    'TURNO'        => $dispatch['turno'],
                    'ISLA'        => $dispatch['Isla'],
                    'FECHA'        => $dispatch['Fecha'],
                    'ESTACIÓN'        => $dispatch['Estacion'],
                    'COINCIDENCIA' => ($dispatch['CoincidenciaEncontrada'] == 1 ? '-SI-' : '-NO-')
                );
            }
        }
        json_output(array("data" => $data));
    }

    function datatables_consumes($fch, $codgas)
    {
        $data = [];
        if ($dispatches = $this->valesR->get_consumes_by_island_shift($fch, $codgas)) {
            foreach ($dispatches as $dispatch) {
                $factura = get_invoice_series($dispatch['Factura']);
                $data[] = array(
                    'DESPACHO'     => abs($dispatch['sec']),
                    'TURNO'        => $dispatch['turno'],
                    'CLIENTE'      => $dispatch['Cliente'],
                    'TIPO'         => $dispatch['Tipo'],
                    'PRODUCTO'     => $dispatch['Producto'],
                    'FACTURA'      => $factura,
                    'PRECIO'       => number_format($dispatch['Precio'], 2),
                    'MONTO'        => $dispatch['Monto'],
                    'COINCIDENCIA' => ($dispatch['CoincidenciaEncontrada'] == 1 ? '-SI-' : '-NO-'),
                );
            }
        }
        json_output(array("data" => $data));
    }

    function pending_dispatches() : void {
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])){
            $from = $_GET['from'] ?? false;
            $until = $_GET['until'] ?? false;
            $type = $_GET['type'] ?? false;
            $status = $_GET['status'] ?? false;
            echo $this->twig->render($this->route . 'pending_dispatches.html', compact('from', 'until', 'type', 'status'));
        }
    }

    function datatables_pending_dispatches_for_invoice($from, $until, $type, $status) : void {
        $data = [];
        if ($dispatches = $this->despachosModel->get_pending_dispatches_for_invoice(dateToInt($from),dateToInt($until), $type, $status)) {
            foreach ($dispatches as $dispatch) {
                $data[] = array(
                    'FECHA'     => $dispatch['Fecha'],
                    'DESPACHO'  => $dispatch['nrotrn'],
                    'ESTACIÓN'  => $dispatch['Estacion'],
                    'PRODUCTO'  => $dispatch['Producto'],
                    'CANTIDAD'  => $dispatch['Volumen'],
                    'MONTO'     => $dispatch['Monto'],
                    'CODCLIENTE' => $dispatch['codcli'],
                    'CLIENTE'   => $dispatch['Cliente'],
                    'TIPO'      => $dispatch['Tipo'],
                    'FACTURA'   => $dispatch['Factura'],
                    'UUID'      => $dispatch['UUID'],
                    'PROPIO'    => (int)$dispatch['Propio'],
                );
            }
        }
        json_output(array("data" => $data));
    }
    function invoice_unstamped(){
        $stations = $this->gasolinerasModel->get_active_stations();
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'invoice_unstamped.html', compact('stations'));
        }
    }
    /** Días máximos que se pueden consultar con "Todas las estaciones" (la consulta no pagina). */
    const INVOICED_DISPATCHED_MAX_DAYS_ALL = 31;

    function invoiced_dispatched(){
        $stations = $this->gasolinerasModel->get_active_stations();
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            // Filtros opcionales por query string (?from=&until=&codgas=&uuid=) para
            // que el enlace de una búsqueda se pueda compartir o recargar.
            $isDate = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
            $from   = $isDate($_GET['from'] ?? null) ? $_GET['from'] : false;
            $until  = $isDate($_GET['until'] ?? null) ? $_GET['until'] : false;
            $codgas = isset($_GET['codgas']) && ctype_digit((string) $_GET['codgas']) ? (int) $_GET['codgas'] : false;
            $uuid   = in_array($_GET['uuid'] ?? '', ['0', '1', '2'], true) ? (int) $_GET['uuid'] : 0;
            $max_days_all = self::INVOICED_DISPATCHED_MAX_DAYS_ALL;
            echo $this->twig->render($this->route . 'invoiced_dispatched.html', compact('stations', 'from', 'until', 'codgas', 'uuid', 'max_days_all'));
        }
    }
    function overall_invoice(){
        $stations = $this->gasolinerasModel->get_active_stations();
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'overall_invoice.html', compact('stations'));
        }
    }

        public function anomalies()
    {
        // Puedes pasar valores por defecto si quieres
        echo $this->twig->render('views/income/invoiced_dispatches.html', [
            'until' => false
        ]);
    }



    // En tu Controller (IncomeController.php o similar)

public function anomalies_clients_visual()
{
    set_time_limit(300);
    ini_set('memory_limit', '512M'); 
    header('Content-Type: application/json');

    // RECIBIR DATOS DEL FRONTEND
    $mode  = $_POST['mode'] ?? 'month';
    $value = $_POST['target_value'] ?? date('Y-m');

    $fechaTargetInicio = '';
    $fechaTargetFin    = '';

    // LÓGICA DE FECHAS
    if ($mode === 'week') {
        // Formato esperado: "2025-W35"
        // Usamos DateTime para obtener el Lunes y Domingo de esa semana ISO
        try {
            $parts = explode('-W', $value);
            $year = $parts[0];
            $week = $parts[1];
            
            $dto = new DateTime();
            $dto->setISODate($year, $week); // Pone la fecha en el Lunes de esa semana
            
            $fechaTargetInicio = $dto->format('Y-m-d');
            $dto->modify('+6 days'); // Mueve al Domingo
            $fechaTargetFin    = $dto->format('Y-m-d');

        } catch (Exception $e) {
            // Fallback por si falla
            $fechaTargetInicio = date('Y-m-d');
            $fechaTargetFin    = date('Y-m-d');
        }

    } else {
        // MODO MENSUAL (Lógica original)
        $fechaTargetInicio = $value . '-01';
        $fechaTargetFin    = date("Y-m-t", strtotime($fechaTargetInicio));
    }

    // CALCULAR HISTÓRICO (Siempre 6 meses atrás desde el inicio del periodo evaluado)
    $fechaHistInicio = date("Y-m-01", strtotime("-6 months", strtotime($fechaTargetInicio)));
    $fechaHistFin    = date("Y-m-t", strtotime("-1 month", strtotime($fechaTargetInicio)));
    
    // Visualización fin de año
    $yearStr = date("Y", strtotime($fechaTargetInicio));
    $fechaVisualFin = $yearStr . '-12-31';

    // El modelo ya no envía cabeceras HTTP: la respuesta JSON la declara el controlador.
    header('Content-Type: application/json');
    try {
        $data = $this->despachosModel->get_anomalies_visual_data(
            $fechaTargetInicio, 
            $fechaTargetFin, 
            $fechaHistInicio, 
            $fechaHistFin,
            $fechaVisualFin
        );
        echo json_encode(['data' => $data]);
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => $e->getMessage(), 'data' => []]);
    }
}


/**
     * Endpoint NUEVO para los modales de detalle (Pico, Días Críticos, Exceso).
     * Recibe el rango seleccionado y calcula automáticamente el rango histórico (6 meses atrás)
     * para enviárselo al modelo y que este pueda comparar (Media vs Real).
     */
    public function get_breakdown_ajax()
    {
        // 1. Validar sesión (opcional según tu framework)
        // if (!Auth::validate()) { header('Content-Type: application/json'); echo json_encode(['error' => 'Auth']); return; }

        // 2. Recibir parámetros del Frontend
        $codopr = $_POST['codopr'] ?? 0;
        $fini   = $_POST['fini'] ?? date('Y-m-01'); // Fecha inicio del periodo analizado
        $ffin   = $_POST['ffin'] ?? date('Y-m-t');  // Fecha fin del periodo analizado

        // 3. CALCULAR CONTEXTO HISTÓRICO (La clave de la detección)
        // Para saber si un día es crítico, necesitamos compararlo contra la media de los 6 meses previos.
        
        // Fecha Inicio Histórico = Fecha Inicio Análisis - 6 Meses
        $hist_ini = date("Y-m-01", strtotime("-6 months", strtotime($fini)));
        
        // Fecha Fin Histórico = El día anterior al inicio del análisis
        $hist_fin = date("Y-m-d", strtotime("-1 day", strtotime($fini)));

        // 4. Llamar al Modelo
        // Se asume que cargaste el modelo como $this->despachosModel
        $data = $this->despachosModel->get_client_anomaly_breakdown(
            $codopr, 
            $fini, 
            $ffin, 
            $hist_ini, 
            $hist_fin
        );

        // 5. Retornar JSON
        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'data' => $data]);
    }

    /**
     * Endpoint ACTUALIZADO para obtener tickets.
     * Ahora calcula también el histórico para que el modelo pueda filtrar
     * únicamente los tickets de los días que superaron 4 sigmas.
     */
    public function get_suspicious_details_ajax()
    {
        $codopr     = $_POST['codopr'] ?? 0;
        $month_date = $_POST['month_date'] ?? date('Y-m-01'); // Viene como '2025-11-01'

        // 1. Definir rango del mes seleccionado (Target)
        $t_ini = date("Y-m-01", strtotime($month_date));
        $t_fin = date("Y-m-t", strtotime($month_date));

        // 2. Definir rango histórico (6 meses atrás) para el cálculo de Sigma
        $h_ini = date("Y-m-01", strtotime("-6 months", strtotime($t_ini)));
        $h_fin = date("Y-m-t", strtotime("-1 month", strtotime($t_ini)));

        // 3. Llamar al modelo
        // Nota: Esta función del modelo ahora espera 5 parámetros para hacer el filtrado inteligente
        $data = $this->despachosModel->get_suspicious_tickets_details(
            $t_ini, 
            $t_fin, 
            $h_ini, 
            $h_fin, 
            $codopr
        );

        header('Content-Type: application/json');
        echo json_encode(['status' => 'success', 'data' => $data]);
    }








    public function anomalies_top_station()
{
    header('Content-Type: application/json; charset=UTF-8');
    while (ob_get_level()) { ob_end_clean(); }
    ob_start();

    try {
        ini_set('display_errors', '0');
        set_time_limit(300);

        $from  = $_POST['from']  ?? null;
        $until = $_POST['until'] ?? null;

        if (!$from || !$until) {
            http_response_code(400);
            echo json_encode([
                'data'    => [],
                'error'   => true,
                'message' => 'Parámetros inválidos'
            ]);
            return;
        }

        $desde_eval_i = dateToInt($from);
        $hasta_eval_i = dateToInt($until);

        if (!is_numeric($desde_eval_i) || !is_numeric($hasta_eval_i)) {
            http_response_code(400);
            echo json_encode([
                'data'    => [],
                'error'   => true,
                'message' => 'Fechas inválidas'
            ]);
            return;
        }

        $rows = $this->despachosModel->anomalies_top_station(
            (int)$desde_eval_i,
            (int)$hasta_eval_i
        );

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                'codgas'           => (int)($r['codgas'] ?? 0),
                // en la vista el alias es Estacion con mayúscula
                'estacion'         => $r['Estacion'] ?? ($r['estacion'] ?? ''),
                'tickets_anomalos' => (int)($r['tickets_anomalos'] ?? 0),
            ];
        }

        http_response_code(200);
        echo json_encode(['data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);

    } catch (\Throwable $e) {
        error_log('ANOMALIES TOP STATION ERROR: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'data'    => [],
            'error'   => true,
            'message' => 'Error interno al calcular la estación con más tickets en días anómalos'
        ]);
    } finally {
        ob_end_flush();
    }
}

public function anomalies_client_summary()
{
    header('Content-Type: application/json; charset=UTF-8');
    while (ob_get_level()) { ob_end_clean(); }
    ob_start();

    try {
        ini_set('display_errors', '0');
        set_time_limit(300);

        $from   = $_POST['from']   ?? null;
        $until  = $_POST['until']  ?? null;
        $codopr = $_POST['codopr'] ?? null;

        if (!$from || !$until || !$codopr) {
            http_response_code(400);
            echo json_encode(['data_eval' => [], 'error' => true, 'message' => 'Parámetros inválidos']);
            return;
        }

        $desde_eval_i = dateToInt($from);
        $hasta_eval_i = dateToInt($until);

        if (!is_numeric($desde_eval_i) || !is_numeric($hasta_eval_i) || !is_numeric($codopr)) {
            http_response_code(400);
            echo json_encode(['data_eval' => [], 'error' => true, 'message' => 'Parámetros inválidos']);
            return;
        }

        $codoprInt = (int)$codopr;

        // 1) Totales del periodo evaluado
        $rowsEval = $this->despachosModel->anomalies_client_totals_period(
            (int)$desde_eval_i,
            (int)$hasta_eval_i,
            $codoprInt
        );

        // 2) Cálculo de los 3 meses históricos previos,
        // igual que en anomalies_by_client (3 meses completos anteriores)
        $desdeEvalDate = new \DateTime($from);

        // mes -3: primer día 3 meses antes
        $m1Start = (clone $desdeEvalDate)->modify('first day of -3 month');
        $m1End   = (clone $m1Start)->modify('last day of this month');

        // mes -2
        $m2Start = (clone $m1Start)->modify('first day of +1 month');
        $m2End   = (clone $m2Start)->modify('last day of this month');

        // mes -1
        $m3Start = (clone $m2Start)->modify('first day of +1 month');
        $m3End   = (clone $m3Start)->modify('last day of this month');

        // convertir a enteros fchtrn
        $m1Desde_i = dateToInt($m1Start->format('Y-m-d'));
        $m1Hasta_i = dateToInt($m1End->format('Y-m-d'));

        $m2Desde_i = dateToInt($m2Start->format('Y-m-d'));
        $m2Hasta_i = dateToInt($m2End->format('Y-m-d'));

        $m3Desde_i = dateToInt($m3Start->format('Y-m-d'));
        $m3Hasta_i = dateToInt($m3End->format('Y-m-d'));

        $rowsM1 = $this->despachosModel->anomalies_client_totals_period(
            (int)$m1Desde_i,
            (int)$m1Hasta_i,
            $codoprInt
        );

        $rowsM2 = $this->despachosModel->anomalies_client_totals_period(
            (int)$m2Desde_i,
            (int)$m2Hasta_i,
            $codoprInt
        );

        $rowsM3 = $this->despachosModel->anomalies_client_totals_period(
            (int)$m3Desde_i,
            (int)$m3Hasta_i,
            $codoprInt
        );

        // Labels sencillos (YYYY-MM)
        $m1Label = $m1Start->format('Y-m');
        $m2Label = $m2Start->format('Y-m');
        $m3Label = $m3Start->format('Y-m');

        // Formatear salida (si no hay filas, devolvemos arreglo vacío)
        $fmt = function(array $rows): array {
            if (empty($rows)) return [];
            $out = [];
            foreach ($rows as $r) {
                $out[] = [
                    'codopr'                  => (int)($r['codopr'] ?? 0),
                    'nombreCliente'           => $r['nombreCliente'] ?? '',
                    'n_despachos'             => (int)($r['n_despachos'] ?? 0),
                    'facturas_unicas'         => (int)($r['facturas_unicas'] ?? 0),
                    'facturas_codgas_unicas'  => (int)($r['facturas_codgas_unicas'] ?? 0),
                    'total_cant'              => (float)($r['total_cant'] ?? 0),
                    'total_mto'               => (float)($r['total_mto'] ?? 0),
                ];
            }
            return $out;
        };

        $dataEval = $fmt($rowsEval);
        $dataM1   = $fmt($rowsM1);
        $dataM2   = $fmt($rowsM2);
        $dataM3   = $fmt($rowsM3);

        http_response_code(200);
        echo json_encode([
            'error'      => false,
            'data_eval'  => $dataEval,
            'data_m1'    => $dataM1,
            'data_m2'    => $dataM2,
            'data_m3'    => $dataM3,
            'm1_label'   => $m1Label,
            'm2_label'   => $m2Label,
            'm3_label'   => $m3Label,
        ], JSON_INVALID_UTF8_SUBSTITUTE);

    } catch (\Throwable $e) {
        error_log('ANOMALIES CLIENT SUMMARY ERROR: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'data_eval' => [],
            'error'     => true,
            'message'   => 'Error interno al generar el resumen del cliente'
        ]);
    } finally {
        ob_end_flush();
    }
}

    
public function anomalies_clients_table()
{
    header('Content-Type: application/json; charset=UTF-8');
    while (ob_get_level()) { ob_end_clean(); }
    ob_start();

    try {
        ini_set('display_errors', '0');
        set_time_limit(300);

        $from  = $_POST['from']  ?? null;
        $until = $_POST['until'] ?? null;

        if (!$from || !$until) {
            http_response_code(400);
            echo json_encode(['data' => [], 'error' => true, 'message' => 'Parámetros inválidos']);
            return;
        }

        $desde_eval_i = dateToInt($from);
        $hasta_eval_i = dateToInt($until);

        if (!is_numeric($desde_eval_i) || !is_numeric($hasta_eval_i)) {
            http_response_code(400);
            echo json_encode(['data' => [], 'error' => true, 'message' => 'Fechas inválidas']);
            return;
        }

        // 1) Consulta de anomalías (ya existente)
        $rowsAnom = $this->despachosModel->anomalies_by_client(
            (int)$desde_eval_i,
            (int)$hasta_eval_i
        );

        // 2) Nueva consulta de totales (despachos / facturas / monto)
        $rowsTot = $this->despachosModel->anomalies_clients_totals(
            (int)$desde_eval_i,
            (int)$hasta_eval_i
        );

        // Indexar totales por codopr para merge rápido
        $totalesPorCodopr = [];
        foreach ($rowsTot as $t) {
            $cod = $t['codopr'] ?? null;
            if ($cod === null) continue;
            $totalesPorCodopr[$cod] = $t;
        }

        $data = [];
        foreach ($rowsAnom as $r) {
            $codopr = $r['codopr'] ?? null;

            $tot = $codopr !== null && isset($totalesPorCodopr[$codopr])
                ? $totalesPorCodopr[$codopr]
                : [
                    'n_despachos'     => 0,
                    'facturas_unicas' => 0,
                    'total_mto'       => 0,
                ];

            $data[] = [
                'codopr'       => $codopr,
                'cliente'      => $r['cliente'] ?? '',

                'dias_anomalos' => (int)($r['dias_anomalos'] ?? 0),
                'prom_zscore'   => (float)($r['prom_zscore'] ?? 0),

                // NUEVOS CAMPOS (de la segunda consulta)
                'n_despachos'     => (int)($tot['n_despachos'] ?? 0),
                'facturas_unicas' => (int)($tot['facturas_unicas'] ?? 0),
                'total_mto'       => (float)($tot['total_mto'] ?? 0),

                // Campos auxiliares para filtros
                'max_facturas_dia'             => (int)($r['max_facturas_dia'] ?? 0),
                'tiene_factura_multi_prod'     => (int)($r['tiene_factura_multi_prod'] ?? 0),
                'tiene_factura_montos_diferentes' => (int)($r['tiene_factura_montos_diferentes'] ?? 0),
            ];
        }

        http_response_code(200);
        echo json_encode(['data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);

    } catch (\Throwable $e) {
        error_log('ANOMALIES TABLE ERROR: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'data' => [],
            'error' => true,
            'message' => 'Error interno al generar el reporte'
        ]);
    } finally {
        ob_end_flush();
    }
}



public function anomalies_client_days()
{
    header('Content-Type: application/json; charset=UTF-8');
    while (ob_get_level()) { ob_end_clean(); }
    ob_start();

    try {
        ini_set('display_errors', '0');
        set_time_limit(300);

        $from   = $_POST['from']   ?? null;
        $until  = $_POST['until']  ?? null;
        $codopr = $_POST['codopr'] ?? null;

        if (!$from || !$until || !$codopr) {
            http_response_code(400);
            echo json_encode(['data' => [], 'error' => true, 'message' => 'Parámetros inválidos']);
            return;
        }

        $desde_eval_i = dateToInt($from);
        $hasta_eval_i = dateToInt($until);

        if (!is_numeric($desde_eval_i) || !is_numeric($hasta_eval_i) || !is_numeric($codopr)) {
            http_response_code(400);
            echo json_encode(['data' => [], 'error' => true, 'message' => 'Parámetros inválidos']);
            return;
        }

        $rows = $this->despachosModel->anomalies_by_client_days(
            (int)$desde_eval_i,
            (int)$hasta_eval_i,
            (int)$codopr
        );

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                'codopr'                  => $r['codopr'] ?? null,
                'fecha'                   => $r['fecha'] ?? null,
                'facturas_dia'            => (int)($r['facturas_dia'] ?? 0),
                'baseline_media_hist'     => (float)($r['baseline_media_hist'] ?? 0),
                'baseline_desv_hist'      => (float)($r['baseline_desv_hist'] ?? 0),
                'q1_hist'                 => (float)($r['q1_hist'] ?? 0),
                'q3_hist'                 => (float)($r['q3_hist'] ?? 0),
                'zscore_hist'             => (float)($r['zscore_hist'] ?? 0),
                'incremento_pct_vs_hist'  => (float)($r['incremento_pct_vs_hist'] ?? 0),
                'es_anomalia'             => (int)($r['es_anomalia'] ?? 0),
            ];
        }

        http_response_code(200);
        echo json_encode(['data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);

    } catch (\Throwable $e) {
        error_log('ANOMALIES CLIENT DAYS ERROR: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'data'    => [],
            'error'   => true,
            'message' => 'Error interno al generar el detalle de días'
        ]);
    } finally {
        ob_end_flush();
    }
}


public function anomalies_client_tickets()
{
    header('Content-Type: application/json; charset=UTF-8');
    while (ob_get_level()) { ob_end_clean(); }
    ob_start();

    try {
        ini_set('display_errors', '0');
        set_time_limit(300);

        $from   = $_POST['from']   ?? null;
        $until  = $_POST['until']  ?? null;
        $codopr = $_POST['codopr'] ?? null;

        if (!$from || !$until || !$codopr) {
            http_response_code(400);
            echo json_encode(['data' => [], 'error' => true, 'message' => 'Parámetros inválidos']);
            return;
        }

        $desde_eval_i = dateToInt($from);
        $hasta_eval_i = dateToInt($until);

        if (!is_numeric($desde_eval_i) || !is_numeric($hasta_eval_i) || !is_numeric($codopr)) {
            http_response_code(400);
            echo json_encode(['data' => [], 'error' => true, 'message' => 'Parámetros inválidos']);
            return;
        }

        $rows = $this->despachosModel->anomalies_by_client_tickets(
            (int)$desde_eval_i,
            (int)$hasta_eval_i,
            (int)$codopr
        );

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                'fecha'          => $r['fecha'] ?? null,
                'hratrn'         => $r['hratrn'] ?? null,
                'nrotrn'         => (int)($r['nrotrn'] ?? 0),
                'nrofac'         => (int)($r['nrofac'] ?? 0),
                'factura'        => (int)($r['factura'] ?? 0),
                'serie'          => $r['serie'] ?? '',
                'conceptofac'    => $r['conceptofac'] ?? '',
                'codgas'         => (int)($r['codgas'] ?? 0),
                'estacion'       => $r['estacion'] ?? '',
                'codprd'         => (int)($r['codprd'] ?? 0),
                'nomPrd'         => $r['nomPrd'] ?? '',
                'can'            => (float)($r['can'] ?? 0),
                'mto'            => (float)($r['mto'] ?? 0),
                'codcli_d'       => (int)($r['codcli_d'] ?? 0),
                'nombreCliente'  => $r['nombreCliente'] ?? '',
                'codopr_f'       => (int)($r['codopr_f'] ?? 0),
                'isla'           => $r['isla'] ?? '',
                'responsable'    => $r['responsable'] ?? '',
                'tiptrn'         => $r['tiptrn'] ?? '',
                'datref'         => $r['datref'] ?? '',
                'satuid'         => $r['satuid'] ?? '',
                'satrfc'         => $r['satrfc'] ?? '',
                'turno'          => isset($r['nrotur']) ? substr((string)$r['nrotur'], 0, 1) : null,
            ];
        }

        http_response_code(200);
        echo json_encode(['data' => $data], JSON_INVALID_UTF8_SUBSTITUTE);

    } catch (\Throwable $e) {
        error_log('ANOMALIES CLIENT TICKETS ERROR: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode([
            'data'    => [],
            'error'   => true,
            'message' => 'Error interno al generar la lista de tickets'
        ]);
    } finally {
        ob_end_flush();
    }
}



    /**
     * @throws Exception
     */
    function control_dispatches() : void {
        $stations = $this->gasolinerasModel->get_active_stations();
        // $stations = array_filter($stations, fn($station) => !in_array($station['cod'], [ 20]));
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'control_dispatches.html', compact('stations'));

        } else {

            $from = $_POST['from'] ?? date('Y-m-d');
            $until = $_POST['until'] ?? date('Y-m-d');
            $codgas = $_POST['codgas'] == "" ? 0 : $_POST['codgas'] ;
            echo $this->twig->render($this->route . 'control_dispatches.html', compact('from', 'until', 'codgas', 'stations'));

        }
    }

    // ---- Comparativo de facturación corporativo vs estación (trabajo en segundo plano en el ApiER) ----

    /** Inicia el trabajo en el ApiER (POST from, until, codgas, modo). */
    function comparativo_iniciar() : void {
        $params = ComparativoApi::validarParametros($_POST);
        if ($params === null) {
            http_response_code(400);
            json_output(['error' => 'Parámetros inválidos: revisa las fechas (máximo ' . ComparativoApi::MAX_DIAS . ' días), la estación y el modo']);
            return;
        }
        $this->comparativoReenviar(ComparativoApi::llamar('POST', 'iniciar/', $params, 30));
    }

    /** Avance del trabajo (GET job_id). */
    function comparativo_estado() : void {
        $jobId = $_GET['job_id'] ?? '';
        if (!ComparativoApi::jobIdValido($jobId)) {
            http_response_code(400);
            json_output(['error' => 'job_id inválido']);
            return;
        }
        $this->comparativoReenviar(ComparativoApi::llamar('GET', 'estado/' . $jobId . '/', [], 20));
    }

    /** Entrega el .xlsx terminado (GET job_id), pasándolo del ApiER al navegador sin cargarlo entero en memoria. */
    function comparativo_descargar() : void {
        $jobId = $_GET['job_id'] ?? '';
        if (!ComparativoApi::jobIdValido($jobId)) {
            http_response_code(400);
            json_output(['error' => 'job_id inválido']);
            return;
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close(); // la descarga puede tardar: no bloquear otras pantallas del usuario
        }
        set_time_limit(0); // un Excel grande tarda más que max_execution_time; el tope real lo pone CURLOPT_TIMEOUT
        $status = 0;
        $longitud = null;
        $disposicion = 'attachment; filename="comparativo.xlsx"';
        $enviando = false;
        $cuerpoError = '';
        $ch = curl_init(ComparativoApi::URL_BASE . 'descargar/' . $jobId . '/');
        curl_setopt_array($ch, [
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 300,
            CURLOPT_HEADERFUNCTION => function ($ch, $linea) use (&$status, &$disposicion, &$longitud) {
                if (preg_match('#^HTTP/\S+\s+(\d{3})#', $linea, $m)) {
                    $status = (int) $m[1];
                } elseif (stripos($linea, 'Content-Length:') === 0) {
                    $longitud = (int) trim(substr($linea, strlen('Content-Length:')));
                } elseif (stripos($linea, 'Content-Disposition:') === 0) {
                    $disposicion = trim(substr($linea, strlen('Content-Disposition:')));
                }
                return strlen($linea);
            },
            CURLOPT_WRITEFUNCTION => function ($ch, $datos) use (&$status, &$disposicion, &$longitud, &$enviando, &$cuerpoError) {
                if ($status !== 200) {
                    $cuerpoError .= $datos;
                    return strlen($datos);
                }
                if (!$enviando) {
                    while (ob_get_level() > 0) {
                        ob_end_clean();
                    }
                    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
                    header('Content-Disposition: ' . $disposicion);
                    header('Cache-Control: no-store');
                    if ($longitud !== null) {
                        header('Content-Length: ' . $longitud); // si la descarga se corta, el navegador lo detecta
                    }
                    $enviando = true;
                }
                echo $datos;
                flush();
                return strlen($datos);
            },
        ]);
        curl_exec($ch);
        $errno = curl_errno($ch);
        curl_close($ch);
        if ($enviando) {
            if ($errno !== 0) {
                error_log("comparativo_descargar $jobId: descarga incompleta (curl errno $errno)");
            }
            return;
        }
        $detalle = json_decode($cuerpoError, true);
        http_response_code($status >= 400 ? $status : 502);
        json_output(['error' => is_array($detalle) && isset($detalle['detail'])
            ? $detalle['detail'] : 'No se pudo obtener el archivo del ApiER']);
    }

    /** Devuelve al navegador lo que respondió el ApiER (mismo status y cuerpo JSON). */
    private function comparativoReenviar(array $respuesta) : void {
        if ($respuesta['status'] === 0) {
            http_response_code(502);
            json_output(['error' => 'No hay conexión con el ApiER']);
            return;
        }
        http_response_code($respuesta['status']);
        header('Content-Type: application/json; charset=UTF-8');
        echo $respuesta['body'];
    }

    /** Página del reporte Despachos por facturación (la vista se mantiene independiente). */
    function dispatches_by_billing() : void {
        $stations = $this->gasolinerasModel->get_active_stations();
        $from = $_REQUEST['from'] ?? date('Y-m-d');
        $until = $_REQUEST['until'] ?? date('Y-m-d');
        $codgas = $_REQUEST['codgas'] ?? 0;
        echo $this->twig->render($this->route . 'despachos_por_facturacion.html', compact('from', 'until', 'codgas', 'stations'));
    }

    // Alias de navegación en español; conserva el endpoint API en inglés.
    function despachos_por_facturacion() : void {
        $this->dispatches_by_billing();
    }

    /**
     * Valida el contrato común de los endpoints por fecha de factura. No se
     * delega a dateToInt hasta comprobar el formato, porque DateTime acepta
     * textos relativos que no deben convertirse en filtros SQL.
     */
    private function dispatchesByBillingRequest() : ?array {
        $from = $_POST['from'] ?? '';
        $until = $_POST['until'] ?? '';
        $fromDate = is_string($from) ? DateTime::createFromFormat('!Y-m-d', $from) : false;
        $fromErrors = DateTime::getLastErrors();
        $untilDate = is_string($until) ? DateTime::createFromFormat('!Y-m-d', $until) : false;
        $untilErrors = DateTime::getLastErrors();
        $fromValid = $fromDate && ($fromErrors === false || ($fromErrors['warning_count'] === 0 && $fromErrors['error_count'] === 0))
            && $fromDate->format('Y-m-d') === $from;
        $untilValid = $untilDate && ($untilErrors === false || ($untilErrors['warning_count'] === 0 && $untilErrors['error_count'] === 0))
            && $untilDate->format('Y-m-d') === $until;

        // El rango de fecha de despacho es opcional, pero no se permite
        // aplicar solamente uno de sus extremos. Igual que las fechas de
        // factura, se valida antes de convertirlo al entero usado en SQL.
        $dispatchFrom = $_POST['dispatch_from'] ?? '';
        $dispatchUntil = $_POST['dispatch_until'] ?? '';
        $dispatchFromProvided = $dispatchFrom !== '';
        $dispatchUntilProvided = $dispatchUntil !== '';
        $dispatchFromDate = is_string($dispatchFrom) ? DateTime::createFromFormat('!Y-m-d', $dispatchFrom) : false;
        $dispatchFromErrors = DateTime::getLastErrors();
        $dispatchUntilDate = is_string($dispatchUntil) ? DateTime::createFromFormat('!Y-m-d', $dispatchUntil) : false;
        $dispatchUntilErrors = DateTime::getLastErrors();
        $dispatchFromValid = $dispatchFromDate && ($dispatchFromErrors === false || ($dispatchFromErrors['warning_count'] === 0 && $dispatchFromErrors['error_count'] === 0))
            && $dispatchFromDate->format('Y-m-d') === $dispatchFrom;
        $dispatchUntilValid = $dispatchUntilDate && ($dispatchUntilErrors === false || ($dispatchUntilErrors['warning_count'] === 0 && $dispatchUntilErrors['error_count'] === 0))
            && $dispatchUntilDate->format('Y-m-d') === $dispatchUntil;
        $dispatchRangeValid = (!$dispatchFromProvided && !$dispatchUntilProvided)
            || ($dispatchFromProvided && $dispatchUntilProvided && $dispatchFromValid && $dispatchUntilValid && $dispatchFromDate <= $dispatchUntilDate);

        $codgasRaw = $_POST['codgas'] ?? 0;
        $uuidRaw = $_POST['uuid'] ?? 0;
        $codgasValid = is_scalar($codgasRaw) && filter_var((string) $codgasRaw, FILTER_VALIDATE_INT) !== false && (int) $codgasRaw >= 0;
        $uuidValid = is_scalar($uuidRaw) && in_array((int) $uuidRaw, [0, 1, 2], true);
        $tipoCliente = $_POST['tipo_cliente'] ?? 0;
        $allowedClientTypes = [0, '0', 'cliente_credito', 'cliente_debito', 'monedero', 'contado', 'factura_global'];
        $clientTypeValid = is_scalar($tipoCliente) && in_array($tipoCliente, $allowedClientTypes, true);
        $mode = $_POST['modo_consulta'] ?? 'corpo';
        $modeValid = is_scalar($mode) && in_array($mode, ['corpo', 'estaciones'], true);

        if (!$fromValid || !$untilValid || $fromDate > $untilDate || !$dispatchRangeValid || !$codgasValid || !$uuidValid || !$clientTypeValid || !$modeValid) {
            http_response_code(400);
            json_output(['data' => [], 'error' => 'Parámetros de consulta inválidos.']);
            return null;
        }

        return [
            'from' => dateToInt($from),
            'until' => dateToInt($until),
            'dispatch_from' => $dispatchFromProvided ? dateToInt($dispatchFrom) : null,
            'dispatch_until' => $dispatchUntilProvided ? dateToInt($dispatchUntil) : null,
            'codgas' => (int) $codgasRaw,
            'uuid' => (int) $uuidRaw,
            'tipo_cliente' => $tipoCliente === '0' ? 0 : $tipoCliente,
            'modo_consulta' => $mode,
        ];
    }

    /** Las credenciales sólo se leen del catálogo en servidor y nunca salen en la respuesta. */
    private function dispatchesByBillingStations(array $filters) : array {
        if ($filters['codgas'] > 0) {
            $station = $this->gasolinerasModel->get_estations_servidor_cod_gas($filters['codgas']);
            return $station ? [$station] : [];
        }
        return $this->gasolinerasModel->get_estations_servidor() ?: [];
    }

    private function formatDispatchesByBillingRow(array &$dispatch) : void {
        $dispatch['hora_formateada'] = date('H:i', strtotime($dispatch['hora_formateada']));
        $dispatch['cliente_fac'] = $dispatch['cliente_fac'] ?? $dispatch['cliente_des'];
        $dispatch['factura'] = $dispatch['factura'] ?? $dispatch['factura_desp'];
        $dispatch['UUID'] = $dispatch['UUID'] ?? '.';
        $dispatch['codigo_cliente'] = ($dispatch['codigo_cliente'] < 0 ? '' : $dispatch['codigo_cliente']);
        $dispatch['tipo_pago'] = $dispatch['tipo_pago'] ?? $dispatch['tipo_pago_despacho'];
    }

    function datatables_dispatches_by_billing_paginated() : void {
        ini_set('memory_limit', '512M');
        $filters = $this->dispatchesByBillingRequest();
        if ($filters === null) { return; }
        // Mantener un límite total para la petición; el modelo usa un margen
        // para devolver resultados parciales antes de que PHP la termine.
        set_time_limit(300);

        $draw = isset($_POST['draw']) ? max(0, (int) $_POST['draw']) : 0;
        $start = isset($_POST['start']) ? max(0, (int) $_POST['start']) : 0;
        $length = isset($_POST['length']) ? (int) $_POST['length'] : 100;
        $length = $length > 0 ? min($length, $filters['modo_consulta'] === 'estaciones' ? 100 : 1000) : 100;
        $orderColIdx = isset($_POST['order'][0]['column']) ? (int) $_POST['order'][0]['column'] : 0;
        $orderDir = $_POST['order'][0]['dir'] ?? 'asc';
        $orderColKey = $_POST['columns'][$orderColIdx]['data'] ?? 'fecha';

        $columnSearches = [];
        if (!empty($_POST['columns']) && is_array($_POST['columns'])) {
            foreach ($_POST['columns'] as $col) {
                if (isset($col['data'], $col['search']['value']) && is_scalar($col['data']) && is_scalar($col['search']['value']) && $col['search']['value'] !== '') {
                    $columnSearches[(string) $col['data']] = mb_substr((string) $col['search']['value'], 0, 250);
                }
            }
        }
        $globalSearch = is_scalar($_POST['search']['value'] ?? '') ? mb_substr((string) ($_POST['search']['value'] ?? ''), 0, 250) : '';

        if ($filters['modo_consulta'] === 'estaciones') {
            $stations = $this->dispatchesByBillingStations($filters);
            if (!$stations) { json_output(['draw'=>$draw,'recordsTotal'=>0,'recordsFiltered'=>0,'data'=>[],'stationErrors'=>[],'error'=>'No hay estaciones configuradas para la consulta.']); return; }
            $result = $this->despachosModel->dispatches_by_billing_stations_paginated($filters['from'], $filters['until'], $stations, $filters['uuid'], $filters['tipo_cliente'], $start, $length, is_scalar($orderColKey) ? (string)$orderColKey : 'fecha', is_scalar($orderDir) ? (string)$orderDir : 'asc', $columnSearches, $globalSearch, $filters['dispatch_from'], $filters['dispatch_until'], microtime(true) + 285);
        } else {
            $result = $this->despachosModel->control_dispatches_by_billing_paginated(
                $filters['from'], $filters['until'], $filters['codgas'], $filters['uuid'], $filters['tipo_cliente'],
                $start, $length, is_scalar($orderColKey) ? (string) $orderColKey : 'fecha', is_scalar($orderDir) ? (string) $orderDir : 'asc',
                $columnSearches, $globalSearch, $filters['dispatch_from'], $filters['dispatch_until']
            );
        }
        foreach ($result['data'] as &$dispatch) { $this->formatDispatchesByBillingRow($dispatch); }
        unset($dispatch);
        $response=['draw' => $draw, 'recordsTotal' => $result['recordsTotal'], 'recordsFiltered' => $result['recordsFiltered'], 'data' => $result['data']];
        if ($filters['modo_consulta'] === 'estaciones') { $response['stationErrors']=$result['stationErrors'] ?? []; if (!empty($result['error'])) $response['error']=$result['error']; }
        json_output($response);
    }

    function export_dispatches_by_billing_excel() : void {
        ini_set('memory_limit', '512M');
        set_time_limit(0);
        $filters = $this->dispatchesByBillingRequest();
        if ($filters === null) { return; }

        $orderColIdx = isset($_POST['order'][0]['column']) ? (int) $_POST['order'][0]['column'] : 0;
        $orderDir = $_POST['order'][0]['dir'] ?? 'asc';
        $orderColKey = $_POST['columns'][$orderColIdx]['data'] ?? 'fecha';
        $columnSearches = [];
        if (!empty($_POST['columns']) && is_array($_POST['columns'])) {
            foreach ($_POST['columns'] as $col) {
                if (isset($col['data'], $col['search']['value']) && is_scalar($col['data']) && is_scalar($col['search']['value']) && $col['search']['value'] !== '') {
                    $columnSearches[(string) $col['data']] = mb_substr((string) $col['search']['value'], 0, 250);
                }
            }
        }
        $globalSearch = is_scalar($_POST['search']['value'] ?? '') ? mb_substr((string) ($_POST['search']['value'] ?? ''), 0, 250) : '';
        $dispatches = $filters['modo_consulta'] === 'estaciones'
            ? $this->despachosModel->stream_dispatches_by_billing_stations($filters['from'], $filters['until'], $this->dispatchesByBillingStations($filters), $filters['uuid'], $filters['tipo_cliente'], is_scalar($orderColKey) ? (string)$orderColKey : 'fecha', is_scalar($orderDir) ? (string)$orderDir : 'asc', $columnSearches, $globalSearch, $filters['dispatch_from'], $filters['dispatch_until'])
            : $this->despachosModel->stream_dispatches_by_billing_all($filters['from'], $filters['until'], $filters['codgas'], $filters['uuid'], $filters['tipo_cliente'], is_scalar($orderColKey) ? (string)$orderColKey : 'fecha', is_scalar($orderDir) ? (string)$orderDir : 'asc', $columnSearches, $globalSearch, $filters['dispatch_from'], $filters['dispatch_until']);
        try { $dispatches->valid(); }
        catch (Throwable $e) { http_response_code(500); json_output(['error' => 'No se pudo generar el Excel. Intentelo nuevamente.']); return; }

        $tempFolder = ROOT . 'temp';
        if (!is_dir($tempFolder)) { @mkdir($tempFolder, 0775, true); }
        if (!is_dir($tempFolder) || !is_writable($tempFolder)) {
            http_response_code(500);
            json_output(['error' => 'No se pudo generar el Excel: la carpeta temporal no está disponible.']);
            return;
        }
        $headers = ['Fecha despacho', 'Hora', 'Turno', 'Despacho', 'Producto', 'Estacion', 'Empresa', 'Cliente', 'Cantidad', 'Importe', 'Precio', 'Despachador', 'Pago', 'Factura', 'Fecha Factura', 'UUID', 'Notas', 'Rut', 'Denominacion', 'Codigo', 'Tipo', 'Vehiculo', 'Placas'];
        $fields = ['fecha', 'hora_formateada', 'turno', 'despacho', 'producto', 'estacion', 'empresa', 'cliente_fac', 'cantidad', 'importe', 'precio', 'despachador', 'tipo_pago', 'factura', 'FechaFactura', 'UUID', 'txtref', 'rut', 'denominacion', 'codigo_cliente', 'tipo_cliente', 'vehiculo', 'placas'];
        $options = new SpoutXlsxOptions();
        $options->setTempFolder($tempFolder);
        $options->DEFAULT_COLUMN_WIDTH = 16;
        $writer = new SpoutXlsxWriter($options);
        $writer->openToBrowser('Despachos_por_facturacion.xlsx');
        $writer->getCurrentSheet()->setName('Despachos por facturación');
        $writer->addRow(SpoutRow::fromValues($headers, (new SpoutStyle())->setFontBold()));
        foreach ($dispatches as $dispatch) {
            $this->formatDispatchesByBillingRow($dispatch);
            $values = [];
            foreach ($fields as $field) { $value = $dispatch[$field] ?? ''; $values[] = is_numeric($value) ? $value + 0 : $value; }
            $writer->addRow(SpoutRow::fromValues($values));
        }
        $writer->close();
        exit;
    }

    function export_dispatches_by_billing_csv() : void {
        set_time_limit(0);
        $filters = $this->dispatchesByBillingRequest();
        if ($filters === null) { return; }

        $orderColIdx = isset($_POST['order'][0]['column']) ? (int) $_POST['order'][0]['column'] : 0;
        $orderDir = $_POST['order'][0]['dir'] ?? 'asc';
        $orderColKey = $_POST['columns'][$orderColIdx]['data'] ?? 'fecha';
        $columnSearches = [];
        if (!empty($_POST['columns']) && is_array($_POST['columns'])) {
            foreach ($_POST['columns'] as $col) {
                if (isset($col['data'], $col['search']['value']) && is_scalar($col['data']) && is_scalar($col['search']['value']) && $col['search']['value'] !== '') {
                    $columnSearches[(string) $col['data']] = mb_substr((string) $col['search']['value'], 0, 250);
                }
            }
        }
        $globalSearch = is_scalar($_POST['search']['value'] ?? '') ? mb_substr((string) ($_POST['search']['value'] ?? ''), 0, 250) : '';

        try {
            $dispatches = $filters['modo_consulta'] === 'estaciones'
                ? $this->despachosModel->stream_dispatches_by_billing_stations($filters['from'], $filters['until'], $this->dispatchesByBillingStations($filters), $filters['uuid'], $filters['tipo_cliente'], is_scalar($orderColKey) ? (string)$orderColKey : 'fecha', is_scalar($orderDir) ? (string)$orderDir : 'asc', $columnSearches, $globalSearch, $filters['dispatch_from'], $filters['dispatch_until'])
                : $this->despachosModel->stream_dispatches_by_billing_all($filters['from'], $filters['until'], $filters['codgas'], $filters['uuid'], $filters['tipo_cliente'], is_scalar($orderColKey) ? (string)$orderColKey : 'fecha', is_scalar($orderDir) ? (string)$orderDir : 'asc', $columnSearches, $globalSearch, $filters['dispatch_from'], $filters['dispatch_until']);
            $dispatches->valid();
        } catch (Throwable $e) {
            http_response_code(500);
            json_output(['error' => 'No se pudo generar el CSV. Intentelo nuevamente.']);
            return;
        }

        $output = fopen('php://output', 'wb');
        if ($output === false) {
            http_response_code(500);
            json_output(['error' => 'No se pudo generar el CSV. Intentelo nuevamente.']);
            return;
        }

        $headers = ['Fecha despacho', 'Hora', 'Turno', 'Despacho', 'Producto', 'Estacion', 'Empresa', 'Cliente', 'Cantidad', 'Importe', 'Precio', 'Despachador', 'Pago', 'Factura', 'Fecha Factura', 'UUID', 'Notas', 'Rut', 'Denominacion', 'Codigo', 'Tipo', 'Vehiculo', 'Placas'];
        $fields = ['fecha', 'hora_formateada', 'turno', 'despacho', 'producto', 'estacion', 'empresa', 'cliente_fac', 'cantidad', 'importe', 'precio', 'despachador', 'tipo_pago', 'factura', 'FechaFactura', 'UUID', 'txtref', 'rut', 'denominacion', 'codigo_cliente', 'tipo_cliente', 'vehiculo', 'placas'];
        $numericFields = ['cantidad', 'importe', 'precio', 'despacho', 'codigo_cliente'];

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="Despachos_por_facturacion.csv"');
        echo "\xEF\xBB\xBF";
        fputcsv($output, $headers, ';', '"', '', "\r\n");

        foreach ($dispatches as $dispatch) {
            $this->formatDispatchesByBillingRow($dispatch);
            $values = [];
            foreach ($fields as $field) {
                $value = $dispatch[$field] ?? '';
                if (in_array($field, $numericFields, true) && is_numeric($value)) {
                    $values[] = $value + 0;
                    continue;
                }
                $value = (string) $value;
                // Excel puede ignorar espacios y controles iniciales al
                // interpretar una celda. Neutralizar también esos prefijos
                // evita que texto como "\t=FORMULA()" se ejecute al abrir CSV.
                $values[] = preg_match('/^[\x00-\x20]*[=+\-@]/', $value) ? "'" . $value : $value;
            }
            fputcsv($output, $values, ';', '"', '', "\r\n");
        }
        fclose($output);
        exit;
    }

    function overal_invoice_out_table(){
        ini_set('memory_limit', '512M'); // o más si lo necesitas, como '1024M'
        set_time_limit(300); // 300 segundos = 5 minutos. Puedes subirlo más si hace falta.
        $data = [];
        $codgas = $_POST['codgas'];
        $status = $_POST['status'];
        $estations= $this->gasolinerasModel->get_estations_servidor();
        if ($codgas != 0) {
            // Filtrar estaciones para quedarse solo con la que coincide con el codgas
            $estations = array_filter($estations, function($station) use ($codgas) {
                return $station['codigo'] == $codgas;
            });
        }
        if ($invoices = $this->despachosModel->overal_invoice_out_table(dateToInt($_POST['from']), dateToInt($_POST['until']), $estations, $status)) {
            foreach ($invoices as $invoice) {
                $fechasConcatenadas = explode(', ', $invoice['FechasConcatenadas']);  // Convierte las fechas concatenadas en un arreglo
                $fechaFactura = $invoice['vigencia'];  // Suponiendo que 'vigencia' es una fecha en formato 'YYYY-MM-DD'
                $fechasConColor = '';
                foreach ($fechasConcatenadas as $fecha) {
                    if (date('Y-m', strtotime($fecha)) !== date('Y-m', strtotime($fechaFactura))) {
                        $colorClass = 'fecha-roja';
                    } else {
                        $colorClass = 'fecha-normal';
                    }
                    $fechasConColor .= '<span class=" ' . $colorClass . '">' . $fecha . '</span> <br>';
                }
                $data[] = array(
                    'nro'                => $invoice['nro'],
                    'factura'            => $invoice['factura'],
                    'satuid'             => $invoice['satuid'],
                    'tip'                => $invoice['tip'],
                    'fecha'              => $invoice['fecha'],
                    'vigencia'           => $invoice['vigencia'],
                    'FechasConcatenadas' => $fechasConColor,  // Cadena HTML con fechas únicas
                    // 'FechasConcatenadas' => $invoice['FechasConcatenadas'],  // Cadena HTML con fechas únicas
                    'txtref'             => $invoice['txtref'],
                    'TipoPago'           => $invoice['TipoPago'],
                    'NrotrnConcatenados' => $invoice['NrotrnConcatenados'] ,
                    'estacion'           => $invoice['estacion'],
                    'estado'           => $invoice['estado'],
                    'estacion'           => $invoice['estacion']
                );
            }
        }
        json_output(array("data" => $data));
    }

    /** Fecha 'Y-m-d' estricta (no acepta textos relativos ni fechas imposibles como 2026-02-30). */
    private function parseIsoDate(mixed $value) : ?DateTime {
        if (!is_string($value)) { return null; }
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return ($date && $date->format('Y-m-d') === $value) ? $date : null;
    }

    /**
     * Valida los filtros comunes de las pestañas de Control de Despachos
     * (from, until, codgas y, si $withFlags, uuid y billed) ANTES de usarlos:
     * dateToInt() acepta cualquier texto de DateTime ("tomorrow", "+1 year") y
     * un uuid/billed no numérico llegaba al modelo y reventaba con TypeError.
     * Si algo es inválido responde 400 en JSON y devuelve null.
     *
     * @return array{from:int,until:int,from_date:string,until_date:string,codgas:int,uuid:int,billed:int}|null
     */
    private function controlDispatchesFilters(bool $withFlags = true) : ?array {
        $from  = $this->parseIsoDate($_POST['from'] ?? null);
        $until = $this->parseIsoDate($_POST['until'] ?? null);
        $codgasRaw = $_POST['codgas'] ?? 0;
        $codgasOk  = is_scalar($codgasRaw) && filter_var((string) $codgasRaw, FILTER_VALIDATE_INT) !== false && (int) $codgasRaw >= 0;

        $flags = ['uuid' => 0, 'billed' => 0];
        $flagsOk = true;
        if ($withFlags) {
            foreach ($flags as $name => $_) {
                $raw = $_POST[$name] ?? 0;
                if (is_scalar($raw) && in_array((string) $raw, ['0', '1', '2'], true)) {
                    $flags[$name] = (int) $raw;
                } else {
                    $flagsOk = false;
                }
            }
        }

        if (!$from || !$until || $from > $until || !$codgasOk || !$flagsOk) {
            http_response_code(400);
            json_output(['data' => [], 'error' => 'Parámetros de consulta inválidos.']);
            return null;
        }

        return [
            'from'       => dateToInt($from->format('Y-m-d')),
            'until'      => dateToInt($until->format('Y-m-d')),
            'from_date'  => $from->format('Y-m-d'),
            'until_date' => $until->format('Y-m-d'),
            'codgas'     => (int) $codgasRaw,
            'uuid'       => $flags['uuid'],
            'billed'     => $flags['billed'],
        ];
    }

    function datatables_dispatches() : void {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);
        $filters = $this->controlDispatchesFilters();
        if ($filters === null) { return; }
        $tipo_cliente=0;

        $dispatches = $this->despachosModel->control_dispatches2($filters['from'], $filters['until'], $filters['codgas'], $filters['uuid'], $tipo_cliente, $filters['billed']);
        if (!$dispatches) {
            json_output(array("data" => []));
            return;
        }

        // Transformar cada fila EN SITIO (por referencia) para no mantener
        // una segunda copia completa del dataset en memoria.
        foreach ($dispatches as &$dispatch) {
            $dispatch['hora_formateada'] = date("H:i", strtotime($dispatch['hora_formateada']));
            $dispatch['cliente_fac']     = $dispatch['cliente_fac']   ?? $dispatch['cliente_des'];
            $dispatch['factura']         = $dispatch['factura']       ?? $dispatch['factura_desp'];
            $dispatch['UUID']            = $dispatch['UUID']          ?? ".";
            $dispatch['codigo_cliente']  = ($dispatch['codigo_cliente'] < 0 ? "" : $dispatch['codigo_cliente']);
            $dispatch['tipo_pago']       = $dispatch['tipo_pago']     ?? $dispatch['tipo_pago_despacho'];

            // Liberar columnas auxiliares que el frontend no utiliza.
            unset(
                $dispatch['gasfac'],
                $dispatch['nrofac'],
                $dispatch['factura_desp'],
                $dispatch['UUID_fac'],
                $dispatch['UUID_dep'],
                $dispatch['tipval']
            );
        }
        unset($dispatch); // romper la referencia del último elemento

        json_output(array("data" => $dispatches));
    }

    /**
     * Versión server-side (paginada) del reporte diario corporativo.
     * Sustituye la carga client-side que reventaba la memoria con rangos amplios:
     * solo procesa y devuelve la página visible. Responde el formato que espera
     * DataTables: {draw, recordsTotal, recordsFiltered, data}.
     */
    function datatables_dispatches_paginated() : void {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $filters = $this->controlDispatchesFilters();
        if ($filters === null) { return; }

        $draw   = isset($_POST['draw'])   ? (int) $_POST['draw']   : 0;
        $start  = isset($_POST['start'])  ? (int) $_POST['start']  : 0;
        $length = isset($_POST['length']) ? (int) $_POST['length'] : 100;

        $codgas = $filters['codgas'];
        $billed = $filters['billed'];
        $uuid   = $filters['uuid'];
        $tipo_cliente = 0;

        // Orden solicitado por DataTables.
        $orderColIdx = isset($_POST['order'][0]['column']) ? (int) $_POST['order'][0]['column'] : 0;
        $orderDir    = $_POST['order'][0]['dir'] ?? 'asc';
        $orderColKey = $_POST['columns'][$orderColIdx]['data'] ?? 'fecha';

        // Búsquedas por columna + búsqueda global.
        $columnSearches = [];
        if (!empty($_POST['columns']) && is_array($_POST['columns'])) {
            foreach ($_POST['columns'] as $col) {
                if (isset($col['data'], $col['search']['value']) && $col['search']['value'] !== '') {
                    $columnSearches[$col['data']] = $col['search']['value'];
                }
            }
        }
        $globalSearch = $_POST['search']['value'] ?? '';

        $result = $this->despachosModel->control_dispatches2_paginated(
            $filters['from'], $filters['until'],
            $codgas, $uuid, $tipo_cliente, $billed,
            $start, $length, $orderColKey, $orderDir, $columnSearches, $globalSearch,
            max(0, (int) ($_POST['total_hint'] ?? 0))
        );

        // Transformar SOLO la página actual (decenas de filas, no todo el dataset).
        foreach ($result['data'] as &$dispatch) {
            $dispatch['hora_formateada'] = date("H:i", strtotime($dispatch['hora_formateada']));
            $dispatch['cliente_fac']     = $dispatch['cliente_fac']   ?? $dispatch['cliente_des'];
            $dispatch['factura']         = $dispatch['factura']       ?? $dispatch['factura_desp'];
            $dispatch['UUID']            = $dispatch['UUID']          ?? ".";
            $dispatch['codigo_cliente']  = ($dispatch['codigo_cliente'] < 0 ? "" : $dispatch['codigo_cliente']);
            $dispatch['tipo_pago']       = $dispatch['tipo_pago']     ?? $dispatch['tipo_pago_despacho'];
        }
        unset($dispatch);

        json_output([
            'draw'            => $draw,
            'recordsTotal'    => $result['recordsTotal'],
            'recordsFiltered' => $result['recordsFiltered'],
            'data'            => $result['data'],
        ]);
    }

    /**
     * Exporta a Excel TODAS las filas que cumplen los filtros/búsquedas actuales
     * del reporte Control Despachos - Corporativo (no solo la página visible).
     * Recibe el mismo payload que arma DataTables (table.ajax.params()), por lo
     * que respeta los mismos filtros que ve el usuario en pantalla.
     *
     * Escribe con OpenSpout en streaming: cada fila viaja del cursor de la BD
     * directo al XLSX sin materializar el dataset en memoria, por lo que no hay
     * límite de registros (antes PhpSpreadsheet armaba todo el archivo en RAM y
     * obligaba a rechazar rangos de más de 30,000 filas). Si se rebasa el máximo
     * de filas por hoja de Excel (1,048,576), OpenSpout continúa en otra hoja.
     */
    function export_dispatches_excel() : void {
        ini_set('memory_limit', '512M');
        set_time_limit(0);

        $filters = $this->controlDispatchesFilters();
        if ($filters === null) { return; }

        $codgas = $filters['codgas'];
        $billed = $filters['billed'];
        $uuid   = $filters['uuid'];
        $tipo_cliente = 0;

        $orderColIdx = isset($_POST['order'][0]['column']) ? (int) $_POST['order'][0]['column'] : 0;
        $orderDir    = $_POST['order'][0]['dir'] ?? 'asc';
        $orderColKey = $_POST['columns'][$orderColIdx]['data'] ?? 'fecha';

        $columnSearches = [];
        if (!empty($_POST['columns']) && is_array($_POST['columns'])) {
            foreach ($_POST['columns'] as $col) {
                if (isset($col['data'], $col['search']['value']) && $col['search']['value'] !== '') {
                    $columnSearches[$col['data']] = $col['search']['value'];
                }
            }
        }
        $globalSearch = $_POST['search']['value'] ?? '';
        $from = $filters['from'];
        $until = $filters['until'];

        // Mismo orden/etiquetas que el encabezado de la tabla en pantalla.
        $headers = [
            'Fecha', 'Hora', 'Turno', 'Despacho', 'Producto', 'Estacion', 'Empresa',
            'Cliente', 'Cantidad', 'Importe', 'Precio', 'Despachador', 'Pago',
            'Factura', 'Fecha Factura', 'UUID', 'Notas', 'Rut', 'Denominacion',
            'Codigo', 'Tipo', 'Vehiculo', 'Placas',
        ];
        $fields = [
            'fecha', 'hora_formateada', 'turno', 'despacho', 'producto', 'estacion', 'empresa',
            'cliente_fac', 'cantidad', 'importe', 'precio', 'despachador', 'tipo_pago',
            'factura', 'FechaFactura', 'UUID', 'txtref', 'rut', 'denominacion',
            'codigo_cliente', 'tipo_cliente', 'vehiculo', 'placas',
        ];

        $dispatches = $this->despachosModel->stream_dispatches2_all(
            $from, $until, $codgas, $uuid, $tipo_cliente, $billed,
            $orderColKey, $orderDir, $columnSearches, $globalSearch
        );
        // Ejecutar la consulta (hasta la primera fila) ANTES de enviar headers:
        // si la BD falla, todavía podemos responder JSON de error en vez de
        // mandar un archivo truncado con status 200.
        try {
            $dispatches->valid();
        } catch (Throwable $e) {
            http_response_code(500);
            json_output(['error' => 'No se pudo generar el Excel. Intentelo nuevamente.']);
            return;
        }

        // OpenSpout arma el XLSX en archivos temporales antes de enviarlo. En
        // IIS el usuario del app pool no puede escribir en C:\Windows\TEMP (la
        // carpeta temporal por defecto), así que usamos una propia dentro de
        // la aplicación.
        $tempFolder = ROOT . 'temp';
        if (!is_dir($tempFolder)) {
            @mkdir($tempFolder, 0775, true);
        }
        if (!is_dir($tempFolder) || !is_writable($tempFolder)) {
            http_response_code(500);
            json_output(['error' => 'No se pudo generar el Excel: la carpeta temporal "' . $tempFolder .
                                    '" no existe o no tiene permisos de escritura para el usuario del servidor web.']);
            return;
        }

        $options = new SpoutXlsxOptions();
        $options->setTempFolder($tempFolder);
        $options->DEFAULT_COLUMN_WIDTH = 16;
        $writer = new SpoutXlsxWriter($options);
        $writer->openToBrowser('Control_Despachos_Corporativo.xlsx');
        $writer->getCurrentSheet()->setName('Control Despachos');

        $bold = (new SpoutStyle())->setFontBold();
        $writer->addRow(SpoutRow::fromValues($headers, $bold));

        foreach ($dispatches as $d) {
            $d['hora_formateada'] = date("H:i", strtotime($d['hora_formateada']));
            $d['cliente_fac']     = $d['cliente_fac']   ?? $d['cliente_des'];
            $d['factura']         = $d['factura']       ?? $d['factura_desp'];
            $d['UUID']            = $d['UUID']          ?? ".";
            $d['codigo_cliente']  = ($d['codigo_cliente'] < 0 ? "" : $d['codigo_cliente']);
            $d['tipo_pago']       = $d['tipo_pago']     ?? $d['tipo_pago_despacho'];

            $values = [];
            foreach ($fields as $field) {
                $v = $d[$field] ?? '';
                // sqlsrv entrega los numéricos como texto; convertirlos para que
                // Excel los trate como números (igual que hacía PhpSpreadsheet).
                $values[] = is_numeric($v) ? $v + 0 : $v;
            }
            $writer->addRow(SpoutRow::fromValues($values));
        }

        $writer->close();
        exit;
    }

    /**
     * Resumen de Factura Global para los collapses del reporte. Se calcula con un
     * GROUP BY ligero en SQL (no trae el detalle), reemplazando el agruparPorFactura
     * que recorría todo el dataset en el navegador.
     */
    function factura_global_summary() : void {
        $filters = $this->controlDispatchesFilters();
        if ($filters === null) { return; }
        $rows = $this->despachosModel->factura_global_summary(
            $filters['from'], $filters['until'],
            $filters['codgas'], $filters['uuid'], 0, $filters['billed']
        );
        json_output(array("data" => $rows));
    }

    function datatables_dispatches_est() : void {
        ini_set('max_execution_time', 5000);
        ini_set('memory_limit', '1024M');
        set_time_limit(0); // sin límite
        $filters = $this->controlDispatchesFilters();
        if ($filters === null) { return; }
        $codgas = $filters['codgas'];
        $billed = $filters['billed'];
        $uuid   = $filters['uuid'];
        $tipo_cliente=0;
        $from  = $filters['from'];
        $until = $filters['until'];
        $estation= $this->gasolinerasModel->get_estations_servidor_cod_gas($codgas);
        if (empty($estation)) {
            json_output(array("data" => [], "error" => "No se encontró la estación seleccionada (codgas $codgas)."));
            return;
        }

        // Camino principal: conexión directa al SQL Server de la estación
        // (sin API intermedio: evita el doble viaje decode/encode de ~20MB de JSON).
        $rows = null;
        try {
            $rows = $this->despachosModel->control_dispatches_est_direct($from, $until, $uuid, $billed, $estation);
        } catch (\Throwable $e) {
            error_log("datatables_dispatches_est: conexión directa a {$estation['servidor']} falló: " . $e->getMessage());
        }

        // Respaldo: OPENQUERY a través del servidor central (linked server).
        if ($rows === null) {
            try {
                // El modelo espera una LISTA de estaciones; aquí solo se consulta una.
                $rows = $this->despachosModel->control_dispatches_est($from, $until, $codgas, $uuid, $tipo_cliente, $billed, [$estation]) ?: [];
            } catch (\Throwable $e) {
                error_log("datatables_dispatches_est: consulta por linked server falló: " . $e->getMessage());
                json_output(array("data" => [], "error" => "No se pudo obtener la información de despachos. Intente de nuevo."));
                return;
            }
        }

        if (empty($rows)) {
            json_output(array("data" => []));
            return;
        }

        // Sin recorridos en PHP: el SQL ya entrega las 24 columnas finales con
        // hora HH:mm, coalesce de cliente/factura/UUID/pago y código de cliente.
        json_output_gzip(array("data" => $rows));
    }

   

    function pivot_daily_dispatches_table() : void {
        $data = [];
        $dates = [];
        $filters = $this->controlDispatchesFilters(false);
        if ($filters === null) { return; }
        $codgas = $filters['codgas'];
        if ($dispatches = $this->despachosModel->pivot_daily_dispatches_table($filters['from'], $filters['until'], $codgas)) {
            foreach ($dispatches as $dispatch) {
                $estacion = $dispatch['estacion'];
                $codgas = $dispatch['codgas'];
                $fecha = $dispatch['fecha'];
                if (!isset($data[$estacion])) { $data[$estacion] = ['estacion' => $estacion]; } // Si la estación no existe en el array, inicialízala
                if (!in_array($fecha, $dates)) { $dates[] = $fecha; } // Guardar las fechas para crear dinámicamente las columnas
                $factura_global_value = number_format($dispatch['factura_global'], 2, '.', ',');
                $factura_global_class = ($dispatch['factura_global'] == null || $dispatch['factura_global'] == 0) ? 'bg-danger text-white' : '';
                $data[$estacion][$fecha . '_cliente_credito'] = '<a href="javascript:void(0);" onClick="DispachesTypeModal(\''. $dispatch['fecha'] .'\',\''.$dispatch['codgas'].'\',\'cliente_credito\' )">'. number_format($dispatch['cliente_credito'], 2, '.', ','). '<a>';
                $data[$estacion][$fecha . '_cliente_debito']  = '<a href="javascript:void(0);" onClick="DispachesTypeModal(\''. $dispatch['fecha'] .'\',\''.$dispatch['codgas'].'\',\'cliente_debito\' )">'. number_format($dispatch['cliente_debito'], 2, '.', ','). '<a>';
                $data[$estacion][$fecha . '_monedero']        = '<a href="javascript:void(0);" onClick="DispachesTypeModal(\''. $dispatch['fecha'] .'\',\''.$dispatch['codgas'].'\',\'monedero\' )">'. number_format($dispatch['monedero'], 2, '.', ','). '<a>';
                $data[$estacion][$fecha . '_contado']         = '<a href="javascript:void(0);" onClick="DispachesTypeModal(\''. $dispatch['fecha'] .'\',\''.$dispatch['codgas'].'\',\'contado\' )">'. number_format($dispatch['contado'], 2, '.', ','). '<a>';
                $data[$estacion][$fecha . '_factura_global']  = '<a href="javascript:void(0);" onClick="DispachesTypeModal(\''. $dispatch['fecha'] .'\',\''.$dispatch['codgas'].'\',\'factura_global\' )" class="'.$factura_global_class.'">'. $factura_global_value . '<a>';
                $data[$estacion][$fecha . '_NA']              = '<a href="javascript:void(0);" onClick="DispachesTypeModal(\''. $dispatch['fecha'] .'\',\''.$dispatch['codgas'].'\',\'N/A\' )">'. number_format($dispatch['N/A'], 2, '.', ','). '<a>';
            }
        }
        // Enviar la respuesta en formato JSON
        json_output([
            "data" => array_values($data),  // Convierte los datos en un array de valores
            "dates" => $dates  // Devuelve el array de fechas para las columnas dinámicas
        ]);
    }


    /**
     * Factura Global diaria por estación. Cada estación es una columna con la
     * llave 'e' + código de estación (el JS arma las columnas con la misma
     * llave a partir de su selector), así que ya no hay una lista fija de
     * estaciones aquí: cualquier estación con base configurada sale sola.
     */
    function pivot_facturacion_diaria_table() : void {
        $filters = $this->controlDispatchesFilters(false);
        if ($filters === null) { return; }

        $codgas = $filters['codgas'];
        $estations = $this->gasolinerasModel->get_estations_servidor() ?: [];
        if ($codgas != 0) {
            // Filtrar estaciones para quedarse solo con la que coincide con el codgas
            $estations = array_values(array_filter($estations, function($station) use ($codgas) {
                return (int) $station['codigo'] === $codgas;
            }));
        }

        $data = [];
        if ($estations && $dispatches = $this->despachosModel->pivot_facturacion_diaria_table($filters['from'], $filters['until'], $filters['from_date'], $filters['until_date'], $estations)) {
            foreach ($dispatches as $dispatch) {
                $row = ['fecha' => $dispatch['fecha']];
                foreach ($estations as $station) {
                    // El modelo nombra la columna del pivot con el nombre sin espacios.
                    $column = str_replace(' ', '_', (string) $station['estacion_nombre']);
                    $row['e' . (int) $station['codigo']] = self::format_value($dispatch[$column] ?? 0);
                }
                $data[] = $row;
            }
        }
        json_output(array("data" => $data));
    }
    function format_value($value) {
        if ($value == 0) {
            return '<span class="text-danger  text-end p-1">' . number_format($value, 2, '.', ',') . '</span>';
        }
        return '<span class="text-end">' . number_format($value, 2, '.', ',') . '</span>';
    }
    function pivot_dispatches_table() : void {
        $data = [];
        $filters = $this->controlDispatchesFilters(false);
        if ($filters === null) { return; }
        if ($dispatches = $this->despachosModel->pivot_dispatches($filters['from'], $filters['until'], $filters['codgas'])) {
            foreach ($dispatches as $dispatch) {
                $data[] = array(
                   'estacion'            => $dispatch['estacion'],
                    'cliente_credito'    => $dispatch['cliente_credito'],
                    'cliente_debito'     => $dispatch['cliente_debito'],
                    'monedero'           => $dispatch['monedero'],
                    'contado'            => $dispatch['contado'],
                    'factura_global'     => $dispatch['factura_global'],
                    'N_A'                => $dispatch['N/A'],
                    'total'               => $dispatch['total'],
                );
            }
        }

        echo json_encode(array("data" => $data));

    }


    /**
     * Datos de views/income/invoiced_dispatched.html. Siempre filtra a despachos
     * facturados (billed = 2); uuid: 0 = todos, 1 = sin timbrar, 2 = timbrados.
     */
    function datatables_dispatches_invoiced() : void {
        $data = [];
        $from   = (string) ($_POST['from'] ?? '');
        $until  = (string) ($_POST['until'] ?? '');
        $codgas = (int) ($_POST['codgas'] ?? 0);
        $uuid   = in_array((string) ($_POST['uuid'] ?? '0'), ['0', '1', '2'], true) ? (int) $_POST['uuid'] : 0;
        $billed = 2;
        $tipo_cliente = 0;

        $isDate = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false;
        if (!$isDate($from) || !$isDate($until)) {
            http_response_code(400);
            json_output(['error' => 'Las fechas no son válidas.']);
            return;
        }
        if ($from > $until) {
            http_response_code(400);
            json_output(['error' => 'La fecha de inicio no puede ser posterior a la fecha final.']);
            return;
        }
        $days = (int) (new DateTime($from))->diff(new DateTime($until))->days + 1;
        if ($codgas === 0 && $days > self::INVOICED_DISPATCHED_MAX_DAYS_ALL) {
            http_response_code(400);
            json_output(['error' => 'Con todas las estaciones el rango máximo es de ' . self::INVOICED_DISPATCHED_MAX_DAYS_ALL . ' días. Elija una estación o acorte el rango.']);
            return;
        }

        if ($dispatches = $this->despachosModel->control_dispatches_invoiced(dateToInt($from), dateToInt($until), $codgas, $uuid, $tipo_cliente, $billed)) {

            foreach ($dispatches as $dispatch) {
                $data[] = array(
                   'fecha'                    => $dispatch['fecha'],
                    'hora_formateada'         => date("H:i", strtotime($dispatch['hora_formateada'])),
                    'turno'                   => $dispatch['turno'],
                    'despacho'                => $dispatch['despacho'],
                    'producto'                => $dispatch['producto'],
                    'estacion'                => $dispatch['estacion'],
                    'empresa'                 => $dispatch['empresa'],
                    'cliente_des'             => $dispatch['cliente_des'],
                    'cliente_fac'             => $dispatch['cliente_fac']??$dispatch['cliente_des'],
                    'cantidad'                => $dispatch['cantidad'],
                    'importe'                 => $dispatch['importe'],
                    'precio'                  => $dispatch['precio'],
                    'UUID_sat'                => $dispatch['UUID_sat'],
                    'FechaTimbrado'           => $dispatch['FechaTimbrado'],
                    'factura'                 => $dispatch['factura']??$dispatch['factura_desp'],
                    'UUID'                    => $dispatch['UUID'] ?? '',
                    'serie_folio'             => $dispatch['serie_folio'],
                    'rfc_cfdi'                => $dispatch['rfc_cfdi'],
                    'subtotal'                => $dispatch['subtotal'],
                    'ieps'                    => $dispatch['ieps'],
                    'iva'                     => $dispatch['iva'],
                    'tasa_iva'                => $dispatch['tasa_iva'],
                    'rut'                     => $dispatch['rut'],
                    'txtref'                  => $dispatch['txtref'],
                    'denominacion'            => $dispatch['denominacion'],
                    'codigo_cliente'          => ($dispatch['codigo_cliente'] < 0 ? "" : $dispatch['codigo_cliente']),
                    'codval'                  => $dispatch['codval'],
                    'tipo_cliente'            => $dispatch['tipo_cliente'],
                    'tipo_pago'               => $dispatch['tipo_pago']??$dispatch['tipo_pago_despacho'],
                    'tipo_pago_despacho'      => $dispatch['tipo_pago_despacho'],
                );
            }
        }
        json_output(array("data" => $data));
    }

    function DispachesTypeModal(){

        $day    = $this->parseIsoDate($_POST['fecha'] ?? null);
        $codgasRaw = $_POST['codgas'] ?? '';
        if (!$day || !is_scalar($codgasRaw) || filter_var((string) $codgasRaw, FILTER_VALIDATE_INT) === false || (int) $codgasRaw < 0) {
            http_response_code(400);
            echo 'Parámetros de consulta inválidos.';
            return;
        }
        $codgas = (int) $codgasRaw;
        $from = $until = $day->format('Y-m-d');
        $tipo_cliente = is_scalar($_POST['tipo_client'] ?? 0) ? (string) $_POST['tipo_client'] : 0;
        $uuid = 0;
        $billed=0;
        $dispatches = $this->despachosModel->control_dispatches2(dateToInt($from), dateToInt($until), $codgas,$uuid,$tipo_cliente,$billed);
        echo $this->twig->render($this->route . 'modals/dispaches_modal.html', compact('dispatches'));

    }

    /**
     * Herramienta "Expediente de facturas": arma la pantalla de filtros
     * (estación + cliente + rango opcional). El resultado lo sirve
     * expediente_facturas_table() vía AJAX.
     */
    function expediente_facturas() : void {
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            // 0,4,20 es la exclusión de siempre (matriz, Malecón, Plutarco);
            // 40 (Praxedis) y 199 (Colosio) no aplican para este reporte.
            $stations = $this->estacionesModel->get_stations('0,4,20,40,199') ?: [];
            $clientes = $this->clientesModel->get_credit_debit_clients_list();
            $columns  = self::EXPEDIENTE_COLUMNS;
            // El TXT se arma en el navegador (ver income.js): el SP tarda
            // minutos, así que se exporta con los renglones que ya trajo el
            // ajax en lugar de volver a consultarlo.
            $txtProductos = self::EXPEDIENTE_TXT_PRODUCTOS;

            echo $this->twig->render($this->route . 'expediente_facturas.html',
                compact('stations', 'clientes', 'columns', 'txtProductos'));
        }
    }

    /**
     * Endpoint del DataTable de "Expediente de facturas".
     *
     * Los renglones del SP se devuelven SIN transformar: sus nombres de columna
     * ya coinciden con las 'key' de self::EXPEDIENTE_COLUMNS, que es lo que el
     * front usa para armar la tabla.
     */
    function expediente_facturas_table() : void {
        set_time_limit(0);
        ini_set('max_execution_time', 0);

        $codgas = isset($_POST['codgas']) ? (int)$_POST['codgas'] : 0;
        $codopr = isset($_POST['codopr']) ? (int)$_POST['codopr'] : 0;
        $from   = trim($_POST['from']  ?? '');
        $until  = trim($_POST['until'] ?? '');

        if ($codgas <= 0 || $codopr <= 0) {
            json_output(['data' => [], 'error' => 'Debe seleccionar estación y cliente.']);
            return;
        }

        // El rango es opcional: si viene vacío se manda NULL para que el SP
        // devuelva todo el histórico del cliente en esa estación.
        $fchDesde = $from  !== '' ? dateToInt($from)  : null;
        $fchHasta = $until !== '' ? dateToInt($until) : null;

        try {
            $data = $this->ingresosModel->sp_expediente_facturas($codgas, $codopr, $fchDesde, $fchHasta) ?: [];
        } catch (Exception $e) {
            // El detalle real queda en el log del handler; al navegador solo el aviso.
            http_response_code(500);
            json_output(['data' => [], 'error' => 'No se pudo obtener el expediente de facturas.']);
            return;
        }

        json_output(['data' => $data]);
    }

    function checking_tickets() :void {
        // Vamos a comprobar si $_GET['from'] y $_GET['codgas'] están definidos
        if (isset($_GET['from'])) {
            $from = $_GET['from'];
        } else {
            // Si no hay fecha definida, vamos a tomar la fecha actual y restarle un dia
            $from = date('Y-m-d', strtotime(date('Y-m-d') . ' -1 day'));
        }
        $codgas = $_GET['codgas'] ?? 0;
        $shift = $_GET['shift'] ?? 0;
        $dispatch_type = $_GET['dispatch_type'] ?? 'Crédito';

        $stations = $this->gasolinerasModel->get_active_station_TG();

        echo $this->twig->render($this->route . 'checking_tickets.html', compact('stations', 'from', 'codgas', 'shift', 'dispatch_type'));
    }

    function print_labels() {
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'print_labels.html');
        } else {
            $station = $_POST['station'];
            $from = $_POST['from'];
            $until = $_POST['until'];
            $barcode = '';

            // Crear una instancia de FPDF
            $pdf = new PDF_Code128();

            // Establecer los márgenes
            $pdf->SetMargins(3, 3, 3);  // Margen izquierdo, margen superior, margen derecho

            // Establecer el margen inferior
            $pdf->SetAutoPageBreak(true, 5);  // Activar los saltos automáticos de página y establecer el margen inferior a 5 mm

            // Creamos un ciclo for
            for ($i = $from; $i <= $until; $i++) {
                $barcode = $station . '-' . $i + 10000;
                // Establecer el tamaño de la página en milimetros (Ancho x Alto)
                $pdf->AddPage('L', array(51, 36));

                // Establecer el tamaño de la letra y el tipo de letra
                $pdf->SetFont('Arial', 'B', 7);

                // Logo
                $pdf->SetXY(3, 3);
                $pdf->multiCell(23, 8, '', 0, 'C');
                $pdf->Image($_SERVER['DOCUMENT_ROOT'] . '/_assets/images/logo BN.jpg', 3.5, 3.5, 20, 6);

                $pdf->Code128(3, 13, $barcode, 45, 12);
                // Vamos a agregar el folio del ticket en la parte de abajo del código de barras
                $pdf->SetXY(3, 25);
                $pdf->Cell(45, 5, $barcode, 0, 0, 'C');
            }
            $pdf->Output();
        }
    }

    function all_dispatches_table($from, $codgas, $shift, $dispatch_type) : void {
        if ($dispatch_type == 'dbito' || $dispatch_type == 'Débito' || $dispatch_type == 'd%c3%a9bito') {
            $dispatches = $this->despachosModel->get_debit_dispatches_to_release($from, $codgas, $shift);
        } elseif ($dispatch_type == 'crdito' || $dispatch_type == 'Crédito' || $dispatch_type == 'c%c3%a9dito') {
            $dispatches = $this->despachosModel->get_credit_dispatches_to_release($from, $codgas, $shift);
        } elseif ($dispatch_type == 'payworks' || $dispatch_type == 'Payworks') {
            $dispatches = $this->despachosModel->get_payworks_dispatches_to_release($codgas, dateToInt($from), $shift);
        }

        $data = [];
        if ($dispatches) {
            foreach ($dispatches as $dispatch) {
                $actions = '';
                if ($dispatch['Verificador'] != 'Sin verificar') {
                    $actions .= '<a href="javascript:void(0);" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#notesModal" data-id="'. $dispatch['id'] .'" data-despacho="'. $dispatch['Despacho'] .'" data-estacion="'. $dispatch['Estacion'] .'" data-comentario="'. $dispatch['notes'] .'"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-feather align-middle"><path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"></path><line x1="16" y1="8" x2="2" y2="22"></line><line x1="17.5" y1="15" x2="9" y2="15"></line></svg> Notas</a>';
                }
                $data[] = array(
                    'DESPACHO'     => $dispatch['Despacho'],
                    'ESTACION'     => $dispatch['Estacion'],
                    'ISLA'         => $dispatch['Isla'],
                    'CODCLIENTE'   => $dispatch['codcli'],
                    'CLIENTE'      => $dispatch['Cliente'],
                    'VOLUMEN'      => $dispatch['Volumen'],
                    'MONTO'        => $dispatch['Monto'],
                    'TIPO'         => $dispatch['Tipo'],
                    'TURNO'        => $dispatch['turno'],
                    'FECHA'        => $from . ' ' . $dispatch['hora_formateada'],
                    'PRODUCTO'     => trim($dispatch['Producto']),
                    'STATUS'       => trim($dispatch['Verificador']),
                    'COMENTARIO'   => trim($dispatch['notes']),
                    'INCIDENCIA'   => $dispatch['incidencia'],
                    'CASOESPECIAL' => ((($dispatch['rut'] == '' || $dispatch['rut'] == null) AND $dispatch['nroveh'] > 0 ) ? 0 : 1),
                    'ACCIONES'     => $actions
                );
            }
        }
        json_output(array("data" => $data));
    }

    function checked_dispatches_table($from, $codgas, $shift) {
        $data = [];
        if ($dispatches = $this->despachosModel->get_credit_and_debit_dispatches_released($from, $codgas, $shift, $_GET['dispatch_type'])) {
            foreach ($dispatches as $dispatch) {
                $actions = '';
                if ($dispatch['Verificador'] != 'Sin verificar') {
                    $actions .= '<a href="javascript:void(0);" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#notesModal" data-id="'. $dispatch['id'] .'" data-despacho="'. $dispatch['Despacho'] .'" data-estacion="'. $dispatch['Estacion'] .'" data-comentario="'. $dispatch['notes'] .'"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-feather align-middle"><path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"></path><line x1="16" y1="8" x2="2" y2="22"></line><line x1="17.5" y1="15" x2="9" y2="15"></line></svg> Notas</a>';
                }
                $data[] = array(
                    'DESPACHO'   => $dispatch['Despacho'],
                    'ESTACION'   => $dispatch['Estacion'],
                    'ISLA'       => $dispatch['Isla'],
                    'CODCLIENTE' => $dispatch['codcli'],
                    'CLIENTE'    => $dispatch['Cliente'],
                    'VOLUMEN'    => $dispatch['Volumen'],
                    'MONTO'      => $dispatch['Monto'],
                    'TIPO'       => $dispatch['Tipo'],
                    'TURNO'      => $dispatch['turno'],
                    'FECHA'      => $from . ' ' . $dispatch['hora_formateada'],
                    'PRODUCTO'   => trim($dispatch['Producto']),
                    'STATUS'=> trim($dispatch['Verificador']),
                    'INCIDENCIA' => $dispatch['incidencia'],
                    'ACCIONES'   => $actions
                );
            }
        }
        json_output(array("data" => $data));
    }

    function pending_dispatches_table($from, $codgas, $shift, $dispatch_type) : void {

        if ($dispatch_type == 'payworks') {
            $data = $this->despachosModel->get_payworks_dispatches_to_release($codgas, dateToInt($from), $shift);

            foreach ($data as $key => $value) {
                if ($value['Verificador'] == 'Sin verificar') {
                    $dispatches[] = $value;
                }
            }
        } else if ($dispatch_type == 'crdito' || $dispatch_type == 'c%c3%a9dito' || $dispatch_type == 'Crédito') {
            $dispatches = $this->despachosModel->get_credit_dispatches_just_to_release($from, $codgas, $shift);
        } else if ($dispatch_type == 'dbito' || $dispatch_type == 'd%c3%a9bito' || $dispatch_type == 'Débito') {
            $dispatches = $this->despachosModel->get_debit_dispatches_just_to_release($from, $codgas, $shift);
        }
        $data = [];
        if ($dispatches) {
            foreach ($dispatches as $dispatch) {
                $actions = '';
                if ($dispatch['Verificador'] != 'Sin verificar') {
                    $actions .= '<a href="javascript:void(0);" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#notesModal" data-id="'. $dispatch['id'] .'" data-despacho="'. $dispatch['Despacho'] .'" data-estacion="'. $dispatch['Estacion'] .'" data-comentario="'. $dispatch['notes'] .'"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-feather align-middle"><path d="M20.24 12.24a6 6 0 0 0-8.49-8.49L5 10.5V19h8.5z"></path><line x1="16" y1="8" x2="2" y2="22"></line><line x1="17.5" y1="15" x2="9" y2="15"></line></svg> Notas</a>';
                }
                $data[] = array(
                    'DESPACHO'   => $dispatch['Despacho'],
                    'ESTACION'   => $dispatch['Estacion'],
                    'ISLA'       => $dispatch['Isla'],
                    'CODCLIENTE' => $dispatch['codcli'],
                    'CLIENTE'    => $dispatch['Cliente'],
                    'VOLUMEN'    => $dispatch['Volumen'],
                    'MONTO'      => $dispatch['Monto'],
                    'TIPO'       => $dispatch['Tipo'],
                    'TURNO'      => $dispatch['turno'],
                    'FECHA'      => $from . ' ' . $dispatch['hora_formateada'],
                    'PRODUCTO'   => trim($dispatch['Producto']),
                    'INCIDENCIA' => $dispatch['incidencia'],
                    'STATUS'=> trim($dispatch['Verificador'])
                );
            }
        }
        json_output(array("data" => $data));
    }

    function form_find($nrotrn, $fch, $codgas, $shift) : void {
        $fch = dateToInt($fch);
        $payment_type = $_POST['dispatch_type'] ?? '';

        // Verificamos que el despacho exista
        if ($dispatch = $this->despachosModel->check_dispatch(intval($nrotrn), $codgas, $fch)) {
            $tipval = intval($dispatch[0]['tipval'] ?? 0);

            // Hotfix: normalizamos el tipo recibido para evitar falsos positivos por acentos/codificación.
            $normalized_type = trim((string)$payment_type);
            $normalized_type = rawurldecode($normalized_type);
            $normalized_type = urldecode($normalized_type);
            $normalized_type = strtolower($normalized_type);
            $normalized_type = str_replace(
                array('á', 'é', 'í', 'ó', 'ú', 'á', 'é', 'í', 'ó', 'ú'),
                array('a', 'e', 'i', 'o', 'u', 'a', 'e', 'i', 'o', 'u'),
                $normalized_type
            );
            $normalized_type = str_replace(' ', '', $normalized_type);

            $expected_tipval = null;
            if (strpos($normalized_type, 'credito') !== false || strpos($normalized_type, 'crdito') !== false) {
                $expected_tipval = 3;
            } elseif (strpos($normalized_type, 'debito') !== false || strpos($normalized_type, 'dbito') !== false) {
                $expected_tipval = 4;
            }

            if (!is_null($expected_tipval) && $tipval !== $expected_tipval) {
                json_output(array("status" => "error", "message" => "Este despacho no puede ser liberado por no ser del tipo correcto."));
            }
            // Ahora vamos a verificar si este despacho puede tratarse de un error de venta
            if ((($dispatch[0]['rut'] != '' && $dispatch[0]['rut'] != null) AND $dispatch[0]['nroveh'] < 1 )) {
                json_output(array("status" => "warning", "message" => "Este despacho puede tratarse de un error de clasificación. Favor de verificar."));
            } else {
                // Ahora vamos a verificar que el registro no exista en la tabla de [TG].[dbo].[despachos_liberados]
                if ($this->despachosModel->check_dispatch_released(intval($nrotrn), $codgas)) {
                    json_output(array("status" => "warning", "message" => "Este despacho ya se encuentra liberado"));
                } else {
                    // Ahora vamos a liberar el despacho que es equivalente a ingresar el despacho en la tabla de [TG].[dbo].[despachos_liberados]
                    if ($this->despachosModel->release_dispatch_TG($dispatch[0])) {
                        // Ahora con json_output  vamos a lanzar un status y un mensaje
                        json_output(array("status" => "success", "message" => "Despacho liberado correctamente."));
                    } else {
                        json_output(array("status" => "error", "message" => "No se pudo liberar el despacho."));
                    }
                }
            }
        } else {
            // Vamos a verificar si el despacho existe en el día dado pero en otra estación o turno
            if ($row = $this->despachosModel->get_dispatch_by_nrotrn_and_date(intval($nrotrn), $fch)) {
                json_output(array("status" => "warning", "message" => "Despacho encontrado en otra estación o turno.", "station" => $row['Estacion'], "shift" => $row['nrotur'], "codgas" => $row['codgas']));
            } else {
                // Sí el despacho no existe, vamos a lanzar un mensaje de error
                json_output(array("status" => "error", "message" => "Despacho no encontrado en la estación especificada."));
            }
        }
    }

    function register_dispatch($nrotrn, $codgas, $fch) {
        $fch = dateToInt($fch);
        if ($dispatch = $this->despachosModel->check_dispatch($nrotrn, $codgas, $fch)) { // Si existe un despacho con el número de transacción
            // Ahora vamos a verificar si este despacho puede tratarse de un error de venta
            if ((($dispatch[0]['rut'] != '' && $dispatch[0]['rut'] != null) AND $dispatch[0]['nroveh'] < 1 )) {
                json_output(array("status" => "warning", "message" => "Este despacho puede tratarse de un error de clasificación. Favor de verificar."));
            } else {
                // Ahora vamos a verificar que el registro no exista en la tabla de [TG].[dbo].[despachos_liberados]
                if ($this->despachosModel->check_dispatch_released(intval($nrotrn), $codgas)) {
                    json_output(array("status" => "warning", "message" => "Este despacho ya se encuentra liberado"));
                } else {
                    // Ahora vamos a liberar el despacho que es equivalente a ingresar el despacho en la tabla de [TG].[dbo].[despachos_liberados]
                    if ($this->despachosModel->release_dispatch_TG($dispatch[0])) {
                        // Ahora con json_output  vamos a lanzar un status y un mensaje
                        json_output(array("status" => "success", "message" => "Despacho liberado correctamente."));
                    } else {
                        json_output(array("status" => "error", "message" => "No se pudo liberar el despacho."));
                    }
                }
            }
        } else {
            // Vamos a verificar si el despacho existe en el día dado pero en otra estación o turno
            if ($row = $this->despachosModel->get_dispatch_by_nrotrn_and_date(intval($nrotrn), $fch)) {
                json_output(array("status" => "warning", "message" => "Despacho encontrado en otra estación o turno.", "station" => $row['Estacion'], "shift" => $row['nrotur'], "codgas" => $row['codgas']));
            } else {
                // Sí el despacho no existe, vamos a lanzar un mensaje de error
                json_output(array("status" => "error", "message" => "Despacho no encontrado en la estación especificada."));
            }
        }
    }

    function save_notes() : void {
        if (preg_match('/POST/i',$_SERVER['REQUEST_METHOD'])) {
            $this->despachosModel->save_notes($_POST['id'], $_POST['input_notes']);
            redirect();
        }
    }


    
    function send_mail($fch, $codgas, $shift, $dispatch_type, $sentTo) {

        if ($dispatch_type == 'payworks') { // Verificado OK
            $data = $this->despachosModel->get_payworks_dispatches_to_release($codgas, dateToInt($fch), $shift);
            foreach ($data as $key => $value) {
                if ($value['Verificador'] == 'Sin verificar') {
                    $dispatches[] = $value;
                }
            }
        } else if ($dispatch_type == 'crdito') {
            $dispatches = $this->despachosModel->get_credit_dispatches_just_to_release($fch, $codgas, $shift);
        } else if ($dispatch_type == 'dbito') {
            $dispatches = $this->despachosModel->get_debit_dispatches_just_to_release($fch, $codgas, $shift);
        }

        // Fecha actual
        $fechaActual = new DateTime();
        $diaActual = $fechaActual->format('d');

        // Último día del mes
        $ultimoDiaMes = $fechaActual->format('t');

        // Días restantes para el fin de mes
        $diasRestantes = $ultimoDiaMes - $diaActual;

        // Contenido dinámico
        if ($diasRestantes >= 3) {
            $mensajeDinamico = "<p>Agradecemos que puedan enviarnos los tickets pendientes en un plazo no mayor a 72 horas.</p>";
        } else {
            $mensajeDinamico = "<p>Es imprescindible que envíen los tickets de manera inmediata, ya que faltan menos de 3 días para el cierre de mes.</p>";
        }

        $body = '
        <p>Estimados compañeros,</p>
        <p>Se les solicita amablemente que envíen los tickets de venta faltantes o aquellos que no cuenten con la firma correspondiente de los clientes.</p>';
        $body .= $mensajeDinamico;
        $body .= '
        <table border="1" cellpadding="5" cellspacing="0">
          <thead>
            <tr style="background-color: #add8e6;">
              <th>Despacho</th>
              <th>Fecha</th>
              <th>Isla</th>
              <th>Turno</th>
              <th>Hora</th>
              <th>Cliente</th>
              <th>Tipo</th>
              <th>Producto</th>
              <th>Volumen</th>
              <th>Monto</th>
            </tr>
          </thead>';
        foreach ($dispatches as $dispatch) {
            $body .= '
            <tr>
              <td>'. $dispatch['Despacho'] .'</td>
              <td>'. $dispatch['Fecha'] .'</td>
              <td>'. $dispatch['Isla'] .'</td>
              <td>'. $dispatch['turno'] .'</td>
              <td>'. $dispatch['hora_formateada'] .'</td>
              <td>'. $dispatch['Cliente'] .'</td>
              <td>'. $dispatch['Tipo'] .'</td>
              <td>'. trim($dispatch['Producto']) .'</td>
              <td>'. number_format($dispatch['Volumen'], 3, '.',',') .'</td>
              <td>$'. number_format($dispatch['Monto'], 2, '.', ',') .'</td>
            </tr>';
        }
        $body .= '
        </table>
        <p>Es importante cumplir con esta solicitud, ya que, de lo contrario, los tickets faltantes o sin firma serán enviados a egresos como faltantes. Si tienen dudas o necesitan apoyo, favor de dirigirse a la jefatura de ingresos.</p>
        <p>Agradecemos su atención y colaboración. Quedamos pendientes de sus comentarios.</p>
        ';

        if (send_mail_with_fallback('Solicitud de tickets faltantes ' . $fch,$body,explode(';', $sentTo),'totalgasdesarrollo@gmail.com')) {
            json_output(array("status" => "success", "message" => "Correo enviado correctamente."));
        } else {
            json_output(array("status" => "error", "message" => "No se pudo enviar el correo."));
        }
    }

    function get_users_emails() {
        $user_mail = $_SESSION['tg_user']['Correo'];
        $station_mail = $this->estacionesModel->get_station_email($_GET['codgas']);

        json_output(array("user_mail" => $user_mail, "station_mail" => $station_mail));
    }

    public function balance_age_get_user_email(): void
    {
        // Toma el correo del usuario autenticado desde la sesión
        $user_mail = $_SESSION['tg_user']['Correo'] ?? '';

        // Devuelve JSON (usa tu helper global)
        json_output([
            'ok' => true,
            'user_mail' => $user_mail
        ]);
    }

    function generateExcel($fecha) {
        // Limpiar cualquier output previo del buffer para no corromper el archivo
        while (ob_get_level()) {
            ob_end_clean();
        }

        // Crear el objeto de hoja de cálculo
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();

        $fch = dateToInt($fecha);

        $dispatches = $this->despachosModel->get_all_dispatches_just_to_release($fch);
        $columnIndex = 'A';
        $sheet->setCellValue('A1', 'DESPACHO');
        $sheet->setCellValue('B1', 'ESTACIÓN');
        $sheet->setCellValue('C1', 'ISLA');
        $sheet->setCellValue('D1', 'CODCLIENTE');
        $sheet->setCellValue('E1', 'CLIENTE');
        $sheet->setCellValue('F1', 'VOLUMEN');
        $sheet->setCellValue('G1', 'MONTO');
        $sheet->setCellValue('H1', 'TIPO');
        $sheet->setCellValue('I1', 'TURNO');
        $sheet->setCellValue('J1', 'FECHA');
        $sheet->setCellValue('K1', 'PRODUCTO');
        $sheet->setCellValue('L1', 'STATUS');

        // Vamos a meter un setCellValue con negrita
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);

        $rowIndex = 2;
        foreach ($dispatches as $station) {
            $sheet->setCellValue('A' . $rowIndex, $station['Despacho']);
            $sheet->setCellValue('B' . $rowIndex, $station['Estacion']);
            $sheet->setCellValue('C' . $rowIndex, $station['Isla']);
            $sheet->setCellValue('D' . $rowIndex, $station['codcli']);
            $sheet->setCellValue('E' . $rowIndex, $station['Cliente']);
            $sheet->setCellValue('F' . $rowIndex, $station['Volumen']);
            $sheet->setCellValue('G' . $rowIndex, $station['Monto']);
            $sheet->setCellValue('H' . $rowIndex, $station['Tipo']);
            $sheet->setCellValue('I' . $rowIndex, $station['turno']);
            $sheet->setCellValue('J' . $rowIndex, $station['Fecha']);
            $sheet->setCellValue('K' . $rowIndex, $station['Producto']);
            $sheet->setCellValue('L' . $rowIndex, 'Pendiente');
            $rowIndex++;
        }

        // Configurar encabezados HTTP para descargar el archivo
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="Pendientes'. $fecha .'.xlsx"');

        // Crear y enviar el archivo Excel al navegador
        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }


    // =========================================================================
    // CARGA DE REPORTES BANCARIOS (Manual)
    // =========================================================================
    public function upload_bank_reports() {
        echo $this->twig->render($this->route . 'upload_reports.html');
    }

     public function ejecutar_robot_manual() {
        ob_clean();
        header("Content-Type: application/json");

        $banco = $_POST["banco"] ?? "";
        $fecha = $_POST["fecha"] ?? "";
        $estacion = $_POST["estacion"] ?? ""; 

        if (empty($banco) || empty($fecha)) {
            echo json_encode(["status" => "error", "message" => "Faltan parámetros."]);
            exit;
        }

        $exe_path = "C:\\Software\\TareasProgramadas\\conc\\dist\\bancos_manual.exe";

        $cmd = "\"$exe_path\" --banco \"$banco\" --fecha \"$fecha\"" . ($estacion ? " --estacion \"$estacion\"" : "") . " 2>&1";
        
        set_time_limit(300);
        $output_lines = []; $result_code = -1;
        exec($cmd, $output_lines, $result_code);
        $output = implode("\n", $output_lines);

        if (empty(trim($output))) {
            echo json_encode(["status" => "error", "message" => "Robot falló (vacío)", "cmd" => $cmd, "code" => $result_code]);
            exit;
        }

        $start_pos = strpos($output, "{");
        if ($start_pos !== false) {
            echo substr($output, $start_pos);
        } else {
            echo json_encode(["status" => "error", "message" => "Error robot", "output" => $output, "cmd" => $cmd]);
        }
        exit;
    }

    public function insertar_correccion_manual() {
        ob_clean();
        header('Content-Type: application/json');

        $input = json_decode(file_get_contents('php://input'), true);
        if (!$input || empty($input['data']) || empty($input['banco'])) {
            echo json_encode(["status" => "error", "message" => "Datos incompletos."]);
            exit;
        }

        $banco = $input['banco'];
        $datos = $input['data'];

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $tabla = ($banco == 'BANORTE') ? 'banco_banorte' : 'banco_getnet';
            // Obtener huellas existentes
            $stmt = $conn->query("SELECT Afiliacion, ID_Externo, Fecha_Transaccion, Monto, Hora, Codigo_Autorizacion, Referencia, Terminal FROM $tabla");
            $huellas = [];
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $afil_db   = ltrim(trim((string)$row['Afiliacion']), '0');
                $id_ext_db = trim((string)$row['ID_Externo']);
                $fch_db    = $row['Fecha_Transaccion'] ? substr((string)$row['Fecha_Transaccion'], 0, 10) : '';
                $monto_db  = number_format((float)$row['Monto'], 2, '.', '');
                $hora_db   = trim((string)$row['Hora']);
                $auth_db   = trim((string)$row['Codigo_Autorizacion']);
                $ref_db    = trim((string)$row['Referencia']);
                $term_db   = trim((string)$row['Terminal']);

                $key = "$afil_db|$id_ext_db|$fch_db|$monto_db|$hora_db|$auth_db|$ref_db|$term_db";
                $huellas[$key] = true;
            }

            $conn->beginTransaction();

            $sqlDet = "INSERT INTO $tabla 
                        (ID_Externo, Afiliacion, Fecha_Transaccion, Hora, Monto, Codigo_Autorizacion, Terminal, Referencia, Fecha_Deposito, Nombre_Archivo) 
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $stmtDet = $conn->prepare($sqlDet);

            $insertados = 0;
            foreach ($datos as $row) {
                $afil = ltrim(trim((string)$row['Afiliacion']), '0');
                $id_ext = trim((string)$row['ID_Externo']);
                $fch = $row['Fecha_Transaccion'];
                $monto = number_format((float)$row['Monto'], 2, '.', '');
                $hora = trim((string)$row['Hora']);
                $auth = trim((string)$row['Codigo_Autorizacion']);
                $ref = trim((string)$row['Referencia']);
                $term = trim((string)$row['Terminal']);

                $key = "$afil|$id_ext|$fch|$monto|$hora|$auth|$ref|$term";

                if (isset($huellas[$key])) {
                    continue; // Skip duplicate
                }

                $stmtDet->execute([
                    $id_ext,
                    $row['Afiliacion'],
                    $row['Fecha_Transaccion'],
                    $row['Hora'],
                    $row['Monto'],
                    $row['Codigo_Autorizacion'],
                    $row['Terminal'],
                    $row['Referencia'],
                    $row['Fecha_Deposito'],
                    $row['Nombre_Archivo']
                ]);
                $huellas[$key] = true;
                $insertados++;
            }

            $conn->commit();
            echo json_encode(["status" => "success", "message" => "Se insertaron $insertados registros correctamente."]);

        } catch (Exception $e) {
            if ($conn) $conn->rollBack();
            echo json_encode(["status" => "error", "message" => "Error al insertar: " . $e->getMessage()]);
        }
        exit;
    }

    private function sanitizar_nombre_columna_php($nombre, $bankType, $coreMap) {
        if (!$nombre) return "SinNombre";

        // 1. Limpieza inicial y normalización de espacios y BOM
        $orig = str_replace(["\xEF\xBB\xBF", "\xFE\xFF", "\xFF\xFE", "\xC2\xA0"], ' ', (string)$nombre);
        $orig = trim(preg_replace('/\s+/', ' ', $orig));

        // 2. Intento de reparación de codificación (Caracteres dobles)
        if (preg_match('/[\xC2\xC3][\x80-\xBF]/', $orig)) {
            $repaired = @utf8_decode($orig);
            if ($repaired && mb_check_encoding($repaired, 'UTF-8')) {
                $orig = $repaired;
            }
        }

        // 3. Búsqueda en el mapa de columnas estándar (la vía más rápida)
        if (isset($coreMap[$bankType][$orig])) {
            return $coreMap[$bankType][$orig];
        }

        // 4. FUZZY MATCH: Normalizar a ASCII mayúsculas para comparaciones flexibles
        $norm = mb_strtoupper($orig, 'UTF-8');
        // Reemplazo de vocales con acentos y caracteres especiales
        $norm = str_replace(
            ['À','Á','Â','Ã','Ä','È','É','Ê','Ë','Ì','Í','Î','Ï','Ò','Ó','Ô','Õ','Ö','Ù','Ú','Û','Ü','Ó','É','Ó'],
            ['A','A','A','A','A','E','E','E','E','I','I','I','I','O','O','O','O','O','U','U','U','U','O','E','O'],
            $norm
        );
        // Quitar caracteres no alfanuméricos para simplificar la comparación
        $norm = preg_replace('/[^A-Z0-9\s]/', '', $norm);

        // Reglas de Fuzzy Matching específicas
        // HORA debe evaluarse ANTES que TRANSACCION para que "Hora Transaccion" no se mapee a ID_Externo
        if (strpos($norm, 'HORA') !== false) return 'Hora';
        if (strpos($norm, 'TRANSACCION') !== false || (strpos($norm, 'TRANS') !== false && $bankType === 'AFIRME')) {
            if (strpos($norm, 'FECHA') !== false) return 'Fecha_Transaccion';
            return ($bankType === 'AFIRME') ? 'Referencia' : 'ID_Externo';
        }
        if (strpos($norm, 'FECHA') !== false) {
            if (strpos($norm, 'DEPOSITO') !== false || strpos($norm, 'APLICACION') !== false || strpos($norm, 'PAGO') !== false) return 'Fecha_Deposito';
        }
        if (strpos($norm, 'ID MOVIMIENTO') !== false || (strpos($norm, 'REFERENCIA') !== false && strpos($norm, 'CARGO') !== false)) return 'ID_Externo';
        if (strpos($norm, 'AFILIACION') !== false || strpos($norm, 'ESTABLECIMIENTO') !== false || (strpos($norm, 'COMERCIO') !== false && strpos($norm, 'NOMBRE') === false)) return 'Afiliacion';
        if (strpos($norm, 'TARJETA') !== false) return 'Tarjeta';
        if (strpos($norm, 'TERMINAL') !== false) return 'Terminal';
        if ($norm === 'TOTAL' || $norm === 'MONTO' || $norm === 'IMPORTE' || (strpos($norm, 'MONTO') !== false && strpos($norm, 'CARGO') !== false && strpos($norm, 'RETIRO') === false)) return 'Monto';
        // Excluir columnas tipo "Tipo de autorizacion de switch" que no son codigo de autorizacion real
        if ((strpos($norm, 'COD') !== false && strpos($norm, 'AUT') !== false) || (strpos($norm, 'AUTORIZACION') !== false && strpos($norm, 'TIPO') === false)) return 'Codigo_Autorizacion';
        if (strpos($norm, 'COD') !== false && strpos($norm, 'TERMINAL') !== false) return 'Terminal';
        if (strpos($norm, 'REFERENCIA') !== false) return 'Referencia';

        // 5. Fallback: si todo falla, limpiar el nombre original para usarlo como último recurso
        $fallback = preg_replace('/[^a-zA-Z0-9_]/', '_', $orig);
        return trim(preg_replace('/_+/', '_', $fallback), '_');
    }
    private function asegurar_columnas_php($conn, $tabla, $cleanCols) {
        // FUNCIÓN DESACTIVADA PARA MANTENER ESTÁNDAR DE TABLAS
        return;
    }

    private function obtener_ajuste_juarez_php($fecha_trans, $hora_trans = '00:00:00') {
        if (!$fecha_trans || trim((string)$fecha_trans) === '-') return -1;
        try {
            $fecha = ($fecha_trans instanceof \DateTimeInterface) ? $fecha_trans->format('Y-m-d') : (string)$fecha_trans;
            $dt = new \DateTime($fecha . ' ' . ($hora_trans ?: '00:00:00'));
            $year = (int)$dt->format('Y');
        } catch (\Throwable $e) {
            return -1;
        }
        
        // 2do domingo de Marzo
        $mar1 = new \DateTime("$year-03-01");
        $dias_al_primero_mar = (7 - (int)$mar1->format('N')) % 7;
        $segundo_dom_mar = $mar1->modify("+" . ($dias_al_primero_mar + 7) . " days")->setTime(2, 0, 0);
        
        // 1er domingo de Noviembre
        $nov1 = new \DateTime("$year-11-01");
        $dias_al_primero_nov = (7 - (int)$nov1->format('N')) % 7;
        $primer_dom_nov = $nov1->modify("+" . $dias_al_primero_nov . " days")->setTime(2, 0, 0);
        
        // Horario Verano (UTC-6) vs Invierno (UTC-7)
        if ($dt >= $segundo_dom_mar && $dt < $primer_dom_nov) {
            return 0;
        } else {
            return -1;
        }
    }

    /**
     * Determina, según la afiliación bancaria, si se debe aplicar el ajuste
     * de horario Juárez (CDMX -> Juárez) o si se debe conservar la hora tal
     * como viene del banco (CDMX).
     *
     * Regla solicitada por negocio:
     *  - Foráneas y Parral: conservar hora original del banco (CDMX).
     *  - Demás estaciones: aplicar ajuste Juárez (invierno -1 hora).
     *
     * La detección se hace a partir de Tesoreria_afil + Estaciones /
     * Tesoreria_Estaciones_Virtuales, y se cachea por petición.
     */
    private function debe_ajustar_juarez_por_afiliacion(?string $afiliacion, string $bankType): bool {
        static $cachePoliticas = [];

        if (!$afiliacion) {
            // Sin afiliación clara, se mantiene el comportamiento anterior
            return true;
        }

        $bankKey = strtoupper($bankType);
        if (!isset($cachePoliticas[$bankKey])) {
            $cachePoliticas[$bankKey] = [];

            $entidadId = null;
            if ($bankKey === 'BANORTE') {
                $entidadId = 4;
            } elseif ($bankKey === 'SANTANDER') {
                $entidadId = 1;
            }

            if ($entidadId === null) {
                // Otros bancos no usan este mapeo por ahora
                $cachePoliticas[$bankKey] = [];
            } else {
                $server = "192.168.0.6";
                $db     = "TG";
                $user   = "cguser";
                $pass   = "sahei1712";

                try {
                    $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
                    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

                    $sqlAfil = "SELECT 
                                    A.afiliacion,
                                    ISNULL(S.Nombre, V.Nombre) as Estacion,
                                    ISNULL(A.rfc, 'FORANEAS') as RFC
                                FROM Tesoreria_afil A
                                LEFT JOIN Estaciones S ON A.estacion_id = S.Codigo
                                LEFT JOIN Tesoreria_Estaciones_Virtuales V ON A.estacion_id = V.Codigo
                                WHERE A.entidad_id = :entidad
                                  AND LEN(ISNULL(A.afiliacion,'')) > 0
                                  AND (S.Nombre IS NOT NULL OR V.Nombre IS NOT NULL)";

                    $stmtAfil = $conn->prepare($sqlAfil);
                    $stmtAfil->execute([':entidad' => $entidadId]);

                    $map = [];
                    while ($r = $stmtAfil->fetch(PDO::FETCH_ASSOC)) {
                        $af        = ltrim(trim((string)($r['afiliacion'] ?? '')), '0');
                        if ($af === '') continue;

                        $estacion  = strtoupper(trim((string)($r['Estacion'] ?? '')));
                        $rfc       = strtoupper(trim((string)($r['RFC'] ?? '')));

                        $esForanea = ($rfc === '' || $rfc === 'FORANEAS');
                        $esParral  = (strpos($estacion, 'PARRAL') !== false);
                        $esClara   = (strpos($estacion, 'CLARA') !== false);

                        // CDMX = conservar hora; JUAREZ = aplicar ajuste horario
                        $map[$af] = ($esForanea || $esParral || $esClara) ? 'CDMX' : 'JUAREZ';
                    }

                    $cachePoliticas[$bankKey] = $map;
                } catch (\Throwable $e) {
                    // En caso de error de conexión/consulta, se deja vacío para no romper la carga
                    $cachePoliticas[$bankKey] = [];
                }
            }
        }

        $map = $cachePoliticas[$bankKey] ?? [];
        if (empty($map)) {
            // Sin configuración específica, mantener comportamiento actual
            return true;
        }

        $afTrim   = trim($afiliacion);
        $afLimpia = ltrim($afTrim, '0');

        // Buscar primero por valor tal cual, luego sin ceros a la izquierda
        $zona = null;
        if (isset($map[$afTrim])) {
            $zona = $map[$afTrim];
        } elseif (isset($map[$afLimpia])) {
            $zona = $map[$afLimpia];
        }

        if ($zona === null) {
            // Afiliación no mapeada explícitamente => ajustar (comportamiento anterior)
            return true;
        }

        // Sólo ajustamos para estaciones clasificadas como "JUAREZ"
        return ($zona === 'JUAREZ');
    }

    public function process_bank_upload() {
        set_time_limit(0);
        ini_set('memory_limit', '-1');
        ob_clean();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['status' => 'error', 'message' => 'Método no permitido']);
            exit;
        }

        $bankType = strtoupper(trim($_POST['bank_type'] ?? 'OTROS'));
        $originalName = $_POST['file_name'] ?? ($_FILES['report_file']['name'] ?? 'archivo.tmp');
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        if ($bankType === 'BANKAOOL' && $extension !== 'xlsx') {
            echo json_encode(['status' => 'error', 'message' => 'Para Bankaool sólo se permite archivo XLSX']);
            exit;
        }

        // Afirme es un reporte de transacciones: su CSV sólo se procesa en la
        // rama que inserta banco_afirme. Nunca se envía al flujo de Tesorería.
        if ($bankType === 'AFIRME' && $extension !== 'csv') {
            echo json_encode(['status' => 'error', 'message' => 'Para Afirme sólo se permite el archivo CSV de transacciones']);
            exit;
        }

        $filePath = '';
        $isTempFile = false;
        
        // Estructura de carpetas: _assets/uploads/BANCO/AÑO/MES/
        $baseUploadsDir = __DIR__ . '/../uploads/';
        $subPath = $bankType . '/' . date('Y') . '/' . date('m') . '/';
        $targetDir = $baseUploadsDir . $subPath;

        if (!file_exists($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        // Nombre de archivo seguro
        $safeName = date('His') . '_' . basename($originalName);
        $targetFile = $targetDir . $safeName;
        
        // RUTA RELATIVA PARA LA BASE DE DATOS (Trazabilidad)
        $dbFilePath = $subPath . $safeName;

        // Soporte para datos en Base64
        if (!empty($_POST['file_data'])) {
            if (file_put_contents($targetFile, base64_decode($_POST['file_data'])) === false) {
                echo json_encode(['status' => 'error', 'message' => 'Error al guardar el archivo']);
                exit;
            }
            $filePath = $targetFile;
        } 
        // Soporte para subida tradicional
        elseif (isset($_FILES['report_file']) && $_FILES['report_file']['error'] === UPLOAD_ERR_OK) {
            if (move_uploaded_file($_FILES['report_file']['tmp_name'], $targetFile)) {
                $filePath = $targetFile;
            } else {
                echo json_encode(['status' => 'error', 'message' => 'Error al mover el archivo subido']);
                exit;
            }
        }

        if (empty($filePath)) {
            $errCode = $_FILES['report_file']['error'] ?? 'NO_FILE';
            echo json_encode(['status' => 'error', 'message' => "Error al recibir el archivo (Code: $errCode)."]);
            exit;
        }

        $server = "192.168.0.6";
        $db = "TG";
        $user = "cguser";
        $pass = "sahei1712";

        $coreMap = [
            'BANORTE' => [
                'Afiliación' => 'Afiliacion',
                'Afiliacion' => 'Afiliacion',
                'Nombre de Afiliación' => 'Nombre_Afiliacion',
                'Nombre de Afiliacion' => 'Nombre_Afiliacion',
                'Moneda' => 'Moneda',
                'Estatus de Transacción' => 'Estatus',
                'Estatus de Transaccion' => 'Estatus',
                'Tipo transaccion' => 'Tipo_Transaccion',
                'Tipo de Transacción' => 'Tipo_Transaccion',
                'Tipo de Transaccion' => 'Tipo_Transaccion',
                'Número de Control' => 'ID_Externo',
                'Numero de Control' => 'ID_Externo',
                'Número de Tarjeta' => 'Tarjeta',
                'Numero de Tarjeta' => 'Tarjeta',
                'Tipo de Tarjeta' => 'Tipo_Tarjeta',
                'Monto de Transacción Signo' => 'Monto',
                'Monto de Transaccion Signo' => 'Monto',
                'Fecha Transacción' => 'Fecha_Transaccion',
                'Fecha Transaccion' => 'Fecha_Transaccion',
                'Código Autorización' => 'Codigo_Autorizacion',
                'Codigo Autorizacion' => 'Codigo_Autorizacion',
                'Referencia' => 'Referencia_Pago',
                'Terminal ID' => 'Terminal',                  
                'Terminal' => 'Terminal',
                'Lote de Transacción' => 'Lote',
                'Lote' => 'Lote',
                'Hora de Transacción' => 'Hora',
                'Hora Transacción' => 'Hora',
                'Hora' => 'Hora',
                'Referencia Interbancaria' => 'Referencia',
                // Versiones UTF-8 correctas (PhpSpreadsheet retorna UTF-8 real, no mojibake)
                "Afiliaci\xC3\xB3n"               => 'Afiliacion',
                "Nombre de Afiliaci\xC3\xB3n"     => 'Nombre_Afiliacion',
                "Estatus de Transacci\xC3\xB3n"   => 'Estatus',
                "Tipo de Transacci\xC3\xB3n"      => 'Tipo_Transaccion',
                "N\xC3\xBAmero de Control"         => 'ID_Externo',
                "N\xC3\xBAmero de Tarjeta"         => 'Tarjeta',
                "Monto de Transacci\xC3\xB3n Signo" => 'Monto',
                "Fecha Transacci\xC3\xB3n"         => 'Fecha_Transaccion',
                "C\xC3\xB3digo Autorizaci\xC3\xB3n" => 'Codigo_Autorizacion',
                "Hora de Transacci\xC3\xB3n"       => 'Hora',
                "Hora Transacci\xC3\xB3n"          => 'Hora',
                "Lote de Transacci\xC3\xB3n"       => 'Lote',
                "Fuente de Transacci\xC3\xB3n"     => 'Fuente_Transaccion',
                'Referencia Cliente 1'             => 'Referencia_Cliente_1',
                'Referencia Cliente 2'             => 'Referencia_Cliente_2',
                'Referencia Cliente 3'             => 'Referencia_Cliente_3',
                "Fecha Aplicaci\xC3\xB3n"          => 'Fecha_Deposito',
                "Fecha de Aplicaci\xC3\xB3n"       => 'Fecha_Deposito',
                'Fecha Depósito' => 'Fecha_Deposito',
                'Fecha Deposito' => 'Fecha_Deposito',
                'Fecha de Depósito' => 'Fecha_Deposito',
                'Fecha de Deposito' => 'Fecha_Deposito',
                'Fecha Aplicación' => 'Fecha_Deposito',
                'Fecha Aplicacion' => 'Fecha_Deposito',
                'Fecha de Aplicación' => 'Fecha_Deposito',
                'Fecha de Aplicacion' => 'Fecha_Deposito',
                'Fecha Transacción' => 'Fecha_Transaccion',
                'Fecha Transaccion' => 'Fecha_Transaccion',
                'Fecha Depósito' => 'Fecha_Deposito',
                'Fecha Deposito' => 'Fecha_Deposito',
                'Fecha Depósito' => 'Fecha_Deposito',
                'Fecha de Depósito' => 'Fecha_Deposito',
                'Fecha de Deposito' => 'Fecha_Deposito',
                'Fecha Aplicación' => 'Fecha_Deposito',
                'Fecha Aplicacion' => 'Fecha_Deposito',
                'Fecha Aplicación' => 'Fecha_Deposito',
                'Fecha de Aplicación' => 'Fecha_Deposito',
                'Fecha de Aplicacion' => 'Fecha_Deposito',
                'Fecha de Aplicación' => 'Fecha_Deposito',
            ],
            'SANTANDER' => [
                'ID movimiento' => 'ID_Externo',
                'ID Movimiento' => 'ID_Externo',
                'Fecha Transacción' => 'Fecha_Transaccion',
                'Fecha Transaccion' => 'Fecha_Transaccion',
                'Hora de Transacción' => 'Hora',
                'Hora de Transaccion' => 'Hora',
                'Hora Transacción' => 'Hora',
                'Hora Transaccion' => 'Hora',
                'Afiliación' => 'Afiliacion',
                'Afiliacion' => 'Afiliacion',
                'Cod. Terminal' => 'Terminal',
                'Terminal ID' => 'Terminal',
                'Código Autorización' => 'Codigo_Autorizacion',
                'Codigo Autorizacion' => 'Codigo_Autorizacion',
                'Cod. Aut' => 'Codigo_Autorizacion',
                'Total' => 'Monto',
                'Monto de Transacción Signo' => 'Monto',
                'Monto de Transaccion Signo' => 'Monto',
                'Referencia' => 'Referencia',
                'Fecha Depósito' => 'Fecha_Deposito',
                'Fecha Deposito' => 'Fecha_Deposito',
                'Fecha de Depósito' => 'Fecha_Deposito',
                'Fecha de Deposito' => 'Fecha_Deposito',
                'Fecha Aplicación' => 'Fecha_Deposito',
                'Fecha Aplicacion' => 'Fecha_Deposito',
                'Fecha de Aplicación' => 'Fecha_Deposito',
                'Fecha de Aplicacion' => 'Fecha_Deposito'
            ],
            'AMEX' => [
                'Fecha de la transacción' => 'Fecha_Transaccion',
                'Fecha de la transaccion' => 'Fecha_Transaccion',
                'Fecha de pago' => 'Fecha_Deposito',
                'Monto del cargo' => 'Monto',
                'Monto del pago' => 'Monto_Pago',
                'Número de establecimiento que envía' => 'Afiliacion',
                'Numero de establecimiento que envia' => 'Afiliacion',
                'Número de tarjeta' => 'Tarjeta',
                'Numero de tarjeta' => 'Tarjeta',
                'Número de referencia del cargo' => 'ID_Externo',
                'Numero de referencia del cargo' => 'ID_Externo',
                'Número de terminal' => 'Terminal',
                'Numero de terminal' => 'Terminal',
                'Tipo de autorización' => 'Codigo_Autorizacion',
                'Tipo de autorizacion' => 'Codigo_Autorizacion'
            ],
            'AFIRME' => [
                'Comercio' => 'Afiliacion',
                'Número de Tarjeta' => 'Tarjeta',
                'Numero de Tarjeta' => 'Tarjeta',
                'Fecha Venta' => 'Fecha_Transaccion',
                'Hora' => 'Hora',
                'Terminal' => 'Terminal',
                'Transacción' => 'Referencia',
                'Transaccion' => 'Referencia',
                'Autorización' => 'Codigo_Autorizacion',
                'Autorizacion' => 'Codigo_Autorizacion',
                'Importe' => 'Monto',
                'Fecha Depósito' => 'Fecha_Deposito',
                'Fecha Deposito' => 'Fecha_Deposito'
            ]
        ];

        // COLUMNAS OFICIALES PERMITIDAS (Definición Global)
        $columnas_oficiales = [
            'ID_Externo', 'Afiliacion', 'Fecha_Transaccion', 'Hora', 
            'Monto', 'Codigo_Autorizacion', 'Terminal', 'Referencia', 'Fecha_Deposito', 'Nombre_Archivo'
        ];

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $inserted = 0;
            $skipped = 0;

            if ($bankType === 'BANORTE') {
                $rows = [];
                $rawHeader = [];

                if ($extension === 'xlsx' || $extension === 'xls') {
                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
                    $sheet = $spreadsheet->getActiveSheet();
                    $rows = $sheet->toArray();
                    $rawHeader = array_shift($rows);
                } else {
                    $handle = fopen($filePath, "r");
                    $firstLine = fgets($handle);
                    $delim = (strpos($firstLine, ";") !== false && strpos($firstLine, ",") === false) ? ";" : ",";
                    rewind($handle);
                    $rawHeader = fgetcsv($handle, 0, $delim);
                    while (($row = fgetcsv($handle, 0, $delim)) !== FALSE) {
                        $rows[] = $row;
                    }
                    fclose($handle);
                }

                $mappedIndices = [];
                foreach ($rawHeader as $i => $h) {
                    $stdName = $this->sanitizar_nombre_columna_php($h, 'BANORTE', $coreMap);
                    if (in_array($stdName, $columnas_oficiales)) {
                        $mappedIndices[$stdName] = $i;
                    }
                }

                // --- VALIDACION 100% FECHA DEPOSITO ---
                if (!isset($mappedIndices['Fecha_Deposito'])) {
                    echo json_encode(['status' => 'error', 'message' => 'No se encontro la columna de Fecha de Deposito/Aplicacion en el archivo.']);
                    exit;
                }
                $idxDepo = $mappedIndices['Fecha_Deposito'];
                foreach ($rows as $row) {
                    if (empty(array_filter($row))) continue;
                    $valDepo = $row[$idxDepo] ?? null;
                    if (empty($valDepo)) {
                        echo json_encode(['status' => 'error', 'message' => 'El archivo no cuenta con el 100% de las fechas de deposito/aplicacion. No se proceso ningun registro.']);
                        exit;
                    }
                }

                // Huellas para duplicados (8 CAMPOS CLAVE — sin Fecha_Deposito, igual que Python)
                $stmtH = $conn->query("SELECT Afiliacion, ID_Externo, Fecha_Transaccion, Monto, Hora, Codigo_Autorizacion, Referencia, Terminal FROM banco_banorte");
                $huellas = [];
                while ($r = $stmtH->fetch(PDO::FETCH_ASSOC)) {
                    if ($bankType === 'BANORTE') {
                        $key = $this->clave_huella_banorte($r);
                        $huellas[$key] = true;
                        $afil_db = ltrim($this->normalizar_valor_huella_banorte($r['Afiliacion'] ?? ''), '0');
                        $idext_db = $this->normalizar_valor_huella_banorte($r['ID_Externo'] ?? '', true);
                        $fch = $this->limpiar_fecha_banorte($r['Fecha_Transaccion'] ?? null) ?? '';
                        $monto_db = number_format((float)($r['Monto'] ?? 0), 2, '.', '');
                        $hora_db = $this->limpiar_hora_banorte($r['Hora'] ?? null);
                        $auth_db = $this->normalizar_valor_huella_banorte($r['Codigo_Autorizacion'] ?? '', true);
                        $term_db = $this->normalizar_valor_huella_banorte($r['Terminal'] ?? '', true);
                        $huellas["7f:$afil_db|$idext_db|$fch|$monto_db|$hora_db|$auth_db|$term_db"] = true;
                        continue;
                    }
                    $fch = ($r['Fecha_Transaccion'] instanceof DateTime) ? $r['Fecha_Transaccion']->format('Y-m-d') : substr((string)$r['Fecha_Transaccion'], 0, 10);
                    $hora_db = trim($r['Hora'] ?? '');
                    // SQL Server time type returns HH:MM:SS.NNNNNNN — strip fractional part before normalizing
                    if (preg_match('/^(\d{1,2}):(\d{2}):(\d{2})/', $hora_db, $hm)) {
                        $hora_db = sprintf("%02d:%02d:%02d", $hm[1], $hm[2], $hm[3]);
                    }
                    $afil_db  = ltrim(trim($r['Afiliacion']??''), '0');
                    $idext_db = trim($r['ID_Externo']??'');
                    if (preg_match('/^="(.*)"$/', $idext_db, $em)) $idext_db = $em[1];
                    $monto_db = number_format((float)$r['Monto'], 2, '.', '');
                    $auth_db  = trim($r['Codigo_Autorizacion']??'');
                    if (preg_match('/^="(.*)"$/', $auth_db, $em)) $auth_db = $em[1];
                    $term_db  = trim($r['Terminal']??'');
                    if (preg_match('/^="(.*)"$/', $term_db, $em)) $term_db = $em[1];
                    // Normalizar Referencia: quitar sufijo ".0" de valores numéricos guardados desde CSV
                    $ref_db = trim($r['Referencia']??'');
                    if (preg_match('/^="(.*)"$/', $ref_db, $em)) $ref_db = $em[1];
                    if (preg_match('/^\d+\.0$/', $ref_db)) $ref_db = (string)((int)((float)$ref_db));
                    // Clave 8 campos
                    $key = "$afil_db|$idext_db|$fch|$monto_db|$hora_db|$auth_db|$ref_db|$term_db";
                    $huellas[$key] = true;
                    // Clave 7 campos (sin Referencia): compatibilidad con registros viejos que tienen
                    // Referencia_Pago en lugar de Referencia_Interbancaria
                    $key7 = "7f:$afil_db|$idext_db|$fch|$monto_db|$hora_db|$auth_db|$term_db";
                    $huellas[$key7] = true;
                }

                $sqlIns = "INSERT INTO banco_banorte (".implode(",", $columnas_oficiales).") VALUES (".implode(",", array_fill(0, count($columnas_oficiales), "?")).")";
                $ins = $conn->prepare($sqlIns);

                foreach ($rows as $row) {
                    if (empty(array_filter($row))) continue;

                    $dataRow = [];
                    foreach($columnas_oficiales as $col) {
                        if ($col === 'Nombre_Archivo') { $dataRow[$col] = $dbFilePath; continue; }
                        $val = isset($mappedIndices[$col]) ? $row[$mappedIndices[$col]] : null;
                        // Strip Excel formula notation: ="VALUE" → VALUE
                        if (is_string($val) && preg_match('/^="(.*)"$/', $val, $em)) $val = $em[1];

                        if (in_array($col, ['ID_Externo', 'Afiliacion', 'Codigo_Autorizacion', 'Referencia', 'Terminal'], true)) {
                            $val = $this->normalizar_valor_huella_banorte($val, in_array($col, ['ID_Externo', 'Codigo_Autorizacion', 'Referencia', 'Terminal'], true));
                        }
                        if ($col === 'Monto') {
                            $montoRaw = str_replace(['$', ','], '', $this->normalizar_valor_huella_banorte($val ?? '0'));
                            $val = is_numeric($montoRaw) ? (float)$montoRaw : 0.0;
                        }
                        if ($col === 'Fecha_Transaccion' || $col === 'Fecha_Deposito') {
                            $val = ($val && trim((string)$val) !== '-') ? $this->limpiar_fecha_banorte($val) : null;
                        }
                        if ($col === 'Afiliacion') $val = ltrim(trim($val ?? ''), '0');
                        if ($col === 'Hora') $val = ($val && trim((string)$val) !== '-') ? $this->limpiar_hora_banorte($val) : '00:00:00';
                        if ($col === 'Hora' && $val && trim((string)$val) !== '-' && isset($dataRow['Fecha_Transaccion'])) {
                            // Sólo aplicar ajuste horario para estaciones configuradas como "JUAREZ"
                            $debeAjustar = $this->debe_ajustar_juarez_por_afiliacion($dataRow['Afiliacion'] ?? null, $bankType);
                            if ($debeAjustar) {
                                $ajuste = $this->obtener_ajuste_juarez_php($dataRow['Fecha_Transaccion'], $val);
                                if ($ajuste !== 0) {
                                    try {
                                        $dt_full = new \DateTime($dataRow['Fecha_Transaccion'] . " " . $val);
                                        $dt_full->modify("$ajuste hours");
                                        $val = $dt_full->format('H:i:s');
                                        $dataRow['Fecha_Transaccion'] = $dt_full->format('Y-m-d');
                                    } catch(\Throwable $e) {}
                                }
                            }
                        }
                        $dataRow[$col] = ($val === null || $val === '') ? null : $val;
                    }

                    $hora_row = $this->limpiar_hora_banorte($dataRow['Hora'] ?? null);
                    if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $hora_row)) {
                        $parts = explode(':', $hora_row);
                        $hora_row = sprintf("%02d:%02d:%02d", $parts[0], $parts[1], $parts[2]);
                    }
                    $afil_row  = ltrim($this->normalizar_valor_huella_banorte($dataRow['Afiliacion']??''), '0');
                    $idext_row = $this->normalizar_valor_huella_banorte($dataRow['ID_Externo']??'', true);
                    $fecha_row = $dataRow['Fecha_Transaccion']??'';
                    $monto_row = number_format((float)($dataRow['Monto']??0), 2, '.', '');
                    $auth_row  = $this->normalizar_valor_huella_banorte($dataRow['Codigo_Autorizacion']??'', true);
                    $ref_row   = $this->normalizar_valor_huella_banorte($dataRow['Referencia']??'', true);
                    $term_row  = $this->normalizar_valor_huella_banorte($dataRow['Terminal']??'', true);
                    $keyRow  = "$afil_row|$idext_row|$fecha_row|$monto_row|$hora_row|$auth_row|$ref_row|$term_row";
                    $keyRow7 = "7f:$afil_row|$idext_row|$fecha_row|$monto_row|$hora_row|$auth_row|$term_row";

                    if (empty($dataRow['ID_Externo']) || ($dataRow['Monto'] ?? 0) <= 0) { $skipped++; continue; }
                    if (isset($huellas[$keyRow]) || isset($huellas[$keyRow7])) { $skipped++; continue; }

                    $ins->execute(array_values($dataRow));
                    $huellas[$keyRow] = true;
                    $huellas[$keyRow7] = true;
                    $inserted++;
                }
                
                            } elseif ($bankType === 'SANTANDER') {
                                $allRows = [];
                                $rawHeader = [];

                                if ($extension === 'xlsx' || $extension === 'xls') {
                                    $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
                                    $sheet = $spreadsheet->getActiveSheet();
                                    $allRows = $sheet->toArray();
                                    $rawHeader = array_shift($allRows);
                                } else {
                                    $handle = fopen($filePath, "r");
                                    $firstLine = fgets($handle);
                                    $delim = (strpos($firstLine, ";") !== false && strpos($firstLine, ",") === false) ? ";" : ",";
                                    rewind($handle);
                                    $rawHeader = fgetcsv($handle, 0, $delim);
                                    // Santander sometimes has a displaced header (empty first col)
                                    $shifted = false;
                                    if (empty(trim((string)($rawHeader[0] ?? '')))) {
                                        array_shift($rawHeader);
                                        $shifted = true;
                                    }
                                    while (($row = fgetcsv($handle, 0, $delim)) !== FALSE) {
                                        if ($shifted) array_shift($row);
                                        $allRows[] = $row;
                                    }
                                    fclose($handle);
                                }
                                
                                // 1. Mapear Índices
                                $mappedIndices = [];
                                foreach ($rawHeader as $i => $h) {
                                    $stdName = $this->sanitizar_nombre_columna_php($h, 'SANTANDER', $coreMap);
                                    if (in_array($stdName, $columnas_oficiales)) {
                                        $mappedIndices[$stdName] = $i;
                                    }
                                }

                                // --- VALIDACION 100% FECHA DEPOSITO ---
                                if (!isset($mappedIndices['Fecha_Deposito'])) {
                                    echo json_encode(['status' => 'error', 'message' => 'No se encontro la columna de Fecha de Deposito en el archivo.']);
                                    exit;
                                }
                                $idxDepo = $mappedIndices['Fecha_Deposito'];
                                
                                // Validar que todas las filas tengan fecha de deposito
                                foreach ($allRows as $rowIndex => $row) {
                                    if (empty(array_filter($row))) {
                                        unset($allRows[$rowIndex]);
                                        continue;
                                    }
                                    if (empty($row[$idxDepo] ?? null)) {
                                        echo json_encode(['status' => 'error', 'message' => 'El archivo no cuenta con el 100% de las fechas de deposito. No se proceso ningun registro.']);
                                        exit;
                                    }
                                }
                
                                // 2. Huellas para duplicados (8 CAMPOS CLAVE - ALINEADO CON PYTHON)
                                $stmt = $conn->query("SELECT Afiliacion, ID_Externo, Fecha_Transaccion, Monto, Hora, Codigo_Autorizacion, Referencia, Terminal FROM banco_getnet");
                                $huellas = [];
                                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $fch = ($r['Fecha_Transaccion'] instanceof DateTime) ? $r['Fecha_Transaccion']->format('Y-m-d') : substr((string)$r['Fecha_Transaccion'], 0, 10);
                                    
                                    // Normalizar HORA de la DB para que coincida con la del CSV
                                    $hora_db = trim($r['Hora'] ?? '');
                                    if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $hora_db)) {
                                        $parts = explode(':', $hora_db);
                                        $hora_db = sprintf("%02d:%02d:%02d", $parts[0], $parts[1], $parts[2]);
                                    }

                                    $key = ltrim(trim($r['Afiliacion'] ?? ''), '0') . '|' . 
                                           trim($r['ID_Externo'] ?? '') . '|' . 
                                           $fch . '|' . 
                                           number_format((float)$r['Monto'], 2, '.', '') . '|' .
                                           $hora_db . '|' .
                                           trim($r['Codigo_Autorizacion'] ?? '') . '|' .
                                           trim($r['Referencia'] ?? '') . '|' .
                                           trim($r['Terminal'] ?? '');
                                    $huellas[$key] = true;
                                }
                
                                // 3. Preparar SQL Estándar
                                $sqlIns = "INSERT INTO banco_getnet (".implode(",", $columnas_oficiales).") VALUES (".implode(",", array_fill(0, count($columnas_oficiales), "?")).")";
                                $ins = $conn->prepare($sqlIns);
                
                                // Ruta relativa para la DB
                                $dbFilePath = $subPath . $safeName;
                
                                foreach ($allRows as $row) {
                                    $dataRow = [];
                                    foreach($columnas_oficiales as $col) {
                                        if ($col === 'Nombre_Archivo') { $dataRow[$col] = $dbFilePath; continue; }
                                        $val = isset($mappedIndices[$col]) ? ($row[$mappedIndices[$col]] ?? null) : null;
                                        
                                        if ($col === 'Monto') $val = (float)str_replace(['$', ','], '', $val ?? 0);
                                        if ($col === 'Fecha_Transaccion' || $col === 'Fecha_Deposito') {
                                            if ($val && trim((string)$val) !== '-') {
                                                try {
                                                    $d = \DateTime::createFromFormat('d/m/Y', $val);
                                                    if (!$d) $d = new \DateTime($val);
                                                    $val = $d ? $d->format('Y-m-d') : null;
                                                } catch (\Throwable $e) {
                                                    $val = null;
                                                }
                                            } else {
                                                $val = null;
                                            }
                                        }
                                        if ($col === 'Afiliacion') $val = ltrim(trim($val ?? ''), '0');
                                        if ($col === 'Hora' && $val && trim((string)$val) !== '-') {
                                            $h_clean = strtolower(trim($val));
                                            
                                            // Normalización robusta: quitar puntos, asegurar un solo espacio antes de am/pm
                                            $h_clean = str_replace('.', '', $h_clean);
                                            $h_clean = preg_replace('/([ap])\s*m/', '$1m', $h_clean); // unir a m -> am
                                            $h_clean = str_replace(['am', 'pm'], [' am', ' pm'], $h_clean);
                                            $h_clean = preg_replace('/\s+/', ' ', $h_clean);
                                            $h_clean = trim($h_clean);

                                            if (strpos($h_clean, 'am') !== false || strpos($h_clean, 'pm') !== false) {
                                                $d_h = \DateTime::createFromFormat('h:i:s a', $h_clean);
                                                if (!$d_h) $d_h = \DateTime::createFromFormat('g:i:s a', $h_clean);
                                                if (!$d_h) $d_h = \DateTime::createFromFormat('h:i a', $h_clean);
                                                if (!$d_h) $d_h = \DateTime::createFromFormat('g:i a', $h_clean);
                                                
                                                if ($d_h) {
                                                    $val = $d_h->format('H:i:s');
                                                }
                                            }
                                            
                                            // Asegurar ceros a la izquierda si ya es 24h pero falta el cero (ej: 9:05:00)
                                            if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $val)) {
                                                $parts = explode(':', $val);
                                                $val = sprintf("%02d:%02d:%02d", $parts[0], $parts[1], $parts[2]);
                                            }
                                            
                                            // AJUSTE HORARIO JUAREZ (solo estaciones tipo JUAREZ)
                                            if (isset($dataRow['Fecha_Transaccion'])) {
                                                $debeAjustar = $this->debe_ajustar_juarez_por_afiliacion($dataRow['Afiliacion'] ?? null, $bankType);
                                                if ($debeAjustar) {
                                                    $ajuste = $this->obtener_ajuste_juarez_php($dataRow['Fecha_Transaccion']);
                                                    if ($ajuste !== 0) {
                                                        try {
                                                            $dt_full = new \DateTime($dataRow['Fecha_Transaccion'] . " " . $val);
                                                            $dt_full->modify("$ajuste hours");
                                                            $val = $dt_full->format('H:i:s');
                                                            $dataRow['Fecha_Transaccion'] = $dt_full->format('Y-m-d');
                                                        } catch(\Throwable $e) {}
                                                    }
                                                }
                                            }
                                        }
                                        $dataRow[$col] = ($val === null || $val === '') ? null : $val;
                                    }

                                    // EVITAR REGISTROS FANTASMA (SIN ID O MONTO) - ALINEADO CON PYTHON
                                    $id_ext = trim($dataRow['ID_Externo'] ?? '');
                                    if (empty($id_ext) || $id_ext === '-' || ($dataRow['Monto'] ?? 0) <= 0) {
                                        $skipped++;
                                        continue;
                                    }
                
                                    // Huella para saltar duplicados (8 campos) - GENERADA CON DATOS FINALES
                                    $huella = trim($dataRow['Afiliacion'] ?? '') . '|' . 
                                              trim($dataRow['ID_Externo'] ?? '') . '|' . 
                                              trim($dataRow['Fecha_Transaccion'] ?? '') . '|' . 
                                              number_format((float)($dataRow['Monto'] ?? 0), 2, '.', '') . '|' . 
                                              trim($dataRow['Hora'] ?? '') . '|' . 
                                              trim($dataRow['Codigo_Autorizacion'] ?? '') . '|' . 
                                              trim($dataRow['Referencia'] ?? '') . '|' . 
                                              trim($dataRow['Terminal'] ?? '');
                                    
                                    if (isset($huellas[$huella])) { 
                                        $skipped++; 
                                        continue; 
                                    }
                
                                    $ins->execute(array_values($dataRow));
                                    $inserted++;
                                    $huellas[$huella] = true; // Prevenir duplicados en el mismo archivo
                                }
                            } elseif ($bankType === 'AMEX') {
                                $allRows = [];
                                $rawHeader = [];

                                                                                                  $handle = fopen($filePath, "r");
                                                                                                  // AMEX CSV usually has 9 lines of header before the actual "Transactions" header
                                                                                                  for($i=0; $i<9; $i++) fgets($handle); 
                                                                                                  
                                                                                                  // Buscamos la primera línea que no esté vacía para el header
                                                                                                  while (($headerLine = fgetcsv($handle, 0, ",")) !== FALSE) {
                                                                                                      if (empty(array_filter($headerLine))) continue;
                                                                                                      $rawHeader = $headerLine;
                                                                                                      break;
                                                                                                  }
                                                                 
                                                                                                  while (($row = fgetcsv($handle, 0, ",")) !== FALSE) {                                    if (empty(array_filter($row))) continue;
                                    $allRows[] = $row;
                                }
                                fclose($handle);

                                // 1. Mapear Índices
                                $mappedIndices = [];
                                foreach ($rawHeader as $i => $h) {
                                    $stdName = $this->sanitizar_nombre_columna_php($h, 'AMEX', $coreMap);
                                    if (in_array($stdName, $columnas_oficiales) || $stdName === 'Monto_Pago' || $stdName === 'Tarjeta') {
                                        $mappedIndices[$stdName] = $i;
                                    }
                                }

                                // VALIDACION FECHA PAGO (AMEX)
                                if (!isset($mappedIndices['Fecha_Deposito'])) {
                                    echo json_encode(['status' => 'error', 'message' => 'No se encontro la columna de Fecha de Pago en el archivo AMEX.']);
                                    exit;
                                }

                                // 2. Huellas AMEX (LLAVE COMPUESTA: Afiliacion, F.Trans, F.Pago, Monto, Monto_Pago, Tarjeta, Terminal, ID_Externo)
                                $stmt = $conn->query("SELECT Afiliacion, Fecha_Transaccion, Monto, Terminal, Fecha_Deposito, Monto_Pago, Tarjeta, ID_Externo FROM banco_amex");
                                $huellas = [];
                                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $fch = ($r['Fecha_Transaccion'] instanceof DateTime) ? $r['Fecha_Transaccion']->format('Y-m-d') : substr((string)$r['Fecha_Transaccion'], 0, 10);
                                    $fch_dep = ($r['Fecha_Deposito'] instanceof DateTime) ? $r['Fecha_Deposito']->format('Y-m-d') : substr((string)$r['Fecha_Deposito'], 0, 10);
                                    
                                    $key = trim($r['Afiliacion'] ?? '') . '|' . 
                                           $fch . '|' . 
                                           $fch_dep . '|' . 
                                           number_format((float)$r['Monto'], 2, '.', '') . '|' . 
                                           number_format((float)($r['Monto_Pago'] ?? 0), 2, '.', '') . '|' . 
                                           trim($r['Tarjeta'] ?? '') . '|' . 
                                           trim($r['Terminal'] ?? '') . '|' . 
                                           trim($r['ID_Externo'] ?? '');
                                    $huellas[$key] = true;
                                }

                                $columnas_amex = array_merge($columnas_oficiales, ['Monto_Pago', 'Tarjeta']);
                                $sqlIns = "INSERT INTO banco_amex (".implode(",", $columnas_amex).") VALUES (".implode(",", array_fill(0, count($columnas_amex), "?")).")";
                                $ins = $conn->prepare($sqlIns);

                                foreach ($allRows as $row) {
                                    $dataRow = [];
                                    foreach($columnas_amex as $col) {
                                        if ($col === 'Nombre_Archivo') { $dataRow[$col] = $dbFilePath; continue; }
                                        $val = isset($mappedIndices[$col]) ? ($row[$mappedIndices[$col]] ?? null) : null;
                                        
                                        if ($col === 'Monto' || $col === 'Monto_Pago') {
                                            $val = (float)str_replace(['MXN', '$', ',', ' '], '', $val ?? 0);
                                        }

                                        if ($col === 'Fecha_Transaccion' || $col === 'Fecha_Deposito') {
                                            if ($val && trim((string)$val) !== '-') {
                                                try {
                                                    $d = \DateTime::createFromFormat('j/n/Y', $val); // Soporta 1/2/2026
                                                    if (!$d) $d = \DateTime::createFromFormat('d/m/Y', $val);
                                                    if (!$d) $d = new \DateTime($val);
                                                    $val = $d ? $d->format('Y-m-d') : null;
                                                } catch (\Throwable $e) { $val = null; }
                                            } else { $val = null; }
                                        }
                                        if ($col === 'Afiliacion') $val = ltrim(trim($val ?? ''), '0');
                                        
                                        $dataRow[$col] = ($val === null || $val === '') ? null : $val;
                                    }

                                    // Para AMEX, si no tenemos Referencia pero sí ID_Externo, lo usamos como Referencia
                                    if (empty($dataRow['Referencia']) && !empty($dataRow['ID_Externo'])) {
                                        $dataRow['Referencia'] = $dataRow['ID_Externo'];
                                    }

                                    if (($dataRow['Monto'] ?? 0) <= 0) { $skipped++; continue; }

                                    // LLAVE COMPUESTA AMEX (8 campos)
                                    $huellaAMEX = trim($dataRow['Afiliacion'] ?? '') . '|' . 
                                                  ($dataRow['Fecha_Transaccion'] ?? '') . '|' . 
                                                  ($dataRow['Fecha_Deposito'] ?? '') . '|' . 
                                                  number_format((float)($dataRow['Monto'] ?? 0), 2, '.', '') . '|' . 
                                                  number_format((float)($dataRow['Monto_Pago'] ?? 0), 2, '.', '') . '|' . 
                                                  trim($dataRow['Tarjeta'] ?? '') . '|' . 
                                                  trim($dataRow['Terminal'] ?? '') . '|' . 
                                                  trim($dataRow['ID_Externo'] ?? '');

                                    if (isset($huellas[$huellaAMEX])) {
                                        $skipped++;
                                        continue;
                                    }

                                    $ins->execute(array_values($dataRow));
                                    $inserted++;
                                    $huellas[$huellaAMEX] = true;
                                }
                            } elseif ($bankType === 'BANKAOOL') {
                                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($filePath);
                                $sheet = $spreadsheet->getActiveSheet();
                                $allRows = $sheet->toArray(null, true, false, false);
                                $rawHeader = array_shift($allRows);
                                $normalizeHeader = static function ($value) {
                                    $value = mb_strtolower(trim(preg_replace('/\s+/u', ' ', (string)$value)), 'UTF-8');
                                    $value = strtr($value, ['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
                                    return preg_replace('/[^a-z0-9]+/', '', $value);
                                };
                                $requiredHeaders = [
                                    'id'=>'ID_Externo', 'numeroafiliacion'=>'Afiliacion',
                                    'fechatransaccion'=>'FechaHora', 'importe'=>'Monto',
                                    'autorizacion'=>'Codigo_Autorizacion', 'terminal'=>'Terminal',
                                    'referencia'=>'Referencia', 'estatus'=>'Estatus'
                                ];
                                $indices = [];
                                foreach ($rawHeader as $i => $header) {
                                    $key = $normalizeHeader($header);
                                    if (isset($requiredHeaders[$key])) $indices[$requiredHeaders[$key]] = $i;
                                }
                                foreach (['ID_Externo','Afiliacion','FechaHora','Monto','Codigo_Autorizacion','Terminal','Referencia','Estatus'] as $required) {
                                    if (!isset($indices[$required])) throw new Exception('El archivo Bankaool no contiene la columna requerida: ' . $required);
                                }

                                $approved = [];
                                $skipped = 0;
                                foreach ($allRows as $row) {
                                    if (empty(array_filter($row, static fn($v) => $v !== null && trim((string)$v) !== ''))) continue;
                                    $affiliate = trim((string)($row[$indices['Afiliacion']] ?? ''));
                                    if ($affiliate !== '' && ltrim($affiliate, '0') !== '9990624') {
                                        throw new Exception('El archivo Bankaool contiene una afiliación distinta de 9990624. No se insertó ningún registro.');
                                    }
                                    $status = mb_strtolower(trim((string)($row[$indices['Estatus']] ?? '')), 'UTF-8');
                                    if ($status !== 'aprobada') { $skipped++; continue; }
                                    $id = trim((string)($row[$indices['ID_Externo']] ?? ''));
                                    $rawDate = $row[$indices['FechaHora']] ?? null;
                                    $rawAmount = $row[$indices['Monto']] ?? null;
                                    if ($id === '' || $affiliate === '' || $rawDate === null || $rawDate === '' || $rawAmount === null || $rawAmount === '') {
                                        throw new Exception('Hay filas aprobadas sin ID, fecha, importe o afiliación. No se insertó ningún registro.');
                                    }
                                    try {
                                        if (is_numeric($rawDate)) $dateTime = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$rawDate);
                                        else {
                                            $dateText = trim((string)$rawDate);
                                            $dateTime = false;
                                            foreach (['!d/m/Y H:i:s', '!d/m/Y H:i', '!Y-m-d H:i:s', '!Y-m-d\\TH:i:sP', '!Y-m-d\\TH:i:s\\Z'] as $dateFormat) {
                                                $candidate = \DateTime::createFromFormat($dateFormat, $dateText);
                                                $dateErrors = \DateTime::getLastErrors();
                                                if ($candidate && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))) {
                                                    $dateTime = $candidate;
                                                    break;
                                                }
                                            }
                                            if (!$dateTime) throw new Exception('invalid date');
                                        }
                                    } catch (\Throwable $e) { throw new Exception('Fecha inválida en fila aprobada de Bankaool. No se insertó ningún registro.'); }
                                    $amountText = is_numeric($rawAmount) ? (string)$rawAmount : str_replace(['$', ',', ' '], '', (string)$rawAmount);
                                    if (!is_numeric($amountText)) throw new Exception('Importe inválido en fila aprobada de Bankaool. No se insertó ningún registro.');
                                    $approved[] = [
                                        'ID_Externo'=>$id, 'Afiliacion'=>ltrim($affiliate, '0'),
                                        'Fecha_Transaccion'=>$dateTime->format('Y-m-d'), 'Hora'=>$dateTime->format('H:i:s'),
                                        'Monto'=>(float)$amountText,
                                        'Codigo_Autorizacion'=>isset($indices['Codigo_Autorizacion']) ? trim((string)($row[$indices['Codigo_Autorizacion']] ?? '')) : null,
                                        'Terminal'=>isset($indices['Terminal']) ? trim((string)($row[$indices['Terminal']] ?? '')) : null,
                                        'Referencia'=>isset($indices['Referencia']) ? trim((string)($row[$indices['Referencia']] ?? '')) : null,
                                        'Fecha_Deposito'=>null, 'Nombre_Archivo'=>$dbFilePath
                                    ];
                                }

                                $stmt = $conn->query('SELECT ID_Externo, Afiliacion, Fecha_Transaccion, Hora, Monto, Codigo_Autorizacion, Terminal, Referencia FROM banco_bankaool');
                                $ids = $fingerprints = [];
                                while ($existing = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $ids[trim((string)$existing['Afiliacion']).'|'.trim((string)$existing['ID_Externo'])] = true;
                                    $existingDate = $existing['Fecha_Transaccion'] instanceof \DateTimeInterface
                                        ? $existing['Fecha_Transaccion']->format('Y-m-d')
                                        : substr((string)$existing['Fecha_Transaccion'], 0, 10);
                                    $fingerprints[implode('|', [trim((string)$existing['Afiliacion']), $existingDate, trim((string)$existing['Hora']), number_format((float)$existing['Monto'],2,'.',''), trim((string)$existing['Codigo_Autorizacion']), trim((string)$existing['Terminal']), trim((string)$existing['Referencia'])])] = true;
                                }
                                $columns = $columnas_oficiales;
                                $ins = $conn->prepare('INSERT INTO banco_bankaool ('.implode(',', $columns).') VALUES ('.implode(',', array_fill(0,count($columns),'?')).')');
                                $conn->beginTransaction();
                                try {
                                    foreach ($approved as $dataRow) {
                                        $idKey = $dataRow['Afiliacion'].'|'.$dataRow['ID_Externo'];
                                        $fingerprint = implode('|', [$dataRow['Afiliacion'],$dataRow['Fecha_Transaccion'],$dataRow['Hora'],number_format($dataRow['Monto'],2,'.',''),trim((string)$dataRow['Codigo_Autorizacion']),trim((string)$dataRow['Terminal']),trim((string)$dataRow['Referencia'])]);
                                        if (isset($ids[$idKey]) || isset($fingerprints[$fingerprint])) { $skipped++; continue; }
                                        $ins->execute(array_values($dataRow));
                                        $ids[$idKey] = $fingerprints[$fingerprint] = true;
                                        $inserted++;
                                    }
                                    $conn->commit();
                                } catch (\Throwable $e) { if ($conn->inTransaction()) $conn->rollBack(); throw $e; }
                            } elseif ($bankType === 'AFIRME') {
                                $allRows = [];
                                $rawHeader = [];

                                $handle = fopen($filePath, "r");
                                // Afirme CSV starts directly with headers
                                $headerLine = fgetcsv($handle, 0, ",");
                                if ($headerLine && count($headerLine) > 1) {
                                    $rawHeader = $headerLine;
                                }

                                while (($row = fgetcsv($handle, 0, ",")) !== FALSE) {
                                    if (empty(array_filter($row))) continue;
                                    $allRows[] = $row;
                                }
                                fclose($handle);

                                // 1. Mapear Índices
                                $mappedIndices = [];
                                foreach ($rawHeader as $i => $h) {
                                    $stdName = $this->sanitizar_nombre_columna_php($h, 'AFIRME', $coreMap);
                                    if (in_array($stdName, $columnas_oficiales) || $stdName === 'Tarjeta') {
                                        $mappedIndices[$stdName] = $i;
                                    }
                                }

                                // 2. Huellas AFIRME (LLAVE COMPUESTA: Afiliacion, Tarjeta, F.Trans, Hora, Monto, Auth, Terminal, ID_Externo)
                                $stmt = $conn->query("SELECT Afiliacion, Tarjeta, Fecha_Transaccion, Hora, Monto, Codigo_Autorizacion, Terminal, ID_Externo FROM banco_afirme");
                                $huellas = [];
                                while ($r = $stmt->fetch(PDO::FETCH_ASSOC)) {
                                    $fch = ($r['Fecha_Transaccion'] instanceof DateTime) ? $r['Fecha_Transaccion']->format('Y-m-d') : substr((string)$r['Fecha_Transaccion'], 0, 10);
                                    
                                    // Normalizar HORA
                                    $hora_db = trim($r['Hora'] ?? '');
                                    if (preg_match('/^\d{1,2}:\d{2}:\d{2}$/', $hora_db)) {
                                        $parts = explode(':', $hora_db);
                                        $hora_db = sprintf("%02d:%02d:%02d", $parts[0], $parts[1], $parts[2]);
                                    }

                                    $key = trim($r['Afiliacion'] ?? '') . '|' . 
                                           trim($r['Tarjeta'] ?? '') . '|' . 
                                           $fch . '|' . 
                                           $hora_db . '|' . 
                                           number_format((float)$r['Monto'], 2, '.', '') . '|' . 
                                           trim($r['Codigo_Autorizacion'] ?? '') . '|' . 
                                           trim($r['Terminal'] ?? '') . '|' . 
                                           trim($r['ID_Externo'] ?? '');
                                    $huellas[$key] = true;
                                }

                                $sqlIns = "INSERT INTO banco_afirme (".implode(",", $columnas_oficiales).", Tarjeta) VALUES (".implode(",", array_fill(0, count($columnas_oficiales), "?")).", ?)";
                                $ins = $conn->prepare($sqlIns);

                                foreach ($allRows as $row) {
                                    $dataRow = [];
                                    $rawTarjeta = '';

                                    foreach($columnas_oficiales as $col) {
                                        if ($col === 'Nombre_Archivo') { $dataRow[$col] = $dbFilePath; continue; }
                                        $val = isset($mappedIndices[$col]) ? ($row[$mappedIndices[$col]] ?? null) : null;
                                        
                                        if ($col === 'Monto') $val = (float)str_replace(['$', ',', ' '], '', $val ?? 0);
                                        if ($col === 'Fecha_Transaccion' || $col === 'Fecha_Deposito') {
                                            if ($val && trim((string)$val) !== '-') {
                                                try {
                                                    $d = \DateTime::createFromFormat('d/m/Y', $val);
                                                    if (!$d) $d = new \DateTime($val);
                                                    $val = $d ? $d->format('Y-m-d') : null;
                                                } catch (\Throwable $e) { $val = null; }
                                            } else { $val = null; }
                                        }
                                        if ($col === 'Afiliacion') $val = ltrim(trim($val ?? ''), '0');
                                        
                                        if ($col === 'Hora' && $val && trim((string)$val) !== '-' && isset($dataRow['Fecha_Transaccion'])) {
                                            // AJUSTE HORARIO JUAREZ
                                            $debeAjustar = $this->debe_ajustar_juarez_por_afiliacion($dataRow['Afiliacion'] ?? null, $bankType);
                                            if ($debeAjustar) {
                                                $ajuste = $this->obtener_ajuste_juarez_php($dataRow['Fecha_Transaccion']);
                                                if ($ajuste !== 0) {
                                                    try {
                                                        $dt_full = new \DateTime($dataRow['Fecha_Transaccion'] . " " . $val);
                                                        $dt_full->modify("$ajuste hours");
                                                        $val = $dt_full->format('H:i:s');
                                                        $dataRow['Fecha_Transaccion'] = $dt_full->format('Y-m-d');
                                                    } catch(\Throwable $e) {}
                                                }
                                            }
                                        }

                                        $dataRow[$col] = ($val === null || $val === '') ? null : $val;
                                    }

                                    $rawTarjeta = isset($mappedIndices['Tarjeta']) ? trim($row[$mappedIndices['Tarjeta']] ?? '') : '';
                                    
                                    // Asegurar Referencia (Transaccion) explícitamente para Afirme
                                    if (empty($dataRow['Referencia']) && isset($mappedIndices['Referencia'])) {
                                        $dataRow['Referencia'] = trim($row[$mappedIndices['Referencia']] ?? '');
                                    }

                                    // Para Afirme, si el monto es negativo, lo ponemos en 0 (ajuste solicitado)
                                    if (($dataRow['Monto'] ?? 0) < 0) {
                                        $dataRow['Monto'] = 0;
                                    }

                                    // LLAVE COMPUESTA AFIRME (8 campos) para unicidad
                                    $huellaAFIRME = trim($dataRow['Afiliacion'] ?? '') . '|' . 
                                                    trim($rawTarjeta) . '|' . 
                                                    ($dataRow['Fecha_Transaccion'] ?? '') . '|' . 
                                                    ($dataRow['Hora'] ?? '') . '|' . 
                                                    number_format((float)($dataRow['Monto'] ?? 0), 2, '.', '') . '|' . 
                                                    trim($dataRow['Codigo_Autorizacion'] ?? '') . '|' . 
                                                    trim($dataRow['Terminal'] ?? '') . '|' . 
                                                    trim($dataRow['Referencia'] ?? ''); 

                                    // Asignamos la llave compuesta al ID_Externo como se solicitó
                                    $dataRow['ID_Externo'] = $huellaAFIRME;

                                    if (isset($huellas[$huellaAFIRME])) {
                                        $skipped++;
                                        continue;
                                    }

                                    // Parametros para SQL: columnas oficiales + Tarjeta
                                    $params = array_values($dataRow);
                                    $params[] = $rawTarjeta;

                                    $ins->execute($params);
                                    $inserted++;
                                    $huellas[$huellaAFIRME] = true;
                                }
                            }

            // Limpiar logs de debug previos
            if (file_exists('debug_santander_upload.log')) @unlink('debug_santander_upload.log');
            if (file_exists('conciliacion_debug.log')) @unlink('conciliacion_debug.log');

            // Limpiar archivo temporal si se creó desde Base64
            if ($isTempFile && file_exists($filePath)) {
                @unlink($filePath);
            }

            echo json_encode([
                'status' => 'success', 
                'inserted' => $inserted, 
                'skipped' => $skipped
            ]);

        } catch (Exception $e) {
            if ($isTempFile && file_exists($filePath)) @unlink($filePath);
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    public function conc_test() {
        $this->setup_conciliacion_v2(true); // Auto-migration V2 (Silencioso)

        echo $this->twig->render($this->route . 'test.html');
    }

    // =========================================================================
    // 1. OBTENER CATÁLOGO DE ESTACIONES (Para ControlGas) - UNIFICADO CON AFIL
    // =========================================================================
    public function get_estaciones_catalogo() {
        ob_clean();
        header('Content-Type: application/json');
        
        $server = "192.168.0.6"; 
        $db = "TG"; 
        $user = "cguser"; 
        $pass = "sahei1712"; 
        
        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // RFC se toma de Estaciones (fuente autoritativa), no de Tesoreria_afil.
            // El filtro se mantiene opcional para no romper los consumidores
            // históricos de este catálogo.
            $empresa = strtoupper(trim((string)($_GET['empresa'] ?? '')));
            $catalogoCompleto = ($_GET['all'] ?? '') === '1';
            $empresaWhere = '';
            if (in_array($empresa, ['DIAZ GAS','FORANEAS','GASOMEX'], true)) {
                $empresaWhere = ' AND ' . EfcConciliacionModel::stationSqlCondition($empresa, 'T1');
            }
            // Para la conciliación por empresa se requiere el catálogo completo,
            // incluso si la estación todavía no existe en Tesoreria_afil.
            $from = $catalogoCompleto ? "FROM Estaciones T1" : ($empresa === ''
                ? "FROM Estaciones T1 INNER JOIN Tesoreria_afil T2 ON T1.Codigo = T2.estacion_id"
                : "FROM Estaciones T1");
            $sql = "SELECT DISTINCT
                        T1.Codigo,
                        T1.Nombre,
                        T1.Estacion AS Estacion,
                        ISNULL(T1.RFC, 'FORANEAS') as RFC,
                        CASE WHEN T1.RFC = 'DGA930823KD3' THEN 'DIAZ GAS'
                             WHEN T1.RFC = 'DGM880621FU5' THEN 'GASOMEX'
                             ELSE 'FORANEAS' END AS Empresa
                    $from
                    WHERE T1.Codigo <> 0
                    AND T1.Nombre <> N'01 Malecón'
                    $empresaWhere
                    ORDER BY T1.Nombre";

            $stmt = $conn->query($sql);
            $result = [];
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                $rfc = trim($row['RFC']);
                // Normalizar valores vacíos
                if($rfc === '' || $rfc === 'NULL') {
                    $rfc = 'FORANEAS';
                }
                $row['RFC'] = $rfc;
                if ($empresa !== '') $row['Empresa'] = $empresa;
                $result[] = $row;
            }

            // INYECCIÓN MANUAL COLOSIO (Si no viene de BD)
            $foundColosio = false;
            foreach($result as $r) {
                if ((int)$r['Codigo'] === 333 || strtoupper(trim((string)$r['Nombre'])) === 'COLOSIO') $foundColosio = true;
            }

            if(!$foundColosio && ($empresa === '' || $empresa === 'FORANEAS')) {
                $result[] = [
                    'Codigo' => 333,
                    'Nombre' => 'COLOSIO',
                    'Estacion' => 333,
                    'RFC'    => 'FORANEAS',
                    'Empresa'=> 'FORANEAS'
                ];
                // Reordenar alfabéticamente
                usort($result, function($a, $b) { return strcmp($a['Nombre'], $b['Nombre']); });
            }
            
            echo json_encode(["status" => "success", "respuesta" => $result]);

        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // 2. OBTENER VENTAS LOCAL (Reemplazo de API externa)
    // =========================================================================
    public function get_ventas_local() {
        ob_clean();
        header('Content-Type: application/json');

        // 1. Leer el JSON entrante (Misma estructura que enviaba el JS a la API vieja)
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validar datos básicos
        if (!isset($input['Datos']['FechaInicial']) || !isset($input['Datos']['Gasolinera'])) {
            echo json_encode(["status" => "error", "message" => "Faltan parámetros"]);
            exit;
        }

        $fIniStr = $input['Datos']['FechaInicial']; // YYYYMMDD
        $fFinStr = $input['Datos']['FechaFinal'];   // YYYYMMDD
        $codGas  = intval($input['Datos']['Gasolinera']);

        // Configuración BD (Usar tus credenciales)
        $server = "192.168.0.6"; 
        $db = "TG"; 
        $user = "cguser"; 
        $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // 2. Query SQL optimizado
            $sql = "
                DECLARE @fInicio INT = DATEDIFF(dd, 0, :fIni) + 1;
                DECLARE @fFin INT    = DATEDIFF(dd, 0, :fFin) + 1;

                SELECT 
                    -- ID ÚNICO
                    CAST(i.fch AS VARCHAR) + '-' + 
                    CAST(i.codisl AS VARCHAR) + '-' + 
                    CAST(i.nrotur AS VARCHAR) + '-' + 
                    CAST(i.codval AS VARCHAR) AS ID_Unico,

                    -- DATOS GENERALES
                    CONVERT(VARCHAR, CONVERT(SMALLDATETIME, i.fch - 1, 106), 103) AS FechaVisual,
                    i.fch, 
                    i.nrotur AS Turno,
                    v.den AS Concepto,
                    CAST(i.mto AS DECIMAL(18,2)) AS Total,
                    
                    -- COLUMNAS QUE FALTABAN
                    i.codgas AS CodEstacion,  -- <--- FALTABA ESTO
                    g.abr AS Estacion,

                    -- LÓGICA DE TIPO (RESTAURADA)
                    CASE
                        WHEN i.codval = 6 THEN 'EFECTIVO'
                        WHEN i.codval = 192 THEN 'MORALLA'
                        WHEN i.codval = 5 THEN 'BILLETE'
                        WHEN i.codval IN (-3001, 194, 197, -3002, 204, 167, 28, 127, 207, 196, 198, 211, 203, 206, 212, 201, 210, 209, 205) THEN 'VALES/TARJETAS'
                        WHEN i.codval = 28 THEN 'CLTCREDITO'
                        WHEN i.codval = 127 THEN 'CLTDEBITO'
                        WHEN i.codval = 145 THEN 'PROMOCIONES MKT'
                        WHEN i.codval = 216 THEN 'ULTRAGAS'
                        ELSE 'OTROS'
                    END AS Tipo

                FROM [SG12].[dbo].[Ingresos] i
                INNER JOIN [SG12].[dbo].[Gasolineras] g ON i.codgas = g.cod
                INNER JOIN [SG12].[dbo].[Valores] v ON i.codval = v.cod

                WHERE 
                    i.fch BETWEEN @fInicio AND @fFin
                    AND i.codgas = :codGas
                
                ORDER BY i.fch, i.nrotur, i.codval
            ";

            $stmt = $conn->prepare($sql);
            $stmt->bindParam(':fIni', $fIniStr);
            $stmt->bindParam(':fFin', $fFinStr);
            $stmt->bindParam(':codGas', $codGas);
            $stmt->execute();

            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // 3. Estructura de respuesta compatible con tu JS actual
            // El JS espera: { respuesta: [ ...array... ] } (Basado en tu código anterior)
            echo json_encode([
                "status" => "success", 
                "respuesta" => $data 
            ]);

        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => "SQL Error: " . $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // TESORERIA GENERAL (0956)
    // =========================================================================
    public function get_tesoreria_data() {
        ob_clean();
        header('Content-Type: application/json');

        $server = "192.168.0.6";
        $db = "TG";
        $user = "cguser";
        $pass = "sahei1712";
        
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $sql = "SELECT TOP 4000 Fecha, Referencia, Descripcion, Sucursal, Depositos, Retiros, Saldo 
                    FROM Tesoreria_0956 
                    WHERE YEAR(Fecha) = ? AND MONTH(Fecha) = ?
                    ORDER BY Fecha ASC";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute([$year, $month]);
            
            $result = [];

            while($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                $fechaVal = $row['Fecha'];
                if ($fechaVal instanceof DateTime) {
                    $row['Fecha'] = $fechaVal->format('Y-m-d');
                } else {
                    $row['Fecha'] = substr((string)$fechaVal, 0, 10);
                }

                $row['Depositos'] = (float)$row['Depositos'];
                $row['Retiros']   = (float)$row['Retiros'];
                $row['Saldo']     = (float)$row['Saldo'];
                
                $result[] = $row;
            }

            echo json_encode(["status" => "success", "data" => $result]);

        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // 2. TESORERIA BANORTE
    // =========================================================================
    /**
     * Los estados de cuenta Banorte mezclan los depósitos de ventas con
     * reembolsos, IVA/comisiones de DCC, traspasos y devoluciones SPEI. Estos
     * últimos pueden traer la afiliación en el texto, pero no son venta y no
     * deben llegar a la conciliación.
     */
    private function es_deposito_venta_banorte(string ...$campos): bool {
        $texto = strtoupper(implode(' ', array_filter(array_map('trim', $campos))));
        if ($texto === '') return false;

        return preg_match(
            '/\b(?:COM\.?\s*PAG\.?|COMISI[ÓO]N(?:ES)?|IVA|DCC|REEMB(?:OLSO)?|TRASPASO|PR[ÉE]STAMO|CUENTA\s+PROPIA|DEV\.?\s*SPEI(?:CUENTA)?|SPEI\s+RECIBIDO)\b/u',
            $texto
        ) !== 1;
    }

    /**
     * Migrado 2026-08-19 de las tablas legacy Tesoreria_0956/A9475/8876/FG4113
     * (dejaron de recibir cargas tras pasar la importación de Banorte al flujo
     * de TG.dbo.movimientos_bancarios) a leer directamente de esa tabla, mismo
     * patrón que Santander/Afirme en emitir_tesoreria_movimientos_bancarios().
     * Se conserva es_deposito_venta_banorte() para excluir comisiones, IVA/DCC,
     * traspasos y devoluciones SPEI que no son depósito de venta.
     */
    public function get_tesoreria_banorte() {
        ob_clean();
        header('Content-Type: application/json');
        $year  = (int)($_GET['year'] ?? date('Y'));
        $month = (int)($_GET['month'] ?? date('m'));

        try {
            $conn = $this->v3_conn();

            $stmtAfil = $conn->prepare(
                "SELECT A.afiliacion,
                        ISNULL(S.Nombre, V.Nombre) as Estacion,
                        ISNULL(A.rfc, 'FORANEAS') as RFC
                 FROM Tesoreria_afil A
                 LEFT JOIN Estaciones S ON A.estacion_id = S.Codigo
                 LEFT JOIN Tesoreria_Estaciones_Virtuales V ON A.estacion_id = V.Codigo
                 WHERE A.entidad_id = 4
                 AND LEN(ISNULL(A.afiliacion,'')) > 0
                 AND (S.Nombre IS NOT NULL OR V.Nombre IS NOT NULL)"
            );
            $stmtAfil->execute();
            $catalogo = [];
            while ($r = $stmtAfil->fetch(PDO::FETCH_ASSOC)) {
                foreach (preg_split('/[,\/\-]+/', trim($r['afiliacion'])) as $token) {
                    $token = ltrim(trim($token), '0') ?: trim($token);
                    if ($token === '') continue;
                    $catalogo[] = ['afiliacion' => $token, 'Estacion' => $r['Estacion'], 'RFC' => trim($r['RFC'])];
                }
            }
            usort($catalogo, function($a, $b) {
                $res = strcmp($a['Estacion'], $b['Estacion']);
                return ($res == 0) ? strcmp($a['afiliacion'], $b['afiliacion']) : $res;
            });

            $stmtMovs = $conn->prepare(
                "SELECT fecha, referencia, concepto, descripcion, descripcion_larga, abono
                 FROM [TG].[dbo].[movimientos_bancarios]
                 WHERE banco = 'BANORTE' AND abono > 0 AND YEAR(fecha) = ? AND MONTH(fecha) = ?
                 ORDER BY fecha, id"
            );
            $stmtMovs->execute([$year, $month]);

            $agrupado = [];
            while ($row = $stmtMovs->fetch(PDO::FETCH_ASSOC)) {
                $ref      = trim((string)($row['referencia'] ?? ''));
                $concepto = trim((string)($row['concepto'] ?? ''));
                $desc     = trim((string)($row['descripcion'] ?? ''));
                $descLarga= trim((string)($row['descripcion_larga'] ?? ''));
                if ($ref === '' && $concepto === '' && $desc === '' && $descLarga === '') continue;
                if (!$this->es_deposito_venta_banorte($ref, $concepto, $desc, $descLarga)) continue;

                $monto = (float)$row['abono'];
                $fecha = ($row['fecha'] instanceof DateTime) ? $row['fecha']->format('Y-m-d') : substr((string)$row['fecha'], 0, 10);
                $texto = implode(' ', [$ref, $concepto, $desc, $descLarga]);

                foreach ($catalogo as $afilItem) {
                    $afiliacionStr = $afilItem['afiliacion'];
                    if (stripos($texto, $afiliacionStr) !== false) {
                        $key = $fecha . '_' . $afiliacionStr;
                        if (!isset($agrupado[$key])) {
                            $agrupado[$key] = [
                                'Fecha' => $fecha, 'Afiliacion' => $afiliacionStr, 'Estacion' => $afilItem['Estacion'], 'Total' => 0
                            ];
                        }
                        $agrupado[$key]['Total'] += $monto;
                        break;
                    }
                }
            }

            $resultado = array_values($agrupado);
            usort($resultado, function($a, $b) { return strcmp($a['Fecha'], $b['Fecha']); });

            echo json_encode(["status" => "success", "data" => $resultado, "catalog" => $catalogo]);

        } catch (PDOException $e) {
            echo json_encode(["status" => "error", "message" => "Error BD: " . $e->getMessage()]);
        }
        exit;
    }

    /**
     * Fuente común para Santander y Afirme en Conciliación V3. La tabla de
     * movimientos no conoce afiliaciones: se preserva la regla histórica de
     * encontrarlas en los textos del movimiento contra Tesoreria_afil.
     */
    private function emitir_tesoreria_movimientos_bancarios(int $entidadId): void {
        ob_clean();
        header('Content-Type: application/json');

        $bancos = [1 => 'SANTANDER', 13 => 'AFIRME'];
        $banco = $bancos[$entidadId] ?? null;
        $year  = (int)($_GET['year'] ?? date('Y'));
        $month = (int)($_GET['month'] ?? date('m'));
        if (!$banco || $month < 1 || $month > 12) {
            echo json_encode(['status' => 'error', 'message' => 'Entidad o periodo inválido']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $stmtCatalogo = $conn->prepare(
                "SELECT A.estacion_id, A.afiliacion, ISNULL(S.Nombre, V.Nombre) AS Estacion, ISNULL(A.rfc, 'FORANEAS') AS RFC
                 FROM Tesoreria_afil A
                 LEFT JOIN Estaciones S ON A.estacion_id = S.Codigo
                 LEFT JOIN Tesoreria_Estaciones_Virtuales V ON A.estacion_id = V.Codigo
                 WHERE A.entidad_id = ? AND LEN(ISNULL(A.afiliacion,'')) > 0
                   AND (S.Nombre IS NOT NULL OR V.Nombre IS NOT NULL)"
            );
            $stmtCatalogo->execute([$entidadId]);
            $catalogo = [];
            while ($r = $stmtCatalogo->fetch(PDO::FETCH_ASSOC)) {
                foreach (preg_split('/[,\/\-]+/', trim($r['afiliacion'])) as $token) {
                    $original = trim($token);
                    $token = ltrim($original, '0') ?: $original;
                    if ($token !== '') $catalogo[] = ['estacion_id' => (int)$r['estacion_id'], 'afiliacion' => $token, 'Estacion' => $r['Estacion'], 'RFC' => trim($r['RFC'])];
                }
            }
            usort($catalogo, fn($a, $b) => [ $a['Estacion'], $a['afiliacion'] ] <=> [ $b['Estacion'], $b['afiliacion'] ]);

            $filtro = '';
            if ($banco === 'AFIRME') {
                $filtro = " AND descripcion LIKE '%VENTA%'";
            } else {
                // Los abonos Santander incluyen DCC, IVA y bonificaciones.
                // En cualquier cuenta, la conciliación sólo debe tomar los
                // depósitos provenientes de ventas.
                $filtro = " AND (descripcion LIKE '%DEPOSITO VENTAS DEL DIA%' OR descripcion LIKE '%DEPOSITO VTAS%')";
            }
            $stmtMovimientos = $conn->prepare(
                "SELECT id, fecha, abono, cuenta, referencia, concepto, descripcion, descripcion_larga
                 FROM [TG].[dbo].[movimientos_bancarios]
                 WHERE banco = ? AND abono > 0 AND YEAR(fecha) = ? AND MONTH(fecha) = ?$filtro
                 ORDER BY fecha, id"
            );
            $stmtMovimientos->execute([$banco, $year, $month]);

            $resultado = [];
            while ($mov = $stmtMovimientos->fetch(PDO::FETCH_ASSOC)) {
                $texto = implode(' ', [
                    (string)($mov['referencia'] ?? ''), (string)($mov['concepto'] ?? ''),
                    (string)($mov['descripcion'] ?? ''), (string)($mov['descripcion_larga'] ?? ''),
                ]);
                foreach ($catalogo as $afil) {
                    if (stripos($texto, $afil['afiliacion']) === false) continue;
                    $fecha = $mov['fecha'] instanceof DateTime
                        ? $mov['fecha']->format('Y-m-d')
                        : substr((string)$mov['fecha'], 0, 10);
                    $resultado[] = [
                        'Fecha'        => $fecha,
                        'Afiliacion'   => $afil['afiliacion'],
                        'Estacion'     => $afil['Estacion'],
                        'Total'        => (float)$mov['abono'],
                        'MovimientoId' => 'mb_' . (int)$mov['id'],
                        'Descripcion'  => trim((string)($mov['descripcion'] ?: $mov['concepto'] ?: '')),
                    ];
                    break;
                }
            }

            echo json_encode(['status' => 'success', 'data' => $resultado, 'catalog' => $catalogo]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error BD: ' . $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // 3. TESORERIA SANTANDER
    // =========================================================================
    public function get_tesoreria_santander() {
        $this->emitir_tesoreria_movimientos_bancarios(1);
    }

    // Bankaool tiene una afiliación propia para Villa Ahumada (estación 31).
    public function get_tesoreria_bankaool(): void {
        ob_clean();
        header('Content-Type: application/json');

        $year  = (int)($_GET['year'] ?? date('Y'));
        $month = (int)($_GET['month'] ?? date('m'));
        if ($month < 1 || $month > 12) {
            echo json_encode(['status' => 'error', 'message' => 'Periodo inválido']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $stmtCatalogo = $conn->prepare(
                "SELECT A.estacion_id, A.afiliacion,
                        ISNULL(S.Nombre, V.Nombre) AS Estacion,
                        ISNULL(A.rfc, 'FORANEAS') AS RFC
                 FROM Tesoreria_afil A
                 LEFT JOIN Estaciones S ON A.estacion_id = S.Codigo
                 LEFT JOIN Tesoreria_Estaciones_Virtuales V ON A.estacion_id = V.Codigo
                 WHERE A.entidad_id = 14 AND A.estacion_id = 31
                   AND A.afiliacion = '9990624'
                   AND (S.Nombre IS NOT NULL OR V.Nombre IS NOT NULL)"
            );
            $stmtCatalogo->execute();
            $r = $stmtCatalogo->fetch(PDO::FETCH_ASSOC);
            $catalogo = $r ? [[
                'estacion_id' => 31,
                'afiliacion' => '9990624',
                'Estacion' => $r['Estacion'],
                'RFC' => trim((string)$r['RFC']),
            ]] : [];

            $resultado = [];
            if ($catalogo) {
                $stmtMovimientos = $conn->prepare(
                    "SELECT id, fecha, abono, descripcion
                     FROM [TG].[dbo].[movimientos_bancarios]
                     WHERE banco = 'BANKAOOL' AND abono > 0
                       AND YEAR(fecha) = ? AND MONTH(fecha) = ?
                       AND (UPPER(LTRIM(descripcion)) LIKE 'DEBITO%'
                         OR UPPER(LTRIM(descripcion)) LIKE 'CREDITO%'
                         OR UPPER(LTRIM(descripcion)) LIKE 'AMEX%'
                         OR UPPER(LTRIM(descripcion)) LIKE 'INTERNAC%'
                          OR UPPER(LTRIM(descripcion)) LIKE 'ABONO POR SPEI%')
                     ORDER BY fecha, id"
                );
                $stmtMovimientos->execute([$year, $month]);
                while ($mov = $stmtMovimientos->fetch(PDO::FETCH_ASSOC)) {
                    $fecha = $mov['fecha'] instanceof DateTime
                        ? $mov['fecha']->format('Y-m-d')
                        : substr((string)$mov['fecha'], 0, 10);
                    $resultado[] = [
                        'Fecha' => $fecha,
                        'Afiliacion' => '9990624',
                        'Estacion' => $catalogo[0]['Estacion'],
                        'Total' => (float)$mov['abono'],
                        'MovimientoId' => 'mb_' . (int)$mov['id'],
                        'Descripcion' => trim((string)$mov['descripcion']),
                    ];
                }
            }

            echo json_encode(['status' => 'success', 'data' => $resultado, 'catalog' => $catalogo]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error BD: ' . $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // 4. TESORERIA AMEX
    // =========================================================================
    /**
     * AMEX se concilia contra la cuenta de depósito configurada, no contra el
     * banco emisor: una afiliación AMEX puede liquidar en Santander o Banorte.
     * La cuenta se obtiene de Conciliacion_Configuracion.descripcion (por
     * ejemplo, "Cuenta Santander 8504") y se compara contra movimientos_bancarios.cuenta.
     */
    public function get_tesoreria_amex(): void {
        ob_clean();
        header('Content-Type: application/json');

        $year  = (int)($_GET['year'] ?? date('Y'));
        $month = (int)($_GET['month'] ?? date('m'));
        if ($month < 1 || $month > 12) {
            echo json_encode(['status' => 'error', 'message' => 'Periodo inválido']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $stmtConfiguracion = $conn->query(
                "SELECT C.estacion_id, C.afiliacion, C.descripcion,
                        ISNULL(S.Nombre, V.Nombre) AS Estacion
                 FROM Conciliacion_Configuracion C
                 LEFT JOIN Estaciones S ON S.Codigo = C.estacion_id
                 LEFT JOIN Tesoreria_Estaciones_Virtuales V ON V.Codigo = C.estacion_id
                 WHERE C.entidad_id = 3
                   AND LEN(ISNULL(C.afiliacion, '')) > 0
                   AND LEN(ISNULL(C.descripcion, '')) > 0
                   AND (S.Nombre IS NOT NULL OR V.Nombre IS NOT NULL)"
            );

            $catalogo = [];
            while ($regla = $stmtConfiguracion->fetch(PDO::FETCH_ASSOC)) {
                // La descripción puede contener la cuenta completa o sólo su terminación.
                preg_match_all('/(?<!\d)\d[\d\s-]*\d(?!\d)/', (string)$regla['descripcion'], $coincidencias);
                $cuentas = array_values(array_unique(array_filter(array_map(
                    static fn($cuenta) => preg_replace('/\D+/', '', $cuenta),
                    $coincidencias[0] ?? []
                ), static fn($cuenta) => strlen($cuenta) >= 4)));
                foreach (preg_split('/[,\/\-]+/', trim((string)$regla['afiliacion'])) as $afiliacion) {
                    $original = trim($afiliacion);
                    $afiliacion = ltrim($original, '0') ?: $original;
                    if ($afiliacion === '') continue;
                    $catalogo[] = [
                        'afiliacion' => $afiliacion,
                        'Estacion'   => $regla['Estacion'],
                        'cuentas'    => $cuentas,
                    ];
                }
            }

            $stmtMovimientos = $conn->prepare(
                "SELECT id, fecha, cuenta, abono, referencia, concepto, descripcion, descripcion_larga
                 FROM [TG].[dbo].[movimientos_bancarios]
                 WHERE abono > 0 AND YEAR(fecha) = ? AND MONTH(fecha) = ?
                 ORDER BY fecha, id"
            );
            $stmtMovimientos->execute([$year, $month]);

            $resultado = [];
            while ($movimiento = $stmtMovimientos->fetch(PDO::FETCH_ASSOC)) {
                $cuentaMovimiento = preg_replace('/\D+/', '', (string)($movimiento['cuenta'] ?? ''));
                if ($cuentaMovimiento === '') continue;
                $textoMovimiento = implode(' ', [
                    (string)($movimiento['referencia'] ?? ''),
                    (string)($movimiento['concepto'] ?? ''),
                    (string)($movimiento['descripcion'] ?? ''),
                    (string)($movimiento['descripcion_larga'] ?? ''),
                ]);

                foreach ($catalogo as $regla) {
                    // Nunca atribuir todos los abonos de una cuenta a AMEX:
                    // el concepto bancario debe identificar la afiliación.
                    $coincideAfiliacion = stripos($textoMovimiento, $regla['afiliacion']) !== false;
                    if (!$coincideAfiliacion) continue;

                    $coincideCuenta = false;
                    foreach ($regla['cuentas'] as $cuentaConfigurada) {
                        // Permite que la configuración guarde sólo los últimos 4 dígitos.
                        if (substr($cuentaMovimiento, -strlen($cuentaConfigurada)) === $cuentaConfigurada) {
                            $coincideCuenta = true;
                            break;
                        }
                    }
                    // Configuraciones antiguas como "Directo" no guardan la
                    // cuenta. El propio abono AMEX revela la relación y se usa
                    // como respaldo, sin recurrir a tablas históricas.
                    if (!$regla['cuentas']) $coincideCuenta = true;
                    if (!$coincideCuenta) continue;

                    $fecha = $movimiento['fecha'] instanceof DateTime
                        ? $movimiento['fecha']->format('Y-m-d')
                        : substr((string)$movimiento['fecha'], 0, 10);
                    $resultado[] = [
                        'Fecha'        => $fecha,
                        'Afiliacion'   => $regla['afiliacion'],
                        'Estacion'     => $regla['Estacion'],
                        'Total'        => (float)$movimiento['abono'],
                        'MovimientoId' => 'mb_' . (int)$movimiento['id'],
                        'Descripcion'  => trim((string)($movimiento['descripcion'] ?: $movimiento['concepto'] ?: '')),
                    ];
                }
            }

            usort($resultado, static fn($a, $b) => [$a['Fecha'], $a['Afiliacion']] <=> [$b['Fecha'], $b['Afiliacion']]);
            echo json_encode(['status' => 'success', 'data' => $resultado, 'catalog' => $catalogo]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error BD: ' . $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // 5. TESORERIA AFIRME
    // =========================================================================
    public function get_tesoreria_afirme() {
        $this->emitir_tesoreria_movimientos_bancarios(13);
    }

    // =========================================================================
    // 2. OBTENER TRANSACCIONES DEL BANCO (GETNET / BANORTE)
    // =========================================================================
    public function get_transacciones_banco() {
        ob_clean();
        header('Content-Type: application/json');

        $eid = $_GET['entidad_id'] ?? null;
        $afiliacion = $_GET['afiliacion'] ?? null;
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');

        if (!$eid || !$afiliacion) {
            echo json_encode(["status" => "error", "message" => "Faltan parámetros"]);
            exit;
        }

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $tabla = "";
            if ($eid == 1) $tabla = "banco_getnet";
            elseif ($eid == 3) $tabla = "banco_amex";
            elseif ($eid == 4) $tabla = "banco_banorte";
            elseif ($eid == 5) $tabla = "banco_bbva";
            elseif ($eid == 13) $tabla = "banco_afirme";
            elseif ($eid == 14) $tabla = "banco_bankaool";
            
            if (empty($tabla)) {
                echo json_encode(["status" => "success", "data" => []]);
                exit;
            }

            // SOPORTE MULTI-AFILIACIÓN: Soporta Coma (,) y Diagonal (/)
            $afil_parts = array_map('trim', preg_split('/[,\/]/', $afiliacion));
            $placeholders = implode(',', array_fill(0, count($afil_parts), '?'));

            // QUERY ESTANDARIZADA
            $sql = "SELECT 
                        ID_Externo,
                        Fecha_Transaccion, 
                        Monto, 
                        Afiliacion,
                        Terminal,
                        Hora,
                        Codigo_Autorizacion,
                        Referencia,
                        Nombre_Archivo,
                        Fecha_Deposito
                    FROM $tabla
                    WHERE YEAR(Fecha_Transaccion) = ? 
                      AND MONTH(Fecha_Transaccion) = ? 
                      AND LTRIM(RTRIM(Afiliacion)) IN ($placeholders)
                    ORDER BY Fecha_Transaccion ASC";

            $stmt = $conn->prepare($sql);
            $stmt->execute(array_merge([$year, $month], $afil_parts));
            
            $result = [];
            // Santander puede importar el mismo archivo más de una vez. La huella
            // que se expone como IdTransaccion identifica una operación bancaria
            // completa, por lo que se conserva sólo la primera aparición.
            $transaccionesVistas = [];
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                $fechaVal = $row['Fecha_Transaccion'];
                $fechaIso = ($fechaVal instanceof \DateTimeInterface)
                    ? $fechaVal->format('Y-m-d')
                    : substr((string)$fechaVal, 0, 10);
                $fechaParaHash = ((int)$eid === 14) ? $fechaIso : (string)$fechaVal;
                // GENERACIÓN DE ID DETERMINISTA ABSOLUTA (Huella Digital de 8 campos)
                // Usamos hash siempre, ya que ID_Externo en Santander puede venir duplicado.
                $hashData = 
                    (string)($row['Afiliacion'] ?? '') . 
                    $fechaParaHash .
                    (string)($row['Hora'] ?? '') . 
                    (string)($row['Monto'] ?? '') . 
                    (string)($row['Codigo_Autorizacion'] ?? '') .
                    (string)($row['Terminal'] ?? '') .
                    (string)($row['Referencia'] ?? '') .
                    (string)($row['ID_Externo'] ?? ''); 
                
                $idTransaccion = 'tx_' . md5($hashData);

                if (isset($transaccionesVistas[$idTransaccion])) {
                    continue;
                }
                $transaccionesVistas[$idTransaccion] = true;
                
                $fechaDepoVal = $row['Fecha_Deposito'];
                $fechaDepoIso = null;
                if ($fechaDepoVal) {
                    $fechaDepoIso = ($fechaDepoVal instanceof DateTime) ? $fechaDepoVal->format('Y-m-d') : substr((string)$fechaDepoVal, 0, 10);
                }

                $result[] = [
                    'IdTransaccion' => $idTransaccion,
                    'ID_Externo' => $row['ID_Externo'], 
                    'FechaTransaccion' => $fechaIso,
                    'FechaAplicacion' => $fechaDepoIso ?? $fechaIso,
                    'FechaConciliacion' => $fechaIso,
                    'Total' => (float)$row['Monto'],
                    'Concepto' => 'Venta',
                    'Afiliacion' => $row['Afiliacion'],
                    'Terminal_ID' => $row['Terminal'],
                    'Hora' => $row['Hora'],
                    'Codigo_Autorizacion' => $row['Codigo_Autorizacion'],
                    'Referencia' => $row['Referencia'],
                    'Nombre_Archivo' => $row['Nombre_Archivo'] // TRAZABILIDAD
                ];
            }

            echo json_encode(["status" => "success", "data" => $result]);

        } catch (PDOException $e) { echo json_encode(["status" => "error", "message" => $e->getMessage()]); }
        exit;
    }

    /** Conteo de despachos Bankaool nocturnos para Villa Ahumada en modo TX. */
    public function get_importe_despachos_bankaool_nocturnos() {
        ob_clean();
        header('Content-Type: application/json');

        $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
        $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
        if (!$year || !$month || $year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Año o mes inválido']);
            exit;
        }

        try {
            $from = sprintf('%04d-%02d-01', $year, $month);
            $until = date('Y-m-t', strtotime($from));
            $rows = $this->despachosModel->get_bankaool_late_dispatch_amounts(31, $from, $until) ?: [];
            $amounts = [];
            foreach ($rows as $row) {
                $amounts[(string)$row['fecha']] = (float)$row['importe'];
            }
            echo json_encode(['status' => 'success', 'data' => $amounts]);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'No se pudo consultar el importe de los despachos']);
        }
        exit;
    }

    /** Resumen mensual de despachos diarios para el modo comparativo DES. */
    public function get_despachos_resumen_diario() {
        ob_clean();
        header('Content-Type: application/json');

        $codgas = filter_input(INPUT_GET, 'estacion_id', FILTER_VALIDATE_INT);
        $year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT);
        $month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT);
        if ((int)$codgas !== 31 || !$year || !$month || $year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Estación, año o mes inválido']);
            exit;
        }

        try {
            $from = sprintf('%04d-%02d-01', $year, $month);
            $until = date('Y-m-t', strtotime($from));
            $rows = $this->despachosModel->get_daily_dispatch_summary($codgas, $from, $until) ?: [];
            $data = [];
            foreach ($rows as $row) {
                $data[(string)$row['fecha']] = [
                    'total' => (float)$row['importe'],
                    'count' => (int)$row['cantidad'],
                    'importe_nocturno' => (float)$row['importe_nocturno'],
                ];
            }
            echo json_encode(['status' => 'success', 'data' => $data]);
        } catch (Throwable $e) {
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'No se pudo consultar el resumen de despachos']);
        }
        exit;
    }

    public function get_transacciones_por_deposito() {
        ob_clean();
        header('Content-Type: application/json');

        $eid = $_GET['entidad_id'] ?? null;
        $afiliacion = $_GET['afiliacion'] ?? null;
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');

        if (!$eid || !$afiliacion) {
            echo json_encode(["status" => "error", "message" => "Faltan parámetros"]);
            exit;
        }

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $tabla = "";
            if ($eid == 1) $tabla = "banco_getnet";
            elseif ($eid == 3) $tabla = "banco_amex";
            elseif ($eid == 4) $tabla = "banco_banorte";
            elseif ($eid == 5) $tabla = "banco_bbva";
            elseif ($eid == 13) $tabla = "banco_afirme";
            
            if (empty($tabla)) {
                echo json_encode(["status" => "success", "data" => []]);
                exit;
            }

            // SOPORTE MULTI-AFILIACIÓN: Soporta Coma (,) y Diagonal (/)
            $afil_parts = array_map('trim', preg_split('/[,\/]/', $afiliacion));
            $placeholders = implode(',', array_fill(0, count($afil_parts), '?'));

            // BUSQUEDA POR FECHA DE DEPOSITO
            $sql = "SELECT 
                        ID_Externo,
                        Fecha_Transaccion, 
                        Monto, 
                        Afiliacion,
                        Terminal,
                        Hora,
                        Codigo_Autorizacion,
                        Referencia,
                        Nombre_Archivo,
                        Fecha_Deposito
                    FROM $tabla
                    WHERE YEAR(Fecha_Deposito) = ? 
                      AND MONTH(Fecha_Deposito) = ? 
                      AND LTRIM(RTRIM(Afiliacion)) IN ($placeholders)
                    ORDER BY Fecha_Deposito ASC";

            $stmt = $conn->prepare($sql);
            $stmt->execute(array_merge([$year, $month], $afil_parts));
            
            $result = [];
            while($row = $stmt->fetch(PDO::FETCH_ASSOC)){
                $hashData = 
                    (string)($row['Afiliacion'] ?? '') . 
                    (string)($row['Fecha_Transaccion'] ?? '') . 
                    (string)($row['Hora'] ?? '') . 
                    (string)($row['Monto'] ?? '') . 
                    (string)($row['Codigo_Autorizacion'] ?? '') .
                    (string)($row['Terminal'] ?? '') .
                    (string)($row['Referencia'] ?? '') .
                    (string)($row['ID_Externo'] ?? ''); 
                
                $idTransaccion = 'tx_' . md5($hashData);
                
                $fechaVal = $row['Fecha_Transaccion'];
                $fechaIso = ($fechaVal instanceof DateTime) ? $fechaVal->format('Y-m-d') : substr((string)$fechaVal, 0, 10);
                
                $fechaDepoVal = $row['Fecha_Deposito'];
                $fechaDepoIso = ($fechaDepoVal instanceof DateTime) ? $fechaDepoVal->format('Y-m-d') : substr((string)$fechaDepoVal, 0, 10);

                $result[] = [
                    'IdTransaccion' => $idTransaccion,
                    'ID_Externo' => $row['ID_Externo'], 
                    'FechaTransaccion' => $fechaIso,
                    'Fecha_Deposito' => $fechaDepoIso,
                    'Total' => (float)$row['Monto'],
                    'Afiliacion' => $row['Afiliacion']
                ];
            }

            echo json_encode(["status" => "success", "data" => $result]);

        } catch (PDOException $e) { echo json_encode(["status" => "error", "message" => $e->getMessage()]); }
        exit;
    }

    // FUNCIÓN PARA SERVIR ARCHIVOS DEL BANCO
    public function view_bank_file() {
        while (ob_get_level()) ob_end_clean();

        $file = $_GET['file'] ?? '';
        if (empty($file)) { http_response_code(400); exit("Archivo no especificado"); }

        $file = str_replace(['../', '..\\'], '', $file);
        
        // 1. Intentar ruta local del proyecto
        $baseDirLocal = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR;
        $fullPath = $baseDirLocal . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file);

        if (!file_exists($fullPath)) {
            // 2. Fallback a la ruta absoluta del IIS (Donde el bot guarda)
            $baseDirIIS = "C:\\inetpub\\wwwroot\\TG_PHP\\_assets\\uploads\\";
            $fullPath = $baseDirIIS . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $file);
        }

        if (!file_exists($fullPath)) {
            http_response_code(404);
            exit("El reporte original no se encuentra en ninguna de las rutas configuradas: " . $file);
        }

        $ext = strtolower(pathinfo($fullPath, PATHINFO_EXTENSION));
        $mimes = [
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls'  => 'application/vnd.ms-excel',
            'csv'  => 'text/csv',
            'pdf'  => 'application/pdf'
        ];
        $ctype = $mimes[$ext] ?? 'application/octet-stream';

        // Configurar Headers para descarga forzada
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $ctype);
        header('Content-Disposition: attachment; filename="' . basename($fullPath) . '"');
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: must-revalidate, post-check=0, pre-check=0');
        header('Pragma: public');
        header('Content-Length: ' . filesize($fullPath));
        
        // Leer archivo y terminar ejecución
        readfile($fullPath);
        exit;
    }

    // =========================================================================
    // ACTUALIZAR FECHA DE TRANSACCIÓN (MOVER A OTRO DÍA)
    // =========================================================================
    public function update_transaction_date() {
        ob_clean();
        header('Content-Type: application/json');

        $json = file_get_contents('php://input');
        $data = json_decode($json, true);

        if (!isset($data['id']) || !isset($data['new_date']) || !isset($data['entidad_id'])) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos']);
            exit;
        }

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $tabla = "";
            $colId = "";
            $colFecha = "Fecha_Transaccion";

            if ($data['entidad_id'] == 1) { // Santander
                $tabla = "banco_getnet";
                $colId = "ID_Externo";
            } else if ($data['entidad_id'] == 4) { // Banorte
                $tabla = "banco_banorte";
                $colId = "ID_Externo";
            }

            $sql = "UPDATE $tabla SET $colFecha = ? WHERE $colId = ?";
            $stmt = $conn->prepare($sql);
            $stmt->execute([$data['new_date'], $data['id']]);

            echo json_encode(['status' => 'success']);
        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // CONFIGURACIÓN INICIAL V2 (TABLAS)
    // =========================================================================
    public function setup_conciliacion_v2($silent = false) {
        if (!$silent) {
            ob_clean();
            header('Content-Type: application/json');
        }
        
        $server = "192.168.0.6"; 
        $db = "TG"; 
        $user = "cguser"; 
        $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // Tabla de Grupos (Headers de conciliación)
            $sqlGrupos = "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='Conciliacion_V2_Grupos' AND xtype='U')
                CREATE TABLE Conciliacion_V2_Grupos (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    uuid UNIQUEIDENTIFIER DEFAULT NEWID(),
                    fecha_creacion DATETIME DEFAULT GETDATE(),
                    fecha_operativa DATE,
                    total_sistema DECIMAL(18,2) DEFAULT 0,
                    total_banco DECIMAL(18,2) DEFAULT 0,
                    diferencia DECIMAL(18,2) DEFAULT 0,
                    estacion_id INT,
                    usuario_id INT,
                    status VARCHAR(50) DEFAULT 'ACTIVE'
                )
            ";
            $conn->exec($sqlGrupos);

            // Asegurar columna fecha_operativa si la tabla ya existía
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('Conciliacion_V2_Grupos') AND name = 'fecha_operativa') 
                ALTER TABLE Conciliacion_V2_Grupos ADD fecha_operativa DATE");

            // NUEVO: Asegurar columnas de banco y afiliación en el Grupo
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('Conciliacion_V2_Grupos') AND name = 'entidad_id') 
                ALTER TABLE Conciliacion_V2_Grupos ADD entidad_id INT");
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('Conciliacion_V2_Grupos') AND name = 'afiliacion') 
                ALTER TABLE Conciliacion_V2_Grupos ADD afiliacion VARCHAR(50)");

            // Tabla Detalles V2 (Items individuales conciliados)
            $sqlDetalles = "
                IF NOT EXISTS (SELECT * FROM sysobjects WHERE name='Conciliacion_V2_Detalles' AND xtype='U')
                CREATE TABLE Conciliacion_V2_Detalles (
                    id INT IDENTITY(1,1) PRIMARY KEY,
                    grupo_id INT NOT NULL,
                    origen VARCHAR(10) NOT NULL, -- 'CG' (ControlGas) o 'TX' (Transacción Banco)
                    referencia_externa VARCHAR(255) NOT NULL, -- ID único del sistema origen
                    fecha_operacion DATE,
                    monto DECIMAL(18,2),
                    concepto VARCHAR(255),
                    metadatos NVARCHAR(MAX) -- Para guardar JSON extra si se requiere
                )
            ";
            $conn->exec($sqlDetalles);

            // Índices para velocidad
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'IDX_V2_REF') CREATE INDEX IDX_V2_REF ON Conciliacion_V2_Detalles(referencia_externa)");
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.indexes WHERE name = 'IDX_V2_GRP') CREATE INDEX IDX_V2_GRP ON Conciliacion_V2_Detalles(grupo_id)");

            // Asegurar columna en tabla de tránsito (Migración sutil)
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id = OBJECT_ID('Conciliacion_Transito') AND name = 'referencia_externa') ALTER TABLE Conciliacion_Transito ADD referencia_externa VARCHAR(255)");

            if (!$silent) {
                echo json_encode(['status' => 'success', 'message' => 'Tablas V2 verificadas/creadas']);
                exit;
            }

        } catch (Exception $e) {
            if (!$silent) {
                echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
                exit;
            }
        }
    }

    // =========================================================================
    // GUARDAR CONCILIACIÓN V2 (Estricto CG vs TX con IDs Reales)
    // =========================================================================
    public function guardar_conciliacion() {
        ob_clean();
        header('Content-Type: application/json');

        $json = file_get_contents('php://input');
        $data = json_decode($json, true);

        if (!$data || !isset($data['left_rows']) || !isset($data['center_rows'])) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos']);
            exit;
        }

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->beginTransaction();

            $total_cg = (float)$data['total_cg'];
            $total_tx = (float)$data['total_tx'];
            $diferencia = $total_tx - $total_cg;
            $estacion_id = isset($data['estacion_id']) ? (int)$data['estacion_id'] : 0; 
            $entidad_id  = isset($data['entidad_id']) ? (int)$data['entidad_id'] : 0;
            $afiliacion  = isset($data['afiliacion']) ? trim($data['afiliacion']) : '';
            $fecha_operativa = $data['fecha_operativa'] ?? date('Y-m-d');

            // 1. Crear Grupo
            $sqlGroup = "INSERT INTO Conciliacion_V2_Grupos (total_sistema, total_banco, diferencia, estacion_id, entidad_id, afiliacion, fecha_creacion, fecha_operativa) VALUES (?, ?, ?, ?, ?, ?, GETDATE(), ?)";
            $stmtGroup = $conn->prepare($sqlGroup);
            $stmtGroup->execute([$total_cg, $total_tx, $diferencia, $estacion_id, $entidad_id, $afiliacion, $fecha_operativa]);
            
            $groupId = $conn->query("SELECT @@IDENTITY")->fetchColumn();

            // 2. Insertar Detalles (Identificadores Puros)
            $sqlDet = "INSERT INTO Conciliacion_V2_Detalles (grupo_id, origen, referencia_externa, fecha_operacion, monto, concepto) VALUES (?, ?, ?, ?, ?, ?)";
            $stmtDet = $conn->prepare($sqlDet);

            // A) ControlGas (CG)
            foreach ($data['left_rows'] as $row) {
                // El 'ref' ya viene limpio del frontend revisado
                $stmtDet->execute([$groupId, 'CG', $row['ref'], $row['fecha'], $row['monto'], $row['concepto']]);
            }

            // B) Transacciones (TX)
            foreach ($data['center_rows'] as $row) {
                $stmtDet->execute([$groupId, 'TX', $row['ref'], $row['fecha'], $row['monto'], $row['concepto']]);
            }

            // 3. Cerrar Tránsitos si aplica
            if (isset($data['transit_ids_to_close']) && is_array($data['transit_ids_to_close']) && !empty($data['transit_ids_to_close'])) {
                $ids = array_map('intval', $data['transit_ids_to_close']);
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $sqlTransit = "UPDATE Conciliacion_Transito SET estado = 'CONCILIADO', fecha_marcado = GETDATE() WHERE id IN ($placeholders)";
                $stmtTransit = $conn->prepare($sqlTransit);
                $stmtTransit->execute(array_values($ids));
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'grupo_id' => $groupId]);

        } catch (Exception $e) {
            if($conn) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function get_conciliaciones_hechas() {
        ob_clean();
        header('Content-Type: application/json');

        $fecha_ini_raw = filter_input(INPUT_GET, 'fecha_inicio');
        $fecha_fin_raw = filter_input(INPUT_GET, 'fecha_fin');
        $estacion_id   = filter_input(INPUT_GET, 'estacion_id', FILTER_VALIDATE_INT);
        $entidad_id    = filter_input(INPUT_GET, 'entidad_id', FILTER_VALIDATE_INT); // Nuevo parámetro
        $afiliacion    = trim(filter_input(INPUT_GET, 'afiliacion'));

        if (!$fecha_ini_raw || !$fecha_fin_raw) {
            $fecha_ini_raw = date('Ymd');
            $fecha_fin_raw = date('Ymd');
        }

        $fecha_ini = date('Y-m-d', strtotime($fecha_ini_raw));
        $fecha_fin = date('Y-m-d', strtotime($fecha_fin_raw));

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $sql = "SELECT 
                        D.id,
                        D.fecha_operacion as fecha, 
                        D.monto, 
                        D.grupo_id, 
                        D.origen,
                        D.referencia_externa,
                        D.concepto as descripcion,
                        G.diferencia
                    FROM Conciliacion_V2_Detalles D
                    INNER JOIN Conciliacion_V2_Grupos G ON D.grupo_id = G.id
                    WHERE G.estacion_id = ? 
                      AND G.fecha_operativa BETWEEN ? AND ? ";
            
            $params = [$estacion_id, $fecha_ini, $fecha_fin];

            if (!empty($afiliacion)) {
                // SOPORTE MULTI-AFILIACION (Coma, Guion, Diagonal)
                $afil_parts = array_map('trim', preg_split('/[,\/\-]/', $afiliacion));
                $placeholders = implode(',', array_fill(0, count($afil_parts), '?'));
                
                // Construir condiciones LIKE dinamicas para el fallback
                $likeConditions = [];
                $likeParams = [];
                foreach ($afil_parts as $part) {
                    $likeConditions[] = "(D2.concepto LIKE ? OR D2.referencia_externa LIKE ?)";
                    $likeParams[] = "%$part%";
                    $likeParams[] = "%$part%";
                }
                $fallbackSql = implode(" OR ", $likeConditions);

                // Logica Hibrida Multi-Afil: 
                // Buscamos coincidencia exacta en el grupo O coincidencia parcial via detalles
                $sql .= " AND (
                            G.afiliacion IN ($placeholders) 
                            OR G.afiliacion = ?
                            OR (G.afiliacion IS NULL AND EXISTS (
                                SELECT 1 FROM Conciliacion_V2_Detalles D2 
                                WHERE D2.grupo_id = G.id 
                                  AND D2.origen = 'TX' 
                                  AND ($fallbackSql)
                            ))
                        )";
                
                $params = array_merge($params, $afil_parts, [$afiliacion], $likeParams);
            }

            if ($entidad_id > 0) {
                // Solo filtrar por entidad si el registro la tiene definida
                $sql .= " AND (G.entidad_id = ? OR G.entidad_id IS NULL)";
                $params[] = $entidad_id;
            }

            $sql .= " ORDER BY G.id, D.origen";

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            
            $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $data = [];
            foreach($filas as $fila) {
                $lado = ($fila['origen'] === 'CG') ? 'left' : 'center';
                $data[] = [
                    'id'         => $fila['id'],
                    'fecha'      => $fila['fecha'], 
                    'monto'      => (float) $fila['monto'],
                    'grupo_id'   => $fila['grupo_id'],
                    'lado'       => $lado,
                    'ref'        => $fila['referencia_externa'],
                    'diferencia' => (float) $fila['diferencia'], 
                    'afiliacion' => $afiliacion, 
                    'concepto'   => $fila['descripcion']
                ];
            }
            
            echo json_encode(['status' => 'success', 'data' => $data]);

        } catch (PDOException $e) { echo json_encode(['status' => 'error', 'message' => $e->getMessage()]); }
        exit;
    }


public function get_resumen_transito() {
    ob_clean();
    header('Content-Type: application/json');

    $fecha_ini_raw = filter_input(INPUT_GET, 'fecha_inicio');
    $fecha_fin_raw = filter_input(INPUT_GET, 'fecha_fin');
    $estacion_id   = filter_input(INPUT_GET, 'estacion_id');
    $afiliacion    = filter_input(INPUT_GET, 'afiliacion'); 

    if (!$fecha_ini_raw || !$fecha_fin_raw) {
        echo json_encode(['status' => 'error', 'message' => 'Faltan fechas']);
        exit;
    }

    $fecha_vista_ini = date('Y-m-d 00:00:00', strtotime($fecha_ini_raw));
    $fecha_vista_fin = date('Y-m-d 23:59:59', strtotime($fecha_fin_raw));

    $server = "192.168.0.6"; 
    $db = "TG"; 
    $user = "cguser"; 
    $pass = "sahei1712"; 

    try {
        $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $sql = "SELECT 
                    COUNT(T.grupo_id) as total_conciliaciones,
                    ISNULL(SUM(T.diferencia), 0) as total_diferencia
                FROM (
                    SELECT DISTINCT G.id as grupo_id, G.diferencia
                    FROM Conciliacion_Transito CT
                    
                    INNER JOIN Conciliacion_V2_Detalles DL ON 
                        DL.fecha_operacion = CT.fecha_original AND 
                        DL.monto = CT.monto AND 
                        DL.origen = 'CG'
                        
                    INNER JOIN Conciliacion_V2_Grupos G ON G.id = DL.grupo_id

                    INNER JOIN Conciliacion_V2_Detalles DR ON 
                        DR.grupo_id = G.id AND 
                        DR.origen = 'TX'

                    WHERE 
                        CT.estacion_id = ? 
                        AND CT.estado = 'CONCILIADO'
                        AND CT.fecha_original < ? 
                        AND DR.fecha_operacion BETWEEN ? AND ?
                ";

        $params = [
            $estacion_id, 
            $fecha_vista_ini,
            $fecha_vista_ini,
            $fecha_vista_fin
        ];

        // --- CORRECCIÓN AQUÍ: USAMOS LIKE EN LUGAR DE IGUAL ---
        if ($afiliacion) {
            // Buscamos que el texto '7374424' esté CONTENIDO en 'Principal (7374424)'
            $sql .= " AND CT.afiliacion_asociada LIKE ?";
            $params[] = "%" . $afiliacion . "%";
        }

        $sql .= ") T";

        $stmt = $conn->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        echo json_encode([
            'status' => 'success', 
            'debug_filtro' => $afiliacion ? "Filtrando por %$afiliacion%" : "Sin filtro afiliacion",
            'data' => [
                'count' => $result['total_conciliaciones'],
                'diff'  => (float)$result['total_diferencia']
            ]
        ]);

    } catch (PDOException $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

// 1. Guardar lo que marcas como "En Tránsito"
public function guardar_transito() {
    ob_clean();
    header('Content-Type: application/json');

    $json = file_get_contents('php://input');
    $data = json_decode($json, true);

    if (!$data || !isset($data['rows']) || empty($data['rows'])) {
        echo json_encode(['status' => 'error', 'message' => 'No hay datos para guardar']);
        exit;
    }

    // --- CREDENCIALES (Igual que en get_conciliacion_config) ---
    $server = "192.168.0.6"; 
    $db = "TG"; 
    $user = "cguser"; 
    $pass = "sahei1712"; 

    $conn = null;

    try {
        // --- CONEXIÓN ---
        $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        $conn->beginTransaction();

        $sql = "INSERT INTO Conciliacion_Transito (fecha_original, monto, concepto, estacion_id, afiliacion_asociada, estado, origen, referencia_externa) 
                VALUES (?, ?, ?, ?, ?, 'PENDIENTE', ?, ?)";
        $stmt = $conn->prepare($sql);

        foreach ($data['rows'] as $row) {
            // Determinamos origen individualmente o por defecto
            $origen = isset($row['origen']) ? $row['origen'] : 'LEFT';
            $ref = isset($row['ref']) ? $row['ref'] : '';

            $stmt->execute([
                $row['fecha'], 
                $row['monto'], 
                $row['concepto'], 
                $data['estacion_id'],
                $data['afiliacion'],
                $origen,
                $ref
            ]);
        }

        $conn->commit();
        echo json_encode(['status' => 'success']);

    } catch (Exception $e) {
        if ($conn) { $conn->rollBack(); }
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

    public function get_transitos_pendientes() {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = filter_input(INPUT_GET, 'estacion_id');
        $afiliacion  = trim(filter_input(INPUT_GET, 'afiliacion'));

        if (!$estacion_id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta estacion']);
            exit;
        }

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // TRAEMOS TODO LO PENDIENTE (POOL ABIERTO)
            // Calculamos dias_antiguedad para el semáforo visual
            $sql = "SELECT id, 
                           fecha_original as fecha, 
                           monto, 
                           concepto, 
                           estado, 
                           ISNULL(origen, 'LEFT') as origen, 
                           afiliacion_asociada, 
                           referencia_externa,
                           DATEDIFF(day, fecha_original, GETDATE()) as dias_antiguedad
                    FROM Conciliacion_Transito 
                    WHERE estacion_id = ? AND estado = 'PENDIENTE'";
            
            $params = [$estacion_id];

            if ($afiliacion) {
                // SOPORTE MULTI-AFILIACIÓN
                $afil_parts = array_map('trim', explode('/', $afiliacion));
                $likeConditions = [];
                $likeParams = [];
                foreach ($afil_parts as $part) {
                    $likeConditions[] = "afiliacion_asociada LIKE ?";
                    $likeParams[] = "%$part%";
                }
                $sql .= " AND (" . implode(" OR ", $likeConditions) . ")";
                $params = array_merge($params, $likeParams);
            }

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode(['status' => 'success', 'data' => $data]);

        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

// 3. Borrar registros de tránsito (Deshacer)
public function borrar_transito() {
    // Limpiar cualquier salida previa (errores, espacios, etc)
    while (ob_get_level()) { ob_end_clean(); }
    header('Content-Type: application/json; charset=utf-8');

    try {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);

        if (!$data || !isset($data['ids']) || !is_array($data['ids']) || empty($data['ids'])) {
            throw new Exception("Datos inválidos o lista de IDs vacía.");
        }

        $server = "192.168.0.6"; 
        $db = "TG"; 
        $user = "cguser"; 
        $pass = "sahei1712";

        $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        // Filtrar IDs para asegurar que sean enteros
        $ids = array_map('intval', $data['ids']);
        $ids = array_filter($ids, function($id) { return $id > 0; });

        if (empty($ids)) {
            throw new Exception("No se proporcionaron IDs válidos para eliminar.");
        }

        // Construir query segura
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $sql = "DELETE FROM Conciliacion_Transito WHERE id IN ($placeholders)";
        
        $stmt = $conn->prepare($sql);
        $stmt->execute(array_values($ids));

        echo json_encode(['status' => 'success', 'deleted_count' => count($ids)]);

    } catch (Exception $e) {
        http_response_code(500); // Indicar error de servidor
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}

public function get_conciliacion_config() {
        ob_clean();
        header('Content-Type: application/json');
        
        $estacion_id = filter_input(INPUT_GET, 'estacion_id', FILTER_VALIDATE_INT);
        if (!$estacion_id) {
            echo json_encode(['status' => 'error', 'message' => 'ID de estación inválido']);
            exit;
        }

        $server = "192.168.0.6"; 
        $db = "TG"; 
        $user = "cguser"; 
        $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            
            // JOIN CORRECTO con Tesoreria_Entidad para obtener el nombre del banco
            $sql = "SELECT 
                        C.entidad_id, 
                        E.Nombre as nombre_banco, 
                        C.afiliacion, 
                        C.descripcion, 
                        C.conceptos_cg 
                    FROM Conciliacion_Configuracion C
                    INNER JOIN Tesoreria_Entidad E ON C.entidad_id = E.id
                    WHERE C.estacion_id = ?";
            
            $stmt = $conn->prepare($sql);
            $stmt->execute([$estacion_id]);
            $reglas = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // INYECCIÓN MANUAL COLOSIO (ID 333)
            if ($estacion_id == 333) {
                // Verificar si ya existe para no duplicar (aunque es improbable si no está en BD)
                $existe = false;
                foreach($reglas as $r) { if($r['afiliacion'] == '9274246') $existe = true; }
                
                if(!$existe) {
                    $reglas[] = [
                        'entidad_id'   => 1,
                        'nombre_banco' => 'SANTANDER',
                        'afiliacion'   => '9274246',
                        'descripcion'  => 'Cuenta 9274246 (Manual)',
                        'conceptos_cg' => 'VENTA,DEPOSITO'
                    ];
                }
            }

            echo json_encode(['status' => 'success', 'data' => $reglas]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
// FUNCIÓN PRIVADA: RECALCULAR TOTALES DE UN GRUPO (2 VÍAS: CG vs TX) V2
// =========================================================================
private function recalcular_grupo_interno($conn, $grupo_id) {
    
    // 1. Sumar Lado Izquierdo (CG)
    $sqlLeft = "SELECT ISNULL(SUM(monto), 0) FROM Conciliacion_V2_Detalles WHERE grupo_id = ? AND origen = 'CG'";
    $stmtL = $conn->prepare($sqlLeft);
    $stmtL->execute([$grupo_id]);
    $totalCG = (float)$stmtL->fetchColumn();

    // 2. Sumar Lado Centro (TX)
    $sqlCenter = "SELECT ISNULL(SUM(monto), 0) FROM Conciliacion_V2_Detalles WHERE grupo_id = ? AND origen = 'TX'";
    $stmtC = $conn->prepare($sqlCenter);
    $stmtC->execute([$grupo_id]);
    $totalTX = (float)$stmtC->fetchColumn();

    // 3. Calcular Diferencia (TX - CG)
    $diferencia = $totalTX - $totalCG;

    // 4. Actualizar la Tabla Padre V2
    $sqlUpdate = "UPDATE Conciliacion_V2_Grupos 
                  SET total_sistema = ?, total_banco = ?, diferencia = ? 
                  WHERE id = ?";
    $stmtUp = $conn->prepare($sqlUpdate);
    $stmtUp->execute([$totalCG, $totalTX, $diferencia, $grupo_id]);

    return [
        'nuevo_total_cg' => $totalCG, 
        'nuevo_total_tx' => $totalTX,
        'nueva_diferencia' => $diferencia
    ];
}

// =========================================================================
// RECALCULAR MANUALMENTE UN GRUPO (BOTÓN DE PÁNICO)
// =========================================================================
public function forzar_recalculo() {
    ob_clean();
    header('Content-Type: application/json');

    $json = file_get_contents('php://input');
    $data = json_decode($json, true);

    if (!isset($data['grupo_id'])) {
        echo json_encode(['status' => 'error', 'message' => 'Falta grupo_id']);
        exit;
    }

    $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

    try {
        $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Simplemente llamamos a la lógica de suma
        $nuevos_totales = $this->recalcular_grupo_interno($conn, $data['grupo_id']);

        echo json_encode([
            'status' => 'success', 
            'data' => $nuevos_totales
        ]);

    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}








    // =========================================================================
    // ACTUALIZAR MONTO Y REPARAR DIFERENCIA (CASCADA) V2
    // =========================================================================
    public function actualizar_monto_detalle() {
        ob_clean();
        header('Content-Type: application/json');

        $json = file_get_contents('php://input');
        $data = json_decode($json, true);

        if (!isset($data['id_detalle']) || !isset($data['nuevo_monto'])) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan datos']);
            exit;
        }

        $id_detalle = $data['id_detalle'];
        $nuevo_monto = $data['nuevo_monto'];

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->beginTransaction();

            // 1. Obtener Grupo V2
            $stmtGet = $conn->prepare("SELECT grupo_id FROM Conciliacion_V2_Detalles WHERE id = ?");
            $stmtGet->execute([$id_detalle]);
            $grupo_id = $stmtGet->fetchColumn();

            if (!$grupo_id) throw new Exception("Detalle no encontrado.");

            // 2. Actualizar Detalle V2
            $stmtUpdateDetalle = $conn->prepare("UPDATE Conciliacion_V2_Detalles SET monto = ? WHERE id = ?");
            $stmtUpdateDetalle->execute([$nuevo_monto, $id_detalle]);

            // 3. RECALCULAR TOTALES V2
            $nuevos_totales = $this->recalcular_grupo_interno($conn, $grupo_id);

            $conn->commit();

            echo json_encode([
                'status' => 'success', 
                'message' => 'Actualizado correctamente',
                'data' => array_merge(['grupo_id' => $grupo_id], $nuevos_totales)
            ]);

        } catch (Exception $e) {
            if(isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

      public function actualizar_batch_detalles() {
        ob_clean();
        header('Content-Type: application/json');
        $json = file_get_contents('php://input');
        $data = json_decode($json, true);
        if (!isset($data['actualizaciones']) || !is_array($data['actualizaciones'])) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan datos']);
            exit;
        }
        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";
        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->beginTransaction();
            $grupos_afectados = [];
            foreach ($data['actualizaciones'] as $item) {
                $id_detalle = $item['id_detalle'];
                $nuevo_monto = $item['nuevo_monto'];
                $stmtGet = $conn->prepare("SELECT grupo_id FROM Conciliacion_V2_Detalles WHERE id = ?");
                $stmtGet->execute([$id_detalle]);
                $grupo_id = $stmtGet->fetchColumn();
                if ($grupo_id) {
                    $stmtUpdateDetalle = $conn->prepare("UPDATE Conciliacion_V2_Detalles SET monto = ? WHERE id = ?");
                    $stmtUpdateDetalle->execute([$nuevo_monto, $id_detalle]);
                    $grupos_afectados[$grupo_id] = true;
                }
            }
            foreach (array_keys($grupos_afectados) as $gid) {
                $this->recalcular_grupo_interno($conn, $gid);
            }
            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => count($data['actualizaciones']) . ' registros actualizados']);
        } catch (Exception $e) {
            if(isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }
    // =========================================================================
// DESLIGAR MOVIMIENTO (Y BORRAR GRUPO SI QUEDA VACÍO) V2
// =========================================================================
    public function eliminar_grupo_conciliacion() {
        ob_clean();
        header('Content-Type: application/json');

        $json = file_get_contents('php://input');
        $data = json_decode($json, true);

        if (!isset($data['grupo_id'])) {
            echo json_encode(['status' => 'error', 'message' => 'Falta ID de Grupo']);
            exit;
        }

        $grupo_id = (int)$data['grupo_id'];
        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->beginTransaction();

            // 1. Revertir Tránsitos asociados a los detalles de este grupo
            $stmtRefs = $conn->prepare("SELECT referencia_externa FROM Conciliacion_V2_Detalles WHERE grupo_id = ?");
            $stmtRefs->execute([$grupo_id]);
            $refs = $stmtRefs->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($refs)) {
                $placeholders = implode(',', array_fill(0, count($refs), '?'));
                $sqlRevert = "UPDATE Conciliacion_Transito SET estado = 'PENDIENTE', fecha_marcado = NULL 
                              WHERE referencia_externa IN ($placeholders) AND estado = 'CONCILIADO'";
                $stmtRevert = $conn->prepare($sqlRevert);
                $stmtRevert->execute($refs);
            }

            // 2. Eliminar detalles
            $stmtDelDet = $conn->prepare("DELETE FROM Conciliacion_V2_Detalles WHERE grupo_id = ?");
            $stmtDelDet->execute([$grupo_id]);

            // 3. Eliminar grupo
            $stmtDelGrp = $conn->prepare("DELETE FROM Conciliacion_V2_Grupos WHERE id = ?");
            $stmtDelGrp->execute([$grupo_id]);

            $conn->commit();
            echo json_encode(['status' => 'success', 'message' => 'Grupo eliminado y movimientos liberados.']);

        } catch (Exception $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function eliminar_grupos_mes() {
        ob_clean();
        header('Content-Type: application/json');

        $json = file_get_contents('php://input');
        $data = json_decode($json, true);

        if (!isset($data['estacion_id'], $data['afiliacion'], $data['year'], $data['month'])) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros']);
            exit;
        }

        $sid   = (int)$data['estacion_id'];
        $afil  = trim($data['afiliacion']);
        $year  = (int)$data['year'];
        $month = (int)$data['month'];

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $conn->beginTransaction();

            // 1. Encontrar todos los IDs de grupo para ese mes, estación y afiliación
            // Nota: El mes/año se filtra por la fecha_operativa en Conciliacion_V2_Grupos
            $sqlFind = "SELECT id FROM Conciliacion_V2_Grupos 
                        WHERE estacion_id = ? AND afiliacion = ? 
                        AND YEAR(fecha_operativa) = ? AND MONTH(fecha_operativa) = ?";
            $stmtFind = $conn->prepare($sqlFind);
            $stmtFind->execute([$sid, $afil, $year, $month]);
            $groupIds = $stmtFind->fetchAll(PDO::FETCH_COLUMN);

            if (empty($groupIds)) {
                $conn->rollBack();
                echo json_encode(['status' => 'success', 'message' => 'No se encontraron grupos para eliminar.', 'grupos_eliminados' => 0]);
                exit;
            }

            // BATCHING para evitar el límite de 2100 parámetros de SQL Server
            $batchSize = 1000;
            $groupIdChunks = array_chunk($groupIds, $batchSize);

            foreach ($groupIdChunks as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));

                // 2. Revertir Tránsitos asociados a los detalles de estos grupos
                $sqlRefs = "SELECT referencia_externa FROM Conciliacion_V2_Detalles WHERE grupo_id IN ($placeholders)";
                $stmtRefs = $conn->prepare($sqlRefs);
                $stmtRefs->execute($chunk);
                $refs = $stmtRefs->fetchAll(PDO::FETCH_COLUMN);

                if (!empty($refs)) {
                    $refChunks = array_chunk($refs, $batchSize);
                    foreach ($refChunks as $refChunk) {
                        $refPlaceholders = implode(',', array_fill(0, count($refChunk), '?'));
                        $sqlRevert = "UPDATE Conciliacion_Transito SET estado = 'PENDIENTE', fecha_marcado = NULL 
                                      WHERE referencia_externa IN ($refPlaceholders) AND estado = 'CONCILIADO'";
                        $stmtRevert = $conn->prepare($sqlRevert);
                        $stmtRevert->execute($refChunk);
                    }
                }

                // 3. Eliminar detalles de los grupos del chunk
                $sqlDelDet = "DELETE FROM Conciliacion_V2_Detalles WHERE grupo_id IN ($placeholders)";
                $stmtDelDet = $conn->prepare($sqlDelDet);
                $stmtDelDet->execute($chunk);

                // 4. Eliminar los grupos del chunk
                $sqlDelGrp = "DELETE FROM Conciliacion_V2_Grupos WHERE id IN ($placeholders)";
                $stmtDelGrp = $conn->prepare($sqlDelGrp);
                $stmtDelGrp->execute($chunk);
            }

            $conn->commit();
            echo json_encode([
                'status' => 'success', 
                'message' => 'Conciliaciones del mes eliminadas.', 
                'grupos_eliminados' => count($groupIds)
            ]);

        } catch (Exception $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function desligar_movimiento() {    ob_clean();
    header('Content-Type: application/json');

    $json = file_get_contents('php://input');
    $data = json_decode($json, true);

    if (!isset($data['id_detalle'])) {
        echo json_encode(['status' => 'error', 'message' => 'Falta ID']);
        exit;
    }

    $id_detalle = $data['id_detalle'];
    $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712";

    try {
        $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $conn->beginTransaction();

        // 1. Obtener el grupo_id antes de borrar V2
        $stmtGet = $conn->prepare("SELECT grupo_id, referencia_externa, origen FROM Conciliacion_V2_Detalles WHERE id = ?");
        $stmtGet->execute([$id_detalle]);
        $rowDet = $stmtGet->fetch(PDO::FETCH_ASSOC);
        
        if (!$rowDet) throw new Exception("Movimiento no encontrado.");
        
        $grupo_id = $rowDet['grupo_id'];
        $ref      = $rowDet['referencia_externa'];
        $origen   = $rowDet['origen'];

        // 2. Eliminar el detalle específico V2
        $stmtDel = $conn->prepare("DELETE FROM Conciliacion_V2_Detalles WHERE id = ?");
        $stmtDel->execute([$id_detalle]);

        // REVERSIÓN DE TRÁNSITO: Si era una referencia de tránsito, volver a PENDIENTE
        // (Aunque ahora guardamos el ID real, la lógica de tránsito sigue siendo útil)
        // Nota: Si el usuario movió a tránsito algo, su ID estará en Conciliacion_Transito.
        // Si al conciliar marcamos ese ID como CONCILIADO, aquí deberíamos revertirlo.
        // Pero espera, 'referencia_externa' en V2 guarda el ID de ControlGas o Banco.
        // La tabla Conciliacion_Transito usa sus propios IDs incrementales.
        
        // Buscamos si este item que estamos desligando tiene un registro en tránsitos
        $sqlRevert = "UPDATE Conciliacion_Transito SET estado = 'PENDIENTE', fecha_marcado = NULL 
                      WHERE (fecha_original = ? OR 1=1) AND monto = ? AND estado = 'CONCILIADO'";
        // TODO: Hacer la reversión de tránsito más precisa si es necesario.

        // 3. Verificar si queda vacío el grupo V2
        $stmtCount = $conn->prepare("SELECT COUNT(*) FROM Conciliacion_V2_Detalles WHERE grupo_id = ?");
        $stmtCount->execute([$grupo_id]);
        $remaining = (int)$stmtCount->fetchColumn();

        if ($remaining === 0) {
            // Grupo vacío -> Eliminar V2
            $stmtDelGroup = $conn->prepare("DELETE FROM Conciliacion_V2_Grupos WHERE id = ?");
            $stmtDelGroup->execute([$grupo_id]);
            $mensaje = "Grupo eliminado por quedar vacío.";
        } else {
            // Grupo con datos -> Recalcular V2
            $this->recalcular_grupo_interno($conn, $grupo_id);
            $mensaje = "Grupo recalculado.";
        }

        $conn->commit();
        echo json_encode(['status' => 'success', 'message' => $mensaje]);

    } catch (Exception $e) {
        if (isset($conn)) $conn->rollBack();
        echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
    }
    exit;
}





private function getMonthNameEs(int $month): string
    {
        $nombres = [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre'
        ];

        return $nombres[$month] ?? (string)$month;
    }



public function stamped_invoices(): void
{

    set_time_limit(300); 
    ini_set('memory_limit', '512M'); // También aumentamos memoria por si son muchos datos

    if (!preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) { return; }

    $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') || isset($_GET['ajax']);

    // --- MODO AJAX (JSON) ---
    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');

        $fromMonth  = $_GET['from']   ?? null;
        $untilMonth = $_GET['until']  ?? null;
        $codEmp     = $_GET['codemp'] ?? null; // Recibimos ID de empresa

        // Conversión a entero o null
        $codEmp = ($codEmp !== null && $codEmp !== '') ? (int)$codEmp : null;

        if (!$fromMonth || !$untilMonth) { echo json_encode(['error' => 'Faltan fechas.']); return; }

        $fromDateObj  = \DateTime::createFromFormat('Y-m', $fromMonth);
        $untilDateObj = \DateTime::createFromFormat('Y-m', $untilMonth);

        if (!$fromDateObj || !$untilDateObj) { echo json_encode(['error' => 'Fecha inválida.']); return; }
        if ($fromDateObj > $untilDateObj) { [$fromDateObj, $untilDateObj] = [$untilDateObj, $fromDateObj]; }

        $fromDateObj->modify('first day of this month');
        $untilDateObj->modify('last day of this month');

        // Consulta al modelo
        $rows = $this->FacturasModel->get_concentrado_ventas(
            $fromDateObj->format('Y-m-d'), 
            $untilDateObj->format('Y-m-d'), 
            $codEmp
        );

        // Generar columnas de meses
        $months = [];
        $period = new \DatePeriod((clone $fromDateObj)->modify('first day of this month'), new \DateInterval('P1M'), (clone $untilDateObj)->modify('first day of next month'));

        foreach ($period as $dt) {
            $key = $dt->format('Y-m');
            $months[$key] = ['key' => $key, 'label' => $this->getMonthNameEs((int)$dt->format('n')) . ' ' . $dt->format('Y')];
        }

        // Pivotear datos
        $dataByStation = [];
        foreach ($rows as $r) {
            $stationKey = $r['CodigoEstacion'];
            if (!isset($dataByStation[$stationKey])) {
                $dataByStation[$stationKey] = [
                    'CodigoEstacion' => $r['CodigoEstacion'],
                    'Estacion'       => $r['Estacion'],
                    'EstacionNombre' => $r['EstacionNombre'],
                    'EmpresaNombre'  => $r['EmpresaNombre'], // Razon social
                    'TotalPeriodo'   => 0,
                    'meses'          => array_fill_keys(array_keys($months), 0)
                ];
            }
            $monthKey = sprintf('%04d-%02d', $r['Anio'], $r['Mes']);
            if (isset($dataByStation[$stationKey]['meses'][$monthKey])) {
                $val = (float)$r['Conteo'];
                $dataByStation[$stationKey]['meses'][$monthKey] += $val;
                $dataByStation[$stationKey]['TotalPeriodo'] += $val;
            }
        }

        foreach ($dataByStation as &$row) {
            foreach ($row['meses'] as $k => $v) $row['meses'][$k] = number_format($v, 2, '.', '');
            $row['TotalPeriodo'] = number_format($row['TotalPeriodo'], 2, '.', '');
        }

        echo json_encode(['months' => array_values($months), 'data' => array_values($dataByStation)]);
        return;
    }

    // --- MODO VISTA (HTML) ---
    // Obtenemos los Tags de Empresas
    $empresasDisponibles = $this->FacturasModel->get_empresas_tags();

    $from  = '2025-01';
    $until = '2025-11';

    echo $this->twig->render($this->route . 'stamped_invoices.html', compact('from', 'until', 'empresasDisponibles'));
}

public function stamped_invoices_detail(): void
{

    set_time_limit(300); 
    ini_set('memory_limit', '512M'); // También aumentamos memoria por si son muchos datos

    if (!preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) return;
    header('Content-Type: application/json; charset=utf-8');

    $codgas = $_GET['codgas'] ?? '0';
    $month  = $_GET['month']  ?? null;
    $from   = $_GET['from']   ?? null;
    $until  = $_GET['until']  ?? null;
    $codEmp = $_GET['codemp'] ?? null; // Filtro por empresa

    $codEmp = ($codEmp !== null && $codEmp !== '') ? (int)$codEmp : null;

    $fechaInicio = ''; $fechaFin = '';

    if ($month === 'all') {
        if ($from && $until) {
            $dtFrom = \DateTime::createFromFormat('Y-m', $from);
            $dtUntil= \DateTime::createFromFormat('Y-m', $until);
            if($dtFrom && $dtUntil) {
                $fechaInicio = $dtFrom->modify('first day of this month')->format('Y-m-d');
                $fechaFin    = $dtUntil->modify('last day of this month')->format('Y-m-d');
            }
        }
    } else if ($month) {
        $dt = \DateTime::createFromFormat('Y-m', $month);
        if ($dt) {
            $fechaInicio = $dt->modify('first day of this month')->format('Y-m-d');
            $fechaFin    = $dt->modify('last day of this month')->format('Y-m-d');
        }
    }

    if (!$fechaInicio) { echo json_encode(['error' => 'Fechas error']); return; }

    $rows = $this->FacturasModel->get_detalle_facturas_estacion_mes($codgas, $fechaInicio, $fechaFin, $codEmp);

    foreach ($rows as &$r) {
        $r['Cantidad'] = number_format((float)($r['Cantidad']??0), 2, '.', ',');
        $r['Subtotal'] = number_format((float)($r['Subtotal']??0), 2, '.', ',');
        $r['IVA']      = number_format((float)($r['IVA']??0), 2, '.', ',');
        $r['IEPS']     = number_format((float)($r['IEPS']??0), 2, '.', ',');
        $r['Total']    = number_format((float)($r['Total']??0), 2, '.', ',');
    }

    echo json_encode(['data' => $rows]);
}

    // =========================================================================
    // VISTA DE RESULTADOS (RESUMEN AUDITABLE)
    // =========================================================================
    public function conc_results() {
        // Asegurar tablas
        $this->setup_conciliacion_v2(true);
        echo $this->twig->render($this->route . 'summary_v2.html');
    }

    public function get_conciliacion_summary() {
        ob_clean();
        header('Content-Type: application/json');

        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');
        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id = (int)($_GET['banco_id'] ?? 0);
        $afiliacion = trim($_GET['afiliacion'] ?? '');

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // 1. FILTRO DE GRUPOS (Lógica Híbrida similar a get_conciliaciones_hechas)
            $filterSql = " WHERE YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ? ";
            $params = [$year, $month];

            if ($estacion_id > 0) {
                $filterSql .= " AND G.estacion_id = ? ";
                $params[] = $estacion_id;
            }

            if ($entidad_id > 0) {
                $filterSql .= " AND (G.entidad_id = ? OR G.entidad_id IS NULL) ";
                $params[] = $entidad_id;
            }

            if (!empty($afiliacion)) {
                // SOPORTE MULTI-AFILIACION (Coma, Guion, Diagonal)
                $afil_parts = array_map('trim', preg_split('/[,\/\-]/', $afiliacion));
                $placeholders = implode(',', array_fill(0, count($afil_parts), '?'));
                
                // Construir condiciones LIKE dinamicas para el fallback
                $likeConditions = [];
                $likeParams = [];
                foreach ($afil_parts as $part) {
                    $likeConditions[] = "(D_Check.concepto LIKE ? OR D_Check.referencia_externa LIKE ?)";
                    $likeParams[] = "%$part%";
                    $likeParams[] = "%$part%";
                }
                $fallbackSql = implode(" OR ", $likeConditions);

                $filterSql .= " AND (
                                    G.afiliacion IN ($placeholders) 
                                    OR G.afiliacion = ?
                                    OR (G.afiliacion IS NULL AND EXISTS (
                                        SELECT 1 FROM Conciliacion_V2_Detalles D_Check 
                                        WHERE D_Check.grupo_id = G.id 
                                          AND D_Check.origen = 'TX' 
                                          AND ($fallbackSql)
                                    ))
                                ) ";
                $params = array_merge($params, $afil_parts, [$afiliacion], $likeParams);
            }

            // 2. QUERY PRINCIPAL
            $sqlBase = " FROM Conciliacion_V2_Grupos G " . $filterSql;

            $sqlTotales = "SELECT 
                            ISNULL(SUM(G.total_sistema),0) as total_sistema,
                            ISNULL(SUM(G.total_banco),0) as total_banco,
                            ISNULL(SUM(G.diferencia),0) as total_diferencia,
                            COUNT(G.id) as total_conciliaciones
                           " . $sqlBase;
            
            $stmtTotales = $conn->prepare($sqlTotales);
            $stmtTotales->execute($params);
            $totales = $stmtTotales->fetch(PDO::FETCH_ASSOC);

            // DESGLOSE POR DÍA OPERATIVO (SOLO DIFERENCIAS != 0)
            $sqlDias = "SELECT 
                            FORMAT(G.fecha_operativa, 'yyyy-MM-dd') as fecha,
                            COUNT(G.id) as count,
                            SUM(G.total_sistema) as sistema,
                            SUM(G.total_banco) as banco,
                            SUM(G.diferencia) as diferencia
                        " . $sqlBase . "
                        GROUP BY FORMAT(G.fecha_operativa, 'yyyy-MM-dd')
                        HAVING SUM(G.diferencia) != 0
                        ORDER BY fecha DESC";
            
            $stmtDias = $conn->prepare($sqlDias);
            $stmtDias->execute($params);
            $dias = $stmtDias->fetchAll(PDO::FETCH_ASSOC);

            // 3. DESGLOSE POR ESTACIÓN (SOLO DIFERENCIAS != 0)
            $sqlEstacion = "SELECT 
                                E.Nombre as estacion,
                                SUM(G.total_sistema) as sistema,
                                SUM(G.total_banco) as banco,
                                SUM(G.diferencia) as diferencia
                            FROM Conciliacion_V2_Grupos G 
                            LEFT JOIN Estaciones E ON G.estacion_id = E.Codigo
                            " . $filterSql;
            
            $sqlEstacion .= " GROUP BY E.Nombre HAVING SUM(G.diferencia) != 0 ORDER BY E.Nombre";
            
            $stmtEstacion = $conn->prepare($sqlEstacion);
            $stmtEstacion->execute($params);
            $porEstacion = $stmtEstacion->fetchAll(PDO::FETCH_ASSOC);

            // ==========================================================
            // AGRUPAMIENTOS ADICIONALES PARA PESTAÑAS (AUDITORÍA)
            // ==========================================================
            $agrupados = [];
            
            // A. Por Banco / Afiliación (Simplificado con nuevas columnas)
            $sqlBank = "SELECT TE.Nombre as Banco, ISNULL(G.afiliacion, 'Sin Afil.') as Afiliacion, 
                               SUM(G.total_sistema) as Sistema, SUM(G.total_banco) as BancoTotal, SUM(G.diferencia) as Diferencia
                        FROM Conciliacion_V2_Grupos G
                        LEFT JOIN Tesoreria_Entidad TE ON G.entidad_id = TE.id
                        " . $filterSql . "
                        GROUP BY TE.Nombre, G.afiliacion
                        HAVING SUM(G.diferencia) <> 0
                        ORDER BY TE.Nombre, G.afiliacion";
            $stmtBank = $conn->prepare($sqlBank);
            $stmtBank->execute($params);
            $agrupados['bancos'] = $stmtBank->fetchAll(PDO::FETCH_ASSOC);

            // B. Por Estación / Banco
            $sqlEstBank = "SELECT E.Nombre as Estacion, TE.Nombre as Banco, 
                                  SUM(G.total_sistema) as Sistema, SUM(G.total_banco) as BancoTotal, SUM(G.diferencia) as Diferencia
                           FROM Conciliacion_V2_Grupos G
                           LEFT JOIN Estaciones E ON G.estacion_id = E.Codigo
                           LEFT JOIN Tesoreria_Entidad TE ON G.entidad_id = TE.id
                           " . $filterSql . "
                           GROUP BY E.Nombre, TE.Nombre
                           HAVING SUM(G.diferencia) <> 0
                           ORDER BY E.Nombre, TE.Nombre";
            $stmtEstBank = $conn->prepare($sqlEstBank);
            $stmtEstBank->execute($params);
            $agrupados['estacion_banco'] = $stmtEstBank->fetchAll(PDO::FETCH_ASSOC);

            // C. Por Razón Social / Estación
            $sqlRS = "SELECT CASE 
                                WHEN E.RFC = 'DGA930823KD3' THEN 'DIAZ GAS'
                                WHEN E.RFC = 'DGM880621FU5' THEN 'GASOMEX'
                                ELSE 'FORANEAS'
                             END as RazonSocial, 
                             E.Nombre as Estacion,
                             SUM(G.total_sistema) as Sistema, SUM(G.total_banco) as BancoTotal, SUM(G.diferencia) as Diferencia
                      FROM Conciliacion_V2_Grupos G
                      LEFT JOIN Estaciones E ON G.estacion_id = E.Codigo
                      " . $filterSql . "
                      GROUP BY E.RFC, E.Nombre
                      HAVING SUM(G.diferencia) <> 0
                      ORDER BY RazonSocial, E.Nombre";
            $stmtRS = $conn->prepare($sqlRS);
            $stmtRS->execute($params);
            $agrupados['razon_social'] = $stmtRS->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode([
                'status' => 'success',
                'totales' => $totales,
                'dias' => $dias,
                'estaciones' => $porEstacion,
                'agrupados' => $agrupados
            ]);

        } catch (Exception $e) { echo json_encode(['status' => 'error', 'message' => $e->getMessage()]); }
        exit;
    }

    public function get_audit_pivoted_data() {
        ob_clean();
        header('Content-Type: application/json');

        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');
        $mode = $_GET['mode'] ?? ''; 
        $value = $_GET['value'] ?? ''; 

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $sql = "";
            $params = [$year, $month];

            switch ($mode) {
                case 'rs':
                    // MODO RAZÓN SOCIAL: Comparativa global entre empresas
                    $sql = "SELECT 
                                CASE
                                    WHEN E.RFC = 'DGA930823KD3' THEN 'DIAZ GAS'
                                    WHEN E.RFC = 'DGM880621FU5' THEN 'GASOMEX'
                                    ELSE 'FORANEAS'
                                END AS label,
                                SUM(G.total_sistema) as sistema, 
                                SUM(G.total_banco) as banco, 
                                SUM(G.diferencia) as diferencia
                            FROM Conciliacion_V2_Grupos G
                            INNER JOIN Estaciones E ON G.estacion_id = E.Codigo
                            WHERE YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ?
                            GROUP BY 
                                CASE
                                    WHEN E.RFC = 'DGA930823KD3' THEN 'DIAZ GAS'
                                    WHEN E.RFC = 'DGM880621FU5' THEN 'GASOMEX'
                                    ELSE 'FORANEAS'
                                END
                            HAVING SUM(G.diferencia) <> 0
                            ORDER BY label";
                    break;

                case 'station':
                    // MODO ESTACIÓN: Agrupado por el banco/afil predominante de cada grupo (Ahora directo en G)
                    $sql = "SELECT 
                                TE.Nombre + ' (' + ISNULL(G.afiliacion, 'Sin Afil.') + ')' as label,
                                SUM(G.total_sistema) as sistema,
                                SUM(G.total_banco) as banco,
                                SUM(G.diferencia) as diferencia
                            FROM Conciliacion_V2_Grupos G
                            LEFT JOIN Tesoreria_Entidad TE ON G.entidad_id = TE.id
                            WHERE YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ? AND G.estacion_id = ?
                            GROUP BY TE.Nombre, G.afiliacion
                            HAVING SUM(G.diferencia) <> 0
                            ORDER BY label";
                    $params[] = (int)$value;
                    break;

                case 'bank':
                    // MODO BANCO: Suma de grupos que contienen transacciones del banco seleccionado
                    $sql = "SELECT 
                                ISNULL(G.afiliacion, 'Sin Afil.') + ' - ' + E.Nombre as label,
                                SUM(G.total_sistema) as sistema,
                                SUM(G.total_banco) as banco,
                                SUM(G.diferencia) as diferencia
                            FROM Conciliacion_V2_Grupos G
                            INNER JOIN Estaciones E ON G.estacion_id = E.Codigo
                            WHERE YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ? AND G.entidad_id = ?
                            GROUP BY G.afiliacion, E.Nombre
                            HAVING SUM(G.diferencia) <> 0
                            ORDER BY label";
                    $params[] = (int)$value;
                    break;
            }

            if (!$sql) throw new Exception("Modo de auditoría no válido");

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            echo json_encode(['status' => 'success', 'data' => $data]);

        } catch (Exception $e) { echo json_encode(['status' => 'error', 'message' => $e->getMessage()]); }
        exit;
    }

    public function export_conciliacion_excel() {
        ob_clean(); 
        
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');
        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id = (int)($_GET['entidad_id'] ?? 0);
        $afiliacion = trim($_GET['afiliacion'] ?? '');

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $sql = "SELECT 
                        G.id as GrupoID,
                        E.Nombre as Estacion,
                        TE.Nombre as Banco,
                        ISNULL(G.afiliacion, 'Sin Afil.') as Afiliacion,
                        FORMAT(G.fecha_operativa, 'yyyy-MM-dd') as FechaOperativa,
                        G.total_sistema as ControlGas,
                        G.total_banco as BancoTX,
                        G.diferencia as Diferencia
                    FROM Conciliacion_V2_Grupos G
                    LEFT JOIN Estaciones E ON G.estacion_id = E.Codigo
                    LEFT JOIN Tesoreria_Entidad TE ON G.entidad_id = TE.id
                    WHERE YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ? ";
            
            $params = [$year, $month];
            if ($estacion_id > 0) {
                $sql .= " AND G.estacion_id = ? ";
                $params[] = $estacion_id;
            }
            if ($entidad_id > 0) {
                $sql .= " AND G.entidad_id = ? ";
                $params[] = $entidad_id;
            }
            if (!empty($afiliacion)) {
                // SOPORTE MULTI-AFILIACION (Coma, Guion, Diagonal)
                $afil_parts = array_map('trim', preg_split('/[,\/\-]/', $afiliacion));
                $placeholders = implode(',', array_fill(0, count($afil_parts), '?'));
                
                $sql .= " AND (G.afiliacion IN ($placeholders) OR G.afiliacion = ?) ";
                $params = array_merge($params, $afil_parts, [$afiliacion]);
            }

            $sql .= " ORDER BY G.fecha_operativa DESC, G.id DESC";

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle("Conciliacion $year-$month");

            $headers = ['Grupo ID', 'Estación', 'Banco', 'Afiliación', 'Fecha Operativa', 'ControlGas', 'Bancos (TX)', 'Diferencia'];
            $sheet->fromArray($headers, NULL, 'A1');
            $sheet->getStyle('A1:H1')->getFont()->setBold(true);

            $rowIdx = 2;
            foreach ($rows as $r) {
                $sheet->setCellValue('A'.$rowIdx, $r['GrupoID']);
                $sheet->setCellValue('B'.$rowIdx, $r['Estacion']);
                $sheet->setCellValue('C'.$rowIdx, $r['Banco']);
                $sheet->setCellValue('D'.$rowIdx, $r['Afiliacion']);
                $sheet->setCellValue('E'.$rowIdx, $r['FechaOperativa']);
                $sheet->setCellValue('F'.$rowIdx, $r['ControlGas']);
                $sheet->setCellValue('G'.$rowIdx, $r['BancoTX']);
                $sheet->setCellValue('H'.$rowIdx, $r['Diferencia']);
                if (abs($r['Diferencia']) > 0.01) {
                    $sheet->getStyle('H'.$rowIdx)->getFont()->getColor()->setARGB(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_RED);
                }
                $rowIdx++;
            }

            foreach (range('A', 'H') as $col) { $sheet->getColumnDimension($col)->setAutoSize(true); }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Conciliacion_Resumen_'.$year.'_'.$month.'.xlsx"');
            header('Cache-Control: max-age=0');

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');

        } catch (Exception $e) {
            echo "Error generando Excel: " . $e->getMessage();
        }
        exit;
    }

    public function export_detalle_diferencias() {
        ob_clean();
        
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');
        $rs_label = $_GET['rs'] ?? 'DIAZ GAS'; 

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $rfc_filter = "";
            if ($rs_label === 'DIAZ GAS') {
                $rfc_filter = "AND E.RFC = 'DGA930823KD3'";
            } else if ($rs_label === 'GASOMEX') {
                $rfc_filter = "AND E.RFC = 'DGM880621FU5'";
            } else {
                $rfc_filter = "AND (E.RFC NOT IN ('DGA930823KD3', 'DGM880621FU5') OR E.RFC IS NULL)";
            }

            // QUERY DETALLADA: Solo grupos con diferencia > 0.01
            $sql = "
                SELECT 
                    E.Nombre as Estacion,
                    FORMAT(G.fecha_operativa, 'yyyy-MM-dd') as Fecha,
                    TE.Nombre as Banco,
                    ISNULL(G.afiliacion, 'N/A') as Afiliacion,
                    G.total_sistema as ControlGas,
                    G.total_banco as BancoTX,
                    G.diferencia as Diferencia
                FROM Conciliacion_V2_Grupos G
                INNER JOIN Estaciones E ON G.estacion_id = E.Codigo
                LEFT JOIN Tesoreria_Entidad TE ON G.entidad_id = TE.id
                WHERE YEAR(G.fecha_operativa) = ? 
                  AND MONTH(G.fecha_operativa) = ?
                  AND ABS(G.diferencia) > 0.009
                  $rfc_filter
                ORDER BY E.Nombre ASC, G.fecha_operativa ASC";

            $stmt = $conn->prepare($sql);
            $stmt->execute([$year, $month]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle("Detalle Diferencias $month-$year");

            // Estilos
            $headerStyle = [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFC0392B']],
                'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
            ];

            $headers = ['ESTACIÓN', 'FECHA OPERATIVA', 'BANCO', 'AFILIACIÓN', 'CONTROLGAS ($)', 'BANCOS TX ($)', 'DIFERENCIA ($)'];
            $sheet->fromArray($headers, NULL, 'A1');
            $sheet->getStyle('A1:G1')->applyFromArray($headerStyle);

            $rowIdx = 2;
            $totalDif = 0;
            foreach ($rows as $r) {
                $sheet->setCellValue('A'.$rowIdx, $r['Estacion']);
                $sheet->setCellValue('B'.$rowIdx, $r['Fecha']);
                $sheet->setCellValue('C'.$rowIdx, $r['Banco']);
                $sheet->setCellValue('D'.$rowIdx, $r['Afiliacion']);
                $sheet->setCellValue('E'.$rowIdx, $r['ControlGas']);
                $sheet->setCellValue('F'.$rowIdx, $r['BancoTX']);
                $sheet->setCellValue('G'.$rowIdx, $r['Diferencia']);
                
                // Formato numérico
                $sheet->getStyle('E'.$rowIdx.':G'.$rowIdx)->getNumberFormat()->setFormatCode('#,##0.00');
                
                // Color rojo si es diferencia negativa, negrita siempre
                $sheet->getStyle('G'.$rowIdx)->getFont()->setBold(true);
                if ($r['Diferencia'] < -0.01) {
                    $sheet->getStyle('G'.$rowIdx)->getFont()->getColor()->setARGB(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_RED);
                }

                $totalDif += $r['Diferencia'];
                $rowIdx++;
            }

            // Pie de página con total
            $sheet->setCellValue('F'.$rowIdx, 'TOTAL DIFERENCIAS:');
            $sheet->setCellValue('G'.$rowIdx, $totalDif);
            $sheet->getStyle('F'.$rowIdx.':G'.$rowIdx)->getFont()->setBold(true);
            $sheet->getStyle('G'.$rowIdx)->getNumberFormat()->setFormatCode('#,##0.00');

            foreach (range('A', 'G') as $col) { $sheet->getColumnDimension($col)->setAutoSize(true); }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Detalle_Diferencias_'.$rs_label.'_'.$year.'_'.$month.'.xlsx"');
            header('Cache-Control: max-age=0');

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');

        } catch (Exception $e) {
            echo "Error: " . $e->getMessage();
        }
        exit;
    }

    public function export_resumen_general() {
        ob_clean();
        
        $year = $_GET['year'] ?? date('Y');
        $month = $_GET['month'] ?? date('m');
        $rs_label = $_GET['rs'] ?? 'DIAZ GAS'; 

        $server = "192.168.0.6"; $db = "TG"; $user = "cguser"; $pass = "sahei1712"; 

        try {
            $conn = new PDO("sqlsrv:Server=$server;Database=$db", $user, $pass);
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            $rfc_filter = "";
            $rfc_filter_afil = "";
            if ($rs_label === 'DIAZ GAS') {
                $rfc_filter = "AND E.RFC = 'DGA930823KD3'";
                $rfc_filter_afil = "AND A.rfc = 'DGA930823KD3'";
            } else if ($rs_label === 'GASOMEX') {
                $rfc_filter = "AND E.RFC = 'DGM880621FU5'";
                $rfc_filter_afil = "AND A.rfc = 'DGM880621FU5'";
            } else {
                $rfc_filter = "AND (E.RFC NOT IN ('DGA930823KD3', 'DGM880621FU5') OR E.RFC IS NULL)";
                $rfc_filter_afil = "AND (A.rfc NOT IN ('DGA930823KD3', 'DGM880621FU5') OR A.rfc IS NULL)";
            }

            // Query Completa: Grupos Reconciliados + Afiliaciones Pendientes (Pool Maestro)
            $sql = "
                -- Parte 1: Grupos ya conciliados (incluye multi-afiliación como una sola fila)
                SELECT 
                    TE.Nombre as Banco,
                    G.afiliacion as Afiliacion,
                    E.Nombre as Estacion,
                    SUM(G.total_sistema) as Sistema,
                    SUM(G.total_banco) as Bancos,
                    SUM(G.diferencia) as Diferencia
                FROM Conciliacion_V2_Grupos G
                INNER JOIN Estaciones E ON G.estacion_id = E.Codigo
                INNER JOIN Tesoreria_Entidad TE ON G.entidad_id = TE.id
                WHERE YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ?
                  AND G.entidad_id IN (1, 3, 4, 13)
                  $rfc_filter
                GROUP BY TE.Nombre, G.afiliacion, E.Nombre

                UNION ALL

                -- Parte 2: Afiliaciones existentes en el catálogo que NO tienen conciliaciones este mes
                SELECT 
                    TE.Nombre as Banco,
                    A.afiliacion as Afiliacion,
                    E.Nombre as Estacion,
                    0 as Sistema,
                    0 as Bancos,
                    0 as Diferencia
                FROM Tesoreria_afil A
                INNER JOIN Estaciones E ON A.estacion_id = E.Codigo
                INNER JOIN Tesoreria_Entidad TE ON A.entidad_id = TE.id
                WHERE A.entidad_id IN (1, 3, 4, 13)
                  $rfc_filter_afil
                  AND NOT EXISTS (
                      SELECT 1 FROM Conciliacion_V2_Grupos G
                      WHERE G.estacion_id = A.estacion_id
                        AND G.entidad_id = A.entidad_id
                        AND (G.afiliacion = A.afiliacion OR G.afiliacion LIKE '%' + A.afiliacion + '%')
                        AND YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ?
                  )
                ORDER BY Banco, Estacion";

            $stmt = $conn->prepare($sql);
            // Parámetros: Parte 1 (Year, Month), Parte 2 (Year, Month)
            $stmt->execute([$year, $month, $year, $month]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Agrupar por Banco
            $dataByBank = [];
            foreach ($rows as $r) {
                $dataByBank[$r['Banco']][] = $r;
            }

            $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle("Resumen General $rs_label");

            // Título superior
            $sheet->setCellValue('A1', "RESUMEN GENERAL DE CONCILIACIÓN - $rs_label");
            $sheet->mergeCells('A1:E1');
            $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(16);
            $sheet->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $sheet->setCellValue('A2', "Periodo: " . $this->getMonthNameEs((int)$month) . " $year");
            $sheet->mergeCells('A2:E2');
            $sheet->getStyle('A2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $rowIdx = 4;
            
            // Estilos base
            $headerStyle = [
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF3485A8']],
                'font' => ['bold' => true, 'color' => ['argb' => \PhpOffice\PhpSpreadsheet\Style\Color::COLOR_WHITE]],
                'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['argb' => 'FFDEE2E6']]]
            ];
            
            $totalRowStyle = [
                'font' => ['bold' => true],
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFE9ECEF']],
                'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN, 'color' => ['argb' => 'FFDEE2E6']]]
            ];

            foreach ($dataByBank as $bankName => $bankRows) {
                // Header del Banco
                $sheet->setCellValue('A' . $rowIdx, "INSTITUCIÓN: " . $bankName);
                $sheet->mergeCells('A'.$rowIdx.':E'.$rowIdx);
                $sheet->getStyle('A'.$rowIdx)->getFont()->setBold(true)->setSize(12);
                $rowIdx++;

                // Headers de tabla
                $headers = ['AFILIACIÓN', 'ESTACIÓN', 'SISTEMA (CG)', 'BANCOS (TX)', 'DIFERENCIA'];
                $sheet->fromArray($headers, NULL, 'A' . $rowIdx);
                $sheet->getStyle('A'.$rowIdx.':E'.$rowIdx)->applyFromArray($headerStyle);
                $rowIdx++;

                $bankStartRow = $rowIdx;
                $sumSis = 0; $sumBan = 0; $sumDif = 0;

                foreach ($bankRows as $r) {
                    $sheet->setCellValue('A'.$rowIdx, $r['Afiliacion']);
                    $sheet->setCellValue('B'.$rowIdx, $r['Estacion']);
                    $sheet->setCellValue('C'.$rowIdx, $r['Sistema']);
                    $sheet->setCellValue('D'.$rowIdx, $r['Bancos']);
                    $sheet->setCellValue('E'.$rowIdx, $r['Diferencia']);
                    
                    $sheet->getStyle('C'.$rowIdx.':E'.$rowIdx)->getNumberFormat()->setFormatCode('$#,##0.00');
                    if (abs($r['Diferencia']) > 0.01) {
                        $sheet->getStyle('E'.$rowIdx)->getFont()->getColor()->setARGB(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_RED);
                    }

                    $sumSis += $r['Sistema'];
                    $sumBan += $r['Bancos'];
                    $sumDif += $r['Diferencia'];
                    $rowIdx++;
                }

                // Totales por Banco
                $sheet->setCellValue('A'.$rowIdx, 'SUBTOTAL ' . $bankName);
                $sheet->mergeCells('A'.$rowIdx.':B'.$rowIdx);
                $sheet->setCellValue('C'.$rowIdx, $sumSis);
                $sheet->setCellValue('D'.$rowIdx, $sumBan);
                $sheet->setCellValue('E'.$rowIdx, $sumDif);
                
                $sheet->getStyle('A'.$rowIdx.':E'.$rowIdx)->applyFromArray($totalRowStyle);
                $sheet->getStyle('C'.$rowIdx.':E'.$rowIdx)->getNumberFormat()->setFormatCode('$#,##0.00');
                if (abs($sumDif) > 0.01) {
                    $sheet->getStyle('E'.$rowIdx)->getFont()->getColor()->setARGB(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_RED);
                }

                $rowIdx += 2; // Espacio entre tablas
            }

            foreach (range('A', 'E') as $col) { $sheet->getColumnDimension($col)->setAutoSize(true); }

            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Resumen_General_'.str_replace(' ','_',$rs_label).'_'.$year.'_'.$month.'.xlsx"');
            header('Cache-Control: max-age=0');

            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');

        } catch (Exception $e) {
            echo "Error generando Excel: " . $e->getMessage();
        }
        exit;
    }

    // =========================================================================
    // ▓▓▓  C O N C I L I A C I Ó N   V 3  —  CG  vs  T E S O R E R Í A  ▓▓▓
    // =========================================================================
    // Paradigma nuevo: CG (ControlGas) se concilia contra depósitos reales
    // en Tesorería (estados de cuenta bancarios). Las transacciones de terminal
    // (banco_getnet / banco_banorte) son informativas, no el target.
    //
    // Tablas: Conciliacion_V3_Grupos, Conciliacion_V3_Detalles,
    //         Conciliacion_V3_Transito, Conciliacion_V3_CierreMes
    // Vista: Tesoreria_V3_Unificada para fuentes históricas; Santander, Afirme
    // y AMEX en test_v3 se leen directamente de movimientos_bancarios.
    // =========================================================================

    // ── VISTAS ────────────────────────────────────────────────────────────────

    public function test_v3(): void {
        echo $this->twig->render($this->route . 'test_v3.html');
    }

    public function summary_v3(): void {
        echo $this->twig->render($this->route . 'summary_v3.html');
    }

    public function transitos_v3(): void {
        echo $this->twig->render($this->route . 'transitos_v3.html');
    }

    public function cash_reconciliation(): void {
        echo $this->twig->render($this->route . 'cash_reconciliation.html');
    }

    /** Indica si el perfil de sesión habilita las vistas de todas las empresas. */
    private function currentUserIsSuperAdmin(): bool {
        $user = $_SESSION['tg_user'] ?? [];
        $profile = $user['profile'] ?? $user['Perfil'] ?? $user['perfil'] ?? $user['PROFILE'] ?? '';
        $profile = mb_strtolower(trim((string)$profile));

        return strpos($profile, 'super') !== false && strpos($profile, 'admin') !== false;
    }

    /** Consola unificada: ControlGas, evidencia REGIO y depósitos bancarios. */
    public function cash_reconciliation_triple(): void {
        // La vista decide cómo presentarlo; mantener null cuando el cron aún
        // no ha completado una ejecución evita inventar una fecha de proceso.
        $lastAutomaticRun=$this->efcConciliacion->lastAutomaticRun();
        $isSuperAdmin = $this->currentUserIsSuperAdmin();
        $tableros_csrf=$_SESSION['tableros_csrf']??'';
        echo $this->twig->render($this->route . 'cash_reconciliation_triple.html',compact('lastAutomaticRun','isSuperAdmin','tableros_csrf'));
    }

    /** Resumen mensual de ventas y depósitos de efectivo. */
    public function cash_reconciliation_resumen_general(): void {
        $isSuperAdmin = $this->currentUserIsSuperAdmin();
        echo $this->twig->render($this->route . 'cash_reconciliation_resumen_general.html', compact('isSuperAdmin'));
    }

    /** Genera un Excel con los renglones visibles del resumen general. */
    public function cash_reconciliation_resumen_general_excel(): void {
        $filas = json_decode((string)($_POST['filas'] ?? ''), true);
        $totales = json_decode((string)($_POST['totales'] ?? ''), true);
        $periodo = (string)($_POST['periodo'] ?? '');
        $empresa = trim((string)($_POST['empresa'] ?? ''));

        if (!is_array($filas) || !$filas || count($filas) > 2000 || !is_array($totales) || count($totales) !== 15
            || !preg_match('/^\d{4}-\d{2}$/', $periodo) || $empresa === '') {
            http_response_code(400);
            echo 'No hay datos válidos para exportar.';
            return;
        }

        $encabezados = ['Número', 'Estación', 'Venta M.N.', 'Venta Morralla', 'Venta total en MN', 'Depósitos en el mes', 'Depósito en tránsito MN', 'Total comprobado', 'Diferencia', 'Venta pesos USD', 'Ventas DLLS', 'Depósitos en el mes (USD)', 'Tránsito USD', 'Venta total (MN)', 'Tránsito MN saldo inicial'];
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Resumen general');
        $sheet->mergeCells('A1:O1');
        $sheet->setCellValue('A1', 'RESUMEN MENSUAL DE VENTAS VS DEPÓSITOS ACREDITADOS');
        $sheet->mergeCells('A2:O2');
        $sheet->setCellValue('A2', $empresa . ' · ' . $periodo);
        $sheet->fromArray($encabezados, null, 'A4');

        $filaExcel = 5;
        foreach ($filas as $fila) {
            if (!is_array($fila) || count($fila) !== 15) {
                http_response_code(400);
                echo 'El formato de las filas no es válido.';
                return;
            }
            $valores = array_values($fila);
            foreach ($valores as $indice => $valor) {
                $valor = trim((string)($valor ?? ''));
                if ($indice >= 2 && $valor !== '' && $valor !== '—') {
                    $normalizado = str_replace([',', '$', '*', ' '], '', $valor);
                    if (is_numeric($normalizado)) {
                        $valores[$indice] = (float)$normalizado;
                    }
                }
            }
            $sheet->fromArray($valores, null, 'A' . $filaExcel);
            $filaExcel++;
        }

        $lastDataRow = $filaExcel - 1;
        foreach ($totales as $indice => $valor) {
            $valor = trim((string)($valor ?? ''));
            if ($indice >= 2 && $valor !== '' && $valor !== '—') {
                $normalizado = str_replace([',', '$', '*', ' '], '', $valor);
                if (is_numeric($normalizado)) {
                    $totales[$indice] = (float)$normalizado;
                }
            }
        }
        $tabla = new \PhpOffice\PhpSpreadsheet\Worksheet\Table('A4:O' . $lastDataRow, 'ResumenGeneral');
        $tabla->getStyle()->setTheme(\PhpOffice\PhpSpreadsheet\Worksheet\Table\TableStyle::TABLE_STYLE_MEDIUM2);
        $sheet->addTable($tabla);
        $sheet->fromArray($totales, null, 'A' . $filaExcel);
        $sheet->getStyle('A' . $filaExcel . ':O' . $filaExcel)->getFont()->setBold(true);
        $sheet->getStyle('A' . $filaExcel . ':O' . $filaExcel)->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FFD6E2EB');
        $sheet->getStyle('C5:O' . $filaExcel)->getNumberFormat()->setFormatCode('#,##0.00;[Red]-#,##0.00;0.00');
        $sheet->getStyle('A1:O1')->getFont()->setBold(true)->getColor()->setARGB('FFFFFFFF');
        $sheet->getStyle('A1:O1')->getFill()->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)->getStartColor()->setARGB('FF0E3A63');
        $sheet->getStyle('A1:O2')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle('A4:O4')->getFont()->setBold(true);
        foreach (range('A', 'O') as $columna) {
            $sheet->getColumnDimension($columna)->setAutoSize(true);
        }
        $sheet->freezePane('A5');
        $archivo = 'resumen_general_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $empresa) . '_' . $periodo . '.xlsx';
        // Genera primero el libro en memoria para impedir que avisos, espacios o
        // salida previa del MVC se mezclen con el ZIP y dañen el archivo XLSX.
        $salida = fopen('php://temp', 'w+b');
        if ($salida === false) {
            http_response_code(500);
            echo 'No fue posible generar el archivo Excel.';
            return;
        }
        (new Xlsx($spreadsheet))->save($salida);
        rewind($salida);
        $contenido = stream_get_contents($salida);
        fclose($salida);
        if (!is_string($contenido) || $contenido === '') {
            http_response_code(500);
            echo 'No fue posible generar el archivo Excel.';
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $archivo . '"');
        header('Content-Length: ' . strlen($contenido));
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        echo $contenido;
        exit;
    }

    /** Historial del monitor de cambios ControlGas, restringido a Díaz Gas sin Praxedis. */
    public function efc_conc_cambios_historial(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $from=(string)($_GET['desde']??date('Y-m-d',strtotime('-59 days')));$to=(string)($_GET['hasta']??date('Y-m-d'));
            foreach([$from,$to] as $date){$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$parsed||$parsed->format('Y-m-d')!==$date)throw new RuntimeException('Rango de fechas inválido.');}
            if($from>$to)throw new RuntimeException('La fecha inicial debe ser menor o igual a la fecha final.');
            $station=isset($_GET['estacion_id'])?(int)$_GET['estacion_id']:null;
            $allowed=array_values(array_diff(EfcConciliacionModel::stationIds('DIAZ GAS'),[40]));
            if($station!==null&&!in_array($station,$allowed,true))throw new RuntimeException('Estación fuera del alcance del monitor.');
            $status=strtoupper(trim((string)($_GET['estado']??'TODOS')));
            if(!in_array($status,['TODOS','PENDIENTE','APROBADO','RECHAZADO','SUPERSEDIDO'],true))throw new RuntimeException('Estado inválido.');
            $changeId=isset($_GET['cambio_id'])?(int)$_GET['cambio_id']:null;if($changeId!==null&&$changeId<1)throw new RuntimeException('Cambio inválido.');
            $data=['cambios'=>$this->efcConciliacion->cutChangeHistory($from,$to,$station,$status,$changeId),'estaciones'=>$this->efcConciliacion->cutChangeStations()];
            echo json_encode(['status'=>'success','data'=>$data],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
        exit;
    }

    /** Lightweight unread count for the ControlGas cut-change history badge. */
    public function efc_conc_cambios_notificaciones(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $afterId=max(0,(int)($_GET['despues_id']??0));
            echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->cutChangeNotificationSummary($afterId)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>'No fue posible consultar las notificaciones.'],JSON_UNESCAPED_UNICODE); }
        exit;
    }

    /** Current and projected reconciliation differences before approving a cut revision. */
    public function efc_conc_cambios_previsualizar(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $id=(int)($_GET['id']??0);if($id<1)throw new RuntimeException('Cambio inválido.');
            $preview=$this->efcConciliacion->previewCutChange($id);
            $allowed=array_values(array_diff(EfcConciliacionModel::stationIds('DIAZ GAS'),[40]));if(!in_array((int)$preview['estacion_id'],$allowed,true))throw new RuntimeException('Estación fuera del alcance del monitor.');
            echo json_encode(['status'=>'success','data'=>$preview],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
        exit;
    }

    /** Applies the latest accepted ControlGas amount to the reconciliation board. */
    public function efc_conc_cortes_aceptados(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $station=(int)($_GET['estacion_id']??0);$from=(string)($_GET['desde']??'');$to=(string)($_GET['hasta']??'');
            $allowed=array_values(array_diff(EfcConciliacionModel::stationIds('DIAZ GAS'),[40]));
            if(!in_array($station,$allowed,true))throw new RuntimeException('Estación fuera del alcance del monitor.');
            foreach([$from,$to] as $date){$parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);if(!$parsed||$parsed->format('Y-m-d')!==$date)throw new RuntimeException('Rango de fechas inválido.');}
            if($from>$to||(strtotime($to)-strtotime($from))>62*86400)throw new RuntimeException('Rango de consulta inválido.');
            echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->acceptedCutAmounts($station,$from,$to)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
        exit;
    }

    public function efc_conc_cambios_decidir(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $data=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('Solicitud inválida.');
            $changeId=(int)($data['id']??0);$decision=strtoupper(trim((string)($data['decision']??'')));
            if($decision!=='APROBAR')throw new RuntimeException('Solo se permite aprobar cambios.');
            $candidate=$this->efcConciliacion->pendingCutChange($changeId);if(!$candidate||!in_array($candidate['estado'],['PENDIENTE','APROBADO'],true))throw new RuntimeException('El cambio ya fue resuelto o no existe.');
            $station=(int)$candidate['estacion_id'];$allowed=array_values(array_diff(EfcConciliacionModel::stationIds('DIAZ GAS'),[40]));if(!in_array($station,$allowed,true))throw new RuntimeException('Estación fuera del alcance del monitor.');
            $day=new DateTimeImmutable($candidate['fecha_operativa']);$source=$this->efcConcReportControlGas($station,(int)$day->format('Y'),(int)$day->format('n'));
            $live=$this->efcConciliacion->findControlGasCutAmount($source,$candidate['fecha_operativa'],(string)$candidate['turno'],(string)$candidate['concepto']);
            if($live===null||round($live,2)!==round((float)$candidate['importe_nuevo'],2))throw new RuntimeException('ControlGas volvió a cambiar desde la última revisión. Espera el siguiente monitoreo y revisa la nueva versión.');
            $result=$this->efcConciliacion->decideCutChange($changeId,$decision,(int)($_SESSION['tg_user']['Id']??0));
            echo json_encode(['status'=>'success','data'=>$result],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
        exit;
    }

    /** Revert a still-current approved ControlGas cut change. */
    public function efc_conc_cambios_revertir(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $data=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);if(!is_array($data))throw new RuntimeException('Solicitud inválida.');
            $changeId=(int)($data['id']??0);if($changeId<1)throw new RuntimeException('Cambio inválido.');
            $candidate=$this->efcConciliacion->pendingCutChange($changeId);if(!$candidate||$candidate['estado']!=='APROBADO')throw new RuntimeException('Solo se puede revertir un cambio APROBADO.');
            $allowed=array_values(array_diff(EfcConciliacionModel::stationIds('DIAZ GAS'),[40]));if(!in_array((int)$candidate['estacion_id'],$allowed,true))throw new RuntimeException('Estación fuera del alcance del monitor.');
            $result=$this->efcConciliacion->revertApprovedCutChange($changeId,(int)($_SESSION['tg_user']['Id']??0));
            echo json_encode(['status'=>'success','data'=>$result],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);}
        exit;
    }

    /** Normaliza valores Banorte para que la huella no dependa del formato de Excel/CSV. */
    private function normalizar_valor_huella_banorte($valor, bool $quitarDecimalEntero = false): string {
        if ($valor === null || is_array($valor) || is_object($valor)) return '';
        $valor = trim((string)$valor);
        if (preg_match('/^="(.*)"$/s', $valor, $m)) $valor = trim($m[1]);
        if ($quitarDecimalEntero && preg_match('/^([+-]?\d+)\.0+$/', $valor, $m)) $valor = $m[1];
        return $valor;
    }

    /** Equivalente a limpiar_hora() del importador automático de bancos.py. */
    private function limpiar_hora_banorte($valor): string {
        if ($valor === null || $valor === '' || strtolower(trim((string)$valor)) === 'nan') return '00:00:00';
        if (is_numeric($valor) && (float)$valor >= 0 && (float)$valor < 1) {
            $seconds = (int)round((float)$valor * 86400) % 86400;
            return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
        }
        $s = strtoupper(trim((string)$valor));
        if (preg_match('/^(\d{1,2}:\d{2}:\d{2})\.\d+$/', $s, $fraction)) $s = $fraction[1];
        $s = str_replace('.', '', $s);
        $s = preg_replace('/([AP])\s*M/', '$1M', $s);
        $s = str_replace(['AM', 'PM'], [' AM', ' PM'], $s);
        $s = trim(preg_replace('/\s+/', ' ', $s));
        foreach (['!h:i:s A', '!h:i A', '!H:i:s A', '!H:i A'] as $format) {
            $dt = \DateTime::createFromFormat($format, $s);
            $errors = \DateTime::getLastErrors();
            if ($dt && ($errors === false || (!$errors['warning_count'] && !$errors['error_count']))) return $dt->format('H:i:s');
        }
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $s, $m)) return sprintf('%02d:%02d:%02d', (int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : 0);
        $digits = preg_replace('/\D/', '', $s);
        if (strlen($digits) === 6) return substr($digits, 0, 2) . ':' . substr($digits, 2, 2) . ':' . substr($digits, 4, 2);
        if (strlen($digits) === 4) return substr($digits, 0, 2) . ':' . substr($digits, 2, 2) . ':00';
        return strlen($s) <= 8 ? $s : substr($s, 0, 8);
    }

    /** Equivalente a limpiar_fecha() de bancos.py para fechas Banorte. */
    private function limpiar_fecha_banorte($valor): ?string {
        if ($valor instanceof \DateTimeInterface) return $valor->format('Y-m-d');
        if ($valor === null || trim((string)$valor) === '' || in_array(strtolower(trim((string)$valor)), ['nan', 'nat', 'none'], true)) return null;
        $s = trim(str_replace("'", '', (string)$valor));
        foreach (['!d/m/Y', '!Y-m-d', '!d-m-y', '!m/d/Y', '!d/m/Y H:i:s', '!Y-m-d H:i:s', '!d/m/Y h:i:s A', '!m/d/Y h:i:s A'] as $format) {
            $dt = \DateTime::createFromFormat($format, $s);
            $errors = \DateTime::getLastErrors();
            if ($dt && ($errors === false || (!$errors['warning_count'] && !$errors['error_count']))) return $dt->format('Y-m-d');
        }
        return null;
    }

    private function clave_huella_banorte(array $row): string {
        $afil = ltrim($this->normalizar_valor_huella_banorte($row['Afiliacion'] ?? ''), '0');
        $id = $this->normalizar_valor_huella_banorte($row['ID_Externo'] ?? '', true);
        $fecha = $this->limpiar_fecha_banorte($row['Fecha_Transaccion'] ?? null) ?? '';
        $montoRaw = str_replace(['$', ','], '', $this->normalizar_valor_huella_banorte($row['Monto'] ?? '0'));
        $monto = is_numeric($montoRaw) ? (float)$montoRaw : 0.0;
        $hora = $this->limpiar_hora_banorte($row['Hora'] ?? null);
        $auth = $this->normalizar_valor_huella_banorte($row['Codigo_Autorizacion'] ?? '', true);
        $ref = $this->normalizar_valor_huella_banorte($row['Referencia'] ?? '', true);
        $term = $this->normalizar_valor_huella_banorte($row['Terminal'] ?? '', true);
        return "$afil|$id|$fecha|" . number_format($monto, 2, '.', '') . "|$hora|$auth|$ref|$term";
    }

    public function cash_reconciliation_faltantes(): void {
        $isSuperAdmin = $this->currentUserIsSuperAdmin();
        echo $this->twig->render($this->route . 'cash_reconciliation_faltantes.html',compact('isSuperAdmin'));
    }

    public function cash_reconciliation_diferencias(): void {
        $isSuperAdmin = $this->currentUserIsSuperAdmin();
        echo $this->twig->render($this->route . 'cash_reconciliation_diferencias.html',compact('isSuperAdmin'));
    }

    public function cash_reconciliation_movements(): void {
        $isSuperAdmin = $this->currentUserIsSuperAdmin();
        echo $this->twig->render($this->route . 'cash_reconciliation_movements.html', compact('isSuperAdmin'));
    }

    public function cash_reconciliation_papers(): void {
        echo $this->twig->render($this->route . 'cash_reconciliation_papers.html');
    }

    public function efc_conc_correction(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $id=(int)($data['movimiento_bancario_id']??0); if(!$id) throw new RuntimeException('Movimiento inválido.'); $station=isset($data['estacion_id'])?(int)$data['estacion_id']:null; $this->efcConciliacion->correction($id,$station,(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success']); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_save(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $money=static fn($value)=>round((float)str_replace([',','$',' '],'',(string)$value),2); $cg=$data['cg']??[]; $bank=$data['bank']??[]; foreach($cg as &$item)$item['amount']=$money($item['amount']??0); unset($item); foreach($bank as &$item){$item['amount']=$money($item['amount']??0); $item['id']='mb_'.(int)preg_replace('/\D/','',(string)($item['id']??''));} unset($item); $type=(string)($data['type']??'MANUAL'); $id=$this->efcConciliacion->saveGroup(['station_id'=>(int)$data['station_id'],'type'=>$type,'cg_total'=>$money($data['cg_total']??0),'bank_total'=>$money($data['bank_total']??0),'difference'=>$money($data['difference']??0)],$cg,$bank,(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','id'=>$id]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    /** POST /income/efc_conc_resumen_general_datos {company,year,month}; read-only bulk preload for the monthly summary. */
    public function efc_conc_resumen_general_datos(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $request=json_decode((string)file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($request)) throw new RuntimeException('Solicitud inválida.');
            $companyValue=$request['company']??null;
            if(!is_string($companyValue)) throw new RuntimeException('Empresa inválida.');
            $company=strtoupper(trim($companyValue));
            if(!in_array($company,['DIAZ GAS','FORANEAS','GASOMEX'],true)) throw new RuntimeException('Empresa inválida.');
            $periodValue=static function($value,string $name): int {
                if(!(is_int($value)||(is_string($value)&&preg_match('/^[0-9]{1,4}$/',$value)))) throw new RuntimeException($name.' inválido.');
                return (int)$value;
            };
            $year=$periodValue($request['year']??null,'Año');
            $month=$periodValue($request['month']??null,'Mes');
            if($year<2020 || $year>2100 || $month<1 || $month>12) throw new RuntimeException('Periodo inválido.');

            // Never accept station ids from the request: derive the complete scope
            // from the selected company catalog to preserve tenant boundaries.
            $stations=EfcConciliacionModel::stationIds($company);
            $data=[];
            foreach($stations as $stationId) {
                $key=(string)$stationId;
                $data[$key]=[
                    'rates'=>[],
                    'transits'=>['origin'=>[],'incoming'=>[],'next_month'=>(new DateTimeImmutable(sprintf('%04d-%02d-01',$year,$month)))->modify('+1 month')->format('Y-m')],
                    'transit_deposits'=>['origin'=>[],'incoming'=>[]],
                    'manual_summary'=>null,
                    'work'=>['papers'=>[],'links'=>[]],
                    'errors'=>[],
                ];
                // Keep failures local to a dataset and station so healthy stations
                // and the remaining sources still render in the summary.
                $loads=[
                    'rates'=>fn()=>$this->efcAnaliticos->exchangeRatesForTurns($stationId,$year,$month),
                    'transits'=>fn()=>$this->efcConciliacion->activeTransits($stationId,$year,$month,$company),
                    'work'=>fn()=>$this->efcAnaliticos->summaryWorkspace($stationId,$year,$month,$company),
                ];
                foreach($loads as $dataset=>$load) {
                    try {
                        $result=$load();
                        if($dataset==='work') {
                            // The summary only needs USD amounts and link keys; do
                            // not ship the full reconciliation workspace payload.
                            $data[$key][$dataset]=[
                                'papers'=>array_map(static fn($paper)=>[
                                    'id'=>$paper['id']??null,
                                    'real_usd'=>$paper['real_usd']??0,
                                ],$result['papers']??[]),
                                'links'=>array_map(static fn($link)=>[
                                    'papeleta_id'=>$link['papeleta_id']??null,
                                    'papeleta_secundaria_id'=>$link['papeleta_secundaria_id']??null,
                                    'fecha_cg'=>$link['fecha_cg']??null,
                                    'turno'=>$link['turno']??null,
                                    'concepto'=>$link['concepto']??null,
                                    'exchange_rate'=>$link['exchange_rate']??null,
                                ],$result['links']??[]),
                            ];
                        } elseif($dataset==='rates') {
                            $data[$key][$dataset]=array_map(static fn($rate)=>[
                                'date'=>$rate['date']??null,
                                'turn'=>$rate['turn']??null,
                                'rate'=>$rate['rate']??null,
                            ],$result);
                        } elseif($dataset==='transits') {
                            $data[$key][$dataset]=[
                                'origin'=>array_map(static fn($transit)=>[
                                    'id'=>$transit['id']??null,
                                    'source_key'=>$transit['source_key']??null,
                                    'date'=>$transit['date']??null,
                                    'turn'=>$transit['turn']??null,
                                    'currency'=>$transit['currency']??null,
                                    'status'=>$transit['status']??null,
                                    'amount'=>$transit['amount']??0,
                                ],$result['origin']??[]),
                                'incoming'=>array_map(static fn($transit)=>[
                                    'id'=>$transit['id']??null,
                                    'source_key'=>$transit['source_key']??null,
                                    'currency'=>$transit['currency']??null,
                                    'status'=>$transit['status']??null,
                                    'amount'=>$transit['amount']??0,
                                ],$result['incoming']??[]),
                            ];
                        } else {
                            $data[$key][$dataset]=$result;
                        }
                    }
                    catch(Throwable $e) { $data[$key]['errors'][$dataset]=$e->getMessage(); }
                }
                if(!isset($data[$key]['errors']['transits'])) {
                    $nextTransitMonth=(new DateTimeImmutable(sprintf('%04d-%02d-01',$year,$month)))->modify('+1 month');
                    try {
                        $data[$key]['transit_deposits']['origin']=$this->efcConciliacion->summaryTransitGroups(
                            $stationId,(int)$nextTransitMonth->format('Y'),(int)$nextTransitMonth->format('n'),$data[$key]['transits']['origin']
                        );
                    } catch(Throwable $e) { $data[$key]['errors']['transit_deposits_origin']=$e->getMessage(); }
                    try {
                        $data[$key]['transit_deposits']['incoming']=$this->efcConciliacion->summaryTransitGroups(
                            $stationId,$year,$month,$data[$key]['transits']['incoming']
                        );
                    } catch(Throwable $e) { $data[$key]['errors']['transit_deposits_incoming']=$e->getMessage(); }
                }
                if($stationId===EfcConciliacionModel::PRAXEDIS_STATION_ID) {
                    try { $data[$key]['manual_summary']=$this->efcConciliacion->praxedisManualSummary($year,$month); }
                    catch(Throwable $e) { $data[$key]['errors']['manual_summary']=$e->getMessage(); }
                }
            }
            echo json_encode(['status'=>'success','data'=>['stations'=>$data]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e) {
            http_response_code(422);
            echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /** POST /income/efc_conc_resumen_praxedis_guardar {year,month,values}; manually saves Praxedis report amounts. */
    public function efc_conc_resumen_praxedis_guardar(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $request=json_decode((string)file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($request)) throw new RuntimeException('Solicitud inválida.');
            $readPeriod=static function($value,string $name): int {
                if(!(is_int($value)||(is_string($value)&&preg_match('/^[0-9]{1,4}$/',$value)))) throw new RuntimeException($name.' inválido.');
                return (int)$value;
            };
            $year=$readPeriod($request['year']??null,'Año');
            $month=$readPeriod($request['month']??null,'Mes');
            $userId=(int)($_SESSION['tg_user']['Id']??0);
            if($userId<1) throw new RuntimeException('La sesión no contiene un usuario válido.');
            $saved=$this->efcConciliacion->savePraxedisManualSummary($year,$month,$request['values']??[], $userId);
            echo json_encode(['status'=>'success','data'=>$saved],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e) {
            http_response_code(422);
            echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
        }
        exit;
    }

    public function efc_conc_grupos_activos(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $station=(int)($_GET['estacion_id']??0); $year=(int)($_GET['year']??0); $month=(int)($_GET['month']??0); echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->activeGroups($station,$year,$month)]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_undo(): void {
        ob_clean(); header('Content-Type: application/json');
        try{$data=json_decode(file_get_contents('php://input'),true)?:[];$this->efcConciliacion->undo((int)($data['grupo_id']??0),(int)($_SESSION['tg_user']['Id']??0));echo json_encode(['status'=>'success']);}catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);}exit;
    }
    public function efc_conc_transitos(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=$this->efcConciliacion->activeTransits((int)($_GET['estacion_id']??0),(int)($_GET['year']??0),(int)($_GET['month']??0),(string)($_GET['empresa']??'DIAZ GAS')); echo json_encode(['status'=>'success','data'=>$data]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_transito_crear(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $ids=$this->efcConciliacion->createTransits((int)($data['station_id']??0),is_array($data['turns']??null)?$data['turns']:[],(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','ids'=>$ids]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_transito_crear_lote(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $ids=$this->efcConciliacion->createTransitsBatch(is_array($data['groups']??null)?$data['groups']:[],(string)($data['empresa']??''),(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','ids'=>$ids]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_transito_cancelar(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $reconciliations=$this->efcConciliacion->cancelTransit((int)($data['id']??0),(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','reconciliations'=>$reconciliations]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_transitos_cancelar_mes(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $result=$this->efcConciliacion->cancelTransitsForMonth((int)($data['station_id']??0),(int)($data['year']??0),(int)($data['month']??0),(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','data'=>$result]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_cierre_estado(): void { ob_clean(); header('Content-Type: application/json'); try { echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->closureState((int)($_GET['estacion_id']??0),(int)($_GET['year']??0),(int)($_GET['month']??0),strtoupper((string)($_GET['concepto']??'')))]); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_cierre_previsualizar(): void { ob_clean(); header('Content-Type: application/json'); try { $d=json_decode(file_get_contents('php://input'),true)?:[]; $pending=(int)($d['pending']??0); if($pending>0) throw new RuntimeException('No se puede cerrar: existen operaciones pendientes.'); echo json_encode(['status'=>'success','data'=>['pending'=>$pending]]); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_cierre_cerrar(): void { ob_clean(); header('Content-Type: application/json'); try { $d=json_decode(file_get_contents('php://input'),true)?:[]; echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->closePeriod($d,(int)($_SESSION['tg_user']['Id']??0))]); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_cierre_reabrir(): void { ob_clean(); header('Content-Type: application/json'); try { $d=json_decode(file_get_contents('php://input'),true)?:[]; $this->efcConciliacion->reopenPeriod((int)($d['station_id']??0),(int)($d['year']??0),(int)($d['month']??0),strtoupper((string)($d['concept']??'')),(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success']); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_cierre_etapa_estado(): void { ob_clean(); header('Content-Type: application/json'); try { echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->stageClosure((int)($_GET['estacion_id']??0),(int)($_GET['year']??0),(int)($_GET['month']??0),strtoupper((string)($_GET['concepto']??'')),strtoupper((string)($_GET['etapa']??'')))]); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_cierre_etapa_cerrar(): void { ob_clean(); header('Content-Type: application/json'); try { $d=json_decode(file_get_contents('php://input'),true)?:[]; echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->closeStage($d,(int)($_SESSION['tg_user']['Id']??0))]); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_cierre_etapa_reabrir(): void { ob_clean(); header('Content-Type: application/json'); try { $d=json_decode(file_get_contents('php://input'),true)?:[]; $this->efcConciliacion->reopenStage((int)($d['station_id']??0),(int)($d['year']??0),(int)($d['month']??0),strtoupper((string)($d['concept']??'')),strtoupper((string)($d['stage']??'')),(int)($_SESSION['tg_user']['Id']??0));echo json_encode(['status'=>'success']); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_resumen_detalle(): void { ob_clean(); header('Content-Type: application/json'); try { echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->summaryDetail((int)($_GET['estacion_id']??0),isset($_GET['year'])?(int)$_GET['year']:null,isset($_GET['month'])?(int)$_GET['month']:null,$_GET['concepto']??null)]); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }
    public function efc_conc_resumen_agrupado(): void { ob_clean(); header('Content-Type: application/json'); try { echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->summaryGrouped(isset($_GET['year'])?(int)$_GET['year']:null,isset($_GET['month'])?(int)$_GET['month']:null,isset($_GET['estacion_id'])?(int)$_GET['estacion_id']:null,$_GET['concepto']??null)]); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit; }

    /** GET /income/efc_conc_resumen_papeletas_usd?year=YYYY&month=MM&empresa=...&estacion_id=... */
    public function efc_conc_resumen_papeletas_usd(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $companyValue = $_GET['empresa'] ?? null;
            if (!is_string($companyValue) || trim($companyValue) === '') throw new RuntimeException('Empresa requerida.');
            $companyValue = strtoupper(trim($companyValue));
            if ($companyValue !== 'DIAZ GAS' && !$this->currentUserIsSuperAdmin()) throw new RuntimeException('No tienes permiso para consultar esta empresa.');
            $yearValue = $_GET['year'] ?? null; $monthValue = $_GET['month'] ?? null;
            if (!(is_string($yearValue) || is_int($yearValue)) || !preg_match('/^[0-9]{4}$/', (string)$yearValue)) throw new RuntimeException('Año inválido.');
            if (!(is_string($monthValue) || is_int($monthValue)) || !preg_match('/^(0?[1-9]|1[0-2])$/', (string)$monthValue)) throw new RuntimeException('Mes inválido.');
            $stationId = null;
            if (isset($_GET['estacion_id'])) {
                $stationValue = $_GET['estacion_id'];
                if (!(is_string($stationValue) || is_int($stationValue)) || !preg_match('/^[1-9][0-9]*$/', (string)$stationValue)) throw new RuntimeException('Estación inválida.');
                $stationId = (int)$stationValue;
            }
            $data = $this->efcConciliacion->monthlyPaperUsdByStation((int)$yearValue, (int)$monthValue, $companyValue, $stationId);
            echo json_encode(['status'=>'success','data'=>$data], JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            http_response_code(422);
            echo json_encode(['status'=>'error','message'=>$e->getMessage()], JSON_UNESCAPED_UNICODE);
        }
        exit;
    }

    /** GET /income/efc_conc_usd_globales?year=YYYY&month=MM */
    public function efc_conc_usd_globales(): void { ob_clean(); header('Content-Type: application/json; charset=utf-8'); try { $companyValue=$_GET['empresa']??'DIAZ GAS'; if(!is_scalar($companyValue)||strtoupper(trim((string)$companyValue))!=='DIAZ GAS') throw new RuntimeException('Esta conciliación global sólo está habilitada para Díaz Gas.'); echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->globalUsdDaily((int)($_GET['year']??0),(int)($_GET['month']??0))],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);} exit; }
    /** POST /income/efc_conc_usd_globales_asociar {fechas_operativas[],movimiento_id,empresa?} */
    public function efc_conc_usd_globales_asociar(): void { ob_clean(); header('Content-Type: application/json; charset=utf-8'); try { $d=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR); $companyValue=$d['empresa']??'DIAZ GAS'; $movementValue=$d['movimiento_id']??null; $dates=$d['fechas_operativas']??null; if(!is_scalar($companyValue)||strtoupper(trim((string)$companyValue))!=='DIAZ GAS') throw new RuntimeException('Esta conciliación global sólo está habilitada para Díaz Gas.'); if(!(is_int($movementValue)||(is_string($movementValue)&&preg_match('/^[1-9][0-9]*$/',$movementValue)))) throw new RuntimeException('Movimiento inválido.'); if(!is_array($dates)||!$dates||count($dates)>8) throw new RuntimeException('Seleccione hasta 8 días operativos dentro del rango del depósito.'); foreach($dates as $date) if(!is_string($date)) throw new RuntimeException('Lista de días inválida.'); $dates=array_values(array_unique($dates)); sort($dates); $id=$this->efcConciliacion->associateGlobalUsdMovement($dates[0],(int)$movementValue,$dates,(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','asignacion_id'=>$id],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);} exit; }
    /** POST /income/efc_conc_usd_globales_desasociar {asignacion_id,empresa?} */
    public function efc_conc_usd_globales_desasociar(): void { ob_clean(); header('Content-Type: application/json; charset=utf-8'); try { $d=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR); $companyValue=$d['empresa']??'DIAZ GAS'; $assignmentValue=$d['asignacion_id']??null; if(!is_scalar($companyValue)||strtoupper(trim((string)$companyValue))!=='DIAZ GAS') throw new RuntimeException('Esta conciliación global sólo está habilitada para Díaz Gas.'); if(!(is_int($assignmentValue)||(is_string($assignmentValue)&&preg_match('/^[1-9][0-9]*$/',$assignmentValue)))) throw new RuntimeException('Asignación inválida.'); $this->efcConciliacion->releaseGlobalUsdMovement((int)$assignmentValue,(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success'],JSON_UNESCAPED_UNICODE); } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);} exit; }

    /** GET /income/efc_conc_praxedis_turnos?year=YYYY&month=MM&estacion_id=40 */
    public function efc_conc_praxedis_turnos(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try { $year=(int)($_GET['year']??0); $month=(int)($_GET['month']??0); $station=(int)($_GET['estacion_id']??40); echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->praxedisTurnos($year,$month,$station)],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()],JSON_UNESCAPED_UNICODE);}
        exit;
    }

    /** POST /income/efc_conc_praxedis_importar multipart image + reviewed rows; only its hash is retained. */
    public function efc_conc_praxedis_importar(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, no-cache, must-revalidate');
        try {
            $file=$_FILES['image']??null;
            if(!is_array($file) || (int)($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file((string)($file['tmp_name']??''))) throw new RuntimeException('No se recibió correctamente la imagen.');
            $size=(int)($file['size']??0); if($size<1 || $size>10485760) throw new RuntimeException('La imagen debe pesar entre 1 byte y 10 MB.');
            if(!class_exists('finfo')) throw new RuntimeException('No se pudo validar el tipo de imagen.');
            $finfo=new finfo(FILEINFO_MIME_TYPE); $mime=(string)$finfo->file((string)$file['tmp_name']);
            if(!in_array($mime,['image/png','image/jpeg'],true)) throw new RuntimeException('Sólo se admiten imágenes PNG o JPEG.');
            $sha256=hash_file('sha256',(string)$file['tmp_name']); if(!is_string($sha256) || !preg_match('/^[a-f0-9]{64}$/',$sha256)) throw new RuntimeException('No se pudo calcular la huella de la captura.');
            $decoded=json_decode((string)($_POST['rows']??''),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($decoded) || !array_is_list($decoded)) throw new RuntimeException('La lista de turnos revisados no es válida.');
            $userName=strtoupper(trim((string)($_SESSION['tg_user']['Usuario']??$_SESSION['tg_user']['usuario']??'')));
            $result=$this->efcConciliacion->importarPraxedis($sha256,$mime,$decoded,(int)($_SESSION['tg_user']['Id']??0),$userName);
            echo json_encode(['status'=>'success','data'=>$result],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        } catch(Throwable $e){
            http_response_code(422);
            error_log('[Praxedis cut import] '.$e);
            $message=trim($e->getMessage()) ?: 'No fue posible importar los cortes.';
            $payload=json_encode(['status'=>'error','message'=>$message],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
            echo $payload!==false?$payload:'{"status":"error","message":"No fue posible importar los cortes."}';
        }
        exit;
    }
/**
     * Reportes operativos de excepción, en una fila por turno ControlGas con
     * papeleta REGIO asociada. No reutiliza summaryDetail(): ese resumen sólo
     * conoce grupos de conciliación y omitiría faltantes sin depósito.
     */
    public function efc_conc_report(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $report=strtolower(trim((string)($_GET['report'] ?? '')));
            $company=strtoupper(trim((string)($_GET['empresa'] ?? '')));
            $station=(int)($_GET['estacion_id'] ?? 0); $year=(int)($_GET['year'] ?? 0); $month=(int)($_GET['month'] ?? 0);
            $concept=strtoupper(trim((string)($_GET['concepto'] ?? ''))); $concept=$concept === '' ? null : $concept;
            $captura=strtoupper(trim((string)($_GET['captura'] ?? 'TODOS')));
            if (!in_array($report, ['faltantes','diferencias'], true)) throw new RuntimeException('Tipo de reporte inválido.');
            if (!in_array($captura, ['TODOS','CAPTURADOS','NO_CAPTURADOS','NO_APLICA'], true)) throw new RuntimeException('Filtro de captura inválido.');
            if (!in_array($company, ['DIAZ GAS','FORANEAS','GASOMEX'], true)) throw new RuntimeException('Empresa inválida.');
            $companyStations=EfcConciliacionModel::stationIds($company);
            if ($year < 2020 || $month < 1 || $month > 12 || ($station && !in_array($station, $companyStations, true))) throw new RuntimeException('Periodo o estación fuera del alcance de la empresa.');
            if ($concept !== null && !in_array($concept, ['MN','MORRALLA','USD','MN_MORRALLA'], true)) throw new RuntimeException('Concepto inválido.');
            // estacion_id=0 significa todas las estaciones de la empresa.
            $reportStations=$station ? [$station] : $companyStations;
            $rows=[];
            foreach($reportStations as $reportStation){
                $source=$this->efcConcReportControlGas($reportStation,$year,$month);
                $source=$this->efcConciliacion->applyAcceptedCutAmounts($reportStation,$source);
                $rows=array_merge($rows,$this->efcConciliacion->reportRows($reportStation,$year,$month,$concept,$source));
            }
            $mostrarTodos=filter_var($_GET['mostrar_todos'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $mostrarSinPapeleta=filter_var($_GET['mostrar_sin_papeleta'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if ($report === 'faltantes') {
                // El modo normal incluye faltantes y sobrantes que rebasen $10;
                // “Mostrar todos” incluye cualquier diferencia distinta de cero.
                $rows=array_values(array_filter($rows, static fn(array $row): bool => !empty($row['sin_papeleta']) ? $mostrarSinPapeleta : ($mostrarTodos ? abs((float)$row['diferencia_controlgas_regio']) > 0.004 : abs((float)$row['diferencia_controlgas_regio']) > 10.00)));
            } else {
                $rows=array_values(array_filter($rows, static fn(array $row): bool => empty($row['sin_papeleta']) && $row['grupo_id'] !== null && (float)$row['total_banorte'] > 0 && abs((float)$row['diferencia_regio_banco']) > 0.004));
            }
            if($captura!=='TODOS') {
                $captureStates=['CAPTURADOS'=>'CAPTURADO','NO_CAPTURADOS'=>'NO_CAPTURADO','NO_APLICA'=>'NO_APLICA'];
                $targetCaptureState=$captureStates[$captura];
                $rows=array_values(array_filter($rows,static fn(array $row): bool => $row['estado_captura']===$targetCaptureState));
            }
            echo json_encode(['status'=>'success','data'=>$rows]);
        } catch(Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); }
        exit;
    }

    /** POST /income/efc_conc_diferencia_captura */
    public function efc_conc_diferencia_captura(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $data=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($data)) throw new RuntimeException('Solicitud inválida.');
            $station=(int)($data['estacion_id']??0); $date=(string)($data['fecha']??''); $turn=trim((string)($data['turno']??'')); $concept=strtoupper(trim((string)($data['concepto']??'')));
            if(array_key_exists('estado',$data)) {
                $state=strtoupper(trim((string)$data['estado']));
                if(!in_array($state,['CAPTURADO','NO_CAPTURADO','NO_APLICA'],true)) throw new RuntimeException('Estado de captura inválido.');
            } else {
                if(!array_key_exists('capturado',$data) || !in_array($data['capturado'],[true,false,0,1,'0','1'],true)) throw new RuntimeException('El estado de captura debe ser booleano.');
                $state=filter_var($data['capturado'],FILTER_VALIDATE_BOOLEAN)?'CAPTURADO':'NO_CAPTURADO';
            }
            $company=EfcConciliacionModel::stationCompany($station);
            if($company===null || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$date) || !in_array($concept,['MN','MORRALLA','USD'],true) || $turn==='') throw new RuntimeException('Clave de diferencia inválida.');
            $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if(!$parsed || $parsed->format('Y-m-d')!==$date) throw new RuntimeException('Fecha operativa inválida.');
            $year=(int)$parsed->format('Y'); $month=(int)$parsed->format('m');
            if($year<2020) throw new RuntimeException('Fecha operativa fuera de rango.');
            $source=$this->efcConcReportControlGas($station,$year,$month);
            $source=$this->efcConciliacion->applyAcceptedCutAmounts($station,$source);
            $rows=$this->efcConciliacion->reportRows($station,$year,$month,$concept,$source);
            $exists=false; foreach($rows as $row) if($row['fecha']===$date && $row['turno']===$turn && $row['concepto']===$concept) {$exists=true;break;}
            if(!$exists) throw new RuntimeException('La diferencia no existe en el reporte operativo.');
            $this->efcConciliacion->setDifferenceCaptured($station,$date,$turn,$concept,$state,(int)($_SESSION['tg_user']['Id']??0));
            echo json_encode(['status'=>'success','estado_captura'=>$state,'capturado'=>$state==='CAPTURADO'?1:0,'no_aplica'=>$state==='NO_APLICA'?1:0]);
        } catch(Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); }
        exit;
    }

    /** POST /income/efc_conc_diferencia_grupo: persist selected report rows as one auditable group. */
    public function efc_conc_diferencia_grupo(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $data=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new RuntimeException('Solicitud inválida.');
            $station=(int)($data['estacion_id']??0);$year=(int)($data['year']??0);$month=(int)($data['month']??0);$concept=strtoupper(trim((string)($data['concepto']??'')));$members=$data['miembros']??[];$color=(string)($data['color']??'');
            if(!is_array($members)||count($members)<2||count($members)>100)throw new RuntimeException('Selecciona de 2 a 100 diferencias.');
            $company=EfcConciliacionModel::stationCompany($station);if($company===null||$year<2020||$month<1||$month>12||($concept!==''&&!in_array($concept,['MN','MORRALLA','USD'],true)))throw new RuntimeException('Estación, concepto o periodo inválido.');
            $source=$this->efcConcReportControlGas($station,$year,$month);$source=$this->efcConciliacion->applyAcceptedCutAmounts($station,$source);$rows=$this->efcConciliacion->reportRows($station,$year,$month,$concept?:null,$source);$lookup=[];foreach($rows as $row)$lookup[$row['fecha'].'|'.$row['turno'].'|'.$row['concepto']]=$row;
            $validated=[];$seen=[];foreach($members as $m){if(!is_array($m))throw new RuntimeException('Una diferencia seleccionada no es válida.');$date=(string)($m['fecha']??'');$turn=trim((string)($m['turno']??''));$c=strtoupper(trim((string)($m['concepto']??'')));$key=$date.'|'.$turn.'|'.$c;$row=$lookup[$key]??null;if(!in_array($c,['MN','MORRALLA','USD'],true)||isset($seen[$key])||!$row||$row['transito']||$row['diferencia_controlgas_regio']===null||abs((float)$row['diferencia_controlgas_regio'])<0.005||$row['grupo_faltantes_id'])throw new RuntimeException('Una diferencia seleccionada ya no está disponible.');$seen[$key]=true;$validated[]=['fecha'=>$date,'turno'=>$turn,'concepto'=>$c,'diferencia'=>(float)$row['diferencia_controlgas_regio']];}
            $id=$this->efcConciliacion->groupReportDifferences($station,$validated,$color,(int)($_SESSION['tg_user']['Id']??0));echo json_encode(['status'=>'success','grupo_id'=>$id,'diferencia'=>array_sum(array_column($validated,'diferencia'))]);
        }catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);}exit;
    }

    /** POST /income/efc_conc_diferencia_desagrupar */
    public function efc_conc_diferencia_desagrupar(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $data=json_decode(file_get_contents('php://input'),true,512,JSON_THROW_ON_ERROR);
            if(!is_array($data))throw new RuntimeException('Solicitud inválida.');
            $station=(int)($data['estacion_id']??0);$year=(int)($data['year']??0);$month=(int)($data['month']??0);$groupId=(int)($data['grupo_id']??0);
            if(EfcConciliacionModel::stationCompany($station)===null||$year<2020||$month<1||$month>12||$groupId<1)throw new RuntimeException('Estación, periodo o grupo inválido.');
            $this->efcConciliacion->ungroupReportDifferences($station,$year,$month,$groupId);
            echo json_encode(['status'=>'success','grupo_id'=>$groupId]);
        }catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);}exit;
    }

    /** Fuente CG usada también por la consola triple; sólo lectura. */
    private function efcConcReportControlGas(int $station, int $year, int $month): array {
        if($station===40) return $this->efcConciliacion->praxedisTurnos($year,$month,40);
        $first=sprintf('%04d%02d01',$year,$month); $last=sprintf('%04d%02d%02d',$year,$month,cal_days_in_month(CAL_GREGORIAN,$month,$year));
        $payload=json_encode(['Datos'=>['FechaInicial'=>$first,'FechaFinal'=>$last,'Gasolinera'=>$station]], JSON_THROW_ON_ERROR);
        $url='http://201.174.170.236:99/api/Depositos/GetDepositosEstacion';
        if (function_exists('curl_init')) {
            $handle=curl_init($url);
            curl_setopt_array($handle,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>$payload,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_RETURNTRANSFER=>true,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>20]);
            $body=curl_exec($handle); $status=(int)curl_getinfo($handle,CURLINFO_RESPONSE_CODE); $error=curl_error($handle); curl_close($handle);
            if ($body === false || $status < 200 || $status >= 300) throw new RuntimeException('ControlGas no respondió'.($error ? ': '.$error : '.'));
        } else {
            $context=stream_context_create(['http'=>['method'=>'POST','header'=>"Content-Type: application/json\r\n",'content'=>$payload,'timeout'=>20,'ignore_errors'=>true]]);
            $body=@file_get_contents($url,false,$context);
            if ($body === false) throw new RuntimeException('ControlGas no respondió.');
        }
        $response=json_decode($body,true);
        if (!is_array($response) || (!(bool)($response['exito'] ?? false) && (int)($response['codigo'] ?? -1) !== 0)) throw new RuntimeException((string)($response['mensaje'] ?? 'ControlGas devolvió una respuesta inválida.'));
        return is_array($response['respuesta'] ?? null) ? $response['respuesta'] : [];
    }
    public function efc_conc_export_resumen(): void {
        $this->efcConcExportExcel('resumen');
    }
    public function efc_conc_export_diferencias(): void {
        $this->efcConcExportExcel('diferencias');
    }
    private function efcConcExportExcel(string $tipo): void {
        ob_clean();
        try {
            $year=(int)($_GET['year']??date('Y')); $month=(int)($_GET['month']??date('m'));
            $station=(int)($_GET['estacion_id']??0); $concept=$_GET['concepto']??null;
            $book=new \PhpOffice\PhpSpreadsheet\Spreadsheet(); $sheet=$book->getActiveSheet();
            if($tipo==='resumen'){
                $rows=$this->efcConciliacion->summaryGrouped($year,$month,$station,$concept);
                $sheet->setTitle('Resumen general');
                $headers=['Mes','Estación','Concepto','ControlGas','Banco','REGIO real','Diferencia','Tránsito','Operaciones','Estado','Fecha cierre'];
                $sheet->fromArray($headers,null,'A1');
                foreach($rows as $i=>$r){$n=$i+2;$sheet->fromArray([$r['mes'],$r['estacion_id'],$r['concepto'],$r['total_controlgas'],$r['total_banco'],$r['total_regio_real'],$r['total_diferencia'],$r['total_transito'],$r['operaciones'],$r['estado'],$r['cerrado_en']],null,'A'.$n);}
                $last='K'; $name='Resumen_General_Efectivo_'.$year.'_'.$month.'.xlsx';
            }else{
                $rows=$this->efcConciliacion->summaryDetail($station,$year,$month,$concept); $rows=array_values(array_filter($rows,static fn($r)=>(float)($r['diferencia']??0)!=0.0));
                $sheet->setTitle('Diferencias');
                $headers=['Fecha','Estación','Turno','Concepto','Estado','ControlGas','Depósito','Referencia','Diferencia','REGIO declarado','REGIO real','REGIO USD','USD en MXN'];
                $sheet->fromArray($headers,null,'A1');
                foreach($rows as $i=>$r){$n=$i+2;$sheet->fromArray([$r['fecha'],$r['estacion_nombre']??$r['estacion_id'],$r['turno'],$r['concepto'],$r['estado']??$r['tipo'],$r['total_controlgas'],$r['total_banorte'],$r['referencia'],$r['diferencia'],$r['regio_declarado'],$r['regio_real'],$r['regio_usd'],$r['regio_usd_mxn']],null,'A'.$n);}
                $last='M'; $name='Detalle_Diferencias_Efectivo_'.$year.'_'.$month.'.xlsx';
            }
            $sheet->getStyle('A1:'.$last.'1')->getFont()->setBold(true);
            foreach(range('A',$last) as $col){$sheet->getColumnDimension($col)->setAutoSize(true);}
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$name.'"'); header('Cache-Control: max-age=0');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save('php://output');
        } catch(Throwable $e) { http_response_code(500); echo 'Error generando Excel: '.$e->getMessage(); }
        exit;
    }
    public function efc_conc_reclasificaciones(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $station=(int)($_GET['estacion_id']??0); $year=(int)($_GET['year']??0); $month=(int)($_GET['month']??0); if(!$station||$year<2020||$month<1||$month>12) throw new RuntimeException('Periodo o estacion invalidos.'); echo json_encode(['status'=>'success','data'=>$this->efcConciliacion->activeReclassifications($station,$year,$month)]); }
        catch(Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); } exit;
    }
    public function efc_conc_reclasificar(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $id=$this->efcConciliacion->reclassify($data,(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','id'=>$id]); }
        catch(Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); } exit;
    }
    public function efc_conc_revertir_reclasificacion(): void {
        ob_clean(); header('Content-Type: application/json');
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $this->efcConciliacion->reverseReclassification((int)($data['reclasificacion_id']??0),(string)($data['modo']??''),(string)($data['concepto']??''),(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success']); }
        catch(Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); } exit;
    }

    /** Evidencia REGIO: sólo lectura, no altera la conciliación. */
    public function efc_conc_analiticos_evidencia(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $station = (int)($_GET['estacion_id'] ?? 0);
            $date = (string)($_GET['fecha'] ?? '');
            $cg = isset($_GET['importe_cg']) && $_GET['importe_cg'] !== '' ? (float)$_GET['importe_cg'] : null;
            $bank = isset($_GET['importe_banco']) && $_GET['importe_banco'] !== '' ? (float)$_GET['importe_banco'] : null;
            echo json_encode(['status'=>'success','data'=>$this->efcAnaliticos->evidence($station,$date,$cg,$bank)]);
        } catch (Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); }
        exit;
    }

    public function efc_conc_analiticos_periodo(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $station=(int)($_GET['estacion_id']??0); $year=(int)($_GET['year']??0); $month=(int)($_GET['month']??0);
            $data=[]; $stations=$station>0?[$station]:EfcConciliacionModel::stationIds('DIAZ GAS');
            foreach($stations as $id) foreach($this->efcAnaliticos->period($id,$year,$month) as $row){$row['station_id']=$id;$data[]=$row;}
            echo json_encode(['status'=>'success','data'=>$data]);
        }
        catch (Throwable $e) { http_response_code(422); echo json_encode(['status'=>'error','message'=>$e->getMessage()]); }
        exit;
    }

    public function efc_conc_analiticos_bandeja(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try {
            $station=(int)($_GET['estacion_id']??0); $year=(int)($_GET['year']??0); $month=(int)($_GET['month']??0);
            $company=strtoupper(trim((string)($_GET['empresa']??($station>0?(EfcConciliacionModel::stationCompany($station)??'DIAZ GAS'):'DIAZ GAS'))));
            if(!in_array($company,['DIAZ GAS','FORANEAS','GASOMEX'],true)) throw new RuntimeException('Empresa inválida.');
            if($station>0 && EfcConciliacionModel::stationCompany($station)!==$company) throw new RuntimeException('Estación fuera de la empresa seleccionada.');
            $result=['papers'=>[],'links'=>[],'_timings_ms'=>[]]; $stations=$station>0?[$station]:EfcConciliacionModel::stationIds($company);
            foreach($stations as $id){$part=$this->efcAnaliticos->workspace($id,$year,$month,$company);$result['_timings_ms'][$id]=$part['_timings_ms']??[];foreach($part['papers'] as &$row)$row['station_id']=$id;unset($row);foreach($part['links'] as &$row)$row['station_id']=$id;unset($row);$result['papers']=array_merge($result['papers'],$part['papers']);$result['links']=array_merge($result['links'],$part['links']);}
            echo json_encode(['status'=>'success','data'=>$result]);
        }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    /** Tipo de cambio histórico, por inicio de turno; sólo lectura de SG12. */
    public function efc_conc_tipo_cambio_turnos(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try { echo json_encode(['status'=>'success','data'=>$this->efcAnaliticos->exchangeRatesForTurns((int)($_GET['estacion_id']??0),(int)($_GET['year']??0),(int)($_GET['month']??0))]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    /** Papeletas REGIO para corrección trazable de fecha. */
    public function efc_conc_analiticos_papeletas(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try { echo json_encode(['status'=>'success','data'=>$this->efcAnaliticos->papersForManagement((int)($_GET['estacion_id']??0),(int)($_GET['year']??0),(int)($_GET['month']??0),strtoupper(trim((string)($_GET['empresa']??'DIAZ GAS'))))]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_crear(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        if (!$this->papeletasCsrfValido()) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Token CSRF inválido.']); exit; }
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $id=$this->efcAnaliticos->createManagedPaper($data,(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success','id'=>$id]); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_editar(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        if (!$this->papeletasCsrfValido()) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Token CSRF inválido.']); exit; }
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $this->efcAnaliticos->updateManagedPaper((int)($data['id']??0),$data,(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success']); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_eliminar(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        if (!$this->papeletasCsrfValido()) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Token CSRF inválido.']); exit; }
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $audit=$this->efcAnaliticos->deleteManagedPaper((int)($data['id']??0),(int)($_SESSION['tg_user']['Id']??0)); echo json_encode(['status'=>'success']+$audit); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_etiqueta(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        if (!$this->papeletasCsrfValido()) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Token CSRF inválido.']); exit; }
        try { $data=json_decode(file_get_contents('php://input'),true)?:[]; $this->efcAnaliticos->savePaperLabel((int)($data['id']??0),(int)($data['station_id']??0),(string)($data['description']??''),(string)($data['color']??'')); echo json_encode(['status'=>'success']); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }
    public function efc_conc_analiticos_historial(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try { echo json_encode(['status'=>'success']+$this->efcAnaliticos->managedPaperHistory((int)($_GET['id']??0))); }
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    private function papeletasCsrfValido(): bool {
        $expected=$_SESSION['tableros_csrf']??''; $provided=$_SERVER['HTTP_X_CSRF_TOKEN']??'';
        return is_string($expected) && $expected!=='' && is_string($provided) && $provided!=='' && hash_equals($expected,$provided);
    }

    /** Corrige/restaura la fecha efectiva, sin tocar el Excel ni la papeleta fuente. */
    public function efc_conc_analiticos_corregir_fecha(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        if (!$this->papeletasCsrfValido()) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Token CSRF inválido.']); exit; }
        try {
            $data=json_decode(file_get_contents('php://input'),true)?:[];
            $ids=$data['papeleta_ids']??[];
            if(!is_array($ids)) $ids=[$ids];
            $restore=(bool)($data['restaurar']??false);
            $count=$this->efcAnaliticos->correctDates($ids,$restore?null:((string)($data['fecha']??'')),(int)($_SESSION['tg_user']['Id']??0));
            echo json_encode(['status'=>'success','count'=>$count]);
        } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    /** Corrige/restaura la estación efectiva sin alterar el Excel importado. */
    public function efc_conc_analiticos_corregir_estacion(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        if (!$this->papeletasCsrfValido()) { http_response_code(403); echo json_encode(['status'=>'error','message'=>'Token CSRF inválido.']); exit; }
        try {
            $data=json_decode(file_get_contents('php://input'),true)?:[];
            $ids=$data['papeleta_ids']??[];
            if(!is_array($ids)) $ids=[$ids];
            $restore=(bool)($data['restaurar']??false);
            $stationId=$restore?null:(int)($data['estacion_id']??0);
            if (!$restore && $stationId<1) throw new RuntimeException('Seleccione una estación.');
            $count=$this->efcAnaliticos->correctStations($ids,$stationId,(int)($_SESSION['tg_user']['Id']??0));
            echo json_encode(['status'=>'success','count'=>$count]);
        } catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_vincular(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try{$this->efcAnaliticos->link(json_decode(file_get_contents('php://input'),true)?:[],(int)($_SESSION['tg_user']['Id']??0));echo json_encode(['status'=>'success']);}
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_vincular_segunda(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try{$this->efcAnaliticos->linkSecond(json_decode(file_get_contents('php://input'),true)?:[],(int)($_SESSION['tg_user']['Id']??0));echo json_encode(['status'=>'success']);}
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_desvincular(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try{$data=json_decode(file_get_contents('php://input'),true)?:[];$this->efcAnaliticos->unlink((int)($data['id']??0),(string)($data['scope']??'all'));echo json_encode(['status'=>'success']);}
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    public function efc_conc_analiticos_intercambiar(): void {
        ob_clean(); header('Content-Type: application/json; charset=utf-8');
        try{$data=json_decode(file_get_contents('php://input'),true)?:[];$this->efcAnaliticos->swapLinks((int)($data['first_id']??0),(int)($data['second_id']??0),(int)($_SESSION['tg_user']['Id']??0));echo json_encode(['status'=>'success']);}
        catch(Throwable $e){http_response_code(422);echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    /** Descarga el adjunto original sin reescribir ni regenerar el Excel. */
    public function efc_conc_analiticos_archivo(): void {
        try {
            $file=$this->efcAnaliticos->originalFile((int)($_GET['id']??0));
            while (ob_get_level() > 0) { ob_end_clean(); }
            $name=preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)$file['nombre_archivo']);
            header('Content-Type: '.($file['mime_type'] ?: 'application/octet-stream'));
            header('Content-Length: '.strlen($file['archivo']));
            header('Content-Disposition: attachment; filename="'.$name.'"');
            header('X-Content-Type-Options: nosniff');
            echo $file['archivo'];
        } catch (Throwable $e) {
            http_response_code(404);
            echo 'Archivo no disponible.';
        }
        exit;
    }

    /**
     * Depósitos de efectivo configurados para Conciliación de efectivo.
     * Sólo consulta movimientos ya importados; no modifica Tesorería ni grupos V3.
     */
    public function get_cash_banorte_deposits(): void {
        ob_clean();
        header('Content-Type: application/json');

        $year       = (int)($_GET['year'] ?? date('Y'));
        $month      = (int)($_GET['month'] ?? date('m'));
        $estacionId = (int)($_GET['estacion_id'] ?? 0);
        $todasEstaciones = ($_GET['all'] ?? '') === '1';
        // Compatibility: reconciliation consumers keep the historical cash
        // description filter unless they explicitly request all bank credits.
        $includeNonCash = ($_GET['include_non_cash'] ?? '') === '1';
        $filtrarEmpresaValor = $_GET['filtrar_empresa'] ?? null;
        if ($filtrarEmpresaValor !== null
            && (!is_scalar($filtrarEmpresaValor) || !in_array((string)$filtrarEmpresaValor, ['0', '1'], true))) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetro filtrar_empresa inválido']);
            exit;
        }
        $filtrarEmpresa = $filtrarEmpresaValor === '1';
        $empresaPresente = array_key_exists('empresa', $_GET);
        if ($filtrarEmpresa && $empresaPresente && !is_scalar($_GET['empresa'])) {
            echo json_encode(['status' => 'error', 'message' => 'Empresa inválida']);
            exit;
        }
        $empresaSolicitada = $empresaPresente ? strtoupper(trim((string)$_GET['empresa'])) : null;
        $empresa = EfcConciliacionModel::normalizeCompany($empresaSolicitada ?? 'DIAZ GAS');
        $filtrarPorEmpresa = $filtrarEmpresa && $empresaPresente && $empresaSolicitada !== 'TODAS';
        $sinEmpresaSolicitada = $empresaSolicitada === 'SIN_EMPRESA';
        if ($filtrarPorEmpresa && !in_array($empresaSolicitada, ['DIAZ GAS', 'FORANEAS', 'GASOMEX', 'SIN_EMPRESA'], true)) {
            echo json_encode(['status' => 'error', 'message' => 'Empresa inválida']);
            exit;
        }
        if ($year < 2020 || $month < 1 || $month > 12 || (!$todasEstaciones && !$estacionId)) {
            echo json_encode(['status' => 'error', 'message' => 'Periodo o estación inválidos']);
            exit;
        }
        if ($filtrarPorEmpresa && !$sinEmpresaSolicitada && !$todasEstaciones
            && EfcConciliacionModel::stationCompany($estacionId) !== $empresa) {
            echo json_encode(['status' => 'error', 'message' => 'Estación fuera de la empresa seleccionada']);
            exit;
        }
        $periodStart = sprintf('%04d-%02d-01', $year, $month);
        $periodEnd = (new DateTimeImmutable($periodStart))->modify('+1 month')->format('Y-m-d');

        $normalizarCodigo = static function ($valor): string {
            $digitos = preg_replace('/\D+/', '', (string)$valor);
            return ltrim($digitos, '0') ?: '0';
        };
        $normalizarNombre = static function ($valor): string {
            $nombre = strtr((string)$valor, ['á'=>'a', 'é'=>'e', 'í'=>'i', 'ó'=>'o', 'ú'=>'u', 'ü'=>'u', 'ñ'=>'n', 'Á'=>'A', 'É'=>'E', 'Í'=>'I', 'Ó'=>'O', 'Ú'=>'U', 'Ü'=>'U', 'Ñ'=>'N']);
            return preg_replace('/[^A-Z0-9]+/', ' ', trim(strtoupper($nombre)));
        };

        try {
            $conn = $this->v3_conn();

            // Estaciones.Estacion conserva el identificador operativo que los
            // bancos escriben en la descripción detallada (por ejemplo E04188 → 4188).
            $stmtEstaciones = $conn->query(
                "SELECT DISTINCT E.Codigo, E.Nombre,
                        E.Estacion AS codigo_banco
                 FROM [TG].[dbo].[Estaciones] E
                 WHERE E.Codigo<>0"
            );
            $catalogo = [];
            $catalogoPorNombre = [];
            $codigo1000Rows = [];
            while ($est = $stmtEstaciones->fetch(PDO::FETCH_ASSOC)) {
                if (strcasecmp(trim((string)$est['Nombre']), 'NO FUNCIONA') === 0) continue;
                $codigo = $normalizarCodigo($est['codigo_banco']);
                if ($codigo === '1000') $codigo1000Rows[] = (int)$est['Codigo'];
                if ($codigo !== '0') {
                    $catalogo[$codigo] = [
                        'station_id' => (int)$est['Codigo'],
                        'station'    => trim((string)$est['Nombre']),
                    ];
                }
                $catalogoPorNombre[] = [
                    'station_id' => (int)$est['Codigo'],
                    'station' => trim((string)$est['Nombre']),
                    'normalized' => $normalizarNombre($est['Nombre']),
                ];
            }
            $catalogoPorId = [];
            foreach ($catalogoPorNombre as $estacionCatalogo) {
                $catalogoPorId[(int)$estacionCatalogo['station_id']] = [
                    'station_id' => (int)$estacionCatalogo['station_id'],
                    'station' => $estacionCatalogo['station'],
                ];
            }
            $hermanosRows = [];
            foreach ($catalogoPorNombre as $estacionCatalogo) {
                $nombreSinPrefijo = preg_replace('/^\d+\s+/', '', trim($estacionCatalogo['normalized']));
                if ($nombreSinPrefijo === 'HERMANOS ESCOBAR') $hermanosRows[] = $estacionCatalogo;
            }
            $hermanosEscobarAlias = count($hermanosRows) === 1 ? [
                'station_id' => $hermanosRows[0]['station_id'],
                'station' => $hermanosRows[0]['station'],
            ] : null;
            $codigo1000Conflicto = $hermanosEscobarAlias !== null
                && count(array_filter($codigo1000Rows, static fn($stationId) => $stationId !== $hermanosEscobarAlias['station_id'])) > 0;
            if ($hermanosEscobarAlias !== null && !isset($catalogo['1000'])) {
                $catalogo['1000'] = $hermanosEscobarAlias;
            }
            $correcciones = [];
            $stmtCorrecciones = $conn->query("SELECT C.movimiento_bancario_id, C.estacion_id, E.Nombre,
                    COALESCE(U.Nombre, U.Usuario) AS usuario_correccion,
                    COALESCE(C.actualizado_en, C.creado_en) AS fecha_correccion
                FROM dbo.efc_conc_correcciones_banco C
                JOIN TG.dbo.Estaciones E ON E.Codigo=C.estacion_id
                LEFT JOIN TG.dbo.Usuario U ON U.Id=COALESCE(C.actualizado_por, C.creado_por)");
            while ($correccion = $stmtCorrecciones->fetch(PDO::FETCH_ASSOC)) $correcciones[(int)$correccion['movimiento_bancario_id']] = ['station_id'=>(int)$correccion['estacion_id'],'station'=>trim($correccion['Nombre']),'corrected_by'=>trim((string)($correccion['usuario_correccion'] ?? '')),'corrected_at'=>$correccion['fecha_correccion'] ? date('Y-m-d H:i:s', strtotime((string)$correccion['fecha_correccion'])) : null];

            // La empresa seleccionada sólo filtra el resultado final; no
            // restringe las cuentas, porque el banco puede recibir un depósito
            // de otra empresa en una cuenta distinta.
            $suffixes = EfcConciliacionModel::allAccountSuffixes();
            $accountWhere = implode(' OR ', array_fill(0, count($suffixes), "RIGHT(UPPER(REPLACE(REPLACE(ISNULL(M.cuenta,''), '-', ''), ' ', '')), LEN(?)) = ?"));
            $stmt = $conn->prepare(
                "SELECT M.id, M.secuencia, M.fecha, M.banco, M.cuenta, M.referencia, M.sucursal, M.descripcion, M.concepto, M.descripcion_larga, M.abono, ISNULL(OG.capturado, 0) AS one_goal, CASE WHEN EXISTS (SELECT 1 FROM [TG].[dbo].[efc_conc_partidas] CP JOIN [TG].[dbo].[efc_conc_grupos] CG ON CG.id=CP.grupo_id WHERE CP.movimiento_bancario_id=M.id AND CP.origen='BANCO' AND CP.activo=1 AND CG.estado='ACTIVA') THEN 1 ELSE 0 END AS reconciled, ACTIVE_GROUP.station_id AS active_station_id, ACTIVE_GROUP.station_count AS active_station_count, CG_MATCH.controlgas_matches
                 FROM [TG].[dbo].[movimientos_bancarios] M
                 LEFT JOIN [TG].[dbo].[efc_conc_one_goal_movimientos] OG ON OG.movimiento_bancario_id=M.id
                 OUTER APPLY (
                     SELECT MIN(G.estacion_id) AS station_id, COUNT(DISTINCT G.estacion_id) AS station_count
                     FROM [TG].[dbo].[efc_conc_partidas] B
                     JOIN [TG].[dbo].[efc_conc_grupos] G ON G.id=B.grupo_id AND G.estado='ACTIVA'
                     WHERE B.movimiento_bancario_id=M.id AND B.origen='BANCO' AND B.activo=1
                 ) ACTIVE_GROUP
                 OUTER APPLY (
                     SELECT STRING_AGG(CONVERT(VARCHAR(10), X.fecha_operacion, 23) + '|' + COALESCE(X.turno, ''), ';') AS controlgas_matches
                     FROM (
                         SELECT DISTINCT C.fecha_operacion, C.turno
                         FROM [TG].[dbo].[efc_conc_partidas] B
                         JOIN [TG].[dbo].[efc_conc_grupos] G ON G.id=B.grupo_id AND G.estado='ACTIVA'
                         JOIN [TG].[dbo].[efc_conc_partidas] C ON C.grupo_id=G.id AND C.origen='CG' AND C.activo=1
                         WHERE B.movimiento_bancario_id=M.id AND B.origen='BANCO' AND B.activo=1
                     ) X
                 ) CG_MATCH
                 WHERE M.abono > 0
                   AND M.fecha >= ? AND M.fecha < ?
                   " . ($includeNonCash ? "AND 1=1" : "AND (
                       -- Banorte, Bankaool y Santander no nombran el mismo movimiento
                       -- de efectivo igual. Sólo se admiten las descripciones operativas
                       -- verificadas; se mantienen fuera SPEI, traspasos y otros abonos.
                       UPPER(ISNULL(M.descripcion,'')) LIKE '%DEPOSITO EN EFECTIVO%'
                       OR UPPER(ISNULL(M.descripcion_larga,'')) LIKE '%DEPOSITO EN EFECTIVO%'
                       OR UPPER(ISNULL(M.descripcion,'')) LIKE '%DEPOSITO EFECTIVO%'
                       OR UPPER(ISNULL(M.descripcion_larga,'')) LIKE '%DEPOSITO EFECTIVO%'
                       OR UPPER(ISNULL(M.descripcion,'')) LIKE '%DEP EN EFECTIV%'
                       OR UPPER(ISNULL(M.descripcion_larga,'')) LIKE '%DEP EN EFECTIV%'
                       OR UPPER(ISNULL(M.descripcion,'')) LIKE '%DEPOSITO VTAS%'
                       OR UPPER(ISNULL(M.descripcion_larga,'')) LIKE '%DEPOSITO VTAS%'
                   )") . "
                   AND ($accountWhere)
                 ORDER BY M.fecha, M.id"
            );
            $params = [$periodStart, $periodEnd];
            foreach ($suffixes as $suffix) { $params[] = $suffix; $params[] = $suffix; }
            $stmt->execute($params);

            $movimientos = [];
            while ($mov = $stmt->fetch(PDO::FETCH_ASSOC)) {
                $texto = implode(' ', [
                    (string)($mov['descripcion_larga'] ?? ''), (string)($mov['descripcion'] ?? ''),
                    (string)($mov['concepto'] ?? ''), (string)($mov['referencia'] ?? ''),
                ]);
                $referencia1000Exacta = preg_match('/^1000(?:\.0+)?$/', trim((string)($mov['referencia'] ?? ''))) === 1;
                $token1000Completo = $referencia1000Exacta || preg_match('/(?<![A-Z0-9])0+1000(?![A-Z0-9])/i', $texto) === 1;
                $alias1000Conflictivo = $token1000Completo
                    && ($hermanosEscobarAlias === null || $codigo1000Conflicto);
                preg_match_all('/\d+/', $texto, $coincidencias);
                $codigos = [];
                foreach ($coincidencias[0] as $crudo) {
                    $codigo = $normalizarCodigo($crudo);
                    if ($codigo === '1000' && $hermanosEscobarAlias !== null && !$token1000Completo) continue;
                    if ($codigo === '1000' && $alias1000Conflictivo) continue;
                    if (isset($catalogo[$codigo])) $codigos[$codigo] = true;
                }

                $codigos = array_keys($codigos);
                $estacionPorReferencia = count($codigos) === 1 ? $catalogo[$codigos[0]] : null;

                // Santander/Bankaool normalmente no ponen el código operativo
                // de la estación en la leyenda. La cuenta configurada identifica
                // de forma directa las que son exclusivas; las compartidas siguen
                // requiriendo código/revisión, nunca se asignan al azar.
                $candidatasCuenta = [];
                foreach (EfcConciliacionModel::accountStationNamesAll($mov['cuenta'] ?? '') as $nombreCuenta) {
                    $buscado = $normalizarNombre($nombreCuenta);
                    foreach ($catalogoPorNombre as $estacionCatalogo) {
                        if (str_contains($estacionCatalogo['normalized'], $buscado)) {
                            $candidatasCuenta[$estacionCatalogo['station_id']] = [
                                'station_id' => $estacionCatalogo['station_id'],
                                'station' => $estacionCatalogo['station'],
                            ];
                        }
                    }
                }
                $estacionPorCuenta = count($candidatasCuenta) === 1 ? reset($candidatasCuenta) : null;
                // Varias cuentas son compartidas, pero Banorte sí incluye a veces
                // el nombre de la estación en su leyenda (ej. PUERTECITO o
                // JESUSMARIA). Esa pista explícita es más precisa que la cuenta.
                $textoNormalizado = $normalizarNombre($texto);
                $candidatasTexto = [];
                foreach ($catalogoPorNombre as $estacionCatalogo) {
                    $nombreEstacion = trim((string)$estacionCatalogo['normalized']);
                    // El catálogo suele anteponer el número comercial ("35
                    // Puertecito"), que no viene en la leyenda del banco.
                    $nombreSinPrefijo = preg_replace('/^\d+\s+/', '', $nombreEstacion);
                    if ($nombreSinPrefijo !== '' && str_contains($textoNormalizado, $nombreSinPrefijo)) {
                        $candidatasTexto[$estacionCatalogo['station_id']] = [
                            'station_id' => $estacionCatalogo['station_id'],
                            'station' => $estacionCatalogo['station'],
                        ];
                    }
                }
                $estacionPorTexto = count($candidatasTexto) === 1 ? reset($candidatasTexto) : null;
                $conflictoAliasHermanos = $token1000Completo
                    && ($alias1000Conflictivo || $hermanosEscobarAlias === null
                        || count(array_filter($codigos, static fn($codigo) => $catalogo[$codigo]['station_id'] !== $hermanosEscobarAlias['station_id'])) > 0
                        || count(array_filter($candidatasTexto, static fn($estacion) => $estacion['station_id'] !== $hermanosEscobarAlias['station_id'])) > 0);
                $cuentaDigitos = preg_replace('/\D+/', '', (string)($mov['cuenta'] ?? ''));
                $conceptoVacio = trim((string)($mov['concepto'] ?? '')) === '';
                $descripcionPraxedis = stripos((string)($mov['descripcion'] ?? ''), 'DEP EN EFECTIV') !== false
                    || stripos((string)($mov['descripcion_larga'] ?? ''), 'DEP EN EFECTIV') !== false;
                $firmaPraxedis = str_ends_with($cuentaDigitos, '60630878973') && $conceptoVacio && $descripcionPraxedis;
                $estacionPraxedis = null;
                if ($firmaPraxedis) {
                    foreach ($catalogoPorNombre as $candidata) {
                        if ((int)$candidata['station_id'] === 40) {
                            $estacionPraxedis = ['station_id'=>40, 'station'=>$candidata['station']];
                            break;
                        }
                    }
                }
                // Una asociación bancaria activa con una única estación ya fue validada en conciliación;
                // prevalece sobre tokens ambiguos del texto bancario (como el alias legado 1000).
                $estacionGrupoActiva = (int)($mov['active_station_count'] ?? 0) === 1
                    ? ($catalogoPorId[(int)$mov['active_station_id']] ?? null)
                    : null;
                $estacionOriginal = $estacionGrupoActiva ?? ($conflictoAliasHermanos ? null : ($estacionPraxedis ?? $estacionPorReferencia ?? $estacionPorTexto ?? $estacionPorCuenta));
                $estatus = $estacionOriginal ? 'IDENTIFICADA'
                    : (count($codigos) > 1 || count($candidatasTexto) > 1 || count($candidatasCuenta) > 1 || $alias1000Conflictivo || $conflictoAliasHermanos ? 'ESTACION_AMBIGUA' : 'ESTACION_NO_IDENTIFICADA');
                $corregida = isset($correcciones[(int)$mov['id']]);
                $estacion = $correcciones[(int)$mov['id']] ?? $estacionOriginal;
                // Una corrección válida identifica la estación para fines de
                // conciliación; el indicador se devuelve por separado.
                if ($corregida) $estatus = 'IDENTIFICADA';
                $fecha = $mov['fecha'] instanceof DateTime ? $mov['fecha']->format('Y-m-d') : substr((string)$mov['fecha'], 0, 10);

                // Company filtering follows the effective station, including
                // manual corrections. With no concrete company (missing or
                // TODAS), retain unidentified and ambiguous rows for review.
                if ($filtrarPorEmpresa && $sinEmpresaSolicitada
                    && !in_array($estatus, ['ESTACION_AMBIGUA', 'ESTACION_NO_IDENTIFICADA'], true)) continue;
                if ($filtrarPorEmpresa && !$sinEmpresaSolicitada
                    && (!$estacion || !in_array((int)$estacion['station_id'], EfcConciliacionModel::stationIds($empresa), true))) continue;

                // Se devuelven los depósitos de la estación seleccionada y los no
                // identificados/ambiguos: estos últimos requieren revisión humana.
                if (!$todasEstaciones && $estacion && $estacion['station_id'] !== $estacionId) continue;
                $movimientos[] = [
                    'id'                => 'mb_' . (int)$mov['id'],
                    'numero_movimiento' => $mov['secuencia'] ?? null,
                    'fecha'             => $fecha,
                    'banco'             => trim((string)$mov['banco']),
                    'cuenta'            => $mov['cuenta'],
                    'referencia'        => trim((string)$mov['referencia']),
                    'sucursal'          => trim((string)$mov['sucursal']),
                    'descripcion'       => trim((string)$mov['descripcion']),
                    'descripcion_larga' => trim((string)$mov['descripcion_larga']),
                    'importe'           => (float)$mov['abono'],
                    'station_id'        => $estacion['station_id'] ?? null,
                    'station'           => $estacion['station'] ?? null,
                    'station_status'    => $estatus,
                    'station_corrected' => $corregida,
                    'station_corrected_by' => $corregida ? ($estacion['corrected_by'] ?? '') : '',
                    'station_corrected_at' => $corregida ? ($estacion['corrected_at'] ?? null) : null,
                    'reconciled'        => (bool)$mov['reconciled'],
                    'controlgas_matches' => (string)($mov['controlgas_matches'] ?? ''),
                    'one_goal'          => (int)$mov['one_goal'],
                    'original_station_id' => $estacionOriginal['station_id'] ?? null,
                    'original_station'    => $estacionOriginal['station'] ?? null,
                    'station_raw'       => $coincidencias[0],
                    'station_normalized'=> $codigos,
                ];
            }
            $empresaRespuesta = $empresaSolicitada === 'TODAS' ? 'TODAS' : ($sinEmpresaSolicitada ? 'SIN_EMPRESA' : $empresa);
            echo json_encode(['status' => 'success', 'empresa' => $empresaRespuesta, 'data' => $movimientos]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error consultando depósitos bancarios: ' . $e->getMessage()]);
        }
        exit;
    }

    /** Marca o desmarca un movimiento como capturado por One Goal.
     * POST /income/efc_conc_one_goal
     */
    public function efc_conc_one_goal(): void {
        ob_clean();
        header('Content-Type: application/json; charset=utf-8');
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            echo json_encode(['status' => 'error', 'message' => 'Método no permitido']);
            exit;
        }

        $data = json_decode(file_get_contents('php://input'), true);
        $movementValue = is_array($data) ? ($data['movimiento_bancario_id'] ?? null) : null;
        $capturedValue = is_array($data) ? ($data['capturado'] ?? null) : null;
        if ((!is_int($movementValue) && !(is_string($movementValue) && ctype_digit($movementValue)))
            || (int)$movementValue <= 0
            || (!is_int($capturedValue) && !(is_string($capturedValue) && in_array($capturedValue, ['0', '1'], true)))
            || !in_array((int)$capturedValue, [0, 1], true)) {
            http_response_code(422);
            echo json_encode(['status' => 'error', 'message' => 'Parámetros inválidos']);
            exit;
        }

        $movementId = (int)$movementValue;
        $captured = (int)$capturedValue;
        $userId = isset($_SESSION['tg_user']['Id']) ? (int)$_SESSION['tg_user']['Id'] : null;
        try {
            $conn = $this->v3_conn();
            $conn->beginTransaction();
            $exists = $conn->prepare('SELECT 1 FROM [TG].[dbo].[movimientos_bancarios] WHERE id = ?');
            $exists->execute([$movementId]);
            if (!$exists->fetchColumn()) {
                $conn->rollBack();
                http_response_code(404);
                echo json_encode(['status' => 'error', 'message' => 'Movimiento no encontrado']);
                exit;
            }

            // HOLDLOCK serializes the existence check and write for this key,
            // so repeated and concurrent requests remain idempotent.
            $save = $conn->prepare("IF EXISTS (SELECT 1 FROM [TG].[dbo].[efc_conc_one_goal_movimientos] WITH (UPDLOCK, HOLDLOCK) WHERE movimiento_bancario_id = ?)\n                    UPDATE [TG].[dbo].[efc_conc_one_goal_movimientos]\n                    SET capturado = ?, actualizado_en = GETDATE(), actualizado_por = ?\n                    WHERE movimiento_bancario_id = ?\n                ELSE\n                    INSERT INTO [TG].[dbo].[efc_conc_one_goal_movimientos]\n                    (movimiento_bancario_id, capturado, capturado_por) VALUES (?, ?, ?)");
            $save->execute([$movementId, $captured, $userId, $movementId, $movementId, $captured, $userId]);
            $conn->commit();
            echo json_encode(['status' => 'success', 'capturado' => $captured]);
        } catch (Throwable $e) {
            if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
            http_response_code(500);
            echo json_encode(['status' => 'error', 'message' => 'No se pudo actualizar el estado One Goal']);
        }
        exit;
    }

    // ── DASHBOARD V3 — GET /income/get_dashboard_v3 ───────────────────────────
    public function get_dashboard_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $year        = (int)($_GET['year']         ?? 0);
        $month       = (int)($_GET['month']        ?? 0);
        $banco       = trim($_GET['banco']          ?? '');
        $rs          = trim($_GET['razon_social']   ?? '');
        $estacion_id = (int)($_GET['estacion_id']   ?? 0);
        $afiliacion  = trim($_GET['afiliacion']     ?? '');

        $rsCASE = "CASE WHEN E.RFC='DGA930823KD3' THEN 'DIAZ GAS'
                        WHEN E.RFC='DGM880621FU5' THEN 'GASOMEX'
                        ELSE 'FORANEAS' END";

        try {
            $conn = $this->v3_conn();

            $where  = "WHERE C.estado = 'CERRADO'";
            $params = [];

            if ($year > 0 && $month > 0) {
                $where .= " AND C.mes = ?";
                $params[] = sprintf("%04d-%02d", $year, $month);
            } elseif ($year > 0) {
                $where .= " AND C.mes LIKE ?";
                $params[] = "$year-%";
            }

            if ($banco !== '')    { $where .= " AND TE.Nombre = ?";              $params[] = $banco;       }
            if ($estacion_id > 0) { $where .= " AND C.estacion_id = ?";         $params[] = $estacion_id; }
            if ($afiliacion !== ''){ $where .= " AND C.afiliacion = ?";         $params[] = $afiliacion;  }
            if ($rs === 'DIAZ GAS')  { $where .= " AND E.RFC = 'DGA930823KD3'"; }
            elseif ($rs === 'GASOMEX')  { $where .= " AND E.RFC = 'DGM880621FU5'"; }
            elseif ($rs === 'FORANEAS') { $where .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL)"; }

            $from = "FROM Conciliacion_V3_CierreMes C
                     LEFT JOIN Estaciones E ON E.Codigo = C.estacion_id
                     LEFT JOIN Tesoreria_Entidad TE ON TE.id = C.entidad_id
                     $where";

            // KPIs
            $r = $conn->prepare("SELECT ISNULL(SUM(C.total_cg),0) AS total_cg,
                    ISNULL(SUM(C.total_depositado),0) AS total_depositado,
                    ISNULL(SUM(C.total_transito),0) AS total_transito,
                    ISNULL(SUM(C.total_diferencias),0) AS total_diferencias,
                    COUNT(*) AS n_cierres $from");
            $r->execute($params); $kpis = $r->fetch(PDO::FETCH_ASSOC);

            // Tabla de cierres (resumen)
            $r = $conn->prepare("SELECT C.mes,
                    ISNULL(TE.Nombre,'Banco '+CAST(C.entidad_id AS VARCHAR)) AS banco,
                    C.afiliacion,
                    ISNULL(E.Nombre,'Est.'+CAST(C.estacion_id AS VARCHAR)) AS estacion,
                    $rsCASE AS razon_social,
                    C.total_cg, C.total_depositado, C.total_transito,
                    ISNULL(C.total_diferencias,0) AS total_diferencias,
                    ISNULL(C.items_pendientes,0) AS items_pendientes,
                    ISNULL(C.nota_cierre,'') AS nota_cierre,
                    CONVERT(VARCHAR(10),C.fecha_cierre,120) AS fecha_cierre
                $from ORDER BY C.mes DESC, banco, C.afiliacion");
            $r->execute($params); $meses = $r->fetchAll(PDO::FETCH_ASSOC);

            // Trend (CG vs Depositado vs Diferencias por mes, para gráficas)
            if ($year > 0 && $month > 0) {
                // Tendencia DIARIA si hay un mes seleccionado
                $mesBusqueda = sprintf("%04d-%02d", $year, $month);
                $whereG = "WHERE G.estado = 'CERRADO' AND G.mes_cierre = ?";
                $paramsG = [$mesBusqueda];
                
                if ($banco !== '')    { $whereG .= " AND TE.Nombre = ?";      $paramsG[] = $banco;       }
                if ($estacion_id > 0) { $whereG .= " AND G.estacion_id = ?"; $paramsG[] = $estacion_id; }
                if ($afiliacion !== ''){ $whereG .= " AND G.afiliacion = ?";  $paramsG[] = $afiliacion;  }
                if ($rs === 'DIAZ GAS')  { $whereG .= " AND E.RFC = 'DGA930823KD3'"; }
                elseif ($rs === 'GASOMEX')  { $whereG .= " AND E.RFC = 'DGM880621FU5'"; }
                elseif ($rs === 'FORANEAS') { $whereG .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL)"; }

                $rTrend = $conn->prepare("SELECT G.fecha_operativa AS mes,
                        ISNULL(SUM(G.total_sistema),0) AS cg,
                        ISNULL(SUM(G.total_tesoreria),0) AS depositado,
                        ISNULL(SUM(G.diferencia),0) AS diferencias
                    FROM Conciliacion_V3_Grupos G
                    LEFT JOIN Estaciones E ON E.Codigo = G.estacion_id
                    LEFT JOIN Tesoreria_Entidad TE ON TE.id = G.entidad_id
                    $whereG GROUP BY G.fecha_operativa ORDER BY G.fecha_operativa ASC");
                $rTrend->execute($paramsG); $trend = $rTrend->fetchAll(PDO::FETCH_ASSOC);
            } else {
                // Tendencia MENSUAL si no hay mes o solo hay año
                $rTrend = $conn->prepare("SELECT C.mes,
                        ISNULL(SUM(C.total_cg),0) AS cg,
                        ISNULL(SUM(C.total_depositado),0) AS depositado,
                        ISNULL(SUM(C.total_diferencias),0) AS diferencias
                    $from GROUP BY C.mes ORDER BY C.mes ASC");
                $rTrend->execute($params); $trend = $rTrend->fetchAll(PDO::FETCH_ASSOC);
            }

            // Por razón social
            $r = $conn->prepare("SELECT $rsCASE AS razon_social,
                    ISNULL(SUM(C.total_cg),0) AS total_cg,
                    ISNULL(SUM(C.total_depositado),0) AS total_depositado,
                    ISNULL(SUM(C.total_transito),0) AS total_transito,
                    ISNULL(SUM(C.total_diferencias),0) AS total_diferencias,
                    COUNT(*) AS n_cierres
                $from GROUP BY $rsCASE ORDER BY razon_social");
            $r->execute($params); $por_rs = $r->fetchAll(PDO::FETCH_ASSOC);

            // ── Resumen por combinación (catálogo completo LEFT JOIN cierres) ──────
            // Las condiciones de fecha van en el ON del LEFT JOIN (no en WHERE)
            // para que aparezcan todas las combinaciones aunque no tengan cierres.
            $joinCond  = "C.estacion_id = TA.estacion_id AND C.entidad_id = TA.entidad_id
                          AND C.afiliacion = TA.afiliacion AND C.estado = 'CERRADO'";
            $joinParams = [];
            if ($year > 0 && $month > 0) {
                $joinCond .= " AND C.mes = ?";
                $joinParams[] = sprintf("%04d-%02d", $year, $month);
            } elseif ($year > 0) {
                $joinCond .= " AND C.mes LIKE ?";
                $joinParams[] = "$year-%";
            }

            $catWhere  = "WHERE LEN(ISNULL(TA.afiliacion,'')) > 0";
            $catParams = [];
            if ($estacion_id > 0) { $catWhere .= " AND TA.estacion_id = ?"; $catParams[] = $estacion_id; }
            if ($banco !== '')    { $catWhere .= " AND TE.Nombre = ?";      $catParams[] = $banco;        }
            if ($rs === 'DIAZ GAS')    { $catWhere .= " AND ISNULL(E.RFC,'') = 'DGA930823KD3'"; }
            elseif ($rs === 'GASOMEX') { $catWhere .= " AND ISNULL(E.RFC,'') = 'DGM880621FU5'"; }
            elseif ($rs === 'FORANEAS'){ $catWhere .= " AND ISNULL(E.RFC,'') NOT IN ('DGA930823KD3','DGM880621FU5')"; }

            $r = $conn->prepare("
                SELECT
                    ISNULL(E.Nombre,'Est.'+CAST(TA.estacion_id AS VARCHAR)) AS estacion,
                    ISNULL(TE.Nombre,'Banco '+CAST(TA.entidad_id AS VARCHAR)) AS banco,
                    TA.afiliacion,
                    CASE WHEN ISNULL(E.RFC,'') = 'DGA930823KD3' THEN 'DIAZ GAS'
                         WHEN ISNULL(E.RFC,'') = 'DGM880621FU5' THEN 'GASOMEX'
                         ELSE 'FORANEAS' END AS razon_social,
                    ISNULL(SUM(C.total_cg),0)            AS total_cg,
                    ISNULL(SUM(C.total_depositado),0)     AS total_depositado,
                    ISNULL(SUM(C.total_transito),0)       AS total_transito,
                    ISNULL(SUM(ISNULL(C.total_diferencias,0)),0) AS total_diferencias,
                    COUNT(C.id)                           AS n_cierres
                FROM Tesoreria_afil TA
                LEFT JOIN Estaciones E        ON E.Codigo  = TA.estacion_id
                LEFT JOIN Tesoreria_Entidad TE ON TE.id   = TA.entidad_id
                LEFT JOIN Conciliacion_V3_CierreMes C ON $joinCond
                $catWhere
                GROUP BY TA.estacion_id, TA.entidad_id, TA.afiliacion, E.Nombre, E.RFC, TE.Nombre
                ORDER BY estacion, banco, TA.afiliacion
            ");
            $r->execute(array_merge($joinParams, $catParams));
            $por_combinacion = $r->fetchAll(PDO::FETCH_ASSOC);

            foreach ($por_combinacion as &$row) {
                $row['total_cg']          = (float)$row['total_cg'];
                $row['total_depositado']  = (float)$row['total_depositado'];
                $row['total_transito']    = (float)$row['total_transito'];
                $row['total_diferencias'] = (float)$row['total_diferencias'];
                $row['n_cierres']         = (int)$row['n_cierres'];
            }

            // Floats
            foreach (['total_cg','total_depositado','total_transito','total_diferencias'] as $f) {
                $kpis[$f] = (float)$kpis[$f];
            }
            foreach ($meses as &$m) {
                $m['total_cg'] = (float)$m['total_cg'];
                $m['total_depositado'] = (float)$m['total_depositado'];
                $m['total_transito'] = (float)$m['total_transito'];
                $m['total_diferencias'] = (float)$m['total_diferencias'];
            }

            echo json_encode([
                'status' => 'success',
                'kpis' => $kpis, 'meses' => $meses, 'trend' => $trend,
                'por_rs' => $por_rs, 'por_combinacion' => $por_combinacion,
            ]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Bank choices for the dashboard are scoped to the selected company, not
    // to the currently selected station.
    public function get_dashboard_v3_bancos(): void {
        ob_clean();
        header('Content-Type: application/json');
        $rs = trim($_GET['empresa'] ?? $_GET['razon_social'] ?? '');
        try {
            $conn = $this->v3_conn();
            $where = "WHERE LEN(ISNULL(TA.afiliacion,'')) > 0";
            if ($rs === 'DIAZ GAS') $where .= " AND (E.RFC='DGA930823KD3' OR E.Denominacion LIKE N'%DIAZ GAZ%' OR E.Denominacion LIKE N'%DIAZ GAS%')";
            elseif ($rs === 'GASOMEX') $where .= " AND E.RFC='DGM880621FU5'";
            elseif ($rs === 'FORANEAS') $where .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL) AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAZ%' AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAS%'";
            $stmt = $conn->prepare("SELECT DISTINCT TE.Nombre AS nombre
                FROM Tesoreria_afil TA
                JOIN Estaciones E ON E.Codigo=TA.estacion_id
                JOIN Tesoreria_Entidad TE ON TE.id=TA.entidad_id
                $where ORDER BY TE.Nombre");
            $stmt->execute();
            echo json_encode(['status'=>'success','data'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (Exception $e) {
            echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
        }
        exit;
    }

    // Station catalog scoped to the V3 transit report only. Keep the shared
    // get_estaciones_catalogo endpoint unchanged for other screens.
    public function get_transitos_v3_estaciones(): void {
        ob_clean();
        header('Content-Type: application/json');
        $empresa = strtoupper(trim((string)($_GET['empresa'] ?? '')));
        try {
            $conn = $this->v3_conn();
            $where = "WHERE E.Codigo<>0 AND E.Codigo NOT IN (199,333)
                AND ISNULL(E.Nombre,N'') NOT LIKE N'%Colosio%'
                AND ISNULL(E.Denominacion,N'') NOT LIKE N'%Colosio%'";
            if ($empresa === 'DIAZ GAS') {
                $where .= " AND (E.RFC='DGA930823KD3' OR E.Denominacion LIKE N'%DIAZ GAZ%' OR E.Denominacion LIKE N'%DIAZ GAS%')";
            } elseif ($empresa === 'GASOMEX') {
                $where .= " AND E.RFC='DGM880621FU5'";
            } elseif ($empresa === 'FORANEAS') {
                $where .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL)
                    AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAZ%'
                    AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAS%'";
            }
            $stmt = $conn->query("SELECT E.Codigo,
                CASE WHEN E.Denominacion=N'DIAZ GAS S.A. DE C.V. (Praxedis)' THEN N'Héctor Armandino Fierro Holguín'
                     WHEN E.Denominacion=N'DIAZ GAS S.A. DE C.V. (VILLA AHUMADA)' THEN N'Gasolinera Villa Ahumada'
                     ELSE E.Nombre END AS Nombre,
                CASE WHEN E.Denominacion LIKE N'%DIAZ GAZ%' OR E.Denominacion LIKE N'%DIAZ GAS%' OR E.RFC='DGA930823KD3' THEN 'DIAZ GAS'
                     WHEN E.RFC='DGM880621FU5' THEN 'GASOMEX' ELSE 'FORANEAS' END AS Empresa
                FROM Estaciones E $where ORDER BY Nombre");
            echo json_encode(['status'=>'success','data'=>$stmt->fetchAll(PDO::FETCH_ASSOC)]);
        } catch (Throwable $e) {
            echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
        }
        exit;
    }

    // Dedicated monthly transit report. Outgoing amounts originate in the
    // selected month and move to the next month; incoming amounts originate
    // in the previous month and were reconciled into the selected month.
    public function get_transitos_reporte_v3(): void {
        ob_clean();
        header('Content-Type: application/json');
        $year = (int)($_GET['year'] ?? 0);
        $month = (int)($_GET['month'] ?? 0);
        $rs = trim($_GET['empresa'] ?? $_GET['razon_social'] ?? '');
        $banco = trim($_GET['banco'] ?? '');
        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $denominacion = trim((string)($_GET['denominacion'] ?? ''));
        if ($year < 2000 || $month < 1 || $month > 12) {
            echo json_encode(['status'=>'error','message'=>'Selecciona un período válido.']);
            exit;
        }
        $period = sprintf('%04d-%02d', $year, $month);
        $previous = (new DateTimeImmutable($period . '-01'))->modify('-1 month')->format('Y-m');
        $next = (new DateTimeImmutable($period . '-01'))->modify('+1 month')->format('Y-m');
        try {
            $conn = $this->v3_conn();
            $denominacionExpr = "CASE WHEN UPPER(LTRIM(RTRIM(ISNULL(E.Denominacion,N'')))) LIKE N'DIAZ GAS%' THEN N'DIAZ GAS' WHEN UPPER(LTRIM(RTRIM(ISNULL(E.Denominacion,N'')))) LIKE N'DISTRIBUIDORA GASO%' THEN N'DISTRIBUIDORA GASO' WHEN UPPER(LTRIM(RTRIM(ISNULL(E.Denominacion,N'')))) LIKE N'ESTACION CUSTODIA%' THEN N'ESTACION CUSTODIA' WHEN UPPER(LTRIM(RTRIM(ISNULL(E.Denominacion,N'')))) LIKE N'GRUPO OPERADOR GASOLINERO TSA DEL CENTRO%' THEN N'GRUPO OPERADOR GASOLINERO TSA DEL CENTRO' ELSE ISNULL(E.Denominacion,N'') END";
            $stationCompanyWhere = '';
            if ($rs === 'DIAZ GAS') $stationCompanyWhere = " AND (E.RFC='DGA930823KD3' OR E.Denominacion LIKE N'%DIAZ GAZ%' OR E.Denominacion LIKE N'%DIAZ GAS%')";
            elseif ($rs === 'GASOMEX') $stationCompanyWhere = " AND E.RFC='DGM880621FU5'";
            elseif ($rs === 'FORANEAS') $stationCompanyWhere = " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL) AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAZ%' AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAS%'";

            $denomSql = "SELECT DISTINCT $denominacionExpr AS denominacion FROM Estaciones E
                WHERE E.Codigo<>0 AND E.Codigo NOT IN (199,333) AND ISNULL(E.Nombre,N'') NOT LIKE N'%Colosio%'
                  AND ISNULL(E.Denominacion,N'') NOT LIKE N'%Colosio%' $stationCompanyWhere";
            $denomParams = [];
            if ($estacion_id > 0) { $denomSql .= ' AND E.Codigo=?'; $denomParams[] = $estacion_id; }
            $denomSql .= " AND $denominacionExpr<>N'' ORDER BY denominacion";
            $denomStmt = $conn->prepare($denomSql);
            $denomStmt->execute($denomParams);
            $denominaciones = array_map(static fn($row) => ['denominacion' => $row['denominacion']], $denomStmt->fetchAll(PDO::FETCH_ASSOC));

            $scope = '';
            if ($banco !== '') $scope .= ' AND TE.Nombre=?';
            if ($estacion_id > 0) $scope .= ' AND T.estacion_id=?';
            if ($denominacion !== '') $scope .= " AND $denominacionExpr=?";
            if ($rs === 'DIAZ GAS') $scope .= " AND (E.RFC='DGA930823KD3' OR E.Denominacion LIKE N'%DIAZ GAZ%' OR E.Denominacion LIKE N'%DIAZ GAS%')";
            elseif ($rs === 'GASOMEX') $scope .= " AND E.RFC='DGM880621FU5'";
            elseif ($rs === 'FORANEAS') $scope .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL) AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAZ%' AND ISNULL(E.Denominacion,N'') NOT LIKE N'%DIAZ GAS%'";

            $sql = "SELECT T.id,'SALIENTE' AS sentido,
                    CASE WHEN E.Denominacion LIKE N'%DIAZ GAZ%' OR E.Denominacion LIKE N'%DIAZ GAS%' OR E.RFC='DGA930823KD3' THEN 'DIAZ GAS' WHEN E.RFC='DGM880621FU5' THEN 'GASOMEX' ELSE 'FORANEAS' END AS razon_social,
                    T.conciliacion_id_dest AS conciliacion,T.mes_origen,T.mes_destino,
                    T.concepto,T.descripcion,T.estado,ISNULL(T.monto_transito,0) AS monto_transito,
                    T.afiliacion,CASE WHEN E.Denominacion=N'DIAZ GAS S.A. DE C.V. (Praxedis)' THEN N'Héctor Armandino Fierro Holguín' WHEN E.Denominacion=N'DIAZ GAS S.A. DE C.V. (VILLA AHUMADA)' THEN N'Gasolinera Villa Ahumada' ELSE ISNULL(E.Nombre,'Est.'+CAST(T.estacion_id AS VARCHAR)) END AS estacion,
                    $denominacionExpr AS denominacion,
                    ISNULL(TE.Nombre,'Banco '+CAST(T.entidad_id AS VARCHAR)) AS banco
                FROM CV3_Transito T
                LEFT JOIN Estaciones E ON E.Codigo=T.estacion_id
                LEFT JOIN Tesoreria_Entidad TE ON TE.id=T.entidad_id
                    WHERE T.estado<>'CANCELADO' AND T.estacion_id NOT IN (199,333) AND T.mes_origen=? AND T.mes_destino=? AND ISNULL(E.Nombre,N'') NOT LIKE N'%Colosio%' AND ISNULL(E.Denominacion,N'') NOT LIKE N'%Colosio%' $scope
                UNION ALL
                SELECT T.id,'ENTRANTE' AS sentido,
                    CASE WHEN E.Denominacion LIKE N'%DIAZ GAZ%' OR E.Denominacion LIKE N'%DIAZ GAS%' OR E.RFC='DGA930823KD3' THEN 'DIAZ GAS' WHEN E.RFC='DGM880621FU5' THEN 'GASOMEX' ELSE 'FORANEAS' END AS razon_social,
                    T.conciliacion_id_dest AS conciliacion,T.mes_origen,T.mes_destino,
                    T.concepto,T.descripcion,T.estado,ISNULL(T.monto_transito,0) AS monto_transito,
                    T.afiliacion,CASE WHEN E.Denominacion=N'DIAZ GAS S.A. DE C.V. (Praxedis)' THEN N'Héctor Armandino Fierro Holguín' WHEN E.Denominacion=N'DIAZ GAS S.A. DE C.V. (VILLA AHUMADA)' THEN N'Gasolinera Villa Ahumada' ELSE ISNULL(E.Nombre,'Est.'+CAST(T.estacion_id AS VARCHAR)) END AS estacion,
                    $denominacionExpr AS denominacion,
                    ISNULL(TE.Nombre,'Banco '+CAST(T.entidad_id AS VARCHAR)) AS banco
                FROM CV3_Transito T
                LEFT JOIN Estaciones E ON E.Codigo=T.estacion_id
                LEFT JOIN Tesoreria_Entidad TE ON TE.id=T.entidad_id
                    WHERE T.estado='CONCILIADO' AND T.conciliacion_id_dest IS NOT NULL
                      AND T.estacion_id NOT IN (199,333)
                      AND ISNULL(E.Nombre,N'') NOT LIKE N'%Colosio%' AND ISNULL(E.Denominacion,N'') NOT LIKE N'%Colosio%'
                  AND T.mes_origen=? AND T.mes_destino=? $scope
                ORDER BY sentido,estacion,banco,id";
            $stmt = $conn->prepare($sql);
            $queryParams = [$period,$next];
            if ($banco !== '') $queryParams[] = $banco;
            if ($estacion_id > 0) $queryParams[] = $estacion_id;
            if ($denominacion !== '') $queryParams[] = $denominacion;
            $queryParams[] = $previous;
            $queryParams[] = $period;
            if ($banco !== '') $queryParams[] = $banco;
            if ($estacion_id > 0) $queryParams[] = $estacion_id;
            if ($denominacion !== '') $queryParams[] = $denominacion;
            $stmt->execute($queryParams);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rows as &$row) $row['monto_transito'] = (float)$row['monto_transito'];
            echo json_encode(['status'=>'success','data'=>$rows,'denominaciones'=>$denominaciones,'denominaciones_disponibles'=>$denominaciones]);
        } catch (Exception $e) {
            echo json_encode(['status'=>'error','message'=>$e->getMessage()]);
        }
        exit;
    }

    // Builds an Excel workbook from the rows currently visible in the report,
    // including the user's per-column selections.
    public function export_transitos_reporte_v3(): void {
        if (ob_get_length()) ob_clean();
        $data = json_decode(file_get_contents('php://input'), true);
        $rows = $data['rows'] ?? null;
        if (!is_array($rows) || count($rows) > 20000) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['status'=>'error','message'=>'El reporte no contiene filas válidas para exportar.']);
            exit;
        }

        $period = trim((string)($data['period'] ?? ''));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) $period = date('Y-m');
        $company = trim((string)($data['empresa'] ?? ''));
        if (!in_array($company, ['DIAZ GAS','FORANEAS','GASOMEX'], true)) $company = 'Todas';
        $bank = trim((string)($data['banco'] ?? '')) ?: 'Todos los bancos';
        $station = trim((string)($data['estacion'] ?? '')) ?: 'Todas las estaciones';
        $denominacion = trim((string)($data['denominacion'] ?? '')) ?: 'Todas';

        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Tránsitos');
            $sheet->mergeCells('A1:J1');
            $sheet->setCellValue('A1', 'REPORTE DE TRÁNSITOS V3');
            $sheet->setCellValue('A2', 'Período');
            $sheet->setCellValue('B2', $period);
            $sheet->setCellValue('C2', 'Empresa');
            $sheet->setCellValueExplicit('D2', $company, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('E2', 'Banco');
            $sheet->setCellValueExplicit('F2', $bank, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $sheet->setCellValue('G2', 'Estación');
            $sheet->mergeCells('H2:I2');
            $sheet->setCellValueExplicit('H2', $station, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);

            $sheet->setCellValue('A4', 'Razón social / Denominación');
            $sheet->setCellValueExplicit('B4', $denominacion, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
            $headers = ['SENTIDO','ESTACIÓN','EMPRESA','RAZÓN SOCIAL / DENOMINACIÓN','BANCO','AFILIACIÓN','MES ORIGEN','MES DESTINO','CONCILIACIÓN','MONTO'];
            $sheet->fromArray($headers, null, 'A5');
            $outgoingTotal = 0.0;
            $incomingTotal = 0.0;
            $rowNumber = 6;
            $textColumns = ['sentido','estacion','razon_social','denominacion','banco','afiliacion','mes_origen','mes_destino','conciliacion'];
            foreach ($rows as $item) {
                if (!is_array($item)) continue;
                foreach ($textColumns as $column) {
                    $value = trim((string)($item[$column] ?? ''));
                    $cell = chr(65 + array_search($column, $textColumns, true)) . $rowNumber;
                    $sheet->setCellValueExplicit($cell, $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
                $amount = filter_var($item['monto_transito'] ?? 0, FILTER_VALIDATE_FLOAT);
                if ($amount === false || !is_finite((float)$amount)) $amount = 0.0;
                $sheet->setCellValue('J'.$rowNumber, (float)$amount);
                if (($item['sentido'] ?? '') === 'SALIENTE') $outgoingTotal += (float)$amount;
                if (($item['sentido'] ?? '') === 'ENTRANTE') $incomingTotal += (float)$amount;
                $rowNumber++;
            }

            $lastRow = max(5, $rowNumber - 1);
            $sheet->setCellValue('A3', 'Saliente exportado');
            $sheet->setCellValue('B3', $outgoingTotal);
            $sheet->setCellValue('C3', 'Entrante aplicado exportado');
            $sheet->setCellValue('D3', $incomingTotal);
            $sheet->setCellValue('E3', 'Filas exportadas');
            $sheet->setCellValue('F3', $rowNumber - 6);
            $sheet->getStyle('A1:J1')->applyFromArray([
                'font'=>['bold'=>true,'size'=>14,'color'=>['argb'=>'FFFFFFFF']],
                'fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['argb'=>'FF1E40AF']],
            ]);
            $sheet->getStyle('A2:H3')->getFont()->setBold(true);
            $sheet->getStyle('A5:J5')->applyFromArray([
                'font'=>['bold'=>true,'color'=>['argb'=>'FFFFFFFF']],
                'fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['argb'=>'FF334155']],
                'alignment'=>['horizontal'=>\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            ]);
            $sheet->getStyle('B3:D3')->getNumberFormat()->setFormatCode('$#,##0.00');
            if ($lastRow >= 6) $sheet->getStyle('J6:J'.$lastRow)->getNumberFormat()->setFormatCode('$#,##0.00');
            $sheet->setAutoFilter('A5:J'.$lastRow);
            $sheet->freezePane('A6');
            foreach (range('A','J') as $column) $sheet->getColumnDimension($column)->setAutoSize(true);

            $filename = 'Transitos_V3_'.$period.'.xlsx';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment; filename="'.$filename.'"');
            header('Cache-Control: max-age=0');
            (new Xlsx($spreadsheet))->save('php://output');
        } catch (\Throwable $e) {
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['status'=>'error','message'=>'No fue posible generar el archivo de Excel.']);
        }
        exit;
    }

    // ── DASHBOARD V3 — TRÁNSITOS  GET /income/get_transitos_dashboard_v3 ──────
    public function get_transitos_dashboard_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $year        = (int)($_GET['year']         ?? 0);
        $month       = (int)($_GET['month']        ?? 0);
        $banco       = trim($_GET['banco']          ?? '');
        $rs          = trim($_GET['razon_social']   ?? '');
        $estacion_id = (int)($_GET['estacion_id']   ?? 0);
        $afiliacion  = trim($_GET['afiliacion']     ?? '');

        try {
            $conn = $this->v3_conn();

            $where  = "WHERE T.estado != 'CANCELADO' AND (T.monto_efectivo IS NULL OR T.monto_efectivo < 0.01)";
            $params = [];

            if ($year > 0)     { $where .= " AND YEAR(T.cg_fecha) = ?";   $params[] = $year;   }
            if ($month > 0)    { $where .= " AND MONTH(T.cg_fecha) = ?";  $params[] = $month;  }
            if ($banco !== '') { $where .= " AND TE.Nombre = ?";           $params[] = $banco;  }
            if ($estacion_id > 0) { $where .= " AND T.estacion_id = ?";     $params[] = $estacion_id; }
            if ($afiliacion !== ''){ $where .= " AND T.afiliacion = ?";     $params[] = $afiliacion;  }
            if ($rs === 'DIAZ GAS')   { $where .= " AND E.RFC = 'DGA930823KD3'"; }
            elseif ($rs === 'GASOMEX')   { $where .= " AND E.RFC = 'DGM880621FU5'"; }
            elseif ($rs === 'FORANEAS')  { $where .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL)"; }

            $stmt = $conn->prepare(
                "SELECT T.id, T.mes_origen, T.mes_destino,
                        CONVERT(VARCHAR(10),T.cg_fecha,120) AS cg_fecha,
                        T.concepto, T.descripcion,
                        ISNULL(T.monto_transito,0) AS monto_transito, T.estado,
                        DATEDIFF(day, T.cg_fecha, GETDATE()) AS dias_antiguedad,
                        ISNULL(E.Nombre,'Est.'+CAST(T.estacion_id AS VARCHAR)) AS estacion,
                        ISNULL(TE.Nombre,'Banco '+CAST(T.entidad_id AS VARCHAR)) AS banco,
                        T.afiliacion
                 FROM CV3_Transito T
                 LEFT JOIN Estaciones E ON E.Codigo = T.estacion_id
                 LEFT JOIN Tesoreria_Entidad TE ON TE.id = T.entidad_id
                 $where
                 ORDER BY T.cg_fecha ASC"
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $aging = ['lt30' => 0, 'bt30_60' => 0, 'gt60' => 0, 'total' => 0, 'monto' => 0.0];
            foreach ($rows as &$row) {
                $row['monto_transito']  = (float)$row['monto_transito'];
                $row['dias_antiguedad'] = (int)$row['dias_antiguedad'];
                $aging['total']++;
                $aging['monto'] += $row['monto_transito'];
                if ($row['dias_antiguedad'] < 30)      $aging['lt30']++;
                elseif ($row['dias_antiguedad'] <= 60) $aging['bt30_60']++;
                else                                    $aging['gt60']++;
            }

            echo json_encode(['status' => 'success', 'data' => $rows, 'aging' => $aging]);
        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // ── EXPORT V3 — Detalle Diferencias  GET /income/export_diferencias_v3 ────
    public function export_diferencias_v3(): void {
        ob_clean();
        $year        = (int)($_GET['year']         ?? 0);
        $month       = (int)($_GET['month']        ?? 0);
        $banco_id    = (int)($_GET['banco_id']      ?? 0);
        $rs          = trim($_GET['razon_social']   ?? '');
        $estacion_id = (int)($_GET['estacion_id']   ?? 0);
        $afiliacion  = trim($_GET['afiliacion']     ?? '');

        try {
            $conn = $this->v3_conn();

            $where  = "WHERE C.estado='CERRADO' AND ABS(ISNULL(C.total_diferencias,0)) > 0.01";
            $params = [];

            if ($year > 0 && $month > 0) {
                $where .= " AND C.mes = ?";
                $params[] = sprintf("%04d-%02d", $year, $month);
            } elseif ($year > 0) {
                $where .= " AND C.mes LIKE ?";
                $params[] = "$year-%";
            }

            if ($banco_id > 0)    { $where .= " AND C.entidad_id=?";         $params[] = $banco_id; }
            if ($estacion_id > 0) { $where .= " AND C.estacion_id=?";        $params[] = $estacion_id; }
            if ($afiliacion !== ''){ $where .= " AND C.afiliacion=?";        $params[] = $afiliacion; }
            if ($rs === 'DIAZ GAS')   { $where .= " AND E.RFC='DGA930823KD3'"; }
            elseif ($rs === 'GASOMEX')   { $where .= " AND E.RFC='DGM880621FU5'"; }
            elseif ($rs === 'FORANEAS')  { $where .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL)"; }

            $stmt = $conn->prepare(
                "SELECT C.mes,
                        ISNULL(E.Nombre,'Est.'+CAST(C.estacion_id AS VARCHAR)) AS estacion,
                        CASE WHEN E.RFC='DGA930823KD3' THEN 'DIAZ GAS'
                             WHEN E.RFC='DGM880621FU5' THEN 'GASOMEX' ELSE 'FORANEAS' END AS razon_social,
                        ISNULL(TE.Nombre,'Banco '+CAST(C.entidad_id AS VARCHAR)) AS banco,
                        C.afiliacion, C.total_cg, C.total_depositado, C.total_transito,
                        C.total_diferencias, ISNULL(C.nota_cierre,'') AS nota_cierre,
                        CONVERT(VARCHAR(10),C.fecha_cierre,120) AS fecha_cierre
                 FROM Conciliacion_V3_CierreMes C
                 LEFT JOIN Estaciones E ON E.Codigo=C.estacion_id
                 LEFT JOIN Tesoreria_Entidad TE ON TE.id=C.entidad_id
                 $where ORDER BY C.mes DESC, estacion, banco"
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $sp  = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sh  = $sp->getActiveSheet(); $sh->setTitle('Diferencias V3');

            $hStyle = ['font'=>['bold'=>true,'color'=>['argb'=>'FFFFFFFF']],
                       'fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['argb'=>'FFC0392B']],
                       'alignment'=>['horizontal'=>\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]];

            $headers = ['MES','ESTACIÓN','RAZÓN SOCIAL','BANCO','AFILIACIÓN','CG ($)','DEPOSITADO ($)','TRÁNSITO ($)','DIFERENCIA ($)','NOTA','FECHA CIERRE'];
            $sh->fromArray($headers, null, 'A1');
            $sh->getStyle('A1:K1')->applyFromArray($hStyle);

            $row = 2; $totalDif = 0;
            foreach ($rows as $r) {
                $sh->setCellValue("A$row", $r['mes']);
                $sh->setCellValue("B$row", $r['estacion']);
                $sh->setCellValue("C$row", $r['razon_social']);
                $sh->setCellValue("D$row", $r['banco']);
                $sh->setCellValue("E$row", $r['afiliacion']);
                $sh->setCellValue("F$row", (float)$r['total_cg']);
                $sh->setCellValue("G$row", (float)$r['total_depositado']);
                $sh->setCellValue("H$row", (float)$r['total_transito']);
                $sh->setCellValue("I$row", (float)$r['total_diferencias']);
                $sh->setCellValue("J$row", $r['nota_cierre']);
                $sh->setCellValue("K$row", $r['fecha_cierre']);
                $sh->getStyle("F$row:I$row")->getNumberFormat()->setFormatCode('$#,##0.00');
                $sh->getStyle("I$row")->getFont()->setBold(true);
                if ((float)$r['total_diferencias'] < -0.01)
                    $sh->getStyle("I$row")->getFont()->getColor()->setARGB(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_RED);
                $totalDif += (float)$r['total_diferencias'];
                $row++;
            }
            $sh->setCellValue("H$row", 'TOTAL:');
            $sh->setCellValue("I$row", $totalDif);
            $sh->getStyle("H$row:I$row")->getFont()->setBold(true);
            $sh->getStyle("I$row")->getNumberFormat()->setFormatCode('$#,##0.00');
            foreach (range('A','K') as $c) $sh->getColumnDimension($c)->setAutoSize(true);

            $label = $rs ?: 'TODOS';
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Diferencias_V3_'.$label.'.xlsx"');
            header('Cache-Control: max-age=0');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sp))->save('php://output');

        } catch (\Exception $e) { echo "Error: " . $e->getMessage(); }
        exit;
    }

    // ── EXPORT V3 — Resumen General  GET /income/export_resumen_v3 ────────────
    public function export_resumen_v3(): void {
        ob_clean();
        $year        = (int)($_GET['year']         ?? 0);
        $month       = (int)($_GET['month']        ?? 0);
        $banco_id    = (int)($_GET['banco_id']      ?? 0);
        $rs          = trim($_GET['razon_social']   ?? '');
        $estacion_id = (int)($_GET['estacion_id']   ?? 0);
        $afiliacion  = trim($_GET['afiliacion']     ?? '');

        try {
            $conn = $this->v3_conn();

            $where  = "WHERE C.estado='CERRADO'";
            $params = [];

            if ($year > 0 && $month > 0) {
                $where .= " AND C.mes = ?";
                $params[] = sprintf("%04d-%02d", $year, $month);
            } elseif ($year > 0) {
                $where .= " AND C.mes LIKE ?";
                $params[] = "$year-%";
            }

            if ($banco_id > 0)    { $where .= " AND C.entidad_id=?";         $params[] = $banco_id; }
            if ($estacion_id > 0) { $where .= " AND C.estacion_id=?";        $params[] = $estacion_id; }
            if ($afiliacion !== ''){ $where .= " AND C.afiliacion=?";        $params[] = $afiliacion; }
            if ($rs === 'DIAZ GAS')   { $where .= " AND E.RFC='DGA930823KD3'"; }
            elseif ($rs === 'GASOMEX')   { $where .= " AND E.RFC='DGM880621FU5'"; }
            elseif ($rs === 'FORANEAS')  { $where .= " AND (E.RFC NOT IN ('DGA930823KD3','DGM880621FU5') OR E.RFC IS NULL)"; }

            $stmt = $conn->prepare(
                "SELECT ISNULL(TE.Nombre,'Banco '+CAST(C.entidad_id AS VARCHAR)) AS banco,
                        C.afiliacion,
                        ISNULL(E.Nombre,'Est.'+CAST(C.estacion_id AS VARCHAR)) AS estacion,
                        CASE WHEN E.RFC='DGA930823KD3' THEN 'DIAZ GAS'
                             WHEN E.RFC='DGM880621FU5' THEN 'GASOMEX' ELSE 'FORANEAS' END AS razon_social,
                        SUM(C.total_cg) AS total_cg,
                        SUM(C.total_depositado) AS total_depositado,
                        ISNULL(SUM(C.total_transito),0) AS total_transito,
                        ISNULL(SUM(C.total_diferencias),0) AS total_diferencias,
                        COUNT(*) AS meses_cerrados
                 FROM Conciliacion_V3_CierreMes C
                 LEFT JOIN Estaciones E ON E.Codigo=C.estacion_id
                 LEFT JOIN Tesoreria_Entidad TE ON TE.id=C.entidad_id
                 $where
                 GROUP BY TE.Nombre, C.entidad_id, C.afiliacion, E.Nombre, C.estacion_id, E.RFC
                 ORDER BY banco, estacion"
            );
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $byBank = [];
            foreach ($rows as $r) $byBank[$r['banco']][] = $r;

            $sp = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
            $sh = $sp->getActiveSheet(); $sh->setTitle('Resumen General V3');

            $titulo = 'RESUMEN GENERAL CONCILIACIÓN V3' . ($rs ? " — $rs" : '') . ($year ? " — $year" : '');
            $sh->setCellValue('A1', $titulo);
            $sh->mergeCells('A1:H1');
            $sh->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            $sh->getStyle('A1')->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            $hStyle = ['fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['argb'=>'FF3485A8']],
                       'font'=>['bold'=>true,'color'=>['argb'=>'FFFFFFFF']]];
            $totStyle = ['fill'=>['fillType'=>\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'startColor'=>['argb'=>'FFE9ECEF']],
                         'font'=>['bold'=>true]];

            $rowIdx = 3;
            foreach ($byBank as $bankName => $bankRows) {
                $sh->setCellValue("A$rowIdx", "INSTITUCIÓN: $bankName");
                $sh->mergeCells("A$rowIdx:H$rowIdx");
                $sh->getStyle("A$rowIdx")->getFont()->setBold(true)->setSize(11);
                $rowIdx++;

                $sh->fromArray(['AFILIACIÓN','ESTACIÓN','RAZÓN SOCIAL','CG ($)','DEPOSITADO ($)','TRÁNSITO ($)','DIFERENCIA ($)','MESES'], null, "A$rowIdx");
                $sh->getStyle("A$rowIdx:H$rowIdx")->applyFromArray($hStyle);
                $rowIdx++;

                $sC=0; $sD=0; $sT=0; $sDif=0;
                foreach ($bankRows as $r) {
                    $sh->setCellValue("A$rowIdx", $r['afiliacion']);
                    $sh->setCellValue("B$rowIdx", $r['estacion']);
                    $sh->setCellValue("C$rowIdx", $r['razon_social']);
                    $sh->setCellValue("D$rowIdx", (float)$r['total_cg']);
                    $sh->setCellValue("E$rowIdx", (float)$r['total_depositado']);
                    $sh->setCellValue("F$rowIdx", (float)$r['total_transito']);
                    $sh->setCellValue("G$rowIdx", (float)$r['total_diferencias']);
                    $sh->setCellValue("H$rowIdx", (int)$r['meses_cerrados']);
                    $sh->getStyle("D$rowIdx:G$rowIdx")->getNumberFormat()->setFormatCode('$#,##0.00');
                    if (abs((float)$r['total_diferencias']) > 0.01)
                        $sh->getStyle("G$rowIdx")->getFont()->getColor()->setARGB(\PhpOffice\PhpSpreadsheet\Style\Color::COLOR_RED);
                    $sC += (float)$r['total_cg']; $sD += (float)$r['total_depositado'];
                    $sT += (float)$r['total_transito']; $sDif += (float)$r['total_diferencias'];
                    $rowIdx++;
                }
                $sh->setCellValue("C$rowIdx", "SUBTOTAL $bankName");
                $sh->setCellValue("D$rowIdx", $sC); $sh->setCellValue("E$rowIdx", $sD);
                $sh->setCellValue("F$rowIdx", $sT); $sh->setCellValue("G$rowIdx", $sDif);
                $sh->getStyle("A$rowIdx:H$rowIdx")->applyFromArray($totStyle);
                $sh->getStyle("D$rowIdx:G$rowIdx")->getNumberFormat()->setFormatCode('$#,##0.00');
                $rowIdx += 2;
            }
            foreach (range('A','H') as $c) $sh->getColumnDimension($c)->setAutoSize(true);

            $label = ($rs ?: 'TODOS') . ($year ? "_$year" : '');
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header('Content-Disposition: attachment;filename="Resumen_V3_'.$label.'.xlsx"');
            header('Cache-Control: max-age=0');
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($sp))->save('php://output');

        } catch (\Exception $e) { echo "Error: " . $e->getMessage(); }
        exit;
    }

    // ── HELPERS ───────────────────────────────────────────────────────────────

    private function v3_conn(): PDO {
        $conn = new PDO('sqlsrv:Server=192.168.0.6;Database=TG', 'cguser', 'sahei1712');
        $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        return $conn;
    }

    // -------------------------------------------------------------------------
    // 1. DEPÓSITOS DE TESORERÍA para el panel central
    //    GET /income/get_tesoreria_v3?entidad_id=&year=&month=&estacion_id=&afiliacion=
    // -------------------------------------------------------------------------
    public function get_tesoreria_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $entidad_id  = (int)($_GET['entidad_id'] ?? 0);
        $year        = (int)($_GET['year']        ?? date('Y'));
        $month       = (int)($_GET['month']       ?? date('m'));
        $afiliacion  = trim($_GET['afiliacion']   ?? '');

        if (!$entidad_id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta entidad_id']);
            exit;
        }

        try {
            $conn = $this->v3_conn();

            $sql = "SELECT id_origen, tabla_origen, entidad_id,
                           Fecha, Referencia, Descripcion, Sucursal,
                           Depositos, Retiros, Saldo, MovimientoID
                    FROM Tesoreria_V3_Unificada
                    WHERE entidad_id = ?
                      AND YEAR(Fecha)  = ?
                      AND MONTH(Fecha) = ?
                      AND Depositos    > 0
                    ORDER BY Fecha ASC";

            $stmt = $conn->prepare($sql);
            $stmt->execute([$entidad_id, $year, $month]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $result = [];
            foreach ($rows as $r) {
                $fecha = ($r['Fecha'] instanceof DateTime)
                    ? $r['Fecha']->format('Y-m-d')
                    : substr((string)$r['Fecha'], 0, 10);

                $result[] = [
                    'id_origen'    => $r['id_origen'],
                    'tabla_origen' => $r['tabla_origen'],
                    'fecha'        => $fecha,
                    'referencia'   => $r['Referencia'],
                    'descripcion'  => $r['Descripcion'],
                    'sucursal'     => $r['Sucursal'],
                    'monto'        => (float)$r['Depositos'],
                    'retiros'      => (float)$r['Retiros'],
                    'movimiento_id'=> $r['MovimientoID'],
                ];
            }

            echo json_encode(['status' => 'success', 'data' => $result]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 2. CONCILIACIONES V3 YA HECHAS (para pintar items conciliados en pantalla)
    //    GET /income/get_conciliaciones_v3_hechas
    // -------------------------------------------------------------------------
    public function get_conciliaciones_v3_hechas(): void {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = (int)(  $_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)(  $_GET['entidad_id']  ?? 0);
        $afiliacion  = trim(   $_GET['afiliacion']  ?? '');
        $year        = (int)(  $_GET['year']         ?? date('Y'));
        $month       = (int)(  $_GET['month']        ?? date('m'));

        if (!$estacion_id || !$entidad_id) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros']);
            exit;
        }

        try {
            $conn   = $this->v3_conn();
            $params = [$estacion_id, $entidad_id, $year, $month];

            $afil_filter = '';
            if ($afiliacion !== '') {
                // Una estación puede tener varias afiliaciones y sus grupos se
                // guardan como "A / B / C". La comparación exacta ocultaba
                // esos grupos al consultar una afiliación individual.
                $afil_parts = array_values(array_filter(array_map(
                    'trim', preg_split('/[,\/]+/', $afiliacion)
                ), fn($part) => $part !== ''));

                $afil_conditions = [];
                foreach ($afil_parts as $part) {
                    $afil_conditions[] = '(G.afiliacion = ? OR G.afiliacion LIKE ?)';
                    $params[] = $part;
                    $params[] = '%' . $part . '%';
                }
                if ($afil_conditions) {
                    $afil_filter = ' AND (' . implode(' OR ', $afil_conditions) . ')';
                }
            }

            $sql = "SELECT D.id, D.grupo_id, D.origen,
                           D.referencia_externa, D.fecha_operacion,
                           D.monto, D.concepto,
                           G.diferencia, G.estado, G.mes_cierre
                    FROM Conciliacion_V3_Detalles D
                    INNER JOIN Conciliacion_V3_Grupos G ON G.id = D.grupo_id
                    WHERE G.estacion_id  = ?
                      AND G.entidad_id   = ?
                      AND YEAR(G.fecha_operativa)  = ?
                      AND MONTH(G.fecha_operativa) = ?
                      $afil_filter
                    ORDER BY G.id, D.origen";

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    'id'         => (int)$r['id'],
                    'grupo_id'   => (int)$r['grupo_id'],
                    'origen'     => $r['origen'],          // 'CG' o 'TES'
                    'ref'        => $r['referencia_externa'],
                    'fecha'      => substr((string)$r['fecha_operacion'], 0, 10),
                    'monto'      => (float)$r['monto'],
                    'concepto'   => $r['concepto'],
                    'diferencia' => (float)$r['diferencia'],
                    'estado'     => $r['estado'],
                    'mes_cierre' => $r['mes_cierre'],
                ];
            }

            echo json_encode(['status' => 'success', 'data' => $data]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 3. GUARDAR CONCILIACIÓN V3  (acción UNIR: CG + depósito Tesorería)
    //    POST /income/guardar_conciliacion_v3
    //    Body JSON: { estacion_id, entidad_id, afiliacion, fecha_operativa,
    //                 fecha_deposito, total_cg, total_tes,
    //                 left_rows:[{ref,fecha,monto,concepto}],
    //                 tes_rows: [{ref,fecha,monto,concepto}] }
    // -------------------------------------------------------------------------
    public function guardar_conciliacion_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);

        if (!$data
            || !isset($data['left_rows'], $data['tes_rows'])
            || empty($data['left_rows'])
            || empty($data['tes_rows'])) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $conn->beginTransaction();

            $tesDiferidoOrigIds = [];
            $tesDiferidoDestIds = [];
            $usesTesDiferido = false;
            foreach (($data['tes_rows'] ?? []) as $pilotRow) {
                if (($pilotRow['tipo'] ?? '') === 'TES_DIFERIDO') {
                    $usesTesDiferido = true;
                    if (empty($pilotRow['diferido_tes_ids']) || !is_array($pilotRow['diferido_tes_ids'])) throw new Exception('Faltan los IDs de diferido TES destino.');
                    foreach ($pilotRow['diferido_tes_ids'] as $did) { if ((int)$did <= 0) throw new Exception('ID de diferido TES inválido.'); $tesDiferidoDestIds[] = (int)$did; }
                }
                if (!empty($pilotRow['diferido_tes_orig_ids']) && !is_array($pilotRow['diferido_tes_orig_ids'])) throw new Exception('IDs de diferido TES origen inválidos.');
                foreach (($pilotRow['diferido_tes_orig_ids'] ?? []) as $did) {
                    $usesTesDiferido = true;
                    if ((int)$did <= 0) throw new Exception('ID de diferido TES inválido.');
                    $tesDiferidoOrigIds[] = (int)$did;
                }
            }
            $mesTesDiferido = substr((string)($data['fecha_deposito'] ?? ''), 0, 7);
            $isTesDiferidoPilot = trim($data['afiliacion'] ?? '') === '9990624'
                && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mesTesDiferido)
                && substr((string)($data['fecha_operativa'] ?? ''), 0, 7) === $mesTesDiferido;
            if ($usesTesDiferido && !$isTesDiferidoPilot) {
                throw new Exception('El diferido TES solo está habilitado para la afiliación 9990624 y fechas del mismo mes.');
            }
            if ($isTesDiferidoPilot) {
                $this->v3_ensure_diferido_tes_table($conn);
                $this->v3_assert_mes_abierto($conn, (int)$data['estacion_id'], (int)$data['entidad_id'], '9990624', $mesTesDiferido);
                $tesDiferidoOrigIds = $this->v3_validate_diferido_tes_group($conn, $tesDiferidoOrigIds, $tesDiferidoDestIds,
                    (int)$data['estacion_id'], (int)$data['entidad_id'], $data['tes_rows'], $mesTesDiferido);
            }

            $total_cg  = (float)$data['total_cg'];
            $total_tes = (float)$data['total_tes'];
            $diferencia = round($total_tes - $total_cg, 2);

            // 1. Crear grupo
            $conn->prepare(
                "INSERT INTO Conciliacion_V3_Grupos
                    (estacion_id, entidad_id, afiliacion,
                     fecha_operativa, fecha_deposito,
                     total_sistema, total_tesoreria, diferencia)
                 VALUES (?,?,?,?,?,?,?,?)"
            )->execute([
                (int)$data['estacion_id'],
                (int)$data['entidad_id'],
                trim($data['afiliacion']    ?? ''),
                $data['fecha_operativa']    ?? date('Y-m-d'),
                $data['fecha_deposito']     ?? date('Y-m-d'),
                $total_cg,
                $total_tes,
                $diferencia,
            ]);

            $grupo_id = (int)$conn->query("SELECT @@IDENTITY")->fetchColumn();

            // 2. Insertar detalles
            $stmtDet = $conn->prepare(
                "INSERT INTO Conciliacion_V3_Detalles
                    (grupo_id, origen, referencia_externa, fecha_operacion, monto, concepto)
                 VALUES (?,?,?,?,?,?)"
            );

            // IDs de CV3_Transito que se reconcilian en este grupo
            $transitoDestIds = [];   // fake transit items (monto_transito)
            $transitoOrigRefs = [];  // CG items con transit activo (monto_efectivo)

            // IDs de CV3_Diferido que se reconcilian en este grupo
            $diferidoDestIds = [];   // fakes diferidos siendo conciliados en día destino
            $diferidoOrigIds = [];   // diferidos cuyo corte origen se está conciliando

            foreach ($data['left_rows'] as $row) {
                $tipo = $row['tipo'] ?? 'CG';
                if ($tipo === 'TRANSITO') {
                    // Item fake de tránsito — origen = TRANSITO
                    $stmtDet->execute([
                        $grupo_id, 'TRANSITO',
                        $row['ref']      ?? '',
                        $row['fecha']    ?? date('Y-m-d'),
                        (float)$row['monto'],
                        $row['concepto'] ?? '',
                    ]);
                    if (!empty($row['transito_id'])) {
                        $transitoDestIds[] = (int)$row['transito_id'];
                    }
                } elseif ($tipo === 'DIFERIDO') {
                    // Fake diferido — origen = DIFERIDO
                    $stmtDet->execute([
                        $grupo_id, 'DIFERIDO',
                        $row['ref']      ?? '',
                        $row['fecha']    ?? date('Y-m-d'),
                        (float)$row['monto'],
                        $row['concepto'] ?? '',
                    ]);
                    // Acepta diferido_ids (array) o diferido_id (legacy)
                    if (!empty($row['diferido_ids']) && is_array($row['diferido_ids'])) {
                        foreach ($row['diferido_ids'] as $did) {
                            $diferidoDestIds[] = (int)$did;
                        }
                    } elseif (!empty($row['diferido_id'])) {
                        $diferidoDestIds[] = (int)$row['diferido_id'];
                    }
                } else {
                    $stmtDet->execute([
                        $grupo_id, 'CG',
                        $row['ref']     ?? '',
                        $row['fecha']   ?? date('Y-m-d'),
                        (float)$row['monto'],
                        $row['concepto'] ?? '',
                    ]);
                    if (!empty($row['transito_orig_id'])) {
                        $transitoOrigRefs[] = (int)$row['transito_orig_id'];
                    }
                    if (!empty($row['diferido_orig_ids']) && is_array($row['diferido_orig_ids'])) {
                        foreach ($row['diferido_orig_ids'] as $did) {
                            $diferidoOrigIds[] = (int)$did;
                        }
                    }
                }
            }

            foreach ($data['tes_rows'] as $row) {
                $stmtDet->execute([
                    $grupo_id, 'TES',
                    $row['ref']     ?? '',
                    $row['fecha']   ?? date('Y-m-d'),
                    (float)$row['monto'],
                    $row['concepto'] ?? '',
                ]);
            }

            // Marcar TES diferido en el grupo que concilia el saldo origen y/o destino.
            if (!empty($tesDiferidoDestIds)) {
                $ph = implode(',', array_fill(0, count($tesDiferidoDestIds), '?'));
                $u = $conn->prepare("UPDATE CV3_DiferidoTES SET estado='CONCILIADO', conciliacion_id_dest=? WHERE id IN ($ph) AND conciliacion_id_dest IS NULL");
                $u->execute(array_merge([$grupo_id], $tesDiferidoDestIds));
                if ($u->rowCount() !== count(array_unique($tesDiferidoDestIds))) throw new Exception('Uno o más diferidos TES destino ya están conciliados.');
            }
            if (!empty($tesDiferidoOrigIds)) {
                $ids = array_values(array_unique($tesDiferidoOrigIds));
                $ph = implode(',', array_fill(0, count($ids), '?'));
                $u = $conn->prepare("UPDATE CV3_DiferidoTES SET conciliacion_id_orig=? WHERE id IN ($ph) AND conciliacion_id_orig IS NULL");
                $u->execute(array_merge([$grupo_id], $ids));
                if ($u->rowCount() !== count($ids)) throw new Exception('Uno o más diferidos TES origen ya están conciliados.');
            }

            // 3a. Marcar fakes de tránsito como CONCILIADO (mes destino)
            if (!empty($transitoDestIds)) {
                $ph  = implode(',', array_fill(0, count($transitoDestIds), '?'));
                $conn->prepare(
                    "UPDATE CV3_Transito SET estado = 'CONCILIADO', conciliacion_id_dest = ?
                     WHERE id IN ($ph)"
                )->execute(array_merge([$grupo_id], $transitoDestIds));
            }

            // 3b. Marcar monto_efectivo de cortes en tránsito como conciliado (mes origen)
            if (!empty($transitoOrigRefs)) {
                $ph  = implode(',', array_fill(0, count($transitoOrigRefs), '?'));
                $conn->prepare(
                    "UPDATE CV3_Transito SET conciliacion_id_orig = ?
                     WHERE id IN ($ph)"
                )->execute(array_merge([$grupo_id], $transitoOrigRefs));
            }

            // 3c. Marcar fakes de diferido como CONCILIADO (día destino)
            if (!empty($diferidoDestIds)) {
                $ph = implode(',', array_fill(0, count($diferidoDestIds), '?'));
                $conn->prepare(
                    "UPDATE CV3_Diferido SET estado = 'CONCILIADO', conciliacion_id_dest = ?
                     WHERE id IN ($ph)"
                )->execute(array_merge([$grupo_id], $diferidoDestIds));
            }

            // 3d. Marcar conciliacion_id_orig en diferidos cuyo origen se concilió
            if (!empty($diferidoOrigIds)) {
                $ph = implode(',', array_fill(0, count($diferidoOrigIds), '?'));
                $conn->prepare(
                    "UPDATE CV3_Diferido SET conciliacion_id_orig = ?
                     WHERE id IN ($ph)"
                )->execute(array_merge([$grupo_id], $diferidoOrigIds));
            }

            // 3e. Si viene de un tránsito previo (sistema antiguo), cerrarlo
            if (!empty($data['transit_ids_to_close']) && is_array($data['transit_ids_to_close'])) {
                $ids  = array_map('intval', $data['transit_ids_to_close']);
                $ph   = implode(',', array_fill(0, count($ids), '?'));
                $upd  = $conn->prepare(
                    "UPDATE Conciliacion_V3_Transito
                     SET estado = 'COBRADO', grupo_id_cierre = ?, fecha_cierre = GETDATE()
                     WHERE id IN ($ph)"
                );
                $upd->execute(array_merge([$grupo_id], $ids));
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'grupo_id' => $grupo_id, 'diferencia' => $diferencia]);

        } catch (Exception $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 4. DESHACER CONCILIACIÓN V3
    //    POST /income/deshacer_conciliacion_v3   Body: { grupo_id }
    // -------------------------------------------------------------------------
    public function deshacer_conciliacion_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data     = json_decode(file_get_contents('php://input'), true);
        $grupo_id = (int)($data['grupo_id'] ?? 0);

        if (!$grupo_id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta grupo_id']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $conn->beginTransaction();

            // Verificar que el mes no esté cerrado
            $stmt = $conn->prepare(
                "SELECT estado, mes_cierre FROM Conciliacion_V3_Grupos WHERE id = ?"
            );
            $stmt->execute([$grupo_id]);
            $grupo = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$grupo) {
                $conn->rollBack();
                echo json_encode(['status' => 'error', 'message' => 'Grupo no encontrado']);
                exit;
            }
            if ($grupo['estado'] === 'CERRADO') {
                $conn->rollBack();
                echo json_encode(['status' => 'error',
                    'message' => "El mes {$grupo['mes_cierre']} ya está cerrado. No se puede deshacer."]);
                exit;
            }

            // Reabrir tránsitos que este grupo haya cerrado (sistema antiguo)
            $conn->prepare(
                "UPDATE Conciliacion_V3_Transito
                 SET estado = 'PENDIENTE', grupo_id_cierre = NULL, fecha_cierre = NULL
                 WHERE grupo_id_cierre = ?"
            )->execute([$grupo_id]);

            // Revertir CV3_Transito: fakes reconciliados en este grupo (mes destino)
            $conn->prepare(
                "UPDATE CV3_Transito SET estado = 'PENDIENTE', conciliacion_id_dest = NULL
                 WHERE conciliacion_id_dest = ?"
            )->execute([$grupo_id]);

            // Revertir CV3_Transito: monto_efectivo reconciliado en este grupo (mes origen)
            $conn->prepare(
                "UPDATE CV3_Transito SET conciliacion_id_orig = NULL
                 WHERE conciliacion_id_orig = ?"
            )->execute([$grupo_id]);

            // Revertir CV3_Diferido: fakes reconciliados en este grupo (día destino)
            $conn->prepare(
                "UPDATE CV3_Diferido SET estado = 'PENDIENTE', conciliacion_id_dest = NULL
                 WHERE conciliacion_id_dest = ?"
            )->execute([$grupo_id]);

            // Revertir CV3_Diferido: monto_diferido reconciliado en este grupo (día origen)
            $conn->prepare(
                "UPDATE CV3_Diferido SET conciliacion_id_orig = NULL
                 WHERE conciliacion_id_orig = ?"
            )->execute([$grupo_id]);

            $this->v3_ensure_diferido_tes_table($conn);
            $conn->prepare("UPDATE CV3_DiferidoTES SET estado='PENDIENTE', conciliacion_id_dest=NULL WHERE conciliacion_id_dest=?")->execute([$grupo_id]);
            $conn->prepare("UPDATE CV3_DiferidoTES SET conciliacion_id_orig=NULL WHERE conciliacion_id_orig=?")->execute([$grupo_id]);

            // Borrar detalles y grupo (FK CASCADE borra detalles)
            $conn->prepare("DELETE FROM Conciliacion_V3_Grupos WHERE id = ?")->execute([$grupo_id]);

            $conn->commit();
            echo json_encode(['status' => 'success']);

        } catch (PDOException $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 4a. ACTUALIZAR MONTO DE UN DETALLE V3 Y RECALCULAR GRUPO
    //     POST /income/actualizar_detalle_v3
    //     Body: { id_detalle, nuevo_monto }
    // -------------------------------------------------------------------------
    public function actualizar_detalle_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);
        if (!isset($data['id_detalle'], $data['nuevo_monto'])) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan datos']); exit;
        }

        $id_detalle  = (int)$data['id_detalle'];
        $nuevo_monto = (float)$data['nuevo_monto'];

        try {
            $conn = $this->v3_conn();
            $conn->beginTransaction();

            // 1. Obtener grupo_id y origen para mantener sincronizada la
            // caché de alertas en TG al resolver este detalle.
            $stmt = $conn->prepare("SELECT grupo_id, origen FROM Conciliacion_V3_Detalles WHERE id = ?");
            $stmt->execute([$id_detalle]);
            $detalle = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$detalle) throw new Exception('Detalle no encontrado.');
            $grupo_id = (int)$detalle['grupo_id'];

            // 2. Verificar que el mes no esté cerrado
            $stmt = $conn->prepare("SELECT estado FROM Conciliacion_V3_Grupos WHERE id = ?");
            $stmt->execute([$grupo_id]);
            $estado = $stmt->fetchColumn();
            if ($estado === 'CERRADO') throw new Exception('El mes ya está cerrado.');

            // 3. Actualizar monto
            $conn->prepare("UPDATE Conciliacion_V3_Detalles SET monto = ? WHERE id = ?")
                 ->execute([$nuevo_monto, $id_detalle]);

            // No tocamos SG12: sólo retiramos de la caché TG el aviso que el
            // usuario acaba de resolver. La tarea lo volverá a insertar si la
            // fuente cambia nuevamente.
            $conn->prepare(
                "IF OBJECT_ID('dbo.CV3_AlertasCambios', 'U') IS NOT NULL
                 DELETE FROM dbo.CV3_AlertasCambios WHERE detalle_id = ? AND origen = ?"
            )->execute([$id_detalle, $detalle['origen']]);

            // 4. Recalcular totales del grupo
            $stmt = $conn->prepare(
                "SELECT SUM(CASE WHEN origen IN ('CG','TRANSITO','DIFERIDO') THEN monto ELSE 0 END) as total_cg,
                        SUM(CASE WHEN origen='TES' THEN monto ELSE 0 END) as total_tes
                 FROM Conciliacion_V3_Detalles WHERE grupo_id = ?"
            );
            $stmt->execute([$grupo_id]);
            $totales = $stmt->fetch(PDO::FETCH_ASSOC);
            $total_cg  = (float)$totales['total_cg'];
            $total_tes = (float)$totales['total_tes'];
            $diferencia = $total_tes - $total_cg;

            $conn->prepare(
                "UPDATE Conciliacion_V3_Grupos
                 SET total_sistema = ?, total_tesoreria = ?, diferencia = ?
                 WHERE id = ?"
            )->execute([$total_cg, $total_tes, $diferencia, $grupo_id]);

            $conn->commit();
            echo json_encode(['status' => 'success', 'diferencia' => $diferencia]);
        } catch (Exception $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 4b. DESHACER TODAS LAS CONCILIACIONES DEL MES V3
    //     POST /income/deshacer_mes_v3
    //     Body: { estacion_id, entidad_id, afiliacion, year, month }
    // -------------------------------------------------------------------------
    public function deshacer_mes_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);
        if (!isset($data['estacion_id'], $data['entidad_id'], $data['afiliacion'], $data['year'], $data['month'])) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros']); exit;
        }

        $sid   = (int)$data['estacion_id'];
        $eid   = (int)$data['entidad_id'];
        $afil  = trim($data['afiliacion']);
        $year  = (int)$data['year'];
        $month = (int)$data['month'];

        try {
            $conn = $this->v3_conn();
            $conn->beginTransaction();

            // Obtener todos los grupos del mes (excluye CERRADOS)
            $stmt = $conn->prepare(
                "SELECT id FROM Conciliacion_V3_Grupos
                 WHERE estacion_id = ? AND entidad_id = ? AND afiliacion = ?
                   AND YEAR(fecha_operativa) = ? AND MONTH(fecha_operativa) = ?
                   AND estado <> 'CERRADO'"
            );
            $stmt->execute([$sid, $eid, $afil, $year, $month]);
            $groupIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

            if (empty($groupIds)) {
                $conn->rollBack();
                echo json_encode(['status' => 'success', 'message' => 'No hay grupos para deshacer.', 'grupos_eliminados' => 0]);
                exit;
            }

            $chunks = array_chunk($groupIds, 500);
            foreach ($chunks as $chunk) {
                $placeholders = implode(',', array_fill(0, count($chunk), '?'));

                // 1. Reabrir tránsitos cerrados por estos grupos (sistema antiguo)
                $conn->prepare(
                    "UPDATE Conciliacion_V3_Transito
                     SET estado = 'PENDIENTE', grupo_id_cierre = NULL, fecha_cierre = NULL
                     WHERE grupo_id_cierre IN ($placeholders)"
                )->execute($chunk);

                // 2. Revertir CV3_Transito (mes destino)
                $conn->prepare(
                    "UPDATE CV3_Transito SET estado = 'PENDIENTE', conciliacion_id_dest = NULL
                     WHERE conciliacion_id_dest IN ($placeholders)"
                )->execute($chunk);

                // 3. Revertir CV3_Transito (mes origen)
                $conn->prepare(
                    "UPDATE CV3_Transito SET conciliacion_id_orig = NULL
                     WHERE conciliacion_id_orig IN ($placeholders)"
                )->execute($chunk);

                // 4. Revertir CV3_Diferido (día destino)
                $conn->prepare(
                    "UPDATE CV3_Diferido SET estado = 'PENDIENTE', conciliacion_id_dest = NULL
                     WHERE conciliacion_id_dest IN ($placeholders)"
                )->execute($chunk);

                // 5. Revertir CV3_Diferido (día origen)
                $conn->prepare(
                    "UPDATE CV3_Diferido SET conciliacion_id_orig = NULL
                     WHERE conciliacion_id_orig IN ($placeholders)"
                )->execute($chunk);

                $this->v3_ensure_diferido_tes_table($conn);
                $conn->prepare("UPDATE CV3_DiferidoTES SET estado='PENDIENTE', conciliacion_id_dest=NULL WHERE conciliacion_id_dest IN ($placeholders)")->execute($chunk);
                $conn->prepare("UPDATE CV3_DiferidoTES SET conciliacion_id_orig=NULL WHERE conciliacion_id_orig IN ($placeholders)")->execute($chunk);

                // 6. Borrar grupos (FK CASCADE elimina detalles)
                $conn->prepare("DELETE FROM Conciliacion_V3_Grupos WHERE id IN ($placeholders)")->execute($chunk);
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'grupos_eliminados' => count($groupIds)]);
        } catch (PDOException $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 5. CERRAR MES V3
    //    POST /income/cerrar_mes_v3
    //    Body: { estacion_id, entidad_id, afiliacion, mes (YYYY-MM),
    //            items_pendientes (int), nota_cierre (string) }
    //
    //    Lógica:
    //      a) Verifica que no exista cierre previo
    //      b) Si items_pendientes > 0 y nota_cierre vacía → error
    //      c) Totales de grupos conciliados del mes
    //      d) Total en tránsito desde CV3_Transito (mes_origen = mes, no CANCELADO)
    //      e) Inserta/actualiza Conciliacion_V3_CierreMes con nuevos campos
    //      f) Marca grupos del mes como CERRADO
    // -------------------------------------------------------------------------
    public function cerrar_mes_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data             = json_decode(file_get_contents('php://input'), true);
        $estacion_id      = (int)($data['estacion_id']     ?? 0);
        $entidad_id       = (int)($data['entidad_id']      ?? 0);
        $afiliacion       = trim($data['afiliacion']       ?? '');
        $mes              = trim($data['mes']              ?? '');
        $items_pendientes = (int)($data['items_pendientes'] ?? 0);
        $nota_cierre      = trim($data['nota_cierre']      ?? '');

        if (!$estacion_id || !$entidad_id || !$mes || !preg_match('/^\d{4}-\d{2}$/', $mes)) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetros inválidos']);
            exit;
        }

        // b) Si hay pendientes sin nota → rechazar
        if ($items_pendientes > 0 && $nota_cierre === '') {
            echo json_encode(['status' => 'error', 'message' => 'Hay ítems pendientes. Debes agregar una nota explicando el cierre.']);
            exit;
        }

        [$year, $month] = explode('-', $mes);

        try {
            $conn = $this->v3_conn();

            // Agregar columnas nuevas si no existen (migración segura)
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id=OBJECT_ID('Conciliacion_V3_CierreMes') AND name='total_diferencias')
                         ALTER TABLE Conciliacion_V3_CierreMes ADD total_diferencias DECIMAL(18,2) NULL");
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id=OBJECT_ID('Conciliacion_V3_CierreMes') AND name='items_pendientes')
                         ALTER TABLE Conciliacion_V3_CierreMes ADD items_pendientes INT NULL DEFAULT 0");
            $conn->exec("IF NOT EXISTS (SELECT * FROM sys.columns WHERE object_id=OBJECT_ID('Conciliacion_V3_CierreMes') AND name='nota_cierre')
                         ALTER TABLE Conciliacion_V3_CierreMes ADD nota_cierre NVARCHAR(500) NULL");

            $conn->beginTransaction();

            // a) Verificar cierre previo
            $stmtCheck = $conn->prepare(
                "SELECT id FROM Conciliacion_V3_CierreMes
                 WHERE estacion_id=? AND entidad_id=? AND afiliacion=? AND mes=?"
            );
            $stmtCheck->execute([$estacion_id, $entidad_id, $afiliacion, $mes]);
            if ($stmtCheck->fetch()) {
                $conn->rollBack();
                echo json_encode(['status' => 'error', 'message' => "El mes $mes ya fue cerrado."]);
                exit;
            }

            // c) Totales de grupos conciliados del mes
            $stmtTot = $conn->prepare(
                "SELECT ISNULL(SUM(total_sistema),0)        AS total_cg,
                        ISNULL(SUM(total_tesoreria),0)      AS total_tes,
                        ISNULL(SUM(CASE WHEN ABS(diferencia) > 0.01 THEN diferencia ELSE 0 END),0) AS total_diferencias
                 FROM Conciliacion_V3_Grupos
                 WHERE estacion_id=? AND entidad_id=?
                   AND (afiliacion=? OR (afiliacion IS NULL AND ?=''))
                   AND YEAR(fecha_operativa)=? AND MONTH(fecha_operativa)=?
                   AND estado='ACTIVO'"
            );
            $stmtTot->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $year, $month]);
            $totales = $stmtTot->fetch(PDO::FETCH_ASSOC);

            $total_cg         = (float)$totales['total_cg'];
            $total_tes        = (float)$totales['total_tes'];
            $total_diferencias = (float)$totales['total_diferencias'];

            // d) Total en tránsito desde CV3_Transito (tránsitos manuales de este mes)
            $stmtTr = $conn->prepare(
                "SELECT ISNULL(SUM(monto_transito),0) AS total_transito
                 FROM CV3_Transito
                 WHERE estacion_id=? AND entidad_id=? AND afiliacion=?
                   AND mes_origen=? AND estado != 'CANCELADO'"
            );
            $stmtTr->execute([$estacion_id, $entidad_id, $afiliacion, $mes]);
            $total_transito = (float)$stmtTr->fetchColumn();

            // e) Insertar registro de cierre
            $conn->prepare(
                "INSERT INTO Conciliacion_V3_CierreMes
                    (estacion_id, entidad_id, afiliacion, mes,
                     total_cg, total_depositado, total_transito,
                     total_diferencias, items_pendientes, nota_cierre)
                 VALUES (?,?,?,?,?,?,?,?,?,?)"
            )->execute([
                $estacion_id, $entidad_id, $afiliacion, $mes,
                $total_cg, $total_tes, $total_transito,
                $total_diferencias, $items_pendientes,
                $nota_cierre ?: null,
            ]);

            // f) Marcar grupos del mes como CERRADO
            $conn->prepare(
                "UPDATE Conciliacion_V3_Grupos
                 SET estado='CERRADO', mes_cierre=?
                 WHERE estacion_id=? AND entidad_id=?
                   AND (afiliacion=? OR (afiliacion IS NULL AND ?=''))
                   AND YEAR(fecha_operativa)=? AND MONTH(fecha_operativa)=?
                   AND estado='ACTIVO'"
            )->execute([$mes, $estacion_id, $entidad_id, $afiliacion, $afiliacion, $year, $month]);

            $conn->commit();

            echo json_encode([
                'status'           => 'success',
                'mes'              => $mes,
                'total_cg'         => $total_cg,
                'total_tes'        => $total_tes,
                'total_transito'   => $total_transito,
                'total_diferencias'=> $total_diferencias,
                'items_pendientes' => $items_pendientes,
            ]);

        } catch (Exception $e) {
            if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 6. TRÁNSITOS V3 PENDIENTES (aging para el mes actual)
    //    GET /income/get_transitos_v3_pendientes?estacion_id=&entidad_id=&afiliacion=
    // -------------------------------------------------------------------------
    public function get_transitos_v3_pendientes(): void {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)($_GET['entidad_id']  ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');

        if (!$estacion_id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta estacion_id']);
            exit;
        }

        try {
            $conn   = $this->v3_conn();
            $params = [$estacion_id];

            $sql = "SELECT id, mes_origen, fecha_cg, referencia_cg,
                           concepto, monto_pendiente, estado,
                           DATEDIFF(day, fecha_cg, GETDATE()) AS dias_antiguedad
                    FROM Conciliacion_V3_Transito
                    WHERE estacion_id = ? AND estado = 'PENDIENTE'";

            if ($entidad_id > 0) {
                $sql     .= ' AND entidad_id = ?';
                $params[] = $entidad_id;
            }
            if ($afiliacion !== '') {
                $sql     .= ' AND afiliacion = ?';
                $params[] = $afiliacion;
            }

            $sql .= ' ORDER BY fecha_cg ASC';

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($rows as &$r) {
                $r['fecha_cg']        = substr((string)$r['fecha_cg'], 0, 10);
                $r['monto_pendiente'] = (float)$r['monto_pendiente'];
                $r['dias_antiguedad'] = (int)$r['dias_antiguedad'];
            }

            echo json_encode(['status' => 'success', 'data' => $rows]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 7. SUMMARY V3 para el dashboard
    //    GET /income/get_summary_v3?year=&month=&estacion_id=&banco_id=&afiliacion=
    // -------------------------------------------------------------------------
    public function get_summary_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $year        = (int)($_GET['year']        ?? date('Y'));
        $month       = (int)($_GET['month']       ?? date('m'));
        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)($_GET['banco_id']    ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');

        try {
            $conn = $this->v3_conn();

            // ── filtro base ──────────────────────────────────────────────────
            $where  = " WHERE YEAR(G.fecha_operativa) = ? AND MONTH(G.fecha_operativa) = ? ";
            $params = [$year, $month];

            if ($estacion_id > 0) { $where .= ' AND G.estacion_id = ? '; $params[] = $estacion_id; }
            if ($entidad_id  > 0) { $where .= ' AND G.entidad_id  = ? '; $params[] = $entidad_id;  }
            if ($afiliacion !== '') { $where .= ' AND G.afiliacion = ? '; $params[] = $afiliacion;  }

            $from = " FROM Conciliacion_V3_Grupos G $where";

            // ── KPIs ─────────────────────────────────────────────────────────
            $totales = $conn->prepare(
                "SELECT ISNULL(SUM(total_sistema),0)   AS total_sistema,
                        ISNULL(SUM(total_tesoreria),0) AS total_tesoreria,
                        ISNULL(SUM(diferencia),0)      AS total_diferencia,
                        COUNT(G.id)                    AS total_grupos
                 $from"
            );
            $totales->execute($params);
            $kpis = $totales->fetch(PDO::FETCH_ASSOC);

            // ── Por día (solo días con diferencia) ───────────────────────────
            $stmtDias = $conn->prepare(
                "SELECT FORMAT(G.fecha_operativa,'yyyy-MM-dd') AS fecha,
                        COUNT(G.id)                AS count,
                        SUM(G.total_sistema)       AS sistema,
                        SUM(G.total_tesoreria)     AS tesoreria,
                        SUM(G.diferencia)          AS diferencia
                 $from
                 GROUP BY FORMAT(G.fecha_operativa,'yyyy-MM-dd')
                 HAVING SUM(G.diferencia) <> 0
                 ORDER BY fecha DESC"
            );
            $stmtDias->execute($params);
            $dias = $stmtDias->fetchAll(PDO::FETCH_ASSOC);

            // ── Por estación ─────────────────────────────────────────────────
            $stmtEst = $conn->prepare(
                "SELECT E.Nombre AS estacion,
                        SUM(G.total_sistema)   AS sistema,
                        SUM(G.total_tesoreria) AS tesoreria,
                        SUM(G.diferencia)      AS diferencia
                 FROM Conciliacion_V3_Grupos G
                 LEFT JOIN Estaciones E ON E.Codigo = G.estacion_id
                 $where
                 GROUP BY E.Nombre
                 HAVING SUM(G.diferencia) <> 0
                 ORDER BY E.Nombre"
            );
            $stmtEst->execute($params);
            $estaciones = $stmtEst->fetchAll(PDO::FETCH_ASSOC);

            // ── Por banco ────────────────────────────────────────────────────
            $stmtBanco = $conn->prepare(
                "SELECT TE.Nombre AS banco,
                        ISNULL(G.afiliacion,'Sin Afil.') AS afiliacion,
                        SUM(G.total_sistema)   AS sistema,
                        SUM(G.total_tesoreria) AS tesoreria,
                        SUM(G.diferencia)      AS diferencia
                 FROM Conciliacion_V3_Grupos G
                 LEFT JOIN Tesoreria_Entidad TE ON TE.id = G.entidad_id
                 $where
                 GROUP BY TE.Nombre, G.afiliacion
                 HAVING SUM(G.diferencia) <> 0
                 ORDER BY TE.Nombre"
            );
            $stmtBanco->execute($params);
            $bancos = $stmtBanco->fetchAll(PDO::FETCH_ASSOC);

            // ── Estado de cierre del mes ─────────────────────────────────────
            $stmtCierre = $conn->prepare(
                "SELECT mes, total_cg, total_depositado, total_transito, estado, fecha_cierre
                 FROM Conciliacion_V3_CierreMes
                 WHERE estacion_id = ? AND YEAR(fecha_cierre) = ? AND MONTH(fecha_cierre) = ?
                   AND entidad_id = ?"
            );
            $stmtCierre->execute([$estacion_id, $year, $month, $entidad_id]);
            $cierre = $stmtCierre->fetch(PDO::FETCH_ASSOC) ?: null;

            echo json_encode([
                'status'     => 'success',
                'totales'    => $kpis,
                'dias'       => $dias,
                'estaciones' => $estaciones,
                'bancos'     => $bancos,
                'cierre_mes' => $cierre,
            ]);

        } catch (Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 8. PREVIEW ANTES DE CERRAR MES (cuánto iría a tránsito)
    //    GET /income/preview_cierre_v3?estacion_id=&entidad_id=&afiliacion=&mes=YYYY-MM
    // -------------------------------------------------------------------------
    public function preview_cierre_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)($_GET['entidad_id']  ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');
        $mes         = trim($_GET['mes']           ?? '');

        if (!$estacion_id || !$entidad_id || !$mes) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros']);
            exit;
        }

        [$year, $month] = explode('-', $mes);

        try {
            $conn = $this->v3_conn();

            // ¿Ya cerrado?
            $stmtC = $conn->prepare(
                "SELECT id FROM Conciliacion_V3_CierreMes
                 WHERE estacion_id=? AND entidad_id=? AND afiliacion=? AND mes=?"
            );
            $stmtC->execute([$estacion_id, $entidad_id, $afiliacion, $mes]);
            $ya_cerrado = (bool)$stmtC->fetch();

            // Totales de grupos conciliados del mes
            $stmtT = $conn->prepare(
                "SELECT ISNULL(SUM(total_sistema),0)        AS total_cg,
                        ISNULL(SUM(total_tesoreria),0)      AS total_tes,
                        ISNULL(SUM(CASE WHEN ABS(diferencia) > 0.01 THEN diferencia ELSE 0 END),0) AS total_diferencias,
                        COUNT(id)                           AS total_grupos
                 FROM Conciliacion_V3_Grupos
                 WHERE estacion_id=? AND entidad_id=?
                   AND (afiliacion=? OR (afiliacion IS NULL AND ?=''))
                   AND YEAR(fecha_operativa)=? AND MONTH(fecha_operativa)=?
                   AND estado='ACTIVO'"
            );
            $stmtT->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $year, $month]);
            $t = $stmtT->fetch(PDO::FETCH_ASSOC);

            // Total en tránsito desde CV3_Transito
            $stmtTr = $conn->prepare(
                "SELECT ISNULL(SUM(monto_transito),0) AS total_transito,
                        COUNT(id)                     AS n_transitos
                 FROM CV3_Transito
                 WHERE estacion_id=? AND entidad_id=? AND afiliacion=?
                   AND mes_origen=? AND estado != 'CANCELADO'"
            );
            $stmtTr->execute([$estacion_id, $entidad_id, $afiliacion, $mes]);
            $tr = $stmtTr->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'status'           => 'success',
                'ya_cerrado'       => $ya_cerrado,
                'total_cg'         => (float)$t['total_cg'],
                'total_tes'        => (float)$t['total_tes'],
                'total_diferencias'=> (float)$t['total_diferencias'],
                'total_grupos'     => (int)$t['total_grupos'],
                'total_transito'   => (float)$tr['total_transito'],
                'n_transitos'      => (int)$tr['n_transitos'],
            ]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 9. LISTADO DE CIERRES DE MES V3
    //    GET /income/get_cierres_v3?estacion_id=&entidad_id=&afiliacion=
    // -------------------------------------------------------------------------
    public function get_cierres_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)($_GET['entidad_id']  ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');

        if (!$estacion_id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta estacion_id']);
            exit;
        }

        try {
            $conn   = $this->v3_conn();
            $where  = 'WHERE C.estacion_id = ?';
            $params = [$estacion_id];

            if ($entidad_id > 0) { $where .= ' AND C.entidad_id = ?'; $params[] = $entidad_id; }
            if ($afiliacion !== '') { $where .= ' AND C.afiliacion = ?'; $params[] = $afiliacion; }

            $sql = "SELECT C.mes, C.afiliacion,
                           ISNULL(TE.Nombre, 'Banco ' + CAST(C.entidad_id AS VARCHAR)) AS banco,
                           C.total_cg, C.total_depositado, C.total_transito,
                           C.estado, C.fecha_cierre
                    FROM Conciliacion_V3_CierreMes C
                    LEFT JOIN Tesoreria_Entidad TE ON TE.id = C.entidad_id
                    $where
                    ORDER BY C.mes DESC, TE.Nombre, C.afiliacion";

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $data = [];
            foreach ($rows as $r) {
                $data[] = [
                    'mes'             => $r['mes'],
                    'banco'           => $r['banco'],
                    'afiliacion'      => $r['afiliacion'],
                    'total_cg'        => (float)$r['total_cg'],
                    'total_depositado'=> (float)$r['total_depositado'],
                    'total_transito'  => (float)$r['total_transito'],
                    'estado'          => $r['estado'],
                    'fecha_cierre'    => substr((string)$r['fecha_cierre'], 0, 10),
                ];
            }

            echo json_encode(['status' => 'success', 'data' => $data]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 14. CREAR TRÁNSITO PARA DÍA COMPLETO (batch)
    //     POST /income/crear_transito_dia_v3
    //     Body: { estacion_id, entidad_id, afiliacion, mes_origen, mes_destino,
    //             monto_transito_total, descripcion,
    //             cortes: [{ref, monto_corte, concepto, cg_fecha}, ...] }
    //     Distribuye monto_transito_total proporcionalmente entre los cortes.
    // -------------------------------------------------------------------------
    public function crear_transito_dia_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);

        $estacion_id        = (int)($data['estacion_id']         ?? 0);
        $entidad_id         = (int)($data['entidad_id']          ?? 0);
        $afiliacion         = trim($data['afiliacion']           ?? '');
        $mes_origen         = trim($data['mes_origen']           ?? '');
        $mes_destino        = trim($data['mes_destino']          ?? '');
        $monto_trans_total  = (float)($data['monto_transito_total'] ?? 0);
        $descripcion        = trim($data['descripcion']          ?? '');
        $cortes             = $data['cortes']                    ?? [];

        if (!$estacion_id || !$entidad_id || !$mes_origen || !$mes_destino || empty($cortes) || $monto_trans_total <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos']);
            exit;
        }

        $total_cortes = array_sum(array_map(fn($c) => (float)($c['monto_corte'] ?? 0), $cortes));
        if ($total_cortes <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Total de cortes inválido']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $this->v3_ensure_transito_table($conn);

            // Verificar mes origen no cerrado
            $cm = $conn->prepare("
                SELECT id FROM Conciliacion_V3_CierreMes
                WHERE estacion_id = ? AND entidad_id = ?
                  AND (afiliacion = ? OR (afiliacion IS NULL AND ? = ''))
                  AND mes = ?
            ");
            $cm->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $mes_origen]);
            if ($cm->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'El mes origen ya está cerrado']);
                exit;
            }

            $conn->beginTransaction();

            $stmt = $conn->prepare("
                INSERT INTO CV3_Transito
                    (estacion_id, entidad_id, afiliacion, corte_ref_id, cg_fecha,
                     mes_origen, mes_destino, monto_corte, monto_transito, monto_efectivo,
                     concepto, descripcion, estado)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'PENDIENTE')
            ");

            // Pre-filtrar cortes válidos (sin tránsito activo) para poder identificar el último
            $cortes_validos = [];
            foreach ($cortes as $corte) {
                $ref         = trim($corte['ref']       ?? '');
                $monto_corte = (float)($corte['monto_corte'] ?? 0);
                if (!$ref || $monto_corte <= 0) continue;

                $ck = $conn->prepare("
                    SELECT id FROM CV3_Transito
                    WHERE estacion_id = ? AND entidad_id = ? AND afiliacion = ?
                      AND corte_ref_id = ? AND estado != 'CANCELADO'
                ");
                $ck->execute([$estacion_id, $entidad_id, $afiliacion, $ref]);
                if ($ck->fetch()) continue;

                $cortes_validos[] = $corte;
            }

            $ids_creados        = [];
            $suma_transito      = 0.0;
            $n_validos          = count($cortes_validos);

            foreach ($cortes_validos as $i => $corte) {
                $ref          = trim($corte['ref']       ?? '');
                $monto_corte  = (float)($corte['monto_corte'] ?? 0);
                $concepto     = trim($corte['concepto']  ?? '');
                $cg_fecha     = trim($corte['cg_fecha']  ?? '');

                if ($i === $n_validos - 1) {
                    // Último ítem: asignar el resto exacto para que la suma sea perfecta
                    $monto_transito = round($monto_trans_total - $suma_transito, 2);
                } else {
                    $proporcion     = $monto_corte / $total_cortes;
                    $monto_transito = round($monto_trans_total * $proporcion, 2);
                }

                // Asegurar que monto_transito no supere el corte individual
                if ($monto_transito > $monto_corte) { $monto_transito = $monto_corte; }
                $monto_transito = round($monto_transito, 2);
                $monto_efectivo = round($monto_corte - $monto_transito, 2);
                $suma_transito  = round($suma_transito + $monto_transito, 2);

                $stmt->execute([
                    $estacion_id, $entidad_id, $afiliacion, $ref, $cg_fecha,
                    $mes_origen, $mes_destino, $monto_corte, $monto_transito, $monto_efectivo,
                    $concepto, $descripcion
                ]);

                $ids_creados[] = (int)$conn->query("SELECT @@IDENTITY")->fetchColumn();
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'creados' => count($ids_creados), 'ids' => $ids_creados]);

        } catch (PDOException $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // HELPER PRIVADO: Crea tabla CV3_Transito si no existe
    // -------------------------------------------------------------------------
    private function v3_ensure_transito_table(PDO $conn): void {
        $conn->exec("
            IF NOT EXISTS (SELECT * FROM sys.objects WHERE name = 'CV3_Transito' AND type = 'U')
            CREATE TABLE CV3_Transito (
                id                   INT IDENTITY(1,1) PRIMARY KEY,
                estacion_id          INT NOT NULL,
                entidad_id           INT NOT NULL,
                afiliacion           VARCHAR(50) NOT NULL,
                corte_ref_id         VARCHAR(200) NOT NULL,
                cg_fecha             DATE NOT NULL,
                mes_origen           VARCHAR(7) NOT NULL,
                mes_destino          VARCHAR(7) NOT NULL,
                monto_corte          DECIMAL(18,2) NOT NULL,
                monto_transito       DECIMAL(18,2) NOT NULL,
                monto_efectivo       DECIMAL(18,2) NOT NULL,
                concepto             VARCHAR(200),
                descripcion          VARCHAR(300),
                estado               VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
                conciliacion_id_orig INT NULL,
                conciliacion_id_dest INT NULL,
                created_at           DATETIME DEFAULT GETDATE(),
                created_by           INT NULL
            )
        ");
    }

    // -------------------------------------------------------------------------
    // 10b. REABRIR MES V3
    //      POST /income/reabrir_mes_v3
    //      Body: { estacion_id, entidad_id, afiliacion, mes (YYYY-MM) }
    //      Lógica:
    //        a) Verifica que el mes esté cerrado
    //        b) Reactiva grupos CERRADO → ACTIVO, borra mes_cierre
    //        c) Elimina registro de Conciliacion_V3_CierreMes
    //        No toca CV3_Transito ni conciliaciones individuales
    // -------------------------------------------------------------------------
    public function reabrir_mes_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data        = json_decode(file_get_contents('php://input'), true);
        $estacion_id = (int)($data['estacion_id'] ?? 0);
        $entidad_id  = (int)($data['entidad_id']  ?? 0);
        $afiliacion  = trim($data['afiliacion']   ?? '');
        $mes         = trim($data['mes']           ?? '');

        if (!$estacion_id || !$entidad_id || !$mes || !preg_match('/^\d{4}-\d{2}$/', $mes)) {
            echo json_encode(['status' => 'error', 'message' => 'Parámetros inválidos']);
            exit;
        }

        [$year, $month] = explode('-', $mes);

        try {
            $conn = $this->v3_conn();
            $conn->beginTransaction();

            // a) Verificar que esté cerrado
            $stmtC = $conn->prepare(
                "SELECT id FROM Conciliacion_V3_CierreMes
                 WHERE estacion_id=? AND entidad_id=? AND afiliacion=? AND mes=?"
            );
            $stmtC->execute([$estacion_id, $entidad_id, $afiliacion, $mes]);
            if (!$stmtC->fetch()) {
                $conn->rollBack();
                echo json_encode(['status' => 'error', 'message' => "El mes $mes no está cerrado."]);
                exit;
            }

            // b) Reactivar grupos
            $stmtUp = $conn->prepare(
                "UPDATE Conciliacion_V3_Grupos
                 SET estado='ACTIVO', mes_cierre=NULL
                 WHERE estacion_id=? AND entidad_id=?
                   AND (afiliacion=? OR (afiliacion IS NULL AND ?=''))
                   AND YEAR(fecha_operativa)=? AND MONTH(fecha_operativa)=?
                   AND estado='CERRADO'"
            );
            $stmtUp->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $year, $month]);
            $gruposReactivados = $stmtUp->rowCount();

            // c) Eliminar registro de cierre
            $conn->prepare(
                "DELETE FROM Conciliacion_V3_CierreMes
                 WHERE estacion_id=? AND entidad_id=? AND afiliacion=? AND mes=?"
            )->execute([$estacion_id, $entidad_id, $afiliacion, $mes]);

            $conn->commit();
            echo json_encode([
                'status'              => 'success',
                'mes'                 => $mes,
                'grupos_reactivados'  => $gruposReactivados,
            ]);

        } catch (Exception $e) {
            if (isset($conn) && $conn->inTransaction()) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 10. TRÁNSITOS CG V3 — OBTENER PARA MES
    //     GET /income/get_transitos_cg_v3
    //     Params: estacion_id, entidad_id, afiliacion, year, month
    //     Returns:
    //       en_transito: cortes del mes origen que ya tienen tránsito creado
    //       fakes:       registros fake del mes destino (para mostrar en panel CG)
    // -------------------------------------------------------------------------
    public function get_transitos_cg_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)($_GET['entidad_id']  ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');
        $year        = (int)($_GET['year']        ?? date('Y'));
        $month       = (int)($_GET['month']       ?? date('m'));

        if (!$estacion_id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta estacion_id']);
            exit;
        }

        $mes = sprintf('%04d-%02d', $year, $month);

        try {
            $conn = $this->v3_conn();
            $this->v3_ensure_transito_table($conn);

            $af = $afiliacion !== '' ? ' AND afiliacion = ?' : '';

            // Cortes con tránsito en el mes origen actual
            $p1 = [$estacion_id, $entidad_id];
            if ($afiliacion !== '') $p1[] = $afiliacion;
            $p1[] = $mes;

            $s1 = $conn->prepare("
                SELECT id, corte_ref_id, cg_fecha, mes_origen, mes_destino,
                       monto_corte, monto_transito, monto_efectivo,
                       concepto, descripcion, estado,
                       conciliacion_id_orig, conciliacion_id_dest
                FROM CV3_Transito
                WHERE estacion_id = ? AND entidad_id = ? $af
                  AND mes_origen = ? AND estado != 'CANCELADO'
                ORDER BY cg_fecha ASC
            ");
            $s1->execute($p1);
            $enTransito = $s1->fetchAll(PDO::FETCH_ASSOC);

            // Fake CG items para el mes destino actual
            $p2 = [$estacion_id, $entidad_id];
            if ($afiliacion !== '') $p2[] = $afiliacion;
            $p2[] = $mes;

            $s2 = $conn->prepare("
                SELECT id, corte_ref_id, cg_fecha, mes_origen, mes_destino,
                       monto_corte, monto_transito, monto_efectivo,
                       concepto, descripcion, estado,
                       conciliacion_id_orig, conciliacion_id_dest
                FROM CV3_Transito
                WHERE estacion_id = ? AND entidad_id = ? $af
                  AND mes_destino = ? AND estado != 'CANCELADO'
                ORDER BY cg_fecha ASC
            ");
            $s2->execute($p2);
            $fakes = $s2->fetchAll(PDO::FETCH_ASSOC);

            $fmtRow = function (&$r) {
                $r['cg_fecha']       = substr((string)$r['cg_fecha'], 0, 10);
                $r['monto_corte']    = (float)$r['monto_corte'];
                $r['monto_transito'] = (float)$r['monto_transito'];
                $r['monto_efectivo'] = (float)$r['monto_efectivo'];
            };
            foreach ($enTransito as &$r) $fmtRow($r);
            foreach ($fakes    as &$r) $fmtRow($r);

            echo json_encode(['status' => 'success', 'en_transito' => $enTransito, 'fakes' => $fakes]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 11. CALCULAR SUGERENCIA DE MONTO DE TRÁNSITO
    //     GET /income/calcular_transito_v3
    //     Params: entidad_id, afiliacion, cg_fecha (YYYY-MM-DD), mes_destino (YYYY-MM)
    //     Consulta banco_* para transacciones cuyo Fecha_Transaccion = cg_fecha
    //     y cuyo Fecha_Deposito está en mes_destino.
    // -------------------------------------------------------------------------
    public function calcular_transito_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $entidad_id  = (int)($_GET['entidad_id']  ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');
        $cg_fecha    = trim($_GET['cg_fecha']     ?? '');
        $mes_destino = trim($_GET['mes_destino']  ?? '');

        if (!$entidad_id || !$afiliacion || !$cg_fecha || !$mes_destino) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros']);
            exit;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $cg_fecha) || !preg_match('/^\d{4}-\d{2}$/', $mes_destino)) {
            echo json_encode(['status' => 'error', 'message' => 'Formato de fecha/mes inválido']);
            exit;
        }

        [$yd, $md] = explode('-', $mes_destino);

        $tablaMap = [1 => 'banco_getnet', 3 => 'banco_amex', 4 => 'banco_banorte', 5 => 'banco_bbva', 13 => 'banco_afirme'];
        $tabla = $tablaMap[$entidad_id] ?? null;

        if (!$tabla) {
            echo json_encode(['status' => 'error', 'message' => 'Entidad no soportada']);
            exit;
        }

        try {
            $conn = $this->v3_conn();

            $afil_parts   = array_map('trim', preg_split('/[,\/]/', $afiliacion));
            $placeholders = implode(',', array_fill(0, count($afil_parts), '?'));
            $params       = array_merge([$cg_fecha, (int)$yd, (int)$md], $afil_parts);

            $sql = "SELECT Monto, Fecha_Transaccion, Fecha_Deposito, Afiliacion, Terminal, Hora, Codigo_Autorizacion
                    FROM $tabla
                    WHERE CONVERT(DATE, Fecha_Transaccion) = ?
                      AND YEAR(Fecha_Deposito)             = ?
                      AND MONTH(Fecha_Deposito)            = ?
                      AND LTRIM(RTRIM(Afiliacion)) IN ($placeholders)
                    ORDER BY Fecha_Transaccion ASC";

            $stmt = $conn->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $total   = 0.0;
            $detalle = [];
            foreach ($rows as $r) {
                $m = (float)$r['Monto'];
                $total += $m;
                $detalle[] = [
                    'monto'     => $m,
                    'fecha_tx'  => substr((string)$r['Fecha_Transaccion'], 0, 10),
                    'fecha_dep' => substr((string)$r['Fecha_Deposito'],   0, 10),
                    'terminal'  => $r['Terminal'],
                    'hora'      => $r['Hora'],
                    'auth'      => $r['Codigo_Autorizacion'],
                ];
            }

            echo json_encode(['status' => 'success', 'total' => round($total, 2), 'n_tx' => count($rows), 'detalle' => $detalle]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 12. CREAR TRÁNSITO CG V3
    //     POST /income/crear_transito_v3
    //     Body: { estacion_id, entidad_id, afiliacion, corte_ref_id, cg_fecha,
    //             mes_origen, mes_destino, monto_corte, monto_transito, concepto, descripcion }
    // -------------------------------------------------------------------------
    public function crear_transito_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);

        $required = ['estacion_id','entidad_id','afiliacion','corte_ref_id','cg_fecha',
                     'mes_origen','mes_destino','monto_corte','monto_transito'];
        foreach ($required as $k) {
            if (!isset($data[$k]) || $data[$k] === '') {
                echo json_encode(['status' => 'error', 'message' => "Falta campo: $k"]);
                exit;
            }
        }

        $estacion_id    = (int)$data['estacion_id'];
        $entidad_id     = (int)$data['entidad_id'];
        $afiliacion     = trim($data['afiliacion']);
        $corte_ref_id   = trim($data['corte_ref_id']);
        $cg_fecha       = trim($data['cg_fecha']);
        $mes_origen     = trim($data['mes_origen']);
        $mes_destino    = trim($data['mes_destino']);
        $monto_corte    = (float)$data['monto_corte'];
        $monto_transito = (float)$data['monto_transito'];
        $concepto       = trim($data['concepto']    ?? '');
        $descripcion    = trim($data['descripcion'] ?? '');

        if ($monto_transito <= 0 || $monto_transito > $monto_corte + 0.01) {
            echo json_encode(['status' => 'error', 'message' => 'Monto de tránsito inválido']);
            exit;
        }

        $monto_efectivo = round($monto_corte - $monto_transito, 2);

        try {
            $conn = $this->v3_conn();
            $this->v3_ensure_transito_table($conn);

            // Verificar que no existe ya un tránsito activo para este corte
            $ck = $conn->prepare("
                SELECT id FROM CV3_Transito
                WHERE estacion_id = ? AND entidad_id = ? AND afiliacion = ?
                  AND corte_ref_id = ? AND estado != 'CANCELADO'
            ");
            $ck->execute([$estacion_id, $entidad_id, $afiliacion, $corte_ref_id]);
            if ($ck->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'Este corte ya tiene un tránsito activo']);
                exit;
            }

            // Verificar que el mes origen no está cerrado
            $cm = $conn->prepare("
                SELECT id FROM Conciliacion_V3_CierreMes
                WHERE estacion_id = ? AND entidad_id = ?
                  AND (afiliacion = ? OR (afiliacion IS NULL AND ? = ''))
                  AND mes = ?
            ");
            $cm->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $mes_origen]);
            if ($cm->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'El mes origen ya está cerrado']);
                exit;
            }

            $conn->prepare("
                INSERT INTO CV3_Transito
                    (estacion_id, entidad_id, afiliacion, corte_ref_id, cg_fecha,
                     mes_origen, mes_destino, monto_corte, monto_transito, monto_efectivo,
                     concepto, descripcion, estado)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,?,'PENDIENTE')
            ")->execute([
                $estacion_id, $entidad_id, $afiliacion, $corte_ref_id, $cg_fecha,
                $mes_origen, $mes_destino, $monto_corte, $monto_transito, $monto_efectivo,
                $concepto, $descripcion
            ]);

            $id = (int)$conn->query("SELECT @@IDENTITY")->fetchColumn();

            echo json_encode(['status' => 'success', 'id' => $id, 'monto_efectivo' => $monto_efectivo]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // 13. CANCELAR TRÁNSITO CG V3
    //     POST /income/cancelar_transito_v3   Body: { id }
    // -------------------------------------------------------------------------
    public function cancelar_transito_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);
        $id   = (int)($data['id'] ?? 0);

        if (!$id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta id']);
            exit;
        }

        try {
            $conn = $this->v3_conn();

            $s = $conn->prepare("SELECT * FROM CV3_Transito WHERE id = ?");
            $s->execute([$id]);
            $t = $s->fetch(PDO::FETCH_ASSOC);

            if (!$t) {
                echo json_encode(['status' => 'error', 'message' => 'Tránsito no encontrado']);
                exit;
            }
            if ($t['estado'] !== 'PENDIENTE') {
                echo json_encode(['status' => 'error', 'message' => 'Solo se puede cancelar un tránsito PENDIENTE']);
                exit;
            }

            // Verificar que ningún mes involucrado está cerrado
            $ck = $conn->prepare("
                SELECT id FROM Conciliacion_V3_CierreMes
                WHERE estacion_id = ? AND entidad_id = ?
                  AND (afiliacion = ? OR (afiliacion IS NULL AND ? = ''))
                  AND mes IN (?,?)
            ");
            $ck->execute([(int)$t['estacion_id'], (int)$t['entidad_id'], $t['afiliacion'], $t['afiliacion'], $t['mes_origen'], $t['mes_destino']]);
            if ($ck->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'No se puede cancelar: uno de los meses ya está cerrado']);
                exit;
            }

            $conn->prepare("UPDATE CV3_Transito SET estado = 'CANCELADO' WHERE id = ?")->execute([$id]);

            echo json_encode(['status' => 'success']);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // D I F E R I D O S   C G   V 3
    // =========================================================================

    private function v3_ensure_diferido_table(PDO $conn): void {
        $conn->exec("
            IF NOT EXISTS (SELECT * FROM sys.objects WHERE name = 'CV3_Diferido' AND type = 'U')
            CREATE TABLE CV3_Diferido (
                id                   INT IDENTITY(1,1) PRIMARY KEY,
                estacion_id          INT NOT NULL,
                entidad_id           INT NOT NULL,
                afiliacion           VARCHAR(50) NOT NULL,
                corte_ref_id         VARCHAR(200) NOT NULL,
                cg_fecha_origen      DATE NOT NULL,
                cg_fecha_destino     DATE NOT NULL,
                mes                  VARCHAR(7) NOT NULL,
                monto_corte          DECIMAL(18,2) NOT NULL,
                monto_diferido       DECIMAL(18,2) NOT NULL,
                concepto             VARCHAR(200),
                descripcion          VARCHAR(300),
                estado               VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
                conciliacion_id_orig INT NULL,
                conciliacion_id_dest INT NULL,
                created_at           DATETIME DEFAULT GETDATE(),
                created_by           INT NULL
            )
        ");
    }

    private function v3_ensure_diferido_tes_table(PDO $conn): void {
        $conn->exec("IF NOT EXISTS (SELECT 1 FROM sys.objects WHERE name='CV3_DiferidoTES' AND type='U')
            CREATE TABLE dbo.CV3_DiferidoTES (
                id INT IDENTITY(1,1) PRIMARY KEY,
                estacion_id INT NOT NULL, entidad_id INT NOT NULL,
                afiliacion VARCHAR(50) NOT NULL, referencia VARCHAR(200) NOT NULL,
                fecha_origen DATE NOT NULL, fecha_destino DATE NOT NULL, mes VARCHAR(7) NOT NULL,
                monto_corte DECIMAL(18,2) NOT NULL, monto_diferido DECIMAL(18,2) NOT NULL,
                concepto VARCHAR(200) NULL, descripcion VARCHAR(300) NULL,
                estado VARCHAR(20) NOT NULL DEFAULT 'PENDIENTE',
                conciliacion_id_orig INT NULL, conciliacion_id_dest INT NULL,
                created_at DATETIME DEFAULT GETDATE(), created_by INT NULL
            )");
    }

    private function v3_assert_mes_abierto(PDO $conn, int $sid, int $eid, string $afil, string $mes): void {
        $s = $conn->prepare("SELECT TOP 1 id FROM Conciliacion_V3_CierreMes WHERE estacion_id=? AND entidad_id=? AND afiliacion=? AND mes=?");
        $s->execute([$sid, $eid, $afil, $mes]);
        if ($s->fetchColumn()) throw new Exception('El mes ya está cerrado.');
    }

    private function v3_validate_diferido_tes_group(PDO $conn, array $origIds, array $destIds, int $sid, int $eid, array $tesRows, string $mes): array {
        if (count($origIds) !== count(array_unique(array_map('intval', $origIds))) || count($destIds) !== count(array_unique(array_map('intval', $destIds)))) throw new Exception('IDs de diferido TES duplicados.');
        $origIds = array_values(array_unique(array_filter(array_map('intval', $origIds))));
        $submittedOrigIds = $origIds;
        $destIds = array_values(array_unique(array_filter(array_map('intval', $destIds))));
        // Origin split IDs are derived from validated source references below;
        // client IDs do not determine which source row owns a split.
        $origIds = [];
        $validatedOriginRowsByRef = [];

        // Si se concilia el depósito origen, debe conservar exactamente el
        // principal disponible y declarar todos los splits activos de ese ref.
        $sourceRows = array_values(array_filter($tesRows, static fn($row) => ($row['tipo'] ?? 'TES') !== 'TES_DIFERIDO'));
        $sourceRefs = array_values(array_unique(array_filter(array_map(
            static fn($row) => trim((string)($row['ref'] ?? '')),
            $sourceRows
        ))));
        if ($sourceRefs) {
            $ph = implode(',', array_fill(0, count($sourceRefs), '?'));
            $active = $conn->prepare("SELECT id, referencia, monto_diferido, fecha_origen FROM CV3_DiferidoTES WITH (UPDLOCK,HOLDLOCK)
                WHERE estacion_id=? AND entidad_id=? AND afiliacion='9990624' AND mes=?
                  AND estado<>'CANCELADO' AND referencia IN ($ph)");
            $active->execute(array_merge([$sid, $eid, $mes], $sourceRefs));
            $activeByRef = [];
            foreach ($active->fetchAll(PDO::FETCH_ASSOC) as $split) $activeByRef[trim((string)$split['referencia'])][] = $split;

            foreach ($sourceRows as $row) {
                $ref = trim((string)($row['ref'] ?? ''));
                $splits = $activeByRef[$ref] ?? [];
                if (!$splits) continue;
                if (isset($validatedOriginRowsByRef[$ref])) throw new Exception('El depósito TES origen está duplicado en el detalle.');

                if (!preg_match('/^mb_(\d+)$/', $ref, $m)) throw new Exception('Referencia TES origen inválida.');
                $source = $conn->prepare("SELECT TOP 1 abono, fecha FROM [TG].[dbo].[movimientos_bancarios]
                    WHERE banco='BANKAOOL' AND id=? AND abono>0 AND YEAR(fecha)=? AND MONTH(fecha)=?
                      AND (UPPER(LTRIM(descripcion)) LIKE 'DEBITO%' OR UPPER(LTRIM(descripcion)) LIKE 'CREDITO%'
                        OR UPPER(LTRIM(descripcion)) LIKE 'AMEX%' OR UPPER(LTRIM(descripcion)) LIKE 'INTERNAC%'
                        OR UPPER(LTRIM(descripcion)) LIKE 'ABONO POR SPEI%')");
                $source->execute([(int)$m[1], (int)substr($mes, 0, 4), (int)substr($mes, 5, 2)]);
                $movement = $source->fetch(PDO::FETCH_ASSOC);
                if (!$movement) throw new Exception('No se encontró el movimiento TES origen.');
                $movementDate = $movement['fecha'] instanceof DateTime ? $movement['fecha']->format('Y-m-d') : substr((string)$movement['fecha'], 0, 10);
                $splitTotal = array_sum(array_map(static fn($split) => (float)$split['monto_diferido'], $splits));
                $remaining = round((float)$movement['abono'] - $splitTotal, 2);
                if (substr((string)($row['fecha'] ?? ''), 0, 10) !== $movementDate
                    || abs(round((float)($row['monto'] ?? 0), 2) - $remaining) > 0.005) {
                    throw new Exception('TES origen ' . $ref . ' debe coincidir con su fecha y saldo residual.');
                }
                $validatedOriginRowsByRef[$ref] = $row;
                foreach ($splits as $split) $origIds[] = (int)$split['id'];
            }
        }

        $origIds = array_values(array_unique($origIds));
        if (array_diff($submittedOrigIds, $origIds)) throw new Exception('IDs de diferido TES origen no corresponden a los depósitos validados.');

        foreach ([[$origIds, 'origen'], [$destIds, 'destino']] as [$ids, $kind]) {
            if (!$ids) continue;
            if (count($ids) !== count($kind === 'origen' ? $origIds : $destIds)) throw new Exception('IDs de diferido TES inválidos.');
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $s = $conn->prepare("SELECT id, estacion_id, entidad_id, afiliacion, mes, referencia, fecha_origen, fecha_destino, monto_diferido, estado, conciliacion_id_orig, conciliacion_id_dest FROM CV3_DiferidoTES WITH (UPDLOCK,HOLDLOCK) WHERE id IN ($ph)");
            $s->execute($ids);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);
            if (count($rows) !== count($ids)) throw new Exception('Diferido TES no encontrado.');
            foreach ($rows as $r) {
                if ((int)$r['estacion_id'] !== $sid || (int)$r['entidad_id'] !== $eid || $r['afiliacion'] !== '9990624' || $r['mes'] !== $mes || $r['estado'] === 'CANCELADO') throw new Exception('Diferido TES no disponible para esta conciliación.');
                if ($kind === 'origen' && !empty($r['conciliacion_id_orig'])) throw new Exception('El saldo origen ya fue conciliado.');
                if ($kind === 'destino' && !empty($r['conciliacion_id_dest'])) throw new Exception('El fake destino ya fue conciliado.');
                if ($kind === 'origen') {
                    // The source row was already checked above against the bank
                    // movement date and residual amount. Its split IDs were
                    // derived from that validated reference, so matching it a
                    // second time here is redundant and can fail on SQL values
                    // with trailing whitespace in referencia.
                    $ref = trim((string)$r['referencia']);
                    if (!isset($validatedOriginRowsByRef[$ref])) {
                        throw new Exception('El origen del diferido TES ' . (int)$r['id'] . ' no corresponde a un depósito TES validado.');
                    }
                    continue;
                }

                $matching = false;
                foreach ($tesRows as $row) {
                    $rowIds = ($row['tipo'] ?? '') === 'TES_DIFERIDO' ? ($row['diferido_tes_ids'] ?? []) : [];
                    if (!in_array((int)$r['id'], array_map('intval', (array)$rowIds), true)) continue;
                    $expectedDate = substr((string)$r['fecha_destino'], 0, 10);
                    if (substr((string)($row['fecha'] ?? ''), 0, 10) !== $expectedDate) continue;
                    $expectedRef = 'diferido_tes_' . (int)$r['id'];
                    if ((string)($row['ref'] ?? '') !== $expectedRef) continue;
                    if (abs((float)($row['monto'] ?? 0) - (float)$r['monto_diferido']) > 0.005) continue;
                    $matching = true; break;
                }
                if (!$matching) throw new Exception('Diferido TES ' . (int)$r['id'] . ' no coincide con referencia, fecha o importe esperado.');
            }
        }

        return $origIds;
    }

    // Piloto TES: consulta de saldos divididos para afiliación y mes exactos.
    public function get_diferidos_tes_v3(): void {
        ob_clean(); header('Content-Type: application/json');
        $sid=(int)($_GET['estacion_id']??0); $eid=(int)($_GET['entidad_id']??0);
        $year=(int)($_GET['year']??0); $month=(int)($_GET['month']??0); $mes=sprintf('%04d-%02d',$year,$month);
        if (!$sid || !$eid || trim($_GET['afiliacion']??'')!=='9990624' || $year<2000 || $month<1 || $month>12) { echo json_encode(['status'=>'error','message'=>'Parámetros inválidos para diferidos TES']); exit; }
        try { $c=$this->v3_conn(); $this->v3_ensure_diferido_tes_table($c);
            $s=$c->prepare("SELECT id, referencia AS tes_ref, CONVERT(VARCHAR(10),fecha_origen,23) fecha_origen, CONVERT(VARCHAR(10),fecha_destino,23) fecha_destino, monto_corte, monto_diferido, concepto, descripcion, estado, conciliacion_id_orig, conciliacion_id_dest FROM CV3_DiferidoTES WHERE estacion_id=? AND entidad_id=? AND afiliacion='9990624' AND mes=? AND estado<>'CANCELADO' ORDER BY fecha_origen,id");
            $s->execute([$sid,$eid,$mes]); $rows=$s->fetchAll(PDO::FETCH_ASSOC); foreach($rows as &$r){$r['id']=(int)$r['id'];$r['monto_corte']=(float)$r['monto_corte'];$r['monto_diferido']=(float)$r['monto_diferido'];} unset($r);
            echo json_encode(['status'=>'success','fakes'=>$rows,'en_diferido'=>$rows]);
        } catch(Exception $e){echo json_encode(['status'=>'error','message'=>$e->getMessage()]);} exit;
    }

    // Crea un split TES; tes_ref identifica movimientos_bancarios.id como mb_<id>.
    public function crear_diferido_tes_v3(): void {
        ob_clean(); header('Content-Type: application/json'); $d=json_decode(file_get_contents('php://input'),true)??[];
        $sid=(int)($d['estacion_id']??0);$eid=(int)($d['entity_id']??$d['entidad_id']??0);
        $afil=trim((string)($d['afiliacion']??''));$fo=trim((string)($d['fecha_origen']??''));$fd=trim((string)($d['fecha_destino']??''));$amt=round((float)($d['monto_diferido']??0),2);
        $mes=trim((string)($d['mes']??substr($fo,0,7)));
        $isBatch=array_key_exists('tes_refs',$d);
        $refs=$isBatch?$d['tes_refs']:[$d['tes_ref']??$d['referencia']??$d['ref']??''];
        $validMes=(bool)preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$mes);
        $validFo=(bool)preg_match('/^\d{4}-\d{2}-\d{2}$/',$fo)&&checkdate((int)substr($fo,5,2),(int)substr($fo,8,2),(int)substr($fo,0,4));
        $validFd=(bool)preg_match('/^\d{4}-\d{2}-\d{2}$/',$fd)&&checkdate((int)substr($fd,5,2),(int)substr($fd,8,2),(int)substr($fd,0,4));
        if(!$sid||$eid!==14||$afil!=='9990624'||!is_array($refs)||!$refs||$amt<=0||!$validMes||!$validFo||!$validFd||substr($fo,0,7)!==$mes||substr($fd,0,7)!==$mes){echo json_encode(['status'=>'error','message'=>'Datos inválidos: se requieren referencias mb_<id>, afiliación 9990624, fechas válidas del mismo mes y monto positivo']);exit;}
        $refs=array_map(static fn($ref)=>trim((string)$ref),$refs);
        if(count($refs)!==count(array_unique($refs))){echo json_encode(['status'=>'error','message'=>'Referencias TES duplicadas.']);exit;}
        foreach($refs as $ref){if(!preg_match('/^mb_(\d+)$/',$ref)){echo json_encode(['status'=>'error','message'=>'Referencia TES inválida.']);exit;}}
        try{$c=$this->v3_conn();$this->v3_ensure_diferido_tes_table($c);$c->beginTransaction();$this->v3_assert_mes_abierto($c,$sid,$eid,$afil,$mes);
            $afilCheck=$c->prepare("SELECT TOP 1 estacion_id FROM Tesoreria_afil WHERE entidad_id=14 AND afiliacion='9990624' AND estacion_id=?");$afilCheck->execute([$sid]);if(!$afilCheck->fetchColumn())throw new Exception('La afiliación piloto no pertenece a la estación seleccionada.');
            $sources=[];$availableCents=0;
            $src=$c->prepare("SELECT TOP 1 id, abono AS Depositos, fecha AS Fecha, descripcion AS Descripcion FROM [TG].[dbo].[movimientos_bancarios] WITH (UPDLOCK,HOLDLOCK) WHERE banco='BANKAOOL' AND id=? AND abono>0 AND YEAR(fecha)=? AND MONTH(fecha)=? AND (UPPER(LTRIM(descripcion)) LIKE 'DEBITO%' OR UPPER(LTRIM(descripcion)) LIKE 'CREDITO%' OR UPPER(LTRIM(descripcion)) LIKE 'AMEX%' OR UPPER(LTRIM(descripcion)) LIKE 'INTERNAC%' OR UPPER(LTRIM(descripcion)) LIKE 'ABONO POR SPEI%')");
            $already=$c->prepare("SELECT TOP 1 D.id FROM Conciliacion_V3_Detalles D WITH (UPDLOCK,HOLDLOCK)
                INNER JOIN Conciliacion_V3_Grupos G WITH (UPDLOCK,HOLDLOCK) ON G.id=D.grupo_id
                WHERE D.origen='TES' AND D.referencia_externa=? AND G.estacion_id=? AND G.entidad_id=? AND G.afiliacion='9990624'");
            $sum=$c->prepare("SELECT ISNULL(SUM(monto_diferido),0) FROM CV3_DiferidoTES WITH (UPDLOCK,HOLDLOCK) WHERE estacion_id=? AND entidad_id=? AND afiliacion=? AND referencia=? AND estado<>'CANCELADO'");
            foreach($refs as $ref){
                preg_match('/^mb_(\d+)$/',$ref,$refMatch);$src->execute([(int)$refMatch[1],(int)substr($mes,0,4),(int)substr($mes,5,2)]);$source=$src->fetch(PDO::FETCH_ASSOC);
                if(!$source)throw new Exception('No se encontró el depósito origen para la referencia '.$ref.' en Tesorería.');
                $cutCents=(int)round((float)$source['Depositos']*100);$sourceDate=$source['Fecha'] instanceof DateTime?$source['Fecha']->format('Y-m-d'):substr((string)$source['Fecha'],0,10);
                if($fo!==$sourceDate)throw new Exception('La fecha origen no coincide con Tesorería para '.$ref.'.');
                $already->execute([$ref,$sid,$eid]);if($already->fetchColumn())throw new Exception('El movimiento TES origen '.$ref.' ya pertenece a una conciliación V3.');
                $sum->execute([$sid,$eid,$afil,$ref]);$usedCents=(int)round((float)$sum->fetchColumn()*100);$remainingCents=$cutCents-$usedCents;
                if($remainingCents<0)throw new Exception('El saldo disponible del depósito '.$ref.' es inválido.');
                $sources[]=['ref'=>$ref,'source'=>$source,'cut_cents'=>$cutCents,'used_cents'=>$usedCents,'remaining_cents'=>$remainingCents];$availableCents+=$remainingCents;
            }
            $amountCents=(int)round($amt*100);if($amountCents>$availableCents)throw new Exception('El monto diferido supera el saldo disponible agregado de los depósitos.');
            $ins=$c->prepare("INSERT INTO CV3_DiferidoTES(estacion_id,entidad_id,afiliacion,referencia,fecha_origen,fecha_destino,mes,monto_corte,monto_diferido,concepto,descripcion) VALUES(?,?,?,?,?,?,?,?,?,?,?)");$inserted=[];$leftCents=$amountCents;
            foreach($sources as $item){if($leftCents<=0)break;$consumeCents=min($leftCents,$item['remaining_cents']);if($consumeCents<=0)continue;$source=$item['source'];$concept=trim((string)($source['Descripcion']??''))?:trim((string)($d['concepto']??''));$ins->execute([$sid,$eid,$afil,$item['ref'],$fo,$fd,$mes,$item['cut_cents']/100,$consumeCents/100,$concept,trim((string)($d['descripcion']??''))]);$inserted[]=['id'=>(int)$c->query('SELECT @@IDENTITY')->fetchColumn(),'tes_ref'=>$item['ref'],'monto_diferido'=>$consumeCents/100];$leftCents-=$consumeCents;}
            if($leftCents!==0)throw new Exception('El saldo disponible cambió; no fue posible distribuir el monto completo.');
            $c->commit();
            if(!$isBatch){$item=$inserted[0]??[];echo json_encode(['status'=>'success','id'=>$item['id']??null,'tes_ref'=>$item['tes_ref']??$refs[0],'monto_efectivo'=>round(($availableCents-$amountCents)/100,2)]);}
            else{echo json_encode(['status'=>'success','ids'=>array_column($inserted,'id'),'splits'=>$inserted,'monto_diferido'=>$amt,'monto_efectivo'=>round(($availableCents-$amountCents)/100,2)]);}
        }catch(Exception $e){if(isset($c)&&$c->inTransaction())$c->rollBack();echo json_encode(['status'=>'error','message'=>$e->getMessage()]);}exit;
    }

    public function mover_diferido_tes_v3(): void { $this->cambiar_estado_diferido_tes_v3('mover'); }
    public function cancelar_diferido_tes_v3(): void { $this->cambiar_estado_diferido_tes_v3('cancelar'); }
    private function cambiar_estado_diferido_tes_v3(string $accion): void {
        ob_clean();header('Content-Type: application/json');$d=json_decode(file_get_contents('php://input'),true)??[];$id=(int)($d['id']??0);$dest=trim((string)($d['nueva_fecha_destino']??''));
        if(!$id||($accion==='mover'&&(!preg_match('/^\d{4}-\d{2}-\d{2}$/',$dest)||!checkdate((int)substr($dest,5,2),(int)substr($dest,8,2),(int)substr($dest,0,4))))){echo json_encode(['status'=>'error','message'=>'Parámetros inválidos']);exit;}
        try{$c=$this->v3_conn();$this->v3_ensure_diferido_tes_table($c);$c->beginTransaction();$s=$c->prepare('SELECT * FROM CV3_DiferidoTES WITH (UPDLOCK,HOLDLOCK) WHERE id=?');$s->execute([$id]);$r=$s->fetch(PDO::FETCH_ASSOC);if(!$r)throw new Exception('Diferido TES no encontrado.');if($r['afiliacion']!=='9990624'||$r['estado']!=='PENDIENTE')throw new Exception('Diferido TES fuera del piloto o no está pendiente.');$mes=(string)$r['mes'];if($accion==='mover'&&substr($dest,0,7)!==$mes)throw new Exception('La fecha destino debe permanecer dentro del mes seleccionado.');$this->v3_assert_mes_abierto($c,(int)$r['estacion_id'],(int)$r['entidad_id'],'9990624',$mes);if(!empty($r['conciliacion_id_orig'])||!empty($r['conciliacion_id_dest']))throw new Exception('No se puede cambiar: alguno de sus grupos está conciliado.');
            if($accion==='mover'){$c->prepare('UPDATE CV3_DiferidoTES SET fecha_destino=? WHERE id=?')->execute([$dest,$id]);}else{$c->prepare("UPDATE CV3_DiferidoTES SET estado='CANCELADO' WHERE id=?")->execute([$id]);}$c->commit();echo json_encode(['status'=>'success']);
        }catch(Exception $e){if(isset($c)&&$c->inTransaction())$c->rollBack();echo json_encode(['status'=>'error','message'=>$e->getMessage()]);}exit;
    }

    // -------------------------------------------------------------------------
    //     GET /income/get_diferidos_cg_v3
    // -------------------------------------------------------------------------
    public function get_diferidos_cg_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)($_GET['entidad_id']  ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');
        $year        = (int)($_GET['year']        ?? date('Y'));
        $month       = (int)($_GET['month']       ?? date('m'));

        if (!$estacion_id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta estacion_id']);
            exit;
        }

        $mes = sprintf('%04d-%02d', $year, $month);
        $af  = $afiliacion !== '' ? ' AND afiliacion = ?' : '';

        try {
            $conn = $this->v3_conn();
            $this->v3_ensure_diferido_table($conn);

            $p = [$estacion_id, $entidad_id];
            if ($afiliacion !== '') $p[] = $afiliacion;
            $p[] = $mes;

            $s = $conn->prepare("
                SELECT id, corte_ref_id,
                       CONVERT(VARCHAR(10), cg_fecha_origen,  23) AS cg_fecha_origen,
                       CONVERT(VARCHAR(10), cg_fecha_destino, 23) AS cg_fecha_destino,
                       mes, monto_corte, monto_diferido,
                       concepto, descripcion, estado,
                       conciliacion_id_orig, conciliacion_id_dest
                FROM CV3_Diferido
                WHERE estacion_id = ? AND entidad_id = ? $af
                  AND mes = ? AND estado != 'CANCELADO'
                ORDER BY cg_fecha_origen ASC, id ASC
            ");
            $s->execute($p);
            $rows = $s->fetchAll(PDO::FETCH_ASSOC);

            $enDiferido = [];
            $fakes      = [];

            foreach ($rows as $r) {
                $r['id']             = (int)$r['id'];
                $r['monto_corte']    = (float)$r['monto_corte'];
                $r['monto_diferido'] = (float)$r['monto_diferido'];
                $ref = $r['corte_ref_id'];
                if (!isset($enDiferido[$ref])) $enDiferido[$ref] = [];
                $enDiferido[$ref][] = $r;
                $fakes[] = $r;
            }

            $diferidosTes = [];
            if ($afiliacion === '9990624' && $month >= 1 && $month <= 12) {
                $this->v3_ensure_diferido_tes_table($conn);
                $st = $conn->prepare("SELECT id, referencia AS tes_ref,
                            CONVERT(VARCHAR(10), fecha_origen, 23) AS fecha_origen,
                            CONVERT(VARCHAR(10), fecha_destino, 23) AS fecha_destino,
                            mes, monto_corte, monto_diferido, concepto, descripcion,
                            estado, conciliacion_id_orig, conciliacion_id_dest
                      FROM CV3_DiferidoTES WHERE estacion_id=? AND entidad_id=?
                        AND afiliacion='9990624' AND mes=? AND estado<>'CANCELADO'
                     ORDER BY fecha_origen, id");
                $st->execute([$estacion_id, $entidad_id, $mes]);
                $diferidosTes = $st->fetchAll(PDO::FETCH_ASSOC);
                foreach ($diferidosTes as &$tesRow) {
                    $tesRow['id'] = (int)$tesRow['id'];
                    $tesRow['monto_corte'] = (float)$tesRow['monto_corte'];
                    $tesRow['monto_diferido'] = (float)$tesRow['monto_diferido'];
                }
                unset($tesRow);
            }
            echo json_encode(['status' => 'success', 'en_diferido' => $enDiferido, 'fakes' => $fakes, 'diferidos_tes' => $diferidosTes]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    //     POST /income/crear_diferido_v3   Body: { estacion_id, entidad_id,
    //       afiliacion, corte_ref_id, cg_fecha_origen, cg_fecha_destino, mes,
    //       monto_corte, monto_diferido, concepto?, descripcion? }
    // -------------------------------------------------------------------------
    public function crear_diferido_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);

        $required = ['estacion_id','entidad_id','afiliacion','corte_ref_id',
                     'cg_fecha_origen','cg_fecha_destino','mes','monto_corte','monto_diferido'];
        foreach ($required as $k) {
            if (!isset($data[$k]) || $data[$k] === '') {
                echo json_encode(['status' => 'error', 'message' => "Falta campo: $k"]);
                exit;
            }
        }

        $estacion_id      = (int)$data['estacion_id'];
        $entidad_id       = (int)$data['entidad_id'];
        $afiliacion       = trim($data['afiliacion']);
        $corte_ref_id     = trim($data['corte_ref_id']);
        $cg_fecha_origen  = trim($data['cg_fecha_origen']);
        $cg_fecha_destino = trim($data['cg_fecha_destino']);
        $mes              = trim($data['mes']);
        $monto_corte      = (float)$data['monto_corte'];
        $monto_diferido   = round((float)$data['monto_diferido'], 2);
        $concepto         = trim($data['concepto']    ?? '');
        $descripcion      = trim($data['descripcion'] ?? '');

        if ($afiliacion === '9990624') {
            echo json_encode(['status' => 'error', 'message' => 'Los diferidos de la afiliación 9990624 solo se crean desde Tesorería.']);
            exit;
        }

        if ($monto_diferido <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Monto diferido inválido']);
            exit;
        }
        if (substr($cg_fecha_origen,  0, 7) !== $mes ||
            substr($cg_fecha_destino, 0, 7) !== $mes) {
            echo json_encode(['status' => 'error', 'message' => 'Las fechas deben pertenecer al mes activo']);
            exit;
        }
        if ($cg_fecha_destino === $cg_fecha_origen) {
            echo json_encode(['status' => 'error', 'message' => 'La fecha destino debe ser diferente a la fecha origen']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $this->v3_ensure_diferido_table($conn);

            // Mes no cerrado
            $cm = $conn->prepare("
                SELECT id FROM Conciliacion_V3_CierreMes
                WHERE estacion_id = ? AND entidad_id = ?
                  AND (afiliacion = ? OR (afiliacion IS NULL AND ? = ''))
                  AND mes = ?
            ");
            $cm->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $mes]);
            if ($cm->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'El mes ya está cerrado']);
                exit;
            }

            // Suma ya diferida para este corte
            $sd = $conn->prepare("
                SELECT ISNULL(SUM(monto_diferido), 0)
                FROM CV3_Diferido
                WHERE estacion_id = ? AND entidad_id = ? AND afiliacion = ?
                  AND corte_ref_id = ? AND estado != 'CANCELADO'
            ");
            $sd->execute([$estacion_id, $entidad_id, $afiliacion, $corte_ref_id]);
            $sumaDiferida = (float)$sd->fetchColumn();

            if ($sumaDiferida + $monto_diferido > $monto_corte + 0.005) {
                echo json_encode(['status' => 'error', 'message' => 'El monto diferido supera el disponible del corte']);
                exit;
            }

            $conn->prepare("
                INSERT INTO CV3_Diferido
                    (estacion_id, entidad_id, afiliacion, corte_ref_id,
                     cg_fecha_origen, cg_fecha_destino, mes,
                     monto_corte, monto_diferido, concepto, descripcion, estado)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,'PENDIENTE')
            ")->execute([
                $estacion_id, $entidad_id, $afiliacion, $corte_ref_id,
                $cg_fecha_origen, $cg_fecha_destino, $mes,
                $monto_corte, $monto_diferido, $concepto, $descripcion,
            ]);

            $id             = (int)$conn->query("SELECT @@IDENTITY")->fetchColumn();
            $monto_efectivo = round($monto_corte - $sumaDiferida - $monto_diferido, 2);

            echo json_encode(['status' => 'success', 'id' => $id, 'monto_efectivo' => $monto_efectivo]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    //     POST /income/crear_diferido_dia_v3   Body: { estacion_id, entidad_id,
    //       afiliacion, mes, cg_fecha_destino, monto_diferido_total,
    //       descripcion?, cortes:[{ref,cg_fecha,monto_corte,concepto}] }
    // -------------------------------------------------------------------------
    public function crear_diferido_dia_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);

        $estacion_id      = (int)($data['estacion_id']          ?? 0);
        $entidad_id       = (int)($data['entidad_id']           ?? 0);
        $afiliacion       = trim($data['afiliacion']            ?? '');
        $mes              = trim($data['mes']                   ?? '');
        $cg_fecha_destino = trim($data['cg_fecha_destino']      ?? '');
        $monto_dif_total  = round((float)($data['monto_diferido_total'] ?? 0), 2);
        $descripcion      = trim($data['descripcion']           ?? '');
        $cortes           = $data['cortes']                     ?? [];

        if ($afiliacion === '9990624') {
            echo json_encode(['status' => 'error', 'message' => 'Los diferidos de la afiliación 9990624 solo se crean desde Tesorería.']);
            exit;
        }

        if (!$estacion_id || !$entidad_id || !$mes || !$cg_fecha_destino || empty($cortes) || $monto_dif_total <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'Datos incompletos']);
            exit;
        }
        if (substr($cg_fecha_destino, 0, 7) !== $mes) {
            echo json_encode(['status' => 'error', 'message' => 'Fecha destino fuera del mes activo']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $this->v3_ensure_diferido_table($conn);

            $cm = $conn->prepare("
                SELECT id FROM Conciliacion_V3_CierreMes
                WHERE estacion_id = ? AND entidad_id = ?
                  AND (afiliacion = ? OR (afiliacion IS NULL AND ? = ''))
                  AND mes = ?
            ");
            $cm->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $mes]);
            if ($cm->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'El mes ya está cerrado']);
                exit;
            }

            // Filtrar cortes válidos (fecha origen ≠ destino y monto > 0)
            $cortes_validos = array_values(array_filter($cortes, function ($c) use ($cg_fecha_destino) {
                return !empty($c['ref'])
                    && (float)($c['monto_corte'] ?? 0) > 0
                    && trim($c['cg_fecha'] ?? '') !== $cg_fecha_destino;
            }));

            if (empty($cortes_validos)) {
                echo json_encode(['status' => 'error', 'message' => 'No hay cortes válidos para diferir']);
                exit;
            }

            $total_cortes = array_sum(array_map(fn($c) => (float)($c['monto_corte'] ?? 0), $cortes_validos));

            $conn->beginTransaction();

            $stmt = $conn->prepare("
                INSERT INTO CV3_Diferido
                    (estacion_id, entidad_id, afiliacion, corte_ref_id,
                     cg_fecha_origen, cg_fecha_destino, mes,
                     monto_corte, monto_diferido, concepto, descripcion, estado)
                VALUES (?,?,?,?,?,?,?,?,?,?,?,'PENDIENTE')
            ");

            $ids_creados   = [];
            $suma_diferido = 0.0;
            $n_validos     = count($cortes_validos);

            foreach ($cortes_validos as $i => $corte) {
                $ref          = trim($corte['ref']       ?? '');
                $monto_corte  = (float)($corte['monto_corte'] ?? 0);
                $concepto     = trim($corte['concepto']  ?? '');
                $cg_fecha_org = trim($corte['cg_fecha']  ?? '');

                if ($i === $n_validos - 1) {
                    $monto_diferido = round($monto_dif_total - $suma_diferido, 2);
                } else {
                    $monto_diferido = round($monto_dif_total * ($monto_corte / $total_cortes), 2);
                }
                if ($monto_diferido > $monto_corte) $monto_diferido = $monto_corte;
                $monto_diferido = round($monto_diferido, 2);
                $suma_diferido  = round($suma_diferido + $monto_diferido, 2);

                $stmt->execute([
                    $estacion_id, $entidad_id, $afiliacion, $ref,
                    $cg_fecha_org, $cg_fecha_destino, $mes,
                    $monto_corte, $monto_diferido, $concepto, $descripcion,
                ]);
                $ids_creados[] = (int)$conn->query("SELECT @@IDENTITY")->fetchColumn();
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'creados' => count($ids_creados), 'ids' => $ids_creados]);

        } catch (PDOException $e) {
            if (isset($conn)) $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    //     POST /income/mover_diferido_v3   Body: { id, nueva_fecha_destino }
    // -------------------------------------------------------------------------
    public function mover_diferido_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data             = json_decode(file_get_contents('php://input'), true);
        $id               = (int)($data['id']                ?? 0);
        $nueva_fecha_dest = trim($data['nueva_fecha_destino'] ?? '');

        if (!$id || !$nueva_fecha_dest) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros']);
            exit;
        }

        try {
            $conn = $this->v3_conn();

            $s = $conn->prepare("SELECT * FROM CV3_Diferido WHERE id = ?");
            $s->execute([$id]);
            $d = $s->fetch(PDO::FETCH_ASSOC);

            if (!$d) {
                echo json_encode(['status' => 'error', 'message' => 'Diferido no encontrado']);
                exit;
            }
            if ($d['estado'] !== 'PENDIENTE') {
                echo json_encode(['status' => 'error', 'message' => 'Solo se puede mover un diferido PENDIENTE']);
                exit;
            }

            $mes = (string)$d['mes'];
            if (substr($nueva_fecha_dest, 0, 7) !== $mes) {
                echo json_encode(['status' => 'error', 'message' => 'La nueva fecha debe pertenecer al mismo mes']);
                exit;
            }

            $cg_fecha_origen = substr((string)$d['cg_fecha_origen'], 0, 10);
            if ($nueva_fecha_dest === $cg_fecha_origen) {
                echo json_encode(['status' => 'error', 'message' => 'La fecha destino no puede ser igual a la fecha origen']);
                exit;
            }

            $cm = $conn->prepare("
                SELECT id FROM Conciliacion_V3_CierreMes
                WHERE estacion_id = ? AND entidad_id = ?
                  AND (afiliacion = ? OR (afiliacion IS NULL AND ? = ''))
                  AND mes = ?
            ");
            $cm->execute([(int)$d['estacion_id'], (int)$d['entidad_id'], $d['afiliacion'], $d['afiliacion'], $mes]);
            if ($cm->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'El mes ya está cerrado']);
                exit;
            }

            $conn->prepare("UPDATE CV3_Diferido SET cg_fecha_destino = ? WHERE id = ?")
                 ->execute([$nueva_fecha_dest, $id]);

            echo json_encode(['status' => 'success']);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    //     POST /income/cancelar_diferido_v3   Body: { id }
    // -------------------------------------------------------------------------
    public function cancelar_diferido_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);
        $id   = (int)($data['id'] ?? 0);

        if (!$id) {
            echo json_encode(['status' => 'error', 'message' => 'Falta id']);
            exit;
        }

        try {
            $conn = $this->v3_conn();

            $s = $conn->prepare("SELECT * FROM CV3_Diferido WHERE id = ?");
            $s->execute([$id]);
            $d = $s->fetch(PDO::FETCH_ASSOC);

            if (!$d) {
                echo json_encode(['status' => 'error', 'message' => 'Diferido no encontrado']);
                exit;
            }
            if ($d['estado'] !== 'PENDIENTE') {
                echo json_encode(['status' => 'error', 'message' => 'Solo se puede cancelar un diferido PENDIENTE']);
                exit;
            }

            // Cancelar un diferido cambia el importe efectivo del corte de
            // origen. Si ese corte (o el diferido en destino) ya forma parte
            // de una conciliación, no se debe alterar el movimiento por
            // separado: dejaría al grupo conciliado con un importe distinto
            // al que se guardó. Primero se debe deshacer dicha conciliación;
            // el cliente puede entonces cancelar el diferido de forma segura.
            if (!empty($d['conciliacion_id_orig']) || !empty($d['conciliacion_id_dest'])) {
                echo json_encode([
                    'status' => 'error',
                    'message' => 'Este diferido ya afecta una conciliación. Primero deshaz la conciliación relacionada y después cancela el diferido.'
                ]);
                exit;
            }

            $mes = (string)$d['mes'];
            $cm  = $conn->prepare("
                SELECT id FROM Conciliacion_V3_CierreMes
                WHERE estacion_id = ? AND entidad_id = ?
                  AND (afiliacion = ? OR (afiliacion IS NULL AND ? = ''))
                  AND mes = ?
            ");
            $cm->execute([(int)$d['estacion_id'], (int)$d['entidad_id'], $d['afiliacion'], $d['afiliacion'], $mes]);
            if ($cm->fetch()) {
                echo json_encode(['status' => 'error', 'message' => 'El mes ya está cerrado']);
                exit;
            }

            $conn->prepare("UPDATE CV3_Diferido SET estado = 'CANCELADO' WHERE id = ?")
                 ->execute([$id]);

            echo json_encode(['status' => 'success']);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // =========================================================================
    // DETECTAR / SINCRONIZAR CAMBIOS EN TESORERÍA
    // =========================================================================

    public function detectar_cambios_tes(): void {
        ob_clean();
        header('Content-Type: application/json');

        $estacion_id = (int)($_GET['estacion_id'] ?? 0);
        $entidad_id  = (int)($_GET['entidad_id']  ?? 0);
        $afiliacion  = trim($_GET['afiliacion']   ?? '');
        $year        = (int)($_GET['year']         ?? date('Y'));
        $month       = (int)($_GET['month']        ?? date('m'));

        if (!$estacion_id || !$entidad_id) {
            echo json_encode(['status' => 'error', 'message' => 'Faltan parámetros']);
            exit;
        }

        try {
            $conn = $this->v3_conn();

            $sql = "
                SELECT
                    d.id                          AS detalle_id,
                    d.grupo_id,
                    d.referencia_externa,
                    d.monto                       AS monto_concil,
                    CAST(COALESCE(m.abono, t.Depositos) AS DECIMAL(18,2)) AS monto_actual,
                    d.concepto,
                    CONVERT(VARCHAR(10), g.fecha_operativa, 23) AS fecha_operativa
                FROM Conciliacion_V3_Detalles d
                JOIN Conciliacion_V3_Grupos g   ON d.grupo_id = g.id
                LEFT JOIN [TG].[dbo].[movimientos_bancarios] m
                       ON d.referencia_externa LIKE 'mb[_]%'
                      AND m.id = TRY_CONVERT(INT, SUBSTRING(d.referencia_externa, 4, 50))
                LEFT JOIN Tesoreria_V3_Unificada t
                       ON d.referencia_externa NOT LIKE 'mb[_]%'
                      AND t.id_origen = d.referencia_externa
                WHERE d.origen       = 'TES'
                  AND g.estacion_id  = ?
                  AND g.entidad_id   = ?
                  AND (g.afiliacion  = ? OR (g.afiliacion IS NULL AND ? = ''))
                  AND YEAR(g.fecha_operativa)  = ?
                  AND MONTH(g.fecha_operativa) = ?
                  AND (m.id IS NOT NULL OR t.id_origen IS NOT NULL)
                  AND ABS(d.monto - CAST(COALESCE(m.abono, t.Depositos) AS DECIMAL(18,2))) > 0.001
            ";

            $stmt = $conn->prepare($sql);
            $stmt->execute([$estacion_id, $entidad_id, $afiliacion, $afiliacion, $year, $month]);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $data = array_map(function($r) {
                return [
                    'detalle_id'      => (int)$r['detalle_id'],
                    'grupo_id'        => (int)$r['grupo_id'],
                    'referencia_externa' => $r['referencia_externa'],
                    'monto_concil'    => (float)$r['monto_concil'],
                    'monto_actual'    => (float)$r['monto_actual'],
                    'concepto'        => $r['concepto'],
                    'fecha_operativa' => $r['fecha_operativa'],
                ];
            }, $rows);

            echo json_encode(['status' => 'success', 'data' => $data]);

        } catch (PDOException $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    public function sincronizar_tes_montos(): void {
        ob_clean();
        header('Content-Type: application/json');

        $data = json_decode(file_get_contents('php://input'), true);
        $ids  = array_filter(array_map('intval', $data['ids'] ?? []));

        if (empty($ids)) {
            echo json_encode(['status' => 'error', 'message' => 'Sin IDs']);
            exit;
        }

        try {
            $conn = $this->v3_conn();
            $conn->beginTransaction();

            $ph   = implode(',', array_fill(0, count($ids), '?'));

            // 1. Obtener montos actuales desde la fuente histórica o
            // movimientos_bancarios cuando la referencia es mb_<id>.
            $rows = $conn->prepare("
                SELECT d.id, d.grupo_id, CAST(COALESCE(m.abono, t.Depositos) AS DECIMAL(18,2)) AS monto_nuevo
                FROM Conciliacion_V3_Detalles d
                LEFT JOIN [TG].[dbo].[movimientos_bancarios] m
                       ON d.referencia_externa LIKE 'mb[_]%'
                      AND m.id = TRY_CONVERT(INT, SUBSTRING(d.referencia_externa, 4, 50))
                LEFT JOIN Tesoreria_V3_Unificada t
                       ON d.referencia_externa NOT LIKE 'mb[_]%'
                      AND t.id_origen = d.referencia_externa
                WHERE d.id IN ($ph) AND (m.id IS NOT NULL OR t.id_origen IS NOT NULL)
            ");
            $rows->execute($ids);
            $items = $rows->fetchAll(PDO::FETCH_ASSOC);

            // 2. Actualizar cada detalle
            $stmtUpd = $conn->prepare("UPDATE Conciliacion_V3_Detalles SET monto = ? WHERE id = ?");
            $gruposAfectados = [];
            foreach ($items as $item) {
                $stmtUpd->execute([(float)$item['monto_nuevo'], (int)$item['id']]);
                $conn->prepare(
                    "IF OBJECT_ID('dbo.CV3_AlertasCambios', 'U') IS NOT NULL
                     DELETE FROM dbo.CV3_AlertasCambios WHERE detalle_id = ? AND origen = 'TES'"
                )->execute([(int)$item['id']]);
                $gruposAfectados[(int)$item['grupo_id']] = true;
            }

            // 3. Recalcular total_tesoreria y diferencia en cada grupo afectado
            $stmtGrp = $conn->prepare("
                UPDATE Conciliacion_V3_Grupos
                SET total_tesoreria = (
                        SELECT ISNULL(SUM(monto), 0)
                        FROM Conciliacion_V3_Detalles
                        WHERE grupo_id = ? AND origen = 'TES'
                    ),
                    diferencia = (
                        SELECT ISNULL(SUM(monto), 0)
                        FROM Conciliacion_V3_Detalles
                        WHERE grupo_id = ? AND origen = 'TES'
                    ) - total_sistema
                WHERE id = ?
            ");
            foreach (array_keys($gruposAfectados) as $gid) {
                $stmtGrp->execute([$gid, $gid, $gid]);
            }

            $conn->commit();
            echo json_encode(['status' => 'success', 'actualizados' => count($items)]);

        } catch (PDOException $e) {
            $conn->rollBack();
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // -------------------------------------------------------------------------
    // REVISIÓN GLOBAL SILENCIOSA DE CAMBIOS V3
    // Se ejecuta una vez al abrir la vista. Compara sólo los detalles ya
    // conciliados contra sus fuentes actuales y devuelve un resumen compacto.
    // -------------------------------------------------------------------------
    public function revisar_cambios_conciliacion_v3(): void {
        ob_clean();
        header('Content-Type: application/json');

        try {
            $conn = $this->v3_conn();

            // Tesorería: referencias modernas (mb_<id>) y referencias del
            // concentrado histórico. Se compara directamente en SQL.
            $sqlTes = "
                SELECT DISTINCT
                       d.grupo_id, ISNULL(s.Nombre, CONCAT('Estación ', g.estacion_id)) AS estacion,
                       e.Nombre AS banco, g.afiliacion,
                       CONVERT(VARCHAR(10), g.fecha_operativa, 23) AS fecha,
                       'TES' AS origen
                FROM Conciliacion_V3_Detalles d
                INNER JOIN Conciliacion_V3_Grupos g ON g.id = d.grupo_id
                LEFT JOIN Estaciones s ON s.Codigo = g.estacion_id
                LEFT JOIN Tesoreria_Entidad e ON e.id = g.entidad_id
                LEFT JOIN [TG].[dbo].[movimientos_bancarios] m
                       ON d.referencia_externa LIKE 'mb[_]%'
                      AND m.id = TRY_CONVERT(INT, SUBSTRING(d.referencia_externa, 4, 50))
                LEFT JOIN Tesoreria_V3_Unificada t
                       ON d.referencia_externa NOT LIKE 'mb[_]%'
                      AND t.id_origen = d.referencia_externa
                WHERE d.origen = 'TES'
                  AND (m.id IS NOT NULL OR t.id_origen IS NOT NULL)
                  AND ABS(d.monto - CAST(COALESCE(m.abono, t.Depositos) AS DECIMAL(18,2))) > 0.001
            ";
            $detallesTes = $conn->query($sqlTes)->fetchAll(PDO::FETCH_ASSOC);

            // CG: la referencia V3 conserva fch-codisl-nrotur-codval. Partir
            // la referencia permite buscar el corte exacto sin recorrer todos
            // los ingresos de ControlGas para cada conciliación.
            $sqlCg = "
                SELECT DISTINCT
                       d.grupo_id, ISNULL(s.Nombre, CONCAT('Estación ', g.estacion_id)) AS estacion,
                       e.Nombre AS banco, g.afiliacion,
                       CONVERT(VARCHAR(10), g.fecha_operativa, 23) AS fecha,
                       'CG' AS origen
                FROM Conciliacion_V3_Detalles d
                INNER JOIN Conciliacion_V3_Grupos g ON g.id = d.grupo_id
                INNER JOIN Conciliacion_Configuracion c
                    ON c.estacion_id = g.estacion_id AND c.entidad_id = g.entidad_id
                   AND (c.afiliacion = g.afiliacion OR g.afiliacion LIKE '%' + c.afiliacion + '%')
                LEFT JOIN Estaciones s ON s.Codigo = g.estacion_id
                LEFT JOIN Tesoreria_Entidad e ON e.id = g.entidad_id
                CROSS APPLY (
                    SELECT
                        TRY_CONVERT(INT, PARSENAME(REPLACE(REPLACE(d.referencia_externa, '--', '-N'), '-', '.'), 4)) AS fch,
                        TRY_CONVERT(INT, PARSENAME(REPLACE(REPLACE(d.referencia_externa, '--', '-N'), '-', '.'), 3)) AS codisl,
                        TRY_CONVERT(INT, PARSENAME(REPLACE(REPLACE(d.referencia_externa, '--', '-N'), '-', '.'), 2)) AS nrotur,
                        TRY_CONVERT(INT, REPLACE(PARSENAME(REPLACE(REPLACE(d.referencia_externa, '--', '-N'), '-', '.'), 1), 'N', '-')) AS codval
                ) ref
                INNER JOIN [SG12].[dbo].[Ingresos] i
                    ON i.fch = ref.fch AND i.codisl = ref.codisl
                   AND i.nrotur = ref.nrotur AND i.codval = ref.codval
                INNER JOIN [SG12].[dbo].[Valores] v ON v.cod = i.codval
                WHERE d.origen = 'CG'
                  AND ref.fch IS NOT NULL
                  AND (
                    NULLIF(LTRIM(RTRIM(c.conceptos_cg)), '') IS NULL
                    OR EXISTS (
                        SELECT 1
                        FROM (SELECT TRY_CAST('<r><v>' + REPLACE(c.conceptos_cg, ',', '</v><v>') + '</v></r>' AS XML) AS xml_conceptos) x
                        CROSS APPLY x.xml_conceptos.nodes('/r/v') nodo(valor)
                        WHERE UPPER(v.den) LIKE '%' + UPPER(LTRIM(RTRIM(nodo.valor.value('.', 'VARCHAR(200)')))) + '%'
                    )
                  )
                  -- Igual que el botón de sincronizar de CG en la vista.
                  AND ABS(d.monto - CAST(i.mto AS DECIMAL(18,2))) > 0.1
            ";
            $detallesCg = $conn->query($sqlCg)->fetchAll(PDO::FETCH_ASSOC);

            $tes = array_values(array_unique(array_map('intval', array_column($detallesTes, 'grupo_id'))));
            $cg  = array_values(array_unique(array_map('intval', array_column($detallesCg, 'grupo_id'))));
            echo json_encode([
                'status' => 'success',
                'cg'     => count($cg),
                'tes'    => count($tes),
                'total'  => count(array_unique(array_merge($cg, $tes))),
                'detalles' => array_merge($detallesCg, $detallesTes),
            ]);
        } catch (PDOException $e) {
            // La alerta es auxiliar: un fallo no debe afectar la conciliación.
            error_log('revisar_cambios_conciliacion_v3: ' . $e->getMessage());
            echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
        }
        exit;
    }

    // Lectura ligera de la caché generada por la tarea programada.
    public function get_alertas_cambios_conciliacion_v3(): void {
        ob_clean(); header('Content-Type: application/json');
        $year = (int)($_GET['year'] ?? date('Y'));
        $month = (int)($_GET['month'] ?? date('m'));
        if ($year < 2020 || $month < 1 || $month > 12) {
            echo json_encode(['status'=>'success', 'cg'=>0, 'tes'=>0, 'total'=>0, 'detalles'=>[]]); exit;
        }
        try {
            $conn = $this->v3_conn();
            $rows = $conn->prepare("SELECT a.origen, a.grupo_id, a.estacion, a.banco, a.afiliacion,
                COALESCE(g.estacion_id, a.estacion_id) AS estacion_id, g.entidad_id,
                CONVERT(VARCHAR(10), a.fecha_operativa, 23) AS fecha,
                a.monto_guardado, a.monto_actual, a.diferencia
                FROM dbo.CV3_AlertasCambios a
                LEFT JOIN dbo.Conciliacion_V3_Grupos g ON g.id = a.grupo_id
                WHERE YEAR(a.fecha_operativa) = ? AND MONTH(a.fecha_operativa) = ?
                ORDER BY a.estacion, a.fecha_operativa");
            $rows->execute([$year, $month]);
            $rows = $rows->fetchAll(PDO::FETCH_ASSOC);
            $cg = count(array_unique(array_column(array_filter($rows, fn($r) => $r['origen'] === 'CG'), 'grupo_id')));
            $tes = count(array_unique(array_column(array_filter($rows, fn($r) => $r['origen'] === 'TES'), 'grupo_id')));
            echo json_encode(['status'=>'success', 'cg'=>$cg, 'tes'=>$tes,
                'total'=>count(array_unique(array_column($rows, 'grupo_id'))), 'detalles'=>$rows]);
        } catch (PDOException $e) {
            echo json_encode(['status'=>'success', 'cg'=>0, 'tes'=>0, 'total'=>0, 'detalles'=>[]]);
        }
        exit;
    }

    // =========================================================================
    // FIN  C O N C I L I A C I Ó N   V 3
    // =========================================================================

    // =========================================================================
    // BUG REPORTER
    // =========================================================================
    public function report_bug_v3(): void
    {
        header('Content-Type: application/json');

        if (!preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            echo json_encode(['status' => 'error', 'message' => 'Método no permitido']);
            exit;
        }

        $data        = json_decode(file_get_contents('php://input'), true) ?? [];
        $titulo      = htmlspecialchars(trim($data['titulo']      ?? ''), ENT_QUOTES, 'UTF-8');
        $descripcion = nl2br(htmlspecialchars(trim($data['descripcion'] ?? ''), ENT_QUOTES, 'UTF-8'));
        $reporter    = htmlspecialchars(trim($data['reporter']    ?? 'Usuario desconocido'), ENT_QUOTES, 'UTF-8');
        $pagina      = htmlspecialchars(trim($data['pagina']      ?? ''), ENT_QUOTES, 'UTF-8');
        $screenshots = array_slice((array)($data['screenshots'] ?? []), 0, 10);

        if (!$titulo && !trim($data['descripcion'] ?? '')) {
            echo json_encode(['status' => 'error', 'message' => 'Ingrese un título o descripción.']);
            exit;
        }

        $fecha      = date('d/m/Y H:i:s');
        $numCapt    = count($screenshots);
        $captInfo   = $numCapt > 0 ? "{$numCapt} captura(s) adjunta(s)" : 'Sin capturas';

        $body = "
        <div style='font-family:Arial,sans-serif;max-width:640px;margin:0 auto;border-radius:10px;overflow:hidden;border:1px solid #dee2e6;'>
            <div style='background:#c0392b;color:white;padding:18px 24px;'>
                <h2 style='margin:0;font-size:20px;'>&#x1F41E; Bug Report — Conciliación V3</h2>
            </div>
            <div style='background:#f8f9fa;padding:20px 24px;'>
                <table style='width:100%;border-collapse:collapse;font-size:14px;'>
                    <tr><td style='padding:8px 10px;font-weight:bold;color:#495057;width:150px;background:#fff;border:1px solid #dee2e6;'>Título</td><td style='padding:8px 10px;background:#fff;border:1px solid #dee2e6;'>{$titulo}</td></tr>
                    <tr><td style='padding:8px 10px;font-weight:bold;color:#495057;background:#f8f9fa;border:1px solid #dee2e6;'>Reportado por</td><td style='padding:8px 10px;background:#f8f9fa;border:1px solid #dee2e6;'>{$reporter}</td></tr>
                    <tr><td style='padding:8px 10px;font-weight:bold;color:#495057;background:#fff;border:1px solid #dee2e6;'>Página</td><td style='padding:8px 10px;background:#fff;border:1px solid #dee2e6;'>{$pagina}</td></tr>
                    <tr><td style='padding:8px 10px;font-weight:bold;color:#495057;background:#f8f9fa;border:1px solid #dee2e6;'>Fecha / Hora</td><td style='padding:8px 10px;background:#f8f9fa;border:1px solid #dee2e6;'>{$fecha}</td></tr>
                    <tr><td style='padding:8px 10px;font-weight:bold;color:#495057;background:#fff;border:1px solid #dee2e6;'>Capturas</td><td style='padding:8px 10px;background:#fff;border:1px solid #dee2e6;'>{$captInfo}</td></tr>
                </table>
                <div style='margin-top:16px;'>
                    <strong style='color:#495057;font-size:14px;'>Descripción:</strong>
                    <div style='background:#fff;border:1px solid #dee2e6;border-radius:4px;padding:12px;margin-top:8px;font-size:14px;color:#212529;line-height:1.6;'>{$descripcion}</div>
                </div>
            </div>
            <div style='background:#e9ecef;padding:10px 24px;text-align:center;font-size:11px;color:#6c757d;'>
                TotalGas &mdash; Sistema de Gestión &nbsp;|&nbsp; Reporte automático
            </div>
        </div>";

        // Guardar capturas en /tmp
        $tmpFiles = [];
        $tmpDir   = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        foreach ($screenshots as $i => $dataUrl) {
            if (empty($dataUrl) || strpos($dataUrl, 'base64,') === false) continue;
            $b64 = explode('base64,', $dataUrl, 2)[1] ?? '';
            if (!$b64) continue;
            $path = $tmpDir . 'bugreport_' . time() . '_' . $i . '.png';
            if (@file_put_contents($path, base64_decode($b64, true)) !== false) {
                $tmpFiles[] = $path;
            }
        }

        // Enviar con PHPMailer directamente (sin límite de adjuntos)
        $ok = false;
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->SMTPDebug  = \PHPMailer\PHPMailer\SMTP::DEBUG_OFF;
            $mail->Host       = 'smtp.gmail.com';
            $mail->SMTPAuth   = true;
            $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
            $mail->Port       = 465;
            $mail->Username   = 'totalgasdesarrollo@gmail.com';
            $mail->Password   = 'bdppgxrwzhmyfrmf';
            $mail->CharSet    = 'UTF-8';
            $mail->Encoding   = 'base64';
            $mail->isHTML(true);
            $mail->setLanguage('es');
            $mail->setFrom('totalgasdesarrollo@gmail.com', 'TotalGas | Bug Reporter');
            $mail->addAddress('daniel.ramirez@totalgas.com');
            $mail->Subject = "Bug Report: {$titulo}";
            $mail->Body    = $body;
            $mail->AltBody = strip_tags($body);
            foreach ($tmpFiles as $i => $path) {
                $mail->addAttachment($path, 'captura_' . ($i + 1) . '.png');
            }
            $ok = $mail->send();
        } catch (\Exception $e) {
            error_log('BugReporter mailer error: ' . $e->getMessage());
        }

        foreach ($tmpFiles as $path) { @unlink($path); }

        echo json_encode($ok
            ? ['status' => 'success', 'message' => 'Reporte enviado correctamente.' . ($tmpFiles ? ' (' . count($tmpFiles) . ' captura(s) adjunta(s))' : '')]
            : ['status' => 'error',   'message' => 'No se pudo enviar el reporte.']
        );
        exit;
    }

    // =========================================================================
    // AMEX COMISIONES — Carga del reporte de envíos (CSV / XLSX)
    // =========================================================================

    public function upload_amex_comisiones() {
        set_time_limit(0);
        ini_set('memory_limit', '-1');
        ob_clean();
        header('Content-Type: application/json');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['status' => 'error', 'message' => 'Método no permitido']); exit;
        }

        // ── Recibir archivo (base64 o upload tradicional) ──────────────────
        $originalName = $_POST['file_name'] ?? ($_FILES['report_file']['name'] ?? 'amex_comisiones.csv');
        $extension    = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        $targetDir = __DIR__ . '/../uploads/AMEX_COMISIONES/' . date('Y') . '/' . date('m') . '/';
        if (!file_exists($targetDir)) mkdir($targetDir, 0777, true);

        $baseName = basename((string)$originalName);
        // Normaliza nombre para evitar problemas con caracteres especiales en filesystem/IIS
        $baseName = preg_replace('/[^A-Za-z0-9._-]/', '_', $baseName);
        if ($baseName === '' || $baseName === null) {
            $baseName = 'amex_comisiones.' . ($extension ?: 'csv');
        }
        $safeName  = date('His') . '_' . $baseName;
        $filePath  = $targetDir . $safeName;

        if (!empty($_POST['file_data'])) {
            if (file_put_contents($filePath, base64_decode($_POST['file_data'])) === false) {
                echo json_encode(['status' => 'error', 'message' => 'Error al guardar el archivo']); exit;
            }
        } elseif (isset($_FILES['report_file']) && $_FILES['report_file']['error'] === UPLOAD_ERR_OK) {
            if (!move_uploaded_file($_FILES['report_file']['tmp_name'], $filePath)) {
                echo json_encode(['status' => 'error', 'message' => 'Error al mover el archivo']); exit;
            }
        } else {
            echo json_encode(['status' => 'error', 'message' => 'No se recibió ningún archivo']); exit;
        }

        // ── Parsear filas del reporte ───────────────────────────────────────
        $rows    = [];
        $headers = [];

        if (in_array($extension, ['xlsx', 'xls'])) {
            // Leer con PhpSpreadsheet
            try {
                $spreadsheet = IOFactory::load($filePath);
                $sheet       = $spreadsheet->getActiveSheet();
                $allRows     = $sheet->toArray(null, true, true, false);
                // Buscar fila de encabezados: contiene "Número de establecimiento que envía"
                $headerIdx = null;
                foreach ($allRows as $i => $row) {
                    foreach ($row as $cell) {
                        if ($cell !== null && stripos((string)$cell, 'establecimiento') !== false) {
                            $headerIdx = $i; break 2;
                        }
                    }
                }
                if ($headerIdx === null) {
                    echo json_encode(['status' => 'error', 'message' => 'No se encontró la fila de encabezados en el archivo']); exit;
                }
                $headers  = array_values($allRows[$headerIdx]);
                $dataRows = array_slice($allRows, $headerIdx + 1);
                foreach ($dataRows as $row) {
                    if (empty(array_filter($row, fn($v) => $v !== null && $v !== ''))) continue;
                    $rows[] = array_values($row);
                }
            } catch (\Exception $e) {
                echo json_encode(['status' => 'error', 'message' => 'Error leyendo el archivo Excel: ' . $e->getMessage()]); exit;
            }
        } else {
            // Leer CSV — detectar encabezados en la fila que empiece con "Número de establecimiento"
            $handle = fopen($filePath, 'r');
            if (!$handle) {
                echo json_encode(['status' => 'error', 'message' => 'No se pudo abrir el archivo']); exit;
            }
            $headerFound = false;
            while (($line = fgetcsv($handle, 0, ',')) !== false) {
                if (!$headerFound) {
                    // Detectar fila de encabezados buscando "establecimiento" en cualquier celda
                    $isHeader = false;
                    foreach ($line as $cell) {
                        if (stripos((string)$cell, 'establecimiento') !== false) {
                            $isHeader = true; break;
                        }
                    }
                    if ($isHeader) {
                        $headerFound = true;
                        $headers = $line;  // capturar fila de encabezados
                    }
                    continue;
                }
                if (empty(array_filter($line, fn($v) => trim($v) !== ''))) continue;
                $rows[] = $line;
            }
            fclose($handle);
        }

        if (empty($rows)) {
            echo json_encode(['status' => 'error', 'message' => 'No se encontraron filas de datos en el archivo']); exit;
        }

        // ── Mapa de columnas por nombre (tolera orden diferente y columnas extra) ──
        // Palabras clave para identificar cada columna necesaria:
        //   establecimiento → 'establecimiento'
        //   fecha transacción → 'transac'
        //   cargos totales → 'cargos'
        //   fecha de pago → 'pago' (sin 'monto')
        //   monto del pago → 'monto' + 'pago'
        //   monto del descuento / comisión → 'descuento' o 'comisi'
        //   IVA → 'iva'
        $colMap = [
            'establecimiento' => null,
            'fecha_trans'     => null,
            'cargos'          => null,
            'fecha_pago'      => null,
            'monto_pago'      => null,
            'comision'        => null,
            'iva'             => null,
            'numero_factura'  => null,
        ];
        foreach ($headers as $idx => $h) {
            $h = trim((string)$h);
            $h = function_exists('mb_strtolower') ? mb_strtolower($h) : strtolower($h);
            if (stripos($h, 'factura') !== false)                                         $colMap['numero_factura']  = $idx;
            elseif (stripos($h, 'establecimiento') !== false)                             $colMap['establecimiento'] = $idx;
            elseif (stripos($h, 'transac') !== false)                                     $colMap['fecha_trans']     = $idx;
            elseif (stripos($h, 'cargos') !== false)                                      $colMap['cargos']          = $idx;
            elseif (stripos($h, 'monto') !== false && stripos($h, 'pago') !== false)      $colMap['monto_pago']      = $idx;
            elseif (stripos($h, 'pago') !== false)                                        $colMap['fecha_pago']      = $idx;
            elseif (stripos($h, 'descuento') !== false || stripos($h, 'comisi') !== false) $colMap['comision']       = $idx;
            elseif (stripos($h, 'iva') !== false)                                         $colMap['iva']             = $idx;
        }
        // Para AMEX Comisiones exigimos encabezados reales (sin fallback por posición)
        if (in_array(null, $colMap, true)) {
            $faltantes = [];
            foreach ($colMap as $k => $v) {
                if ($v === null) $faltantes[] = $k;
            }
            echo json_encode([
                'status'  => 'error',
                'message' => 'No se detectaron columnas requeridas en el archivo AMEX: ' . implode(', ', $faltantes)
            ]);
            exit;
        }

        // ── Helper: parsear montos AMEX ─────────────────────────────────────
        // Formatos: "MXN$ 2,190.19" | "(MXN$ 24.09)" | MXN$ 879.26
        $parseMonto = function(string $raw): float {
            $s = preg_replace('/[^0-9.()\-]/', '', str_replace(',', '', $raw));
            // Paréntesis = positivo (son descuentos que sumamos como positivos)
            $s = trim($s, '()');
            return (float)$s;
        };

        // ── Helper: parsear fecha DD/M/YYYY o DD/MM/YYYY → Y-m-d ───────────
        $parseFecha = function(string $raw): ?string {
            $raw = trim($raw);
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $raw, $m)) {
                return sprintf('%04d-%02d-%02d', (int)$m[3], (int)$m[2], (int)$m[1]);
            }
            return null;
        };

        // ── Helper: normalizar establecimiento (quitar ceros líderes) ───────
        $normalizeAfil = function(string $raw): string {
            $t = trim($raw);
            return ltrim($t, '0') ?: $t;
        };
        $normalizeFactura = function(string $raw): string {
            return trim($raw);
        };

        // ── Conexión BD ─────────────────────────────────────────────────────
        try {
            $conn = new PDO("sqlsrv:Server=192.168.0.6;Database=TG", "cguser", "sahei1712");
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error de conexión a BD: ' . $e->getMessage()]); exit;
        }

        try {
            // ── Insertar log de upload ───────────────────────────────────────
            $uploadedBy = $_SESSION['tg_user']['Id'] ?? null;
            $conn->prepare("INSERT INTO AMEX_Envios_Uploads (nombre_archivo, anio, mes, total_filas, uploaded_by)
                            VALUES (?, ?, ?, 0, ?)")
                 ->execute([$originalName, date('Y'), date('m'), $uploadedBy]);
            $uploadId = (int)$conn->lastInsertId();

            // ── Procesar e insertar filas ────────────────────────────────────
            $stmtCheck = $conn->prepare(
                "SELECT COUNT(*) FROM AMEX_Envios
                 WHERE establecimiento = ? AND fecha_transaccion = ? AND fecha_pago = ? AND cargos_totales = ? AND numero_factura = ?"
            );
            $stmtIns = $conn->prepare(
                "INSERT INTO AMEX_Envios
                    (upload_id, establecimiento, fecha_transaccion, fecha_pago, cargos_totales, monto_pago, comision, iva, numero_factura)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );

            $inserted = 0;
            $skipped  = 0;
            $errors   = 0;

            foreach ($rows as $row) {
                // Columnas leídas por nombre de encabezado (orden flexible, columnas extra ignoradas)
                $establecimiento  = $normalizeAfil((string)($row[$colMap['establecimiento']] ?? ''));
                $fechaTransStr    = (string)($row[$colMap['fecha_trans']]     ?? '');
                $cargosStr        = (string)($row[$colMap['cargos']]          ?? '');
                $fechaPagoStr     = (string)($row[$colMap['fecha_pago']]      ?? '');
                $montoPagoStr     = (string)($row[$colMap['monto_pago']]      ?? '');
                $comisionStr      = (string)($row[$colMap['comision']]        ?? '');
                $ivaStr           = (string)($row[$colMap['iva']]             ?? '');
                $numeroFacturaRaw = (string)($row[$colMap['numero_factura']]  ?? '');

                if ($establecimiento === '') { $errors++; continue; }
                $numeroFactura = $normalizeFactura($numeroFacturaRaw);
                if ($numeroFactura === '') { $errors++; continue; }

                $fechaTrans = $parseFecha($fechaTransStr);
                $fechaPago  = $parseFecha($fechaPagoStr);
                if (!$fechaTrans || !$fechaPago) { $errors++; continue; }

                $cargos   = $parseMonto($cargosStr);
                $montoPago = $parseMonto($montoPagoStr);
                $comision = $parseMonto($comisionStr);
                $iva      = $parseMonto($ivaStr);

                if ($cargos <= 0 && $comision <= 0 && $iva <= 0) { $skipped++; continue; } // fila vacía sin valores monetarios

                // Antiduplicado
                $stmtCheck->execute([$establecimiento, $fechaTrans, $fechaPago, $cargos, $numeroFactura]);
                if ((int)$stmtCheck->fetchColumn() > 0) { $skipped++; continue; }

                try {
                    $stmtIns->execute([$uploadId, $establecimiento, $fechaTrans, $fechaPago, $cargos, $montoPago, $comision, $iva, $numeroFactura]);
                    $inserted++;
                } catch (\Exception $e) {
                    // Violación de índice único (race condition) — tratar como duplicado
                    $skipped++;
                }
            }

            // Actualizar total_filas en el log
            $conn->prepare("UPDATE AMEX_Envios_Uploads SET total_filas = ? WHERE id = ?")
                 ->execute([$inserted, $uploadId]);

            echo json_encode([
                'status'   => 'success',
                'inserted' => $inserted,
                'skipped'  => $skipped,
                'errors'   => $errors,
                'message'  => "$inserted registros nuevos insertados. $skipped duplicados omitidos."
                            . ($errors > 0 ? " $errors filas con errores de formato." : '')
            ]);
            exit;
        } catch (\Throwable $e) {
            echo json_encode(['status' => 'error', 'message' => 'Error AMEX comisiones: ' . $e->getMessage()]);
            exit;
        }
    }

    // =========================================================================
    // AMEX COMISIONES — Consulta agrupada por establecimiento + fecha_pago
    // =========================================================================

    public function get_amex_comisiones() {
        ob_clean();
        header('Content-Type: application/json');

        $year  = $_GET['year']  ?? date('Y');
        $month = $_GET['month'] ?? date('m');

        try {
            $conn = new PDO("sqlsrv:Server=192.168.0.6;Database=TG", "cguser", "sahei1712");
            $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // Verificar si hay datos para este mes (para saber si se subió el archivo)
            $stmtCheck = $conn->prepare(
                "SELECT COUNT(*) FROM AMEX_Envios
                 WHERE YEAR(fecha_pago) = ? AND MONTH(fecha_pago) = ?"
            );
            $stmtCheck->execute([$year, $month]);
            $totalRegistros = (int)$stmtCheck->fetchColumn();

            // Datos agrupados: un registro por establecimiento + fecha_pago
            $stmt = $conn->prepare(
                "SELECT
                    establecimiento,
                    CONVERT(VARCHAR(10), fecha_pago, 23) AS fecha_pago,
                    SUM(cargos_totales) AS total_bruto,
                    SUM(monto_pago)     AS total_neto,
                    SUM(comision)       AS total_comision,
                    SUM(iva)            AS total_iva
                 FROM AMEX_Envios
                 WHERE YEAR(fecha_pago) = ? AND MONTH(fecha_pago) = ?
                 GROUP BY establecimiento, fecha_pago
                 ORDER BY fecha_pago, establecimiento"
            );
            $stmt->execute([$year, $month]);
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);

            // Último upload del mes
            $stmtUpload = $conn->prepare(
                "SELECT TOP 1 nombre_archivo, created_at, total_filas
                 FROM AMEX_Envios_Uploads
                 WHERE anio = ? AND mes = ?
                 ORDER BY created_at DESC"
            );
            $stmtUpload->execute([$year, $month]);
            $ultimoUpload = $stmtUpload->fetch(PDO::FETCH_ASSOC);

            echo json_encode([
                'status'         => 'success',
                'data'           => $data,
                'total_registros'=> $totalRegistros,
                'ultimo_upload'  => $ultimoUpload ?: null
            ]);
        } catch (\Exception $e) {
            echo json_encode(['status' => 'error', 'message' => $e->getMessage(), 'data' => []]);
        }
        exit;
    }
}

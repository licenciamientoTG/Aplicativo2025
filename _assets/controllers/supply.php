<?php
// Incluir la clase generadora (ajusta la ruta según tu estructura)
require_once $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/GeneradorXMLPrecios.php';
require_once $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/common/AttachmentsPath.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Settings;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Helper\Sample;
use PhpOffice\PhpSpreadsheet\Reader\IReader;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat\Wizard\Duration;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx as XlsxReader;
use PhpOffice\PhpSpreadsheet\Collection\CellsFactory;


class Supply
{
    public $twig;
    public $route;
    public GasolinerasModel $gasolinerasModel;
    public TanquesModel $tanquesModel;
    public TVariasModel $tvariasModel;
    public PreciosModel $preciosModel;
    public EstacionesModel $estacionesModel;
    public DocumentosModel $documentosModel;
    public FacturasRecibidasModel $facturasRecibidasModel;

    public BinnaclePricesModel $binnaclePricesModel;
    public CreProductsByStationsModel $creProductsByStationsModel;

    public CreProductsModel $creProductsModel;
    public CreSubProductosModel $creSubProductosModel;

    public creSubProductosMarcaModel $creSubProductosMarcaModel;
    public XsdReportesVolumenesModel $xsdReportesVolumenesModel;
    public XsdEstacionServicioVolumenVendidoInventariosModel $xsdEstacionServicioVolumenVendidoInventariosModel;
    public XsdEstacionServicioVolumenModel $xsdEstacionServicioVolumenModel;
    public CreSuppliersModel $creSuppliersModel;
    public CreCarriersModel $creCarriersModel;
    public XsdEstacionServicioVolumenCompradoModel $xsdEstacionServicioVolumenCompradoModel;
    public MovimientosTanModel $movimientosTanModel;
    public ProveedoresModel $proveedores;
    public FacturasMovimientosTanquesModel $facturasMovimientosTanquesModel;
    public CrePlacesModel $crePlacesModel;
    public CrePricesModel $crePricesModel;
    private PermissionsModel $permissionsModel;
    public PetrotalReconciliationModel $petrotalReconciliationModel;
    public FuelReceptionScheduleModel $fuelReceptionScheduleModel;
    public FuelReceptionInvoiceModel $fuelReceptionInvoiceModel;
    public FuelReceptionAuditLogModel $fuelReceptionAuditLogModel;
    public FuelTerminalsModel $fuelTerminalsModel;
    public FuelCarriersModel $fuelCarriersModel;
    /**
     * @param $twig
     */
    public function __construct($twig)
    {
        $this->twig                                              = $twig;
        $this->route                                             = 'views/supply/';
        $this->gasolinerasModel                                  = new GasolinerasModel;
        $this->tanquesModel                                      = new TanquesModel();
        $this->tvariasModel                                      = new TVariasModel();
        $this->preciosModel                                      = new PreciosModel();
        $this->permissionsModel                                  = new PermissionsModel();
        $this->estacionesModel                                   = new EstacionesModel();
        $this->documentosModel                                   = new DocumentosModel();
        $this->binnaclePricesModel                               = new BinnaclePricesModel();
        $this->creProductsByStationsModel                        = new CreProductsByStationsModel();
        $this->creProductsModel                                  = new CreProductsModel();
        $this->creSubProductosModel                              = new CreSubProductosModel();
        $this->creSubProductosMarcaModel                         = new CreSubProductosMarcaModel();
        $this->xsdReportesVolumenesModel                         = new XsdReportesVolumenesModel();
        $this->xsdEstacionServicioVolumenModel                   = new XsdEstacionServicioVolumenModel();
        $this->xsdEstacionServicioVolumenVendidoInventariosModel = new XsdEstacionServicioVolumenVendidoInventariosModel();
        $this->creSuppliersModel                                 = new CreSuppliersModel();
        $this->creCarriersModel                                  = new CreCarriersModel();
        $this->xsdEstacionServicioVolumenCompradoModel           = new XsdEstacionServicioVolumenCompradoModel();
        $this->movimientosTanModel                               = new MovimientosTanModel();
        $this->proveedores                                       = new ProveedoresModel();
        $this->facturasRecibidasModel                            = new FacturasRecibidasModel();
        $this->facturasMovimientosTanquesModel                   = new FacturasMovimientosTanquesModel();
        $this->crePlacesModel                                    = new CrePlacesModel();
        $this->crePricesModel                                    = new CrePricesModel();
        $this->petrotalReconciliationModel                       = new PetrotalReconciliationModel;
        $this->fuelReceptionScheduleModel = new FuelReceptionScheduleModel();
        $this->fuelReceptionInvoiceModel = new FuelReceptionInvoiceModel();
        $this->fuelReceptionAuditLogModel = new FuelReceptionAuditLogModel();
        $this->fuelTerminalsModel = new FuelTerminalsModel();
        $this->fuelCarriersModel = new FuelCarriersModel();
    }

    /**
     * @return void
     * @throws Exception
     */
    function inventory(): void
    {
        $stations = $this->gasolinerasModel->get_active_stations();
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'inventory.html', compact('stations'));
        } else {
            $station_id = $_POST['station_id'] ?? 0;
            echo $this->twig->render($this->route . 'inventory.html', compact('stations', 'station_id'));
        }
    }

    function inventory_table($station_id): void
    {
        $station_id = empty($station_id) ? 0 : $station_id;
        $data = [];
        if ($station_id == 0) {
            $inventories = $this->tanquesModel->get_inventory();
        } else {
            $inventories = $this->tanquesModel->get_inventory_by_codgas($station_id);
        }

        if ($inventories) {
            foreach ($inventories as $inventory) {
                $porcent_data = (($inventory['current_volume'] * 100) / $inventory['CapacidadOpe']);
                $porcent = "
                    <div class=\"d-flex flex-column w-100\">
                        <span class=\"me-2 mb-1 text-muted\">" . number_format($porcent_data, 2, '.', ',') . "%</span>
                        <div class=\"progress progress-sm bg-" . ($porcent_data < 10 ? 'danger' : ($porcent_data < 30 ? 'warning' : 'success')) . "-light w-100\">
                            <div class=\"progress-bar bg-" . ($porcent_data < 10 ? 'danger' : ($porcent_data < 30 ? 'warning' : 'success')) . "\" role=\"progressbar\" style=\"width: " . $porcent_data . "%;\"></div>
                        </div>
                    </div>
                ";
                if ($inventory['average_daily_sales'] != 0) {
                    $inventory['diasinv'] = $inventory['current_volume'] / $inventory['average_daily_sales'];
                    $inventory['status'] = $inventory['diasinv'] > 3 ? '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-check-circle align-middle me-2 text-success"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>' : ($inventory['diasinv'] > 1 ? '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-alert-circle align-middle me-2 text-warning"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>' : '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-x-circle align-middle me-2 text-danger"><circle cx="12" cy="12" r="10"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>');
                } else {
                    $inventory['diasinv'] = 0;
                    $inventory['status'] = 'N/A';
                }
                $tanque_activo = ($inventory['tanque_est'] ?? 0) == 0;
                $producto = "
                    <div class=\"d-flex flex-column\">
                        <span class=\"fw-semibold\">" . htmlspecialchars($inventory['product_name']) . "</span>
                        <span class=\"small text-muted mt-1\">
                            CodTanque: <strong>" . htmlspecialchars($inventory['tanque_cod'] ?? $inventory['tank_id']) . "</strong>
                            &nbsp;-&nbsp;" . htmlspecialchars($inventory['tanque_den'] ?? '') . "
                            &nbsp;-&nbsp;Status:
                            <span class=\"badge bg-" . ($tanque_activo ? 'success' : 'secondary') . "-light text-" . ($tanque_activo ? 'success' : 'secondary') . "\">" . ($tanque_activo ? 'Activo' : 'Inactivo') . "</span>
                        </span>
                    </div>
                ";
                $data[] = [
                    'ESTACION' => $inventory['station_name'],
                    'PRODUCTO' => $producto,
                    'PRODUCTO_TEXT' => $inventory['product_name'], // texto plano para exportar a Excel
                    'CAP' => $inventory['CapacidadOpe'],
                    'VOLUMEN' => number_format($inventory['current_volume'], 2, '.', ','),
                    'PORCENTAJE' => $porcent,
                    'PORCENTAJE_TEXT' => number_format($porcent_data, 2, '.', ',') . '%', // texto plano para exportar a Excel
                    'VENTA' => is_null($inventory['total_sales']) ? 0 : number_format($inventory['total_sales'], 2, '.', ','), // $inventory['total_sales'],
                    'PROMEDIO' => is_null($inventory['average_daily_sales']) ? 0 : number_format($inventory['average_daily_sales'], 2, '.', ','), // $inventory['average_daily_sales'],
                    'DIASINV' => number_format($inventory['diasinv'], 1),
                    'STATUS' => $inventory['status'],
                    'TANQUE_STATUS' => $tanque_activo ? 'Activo' : 'Inactivo', // Activo/Inactivo del tanque, para exportar a Excel
                ];
            }
        }
        json_output(array("data" => $data));
    }

    /**
     * Exporta a Excel exactamente lo que el usuario está viendo en
     * /supply/inventory (respeta los filtros de la tabla) -- el JS ya
     * tiene las filas resueltas en texto plano, así que este endpoint
     * solo construye el .xlsx a partir de filas ya armadas.
     *
     * Se genera server-side con PhpSpreadsheet (mismo patrón que
     * scheduling_export()) en vez de usar el botón "excel" de
     * DataTables: ese botón construye el .xlsx a mano en JS y es frágil
     * con datos complejos (truena o entrega el archivo vacío).
     */
    public function inventory_export(): void
    {
        $filasJson = $_POST['filas'] ?? '[]';
        $filas = json_decode($filasJson, true);
        if (!is_array($filas)) {
            http_response_code(400);
            echo 'Datos inválidos';
            return;
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inventario');

        $encabezados = ['ESTACIÓN', 'PRODUCTO', 'STATUS', 'CAP. OPERATIVA', 'VOLUMEN ACTUAL', 'PORCENTAJE'];
        $sheet->fromArray($encabezados, null, 'A1');
        $sheet->getStyle('A1:F1')->getFont()->setBold(true);

        $row = 2;
        foreach ($filas as $f) {
            $sheet->fromArray([
                $f['estacion'] ?? '',
                $f['producto'] ?? '',
                $f['status'] ?? '',
                (float)($f['cap'] ?? 0),
                $f['volumen'] ?? '',
                $f['porcentaje'] ?? '',
            ], null, "A{$row}");
            $row++;
        }
        foreach (range('A', 'F') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $archivo = 'inventario_tanques_' . date('Y-m-d_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment;filename=\"{$archivo}\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    private function groupByStation($array): array
    {
        $groupedArray = [];
        foreach ($array as $item) {
            $station = $item['Estacion'];
            if (!isset($groupedArray[$station])) {
                $groupedArray[$station] = [];
            }
            $groupedArray[$station][] = $item;
        }
        return $groupedArray;
    }

    /**
     * Abastos → Reportes → Incrementos: descargas del día y su estado de
     * compra (factura). La vista pide los datos a incrementos_datos().
     */
    public function incrementos(): void
    {
        if (!authorized(33)) {
            (new Errors())->get404();
            return;
        }
        $hoy   = date('Y-m-d');
        $fecha = $this->fechaIncrementos($_GET['fecha'] ?? '') ?? $hoy;
        echo $this->twig->render($this->route . 'incrementos.html', compact('fecha', 'hoy'));
    }

    public function incrementos_datos(): void
    {
        if (!authorized(33)) {
            http_response_code(403);
            json_output(['success' => false, 'message' => 'No tienes permiso para ver este reporte.']);
        }
        $fecha = $this->fechaIncrementos($_GET['fecha'] ?? '');
        if ($fecha === null) {
            http_response_code(422);
            json_output(['success' => false, 'message' => 'La fecha no es válida. Usa el formato AAAA-MM-DD.']);
        }
        $rows = $this->movimientosTanModel->incrementos_por_dia(dateToInt($fecha));
        json_output(['success' => true, 'fecha' => $fecha, 'data' => $rows]);
    }

    /** Lo capturado de una factura asignada a un incremento (modal del reporte). */
    public function incrementos_factura(int $codgas, int $folio, int $nro): void
    {
        if (!authorized(33)) {
            http_response_code(403);
            json_output(['success' => false, 'message' => 'No tienes permiso para ver este reporte.']);
        }
        $factura = $this->movimientosTanModel->factura_de_incremento($codgas, $folio, $nro);
        if ($factura === false) {
            http_response_code(500);
            json_output(['success' => false, 'message' => 'No se pudo consultar la factura en SG12.']);
        }
        if ($factura === null) {
            http_response_code(404);
            json_output(['success' => false, 'message' => "La factura {$nro} no está asignada al incremento {$folio}."]);
        }
        json_output(['success' => true, 'factura' => $factura]);
    }

    /** Fecha Y-m-d real y no futura, o null. */
    private function fechaIncrementos(string $valor): ?string
    {
        $d = DateTime::createFromFormat('!Y-m-d', $valor);
        if (!$d || $d->format('Y-m-d') !== $valor || $valor > date('Y-m-d')) {
            return null;
        }
        return $valor;
    }

    public function inventory_mov(): void
    {
        //        Verificamos si date y station_id estan seteados
        $from = $_GET['from'] ?? date('Y-m-d');
        $station_id = $_GET['station_id'] ?? false;
        $stations = $this->gasolinerasModel->get_active_stations();
        echo $this->twig->render($this->route . 'inventory_mov.html', compact('from', 'station_id', 'stations'));
    }

    function inventory_mov_table($from, $station_id): void
    {
        $data = [];
        if ($movements = $this->tanquesModel->sp_obtener_inventarios_por_movimientos_tanque($from, $station_id)) {
            foreach ($movements as $movement) {
                $data[] = [
                    'ESTACION'   => $movement['abr'],
                    'TURNO'      => $movement['Turno'],
                    'PRODUCTO'   => $movement['Tanque'],
                    'CAP'        => $movement['CapacidadOpe'],
                    'VOLUMEN'    => $movement['current_volume'],
                    'PORCENTAJE' => ($movement['current_volume'] / $movement['CapacidadOpe']) * 100,
                ];
            }
        }
        json_output(array("data" => $data));
    }

    function fuel_prices(): void
    {
        $canViewCurrent = authorized(42);
        $historyPermission = $this->historyPricesPermissionId();
        $canViewHistory = $historyPermission !== false && authorized($historyPermission);
        if (!$canViewCurrent && !$canViewHistory) { http_response_code(403); echo 'No tienes permiso para acceder a esta sección'; return; }

        $prices = $canViewCurrent ? $this->preciosModel->get_today_prices() : [];
        binnacle_register_prices($_SESSION['tg_user']['Id'], 'Ingreso', 'Se ingresó a la pantalla de precios de combustibles', $_SERVER['REMOTE_ADDR'], 'supply.php', 'fuel_prices');
        $stations = $canViewCurrent ? $this->gasolinerasModel->get_active_station_TG() : [];

        $mensajeFinal = 'No existe programación para cambio de precios de combustibles el día de hoy.';
        if ($canViewCurrent && ($todaySchedule = $this->preciosModel->get_today_schedules())) {
            // Construir el mensaje final
            $mensajeFinal = "<p class=\"d-inline-flex gap-1\">
                                  <a data-bs-toggle=\"collapse\" href=\"#collapseExample\" role=\"button\" aria-expanded=\"false\" aria-controls=\"collapseExample\">Notificación de actualización de precios de combustibles para el día de hoy <svg xmlns=\"http://www.w3.org/2000/svg\" width=\"24\" height=\"24\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" class=\"feather feather-arrow-down align-middle me-2\"><line x1=\"12\" y1=\"5\" x2=\"12\" y2=\"19\"></line><polyline points=\"19 12 12 19 5 12\"></polyline></svg></a>
                                </p>
                                <div class=\"collapse\" id=\"collapseExample\">
                                  <div class=\"card card-body\">";
            $transformedArray = [];
            foreach ($todaySchedule as $key => $item) {
                $station = $item['Estacion'];

                // Si la estación no existe en el nuevo array, inicializarla
                if (!isset($transformedArray[$station])) {
                    $transformedArray[$station] = [];
                }

                // Agregar el producto a la estación
                $transformedArray[$station][] = [
                    "Producto" => $item["Producto"],
                    "Hora" => $item["Hora"],
                    "Precio" => $item["Precio"]
                ];
            }
            $mensajeFinal .= '<ul class="list-group">';
            foreach ($transformedArray as $station => $products) {
                $mensajeFinal .= '<li class="list-group-item d-flex justify-content-between align-items-start p-1"><div class="ms-2 me-auto" style="font-size: x-small"><b>' . $station . ' (' . $products[0]['Hora'] . ')</b> | ';
                foreach ($products as $product) {
                    $mensajeFinal .= ' ' . $product['Producto'] . ' a $' . number_format($product['Precio'], 2) . '';
                }
                $mensajeFinal .= '</div></li>';
            }
            $mensajeFinal .= '</ul>';
            $mensajeFinal .= "</div></div>";
        }

        $mensajeFinal2 = '<b class="text-muted">No existe programación para cambio de precios de combustibles el día de mañana.</b>';
        if ($canViewCurrent && ($tomorrowSchedule = $this->preciosModel->getTomorrowSchedules())) {
            // Construir el mensaje final
            $mensajeFinal2 = "<p class=\"d-inline-flex gap-1\">
                                  <a data-bs-toggle=\"collapse\" href=\"#collapseTomorrow\" role=\"button\" aria-expanded=\"false\" aria-controls=\"collapseTomorrow\">Notificación de actualización de precios de combustibles para el día de mañana <svg xmlns=\"http://www.w3.org/2000/svg\" width=\"24\" height=\"24\" viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"2\" stroke-linecap=\"round\" stroke-linejoin=\"round\" class=\"feather feather-arrow-down align-middle me-2\"><line x1=\"12\" y1=\"5\" x2=\"12\" y2=\"19\"></line><polyline points=\"19 12 12 19 5 12\"></polyline></svg></a>
                                </p>
                                <div class=\"collapse\" id=\"collapseTomorrow\">
                                  <div class=\"card card-body\">";
            $transformedArray = [];
            foreach ($tomorrowSchedule as $key => $item) {
                $station = $item['Estacion'];

                // Si la estación no existe en el nuevo array, inicializarla
                if (!isset($transformedArray[$station])) {
                    $transformedArray[$station] = [];
                }

                // Agregar el producto a la estación
                $transformedArray[$station][] = [
                    "Producto" => $item["Producto"],
                    "Hora" => $item["Hora"],
                    "Precio" => $item["Precio"]
                ];
            }
            $mensajeFinal2 .= '<ul class="list-group">';
            foreach ($transformedArray as $station => $products) {
                $mensajeFinal2 .= '<li class="list-group-item d-flex justify-content-between align-items-start p-1"><div class="ms-2 me-auto" style="font-size: x-small"><b>' . $station . ' (' . $products[0]['Hora'] . ')</b> | ';
                foreach ($products as $product) {
                    $mensajeFinal2 .= ' ' . $product['Producto'] . ' a $' . number_format($product['Precio'], 2) . '';
                }
                $mensajeFinal2 .= '</div></li>';
            }
            $mensajeFinal2 .= '</ul>';
            $mensajeFinal2 .= "</div></div>";
        }

        $history_stations = $canViewHistory ? $this->preciosModel->get_history_stations() : [];

        echo $this->twig->render($this->route . 'fuel_prices.html', compact('stations', 'mensajeFinal', 'mensajeFinal2', 'prices', 'history_stations', 'canViewCurrent', 'canViewHistory'));
    }

    private function historyPricesPermissionId(): int|false
    {
        return $this->permissionsModel->get_active_permission_id('read', 'Abastos', 'Histórico precios combustibles - Lectura');
    }

    /**
     * Histórico de precios por estación(es) y rango de meses (POST: codgas[], from=YYYY-MM, to=YYYY-MM).
     * Devuelve, por estación y producto, el precio vigente al iniciar el periodo
     * seguido de cada cambio con su diferencia contra el precio anterior.
     */
    function fuel_price_history(): void
    {
        $permission = $this->historyPricesPermissionId();
        if ($permission === false || !authorized($permission)) { http_response_code(403); json_output(['error' => 'Sin permiso']); return; }
        $codgas = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['codgas'] ?? [])))));
        $fromMonth = $_POST['from'] ?? '';
        $toMonth   = $_POST['to'] ?? '';

        $fail = function (string $message) {
            http_response_code(422);
            json_output(['error' => $message]);
        };

        if (!$codgas) {
            $fail('Selecciona al menos una estación.');
            return;
        }
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $fromMonth) || !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $toMonth)) {
            $fail('El periodo no es válido.');
            return;
        }

        $start = new DateTime($fromMonth . '-01');
        $end   = (new DateTime($toMonth . '-01'))->modify('last day of this month');
        if ($start > $end) {
            $fail('El mes inicial debe ser anterior o igual al mes final.');
            return;
        }
        $months = ((int) $end->format('Y') - (int) $start->format('Y')) * 12 + (int) $end->format('n') - (int) $start->format('n') + 1;
        if ($months > 48) {
            $fail('El periodo puede abarcar como máximo 48 meses.');
            return;
        }

        $fromInt  = dateToInt($start->format('Y-m-d'));
        $untilInt = dateToInt($end->format('Y-m-d'));

        binnacle_register_prices($_SESSION['tg_user']['Id'], 'Consulta', 'Se consultó el histórico de precios: estaciones ' . implode(',', $codgas) . " de {$fromMonth} a {$toMonth}", $_SERVER['REMOTE_ADDR'], 'supply.php', 'fuel_price_history');

        $names = [];
        foreach ($this->preciosModel->get_history_stations() as $station) {
            $names[(int) $station['Codigo']] = preg_replace('/^\s*\d+\s+/', '', (string) $station['Nombre']);
        }

        $families = [179 => 'regular', 192 => 'regular', 180 => 'premium', 193 => 'premium', 181 => 'diesel'];
        $products = [
            179 => 'T-Máxima Regular',
            192 => 'Regular (< 91 octanos)',
            180 => 'T-Super Premium',
            193 => 'Premium (≥ 91 octanos)',
            181 => 'Diesel Automotriz',
        ];

        // Agrupar por estación + familia: 179 y 192 son la misma "regular" en
        // estaciones distintas, así la gráfica tiene una sola línea por estación.
        $series = [];
        foreach ($this->preciosModel->get_prices_before($codgas, $fromInt) as $row) {
            $key = $row['codgas'] . '|' . $families[(int) $row['codprd']];
            // Si una estación tuviera ambos códigos, gana el más reciente.
            $ts = (int) $row['fch'] * 10000 + (int) $row['hra'];
            if (!isset($series[$key]['initial']) || $ts > $series[$key]['initial']['ts']) {
                $series[$key]['initial'] = $row + ['ts' => $ts];
            }
        }
        foreach ($this->preciosModel->get_price_history($codgas, $fromInt, $untilInt) as $row) {
            $key = $row['codgas'] . '|' . $families[(int) $row['codprd']];
            $series[$key]['changes'][] = $row + ['ts' => (int) $row['fch'] * 10000 + (int) $row['hra']];
        }

        $nowTs = dateToInt(date('Y-m-d')) * 10000 + (int) date('Hi');
        $rows = [];
        foreach ($series as $key => $group) {
            [$gas, $family] = explode('|', $key);
            $gas = (int) $gas;
            $previous = null;

            $make = function (array $row, bool $initial) use (&$previous, $gas, $family, $names, $products, $nowTs) {
                $hra = (int) $row['hra'];
                $pre = round((float) $row['pre'], 2);
                $out = [
                    'codgas'     => $gas,
                    'estacion'   => $names[$gas] ?? ('Estación ' . $gas),
                    'familia'    => $family,
                    'codprd'     => (int) $row['codprd'],
                    'producto'   => $products[(int) $row['codprd']] ?? (string) $row['codprd'],
                    'fecha'      => intToDate((int) $row['fch']),
                    'hora'       => sprintf('%02d:%02d', intdiv($hra, 100), $hra % 100),
                    'ts'         => $row['ts'],
                    'precio'     => $pre,
                    'anterior'   => $previous,
                    'diferencia' => ($previous === null || $initial) ? null : round($pre - $previous, 2),
                    'inicial'    => $initial,
                    'programado' => $row['ts'] > $nowTs,
                ];
                $previous = $pre;
                return $out;
            };

            if (isset($group['initial'])) {
                $rows[] = $make($group['initial'], true);
            }
            if (isset($group['changes'])) {
                usort($group['changes'], fn($a, $b) => $a['ts'] <=> $b['ts']);
                foreach ($group['changes'] as $change) {
                    $rows[] = $make($change, false);
                }
            }
        }

        json_output([
            'desde'      => $start->format('Y-m-d'),
            'hasta'      => $end->format('Y-m-d'),
            'estaciones' => array_map(fn($c) => ['codgas' => $c, 'nombre' => $names[$c] ?? ('Estación ' . $c)], $codgas),
            'rows'       => $rows,
        ]);
    }

    function price_list() {
        echo $this->twig->render($this->route . 'price_list.html');
    }

    function price_list_data() {
        $data = [];
        if ($rows = $this->crePricesModel->getLatest()) {
            foreach ($rows as $row) {
                $data[] = [
                    'id'             => $row['place_id'],
                    'empresa'        => $row['name'],
                    'permiso_cre'    => $row['cre_id'],
                    'ubicacion'      => $row['location_y'] . ', ' . $row['location_x'],
                    'precio_regular' => $row['regular'],
                    'precio_premium' => $row['premium'],
                    'precio_diesel'  => $row['diesel'],
                    'fecha'          => $row['fetched_at'],
                ];
            }
        }
        json_output(['data' => $data]);
    }

    function datatable_product_prices()
    {
        if (!authorized(42)) { http_response_code(403); json_output(['error' => 'Sin permiso']); return; }
        binnacle_register_prices($_SESSION['tg_user']['Id'], 'Visualización', 'Se visualizo la tabla de precios de combustibles', $_SERVER['REMOTE_ADDR'], 'supply.php', 'binnacle_register_prices');
        $data = [];
        $stations = $this->gasolinerasModel->get_active_station_TG();

        $prices = [];
        foreach ($stations as $station) {
            $stationPrices = $this->gasolinerasModel->get_fuel_prices_by_station($station['Servidor'], $station['BaseDatos'], $station['Codigo'], $station['Estacion'], $station['Nombre']);
            // Añadir el permisoCre a cada precio de la estación
            $stationPrices[0]['permisoCre'] = $station['PermisoCRE'];
            $prices[] = $stationPrices;
        }
        if ($prices) {
            foreach ($prices as $item) {

                $options_maxima = '
                <div class="dropdown">
                    <a class="dropdown-toggle text-light" href="#" role="button" id="dropdownMenuLink" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        $' . number_format($item[0]['pre_actual_codprd_179'], 2, '.', ',') . '
                    </a>
        
                    <div class="dropdown-menu" aria-labelledby="dropdownMenuLink">
                        <a class="dropdown-item" href="javascript:void(0);" onclick="update_price(179, ' . $item[0]['codgas'] . ', ' . $item[0]['fch_actual_codprd_179'] . ', ' . $item[0]['hra_actual_codprd_179'] . ', ' . number_format($item[0]['pre_actual_codprd_179'], 2, '.', ',') . ')"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-edit-2 align-middle me-2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg> Editar</a>
                        <a class="dropdown-item" href="javascript:void(0);" onclick="delete_price(179, ' . $item[0]['codgas'] . ', ' . $item[0]['fch_actual_codprd_179'] . ', ' . $item[0]['hra_actual_codprd_179'] . ')"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-trash-2 align-middle me-2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg> Eliminar</a>
                    </div>
                </div>
                ';

                $options_super = '
                <div class="dropdown">
                    <a class="dropdown-toggle text-light" href="#" role="button" id="dropdownMenuLink" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        $' . number_format($item[0]['pre_actual_codprd_180'], 2, '.', ',') . '
                    </a>
        
                    <div class="dropdown-menu" aria-labelledby="dropdownMenuLink">
                        <a class="dropdown-item" href="javascript:void(0);" onclick="update_price(180, ' . $item[0]['codgas'] . ', ' . $item[0]['fch_actual_codprd_180'] . ', ' . $item[0]['hra_actual_codprd_180'] . ', ' . number_format($item[0]['pre_actual_codprd_180'], 2, '.', ',') . ')"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-edit-2 align-middle me-2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg> Editar</a>
                        <a class="dropdown-item" href="javascript:void(0);" onclick="delete_price(180, ' . $item[0]['codgas'] . ', ' . $item[0]['fch_actual_codprd_180'] . ', ' . $item[0]['hra_actual_codprd_180'] . ')"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-trash-2 align-middle me-2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg> Eliminar</a>
                    </div>
                </div>
                ';

                $options_diesel = '
                <div class="dropdown">
                    <a class="dropdown-toggle text-dark" href="#" role="button" id="dropdownMenuLink" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                        $' . number_format($item[0]['pre_actual_codprd_181'], 2, '.', ',') . '
                    </a>
        
                    <div class="dropdown-menu" aria-labelledby="dropdownMenuLink">
                        <a class="dropdown-item" href="javascript:void(0);" onclick="update_price(181, ' . $item[0]['codgas'] . ', ' . $item[0]['fch_actual_codprd_181'] . ', ' . $item[0]['hra_actual_codprd_181'] . ', ' . number_format($item[0]['pre_actual_codprd_181'], 2, '.', ',') . ')"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-edit-2 align-middle me-2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg> Editar</a>
                        <a class="dropdown-item" href="javascript:void(0);" onclick="delete_price(181, ' . $item[0]['codgas'] . ', ' . $item[0]['fch_actual_codprd_181'] . ', ' . $item[0]['hra_actual_codprd_181'] . ')"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-trash-2 align-middle me-2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg> Eliminar</a>
                    </div>
                </div>
                ';

                $data[] = array(
                    'CODEST'               => $item[0]['station'],
                    'ESTACION'             => $item[0]['station_name'] . '<p class="m-0 p-0 text-nowrap">' . $item[0]['permisoCre'] . '</p>',
                    'PRECIOANTERIORMAXIMA' => '<p class="m-0 p-0 text-center">$' . number_format($item[0]['pre_anterior_codprd_179'], 2, '.', ',') . '<p class="m-0 p-0 text-center">' . (intToDate($item[0]['fch_anterior_codprd_179'])) . '</p>',
                    'PRECIONUEVOMAXIMA'    => $options_maxima . '<p class="m-0 p-0 text-center" data-toggle="tooltip" title="Hora: ' . $item[0]['hra_actual_codprd_179'] . '">' . (intToDate($item[0]['fch_actual_codprd_179'])) . '</p>',
                    'DIFERENCIAMAXIMA'     => (is_null($item[0]['pre_actual_codprd_179']) ? 'N/A' : ('$' . number_format($item[0]['pre_actual_codprd_179'] - $item[0]['pre_anterior_codprd_179'], 2, '.', ','))),
                    'PRECIOANTERIORSUPER'  => (is_null($item[0]['pre_anterior_codprd_180']) ? 'N/A' : ('<p class="m-0 p-0 text-center">$' . number_format($item[0]['pre_anterior_codprd_180'], 2, '.', ',') . '</p> <p class="m-0 p-0 text-center">' . (intToDate($item[0]['fch_anterior_codprd_180'])) . '</p>')),
                    'PRECIONUEVOSUPER'     => (is_null($item[0]['pre_actual_codprd_180']) ? 'N/A' : ($options_super . '<p class="m-0 p-0 text-center" data-toggle="tooltip" title="Hora: ' . $item[0]['hra_actual_codprd_180'] . '">' . (intToDate($item[0]['fch_actual_codprd_180'])) . '</p>')),
                    'DIFERENCIASUPER'      => (is_null($item[0]['pre_actual_codprd_180']) ? 'N/A' : ('$' . number_format($item[0]['pre_actual_codprd_180'] - $item[0]['pre_anterior_codprd_180'], 2, '.', ','))),
                    'PRECIOANTERIORDIESEL' => (is_null($item[0]['pre_anterior_codprd_181']) ? 'N/A' : ('<p class="m-0 p-0 text-center">$' . number_format($item[0]['pre_anterior_codprd_181'], 2, '.', ',') . '</p> <p class="m-0 p-0 text-center">' . (intToDate($item[0]['fch_anterior_codprd_181'])) . '</p>')),
                    'PRECIONUEVODIESEL'    => (is_null($item[0]['pre_actual_codprd_181']) ? 'N/A' : ($options_diesel . '<p class="m-0 p-0 text-center" data-toggle="tooltip" title="Hora: ' . $item[0]['hra_actual_codprd_181'] . '">' . (intToDate($item[0]['fch_actual_codprd_181'])) . '</p>')),
                    'DIFERENCIADIESEL'     => (is_null($item[0]['pre_actual_codprd_181']) ? 'N/A' : ('$' . number_format($item[0]['pre_actual_codprd_181'] - $item[0]['pre_anterior_codprd_181'], 2, '.', ',')))
                );
            }
        }
        json_output(array("data" => $data));
    }

    // Función para construir el mensaje de una estación


    function delete_price($codprd, $codgas, $fch, $hra)
    {
        if (!authorized(42)) { http_response_code(403); echo 'Sin permiso'; return; }

        binnacle_register_prices($_SESSION['tg_user']['Id'], 'Eliminación', "Se eliminó el siguiente registro: codprd: {$codprd}, codgas: {$codgas}, fch: {$fch}, hra: {$hra}.", $_SERVER['REMOTE_ADDR'], 'supply.php', 'delete_price');
        if ($this->preciosModel->delete_price($codprd, $codgas, $fch, $hra)) {
            setFlashMessage('success', 'Precio eliminado correctamente');
        } else {
            setFlashMessage('error', 'No se pudo eliminar el precio');
        }
        header('Location: /supply/fuel_prices');
    }

    function send_prices()
    {
        if (!authorized(42)) { http_response_code(403); echo 'Sin permiso'; return; }
        $pre = $_GET['pre'];
        $fch = $_GET['from'];
        $hour = str_replace(":", "", $_GET['hour']);
        $codprd = $_GET['product'];
        $stations = $_GET['codgas'];


        // Si precio es igual a cero, no se puede enviar
        if ($pre == 0) {
            setFlashMessage('error', 'El precio no puede ser cero');
            echo $this->twig->render($this->route . 'fuel_prices.html', ['error' => 'El precio no puede ser cero']);
            return;
        }

        $ieps = $this->tvariasModel->get_ieps();

        foreach ($stations as $codgas) {
            $iva = $this->estacionesModel->get_iva($codgas);
            switch ($codprd) {
                case 181:
                    $ieps_val = $ieps[0]['abr'];
                    break;
                case 180:
                    $ieps_val = $ieps[1]['abr'];
                    break;
                case 179:
                    $ieps_val = $ieps[2]['abr'];
                    break;
                case 192:
                    $ieps_val = $ieps[2]['abr'];
                    break;
                case 193:
                    $ieps_val = $ieps[1]['abr'];
                    break;
            }
            if (in_array($codgas, [33, 34, 35, 36, 37, 38])) { // Travel, Picachos, Ventanas, San Rafael, Puertecito
                if ($codprd == 179) {
                    $codprd = 192;
                } elseif ($codprd == 180) {
                    $codprd = 193;
                }
            }

            // binnacle_register_prices($_SESSION['tg_user']['Id'], 'Creación', "Se creó un nuevo precio | codprd: {$codprd}, codgas: {$codgas}, fch: {$fch}, hra: {$hour}, pre: {$pre}, iva: {$iva}, ieps: {$ieps}.", $_SERVER['REMOTE_ADDR'], 'supply.php', 'send_prices');
            $this->preciosModel->capture_prices($codprd, dateToInt($fch), $hour, $pre, $iva, $codgas, $ieps_val);
        }
        setFlashMessage('success', 'Precios enviados correctamente');
        redirect('/supply/fuel_prices');
    }

    function get_ieps($codprd)
    {
        if (!authorized(42)) { http_response_code(403); json_output(['error' => 'Sin permiso']); return; }
        $ieps = $this->tvariasModel->get_ieps();
        switch ($codprd) {
            case 193:
                $ieps = $ieps[1];
                break;
            case 192:
                $ieps = $ieps[2];
                break;
            case 181:
                $ieps = $ieps[0];
                break;
            case 180:
                $ieps = $ieps[1];
                break;
            case 179:
                $ieps = $ieps[2];
                break;
        }
        json_output($ieps);
    }

    function update_price()
    {
        if (!authorized(42)) { http_response_code(403); json_output(['status' => 'Error', 'message' => 'Sin permiso']); return; }
        $codprd = $_POST['codprd'];
        $codgas = $_POST['codgas'];
        $fch = $_POST['fch'];
        $hra = $_POST['hra'];
        $pre = $_POST['pre'];

        // Vamos a comprobar que el precio no sea cero
        if ($pre == 0) {
            json_output(['status' => 'Error', 'message' => 'El precio no puede ser cero']);
        }
        // Vamos a comprobar que codgas no sea cero o null
        if ($codgas == 0 || is_null($codgas)) {
            json_output(['status' => 'Error', 'message' => 'La estación no es válida']);
        }

        // Vamos a comprobar que fch no sea cero o null
        if ($fch == 0 || is_null($fch)) {
            json_output(['status' => 'Error', 'message' => 'La fecha no es válida']);
        }
        // Vamos a comprobar que hra este entre 0 y 2359
        if ($hra < 0 || $hra > 2359) {
            json_output(['status' => 'Error', 'message' => 'La hora no es válida']);
        }

        // Vamos a comprobar que el producto sea 179, 180 o 181
        if ($codprd != 179 && $codprd != 180 && $codprd != 181) {
            json_output(['status' => 'Error', 'message' => 'El producto no es válido']);
        }

        // Vamos a modificar el precio
        $this->preciosModel->update_price($codprd, $codgas, $fch, $hra, $pre);

        binnacle_register_prices($_SESSION['tg_user']['Id'], 'Actualización', "Se actualizó el siguiente precio | codprd: {$codprd}, codgas: {$codgas}, fch: {$fch}, hra: {$hra}, pre: {$pre}.", $_SERVER['REMOTE_ADDR'], 'supply.php', 'send_prices');

        json_output(['status' => 'Success', 'message' => 'Precio actualizado correctamente']);
    }

    function get_binnacle(): void
    {
        $binnacle = $this->binnaclePricesModel->get_binnacle();
        echo $this->twig->render($this->route . 'binnacle.html', compact('binnacle'));
    }

    function changes(): void
    {
        echo $this->twig->render($this->route . 'changes.html');
    }

    function tgr01()
    {
        $stations = $this->gasolinerasModel->get_active_stations();
        isset($_GET['codgas']) ? $codgas = $_GET['codgas'] : $codgas = 7;
        isset($_GET['from']) ? $from = $_GET['from'] : $from = date('Y-m-d');
        isset($_GET['to']) ? $to = $_GET['to'] : $to = date('Y-m-d');
        isset($_GET['shift']) ? $shift = $_GET['shift'] : $shift = 0;
        isset($_GET['product']) ? $product = $_GET['product'] : $product = 0;

        $data = $this->gasolinerasModel->GetVentasLogistica(dateToInt($from), dateToInt($to), intval($codgas), intval($product));

        echo $this->twig->render($this->route . 'tgr01.html', compact('stations', 'from', 'to', 'codgas', 'shift', 'product', 'data'));
    }

    function inventarioMermas()
    {
        $stations = $this->gasolinerasModel->get_active_stations();
        isset($_GET['codgas']) ? $codgas = $_GET['codgas'] : $codgas = 7;
        isset($_GET['from']) ? $from = $_GET['from'] : $from = date('Y-m-d');
        isset($_GET['to']) ? $to = $_GET['to'] : $to = date('Y-m-d');
        isset($_GET['shift']) ? $shift = $_GET['shift'] : $shift = 0;
        isset($_GET['product']) ? $product = $_GET['product'] : $product = 0;

        $data = $this->gasolinerasModel->GetInventarioMermasConsolidado(dateToInt($from), dateToInt($to), intval($codgas), intval($product));

        echo $this->twig->render($this->route . 'inventarioMermas.html', compact('stations', 'from', 'to', 'codgas', 'shift', 'product', 'data'));
    }

    function creProducts()
    {
        $stations = $this->gasolinerasModel->get_active_station_TG();
        $products = $this->creProductsModel->getRows();
        echo $this->twig->render($this->route . 'creProducts.html', compact('stations', 'products'));
    }

    function datatable_creProducts()
    {
        $data = [];
        if ($products = $this->creProductsByStationsModel->getRows()) {
            foreach ($products as $product) {
                $actions = '<a href="javascript:void(0);" class="btn btn-sm btn-primary"><i class="fas fa-edit"></i></a>';
                $data[] = [
                    'ID'             => $product['id'],
                    'ESTACIÓN'       => $product['gasStationName'],
                    'CREPRODUCTO'    => $product['productName'],
                    'CRESUBPRODUCTO' => $product['subProductName'],
                    'CREMARCA'       => $product['subProductBrandName'],
                    'ALTA'           => $product['createdAt'],
                    'ACTIONS'        => $actions,
                ];
            }
        }

        json_output(array("data" => $data));
    }

    function getSubProducts($productId)
    {
        $subProducts = $this->creSubProductosModel->getRowsByProduct($productId);
        json_output($subProducts);
    }

    function getSubProductsBrand($subProductId)
    {
        $subProductsBrand = $this->creSubProductosMarcaModel->getRowsBySubProduct($subProductId);
        json_output($subProductsBrand);
    }

    function addCreProductForm()
    {
        $controlGasStationId = $_GET['controlGasStationId'];
        $creProductId = $_GET['creProductId'];
        $creSubProductId = $_GET['creSubProductId'];
        $creSubProductBrandId = $_GET['creSubProductBrandId'];
        if ($this->creProductsByStationsModel->addRow($controlGasStationId, $creProductId, $creSubProductId, $creSubProductBrandId)) {
            json_output(['status' => 'success', 'message' => 'Producto agregado correctamente']);
        } else {
            json_output(['status' => 'error', 'message' => 'El producto no pudo ser agregado']);
        }
    }

    function bulkUpload2()
    {

        ini_set('memory_limit', '256M');
        ini_set('max_execution_time', 300);

        // Fechas
        $yesterday = (new DateTime('yesterday'))->format('Y-m-d');
        $tenDaysAgo = (new DateTime('-10 days'))->format('Y-m-d');

        // Datos iniciales
        $companies = $this->estacionesModel->getCompanies();
        $suppliers = $this->creSuppliersModel->getRows();
        $carriers = $this->creCarriersModel->getRows();

        // Parámetros
        $from       = $_GET['from'] ?? date('Y-m-d', strtotime('-1 day'));
        $companyRfc = $_GET['company'] ?? '';

        // Obtiene gasolineras activas
        $data = $this->gasolinerasModel->get_active_station_TG() ?: [];
        $stations = array_values($data);

        // Arreglo común para renderizar la vista
        $twigVars = compact('from', 'yesterday', 'tenDaysAgo', 'companies', 'companyRfc', 'stations', 'suppliers', 'carriers');

        if (!empty($_GET['company'])) {
            // Vamos a verificar si existe un archivo en el servidor con el nombre $companyRfc_$from.xml
            $fileName = $_GET['company'] . '_' . $_GET['from'] . '.xml';
            $filePath = __DIR__ . '/../../_assets/uploads/creXMLs/' . $fileName;
            if (file_exists($filePath)) {
                $xmlloaded = 1;
            } else {
                $xmlloaded = 0;
            }

            // Ahora con un PDF
            $fileName = $_GET['company'] . '_' . $_GET['from'] . '.pdf';
            $filePath = __DIR__ . '/../../_assets/uploads/creAcuses/' . $fileName;
            if (file_exists($filePath)) {
                $pdfloaded = 1;
            } else {
                $pdfloaded = 0;
            }
            $twigVars['xmlloaded'] = $xmlloaded;
            $twigVars['pdfloaded'] = $pdfloaded;


            // Obtiene las estaciones asociadas a la compañía
            $codgas_string = $this->estacionesModel->getStationsByCompany($_GET['company']);
            $twigVars['codgas_string'] = $codgas_string;

            // Obtiene los productos asociados a las estaciones para la fecha indicada
            $codgas_products = $this->creProductsByStationsModel->getProductsByStations($codgas_string, dateToInt($from));
            // Obtiene el reporte de volumen una sola vez
            if ($reporteVolumenes = $this->xsdReportesVolumenesModel->getOrAddRow($from)) {
                $reportId = $reporteVolumenes['id'];
                // Procesa cada producto
                foreach ($codgas_products as $item) {
                    // Inserta o recupera el registro de la estación en la tabla de volumen
                    $estacionServicioVolumen = $this->xsdEstacionServicioVolumenModel->getOrAddRow($reportId, $item['numeroPermisoCRE'], $item['rfc']);
                    if (!is_null($item['controlGasProductId'])) {
                        if ($recepcion = $this->movimientosTanModel->sp_obtener_recepciones_combustible($from, $item['codgas'], $item['controlGasProductId'])) {
                            $satdat = $recepcion[0]['satdat'];

                            preg_match('/@t:([^@]*)/', $satdat, $matches);

                            $transportistaCRE = isset($matches[1]) ? $matches[1] : '-------PENDIENTE-------';
                            # Aqui vamos a almacenar las recepciones de combustibles
                            $this->xsdEstacionServicioVolumenCompradoModel->insertOrUpdateVolumenComprado(
                                $reportId,
                                $estacionServicioVolumen['id'],
                                $item['codgas'],
                                $item['controlGasProductId'],
                                $recepcion[0]['VolumenFacturado'],
                                $recepcion[0]['nrotrn'],
                                $transportistaCRE,
                                $recepcion[0]['ProveedorCRE'],
                                $recepcion[0]['pre']
                            );
                        }
                    }
                    // Si no existe el registro en la tabla de inventarios vendidos, lo inserta o actualiza
                    if (!$this->xsdEstacionServicioVolumenVendidoInventariosModel->exists($reportId, $item['controlGasStationId'], $item['controlGasProductId'])) {
                        $this->xsdEstacionServicioVolumenVendidoInventariosModel->insertOrUpdateRow(
                            $reportId,
                            $estacionServicioVolumen['id'],
                            $item['controlGasStationId'],
                            $item['controlGasProductId'],
                            $item['creProductId'],
                            $item['creSubProductId'],
                            $item['creSubProductBrandId'],
                            intval($item['SaldoInicial']),
                            intval($item['Ventas']),
                            intval($item['SaldoFinal']),
                            intval($item['Merma'])
                        );
                    }
                }

                // Obtiene los productos actualizados
                $products = $this->xsdEstacionServicioVolumenVendidoInventariosModel->getProductsByStations($codgas_string, $reportId);
                $groupedData = [];

                // Agrupa los productos por estación y agrega la información de compras
                foreach ($products as $item) {
                    $controlGasStationId = $item['controlGasStationId'];
                    if (!isset($groupedData[$controlGasStationId])) {
                        $groupedData[$controlGasStationId] = [];
                    }
                    $item['compras'] = $this->xsdEstacionServicioVolumenCompradoModel->getPurchaseByProduct2($item['xsdReportesVolumenesId'], $item['xsdEstacionServicioVolumenId'], $item['controlGasProductId']);
                    $groupedData[$controlGasStationId][] = $item;
                }
                $twigVars['groupedData'] = $groupedData;
            }
        } else {
            $twigVars['codgas_string'] = '';
        }

        // Renderiza la vista con todas las variables
        echo $this->twig->render($this->route . 'bulk_upload2.html', $twigVars);
    }

    function bulkUpload()
    {
        ini_set('memory_limit', '256M');
        ini_set('max_execution_time', 300);

        // Fechas
        $yesterday = (new DateTime('yesterday'))->format('Y-m-d');
        $tenDaysAgo = (new DateTime('-40 days'))->format('Y-m-d');

        // Datos iniciales
        $companies = $this->estacionesModel->getCompanies();
        $suppliers = $this->creSuppliersModel->getRows();
        $carriers = $this->creCarriersModel->getRows();

        // Parámetros
        $from       = $_GET['from'] ?? date('Y-m-d', strtotime('-1 day'));
        $companyRfc = $_GET['company'] ?? '';

        // Obtiene gasolineras activas y filtra las que tengan "Codigo" == "38"
        $data = $this->gasolinerasModel->get_active_station_TG() ?: [];
        $dataFiltered = array_filter($data, fn($item) => $item["Codigo"] !== "38");
        $stations = array_values($dataFiltered);

        // Arreglo común para renderizar la vista
        $twigVars = compact('from', 'yesterday', 'tenDaysAgo', 'companies', 'companyRfc', 'stations', 'suppliers', 'carriers');

        if (!empty($companyRfc)) {
            // Obtiene las estaciones asociadas a la compañía
            $codgas_string = $this->estacionesModel->getStationsByCompany($_GET['company']);
            $twigVars['codgas_string'] = $codgas_string;

            // Obtiene los productos asociados a las estaciones para la fecha indicada
            $codgas_products = $this->creProductsByStationsModel->getProductsByStations($codgas_string, dateToInt($from));

            // $codgas_products = array_values(array_filter(
            //     $codgas_products,
            //     function ($row) {
            //         // Soporta array u objeto
            //         $val = is_array($row) ? ($row['codgas'] ?? null) : ($row->codgas ?? null);
            //         return (int)$val !== 18;
            //     }
            // ));

            // Obtiene el reporte de volumen una sola vez
            if ($reporteVolumenes = $this->xsdReportesVolumenesModel->getOrAddRow($from)) {

                $reportId = $reporteVolumenes['id'];

                // Procesa cada producto
                foreach ($codgas_products as $item) {


                    // Inserta o recupera el registro de la estación en la tabla de volumen
                    $estacionServicioVolumen = $this->xsdEstacionServicioVolumenModel->getOrAddRow($reportId, $item['numeroPermisoCRE'], $item['rfc']);

                    // Si no existe el registro en la tabla de inventarios vendidos, lo inserta o actualiza
                    $this->xsdEstacionServicioVolumenVendidoInventariosModel->insertOrUpdateRow(
                        $reportId,
                        $estacionServicioVolumen['id'],
                        $item['controlGasStationId'],
                        $item['controlGasProductId'],
                        $item['creProductId'],
                        $item['creSubProductId'],
                        $item['creSubProductBrandId'],
                        intval($item['SaldoInicial']),
                        intval($item['Ventas']),
                        intval($item['SaldoFinal']),
                        intval($item['Merma'])
                    );
                }
                // Obtiene los productos actualizados
                $products = $this->xsdEstacionServicioVolumenVendidoInventariosModel->getProductsByStations($codgas_string, $reportId);

                $groupedData = [];

                // Agrupa los productos por estación y agrega la información de compras
                foreach ($products as $item) {
                    $controlGasStationId = $item['controlGasStationId'];
                    if (!isset($groupedData[$controlGasStationId])) {
                        $groupedData[$controlGasStationId] = [];
                    }
                    $item['compras'] = $this->xsdEstacionServicioVolumenCompradoModel->getPurchaseByProduct(
                        $item['xsdReportesVolumenesId'],
                        $item['xsdEstacionServicioVolumenId'],
                        $item['controlGasProductId']
                    );
                    $groupedData[$controlGasStationId][] = $item;
                }
                $twigVars['groupedData'] = $groupedData;
            }
        } else {
            $twigVars['codgas_string'] = '';
        }

        // Renderiza la vista con todas las variables
        echo $this->twig->render($this->route . 'bulk_upload.html', $twigVars);
    }

    function creSuppliers()
    {
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'creSuppliers.html');
        } else {
            $data = [];
            if ($rows = $this->creSuppliersModel->getRows()) {
                foreach ($rows as $row) {
                    $data[] = array(
                        'id' => $row['id'],
                        'name' => $row['companyName'],
                        'rfc' => $row['rfc'],
                        'cre' => $row['crePermissionSupplier'],
                    );
                }
            }
            json_output(array("data" => $data));
        }
    }

    function creCarriers()
    {
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'creCarriers.html');
        } else {
            $data = [];
            if ($carriers = $this->creCarriersModel->getRows()) {
                foreach ($carriers as $row) {
                    $data[] = array(
                        'id' => $row['id'],
                        'name' => $row['companyName'],
                        'rfc' => $row['rfc'],
                        'cre' => $row['crePermissionCarrier'],
                    );
                }
            }
            json_output(array("data" => $data));
        }
    }

    function updateForm()
    {
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            $creProductId = $_POST['creProductId'];
            $creSubProductId = $_POST['creSubProductId'];
            $creSubProductBrandId = $_POST['creSubProductBrandId'];

            $cabecera = $this->xsdReportesVolumenesModel->get_cabecera($_POST['from']);

            $station = $this->xsdEstacionServicioVolumenModel->get_station($cabecera['id'], $_POST['codgas']);

            if ($station_inventory = $this->xsdEstacionServicioVolumenVendidoInventariosModel->get_inventory_product($station['id'], $creProductId, $creSubProductId)) {
                $data = $this->xsdEstacionServicioVolumenVendidoInventariosModel->update_inventory_product($station_inventory['id'], $_POST['InventarioInicial'], $_POST['VolumenVendido'], $_POST['InventarioFinal'], $_POST['Merma']);
                json_output(['status' => 'success', 'message' => 'Datos actualizados correctamente', 'data' => $data]);
            }
        }
    }

    function updateForm2()
    {
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            $creProductId = $_POST['creProductId'];
            $creSubProductId = $_POST['creSubProductId'];
            $controlGasProductId = $_POST['controlGasProductId'];

            $cabecera = $this->xsdReportesVolumenesModel->get_cabecera($_POST['from']);
            $station = $this->xsdEstacionServicioVolumenModel->get_station($cabecera['id'], $_POST['codgas']);

            $fchInt = dateToInt($_POST['from']);
            if ($station_inventory = $this->xsdEstacionServicioVolumenVendidoInventariosModel->get_inventory_product($station['id'], $creProductId, $creSubProductId)) {
                $data = $this->xsdEstacionServicioVolumenVendidoInventariosModel->update_inventory_product2($station_inventory['id'], $_POST['InventarioInicial'], $_POST['InventarioFinal'], $_POST['codgas'], $controlGasProductId, $fchInt);
                json_output(['status' => 'success', 'message' => 'Datos actualizados correctamente', 'data' => $data]);
            }
        }
    }

    function frmCapturaProveedor()
    {
        // Verifica si la petición es de tipo POST
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            // Recibe los datos del formulario (productos, proveedor, precios, etc.)
            $controlGasStationId      = $_POST['codgas'];
            $ProductoId               = $_POST['creProductId'];
            $SubProductoId            = $_POST['creSubProductId'];
            $creSubProductBrandId     = $_POST['creSubProductBrandId'];
            $TipoCompra               = $_POST['TipoCompra'];
            $TipoDocumento            = $_POST['TipoDocumento'];
            $PermisoProveedorCRE      = $_POST['PermisoProveedorCRE'];
            $VolumenComprado          = $_POST['VolumenComprado'];
            $PrecioCompraSinDescuento = $_POST['PrecioCompraSinDescuento'];
            $RecibioDescuento         = $_POST['RecibioDescuento'];
            $PagoServicioFlete        = $_POST['PagoServicioFlete'];
            $PermisoTransportistaCRE  = $_POST['PermisoTransportistaCRE'];
            $controlGasProductId      = $_POST['controlGasProductId'];

            // Obtiene la cabecera del reporte por fecha
            $cabecera = $this->xsdReportesVolumenesModel->get_cabecera($_POST['from']);
            // Obtiene el ID de la estación dentro del reporte
            $station = $this->xsdEstacionServicioVolumenModel->get_station($cabecera['id'], $_POST['codgas']);

            // Determina el costo del flete, si aplica
            if ($PagoServicioFlete) {
                $CostoFlete = $_POST['CostoFlete'];
            } else {
                $CostoFlete = 0;
            }

            // Si recibió descuento, se guarda con datos adicionales
            if ($RecibioDescuento == 1) {
                $TipoDescuentoId = $_POST['TipoDescuentoId'];
                $OtroTipoDescuento = "";  // Campo fijo vacío
                $PrecioCompraConDescuento = $_POST['PrecioCompraConDescuento'];

                // Guarda los datos usando el método para compras con descuento
                if ($rs = $this->xsdEstacionServicioVolumenCompradoModel->save(
                    $cabecera['id'],
                    $station['id'],
                    $controlGasStationId,
                    $controlGasProductId,
                    $ProductoId,
                    $SubProductoId,
                    $creSubProductBrandId,
                    $TipoCompra,
                    $TipoDocumento,
                    $PermisoProveedorCRE,
                    $VolumenComprado,
                    $PrecioCompraSinDescuento,
                    $RecibioDescuento,
                    $TipoDescuentoId,
                    $OtroTipoDescuento,
                    $PrecioCompraConDescuento,
                    $PagoServicioFlete,
                    $CostoFlete,
                    $PermisoTransportistaCRE,
                    $controlGasProductId
                )) {
                    // Respuesta de éxito con los datos guardados
                    json_output([
                        'status' => 'success',
                        'message' => 'Datos guardados correctamente',
                        'data' => $rs,
                        'rowid' => $_POST['rowid']
                    ]);
                } else {
                    // Error al guardar
                    json_output(['status' => 'error', 'message' => 'No se pudieron guardar los datos']);
                }
            } else {
                // Si NO recibió descuento, se guarda con otra función
                if ($rs = $this->xsdEstacionServicioVolumenCompradoModel->save_no_discount(
                    $cabecera['id'],
                    $station['id'],
                    $controlGasStationId,
                    $controlGasProductId,
                    $ProductoId,
                    $SubProductoId,
                    $creSubProductBrandId,
                    $TipoCompra,
                    $TipoDocumento,
                    $PermisoProveedorCRE,
                    $VolumenComprado,
                    $PrecioCompraSinDescuento,
                    $RecibioDescuento,
                    $PagoServicioFlete,
                    $CostoFlete,
                    $PermisoTransportistaCRE,
                    $controlGasProductId
                )) {
                    // Respuesta de éxito
                    json_output([
                        'status' => 'success',
                        'message' => 'Datos guardados correctamente',
                        'data' => $rs,
                        'rowid' => $_POST['rowid']
                    ]);
                } else {
                    // Error al guardar sin descuento
                    json_output(['status' => 'error', 'message' => 'No se pudieron guardar los datos']);
                }
            }
        }
    }

    function frmCapturaProveedor2()
    {
        // Verifica si la petición es de tipo POST
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            // Recibe los datos del formulario (productos, proveedor, precios, etc.)
            $controlGasStationId      = $_POST['codgas'];
            $ProductoId               = $_POST['creProductId'];
            $SubProductoId            = $_POST['creSubProductId'];
            $creSubProductBrandId     = $_POST['creSubProductBrandId'];
            $TipoCompra               = $_POST['TipoCompra'];
            $TipoDocumento            = $_POST['TipoDocumento'];
            $PermisoProveedorCRE      = $_POST['PermisoProveedorCRE'];
            $PrecioCompraSinDescuento = $_POST['PrecioCompraSinDescuento'];
            $RecibioDescuento         = $_POST['RecibioDescuento'];
            $PagoServicioFlete        = $_POST['PagoServicioFlete'];
            $PermisoTransportistaCRE  = $_POST['PermisoTransportistaCRE'];
            $controlGasProductId      = $_POST['controlGasProductId'];

            $id = $_POST['rowid'];

            // Obtiene la cabecera del reporte por fecha
            $cabecera = $this->xsdReportesVolumenesModel->get_cabecera($_POST['from']);
            // Obtiene el ID de la estación dentro del reporte
            $station = $this->xsdEstacionServicioVolumenModel->get_station($cabecera['id'], $_POST['codgas']);

            // Determina el costo del flete, si aplica
            if ($PagoServicioFlete) {
                $CostoFlete = $_POST['CostoFlete'];
            } else {
                $CostoFlete = 0;
            }

            // Si NO recibió descuento, se guarda con otra función
            if ($rs = $this->xsdEstacionServicioVolumenCompradoModel->update_volumen_comprado(
                $cabecera['id'],
                $station['id'],
                $controlGasStationId,
                $controlGasProductId,
                $ProductoId,
                $SubProductoId,
                $creSubProductBrandId,
                $TipoCompra,
                $TipoDocumento,
                $PermisoProveedorCRE,
                $PrecioCompraSinDescuento,
                $RecibioDescuento,
                $PagoServicioFlete,
                $CostoFlete,
                $PermisoTransportistaCRE,
                $id
            )) {
                // Respuesta de éxito
                json_output([
                    'status' => 'success',
                    'message' => 'Datos guardados correctamente',
                    'data' => $rs,
                    'rowid' => $_POST['rowid']
                ]);
            } else {
                // Error al guardar sin descuento
                json_output(['status' => 'error', 'message' => 'No se pudieron guardar los datos']);
            }
        }
    }


    function getPurchaseData($id)
    {
        if ($data = $this->xsdEstacionServicioVolumenCompradoModel->getRow($id)) {
            json_output(['status' => 'success', 'data' => $data]);
        } else {
            json_output(['status' => 'error', 'message' => 'No se encontraron datos']);
        }
    }

    function deletePurchase($id)
    {
        if ($this->xsdEstacionServicioVolumenCompradoModel->delete($id)) {
            // Vamos a enviar un mensaje flash
            setFlashMessage('success', 'Compra eliminada correctamente');
            redirect();
        }
    }

    function addCarrierModal()
    {
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            $companyName = $_POST['companyName'];
            $rfc = $_POST['rfc'];
            $crePermissionCarrier = $_POST['crePermissionCarrier'];

            // Vamos a verificar si ya existe el registro
            if ($this->creCarriersModel->exists($crePermissionCarrier)) {
                json_output(['status' => 'error', 'message' => 'El permiso CRE ingresado ya existe en la base de datos']);
            } else {
                if ($this->creCarriersModel->addRow($companyName, $rfc, $crePermissionCarrier)) {
                    json_output(['status' => 'success', 'message' => 'Transportista agregado correctamente']);
                } else {
                    json_output(['status' => 'error', 'message' => 'No se pudo agregar el transportista']);
                }
            }
        }
    }

    function editCarrierModal()
    {
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            if ($this->creCarriersModel->update($_POST['companyName'], $_POST['rfc'], $_POST['crePermissionCarrier'], $_POST['id'])) {
                json_output(['status' => 'success', 'message' => 'Transportista actualizado correctamente']);
            } else {
                json_output(['status' => 'error', 'message' => 'No se pudo actualizar el transportista']);
            }
        }
    }

    function addSupplierModal()
    {
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            $companyName = $_POST['companyName'];
            $rfc = $_POST['rfc'];
            $crePermissionSupplier = $_POST['crePermissionSupplier'];

            // Vamos a verificar si ya existe el registro
            if ($this->creSuppliersModel->exists($crePermissionSupplier)) {
                json_output(['status' => 'error', 'message' => 'El permiso CRE ingresado ya existe en la base de datos']);
            } else {
                if ($this->creSuppliersModel->addRow($companyName, $rfc, $crePermissionSupplier)) {
                    json_output(['status' => 'success', 'message' => 'Proveedor agregado correctamente']);
                } else {
                    json_output(['status' => 'error', 'message' => 'No se pudo agregar el proveedor']);
                }
            }
        }
    }

    function editSupplierModal()
    {
        if (preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            if ($this->creSuppliersModel->update($_POST['companyName'], $_POST['rfc'], $_POST['crePermissionSupplier'], $_POST['id'])) {
                json_output(['status' => 'success', 'message' => 'Proveedor actualizado correctamente']);
            } else {
                json_output(['status' => 'error', 'message' => 'No se pudo actualizar el proveedor']);
            }
        }
    }

    function frmCapturaCompra()
    {
        // Variables
        $codgas = $_POST['codgas'];
        $creProductId = $_POST['creProductId'];
        $creSubProductId = $_POST['creSubProductId'];
        $creSubProductBrandId = $_POST['creSubProductBrandId'];
        $rowid = $_POST['rowid'];
        $controlGasProductId = $_POST['controlGasProductId'];
        $carriers = $this->creCarriersModel->getRows();
        $from = $_POST['from'];

        if ($reception = $this->xsdEstacionServicioVolumenCompradoModel->get_purchase($rowid)) {

            $suppliers = $this->creSuppliersModel->getRows();
            $html = $this->twig->render($this->route . 'modals/frmCapturaCompra.html', compact('codgas', 'creProductId', 'creSubProductId', 'creSubProductBrandId', 'rowid', 'controlGasProductId', 'suppliers', 'reception', 'carriers', 'from'));
            return json_output(['success' => true, 'html' => $html]);
        } else {
            return json_output(['success' => false, 'message' => 'No se encontró la compra']);
        }
    }

    function uploadXml()
    {
        $uploadDir = __DIR__ . '/../../_assets/uploads/creXMLs/';

        // Asegurarse que el directorio exista
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0755, true);
        }

        // Validar que llegue el archivo y las variables necesarias
        if (
            isset($_FILES['xmlFile']) && $_FILES['xmlFile']['error'] === UPLOAD_ERR_OK
            && isset($_POST['companyDenominacion']) && isset($_POST['from'])
        ) {

            $fileTmpPath = $_FILES['xmlFile']['tmp_name'];
            $fileExtension = strtolower(pathinfo($_FILES['xmlFile']['name'], PATHINFO_EXTENSION));

            // Validar la extensión
            if ($fileExtension !== 'xml') {
                die('Error: Solo se permiten archivos XML.');
            }

            // Tomar las variables y formar el nombre
            $companyDenominacion = preg_replace('/[^a-zA-Z0-9]/', '', $_POST['companyDenominacion']); // Solo letras y números
            $from = preg_replace('/[^0-9\-]/', '', $_POST['from']); // Solo números y guiones

            $newFileName = "{$companyDenominacion}_{$from}.xml";

            $destPath = $uploadDir . $newFileName;

            if (file_exists($destPath)) {
                die('Error: Ya existe un archivo con ese nombre.');
            }

            if (move_uploaded_file($fileTmpPath, $destPath)) {
                setFlashMessage('success', 'El archivo XML se subió correctamente.');
                redirect();
            } else {
                echo "Error al mover el archivo XML.";
            }
        } else {
            echo "Error: Datos incompletos o problema en la subida.";
        }
    }


    function fuel_reconciliation()
    {
        $stations = $this->gasolinerasModel->get_active_stations();
        $proveedores = [
            ['cod' => 'TESORO', 'den' => 'TESORO'],
            ['cod' => 'MGC', 'den' => 'MGC'],
            ['cod' => 'LOBO', 'den' => 'LOBO'],
            ['cod' => 'PETROTAL', 'den' => 'PETROTAL'],
            ['cod' => 'ESSAFUEL', 'den' => 'ESSAFUEL'],
            ['cod' => 'PREMIERGAS', 'den' => 'PREMIERGAS'],
            ['cod' => 'ENEREY', 'den' => 'ENEREY'],
            ['cod' => 'AEMSA', 'den' => 'AEMSA']
        ];
        $empresas = [
            ['cod' => '1', 'den' => 'TotalGas'],
            ['cod' => '2', 'den' => 'Petrotal']
        ];
        echo $this->twig->render($this->route . 'fuel_reconciliation.html', compact('stations', 'proveedores', 'empresas'));
    }


    function prices_xml()
    {
        echo $this->twig->render($this->route . 'prices_xml.html');
    }

    function generar_xml_precios()
    {
        try {
            ini_set('max_execution_time', 0);
            set_time_limit(0);

            // Verificar que sea una petición POST
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                $this->responderJSON(false, 'Método no permitido. Use POST.');
            }

            // Obtener y validar la hora
            $hora = isset($_POST['hora']) ? trim($_POST['hora']) : '';

            if (empty($hora)) {
                $this->responderJSON(false, 'La hora es requerida');
            }

            // Validar formato de hora (HH:MM)
            if (!preg_match('/^([01]?[0-9]|2[0-3]):[0-5][0-9]$/', $hora)) {
                $this->responderJSON(false, 'Formato de hora inválido. Use HH:MM (ej: 14:00)');
            }

            // Correos adicionales
            $emailsExtra = isset($_POST['emails_extra']) ? (array)$_POST['emails_extra'] : [];
            $emailsExtra = array_filter(array_map('trim', $emailsExtra)); // limpia vacíos

            // Validar formato de correo (simple y suficiente)
            foreach ($emailsExtra as $email) {
                if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $this->responderJSON(false, "El correo '$email' no es válido");
                }
            }

            // Crear instancia y ejecutar
            $generador = new GeneradorXMLPrecios();

            // Pasar correos adicionales a la clase
            if (!empty($emailsExtra)) {
                $generador->setEmailsAdicionales($emailsExtra);
            }

            $resultado = $generador->generarYEnviarXML($hora);
            $estadisticas = $generador->getEstadisticas();

            if ($resultado) {
                // Contar archivos generados
                $archivosXML = glob('xml_output/*.xml');
                $totalArchivos = count($archivosXML);

                $this->responderJSON(
                    true,
                    "XMLs generados y enviados correctamente con hora de aplicación: $hora",
                    [
                        'archivos_generados' => $totalArchivos,
                        'hora_aplicacion' => $hora,
                        'archivos' => array_map('basename', $archivosXML),
                        'estadisticas' => $estadisticas
                    ]
                );
            } else {
                $errores = $generador->getErrores(); // Necesitarás agregar este método
                $this->responderJSON(
                    false,
                    'Error al generar o enviar los XMLs',
                    ['errores' => $errores, 'estadisticas' => $estadisticas]
                );
            }
        } catch (Exception $e) {
            // Log del error (opcional)
            error_log("Error en generar_xml.php: " . $e->getMessage());

            $this->responderJSON(
                false,
                'Error del servidor: ' . $e->getMessage(),
                ['error_details' => $e->getTraceAsString()]
            );
        }
    }

    // Función para responder en formato JSON
    function responderJSON($success, $message, $data = [])
    {
        // Configuración de headers para respuestas JSON
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge([
            'success' => $success,
            'message' => $message,
            'timestamp' => date('Y-m-d H:i:s')
        ], $data), JSON_UNESCAPED_UNICODE);
        exit;
    }

    function shops_fuel()
    {
        $stations = $this->gasolinerasModel->get_active_stations();

        echo $this->twig->render($this->route . 'shops_fuel.html', compact('stations'));
    }
    function providers()
    {

        echo $this->twig->render($this->route . 'providers.html');
    }

    function invoices_due_today()
    {
        $stations    = $this->gasolinerasModel->get_active_stations();
        $proveedores = $this->proveedores->get_actives();
        echo $this->twig->render($this->route . 'invoices_due_today.html', compact('stations', 'proveedores'));
    }

    public function invoices_due_today_table()
    {
        ini_set('max_execution_time', 5000);
        ini_set('memory_limit', '1024M');
        set_time_limit(0);
        header('Content-Type: application/json');
        $from_int  = dateToInt($_POST['from_due']  ?? '');
        $until_int = dateToInt($_POST['until_due'] ?? '');

        $postData = [
            'codgas'    => !empty($_POST['codgas'])    ? $_POST['codgas']    : '0',
            'proveedor' => !empty($_POST['proveedor']) ? $_POST['proveedor'] : '0',
            'from_due'  => $_POST['from_due']  ?? '',
            'from_int' => $from_int ?? '',
            'until_int' => $until_int ?? '',

        ];

        $ch = curl_init('http://192.168.0.109:82/api/facturas_vencen_hoy/');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_TIMEOUT, 300);

        $response = curl_exec($ch);
        curl_close($ch);

        $apiData = json_decode($response, true);
        $data = [];

        if (isset($apiData) && is_array($apiData)) {
            foreach ($apiData as $row) {

                $data[] = [
                    'nro'                       => $row['nro'],
                    'Factura'                   => $row['Factura'],
                    'fecha'                     => $row['fecha'],
                    'fecha_vencimiento_credito' => $row['fecha_vencimiento_credito'] ?? null,
                    'dias_credito'              => $row['dias_credito'] ?? 0,
                    'proveedor'                 => $row['proveedor'],
                    'proveedor_codigo'          => $row['proveedor_codigo'],
                    'producto'                  => $row['producto'],
                    'can'                       => $row['can'],
                    'total_fac'                 => $row['total_fac'],
                    'satuid'                    => $row['satuid'],
                    'gasolinera'                => $row['gasolinera'],
                    'codgas'                    => $row['codgas'],
                    'codigo_empresa'            => $row['codigo_empresa'],
                ];
            }
        }

        json_output(['data' => $data]);
    }


    public function purchase_analysis()
    {
        $stations = $this->gasolinerasModel->get_active_stations();
        echo $this->twig->render($this->route . 'purchase_analysis.html', compact('stations'));
    }

    public function purchase_analysis_table()
    {
        ini_set('max_execution_time', 5000);
        ini_set('memory_limit', '1024M');
        set_time_limit(0);
        header('Content-Type: application/json');
        $postData = [
            'from'     => dateToInt($_POST['fromDate']),
            'until'    => dateToInt($_POST['untilDate']),
            'codgas'   => $_POST['codgas']   ? $_POST['codgas']   : '0',
            'proveedor'=> $_POST['proveedor']? $_POST['proveedor']: '0',
            'company'  => $_POST['company']  ? $_POST['company']  : '0'
        ];

        $ch = curl_init('http://192.168.0.109:82/api/analisis_de_compras/');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_POST, true);

        $response = curl_exec($ch);
        curl_close($ch);
        $apiData = json_decode($response, true);
        $data = [];

        if (isset($apiData) && is_array($apiData)) {
            foreach ($apiData as $row) {
                $fechaVencimiento = !empty($row['fecha_vencimiento_credito'])
                    ? $row['fecha_vencimiento_credito']
                    : ($row['fechaVto'] ?? null);

                $data[] = [
                    'nro'              => $row['nro'],
                    'fecha'            => $row['fecha'],
                    'fechaVto'         => $fechaVencimiento,
                    'proveedor'        => $row['proveedor'],
                    'volrec'        => $row['volrec'],
                    'proveedor_codigo' => $row['proveedor_codigo'],
                    'Factura'          => $row['Factura'],
                    'Remision'         => isset($row['Remision']) ? substr($row['Remision'], 0, 15) : '',
                    'producto'         => $row['producto'],
                    'can'              => $row['can'],
                    'mto'              => $row['mto']+$row['servicio'],
                    'mtoiie'           => $row['mtoiie'],
                    'iva_total'        => $row['iva_total']+$row['iva_servicio'],
                    'total_fac'        => $row['total_fac'],
                    'satuid'              => $row['satuid'],
                    'rfc'                 => $row['rfc'] ?? '',
                    'gasolinera'          => $row['gasolinera'],
                    'codgas'              => $row['codgas'],
                    'codigo_empresa'      => $row['codigo_empresa'],
                    'factura_recibida_id' => $row['factura_recibida_id'] ?? null,
                    'EmisorNombre'        => $row['EmisorNombre'] ?? '',
                    'RutaArchivo'         => $row['RutaArchivo'] ?? '',
                    'NombreArchivo'       => $row['NombreArchivo'] ?? '',
                    // Campos corpo (SG12)
                    'nro_corp'          => $row['nro_corp'] ?? null,
                    'satuid_corp'       => $row['satuid_corp'] ?? null,
                    'uuid_corp'         => $row['uuid_corp'] ?? null,
                    'Factura_corpo'     => $row['Factura_corpo'] ?? null,
                    'proveedor_corpo'   => $row['proveedor_corpo'] ?? null,
                ];
            }
        }
        json_output(array("data" => $data));
    }


    public function providers_table()
    {
        $data = [];
        if ($providers = $this->proveedores->get_rows()) {

            foreach ($providers as $row) {
                if ($row['total_facturado'] != 0) {

                    $data[] = array(
                        'id'               => $row['id'],
                        'id_control_gas'   => $row['id_control_gas'],
                        'proveedor'        => $row['den'],
                        'dias_credito'     => $row['dias_credito'],
                        'limite_credito'   => is_null($row['limite_credito']) ? 0 : $row['limite_credito'],
                        'condiciones_pago' => $row['condiciones_pago'],
                        'total_facturado'  => is_null($row['total_facturado']) ? 0 : $row['total_facturado'],
                        'observaciones'    => $row['observaciones'],
                        'activo'           => $row['activo'],
                    );
                }
            }
        }
        json_output(array("data" => $data));
    }

    public function update_provider()
    {
        header('Content-Type: application/json');
        try {
            $data = json_decode(file_get_contents('php://input'), true);

            $id_control_gas  = isset($data['id_control_gas'])  ? (int)$data['id_control_gas']  : null;
            $dias_credito    = isset($data['dias_credito'])    ? (int)$data['dias_credito']    : null;
            $limite_credito  = isset($data['limite_credito'])  ? (float)$data['limite_credito'] : null;

            if (!$id_control_gas) {
                json_output(['success' => false, 'message' => 'ID de proveedor requerido']);
                return;
            }
            if ($dias_credito === null || $dias_credito < 0) {
                json_output(['success' => false, 'message' => 'Días de crédito inválidos']);
                return;
            }
            if ($limite_credito === null || $limite_credito < 0) {
                json_output(['success' => false, 'message' => 'Límite de crédito inválido']);
                return;
            }

            $result = $this->proveedores->update_credit_info($id_control_gas, $dias_credito, $limite_credito);

            json_output($result);
        } catch (Exception $e) {
            error_log('Error en update_provider: ' . $e->getMessage());
            json_output(['success' => false, 'message' => 'Error al actualizar el proveedor']);
        }
    }


    // ========== NUEVO ENDPOINT: Buscar facturas disponibles ==========
    public function buscar_facturas_disponibles()
    {
        header('Content-Type: application/json');

        $searchTerm = isset($_POST['search']) ? $_POST['search'] : '';
        $fechaInicio = isset($_POST['fecha_inicio']) ? $_POST['fecha_inicio'] : '';
        $fechaFin = isset($_POST['fecha_fin']) ? $_POST['fecha_fin'] : '';

        try {


            $facturas_recibidas = $this->facturasRecibidasModel->buscar_facturas_disponibles($searchTerm, $fechaInicio, $fechaFin);

            $facturas = [];
            foreach ($facturas_recibidas as $key => $row) {
                $facturas[] = [
                    'id' => $row['Id'],
                    'uuid' => $row['UUID'],
                    'folio' => $row['Folio'],
                    'fecha' => $row['Fecha'],
                    'total' => $row['Total'],
                    'emisor_nombre' => $row['EmisorNombre'],
                    'emisor_rfc' => $row['EmisorRfc'],
                    'destino' => $row['Destino'],
                    'remision' => $row['Remision'],
                    'ya_asignada' => $row['YaAsignada']
                ];
            }


            json_output(['success' => true, 'data' => $facturas]);
        } catch (Exception $e) {
            error_log("Error en buscar_facturas_disponibles: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    // ========== NUEVO ENDPOINT: Asignar factura a movimiento ==========
    public function asignar_factura_movimiento()
    {
        header('Content-Type: application/json');

        $facturaId = isset($_POST['factura_id']) ? intval($_POST['factura_id']) : 0;
        $nrotrn = isset($_POST['nrotrn']) ? intval($_POST['nrotrn']) : 0;
        $codgas = isset($_POST['codgas']) ? intval($_POST['codgas']) : 0;
        $observaciones = isset($_POST['observaciones']) ? $_POST['observaciones'] : '';
        $usuario = isset($_SESSION['usuario']) ? $_SESSION['usuario'] : 'Sistema';

        if ($facturaId == 0 || $nrotrn == 0 || $codgas == 0) {
            json_output(['success' => false, 'message' => 'Parámetros inválidos']);
            return;
        }

        try {
            $conn_str = 'DRIVER={ODBC Driver 17 for SQL Server};SERVER=192.168.0.6;DATABASE=TG;UID=cguser;PWD=sahei1712';
            $conn = odbc_connect($conn_str, '', '');

            if (!$conn) {
                throw new Exception("Error al conectar con la base de datos");
            }

            // Obtener UUID de la factura
            $queryUUID = "SELECT UUID FROM FacturasRecibidas WHERE Id = $facturaId";
            $resultUUID = odbc_exec($conn, $queryUUID);

            if (!$resultUUID || !($rowUUID = odbc_fetch_array($resultUUID))) {
                throw new Exception("Factura no encontrada");
            }

            $uuid = $rowUUID['UUID'];

            // Verificar si ya existe una asignación
            $queryCheck = "SELECT Id FROM FacturasMovimientosTanques WHERE nrotrn = $nrotrn AND codgas = $codgas";
            $resultCheck = odbc_exec($conn, $queryCheck);

            if ($rowCheck = odbc_fetch_array($resultCheck)) {
                // Ya existe, actualizar
                $queryUpdate = "
                    UPDATE FacturasMovimientosTanques 
                    SET FacturaId = $facturaId, 
                        UUID = '$uuid',
                        FechaAsignacion = GETDATE(),
                        UsuarioAsignacion = '$usuario',
                        Observaciones = '$observaciones',
                        Activo = 1
                    WHERE nrotrn = $nrotrn AND codgas = $codgas
                ";

                if (!odbc_exec($conn, $queryUpdate)) {
                    throw new Exception("Error al actualizar: " . odbc_errormsg($conn));
                }

                $message = "Asignación actualizada correctamente";
            } else {
                // No existe, insertar
                $queryInsert = "
                    INSERT INTO FacturasMovimientosTanques 
                    (FacturaId, UUID, nrotrn, codgas, UsuarioAsignacion, Observaciones)
                    VALUES ($facturaId, '$uuid', $nrotrn, $codgas, '$usuario', '$observaciones')
                ";

                if (!odbc_exec($conn, $queryInsert)) {
                    throw new Exception("Error al insertar: " . odbc_errormsg($conn));
                }

                $message = "Factura asignada correctamente";
            }

            odbc_close($conn);
            json_output(['success' => true, 'message' => $message]);
        } catch (Exception $e) {
            error_log("Error en asignar_factura_movimiento: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }


    /**
     * Relacionar factura con movimiento de tanque
     * Endpoint que utiliza el modelo FacturasMovimientosTanquesModel
     */
    public function relacionar_factura_movimiento()
    {
        header('Content-Type: application/json');

        // Obtener parámetros del POST
        $nrotrn = isset($_POST['nrotrn']) ? intval($_POST['nrotrn']) : 0;
        $codgas = isset($_POST['codgas']) ? $_POST['codgas'] : '';
        $facturaProveedorId = isset($_POST['factura_proveedor_id']) ? intval($_POST['factura_proveedor_id']) : 0;
        $uuidProveedor = isset($_POST['uuid_proveedor']) ? $_POST['uuid_proveedor'] : '';
        $folioProveedor = isset($_POST['folio_proveedor']) ? $_POST['folio_proveedor'] : '';
        $montoProveedor = isset($_POST['monto_proveedor']) ? floatval($_POST['monto_proveedor']) : 0;
        $litrosProveedor = isset($_POST['litros_proveedor']) ? floatval($_POST['litros_proveedor']) : 0;
        $precioProveedor = isset($_POST['precio_proveedor']) ? floatval($_POST['precio_proveedor']) : 0;
        $observaciones = isset($_POST['observaciones']) ? $_POST['observaciones'] : '';
        $tipoOperacion = isset($_POST['tipo_operacion']) ? intval($_POST['tipo_operacion']) : 1;
        $petrotal = isset($_POST['petrotal']) ? intval($_POST['petrotal']) : 0;
        $usuario = isset($_SESSION['usuario']) ? $_SESSION['usuario'] : 'Sistema';

        // Llamar al modelo para relacionar la factura
        $resultado = $this->facturasMovimientosTanquesModel->relacionarFacturaMovimiento(
            $nrotrn,
            $codgas,
            $facturaProveedorId,
            $uuidProveedor,
            $folioProveedor,
            $montoProveedor,
            $litrosProveedor,
            $precioProveedor,
            $observaciones,
            $tipoOperacion,
            $petrotal,
            $usuario
        );

        // Retornar resultado como JSON
        json_output($resultado);
    }

    // ========== NUEVO ENDPOINT: Buscar facturas de PROVEEDOR (excluir Petrotal) ==========
    public function buscar_facturas_proveedor()
    {
        header('Content-Type: application/json');

        $searchTerm = isset($_POST['search']) ? $_POST['search'] : '';
        $fechaInicio = isset($_POST['fecha_inicio']) ? $_POST['fecha_inicio'] : '';
        $fechaFin = isset($_POST['fecha_fin']) ? $_POST['fecha_fin'] : '';

        try {
            $conn_str = 'DRIVER={ODBC Driver 17 for SQL Server};SERVER=192.168.0.6;DATABASE=TG;UID=cguser;PWD=sahei1712';
            $conn = odbc_connect($conn_str, '', '');

            if (!$conn) {
                throw new Exception("Error al conectar con la base de datos");
            }

            $whereClauses = [];

            // Excluir facturas de Petrotal (emisor)
            $whereClauses[] = "fr.EmisorNombre NOT LIKE '%PETROTAL%'";

            if (!empty($searchTerm)) {
                $whereClauses[] = "(fr.UUID LIKE '%$searchTerm%' OR fr.Folio LIKE '%$searchTerm%' OR fr.EmisorNombre LIKE '%$searchTerm%')";
            }

            if (!empty($fechaInicio) && !empty($fechaFin)) {
                $whereClauses[] = "fr.Fecha BETWEEN '$fechaInicio' AND '$fechaFin'";
            }

            $whereSQL = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

            $query = "
                SELECT TOP 50
                    fr.Id,
                    fr.UUID,
                    fr.Folio,
                    fr.Fecha,
                    fr.Total,
                    fr.EmisorNombre,
                    fr.EmisorRfc,
                    fr.Destino,
                    fr.Remision,
                    -- Sumar litros de los conceptos
                    ISNULL((
                        SELECT SUM(Cantidad) 
                        FROM FacturasRecibidasConceptos 
                        WHERE FacturaId = fr.Id
                    ), 0) as litros,
                    CASE 
                        WHEN fmt.Id IS NOT NULL THEN 1 
                        ELSE 0 
                    END AS YaAsignada
                FROM FacturasRecibidas fr
                LEFT JOIN FacturasMovimientosTanques fmt 
                    ON (fr.Id = fmt.FacturaProveedorId OR fr.Id = fmt.FacturaPetrotalId) 
                    AND fmt.Activo = 1
                $whereSQL
                ORDER BY fr.Fecha DESC
            ";

            $result = odbc_exec($conn, $query);

            if (!$result) {
                throw new Exception("Error en la consulta: " . odbc_errormsg($conn));
            }

            $facturas = [];
            while ($row = odbc_fetch_array($result)) {
                $facturas[] = [
                    'id' => $row['Id'],
                    'uuid' => $row['UUID'],
                    'folio' => $row['Folio'],
                    'fecha' => $row['Fecha'],
                    'total' => $row['Total'],
                    'emisor_nombre' => $row['EmisorNombre'],
                    'emisor_rfc' => $row['EmisorRfc'],
                    'destino' => $row['Destino'],
                    'remision' => $row['Remision'],
                    'litros' => $row['litros'],
                    'ya_asignada' => $row['YaAsignada']
                ];
            }

            odbc_close($conn);
            json_output(['success' => true, 'data' => $facturas]);
        } catch (Exception $e) {
            error_log("Error en buscar_facturas_proveedor: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    // ========== NUEVO ENDPOINT: Buscar facturas de PETROTAL específicamente ==========
    public function buscar_facturas_petrotal()
    {
        header('Content-Type: application/json');

        $searchTerm = isset($_POST['search']) ? $_POST['search'] : '';
        $fechaInicio = isset($_POST['fecha_inicio']) ? $_POST['fecha_inicio'] : '';
        $fechaFin = isset($_POST['fecha_fin']) ? $_POST['fecha_fin'] : '';

        try {
            $conn_str = 'DRIVER={ODBC Driver 17 for SQL Server};SERVER=192.168.0.6;DATABASE=TG;UID=cguser;PWD=sahei1712';
            $conn = odbc_connect($conn_str, '', '');

            if (!$conn) {
                throw new Exception("Error al conectar con la base de datos");
            }

            $whereClauses = [];

            // SOLO facturas emitidas por Petrotal
            $whereClauses[] = "fr.EmisorNombre LIKE '%PETROTAL%'";

            // Y que sean facturas recibidas por TotalGas (receptor)
            $whereClauses[] = "fr.ReceptorNombre LIKE '%TOTAL%GAS%'";

            if (!empty($searchTerm)) {
                $whereClauses[] = "(fr.UUID LIKE '%$searchTerm%' OR fr.Folio LIKE '%$searchTerm%')";
            }

            if (!empty($fechaInicio) && !empty($fechaFin)) {
                $whereClauses[] = "fr.Fecha BETWEEN '$fechaInicio' AND '$fechaFin'";
            }

            $whereSQL = !empty($whereClauses) ? "WHERE " . implode(" AND ", $whereClauses) : "";

            $query = "
                SELECT TOP 50
                    fr.Id,
                    fr.UUID,
                    fr.Folio,
                    fr.Fecha,
                    fr.Total,
                    fr.ReceptorNombre,
                    fr.Destino,
                    fr.Remision,
                    -- Sumar litros de los conceptos
                    ISNULL((
                        SELECT SUM(Cantidad) 
                        FROM FacturasRecibidasConceptos 
                        WHERE FacturaId = fr.Id
                    ), 0) as litros,
                    CASE 
                        WHEN fmt.Id IS NOT NULL THEN 1 
                        ELSE 0 
                    END AS YaAsignada
                FROM FacturasRecibidas fr
                LEFT JOIN FacturasMovimientosTanques fmt 
                    ON fr.Id = fmt.FacturaPetrotalId 
                    AND fmt.Activo = 1
                $whereSQL
                ORDER BY fr.Fecha DESC
            ";

            $result = odbc_exec($conn, $query);

            if (!$result) {
                throw new Exception("Error en la consulta: " . odbc_errormsg($conn));
            }

            $facturas = [];
            while ($row = odbc_fetch_array($result)) {
                $facturas[] = [
                    'id' => $row['Id'],
                    'uuid' => $row['UUID'],
                    'folio' => $row['Folio'],
                    'fecha' => $row['Fecha'],
                    'total' => $row['Total'],
                    'receptor_nombre' => $row['ReceptorNombre'],
                    'destino' => $row['Destino'],
                    'remision' => $row['Remision'],
                    'litros' => $row['litros'],
                    'ya_asignada' => $row['YaAsignada']
                ];
            }

            odbc_close($conn);
            json_output(['success' => true, 'data' => $facturas]);
        } catch (Exception $e) {
            error_log("Error en buscar_facturas_petrotal: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    // ========== NUEVO ENDPOINT: Guardar asignación completa (directo o con Petrotal) ==========
    public function guardar_asignacion_completa()
    {
        header('Content-Type: application/json');

        // Obtener datos del POST
        $nrotrn = isset($_POST['nrotrn']) ? intval($_POST['nrotrn']) : 0;
        $codgas = isset($_POST['codgas']) ? intval($_POST['codgas']) : 0;
        $tipoOperacion = isset($_POST['tipo_operacion']) ? intval($_POST['tipo_operacion']) : 1;
        $observaciones = isset($_POST['observaciones']) ? $_POST['observaciones'] : '';
        $usuario = isset($_SESSION['usuario']) ? $_SESSION['usuario'] : 'Sistema';

        // Factura Proveedor (obligatoria)
        $facturaProveedorId = isset($_POST['factura_proveedor_id']) ? intval($_POST['factura_proveedor_id']) : 0;
        $uuidProveedor = isset($_POST['uuid_proveedor']) ? $_POST['uuid_proveedor'] : '';
        $folioProveedor = isset($_POST['folio_proveedor']) ? $_POST['folio_proveedor'] : '';
        $montoProveedor = isset($_POST['monto_proveedor']) ? floatval($_POST['monto_proveedor']) : 0;
        $litrosProveedor = isset($_POST['litros_proveedor']) ? floatval($_POST['litros_proveedor']) : 0;
        $precioProveedor = isset($_POST['precio_proveedor']) ? floatval($_POST['precio_proveedor']) : 0;

        // Factura Petrotal (opcional, solo si tipoOperacion = 2)
        $facturaPetrotalId = isset($_POST['factura_petrotal_id']) ? intval($_POST['factura_petrotal_id']) : null;
        $uuidPetrotal = isset($_POST['uuid_petrotal']) ? $_POST['uuid_petrotal'] : null;
        $folioPetrotal = isset($_POST['folio_petrotal']) ? $_POST['folio_petrotal'] : null;
        $montoPetrotal = isset($_POST['monto_petrotal']) ? floatval($_POST['monto_petrotal']) : null;
        $litrosPetrotal = isset($_POST['litros_petrotal']) ? floatval($_POST['litros_petrotal']) : null;
        $precioPetrotal = isset($_POST['precio_petrotal']) ? floatval($_POST['precio_petrotal']) : null;

        // Validaciones
        if ($nrotrn == 0 || $codgas == 0 || $facturaProveedorId == 0) {
            json_output(['success' => false, 'message' => 'Datos incompletos (nrotrn, codgas o factura proveedor)']);
            return;
        }

        // Si es operación con Petrotal, validar que tenga la factura de Petrotal
        if ($tipoOperacion == 2 && ($facturaPetrotalId == 0 || empty($facturaPetrotalId))) {
            json_output(['success' => false, 'message' => 'Para operación con Petrotal debe seleccionar la factura de Petrotal']);
            return;
        }

        try {
            $conn_str = 'DRIVER={ODBC Driver 17 for SQL Server};SERVER=192.168.0.6;DATABASE=TG;UID=cguser;PWD=sahei1712';
            $conn = odbc_connect($conn_str, '', '');

            if (!$conn) {
                throw new Exception("Error al conectar con la base de datos");
            }

            // Verificar si ya existe una asignación
            $queryCheck = "SELECT Id FROM FacturasMovimientosTanques WHERE nrotrn = ? AND codgas = ?";
            $stmtCheck = odbc_prepare($conn, $queryCheck);

            if (!odbc_execute($stmtCheck, [$nrotrn, $codgas])) {
                throw new Exception("Error al verificar asignación existente");
            }

            $existeAsignacion = odbc_fetch_array($stmtCheck);

            if ($existeAsignacion) {
                // Actualizar asignación existente
                $queryUpdate = "
                    UPDATE FacturasMovimientosTanques 
                    SET 
                        TipoOperacion = ?,
                        FacturaProveedorId = ?,
                        UUIDProveedor = ?,
                        FolioProveedor = ?,
                        MontoProveedor = ?,
                        LitrosProveedor = ?,
                        PrecioProveedor = ?,
                        FacturaPetrotalId = ?,
                        UUIDPetrotal = ?,
                        FolioPetrotal = ?,
                        MontoPetrotal = ?,
                        LitrosPetrotal = ?,
                        PrecioPetrotal = ?,
                        FechaAsignacion = GETDATE(),
                        UsuarioAsignacion = ?,
                        Observaciones = ?,
                        Activo = 1
                    WHERE nrotrn = ? AND codgas = ?
                ";

                $stmtUpdate = odbc_prepare($conn, $queryUpdate);

                $params = [
                    $tipoOperacion,
                    $facturaProveedorId,
                    $uuidProveedor,
                    $folioProveedor,
                    $montoProveedor,
                    $litrosProveedor,
                    $precioProveedor,
                    $facturaPetrotalId,
                    $uuidPetrotal,
                    $folioPetrotal,
                    $montoPetrotal,
                    $litrosPetrotal,
                    $precioPetrotal,
                    $usuario,
                    $observaciones,
                    $nrotrn,
                    $codgas
                ];

                if (!odbc_execute($stmtUpdate, $params)) {
                    throw new Exception("Error al actualizar asignación: " . odbc_errormsg($conn));
                }

                $message = "Asignación actualizada correctamente";
            } else {
                // Insertar nueva asignación
                $queryInsert = "
                    INSERT INTO FacturasMovimientosTanques 
                    (nrotrn, codgas, TipoOperacion, 
                    FacturaProveedorId, UUIDProveedor, FolioProveedor, MontoProveedor, LitrosProveedor, PrecioProveedor,
                    FacturaPetrotalId, UUIDPetrotal, FolioPetrotal, MontoPetrotal, LitrosPetrotal, PrecioPetrotal,
                    UsuarioAsignacion, Observaciones)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ";

                $stmtInsert = odbc_prepare($conn, $queryInsert);

                $params = [
                    $nrotrn,
                    $codgas,
                    $tipoOperacion,
                    $facturaProveedorId,
                    $uuidProveedor,
                    $folioProveedor,
                    $montoProveedor,
                    $litrosProveedor,
                    $precioProveedor,
                    $facturaPetrotalId,
                    $uuidPetrotal,
                    $folioPetrotal,
                    $montoPetrotal,
                    $litrosPetrotal,
                    $precioPetrotal,
                    $usuario,
                    $observaciones
                ];

                if (!odbc_execute($stmtInsert, $params)) {
                    throw new Exception("Error al insertar asignación: " . odbc_errormsg($conn));
                }

                $message = "Asignación guardada correctamente";
            }

            odbc_close($conn);
            json_output(['success' => true, 'message' => $message]);
        } catch (Exception $e) {
            error_log("Error en guardar_asignacion_completa: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    // ========== ACTUALIZAR ENDPOINT: Eliminar asignación (ya existente pero actualizado) ==========
    public function eliminar_asignacion_factura()
    {
        header('Content-Type: application/json');

        $nrotrn = isset($_POST['nrotrn']) ? intval($_POST['nrotrn']) : 0;
        $codgas = isset($_POST['codgas']) ? intval($_POST['codgas']) : 0;

        if ($nrotrn == 0 || $codgas == 0) {
            json_output(['success' => false, 'message' => 'Parámetros inválidos']);
            return;
        }

        try {
            $conn_str = 'DRIVER={ODBC Driver 17 for SQL Server};SERVER=192.168.0.6;DATABASE=TG;UID=cguser;PWD=sahei1712';
            $conn = odbc_connect($conn_str, '', '');

            if (!$conn) {
                throw new Exception("Error al conectar con la base de datos");
            }

            // Marcar como inactivo (soft delete)
            $query = "
                UPDATE FacturasMovimientosTanques 
                SET Activo = 0
                WHERE nrotrn = ? AND codgas = ?
            ";

            $stmt = odbc_prepare($conn, $query);

            if (!odbc_execute($stmt, [$nrotrn, $codgas])) {
                throw new Exception("Error al eliminar: " . odbc_errormsg($conn));
            }

            odbc_close($conn);
            json_output(['success' => true, 'message' => 'Asignación eliminada correctamente']);
        } catch (Exception $e) {
            error_log("Error en eliminar_asignacion_factura: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    // ========== ENDPOINT ADICIONAL: Obtener detalle de asignación ==========
    public function obtener_detalle_asignacion()
    {
        header('Content-Type: application/json');

        $nrotrn = isset($_GET['nrotrn']) ? intval($_GET['nrotrn']) : 0;
        $codgas = isset($_GET['codgas']) ? intval($_GET['codgas']) : 0;

        if ($nrotrn == 0 || $codgas == 0) {
            json_output(['success' => false, 'message' => 'Parámetros inválidos']);
            return;
        }

        try {
            $conn_str = 'DRIVER={ODBC Driver 17 for SQL Server};SERVER=192.168.0.6;DATABASE=TG;UID=cguser;PWD=sahei1712';
            $conn = odbc_connect($conn_str, '', '');

            if (!$conn) {
                throw new Exception("Error al conectar con la base de datos");
            }

            $query = "
                SELECT 
                    fmt.*,
                    frProv.Folio as FolioProveedorCompleto,
                    frProv.EmisorNombre as EmisorProveedor,
                    frProv.Total as TotalProveedor,
                    frPetro.Folio as FolioPetrotalCompleto,
                    frPetro.Total as TotalPetrotal
                FROM FacturasMovimientosTanques fmt
                LEFT JOIN FacturasRecibidas frProv ON fmt.FacturaProveedorId = frProv.Id
                LEFT JOIN FacturasRecibidas frPetro ON fmt.FacturaPetrotalId = frPetro.Id
                WHERE fmt.nrotrn = ? AND fmt.codgas = ? AND fmt.Activo = 1
            ";

            $stmt = odbc_prepare($conn, $query);

            if (!odbc_execute($stmt, [$nrotrn, $codgas])) {
                throw new Exception("Error al consultar detalle");
            }

            $detalle = odbc_fetch_array($stmt);

            if (!$detalle) {
                json_output(['success' => false, 'message' => 'No se encontró asignación']);
                return;
            }

            odbc_close($conn);
            json_output(['success' => true, 'data' => $detalle]);
        } catch (Exception $e) {
            error_log("Error en obtener_detalle_asignacion: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    // ========== ENDPOINT ADICIONAL: Reporte de márgenes Petrotal ==========
    public function reporte_margenes_petrotal()
    {
        header('Content-Type: application/json');

        $fechaInicio = isset($_POST['fecha_inicio']) ? $_POST['fecha_inicio'] : '';
        $fechaFin = isset($_POST['fecha_fin']) ? $_POST['fecha_fin'] : '';

        try {
            $conn_str = 'DRIVER={ODBC Driver 17 for SQL Server};SERVER=192.168.0.6;DATABASE=TG;UID=cguser;PWD=sahei1712';
            $conn = odbc_connect($conn_str, '', '');

            if (!$conn) {
                throw new Exception("Error al conectar con la base de datos");
            }

            $whereSQL = "";
            if (!empty($fechaInicio) && !empty($fechaFin)) {
                $whereSQL = "AND frProv.Fecha BETWEEN '$fechaInicio' AND '$fechaFin'";
            }

            $query = "
                SELECT 
                    fmt.nrotrn,
                    fmt.codgas,
                    frProv.Folio as FolioProveedor,
                    frProv.EmisorNombre as ProveedorOriginal,
                    frProv.Fecha as FechaCompra,
                    fmt.LitrosProveedor,
                    fmt.PrecioProveedor,
                    fmt.MontoProveedor,
                    frPetro.Folio as FolioPetrotal,
                    frPetro.Fecha as FechaVenta,
                    fmt.LitrosPetrotal,
                    fmt.PrecioPetrotal,
                    fmt.MontoPetrotal,
                    -- Cálculos de margen
                    (fmt.PrecioPetrotal - fmt.PrecioProveedor) as DiferenciaPrecio,
                    ((fmt.PrecioPetrotal - fmt.PrecioProveedor) / fmt.PrecioProveedor * 100) as MargenPorcentual,
                    (fmt.MontoPetrotal - fmt.MontoProveedor) as GananciaNeta
                FROM FacturasMovimientosTanques fmt
                INNER JOIN FacturasRecibidas frProv ON fmt.FacturaProveedorId = frProv.Id
                INNER JOIN FacturasRecibidas frPetro ON fmt.FacturaPetrotalId = frPetro.Id
                WHERE fmt.TipoOperacion = 2 
                    AND fmt.Activo = 1
                    $whereSQL
                ORDER BY frProv.Fecha DESC
            ";

            $result = odbc_exec($conn, $query);

            if (!$result) {
                throw new Exception("Error en la consulta: " . odbc_errormsg($conn));
            }

            $reportes = [];
            while ($row = odbc_fetch_array($result)) {
                $reportes[] = $row;
            }

            odbc_close($conn);
            json_output(['success' => true, 'data' => $reportes]);
        } catch (Exception $e) {
            error_log("Error en reporte_margenes_petrotal: " . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage()]);
        }
    }


    // public function compras_facturas_table(){
    //     if ($rows = $this->facturasRecibidasModel->compras_facturas_table($_POST['fromDate'], $_POST['untilDate'], $_POST['codgas'], $_POST['proveedor'], $_POST['company'])) {
    //         $data = [];
    //         foreach ($rows as $row) {

    //             $litros = is_numeric($row['LitrosDocumentoSoporte'] ?? null) ? floatval($row['LitrosDocumentoSoporte']) : 0.0;
    //             $monto = is_numeric($row['MontoFactura'] ?? null) ? floatval($row['MontoFactura']) : 0.0;
    //             $precioPorLitro = ($litros > 0) ? $monto / $litros : 0.0;
    //             $proveedor = $this->normalizarProveedor((string) ($row['ProveedorOriginal'] ?? ''));
    //             $saldoFactura = is_numeric($row['SaldoFactura'] ?? null) ? floatval($row['SaldoFactura']) : 0.0;

    //             $numeroEstacion = ($row['numero_estacion'] != "" ? $row['numero_estacion'] : '<span class="badge bg-warning text-dark">' . $row['Destino'] . '</span>');
    //             $producto = ($row['producto_tanque_nombre'] != "" ? $row['producto_tanque_nombre'] : '<span class="badge bg-warning text-dark">' . $row['producto_tanque'] . '</span>');

    //             // Número de estación
    //             // $numeroEstacion = $row['numero_estacion'] ?? '00';
    //             // if ($numeroEstacion == '00' && !empty($row['CodigoEstacion'])) {
    //             //     $numeroEstacion = str_pad($row['CodigoEstacion'], 2, '0', STR_PAD_LEFT);
    //             // }
    //             // Nombre de estación
    //             $nombreEstacion = $row['estacion_control_gas'] ?? '';
    //             $data[] = array(
    //                 'FacturaId'                      => $row['FacturaId'],
    //                 'FechaRecepcion'                 => $row['FechaRecepcion'],
    //                 'NumeroEstacion'                 => $numeroEstacion,
    //                 'NombreEstacion'                 => $nombreEstacion,
    //                 'Empresa'                        => $row['Empresa'],
    //                 'ProveedorOriginal'              => $row['ProveedorOriginal'],
    //                 'ProveedorNormalizado'           => $proveedor,
    //                 'ProductoNormalizado'            => $producto,
    //                 'NumeroFacturaProveedorOriginal' => $row['NumeroFacturaProveedorOriginal'],
    //                 'LitrosDocumentoSoporte'         => round($litros, 4),
    //                 'MontoFactura'                   => round($monto, 2),
    //                 'SaldoFactura'                   => round($saldoFactura, 2),
    //                 'PrecioPorLitro'                 => round($precioPorLitro, 6),
    //                 'PrecioCotizado'                 => 'PENDIENTE',
    //                 'Diferencia'                     => 0,
    //                 'PrecioFacturaCotizadoPetrotal'  => 0,
    //                 'NumeroFacturaPetrotal'          => $row['NumeroFacturaPetrotal'] ?? '',
    //                 'EstadoAsignacion'               => $row['EstadoAsignacion'],
    //                 'UUID'                           => $row['UUID'],
    //                 'RutaArchivo'                    => $row['RutaArchivo'],
    //                 'NombreArchivo'                  => $row['NombreArchivo'],
    //                 'TipoOperacion'                  => $row['TipoOperacion'],
    //                 'NumeroTransaccion'              => $row['NumeroTransaccion'],
    //                 'CodigoEstacion'                 => $row['CodigoEstacion'],
    //             );
    //         }
    //         echo json_encode(['data' => $data]);
    //     } else {
    //         echo json_encode(['data' => []]);
    //     }
    // }
    public function compras_combustible_table(){

        ini_set('max_execution_time', 5000);
        ini_set('memory_limit', '1024M');
        set_time_limit(0);
        header('Content-Type: application/json');

        $postData = [
            'from' => isset($_POST['fromDate']) ? dateToInt($_POST['fromDate']) : null,
            'until' => isset($_POST['untilDate']) ? dateToInt($_POST['untilDate']) : null,
            'codgas' => isset($_POST['codgas']) ? $_POST['codgas'] : '0',
            'proveedor' => isset($_POST['proveedor']) ? $_POST['proveedor'] : '0',
            'company' => isset($_POST['company']) ? $_POST['company'] : '0'
        ];

        if (!$postData['from'] || !$postData['until']) {
            json_output(['error' => true, 'message' => 'Fechas requeridas', 'data' => []]);
            return;
        }

        try {
            $ch = curl_init('http://192.168.0.109:82/api/get_resumen_recepciones_combustible/');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_TIMEOUT, 600);
            curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 30);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

            if (curl_errno($ch)) {
                throw new Exception('Error de cURL: ' . curl_error($ch));
            }

            curl_close($ch);

            if ($httpCode !== 200) {
                throw new Exception("Error HTTP: $httpCode");
            }

            $apiData = json_decode($response, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                throw new Exception('Error al decodificar JSON: ' . json_last_error_msg());
            }

            $data = [];

            if (isset($apiData) && is_array($apiData)) {
                foreach ($apiData as $row) {
                    // if (empty($row['nrotrn'])) {
                    //     continue;
                    // }

                    // Normalizar combustible
                    $raw = isset($row['combustible']) ? trim($row['combustible']) : '';
                    $norm = mb_strtolower($raw, 'UTF-8');
                    $norm = str_replace(['.', '-', '_'], ' ', $norm);
                    $norm = preg_replace('/\s+/', ' ', $norm);
                    $norm = strtr($norm, "áéíóúÁÉÍÓÚñÑ", "aeiouAEIOUnN");

                    $combustible = $raw;
                    if (preg_match('/\b(regular|menor a 91|91 octanos|t ?maxima|maxima regular|t ?maxima regular)\b/i', $norm)) {
                        $combustible = 'Regular';
                    } elseif (preg_match('/\b(diesel|diesel automotriz)\b/i', $norm)) {
                        $combustible = 'Diesel';
                    } elseif (preg_match('/\b(premium|super premium|mayor o igual a 91|91 octanos)\b/i', $norm)) {
                        $combustible = 'Premium';
                    } else {
                        $combustible = mb_convert_case($norm, MB_CASE_TITLE, "UTF-8");
                    }

                    // Normalizar proveedor
                    $proveedor_controlgas = $row['proveedor_controlgas'];
                    if ($row['proveedor_controlgas'] == 'TESORO MEXICO SUPPLY & MARKETING S. DE R.L. DE C.V.') {
                        $proveedor_controlgas = 'TESORO';
                    }
                    if ($row['proveedor_controlgas'] == 'PREMIERGAS S.A. P. I. DE C.V.') {
                        $proveedor_controlgas = 'PREMIERGAS';
                    }
                    if ($row['proveedor_controlgas'] == 'MGC MEXICO S.A. DE C.V.') {
                        $proveedor_controlgas = 'MGC';
                    }

                    // ========== DATOS YA VIENEN CON LA FACTURA ASIGNADA ==========
                    $tieneFactura = (bool)($row['tiene_factura_asignada'] ?? 0);
                    $uuidMostrar = $tieneFactura ? ($row['uuid_asignado'] ?? '') : ($row['uuid_original'] ?? '');
                    $folioMostrar = $tieneFactura ? ($row['folio_asignado'] ?? '') : ($row['nro_fac'] ?? '');

                    $data[] = [
                        'fecha'                       => $row['fecha'] ?? '',
                        'hora'                        => $row['hora_formateada'] ?? '',
                        'nrotrn'                      => $row['nrotrn'],
                        'codgas'                      => $row['codgas'] ?? '',
                        'estacion'                    => $row['estacion'] ?? '',
                        'numero_estacion'             => $row['numero_estacion'] ?? '',
                        'factura_recibida_id'         => $row['factura_recibida_id'] ?? '',
                        'RutaArchivo'                 => $row['RutaArchivo'] ?? '',
                        'proveedor_controlgas'        => $proveedor_controlgas,
                        'factura_proveedor'           => (strtoupper($proveedor_controlgas) === 'PETROTAL S.A. DE C.V.') ? '' : $row['factura_proveedor'],
                        'proveedor_original'          => (strtoupper($proveedor_controlgas) === 'PETROTAL S.A. DE C.V.') ? '' : $proveedor_controlgas,
                        'combustible'                 => $combustible,
                        'capmax'                      => $row['capmax'] ?? 0,
                        'recaudado'                   => $row['recaudado'] ?? 0,
                        'fac_rec'                     => $row['fac_rec'] ?? 0,
                        'nro_fac'                     => $row['nro_fac'] ?? '',
                        'uuid'                        => $uuidMostrar,
                        'proveedor_controlgas'        => $proveedor_controlgas,
                        'monto_factura_controlgas'    => $row['monto_factura_controlgas'] ?? 0,
                        'cantidad_factura_controlgas' => $row['cantidad_factura_controlgas'] ?? 0,
                        'precio_factura_controlgas'   => $row['precio_factura_controlgas'] ?? 0,
                        'graprd'                      => $row['graprd'] ?? '',

                        // ========== INFORMACIÓN DE LA FACTURA ASIGNADA ==========
                        'tiene_factura'               => $tieneFactura,
                        'factura_id'                  => $tieneFactura ? ($row['factura_asignacion_id'] ?? null) : null,
                        'fecha_asignacion'            => $tieneFactura ? ($row['fecha_asignacion'] ?? null) : null,
                        'usuario_asignacion'          => $tieneFactura ? ($row['usuario_asignacion'] ?? null) : null,
                        'observaciones_asignacion'    => $tieneFactura ? ($row['observaciones_asignacion'] ?? null) : null,
                        'total_factura_asignada'      => $tieneFactura ? ($row['total_factura_asignada'] ?? 0) : 0,
                        'emisor_factura_asignada'     => $tieneFactura ? ($row['emisor_factura_asignada'] ?? '') : '',
                        'destino_factura'             => $tieneFactura ? ($row['destino_factura_asignada'] ?? '') : '',
                        'remision_factura'            => $tieneFactura ? ($row['remision_factura_asignada'] ?? '') : '',
                        'folio_petrotal'              => $row['folio_petrotal'] ?? null,
                        'monto_petrotal'              => $row['monto_petrotal'] ?? null,
                    ];
                }
            }

            json_output(['data' => $data]);
        } catch (Exception $e) {
            error_log("Error en resumen_payment_table: " . $e->getMessage());
            json_output(['error' => true, 'message' => $e->getMessage(), 'data' => []]);
        }
    }





    // function process_payment()
    // {
    //     header('Content-Type: application/json');
    //     try {
    //         // Obtener datos JSON
    //         $json = file_get_contents('php://input');
    //         $data = json_decode($json, true);
    //         if ($data === null) {
    //             json_output(['success' => false, 'message' => 'Datos JSON inválidos']);
    //             return;
    //         }

    //         $payment_id = $data['payment_id'] ?? null;
    //         $facturas = $data['facturas'] ?? [];
    //         $observaciones = $data['observaciones'] ?? '';
    //         $referencia = $data['referencia'] ?? '';
    //         $fecha_pago = $data['fecha_pago'] ?? date('Y-m-d');
    //         $user_id = $_SESSION['tg_user']['Id'] ?? null;

    //         // Validaciones
    //         if (!$payment_id || !$user_id) {
    //             json_output(['success' => false, 'message' => 'Datos incompletos']);
    //             return;
    //         }

    //         if (empty($facturas)) {
    //             json_output(['success' => false, 'message' => 'Debe seleccionar al menos una factura']);
    //             return;
    //         }

    //         // Verificar que el pago esté autorizado
    //         $payment = $this->PaymentRequestsModel->get_request_by_id($payment_id);

    //         if (!$payment || $payment['status'] != PaymentRequestsModel::STATUS_AUTHORIZED) {
    //             json_output(['success' => false, 'message' => 'El pago debe estar completamente autorizado']);
    //             return;
    //         }

    //         // Verificar que el usuario tenga permiso de Tesorería
    //         if (!authorized(68)) {
    //             json_output(['success' => false, 'message' => 'Solo Tesorería puede procesar pagos']);
    //             return;
    //         }

    //         // Procesar pago usando el modelo
    //         $result = $this->paymentTransactionsModel->process_bulk_payment(
    //             $payment_id,
    //             $facturas,
    //             $user_id,
    //             $fecha_pago,
    //             $observaciones,
    //             $referencia
    //         );

    public function petrotal_reconciliation()
    {
        if (!authorized(91)) {
            echo "No autorizado";
            return;
        }
        $proveedores = $this->petrotalReconciliationModel->proveedores_hacia_petrotal();

        echo $this->twig->render($this->route . 'petrotal_reconciliation.html', compact('proveedores'));
    }

    // Punto de partida: facturas de la compra ORIGINAL (proveedor real ->
    // Petrotal, ej. Tesoro), una fila por factura, con la mejor sugerencia
    // de a qué estación y factura de Petrotal corresponde. Se muestran
    // TODAS las facturas del proveedor filtrado en el rango, tengan o no
    // sugerencia resuelta — el estado "sin estación identificada" es
    // informativo (proveedor cuyo código externo aún no está mapeado en
    // EstacionesCodigosExternos), no oculta la fila.
    public function datatables_petrotal_reconciliation()
    {
        header('Content-Type: application/json');

        if (!authorized(91)) {
            json_output(['data' => [], 'error' => 'No autorizado']);
            return;
        }

        $proveedorRfc = trim($_REQUEST['proveedor_rfc'] ?? '');
        $fechaDesde = $_REQUEST['fecha_desde'] ?? date('Y-m-d');
        $fechaHasta = $_REQUEST['fecha_hasta'] ?? date('Y-m-d');

        if (!$proveedorRfc) {
            json_output(['data' => [], 'error' => 'Selecciona un proveedor']);
            return;
        }

        $facturas = $this->petrotalReconciliationModel->buscar_facturas_proveedor_hacia_petrotal(
            $fechaDesde, $fechaHasta, $proveedorRfc
        );

        $filas = [];
        foreach ($facturas as $f) {
            $sugerencia = $this->petrotalReconciliationModel->sugerir_factura_petrotal($f, $proveedorRfc);

            $enControlGas = null;
            $asignacionExistente = null;
            if ($sugerencia['estacion'] && $sugerencia['factura_petrotal']) {
                $enControlGas = $this->petrotalReconciliationModel->esta_en_controlgas(
                    (int)$sugerencia['estacion']['Codigo'], $sugerencia['factura_petrotal']['UUID']
                );
                $asignacionExistente = $this->petrotalReconciliationModel->ya_asignada(
                    $f['Id'], $sugerencia['factura_petrotal']['Id']
                );
            }

            $filas[] = [
                'factura_proveedor' => $f,
                'estacion' => $sugerencia['estacion'],
                'factura_petrotal' => $sugerencia['factura_petrotal'],
                'confianza' => $sugerencia['confianza'],
                'en_controlgas' => $enControlGas,
                'ya_asignada' => $asignacionExistente !== null,
                'asignacion_id' => $asignacionExistente['Id'] ?? null,
            ];
        }

        json_output(['data' => $filas]);
    }

    // Estaciones ya identificadas para el proveedor filtrado — llena el
    // selector de la pestaña "Confirmar recepción ↔ factura".
    public function estaciones_por_proveedor()
    {
        header('Content-Type: application/json');

        if (!authorized(91)) {
            json_output(['data' => [], 'error' => 'No autorizado']);
            return;
        }

        $proveedorRfc = trim($_REQUEST['proveedor_rfc'] ?? '');
        if (!$proveedorRfc) {
            json_output(['data' => []]);
            return;
        }

        $estaciones = $this->petrotalReconciliationModel->estaciones_con_codigo_externo($proveedorRfc);
        json_output(['data' => $estaciones]);
    }

    // Pestaña "Confirmar recepción ↔ factura": para una estación puntual,
    // sugiere qué factura del proveedor corresponde a cada recepción física
    // en ControlGas (por volumen, dentro del rango de fechas — ver
    // PetrotalReconciliationModel::sugerir_recepciones_por_volumen). Al
    // confirmar (TipoOperacion=1, sin Petrotal de por medio), la relación
    // habilita la descarga del PDF/XML desde Mis Recepciones.
    public function datatables_recepciones_proveedor()
    {
        header('Content-Type: application/json');

        if (!authorized(91)) {
            json_output(['data' => [], 'error' => 'No autorizado']);
            return;
        }

        $proveedorRfc = trim($_REQUEST['proveedor_rfc'] ?? '');
        $fechaDesde = $_REQUEST['fecha_desde'] ?? date('Y-m-d');
        $fechaHasta = $_REQUEST['fecha_hasta'] ?? date('Y-m-d');

        if (!$proveedorRfc) {
            json_output(['data' => [], 'error' => 'Selecciona un proveedor']);
            return;
        }

        // Sin filtro de estación (2026-09-05, a pedido del usuario): se
        // consultan TODAS las estaciones mapeadas para este proveedor de
        // una vez, cada sugerencia ya trae su propia 'estacion'.
        $sugerencias = $this->petrotalReconciliationModel->sugerir_recepciones_todas_estaciones(
            $proveedorRfc, $fechaDesde, $fechaHasta
        );

        $filas = [];
        foreach ($sugerencias as $s) {
            $r = $s['recepcion'];
            $codgas = (int)$s['estacion']['Codigo'];
            $asignacionExistente = null;
            if ($s['factura_proveedor']) {
                $asignacionExistente = $this->petrotalReconciliationModel->ya_asignada(
                    $s['factura_proveedor']['Id'], null
                );
            }

            // "Ya en ControlGas" = la estación ya capturó un documento con
            // remisión/folio para ESTA recepción (txtref no vacío). Cuando
            // es así, confirmar aquí es solo formalizar en TG lo que la
            // estación ya subió — no es informativo nada más, le dice al
            // usuario que el match es casi trámite.
            $ref = $this->petrotalReconciliationModel->parse_txtref($r['txtref'] ?? null);

            $filas[] = [
                'codgas' => $codgas,
                'estacion_nombre' => $s['estacion']['Nombre'] ?? ('Estación ' . $codgas),
                'nrotrn' => (int)$r['nrotrn'],
                'fecha' => $r['fecha'],
                'producto' => $r['Producto'],
                'volumen' => $r['VolumenRecibido'],
                'en_controlgas' => $ref !== null,
                'documento_controlgas' => $ref ? trim(($ref['folio'] ?: '') . ' / ' . ($ref['remision'] ?: '')) : null,
                'factura_proveedor' => $s['factura_proveedor'],
                'confianza' => $s['confianza'],
                'ya_asignada' => $asignacionExistente !== null,
                'asignacion_id' => $asignacionExistente['Id'] ?? null,
            ];
        }

        json_output(['data' => $filas]);
    }

    public function confirmar_asignacion_petrotal()
    {
        header('Content-Type: application/json');

        if (!authorized(91)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }

        $body = json_decode(file_get_contents('php://input'), true);
        $pares = $body['pares'] ?? [];

        if (!is_array($pares) || empty($pares)) {
            json_output(['success' => false, 'message' => 'Sin pares para confirmar']);
            return;
        }

        $usuario = $_SESSION['tg_user']['Nombre'] ?? $_SESSION['tg_user']['Usuario'] ?? 'desconocido';
        $confirmados = [];
        $omitidos = [];

        foreach ($pares as $par) {
            $facturaProveedorId = (int)($par['factura_proveedor_id'] ?? 0);
            $codgas = (int)($par['codgas'] ?? 0);
            // Dos formas de par, distinguidas por si trae factura_petrotal_id:
            // - Con Petrotal (TipoOperacion=2): compra->Petrotal->estación,
            //   nunca hay nrotrn real (no parte de una recepción de ControlGas).
            // - Recepción directa (TipoOperacion=1): recepción real de
            //   ControlGas ligada a la factura del proveedor, sin Petrotal
            //   de por medio — exige nrotrn real, la habilita la descarga
            //   de PDF/XML desde Mis Recepciones.
            $tienePetrotal = isset($par['factura_petrotal_id']) && $par['factura_petrotal_id'] !== null && $par['factura_petrotal_id'] !== '';
            $facturaPetrotalId = $tienePetrotal ? (int)$par['factura_petrotal_id'] : null;
            $tipoOperacion = $tienePetrotal ? 2 : 1;
            $nrotrn = $tienePetrotal ? 0 : (int)($par['nrotrn'] ?? 0);

            if (!$facturaProveedorId || !$codgas || ($tienePetrotal && !$facturaPetrotalId) || (!$tienePetrotal && !$nrotrn)) {
                $omitidos[] = $par;
                continue;
            }

            if ($this->petrotalReconciliationModel->ya_asignada($facturaProveedorId, $facturaPetrotalId)) {
                $omitidos[] = $par;
                continue;
            }

            $this->petrotalReconciliationModel->confirmar_asignacion(
                $nrotrn, $codgas, $facturaProveedorId, $facturaPetrotalId, $usuario, $tipoOperacion
            );
            $confirmados[] = $par;
        }

        json_output([
            'success' => true,
            'confirmados' => count($confirmados),
            'omitidos' => count($omitidos),
        ]);
    }

    public function deshacer_asignacion_petrotal()
    {
        header('Content-Type: application/json');

        if (!authorized(91)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }

        $id = (int)($_POST['id'] ?? 0);
        if (!$id) {
            json_output(['success' => false, 'message' => 'Falta el id']);
            return;
        }

        $usuario = $_SESSION['tg_user']['Nombre'] ?? $_SESSION['tg_user']['Usuario'] ?? 'desconocido';
        $this->petrotalReconciliationModel->deshacer_asignacion($id, $usuario);

        json_output(['success' => true]);
    }

    // Vista por día de la programación de recepciones de combustible —
    // reemplaza el Excel manual de Drive. $fecha llega como segmento de
    // URL opcional (/supply/scheduling/2026-09-10); sin fecha, hoy.
    public function scheduling($fecha = null)
    {
        if (!authorized(95)) {
            echo "No autorizado";
            return;
        }
        // Abastos siempre programa con un día de anticipación -- si no viene
        // fecha explícita en la URL, se abre en "mañana", no en "hoy".
        $fecha = $fecha ?: date('Y-m-d', strtotime('+1 day'));
        $estaciones = $this->estacionesModel->get_select_stations();
        $transportistas = $this->fuelCarriersModel->get_all();
        $terminales = $this->fuelTerminalsModel->get_all();

        echo $this->twig->render($this->route . 'scheduling.html', compact('fecha', 'estaciones', 'transportistas', 'terminales'));
    }

    /**
     * Exporta a Excel exactamente lo que el usuario está viendo en
     * /supply/scheduling (respeta filtros de proveedor y "ocultar
     * vacíos") -- el JS ya tiene toda la lógica de agrupación/filtro
     * (renderPorTerminal/renderPorEstacion), así que arma las filas ya
     * agrupadas y las manda aquí en vez de duplicar esa lógica en PHP.
     * Este endpoint solo construye el .xlsx a partir de filas resueltas.
     */
    public function scheduling_export()
    {
        if (!authorized(95)) {
            http_response_code(403);
            echo 'No autorizado';
            return;
        }

        $fecha = $_POST['fecha'] ?? date('Y-m-d');
        $agrupacion = $_POST['agrupacion'] ?? 'terminal';
        $filasJson = $_POST['filas'] ?? '[]';
        $filas = json_decode($filasJson, true);
        if (!is_array($filas)) {
            http_response_code(400);
            echo 'Datos inválidos';
            return;
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Programación');

        $nombreGrupo = $agrupacion === 'estacion' ? 'Estación' : 'Grupo (Proveedor — Terminal)';
        $encabezados = [$nombreGrupo, 'Hora', 'Producto', 'Mezcla', 'Litros', 'Estación', 'Proveedor', 'Terminal', 'Transportista', 'Referencia', 'Notas'];
        $sheet->fromArray($encabezados, null, 'A1');
        $sheet->getStyle('A1:' . chr(64 + count($encabezados)) . '1')->getFont()->setBold(true);

        $row = 2;
        foreach ($filas as $f) {
            $sheet->fromArray([
                $f['grupo'] ?? '',
                $f['hora'] ?? '',
                $f['product'] ?? '',
                $f['mezcla'] ?? '',
                (float)($f['litros'] ?? 0),
                $f['station_nombre'] ?? '',
                $f['supplier_nombre'] ?? '',
                $f['terminal_nombre'] ?? '',
                $f['carrier_nombre'] ?? '',
                $f['referencia'] ?? '',
                $f['notas'] ?? '',
            ], null, "A{$row}");
            $row++;
        }
        foreach (range('A', chr(64 + count($encabezados))) as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $sufijoAgrupacion = $agrupacion === 'estacion' ? 'por_estacion' : 'por_terminal';
        $archivo = "programacion_recepciones_{$sufijoAgrupacion}_{$fecha}.xlsx";

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment;filename=\"{$archivo}\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    // ---- Importación de la programación desde el libro de Excel de Abastos ----
    // Flujo: 1) upload guarda el libro y devuelve sus hojas, 2) preview lee
    // la hoja elegida y muestra qué se cargaría, 3) commit inserta solo lo
    // que todavía no existe. Los tres re-leen el archivo guardado en el
    // servidor (el cliente solo manda token + nombre de hoja).

    private function scheduling_import_archivo(string $token): ?string
    {
        $ruta = $_SESSION['sched_import'][$token] ?? null;
        return ($ruta && is_file($ruta)) ? $ruta : null;
    }

    private function scheduling_import_analizar(string $ruta, string $hoja): array
    {
        $p = ScheduleExcelImport::parse_sheet($ruta, $hoja);
        $estaciones = $this->estacionesModel->get_select_stations();
        $r = ScheduleExcelImport::resolve($p['filas'], [
            'estaciones'     => $estaciones,
            'terminales'     => $this->fuelTerminalsModel->get_all(),
            'transportistas' => $this->fuelCarriersModel->get_all(),
        ]);

        // Lo que ya está cargado (o se canceló) se omite: por cada llave se descuentan
        // las filas existentes (así dos líneas iguales en la hoja siguen contando como dos).
        $existentes = $this->fuelReceptionScheduleModel->get_existing_counts(array_column($r['filas'], 'fecha'));
        $nombresEst = array_column($estaciones, 'Nombre', 'Codigo');
        $nombresProv = array_column($this->fuelReceptionScheduleModel->get_proveedores(), 'nombre', 'id');
        foreach ($r['filas'] as &$f) {
            $llave = FuelReceptionScheduleModel::llave_importacion($f);
            if (($existentes['activas'][$llave] ?? 0) > 0) {
                $existentes['activas'][$llave]--;
                $f['estado'] = 'ya_existe';
            } elseif (($existentes['canceladas'][$llave] ?? 0) > 0) {
                // Alguien la canceló a propósito: subir el mismo archivo no la revive.
                $existentes['canceladas'][$llave]--;
                $f['estado'] = 'cancelada';
            } else {
                $f['estado'] = 'nueva';
            }
            $f['station_nombre'] = $nombresEst[$f['station_code']] ?? '';
            $f['supplier_nombre'] = $nombresProv[$f['supplier_id']] ?? '';
        }
        unset($f);

        return [
            'filas'                 => $r['filas'],
            'errores'               => array_merge($p['errores'], $r['errores']),
            'transportistas_nuevos' => $r['transportistas_nuevos'],
        ];
    }

    public function scheduling_import_upload()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $archivo = $_FILES['archivo'] ?? null;
        if (!$archivo || $archivo['error'] !== UPLOAD_ERR_OK) {
            json_output(['success' => false, 'message' => 'No se recibió el archivo']);
            return;
        }
        if (strtolower(pathinfo($archivo['name'], PATHINFO_EXTENSION)) !== 'xlsx' || $archivo['size'] > 20 * 1024 * 1024) {
            json_output(['success' => false, 'message' => 'Debe ser un .xlsx de máximo 20 MB']);
            return;
        }

        $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sched_import';
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        // Limpieza de libros de importaciones anteriores (más de un día).
        foreach (glob($dir . DIRECTORY_SEPARATOR . '*.xlsx') ?: [] as $viejo) {
            if (filemtime($viejo) < time() - 86400) {
                @unlink($viejo);
            }
        }

        $token = bin2hex(random_bytes(16));
        $ruta = $dir . DIRECTORY_SEPARATOR . $token . '.xlsx';
        if (!move_uploaded_file($archivo['tmp_name'], $ruta)) {
            json_output(['success' => false, 'message' => 'No se pudo guardar el archivo']);
            return;
        }
        try {
            $hojas = ScheduleExcelImport::sheet_names($ruta);
        } catch (Throwable $e) {
            @unlink($ruta);
            json_output(['success' => false, 'message' => 'No se pudo leer el libro de Excel']);
            return;
        }
        $_SESSION['sched_import'] = [$token => $ruta];
        json_output(['success' => true, 'token' => $token, 'hojas' => $hojas, 'archivo' => $archivo['name']]);
    }

    public function scheduling_import_preview()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $ruta = $this->scheduling_import_archivo((string)($_POST['token'] ?? ''));
        $hoja = (string)($_POST['hoja'] ?? '');
        if (!$ruta || $hoja === '') {
            json_output(['success' => false, 'message' => 'Sube el libro y elige una hoja']);
            return;
        }
        try {
            $res = $this->scheduling_import_analizar($ruta, $hoja);
        } catch (Throwable $e) {
            error_log('scheduling_import_preview: ' . $e->getMessage());
            json_output(['success' => false, 'message' => 'No se pudo leer la hoja']);
            return;
        }
        json_output(['success' => true] + $res);
    }

    public function scheduling_import_commit()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $ruta = $this->scheduling_import_archivo((string)($_POST['token'] ?? ''));
        $hoja = (string)($_POST['hoja'] ?? '');
        if (!$ruta || $hoja === '') {
            json_output(['success' => false, 'message' => 'Sube el libro y elige una hoja']);
            return;
        }
        try {
            $res = $this->scheduling_import_analizar($ruta, $hoja);
            if ($res['errores']) {
                json_output(['success' => false, 'message' => 'La hoja tiene filas con error; corrígelas y vuelve a subirla', 'errores' => $res['errores']]);
                return;
            }
            $nuevas = array_values(array_filter($res['filas'], fn($f) => $f['estado'] === 'nueva'));

            // Transportistas que no existían: se dan de alta y se enlazan por nombre normalizado.
            $creados = [];
            foreach ($nuevas as &$f) {
                if ($f['carrier_id'] === null && $f['carrier_nombre'] !== '') {
                    $k = ScheduleExcelImport::norm($f['carrier_nombre']);
                    if (!isset($creados[$k])) {
                        $existente = $this->fuelCarriersModel->find_by_name($f['carrier_nombre']);
                        $creados[$k] = $existente ? (int)$existente['id'] : $this->fuelCarriersModel->add($f['carrier_nombre']);
                    }
                    $f['carrier_id'] = $creados[$k];
                }
            }
            unset($f);

            $insertadas = $this->fuelReceptionScheduleModel->import_rows($nuevas, (int)($_SESSION['tg_user']['Id'] ?? 0));
        } catch (Throwable $e) {
            error_log('scheduling_import_commit: ' . $e->getMessage());
            json_output(['success' => false, 'message' => 'No se pudo importar; no se guardó nada']);
            return;
        }
        json_output([
            'success'    => true,
            'insertadas' => $insertadas,
            'omitidas'   => count($res['filas']) - $insertadas,
            'filas'      => $res['filas'],
        ]);
    }

    public function scheduling_day_data()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['data' => [], 'error' => 'No autorizado']);
            return;
        }
        $fecha = $_REQUEST['fecha'] ?? date('Y-m-d', strtotime('+1 day'));
        $filas = $this->fuelReceptionScheduleModel->get_day($fecha);

        $vinculos = $this->fuelReceptionInvoiceModel->obtenerVinculosPorScheduleId();
        foreach ($filas as &$fila) {
            $fila['invoice_id'] = $vinculos[(int)$fila['id']] ?? null;
        }
        unset($fila);

        json_output(['data' => $filas]);
    }

    public function scheduling_add()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }

        $camposRequeridos = ['fecha', 'supplier_id', 'terminal_id', 'station_code', 'product', 'litros'];
        foreach ($camposRequeridos as $campo) {
            if (empty($_POST[$campo])) {
                json_output(['success' => false, 'message' => 'Faltan campos requeridos']);
                return;
            }
        }

        $supplierId = (int)$_POST['supplier_id'];
        $terminalId = (int)$_POST['terminal_id'];
        $stationCode = (int)$_POST['station_code'];
        $litros = (int)$_POST['litros'];
        if ($supplierId <= 0 || $terminalId <= 0 || $stationCode <= 0 || $litros <= 0) {
            json_output(['success' => false, 'message' => 'Faltan campos requeridos']);
            return;
        }

        if (!in_array($_POST['product'], ['Regular', 'Premium', 'Diesel', 'Mixta'], true)) {
            json_output(['success' => false, 'message' => 'Faltan campos requeridos']);
            return;
        }

        $userId = (int)($_SESSION['tg_user']['Id'] ?? 0);
        try {
            $id = $this->fuelReceptionScheduleModel->add($_POST, $userId);
        } catch (Exception $e) {
            json_output(['success' => false, 'message' => 'No se pudo guardar']);
            return;
        }
        json_output(['success' => true, 'id' => $id]);
    }

    public function scheduling_update()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }

        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            json_output(['success' => false, 'message' => 'Faltan campos requeridos']);
            return;
        }

        $camposRequeridos = ['fecha', 'supplier_id', 'terminal_id', 'station_code', 'product', 'litros'];
        foreach ($camposRequeridos as $campo) {
            if (empty($_POST[$campo])) {
                json_output(['success' => false, 'message' => 'Faltan campos requeridos']);
                return;
            }
        }

        $supplierId = (int)$_POST['supplier_id'];
        $terminalId = (int)$_POST['terminal_id'];
        $stationCode = (int)$_POST['station_code'];
        $litros = (int)$_POST['litros'];
        if ($supplierId <= 0 || $terminalId <= 0 || $stationCode <= 0 || $litros <= 0) {
            json_output(['success' => false, 'message' => 'Faltan campos requeridos']);
            return;
        }

        if (!in_array($_POST['product'], ['Regular', 'Premium', 'Diesel', 'Mixta'], true)) {
            json_output(['success' => false, 'message' => 'Faltan campos requeridos']);
            return;
        }

        $userId = (int)($_SESSION['tg_user']['Id'] ?? 0);
        try {
            $this->fuelReceptionScheduleModel->update($id, $_POST, $userId);
        } catch (Exception $e) {
            json_output(['success' => false, 'message' => 'No se pudo guardar']);
            return;
        }
        json_output(['success' => true]);
    }

    public function scheduling_cancel()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $userId = (int)($_SESSION['tg_user']['Id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        $this->fuelReceptionScheduleModel->cancel($id, $userId);
        json_output(['success' => true]);
    }

    /**
     * Inventario de una estación agrupado por producto (Regular/Premium/
     * Diesel) para el tab "Plan inventarios". El JS lo pide estación por
     * estación, varias en paralelo, y va dibujando conforme responden.
     *
     * vw_tank_info trae una fila por TANQUE: capacidad y volumen se suman,
     * pero total_sales/average_daily_sales son del PRODUCTO y vienen
     * repetidos en cada tanque del mismo producto -- se toman una sola vez
     * (MAX), si no la venta saldría duplicada en estaciones con 2 tanques.
     */
    public function scheduling_inventory_station()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        // Liberar el lock de sesión: el navegador manda varias estaciones a la
        // vez y PHP serializa las peticiones de una misma sesión abierta.
        session_write_close();

        $codigo = (int)($_GET['station_code'] ?? $_POST['station_code'] ?? 0);
        if ($codigo <= 0) {
            json_output(['success' => false, 'message' => 'Falta la estación']);
            return;
        }

        try {
            $tanques = $this->tanquesModel->get_tank_info_estacion($codigo);
        } catch (Throwable $e) {
            error_log('scheduling_inventory_station ' . $codigo . ': ' . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage() ?: 'No se pudo consultar la estación']);
            return;
        }
        if ($tanques === null) {
            json_output(['success' => false, 'message' => 'La estación no tiene servidor configurado']);
            return;
        }

        $productos = [];
        foreach ($tanques as $t) {
            $nombre = mb_strtolower((string)($t['product_name'] ?? ''));
            if (str_contains($nombre, 'diesel')) {
                $prod = 'Diesel';
            } elseif (str_contains($nombre, 'premium') || str_contains($nombre, 'super')) {
                $prod = 'Premium';
            } elseif (str_contains($nombre, 'regular') || str_contains($nombre, 'magna') || str_contains($nombre, 'maxima')) {
                $prod = 'Regular';
            } else {
                $prod = $t['product_name'] ?? 'Otro';
            }
            if (!isset($productos[$prod])) {
                $productos[$prod] = ['cap_operativa' => 0.0, 'volumen' => 0.0, 'venta_mes' => null, 'prom_dia' => null, 'tanques' => 0];
            }
            $p = &$productos[$prod];
            $p['cap_operativa'] += (float)($t['CapacidadOpe'] ?? 0);
            $p['volumen'] += (float)($t['current_volume'] ?? 0);
            $p['tanques']++;
            if ($t['total_sales'] !== null) {
                $p['venta_mes'] = max((float)$p['venta_mes'], (float)$t['total_sales']);
            }
            if ($t['average_daily_sales'] !== null) {
                $p['prom_dia'] = max((float)$p['prom_dia'], (float)$t['average_daily_sales']);
            }
            unset($p);
        }

        foreach ($productos as &$p) {
            $p['porcentaje'] = $p['cap_operativa'] > 0 ? round($p['volumen'] * 100 / $p['cap_operativa'], 2) : null;
            $p['dias_inv'] = ($p['prom_dia'] ?? 0) > 0 ? round($p['volumen'] / $p['prom_dia'], 1) : null;
            $p['espacio_libre'] = round($p['cap_operativa'] - $p['volumen'], 2);
        }
        unset($p);

        json_output(['success' => true, 'station_code' => $codigo, 'productos' => $productos]);
    }

    public function scheduling_duplicate()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $original = $id > 0 ? $this->fuelReceptionScheduleModel->get_one($id) : null;
        if (!$original || $original['estatus'] === 'Cancelado') {
            json_output(['success' => false, 'message' => 'La recepción no existe o está cancelada']);
            return;
        }
        $nuevoId = $this->fuelReceptionScheduleModel->duplicate($id, (int)($_SESSION['tg_user']['Id'] ?? 0));
        if (!$nuevoId) {
            json_output(['success' => false, 'message' => 'No se pudo duplicar la recepción']);
            return;
        }
        json_output(['success' => true, 'id' => $nuevoId]);
    }

    public function scheduling_toggle_recibido()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $userId = (int)($_SESSION['tg_user']['Id'] ?? 0);
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            json_output(['success' => false, 'message' => 'Falta el id de la recepción']);
            return;
        }
        $nuevoEstatus = $this->fuelReceptionScheduleModel->toggle_recibido($id, $userId);
        if ($nuevoEstatus === null) {
            json_output(['success' => false, 'message' => 'Recepción no encontrada o cancelada']);
            return;
        }
        json_output(['success' => true, 'estatus' => $nuevoEstatus]);
    }

    // Marca varias recepciones como Recibido o NoLlego en una sola llamada
    // (modal "Marcar varias" de /supply/scheduling).
    public function scheduling_marcar_estatus()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $userId = (int)($_SESSION['tg_user']['Id'] ?? 0);
        $ids = $_POST['ids'] ?? [];
        if (!is_array($ids) || !$ids) {
            json_output(['success' => false, 'message' => 'No seleccionaste ninguna recepción']);
            return;
        }
        $estatus = (string)($_POST['estatus'] ?? '');
        if (!in_array($estatus, ['Recibido', 'NoLlego', 'Programado'], true)) {
            json_output(['success' => false, 'message' => 'Estatus no válido']);
            return;
        }
        $n = $this->fuelReceptionScheduleModel->marcar_estatus($ids, $estatus, $userId);
        json_output(['success' => true, 'marcadas' => $n]);
    }

    // Carga el modal de captura/edición. Sin $id: formulario vacío para
    // "Agregar recepción". Con $id: precarga la fila (patrón idéntico a
    // frmCapturaCompra()).
    public function scheduling_modal()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $fecha = $_POST['fecha'] ?? date('Y-m-d');
        $registro = $id ? $this->fuelReceptionScheduleModel->get_one($id) : null;

        // Captura rápida desde el botón "+" de una tarjeta agrupada por
        // Terminal: precarga proveedor/terminal sin ser una edición real.
        if (!$registro && (!empty($_POST['supplier_id']) || !empty($_POST['terminal_id']))) {
            $registro = [
                'supplier_id' => !empty($_POST['supplier_id']) ? (int)$_POST['supplier_id'] : null,
                'terminal_id' => !empty($_POST['terminal_id']) ? (int)$_POST['terminal_id'] : null,
            ];
        }

        $proveedores = $this->fuelReceptionScheduleModel->get_proveedores();
        $estaciones = $this->estacionesModel->get_select_stations();
        $terminales = $this->fuelTerminalsModel->get_all();
        $transportistas = $this->fuelCarriersModel->get_all();

        $html = $this->twig->render($this->route . 'modals/frmProgramacionRecepcion.html', compact(
            'registro', 'fecha', 'proveedores', 'estaciones', 'terminales', 'transportistas'
        ));
        json_output(['success' => true, 'html' => $html]);
    }

    public function scheduling_invoice_modal()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }

        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        if ($scheduleId <= 0) {
            json_output(['success' => false, 'message' => 'Falta el id de la recepción']);
            return;
        }

        $factura = $this->fuelReceptionInvoiceModel->obtenerFacturaDeRecepcion($scheduleId);

        if ($factura) {
            $html = $this->twig->render($this->route . 'modals/verFacturaRecepcion.html', [
                'scheduleId' => $scheduleId,
                'factura' => $factura,
            ]);
        } else {
            $sugerencias = $this->fuelReceptionInvoiceModel->sugerirFacturas($scheduleId);
            $html = $this->twig->render($this->route . 'modals/frmFacturaRecepcion.html', [
                'scheduleId' => $scheduleId,
                'sugerencias' => $sugerencias,
                'recepcion' => $this->fuelReceptionScheduleModel->get_one_detalle($scheduleId),
            ]);
        }

        json_output(['success' => true, 'html' => $html]);
    }

    /**
     * Reglas para ligar una factura a una recepción programada (subida de
     * PDF/XML, "Vincular esta" y resultados del buscador). Devuelve el mensaje
     * de error para el usuario, o null si se puede vincular.
     *
     * @param array      $fac        EmisorRfc, EmisorNombre, ReceptorRfc, ReceptorNombre, UUID, Serie, Folio
     * @param array|null $existente  Fila de FacturasRecibidas si el UUID ya está registrado
     */
    private function validarFacturaParaRecepcion(int $scheduleId, array $recepcion, array $fac, ?array $existente): ?string
    {
        $uuid = (string)($fac['UUID'] ?? '');
        $folioTxt = trim(($fac['Serie'] ?? '') . ' ' . ($fac['Folio'] ?? '')) ?: $uuid;
        $stationCode = (int)$recepcion['station_code'];
        $estacionRecepcion = $this->fuelReceptionInvoiceModel->nombreEstacion($stationCode);

        // 1. La recepción ya tiene una factura vinculada (UQ_fri_schedule)
        $yaVinculada = $this->fuelReceptionInvoiceModel->facturaDeRecepcion($scheduleId);
        if ($yaVinculada) {
            return strcasecmp($yaVinculada['UUID'], $uuid) === 0
                ? "Esta factura ($folioTxt) ya está vinculada a esta recepción."
                : 'Esta recepción ya tiene vinculada la factura '
                    . trim(($yaVinculada['Serie'] ?? '') . ' ' . ($yaVinculada['Folio'] ?? '')) . '. Desvincúlala primero si quieres cambiarla.';
        }

        // 2. Emisor = proveedor de la recepción
        $proveedorPorRfc = $this->fuelReceptionInvoiceModel->resolverProveedorPorRfc($fac['EmisorRfc'] ?? '');
        if (!$proveedorPorRfc || (int)$proveedorPorRfc['id'] !== (int)$recepcion['supplier_id']) {
            return 'La factura la emite ' . ($fac['EmisorNombre'] ?? '?') . ' (RFC ' . ($fac['EmisorRfc'] ?? '?') . '), '
                . 'que no es el proveedor de esta recepción.';
        }

        // 3. Receptor = razón social dueña de la estación
        $empresa = $this->fuelReceptionInvoiceModel->empresaDeEstacion($stationCode);
        if ($empresa && strcasecmp(trim($empresa['rfc']), trim($fac['ReceptorRfc'] ?? '')) !== 0) {
            return 'La factura está a nombre de ' . ($fac['ReceptorNombre'] ?? '?') . ' (RFC ' . ($fac['ReceptorRfc'] ?? '?') . '), '
                . "pero $estacionRecepcion pertenece a " . trim($empresa['nombre']) . ' (RFC ' . trim($empresa['rfc']) . ').';
        }

        if ($existente) {
            // 4. Ya vinculada a OTRA recepción
            $otra = $this->fuelReceptionInvoiceModel->recepcionVinculada((int)$existente['Id']);
            if ($otra) {
                return "La factura $folioTxt ya está vinculada a otra recepción: "
                    . date('d/m/Y', strtotime($otra['fecha'])) . ' · ' . ($otra['estacion'] ?? '?')
                    . ' · ' . $otra['product'] . ' ' . number_format((float)$otra['litros']) . ' L.';
            }
            // 5. Registrada (llegó por correo) con otra estación resuelta
            $estacionFactura = (int)($existente['EstacionCodgas'] ?? 0);
            if ($estacionFactura && $estacionFactura !== $stationCode) {
                return "La factura $folioTxt es de la estación "
                    . $this->fuelReceptionInvoiceModel->nombreEstacion($estacionFactura)
                    . ", no de $estacionRecepcion.";
            }
        }
        return null;
    }

    /**
     * Buscador por folio o UUID dentro del modal "Factura de la recepción",
     * para cuando la factura ya llegó (por correo) pero no aparece entre las
     * sugeridas (otra fecha, sin estación resuelta, etc.). Limitado a las
     * facturas del proveedor de la recepción.
     */
    public function scheduling_invoice_buscar()
    {
        if (!authorized(95)) {
            http_response_code(403);
            echo '<div class="text-danger small">No autorizado</div>';
            return;
        }
        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        $q = trim($_POST['q'] ?? '');
        if ($scheduleId <= 0 || mb_strlen($q) < 3) {
            echo '<div class="text-muted small">Escribe al menos 3 caracteres del folio o del UUID.</div>';
            return;
        }
        $resultados = $this->fuelReceptionInvoiceModel->buscarFacturasProveedor($scheduleId, $q);
        echo $this->twig->render($this->route . 'modals/facturaResultadosBusqueda.html', compact('resultados', 'q'));
    }

    public function scheduling_invoice_vincular_sugerida()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }

        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        $invoiceId = (int)($_POST['invoice_id'] ?? 0);
        if ($scheduleId <= 0 || $invoiceId <= 0) {
            json_output(['success' => false, 'message' => 'Faltan datos']);
            return;
        }

        // Mismas reglas que al subir PDF/XML: antes "Vincular esta" no validaba
        // nada (podía ligar una factura de otra estación/razón social, y si la
        // recepción ya tenía factura el UQ_fri_schedule tronaba sin mensaje).
        $recepcion = $this->fuelReceptionScheduleModel->get_one($scheduleId);
        $factura = $this->fuelReceptionInvoiceModel->obtenerFacturaPorId($invoiceId);
        if (!$recepcion || !$factura) {
            json_output(['success' => false, 'message' => 'La recepción o la factura no existe']);
            return;
        }
        $error = $this->validarFacturaParaRecepcion($scheduleId, $recepcion, $factura, $factura);
        if ($error !== null) {
            json_output(['success' => false, 'message' => $error]);
            return;
        }

        $userId = (int)($_SESSION['tg_user']['Id'] ?? 0);
        try {
            $this->fuelReceptionInvoiceModel->vincular($scheduleId, $invoiceId, $userId);
        } catch (Exception $e) {
            json_output(['success' => false, 'message' => 'No se pudo vincular']);
            return;
        }
        $this->fuelReceptionAuditLogModel->log(FuelReceptionAuditLogModel::ACC_VINCULAR_FACTURA, $scheduleId, null, ['invoice_id' => $invoiceId], $userId);

        json_output(['success' => true, 'invoice_id' => $invoiceId]);
    }

    public function scheduling_upload_invoice()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }

        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        if ($scheduleId <= 0) {
            json_output(['success' => false, 'message' => 'Falta el id de la recepción']);
            return;
        }

        $recepcion = $this->fuelReceptionScheduleModel->get_one($scheduleId);
        if (!$recepcion) {
            json_output(['success' => false, 'message' => 'La recepción no existe']);
            return;
        }

        if (!isset($_FILES['pdf']) || $_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
            json_output(['success' => false, 'message' => 'Falta el archivo PDF']);
            return;
        }
        if (!isset($_FILES['xml']) || $_FILES['xml']['error'] !== UPLOAD_ERR_OK) {
            json_output(['success' => false, 'message' => 'Falta el archivo XML']);
            return;
        }

        $maxSize = 10 * 1024 * 1024;
        if ($_FILES['pdf']['size'] > $maxSize || $_FILES['xml']['size'] > $maxSize) {
            json_output(['success' => false, 'message' => 'Cada archivo debe pesar máximo 10MB']);
            return;
        }
        if (mime_content_type($_FILES['pdf']['tmp_name']) !== 'application/pdf') {
            json_output(['success' => false, 'message' => 'El primer archivo debe ser un PDF válido']);
            return;
        }
        if (pathinfo($_FILES['xml']['name'], PATHINFO_EXTENSION) !== 'xml') {
            json_output(['success' => false, 'message' => 'El segundo archivo debe ser un XML']);
            return;
        }

        try {
            $parseado = $this->fuelReceptionInvoiceModel->parseCfdiXml($_FILES['xml']['tmp_name']);
        } catch (Throwable $e) {
            // Throwable (no solo Exception): un XML con estructura inesperada
            // puede producir un Error de PHP; antes eso salía como 500 sin
            // mensaje y el usuario solo veía "No se pudo guardar la factura".
            error_log('scheduling_upload_invoice parseCfdiXml: ' . $e->getMessage());
            $msg = $e instanceof Exception ? $e->getMessage() : 'El XML tiene una estructura que no se pudo leer';
            json_output(['success' => false, 'message' => $msg]);
            return;
        }

        $fac       = $parseado['factura'];
        $uuid      = $fac['UUID'];

        // El UUID se usa como nombre de archivo: se valida ANTES de insertar nada en BD.
        try {
            AttachmentsPath::nombreDesdeUuid((string)$uuid, 'xml');
        } catch (Exception $e) {
            json_output(['success' => false, 'message' => 'El XML no trae un UUID (TimbreFiscalDigital) válido']);
            return;
        }

        $userId = (int)($_SESSION['tg_user']['Id'] ?? 0);
        $existente = $this->fuelReceptionInvoiceModel->buscarPorUuid($uuid);

        $error = $this->validarFacturaParaRecepcion($scheduleId, $recepcion, $fac, $existente);
        if ($error !== null) {
            json_output(['success' => false, 'message' => $error]);
            return;
        }
        $advertenciaRfc = null;

        // El UUID ya existe en BD, pero su PDF (y/o XML) archivado ya no está
        // en disco -- se borró a mano, se perdió el archivo, etc. En vez de
        // vincular a un registro "fantasma" sin re-guardar lo que el usuario
        // acaba de subir, se trata como si faltara el archivo: se re-guarda
        // en la misma fila existente (mismo Id, sin duplicar el UUID), igual
        // patrón que main.py::archivo_falta_en_disco() en el pipeline de
        // correos (hallado 2026-09-10 al revisar el mismo hueco ahí).
        $archivoFalta = $existente && (
            !$existente['RutaArchivo'] || AttachmentsPath::resolver((string)$existente['RutaArchivo']) === null
        );

        if ($existente && !$archivoFalta) {
            $invoiceId = (int)$existente['Id'];
            $yaExistia = true;
        } else {
            $carpeta = $this->fuelReceptionInvoiceModel->carpetaDeProveedor((int)$recepcion['supplier_id']);
            if (!$carpeta) {
                json_output(['success' => false, 'message' => 'No se reconoce el proveedor de esta recepción para archivar la factura']);
                return;
            }

            try {
                if ($existente) {
                    $invoiceId = (int)$existente['Id'];
                } else {
                    $invoiceId = $this->fuelReceptionInvoiceModel->insertarFactura($parseado['factura'], $parseado['conceptos']);
                }
                $rutas = $this->fuelReceptionInvoiceModel->guardarArchivos(
                    $carpeta, $parseado['factura']['UUID'], $_FILES['pdf']['tmp_name'], $_FILES['xml']['tmp_name']
                );
                $this->fuelReceptionInvoiceModel->actualizarArchivos($invoiceId, $rutas);
            } catch (Exception $e) {
                json_output(['success' => false, 'message' => 'No se pudo guardar la factura: ' . $e->getMessage()]);
                return;
            }
            $yaExistia = (bool)$existente;
        }

        $this->fuelReceptionInvoiceModel->vincular($scheduleId, $invoiceId, $userId);
        $this->fuelReceptionAuditLogModel->log(FuelReceptionAuditLogModel::ACC_VINCULAR_FACTURA, $scheduleId, null, ['invoice_id' => $invoiceId, 'ya_existia' => (bool)$yaExistia], $userId);

        json_output([
            'success' => true,
            'invoice_id' => $invoiceId,
            'ya_existia' => $yaExistia,
            'advertencia_rfc' => $advertenciaRfc,
        ]);
    }

    public function scheduling_invoice_unlink()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $scheduleId = (int)($_POST['schedule_id'] ?? 0);
        if ($scheduleId <= 0) {
            json_output(['success' => false, 'message' => 'Falta el id de la recepción']);
            return;
        }
        $facturaAnterior = $this->fuelReceptionInvoiceModel->obtenerVinculosPorScheduleId()[$scheduleId] ?? null;
        $this->fuelReceptionInvoiceModel->desvincular($scheduleId);
        $this->fuelReceptionAuditLogModel->log(FuelReceptionAuditLogModel::ACC_DESVINCULAR_FACTURA, $scheduleId, ['invoice_id' => $facturaAnterior], null);
        json_output(['success' => true]);
    }

    public function scheduling_invoice_file()
    {
        if (!authorized(95)) {
            http_response_code(403);
            echo 'No autorizado';
            return;
        }

        $invoiceId = (int)($_GET['invoice_id'] ?? 0);
        $tipo = $_GET['tipo'] ?? '';
        if ($invoiceId <= 0 || !in_array($tipo, ['pdf', 'xml'], true)) {
            http_response_code(400);
            echo 'Parámetros inválidos';
            return;
        }

        $db = MySqlPdoHandler::getInstance();
        $rows = $db->select(
            'SELECT RutaArchivo, RutaXml FROM TG.dbo.FacturasRecibidas WHERE Id = ?',
            [$invoiceId]
        );
        $factura = $rows[0] ?? null;
        $ruta = $tipo === 'pdf' ? ($factura['RutaArchivo'] ?? null) : ($factura['RutaXml'] ?? null);

        if (!$factura || !$ruta) {
            http_response_code(404);
            echo 'Archivo no encontrado';
            return;
        }

        // AttachmentsPath: NAS primero, luego ruta vieja; valida que quede dentro de las raíces permitidas.
        $real = AttachmentsPath::resolver((string)$ruta);
        if ($real === null) {
            if (AttachmentsPath::fueraDeBase((string)$ruta)) {
                http_response_code(403);
                echo 'Acceso al archivo denegado.';
                return;
            }
            http_response_code(404);
            echo 'Archivo no encontrado o no legible.';
            return;
        }

        $mime = $tipo === 'pdf' ? 'application/pdf' : 'text/xml';
        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . basename($real) . '"');
        header('Content-Length: ' . filesize($real));
        readfile($real);
    }

    public function scheduling_add_terminal()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $nombre = trim($_POST['nombre'] ?? '');
        if ($nombre === '') {
            json_output(['success' => false, 'message' => 'Nombre requerido']);
            return;
        }
        if ($existing = $this->fuelTerminalsModel->find_by_name($nombre)) {
            json_output(['success' => true, 'id' => $existing['id'], 'nombre' => $existing['nombre']]);
            return;
        }
        $id = $this->fuelTerminalsModel->add($nombre, null);
        json_output(['success' => true, 'id' => $id, 'nombre' => $nombre]);
    }

    public function scheduling_add_carrier()
    {
        header('Content-Type: application/json');
        if (!authorized(95)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        $nombre = trim($_POST['nombre'] ?? '');
        if ($nombre === '') {
            json_output(['success' => false, 'message' => 'Nombre requerido']);
            return;
        }
        if ($existing = $this->fuelCarriersModel->find_by_name($nombre)) {
            json_output(['success' => true, 'id' => $existing['id'], 'nombre' => $existing['nombre']]);
            return;
        }
        $id = $this->fuelCarriersModel->add($nombre);
        json_output(['success' => true, 'id' => $id, 'nombre' => $nombre]);
    }

}

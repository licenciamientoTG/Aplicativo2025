<?php

use JetBrains\PhpStorm\NoReturn;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once('./_assets/classes/code128.php');

class Operations{
    public $twig;
    public $route;
    public int $todayInt;
    public TabulatorModel $tabulatorModel;
    public TabulatorDetailsModel $tabulatorDatailsModel;
    public IslasModel $islandModel;
    public ResponsablesModel $responsablesModel;
    public AsignacionesModel $assignacionesModel;
    public CotizacionesModel $cotizacionesModel;
    public AnticiposModel $anticiposModel;
    public TabuladorRecolectasModel $tabuladorRecolectasModel;
    public TabuladorDenominacionesModel $tabuladorDenominacionesModel;
    public DespachosModel $despachosModel;
    public IngresosModel $ingresosModel;
    public LecturasModel $lecturasModel;
    public MedicionModel $medicionModel;
    public ValorButtModel $valorButtModel;
    public MovimientosTarModel $movimientosTarModel;
    public EstacionesModel $estacionesModel;
    public VentasModel $ventasModel;
    public GasolinerasModel $gasolinerasModel;
    public TabulatorHistoryModel $tabulatorHistoryModel;
    public BallotModel $ballotModel;
    public VentasModel $ventas;
    public XmlVsVentasModel $xmlVsVentasModel;
    public ClientesModel $clientesModel;
    public TerminalInventoryModel $terminalInventoryModel;
    public StationTransferModel $stationTransferModel;
    public StockModel $stockModel;
    private ?array $terminalSettingsCache = null;
    private ?array $terminalValerasCache = null;


    /**
     * @param $twig
     */
    public function __construct($twig) {
        $this->twig                         = $twig;
        $this->route                        = 'views/operations/';
        $this->todayInt                     = (new DateTime())->diff(new DateTime('1900-01-01'))->days + 1;
        $this->tabulatorModel               = new TabulatorModel();
        $this->tabulatorDatailsModel        = new TabulatorDetailsModel();
        $this->islandModel                  = new IslasModel();
        $this->responsablesModel            = new ResponsablesModel();
        $this->assignacionesModel           = new AsignacionesModel();
        $this->cotizacionesModel            = new CotizacionesModel();
        $this->anticiposModel               = new AnticiposModel();
        $this->tabuladorRecolectasModel     = new TabuladorRecolectasModel();
        $this->tabuladorDenominacionesModel = new TabuladorDenominacionesModel();
        $this->despachosModel               = new DespachosModel();
        $this->ingresosModel                = new IngresosModel();
        $this->lecturasModel                = new LecturasModel();
        $this->medicionModel                = new MedicionModel();
        $this->valorButtModel               = new ValorButtModel();
        $this->movimientosTarModel          = new MovimientosTarModel();
        $this->estacionesModel              = new EstacionesModel();
        $this->ventasModel                  = new VentasModel();
        $this->gasolinerasModel             = new GasolinerasModel();
        $this->tabulatorHistoryModel        = new TabulatorHistoryModel();
        $this->ballotModel                  = new BallotModel();
        $this->ventas                       = new VentasModel;
        $this->xmlVsVentasModel             = new XmlVsVentasModel();
        $this->clientesModel                = new ClientesModel();
        $this->terminalInventoryModel       = new TerminalInventoryModel();
        $this->stationTransferModel          = new StationTransferModel();
        $this->stockModel                    = new StockModel();

    }

    private function syncTabulatorClosureFromControlGas(int $tabId) : array|false {
        $tabulator = $this->tabulatorModel->get_tabulator($tabId);
        if (!$tabulator) {
            return false;
        }

        if (intval($tabulator['Estatus']) === 2) {
            return $tabulator;
        }

        if (!empty($tabulator['station_server']) && !empty($tabulator['BaseDatos']) && !empty($tabulator['fechaTabularInt'])) {
            $this->tabulatorModel->check_tabulator_closure(
                $tabId,
                $tabulator['station_server'],
                $tabulator['BaseDatos'],
                intval($tabulator['fechaTabularInt']),
                intval($tabulator['Turno'])
            );
        } elseif (!empty($tabulator['DBString']) && $this->tabulatorModel->is_closed_controlgas($tabulator['Turno'], dateToInt($tabulator['FechaTabular']), $tabulator['DBString'])) {
            $this->tabulatorModel->close_tabulator($tabId);
        }

        return $this->tabulatorModel->get_tabulator($tabId) ?: $tabulator;
    }

    /**
     * Estación a la que está limitado el usuario (0 = puede ver todas).
     */
    private function user_station() : int {
        return intval($_SESSION['tg_user']['IdEstacion'] ?? 0);
    }

    /**
     * @return void
     */
    public function tabulator() : void {
        $stations = $this->gasolinerasModel->get_active_stations() ?: [];
        $userStation = $this->user_station();
        $stations = array_values(array_filter($stations, function ($station) use ($userStation) {
            return intval($station['cod']) !== 0 && ($userStation === 0 || intval($station['cod']) === $userStation);
        }));
        echo $this->twig->render($this->route . 'index.html', compact('stations'));
    }

    /**
     * Listado de tabuladores para DataTables en modo serverSide.
     * @return void
     * @throws Exception
     */
    function datatables_top_tabulators() : void {
        $columns = ['id', 'nombre', 'turno', 'subcorte', 'fecha', 'usuario', 'estatus', 'total'];
        $req = $_POST ?: $_GET;

        $filters = ['global' => $req['search']['value'] ?? ''];
        foreach ($columns as $i => $name) {
            $filters[$name] = $req['columns'][$i]['search']['value'] ?? '';
        }
        $orderIndex = intval($req['order'][0]['column'] ?? 0);
        $orderDir = ($req['order'][0]['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $length = intval($req['length'] ?? 100);
        if ($length === -1) { $length = 10000; } elseif ($length < 1) { $length = 100; }

        $result = $this->tabulatorModel->search_datatable(
            $this->user_station(),
            $filters,
            intval($req['start'] ?? 0),
            $length,
            $columns[$orderIndex] ?? 'id',
            $orderDir
        );

        $canDelete = authorized(30);
        $data = array_map(function ($tab) use ($canDelete) {
            $id = intval($tab['Id']);
            $actions = "
                <div class='dropdown'>
                    <button class='btn btn-primary btn-sm dropdown-toggle' type='button' data-bs-toggle='dropdown' aria-expanded='false'>Acciones</button>
                    <ul class='dropdown-menu'>
                        <li><a class='dropdown-item' href='/operations/tab_process/{$id}'>Procesar</a></li>
                        <li><a class='dropdown-item' href='/operations/consult/{$id}'>Consultar</a></li>";
            if ($canDelete) {
                $actions .= "
                        <li><hr class='dropdown-divider'></li>
                        <li><button type='button' class='dropdown-item text-danger delete-tabulator' data-id='{$id}'>Eliminar…</button></li>";
            }
            $actions .= "
                    </ul>
                </div>";
            $turno = (string)$tab['Turno'];
            return [
                'Id'       => $id,
                'Nombre'   => $tab['Nombre'],
                'Turno'    => substr($turno, 0, 1),
                'Subcorte' => substr($turno, 1, 1),
                'Fecha'    => $tab['FechaTabular'],
                'Usuario'  => $tab['Usuario'],
                'Estatus'  => $tab['Estatus'],
                'Total'    => $tab['Total'],
                'Acciones' => $actions,
            ];
        }, $result['rows']);

        json_output([
            'draw'            => intval($req['draw'] ?? 0),
            'recordsTotal'    => $result['total'],
            'recordsFiltered' => $result['filtered'],
            'data'            => $data,
        ]);
    }

    /**
     * @return void
     * @throws Exception
     */
    function createTabulatorForm() : void {
        $back = '/operations/tabulator';
        $codgas = intval($_POST['Estacion'] ?? 0);
        $fecha  = trim($_POST['FechaTabular'] ?? '');
        $turno  = intval($_POST['Turno'] ?? 0);

        if ($codgas <= 0 || $fecha === '' || $turno === 0) {
            setFlashMessage('error', 'Faltan datos para crear el tabulador. Elige la fecha, la estación y el turno.');
            redirect($back);
        }
        $date = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$date || $date->format('Y-m-d') !== $fecha) {
            setFlashMessage('error', 'La fecha del tabulador no es válida.');
            redirect($back);
        }
        if (!in_array($turno, [11, 21, 31, 41], true)) {
            setFlashMessage('error', 'El turno elegido no es válido.');
            redirect($back);
        }
        $userStation = $this->user_station();
        if ($userStation !== 0 && $codgas !== $userStation) {
            setFlashMessage('error', 'Solo puedes crear tabuladores para tu estación.');
            redirect($back);
        }
        if ($fecha === date('Y-m-d') && $turno === 41) {
            setFlashMessage('error', 'No es posible crear el tabulador del turno 4 de hoy: el turno aún no termina. Elige otro turno o cambia la fecha.');
            redirect($back);
        }

        $station = $this->estacionesModel->get_station($codgas);
        if (!$station) {
            setFlashMessage('error', 'La estación elegida no está dada de alta en el catálogo de estaciones. Avisa a sistemas.');
            redirect($back);
        }
        $exchange_now = $this->cotizacionesModel->get_last_exchange($codgas);
        if ($exchange_now === false) {
            setFlashMessage('error', 'No se encontró el tipo de cambio de la estación, por eso no se pudo crear el tabulador. Avisa a sistemas.');
            redirect($back);
        }

        $rs = $this->tabulatorModel->add($codgas, $fecha, $turno, $_SESSION['tg_user']['Usuario'], $exchange_now, intval($station['LimiteFajilla']), intval($station['LimiteRecolecta']));
        if ($rs === 0) {
            setFlashMessage('error', 'No fue posible crear el tabulador. Intenta de nuevo.');
            redirect($back);
        }

        $tabId = $this->tabulatorModel->find_id($codgas, $fecha, $turno);
        if ($rs === 2) {
            setFlashMessage('warning', 'Ese tabulador ya existía; te llevamos a él.');
        } else {
            setFlashMessage('success', 'Tabulador creado. Ya puedes capturar la información del turno.');
        }
        redirect($tabId ? '/operations/tab_process/' . $tabId : $back);
    }

    /**
     * @param $tabId
     * @return void
     * @throws Exception
     */
    function consult($tabId) : void {
        // Fajillas
        $tabulator = $this->tabulatorModel->get_tabulator($tabId);
        $wads      = $this->tabulatorDatailsModel->get_wads($tabId); // Para obtener las fajillas de un tabulador

        $contadorUSD = 0; // Inicializa el contador para USD en 0
        $contadorMXN = 0; // Inicializa el contador para MXN en 0

        if ($wads) {
            foreach ($wads as $elemento) {
                if ($elemento['Moneda'] === 'USD') {
                    $contadorUSD++;
                } elseif ($elemento['Moneda'] === 'MXN') {
                    $contadorMXN++;
                }
            }
        }
       

        echo $this->twig->render($this->route . 'consult.html', compact('wads', 'tabulator', 'contadorUSD', 'contadorMXN'));
    }

    /**
     * @param $tabId
     * @param bool $island
     * @return void
     * @throws Exception
     */
    function tab_process(int $tabId, $island = false) : void {
        ini_set('memory_limit', '256M');
        ini_set('max_execution_time', 300);
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])){ // Si el método de envío es GET
            try {
                $blocked_tab = 0;
                if ($_SESSION['tg_user']['Id'] == "6177" || $_SESSION['tg_user']['Id'] == "6296") {
                    $blocked_tab = 0;
                }
                $tabulator = $this->syncTabulatorClosureFromControlGas($tabId);
                if (!$tabulator) {
                    throw new Exception('No existe un tabulador que coincida con este folio.');
                }
                $tab_data  = $this->despachosModel->get_tab_process_data($tabulator['CodigoEstacion'], dateToInt($tabulator['FechaTabular']), $tabulator['Turno'], $tabulator['Islands'], $tabId);
                $all_islands = $tab_data['saldos'];
                $samplings   = $tab_data['samplings'];
                $islands     = $tab_data['islands'];

                // Calcular totales desde los datos por isla — el SP ya no golpea el servidor remoto
                $tabulator['total_ingresado'] = round(array_sum(array_column($all_islands ?: [], 'TotalVentasReportadas')), 2);
                $tabulator['total_ventas']    = round(array_sum(array_column($all_islands ?: [], 'TotalVentas')), 2);
                $tabulator['saldo']           = round($tabulator['total_ventas'] - $tabulator['total_ingresado'], 2);
                $tabulator['TotalProductos']  = round($all_islands ? ($all_islands[0]['TotalProductos'] ?? 0) : 0, 2);

                // ANAPRA: los nombres de las islas no siguen el orden de sus IDs.
                if ((int) $tabulator['CodigoEstacion'] === 17 && $all_islands) {
                    usort($all_islands, static function ($a, $b) {
                        return strnatcasecmp(trim($a['Isla']), trim($b['Isla']));
                    });
                }

                $responsables = $this->responsablesModel->get_responsables_by_station($tabulator['CodigoEstacion']);
                $assignments  = $this->assignacionesModel->get_assignations_by_tabulator($tabulator['CodigoEstacion'], $tabulator['FechaTabular'], $tabulator['Turno']);
                echo $this->twig->render($this->route . 'tab_process.html', compact('tabulator', 'islands', 'responsables', 'assignments', 'samplings', 'island', 'all_islands', 'blocked_tab'));
            } catch (\Throwable $th) {
                setFlashMessage('error', $th->getMessage()); // Mostramos un mensaje de error
                redirect(); // Redireccionamos a la misma página
            }
        } else { // Si el método de envío es POST
            $tabulator = $this->syncTabulatorClosureFromControlGas($tabId);
            $action = $_POST['action'] ?? '';
            if ($tabulator && intval($tabulator['Estatus']) === 2 && $action !== 'assignation') {
                $message = 'El tabulador fue cerrado en ControlGas. No es posible ingresar más registros.';
                $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
                if ($isAjax) {
                    json_output(['result' => 0, 'success' => false, 'message' => $message]);
                }
                setFlashMessage('warning', $message);
                redirect("/operations/tab_process/$tabId");
            }
            switch ($_POST['action']) { // Dependiendo de la acción que se haya enviado
                case 'assignation': // Si la acción es asignación
                    if ($this->assignacionesModel->assignation($tabId, $_POST['CodigoEstacion'], $_POST['FechaTabular'], $_POST['Turno'], $_POST['island'], $_POST['responsable_id'])) { // Si logramos crear la asignación
                        setFlashMessage('success','Asignación creada correctamente'); // Mostramos un mensaje de éxito
                    } else { // Si no logramos crear la asignación
                        setFlashMessage('error','La asignación no es posible debido a que actualmente tiene personal asignado a esta isla. Elimine la asignación existente antes de proceder a generar una nueva.'); // Mostramos un mensaje de error
                    }
                    redirect(); // Redireccionamos a la misma página
                    break;

                case 'addWad': // Si la acción es agregar fajilla
                    $Total = floatval($_POST['Total']);
                    $params = [
                        'Id'             => $tabId, // TabuladorEncabezadoId
                        'Isla'           => intval($_POST['island_id']), // IslaId
                        'CodigoValor'    => ($_POST['currency'] == 'MXN') ? 6 : ($_POST['currency'] == 'USD' ? 5 : ($_POST['currency'] == 'MRL' ? 192 : 0 )), // 5 para MXN, 6 para USD
                        'Cantidad'       => floatval($_POST['amount']),
                        'Monto'          => floatval($_POST['amount']), // Monto de la fajilla
                        'Moneda'         => $_POST['currency'], // Moneda de la fajilla
                        'TipoCambio'     => floatval($_POST['exchange_now']), // Tipo de cambio al momento de generar la fajilla
                        'Valor'          => (in_array($_POST['currency'], ['MXN', 'MRL'])) ? floatval($_POST['amount']) : ($_POST['currency'] == 'USD' ? floatval($_POST['amount'] * $_POST['exchange_now']) : 0.00), // El mismo que el monto si la moneda es MXN. Si es USD, entonces monto * tipo de cambio
                        'Usuario'        => $_SESSION['tg_user']['Usuario'], // El nombre de usuario de la persona que genera la fajilla
                        'Turno'          => $_POST['Turno'], // El código el turno (11,21,31,41)
                        'CodigoEstacion' => $_POST['CodigoEstacion'] // El Id de la estación donde se realiza la fajilla
                    ];

                    if ($this->tabulatorDatailsModel->add($params)) { // Agregamos la fajilla
                        $totalMXN = $this->tabulatorDatailsModel->getPendingWads($tabId, 'MXN');
                        $totalUSD = $this->tabulatorDatailsModel->getPendingWads($tabId, 'USD');

                        // Vamos a agregar una respuesta donde se envie la isla, y el resultado
                        $json = [
                            'island' => $_POST['island_id'],
                            'result' => 1,
                            'message' => 'Fajilla agregada correctamente',
                            'totalMXN' => (isset($totalMXN['TotalMonto']) ? floatval($totalMXN['TotalMonto']) : 0.00),
                            'totalUSD' => (isset($totalUSD['TotalMonto']) ? floatval($totalUSD['TotalMonto']) : 0.00),
                            'totalTab' => floatval(($Total + $params['Valor'])),
                            'TotalPending' => (floatval($_POST['TotalPending']) + $params['Valor']),
                            'pending' => $this->tabulatorDatailsModel->get_pending_by_currency($tabId)
                        ];
                        json_output($json);
                    } else {
                        $json = [
                            'island' => $_POST['island_id'],
                            'result' => 0,
                            'message' => 'No fue posible agregar la fajilla'
                        ];
                        json_output($json);
                    }
                    break;

                case 'addDeposit': // Si la acción es agregar depósito
                    $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
                    $total = $this->tabulatorDatailsModel->getPendingWads($tabId, $_POST['currency']);

                    // Verificamos si existe un depósito pendiente de cerrar o mas bien activo
                    if ($total == 1) {
                        if ($isAjax) {
                            json_output(['result' => 0, 'message' => 'Actualmente existe un deposito pendiente de cerrar']);
                        }
                        setFlashMessage('warning', 'Actualmente existe un depósito pendiente de cerrar');
                        redirect();
                    }

                    // Verificamos si existen fajillas pendientes en el tabulador
                    if ($total == 0) {
                        if ($isAjax) {
                            json_output(['result' => 0, 'message' => 'No existen fajillas pendientes en el tabulador']);
                        }
                        setFlashMessage('error', 'No existen fajillas pendientes en el tabulador');
                        redirect();
                    }

                    // Ahora vamos a crear el depósito
                    // Primero setamos los parámetros de la tabla
                    $params = [
                        'IdRecolecta'   => intval($total['consecutive']),
                        'IdTabulador'   => $tabId,
                        'Descripcion'   => "Depósito #{$total['consecutive']}",
                        'Total'         => $total['TotalValor'],
                        'CodigoValor'   => ($_POST['currency'] == 'MXN') ? 6 : ($_POST['currency'] == 'USD' ? 5 : 0),
                    ];
                    if (!$this->tabuladorRecolectasModel->add($params)) {
                        if ($isAjax) {
                            json_output(['result' => 0, 'message' => 'No fue posible realizar el deposito']);
                        }
                        setFlashMessage('error', 'No fue posible realizar el depósito');
                        redirect();
                    }

                    // Si todo sale bien, generamos un mensaje flash de éxito y redireccionamos a la misma página
                    setFlashMessage('success', 'El depósito se abrió correctamente');
                    redirect();
                    break;

                default: // Si la acción no es ninguna de las anteriores
                    if (preg_match('/POST/i',$_SERVER['REQUEST_METHOD'])){
                        echo '<pre>';
                        var_dump($_POST);
                        die();
                    }
                    break;
            }
        }
    }

    function addWadSales ($tabId) {
        $params = [
            'Id'             => $tabId, // TabuladorEncabezadoId
            'Isla'           => intval($_POST['island_id']), // IslaId
            'CodigoValor'    => ($_POST['currency'] == 'MXN') ? 6 : ($_POST['currency'] == 'USD' ? 5 : ($_POST['currency'] == 'MRL' ? 192 : 0 )), // 5 para MXN, 6 para USD
            'Cantidad'       => floatval($_POST['amount']),
            'Monto'          => floatval($_POST['amount']), // Monto de la fajilla
            'Moneda'         => $_POST['currency'], // Moneda de la fajilla
            'TipoCambio'     => floatval($_POST['exchange_now']), // Tipo de cambio al momento de generar la fajilla
            'Valor'          => (in_array($_POST['currency'], ['MXN', 'MRL'])) ? floatval($_POST['amount']) : ($_POST['currency'] == 'USD' ? floatval($_POST['amount'] * $_POST['exchange_now']) : 0.00), // El mismo que el monto si la moneda es MXN. Si es USD, entonces monto * tipo de cambio
            'Usuario'        => $_SESSION['tg_user']['Usuario'], // El nombre de usuario de la persona que genera la fajilla
            'Turno'          => $_POST['Turno'], // El código el turno (11,21,31,41)
            'CodigoEstacion' => $_POST['CodigoEstacion'] // El Id de la estación donde se realiza la fajilla
        ];

        if ($this->tabulatorDatailsModel->add($params)) { // Agregamos la fajilla
            // Vamos a agregar un flash message de éxito
            setFlashMessage('success','Fajilla agregada correctamente');
            redirect('/operations/tab_process/' . $tabId . '/' . $_POST['island_id']);
        }

        echo '<pre>';
        var_dump("No fue posible agregar fajilla");
        die();
    }

    function addWadSales2($tabId, $island) {
        
        if (isset($_POST['responsable_id'])) {
            // Vamos a asignar responsable a la isla
            $this->assignacionesModel->assignation($_POST['tabId'], $_POST['CodigoEstacion'], $_POST['FechaTabular'], $_POST['Turno'], $_POST['codisl'], $_POST['responsable_id']);
        }

        // Primero verificamos si la isla tiene responsables asignados
        if (!$this->assignacionesModel->get_assignation_by_island($_POST['CodigoEstacion'], $_POST['FechaTabular'], $_POST['Turno'], $island)) {
            json_output(['result' => 0, 'message' => 'No hay responsables asignados a la isla']);
        }

        // Seteamos las variables
        $codigoValor = ($_POST['currency'] == 'MXN') ? 6 : ($_POST['currency'] == 'USD' ? 5 : ($_POST['currency'] == 'MRL' ? 192 : 0 ));
        $valor = (in_array($_POST['currency'], ['MXN', 'MRL'])) ? floatval($_POST['amount']) : ($_POST['currency'] == 'USD' ? floatval($_POST['amount'] * $_POST['exchange_now']) : 0.00); // El mismo que el monto si la moneda es MXN. Si es USD, entonces monto * tipo de cambio
        $efectivo = ((in_array($codigoValor, [6, 192])) ? 1 : 0);
        $params = [
            intval($tabId), intval($island), intval($codigoValor), floatval($_POST['amount']), floatval($_POST['amount']),
            $_POST['currency'], floatval($_POST['exchange_now']), floatval($valor), $_SESSION['tg_user']['Usuario'], intval($efectivo),
            intval($_POST['FechaTabular']), $_POST['DBString'], intval($_POST['Turno']), intval($_SESSION['tg_user']['Id']), dateToInt($_POST['FechaTabular'])
        ];

        if ($this->tabulatorDatailsModel->insertIntoTabuladorDetalle2($params)) {
            json_output(['result' => 1, 'message' => 'Fajilla agregada correctamente']);
        } else {
            json_output(['result' => 0, 'message' => 'No fue posible agregar la fajilla']);
        }
    }

    function get_sales_in_isle($isle, $tabId, $turno, $fechatabular, $codigoestacion, $limiteFajilla, $islands) {
        $totals = $this->tabulatorModel->get_totals_comparison($tabId, $codigoestacion, dateToInt($fechatabular), $turno, $islands);

        $salesDetail = $this->tabulatorModel->get_sales_tab_detail(
            intval($tabId),
            intval($codigoestacion),
            dateToInt($fechatabular),
            intval($turno),
            strval($isle)
        ) ?: [];

        $summary = [
            'Isla' => 'Isla ' . $isle,
            'TotalVentasReportadas' => 0,
            'TotalVentas' => 0,
            'Diferencia' => 0
        ];
        $valores = [];
        $readings = [];

        foreach ($salesDetail as $row) {
            switch ($row['TipoRegistro']) {
                case 'SUMMARY':
                    $summary = [
                        'Isla' => $row['Isla'],
                        'TotalVentasReportadas' => floatval($row['TotalVentasReportadas']),
                        'TotalVentas' => floatval($row['TotalVentas']),
                        'Diferencia' => floatval($row['Diferencia'])
                    ];
                    break;

                case 'PAYMENT':
                    $valores[] = [
                        'ValorDescripcion' => $row['ValorDescripcion'],
                        'Total' => floatval($row['Total']),
                        'codisl' => $row['codisl'],
                        'Isla' => $row['Isla']
                    ];
                    break;

                case 'READING':
                    $readings[] = [
                        'nrobom' => $row['nrobom'],
                        'Producto' => $row['Producto'],
                        'initialElectronicReading' => floatval($row['initialElectronicReading']),
                        'finalElectronicReading' => floatval($row['finalElectronicReading']),
                        'finalAmount' => floatval($row['finalAmount'])
                    ];
                    break;
            }
        }

        $ventas = "";
        $islandName = $summary['Isla'];

        $ventas .= "<h5 class=\"card-title\">Ventas totales - {$islandName}</h5>";
        $ventas .= "<table class=\"table table-sm table-striped table-hover table-values\" style=\"font-size: x-small\">";
        $ventas .= "<thead><tr><th>BOMBA</th><th>PRODUCTO</th><th>INICIAL</th><th>FINAL</th><th>VENDIDO</th><th>IMPORTE</th></tr></thead><tbody>";
        $total_sales = 0;
        foreach ($readings as $row) {
            $total_sales = ($total_sales + $row['finalAmount']);
            $ventas .= "<tr>
                        <td class=\"text-nowrap\">{$row['nrobom']}</td>
                        <td class=\"text-nowrap\">{$row['Producto']}</td>
                        <td class=\"text-nowrap\">". number_format($row['initialElectronicReading'], 3, '.', ',')."</td>
                        <td class=\"text-nowrap\">". number_format(($row['initialElectronicReading'] + $row['finalElectronicReading']), 3, '.', ',') ."</td>
                        <td class=\"text-nowrap\">". number_format($row['finalElectronicReading'], 3, '.',',')."</td>
                        <td class=\"text-nowrap\">$ " . number_format($row['finalAmount'], 2) . "</td>
                    </tr>";
        }
        $ventas .= "</tbody><tfoot><tr><th colspan=\"5\" class=\"text-end\">TOTAL</th><th class=\"text-nowrap\">$ ". number_format($total_sales, 2, '.', ',')."</th></tr></tfoot></table>";

        $total_amounts = floatval($summary['TotalVentasReportadas']);
        $sales = "<h5 class=\"card-title\">Formas de pago - {$islandName}</h5><table class=\"table table-sm table-striped table-hover table-payments table1\" style=\"font-size: x-small\"><thead><tr><th>FORMA PAGO</th><th>MONTO</th></tr></thead><tbody>";
        foreach ($valores as $row) {
            $description = $row['ValorDescripcion'] ?: 'Sin descripcion';
            $sales .= "<tr><td class=\"text-nowrap\">{$description}</td><td class=\"text-nowrap\">$ " . number_format($row['Total'], 2) . "</td></tr>";
        }
        $diff = floatval($summary['Diferencia']);

        $sales .= "</tbody>";
        $sales .= "<tfoot
                        <tr>
                            <td class=\"text-end\">TOTAL</td>
                            <td class=\"text-nowrap\">$ ". number_format($total_amounts, 2) ."</td>
                        </tr>
                        <tr>
                            <th class=\"text-end\">Dif. Contado x Acreditar</th>
                            <th class=\"text-nowrap diff ". ($diff != 0 ? 'text-danger' : '' ) ."\">$ ". number_format($diff, 2, '.', ',') ."</th>
                        </tr>
                    </tfoot></table>";

        $totalVentas = floatval($totals['total_ventas'] ?? 0);
        $totalIngresado = floatval($totals['total_ingresado'] ?? 0);
        $calculo = number_format(($totalVentas - $totalIngresado), 2, '.', ',');
        $diff_tab_span = "Diferencia: $" . $calculo;
        json_output([
            'sales' => $sales,
            'ventas' => $ventas,
            'diff_tab_span' => $diff_tab_span,
            'difference' => $diff,
            'limiteFajilla' => $limiteFajilla,
            'island' => $isle,
            'total_amounts' => $total_amounts,
            'total_sales' => $total_sales
        ]);
    }

    function sales_tab() : void {

        $tabId          = $_GET['tabId'];
        $status         = $_GET['estatus'];
        $codigoestacion = $_GET['codigoestacion'];
        $fechatabular   = $_GET['fechatabular'];
        $turno          = $_GET['turno'];
        $islands        = $_GET['islands'];
        $LimiteFajilla  = $_GET['LimiteFajilla'];
        $Total          = $_GET['Total'];
        $exchange_now   = $_GET['exchange_now'];
        $TotalPending   = $_GET['TotalPending'];
        $DBString       = $_GET['DBString'];

        $salesDetail = $this->tabulatorModel->get_sales_tab_detail(
            intval($tabId),
            intval($codigoestacion),
            dateToInt($fechatabular),
            intval($turno),
            $islands
        ) ?: [];

        $salesSummary = [];
        $valoresPorIsla = [];
        $lecturasPorIsla = [];

        foreach ($salesDetail as $row) {
            switch ($row['TipoRegistro']) {
                case 'SUMMARY':
                    $salesSummary[] = [
                        'codisl' => $row['codisl'],
                        'Isla' => $row['Isla'],
                        'TotalVentasReportadas' => $row['TotalVentasReportadas'],
                        'TotalVentas' => $row['TotalVentas'],
                        'Diferencia' => $row['Diferencia'],
                    ];
                    break;

                case 'PAYMENT':
                    $valoresPorIsla[$row['codisl']][] = [
                        'ValorDescripcion' => $row['ValorDescripcion'],
                        'Total' => $row['Total'],
                        'codisl' => $row['codisl'],
                        'Isla' => $row['Isla'],
                    ];
                    break;

                case 'READING':
                    $lecturasPorIsla[$row['codisl']][] = [
                        'nrobom' => $row['nrobom'],
                        'Producto' => $row['Producto'],
                        'codprd' => $row['codprd'],
                        'initialElectronicReading' => $row['initialElectronicReading'],
                        'amount' => $row['amount'],
                        'finalElectronicReading' => $row['finalElectronicReading'],
                        'finalAmount' => $row['finalAmount'],
                        'difference' => $row['difference'],
                        'amountDifference' => $row['amountDifference'],
                        'codisl' => $row['codisl'],
                        'Isla' => $row['Isla'],
                    ];
                    break;
            }
        }

        $json = [
            'html'  => $this->twig->render($this->route . 'salesTab.html', compact('tabId', 'codigoestacion', 'status', 'fechatabular', 'salesSummary', 'valoresPorIsla', 'lecturasPorIsla', 'LimiteFajilla', 'Total', 'turno', 'exchange_now', 'TotalPending', 'DBString', 'islands'))
        ];
       
        json_output($json);

    }

    /**
     * @param $tabId
     * @return void
     * @throws Exception
     */
    function tab_check_status(int $tabId) : void {
        header('Content-Type: application/json');
        try {
            $tabulator = $this->tabulatorModel->get_tabulator($tabId);
            if ($tabulator) {
                $this->tabulatorModel->check_tabulator_closure(
                    $tabId,
                    $tabulator['station_server'],
                    $tabulator['BaseDatos'],
                    $tabulator['fechaTabularInt'],
                    $tabulator['Turno']
                );
            }
            echo json_encode(['ok' => true]);
        } catch (\Throwable $th) {
            echo json_encode(['ok' => false, 'error' => $th->getMessage()]);
        }
    }

    function tab_delete($tabId) : void {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            json_output(['result' => 0, 'message' => 'Método no permitido.']);
        }
        if (!authorized(30)) {
            http_response_code(403);
            json_output(['result' => 0, 'message' => 'No tienes permiso para eliminar tabuladores.']);
        }
        $tabulator = $this->tabulatorModel->get_tabulator(intval($tabId));
        if (!$tabulator) {
            json_output(['result' => 0, 'message' => 'El tabulador no existe o ya fue eliminado.']);
        }
        $userStation = $this->user_station();
        if ($userStation !== 0 && intval($tabulator['CodigoEstacion']) !== $userStation) {
            http_response_code(403);
            json_output(['result' => 0, 'message' => 'Solo puedes eliminar tabuladores de tu estación.']);
        }
        if ($this->assignacionesModel->get_assignations_by_tabulator($tabulator['CodigoEstacion'], $tabulator['FechaTabular'], $tabulator['Turno'])) {
            json_output(['result' => 0, 'message' => 'No se puede eliminar: el tabulador tiene personal asignado a las islas. Elimina primero las asignaciones.']);
        }
        if ($this->tabulatorDatailsModel->get_wads(intval($tabId))) {
            json_output(['result' => 0, 'message' => 'No se puede eliminar: el tabulador tiene fajillas. Elimina primero las fajillas.']);
        }
        if ($this->deleteTabulator(intval($tabId))) {
            json_output(['result' => 1, 'message' => "Tabulador #" . intval($tabId) . " eliminado."]);
        }
        json_output(['result' => 0, 'message' => 'No se pudo eliminar el tabulador. Intenta de nuevo.']);
    }

    /**
     * @param $tabId
     * @return bool
     * @throws Exception
     */
    private function deleteTabulator($tabId) : bool {
        return $this->tabulatorModel->delete_tabulator($tabId);
    }

    /**
     * @param $Gasolinera
     * @param $Fecha
     * @param $Turno
     * @param $Isla
     * @param $Responsable
     * @param $IdTabulador
     * @return void
     * @throws Exception
     */
    function delete_assignment($Gasolinera, $Fecha, $Turno, $Isla, $Responsable, $IdTabulador) : void {
        // Primero verificamos si el responsable tiene fajillas a su nombre
        if ($this->tabulatorDatailsModel->get_wads_by_responsable($Responsable, $IdTabulador)) {
            setFlashMessage('error','No se puede eliminar la asignación porque el responsable tiene fajillas a su nombre. Elimine las fajillas primero');
            redirect();
        }
        // Si el responsable no tiene fajillas a su nombre, entonces eliminamos la asignación
        if ($this->assignacionesModel->delete_assignment($Gasolinera,$Fecha,$Turno,$Isla)) {
            setFlashMessage('success','Asignación eliminada correctamente');
        } else {
            setFlashMessage('error','No se pudo eliminar la asignación');
        }
        redirect();
    }

    /**
     * @return void
     * @throws Exception
     */
    function wads() : void {
        $tabulator = $this->tabulatorModel->get_tabulator($_GET['tabId']); // Para obtener los datos del tabulador
        // $wads = $this->tabulatorDatailsModel->get_wads($_GET['tabId']); // Para obtener las fajillas de un tabulador
        $islands = $this->islandModel->get_wads_islands($_GET['tabId']); // Para obtener las islas de una estación

        $island = $_GET['island'] ?? false;

        $exchange_now = $tabulator['TipoCambio']; // Para obtener el tipo de cambio más reciente
        // Estas lineas son para obtener las fajillas pendientes de depositar
        // Acumulado MXN incluye la morralla (igual que getPendingWads('MXN') tras agregar/eliminar)
        $totalMXN = floatval($tabulator['TotalPendingMXN']) + floatval($tabulator['TotalPendingMRL']);
        $totalUSD = ($tabulator['TotalPendingUSD'] / $exchange_now);

        $json = [
            'html'  => $this->twig->render($this->route . 'wadsTab.html', compact('tabulator', 'islands', 'exchange_now', 'island', 'totalMXN', 'totalUSD'))
        ];

        json_output($json);
    }

    function wads_tab_data() : void {
        $tabId = $_GET['tabId'];
        $rows = $this->tabulatorDatailsModel->get_wads_tab_data($tabId) ?: [];
        $wads = [];
        $summary = [];
        $sec = 1;

        foreach ($rows as $row) {
            if ($row['TipoRegistro'] === 'DETAIL') {
                $actions = "
                    <div class='dropdown'>
                        <button class='btn btn-primary btn-sm dropdown-toggle' type='button' data-bs-toggle='dropdown' aria-expanded='false'> Acciones</button>
                        <ul class='dropdown-menu' data-container='body'>";

                if (intval($row['IdRecolecta']) > 0) {
                    $actions .= '
                        <li><a class="dropdown-item" href="javascript:void(0);" onclick="toastr.warning(\'Esta fajilla ya fue depositada. No puede editar informacion\', \'Atencion\', { timeOut: 2000 });">Editar</a></li>
                        <li><a class="dropdown-item" href="javascript:void(0);" onclick="toastr.warning(\'Esta fajilla ya fue depositada. No puede eliminarla\', \'Atencion\', { timeOut: 2000 });">Eliminar</a></li>
                    ';
                } else {
                    $actions .= '
                        <li><a class="dropdown-item" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#editWadModal" data-tabId="'. $tabId .'" data-secuencial="'. $row['Secuencial'] .'">Editar</a></li>
                        <li><a class="dropdown-item" href="javascript:void(0);" onclick="confirmDelete(\'' .$row['Id'] . '\' , \'' . $row['Secuencial'] . '\')">Eliminar</a></li>
                    ';
                }

                $actions .= "    </ul>
                    </div>
                ";

                $wads[] = [
                    'SEC'         => $sec++,
                    'RESPONSABLE' => $row['Responsable'],
                    'ISLA'        => $row['Isla'],
                    'MONEDA'      => ($row['Moneda'] == 'MRL' ? 'MORRALLA' : $row['Moneda']),
                    'MONTO'       => $row['Monto'],
                    'CAMBIO'      => $row['TipoCambio'],
                    'TOTAL'       => $row['Valor'],
                    'ESTATUS'     => (intval($row['IdRecolecta']) > 0 ? '<span class="badge bg-success">Depositada (#'. $row['IdRecolecta'] .')</span>' : '<span class="badge bg-warning text-dark">Pendiente de depósito</span>' ),
                    'HORA'        => $row['Hora'],
                    'ACCIONES'    => $actions
                ];
            }

            if ($row['TipoRegistro'] === 'SUMMARY') {
                $summary[] = [
                    'ISLA' => $row['Isla'],
                    'FAJILLAS' => $row['hits'],
                    'Monto_MXN' => $row['Monto_MXN'],
                    'Monto_USD' => $row['Monto_USD'],
                    'Monto_MRL' => $row['Monto_MRL'],
                ];
            }
        }

        json_output([
            'wads' => $wads,
            'summary' => $summary,
        ]);
    }

    function datatables_wads_tab() : void {
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])) {
            $tabId = $_GET['tabId'];
            $wads = $this->tabulatorDatailsModel->get_wads($_GET['tabId']); // Para obtener las fajillas de un tabulador
            $data = [];
            if ($wads) {
                foreach ($wads as $key => $wad) {
                    $actions = "
                        <div class='dropdown'>
                            <button class='btn btn-primary btn-sm dropdown-toggle' type='button' data-bs-toggle='dropdown' aria-expanded='false'> Acciones</button>
                            <ul class='dropdown-menu' data-container='body'>";
                    if ($wad['IdRecolecta'] > 0) {
                        $actions .= '
                            <li><a class="dropdown-item" href="javascript:void(0);" onclick="toastr.warning(\'Esta fajilla ya fue depositada. No puede editar información\', \'¡Atención!\', { timeOut: 2000 });">Editar</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0);" onclick="toastr.warning(\'Esta fajilla ya fue depositada. No puede eliminarla\', \'¡Atención!\', { timeOut: 2000 });">Eliminar</a></li>
                        ';
                    } else {
                        $actions .= '
                            <li><a class="dropdown-item" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#editWadModal" data-tabId="'. $tabId .'" data-secuencial="'. $wad['Secuencial'] .'">Editar</a></li>
                            <li><a class="dropdown-item" href="javascript:void(0);" onclick="confirmDelete(\'' .$wad['Id'] . '\' , \'' . $wad['Secuencial'] . '\')">Eliminar</a></li>
                        ';
                    }
                    $actions .= "        </ul>
                        </div>
                    ";


                    $data[] = [
                        'SEC'         => $key + 1,
                        'RESPONSABLE' => $wad['Responsable'],
                        'ISLA'        => $wad['Isla'],
                        'MONEDA'      => ($wad['Moneda'] == 'MRL' ? 'MORRALLA' : $wad['Moneda']),
                        'MONTO'       => $wad['Monto'],
                        'CAMBIO'      => $wad['TipoCambio'],
                        'TOTAL'       => $wad['Valor'],
                        'ESTATUS'     => ($wad['IdRecolecta'] > 0 ? '<span class="badge bg-success">Deposito #'. $wad['IdRecolecta'] .'</span>' : '<span class="badge bg-warning">Pendiente</span>' ),
                        'HORA'        => $wad['Hora'],
                        'ACCIONES'    => $actions
                    ];
                }
            }
            json_output(array("data" => $data));
        }
    }

    function wads_table_total() {
        $data = [];

        if ($islands_wads = $this->tabulatorDatailsModel->get_wads_by_island($_GET['tabId'])) {
            foreach ($islands_wads as $island) {
                $data[] = [
                    'ISLA' => $island['den'],
                    'FAJILLAS' => $island['hits'],
                    'Monto_MXN' => $island['Monto_MXN'],
                    'Monto_USD' => $island['Monto_USD'],
                    'Monto_MRL' => $island['Monto_MRL'],
                ];
            }
        }
        json_output(array("data" => $data));
    }

    /**
     * @return void
     * @throws Exception
     */
    function finish() : void {
        $Estatus          = $_GET['estatus'];
        $TotalProductos   = $_GET['TotalProductos'];
        $Total            = $_GET['Total'];
        $Id               = $_GET['tabId'];
        $Turno            = $_GET['turno'];
        $FechaTabular     = $_GET['fechatabular'];
        $DBString         = $_GET['DBString'];
        $valores          = $this->movimientosTarModel->get_total_by_tabulator(dateToInt($_GET['fechatabular']), $_GET['codigoestacion'], $_GET['turno'], $_GET['tabId']);
        $dolares_quemados = $this->movimientosTarModel->get_total_dolares_by_tab($_GET['codigoestacion'], dateToInt($_GET['fechatabular']), $_GET['turno']);
        $totals_sales     = $this->despachosModel->get_turn_sales($_GET['codigoestacion'], dateToInt($_GET['fechatabular']), $_GET['turno']);

        $json = [
            'html'  => $this->twig->render($this->route . 'finishTab.html', compact( 'dolares_quemados', 'totals_sales', 'valores', 'Estatus', 'TotalProductos', 'Total', 'Id', 'Turno', 'FechaTabular', 'DBString'))
        ];

        json_output($json);
    }

    /**
     * @return void
     * @throws Exception
     */
    function deposit() : void {
        $tabulator = $this->tabulatorModel->get_tabulator($_GET['tabId']); // Para obtener los datos del tabulador

        // Estas lineas son para obtener las fajillas pendientes de depositar
        $totalMXN = $this->tabulatorDatailsModel->getPendingWads($_GET['tabId'], 'MXN');
        $totalUSD = $this->tabulatorDatailsModel->getPendingWads($_GET['tabId'], 'USD');

        // Vamos a extraer el total depositado por tabulador actual y por moneda
        $totalDepositedMXN = $tabulator['TotalDenominaciones'];

        $totalDepositedUSD = $this->tabuladorRecolectasModel->get_total_by_tab($_GET['tabId'], 'USD');

        $exchange_now = $tabulator['TipoCambio']; // Para obtener el tipo de cambio más reciente

        $collects = $this->tabuladorRecolectasModel->get_tabulator_collects($_GET['tabId']) ?: []; // Para obtener los depósitos de un tabulador

        // Depósito abierto (Estatus = 1), si existe
        $deposit_open = $this->tabuladorRecolectasModel->get_collect($_GET['tabId']);

        $json = [
            'html'  => $this->twig->render($this->route . 'deposit.html', compact('tabulator', 'deposit_open', 'totalMXN', 'totalUSD', 'collects', 'exchange_now', 'totalDepositedMXN', 'totalDepositedUSD'))
        ];

        json_output($json);
    }

    /**
     * @param $tabId
     * @param $secuencial
     * @return void
     * @throws Exception
     */
    function add_deposit_ajax() : void {
        if (!preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            json_output(['result' => 0, 'message' => 'Metodo no permitido']);
        }

        $tabId = intval($_POST['tabId']);
        $currency = $_POST['currency'] ?? '';

        if (!in_array($currency, ['MXN', 'USD'], true)) {
            json_output(['result' => 0, 'message' => 'Selecciona la moneda del depósito.']);
        }

        $tabulator = $this->tabulatorModel->get_tabulator($tabId);
        if (!$tabulator || intval($tabulator['Estatus']) === 2) {
            json_output(['result' => 0, 'message' => 'El tabulador está cerrado; ya no se pueden abrir depósitos.']);
        }

        if ($this->tabuladorRecolectasModel->get_collect($tabId)) {
            json_output(['result' => 0, 'message' => 'Ya hay un depósito abierto. Registra sus denominaciones o cancélalo antes de abrir otro.']);
        }

        $total = $this->tabulatorDatailsModel->getPendingWads($tabId, $currency);

        if (!$total) {
            $name = $currency === 'USD' ? 'dólares' : 'pesos';
            json_output(['result' => 0, 'message' => "No hay fajillas en {$name} pendientes de depositar."]);
        }

        $params = [
            'IdRecolecta' => intval($total['consecutive']),
            'IdTabulador' => $tabId,
            'Descripcion' => "Deposito #{$total['consecutive']}",
            'Total' => $total['TotalValor'],
            'CodigoValor' => ($currency == 'MXN') ? 6 : ($currency == 'USD' ? 5 : 0),
        ];

        if (!$this->tabuladorRecolectasModel->add($params)) {
            json_output(['result' => 0, 'message' => 'No fue posible realizar el deposito']);
        }

        json_output(['result' => 1, 'message' => 'Depósito abierto. Captura las denominaciones para registrarlo.']);
    }

    function delete_wad($tabId, $secuencial, $codgas) : void {
        $isAjax = isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';

        $wad = $this->tabulatorDatailsModel->get_wad($tabId, $secuencial);
        if ($this->tabulatorDatailsModel->delete_wad($tabId, $secuencial)) {
            // Ahora vamos a ver is existe un registro en Anticipos con el secuencial de la fajilla que se acaba de eliminar
            if ($wad['secuencialAnticipo']) {
                // Si existe, entonces eliminamos el registro de Anticipos
                $this->anticiposModel->deleteAnticipo($codgas, dateToInt($wad['Fecha']), $wad['Turno'], $wad["IdIsla"], $wad['secuencialAnticipo'], $wad['Valor']);
            }
            if ($isAjax) {
                $totalMXN = $this->tabulatorDatailsModel->getPendingWads($tabId, 'MXN');
                $totalUSD = $this->tabulatorDatailsModel->getPendingWads($tabId, 'USD');
                json_output([
                    'result' => 1,
                    'message' => 'Fajilla eliminada correctamente',
                    'island' => $wad['IdIsla'],
                    'totalMXN' => (isset($totalMXN['TotalMonto']) ? floatval($totalMXN['TotalMonto']) : 0.00),
                    'totalUSD' => (isset($totalUSD['TotalMonto']) ? floatval($totalUSD['TotalMonto']) : 0.00),
                    'totalPendingMXN' => (isset($totalMXN['TotalValor']) ? floatval($totalMXN['TotalValor']) : 0.00),
                    'totalPendingUSD' => (isset($totalUSD['TotalValor']) ? floatval($totalUSD['TotalValor']) : 0.00),
                    'pending' => $this->tabulatorDatailsModel->get_pending_by_currency($tabId)
                ]);
            }
            setFlashMessage('success','Fajilla eliminada correctamente');
        } else {
            if ($isAjax) {
                json_output(['result' => 0, 'message' => 'No se pudo eliminar la fajilla']);
            }
            setFlashMessage('error','No se pudo eliminar la fajilla');
        }
        redirect();
    }

    /**
     * @param $tabId
     * @param $secuencial
     * @return void
     * @throws Exception
     */
    function editWadModal($tabId, $secuencial) : void {
        $tabulator = $this->tabulatorModel->get_tabulator($tabId); // Para obtener los datos del tabulador
        $wad = $this->tabulatorDatailsModel->get_wad($tabId, $secuencial); // Para obtener la fajilla solicitada
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])){
            $islands = $this->islandModel->get_isles_by_station($tabulator['CodigoEstacion']); // Para obtener las islas de una estación

            $modal = [
                "title"    => "Editar fajilla",
                "size"     => "modal-sm",
                "position" => "modal-dialog-centered",
                "content"  => $this->twig->render($this->route . 'modals/editWadModal.html', compact('tabulator', 'wad', 'islands'))
            ];
            json_output($modal);
        } else {
            // Creamos un nuevo registro en TabuladorDetalle con los datos de la fajilla editada
            $newAmount = $_POST['amount'];
            $newValor = ($wad['Moneda'] === 'USD') ? ($newAmount * $wad['TipoCambio']) : $newAmount ;

            // Primero, editamos el WAD
            $this->tabulatorDatailsModel->edit($newAmount, $_POST['island_id'], $newValor, $tabId, $secuencial);

            // Luego, editamos el Anticipo de la estacion
            if ($wad['secuencialAnticipo']) {
                // Si existe, entonces eliminamos el registro de Anticipos
                $this->anticiposModel->editAnticipo($tabulator['CodigoEstacion'], dateToInt($wad['Fecha']), $wad['Turno'], $wad["IdIsla"], $wad['secuencialAnticipo'], $wad['Valor'], $newAmount, $_POST['island_id']);
            }

            // Primero vamos a calcular la diferencia entre el valor anterior y el nuevo valor
            $this->tabulatorModel->updateTabuladorTotal(['Monto' => ($newAmount - $wad['Monto']), 'Id' => $tabId]);

            setFlashMessage('success','Fajilla editada correctamente');
            redirect("/operations/tab_process/$tabId");
        }
    }

    /**
     * @return void
     * @throws Exception
     */
    function save_denominations_form() : void {
        $tabId = intval($_POST['IdTabulador'] ?? 0);
        $tabulator = $this->tabulatorModel->get_tabulator($tabId);
        $deposit = $this->tabuladorRecolectasModel->get_collect($tabId);

        if (!$tabulator || !$deposit) {
            json_output(['result' => 0, 'message' => 'No hay un depósito abierto en este tabulador. Recarga la pestaña.']);
        }

        // El depósito debe cuadrar con las fajillas pendientes al momento de guardar (en centavos)
        $isMXN = ($deposit['CodigoValor'] == 6);
        $pending = $this->tabulatorDatailsModel->getPendingWads($tabId, $isMXN ? 'MXN' : 'USD');
        $expectedCents = $pending ? intval(round(floatval($isMXN ? $pending['TotalValor'] : $pending['TotalMonto']) * 100)) : 0;
        $countedCents = $this->tabuladorDenominacionesModel->count_total_cents($_POST, $deposit['CodigoValor']);

        if ($countedCents !== $expectedCents) {
            $symbol = $isMXN ? '$' : 'US$';
            json_output([
                'result'  => 0,
                'message' => 'El conteo no cuadra con las fajillas pendientes: contado ' . $symbol . number_format($countedCents / 100, 2)
                    . ', esperado ' . $symbol . number_format($expectedCents / 100, 2)
                    . '. Si se agregaron o eliminaron fajillas, recarga la pestaña.'
            ]);
        }

        $sql = $this->tabuladorDenominacionesModel->sql;
        try {
            $sql->beginTransaction();

            if (!$this->tabuladorDenominacionesModel->add($_POST, $deposit, $tabulator['TipoCambio'])) {
                throw new Exception('No se guardaron las denominaciones');
            }
            // Marcar las fajillas usadas en este depósito
            if (!$this->tabulatorDatailsModel->close_wads($deposit['IdRecolecta'], $tabId, $deposit['CodigoValor'])) {
                throw new Exception('No se cerraron las fajillas');
            }
            if (!$this->tabuladorRecolectasModel->close_collect($tabId, $deposit['IdRecolecta'])) {
                throw new Exception('No se cerró el depósito');
            }

            $sql->commit();
        } catch (Throwable $e) {
            $sql->rollBack();
            error_log('save_denominations_form: ' . $e->getMessage());
            json_output(['result' => 0, 'message' => 'No se pudo registrar el depósito; no se guardó ningún cambio. Intenta de nuevo.']);
        }

        json_output(['result' => 1, 'message' => 'Depósito registrado correctamente.']);
    }

    /**
     * Cancela (elimina) el depósito abierto. Solo por POST/AJAX.
     * @return void
     * @throws Exception
     */
    function cancel_collect($IdTabulator, $IdRecolecta) : void {
        if (!preg_match('/POST/i', $_SERVER['REQUEST_METHOD'])) {
            json_output(['result' => 0, 'message' => 'Método no permitido']);
        }

        $tabulator = $this->tabulatorModel->get_tabulator(intval($IdTabulator));
        if (!$tabulator || intval($tabulator['Estatus']) === 2) {
            json_output(['result' => 0, 'message' => 'El tabulador está cerrado; no se puede cancelar el depósito.']);
        }

        $open = $this->tabuladorRecolectasModel->get_collect(intval($IdTabulator));
        if (!$open || intval($open['IdRecolecta']) !== intval($IdRecolecta)) {
            json_output(['result' => 0, 'message' => 'Ese depósito ya no está abierto. Recarga la pestaña.']);
        }

        if ($this->tabuladorRecolectasModel->cancel_collect(intval($IdTabulator), intval($IdRecolecta))) {
            json_output(['result' => 1, 'message' => 'Depósito cancelado. Las fajillas siguen pendientes de depositar.']);
        }
        json_output(['result' => 0, 'message' => 'No se pudo cancelar el depósito.']);
    }

    /**
     * @return void
     * @throws Exception
     */
     public function save_reading() : never {
        $tabulator = $this->tabulatorModel->get_tabulator($_POST['tabId']);
        $CodigoEstacion         = $tabulator['CodigoEstacion'];
        $Fecha                  = date('Ymd');
        $LecturaInicialMecanica = $_POST['LecturaInicialMecanica'];

        // Primero verificamos si existe algun registro de esta isla en la tabla de Lecturas
        if ($id = $this->lecturasModel->exists($CodigoEstacion, $Fecha)) {
            // Si existe, entonces vamos a actualizar el registro
            if ($this->lecturasModel->update($id, $_POST)) {
                json_output(1);
            } else {
                json_output(0);
            }
        } else {
            // Si no existe, entonces vamos a crear el registro
            if ($this->lecturasModel->add($tabulator)) {
                json_output(1);
            } else {
                json_output(0);
            }
        }
        exit();
    }

    /**
     * @param $CodigoEstacion
     * @param $FechaTabular
     * @param $Turno
     * @param $Id
     * @return void
     * @throws Exception
     */
    function readings_table($CodigoEstacion, $FechaTabular, $Turno, $Id, $Estatus) : void {
        $data = [];

        // Obtenemos las lecturas del tabulador actual y poblamos la tabla de lecturas
        if ($readings = $this->lecturasModel->get_readings_by_tabulator($CodigoEstacion, str_replace('-', '', $FechaTabular), $Turno, $Id, $FechaTabular)) {
            $data = array_map(function ($reading) {
                return [
                    'CODISLA'       => $reading['CodIsla'],
                    'ISLA'          => $reading['Isla'],
                    'BOMBA'         => $reading['Bomba'],
                    'PRODUCTO'      => trim($reading['Producto']),
                    'CODPRODUCTO'   => trim($reading['CodProducto']),
                    'L_INI_ELECT'   => $reading['LecturaInicialElectronica'],
                    'L_FIN_ELECT'   => $reading['LecturaFinalElectronica'],
                    'LTS_VEN_ELECT' => ($reading['LecturaFinalElectronica'] - $reading['LecturaInicialElectronica']),
                    'L_INI_MEC'     => $reading['LecturaInicialMecanica'],
                    'L_FIN_MEC'     => $reading['LecturaFinalMecanica'],
                    'LTS_VEN_MEC'   => ($reading['LecturaFinalMecanica'] - $reading['LecturaInicialMecanica']),
                    'DIF_LITROS'    => ($reading['LecturaFinalElectronica'] - $reading['LecturaFinalMecanica']),
                    'tabId'         => $reading['Tabulador'],
                ];
            }, $readings);
        }
        json_output(array("data" => $data));
    }

    /**
     * @param $CodigoEstacion
     * @param $turno
     * @return void
     * @throws Exception
     */
    function dispatches_table($CodigoEstacion, $turno, $FechaTabulador) : void {
        $data = [];
        if ($dispatches = $this->despachosModel->sp_obtener_despachos_para_marcar($CodigoEstacion, dateToInt($FechaTabulador), $turno)) {

            $data = array_map(function ($dp) {
                if ($dp['Valor'] == '') {
                    $dp['Valor'] = $dp['trxcod'];
                }
                if ($dp['tar'] != 0) {
                    $dp['Valor'] .= '<br><span class="badge bg-warning-dark">Tarjeta</span> ';
                }

                return [
                    'CHECK'    => $dp['Despacho'],
                    'DESPACHO' => $dp['Despacho'],
                    'FECHA'    => $dp['Fecha'],
                    'CLIENTE'  => $dp['Cliente'],
                    'PRODUCTO' => $dp['Producto'],
                    'LITROS'   => $dp['Volumen'],
                    'MONTO'    => $dp['Monto'],
                    'ISLA'     => '<p class="text-nowrap border-light">'. $dp['Isla'] .'</p>',
                    'BOMBA'    => $dp['Bomba'],
                    'FACTURA'  => $dp['nrofac'],
                    'VALOR'    => (is_null($dp['Valor']) ? 'Contado' : $dp['Valor'] ),
                    'ACCIONES' => (is_null($dp['Valor']) ? '' : ( $dp['Valor'] == '<span class="badge bg-success">Dolares</span>' ? '' : ( $dp['tiptrn'] != "51" ? '<a href="javascript:void(0);" onClick="dismark_dispatch('. $dp['codgas'] . ',' . $dp['Despacho'] .')" class="text-primary"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-edit-2 align-middle"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg></a>' : '' ) ) ),
                    'trxmsg'   => '<p class="text-danger text-center">'. $dp['trxmsg'] .'</p>'
                ];
            }, $dispatches);
        }
        json_output(array("data" => $data));
    }

    /**
     * @throws Exception
     */
    function dismark_dispatch($codest, $nrotrn) : void {

        // Luego obtenemos los datos de la "Fajilla"
        $wad = $this->tabulatorDatailsModel->get_wad_by_dispatch($codest, $nrotrn);

        // Primero eliminamos el despacho de la tabla TabuladorDetalle
        $this->tabulatorDatailsModel->dismark_dispatch($codest, $nrotrn);

        // Luego vamos a actualizar la tabla de despachos de la estacion y de corporativo
        $this->despachosModel->dismark_dispatch_station($codest, $nrotrn);
        $this->despachosModel->dismark_dispatch_central($codest, $nrotrn);

        // Luego vamos a eliminar los registros de la tabla Anticipos de la estacion y de la base de datos central
        // (si no se encontró la fajilla, no hay Anticipo asociado que eliminar)
        if ($wad !== false) {
            $this->anticiposModel->dismark_dispatch_station($codest,
                $wad['secuencialAnticipo']);
            $this->anticiposModel->dismark_dispatch_central($codest,
                $wad['secuencialAnticipo']);
        }

        // Luego vamos a eliminar los registros de la tabla de movimientos de tarjetas de la estacion y de la base de datos central
        $this->movimientosTarModel->dismark_dispatch_station($codest, $nrotrn);
        $this->movimientosTarModel->dismark_dispatch_central($codest, $nrotrn);

        // Vamos a retornar 1 para indicar que todo salió bien
        json_output(1);

    }

    /**
     * @param $CodigoEstacion
     * @param $FechaTabular
     * @param $Turno
     * @return array
     * @throws Exception
     */
     public function get_readings_by_tab($CodigoEstacion, $FechaTabular, $Turno){
        $shifts = [11, 21, 31, 41];
        $index = array_search($Turno, $shifts);

        $previous_shift = $shifts[($index + count($shifts) - 1) % count($shifts)];

        if ($previous_shift == 41) {
            $previous_date = date('Ymd', strtotime('-1 day', strtotime($FechaTabular)));
        } else {
            $previous_date = $FechaTabular;
        }

        $previous_readings = $this->medicionModel->get_measurements_by_tabulator($CodigoEstacion, $previous_date, $previous_shift);
        $actual_readings = $this->medicionModel->get_measurements_by_tabulator($CodigoEstacion, str_replace('-', '', $FechaTabular), $Turno);

        foreach ($actual_readings as $key => $lectura) {
            $actual_readings[$key]['LecturaInicialElectronica'] = $previous_readings[$key]['LecturaFinalElectronica'];
        }

        return $actual_readings;
    }

    function getInitialReadings($CodigoEstacion, $FechaTabular, $Turno) {
        $shifts = [11, 21, 31, 41];
        $index = array_search($Turno, $shifts);

        $previous_shift = $shifts[($index + count($shifts) - 1) % count($shifts)];

        if ($previous_shift == 41) {
            $previous_date = date('Ymd', strtotime('-1 day', strtotime($FechaTabular)));
        } else {
            $previous_date = $FechaTabular;
        }
        return $this->medicionModel->getInitialReadings($CodigoEstacion, $previous_date, $previous_shift);
    }

    /**
     * @param $CodigoEstacion
     * @param $FechaTabular
     * @param $Turno
     * @param $isla
     * @return array|false
     * @throws Exception
     */
    function getInitialReadingsByIsland($CodigoEstacion, $FechaTabular, $Turno, $isla) {
        $shifts = [11, 21, 31, 41];
        $index = array_search($Turno, $shifts);

        $previous_shift = $shifts[($index + count($shifts) - 1) % count($shifts)];

        if ($previous_shift == 41) {
            $previous_date = date('Ymd', strtotime('-1 day', strtotime($FechaTabular)));
        } else {
            $previous_date = $FechaTabular;
        }
        return $this->medicionModel->getInitialReadingsByIsland($CodigoEstacion, $previous_date, $previous_shift, $isla);
    }

    /**
     * @param $CodigoEstacion
     * @param $FechaTabular
     * @param $Turno
     * @param $isla
     * @return array|false
     * @throws Exception
     */
    function getInitialReadingsByIslands($CodigoEstacion, $FechaTabular, $Turno, $Islands) {
        $shifts = [11, 21, 31, 41];
        $index = array_search($Turno, $shifts);

        $previous_shift = $shifts[($index + count($shifts) - 1) % count($shifts)];

        if ($previous_shift == 41) {
            $previous_date = ($FechaTabular - 1);
        } else {
            $previous_date = $FechaTabular;
        }
        return $this->medicionModel->getInitialReadingsByIslands($CodigoEstacion, $previous_date, $previous_shift, $Islands);
    }

    function getInitialReadingsByIslands2($CodigoEstacion, $FechaTabular, $Turno, $Islands) {
        $shifts = [11, 21, 31, 41];
        $index = array_search($Turno, $shifts);

        $previous_shift = $shifts[($index + count($shifts) - 1) % count($shifts)];

        if ($previous_shift == 41) {
            $previous_date = ($FechaTabular - 1);
        } else {
            $previous_date = $FechaTabular;
        }
        return $this->medicionModel->getInitialReadingsByIslands2($CodigoEstacion, $previous_date, $previous_shift, $Islands);
    }

    function get_totals_tab($tabId, $codgas, $fecha, $turno, $islands) {
        $shifts = [11, 21, 31, 41];
        $index = array_search($turno, $shifts);

        $previous_shift = $shifts[($index + count($shifts) - 1) % count($shifts)];

        if ($previous_shift == 41) {
            $previous_date = ($fecha - 1);
        } else {
            $previous_date = $fecha;
        }

        return $this->tabulatorModel->get_totals_tab($tabId, $codgas, $fecha, $turno, $islands, $previous_date, $previous_shift);
    }

    /**
     * Un corte es válido para marcar despachos si su fecha es la fecha actual,
     * o si se trata del turno 4 (41) del día anterior, ya que ese turno cruza
     * la medianoche y sigue operando dentro del día en curso.
     * @param string $fechaTabular
     * @param $turno
     * @return bool
     */
    private function is_valid_dispatch_date(string $fechaTabular, $turno) : bool {
        $fechaTabularInt = dateToInt($fechaTabular);
        if ($fechaTabularInt === dateToInt(date('Y-m-d'))) {
            return true;
        }
        $ayerInt = dateToInt(date('Y-m-d', strtotime('-1 day')));
        return $fechaTabularInt === $ayerInt && intval($turno) === 41;
    }

    /**
     * @param $tabId
     * @return void
     * @throws Exception
     */
    function markDispatchesModal($tabId) : void {
        $tabular = $this->tabulatorModel->get_tabulator($tabId);
        $can_mark_dispatches = $this->is_valid_dispatch_date($tabular['FechaTabular'], $tabular['Turno']);
        $modal = [
            "title"    => "Marcación de despachos",
            "size"     => "modal-sm",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/markDispatchesModal.html', compact('tabular', 'can_mark_dispatches'))
        ];
        json_output($modal);
    }



    function history($tabId) : void {
        $tabular = $this->tabulatorModel->get_tabulator($tabId);
        $history = $this->tabulatorHistoryModel->get_by_tabulator($tabId);
//        echo '<pre>';
//        foreach ($history as $key => $value) {
//            var_dump(substr($value['DatosAnteriores'], 0, 50));
//        }
//        die();

        echo $this->twig->render($this->route . 'history.html', compact('tabular', 'history'));
    }

    /**
     * @param $tabId
     * @return void
     * @throws Exception
     */
    function creditModal($tabId) : void {
        $tabular = $this->tabulatorModel->get_tabulator($tabId);
        $turnos = [
            '11' => ['hratrn_init' => '0000', 'hratrn_final' => '0600'],
            '21' => ['hratrn_init' => '0600', 'hratrn_final' => '1400'],
            '31' => ['hratrn_init' => '1400', 'hratrn_final' => '2200'],
            '41' => ['hratrn_init' => '2200', 'hratrn_final' => '0000'],
        ];

        $dispatches = $this->despachosModel->get_credit_dispatches_tabular(dateToInt($tabular['FechaTabular']), $turnos[$tabular['Turno']]['hratrn_init'], $turnos[$tabular['Turno']]['hratrn_final'], $tabular['CodigoEstacion']);

        $modal = [
            "title"    => "Despachos de crédito",
            "size"     => "modal-xl",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/creditModal.html', compact('dispatches'))
        ];
        json_output($modal);
    }

    /**
     * @param $tabId
     * @return void
     * @throws Exception
     */
    function debitModal($tabId) : void {
        $tabular = $this->tabulatorModel->get_tabulator($tabId);
        $turnos = [
            '11' => ['hratrn_init' => '0000', 'hratrn_final' => '0600'],
            '21' => ['hratrn_init' => '0600', 'hratrn_final' => '1400'],
            '31' => ['hratrn_init' => '1400', 'hratrn_final' => '2200'],
            '41' => ['hratrn_init' => '2200', 'hratrn_final' => '0000'],
        ];

        $dispatches = $this->despachosModel->get_debit_dispatches_tabular(dateToInt($tabular['FechaTabular']), $turnos[$tabular['Turno']]['hratrn_init'], $turnos[$tabular['Turno']]['hratrn_final'], $tabular['CodigoEstacion']);

        $modal = [
            "title"    => "Despachos de débito",
            "size"     => "modal-xl",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/debitModal.html', compact('dispatches'))
        ];
        json_output($modal);
    }

    /**
     * @return void
     * @throws Exception
     */
    function markDispatchesForm() : void {
        // Primero verificamos si nos enviaron despachos:
        if (!isset($_POST['dispatches']) OR empty($_POST['dispatches']) OR !isset($_POST['tabularId']) OR empty($_POST['tabularId'])) {
            setFlashMessage('error','No se recibieron despachos. Por favor, selecciona al menos un despacho de la tabla.');
            redirect();
        }

        // Obtenemos la informacion del tabular
        $tabular = $this->tabulatorModel->get_tabulator($_POST['tabularId']);

        // No se permite marcar despachos si la fecha del corte no es la fecha actual,
        // salvo que sea el turno 4 (41) del día anterior (turno nocturno).
        if (!$this->is_valid_dispatch_date($tabular['FechaTabular'], $tabular['Turno'])) {
            setFlashMessage('error', 'No es posible marcar despachos de un corte con fecha distinta a la actual.');
            redirect("/operations/tab_process/{$_POST['tabularId']}");
        }

        // Obtenemos la información del valor butt
        $CodigoValor = $this->valorButtModel->getRow($_POST['CodigoValor']);

        // Vamos a guardar cada uno de los despachos como si fuera una fajilla
        foreach ($_POST['dispatches'] as $dispatch) {
            // Primero obtenemos la información del despacho que vamos a guardar
            $dispatchRow = $this->despachosModel->get_dispatch($tabular['CodigoEstacion'], $dispatch);
            // Vamos a obtener al responsable asignado a ese despacho
            if ($responsable = $this->assignacionesModel->get_assignation_by_island($tabular['CodigoEstacion'], $tabular['FechaTabular'], $tabular['Turno'], $dispatchRow['codisl'])) {
                // Luego agregamos el despacho como si fuera una fajilla a la tabla de TabuladorDetalle
                // Luego actualizamos la tabla de despachos de la estación

                // Esta función agrega un registro en [TG].[dbo].[TabuladorDetalle] y actualiza la tabla de despachos de la estación
                if ($this->despachosModel->sp_marcar_despacho_onegoal($tabular, $dispatchRow, $CodigoValor, $_POST['CodigoTar'], $_POST['CodigoRut'])) {
                    // Ahora vamos a actualizar la tabla de anticipos
                    if ($this->anticiposModel->sp_actualizar_tabulador_y_anticipos($tabular, $dispatchRow, $CodigoValor, $responsable[0]['Responsable'])) {
                        // Ahora insertamos en la tabla de MovimientosTar
                        $this->movimientosTarModel->add(dateToInt($tabular['FechaTabular']), $tabular['CodigoEstacion'], $CodigoValor["ValorButt_Id"], $dispatch, $dispatchRow['tar'], '001', $_POST['CodigoRut'], $_POST['CodigoRut'], $dispatchRow['mto'], $dispatchRow['nrotur'], $CodigoValor["ValorButt_Num"], $dispatchRow['codisl'], $_POST['CodigoTar']);
                    } else {
                        setFlashMessage('error','No se pudo marcar el despacho '. $dispatch .' en Anticipos.');
                    }
                } else {
                    setFlashMessage('error','No se pudo marcar el despacho '. $dispatch .' en OneGoal.');
                }
            } else {
                $isle = $this->islandModel->get_isle($tabular['CodigoEstacion'], $dispatchRow['codisl']);
                setFlashMessage('error','No existe registro del responsable de la '. $isle['Isla'] .'. Asigne un responsable antes de marcar un despacho '. $dispatch .'.');
            }
        }
        redirect("/operations/tab_process/{$_POST['tabularId']}");
    }

    /**
     * @return void
     * @throws Exception
     */
    function delete_deposit() : void {
        $IdTabulador = $_POST['IdTabulador'];
        $IdRecolecta = $_POST['IdRecolecta'];
        if ($this->tabuladorRecolectasModel->sp_eliminar_deposito($IdRecolecta, $IdTabulador)) {
            json_output(1);
        } else {
            json_output(0);
        }
    }

    /**
     * @return void
     * @throws Exception
     */
    function compare_total_vs_denominations() : void {
        if (preg_match('/POST/i',$_SERVER['REQUEST_METHOD'])){
            $tabId = $_POST['tabId'];
            if ($tabulator = $this->tabulatorModel->get_tabulator($tabId)) {
                $total = floatval($tabulator['Total']);
                // Ahora obtendremos el total de las denominaciones del tabulador
                $denominations = $this->tabuladorDenominacionesModel->getTotalByTabular($tabId);
                if ($total == floatval($denominations)) {
                    $response = array('success' => true, 'message' => 'La suma de las fajillas ($'. number_format($total, 2).') coincide con las denominaciones($'. number_format($denominations, 2).').');
                } else {
                    $response = array('success' => false, 'message' => 'La suma de las fajillas ($'. number_format($total, 2).') no coincide con las denominaciones ($'. number_format($denominations, 2).').');
                }
            } else {
                $response = array('success' => false, 'message' => 'No existe un tabulador que coincida con este folio.');
            }
            json_output($response);
        }
    }

    /**
     * @return void
     * @throws Exception
     */
    function check_pending_deposits() : void {
        if (preg_match('/POST/i',$_SERVER['REQUEST_METHOD'])){
            $tabId = $_POST['tabId'];
            if ($this->tabuladorRecolectasModel->get_active_collect($tabId)) {
                $response = array('success' => false, 'message' => 'Tiene depósitos pendientes por realizar');
            } else {
                $response = array('success' => true, 'message' => 'No existen depósitos pendientes');
            }
            json_output($response);
        }
    }

    function close_tabulator() : void {
        if ($this->tabulatorModel->close_tabulator($_POST['tabId'])) {
           json_output(array(
               'success' => true,
               'message' => 'Tabulador cerrado correctamente'
           ));
        } else {
            json_output(array(
                'success' => false,
                'message' => 'No se pudo cerrar el tabulador'
            ));
        }
    }

    /**
     * @param $tabId
     * @return void
     * @throws Exception
     */
    function download_format($tabId) : void {
        $tabulator = $this->tabulatorModel->get_tabulator($tabId);
        $station = $this->estacionesModel->get_station($tabulator['CodigoEstacion']);
        $samplings = $this->despachosModel->get_jarreos($tabulator['CodigoEstacion'], dateToInt($tabulator['FechaTabular']), $tabulator['Turno']);

        $pdf = new PDF_Code128();
        // Establecer el tamaño de la página en milimetros (Ancho x Alto)
        $pdf->AddPage('P');
        // Recuadro de la fotografia
        $pdf->Image($_SERVER['DOCUMENT_ROOT']. '/_assets/images/Plantilla.png', 0, 0, 210, 297);

        $pdf->Image($_SERVER['DOCUMENT_ROOT']. '/_assets/images/logos/logo_TotalGas_hor_azul.png', 5, 5, 60, 18);

        $pdf->SetFont('Arial','B',22);
        $pdf->SetTextColor(255,255,255);
        $pdf->Cell(65.5,10,'', 0, 0, 'C');
        $pdf->Cell(125.5,10,'FORMATO DE AUTOJARREO', 0, 1, 'C');
        $pdf->SetFont('Arial','',10);
        $pdf->Cell(183,5,'', 0, 1, 'R');
        $pdf->Cell((117 + 65.5),5,'Fecha: ' . date('Y-m-d'), 0, 1, 'R');
        $pdf->Cell(183,5,mb_convert_encoding('Número de estación: ' . $station['Estacion'], 'ISO-8859-1'), 0, 1, 'R');
        $pdf->Cell(183,5,mb_convert_encoding('Nombre de estación: ' . $station['Nombre'], 'ISO-8859-1'), 0, 1, 'R');

        $pdf->Ln(7);

        $pdf->SetFont('Arial','B',10);
        $pdf->SetTextColor(0,0,0);
        $pdf->Cell(38,7,'', 0, 0, 'R');$pdf->Cell(38,7,'', 0, 0, 'R'); $pdf->Cell(114,7,'LITROS', 1, 1, 'C');
        $pdf->Cell(38,7,mb_convert_encoding('POSICIÓN', 'ISO-8859-1'), 1, 0, 'C');$pdf->Cell(38,7,mb_convert_encoding('No DESPACHO', 'ISO-8859-1'), 1, 0, 'C'); $pdf->Cell(38,7,mb_convert_encoding('MÁXIMA', 'ISO-8859-1'), 1, 0, 'C'); $pdf->Cell(38,7,mb_convert_encoding('SUPER', 'ISO-8859-1'), 1, 0, 'C');$pdf->Cell(38,7,mb_convert_encoding('DIESEL', 'ISO-8859-1'), 1, 1, 'C');

        if ($samplings) {
            for ($i = 0; $i < 15; $i++) {
                if (isset($samplings[$i])) {
                    $pdf->Cell(38, 7, $samplings[$i]['Bomba'], 1,0,'C'); $pdf->Cell(38, 7, $samplings[$i]['Transaccion'], 1,0,'C'); $pdf->Cell(38, 7, $samplings[$i]['Transaccion'], 1,0,'C'); $pdf->Cell(38, 7, $samplings[$i]['Transaccion'], 1,0,'C'); $pdf->Cell(38, 7, $samplings[$i]['Transaccion'], 1,1,'C');
                } else {
                    $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,1,'C');
                }
            }
        } else {
            for ($i = 0; $i < 15; $i++) {
                $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,0,'C'); $pdf->Cell(38, 7, '---', 1,1,'C');
            }
    }

        $pdf->Ln(2);
        $pdf->Cell(76,7,mb_convert_encoding('TOTAL LITROS', 'ISO-8859-1'), 1, 0, 'C'); $pdf->Cell(38,7,'', 1, 0, 'C'); $pdf->Cell(38,7,'', 1, 0, 'C');$pdf->Cell(38,7,'', 1, 1, 'C');
        $pdf->Cell(76,7,mb_convert_encoding('PRECIO UNITARIO', 'ISO-8859-1'), 1, 0, 'C'); $pdf->Cell(38,7,'', 1, 0, 'C'); $pdf->Cell(38,7,'', 1, 0, 'C');$pdf->Cell(38,7,'', 1, 1, 'C');
        $pdf->Cell(76,7,mb_convert_encoding('IMPORTE TOTAL', 'ISO-8859-1'), 1, 0, 'C'); $pdf->Cell(38,7,'', 1, 0, 'C'); $pdf->Cell(38,7,'', 1, 0, 'C');$pdf->Cell(38,7,'', 1, 1, 'C');

        $pdf->Ln(4);
        $pdf->Cell(191,7,mb_convert_encoding('BREVE DESCRIPCIÓN: ', 'ISO-8859-1'), 'LTR', 1, 'L');
        $pdf->Cell(191,18,'', 'LBR', 1, 'L');

        $pdf->Ln(4);
        $pdf->Cell(85.5,15,'', 'B', 0, 'L'); $pdf->Cell(20,15,'', 0, 0, 'L'); $pdf->Cell(85.5,15,'', 'B', 1, 'L');
        $pdf->Cell(85.5,15,mb_convert_encoding(strtoupper($_SESSION['tg_user']['Nombre']), 'ISO-8859-1'), 'B', 0, 'C'); $pdf->Cell(20,15,'', 'B', 0, 'L'); $pdf->Cell(85.5,15,'PERSONAL AUTORIZADO', 'B', 1, 'C');

        $pdf->Ln(10);
        $pdf->SetFont('Arial','I',8);
        $pdf->MultiCell(191,3,mb_convert_encoding('El autojarreo es un procedimiento seguro y controlado que se realiza bajo estrictas normas de seguridad y calidad. Es importante recordar que el autojarreo incorrecto puede causar daños a la infraestructura de la gasolinera y al medio ambiente. Si detectas alguna irregularidad durante el autojarreo, por favor repórtalo inmediatamente a tu supervisor. TotalGas se reserva el derecho de tomar las medidas disciplinarias y/o legales que considere oportunas contra cualquier empleado que realice un autojarreo para beneficio propio, con fines de lucro o por negligencia.', 'ISO-8859-1'), 0, 'C');
        $pdf->Output();
    }

    /**
     * @return void
     * @throws Exception
     */
    function sales() : void {
        $today_sales = $this->despachosModel->get_today_sales($this->todayInt);
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])){
            $from_date = isset($_GET['from']) ? $_GET['from'] : date('Y-m-d');
            $until_date = isset($_GET['until']) ? $_GET['until'] : date('Y-m-d');
            echo $this->twig->render($this->route . 'sales.html', compact('today_sales', 'from_date', 'until_date'));
        } else {
            $from        = dateToInt($_POST['from']);
            $until       = dateToInt($_POST['until']);
            $from_date   = $_POST['from'];
            $until_date  = $_POST['until'];
            echo $this->twig->render($this->route . 'sales.html', compact('today_sales', 'from', 'until', 'from_date', 'until_date'));
        }
    }

    function sales_day_turn(){
        echo $this->twig->render($this->route . 'reports/sales_day_turn.html');

    }

    public function cash_sales(): void {
        if (!authorized(37)) {
            http_response_code(403);
            echo 'No tienes permiso para acceder a esta sección';
            return;
        }

        $stations = array_values(array_filter(
            $this->gasolinerasModel->get_active_stations() ?: [],
            static fn(array $station): bool => (int)$station['cod'] > 0
        ));
        foreach ($stations as &$station) {
            $station['label'] = trim(preg_replace('/^\s*\d+\s*/u', '', (string)$station['abr']) ?? (string)$station['abr']);
        }
        unset($station);
        $year = (string)($_GET['year'] ?? date('Y'));
        if (!preg_match('/^\d{4}$/', $year) || (int)$year < 2000 || (int)$year > 2100) {
            $year = date('Y');
        }
        $month = filter_var($_GET['month'] ?? date('n'), FILTER_VALIDATE_INT);
        if ($month === false || $month < 1 || $month > 12) {
            $month = (int)date('n');
        }
        $consulted = ($_GET['consultar'] ?? '') === '1';

        $selectedStation = filter_var($_GET['codgas'] ?? '0', FILTER_VALIDATE_INT);
        $stationCodes = array_map(static fn(array $station): int => (int)$station['cod'], $stations);
        if ($selectedStation === false || ($selectedStation !== 0 && !in_array($selectedStation, $stationCodes, true))) {
            $selectedStation = 0;
        }

        $monthNames = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        $monthName = $monthNames[$month];
        $monthStart = DateTimeImmutable::createFromFormat('!Y-n-j', $year . '-' . $month . '-1');
        $monthEnd = $monthStart->modify('last day of this month');
        $dayCount = (int)$monthEnd->format('j');
        $cashConcepts = [
            ['code' => -1128, 'label' => 'Dólares'],
            ['code' => 6, 'label' => 'Efectivo'],
            ['code' => 192, 'label' => 'Morralla'],
        ];
        $groupLabels = ['Dólares', 'Efectivo', 'Morralla', 'Total combinado'];
        $daily = [];
        $weekTables = [];
        $chartLabels = [];
        $weekdayLabels = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
        $weekdayNames = [1 => 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
        $weekdayGroupTotals = array_fill(0, 4, array_fill(0, 7, 0.0));
        $turnTotals = array_fill(0, 4, array_fill(1, 4, 0.0));
        $groupMonthTotals = array_fill(0, 4, 0.0);
        $peakDays = array_fill(0, 4, null);
        $chartGroupValues = array_fill(0, 4, []);
        $statsCards = [];

        if ($consulted) {
            $rows = $this->ingresosModel->get_cash_cuts_by_day_turn(
                dateToInt($monthStart->format('Y-m-d')),
                dateToInt($monthEnd->format('Y-m-d')),
                $selectedStation !== 0 ? $selectedStation : null
            );
            foreach ($rows as $row) {
                $date = intToDate((int)$row['fecha']);
                $code = (int)$row['codval'];
                $turn = (int)$row['turno'];
                if ($turn >= 1 && $turn <= 4 && in_array($code, [-1128, 6, 192], true)) {
                    $daily[$date][$code][$turn] = ($daily[$date][$code][$turn] ?? 0.0) + (float)$row['monto'];
                }
            }

            for ($day = $monthStart; $day <= $monthEnd; $day = $day->modify('+1 day')) {
                $date = $day->format('Y-m-d');
                $weekdayNumber = (int)$day->format('N');
                $groupTurns = array_fill(0, 4, array_fill(1, 4, 0.0));
                foreach ($cashConcepts as $conceptIndex => $concept) {
                    for ($turn = 1; $turn <= 4; $turn++) {
                        $groupTurns[$conceptIndex][$turn] = (float)($daily[$date][$concept['code']][$turn] ?? 0.0);
                        $groupTurns[3][$turn] += $groupTurns[$conceptIndex][$turn];
                    }
                }
                $groupRows = [];
                $dayTotal = 0.0;
                foreach ($groupTurns as $groupIndex => $amountsByTurn) {
                    $amounts = array_values($amountsByTurn);
                    $subtotal = array_sum($amounts);
                    $groupRows[] = ['amounts' => $amounts, 'subtotal' => $subtotal];
                    $groupMonthTotals[$groupIndex] += $subtotal;
                    $weekdayGroupTotals[$groupIndex][$weekdayNumber - 1] += $subtotal;
                    foreach ($amountsByTurn as $turn => $amount) {
                        $turnTotals[$groupIndex][$turn] += $amount;
                    }
                    $chartGroupValues[$groupIndex][] = $subtotal;
                    if ($subtotal > 0 && ($peakDays[$groupIndex] === null || $subtotal > $peakDays[$groupIndex]['amount'])) {
                        $peakDays[$groupIndex] = ['label' => $weekdayNames[$weekdayNumber] . ' ' . $day->format('d/m'), 'amount' => $subtotal];
                    }
                    if ($groupIndex < 3) {
                        $dayTotal += $subtotal;
                    }
                }
                $weekKey = $day->modify('monday this week')->format('Y-m-d');
                if (!isset($weekTables[$weekKey])) {
                    $weekTables[$weekKey] = [
                        'label' => 'Semana ' . (count($weekTables) + 1),
                        'days' => [], 'total' => 0.0,
                        'groups' => array_map(static fn(string $label): array => ['label' => $label, 'turns' => array_fill(0, 4, 0.0), 'subtotal' => 0.0], $groupLabels),
                    ];
                }
                $weekTables[$weekKey]['days'][] = [
                    'label' => $weekdayNames[$weekdayNumber] . ' ' . $day->format('d'),
                    'groups' => $groupRows,
                    'total' => $dayTotal,
                ];
                foreach ($groupRows as $groupIndex => $groupRow) {
                    foreach ($groupRow['amounts'] as $turnIndex => $amount) {
                        $weekTables[$weekKey]['groups'][$groupIndex]['turns'][$turnIndex] += $amount;
                    }
                    $weekTables[$weekKey]['groups'][$groupIndex]['subtotal'] += $groupRow['subtotal'];
                }
                $weekTables[$weekKey]['total'] += $dayTotal;
                $chartLabels[] = $day->format('d');
            }

            foreach ($groupLabels as $groupIndex => $label) {
                $turnAmounts = array_values($turnTotals[$groupIndex]);
                arsort($turnAmounts);
                $topTurnIndex = (int)array_key_first($turnAmounts);
                $topTurnAmount = (float)$turnAmounts[$topTurnIndex];
                $monthTotal = $groupMonthTotals[$groupIndex];
                $statsCards[] = [
                    'label' => $label,
                    'amount' => $monthTotal,
                    'average' => $dayCount ? $monthTotal / $dayCount : 0.0,
                    'peakDay' => $peakDays[$groupIndex] ?? ['label' => '—', 'amount' => 0.0],
                    'topTurn' => $monthTotal > 0 ? 'T' . ($topTurnIndex + 1) : '—',
                    'topTurnAmount' => $monthTotal > 0 ? $topTurnAmount : 0.0,
                    'topTurnShare' => $monthTotal > 0 ? ($topTurnAmount / $monthTotal) * 100 : 0.0,
                ];
            }
        }
        $chartSeries = [];
        $weekdaySeries = [];
        $turnSeries = [];
        foreach ($groupLabels as $groupIndex => $label) {
            $chartSeries[] = ['label' => $label, 'data' => $chartGroupValues[$groupIndex]];
            $weekdaySeries[] = ['label' => $label, 'data' => array_values($weekdayGroupTotals[$groupIndex])];
            $turnSeries[] = ['label' => $label, 'data' => array_values($turnTotals[$groupIndex])];
        }
        $stationLabel = 'Total';
        foreach ($stations as $station) {
            if ((int)$station['cod'] === $selectedStation) {
                $stationLabel = $station['label'];
                break;
            }
        }
        echo $this->twig->render($this->route . 'reports/cash_sales.html', compact(
            'stations', 'year', 'month', 'monthName', 'consulted', 'selectedStation',
            'stationLabel', 'weekTables', 'statsCards', 'chartLabels', 'chartSeries',
            'weekdayLabels', 'weekdaySeries', 'turnSeries', 'groupLabels'
        ));
    }

    public function cash_sales_annual_table(): void {
        if (!authorized(37)) {
            http_response_code(403);
            json_output(['success' => false, 'message' => 'Sin autorización.']);
            return;
        }

        $year = filter_var($_GET['year'] ?? null, FILTER_VALIDATE_INT);
        if ($year === false || $year < 2000 || $year > 2100) {
            http_response_code(400);
            json_output(['success' => false, 'message' => 'Año inválido.']);
            return;
        }
        $stations = array_values(array_filter(
            $this->gasolinerasModel->get_active_stations() ?: [],
            static fn(array $station): bool => (int)$station['cod'] > 0
        ));
        $codgas = filter_var($_GET['codgas'] ?? '0', FILTER_VALIDATE_INT);
        $stationCodes = array_map(static fn(array $station): int => (int)$station['cod'], $stations);
        if ($codgas === false || ($codgas !== 0 && !in_array($codgas, $stationCodes, true))) {
            http_response_code(400);
            json_output(['success' => false, 'message' => 'Estación inválida.']);
            return;
        }

        $codes = [-1128, 6, 192];
        $labels = ['Dólares', 'Efectivo', 'Morralla', 'Total combinado'];
        $monthly = array_fill(1, 12, array_fill(0, 4, array_fill(1, 4, 0.0)));
        $yearStart = DateTimeImmutable::createFromFormat('!Y-m-d', $year . '-01-01');
        $yearEnd = DateTimeImmutable::createFromFormat('!Y-m-d', $year . '-12-31');
        $rows = $this->ingresosModel->get_cash_cuts_by_month_turn(
            dateToInt($yearStart->format('Y-m-d')),
            dateToInt($yearEnd->format('Y-m-d')),
            $codgas !== 0 ? $codgas : null
        );
        foreach ($rows as $row) {
            $monthNumber = (int)$row['mes'];
            $turn = (int)$row['turno'];
            $groupIndex = array_search((int)$row['codval'], $codes, true);
            if ($groupIndex === false || $monthNumber < 1 || $monthNumber > 12 || $turn < 1 || $turn > 4) {
                continue;
            }
            $amount = (float)$row['monto'];
            $monthly[$monthNumber][$groupIndex][$turn] += $amount;
            $monthly[$monthNumber][3][$turn] += $amount;
        }

        $monthNames = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        $monthlyRows = [];
        $groupTurns = array_fill(0, 4, array_fill(1, 4, 0.0));
        foreach ($monthly as $monthNumber => $groupRows) {
            $monthGroups = [];
            $monthTotal = 0.0;
            foreach ($groupRows as $groupIndex => $turns) {
                foreach ($turns as $turn => $amount) {
                    $groupTurns[$groupIndex][$turn] += $amount;
                }
                $subtotal = array_sum($turns);
                $monthGroups[] = ['label' => $labels[$groupIndex], 'amounts' => array_values($turns), 'total' => $subtotal];
                if ($groupIndex < 3) {
                    $monthTotal += $subtotal;
                }
            }
            $monthlyRows[] = ['label' => $monthNames[$monthNumber], 'groups' => $monthGroups, 'total' => $monthTotal];
        }
        $groups = [];
        foreach ($labels as $index => $label) {
            $groups[] = ['label' => $label, 'turns' => array_values($groupTurns[$index]), 'total' => array_sum($groupTurns[$index])];
        }
        json_output(['success' => true, 'months' => $monthlyRows, 'groups' => $groups, 'total' => $groups[3]['total']]);
    }

    function product_inventory(): void {
        $stations = $this->gasolinerasModel->get_active_stations();
        $codgas = isset($_GET['codgas']) ? (int)$_GET['codgas'] : 0;
        echo $this->twig->render($this->route . 'reports/product_inventory.html', compact('stations', 'codgas'));
    }

    function product_inventory_table($codgas = 0): void {
        $codgas = empty($codgas) ? null : (int)$codgas;
        $data = [];
        if ($rows = $this->stockModel->get_product_inventory($codgas)) {
            $estaciones = array_values(array_unique(array_map(fn($row) => (int)$row['codgas'], $rows)));
            $camposEstacion = $this->stockModel->get_station_product_fields($estaciones);

            foreach ($rows as $row) {
                $codgasRow = (int)$row['codgas'];
                $codprdRow = (int)$row['codprd'];
                $barcodeCorp = trim((string)($row['BarcodeCorp'] ?? ''));
                $codextCorp = trim((string)($row['CodextCorp'] ?? ''));
                $precioCorp = $row['PrecioCorp'] !== null ? (float)$row['PrecioCorp'] : null;
                $campos = $camposEstacion[$codgasRow][$codprdRow] ?? null;
                $barcodeEstacion = $campos['codbar'] ?? null;
                $codextEstacion = $campos['codext'] ?? null;
                $precioEstacion = $campos['precio'] ?? null;

                $precioMatch = null;
                if ($campos !== null && !($precioCorp === null && $precioEstacion === null)) {
                    $precioMatch = $precioCorp !== null && $precioEstacion !== null
                        && abs($precioCorp - $precioEstacion) < 0.01;
                }

                $data[] = [
                    'ESTACION'   => $row['Estacion'],
                    'PRODUCTO'   => $row['Producto'],
                    'UNIDAD'     => $row['Unidad'],
                    'STATUS'     => $row['Status'],
                    'CODPRD'     => $row['codprd'],
                    'CODGAS'     => $row['codgas'],
                    'EXISTENCIA' => number_format((float)$row['Existencia'], 2, '.', ','),
                    'EXISTENCIA_RAW' => (float)$row['Existencia'],
                    'ULTIMOMOV'  => $row['UltimoMov'],
                    'BARCODE_CORP'     => $barcodeCorp,
                    'BARCODE_ESTACION' => $barcodeEstacion ?? 'Sin conexión',
                    'BARCODE_MATCH'    => $campos === null ? null : ($barcodeEstacion === $barcodeCorp),
                    'CODEXT_CORP'      => $codextCorp,
                    'CODEXT_ESTACION'  => $codextEstacion ?? 'Sin conexión',
                    'CODEXT_MATCH'     => $campos === null ? null : ($codextEstacion === $codextCorp),
                    'PRECIO_CORP'      => $precioCorp !== null ? number_format($precioCorp, 2) : 'N/D',
                    'PRECIO_ESTACION'  => $campos === null ? 'Sin conexión' : ($precioEstacion !== null ? number_format($precioEstacion, 2) : 'N/D'),
                    'PRECIO_MATCH'     => $precioMatch,
                    'STATION_REACHABLE' => $campos !== null,
                ];
            }
        }
        json_output(array("data" => $data));
    }

    /**
     * Corrige codbar/codext de un producto para que coincidan en el catálogo
     * corporativo (SG12.dbo.Productos, global) y en la copia local de la
     * estación. Exige que ambos lados se envíen iguales (el precio no se
     * toca desde aquí).
     */
    function product_inventory_update_codes(): void {
        if (!authorized(37)) { http_response_code(403); json_output(['success' => false, 'message' => 'Sin autorización.']); return; }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); json_output(['success' => false, 'message' => 'Método no permitido.']); return; }

        $codprd = (int)($_POST['codprd'] ?? 0);
        $codgas = (int)($_POST['codgas'] ?? 0);
        $barcodeCorp = trim((string)($_POST['barcode_corp'] ?? ''));
        $barcodeEstacion = trim((string)($_POST['barcode_estacion'] ?? ''));
        $codextCorp = trim((string)($_POST['codext_corp'] ?? ''));
        $codextEstacion = trim((string)($_POST['codext_estacion'] ?? ''));

        if ($codprd <= 0 || $codgas <= 0) {
            json_output(['success' => false, 'message' => 'Producto o estación inválidos.']);
            return;
        }
        if ($barcodeCorp !== $barcodeEstacion) {
            json_output(['success' => false, 'message' => 'El código de barras debe ser igual en ambos lados.']);
            return;
        }
        if ($codextCorp !== $codextEstacion) {
            json_output(['success' => false, 'message' => 'El código externo debe ser igual en ambos lados.']);
            return;
        }

        $resultado = $this->stockModel->update_product_codes($codprd, $codgas, $barcodeCorp, $codextCorp);

        if (!$resultado['central']) {
            json_output(['success' => false, 'message' => 'No se pudo actualizar el catálogo corporativo.']);
            return;
        }
        if (!$resultado['station']) {
            json_output(['success' => false, 'message' => 'Se actualizó el catálogo corporativo, pero no se pudo conectar con la estación. Vuelve a intentarlo cuando esté disponible.']);
            return;
        }

        json_output(['success' => true, 'message' => 'Códigos actualizados correctamente.']);
    }

    function product_inventory_history($codprd, $codgas): void {
        $data = [];
        $meta = [];
        $totalEntradas = 0.0;
        $totalSalidas = 0.0;
        if ($rows = $this->stockModel->get_product_history((int)$codprd, (int)$codgas)) {
            // $rows viene ordenado por percon DESC (más reciente primero). Para
            // el neto acumulado necesitamos recorrer en orden cronológico
            // (más antiguo primero) y luego devolver cada fila con su saldo
            // acumulado a esa fecha, respetando el orden original DESC.
            $cronologico = array_reverse($rows);
            $acumulado = 0.0;
            foreach ($cronologico as &$row) {
                $acumulado += (float)$row['ingstk'] - (float)$row['salstk'];
                $row['_neto_acumulado'] = $acumulado;
            }
            unset($row);
            $rows = array_reverse($cronologico);

            foreach ($rows as $row) {
                $entradas = (float)$row['ingstk'];
                $salidas = (float)$row['salstk'];
                $totalEntradas += $entradas;
                $totalSalidas += $salidas;
                $data[] = [
                    'PERIODO'  => $row['percon'],
                    'FECHA'    => $row['Fecha'],
                    'ENTRADAS' => number_format($entradas, 2, '.', ','),
                    'SALIDAS'  => number_format($salidas, 2, '.', ','),
                    'NETO'     => number_format($row['_neto_acumulado'], 2, '.', ','),
                ];
            }
            $meta = [
                'producto'        => $rows[0]['Producto'],
                'unidad'          => $rows[0]['Unidad'],
                'status'          => $rows[0]['Status'],
                'total_entradas'  => number_format($totalEntradas, 2, '.', ','),
                'total_salidas'   => number_format($totalSalidas, 2, '.', ','),
                'neto'            => number_format($totalEntradas - $totalSalidas, 2, '.', ','),
            ];
        }
        json_output(array("data" => $data, "meta" => $meta));
    }

    /**
     * Exporta a Excel exactamente lo que el usuario está viendo en
     * /operations/product_inventory (respeta los filtros de la tabla),
     * mismo patrón que inventory_export() en supply.php.
     */
    public function product_inventory_export(): void {
        $filasJson = $_POST['filas'] ?? '[]';
        $filas = json_decode($filasJson, true);
        if (!is_array($filas)) {
            http_response_code(400);
            echo 'Datos inválidos';
            return;
        }

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Inventario Productos');

        $encabezados = ['ESTACIÓN', 'PRODUCTO', 'UNIDAD', 'STATUS', 'EXISTENCIA', 'ÚLTIMO MOVIMIENTO', 'BARCODE CORPORATIVO', 'BARCODE ESTACIÓN', 'CÓDIGO EXT. CORPORATIVO', 'CÓDIGO EXT. ESTACIÓN', 'PRECIO CORPORATIVO', 'PRECIO ESTACIÓN'];
        $sheet->fromArray($encabezados, null, 'A1');
        $sheet->getStyle('A1:L1')->getFont()->setBold(true);

        $row = 2;
        foreach ($filas as $f) {
            $sheet->fromArray([
                $f['estacion'] ?? '',
                $f['producto'] ?? '',
                $f['unidad'] ?? '',
                $f['status'] ?? '',
                (float)($f['existencia'] ?? 0),
                $f['ultimomov'] ?? '',
                $f['barcode_corp'] ?? '',
                $f['barcode_estacion'] ?? '',
                $f['codext_corp'] ?? '',
                $f['codext_estacion'] ?? '',
                $f['precio_corp'] ?? '',
                $f['precio_estacion'] ?? '',
            ], null, "A{$row}");
            $row++;
        }
        foreach (range('A', 'L') as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $archivo = 'inventario_productos_' . date('Y-m-d_His') . '.xlsx';
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment;filename=\"{$archivo}\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    function sales_stations() : void {
        $from = isset($_GET['from']) ? $_GET['from'] : date('Y-m-d');
        $until = isset($_GET['until']) ? $_GET['until'] : date('Y-m-d');
        $codgas = isset($_GET['codgas']) ? $_GET['codgas'] : 0;
        $codprd = isset($_GET['codprd']) ? $_GET['codprd'] : 0;

        $stations = $this->gasolinerasModel->get_active_stations();

        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])) {
            echo $this->twig->render($this->route . 'sales_stations.html', compact('from', 'until', 'codgas', 'stations', 'codprd'));
        } else {
            $data = [];
            if ($sales = $this->despachosModel->get_sales_stations(dateToInt($_POST['from']), dateToInt($_POST['until']), $_POST['codgas'], $_POST['codprd'])) {
                foreach ($sales as $sale) {
                    $actions = '<a href="/operations/get_sales_details/'. $sale['FechaCompleta'] .'/'. $sale['CodigoGasolinera'] .'/'. $sale['CodigoProducto'] .'" class="btn btn-primary btn-sm"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-eye align-middle"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></a>';
                    $data[] = [
                        'Fecha'     => $sale['Fecha'],
                        'Estación'  => $sale['Gasolinera'],
                        'Producto'  => $sale['Producto'],
                        'Despachos' => $sale['TotalDespachos'],
                        'Volumen'   => $sale['Volumen'],
                        'Precio'    => $sale['Precio'],
                        'Importe'   => $sale['Importe'],
                        'Crédito'   => $sale['Credito'],
                        'Débito'    => $sale['Debito'],
                        'Acciones'  => $actions,
                    ];
                }
            }
            json_output(array("data" => $data));
        }
    }

    function get_sales_details($fch, $codgas, $prd) {
        if (preg_match('/GET/i',$_SERVER['REQUEST_METHOD'])) {
            $data = [];
            $despachos = $this->despachosModel->get_sales_details($fch, $codgas, $prd);
            echo $this->twig->render($this->route . 'sales_details.html', compact('despachos'));
        }
    }

    /**
     * GET: pantalla. POST: datos de la tabla (views/operations/responsables.html).
     *
     * Cada fila trae el nombre ya separado del reloj, el puesto normalizado y
     * la lista de inconsistencias ("Por revisar"): se corrigen abriendo el
     * registro y guardando, porque responsableModal() rearma den y pto.
     */
    function responsables() : void {
        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            $stations = $this->gasolinerasModel->get_active_stations();
            $puestos  = ResponsablesModel::PUESTOS;
            echo $this->twig->render($this->route . 'responsables.html', compact('stations', 'puestos'));
            return;
        }

        $rows = $this->responsablesModel->get_all() ?: [];

        // Relojes activos repetidos dentro de la misma estación (posible duplicado).
        $activosPorReloj = [];
        foreach ($rows as $r) {
            if ((int) $r['hab'] === 1) {
                $k = (int) $r['codgas'] . '|' . (int) $r['codext'];
                $activosPorReloj[$k] = ($activosPorReloj[$k] ?? 0) + 1;
            }
        }

        $data = array_map(function ($r) use ($activosPorReloj) {
            $den    = trim((string) $r['den']);
            $reloj  = (int) $r['codext'];
            $puesto = ResponsablesModel::normalizar_puesto($r['pto']);
            $issues = [];

            if (preg_match('/^(\d+)\s+\1(\s|$)/', $den)) {
                $issues[] = 'El número de reloj está repetido en el nombre';
            } elseif (preg_match('/^(\d+)\s/', $den, $m) && (int) $m[1] !== $reloj) {
                $issues[] = "El número del nombre ({$m[1]}) no coincide con el reloj ({$reloj})";
            } elseif (!preg_match('/^\d+\s/', $den)) {
                $issues[] = 'El nombre no lleva el número de reloj';
            }
            if ($puesto === '' || !in_array($puesto, ResponsablesModel::PUESTOS, true)) {
                $issues[] = $puesto === '' ? 'Sin puesto' : "Puesto fuera del catálogo: {$puesto}";
            }
            if ($r['Estacion'] === null) {
                $issues[] = "La estación {$r['codgas']} no existe";
            }
            if ((int) $r['hab'] === 1 && ($activosPorReloj[(int) $r['codgas'] . '|' . $reloj] ?? 0) > 1) {
                $issues[] = 'Hay otro responsable activo con el mismo reloj en esta estación';
            }

            return [
                'cod'      => (int) $r['cod'],
                'reloj'    => $reloj,
                'nombre'   => ResponsablesModel::formatear_nombre(ResponsablesModel::nombre_sin_reloj($den)),
                'puesto'   => $puesto,
                'codgas'   => (int) $r['codgas'],
                'estacion' => $r['Estacion'] !== null ? trim($r['Estacion']) : null,
                'activo'   => (int) $r['hab'] === 1,
                'alta'     => $r['logfch'] ? substr((string) $r['logfch'], 0, 10) : null,
                'issues'   => $issues,
            ];
        }, $rows);

        json_output(['data' => $data]);
    }

    /**
     * Ayuda del modal mientras se captura el reloj: otros registros con el
     * mismo reloj y, en un alta, el código que se asignaría.
     * GET /operations/responsable_reloj/<reloj>/<codgas>/<cod que se edita>
     */
    function responsable_reloj($reloj = 0, $codgas = 0, $cod = 0) : void {
        $reloj  = ctype_digit((string) $reloj) ? (int) $reloj : 0;
        $codgas = ctype_digit((string) $codgas) ? (int) $codgas : -1;
        $cod    = ctype_digit((string) $cod) ? (int) $cod : 0;
        if ($reloj <= 0) {
            json_output(['matches' => [], 'codigo' => null]);
            return;
        }
        $matches = array_map(fn($m) => [
            'cod'      => (int) $m['cod'],
            'nombre'   => ResponsablesModel::formatear_nombre(ResponsablesModel::nombre_sin_reloj($m['den'])),
            'estacion' => $m['Estacion'] !== null ? trim($m['Estacion']) : "Estación {$m['codgas']}",
            'codgas'   => (int) $m['codgas'],
            'activo'   => (int) $m['hab'] === 1,
        ], array_filter($this->responsablesModel->get_by_reloj($reloj), fn($m) => (int) $m['cod'] !== $cod));

        $codigo = ($cod === 0 && $codgas >= 0) ? $this->responsablesModel->siguiente_codigo($reloj, $codgas) : null;
        json_output(['matches' => array_values($matches), 'codigo' => $codigo]);
    }

    function islands() : void {
        echo $this->twig->render($this->route . 'islands.html');
    }

    function islands_table() : void {
        $data = [];
        if($islands = $this->islandModel->get_isles()) {
            foreach ($islands as $island) {
                $data[] = array(
                    'Id' => $island['cod'],
                    'Isla' => $island['Isla'],
                    'CodEst' => $island['codgas'],
                    'Estacion' => $island['Estacion'],
                    'Producto' => $island['FuelType'],
                );
            }
        }
        json_output(array("data" => $data));
    }

    /**
     * @return void
     */
    function sales_table() : void {

        $data = [];
        $from   = $_GET['from'];
        $until  = $_GET['until'];
        $amount = ($_GET['measure'] ?? 'liters') === 'amount';

        $sales  = [];

        for ($i=$from; $i <= $until; $i++) {
            $response = $this->ventasModel->get_sales($i, $amount);

            $response[0]['Producto'] = 'Diesel Automotriz';
            $response[1]['Producto'] = 'T-Maxima Regular';
            $response[2]['Producto'] = 'T-Super Premium';
            $sales[] = $response;
        }
        foreach ($sales as $sale) {
            foreach ($sale as $s) {
                // Crear un objeto DateTime a partir de la cadena de fecha
                $date = DateTime::createFromFormat('Y-m-d H:i:s.u', $s['Fecha']);
                $data[] = array(
                    'Fecha'               => $date->format('Y-m-d'),
                    'Producto'            => (isset($s['Producto']) ? $s['Producto'] : 'N/A'),
                    '02 LERDO'            => $s["02 LERDO"],
                    '03 DELICIAS'         => $s["03 DELICIAS"],
                    '04 PARRAL'           => $s["04 PARRAL"],
                    '05 LOPEZ MATEOS'     => $s["05 LOPEZ MATEOS"],
                    '06 GEMELA CHICA'     => $s["06 GEMELA CHICA"],
                    '07 GEMEL GRANDE'     => $s["07 GEMEL GRANDE"],
                    '08 PLUTARCO'         => $s["08 PLUTARCO"],
                    '09 MPIO'             => $s["09 MPIO. LIBRE"],
                    '10 AZTECAS'          => $s["10 AZTECAS"],
                    '11 MISIONES'         => $s["11 MISIONES"],
                    '12 PTO DE PALOS'     => $s["12 PTO DE PALOS"],
                    '13 MIGUEL D MAD'     => $s["13 MIGUEL D MAD"],
                    '14 PERMUTA'          => $s["14 PERMUTA"],
                    '15 ELECTROLUX'       => $s["15 ELECTROLUX"],
                    '16 AERONAUTICA'      => $s["16 AERONAUTICA"],
                    '17 CUSTODIA'         => $s["17 CUSTODIA"],
                    '18 ANAPRA'           => $s["18 ANAPRA"],
                    '19 INDEPENDENCI'     => $s["19 INDEPENDENCI"],
                    '20 TECNOLOGICO'      => $s["20 TECNOLOGICO"],
                    '21 EJERCITO NAL'     => $s["21 EJERCITO NAL"],
                    '22 SATELITE'         => $s["22 SATELITE"],
                    '23 LAS FUENTES'      => $s["23 LAS FUENTES"],
                    '24 CLARA'            => $s["24 CLARA"],
                    '25 SOLIS'            => $s["25 SOLIS"],
                    '26 SANTIAGO TRO'     => $s["26 SANTIAGO TRO"],
                    '27 JARUDO'           => $s["27 JARUDO"],
                    '28 HERMANOS ESC'     => $s["28 HERMANOS ESC"],
                    '29 VILLA AHUMAD'     => $s["29 VILLA AHUMAD"],
                    '30 EL CASTAÑO'       => $s["30 EL CASTAÑO"],
                    '31 Travel Center'    => $s["31 TRAVEL CENTE"],
                    '32 Picachos'         => $s["32 Picachos"],
                    '33 Ventanas'         => $s["33 Ventanas"],
                    '34 SAN RAFAEL'       => $s["34 SAN RAFAEL"],
                    '35 PUERTECITO'       => $s["35 PUERTECITO"],
                    '36 JESUS MARIA'      => $s["36 JESUS MARIA"],
                    '37 GABRIELA MIS' => $s["37 GABRIELA MIS"],
                    '38 PRAXEDIS'         => $s["38 PRAXEDIS"],
                    'Total'               => ($s["02 LERDO"] + $s["03 DELICIAS"] + $s["04 PARRAL"] + $s["05 LOPEZ MATEOS"] + $s["06 GEMELA CHICA"] + $s["07 GEMEL GRANDE"] + $s["08 PLUTARCO"] + $s["09 MPIO. LIBRE"] + $s["10 AZTECAS"] + $s["11 MISIONES"] + $s["12 PTO DE PALOS"] + $s["13 MIGUEL D MAD"] + $s["14 PERMUTA"] + $s["15 ELECTROLUX"] + $s["16 AERONAUTICA"] + $s["17 CUSTODIA"] + $s["18 ANAPRA"] + $s["19 INDEPENDENCI"] + $s["20 TECNOLOGICO"] + $s["21 EJERCITO NAL"] + $s["22 SATELITE"] + $s["23 LAS FUENTES"] + $s["24 CLARA"] + $s["25 SOLIS"] + $s["26 SANTIAGO TRO"] + $s["27 JARUDO"] + $s["28 HERMANOS ESC"] + $s["29 VILLA AHUMAD"] + $s["30 EL CASTAÑO"] + $s["31 TRAVEL CENTE"] + $s["32 Picachos"] + $s["33 Ventanas"] + $s["34 SAN RAFAEL"] + $s["35 PUERTECITO"] + $s["36 JESUS MARIA"] + $s["37 GABRIELA MIS"] + $s["38 PRAXEDIS"]),
                );
            }
        }
        json_output(array("data" => $data));
    }


    /**
     * @param $codest
     * @return void
     */
    function consultDispatchModal($codest) : void {
        $modal = [
            "title"    => "Consulta de despacho",
            "size"     => "modal-xl",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/consultDispatchModal.html', compact('codest'))
        ];
        json_output($modal);
    }

    /**
     * @return void
     * @throws Exception
     */
    function consultDispatchForm() : void {
        $dispatch = $this->despachosModel->get_dispatch_by_transaction($_POST['dispatch'], $_POST['codest']);
        json_output($dispatch);
    }

    /**
     * @param $IdTabulador
     * @param $IdRecolecta
     * @return void
     * @throws Exception
     */
    function details_deposit($IdTabulador, $IdRecolecta) : void {
        $tabular      = $this->tabulatorModel->get_tabulator($IdTabulador);
        $deposit      = $this->tabuladorRecolectasModel->get_deposit($IdRecolecta, $IdTabulador);
        $denominations = $this->tabuladorDenominacionesModel->getDenominationsByTabularDeposit($IdRecolecta, $IdTabulador);
        $modal = [
            "title"    => "Detalle de depósito",
            "size"     => "modal-md",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/details_deposit.html', compact('tabular', 'deposit', 'denominations'))
        ];
        json_output($modal);
    }

    function print_deposit($IdTabulador, $IdRecolecta) : void {
        $tabulator = $this->tabulatorModel->get_tabulator($IdTabulador);
        $station = $this->estacionesModel->get_station($tabulator['CodigoEstacion']);
        $deposit      = $this->tabuladorRecolectasModel->get_deposit($IdRecolecta, $IdTabulador);
        $denominations = $this->tabuladorDenominacionesModel->getDenominationsByTabularDeposit($IdRecolecta, $IdTabulador);

        $pdf = new PDF_Code128();
        $pdf->AddPage('P');
        // Recuadro de la fotografia
        $pdf->Image($_SERVER['DOCUMENT_ROOT']. '/_assets/images/logos/logo_TotalGas_hor.png', 145, 8, 56, 15);

        $pdf->SetFont('Helvetica','B',22);
        $pdf->SetTextColor(21, 67, 145);
        // Agregaremos texto vertical
        $pdf->Cell(105,5,'', 0, 1, 'L');
        $pdf->Cell(105,12,mb_convert_encoding('Estación: ' . $station['Nombre'], 'ISO-8859-1'), 0, 1, 'L');
        $pdf->SetFont('Helvetica','',10);
        $pdf->SetTextColor(50, 50, 50);
        $pdf->Cell(105,5,mb_convert_encoding($tabulator['Domicilio'], 'ISO-8859-1'), 0, 1, 'L');

        // Ahora vamos a pintar una linea de color azul
        $pdf->SetDrawColor(21, 67, 145);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(10, 40, 200, 40);

        $pdf->Ln(10);
        $pdf->SetFont('Helvetica','',12);
        $pdf->SetTextColor(21, 67, 145);
        $pdf->cell(66.66, 5, mb_convert_encoding('Turno ' . substr($tabulator['Turno'], 0, 1) . ' - Corte ' . substr($tabulator['Turno'], 1, 1), 'ISO-8859-1'), 0, 0, 'L');
        $pdf->cell(66.66, 5, 'Responsable', 0, 0, 'L');
        $pdf->cell(66.66, 5, 'Importes', 0, 1, 'L');

        $pdf->SetFont('Helvetica','',10);
        $pdf->SetTextColor(50, 50, 50);
        $pdf->cell(66.66, 5, mb_convert_encoding($deposit["Descripcion"], 'ISO-8859-1'), 0, 0, 'L');
        $pdf->cell(66.66, 5, mb_convert_encoding($_SESSION['tg_user']['Nombre'], 'ISO-8859-1'), 0, 0, 'L');
        if ($deposit['Moneda'] == 'MXN') {
            $pdf->cell(66.66, 5, 'Total: $' . number_format($deposit['Total'], 2), 0, 1, 'L');
        } else {
            $total = 0;
            foreach ($denominations AS $denomination) {
                $total += ($denomination['Cantidad'] * $denomination['Valor']);
            }
            $pdf->cell(66.66, 5, 'Total: $' . number_format($total, 2), 0, 1, 'L');
        }
        $pdf->cell(66.66, 5, $deposit['Fecha'], 0, 0, 'L');
        $pdf->cell(66.66, 5, 'Puesto: ' . mb_convert_encoding($_SESSION['tg_user']['profile'], 'ISO-8859-1'), 0, 0, 'L');
        $pdf->cell(66.66, 5, 'Moneda: ' . $deposit['Moneda'], 0, 1, 'L');

        // Ahora vamos a pintar una linea de color azul
        $pdf->SetDrawColor(21, 67, 145);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(10, 59, 200, 59);


        $pdf->cell(190, 8, '', 0, 1, 'L');

        // Ahora vamos a pintar una linea de color azul
        $pdf->SetDrawColor(21, 67, 145);
        $pdf->SetLineWidth(0.2);
        $pdf->Line(10, 65, 200, 65);

        // Ajustamos el texto
        $pdf->SetFont('Helvetica','',12);
        $pdf->SetTextColor(21, 67, 145);
        $pdf->cell(48, 7, mb_convert_encoding('Descripción', 'ISO-8859-1'), 'TB', 0, 'L');
        $pdf->cell(33, 7, mb_convert_encoding('Moneda', 'ISO-8859-1'), 'TB', 0, 'L');
        $pdf->cell(38, 7, mb_convert_encoding('Denominación', 'ISO-8859-1'), 'TB', 0, 'L');
        $pdf->cell(33, 7, mb_convert_encoding('Cantidad', 'ISO-8859-1'), 'TB', 0, 'L');
        $pdf->cell(38, 7, mb_convert_encoding('Subtotal', 'ISO-8859-1'), 'TB', 1, 'L');

        foreach ($denominations AS $denomination) {
            $pdf->SetFont('Helvetica','',10);
            $pdf->SetTextColor(50, 50, 50);
            $pdf->cell(48, 7, mb_convert_encoding($denomination['Descripcion'], 'ISO-8859-1'), 0, 0, 'L');
            $pdf->cell(33, 7, mb_convert_encoding($denomination['Moneda'], 'ISO-8859-1'), 0, 0, 'L');
            $pdf->cell(38, 7, mb_convert_encoding($denomination['Valor'], 'ISO-8859-1'), 0, 0, 'L');
            $pdf->cell(33, 7, mb_convert_encoding($denomination['Cantidad'], 'ISO-8859-1'), 0, 0, 'L');
            $pdf->cell(38, 7, '$' . number_format(($denomination['Cantidad'] * $denomination['Valor']), 2), 0, 1, 'L');
        }
        // Agregamos una linea de color azul
        $pdf->cell(190, 3, '', 'B', 1, 'L');
        // Vamos a agregar el total
        $pdf->SetFont('Helvetica','B',12);
        $pdf->SetTextColor(21, 67, 145);
        $pdf->cell(48, 7, '', 0, 0, 'L');
        $pdf->cell(33, 7, '', 0, 0, 'L');
        $pdf->cell(38, 7, '', 0, 0, 'L');
        $pdf->cell(33, 7, 'Total', 0, 0, 'L');
        if ($deposit['Moneda'] == 'MXN') {
            $pdf->cell(38, 7, '$' . number_format($deposit['Total'], 2), 0, 1, 'L');
        } else {
            $pdf->cell(38, 7, '$' . number_format($total, 2), 0, 1, 'L');
        }


        // Fondo de la hoja vamos a agregar una linea para que el encargado firme
        $pdf->setxy(10, 250);
        $pdf->cell(50, 3, '', 0, 0, 'L');    // Agregamos una linea de color azul
        $pdf->cell(90, 8, mb_convert_encoding($_SESSION['tg_user']['Nombre'], 'ISO-8859-1'), 'T', 0, 'C');    // Agregamos una linea de color azul
        $pdf->cell(50, 3, '', 0, 1);    // Agregamos una linea de color azul

        // Ahora vamos a poner un mensaje legal
        $pdf->SetFont('Helvetica','',7);
        $pdf->SetTextColor(21, 67, 145);
        $pdf->setxy(10, 260);
        $pdf->multicell(190, 5, mb_convert_encoding('El responsable de esta transacción certifica la veracidad y exactitud de los depósitos realizados. Asimismo, se hace responsable de cualquier error o inconsistencia en la información proporcionada. Este documento es una muestra fiel de la transacción realizada y se utilizará como comprobante en caso de ser necesario. Cualquier falsificación o alteración de la información contenida en este documento será sancionada de acuerdo a las leyes y regulaciones aplicables.', 'ISO-8859-1'), 0, 'C');
        $pdf->Output();
    }

    /**
     * @param $codest
     * @return void
     * @throws Exception
     */
    function registerDismissModal($codest, $mojo_access_key) : void {
        $station = $this->estacionesModel->get_station($codest);
        $responsables = $this->responsablesModel->get_responsables_by_station($codest);
        $modal = [
            "title"    => "Alta/Baja de colaborador",
            "size"     => "modal-md",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/registerDismissModal.html', compact('codest', 'responsables', 'station', 'mojo_access_key'))
        ];
        json_output($modal);
    }

    function tabInfoModal($codest, $tabId) : void {
        $station = $this->estacionesModel->get_station($codest);
        $tabulator = $this->tabulatorModel->get_tabulator($tabId);

        $tabulator['FechaInt'] = dateToInt($tabulator['FechaTabular']);
        $modal = [
            "title"    => "Información del tabulador",
            "size"     => "modal-sm",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/tabInfoModal.html', compact( 'tabulator', 'station'))
        ];
        json_output($modal);
    }

    function islandInfoModal($tabId, $islandId) : void {

        $station_server     = $_GET['station_server'];
        $fechaTabularInt    = $_GET['fechaTabularInt'];
        $CodigoEstacion     = $_GET['CodigoEstacion'];
        $Turno              = $_GET['Turno'];

        $data = $this->movimientosTarModel->get_total_islands($fechaTabularInt, $CodigoEstacion, $islandId, $Turno, $tabId);

        $readings = $this->getInitialReadingsByIslands($CodigoEstacion, $fechaTabularInt, $Turno, $islandId);

        $modal = [
            "title"    => "Ventas de la isla",
            "size"     => "modal-xl",
            "position" => "modal-dialog-centered",
            "content"  => $this->twig->render($this->route . 'modals/islandInfoModal.html', compact( 'data', 'readings'))
        ];
        json_output($modal);
    }

    function registerForm() : void {
        $body = '
        <h4>Registro de Nuevo Empleado</h4>
        <p>Se realiza la solicitud para el ingreso del siguiente empleado en el sistema Tabulador y ControlGas.</p>
        <ul class="list-group">
            <li class="list-group-item">Nombre: '. $_POST['clock'] . ' ' . $_POST['name'] .' '. $_POST['lastname'] .'</li>
            <li class="list-group-item">No de reloj: '. $_POST['clock'] .'</li>
            <li class="list-group-item">Estación: Id '. $_POST['codgas'] .' - '. $_POST['station'] .'</li>
            <li class="list-group-item">Fecha solicitud: '. date('Y-m-d H:i:s') .'</li>
            <li class="list-group-item">Comentarios: '. $_POST['comments'] .'</li>
        </ul>
        ';

        $body .= '<p>Agradecemos su atención y colaboración en este proceso. Saludos cordiales</p>';

        $this->open_mojo_ticket('Registro de responsable de bombas', $body, $_POST['email']);

        if (send_mail_with_fallback('Alta de empleado',$body,['aldo.ochoa@totalgas.com'],'totalgasdesarrollo@gmail.com')) {
            setFlashMessage('success','Se ha enviado un correo electrónico al departamento de Sistemas para que se dé de alta al colaborador. El alta se realizará en un plazo de 24 horas.');
        } else {
            setFlashMessage('error','No se pudo enviar el correo electrónico. Por favor, intente más tarde.');
        }
        redirect();
    }

    function open_mojo_ticket($title, $description, $user) {
        // Datos para la solicitud
        $data = array(
            'title' => $title,
            'description' => $description,
            'ticket_queue_id' => '53551', // Sistemas
            'priority_id' => '30', // Normal
            'assigned_to_id' => '5061558', // Aldo Ochoa
            'suppress_user_notification' => true,
            'ticket_form_id' => '51598',
            'user' => array(
                'email' => $user
            ),
            'custom_field_solicitante' => $user,
            'custom_field_area_o_departamento' => $user,
            'custom_field_problema' => 'Tabulador - Registro Colaborador',
        );

        // Convertir datos a formato JSON
        $jsonData = json_encode($data);

        // URL de la API y clave de acceso
        $url = 'https://totalgas.mojohelpdesk.com/api/v2/tickets?access_key=f68cddda794b0bf9582c23b7b3099011d95c60ce';

        // Configurar la solicitud cURL
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array('Content-Type: application/json'));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonData);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        // Ejecutar la solicitud y obtener la respuesta
        $response = curl_exec($ch);
        // Verificar si hubo errores
        if ($response === false) {
            echo 'Error al realizar la solicitud: ' . curl_error($ch);
        }
        curl_close($ch);
    }

    function dismissForm() : void {
        $employee = $this->responsablesModel->get_responsable($_POST['responsable_id']);
        $body = '
        <h3>Baja de empleado</h3>
        <h4>Se realiza la solicitud para la baja del siguiente empleado en el Aplicativo web y el sistema ControlGas.</h4>
        <ul class="list-group">
            <li class="list-group-item">Nombre: '. $employee['Nombre'] .'</li>
            <li class="list-group-item">Id del empleado: '. $employee['Codigo'] .'</li>
            <li class="list-group-item">Estación: Id '. $_POST['codgas'] .' - '. $_POST['station'] .'</li>
            <li class="list-group-item">Fecha solicitud: '. date('Y-m-d H:i:s') .'</li>
            <li class="list-group-item">Comentarios: '. $_POST['comments'] .'</li>
        </ul>
        ';
        $body .= '<p>Agradecemos su atención y colaboración en este proceso. Saludos cordiales.</p>';

        $ticket_id = $this->open_mojo_ticket('Baja de responsable de bombas', $body, $_POST['email']);

        if (send_mail_with_fallback('Baja de empleado',$body,['aldo.ochoa@totalgas.com'],'totalgasdesarrollo@gmail.com')) {
            setFlashMessage('success','Se ha enviado un correo electrónico al departamento de Sistemas para que se dé de baja al colaborador. La baja se realizará en un plazo de 24 horas.');
        } else {
            setFlashMessage('error','No se pudo enviar el correo electrónico. Por favor, intente más tarde.');
        }
        redirect();
    }

    // function getExchange() : void {
    //     $exchange = $this->tabulatorModel->get_exchange();
    //     json_output($exchange);
    // }

    /**
     * GET: contenido del modal de alta/edición (JSON). POST: guarda.
     *
     * Responsables.cod es el código interno (llave) y codext el número de
     * reloj; den se guarda como "<reloj> <Nombre>". En el alta el código lo
     * asigna el sistema (ver ResponsablesModel::siguiente_codigo()).
     */
    function responsableModal($cod = 0) : void {
        $cod = ctype_digit((string) $cod) ? (int) $cod : 0;

        if (preg_match('/GET/i', $_SERVER['REQUEST_METHOD'])) {
            $stations = $this->gasolinerasModel->get_active_stations();
            $responsable = $cod > 0 ? $this->responsablesModel->get_responsable($cod) : false;
            if ($cod > 0 && !$responsable) {
                http_response_code(404);
                json_output(['error' => 'No se encontró al responsable con código ' . $cod . '.']);
                return;
            }
            $puestos = ResponsablesModel::PUESTOS;
            if ($responsable) {
                $responsable['NombreSinReloj'] = ResponsablesModel::nombre_sin_reloj($responsable['Nombre']);
                $responsable['Puesto'] = ResponsablesModel::normalizar_puesto($responsable['Puesto']);
                // Un puesto que no se reconoce se ofrece tal cual para no perderlo.
                if ($responsable['Puesto'] !== '' && !in_array($responsable['Puesto'], $puestos, true)) {
                    $puestos[] = $responsable['Puesto'];
                }
            }
            json_output([
                "title"    => $responsable ? "Editar responsable" : "Alta de responsable",
                "size"     => "modal-lg",
                "position" => "modal-dialog-centered",
                "content"  => $this->twig->render($this->route . 'modals/responsableModal.html', compact('stations', 'responsable', 'puestos')),
            ]);
            return;
        }

        $editar = ($_POST['action'] ?? '') === 'editar';
        $cod    = $editar ? (int) ($_POST['cod'] ?? 0) : 0;
        $nombre = ResponsablesModel::formatear_nombre((string) ($_POST['name'] ?? ''));
        $reloj  = (int) ($_POST['clock'] ?? 0);
        $codgas = (int) ($_POST['IdEstacion'] ?? -1);
        $status = ($_POST['status'] ?? '1') === '0' ? 0 : 1;
        $puesto = ResponsablesModel::normalizar_puesto((string) ($_POST['pto'] ?? ''));
        $den    = $reloj . ' ' . $nombre;

        $estaciones = array_map('intval', array_column($this->gasolinerasModel->get_active_stations() ?: [], 'cod'));
        $error = match (true) {
            $nombre === ''                       => 'Escriba el nombre del responsable.',
            $reloj <= 0                          => 'Escriba un número de reloj válido.',
            mb_strlen($den) > 50                 => 'El nombre es demasiado largo: junto con el reloj caben 50 caracteres.',
            !in_array($codgas, $estaciones, true) => 'Seleccione una estación.',
            $puesto === ''                       => 'Seleccione el puesto.',
            $editar && $cod <= 0                 => 'No se recibió el código del responsable a editar.',
            default                              => null,
        };
        // El modal guarda por AJAX y recibe JSON; un POST normal sigue con flash + redirect.
        $ajax = strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest';
        $responder = function (bool $ok, string $message, array $extra = []) use ($ajax) {
            if ($ajax) {
                if (!$ok) { http_response_code(422); }
                json_output(['status' => $ok ? 'success' : 'error', 'message' => $message] + $extra);
            } else {
                setFlashMessage($ok ? 'success' : 'error', $message);
                redirect();
            }
        };

        if ($error) {
            $responder(false, $error);
            return;
        }

        $data = ['Nombre' => $den, 'NoReloj' => $reloj, 'Puesto' => $puesto, 'Estacion' => $codgas, 'Status' => $status];
        try {
            if ($editar) {
                $this->responsablesModel->update($cod, $data);
                $responder(true, "Se actualizó a {$den} (código {$cod}).", ['cod' => $cod]);
            } else {
                $data['Codigo'] = $this->responsablesModel->siguiente_codigo($reloj, $codgas);
                $this->responsablesModel->insert($data);
                $responder(true, "Se registró a {$den} con el código {$data['Codigo']}.", ['cod' => $data['Codigo']]);
            }
        } catch (Exception $e) {
            $responder(false, $editar
                ? 'No se pudo actualizar al responsable. Intente de nuevo; si persiste, avise a sistemas.'
                : 'No se pudo registrar al responsable (el código pudo ocuparse al mismo tiempo). Intente de nuevo.');
        }
    }

    /**
     * @param $cod
     * @return void
     */
    /** Alterna activo/inactivo. $hab es el estado ACTUAL; la estación se actualiza en segundo plano. */
    function deactivate_responsable($cod, $hab) : void {
        $cod = (int) $cod;
        $nuevo = ((int) $hab === 1) ? 0 : 1;
        $accion = $nuevo ? 'activó' : 'desactivó';
        if ($cod > 0 && $this->responsablesModel->deactivate($cod, $nuevo)) {
            json_output(['status' => 'success', 'activo' => (bool) $nuevo,
                'message' => "Se {$accion} al responsable. La estación recibe el cambio en unos minutos."]);
        } else {
            json_output(['status' => 'error', 'message' => 'No se pudo ' . ($nuevo ? 'activar' : 'desactivar') . ' al responsable. Intente de nuevo.']);
        }
    }

    /** Elimina el registro en SG12 y en todas las estaciones (sp_eliminar_responsable). */
    function delete_responsable($cod) : void {
        $cod = (int) $cod;
        try {
            $ok = $cod > 0 && $this->responsablesModel->delete($cod);
        } catch (Exception $e) {
            $ok = false;
        }
        json_output($ok
            ? ['status' => 'success', 'message' => 'Se eliminó el registro del responsable.']
            : ['status' => 'error', 'message' => 'No se pudo eliminar el registro. Intente de nuevo o desactívelo en su lugar.']);
    }

    /**
     * ¿La petición viene del cron con token válido? Mismo patrón que
     * Merma::isCron() en _assets/controllers/merma.php.
     */
    private function isCron(): bool {
        $token = $_POST['cron_token'] ?? $_GET['cron_token'] ?? null;
        return defined('CRON_SECRET') && $token === CRON_SECRET;
    }

    /**
     * Propaga a las 37 BDs de estación remotas los cambios de estatus de
     * responsables encolados por deactivate_responsable(). Solo ejecutable
     * por CLI (Tarea Programada) con cron_token válido — nunca por
     * HTTP/sesión, porque recorrer 37 linked servers de forma secuencial
     * puede tardar decenas de segundos y no debe bloquear a ningún usuario
     * desde el navegador. Ver cron/responsables_sync_queue.php y
     * ResponsablesModel::process_sync_queue().
     */
    function sync_responsables_queue() : void {
        set_time_limit(0);
        if (PHP_SAPI !== 'cli' || !$this->isCron()) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        json_output(array_merge(['success' => true], $this->responsablesModel->process_sync_queue()));
    }

    function monitor() :void {
        $from = $_GET['from'] ?? date('Y-m-d');
        echo $this->twig->render($this->route . 'monitor.html', compact('from'));
    }

    function monitor_table() :void {
        if (preg_match('/POST/i',$_SERVER['REQUEST_METHOD'])){
            $data = [];
            if ($estaciones = $this->estacionesModel->sp_monitor_tabulador($_POST['from'])) {
                foreach ($estaciones as $estacion) {
                    $data[] = [
                        'Fecha' => strval($_POST['from']),
                        'Zona' => $estacion['Zona'],
                        'Estacion' => $estacion['NombreEstacion'],
                        'Turno_11' => "<p class='m-0 p-0 fw-bold ". ($estacion['Turno_11'] == 'Si' ? 'text-success' : 'text-danger') ."'>{$estacion['Turno_11']}</p><p class='m-0 p-0'>Hora: {$estacion['FechaCreacion_11']}</p><p class='m-0 p-0'>Tabulado: $". number_format($estacion['Total_11'], 2) ."</p>",
                        'Turno_21' => "<p class='m-0 p-0 fw-bold ". ($estacion['Turno_21'] == 'Si' ? 'text-success' : 'text-danger') ."'>{$estacion['Turno_21']}</p><p class='m-0 p-0'>Hora: {$estacion['FechaCreacion_21']}</p><p class='m-0 p-0'>Tabulado: $". number_format($estacion['Total_21'], 2) ."</p>",
                        'Turno_31' => "<p class='m-0 p-0 fw-bold ". ($estacion['Turno_31'] == 'Si' ? 'text-success' : 'text-danger') ."'>{$estacion['Turno_31']}</p><p class='m-0 p-0'>Hora: {$estacion['FechaCreacion_31']}</p><p class='m-0 p-0'>Tabulado: $". number_format($estacion['Total_31'], 2) ."</p>",
                        'Turno_41' => "<p class='m-0 p-0 fw-bold ". ($estacion['Turno_41'] == 'Si' ? 'text-success' : 'text-danger') ."'>{$estacion['Turno_41']}</p><p class='m-0 p-0'>Hora: {$estacion['FechaCreacion_41']}</p><p class='m-0 p-0'>Tabulado: $". number_format($estacion['Total_41'], 2) ."</p>",
                    ];
                }
            }
            json_output(array("data" => $data));
        }
    }

    /**
     * Reporte: ¿el turno 4 quedó cerrado en ControlGas (tabla Medicion)? Solo consulta, no modifica nada.
     * La página lista las estaciones y el navegador pide el estado de cada una a corte_t4_estacion().
     * La misma regla la usa la alerta de las 00:05 (cron/cierre_t4_alerta.php).
     */
    function corte_t4() : void {
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $fecha = $_GET['fecha'] ?? $yesterday;
        $date = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$date || $date->format('Y-m-d') !== $fecha || $fecha > date('Y-m-d')) {
            $fecha = $yesterday;
        }

        // Sin ping previo (get_active_station_TG descarta las que no responden): aquí
        // queremos ver también las estaciones sin conexión.
        $stations = $this->tabulatorModel->turn4_stations($this->estacionesModel->get_actives_stations() ?: []);

        $isToday = $fecha === date('Y-m-d');
        $limite = substr(TabulatorModel::T4_CIERRE_LIMITE, 0, 5);
        $horaConfiable = $this->tabulatorModel->turn4_closure_time_reliable($fecha);
        $horaConfiableHasta = substr(TabulatorModel::T4_HORA_CONFIABLE_HASTA, 0, 5);
        echo $this->twig->render($this->route . 'corte_t4.html', compact('fecha', 'stations', 'isToday', 'yesterday', 'limite', 'horaConfiable', 'horaConfiableHasta'));
    }

    /**
     * Estado del turno 4 de una estación en ControlGas (JSON). Solo lectura.
     */
    function corte_t4_estacion(int $codgas) : void {
        set_time_limit(90);
        $fecha = $_GET['fecha'] ?? '';
        $date = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$date || $date->format('Y-m-d') !== $fecha) {
            http_response_code(400);
            json_output(['ok' => false, 'message' => 'Fecha no válida.']);
        }

        $closure = $this->tabulatorModel->turn4_closure($codgas, $fecha);
        if ($closure === false) {
            json_output(['ok' => false, 'codgas' => $codgas, 'message' => 'No se pudo consultar el ControlGas de la estación.']);
        }
        json_output(['ok' => true, 'codgas' => $codgas] + $closure);
    }

    function open_tabulator() : void {
        $tabId           = $_POST['tabulator_id'];
        $turno           = $_POST['turno'];
        $fecha           = $_POST['fecha_tabular'];
        $db_string       = $_POST['db_string'];

        // Vamos a verificar si el tabulador ya fue cerrado
        if ($this->tabulatorModel->is_closed_controlgas($turno, dateToInt($fecha), $db_string)) {
            json_output(['status' => 'error', 'message' => 'No es posible abrir el tabulador. El turno ya fue cerrado en ControlGas']);
        } else {
            // Vamos a abrir el tabulador
            if ($this->tabulatorModel->open_tabulator($tabId)) {
                json_output(['status' => 'success', 'message' => 'El tabulador ha sido abierto']);
            } else {
                json_output(['status' => 'error', 'message' => 'No se pudo abrir el tabulador']);
            }
        }
    }

    function get_responsables($codgas) {
        echo json_encode($this->responsablesModel->get_responsables_by_station($codgas));
    }

    function assign_responsable($responsable_id) {

    }

    function getInitialReadingsByIslandsAjax($CodigoEstacion, $FechaTabular, $Turno, $Isle, $tabId) {

        $FechaTabular = dateToInt($FechaTabular);
        $shifts = [11, 21, 31, 41];
        $index = array_search($Turno, $shifts);

        $previous_shift = $shifts[($index + count($shifts) - 1) % count($shifts)];

        if ($previous_shift == 41) {
            $previous_date = ($FechaTabular - 1);
        } else {
            $previous_date = $FechaTabular;
        }

        $data = [];
        $results = $this->despachosModel->get_saldos_isla($CodigoEstacion, $previous_date, $previous_shift, $Isle, $FechaTabular, $Turno, $tabId);

        // Ahora vamos a obtener los saldos iniciales de la isla que se va a tabular
        foreach ($results as $key => $value) {
            if ($value['codisl'] == $Isle) {
                $data['Diferencia'] = number_format($value['Diferencia'], 2, '.', ',');
                $data['Isla'] = $value['Isla'];
            }
        }

        // Vamos a returnar los resultados en formato json
        echo json_encode($data);
    }

    function check_turno_status($Turno, $FechaTabular, $CodigoEstacion) {
        if (in_array($Turno, [21,31,41])) {
            $status = $this->tabulatorModel->check_turno_status((intval($Turno)-10), $FechaTabular, $CodigoEstacion);
        } else {
            $Turno = 41;
            $FechaAyer = date('Y-m-d', strtotime($FechaTabular . ' - 1 day'));
            $status = $this->tabulatorModel->check_turno_status($Turno, $FechaAyer, $CodigoEstacion);
        }

        if ($status) {
            json_output(['status' => 'open']);
        } else {
            json_output(['status' => 'closed']);
        }
    }

    function inventories() : void {
        // Primero verificamos si la variable $_GET['from'] está definida
        $from = $_GET['from'] ?? date('Y-m-d', strtotime('-1 day'));
        $until = $_GET['until'] ?? date('Y-m-d', strtotime('-1 day'));

        echo $this->twig->render($this->route . 'inventories.html', compact('from', 'until'));
    }

    function inventories_table() {
        $data = [];
        if ($inventories = $this->ventasModel->get_inventories(dateToInt($_GET['from']), dateToInt($_GET['until']))) {
            foreach ($inventories as $row) {
                $actions = '<a class="btn btn-primary" href="/operations/details/'. dateToInt($_GET['from']) .'/'. dateToInt($_GET['until']) .'/'. $row['codgas'] .'/'. $row['codprd'] .'" role="button" target="_blank"><svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-eye align-middle"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg></a>';
                $data[] = [
                    'ESTACION'     => $row['Estacion'],
                    'PRODUCTO'     => $row['Producto'],
                    'SALDOINICIAL' => $row['SaldoInicial'],
                    'COMPRAS'      => $row['Compras'],
                    'VENTAS'       => $row['Ventas'],
                    'SALDOFINAL'   => $row['SaldoFinal'],
                    'SALDOREAL'    => $row['SaldoReal'],
                    'MERMA'        => $row['Merma'],
                    'ACCIONES'     => $actions,
                ];
            }
        }

        json_output(array("data" => $data));
    }
    public function inventories_distributed_table() {
        ini_set('max_execution_time', 5000);
        ini_set('memory_limit', '1024M');
        set_time_limit(0);
        header('Content-Type: application/json');
        
        $data = [];
        
        try {
            // Preparar datos para enviar a la API de Python
            $postData = [
                'from' => dateToInt($_POST['from']),
                'until' => dateToInt($_POST['until'])
            ];

            // Inicializar cURL
            $ch = curl_init('http://192.168.0.109:82/api/inventarios/');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Accept: application/json'
            ));
            curl_setopt($ch, CURLOPT_TIMEOUT, 300); // Timeout de 5 minutos
            
            // Ejecutar y obtener respuesta
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200) {
                throw new Exception("Error en API Python: HTTP {$httpCode}");
            }

            $apiData = json_decode($response, true);
            
            if (!$apiData || !is_array($apiData)) {
                throw new Exception("Respuesta inválida de la API");
            }
            
            // Procesar la respuesta de la API
            foreach ($apiData as $estacion) {
                if (isset($estacion['Resultados']) && is_array($estacion['Resultados'])) {
                    foreach ($estacion['Resultados'] as $row) {
                        $actions = '<a class="btn btn-primary btn-sm" href="/operations/details_api/'. 
                                dateToInt($_POST['from']) .'/'. 
                                dateToInt($_POST['until']) .'/'. 
                                $estacion['Estacion'] .'/'. 
                                $row['codprd'] .'" role="button" target="_blank">
                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-eye align-middle">
                                    <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                    <circle cx="12" cy="12" r="3"></circle>
                                </svg>
                                </a>';
                        
                        $data[] = [
                            'ESTACION'     => $estacion['Nombre'] ?? $estacion['Estacion'],
                            'PRODUCTO'     => $row['Producto'] ?? '',
                            'SALDOINICIAL' => floatval($row['SaldoInicial'] ?? 0),
                            'COMPRAS'      => floatval($row['Compras'] ?? 0),
                            'VENTAS'       => floatval($row['Ventas'] ?? 0),
                            'SALDOFINAL'   => floatval($row['SaldoFinal'] ?? 0),
                            'SALDOREAL'    => floatval($row['SaldoReal'] ?? 0),
                            'MERMA'        => floatval($row['Merma'] ?? 0),
                            'ACCIONES'     => $actions,
                        ];
                    }
                }
            }
            
            echo json_encode(["data" => $data]);
            
        } catch (Exception $e) {
            error_log("Error en inventories_distributed_table: " . $e->getMessage());
            echo json_encode([
                "data" => [],
                "error" => $e->getMessage()
            ]);
        }
    }

    function details($from, $until, $codgas, $codprd) : void {
        $detail = 'inventories_details_table';
        echo $this->twig->render($this->route . 'details.html', compact('from', 'until', 'codgas', 'codprd','detail'));
    }
    function details_api($from, $until, $codgas, $codprd) : void {
        $detail = 'inventories_details_table_api';

        echo $this->twig->render($this->route . 'details.html', compact('from', 'until', 'codgas', 'codprd','detail'));
    }


    function inventories_details_table() {
        $data = [];
        $inventory = $this->ventasModel->get_details($_GET['from'], $_GET['until'], $_GET['codgas'], $_GET['codprd']);
        unset($inventory[0]);
        if ($inventory) {
            foreach($inventory as $row) {
                $data[] = array(
                    'FECHA'        => $row['Fecha'],
                    'ESTACION'     => $row['Estacion'],
                    'PRODUCTO'     => $row['Producto'],
                    'SALDOINICIAL' => $row['SdoInicial'],
                    'COMPRAS'      => $row['Compras'],
                    'VENTAS'       => $row['Ventas'],
                    'SALDO'        => $row['Saldo_Final'],
                    'SALDOREAL'    => $row['SaldoReal'],
                    'MERMA'        => $row['Merma']
                );
            }
        }
        json_output(array("data" => $data));
    }

    public function inventories_details_table_api() {
        $from  = intval($_GET['from']);
        $until = intval($_GET['until']);
        $codgas = intval($_GET['codgas']);
        $codprd = intval($_GET['codprd']);
       
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');
        set_time_limit(0);
        header('Content-Type: application/json');
        
        $data = [];
        
        try {
            // Preparar datos para enviar a la API de Python
            $postData = [
                'from' => $from,
                'until' => $until,
                'codgas' => $codgas,
                'codprd' => $codprd
            ];
           

            // Inicializar cURL
            $ch = curl_init('http://192.168.0.109:82/api/inventarios/detalles/');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Accept: application/json'
            ));
            curl_setopt($ch, CURLOPT_TIMEOUT, 120); // Timeout de 2 minutos
            
            // Ejecutar y obtener respuesta
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200) {
                throw new Exception("Error en API Python: HTTP {$httpCode}");
            }
            
            $apiData = json_decode($response, true);
            
            if (!$apiData || !isset($apiData['Resultados'])) {
                throw new Exception("Respuesta inválida de la API");
            }
            
            // Procesar la respuesta de la API
            $inventory = $apiData['Resultados'];
            
            // Remover el primer elemento si existe (equivalente a unset($inventory[0]))
            if (count($inventory) > 0 && isset($inventory[0])) {
                array_shift($inventory);
            }
            
            if ($inventory && count($inventory) > 0) {
                foreach ($inventory as $row) {
                    $data[] = [
                        'FECHA'        => $row['Fecha'] ?? '',
                        'ESTACION'     => $row['Estacion'] ?? '',
                        'PRODUCTO'     => $row['Producto'] ?? '',
                        'SALDOINICIAL' => floatval($row['SdoInicial'] ?? 0),
                        'COMPRAS'      => floatval($row['Compras'] ?? 0),
                        'VENTAS'       => floatval($row['Ventas'] ?? 0),
                        'SALDO'        => floatval($row['Saldo_Final'] ?? 0),
                        'SALDOREAL'    => floatval($row['SaldoReal'] ?? 0),
                        'MERMA'        => floatval($row['Merma'] ?? 0)
                    ];
                }
            }
            
            echo json_encode(["data" => $data]);
            
        } catch (Exception $e) {
            error_log("Error en inventories_details_table: " . $e->getMessage());
            echo json_encode([
                "data" => [],
                "error" => $e->getMessage()
            ]);
        }
    }
    public function SalesHourCash() : void {
        // Imprimimos el segmento de red del cliente
        $stations = $this->gasolinerasModel->get_active_stations();
        $stations= array_filter($stations, function($station) {
            return $station['cod'] != '0';
        });
        $stations = array_values($stations); // Reindexar el array después de filtrar
       
        echo $this->twig->render($this->route . 'SalesHourCash.html', compact('stations'));
    }

    function sales_cash_hour_table(){
        $dinamicColumns = $_POST['dinamicColumns'];
        $rows = $this->despachosModel->sales_cash_hour_table($_POST['fromDate'], $_POST['untilDate'], $_POST['codgas']);
        
        $data=[];
        foreach ($rows as $key => $row) {
            $entry=[];
                foreach ($dinamicColumns as $key => $column) {
                    $colun_name = $column['data'];

                    $entry[$colun_name] =  round($row[$colun_name],2);

                }
            $data[] = $entry;
        }
        echo json_encode(array("data" => $data));
    }

    public function get_estations() {
        $estations = $this->gasolinerasModel->get_estations_servidor();
        echo json_encode($estations);
    }
    public function sales_day_table(){
        $data = [];
        $from = $_POST['fromDate'];
        $until = $_POST['untilDate'];
        $shift = $_POST['shift'];
        $id_producto= $_POST['id_producto'];
        $estaciones = $this->gasolinerasModel->get_estations_servidor();
        $day=0;
        if ( $sales = $this->ventasModel->get_sales_day_product($from, $until,$shift,$id_producto,$estaciones)) {
            foreach($sales as $row) {
                $entry = [
                    'year'    => $row['year'],
                    'mounth'  => $row['mounth'],
                    'day'     => $row['day1'],
                    'turn'    => $row['turn'],
                    'product' => $row['product'],
                    'codprd'  => $row['codprd'],
                ];
                foreach ($estaciones as $estacion) {
                    $cod = $estacion['codigo'];

                    $entry[$cod] = round($row[$cod],3)  ?? 0;
                }
                $data[] = $entry;

            }
        }
        json_output(array("data" => $data));
    }
    public function sale_day_base_table() {
        if ($rows = $this->ventas->GetSalesDayTurnBase($_POST['fromDate'], $_POST['untilDate'], $_POST['zona'])) {
            foreach ($rows as $row) {
                $data[] = array(
                    'Fecha'         => $row['Fecha'],
                    'year'          => $row['year'],
                    'month'        => $row['month'],
                    'day'           => $row['day'],
                    'CodGasolinera' => $row['CodGasolinera'],
                    'turn'          => $row['turn'],
                    'VentasReales'  => number_format($row['VentasReales'], 2),
                    'Producto'      => $row['Producto'],
                    'Estacion'      => $row['Estacion'],
                );
            }
            $data = array("data" => $data);
            echo json_encode($data);
        } else {
            echo json_encode(["data" => []]); // Devuelve un array vacío si no hay datos
        }
    }
    public function sales_day_table_shif(){
        $data = [];
        $from = $_POST['fromDate'];
        $until = $_POST['untilDate'];
        $shift = $_POST['shift'];
        $id_producto= $_POST['id_producto'];
        $estaciones = $this->gasolinerasModel->get_estations_servidor();
        $day=0;
        if ( $sales = $this->ventasModel->get_sales_day_trn($from, $until,$shift,$id_producto,$estaciones)) {
            foreach($sales as $row) {
                $entry = [
                    'year'    => $row['year'],
                    'mounth'  => $row['mounth'],
                    'day'     => $row['day1'],
                    'turn'    => $row['turn'],
                ];
                foreach ($estaciones as $estacion) {
                    $cod = $estacion['codigo'];

                    $entry[$cod] = round($row[$cod],3)  ?? 0;
                }
                $data[] = $entry;

            }
        }
        json_output(array("data" => $data));
    }

    function ballot() {
        $codest = $_GET['codigoestacion'];
        $fecha = $_GET['fechatabular'];
        $turno = $_GET['turno'];
        $exchange_now = $_GET['exchange_now'];
        $tabId = $_GET['tabId'];
        $json = [
            'html'  => $this->twig->render($this->route . 'ballotTab.html', compact('codest', 'fecha', 'turno', 'exchange_now', 'tabId'))
        ];


        json_output($json);
    }

    function formBallot() {
        $rem = $_POST['rem'];
        $tipo = $_POST['tipo'];
        $cambio = $_POST['cambio'];
        $sello = $_POST['sello'];
        $fajilla = $_POST['fajilla'];
        $fecha = $_POST['fecha'];
        $turno = $_POST['turno'];
        $tabId = $_POST['tabId'];
        $codest = $_POST['codest'];

        $this->ballotModel->IdTabulador = $tabId;
        $this->ballotModel->NoRemision = $rem;
        $this->ballotModel->Moneda = $tipo;
        $this->ballotModel->CodEstacion = $codest;
        $this->ballotModel->TipoCambio = $cambio;
        $this->ballotModel->SeguriSello = $sello;
        $this->ballotModel->CantidadFajillas = $fajilla;
        $this->ballotModel->FechaCreacion = $fecha;
        $this->ballotModel->Turno = $turno;
        $this->ballotModel->Usuario = $_SESSION['tg_user']['Id'];

        if ($this->ballotModel->save()) {
            setFlashMessage('success', 'Se ha creado la papeleta correctamente');
        } else {
            setFlashMessage('error', 'No fue posible crear la papaleta');
        }
        redirect();
    }

    function getvalues ($tipo, $codest) {
        $res = $this->ballotModel->getvalues($tipo, $codest);
    }

    function ballot_table($tabId) {
        $data = [];
        $ballots = $this->ballotModel->get_ballots($tabId);

        // Por cada ballot
        foreach ($ballots as $ballot) {
            $data[] = [
                'NoRemision' => $ballot['NoRemision'],
                'Tipo' => $ballot['Moneda'],
                'Segurisello' => $ballot['SeguriSello'],
                'Fajillas' => $ballot['CantidadFajillas'],
                'Monto' => $ballot['Monto'],
                'Acciones' => '<a href="/operations/print_ballot/'. $ballot['Id'] .'" class="btn btn-sm btn-primary">Imprimir</a>'
            ];
        }

        return json_output(array("data" => $data));
    }
    
    function print_ballot($id) {
        $ballot = $this->ballotModel->get_ballot_by_id($id);

        if (empty($ballot)) {
            die('Error: No se encontró la papeleta con Id ' . htmlspecialchars($id));
        }

        $datosEstacion = $this->ballotModel->get_station_data($ballot[0]['CodEstacion']);

        if (empty($datosEstacion)) {
            die('Error: No se encontraron datos bancarios para la estación ' . htmlspecialchars($ballot[0]['CodEstacion']) . '. Verifique que exista un registro en BancoEstacion para esa estación.');
        }

        $tabulator = $this->tabulatorModel->get_tabulator($ballot[0]['IdTabulador']);
        $date = $tabulator['FechaTabular'];
        $formatDate = (new DateTime($date))->format('Y-m-d');
        $formatDate2 = (new DateTime($tabulator['FechaTabular']))->format('Ymd');
        $turno = strval($ballot[0]['Turno'])[0];

        $valores = $this->ballotModel->get_ballot_values($formatDate2, $turno, $ballot[0]['CodEstacion']);

        $moneda = ($ballot[0]['Moneda'] == 'MXN') ? ($valores[0] ?? null) : ($valores[1] ?? null);

        if (empty($moneda)) {
            die('Error: No se encontraron valores para el corte ' . htmlspecialchars($formatDate) . ', turno ' . htmlspecialchars($turno) . ', estación ' . htmlspecialchars($ballot[0]['CodEstacion']) . '. Verifique que existan valores registrados en ese corte.');
        }

        function numeroALetras($numero) {
            $formatter = new NumberFormatter("es", NumberFormatter::SPELLOUT);
            return ucfirst($formatter->format($numero));
        }


        $monto = $moneda['Monto'];
        $tipoCambio = $ballot[0]['TipoCambio'];
        $montoDolares = $monto / $tipoCambio;

        //si el monto es usd imprimir monto en letra de dlls
        if ($ballot[0]['Moneda'] == 'MXN') {
            $partes = explode('.', number_format($monto, 2, '.', ''));
            $parteEntera = (int) $partes[0];
            $parteDecimal = isset($partes[1]) ? $partes[1] : '00';
            $montoLetra = numeroALetras($parteEntera) . " con " . $parteDecimal . "/100 MN";
        } else {
            $partes = explode('.', number_format($montoDolares, 2, '.', ''));
            $parteEntera = (int) $partes[0];
            $parteDecimal = isset($partes[1]) ? $partes[1] : '00';
            $montoLetra = numeroALetras($parteEntera) . " con " . $parteDecimal . "/100 USD";
        }

        $pdf = new PDF_Code128();
        $pdf->AddPage('P');
        //$pdf->Image('_assets/images/papeletaDE.jpg', 0, 0, 210, 297, 'JPG');
        $pdf->SetFont('Arial','',9);
        $pdf->SetTextColor(0,0,0);

        $pdf->setxy(12, 27);
        $pdf->Cell(65.5,10,$datosEstacion[0]['NoCuenta'], 0, 0, 'L');

        if (in_array($ballot[0]['Turno'], [11,21])) {
            $pdf->setxy(73, 18);
            $pdf->Cell(65.5,10,'X', 0, 0, 'L');//MAT
        } elseif (in_array($ballot[0]['Turno'], [31,41])) {
            $pdf->setxy(97, 18);
            $pdf->Cell(65.5,10,'X', 0, 0, 'L');//VESP
        }

        $pdf->setxy(11, 18);
        $pdf->Cell(65.5, 10, $formatDate, 0, 0, 'L');
        $pdf->setxy(40, 18);
        $pdf->Cell(65.5, 10, substr($tabulator['FechaTabular'], 11, 5), 0, 0, 'L');
        $pdf->setxy(18, 36);
        $pdf->Cell(65.5,10,$datosEstacion[0]['EstacionNombre'], 0, 0, 'L');
        $pdf->setxy(17, 44);
        $pdf->Cell(65.5,10, mb_convert_encoding($datosEstacion[0]['Domicilio'], 'ISO-8859-1', 'UTF-8'), 0, 0, 'L');

        if ($ballot[0]['Moneda'] == 'MXN') {
            $pdf->setxy(58, 54);
            $pdf->Cell(65.5,10,"X", 0, 0, 'L');//MN
        } else {
            $pdf->setxy(80, 54);
            $pdf->Cell(65.5,10,"X", 0, 0, 'L');//USD
        }

        $pdf->setxy(52, 18);
        $pdf->Cell(65.5,10,"Turno:" . strval($ballot[0]['Turno'])[0], 0, 0, 'L');
        $pdf->setxy(140, 36);
        $pdf->Cell(65.5,10,"TC:" . number_format($tipoCambio, 2), 0, 0, 'L');
        $pdf->setxy(138, 29);
        $pdf->Cell(65.5,10,$ballot[0]['Id'], 0, 0, 'L');
        $pdf->setxy(15, 92);
        $pdf->Cell(65.5,10,$datosEstacion[0]['BancoNombre'], 0, 0, 'L');
        $pdf->setxy(15, 102);
        $pdf->Cell(150, 10, $datosEstacion[0]['Direccion'], 0, 0, 'L');
        $pdf->setxy(60, 120);
        $pdf->Cell(65.5,10,$ballot[0]['SeguriSello'], 0, 0, 'L');
        $pdf->setxy(20, 85);
        $pdf->Cell(65.5,10,$ballot[0]['CantidadFajillas'], 0, 0, 'L');
        $pdf->setxy(15, 74);
        $pdf->Cell(65.5, 10,"$" . number_format($monto, 2) . "MN", 0, 0, 'L');
        if ($ballot[0]['Moneda'] != 'MXN') {
            $pdf->setxy(50, 74);
            $pdf->Cell(65.5, 10,"$" . number_format($montoDolares, 2) . "USD", 0, 0, 'L');
        }
        $pdf->setxy(15, 62);
        $pdf->Cell(65.5, 10, mb_convert_encoding($montoLetra, 'ISO-8859-1', 'UTF-8'), 0, 0, 'L');
        $pdf->setxy(15, 133);
        $pdf->Cell(65.5,10,$_SESSION['tg_user']['Nombre'], 0, 0, 'L');
        $pdf->setxy(15, 137);
        $pdf->Cell(65.5,10,date('Y-m-d'), 0, 0, 'L');
        $pdf->setxy(15, 141);
        $pdf->Cell(65.5,10,date('H:i'), 0, 0, 'L');
        $pdf->Output();
    }

    // Método para renderizar la vista
    function tank_volume() {
        $all_stations = $this->estacionesModel->get_stations();
        $stations = array_filter($all_stations, fn($station) => !in_array($station['Codigo'], [0, 20]));
        echo $this->twig->render($this->route . 'tank_volume.html', compact('stations'));
    }

// Método para obtener tanques de una estación
    public function get_tanks() {
        ini_set('max_execution_time', 60);
        header('Content-Type: application/json');
        
        try {
            $postData = [
                'codgas' => $_POST['codgas'],
                'servidor' => $_POST['servidor'],
                'base' => $_POST['base']
            ];
            
            $ch = curl_init('http://192.168.0.109:82/api/tanques/estacion/');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Accept: application/json'
            ));
            curl_setopt($ch, CURLOPT_TIMEOUT, 30);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200) {
                throw new Exception("Error en API Python: HTTP {$httpCode}");
            }
            
            echo $response;
            
        } catch (Exception $e) {
            error_log("Error en get_tanks: " . $e->getMessage());
            echo json_encode([
                "tanks" => [],
                "error" => $e->getMessage()
            ]);
        }
    }

// Método para obtener volumen del tanque
    public function tank_volume_table() {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');
        set_time_limit(0);
        header('Content-Type: application/json');

        $data = [];

        try {
            $postData = [
                'codgas'    => $_POST['codgas'],
                'codtan'    => $_POST['codtan'],
                'from_date' => dateToInt($_POST['from_date']),
                'until_date'=> dateToInt($_POST['until_date']),
                ];
            $ch = curl_init('http://192.168.0.109:82/api/tanques/volumen_date/');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Accept: application/json'
            ));
            curl_setopt($ch, CURLOPT_TIMEOUT, 120);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200) {
                throw new Exception("Error en API Python: HTTP {$httpCode}");
            }
            
            $apiData = json_decode($response, true);
            
            if (!$apiData || !isset($apiData['Resultados'])) {
                throw new Exception("Respuesta inválida de la API");
            }
            
            $resultados = $apiData['Resultados'];
            
            if ($resultados && count($resultados) > 0) {
                foreach ($resultados as $row) {
                    $data[] = [
                        'FECHA'         => $row['fecha'] ?? '',
                        'HORA'          => $row['hora'] ?? '',
                        'PRODUCTO'      => $row['producto'] ?? '',
                        'VOLUMEN'       => floatval($row['vol'] ?? 0),
                        'VOLUMEN_CXT'   => floatval($row['volCxT'] ?? 0),
                        'AGUA'          => floatval($row['volh2o'] ?? 0),
                        'CAP_MAXIMA'    => floatval($row['capacidad_maxima'] ?? 0),
                        'CAP_OPERATIVA' => floatval($row['capacidad_operativa'] ?? 0),
                        'UTIL'          => floatval($row['util'] ?? 0),
                        'FONDAJE'       => floatval($row['fondage'] ?? 0),
                        'VOL_MINIMO'    => floatval($row['volumen_min'] ?? 0)
                    ];
                }
            }
            
            echo json_encode(["data" => $data]);
            
        } catch (Exception $e) {
            error_log("Error en tank_volume_table: " . $e->getMessage());
            echo json_encode([
                "data" => [],
                "error" => $e->getMessage()
            ]);
        }
    }

    public function tank_volume_bulk_table() {
        ini_set('max_execution_time', 300);
        ini_set('memory_limit', '512M');
        set_time_limit(0);
        header('Content-Type: application/json');

        $data = [];

        try {
            $codgas_list = isset($_POST['codgas_list']) ? (array) $_POST['codgas_list'] : [];
            if (empty($codgas_list)) {
                echo json_encode(["data" => [], "error" => "Debe seleccionar al menos una estación"]);
                return;
            }

            $postData = [
                'codgas_list' => array_map('intval', $codgas_list),
                'from_date'   => dateToInt($_POST['from_date']),
                'until_date'  => dateToInt($_POST['until_date']),
            ];

            $ch = curl_init('http://192.168.0.109:82/api/tanques/volumen_masivo/');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'Accept: application/json'
            ]);
            curl_setopt($ch, CURLOPT_TIMEOUT, 300);

            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($httpCode !== 200) {
                throw new Exception("Error en API Python: HTTP {$httpCode}");
            }

            $apiData = json_decode($response, true);

            if (!$apiData || !isset($apiData['Resultados'])) {
                throw new Exception("Respuesta inválida de la API");
            }

            foreach ($apiData['Resultados'] as $row) {
                $data[] = [
                    'ESTACION'      => $row['nombre_estacion'] ?? '',
                    'TANQUE'        => $row['numero_tan'] ?? '',
                    'FECHA'         => $row['fecha'] ?? '',
                    'HORA'          => $row['hora'] ?? '',
                    'PRODUCTO'      => $row['producto'] ?? '',
                    'VOLUMEN'       => floatval($row['vol'] ?? 0),
                    'VOLUMEN_CXT'   => floatval($row['volCxT'] ?? 0),
                    'AGUA'          => floatval($row['volh2o'] ?? 0),
                    'CAP_MAXIMA'    => floatval($row['capacidad_maxima'] ?? 0),
                    'CAP_OPERATIVA' => floatval($row['capacidad_operativa'] ?? 0),
                    'UTIL'          => floatval($row['util'] ?? 0),
                    'FONDAJE'       => floatval($row['fondage'] ?? 0),
                    'VOL_MINIMO'    => floatval($row['volumen_min'] ?? 0),
                ];
            }

            echo json_encode(["data" => $data]);

        } catch (Exception $e) {
            error_log("Error en tank_volume_bulk_table: " . $e->getMessage());
            echo json_encode([
                "data"  => [],
                "error" => $e->getMessage()
            ]);
        }
    }

    public function tank_consolidated_report() {
        ini_set('max_execution_time', 5000);
        ini_set('memory_limit', '1024M');
        set_time_limit(0);
        header('Content-Type: application/json');
        
        $data = [];
        
        try {
            $postData = [
                'from' => $_POST['from'],
                'until' => $_POST['until']
            ];
            
            $ch = curl_init('http://192.168.0.109:82/api/tanques/consolidado/');
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($postData));
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, array(
                'Content-Type: application/json',
                'Accept: application/json'
            ));
            curl_setopt($ch, CURLOPT_TIMEOUT, 300);
            
            $response = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            
            if ($httpCode !== 200) {
                throw new Exception("Error en API Python: HTTP {$httpCode}");
            }
            
            $apiData = json_decode($response, true);
            
            if (!$apiData || !is_array($apiData)) {
                throw new Exception("Respuesta inválida de la API");
            }
            
            foreach ($apiData as $row) {
                $data[] = [
                    'ESTACION'      => $row['Estacion'] ?? '',
                    'TANQUE'        => $row['numero_tan'] ?? 0,
                    'PRODUCTO'      => $row['producto'] ?? '',
                    'VOL_MAXIMO'    => floatval($row['vol_maximo'] ?? 0),
                    'VOL_MINIMO'    => floatval($row['vol_minimo'] ?? 0),
                    'VOL_PROMEDIO'  => floatval($row['vol_promedio'] ?? 0),
                    'CAP_MAXIMA'    => floatval($row['capacidad_maxima'] ?? 0),
                    'CAP_MINIMA'    => floatval($row['capacidad_minima'] ?? 0)
                ];
            }
            
            echo json_encode(["data" => $data]);
            
        } catch (Exception $e) {
            error_log("Error en tank_consolidated_report: " . $e->getMessage());
            echo json_encode([
                "data" => [],
                "error" => $e->getMessage()
            ]);
        }
    }

    function volumetric_sales() {
        echo $this->twig->render($this->route . 'volumetric_sales.html');
    }

    function volumetric_sales_json(): void {
        header('Content-Type: application/json');
        try {
            $rows = $this->xmlVsVentasModel->get_ventas_volumetricas();
            $data = [];
            $mesPasado = new DateTime('first day of last month');
            $desde     = $mesPasado->format('Y-m-01');
            $hasta     = $mesPasado->format('Y-m-t');
            foreach ($rows as $row) {
                $data[] = [
                    'grupo'                        => $row['grupo'],
                    'desde'                        => $desde,
                    'hasta'                        => $hasta,
                    'nombre_estacion'              => $row['nombre_estacion'],
                    'combustible'                  => $row['tipo_combustible'],
                    'volumen_total'                => $row['volumen_total'],
                    'venta_total'                  => $row['venta_total'],
                    'volumen_timbrado_corporativo' => $row['volumen_timbrado_corporativo'],
                    'volumen_timbrado_estacion'    => $row['volumen_timbrado_estacion'],
                    'dias_con_venta'               => $row['dias_con_venta'],
                    'monto_valido_mes'             => $row['monto_valido_mes'],
                    'monto_no_valido_mes'          => $row['monto_no_valido_mes'],
                    'transacciones_validas_mes'    => $row['transacciones_validas_mes'],
                    'transacciones_invalidas_mes'  => $row['transacciones_invalidas_mes'],
                    'total_transacciones'          => $row['total_transacciones'],
                ];
            }
            echo json_encode(['data' => $data]);
        } catch (Exception $e) {
            echo json_encode(['data' => [], 'error' => $e->getMessage()]);
        }
    }

    /* ===================================================================== */
    /* Clientes de contado (directo de cada estación, no está en SG12)       */
    /* ===================================================================== */

    function clientes_contado() : void {
        $stations = $this->estacionesModel->get_select_stations() ?: [];
        $estatus = ClientesModel::CONTADO_ESTATUS;
        // Catálogo c_RegimenFiscal agrupado para el <select> del modal (una sola fuente: ValidacionFiscal)
        $grupos = ['F' => 'Personas físicas', 'M' => 'Personas morales', 'FM' => 'Físicas y morales'];
        $regimenes = array_fill_keys(array_values($grupos), []);
        foreach (ValidacionFiscal::REGIMENES as $clave => [$descripcion, $aplica]) {
            $regimenes[$grupos[$aplica]][$clave] = $descripcion;
        }
        echo $this->twig->render($this->route . 'clientes_contado.html', compact('stations', 'estatus', 'regimenes'));
    }

    /**
     * Busca clientes de contado en UNA estación. La tabla Clientes de cada
     * estación tiene ~230k filas de tipval=0 (facturación de mostrador
     * acumulada desde 2022), así que nunca se consultan las 40 estaciones a
     * la vez ni se trae la tabla completa (ver ClientesModel::CONTADO_MAX_ROWS;
     * tronó memoria en producción al quitarle el límite). Si el resultado
     * llega exactamente al límite, se avisa al front que pudo haber más
     * registros sin traer.
     */
    function clientes_contado_search() : void {
        $codgas  = (int)($_POST['codgas'] ?? 0);
        $termino = trim($_POST['termino'] ?? '');
        // '' = todos; cualquier valor fuera de la lista también se toma como todos
        $estatusPost = $_POST['estatus'] ?? '';
        $estatus = (is_numeric($estatusPost) && array_key_exists((int)$estatusPost, ClientesModel::CONTADO_ESTATUS))
            ? (int)$estatusPost : null;

        if (!$codgas) {
            json_output(['data' => [], 'error' => 'Selecciona una estación.']);
            return;
        }
        if ($termino !== '' && mb_strlen($termino) < 3) {
            json_output(['data' => [], 'error' => 'Escribe al menos 3 caracteres para buscar, o déjalo vacío para ver todos los clientes.']);
            return;
        }

        $est = $this->clientesModel->get_estacion_conexion($codgas);
        if (!$est) {
            json_output(['data' => [], 'error' => 'Estación sin servidor/base de datos configurados.']);
            return;
        }

        $rows = $this->clientesModel->search_contado_por_estacion($est['Servidor'], $est['BaseDatos'], $termino, $estatus);
        if ($rows === false) {
            json_output(['data' => [], 'error' => 'No se pudo consultar la estación (¿está disponible el enlace?).']);
            return;
        }

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                'CodigoEstacion' => $codgas,
                'Estacion'       => $est['Nombre'],
                'Codigo'         => $r['cod'],
                'Nombre'         => $r['den'],
                'Domicilio'      => $r['dom'],
                'RFC'            => $r['rfc'],
                'RegimenFiscal'  => $r['regfis'],
                'CodigoPostal'   => $r['codpos'],
                'Telefono'       => $r['tel'],
                'Correo'         => $r['correo'],
                'Estatus'        => $r['estatus'],
                'CodigoEstatus'  => $r['codest'] === null ? null : (int)$r['codest'],
                'Registrado'     => $r['logfch'],
            ];
        }

        json_output([
            'data'      => $data,
            'truncated' => count($data) >= ClientesModel::CONTADO_MAX_ROWS,
        ]);
    }

    /**
     * Última factura de cada cliente (en cualquier estación) para la columna
     * "Última factura". Va en una petición aparte de clientes_contado_search
     * porque tarda varios segundos con 5000 clientes y no debe frenar la tabla.
     */
    function clientes_contado_facturas() : void {
        // Texto "1,2,3" y no codigos[]: 5000 elementos rebasan max_input_vars (1000)
        $codigos = array_slice(explode(',', (string)($_POST['codigos'] ?? '')), 0, ClientesModel::CONTADO_MAX_ROWS);
        $facturas = $this->clientesModel->get_ultima_factura_por_cliente($codigos);
        if ($facturas === false) {
            json_output(['data' => [], 'error' => 'No se pudo consultar la última factura de los clientes.']);
            return;
        }
        // Objeto {cod: factura}; json_encode de un arreglo vacío daría [] y el front espera objeto
        json_output(['data' => (object)$facturas]);
    }

    /** Detalle completo de una factura (encabezado + conceptos) para el modal de "Última factura". */
    function clientes_contado_factura() : void {
        $codgas = filter_var($_POST['codgas'] ?? null, FILTER_VALIDATE_INT);
        $nro    = filter_var($_POST['nro'] ?? null, FILTER_VALIDATE_INT);
        if ($codgas === false || $codgas < 0 || $nro === false || $nro <= 0) {
            json_output(['success' => false, 'message' => 'Factura inválida.']);
            return;
        }
        $factura = $this->clientesModel->get_factura_detalle($codgas, $nro);
        if ($factura === false) {
            json_output(['success' => false, 'message' => 'No se pudo consultar la factura. Intenta de nuevo.']);
            return;
        }
        if ($factura === null) {
            json_output(['success' => false, 'message' => 'No se encontró la factura.']);
            return;
        }
        json_output(['success' => true, 'data' => $factura]);
    }

    function edit_cliente_contado() : void {
        $codgas = (int)($_POST['codgas'] ?? 0);
        $cod    = (int)($_POST['cod'] ?? 0);
        $den    = (string)($_POST['den'] ?? '');
        $rfc    = trim((string)($_POST['rfc'] ?? ''));
        $regfis = (string)($_POST['regfis'] ?? '');
        $codpos = trim((string)($_POST['codpos'] ?? ''));
        $correo = (string)($_POST['correo'] ?? '');
        $codestPost = $_POST['codest'] ?? '';

        if (!$codgas || !$cod) {
            json_output(['success' => false, 'message' => 'Faltan datos requeridos (estación o código de cliente).']);
            return;
        }

        // Razón social: colapsa espacios múltiples y recorta extremos antes
        // de validar, para que "EMPRESA    SA " quede en "EMPRESA SA".
        $den = trim(preg_replace('/\s+/', ' ', $den));
        if ($den === '') {
            json_output(['success' => false, 'message' => 'La razón social no puede estar vacía.']);
            return;
        }
        if (mb_strlen($den) < 3 || mb_strlen($den) > 255) {
            json_output(['success' => false, 'message' => 'La razón social debe tener entre 3 y 255 caracteres.']);
            return;
        }
        if (!preg_match('/^[\p{L}0-9 &.,\-\/()\']+$/u', $den)) {
            json_output(['success' => false, 'message' => "La razón social tiene caracteres no permitidos. Solo letras, números, espacios y & . , - / ( ) '."]);
            return;
        }

        // RFC: reglas del SAT (ValidacionFiscal). Un "aviso" (p. ej. dígito
        // verificador que no cuadra) se permite guardar; un "error" no.
        $vRfc = ValidacionFiscal::rfc($rfc);
        if ($vRfc['nivel'] === 'error') {
            json_output(['success' => false, 'message' => 'El RFC no es válido: ' . lcfirst($vRfc['mensaje']) . '.']);
            return;
        }
        $rfc = $vRfc['rfc'];

        // Régimen fiscal: clave del catálogo del SAT y compatible con el RFC
        // (12 = moral, 13 = física, genérico = 616). Vacío se permite.
        $vRegimen = ValidacionFiscal::regimen($regfis, $rfc);
        if ($vRegimen['nivel'] === 'error') {
            json_output(['success' => false, 'message' => 'Régimen fiscal: ' . lcfirst($vRegimen['mensaje']) . '.']);
            return;
        }
        $regfis = $vRegimen['regimen'];

        // Código postal: numérico, de 2 a 5 dígitos
        if (!preg_match('/^[0-9]{2,5}$/', $codpos)) {
            json_output(['success' => false, 'message' => 'El código postal debe ser numérico, de 2 a 5 dígitos.']);
            return;
        }

        // Correos: varios separados por ; (vacío permitido). Se guardan normalizados.
        $vCorreo = ValidacionFiscal::correos($correo);
        if ($vCorreo['nivel'] === 'error') {
            json_output(['success' => false, 'message' => $vCorreo['mensaje'] . '.']);
            return;
        }
        $correo = $vCorreo['normalizado'];

        // Estatus: solo los valores conocidos (0 Activo, 1 Suspendido, -1 Deshabilitado)
        if (!is_numeric($codestPost) || !array_key_exists((int)$codestPost, ClientesModel::CONTADO_ESTATUS)) {
            json_output(['success' => false, 'message' => 'Elige un estatus válido (Activo, Suspendido o Deshabilitado).']);
            return;
        }
        $codest = (int)$codestPost;

        $result = $this->clientesModel->update_cliente_contado($codgas, $cod, $den, $rfc, $regfis, $codpos, $correo, $codest, (int)$_SESSION['tg_user']['Id']);
        if (!empty($result['success'])) {
            $result['correo'] = $correo; // el front refresca la fila con el valor normalizado
            $result['regfis'] = $regfis;
            $result['codest'] = $codest;
            $result['estatus'] = ClientesModel::CONTADO_ESTATUS[$codest];
        }
        json_output($result);
    }

    private function terminalUserCan(string $permission): bool {
        return isset($_SESSION['tg_user']['Id']) && $this->terminalInventoryModel->hasPermission((int)$_SESSION['tg_user']['Id'], $permission);
    }
    private function terminalSettings(): array {
        if ($this->terminalSettingsCache !== null) return $this->terminalSettingsCache;
        try { return $this->terminalSettingsCache=$this->terminalInventoryModel->getSettings(); }
        catch (Throwable $e) { error_log('No se pudo leer la configuración de incidencias de terminales: '.$e->getMessage()); return ['valeras_habilitadas'=>'']; }
    }
    private function terminalAssignedStation(): array|false {
        $stationId=(int)($_SESSION['tg_user']['IdEstacion'] ?? 0);
        if (in_array($stationId,[0,4,20],true)) return false;
        return $this->terminalInventoryModel->activeStation($stationId);
    }
    private function terminalTypeCatalog(): array {
        $types=['urovo'=>['label'=>'Urovo','logo'=>'UROVO','mojo'=>''],'verifone'=>['label'=>'Verifone','logo'=>'VERIFONE','mojo'=>'']];
        $brands=['ticketcard'=>'TicketCard','efecticard'=>'EfectiCard','inburgas'=>'INBURSA','sodexo'=>'sodexo','ultragas'=>'ULTRAGAS','mobil'=>'Mobil','eox'=>'EOX'];
        if ($this->terminalValerasCache===null) $this->terminalValerasCache=$this->terminalInventoryModel->valeraCatalog();
        foreach ($this->terminalValerasCache as $valera) {
            $code=(string)$valera['codigo'];
            $types[$code]=['label'=>(string)$valera['nombre'],'logo'=>$brands[$code] ?? mb_strtoupper(mb_substr((string)$valera['nombre'],0,10)),'mojo'=>(string)$valera['valor_mojo']];
        }
        return $types;
    }
    private function terminalValeraTypes(): array { $types=$this->terminalTypeCatalog(); unset($types['urovo']); return $types; }
    private function terminalTypes(): array {
        $catalog=$this->terminalTypeCatalog();
        $enabled=array_filter(array_map('trim',explode(',',(string)($this->terminalSettings()['valeras_habilitadas'] ?? ''))));
        $types=['urovo'=>$catalog['urovo']];
        foreach ($enabled as $type) if (isset($catalog[$type]) && $type!=='urovo') $types[$type]=$catalog[$type];
        return $types;
    }
    private function terminalExpectedTargets(array $targets, array $allowedTypes, bool $requireCompleteMatrix=false): array {
        $validated=[]; $seen=[];
        foreach ($targets as $target) {
            if (!is_array($target)) throw new InvalidArgumentException('Las metas por estación no son válidas.');
            $stationId=filter_var($target['station_id'] ?? null,FILTER_VALIDATE_INT);
            $type=trim((string)($target['tipo_terminal'] ?? $target['type'] ?? ''));
            $expected=filter_var($target['terminales_esperadas'] ?? $target['expected_count'] ?? null,FILTER_VALIDATE_INT);
            $key=$stationId.'|'.$type;
            if (!$stationId || $stationId<1 || !isset($allowedTypes[$type]) || $expected===false || $expected<0 || $expected>500 || isset($seen[$key]) || !$this->terminalInventoryModel->activeStation((int)$stationId)) throw new InvalidArgumentException('Estación, tipo o cantidad esperada inválida.');
            $seen[$key]=true;
            $validated[]=['station_id'=>(int)$stationId,'tipo_terminal'=>$type,'terminales_esperadas'=>(int)$expected];
        }
        if ($requireCompleteMatrix) {
            $stationIds=$this->terminalInventoryModel->activeStationIds();
            if (count($validated)!==count($stationIds)*count($allowedTypes)) throw new InvalidArgumentException('Capture una meta para cada estación y tipo de terminal habilitado.');
        }
        return $validated;
    }
    private function terminalBusinessTime(string $from, ?string $until=null): array {
        try {
            $timezone=new DateTimeZone('America/Ciudad_Juarez');
            $parse=function(string $value) use ($timezone): DateTimeImmutable {
                $hasTimezone=(bool)preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i',trim($value));
                $date=new DateTimeImmutable($value,$hasTimezone ? null : $timezone);
                return $date->setTimezone($timezone);
            };
            $start=$parse($from); $end=$until!==null ? $parse($until) : new DateTimeImmutable('now',$timezone);
        } catch (Throwable $e) { return ['dias_transcurridos'=>0,'horas_laborales'=>0.0]; }
        if ($start >= $end) return ['dias_transcurridos'=>0,'horas_laborales'=>0.0];
        $seconds=0;
        for ($day=$start->setTime(0,0); $day <= $end->setTime(0,0); $day=$day->modify('+1 day')) {
            if ((int)$day->format('N') > 5) continue;
            $windowStart=$day->setTime(8,0);
            $windowEnd=$day->setTime(18,0);
            $segmentStart=$start > $windowStart ? $start : $windowStart;
            $segmentEnd=$end < $windowEnd ? $end : $windowEnd;
            if ($segmentEnd > $segmentStart) $seconds += $segmentEnd->getTimestamp() - $segmentStart->getTimestamp();
        }
        // Count completed elapsed days; a few working minutes on the opening
        // day must not immediately appear as one full day.
        $days=intdiv($end->getTimestamp()-$start->getTimestamp(),86400);
        return ['dias_transcurridos'=>$days,'horas_laborales'=>round($seconds / 3600, 2)];
    }
    private function terminalLocalClosedAt(?string $value): ?string {
        if (!$value) return null;
        try {
            $timezone=new DateTimeZone('America/Ciudad_Juarez');
            $hasTimezone=(bool)preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i',trim($value));
            $date=new DateTimeImmutable($value,$hasTimezone ? null : $timezone);
            return $date->setTimezone($timezone)->format('Y-m-d H:i:s');
        } catch (Throwable $e) { return null; }
    }
    private function terminalValeraCode(string $value): string {
        $value=mb_strtolower(trim($value),'UTF-8');
        $value=strtr($value,['á'=>'a','é'=>'e','í'=>'i','ó'=>'o','ú'=>'u','ü'=>'u','ñ'=>'n']);
        return substr((string)preg_replace('/[^a-z0-9]+/','',$value),0,20);
    }
    private function syncTerminalIncidents(int $stationId, string $origin): void {
        try {
            $service=new MojoTerminalTicketsService();
            foreach ($this->terminalInventoryModel->activeIncidents($stationId) as $incident) {
                $previous=(string)($incident['estado_local'] ?? $incident['estado_mojo']);
                try {
                    $ticket=$service->getTicket((int)$incident['ticket_mojo_id']);
                    $state=$service->localState($ticket,$previous);
                    $data=$service->incidentDataFromTicket($ticket,(string)$incident['tipo_terminal']);
                    $closedAt=$state==='Closed' ? ($this->terminalLocalClosedAt($ticket['closed_on'] ?? $ticket['solved_on'] ?? null) ?? (new DateTimeImmutable('now',new DateTimeZone('America/Ciudad_Juarez')))->format('Y-m-d H:i:s')) : null;
                    $this->terminalInventoryModel->updateTicketState((int)$incident['id'],$previous,$state,$closedAt,$state==='Closed' ? $service->closedByFromTicket($ticket) : null,$origin,$data['serial_urovo'] ?? null);
                } catch (Throwable $e) { $this->terminalInventoryModel->recordIncidentSyncFailure((int)$incident['id'],$previous,$origin,$e->getMessage()); error_log('No se sincronizó ticket Mojo #'.$incident['ticket_mojo_id'].': '.$e->getMessage()); }
            }
        } catch (Throwable $e) { error_log('No se sincronizaron incidencias de terminales: '.$e->getMessage()); }
    }
    private function terminalJsonError(string $message, int $status=422): void { http_response_code($status); json_output(['success'=>false,'message'=>$message]); }
    public function terminal_inventory(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION)) { http_response_code(403); echo 'No cuenta con permiso para registrar incidencias de terminales.'; return; }
        $stationId=(int)($_SESSION['tg_user']['IdEstacion'] ?? 0); $station=$this->terminalAssignedStation();
        if (!$station) { echo 'El usuario no tiene una estación válida asignada.'; return; }
        $monthStart=(new DateTimeImmutable('now',new DateTimeZone('America/Ciudad_Juarez')))->modify('first day of this month')->setTime(0,0);
        $nextMonth=$monthStart->modify('+1 month');
        $active=$this->terminalInventoryModel->activeIncidents($stationId); $types=$this->terminalTypes();
        $closed=$this->terminalInventoryModel->closedIncidentsForMonth($stationId,$monthStart->format('Y-m-d H:i:s'),$nextMonth->format('Y-m-d H:i:s'));
        echo $this->twig->render($this->route.'terminal_inventory.html', ['station'=>$station,'types'=>$types,'activeIncidents'=>$active,'closedIncidents'=>$closed,'currentMonth'=>$monthStart->format('Y-m'),'expectedCounts'=>$this->terminalInventoryModel->stationExpectedCounts($stationId,array_keys($types)),'canReport'=>$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION),'canStationReport'=>$this->terminalUserCan(TerminalInventoryModel::STATION_REPORT_PERMISSION),'canStockReport'=>$this->terminalUserCan(TerminalInventoryModel::STOCK_REPORT_PERMISSION)]);
    }

    /** Operations module for transferring station assignments between station managers. */
    public function station_transfer(): void {
        if (!authorized(101)) { http_response_code(403); echo 'No cuenta con permiso para administrar cambios de estación.'; return; }
        try {
            if (empty($_SESSION['station_transfer_csrf'])) {
                $_SESSION['station_transfer_csrf'] = bin2hex(random_bytes(32));
            }
            $csrf_token = $_SESSION['station_transfer_csrf'];
            $users = $this->stationTransferModel->candidates();
            $stations = $this->stationTransferModel->activeStations();
            echo $this->twig->render($this->route . 'station_transfer.html', compact('users', 'stations', 'csrf_token'));
        } catch (Throwable $e) {
            error_log('No se pudo abrir cambios de estación: ' . $e->getMessage());
            http_response_code(500); echo 'No fue posible cargar los cambios de estación.';
        }
    }

    public function station_transfer_users(): void {
        if (!authorized(101)) { http_response_code(403); json_output(['success'=>false,'message'=>'Sin autorización.']); return; }
        try { json_output(['success'=>true,'users'=>$this->stationTransferModel->candidates()]); }
        catch (Throwable $e) { error_log('No se pudo consultar usuarios para cambio de estación: '.$e->getMessage()); http_response_code(500); json_output(['success'=>false,'message'=>'No fue posible cargar los usuarios.']); }
    }

    public function station_transfer_history(): void {
        if (!authorized(101)) { http_response_code(403); json_output(['success'=>false,'message'=>'Sin autorización.']); return; }
        $userId=filter_var($_GET['user_id'] ?? null,FILTER_VALIDATE_INT);
        if (!$userId || $userId<1) { http_response_code(422); json_output(['success'=>false,'message'=>'Usuario inválido.']); return; }
        try { json_output(['success'=>true,'history'=>$this->stationTransferModel->history((int)$userId)]); }
        catch (Throwable $e) { error_log('No se pudo consultar historial de cambio de estación: '.$e->getMessage()); http_response_code(500); json_output(['success'=>false,'message'=>'No fue posible cargar el historial.']); }
    }

    public function station_transfer_save(): void {
        if (!authorized(101)) { http_response_code(403); json_output(['success'=>false,'message'=>'Sin autorización.']); return; }
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); json_output(['success'=>false,'message'=>'Método no permitido.']); return; }
        $csrfToken = (string)($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $sessionToken = (string)($_SESSION['station_transfer_csrf'] ?? '');
        if ($sessionToken === '' || $csrfToken === '' || !hash_equals($sessionToken, $csrfToken)) {
            http_response_code(403); json_output(['success'=>false,'message'=>'La sesión del formulario venció. Actualiza la página e inténtalo de nuevo.']); return;
        }
        $operation=trim((string)($_POST['operation'] ?? ''));
        $userId=filter_var($_POST['user_id'] ?? null,FILTER_VALIDATE_INT);
        $otherRaw=$_POST['other_user_id'] ?? null;
        $otherUserId=($otherRaw === null || $otherRaw === '') ? null : filter_var($otherRaw,FILTER_VALIDATE_INT);
        $stationRaw=$_POST['station_id'] ?? null;
        $stationId=($stationRaw === null || $stationRaw === '') ? null : filter_var($stationRaw,FILTER_VALIDATE_INT);
        if (!$userId || $userId<1 || ($otherRaw !== null && $otherRaw !== '' && (!$otherUserId || $otherUserId<1)) || ($stationRaw !== null && $stationRaw !== '' && (!$stationId || $stationId<1))) {
            http_response_code(422); json_output(['success'=>false,'message'=>'Los datos enviados no son válidos.']); return;
        }
        try {
            $this->stationTransferModel->save($operation,(int)$userId,$otherUserId ? (int)$otherUserId : null,$stationId ? (int)$stationId : null,(int)($_SESSION['tg_user']['Id'] ?? 0));
            json_output(['success'=>true]);
        } catch (InvalidArgumentException $e) { http_response_code(422); json_output(['success'=>false,'message'=>$e->getMessage()]); }
        catch (Throwable $e) { error_log('No se pudo guardar cambio de estación: '.$e->getMessage()); http_response_code(500); json_output(['success'=>false,'message'=>'No fue posible guardar el cambio de estación.']); }
    }

    public function terminal_inventory_snapshot(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '')!=='GET') { $this->terminalJsonError('Método no permitido.',405); return; }
        if (!$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION)) { $this->terminalJsonError('Sin autorización.',403); return; }
        $station=$this->terminalAssignedStation();
        if (!$station) { $this->terminalJsonError('El usuario no tiene una estación válida asignada.',403); return; }
        $stationId=(int)$station['Codigo'];
        $monthStart=(new DateTimeImmutable('now',new DateTimeZone('America/Ciudad_Juarez')))->modify('first day of this month')->setTime(0,0);
        $nextMonth=$monthStart->modify('+1 month');
        $types=$this->terminalTypes();
        json_output([
            'success'=>true,
            'active'=>$this->terminalInventoryModel->activeIncidents($stationId),
            'closed'=>$this->terminalInventoryModel->closedIncidentsForMonth($stationId,$monthStart->format('Y-m-d H:i:s'),$nextMonth->format('Y-m-d H:i:s')),
            'expectedCounts'=>$this->terminalInventoryModel->stationExpectedCounts($stationId,array_keys($types)),
            'currentMonth'=>$monthStart->format('Y-m'),
        ]);
    }
    public function terminal_ticket_validate(): void {
        $this->terminalJsonError('La vinculación de tickets existentes fue retirada. Registrar una incidencia crea un ticket nuevo en Mojo.',410);
    }
    public function terminal_ticket_candidates(): void {
        $this->terminalJsonError('La vinculación de tickets existentes fue retirada. Registrar una incidencia crea un ticket nuevo en Mojo.',410);
    }
    public function terminal_ticket_create(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION)) { $this->terminalJsonError('Sin autorización.',403); return; }
        $type=(string)($_POST['type'] ?? ''); $description=$type==='urovo' ? '' : trim((string)($_POST['description'] ?? '')); $urovoProblem=$type==='urovo' ? ($_POST['urovo_problem'] ?? null) : ''; $problem=$type==='urovo' ? 'Terminal Urovo' : trim((string)($_POST['problem'] ?? '')); $urovoSerial=trim((string)($_POST['serial_urovo'] ?? $_POST['urovo_serial'] ?? ''));
        $requestKey=strtolower(trim((string)($_POST['request_key'] ?? '')));
        $urovoProblems=['Pantalla quebrada','Pantalla Negra','Carcasa Exterior','Puerto de Carga ( Punta )','Usb dañado','Falta Bateria','Touch','Modo Seguro','Impresora','Tapa de impresora','Boton de encendido','Tapa de bateria','Lector de Tarjetas','Otro'];
        if (!preg_match('/^[a-f0-9-]{16,64}$/',$requestKey) || !isset($this->terminalTypes()[$type])) { $this->terminalJsonError('Revise tipo, descripción y clave de solicitud.'); return; }
        if ($type==='urovo') {
            if (!is_array($urovoProblem) || $urovoProblem===[]) { $this->terminalJsonError('Seleccione al menos un problema válido para UROVO.'); return; }
            foreach ($urovoProblem as $selectedProblem) {
                if (!is_string($selectedProblem) || !in_array($selectedProblem,$urovoProblems,true)) { $this->terminalJsonError('Seleccione problemas válidos para UROVO.'); return; }
            }
            if (count(array_unique($urovoProblem,SORT_STRING))!==count($urovoProblem)) { $this->terminalJsonError('No repita problemas UROVO.'); return; }
            $urovoOtherDetail=$_POST['urovo_other_detail'] ?? '';
            if (!is_string($urovoOtherDetail)) { $this->terminalJsonError('Describa el problema UROVO seleccionado como Otro.'); return; }
            $urovoOtherDetail=trim($urovoOtherDetail);
            if (in_array('Otro',$urovoProblem,true) && $urovoOtherDetail==='') { $this->terminalJsonError('Describa el problema UROVO seleccionado como Otro.'); return; }
            $description=implode(', ',array_map(static fn($selectedProblem)=>$selectedProblem==='Otro' ? 'Otro: '.$urovoOtherDetail : $selectedProblem,$urovoProblem));
            if (mb_strlen($description)>250) { $this->terminalJsonError('La descripción UROVO completa no puede exceder 250 caracteres.'); return; }
        } elseif ($description==='' || mb_strlen($description)>250) { $this->terminalJsonError('Revise tipo, descripción, correo y clave de solicitud.'); return; }
        if ($type==='urovo' && ($urovoSerial==='' || mb_strlen($urovoSerial)>100)) { $this->terminalJsonError('Capture el número de serie UROVO (máximo 100 caracteres).'); return; }
        if ($type==='verifone' && !in_array($problem,MojoTerminalTicketsService::verifoneProblems(),true)) { $this->terminalJsonError('Seleccione un problema válido para Verifone.'); return; }
        if (!in_array($type,['urovo','verifone'],true) && (!trim($_POST['provider_folio'] ?? '') || !($_POST['provider_date'] ?? ''))) { $this->terminalJsonError('Valeras requiere folio y fecha de reporte al proveedor.'); return; }
        $station=$this->terminalAssignedStation();
        if (!$station) { $this->terminalJsonError('El usuario no tiene una estación válida asignada.'); return; }
        $mojoUserId=(int)($station['mojo_user_id'] ?? 0);
        if ($mojoUserId<1) { $this->terminalJsonError('La estación no tiene configurado un usuario de Mojo. Solicite la asignación en la configuración de Estaciones.'); return; }
        $stationEmail=trim((string)($station['email'] ?? ''));
        if (!filter_var($stationEmail,FILTER_VALIDATE_EMAIL)) { $this->terminalJsonError('La estación no tiene configurado un correo válido de Mojo. Solicite la corrección en la configuración de Estaciones.'); return; }
        $incidentData=['type'=>$type,'description'=>$description,'problem'=>$problem,'urovo_problem'=>$urovoProblem,'provider_folio'=>trim((string)($_POST['provider_folio'] ?? '')),'provider_date'=>(string)($_POST['provider_date'] ?? ''),'serial_urovo'=>$urovoSerial];
        $payloadHash=hash('sha256',json_encode($incidentData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        $stationId=(int)$station['Codigo']; $userId=(int)$_SESSION['tg_user']['Id']; $userEmail=(string)$_SESSION['tg_user']['Correo'];
        try {
            $this->terminalInventoryModel->lockIncidentRequest($requestKey);
            $request=$this->terminalInventoryModel->startIncidentRequest($requestKey,$stationId,$userId,$payloadHash,json_encode($incidentData,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
            if (($request['estado'] ?? '')==='completada' && !empty($request['incidencia_id'])) {
                $saved=$this->terminalInventoryModel->incidentById((int)$request['incidencia_id']);
                if ($saved) { json_output(['success'=>true,'ticket_id'=>(int)$saved['ticket_mojo_id'],'incident'=>$saved,'replayed'=>true]); return; }
            }
            $already=$this->terminalInventoryModel->activeIncidents($stationId);
            if (count(array_filter($already,static fn($row)=>(string)($row['estado_local'] ?? '')==='Solved'))>0) {
                $this->terminalJsonError('La estación tiene incidencias resueltas pendientes de cierre. Cierre, reabra o responda a esas incidencias antes de registrar un ticket nuevo.',409);
                return;
            }
            $types=$this->terminalTypes(); $expected=$this->terminalInventoryModel->stationExpectedCounts($stationId,array_keys($types));
            $pendingRequestTicket=(int)($request['ticket_mojo_id'] ?? 0);
            $service=new MojoTerminalTicketsService(); $ticket=null;
            if ($pendingRequestTicket>0) $ticket=$service->getTicket($pendingRequestTicket);
            else $ticket=$service->findByRequestKey($requestKey);
            if (!$ticket) {
                if (count(array_filter($already,fn($row)=>$row['tipo_terminal']===$type)) >= (int)($expected[$type] ?? 0)) { $this->terminalJsonError('No hay stock disponible para registrar otra incidencia de este tipo.'); return; }
                $info=$types[$type];
                $ticket=$service->create(['type'=>$type,'label'=>$info['label'],'mojo_type'=>$info['mojo'],'problem'=>$problem,'description'=>$description,'provider_folio'=>$incidentData['provider_folio'],'provider_date'=>$incidentData['provider_date'],'serial_urovo'=>$urovoSerial,'request_key'=>$requestKey],$mojoUserId,$stationEmail,(string)$station['Nombre']);
            }
            $ticketId=(int)($ticket['id'] ?? 0);
            if ($ticketId<1) throw new RuntimeException('Mojo no devolvió un número de ticket.');
            $this->terminalInventoryModel->setIncidentRequestTicket($requestKey,$ticketId);
            $opened=$ticket['created_on'] ?? date('c');
            $date=strtotime((string)$opened); $openedAt=$date ? date('Y-m-d H:i:s',$date) : date('Y-m-d H:i:s');
            $incidentId=$this->terminalInventoryModel->completeIncidentRequest($requestKey,[$stationId,$type,$ticketId,'Abierta',$openedAt,$incidentData['provider_folio'] ?: null,$incidentData['provider_date'] ?: null,$description,0,$urovoSerial ?: null,$userId,$userEmail]);
            $saved=$this->terminalInventoryModel->incidentById($incidentId);
            json_output(['success'=>true,'ticket_id'=>$ticketId,'incident'=>$saved]);
        } catch (InvalidArgumentException $e) { $this->terminalJsonError($e->getMessage()); }
        catch (Throwable $e) {
            try { $this->terminalInventoryModel->recordIncidentError($requestKey,$e->getMessage()); } catch (Throwable $ignored) {}
            error_log('No se pudo completar incidencia MOJO '.$requestKey.': '.$e->getMessage());
            if (preg_match('/^MOJO_HTTP_(\d{3})(?::\s*(.*))?$/s',$e->getMessage(),$apiError)) {
                $status=(int)$apiError[1];
                $message=in_array($status,[401,403],true)
                    ? 'La integración no está autorizada para completar la operación con Mojo. Solicite a soporte revisar su configuración.'
                    : 'No se pudo completar la operación con Mojo (HTTP '.$status.'). Mantenga esta ventana abierta y reintente para conciliar la misma solicitud.';
                $this->terminalJsonError($message,502);
                return;
            }
            $this->terminalJsonError('No se pudo confirmar el registro local. Reintente la misma solicitud para conciliar el ticket MOJO sin duplicarlo.',503);
        }
    }
    public function terminal_inventory_save(): void {
        $this->terminalJsonError('El guardado semanal fue retirado. Las incidencias se registran al crear su ticket MOJO.',410);
    }
    public function terminal_incident_confirm(): void {
        $this->terminalJsonError('La confirmación manual fue retirada. Los tickets pasan a Solved y se cierran desde la lista de incidencias.',410);
    }
    private function terminalIsTextUpload(string $path): bool {
        $contents=file_get_contents($path);
        if ($contents===false) return false;
        if (str_starts_with($contents,"\xFF\xFE")) { if (!mb_check_encoding(substr($contents,2),'UTF-16LE')) return false; $contents=mb_convert_encoding(substr($contents,2),'UTF-8','UTF-16LE'); }
        elseif (str_starts_with($contents,"\xFE\xFF")) { if (!mb_check_encoding(substr($contents,2),'UTF-16BE')) return false; $contents=mb_convert_encoding(substr($contents,2),'UTF-8','UTF-16BE'); }
        if (str_starts_with($contents,"\xEF\xBB\xBF")) $contents=substr($contents,3);
        return !str_contains($contents,"\0")
            && mb_check_encoding($contents,'UTF-8')
            && !preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$contents);
    }
    private function terminalTechnicianUploads(): array {
        $bundle=$_FILES['attachments'] ?? null;
        if (!is_array($bundle) || !isset($bundle['name'])) return [];
        $names=is_array($bundle['name']) ? $bundle['name'] : [$bundle['name']];
        if (count($names)>5) throw new InvalidArgumentException('Adjunta un máximo de 5 archivos por envío.');
        $allowed=[
            'pdf'=>['application/pdf'],
            'png'=>['image/png'],
            'jpg'=>['image/jpeg'], 'jpeg'=>['image/jpeg'],
            'webp'=>['image/webp'],
            'doc'=>['application/msword','application/x-ole-storage','application/vnd.ms-office'],
            'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip','application/x-zip'],
            'xls'=>['application/vnd.ms-excel','application/x-ole-storage','application/vnd.ms-office'],
            'xlsx'=>['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet','application/zip','application/x-zip'],
            'txt'=>['text/plain'],
            'csv'=>['text/plain','text/csv','application/csv','application/vnd.ms-excel'],
        ];
        $finfo=new finfo(FILEINFO_MIME_TYPE); $files=[]; $totalSize=0;
        foreach ($names as $index=>$originalName) {
            $error=(int)($bundle['error'][$index] ?? $bundle['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error===UPLOAD_ERR_NO_FILE) continue;
            if ($error!==UPLOAD_ERR_OK) throw new InvalidArgumentException('Uno de los archivos no terminó de subirse. Intenta de nuevo.');
            $tmp=(string)($bundle['tmp_name'][$index] ?? $bundle['tmp_name'] ?? '');
            $name=basename(str_replace(["\\","\r","\n"],['/','',''],(string)$originalName));
            $size=(int)($bundle['size'][$index] ?? $bundle['size'] ?? 0); $extension=strtolower(pathinfo($name,PATHINFO_EXTENSION));
            if (!is_uploaded_file($tmp) || $size<1 || $size>10*1024*1024) throw new InvalidArgumentException('Cada archivo debe pesar menos de 10 MB.');
            $totalSize+=$size;
            if ($totalSize>25*1024*1024) throw new InvalidArgumentException('El total de archivos no debe superar 25 MB.');
            $mime=(string)$finfo->file($tmp);
            $validMime=isset($allowed[$extension]) && in_array($mime,$allowed[$extension],true);
            // Algunos sistemas identifican archivos .txt/.csv válidos como
            // application/octet-stream; aceptar sólo si el contenido es texto.
            if (!$validMime && in_array($extension,['txt','csv'],true) && in_array($mime,['application/octet-stream','application/x-empty'],true)) {
                $validMime=$this->terminalIsTextUpload($tmp);
                if ($validMime) $mime=$extension==='csv'?'text/csv':'text/plain';
            }
            if (!$validMime) throw new InvalidArgumentException('Tipo de archivo no permitido. Usa PDF, imagen, Word, Excel, TXT o CSV.');
            $safeName=preg_replace('/[^\pL\pN._ -]/u','_', $name) ?: 'archivo.'.$extension;
            $files[]=['tmp'=>$tmp,'name'=>$safeName,'mime'=>$mime,'size'=>$size];
        }
        return $files;
    }
    public function terminal_incident_action(): void {
        $station=$this->terminalAssignedStation(); $incidentId=filter_var($_POST['incident_id'] ?? null,FILTER_VALIDATE_INT); $action=(string)($_POST['action'] ?? '');
        $canManage=$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION);
        $canReopenClosed=$action==='reopen' && $this->terminalUserCan(TerminalInventoryModel::STATION_REPORT_PERMISSION);
        if (!$canManage && !$canReopenClosed) { $this->terminalJsonError('Sin autorización.',403); return; }
        if (!$station || !$incidentId || $incidentId<1 || !in_array($action,['close','reply','reopen'],true)) { $this->terminalJsonError('Incidencia u operación inválida.'); return; }
        $incident=$this->terminalInventoryModel->incidentForStation((int)$incidentId,(int)$station['Codigo']);
        $oldState=(string)($incident['estado_local'] ?? '');
        if (!$incident || (!$canManage && $oldState!=='Closed') || ($oldState==='Closed' && $action!=='reopen') || ($action==='close' && !in_array($oldState,['Abierta','Reabierta','Solved'],true)) || ($action==='reopen' && !in_array($oldState,['Solved','Closed'],true))) { $this->terminalJsonError('La acción no está disponible para el estado actual del ticket.'); return; }
        $message=trim((string)($_POST['message'] ?? ''));
        $existingNoteId=filter_var($_POST['note_id'] ?? 0,FILTER_VALIDATE_INT) ?: 0;
        try { $uploads=$action==='reply' ? $this->terminalTechnicianUploads() : []; }
        catch (InvalidArgumentException $e) { $this->terminalJsonError($e->getMessage(),422); return; }
        if ($action==='reply' && (($message==='' && !$uploads) || ($existingNoteId>0 && $message!=='') || mb_strlen($message)>1000)) { $this->terminalJsonError('Escribe un mensaje o adjunta archivos; si estás reintentando adjuntos, deja el mensaje vacío.',422); return; }
        $replyCreated=false;
        try {
            $service=new MojoTerminalTicketsService(); $ticketId=(int)$incident['ticket_mojo_id'];
            $failedFiles=[]; $uploadedCount=0; $reopenFailure='';
            if ($action==='close') $service->closeTicket($ticketId);
            elseif ($action==='reopen') $service->reopenTicket($ticketId);
            else {
                if ($existingNoteId>0) {
                    $matchingNote=array_filter($service->getTechnicianNotes($ticketId),static fn($item)=>(int)$item['id']===$existingNoteId);
                    if (!$matchingNote) { $this->terminalJsonError('La nota para adjuntar esos archivos ya no está disponible. Actualiza el ticket y envía un mensaje nuevo.',422); return; }
                    $noteId=$existingNoteId;
                } else {
                    $sender=trim((string)($_SESSION['tg_user']['Nombre'] ?? $_SESSION['tg_user']['Usuario'] ?? 'Usuario de estación'));
                    $senderEmail=trim((string)($_SESSION['tg_user']['Correo'] ?? ''));
                    $noteBody='Enviado desde el Portal TotalGas por '.$sender.($senderEmail!==''?' ('.$senderEmail.')':'').' · Estación '.trim((string)($station['Nombre'] ?? '')).":".PHP_EOL.($message!=='' ? $message : 'Se adjuntó documentación desde el portal.');
                    $note=$service->addTechnicianNote($ticketId,$noteBody); $noteId=(int)($note['id'] ?? 0);
                }
                if ($noteId<1) throw new RuntimeException('MOJO no devolvió el identificador de la nota técnica.');
                $replyCreated=true;
                foreach ($uploads as $file) {
                    try { $service->uploadTechnicianAttachment($ticketId,$noteId,new CURLFile($file['tmp'],$file['mime'],$file['name'])); $uploadedCount++; }
                    catch (Throwable $uploadError) { $failedFiles[]=$file['name']; error_log('No se pudo adjuntar '.$file['name'].' al ticket MOJO '.$ticketId.': '.$uploadError->getMessage()); }
                }
                if ($oldState==='Solved') {
                    try { $service->reopenTicket($ticketId); }
                    catch (Throwable $reopenError) { $reopenFailure='El mensaje llegó al técnico, pero el ticket sigue resuelto. Puedes reabrirlo con el botón correspondiente.'; error_log('No se pudo reabrir el ticket MOJO '.$ticketId.' después de enviar una nota: '.$reopenError->getMessage()); }
                }
            }
            if ($action==='reply') {
                try { $ticket=$service->getTicket($ticketId); $newState=$service->localState($ticket,$oldState); }
                catch (Throwable $refreshError) { $ticket=[]; $newState=$oldState==='Solved' && $reopenFailure==='' ? 'Reabierta' : $oldState; error_log('La nota se guardó en MOJO pero no se pudo refrescar el estado del ticket '.$ticketId.': '.$refreshError->getMessage()); }
            } else { $ticket=$service->getTicket($ticketId); $newState=$service->localState($ticket,$oldState); }
            if ($action==='close' && $newState!=='Closed') throw new RuntimeException('Mojo no confirmó el cierre del ticket.');
            if ($action==='reopen' && !in_array($newState,['Abierta','Reabierta'],true)) throw new RuntimeException('Mojo no confirmó la reapertura del ticket.');
            if ($action==='reply' && $oldState==='Solved' && $reopenFailure==='' && !in_array($newState,['Abierta','Reabierta'],true)) $reopenFailure='El mensaje llegó al técnico, pero no se confirmó la reapertura. Revisa el estado antes de intentarlo de nuevo.';
            $auditMessage=$action==='reply' ? ($message!==''?$message:'Adjuntos enviados al técnico: '.implode(', ',array_column($uploads,'name'))) : ($action==='close' ? 'Cierre confirmado por el usuario de estación.' : 'Ticket reabierto por el usuario de estación.');
            $juarezNow=new DateTimeImmutable('now',new DateTimeZone('America/Ciudad_Juarez'));
            $closedAt=$newState==='Closed' ? ($this->terminalLocalClosedAt($ticket['closed_on'] ?? null) ?? $juarezNow->format('Y-m-d H:i:s')) : null;
            $closedByMojo=$newState==='Closed' ? $service->closedByFromTicket($ticket) : null;
            if ($action==='close') {
                $monthStart=$juarezNow->modify('first day of this month')->setTime(0,0);
                $nextMonth=$monthStart->modify('+1 month');
            }
            $this->terminalInventoryModel->updateTicketState((int)$incident['id'],$oldState,$newState,$closedAt,$closedByMojo,'usuario_estacion',null,(int)$_SESSION['tg_user']['Id'],(string)$_SESSION['tg_user']['Correo'],$auditMessage,'sincronizado');
            $warnings=$failedFiles ? ['No se adjuntaron: '.implode(', ',$failedFiles).'. El mensaje ya fue enviado; selecciona solo esos archivos si quieres reintentarlo.'] : [];
            if ($reopenFailure!=='') $warnings[]=$reopenFailure;
            $response=['success'=>true,'state'=>$newState,'uploaded_files'=>$uploadedCount,'failed_files'=>$failedFiles,'note_id'=>$failedFiles?$noteId:0,'warnings'=>$warnings];
            if ($action==='close') {
                $updatedIncident=$incident;
                $updatedIncident['estado_local']='Closed';
                $updatedIncident['estado_mojo']='Closed';
                $updatedIncident['fecha_cierre_mojo']=$closedAt;
                if ($closedByMojo!==null) $updatedIncident['cerrado_por_mojo']=$closedByMojo;
                $response['incident']=$updatedIncident;
                $response['closed_this_month']=$closedAt >= $monthStart->format('Y-m-d H:i:s') && $closedAt < $nextMonth->format('Y-m-d H:i:s');
                $response['current_month']=$monthStart->format('Y-m');
            }
            json_output($response);
        } catch (Throwable $e) { try { $this->terminalInventoryModel->recordIncidentSyncFailure((int)$incident['id'],$oldState,'accion_'.$action,$e->getMessage()); } catch (Throwable $ignored) {} error_log('No se pudo completar '.$action.' sobre ticket MOJO '.$incident['ticket_mojo_id'].': '.$e->getMessage()); $message=$replyCreated ? 'La nota ya se creó en Mojo, pero el portal no pudo terminar de actualizarse. Actualiza el detalle y revisa la conversación antes de enviar otra vez.' : 'Mojo no confirmó la operación. Actualiza el detalle antes de reintentar.'; $this->terminalJsonError($message,503); }
    }
    public function terminal_incident_attachment(int $incidentId, int $attachmentId): void {
        $reportPermission=$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION);
        $station=$this->terminalAssignedStation(); $stationReport=$this->terminalUserCan(TerminalInventoryModel::STATION_REPORT_PERMISSION); $global=$reportPermission;
        if (!$global && !$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION) && !($stationReport && $station)) { http_response_code(403); exit; }
        $incident=$global ? $this->terminalInventoryModel->incidentById($incidentId) : ($station ? $this->terminalInventoryModel->incidentForStation($incidentId,(int)$station['Codigo']) : false);
        if (!$incident || $attachmentId<1) { http_response_code(404); exit; }
        try {
            $service=new MojoTerminalTicketsService();
            $found=false;
            foreach ($service->getTicketAttachments((int)$incident['ticket_mojo_id']) as $file) if ((int)$file['id']===$attachmentId) { $found=true; break; }
            if (!$found) { http_response_code(404); exit; }
            header('Location: '.$service->attachmentDownloadLocation($attachmentId),true,302);
            exit;
        } catch (Throwable $e) { error_log('No se pudo abrir el adjunto '.$attachmentId.' del ticket '.$incident['ticket_mojo_id'].': '.$e->getMessage()); http_response_code(502); echo 'No fue posible abrir el archivo. Intenta de nuevo desde el ticket.'; }
    }
    public function terminal_incident_detail(): void {
        $reportPermission=$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION);
        $station=$this->terminalAssignedStation(); $stationReport=$this->terminalUserCan(TerminalInventoryModel::STATION_REPORT_PERMISSION); $global=$reportPermission;
        if (!$global && !$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION) && !($stationReport && $station)) { $this->terminalJsonError('Sin autorización.',403); return; }
        $incidentId=filter_var($_GET['incident_id'] ?? null,FILTER_VALIDATE_INT);
        if (!$incidentId || $incidentId<1) { $this->terminalJsonError('Incidencia inválida.'); return; }
        $incident=$global ? $this->terminalInventoryModel->incidentById((int)$incidentId) : $this->terminalInventoryModel->incidentForStation((int)$incidentId,(int)$station['Codigo']);
        if (!$incident) { $this->terminalJsonError('La incidencia no está disponible para su estación.',404); return; }
        try {
            $service=new MojoTerminalTicketsService(); $ticket=$service->getTicket((int)$incident['ticket_mojo_id']);
            $text=static function($value): string { if (is_array($value)) return trim((string)($value['full_name'] ?? $value['name'] ?? $value['display_name'] ?? $value['email'] ?? $value['value'] ?? '')); return is_scalar($value) ? trim((string)$value) : ''; };
            $custom=[]; foreach ((array)($ticket['custom_fields'] ?? []) as $field) { if (!is_array($field)) continue; $label=$text($field['label'] ?? $field['name'] ?? $field['slug'] ?? ''); $value=$text($field['display_value'] ?? $field['value'] ?? ''); if ($label!=='' && $value!=='') $custom[]=['label'=>$label,'value'=>$value]; }
            $ticketId=(int)$incident['ticket_mojo_id'];
            $comments=array_merge($service->getPublicComments($ticketId),$service->getTechnicianNotes($ticketId));
            usort($comments,static fn($a,$b)=>strcmp((string)$a['created_on'],(string)$b['created_on']));
            $requesterRaw=$ticket['user'] ?? $ticket['requester'] ?? [];
            $requesterId=(int)($ticket['user_id'] ?? $ticket['requester_id'] ?? (is_array($requesterRaw) ? ($requesterRaw['id'] ?? 0) : 0));
            $technicianResponses=array_values(array_filter($comments,static function(array $comment) use ($requesterId): bool {
                $body=trim((string)($comment['body'] ?? ''));
                if ($body==='' || str_starts_with($body,'Enviado desde el Portal TotalGas por ')) return false;
                return $requesterId<1 || (int)($comment['user_id'] ?? 0)!==$requesterId;
            }));
            $latestTechnicianResponse=$technicianResponses ? $technicianResponses[count($technicianResponses)-1] : null;
            $attachmentsUnavailable=false;
            try { $mojoFiles=$service->getTicketAttachments($ticketId); } catch (Throwable $attachmentError) { $mojoFiles=[]; $attachmentsUnavailable=true; }
            $attachments=[];
            foreach ($mojoFiles as $file) {
                if (empty($file['name'])) continue;
                $url=(int)($file['id'] ?? 0)>0 ? '/operations/terminal_incident_attachment/'.(int)$incident['id'].'/'.(int)$file['id'] : '';
                $attachments[]=['id'=>(int)($file['id'] ?? 0),'name'=>$text($file['name']),'url'=>$url];
                foreach ($comments as &$comment) {
                    $target=$comment['is_private'] ? (int)$file['staff_note_id'] : (int)$file['comment_id'];
                    if ($target>0 && $target===(int)$comment['id']) $comment['attachments'][]=['id'=>(int)$file['id'],'name'=>$text($file['name']),'url'=>$url];
                }
                unset($comment);
            }
            $assignedTo=$ticket['assigned_to'] ?? $ticket['assignee'] ?? [];
            $assigneeName=is_array($assignedTo) ? $text($assignedTo['full_name'] ?? $assignedTo['name'] ?? $assignedTo['display_name'] ?? $assignedTo['email'] ?? '') : (is_string($assignedTo) && !ctype_digit($assignedTo) ? trim($assignedTo) : '');
            if ($assigneeName==='' && is_array($assignedTo)) $assigneeName=trim((string)($assignedTo['first_name'] ?? '').' '.(string)($assignedTo['last_name'] ?? ''));
            if ($assigneeName==='') $assigneeName=$text($ticket['assigned_to_name'] ?? $ticket['related_data']['assigned_to']['full_name'] ?? $ticket['related_data']['assigned_to']['name'] ?? '');
            $assignedToId=(int)($ticket['assigned_to_id'] ?? (is_array($assignedTo) ? ($assignedTo['id'] ?? 0) : (is_numeric($assignedTo) ? $assignedTo : 0)));
            if ($assigneeName==='' && $assignedToId>0) $assigneeName=$service->getUserName($assignedToId);
            if ($assigneeName==='') $assigneeName='Sin asignar';
            $requesterName=$text($ticket['user'] ?? $ticket['requester'] ?? $ticket['user_name'] ?? '');
            if (in_array(mb_strtolower($requesterName,'UTF-8'),['usuario','user','requester','solicitante'],true)) $requesterName='';
            if ($requesterName==='' && (int)($ticket['user_id'] ?? 0)>0) $requesterName=$service->getUserName((int)$ticket['user_id']);
            $closedBy=$service->closedByFromTicket($ticket) ?? '';

            $history=$this->terminalInventoryModel->incidentStateHistory((int)$incidentId);
            $needsMojoActors=false;
            foreach ($history as $stateChange) if (strtoupper(trim((string)($stateChange['origen'] ?? '')))==='MOJO/API' || strtoupper(trim((string)($stateChange['usuario_correo'] ?? '')))==='MOJO/API') { $needsMojoActors=true; break; }
            try { $mojoEvents=$needsMojoActors ? $service->getTicketEvents($ticketId) : []; } catch (Throwable $eventError) { $mojoEvents=[]; }
            $stateTerms=static function(string $state): array {
                return match (mb_strtolower(trim($state),'UTF-8')) {
                    'solved','resuelto','resuelta'=>['solved','resolved','resuelto','resuelta'],
                    'closed','cerrado','cerrada'=>['closed','cerrado','cerrada'],
                    'reabierta','reabierto'=>['reopen','reopened','reabiert','in progress'],
                    'abierta','abierto'=>['open','new','in progress','abierto','abierta'],
                    default=>[mb_strtolower(trim($state),'UTF-8')],
                };
            };
            foreach ($history as &$stateChange) {
                if (strtoupper(trim((string)($stateChange['origen'] ?? '')))!=='MOJO/API' && strtoupper(trim((string)($stateChange['usuario_correo'] ?? '')))!=='MOJO/API') {
                    $stateChange['actor']=trim((string)($stateChange['usuario_nombre'] ?? ''));
                    if ($stateChange['actor']==='') $stateChange['actor']=trim((string)($stateChange['usuario_correo'] ?? ''));
                    if ($stateChange['actor']==='') $stateChange['actor']=trim((string)($stateChange['origen'] ?? ''));
                    continue;
                }
                $stateChange['actor']='Autor no disponible en Mojo';
                $targetTime=strtotime((string)($stateChange['fecha_estado_mojo'] ?? $stateChange['fecha_registro'] ?? ''));
                $newTerms=$stateTerms((string)($stateChange['estado_nuevo'] ?? ''));
                $bestDistance=301;
                foreach ($mojoEvents as $event) {
                    $description=mb_strtolower(trim((string)($event['description'] ?? '').' '.(string)($event['action_name'] ?? '')),'UTF-8');
                    if (!preg_match('/status|state|solv|resolv|clos|reopen|abiert/u',$description)) continue;
                    $hasNewState=false; foreach ($newTerms as $term) if ($term!=='' && str_contains($description,$term)) { $hasNewState=true; break; }
                    if (!$hasNewState) continue;
                    $eventTime=strtotime((string)($event['created_on'] ?? ''));
                    $actor=trim((string)($event['user_full_name'] ?? $event['related_data']['user']['full_name'] ?? ''));
                    if ($targetTime===false || $eventTime===false || $actor==='' || abs($eventTime-$targetTime)>300) continue;
                    $distance=abs($eventTime-$targetTime);
                    if ($distance<$bestDistance) { $stateChange['actor']=$actor; $bestDistance=$distance; }
                }
            }
            unset($stateChange);
            json_output([
                'success'=>true,
                'incident'=>[
                    'id'=>(int)$incident['id'],'ticket_id'=>$ticketId,'type'=>(string)$incident['tipo_terminal'],
                    'state'=>(string)$incident['estado_local'],'station'=>(string)($incident['estacion_nombre'] ?? ''),
                    'description'=>(string)$incident['descripcion'],'serial'=>(string)($incident['serial_urovo'] ?? ''),
                    'provider_folio'=>(string)($incident['folio_proveedor'] ?? ''),'provider_date'=>(string)($incident['fecha_reporte_proveedor'] ?? ''),
                    'opened'=>(string)($incident['fecha_apertura_mojo'] ?? ''),'created'=>(string)($incident['fecha_registro'] ?? ''),
                    'resolution_confirmed'=>(bool)($incident['resolucion_confirmada'] ?? false),
                    'resolution_confirmed_at'=>(string)($incident['fecha_confirmacion_resolucion'] ?? ''),
                    'resolution_confirmed_by'=>(string)($incident['confirmado_resuelto_correo'] ?? ''),
                    'resolution_note'=>(string)($incident['nota_confirmacion_resolucion'] ?? '')
                ],
                'ticket'=>[
                    'title'=>$text($ticket['title'] ?? ''),'description'=>$text($ticket['description'] ?? ''),
                    'status'=>$text($ticket['status'] ?? $ticket['status_name'] ?? ''),'priority'=>$text($ticket['priority'] ?? $ticket['priority_name'] ?? ''),
                    'requester'=>$requesterName,'assignee'=>$assigneeName,'created'=>$text($ticket['created_on'] ?? ''),
                    'updated'=>$text($ticket['updated_on'] ?? ''),'due'=>$text($ticket['due_on'] ?? ''),
                    'solved'=>$text($ticket['solved_on'] ?? ''),'closed'=>$text($ticket['closed_on'] ?? ''),'closed_by'=>$closedBy,
                    'queue'=>$text($ticket['queue'] ?? $ticket['ticket_queue'] ?? $ticket['queue_name'] ?? ''),
                    'form'=>$text($ticket['form'] ?? $ticket['ticket_form'] ?? $ticket['form_name'] ?? ''),
                    'company'=>$text($ticket['company'] ?? $ticket['company_name'] ?? ''),
                    'resolution'=>$text($ticket['resolution'] ?? ''),'custom_fields'=>$custom,
                    'attachments'=>$attachments,'attachments_unavailable'=>$attachmentsUnavailable
                ],
                'comments'=>$comments,
                'latest_technician_response'=>$latestTechnicianResponse ? [
                    'author'=>(string)($latestTechnicianResponse['user_name'] ?? ''),
                    'created_on'=>(string)($latestTechnicianResponse['created_on'] ?? ''),
                    'body'=>(string)($latestTechnicianResponse['body'] ?? ''),
                    'is_private'=>(bool)($latestTechnicianResponse['is_private'] ?? false),
                ] : null,
                'state_history'=>$history
            ]);
        } catch (Throwable $e) { error_log('No se pudo consultar detalle del ticket '.$incident['ticket_mojo_id'].': '.$e->getMessage()); $this->terminalJsonError('No fue posible cargar el detalle desde Mojo.',503); }
    }
    public function terminal_incident_history(): void {
        $reportPermission=$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION);
        $assignedStation=$this->terminalAssignedStation();
        $stationReport=$this->terminalUserCan(TerminalInventoryModel::STATION_REPORT_PERMISSION); $global=$reportPermission;
        if (!$global && !$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION) && !($stationReport && $assignedStation)) { $this->terminalJsonError('Sin autorización.',403); return; }
        $incidentId=filter_var($_GET['incident_id'] ?? null,FILTER_VALIDATE_INT);
        if (!$incidentId || $incidentId<1) { $this->terminalJsonError('Incidencia inválida.'); return; }
        $incident=$global ? $this->terminalInventoryModel->incidentById((int)$incidentId) : $this->terminalInventoryModel->incidentForStation((int)$incidentId,(int)($_SESSION['tg_user']['IdEstacion'] ?? 0));
        if (!$incident) { $this->terminalJsonError('La incidencia no está disponible para su estación.',404); return; }
        json_output(['success'=>true,'history'=>$this->terminalInventoryModel->incidentStateHistory((int)$incidentId)]);
    }
    public function terminal_station_configuration(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION)) { $this->terminalJsonError('Sin autorización.',403); return; }
        if ($_SERVER['REQUEST_METHOD']!=='POST') {
            try { json_output(['success'=>true,'stations'=>$this->terminalInventoryModel->stationExpectedConfigurations()]); }
            catch (Throwable $e) { error_log('No se pudo consultar la configuración por estación: '.$e->getMessage()); $this->terminalJsonError('No fue posible consultar la configuración.',500); }
            return;
        }
        $rawTargets=$_POST['station_targets'] ?? null;
        $targets=$rawTargets===null ? null : (is_string($rawTargets) ? json_decode($rawTargets,true) : $rawTargets);
        if ($rawTargets!==null && !is_array($targets)) { $this->terminalJsonError('Las metas por estación no son válidas.'); return; }
        if ($targets===null) $targets=[['station_id'=>$_POST['station_id'] ?? null,'tipo_terminal'=>$_POST['tipo_terminal'] ?? $_POST['type'] ?? null,'terminales_esperadas'=>$_POST['terminales_esperadas'] ?? $_POST['expected_count'] ?? null]];
        if (!$targets) { $this->terminalJsonError('Capture al menos una meta por estación.'); return; }
        try { $validated=$this->terminalExpectedTargets($targets,$this->terminalTypes()); }
        catch (InvalidArgumentException $e) { $this->terminalJsonError($e->getMessage()); return; }
        try { $this->terminalInventoryModel->saveStationExpectedCounts($validated,(int)$_SESSION['tg_user']['Id']); json_output(['success'=>true]); }
        catch (Throwable $e) { error_log('No se pudo guardar la configuración por estación: '.$e->getMessage()); $this->terminalJsonError('No fue posible guardar la configuración.',500); }
    }
    public function terminal_report(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION)) { http_response_code(403); echo 'No cuenta con permiso para consultar el reporte global.'; return; }
        header('Location: /operations/terminal_incident_report',true,302);
    }
    public function terminal_incident_report(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION)) { http_response_code(403); echo 'No cuenta con permiso para consultar el reporte completo de incidencias.'; return; }
        $this->renderTerminalIncidentReport(null,false);
    }
    public function terminal_station_incident_report(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::STATION_REPORT_PERMISSION)) { http_response_code(403); echo 'No cuenta con permiso para consultar el reporte de su estación.'; return; }
        $station=$this->terminalAssignedStation();
        if (!$station) { http_response_code(403); echo 'El usuario no tiene una estación asignada válida.'; return; }
        $this->renderTerminalIncidentReport((int)$station['Codigo'],true,(string)$station['Nombre']);
    }
    public function terminal_stock_report(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::STOCK_REPORT_PERMISSION)) { http_response_code(403); echo 'No cuenta con permiso para consultar el reporte de stock.'; return; }
        $stations=[];
        foreach ($this->terminalInventoryModel->activeStations() as $row) $stations[(string)$row['Codigo']]=(string)$row['Nombre'];
        $types=[];
        $enabledTypes=$this->terminalTypes();
        foreach ($enabledTypes as $code=>$info) $types[(string)$code]=(string)$info['label'];
        $station=trim((string)($_GET['station'] ?? ''));
        $type=trim((string)($_GET['type'] ?? ''));
        $status=trim((string)($_GET['status'] ?? 'all'));
        if ($station!=='' && (!preg_match('/^[1-9][0-9]*$/',$station) || !isset($stations[$station]))) { http_response_code(400); echo 'La estación seleccionada no es válida.'; return; }
        if ($type!=='' && !isset($types[$type])) { http_response_code(400); echo 'El tipo de terminal seleccionado no es válido.'; return; }
        if (!in_array($status,['all','damaged','no_damaged','no_stock'],true)) { http_response_code(400); echo 'El filtro de estado no es válido.'; return; }
        try {
            $selectedTypes=$type!=='' ? [$type] : array_keys($enabledTypes);
            $details=$this->terminalInventoryModel->currentStationStockReport($selectedTypes);
            $details=array_values(array_filter($details,function($row) use ($station,$status): bool {
                if ($station!=='' && (string)$row['station_id']!==$station) return false;
                return match ($status) {
                    'damaged'=>(int)$row['damaged']>0,
                    'no_damaged'=>(int)$row['damaged']===0,
                    'no_stock'=>(int)$row['stock']===0,
                    default=>true,
                };
            }));
            $grouped=[];
            foreach ($details as $detail) {
                $stationId=(int)$detail['station_id'];
                if (!isset($grouped[$stationId])) $grouped[$stationId]=['station_id'=>$stationId,'station_name'=>(string)$detail['station_name'],'types'=>[]];
                $typeCode=(string)$detail['type_code'];
                $grouped[$stationId]['types'][]=['type_code'=>$typeCode,'type_label'=>$types[$typeCode] ?? $typeCode,'stock'=>(int)$detail['stock'],'damaged'=>(int)$detail['damaged'],'functioning'=>(int)$detail['functioning'],'over_by'=>(int)$detail['over_by']];
            }
            $rows=array_values($grouped); $summary=['stock'=>0,'damaged'=>0,'functioning'=>0,'over_by'=>0,'type_rows'=>count($details)];
            foreach ($rows as $row) foreach ($row['types'] as $typeRow) foreach (['stock','damaged','functioning','over_by'] as $metric) $summary[$metric]+=$typeRow[$metric];
            echo $this->twig->render($this->route.'terminal_stock_report.html',['rows'=>$rows,'stations'=>$stations,'types'=>$types,'filters'=>['station'=>$station,'type'=>$type,'status'=>$status],'summary'=>$summary]);
        } catch (Throwable $e) { error_log('No se pudo consultar el reporte de stock de terminales: '.$e->getMessage()); http_response_code(500); echo 'No fue posible consultar el reporte de stock.'; }
    }
    private function renderTerminalIncidentReport(?int $stationScope,bool $stationView,string $stationName=''): void {
        $globalReport=!$stationView;
        $month=trim((string)($_GET['month'] ?? '')); $from=trim((string)($_GET['from'] ?? '')); $to=trim((string)($_GET['to'] ?? ''));
        $station=(string)($_GET['station'] ?? ''); $type=trim((string)($_GET['type'] ?? ''));
        $status=trim((string)($_GET['status'] ?? '')); $assigned=(string)($_GET['assigned'] ?? '');
        if ($month!=='' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',$month)) $month='';
        foreach (['from','to'] as $key) { $value=$$key; if ($value!=='' && !preg_match('/^\d{4}-\d{2}-\d{2}$/',$value)) $$key=''; }
        if (!in_array($status,['open','solved','reopened','closed'],true)) $status='';
        if ($station!=='' && !preg_match('/^\d+$/',$station)) $station='';
        if ($assigned!=='' && !preg_match('/^\d+$/',$assigned)) $assigned='';
        if ($stationScope!==null) $station=(string)$stationScope;
        // El reporte global no debe sincronizar cada ticket con Mojo en serie:
        // cada llamada externa puede tardar hasta 30 s y bloquear la respuesta.
        // Mostrar el último estado persistido y sincronizar al actuar sobre el ticket.
        if ($stationScope>0) $this->syncTerminalIncidents($stationScope,'reporte_estacion');
        try {
            $rows=$this->terminalInventoryModel->incidentReport(['month'=>$month,'from'=>$from,'to'=>$to,'station'=>$station,'type'=>$type,'status'=>$status,'assigned'=>$assigned]);
        } catch (Throwable $e) { error_log('No se pudo consultar el reporte de incidencias: '.$e->getMessage()); $rows=[]; }
        foreach ($rows as &$row) {
            $until=$row['fecha_cierre_mojo'] ?: ($row['fecha_calculo'] ?? null);
            $time=$this->terminalBusinessTime((string)$row['fecha_apertura_mojo'],$until ? (string)$until : null);
            $row['dias_transcurridos']=$time['dias_transcurridos']; $row['horas_laborales']=$time['horas_laborales'];
            $state=(string)($row['estado_local'] ?? $row['estado_mojo'] ?? '');
            $row['estado_etiqueta']=['Closed'=>'Cerrada','closed'=>'Cerrada','Solved'=>'Resuelto','solved'=>'Resuelto','Abierta'=>'Abierta','abierta'=>'Abierta','Reabierta'=>'Reabierta','reabierta'=>'Reabierta','Open'=>'Abierta','open'=>'Abierta','Reopened'=>'Reabierta','reopened'=>'Reabierta'][$state] ?? ($state ?: 'Sin estado');
        } unset($row);
        $stationRows=$globalReport ? $this->terminalInventoryModel->reportStations() : $this->terminalInventoryModel->activeStations();
        $stations=[]; foreach ($stationRows as $stationRow) if ($stationScope===null || (int)$stationRow['Codigo']===$stationScope) $stations[(string)$stationRow['Codigo']]=(string)$stationRow['Nombre'];
        $assignees=[]; foreach ($this->terminalInventoryModel->incidentAssignees($stationScope) as $assignee) $assignees[(string)$assignee['assigned_to_id']]=(string)$assignee['asignado_a'];
        $openCount=count(array_filter($rows,fn($row)=>($row['estado_local'] ?? '')!=='Closed'));
        echo $this->twig->render($this->route.'terminal_incident_report.html',['rows'=>$rows,'globalReport'=>$globalReport,'stationView'=>$stationView,'stationName'=>$stationName,'canCapture'=>$this->terminalUserCan(TerminalInventoryModel::CAPTURE_PERMISSION),'types'=>$this->terminalTypeCatalog(),'stations'=>$stations,'assignees'=>$assignees,'filters'=>['month'=>$month,'from'=>$from,'to'=>$to,'station'=>$station,'type'=>$type,'status'=>$status,'assigned'=>$assigned],'openCount'=>$openCount]);
    }
    public function terminal_inventory_group(): void {
        $this->terminalJsonError('Los reportes por captura semanal fueron retirados. Consulte el reporte de incidencias.',410);
    }
    public function terminal_inventory_types(): void {
        $this->terminalJsonError('Los reportes por captura semanal fueron retirados. Consulte el reporte de incidencias.',410);
    }
    public function terminal_inventory_incidents(): void {
        $this->terminalJsonError('Los reportes por captura semanal fueron retirados. Consulte el reporte de incidencias.',410);
    }
    public function terminal_inventory_status(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION)) { http_response_code(403); echo 'No cuenta con permiso para consultar el reporte de incidencias.'; return; }
        header('Location: /operations/terminal_incident_report',true,302);
    }
    public function terminal_inventory_settings(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION)) { http_response_code(403); echo 'No cuenta con permiso para configurar el inventario.'; return; }
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            $allValeras=$this->terminalValeraTypes(); $enabled=array_values(array_unique(array_filter((array)($_POST['valeras'] ?? []),fn($type)=>isset($allValeras[$type]))));
            $disabled=array_values(array_diff(array_keys($allValeras),$enabled)); $activeTypes=array_column($this->terminalInventoryModel->activeIncidentTypes($disabled),'tipo_terminal');
            if ($activeTypes) { $labels=array_map(fn($type)=>$allValeras[$type]['label'],$activeTypes); $this->terminalJsonError('No puede ocultar valeras con incidencias abiertas: '.implode(', ',$labels).'.'); return; }
            $rawTargets=$_POST['station_targets'] ?? null;
            $targets=$rawTargets===null ? [] : (is_string($rawTargets) ? json_decode($rawTargets,true) : $rawTargets);
            if (!is_array($targets)) { $this->terminalJsonError('Las metas por estación no son válidas.'); return; }
            $allowedTypes=['urovo'=>true]; foreach ($enabled as $type) $allowedTypes[$type]=true;
            // Las metas nuevas (por ejemplo Verifone) pueden no existir todavía
            // en instalaciones con configuración previa. No bloquear el guardado
            // completo por esas filas; la consulta las interpreta como 0.
            try { $validated=$this->terminalExpectedTargets($targets,$allowedTypes,false); }
            catch (InvalidArgumentException $e) { $this->terminalJsonError($e->getMessage()); return; }
            try { $this->terminalInventoryModel->saveSettingsWithStationExpectedCounts($enabled,$validated,(int)$_SESSION['tg_user']['Id']); json_output(['success'=>true]); }
            catch (Throwable $e) { error_log('No se pudo guardar la configuración del inventario de terminales: '.$e->getMessage()); $this->terminalJsonError('No fue posible guardar la configuración. Verifique que se ejecutó la actualización SQL.',500); }
            return;
        }
        $settings=$this->terminalSettings();
        $enabled=array_filter(array_map('trim',explode(',',(string)($settings['valeras_habilitadas'] ?? ''))));
        echo $this->twig->render($this->route.'terminal_inventory_settings.html',['settings'=>$settings,'valeras'=>$this->terminalValeraTypes(),'enabledValeras'=>$enabled,'stationTargets'=>$this->terminalInventoryModel->stationExpectedConfigurations()]);
    }
    public function terminal_valera_create(): void {
        if (!$this->terminalUserCan(TerminalInventoryModel::REPORT_PERMISSION)) { $this->terminalJsonError('Sin autorización.',403); return; }
        $name=trim((string)($_POST['name'] ?? '')); $mojoValue=trim((string)($_POST['mojo_value'] ?? '')); $code=$this->terminalValeraCode($name);
        if ($code==='' || mb_strlen($name)>100 || mb_strlen($mojoValue)>100) { $this->terminalJsonError('Capture un nombre válido y un valor de Mojo de máximo 100 caracteres.'); return; }
        if (isset($this->terminalValeraTypes()[$code])) { $this->terminalJsonError('Ya existe una valera con ese nombre.'); return; }
        if ($mojoValue==='') $mojoValue=$name;
        try {
            $this->terminalInventoryModel->addValera($code,$name,$mojoValue,(int)$_SESSION['tg_user']['Id']);
            $settings=$this->terminalSettings(); $enabled=array_filter(array_map('trim',explode(',',(string)$settings['valeras_habilitadas']))); $enabled[]=$code;
            $this->terminalInventoryModel->saveSettings(array_values(array_unique($enabled)),(int)$_SESSION['tg_user']['Id']);
            json_output(['success'=>true,'code'=>$code]);
        } catch (Throwable $e) { error_log('No se pudo crear la valera: '.$e->getMessage()); $this->terminalJsonError('No fue posible crear la valera.',500); }
    }
}

<?php

/**
 * Monitor de tanques (Abastos).
 *
 * Mapa de estaciones con el inventario en vivo de sus tanques (telemetría de
 * vw_tank_info). La vista es solo el cascarón; los datos llegan por dos
 * endpoints JSON: estaciones() (catálogo) e inventario() (una estación por
 * petición, el JS las pide en paralelo). Cada productos[<familia>] lleva además la
 * clave autonomia (días de autonomía por perfil semanal de venta, MonitorCalculo::
 * autonomiaProducto), o null si falló la consulta de ventas.
 *
 * Rutas: /monitor/, /monitor/estaciones/, /monitor/inventario/<codgas>/
 * Spec:  docs/superpowers/specs/2026-11-27-monitor-tanques-design.md
 */
class Monitor
{
    private const PERM_VER = 32;  // Ver módulo de Abastos

    private $twig;
    private $route;
    private $monitorModel;
    private $tanquesModel;

    public function __construct($twig)
    {
        $this->twig         = $twig;
        $this->route        = 'views/monitor/';
        $this->monitorModel = new MonitorModel();
        $this->tanquesModel = new TanquesModel();
    }

    /** Cascarón de la vista; los datos se piden por JSON. */
    public function index(): void
    {
        if (!authorized(self::PERM_VER)) {
            (new Errors())->get404();
            return;
        }
        echo $this->twig->render($this->route . 'index.html', []);
    }

    /** Catálogo de estaciones activas para el mapa. */
    public function estaciones(): void
    {
        header('Content-Type: application/json');
        if (!authorized(self::PERM_VER)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        // Liberar el lock de sesión: no se necesita más y no debe serializar
        // las peticiones paralelas de inventario().
        session_write_close();

        try {
            $estaciones = $this->monitorModel->get_estaciones();
        } catch (Throwable $e) {
            error_log('monitor estaciones: ' . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage() ?: 'No se pudo consultar las estaciones']);
            return;
        }

        // El JS no debe tratar nulos: los textos van siempre como string.
        foreach ($estaciones as &$e) {
            foreach (['nombre', 'estacion', 'ciudad', 'tag', 'zona'] as $campo) {
                $e[$campo] = (string)($e[$campo] ?? '');
            }
        }
        unset($e);

        json_output(['success' => true, 'estaciones' => $estaciones]);
    }

    /** Inventario en vivo de una estación (tanques, productos y resumen). */
    public function inventario(int $codgas): void
    {
        header('Content-Type: application/json');
        if (!authorized(self::PERM_VER)) {
            json_output(['success' => false, 'message' => 'No autorizado']);
            return;
        }
        // Liberar el lock de sesión: el navegador manda varias estaciones a la
        // vez y PHP serializa las peticiones de una misma sesión abierta.
        session_write_close();

        try {
            $telemetria = $this->tanquesModel->get_tank_info_estacion($codgas);
            if ($telemetria === null) {
                json_output(['success' => false, 'message' => 'La estación no tiene telemetría']);
                return;
            }
            $config    = $this->tanquesModel->get_config_tanques($codgas);
            $tanques   = MonitorCalculo::normalizarTanques($telemetria, $config);
            $productos = MonitorCalculo::agruparProductos($tanques);
            $estacion  = MonitorCalculo::resumenEstacion($productos);
        } catch (Throwable $e) {
            error_log('monitor inventario ' . $codgas . ': ' . $e->getMessage());
            json_output(['success' => false, 'message' => $e->getMessage() ?: 'Sin conexión con la estación']);
            return;
        }

        // Autonomía por producto: consulta propia, si falla el inventario responde igual y autonomia = null.
        $hoy   = date('Y-m-d');
        $desde = date('Y-m-d', strtotime($hoy . ' -' . MonitorCalculo::AUT_DIAS_VENTANA . ' days'));
        $hasta = date('Y-m-d', strtotime($hoy . ' -1 day'));
        $autonomia = [];
        $filas = null;
        try {
            $filas = $this->monitorModel->get_ventas_diarias($codgas, $desde, $hasta);
        } catch (Throwable $e) {
            error_log('monitor autonomia ventas ' . $codgas . ': ' . $e->getMessage());
        }
        if ($filas !== null) {
            try {
                foreach ($productos as $familia => $p) {
                    $autonomia[$familia] = MonitorCalculo::autonomiaProducto(
                        $p,
                        MonitorCalculo::ventasPorFamilia($filas, (string)$familia),
                        $hoy
                    );
                }
            } catch (Throwable $e) {
                error_log('monitor autonomia calculo ' . $codgas . ': ' . $e->getMessage());
                $autonomia = [];
            }
        }
        foreach ($productos as $familia => &$p) {
            $p['autonomia'] = $autonomia[$familia] ?? null;
        }
        unset($p);

        json_output([
            'success'   => true,
            'codigo'    => $codgas,
            'estacion'  => $estacion,
            'productos' => $productos,
            'tanques'   => $tanques,
        ]);
    }
}

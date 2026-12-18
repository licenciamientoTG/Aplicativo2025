<?php

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Arqueos simultáneos Dollar2Go.
 *
 * Todas las sucursales cuentan su caja física al mismo tiempo; cada cajero
 * (usuario auditor) captura su propia caja. Un auditor administrador programa,
 * abre y cierra la sesión. Una sesión cerrada es inmutable.
 *
 * Rutas: /arqueo/[metodo]/[params]  (autocargado por index.php).
 *
 * Tablas: [TG].[dbo].arqueo_sesiones | arqueo_cajas | arqueo_denominaciones | arqueo_vales
 * Schema: docs/sql/arqueo_schema.sql
 */
class Arqueo
{
    private const PERM_ADMIN   = 73; // arqueo_admin    — auditor administrador
    private const PERM_AUDITOR = 74; // arqueo_capturar — usuario auditor (captura)
    private const PERM_MENSUAL = 119; // arqueo_mensual — arqueos mensuales (acceso total, solo a ese tipo)
    private const ELIMINAR_USER_IDS = [6296, 6215]; // alejandro.martinez, Alejandra.Blanco — únicos que pueden eliminar sesiones SIMULTÁNEAS

    private const TIPO_SIMULTANEO = 'simultaneo';
    private const TIPO_MENSUAL    = 'mensual';

    /**
     * Sucursales del arqueo. Waterfill y Perez Serna tienen 2 cajas.
     * sucursal_id agrupa las cajas de una misma sucursal en el concentrado.
     */
    private const SUCURSALES = [
        ['id' => 1,  'nombre' => 'Waterfill',       'caja' => 1],
        ['id' => 1,  'nombre' => 'Waterfill',       'caja' => 2],
        ['id' => 2,  'nombre' => 'Misiones',        'caja' => 1],
        ['id' => 3,  'nombre' => 'Municipio',       'caja' => 1],
        ['id' => 4,  'nombre' => 'Puerto de Palos', 'caja' => 1],
        ['id' => 5,  'nombre' => 'Permuta',         'caja' => 1],
        ['id' => 6,  'nombre' => 'Anapra',          'caja' => 1],
        ['id' => 7,  'nombre' => 'Gomez Morin',     'caja' => 1],
        ['id' => 8,  'nombre' => 'Lopez Mateos',    'caja' => 1],
        ['id' => 9,  'nombre' => 'Villa Ahumada',   'caja' => 1],
        ['id' => 10, 'nombre' => 'Km 30',           'caja' => 1],
        ['id' => 11, 'nombre' => 'Curva',           'caja' => 1],
        ['id' => 12, 'nombre' => 'Custodia',        'caja' => 1],
        ['id' => 13, 'nombre' => 'Perez Serna',     'caja' => 1],
        ['id' => 13, 'nombre' => 'Perez Serna',     'caja' => 2],
        ['id' => 14, 'nombre' => 'Sucursal 28',     'caja' => 1],
    ];

    /**
     * Denominaciones fijas por sección. Para morrallero_cf el valor por bolsa
     * está alineado posicionalmente con la denominación facial.
     */
    private const DENOMINACIONES = [
        'cajon' => [
            'USD' => [100, 50, 20, 10, 5, 2, 1],
            'MXN' => [1000, 500, 200, 100, 50, 20],
        ],
        'morrallero' => [
            'USD' => [1, 0.50, 0.25, 0.10, 0.05, 0.01],
            'MXN' => [20, 10, 5, 2, 1, 0.50],
        ],
        'caja_fuerte' => [ // fajillas (× 100 billetes)
            'USD' => [100, 50, 20, 10, 5, 2, 1],
            'MXN' => [1000, 500, 200, 100, 50, 20],
        ],
        'morrallero_cf' => [ // bolsas (valor fijo por bolsa = piezas por bolsa × denominación)
            'USD' => ['valor_bolsa' => [100, 50, 20, 10, 5, 1],
                      'denominacion' => [1, 0.50, 0.25, 0.10, 0.05, 0.01]],
            'MXN' => ['valor_bolsa' => [2000, 500, 500, 200, 100, 50],
                      'denominacion' => [20, 10, 5, 2, 1, 0.50]],
        ],
    ];

    public $twig;
    public $route;
    public ArqueoSesionesModel $sesionesModel;
    public ArqueoCajasModel $cajasModel;
    public ArqueoDenominacionesModel $denominacionesModel;
    public ArqueoValesModel $valesModel;
    public ArqueoConcentradoExtrasModel $concentradoExtrasModel;
    public ArqueoConcentradoImagenesModel $concentradoImagenesModel;
    public ArqueoCapitalBaseModel $capitalBaseModel;
    public ArqueoAuditLogModel $auditLogModel;
    public ArqueoOperativaModel $operativaModel;
    public UsuariosModel $usuariosModel;

    public function __construct($twig)
    {
        $this->twig                   = $twig;
        $this->route                  = 'views/arqueo/';
        $this->sesionesModel          = new ArqueoSesionesModel();
        $this->cajasModel             = new ArqueoCajasModel();
        $this->denominacionesModel    = new ArqueoDenominacionesModel();
        $this->valesModel             = new ArqueoValesModel();
        $this->concentradoExtrasModel = new ArqueoConcentradoExtrasModel();
        $this->concentradoImagenesModel = new ArqueoConcentradoImagenesModel();
        $this->capitalBaseModel       = new ArqueoCapitalBaseModel();
        $this->auditLogModel          = new ArqueoAuditLogModel();
        $this->operativaModel         = new ArqueoOperativaModel();
        $this->usuariosModel          = new UsuariosModel();
    }

    /* ===================================================================== */
    /* Helpers                                                               */
    /* ===================================================================== */

    private function user_id(): ?int
    {
        return isset($_SESSION['tg_user']['Id']) ? (int) $_SESSION['tg_user']['Id'] : null;
    }

    /** Nombre visible del usuario logueado (mismo campo que la auditoría de pagos). */
    private function user_name(): ?string
    {
        return $_SESSION['tg_user']['Nombre']
            ?? $_SESSION['tg_user']['Usuario']
            ?? null;
    }

    /**
     * Corta la ejecución si el usuario no tiene NINGUNO de los permisos dados.
     * Responde JSON si la petición es AJAX, texto plano en otro caso.
     */
    private function guard(array $permisos): void
    {
        foreach ($permisos as $p) {
            if (authorized($p)) {
                return;
            }
        }
        $this->denegar();
    }

    /** Responde 403 (JSON si es AJAX) y corta la ejecución. */
    private function denegar(): void
    {
        http_response_code(403);
        if ($this->es_ajax()) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'No autorizado.']);
        } else {
            echo 'No autorizado para acceder a este módulo.';
        }
        exit;
    }

    /** Fecha de BD (string u objeto DateTime) -> 'Y-m-d', o '' si viene vacía. */
    private function fecha_ymd($v): string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        return substr((string) $v, 0, 10);
    }

    /** ¿La sesión es un arqueo mensual? (sin columna `tipo` = simultáneo) */
    private function es_mensual(array $sesion): bool
    {
        return ($sesion['tipo'] ?? self::TIPO_SIMULTANEO) === self::TIPO_MENSUAL;
    }

    /** ¿El usuario es "administrador" de ESTE tipo de sesión? (mensual: 119; simultáneo: 73) */
    private function es_admin_de(array $sesion): bool
    {
        return authorized($this->es_mensual($sesion) ? self::PERM_MENSUAL : self::PERM_ADMIN);
    }

    /**
     * Revisa el permiso contra el TIPO de la sesión. Mensual: solo 119.
     * Simultáneo: admin (73) o, si $solo_admin es false, capturista (74).
     * Evita entrar a una sesión de otro tipo escribiendo la URL.
     */
    private function exigir_acceso(array $sesion, bool $solo_admin = false): void
    {
        if ($this->es_mensual($sesion)) {
            if (!authorized(self::PERM_MENSUAL)) {
                $this->denegar();
            }
            return;
        }
        $permisos = $solo_admin ? [self::PERM_ADMIN] : [self::PERM_ADMIN, self::PERM_AUDITOR];
        $this->guard($permisos);
    }

    /**
     * Busca la sesión por id y exige permiso de administrador de su tipo.
     * Para endpoints JSON que reciben sesion_id: corta con error si no existe.
     */
    private function sesion_admin_json(int $sesion_id): array
    {
        $sesion = $sesion_id > 0 ? $this->sesionesModel->find($sesion_id) : false;
        if (!$sesion) {
            $this->json(['success' => false, 'message' => 'Sesión no encontrada.']);
        }
        $this->exigir_acceso($sesion, true);
        return $sesion;
    }

    /**
     * ¿El usuario actual puede entrar/guardar esta caja?
     * Admin: siempre. Capturista: solo si la caja está asignada a él.
     * Caja sin asignar: solo admin.
     */
    private function puede_capturar(array $caja, array $sesion): bool
    {
        if ($this->es_admin_de($sesion)) {
            return true;
        }
        if ($this->es_mensual($sesion)) {
            return false; // mensual: solo quien tiene el permiso 119, sin asignaciones
        }
        $asignado = (int) ($caja['asignado_user_id'] ?? 0);
        return $asignado > 0 && $asignado === (int) $this->user_id();
    }

    /**
     * Simultáneo: solo los usuarios fijados en ELIMINAR_USER_IDS (y con permiso admin).
     * Mensual: cualquiera con el permiso 119 (siempre borrado lógico).
     */
    private function puede_eliminar(bool $mensual = false): bool
    {
        if ($mensual) {
            return authorized(self::PERM_MENSUAL);
        }
        return in_array($this->user_id(), self::ELIMINAR_USER_IDS, true) && authorized(self::PERM_ADMIN);
    }

    private function es_ajax(): bool
    {
        return isset($_SERVER['HTTP_X_REQUESTED_WITH'])
            && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest';
    }

    private function json($data): void
    {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    /* ===================================================================== */
    /* Listado                                                               */
    /* ===================================================================== */

    /** Lista de sesiones de arqueo (admin o auditor). */
    public function index(): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_AUDITOR]);
        $sesiones = $this->sesionesModel->all(self::TIPO_SIMULTANEO);
        $es_admin = authorized(self::PERM_ADMIN);
        $puede_eliminar = $this->puede_eliminar();
        $mensual = false;
        echo $this->twig->render($this->route . 'index.html', compact('sesiones', 'es_admin', 'puede_eliminar', 'mensual'));
    }

    /**
     * Lista de arqueos MENSUALES (solo permiso 119). Usa la misma vista que
     * index(); quien tiene el permiso hace todo: crear, capturar, cerrar,
     * ver concentrado/auditoría y eliminar (borrado lógico).
     */
    public function mensual(): void
    {
        $this->guard([self::PERM_MENSUAL]);
        $sesiones       = $this->sesionesModel->all(self::TIPO_MENSUAL);
        $es_admin       = true;
        $puede_eliminar = $this->puede_eliminar(true);
        $mensual        = true;
        echo $this->twig->render($this->route . 'index.html', compact('sesiones', 'es_admin', 'puede_eliminar', 'mensual'));
    }

    /**
     * Lista las cajas de una sesión, cada una con enlace a su captura.
     * Es la pantalla a la que entra el auditor cuando el arqueo está abierto.
     */
    public function cajas($sesion_id): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_AUDITOR, self::PERM_MENSUAL]);

        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            (new Errors())->get404();
            return;
        }
        $this->exigir_acceso($sesion);
        $mensual  = $this->es_mensual($sesion);
        $es_admin = $this->es_admin_de($sesion);
        if ($mensual) {
            // Sin asignaciones: la dueña del permiso ve y captura todas las cajas.
            $cajas    = $this->cajasModel->by_sesion((int) $sesion_id);
            $usuarios = [];
        } elseif ($es_admin) {
            $cajas    = $this->cajasModel->by_sesion((int) $sesion_id);
            $usuarios = $this->usuariosModel->get_users_by_permission(self::PERM_AUDITOR, false);
        } else {
            $cajas    = $this->cajasModel->by_sesion_asignadas((int) $sesion_id, (int) $this->user_id());
            $usuarios = [];
        }
        $operativas = $mensual ? $this->operativaModel->resumen_by_sesion((int) $sesion_id) : [];
        echo $this->twig->render($this->route . 'cajas.html', compact('sesion', 'cajas', 'es_admin', 'usuarios', 'mensual', 'operativas'));
    }

    /**
     * Asigna (o desasigna) el usuario capturista de una caja. Solo admin.
     * POST JSON: caja_id, user_id (null o 0 = desasignar).
     */
    public function asignar_caja(): void
    {
        $this->guard([self::PERM_ADMIN]);
        header('Content-Type: application/json');

        $in      = $this->input();
        $caja_id = (int) ($in['caja_id'] ?? 0);
        $user_id = isset($in['user_id']) && (int) $in['user_id'] > 0 ? (int) $in['user_id'] : null;

        if ($caja_id <= 0) {
            $this->json(['success' => false, 'message' => 'Caja inválida.']);
        }
        $caja = $this->cajasModel->find($caja_id);
        if (!$caja) {
            $this->json(['success' => false, 'message' => 'Caja no encontrada.']);
        }
        $sesion = $this->sesionesModel->find((int) $caja['sesion_id']);
        if (!$sesion) {
            $this->json(['success' => false, 'message' => 'Sesión no encontrada.']);
        }
        $this->exigir_acceso($sesion, true);
        if ($this->es_mensual($sesion)) {
            $this->json(['success' => false, 'message' => 'Los arqueos mensuales no usan asignación de cajas.']);
        }
        if ($sesion['estado'] === 'cerrado') {
            $this->json(['success' => false, 'message' => 'La sesión está cerrada; no se puede reasignar.']);
        }

        $asignado_nombre = null;
        if ($user_id !== null) {
            $capturistas = $this->usuariosModel->get_users_by_permission(self::PERM_AUDITOR, false);
            foreach ($capturistas as $u) {
                if ((int) $u['Id'] === $user_id) {
                    $asignado_nombre = $u['Nombre'];
                    break;
                }
            }
            if ($asignado_nombre === null) {
                $this->json(['success' => false, 'message' => 'El usuario no tiene el permiso de captura de arqueos.']);
            }
        }

        // Nombre del asignado anterior (para auditoría)
        $anterior_id     = isset($caja['asignado_user_id']) ? (int) $caja['asignado_user_id'] : 0;
        $anterior_nombre = $anterior_id > 0 ? $this->sql_nombre_usuario($anterior_id) : null;

        if ($anterior_id === (int) ($user_id ?? 0)) {
            $this->json(['success' => true, 'asignado_nombre' => $asignado_nombre, 'message' => 'Sin cambios.']);
        }

        $this->sql_begin();
        try {
            if (!$this->cajasModel->asignar($caja_id, $user_id)) {
                throw new Exception('No se pudo asignar la caja.');
            }
            $ok_log = $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_ASIGNAR_CAJA,
                (int) $caja['sesion_id'], $caja_id, (int) $caja['sucursal_id'],
                $anterior_id > 0 ? ['asignado_user_id' => $anterior_id, 'asignado_nombre' => $anterior_nombre] : null,
                $user_id !== null ? ['asignado_user_id' => $user_id, 'asignado_nombre' => $asignado_nombre] : null,
                $this->user_id(), $this->user_name()
            );
            if (!$ok_log) {
                throw new Exception('No se pudo registrar la auditoría.');
            }
            $this->cajasModel->sql->commit();
        } catch (Exception $e) {
            $this->cajasModel->sql->rollBack();
            $this->json(['success' => false, 'message' => $e->getMessage()]);
        }
        $this->json(['success' => true, 'asignado_nombre' => $asignado_nombre]);
    }

    /** Nombre de un usuario por Id (para auditoría de reasignaciones). */
    private function sql_nombre_usuario(int $user_id): ?string
    {
        $rows = $this->cajasModel->sql->select(
            "SELECT Nombre FROM [TG].[dbo].[Usuario] WHERE Id = ?;",
            [$user_id]
        );
        return $rows ? ($rows[0]['Nombre'] ?? null) : null;
    }

    /* ===================================================================== */
    /* Ciclo de la sesión (admin)                                            */
    /* ===================================================================== */

    /**
     * Crea una sesión 'programado' y genera una caja 'pendiente' por cada
     * sucursal configurada. POST: nombre, fecha (YYYY-MM-DD).
     */
    public function crear_sesion(): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);
        header('Content-Type: application/json');

        $in     = $this->input();
        $nombre = trim($in['nombre'] ?? '');
        $fecha  = trim($in['fecha'] ?? '');
        $tipo   = ($in['tipo'] ?? '') === self::TIPO_MENSUAL ? self::TIPO_MENSUAL : self::TIPO_SIMULTANEO;
        // Cada tipo exige su propio permiso (73 simultáneo / 119 mensual).
        if (!authorized($tipo === self::TIPO_MENSUAL ? self::PERM_MENSUAL : self::PERM_ADMIN)) {
            $this->denegar();
        }
        // Mensual: nace abierto (la única persona que captura no necesita "programar").
        $estado_inicial = $tipo === self::TIPO_MENSUAL ? 'abierto' : 'programado';

        if ($nombre === '' || $fecha === '') {
            $this->json(['success' => false, 'message' => 'Nombre y fecha son obligatorios.']);
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            $this->json(['success' => false, 'message' => 'Fecha inválida (use YYYY-MM-DD).']);
        }

        $base = $this->capitalBaseModel->get_all();

        $this->sql_begin();
        try {
            $sesion_id = $this->sesionesModel->create($nombre, $fecha, (int) $this->user_id(), $tipo, $estado_inicial);
            if (!$sesion_id) {
                throw new Exception('No se pudo crear la sesión.');
            }
            $sucursales_hechas = [];
            foreach (self::SUCURSALES as $s) {
                $this->cajasModel->create([
                    'sesion_id'       => $sesion_id,
                    'sucursal_id'     => $s['id'],
                    'sucursal_nombre' => $s['nombre'],
                    'caja_numero'     => $s['caja'],
                ]);
                if (isset($sucursales_hechas[$s['id']])) {
                    continue;
                }
                $sucursales_hechas[$s['id']] = true;
                $ok_extra = $this->concentradoExtrasModel->upsert($sesion_id, (int) $s['id'], [
                    'capital_trabajo' => $base[$s['id']] ?? 0.0,
                    'gastos_tramite'  => 0.0,
                    'adeudo'          => 0.0,
                    'reinversion'     => 0.0,
                    'utilidad'        => 0.0,
                ], $this->user_id());
                if (!$ok_extra) {
                    throw new Exception('No se pudo copiar el capital base de la sucursal ' . $s['id'] . '.');
                }
            }
            $ok_log = $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_CREAR_SESION,
                (int) $sesion_id, null, null,
                null,
                ['nombre' => $nombre, 'fecha' => $fecha, 'tipo' => $tipo],
                $this->user_id(), $this->user_name()
            );
            if (!$ok_log) {
                throw new Exception('No se pudo registrar la auditoría.');
            }
            $this->sesionesModel->sql->commit();
            $this->json(['success' => true, 'sesion_id' => $sesion_id]);
        } catch (Exception $e) {
            $this->sesionesModel->sql->rollBack();
            $this->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /** Soft delete de una sesión (cualquier estado). Solo ELIMINAR_USER_IDS. */
    public function eliminar_sesion($sesion_id): void
    {
        header('Content-Type: application/json');
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            $this->json(['success' => false, 'message' => 'Sesión no encontrada.']);
        }
        if (!$this->puede_eliminar($this->es_mensual($sesion))) {
            http_response_code(403);
            $this->json(['success' => false, 'message' => 'No autorizado.']);
        }
        $ok = $this->sesionesModel->soft_delete((int) $sesion_id, (int) $this->user_id());
        if ($ok) {
            $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_ELIMINAR_SESION,
                (int) $sesion_id, null, null,
                ['nombre' => $sesion['nombre'], 'fecha' => $sesion['fecha'], 'estado' => $sesion['estado'], 'tipo' => $sesion['tipo'] ?? self::TIPO_SIMULTANEO], null,
                $this->user_id(), $this->user_name()
            );
        }
        $this->json(['success' => (bool) $ok]);
    }

    /** Abre una sesión: programado -> abierto. */
    public function abrir($sesion_id): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);
        header('Content-Type: application/json');

        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            $this->json(['success' => false, 'message' => 'Sesión no encontrada.']);
        }
        $this->exigir_acceso($sesion, true);
        if ($sesion['estado'] !== 'programado') {
            $this->json(['success' => false, 'message' => 'Solo se puede abrir una sesión programada.']);
        }
        $ok = $this->sesionesModel->set_estado((int) $sesion_id, 'abierto');
        if ($ok) {
            $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_ABRIR_SESION,
                (int) $sesion_id, null, null,
                ['estado' => 'programado'], ['estado' => 'abierto'],
                $this->user_id(), $this->user_name()
            );
        }
        $this->json(['success' => (bool) $ok]);
    }

    /**
     * Cierra una sesión: exige que todas las cajas estén completadas.
     * abierto -> cerrado (inmutable).
     */
    public function cerrar($sesion_id): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);
        header('Content-Type: application/json');

        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            $this->json(['success' => false, 'message' => 'Sesión no encontrada.']);
        }
        $this->exigir_acceso($sesion, true);
        if ($this->es_mensual($sesion)) {
            $this->json(['success' => false, 'message' => 'Los arqueos mensuales no se cierran.']);
        }
        if ($sesion['estado'] !== 'abierto') {
            $this->json(['success' => false, 'message' => 'Solo se puede cerrar una sesión abierta.']);
        }
        if (!$this->cajasModel->todas_completadas((int) $sesion_id)) {
            $pendientes = array_map(
                fn($c) => $c['sucursal_nombre'] . ' (Caja ' . $c['caja_numero'] . ')',
                $this->cajasModel->pendientes((int) $sesion_id)
            );
            $this->json([
                'success'    => false,
                'message'    => 'Faltan cajas por completar.',
                'pendientes' => $pendientes,
            ]);
        }
        $ok = $this->sesionesModel->set_estado((int) $sesion_id, 'cerrado', $this->user_id());
        if ($ok) {
            $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_CERRAR_SESION,
                (int) $sesion_id, null, null,
                ['estado' => 'abierto'], ['estado' => 'cerrado'],
                $this->user_id(), $this->user_name()
            );
        }
        $this->json(['success' => (bool) $ok]);
    }

    /* ===================================================================== */
    /* Captura de caja (auditor)                                             */
    /* ===================================================================== */

    /** Formulario de captura de una caja (solo-lectura si la sesión está cerrada). */
    public function caja($caja_id): void
    {
        $this->guard([self::PERM_AUDITOR, self::PERM_ADMIN, self::PERM_MENSUAL]);

        $caja = $this->cajasModel->find((int) $caja_id);
        if (!$caja) {
            (new Errors())->get404();
            return;
        }
        $sesion = $this->sesionesModel->find((int) $caja['sesion_id']);
        if (!$sesion) {
            (new Errors())->get404();
            return;
        }
        $this->exigir_acceso($sesion);
        if (!$this->puede_capturar($caja, $sesion)) {
            http_response_code(403);
            echo 'No tienes asignada esta caja. Pide a un administrador que te la asigne.';
            return;
        }
        $mensual        = $this->es_mensual($sesion);
        $denominaciones = $this->denominacionesModel->by_caja((int) $caja_id);
        $vales          = $this->valesModel->by_caja((int) $caja_id);
        // El administrador puede seguir modificando una sesión cerrada
        // (los cambios quedan en la bitácora de auditoría).
        $solo_lectura   = ($sesion['estado'] === 'cerrado') && !$this->es_admin_de($sesion);
        $estructura     = self::DENOMINACIONES;
        // Waterfill (sucursal_id 1) maneja más vales que el resto.
        $max_vales      = ((int) $caja['sucursal_id'] === 1) ? 5 : 3;

        echo $this->twig->render($this->route . 'caja.html', compact(
            'caja', 'sesion', 'denominaciones', 'vales', 'solo_lectura', 'estructura', 'max_vales', 'mensual'
        ));
    }

    /**
     * Formato imprimible de UNA hoja con el resumen del arqueo de la caja
     * (lo guardado en BD) y espacios de firma para cajero y auditor.
     */
    public function imprimir_caja($caja_id): void
    {
        $this->guard([self::PERM_AUDITOR, self::PERM_ADMIN, self::PERM_MENSUAL]);

        $caja = $this->cajasModel->find((int) $caja_id);
        if (!$caja) {
            (new Errors())->get404();
            return;
        }
        $sesion = $this->sesionesModel->find((int) $caja['sesion_id']);
        if (!$sesion) {
            (new Errors())->get404();
            return;
        }
        $this->exigir_acceso($sesion);
        if (!$this->puede_capturar($caja, $sesion)) {
            http_response_code(403);
            echo 'No tienes asignada esta caja. Pide a un administrador que te la asigne.';
            return;
        }
        if ($caja['estado'] === 'pendiente') {
            echo 'La caja aún no tiene captura guardada.';
            return;
        }
        $vales  = $this->valesModel->by_caja((int) $caja_id);

        $mensual = $this->es_mensual($sesion);
        echo $this->twig->render($this->route . 'caja_impresion.html', compact('caja', 'sesion', 'vales', 'mensual'));
    }

    /**
     * Guarda la captura de una caja. POST (JSON o form):
     *   cajero_nombre, encargado_revision,
     *   go_exchange_dolares, go_exchange_mxn, costo_promedio,
     *   tipo_cambio_compra, tipo_cambio_venta (informativos, no entran en cálculos),
     *   denominaciones[] => {seccion,moneda,tipo,denominacion,valor_bolsa,cantidad},
     *   vales[]          => {numero_vale,fecha,concepto,dolares,mxn}
     * Recalcula todos los totales y marca la caja como completada.
     */
    public function guardar_caja($caja_id): void
    {
        $this->guard([self::PERM_AUDITOR, self::PERM_ADMIN, self::PERM_MENSUAL]);
        header('Content-Type: application/json');

        $caja = $this->cajasModel->find((int) $caja_id);
        if (!$caja) {
            $this->json(['success' => false, 'message' => 'Caja no encontrada.']);
        }
        $sesion = $this->sesionesModel->find((int) $caja['sesion_id']);
        if (!$sesion) {
            $this->json(['success' => false, 'message' => 'Sesión no encontrada.']);
        }
        $this->exigir_acceso($sesion);
        if (!$this->puede_capturar($caja, $sesion)) {
            $this->json(['success' => false, 'message' => 'No tienes asignada esta caja.']);
        }
        if ($sesion['estado'] === 'cerrado' && !$this->es_admin_de($sesion)) {
            $this->json(['success' => false, 'message' => 'La sesión está cerrada; la caja no se puede modificar.']);
        }
        if (!in_array($sesion['estado'], ['abierto', 'cerrado'], true)) {
            $this->json(['success' => false, 'message' => 'La sesión debe estar abierta para capturar.']);
        }

        // Datos de entrada (soporta JSON body o $_POST). Se permite guardado
        // parcial (p.ej. solo el nombre del cajero) mientras la sesión esté
        // abierta; los campos numéricos ausentes se toman como 0.
        $in = $this->input();

        $denom_rows = $this->normalizar_denominaciones($in['denominaciones'] ?? []);
        $vales_in   = $in['vales'] ?? [];

        $go = [
            'go_exchange_dolares' => (float) ($in['go_exchange_dolares'] ?? 0),
            'go_exchange_mxn'     => (float) ($in['go_exchange_mxn'] ?? 0),
            'costo_promedio'      => (float) ($in['costo_promedio'] ?? 0),
        ];

        $totales = $this->calcular_totales_caja($denom_rows, $vales_in, $go);
        $totales['cajero_nombre']      = trim($in['cajero_nombre'] ?? '') ?: $caja['cajero_nombre'];
        $totales['encargado_revision'] = trim($in['encargado_revision'] ?? '');
        // Tipos de cambio informativos: se guardan tal cual, no entran en cálculos.
        $totales['tipo_cambio_compra'] = (float) ($in['tipo_cambio_compra'] ?? 0);
        $totales['tipo_cambio_venta']  = (float) ($in['tipo_cambio_venta'] ?? 0);
        // Mensual: cada sucursal se cuenta un día distinto. Se guarda la fecha
        // capturada (o la de hoy si es el primer guardado y no se mandó).
        $totales['fecha_arqueo'] = null;
        if ($this->es_mensual($sesion)) {
            $f = trim((string) ($in['fecha_arqueo'] ?? ''));
            $d = DateTime::createFromFormat('!Y-m-d', $f);
            if ($f !== '' && (!$d || $d->format('Y-m-d') !== $f)) {
                $this->json(['success' => false, 'message' => 'Fecha de arqueo inválida.']);
            }
            if ($d) {
                // Una caja no se cuenta en el futuro ni antes de que existiera el módulo.
                if ($f > date('Y-m-d') || $f < '2020-01-01') {
                    $this->json(['success' => false, 'message' => 'La fecha de arqueo no puede ser futura ni anterior a 2020.']);
                }
                $totales['fecha_arqueo'] = $f;
            } else {
                $totales['fecha_arqueo'] = $this->fecha_ymd($caja['fecha_arqueo'] ?? '') ?: date('Y-m-d');
            }
        }

        $snap_antes = $this->snapshot_caja(
            $caja,
            $this->denominacionesModel->by_caja((int) $caja_id),
            $this->valesModel->by_caja((int) $caja_id)
        );

        $this->sql_begin();
        try {
            $this->denominacionesModel->delete_by_caja((int) $caja_id);
            $this->valesModel->delete_by_caja((int) $caja_id);
            $this->denominacionesModel->insert_bulk((int) $caja_id, $denom_rows);
            $this->valesModel->insert_bulk((int) $caja_id, $vales_in);
            $this->cajasModel->update_totales((int) $caja_id, $totales);
            $snap_despues = $this->snapshot_caja($totales, $denom_rows, $vales_in);
            $ok_log = $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_GUARDAR_CAJA,
                (int) $caja['sesion_id'], (int) $caja_id, (int) $caja['sucursal_id'],
                $snap_antes, $snap_despues,
                $this->user_id(), $this->user_name()
            );
            if (!$ok_log) {
                throw new Exception('No se pudo registrar la auditoría de la caja.');
            }
            $this->cajasModel->sql->commit();
            $this->json(['success' => true, 'totales' => $totales]);
        } catch (Exception $e) {
            $this->cajasModel->sql->rollBack();
            $this->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /* ===================================================================== */
    /* Auditoría operativa (solo arqueos mensuales, permiso 119)             */
    /* ===================================================================== */

    private const OP_TITULOS = [
        'operativa'  => 'Operativa',
        'imagen'     => 'Imagen',
        'mobiliario' => 'Mobiliario',
        'seguridad'  => 'Seguridad',
        'legal'      => 'Legal',
    ];

    /** Nombre de la sucursal por id (null si no existe en SUCURSALES). */
    private function sucursal_nombre(int $sucursal_id): ?string
    {
        foreach (self::SUCURSALES as $s) {
            if ($s['id'] === $sucursal_id) {
                return $s['nombre'];
            }
        }
        return null;
    }

    /**
     * Calificaciones de la auditoría operativa. Por sección:
     * puntos cumplidos / puntos evaluados * 100 (no_aplica y pendiente no
     * cuentan). Final = promedio de las secciones con puntos evaluados.
     * $resultados: item_id => 'cumple'|'no_cumple'|'no_aplica'|'pendiente'.
     */
    private function calcular_operativa(array $items, array $resultados): array
    {
        $r   = $this->resumen_secciones_operativa($items, $resultados);
        $cal = [];
        foreach (array_keys(self::OP_TITULOS) as $sec) {
            $cal[$sec] = $r['secciones'][$sec]['pct'];
        }
        $cal['final']      = $r['final'];
        $cal['pendientes'] = $r['pendientes'];
        return $cal;
    }

    /**
     * Por sección: alcance (puntos evaluados), obtenido (puntos cumplidos) y
     * % de cumplimiento; más el promedio final y los puntos pendientes.
     */
    private function resumen_secciones_operativa(array $items, array $resultados): array
    {
        $secciones = [];
        foreach (array_keys(self::OP_TITULOS) as $sec) {
            $secciones[$sec] = ['alcance' => 0, 'obtenido' => 0, 'pct' => null];
        }
        $pendientes = 0;
        foreach ($items as $it) {
            $res = $resultados[(int) $it['id']] ?? 'pendiente';
            $sec = $it['seccion'];
            if ($res === 'cumple') {
                $secciones[$sec]['obtenido'] += (int) $it['puntos'];
                $secciones[$sec]['alcance']  += (int) $it['puntos'];
            } elseif ($res === 'no_cumple') {
                $secciones[$sec]['alcance'] += (int) $it['puntos'];
            } elseif ($res === 'pendiente') {
                $pendientes++;
            }
        }
        $suma = 0.0;
        $n = 0;
        foreach ($secciones as $sec => &$s) {
            if ($s['alcance'] > 0) {
                $s['pct'] = round($s['obtenido'] / $s['alcance'] * 100, 2);
                $suma += $s['pct'];
                $n++;
            }
        }
        unset($s);
        return [
            'secciones'  => $secciones,
            'final'      => $n > 0 ? round($suma / $n, 2) : null,
            'pendientes' => $pendientes,
        ];
    }

    /** Sesión mensual + sucursal válida o corta con 404/JSON. Devuelve [sesion, nombre_sucursal]. */
    private function contexto_operativa(int $sesion_id, int $sucursal_id, bool $json): array
    {
        $sesion = $this->sesionesModel->find($sesion_id);
        $nombre = $this->sucursal_nombre($sucursal_id);
        if (!$sesion || $nombre === null) {
            if ($json) {
                $this->json(['success' => false, 'message' => 'Sesión o sucursal no encontrada.']);
            }
            (new Errors())->get404();
            exit;
        }
        $this->exigir_acceso($sesion, true);
        if (!$this->es_mensual($sesion)) {
            if ($json) {
                $this->json(['success' => false, 'message' => 'La auditoría operativa solo aplica a arqueos mensuales.']);
            }
            (new Errors())->get404();
            exit;
        }
        return [$sesion, $nombre];
    }

    /** Formulario de la auditoría operativa de una sucursal. */
    public function operativa($sesion_id, $sucursal_id): void
    {
        $this->guard([self::PERM_MENSUAL]);
        [$sesion, $sucursal_nombre] = $this->contexto_operativa((int) $sesion_id, (int) $sucursal_id, false);
        $sucursal_id = (int) $sucursal_id;

        $items = $this->operativaModel->items();
        $aud   = $this->operativaModel->find((int) $sesion_id, $sucursal_id);
        $det   = $aud ? $this->operativaModel->detalle((int) $aud['id']) : [];

        if (!$aud) {
            // Valores iniciales: el cajero de la caja ya capturada y el usuario actual como auditor.
            $cajero = '';
            foreach ($this->cajasModel->by_sesion((int) $sesion_id) as $c) {
                if ((int) $c['sucursal_id'] === $sucursal_id && trim((string) $c['cajero_nombre']) !== '') {
                    $cajero = $c['cajero_nombre'];
                    break;
                }
            }
            $aud = [
                'cajero_nombre'    => $cajero,
                'encargado_nombre' => '',
                'auditor_nombre'   => $this->user_name(),
                'fecha'            => date('Y-m-d'),
                'cal_final'        => null,
                'pendientes'       => count($items),
            ];
        } else {
            $aud['fecha'] = $this->fecha_ymd($aud['fecha'] ?? '');
        }

        $secciones = [];
        foreach (self::OP_TITULOS as $clave => $titulo) {
            $secciones[$clave] = ['titulo' => $titulo, 'items' => []];
        }
        foreach ($items as $it) {
            $r = $det[(int) $it['id']] ?? null;
            $it['resultado'] = $r['resultado'] ?? 'pendiente';
            $it['hallazgo']  = $r['hallazgo'] ?? '';
            $secciones[$it['seccion']]['items'][] = $it;
        }

        $mensual = true;
        echo $this->twig->render($this->route . 'operativa.html', compact(
            'sesion', 'sucursal_id', 'sucursal_nombre', 'secciones', 'aud', 'mensual'
        ));
    }

    /**
     * Concentrado de calificaciones de la auditoría operativa: una fila por
     * sucursal con las 5 secciones y el promedio, de mayor a menor. Las
     * sucursales sin auditoría van al final. Solo arqueos mensuales (119).
     */
    public function calificaciones($sesion_id): void
    {
        $this->guard([self::PERM_MENSUAL]);
        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            (new Errors())->get404();
            return;
        }
        $this->exigir_acceso($sesion, true);
        if (!$this->es_mensual($sesion)) {
            (new Errors())->get404();
            return;
        }

        $auditorias = $this->operativaModel->by_sesion((int) $sesion_id);
        $claves = ['operativa', 'imagen', 'mobiliario', 'seguridad', 'legal'];
        $filas = [];
        $vistas = [];
        foreach (self::SUCURSALES as $s) {
            if (isset($vistas[$s['id']])) {
                continue; // Waterfill y Perez Serna tienen 2 cajas pero una sola auditoría
            }
            $vistas[$s['id']] = true;
            $a = $auditorias[$s['id']] ?? null;
            $fila = [
                'sucursal_id' => $s['id'],
                'sucursal'    => $s['nombre'],
                'auditada'    => $a !== null,
                'final'       => $a && $a['cal_final'] !== null ? (float) $a['cal_final'] : null,
                'pendientes'  => $a ? (int) $a['pendientes'] : 0,
                'fecha'       => $a ? $this->fecha_ymd($a['fecha'] ?? '') : '',
            ];
            foreach ($claves as $c) {
                $fila[$c] = $a && $a['cal_' . $c] !== null ? (float) $a['cal_' . $c] : null;
            }
            $filas[] = $fila;
        }
        // Mayor promedio primero; sin calificación al final (orden estable por nombre).
        usort($filas, function ($x, $y) {
            if ($x['final'] === null && $y['final'] === null) {
                return strcmp($x['sucursal'], $y['sucursal']);
            }
            if ($x['final'] === null) { return 1; }
            if ($y['final'] === null) { return -1; }
            return $y['final'] <=> $x['final'] ?: strcmp($x['sucursal'], $y['sucursal']);
        });

        // Promedio de cada columna sobre las sucursales que sí tienen calificación.
        $promedios = [];
        foreach (array_merge($claves, ['final']) as $c) {
            $vals = array_filter(array_column($filas, $c), fn($v) => $v !== null);
            $promedios[$c] = $vals ? round(array_sum($vals) / count($vals), 2) : null;
        }
        $auditadas = count(array_filter($filas, fn($f) => $f['auditada']));

        $titulos = self::OP_TITULOS;
        $mensual = true;
        echo $this->twig->render($this->route . 'calificaciones.html', compact(
            'sesion', 'filas', 'promedios', 'titulos', 'auditadas', 'mensual'
        ));
    }

    /**
     * Carátula imprimible de la auditoría operativa de una sucursal
     * (resumen de las 5 secciones, calificación final y firmas).
     */
    public function caratula($sesion_id, $sucursal_id): void
    {
        $this->guard([self::PERM_MENSUAL]);
        [$sesion, $sucursal_nombre] = $this->contexto_operativa((int) $sesion_id, (int) $sucursal_id, false);

        $aud = $this->operativaModel->find((int) $sesion_id, (int) $sucursal_id);
        if (!$aud) {
            echo 'Aún no hay una auditoría operativa guardada para esta sucursal.';
            return;
        }
        $items = $this->operativaModel->items();
        $det   = $this->operativaModel->detalle((int) $aud['id']);
        $resultados = [];
        foreach ($items as $it) {
            $resultados[(int) $it['id']] = $det[(int) $it['id']]['resultado'] ?? 'pendiente';
        }
        $resumen = $this->resumen_secciones_operativa($items, $resultados);
        $aud['fecha'] = $this->fecha_ymd($aud['fecha'] ?? '');

        $titulos = self::OP_TITULOS;
        echo $this->twig->render($this->route . 'caratula.html', compact(
            'sesion', 'sucursal_nombre', 'aud', 'resumen', 'titulos'
        ));
    }

    /**
     * Guarda la auditoría operativa. POST JSON: cajero_nombre, encargado_nombre,
     * auditor_nombre, fecha, items[] => {item_id, resultado, hallazgo}.
     * Se permite guardado parcial: los puntos sin resultado quedan 'pendiente'.
     */
    public function guardar_operativa($sesion_id, $sucursal_id): void
    {
        $this->guard([self::PERM_MENSUAL]);
        header('Content-Type: application/json');
        [$sesion, ] = $this->contexto_operativa((int) $sesion_id, (int) $sucursal_id, true);
        $sesion_id   = (int) $sesion_id;
        $sucursal_id = (int) $sucursal_id;

        $in = $this->input();

        $fecha = trim((string) ($in['fecha'] ?? ''));
        if ($fecha === '') {
            $fecha = date('Y-m-d');
        }
        $d = DateTime::createFromFormat('!Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) {
            $this->json(['success' => false, 'message' => 'Fecha de auditoría inválida.']);
        }
        if ($fecha > date('Y-m-d') || $fecha < '2020-01-01') {
            $this->json(['success' => false, 'message' => 'La fecha de la auditoría no puede ser futura ni anterior a 2020.']);
        }

        $texto = fn($v, int $max) => mb_substr(trim((string) $v), 0, $max);
        $enc = [
            'cajero_nombre'    => $texto($in['cajero_nombre'] ?? '', 120),
            'encargado_nombre' => $texto($in['encargado_nombre'] ?? '', 120),
            'auditor_nombre'   => $texto($in['auditor_nombre'] ?? '', 120),
            'fecha'            => $fecha,
        ];

        // Solo se aceptan puntos del catálogo; los demás se ignoran.
        $items = $this->operativaModel->items();
        $por_id = [];
        foreach ($items as $it) {
            $por_id[(int) $it['id']] = $it;
        }
        $enviados = [];
        foreach ((array) ($in['items'] ?? []) as $row) {
            if (is_array($row) && isset($row['item_id'])) {
                $enviados[(int) $row['item_id']] = $row;
            }
        }
        $detalle = [];
        $resultados = [];
        foreach ($por_id as $id => $it) {
            $row = $enviados[$id] ?? [];
            $res = in_array($row['resultado'] ?? '', ArqueoOperativaModel::RESULTADOS, true) ? $row['resultado'] : 'pendiente';
            $hall = $res === 'no_cumple' ? $texto($row['hallazgo'] ?? '', 300) : '';
            $detalle[] = [
                'item_id'  => $id,
                'puntos'   => (int) $it['puntos'],
                'resultado' => $res,
                'hallazgo' => $hall !== '' ? $hall : null,
            ];
            $resultados[$id] = $res;
        }
        $cal = $this->calcular_operativa($items, $resultados);

        // Snapshot plano antes/después para la bitácora (solo lo que cambió se ve en el diff).
        $snapshot = function (?array $aud, array $res, array $hall) use ($por_id): array {
            $s = [
                'cajero_nombre'    => $aud['cajero_nombre'] ?? null,
                'encargado_nombre' => $aud['encargado_nombre'] ?? null,
                'auditor_nombre'   => $aud['auditor_nombre'] ?? null,
                'fecha_arqueo'     => $aud['fecha'] ?? null,
                'cal_final'        => $aud['cal_final'] ?? null,
            ];
            foreach ($por_id as $id => $it) {
                $clave = self::OP_TITULOS[$it['seccion']] . ' ' . $it['orden'] . '. ' . mb_substr($it['descripcion'], 0, 45);
                $r = $res[$id] ?? 'pendiente';
                $s[$clave] = $r . (($hall[$id] ?? '') !== '' ? ' — ' . $hall[$id] : '');
            }
            return $s;
        };
        $previa = $this->operativaModel->find($sesion_id, $sucursal_id);
        $res_antes = $hall_antes = [];
        if ($previa) {
            foreach ($this->operativaModel->detalle((int) $previa['id']) as $iid => $r) {
                $res_antes[$iid]  = $r['resultado'];
                $hall_antes[$iid] = (string) ($r['hallazgo'] ?? '');
            }
            $previa['fecha'] = $this->fecha_ymd($previa['fecha'] ?? '');
        }
        $hall_despues = [];
        foreach ($detalle as $x) {
            $hall_despues[$x['item_id']] = (string) ($x['hallazgo'] ?? '');
        }
        $antes   = $previa ? $snapshot($previa, $res_antes, $hall_antes) : null;
        $despues = $snapshot($enc + ['cal_final' => $cal['final']], $resultados, $hall_despues);
        $despues['fecha_arqueo'] = $enc['fecha'];

        $this->sql_begin();
        try {
            $id = $this->operativaModel->guardar($sesion_id, $sucursal_id, $enc, $cal, $detalle, $this->user_id());
            if (!$id) {
                throw new Exception('No se pudo guardar la auditoría operativa.');
            }
            $ok_log = $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_GUARDAR_OPERATIVA,
                $sesion_id, null, $sucursal_id,
                $antes, $despues,
                $this->user_id(), $this->user_name()
            );
            if (!$ok_log) {
                throw new Exception('No se pudo registrar la auditoría.');
            }
            $this->operativaModel->sql->commit();
        } catch (Exception $e) {
            $this->operativaModel->sql->rollBack();
            $this->json(['success' => false, 'message' => $e->getMessage()]);
        }
        $this->json(['success' => true, 'calificaciones' => $cal]);
    }

    /* ===================================================================== */
    /* Concentrado (admin)                                                   */
    /* ===================================================================== */

    /**
     * Consolidado de la sesión, agrupando las cajas por sucursal
     * (Waterfill C1+C2, Perez Serna C1+C2 se suman).
     */
    public function concentrado($sesion_id): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            (new Errors())->get404();
            return;
        }
        $this->exigir_acceso($sesion, true);
        $mensual = $this->es_mensual($sesion);
        $cajas  = $this->cajasModel->by_sesion((int) $sesion_id);
        $extras = $this->concentradoExtrasModel->by_sesion((int) $sesion_id);

        $grupos = [];
        foreach ($cajas as $c) {
            $sid = (int) $c['sucursal_id'];
            if (!isset($grupos[$sid])) {
                $grupos[$sid] = [
                    'sucursal_id' => $sid,
                    'sucursal'    => $c['sucursal_nombre'],
                    'D'           => 0, // Total en Sistemas M.N.
                    'E'           => 0, // Total Conteo Físico sin Vales
                    'G'           => 0, // Vales Autorizados
                    'cajas'       => [],
                ];
            }
            $cD = (float) $c['total_en_sistema'];
            // E: físico MXN + (físico USD valuado al costo promedio de la caja)
            $cE = (float) $c['total_fisico_mxn']
                + ((float) $c['total_fisico_dolares'] * (float) $c['costo_promedio']);
            $cG = (float) $c['gran_total_vales_mxn'];
            $grupos[$sid]['D'] += $cD;
            $grupos[$sid]['E'] += $cE;
            $grupos[$sid]['G'] += $cG;
            $grupos[$sid]['cajas'][] = [
                'caja_numero' => (int) $c['caja_numero'],
                'D'           => $cD,
                'E'           => $cE,
                'F'           => $cE - $cD,
                'G'           => $cG,
                'H'           => $cE - $cD + $cG,
            ];
        }

        foreach ($grupos as $sid => &$g) {
            $ex = $extras[$sid] ?? null;
            $g['capital_trabajo'] = (float) ($ex['capital_trabajo'] ?? 0);
            $g['gastos_tramite']  = (float) ($ex['gastos_tramite']  ?? 0);
            $g['adeudo']          = (float) ($ex['adeudo']          ?? 0);
            $g['reinversion']     = (float) ($ex['reinversion']     ?? 0);
            $g['utilidad']        = (float) ($ex['utilidad']        ?? 0);

            // F: Faltantes/Sobrantes sin vales = E - D
            $g['F'] = $g['E'] - $g['D'];
            // H: Faltante Real de Arqueo = E - D + G
            $g['H'] = $g['E'] - $g['D'] + $g['G'];
            // L: Conteo Físico, Vales y Gastos = E + Gastos + Adeudo + G
            $g['L'] = $g['E'] + $g['gastos_tramite'] + $g['adeudo'] + $g['G'];
            // N: Capital, Utilidad y Reinversión = Capital + Reinversión + Utilidad
            $g['N'] = $g['capital_trabajo'] + $g['reinversion'] + $g['utilidad'];
            // O: Variación del Arqueo vs Indicadores D2GO = L - N
            $g['O'] = $g['L'] - $g['N'];
        }
        unset($g);

        $imagenes_count = $this->concentradoImagenesModel->count_by_sesion((int) $sesion_id);
        foreach ($grupos as $sid => &$g) {
            $g['imagenes'] = $imagenes_count[$sid] ?? 0;
        }
        unset($g);

        $concentrado = array_values($grupos);
        echo $this->twig->render($this->route . 'concentrado.html', compact('sesion', 'concentrado', 'mensual'));
    }

    /** Historial de auditoría de una sesión (solo admin). */
    public function auditoria($sesion_id): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            (new Errors())->get404();
            return;
        }
        $this->exigir_acceso($sesion, true);
        $mensual = $this->es_mensual($sesion);
        $logs = $this->auditLogModel->by_sesion((int) $sesion_id);

        // Mapa sucursal_id => nombre para mostrar en la tabla
        $sucursales = [];
        foreach (self::SUCURSALES as $s) {
            $sucursales[$s['id']] = $s['nombre'];
        }

        echo $this->twig->render($this->route . 'auditoria.html', compact('sesion', 'logs', 'sucursales', 'mensual'));
    }

    /**
     * Guarda (upsert) los 5 valores manuales de una sucursal en una sesión:
     * Capital de Trabajo, Gastos en trámite, Adeudo, Reinversión, Utilidad.
     * POST JSON: sesion_id, sucursal_id, capital_trabajo, gastos_tramite,
     * adeudo, reinversion, utilidad.
     * actualizar_base (bool, opcional): además guarda capital_trabajo como base.
     */
    public function guardar_concentrado_extra(): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);
        header('Content-Type: application/json');

        $in          = $this->input();
        $sesion_id   = (int) ($in['sesion_id']   ?? 0);
        $sucursal_id = (int) ($in['sucursal_id'] ?? 0);
        if ($sesion_id <= 0 || $sucursal_id <= 0) {
            $this->json(['success' => false, 'message' => 'Sesión y sucursal son obligatorias.']);
        }
        $this->sesion_admin_json($sesion_id);

        $datos = [
            'capital_trabajo' => (float) ($in['capital_trabajo'] ?? 0),
            'gastos_tramite'  => (float) ($in['gastos_tramite']  ?? 0),
            'adeudo'          => (float) ($in['adeudo']          ?? 0),
            'reinversion'     => (float) ($in['reinversion']     ?? 0),
            'utilidad'        => (float) ($in['utilidad']        ?? 0),
        ];

        $previos = $this->concentradoExtrasModel->by_sesion($sesion_id)[$sucursal_id] ?? null;
        $antes = $previos === null ? null : [
            'capital_trabajo' => (float) $previos['capital_trabajo'],
            'gastos_tramite'  => (float) $previos['gastos_tramite'],
            'adeudo'          => (float) $previos['adeudo'],
            'reinversion'     => (float) $previos['reinversion'],
            'utilidad'        => (float) $previos['utilidad'],
        ];

        $ok = $this->concentradoExtrasModel->upsert($sesion_id, $sucursal_id, $datos, $this->user_id());

        if ($ok) {
            $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_EDITAR_CONCENTRADO,
                $sesion_id, null, $sucursal_id,
                $antes, $datos,
                $this->user_id(), $this->user_name()
            );
        }

        if ($ok && !empty($in['actualizar_base'])) {
            $base_anterior = $this->capitalBaseModel->get_all()[$sucursal_id] ?? null;
            $ok_base = $this->capitalBaseModel->upsert(
                $sucursal_id,
                $datos['capital_trabajo'],
                $this->user_id()
            );
            if ($ok_base) {
                $this->auditLogModel->log(
                    ArqueoAuditLogModel::ACC_EDITAR_CAPITAL_BASE,
                    $sesion_id, null, $sucursal_id,
                    $base_anterior === null ? null : ['capital_trabajo' => $base_anterior],
                    ['capital_trabajo' => $datos['capital_trabajo']],
                    $this->user_id(), $this->user_name()
                );
            }
        }

        $this->json(['success' => $ok]);
    }

    /* ===================================================================== */
    /* Imágenes del concentrado (admin)                                      */
    /* ===================================================================== */

    /**
     * Sube una o varias imágenes de una sucursal en una sesión.
     * POST multipart: sesion_id, sucursal_id, imagenes[] (jpg/png, máx 10 MB).
     */
    public function subir_imagen_concentrado(): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $sesion_id   = (int) ($_POST['sesion_id']   ?? 0);
        $sucursal_id = (int) ($_POST['sucursal_id'] ?? 0);
        if ($sesion_id <= 0 || $sucursal_id <= 0 || empty($_FILES['imagenes'])) {
            $this->json(['success' => false, 'message' => 'Faltan datos o archivos.']);
        }
        $this->sesion_admin_json($sesion_id);

        $subidas = 0;
        $errores = [];
        foreach ($_FILES['imagenes']['name'] as $i => $nombre) {
            $file = [
                'name'     => $nombre,
                'type'     => $_FILES['imagenes']['type'][$i],
                'tmp_name' => $_FILES['imagenes']['tmp_name'][$i],
                'error'    => $_FILES['imagenes']['error'][$i],
                'size'     => $_FILES['imagenes']['size'][$i],
            ];
            $res = $this->concentradoImagenesModel->upload(
                $sesion_id, $sucursal_id, $file, $this->user_id()
            );
            if ($res['success']) {
                $subidas++;
                $this->auditLogModel->log(
                    ArqueoAuditLogModel::ACC_SUBIR_IMAGEN,
                    $sesion_id, null, $sucursal_id,
                    null,
                    ['imagen_id' => $res['imagen_id'], 'archivo' => $nombre],
                    $this->user_id(), $this->user_name()
                );
            } else {
                $errores[] = $nombre . ': ' . $res['message'];
            }
        }

        $this->json([
            'success' => $subidas > 0,
            'subidas' => $subidas,
            'message' => $errores ? implode(' | ', $errores) : null,
        ]);
    }

    /** JSON: imágenes de una sucursal en una sesión. */
    public function imagenes_concentrado(): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $sesion_id   = (int) ($_GET['sesion_id']   ?? 0);
        $sucursal_id = (int) ($_GET['sucursal_id'] ?? 0);
        if ($sesion_id <= 0 || $sucursal_id <= 0) {
            $this->json(['success' => false, 'message' => 'Sesión y sucursal son obligatorias.']);
        }
        $this->sesion_admin_json($sesion_id);

        $imagenes = array_map(function ($i) {
            return [
                'id'                => (int) $i['id'],
                'original_filename' => $i['original_filename'],
                'created_by_name'   => $i['created_by_name'],
                'created_at'        => $i['created_at'],
            ];
        }, $this->concentradoImagenesModel->by_sesion_sucursal($sesion_id, $sucursal_id));

        $this->json(['success' => true, 'imagenes' => $imagenes]);
    }

    /** Sirve la imagen inline. GET /arqueo/ver_imagen_concentrado/{id} */
    public function ver_imagen_concentrado($imagen_id): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $img = $this->concentradoImagenesModel->get_by_id((int) $imagen_id);
        if (!$img || empty($img['file_path'])) {
            http_response_code(404);
            echo 'Imagen no encontrada';
            return;
        }
        $ses_img = $this->sesionesModel->find((int) $img['sesion_id']);
        if (!$ses_img) {
            http_response_code(404);
            echo 'Imagen no encontrada';
            return;
        }
        $this->exigir_acceso($ses_img, true);

        $fullPath = realpath(__DIR__ . '/../../' . $img['file_path']);
        $base     = realpath(__DIR__ . '/../../' . ArqueoConcentradoImagenesModel::UPLOAD_BASE);

        if (!$fullPath || !$base || !str_starts_with($fullPath, $base) || !file_exists($fullPath)) {
            http_response_code(404);
            echo 'Archivo no encontrado';
            return;
        }

        $mime = match ($img['file_extension']) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png'         => 'image/png',
            default       => 'application/octet-stream',
        };

        header('Content-Type: ' . $mime);
        header('Content-Disposition: inline; filename="' . basename($fullPath) . '"');
        header('Content-Length: ' . filesize($fullPath));
        readfile($fullPath);
    }

    /**
     * Elimina una imagen (archivo + registro) dejando rastro en auditoría.
     * POST JSON: imagen_id.
     */
    public function eliminar_imagen_concentrado(): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $in        = $this->input();
        $imagen_id = (int) ($in['imagen_id'] ?? 0);
        $img = $imagen_id > 0 ? $this->concentradoImagenesModel->get_by_id($imagen_id) : null;
        if (!$img) {
            $this->json(['success' => false, 'message' => 'Imagen no encontrada.']);
        }
        $this->sesion_admin_json((int) $img['sesion_id']);

        $ok = $this->concentradoImagenesModel->delete($imagen_id);

        if ($ok) {
            $this->auditLogModel->log(
                ArqueoAuditLogModel::ACC_ELIMINAR_IMAGEN,
                (int) $img['sesion_id'], null, (int) $img['sucursal_id'],
                ['imagen_id' => $imagen_id, 'archivo' => $img['original_filename']],
                null,
                $this->user_id(), $this->user_name()
            );
        }

        $this->json(['success' => $ok]);
    }

    /* ===================================================================== */
    /* Exportar (admin)                                                      */
    /* ===================================================================== */

    /**
     * Exporta la sesión a Excel (una hoja por caja + Concentrado), replicando
     * el layout del formato original.
     * TODO: implementar el layout completo con PhpSpreadsheet (pendiente de
     * iteración con las vistas). Por ahora deja la cabecera lista.
     */
    public function exportar($sesion_id): void
    {
        $this->guard([self::PERM_ADMIN]);
        // Pendiente: construir el .xlsx con \PhpOffice\PhpSpreadsheet a partir de
        // by_sesion()/by_caja() y el concentrado calculado en concentrado().
        http_response_code(501);
        echo 'Exportación pendiente de implementar.';
    }

    /**
     * Descarga en Excel la relación Sucursal / Caja / Cajero / Asignado
     * de las cajas de una sesión. Solo admin.
     */
    public function exportar_cajas($sesion_id): void
    {
        $this->guard([self::PERM_ADMIN, self::PERM_MENSUAL]);

        $sesion = $this->sesionesModel->find((int) $sesion_id);
        if (!$sesion) {
            (new Errors())->get404();
            return;
        }
        $this->exigir_acceso($sesion, true);
        $mensual = $this->es_mensual($sesion);
        $cajas = $this->cajasModel->by_sesion((int) $sesion_id);

        $spreadsheet = new Spreadsheet();
        $sheet       = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Cajas');

        // Mensual: no hay asignación; la 4.ª columna es la fecha en que se contó cada caja.
        $sheet->fromArray(['Sucursal', 'Caja', 'Cajero', $mensual ? 'Fecha de arqueo' : 'Asignado'], null, 'A1');
        $sheet->getStyle('A1:D1')->getFont()->setBold(true);

        $row = 2;
        foreach ($cajas as $c) {
            $col4 = $mensual
                ? (!empty($c['fecha_arqueo']) ? date('d/m/Y', strtotime($this->fecha_ymd($c['fecha_arqueo']))) : '—')
                : ($c['asignado_nombre'] ?: 'Sin asignar');
            $sheet->fromArray([
                $c['sucursal_nombre'],
                (int) $c['caja_numero'],
                $c['cajero_nombre'] ?: '—',
                $col4,
            ], null, "A{$row}");
            $row++;
        }
        foreach (['A', 'B', 'C', 'D'] as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }

        $slug    = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', $sesion['nombre']), '-')) ?: 'sesion';
        $fecha   = substr((string) $sesion['fecha'], 0, 10);
        $archivo = "arqueo_cajas_{$slug}_{$fecha}.xlsx";

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header("Content-Disposition: attachment;filename=\"{$archivo}\"");
        header('Cache-Control: max-age=0');

        $writer = new Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    /* ===================================================================== */
    /* Lógica de cálculo y entrada                                           */
    /* ===================================================================== */

    /** Lee el cuerpo de la petición: JSON si viene como tal, si no $_POST. */
    private function input(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }

    /**
     * Convierte las denominaciones de entrada a filas listas para insertar,
     * calculando el total de cada una según el tipo.
     */
    private function normalizar_denominaciones(array $denoms): array
    {
        $rows = [];
        foreach ($denoms as $d) {
            $tipo        = $d['tipo'] ?? 'billete';
            $denom       = (float) ($d['denominacion'] ?? 0);
            $cantidad    = (int) ($d['cantidad'] ?? 0);
            $valor_bolsa = isset($d['valor_bolsa']) ? (float) $d['valor_bolsa'] : null;

            $total = $this->total_denominacion($tipo, $denom, $cantidad, $valor_bolsa);

            $rows[] = [
                'seccion'      => $d['seccion'] ?? 'cajon',
                'moneda'       => $d['moneda'] ?? 'USD',
                'tipo'         => $tipo,
                'denominacion' => $denom,
                'valor_bolsa'  => $valor_bolsa,
                'cantidad'     => $cantidad,
                'total'        => $total,
            ];
        }
        return $rows;
    }

    /**
     * Total de una denominación:
     *  - billete/moneda: cantidad * denominacion
     *  - fajilla:        cantidad * denominacion * 100  (1 fajilla = 100 billetes)
     *  - bolsa:          cantidad * valor_bolsa         (valor fijo por bolsa)
     */
    private function total_denominacion(string $tipo, float $denom, int $cantidad, ?float $valor_bolsa): float
    {
        switch ($tipo) {
            case 'fajilla':
                return $cantidad * $denom * 100;
            case 'bolsa':
                return $cantidad * (float) $valor_bolsa;
            default: // billete | moneda
                return $cantidad * $denom;
        }
    }

    /**
     * Snapshot uniforme de una caja para auditoría. $enc acepta tanto la fila
     * de arqueo_cajas como el array de totales calculados (mismas claves).
     */
    private function snapshot_caja(array $enc, array $denominaciones, array $vales): array
    {
        return [
            'cajero_nombre'       => $enc['cajero_nombre'] ?? null,
            'encargado_revision'  => $enc['encargado_revision'] ?? null,
            'go_exchange_dolares' => round((float) ($enc['go_exchange_dolares'] ?? 0), 2),
            'go_exchange_mxn'     => round((float) ($enc['go_exchange_mxn'] ?? 0), 2),
            'costo_promedio'      => round((float) ($enc['costo_promedio'] ?? 0), 4),
            'tipo_cambio_compra'  => round((float) ($enc['tipo_cambio_compra'] ?? 0), 4),
            'tipo_cambio_venta'   => round((float) ($enc['tipo_cambio_venta'] ?? 0), 4),
            'fecha_arqueo'        => $this->fecha_ymd($enc['fecha_arqueo'] ?? '') ?: null,
            'totales' => [
                'total_fisico_dolares' => round((float) ($enc['total_fisico_dolares'] ?? 0), 2),
                'total_fisico_mxn'     => round((float) ($enc['total_fisico_mxn'] ?? 0), 2),
                'total_en_sistema'     => round((float) ($enc['total_en_sistema'] ?? 0), 2),
                'gran_total_vales_mxn' => round((float) ($enc['gran_total_vales_mxn'] ?? 0), 2),
                'resultado_final'      => round((float) ($enc['resultado_final'] ?? 0), 2),
            ],
            'denominaciones' => array_values(array_map(fn($d) => [
                'seccion'      => $d['seccion'],
                'moneda'       => $d['moneda'],
                'tipo'         => $d['tipo'],
                'denominacion' => (float) $d['denominacion'],
                'cantidad'     => (int) ($d['cantidad'] ?? 0),
                'total'        => (float) ($d['total'] ?? 0),
            ], $denominaciones)),
            'vales' => array_values(array_map(fn($v) => [
                'numero_vale' => $v['numero_vale'] ?? null,
                'fecha'       => $v['fecha'] ?? null,
                'concepto'    => $v['concepto'] ?? null,
                'dolares'     => (float) ($v['dolares'] ?? 0),
                'mxn'         => (float) ($v['mxn'] ?? 0),
            ], array_filter($vales, function ($v) {
                $dolares = (float) ($v['dolares'] ?? 0);
                $mxn     = (float) ($v['mxn'] ?? 0);
                return !($dolares == 0 && $mxn == 0 && empty($v['concepto']));
            }))),
        ];
    }

    /**
     * Calcula todos los totales de una caja a partir de las denominaciones
     * (ya normalizadas con su total), los vales y los datos Go Exchange.
     */
    private function calcular_totales_caja(array $denom_rows, array $vales, array $go): array
    {
        $sum = function (string $seccion, string $moneda) use ($denom_rows): float {
            $t = 0.0;
            foreach ($denom_rows as $r) {
                if ($r['seccion'] === $seccion && $r['moneda'] === $moneda) {
                    $t += (float) $r['total'];
                }
            }
            return $t;
        };

        $total_fisico_dolares =
            $sum('cajon', 'USD') + $sum('morrallero', 'USD')
            + $sum('caja_fuerte', 'USD') + $sum('morrallero_cf', 'USD');

        $total_fisico_mxn =
            $sum('cajon', 'MXN') + $sum('morrallero', 'MXN')
            + $sum('caja_fuerte', 'MXN') + $sum('morrallero_cf', 'MXN');

        $total_vales_dolares = 0.0;
        $total_vales_mxn     = 0.0;
        foreach ($vales as $v) {
            $total_vales_dolares += (float) ($v['dolares'] ?? 0);
            $total_vales_mxn     += (float) ($v['mxn'] ?? 0);
        }
        $costo_promedio = (float) $go['costo_promedio'];

        // Los vales en dólares se convierten a MXN igual que el efectivo
        // físico en dólares (multiplican por costo_promedio), no se suman 1:1.
        $gran_total_vales_mxn = ($total_vales_dolares * $costo_promedio) + $total_vales_mxn;

        // "Total Dólares" del panel: físico + vales, ya convertidos.
        $usd_costo_promedio = ($total_fisico_dolares + $total_vales_dolares) * $costo_promedio;
        // "Total Moneda Nacional" del panel: físico + vales, ambos ya en MXN.
        $total_arqueo_mxn = $total_fisico_mxn + $total_vales_mxn;
        $total_en_sistema = ((float) $go['go_exchange_dolares'] * $costo_promedio) + (float) $go['go_exchange_mxn'];

        // Diferencias mostradas: informativas, solo conteo físico (sin vales).
        $diferencia_dolares = $total_fisico_dolares - (float) $go['go_exchange_dolares'];
        $diferencia_mxn     = $total_arqueo_mxn - (float) $go['go_exchange_mxn'];
        // Resultado final: se deriva de los totales ya sumados (incluyen vales
        // en USD exactamente una vez, vía usd_costo_promedio), no de
        // diferencia_mxn + diferencia_dolares por separado.
        $total_arqueo     = $usd_costo_promedio + $total_arqueo_mxn;
        $resultado_final  = $total_arqueo - $total_en_sistema;

        return [
            'go_exchange_dolares'  => (float) $go['go_exchange_dolares'],
            'go_exchange_mxn'      => (float) $go['go_exchange_mxn'],
            'costo_promedio'       => $costo_promedio,
            'total_fisico_dolares' => $total_fisico_dolares,
            'total_fisico_mxn'     => $total_fisico_mxn,
            'usd_costo_promedio'   => $usd_costo_promedio,
            'total_arqueo_mxn'     => $total_arqueo_mxn,
            'total_arqueo'         => $total_arqueo,
            'total_en_sistema'     => $total_en_sistema,
            'total_vales_dolares'  => $total_vales_dolares,
            'total_vales_mxn'      => $total_vales_mxn,
            'gran_total_vales_mxn' => $gran_total_vales_mxn,
            'diferencia_dolares'   => $diferencia_dolares,
            'diferencia_mxn'       => $diferencia_mxn,
            'resultado_final'      => $resultado_final,
        ];
    }

    /** Inicia transacción sobre la conexión compartida del Singleton. */
    private function sql_begin(): void
    {
        $this->sesionesModel->sql->beginTransaction();
    }
}

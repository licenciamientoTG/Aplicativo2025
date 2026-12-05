<?php

/**
 * Compras de combustible (Abastos).
 *
 * Reemplaza poco a poco el Excel COMPRAS 2026.xlsx: cada vista agrega las
 * columnas del Excel que el sistema ya puede armar o capturar.
 * Plan: docs/superpowers/specs/2026-10-27-compras-registro-plan.md
 * Permisos: docs/sql/compras_permisos.sql
 *
 * Rutas: routes/compras.php
 */

// AttachmentsPath no la carga el autoload (su archivo no termina en .class.php): cada controlador que la usa la requiere.
require_once $_SERVER['DOCUMENT_ROOT'] . '/_assets/classes/common/AttachmentsPath.php';
class Compras
{
    private const PERM_VER    = 112;  // Compras de combustible - Ver registro
    private const PERM_EDITAR = 113;  // Compras de combustible - Capturar y editar (Fase 2)

    private $twig;
    private $route;
    private $registroModel;

    public function __construct($twig)
    {
        $this->twig          = $twig;
        $this->route         = 'views/compras/';
        $this->registroModel = new ComprasRegistroModel();
    }

    /** Registro de compras: el renglón por factura del Excel COMPRAS. */
    public function registro(): void
    {
        if (!authorized(self::PERM_VER)) {
            (new Errors())->get404();
            return;
        }
        [$desde, $hasta] = $this->rango();
        echo $this->twig->render($this->route . 'registro.html', [
            'desde'       => $desde,
            'hasta'       => $hasta,
            'proveedores' => $this->registroModel->proveedores(),
            'estaciones'  => $this->registroModel->estaciones(),
            'puedeEditar' => authorized(self::PERM_EDITAR),
            'capturaOk'   => $this->registroModel->capturaDisponible(),
        ]);
    }

    /** JSON del registro para el rango y filtros recibidos. */
    public function registro_datos(): void
    {
        header('Content-Type: application/json');
        if (!authorized(self::PERM_VER)) {
            http_response_code(403);
            json_output(['error' => 'Sin permiso']);
            return;
        }
        ini_set('max_execution_time', 300);
        [$desde, $hasta] = $this->rango();
        $rows = $this->registroModel->listar($desde, $hasta, [
            'proveedor' => $_GET['proveedor'] ?? '',
            'codgas'    => $_GET['codgas'] ?? '',
            'producto'  => $_GET['producto'] ?? '',
            'faltantes' => !empty($_GET['faltantes']),
        ]);
        if ($rows === false) {
            http_response_code(500);
            json_output(['error' => 'No se pudo consultar el registro de compras']);
            return;
        }
        json_output(['data' => $rows]);
    }

    /** Abre el archivo de una remisión leída del correo (PDF o imagen en la NAS). Permiso 112. */
    public function remision_archivo($id = null): void
    {
        if (!authorized(self::PERM_VER)) {
            (new Errors())->get404();
            return;
        }
        $a = (int)$id > 0 ? $this->registroModel->remisionArchivo((int)$id) : null;
        if (!$a || trim((string)$a['ruta']) === '') {
            http_response_code(404);
            echo 'Remisión no encontrada';
            return;
        }
        $ruta = AttachmentsPath::normalizar((string)$a['ruta']);
        $real = AttachmentsPath::resolver($ruta);
        if ($real === null) {
            http_response_code(AttachmentsPath::fueraDeBase($ruta) ? 403 : 404);
            echo AttachmentsPath::fueraDeBase($ruta) ? 'Acceso al archivo denegado' : 'Archivo no encontrado en el servidor';
            return;
        }
        $visibles = ['application/pdf', 'image/png', 'image/jpeg'];
        $mime     = in_array($a['mime'], $visibles, true) ? $a['mime'] : 'application/octet-stream';
        $nombre   = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string)($a['nombre'] ?: basename($real)));

        header('Content-Type: ' . $mime);
        header('Content-Disposition: ' . ($mime === 'application/octet-stream' ? 'attachment' : 'inline') . '; filename="' . $nombre . '"');
        header('Content-Length: ' . filesize($real));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-cache');
        if (ob_get_level()) {
            ob_clean();
        }
        readfile($real);
    }

    /**
     * JSON del panel «Remisiones por ligar»: remisiones del rango (desde el 2026-11-21) sin factura, cada una con su causa
     * (leída sin factura, varias candidatas, disputada, por revisar, sin leer, otro documento, descartada) y el conteo por causa.
     * Si aún no corrió docs/sql/compras_ligue_remisiones_2026-12-03.sql, cae al cálculo anterior (todas «leída sin factura»).
     */
    public function remisiones_por_ligar(): void
    {
        header('Content-Type: application/json');
        if (!authorized(self::PERM_VER)) {
            http_response_code(403);
            json_output(['error' => 'Sin permiso']);
            return;
        }
        ini_set('max_execution_time', 300);
        [$desde, $hasta] = $this->rango();
        $ligue    = new ComprasLigueModel();
        $guardado = $ligue->disponible();
        if ($guardado) {
            $rows = $ligue->remisionesPorLigar($desde, $hasta);
        } else {
            $rows = $this->registroModel->remisionesSinFactura($desde, $hasta);
            if ($rows !== false) {
                $rows = array_map(fn($x) => $x + ['estado' => 'leida', 'liga_marca' => null, 'causa' => 'sin_factura'], $rows);
            }
        }
        if ($rows === false) {
            http_response_code(500);
            json_output(['error' => 'No se pudo consultar las remisiones']);
            return;
        }
        $resumen = array_fill_keys(ComprasLigue::CAUSAS, 0);
        foreach ($rows as $x) {
            $resumen[$x['causa']]++;
        }
        json_output(['data' => $rows, 'resumen' => $resumen, 'guardado' => $guardado]);
    }

    /* ===================================================================== */
    /* Captura (permiso PERM_EDITAR)                                          */
    /* ===================================================================== */

    /**
     * Guarda un campo capturable de una factura (uuid) o de un renglón manual (id).
     * POST: origen = factura|manual, uuid|id, campo, valor ('' borra el dato).
     */
    public function guardar_celda(): void
    {
        $this->prepararEscritura();
        $m      = $this->registroModel;
        $origen = $_POST['origen'] ?? '';
        $campo  = $_POST['campo'] ?? '';
        $valor  = $_POST['valor'] ?? '';
        $userId = $this->userId();

        if ($origen === 'factura') {
            $uuid = strtoupper(trim($_POST['uuid'] ?? ''));
            if (!preg_match('/^[0-9A-F-]{30,50}$/', $uuid) || !$m->facturaExiste($uuid)) {
                $this->fallo(404, 'Factura no encontrada');
            }
            $tipo = ComprasRegistroModel::CAMPOS_FACTURA[$campo] ?? null;
            if ($tipo === null) {
                $this->fallo(400, 'Campo no editable');
            }
            $this->exigirColumnas($campo);
            $n = $m->normalizar($tipo, $valor);
            if (!$n['ok']) {
                $this->fallo(422, $n['error']);
            }
            $antes = $m->valorFactura($uuid, $campo);
            if (!$m->guardarCampoFactura($uuid, $campo, $n['valor'], $userId)) {
                $this->fallo(500, 'No se pudo guardar');
            }
            $m->auditar('F', $uuid, 'EDITAR', $campo, $antes, $n['valor'], $userId, $this->userNombre());
        } elseif ($origen === 'manual') {
            $id   = (int)($_POST['id'] ?? 0);
            $tipo = ComprasRegistroModel::CAMPOS_MANUAL[$campo] ?? null;
            if ($tipo === null) {
                $this->fallo(400, 'Campo no editable');
            }
            $this->exigirColumnas($campo);
            $actual = $m->valorManual($id, $campo);
            if (!is_array($actual)) {
                $this->fallo(404, 'Renglón no encontrado');
            }
            $n = $m->normalizar($tipo, $valor);
            if (!$n['ok']) {
                $this->fallo(422, $n['error']);
            }
            if (($n['valor'] === null) && in_array($campo, ['fecha', 'proveedor'], true)) {
                $this->fallo(422, 'Dato obligatorio');
            }
            if (!$m->guardarCampoManual($id, $campo, $n['valor'], $userId)) {
                $this->fallo(500, 'No se pudo guardar');
            }
            $m->auditar('M', (string)$id, 'EDITAR', $campo, $actual['v'], $n['valor'], $userId, $this->userNombre());
        } else {
            $this->fallo(400, 'Origen inválido');
        }
        json_output(['ok' => true]);
    }

    /** Crea un renglón manual (compras que no llegan por correo). POST con los campos de CAMPOS_MANUAL. */
    public function renglon_manual_crear(): void
    {
        $this->prepararEscritura();
        $m = $this->registroModel;
        $d = [];
        foreach (ComprasRegistroModel::CAMPOS_MANUAL as $campo => $tipo) {
            if (!isset($_POST[$campo]) || trim((string)$_POST[$campo]) === '') {
                continue;
            }
            $this->exigirColumnas($campo);
            $n = $m->normalizar($tipo, $_POST[$campo]);
            if (!$n['ok']) {
                $this->fallo(422, "$campo: " . $n['error']);
            }
            $d[$campo] = $n['valor'];
        }
        if (empty($d['fecha']) || empty($d['proveedor'])) {
            $this->fallo(422, 'Fecha y proveedor son obligatorios');
        }
        $userId = $this->userId();
        $id = $m->crearManual($d, $userId);
        if ($id === false) {
            $this->fallo(500, 'No se pudo crear el renglón');
        }
        $m->auditar('M', (string)$id, 'CREAR', null, null, json_encode($d, JSON_UNESCAPED_UNICODE), $userId, $this->userNombre());
        json_output(['ok' => true, 'id' => $id]);
    }

    /** Elimina (soft-delete) un renglón manual. POST: id. */
    public function renglon_manual_eliminar(): void
    {
        $this->prepararEscritura();
        $id     = (int)($_POST['id'] ?? 0);
        $userId = $this->userId();
        if ($id <= 0 || !$this->registroModel->eliminarManual($id, $userId)) {
            $this->fallo(404, 'Renglón no encontrado');
        }
        $this->registroModel->auditar('M', (string)$id, 'ELIMINAR', null, null, null, $userId, $this->userNombre());
        json_output(['ok' => true]);
    }

    /* ===================================================================== */
    /* Ligue manual remisión <-> factura (permiso PERM_EDITAR)                */
    /* Diseño: docs/superpowers/specs/2026-12-03-compras-ligue-remisiones-design.md */
    /* ===================================================================== */

    /** Prepara una escritura del ligue: permiso, tablas de captura y SQL del ligue ya corrido. */
    private function ligueListo(): ComprasLigueModel
    {
        $this->prepararEscritura();
        $ligue = new ComprasLigueModel();
        if (!$ligue->disponible()) {
            $this->fallo(503, 'Falta correr docs/sql/compras_ligue_remisiones_2026-12-03.sql');
        }
        return $ligue;
    }

    /** UUID de la factura (de GET o POST) tal como está guardado; 404 si no existe. */
    private function uuidDeFactura(ComprasLigueModel $ligue, array $fuente): string
    {
        $uuid = strtoupper(trim((string)($fuente['uuid'] ?? '')));
        $real = preg_match('/^[0-9A-F-]{30,50}$/', $uuid) ? $ligue->uuidFactura($uuid) : null;
        if ($real === null) {
            $this->fallo(404, 'Factura no encontrada');
        }
        return $real;
    }

    /** JSON: remisiones que se pueden ligar a mano a una factura (selector). GET uuid, fecha, codgas, ampliar. */
    public function ligue_candidatas(): void
    {
        $ligue = $this->ligueListo();
        $uuid  = $this->uuidDeFactura($ligue, $_GET);
        $fecha = (string)($_GET['fecha'] ?? '');
        $d     = DateTime::createFromFormat('Y-m-d', $fecha);
        if (!$d || $d->format('Y-m-d') !== $fecha) {
            $this->fallo(400, 'Fecha inválida');
        }
        $codgas = isset($_GET['codgas']) && $_GET['codgas'] !== '' ? (int)$_GET['codgas'] : null;
        $rows   = $ligue->candidatasParaFactura($uuid, $fecha, $codgas, !empty($_GET['ampliar']));
        if ($rows === false) {
            $this->fallo(500, 'No se pudo consultar las remisiones');
        }
        json_output(['ok' => true, 'data' => $rows]);
    }

    /**
     * Guarda el selector. La factura queda con las remisiones marcadas ENTRE LAS QUE EL SELECTOR MOSTRÓ: lo nuevo se liga como
     * «manual»; lo desmarcado se quita y el par queda bloqueado (el automático no lo vuelve a ligar). Lo que no se mostró no se toca.
     * POST uuid, mostrados[] (ids que se pintaron), remision_ids[] (los marcados). Todo o nada: si una escritura falla se revierte.
     */
    public function ligue_guardar(): void
    {
        $ligue = $this->ligueListo();
        $uuid  = $this->uuidDeFactura($ligue, $_POST);
        $mostrados = $_POST['mostrados'] ?? [];
        $pedidos   = $_POST['remision_ids'] ?? [];
        if (!is_array($mostrados) || !is_array($pedidos) || count($mostrados) > 400 || count($pedidos) > 20) {
            $this->fallo(400, 'Máximo 20 remisiones por factura');
        }
        $actuales = array_column($ligue->remisionesDeFactura($uuid), 'id');
        $dif      = ComprasLigue::diferenciaManual($actuales, $pedidos, $mostrados);
        foreach ($dif['agregar'] as $id) {
            if ($ligue->ligueDeRemision($id) === null) {
                $this->fallo(404, "Remisión $id no encontrada");
            }
        }
        if (!$dif['agregar'] && !$dif['quitar']) {
            json_output(['ok' => true, 'ids' => $actuales, 'cambios' => 0]);
            return;
        }
        $usuario = $this->userNombre();
        $nuevos  = array_values(array_unique(array_merge(array_diff($actuales, $dif['quitar']), $dif['agregar'])));
        sort($nuevos);

        $db = MySqlPdoHandler::getInstance();
        $db->beginTransaction();
        $ok = true;
        if ($dif['agregar']) {
            $ok = $ligue->ligarManual($uuid, $dif['agregar'], $usuario) && $ok;
        }
        foreach ($dif['quitar'] as $id) {
            $ok = $ligue->quitarEnlace($id, $uuid, $usuario) && $ok;
        }
        if (!$ok) {
            $db->rollBack();
            $this->fallo(500, 'No se pudo guardar el ligue; no se hizo ningún cambio');
        }
        $db->commit();
        // La auditoría solo se registra cuando la escritura quedó confirmada.
        if ($dif['agregar']) {
            $this->registroModel->auditar('F', $uuid, 'LIGAR', 'remision', implode(',', $actuales), implode(',', $nuevos), $this->userId(), $usuario);
        }
        if ($dif['quitar']) {
            $this->registroModel->auditar('F', $uuid, 'DESLIGAR', 'remision', implode(',', $actuales), implode(',', $nuevos), $this->userId(), $usuario);
        }
        json_output(['ok' => true, 'ids' => $nuevos, 'cambios' => count($dif['agregar']) + count($dif['quitar'])]);
    }

    /** «Devolver al automático»: borra los enlaces manuales y los pares quitados de la factura. POST uuid. */
    public function ligue_automatico(): void
    {
        $ligue    = $this->ligueListo();
        $uuid     = $this->uuidDeFactura($ligue, $_POST);
        $antes    = implode(',', array_column($ligue->remisionesDeFactura($uuid), 'id'));
        $ligue->soltarFactura($uuid);
        $despues  = implode(',', array_column($ligue->remisionesDeFactura($uuid), 'id'));
        $this->registroModel->auditar('F', $uuid, 'AUTO', 'remision', $antes, $despues, $this->userId(), $this->userNombre());
        json_output(['ok' => true]);
    }

    /** Descarta (no es de ninguna factura) o quita el descarte de una remisión sin factura. POST id, accion = descartar|quitar_descarte. */
    public function ligue_descartar(): void
    {
        $ligue  = $this->ligueListo();
        $id     = (int)($_POST['id'] ?? 0);
        $accion = $_POST['accion'] ?? '';
        $actual = $id > 0 ? $ligue->ligueDeRemision($id) : null;
        if ($actual === null) {
            $this->fallo(404, 'Remisión no encontrada');
        }
        if ($accion === 'descartar') {
            if ($actual['enlaces']) {
                $this->fallo(409, 'La remisión tiene factura: quítala primero desde la factura');
            }
            $ligue->descartar($id);
            $this->registroModel->auditar('R', (string)$id, 'DESCARTAR', 'liga_marca', $actual['marca'], 'manual_sin', $this->userId(), $this->userNombre());
        } elseif ($accion === 'quitar_descarte') {
            $ligue->quitarDescarte($id);
            $this->registroModel->auditar('R', (string)$id, 'QUITAR_DESCARTE', 'liga_marca', $actual['marca'], null, $this->userId(), $this->userNombre());
        } else {
            $this->fallo(400, 'Acción inválida');
        }
        json_output(['ok' => true]);
    }

    private function prepararEscritura(): void
    {
        header('Content-Type: application/json');
        if (!authorized(self::PERM_EDITAR)) {
            $this->fallo(403, 'Sin permiso');
        }
        if (!$this->registroModel->capturaDisponible()) {
            $this->fallo(503, 'Falta crear las tablas de captura (docs/sql/compras_captura_schema.sql)');
        }
    }

    /** Los campos de captura v2 requieren haber corrido docs/sql/compras_captura_columnas.sql. */
    private function exigirColumnas(string $campo): void
    {
        if (in_array($campo, ComprasRegistroModel::CAMPOS_V2, true) && !$this->registroModel->capturaV2()) {
            $this->fallo(503, 'Falta correr docs/sql/compras_captura_columnas.sql');
        }
    }

    private function fallo(int $codigo, string $mensaje): void
    {
        http_response_code($codigo);
        json_output(['ok' => false, 'error' => $mensaje]);
        exit;
    }

    private function userId(): ?int
    {
        return isset($_SESSION['tg_user']['Id']) ? (int)$_SESSION['tg_user']['Id'] : null;
    }

    private function userNombre(): ?string
    {
        return $_SESSION['tg_user']['Nombre'] ?? $_SESSION['tg_user']['Usuario'] ?? null;
    }

    /** desde/hasta (Y-m-d) de GET; por defecto el mes en curso. */
    private function rango(): array
    {
        $fmt   = '/^\d{4}-\d{2}-\d{2}$/';
        $desde = $_GET['desde'] ?? '';
        $hasta = $_GET['hasta'] ?? '';
        if (!preg_match($fmt, $desde) || !preg_match($fmt, $hasta) || $desde > $hasta) {
            $desde = date('Y-m-01');
            $hasta = date('Y-m-d');
        }
        return [$desde, $hasta];
    }
}

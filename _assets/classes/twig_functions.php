<?php
// Función global para calcular la diferencia entre dos fechas
$datetimeDiffDays = new \Twig\TwigFunction('datetimeDiffDays', function ($dt1, $dt2=false) {
    if (!is_null($dt1) OR $dt1 != '') {
        $t1 = strtotime($dt1);
        $t2 = ($dt2==false) ? strtotime("now") : strtotime($dt2) ;

        if ($t1 > $t2) {
          $dtd = new stdClass();
          $dtd->day = 0;
          $dtd->hour = 0;
          $dtd->min = 0;
          $dtd->sec = 0;
        } else {
          $dtd = new stdClass();
          $dtd->interval = $t2 - $t1;
          $dtd->total_sec = abs($t2-$t1);
          $dtd->total_min = floor($dtd->total_sec/60);
          $dtd->total_hour = floor($dtd->total_min/60);
          $dtd->total_day = floor($dtd->total_hour/24);
          $dtd->total_year = floor($dtd->total_day/365);

          $dtd->year = $dtd->total_year;
          $dtd->day = $dtd->total_day - ($dtd->total_year*365);
          $dtd->hour = $dtd->total_hour -($dtd->total_day*24);
          $dtd->min = $dtd->total_min -($dtd->total_hour*60);
          $dtd->sec = $dtd->total_sec -($dtd->total_min*60);
        }
        return [
          $dtd->year,
          $dtd->day,
          $dtd->hour,
          $dtd->min,
          $dtd->sec
        ];

      } else {
        return 'N/A';
      }
});

// Función global para calcular la diferencia entre dos fechas
$datetimeDiffHours = new \Twig\TwigFunction('datetimeDiffHours', function ($dt1, $dt2=false) {
    if ($dt2!=false) {
        if (!is_null($dt1) OR $dt1 != '') {
            $t1 = strtotime($dt1);
            $t2 = ($dt2==false) ? strtotime("now") : strtotime($dt2) ;

            if ($t1 > $t2) {
              $dtd = new stdClass();
              $dtd->day = 0;
              $dtd->hour = 0;
              $dtd->min = 0;
              $dtd->sec = 0;
            } else {
              $dtd = new stdClass();
              $dtd->interval = $t2 - $t1;
              $dtd->total_sec = abs($t2-$t1);
              $dtd->total_min = floor($dtd->total_sec/60);
              $dtd->total_hour = floor($dtd->total_min/60);
              $dtd->total_day = floor($dtd->total_hour/24);
              $dtd->total_year = floor($dtd->total_day/365);

              $dtd->year = $dtd->total_year;
              $dtd->day = $dtd->total_day - ($dtd->total_year*365);
              $dtd->hour = $dtd->total_hour -($dtd->total_day*24);
              $dtd->min = $dtd->total_min -($dtd->total_hour*60);
              $dtd->sec = $dtd->total_sec -($dtd->total_min*60);
            }
            return [
              $dtd->year,
              $dtd->day,
              $dtd->hour,
              $dtd->min,
              $dtd->sec
            ];
        } else {
            return 'N/A';
        }
    } else {
        return false;
    }

});

// Función global para todos los archivos de Twig, se llama en archivo Index.php
$strpad = new \Twig\TwigFunction('strpad', function ($number, $pad_length, $pad_string) {
    return str_pad($number, $pad_length, $pad_string, STR_PAD_LEFT);
});

// Función global para todos los archivos de Twig, se llama en archivo Index.php
$authorized = new \Twig\TwigFunction('authorized', function ($permission_id) {
  if (!isset($_SESSION['tg_user']['permissions'])) {
      return false;
  }
  return (in_array($permission_id, explode(",", $_SESSION['tg_user']['permissions']))) ? true : false ;
});

// Función global para todos los archivos de Twig, se llama en archivo Index.php
$foradmin = new \Twig\TwigFunction('foradmin', function () {
    return ($_SESSION['tg_user']["Id"] == 6177) ? true : false ;
});

// Función para restringir vista a usuarios específicos del área de Sistemas
$for_sistemas = new \Twig\TwigFunction('for_sistemas', function () {
    $allowed = [9, 6382, 6371, 6177, 6296, 6274];
    return in_array((int)$_SESSION['tg_user']["Id"], $allowed);
});

// Función global para establecer mensajes flash
$getFlashMessage = new \Twig\TwigFunction('getFlashMessage', function ($type) use ($twig) {
  if (isset($_SESSION['flash'][$type])) {
      $message = $_SESSION['flash'][$type];
      unset($_SESSION['flash'][$type]);
      return $message;
  }
  return false;
});



// Función global para todos los archivos de Twig, se llama en archivo Index.php
$get_week_days = new \Twig\TwigFunction('get_week_days', function ($value) {
  // Definir los valores de los días
  $dias = [
      "Lunes"     => 1,
      "Martes"    => 2,
      "Miércoles" => 4,
      "Jueves"    => 8,
      "Viernes"   => 16,
      "Sábado"    => 32,
      "Domingo"   => 64
  ];

  // Inicializar un arreglo para almacenar los días utilizados
  $diasUtilizados = [];

  // Iterar sobre los días y verificar si su valor está presente en la suma
  foreach ($dias as $dia => $valorDia) {
      if ($value & $valorDia) {
          $diasUtilizados[] = $dia;
      }
  }

  return implode(", ", $diasUtilizados);
});

// Función global para establecer mensajes flash
$text_to_int = new \Twig\TwigFunction('text_to_int', function ($hora) use ($twig) {
    $hora = str_pad($hora, 4, "0", STR_PAD_LEFT);
    return substr($hora, 0, 2) . ":" . substr($hora, 2);
});

// Función global para incluir archivos JS con cache-busting: agrega ?v=<fecha
// de modificación del archivo> para que el navegador descargue la versión nueva
// automáticamente cuando el archivo cambia, sin necesidad de forzar recarga.
$js_v = new \Twig\TwigFunction('js_v', function ($file) {
    $relative = ltrim($file, '/\\');
    $path = ASSETS . 'js' . DS . str_replace('/', DS, $relative);
    $version = @filemtime($path);
    return JS . $relative . ($version ? '?v=' . $version : '');
});

// Agrega una versión basada en la fecha del CSS para evitar que el navegador
// conserve estilos anteriores después de publicar cambios.
$css_v = new \Twig\TwigFunction('css_v', function ($file) {
    $relative = ltrim($file, '/\\');
    $path = ASSETS . 'css' . DS . str_replace('/', DS, $relative);
    $version = @filemtime($path);
    return CSS . $relative . ($version ? '?v=' . $version : '');
});

// url('stations.readings') / url('supply.payment', {id: 15}) — equivalente a reverse() de Django
$twig->addFunction(new \Twig\TwigFunction('url', function (string $name, array $params = []) {
    return Router::reverse($name, $params);
}));

$twig->addFunction($datetimeDiffDays);
$twig->addFunction($datetimeDiffHours);
$twig->addFunction($strpad);
$twig->addFunction($authorized);
$twig->addFunction($foradmin);
$twig->addFunction($for_sistemas);

// Permisos específicos del inventario de terminales. Se resuelven por nombre
// para que el módulo no dependa de IDs fijos en una base compartida.
$terminal_inventory_access = new \Twig\TwigFunction('terminal_inventory_access', function () {
    if (empty($_SESSION['tg_user']['Id']) || !class_exists('TerminalInventoryModel')) return false;
    $model = new TerminalInventoryModel();
    $userId = (int)$_SESSION['tg_user']['Id'];
    return $model->hasPermission($userId, TerminalInventoryModel::CAPTURE_PERMISSION);
});
$twig->addFunction($terminal_inventory_access);
$terminal_inventory_report_access = new \Twig\TwigFunction('terminal_inventory_report_access', function () {
    if (empty($_SESSION['tg_user']['Id']) || !class_exists('TerminalInventoryModel')) return false;
    return (new TerminalInventoryModel())->hasPermission((int)$_SESSION['tg_user']['Id'], TerminalInventoryModel::REPORT_PERMISSION);
});
$twig->addFunction($terminal_inventory_report_access);
$terminal_inventory_station_report_access = new \Twig\TwigFunction('terminal_inventory_station_report_access', function () {
    if (empty($_SESSION['tg_user']['Id']) || !class_exists('TerminalInventoryModel')) return false;
    return (new TerminalInventoryModel())->hasPermission((int)$_SESSION['tg_user']['Id'], TerminalInventoryModel::STATION_REPORT_PERMISSION);
});
$twig->addFunction($terminal_inventory_station_report_access);
$terminal_inventory_stock_report_access = new \Twig\TwigFunction('terminal_inventory_stock_report_access', function () {
    if (empty($_SESSION['tg_user']['Id']) || !class_exists('TerminalInventoryModel') || !defined('TerminalInventoryModel::STOCK_REPORT_PERMISSION')) return false;
    return (new TerminalInventoryModel())->hasPermission((int)$_SESSION['tg_user']['Id'], TerminalInventoryModel::STOCK_REPORT_PERMISSION);
});
$twig->addFunction($terminal_inventory_stock_report_access);

$inventario_urovo_access = new \Twig\TwigFunction('inventario_urovo_access', function () {
    if (empty($_SESSION['tg_user']['Id']) || !class_exists('InventarioUrovoModel')) return false;
    try {
        return (new InventarioUrovoModel())->hasAccess();
    } catch (Throwable $e) {
        error_log('Twig Inventario UROVO: no fue posible validar acceso: ' . $e->getMessage());
        return false;
    }
});
$twig->addFunction($inventario_urovo_access);

// Permisos de Tableros: se resuelven en TG por nombre y asignación vigente.
$tableros_access = new \Twig\TwigFunction('tableros_access', function ($key = 'access') {
    if (empty($_SESSION['tg_user']['Id'])) {
        return false;
    }
    try {
        return (new TablerosAccess())->hasGlobalPermission((string)$key);
    } catch (Throwable $e) {
        error_log('Twig Tableros: no fue posible validar acceso: ' . $e->getMessage());
        return false;
    }
});
$twig->addFunction($tableros_access);

$twig->addFunction($getFlashMessage);
$twig->addFunction($get_week_days);
$twig->addFunction($text_to_int);
$twig->addFunction($js_v);
$twig->addFunction($css_v);

// Quita el prefijo numérico que Estaciones.Nombre trae al inicio (ej. "38
// PRAXEDIS" -> "PRAXEDIS"). Es solo de presentación: no toca el dato en BD,
// así que cualquier vista puede usarlo sin afectar otras que necesiten el
// nombre completo.
$nombre_estacion_sin_codigo = new \Twig\TwigFunction('nombre_estacion_sin_codigo', function ($nombre) {
    return preg_replace('/^\s*\d+\s+/', '', (string) $nombre);
});
$twig->addFunction($nombre_estacion_sin_codigo);


// Accesos de navegación; los controladores vuelven a comprobarlos.
$twig->addFunction(new \Twig\TwigFunction('bitacora_mantenimiento_access', function () {
    $id=(int)($_SESSION['tg_user']['Id'] ?? 0);
    if (!$id || !class_exists('BitacoraMantenimientoModel')) return false;
    try { $model=new BitacoraMantenimientoModel(); return $model->esSuperAdmin($id) || $model->permiso($id,'administrar') || $model->permiso($id,'ejecutar') || (bool)$model->estaciones($id); }
    catch (Throwable $e) { error_log('Twig bitácora mantenimiento: '.$e->getMessage()); return false; }
}));
$twig->addFunction(new \Twig\TwigFunction('bitacora_programacion_access', function () {
    $id=(int)($_SESSION['tg_user']['Id'] ?? 0);
    if (!$id || !class_exists('BitacoraMantenimientoModel')) return false;
    try { $model=new BitacoraMantenimientoModel(); return $model->esSuperAdmin($id) || $model->permiso($id,'administrar'); }
    catch (Throwable $e) { error_log('Twig programación mantenimiento: '.$e->getMessage()); return false; }
}));
$twig->addFunction(new \Twig\TwigFunction('station_managers_access', function () {
    $id=(int)($_SESSION['tg_user']['Id'] ?? 0);
    if (!$id || !class_exists('ZoneManagersModel')) return false;
    try {
        $model=new ZoneManagersModel();
        $table=$model->sql->select("SELECT OBJECT_ID(N'[TG].[dbo].[tg_jefes_zona]', N'U') AS id");
        if (empty($table[0]['id'])) return false;
        return $model->isSuperAdmin($id) || (bool)$model->sql->select('SELECT TOP 1 u.Id FROM TG.dbo.Usuario u JOIN TG.dbo.tg_jefes_zona z ON z.usuario_id=u.Id WHERE u.Id=? AND u.Estatus=1',[$id]);
    } catch (Throwable $e) { error_log('Twig control encargados: '.$e->getMessage()); return false; }
}));
$twig->addFunction(new \Twig\TwigFunction('zone_managers_access', function () {
    $id=(int)($_SESSION['tg_user']['Id'] ?? 0);
    if (!$id || !class_exists('ZoneManagersModel')) return false;
    try { $model=new ZoneManagersModel(); $table=$model->sql->select("SELECT OBJECT_ID(N'[TG].[dbo].[tg_jefes_zona]', N'U') AS id"); return !empty($table[0]['id']) && $model->isSuperAdmin($id); }
    catch (Throwable $e) { error_log('Twig jefes de zona: '.$e->getMessage()); return false; }
}));

$twig->addFunction(new \Twig\TwigFunction('mantenimiento_personal_access', function () {
    $id=(int)($_SESSION['tg_user']['Id'] ?? 0);
    if (!$id || !class_exists('MantenimientoPersonalModel')) return false;
    try { return (new MantenimientoPersonalModel())->puedeConsultar($id); }
    catch (Throwable $e) { error_log('Twig personal mantenimiento: '.$e->getMessage()); return false; }
}));

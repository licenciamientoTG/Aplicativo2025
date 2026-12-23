<?php
/**
 * Volumétricos SAT (Controles Volumétricos, reporte mensual Covol / Anexo 21).
 *
 * La vista previa se lee en el navegador (_assets/js/volumetricos.js). Al
 * guardar, el XML (~35 MB) se manda comprimido con gzip (~0.5 MB) como cuerpo
 * de la petición, así cabe en el post_max_size de PHP. Sus datos van a la base
 * y el original, comprimido, a la NAS (VolumetricoArchivos). La descarga entrega
 * el original; si no está, lo reconstruye con los datos de la base.
 */
class Volumetricos
{
    // "Volumétricos SAT - Ver y cargar" (docs/sql/2026-12-23_volumetricos_permiso.sql). El menú también lee esta constante.
    public const PERMISO = 122;

    private const MAX_XML = 209715200; // 200 MB ya descomprimido

    private $twig;
    private $route;

    public function __construct($twig)
    {
        $this->twig  = $twig;
        $this->route = 'views/volumetricos/';
    }

    public function index(): void
    {
        if (!authorized(self::PERMISO)) {
            (new Errors())->get404();
            return;
        }

        // Catálogo para reconocer la estación por su permiso CRE (NumPermiso del XML).
        $estaciones = [];
        foreach ((new EstacionesModel())->get_stations() ?: [] as $e) {
            if (empty($e['PermisoCRE'])) continue;
            $estaciones[] = [
                'codigo'  => (int) $e['Codigo'],
                'nombre'  => $e['Nombre'],
                'permiso' => strtoupper(trim($e['PermisoCRE'])),
                'rfc'     => $e['RFC'] ?: null,
                'activa'  => (int) $e['activa'] === 1,
            ];
        }

        echo $this->twig->render($this->route . 'index.html', compact('estaciones'));
    }

    /** POST: cuerpo = XML mensual en gzip, ?nombre= nombre del archivo. */
    public function guardar(): void
    {
        if (!authorized(self::PERMISO)) {
            $this->json(['error' => 'No tienes permiso para guardar volumétricos.'], 403);
            return;
        }
        $usuario = (int) $_SESSION['tg_user']['Id'];
        session_write_close(); // tarda varios segundos: no bloquear las demás pestañas
        set_time_limit(300);

        $tmp = null;
        try {
            $nombre = basename(str_replace('\\', '/', (string) ($_GET['nombre'] ?? '')));
            if (!preg_match('/^[^\x00-\x1F"<>|:*?]{1,250}\.xml$/iu', $nombre)) {
                throw new RuntimeException('El nombre del archivo no es válido.');
            }
            if (!VolumetricoArchivos::disponible()) throw new VolumetricoNasException('NAS no disponible');
            $tmp = $this->recibirXml();
            $sha = hash_file('sha256', $tmp);

            $estaciones = $nombres = [];
            foreach ((new EstacionesModel())->get_stations() ?: [] as $e) {
                if (empty($e['PermisoCRE'])) continue;
                $permiso = strtoupper(trim($e['PermisoCRE']));
                $estaciones[$permiso] = (int) $e['Codigo'];
                $nombres[$permiso] = trim((string) $e['Nombre']);
            }
            // Si el permiso no está en el catálogo, la carpeta lleva el permiso.
            $archivar = static fn(string $permiso, string $periodo): string
                => VolumetricoArchivos::guardar($tmp, $sha, $nombre, (int) substr($periodo, 0, 4), ($nombres[$permiso] ?? '') ?: $permiso);

            $modelo = new VolumetricosModel();
            if ($ya = $modelo->buscarPorHuella($sha)) {
                // Reportes anteriores a la NAS, o cuyo archivo se perdió: se completa con el original.
                if (!VolumetricoArchivos::integro((string) $ya['archivo_ruta'], $sha)) {
                    $modelo->ponerRuta((int) $ya['id'], $archivar($ya['num_permiso'], $ya['periodo']));
                    $this->json(['id' => (int) $ya['id'], 'archivo_agregado' => true]);
                    return;
                }
                $this->json(['error' => 'Este archivo ya estaba guardado.', 'id' => (int) $ya['id']], 409);
                return;
            }
            $this->json($modelo->guardar($tmp, $sha, $nombre, $usuario, $estaciones, $archivar));
        } catch (PDOException $e) { // antes que RuntimeException: PDOException hereda de ella
            error_log('Volumetricos::guardar: ' . $e->getMessage());
            $this->json(['error' => 'Error en la base de datos; no se guardó nada.'], 500);
        } catch (VolumetricoNasException $e) {
            error_log('Volumetricos::guardar: ' . $e->getMessage());
            $this->json(['error' => 'No se pudo guardar el archivo en la NAS; no se guardó nada. Intenta más tarde.'], 503);
        } catch (RuntimeException $e) {
            $this->json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Volumetricos::guardar: ' . $e);
            $this->json(['error' => 'No se pudo guardar el archivo.'], 500);
        } finally {
            if ($tmp) @unlink($tmp);
        }
    }

    /** GET ?anio=: reportes vigentes del año para el tablero. */
    public function reportes(): void
    {
        if (!authorized(self::PERMISO)) {
            $this->json(['error' => 'Sin permiso.'], 403);
            return;
        }
        try {
            $anio = (int) ($_GET['anio'] ?? date('Y'));
            if ($anio < 2000 || $anio > 2100) throw new InvalidArgumentException('Año no válido.');
            $this->json((new VolumetricosModel())->reportesDelAnio($anio));
        } catch (InvalidArgumentException $e) {
            $this->json(['error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            error_log('Volumetricos::reportes: ' . $e->getMessage());
            $this->json(['error' => 'No se pudieron consultar los volumétricos guardados.'], 500);
        }
    }

    /** GET: compras (recepciones) de un reporte, para el detalle del tablero. */
    public function compras(int $id): void
    {
        if (!authorized(self::PERMISO)) {
            $this->json(['error' => 'Sin permiso.'], 403);
            return;
        }
        try {
            $this->json((new VolumetricosModel())->compras($id));
        } catch (Throwable $e) {
            error_log('Volumetricos::compras: ' . $e->getMessage());
            $this->json(['error' => 'No se pudieron consultar las compras.'], 500);
        }
    }

    /** GET: XML original de la NAS o, si no está, reconstruido con los datos guardados. */
    public function descargar(int $id): void
    {
        if (!authorized(self::PERMISO)) {
            (new Errors())->get404();
            return;
        }
        session_write_close();
        set_time_limit(300);

        // Se arma completo antes de mandarlo: si algo falla no se entrega un XML a medias.
        $tmp = tempnam(sys_get_temp_dir(), 'vol');
        try {
            $modelo = new VolumetricosModel();
            $archivo = $modelo->archivo($id);
            if (!$archivo) {
                (new Errors())->get404();
                return;
            }
            $nombre = $archivo['archivo_nombre'];
            $ruta = (string) $archivo['archivo_ruta'];
            if ($ruta === '' || !VolumetricoArchivos::extraer($ruta, $tmp, $archivo['archivo_sha256'])) {
                if ($ruta !== '') {
                    // Debería estar en la NAS: que el nombre avise que no es el original.
                    error_log("Volumetricos::descargar: original no disponible o dañado: $ruta");
                    $nombre = preg_replace('/\.xml$/i', '_reconstruido.xml', $nombre);
                }
                $fh = fopen($tmp, 'wb');
                $modelo->escribirXml($id, $fh);
                fclose($fh);
                clearstatcache(true, $tmp);
            }
            while (ob_get_level()) ob_end_clean();
            header('Content-Type: application/xml; charset=utf-8');
            header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($nombre));
            header('Content-Length: ' . filesize($tmp));
            header('X-Content-Type-Options: nosniff');
            readfile($tmp);
        } catch (Throwable $e) {
            error_log('Volumetricos::descargar: ' . $e->getMessage());
            http_response_code(500);
            echo 'No se pudo generar el archivo.';
        } finally {
            @unlink($tmp);
        }
    }

    /** Descomprime el cuerpo de la petición a un archivo temporal. */
    private function recibirXml(): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'vol');
        $in = fopen('php://input', 'rb');
        $out = fopen($tmp, 'wb');
        $total = 0;
        try {
            $z = inflate_init(ZLIB_ENCODING_GZIP);
            while (!feof($in)) {
                $xml = @inflate_add($z, (string) fread($in, 65536));
                if ($xml === false) throw new RuntimeException('El archivo llegó dañado.');
                $total += strlen($xml);
                if ($total > self::MAX_XML) throw new RuntimeException('El archivo es demasiado grande.');
                fwrite($out, $xml);
                // Otro inflate_add() después del final reiniciaría el estado.
                if (inflate_get_status($z) === ZLIB_STREAM_END) break;
            }
            if ($total === 0 || inflate_get_status($z) !== ZLIB_STREAM_END) {
                throw new RuntimeException('El archivo llegó vacío o incompleto.');
            }
        } catch (Throwable $e) {
            fclose($out);
            @unlink($tmp);
            throw $e;
        }
        fclose($out);
        return $tmp;
    }

    private function json(array $datos, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    }
}

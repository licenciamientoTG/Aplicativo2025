<?php
declare(strict_types=1);

require_once __DIR__ . '/common/AttachmentsPath.php';

/**
 * Documentos del expediente PLD en la NAS (\\192.168.0.15\ClientesPLD\).
 *
 * Ruta guardada en BD (relativa a la raíz del recurso): <RFC>\<tipoDoc>\<AAAAMMDD-HHMMSS>_<sha8>.<ext>
 * Nada se pisa ni se borra desde aquí salvo borrarHuerfano() para deshacer una subida cuyo
 * registro en BD falló. Sin respaldo local: si la NAS no responde, la subida falla.
 */
/** La NAS no responde o no deja escribir: el usuario puede reintentar más tarde. */
class PldNasException extends RuntimeException
{
}

final class PldArchivos
{
    public const RAIZ = '\\\\192.168.0.15\\ClientesPLD\\';
    public const MAX_BYTES = 10485760;
    public const EXTENSIONES = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
    ];

    private static string $raiz = self::RAIZ;

    /** Solo para pruebas: cambia la raíz. Sin argumento restablece la real. */
    public static function setRaiz(?string $dir = null): void
    {
        self::$raiz = rtrim($dir ?? self::RAIZ, '\\/') . '\\';
    }

    public static function raiz(): string
    {
        return self::$raiz;
    }

    public static function disponible(): bool
    {
        return @is_dir(self::$raiz);
    }

    /**
     * Valida y guarda un archivo. Cualquier rechazo (InvalidArgumentException) ocurre ANTES de
     * escribir; NAS caída => RuntimeException('NAS no disponible') sin crear nada.
     *
     * @param bool $esSubido true = tmp_name de $_FILES (move_uploaded_file); false = archivo local (pruebas)
     * @return array{ruta_nas:string,sha256:string,tamano:int,mime:string,nombre_archivo:string}
     */
    public static function guardar(string $origen, string $rfc, string $tipoDoc, string $nombreOriginal, bool $esSubido = true): array
    {
        if (!self::disponible()) {
            throw new PldNasException('NAS no disponible');
        }
        if (!preg_match('/^[A-Z&Ñ0-9]{12,13}$/u', $rfc)) {
            throw new InvalidArgumentException('RFC inválido para guardar el documento');
        }
        if (!preg_match('/^[a-z_]{3,40}$/', $tipoDoc)) {
            throw new InvalidArgumentException('Tipo de documento inválido');
        }
        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        if (!isset(self::EXTENSIONES[$ext])) {
            throw new InvalidArgumentException('Solo se aceptan archivos PDF, JPG o PNG');
        }
        if (!is_file($origen)) {
            throw new InvalidArgumentException('No se recibió el archivo');
        }
        $tam = (int)filesize($origen);
        if ($tam <= 0) {
            throw new InvalidArgumentException('El archivo está vacío');
        }
        if ($tam > self::MAX_BYTES) {
            throw new InvalidArgumentException('El archivo excede el máximo de 10 MB');
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($origen);
        if ($mime !== self::EXTENSIONES[$ext]) {
            throw new InvalidArgumentException('El contenido del archivo no corresponde a su extensión');
        }
        $sha = hash_file('sha256', $origen);

        $dirRel = $rfc . '\\' . $tipoDoc;
        $dir = self::$raiz . $dirRel;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new PldNasException('No se pudo crear la carpeta del expediente en la NAS');
        }

        // Reserva el nombre con creación exclusiva ('x'): nunca se pisa un archivo existente.
        $base = date('Ymd-His') . '_' . substr($sha, 0, 8);
        $nombre = $base . '.' . $ext;
        for ($n = 2; ($fh = @fopen($dir . '\\' . $nombre, 'xb')) === false; $n++) {
            if ($n > 99) {
                throw new PldNasException('No se pudo reservar un nombre de archivo en la NAS');
            }
            $nombre = $base . '-' . $n . '.' . $ext;
        }
        fclose($fh);
        $destino = $dir . '\\' . $nombre;

        try {
            if ($esSubido) {
                AttachmentsPath::guardarSubido($origen, $destino);
            } else {
                $parcial = $destino . '.tmp';
                if (!@copy($origen, $parcial)) {
                    @unlink($parcial);
                    throw new PldNasException('No se pudo copiar el archivo a la NAS');
                }
                clearstatcache(true, $parcial);
                if (@filesize($parcial) !== $tam) {
                    @unlink($parcial);
                    throw new PldNasException('La copia quedó incompleta en la NAS');
                }
                if (!@rename($parcial, $destino)) {
                    @unlink($parcial);
                    throw new PldNasException('No se pudo dejar el archivo en la NAS');
                }
            }
        } catch (Throwable $e) {
            @unlink($destino);   // quita la reserva vacía
            throw $e instanceof PldNasException ? $e : new PldNasException($e->getMessage(), 0, $e);
        }

        return [
            'ruta_nas' => $dirRel . '\\' . $nombre,
            'sha256' => $sha,
            'tamano' => $tam,
            'mime' => $mime,
            'nombre_archivo' => $nombreOriginal,
        ];
    }

    /** Ruta absoluta del archivo si la ruta relativa es válida (3 segmentos limpios) y existe; si no, null. */
    public static function resolver(string $rutaNas): ?string
    {
        $abs = self::absoluta($rutaNas);
        return ($abs !== null && @is_file($abs)) ? $abs : null;
    }

    /** Borra un archivo recién subido cuyo registro en BD falló. Solo dentro de la raíz. */
    public static function borrarHuerfano(string $rutaNas): void
    {
        $abs = self::absoluta($rutaNas);
        if ($abs !== null && @is_file($abs)) {
            @unlink($abs);
        }
    }

    /** Valida <RFC>\<tipo>\<archivo> sin tocar el disco y devuelve la ruta absoluta, o null. */
    private static function absoluta(string $rutaNas): ?string
    {
        $rel = str_replace('/', '\\', trim($rutaNas));
        $partes = explode('\\', $rel);
        if (count($partes) !== 3) {
            return null;
        }
        foreach ($partes as $p) {
            if (!preg_match('/^[A-Za-z0-9&Ñ_\-][A-Za-z0-9&Ñ_.\-]*$/u', $p)) {
                return null;
            }
        }
        return self::$raiz . $rel;
    }
}

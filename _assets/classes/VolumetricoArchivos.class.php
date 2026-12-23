<?php
declare(strict_types=1);

/** La NAS no responde o no deja escribir: el usuario puede reintentar más tarde. */
class VolumetricoNasException extends RuntimeException
{
}

/**
 * XML mensuales originales en la NAS (\\192.168.0.15\Volumetricos\).
 *
 * Ruta guardada en BD (relativa a la raíz): <año>\<estación>\<nombre original>.xml.gz
 * El contenido es el XML tal cual, solo comprimido: al guardar y al leer se
 * compara la huella SHA-256 del XML descomprimido. Nada se pisa ni se borra;
 * guardar dos veces el mismo XML regresa la misma ruta.
 */
final class VolumetricoArchivos
{
    public const RAIZ = '\\\\192.168.0.15\\Volumetricos\\';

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
     * Comprime $xml en la NAS y verifica la copia antes de darle su nombre final.
     *
     * @param string $sha256 huella del XML sin comprimir
     * @return string ruta relativa para dbo.reporte.archivo_ruta
     */
    public static function guardar(string $xml, string $sha256, string $nombre, int $anio, string $estacion): string
    {
        // Windows no acepta estos caracteres en una carpeta, ni que termine en punto o espacio.
        $carpeta = trim((string) preg_replace('/[\x00-\x1F"<>|:*?\\\\\/]+/u', '-', $estacion), " .-");
        if ($carpeta === '' || $anio < 2000 || $anio > 2100) {
            throw new InvalidArgumentException('Estación o año no válido para guardar el archivo.');
        }
        if (!preg_match('/^[^\x00-\x1F"<>|:*?\\\\\/]+\.xml$/iu', $nombre)) {
            throw new InvalidArgumentException('El nombre del archivo no es válido.');
        }
        if (!self::disponible()) {
            throw new VolumetricoNasException('NAS no disponible');
        }

        $dirRel = $anio . '\\' . $carpeta;
        $dir = self::$raiz . $dirRel;
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new VolumetricoNasException('No se pudo crear la carpeta en la NAS');
        }

        // Con el nombre original; si ya lo ocupa otro contenido, se le agrega la huella.
        $base = mb_substr(substr($nombre, 0, -4), 0, 150, 'UTF-8');
        foreach ([$base, $base . '_' . substr($sha256, 0, 8)] as $b) {
            $rel = $dirRel . '\\' . $b . '.xml.gz';
            $destino = self::$raiz . $rel;
            clearstatcache(true, $destino);
            if (is_file($destino)) {
                if (self::huella($destino) === $sha256) return $rel;
                continue;
            }
            $parcial = $destino . '.' . bin2hex(random_bytes(4)) . '.tmp';
            try {
                self::comprimir($xml, $parcial);
                if (self::huella($parcial) !== $sha256) {
                    throw new VolumetricoNasException('La copia en la NAS no coincide con el original');
                }
                if (!@rename($parcial, $destino)) {
                    throw new VolumetricoNasException('No se pudo dejar el archivo en la NAS');
                }
            } catch (Throwable $e) {
                @unlink($parcial);
                throw $e;
            }
            return $rel;
        }
        throw new VolumetricoNasException('Ya hay otro archivo con ese nombre en la NAS');
    }

    /** ¿La ruta es válida y el archivo está completo? */
    public static function integro(string $ruta, string $sha256): bool
    {
        $abs = self::absoluta($ruta);
        return $abs !== null && @is_file($abs) && self::huella($abs) === $sha256;
    }

    /** Descomprime el original en $destino. False si no está o no coincide con su huella. */
    public static function extraer(string $ruta, string $destino, string $sha256): bool
    {
        $abs = self::absoluta($ruta);
        if ($abs === null || !@is_file($abs)) return false;
        $out = fopen($destino, 'wb');
        if (!$out) return false;
        $huella = self::huella($abs, $out);
        return fclose($out) && $huella === $sha256 && hash_file('sha256', $destino) === $sha256;
    }

    private static function comprimir(string $xml, string $destino): void
    {
        $in = @fopen($xml, 'rb');
        if (!$in) throw new RuntimeException('No se pudo leer el XML recibido.');
        $gz = @gzopen($destino, 'wb6');
        if (!$gz) {
            fclose($in);
            throw new VolumetricoNasException('No se pudo escribir en la NAS');
        }
        $ok = true;
        while ($ok && !feof($in)) {
            $bloque = fread($in, 1048576);
            $ok = $bloque !== false && ($bloque === '' || @gzwrite($gz, $bloque) === strlen($bloque));
        }
        fclose($in);
        if (!gzclose($gz) || !$ok) throw new VolumetricoNasException('No se pudo escribir el archivo completo en la NAS');
    }

    /** SHA-256 del contenido descomprimido; opcionalmente lo copia a $out. */
    private static function huella(string $gzip, $out = null): ?string
    {
        $gz = @gzopen($gzip, 'rb');
        if (!$gz) return null;
        $h = hash_init('sha256');
        while (!gzeof($gz)) {
            $bloque = @gzread($gz, 1048576);
            if ($bloque === false || $bloque === '') break; // dañado: la huella no va a coincidir
            hash_update($h, $bloque);
            if ($out && fwrite($out, $bloque) !== strlen($bloque)) break;
        }
        gzclose($gz);
        return hash_final($h);
    }

    /**
     * Valida <año>\<estación>\<archivo>.xml.gz sin tocar el disco; null si no es válida.
     * También acepta <permiso>\<año>\, el acomodo con el que se guardaron los primeros.
     */
    private static function absoluta(string $ruta): ?string
    {
        return preg_match('/^(?:\d{4}\\\\(?!\.)[^\x00-\x1F"<>|:*?\\\\\/]+|[A-Z0-9-]+\\\\\d{4})\\\\[^\x00-\x1F"<>|:*?\\\\\/]+\.xml\.gz$/iu', $ruta) ? self::$raiz . $ruta : null;
    }
}

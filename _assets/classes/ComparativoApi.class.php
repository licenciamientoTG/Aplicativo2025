<?php
/**
 * Cliente del ApiER (192.168.0.109) para el comparativo de facturación de /income/control_dispatches.
 * El trabajo pesado corre en el ApiER como proceso aparte; aquí solo se validan los parámetros
 * y se hacen las tres llamadas (iniciar, estado, descargar).
 */
class ComparativoApi
{
    const URL_BASE = 'http://192.168.0.109:82/api/comparativo/';
    const MAX_DIAS = 92;
    const MODOS = ['facturado', 'no_facturado', 'todo'];

    /**
     * Valida y normaliza los parámetros del formulario.
     * Devuelve ['from','until','codgas'(int),'modo'] o null si algo no es válido.
     */
    public static function validarParametros(array $in): ?array
    {
        $desde = self::fecha($in['from'] ?? null);
        $hasta = self::fecha($in['until'] ?? null);
        if ($desde === null || $hasta === null || $hasta < $desde) {
            return null;
        }
        if ((int) $desde->diff($hasta)->days + 1 > self::MAX_DIAS) {
            return null;
        }
        $codgas = $in['codgas'] ?? '0';
        if (!is_string($codgas) && !is_int($codgas)) {
            return null;
        }
        $codgas = (string) $codgas;
        if (!ctype_digit($codgas)) {
            return null;
        }
        $modo = $in['modo'] ?? null;
        if (!is_string($modo) || !in_array($modo, self::MODOS, true)) {
            return null;
        }
        return [
            'from'   => $desde->format('Y-m-d'),
            'until'  => $hasta->format('Y-m-d'),
            'codgas' => (int) $codgas,
            'modo'   => $modo,
        ];
    }

    /** El id del trabajo lo genera el ApiER: 32 caracteres hexadecimales en minúsculas. */
    public static function jobIdValido($id): bool
    {
        return is_string($id) && preg_match('/^[0-9a-f]{32}$/', $id) === 1;
    }

    /**
     * Llamada HTTP al ApiER. Nunca lanza excepción: si no hay red devuelve status 0.
     * @return array{status:int, body:string}
     */
    public static function llamar(string $metodo, string $ruta, array $datos = [], int $timeout = 30, string $urlBase = self::URL_BASE): array
    {
        $ch = curl_init($urlBase . $ruta);
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => $timeout,
        ]);
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($datos));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
        }
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['status' => $body === false ? 0 : $status, 'body' => $body === false ? '' : (string) $body];
    }

    /** DateTime de una fecha AAAA-MM-DD real (rechaza 2026-02-30, otros formatos y no-cadenas). */
    private static function fecha($valor): ?DateTime
    {
        if (!is_string($valor)) {
            return null;
        }
        $d = DateTime::createFromFormat('!Y-m-d', $valor);
        return ($d && $d->format('Y-m-d') === $valor) ? $d : null;
    }
}

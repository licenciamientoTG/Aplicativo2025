<?php
/**
 * Cumplimiento LFPIORPI: operaciones del mes (SG12, solo lectura), UMA, catálogo,
 * expedientes por RFC, documentos con historial de versiones y bitácora (TG).
 *
 * Los archivos viven en la NAS (PldArchivos); aquí solo metadatos. Nada se borra:
 * reemplazar o dar de baja marca vigente = 0.
 */
class PldExpedientesModel extends Model
{
    private const EXP = '[TG].dbo.pld_expedientes';
    private const DOC = '[TG].dbo.pld_documentos';
    private const TIPOS = '[TG].dbo.pld_doc_tipos';
    private const UMA = '[TG].dbo.pld_uma';
    private const BIT = '[TG].dbo.pld_bitacora';

    private const TIPOS_PERSONA = ['fisica', 'moral', 'derecho_publico', 'otro'];

    /** Campos editables del expediente (lista blanca; el RFC no se edita). */
    private const CAMPOS_EDITABLES = [
        'razon_social', 'tipo_persona', 'poderes_en_acta', 'representante_nombre', 'representante_rfc_curp',
        'representante_fecha_nacimiento', 'id_tipo', 'id_autoridad', 'id_numero', 'id_vencimiento', 'actividad',
        'domicilio_coincide_id',
    ];
    private const CAMPOS_FECHA = ['representante_fecha_nacimiento', 'id_vencimiento'];

    /** Columnas de pld_expedientes con fechas ya formateadas. */
    private const SELECT_EXP = "id, rfc, razon_social, tipo_persona, riesgo, CAST(poderes_en_acta AS int) AS poderes_en_acta,
            CAST(domicilio_coincide_id AS int) AS domicilio_coincide_id,
            representante_nombre, representante_rfc_curp, CONVERT(varchar(10), representante_fecha_nacimiento, 23) AS representante_fecha_nacimiento,
            id_tipo, id_autoridad, id_numero, CONVERT(varchar(10), id_vencimiento, 23) AS id_vencimiento, actividad,
            creado_por, CONVERT(varchar(19), creado_at, 120) AS creado_at, CONVERT(varchar(19), actualizado_at, 120) AS actualizado_at";

    private const SELECT_DOC = "id, expediente_id, tipo_codigo, ruta_nas, nombre_archivo, mime_type, tamano, sha256,
            CONVERT(varchar(10), fecha_emision, 23) AS fecha_emision, CONVERT(varchar(10), fecha_vencimiento, 23) AS fecha_vencimiento,
            subido_por, CONVERT(varchar(19), subido_at, 120) AS subido_at, CAST(vigente AS int) AS vigente,
            CONVERT(varchar(19), reemplazado_at, 120) AS reemplazado_at, reemplazado_por, motivo_reemplazo";

    // ------------------------------------------------------------------ UMA

    /** UMA vigente el primer día del mes. Sin dato => RuntimeException (nunca se usa otra en silencio). */
    public function umaDelMes(string $mes): float
    {
        $desde = PldCumplimiento::rangoMes($mes)['desde'];
        $r = $this->sql->select("SELECT TOP 1 valor FROM " . self::UMA . " WHERE vigente_desde <= ? ORDER BY vigente_desde DESC", [$desde]);
        if (!$r) {
            throw new RuntimeException("Falta la UMA vigente para $mes en pld_uma");
        }
        return (float)$r[0]['valor'];
    }

    /** @return array<string,float> vigente_desde => valor */
    public function umas(): array
    {
        $r = $this->sql->select("SELECT CONVERT(varchar(10), vigente_desde, 23) AS desde, valor FROM " . self::UMA) ?: [];
        return array_map('floatval', array_column($r, 'valor', 'desde'));
    }

    // ------------------------------------------------------ Operaciones (SG12)

    /**
     * Anticipos de clientes débito del mes cuyo DOCUMENTO (codgas, tip, nro) suma >= $umbral
     * SIN IVA (art. 6 del Reglamento LFPIORPI: no se consideran contribuciones). 'monto' es el total con IVA.
     *
     * @return array<int,array<string,mixed>> filas para PldCumplimiento::agruparOperaciones
     */
    public function operacionesMes(string $mes): array
    {
        $r = PldCumplimiento::rangoMes($mes);
        return $this->operacionesRango($r['desde'], $r['hasta']);
    }

    /**
     * Un renglón por documento de anticipo entre dos fechas AAAA-MM-DD. Mismas reglas de anticipo
     * que DebitClientsCierreModel::calcularDia. Con $minSubtotal solo los que llegan a ese importe sin IVA.
     *
     * Se entra por los clientes de débito (índice DocumentosC (codopr, fch)) con orden forzado:
     * dejando decidir al optimizador recorre los documentos de todo el periodo y tarda 100 veces más.
     */
    public function operacionesRango(string $desde, string $hasta, ?float $minSubtotal = null): array
    {
        $params = [dateToInt($desde), dateToInt($hasta)];
        $having = '';
        if ($minSubtotal !== null) {
            $having = 'HAVING SUM(t2.mtoori) / 100.0 >= ?';
            $params[] = round($minSubtotal, 2);
        }
        $query = "
            SELECT UPPER(LTRIM(RTRIM(C.rfc))) AS rfc, C.cod AS codcli, C.den AS cliente, C.regfis,
                   CONVERT(varchar(10), CAST(t1.fch AS DATETIME) - 1, 23) AS fecha,
                   t1.codgas, G.abr AS estacion, G.codemp, E.den AS entidad, t1.tip, t1.nro, t1.satuid AS uuid,
                   CAST(SUM(t2.mtoori) / 100.0 AS decimal(18,2)) AS subtotal,
                   CAST(SUM(t2.mtoori + t2.mtoiva) / 100.0 AS decimal(18,2)) AS monto
              FROM [SG12].dbo.Clientes C WITH (NOLOCK)
             INNER LOOP JOIN [SG12].dbo.DocumentosC t1 WITH (NOLOCK)
                ON t1.codopr = C.cod AND t1.fch BETWEEN ? AND ?
             INNER LOOP JOIN [SG12].dbo.Documentos t2 WITH (NOLOCK)
                ON t2.nro = t1.nro AND t2.codgas = t1.codgas AND t2.tip = t1.tip AND t2.codopr = C.cod
              LEFT JOIN [SG12].dbo.Gasolineras G WITH (NOLOCK) ON G.cod = t1.codgas
              LEFT JOIN [SG12].dbo.Empresas E WITH (NOLOCK) ON E.cod = G.codemp
             WHERE C.tipval = 4 AND C.codest <> -1
               AND t2.mtoiva > 0
               AND t2.codprd NOT IN (1,2,3,-64,179,180,181,192,193)
               AND t2.mto > 100
               AND ISNULL(t1.flgcon, 0) <> 141
             GROUP BY C.rfc, C.cod, C.den, C.regfis, t1.fch, t1.codgas, G.abr, G.codemp, E.den, t1.tip, t1.nro, t1.satuid
            $having
             ORDER BY monto DESC, t1.fch, t1.codgas, t1.nro
            OPTION (RECOMPILE)";
        $rows = $this->sql->select($query, $params);
        if ($rows === false) {
            throw new RuntimeException('No se pudo consultar ControlGas');
        }
        $rows = $rows ?: [];
        foreach ($rows as &$f) {
            $f['rfc'] = (string)$f['rfc'];
            $f['codcli'] = (int)$f['codcli'];
            $f['codgas'] = (int)$f['codgas'];
            $f['codemp'] = (int)$f['codemp'];
            $f['nro'] = (int)$f['nro'];
            $f['tip'] = trim((string)$f['tip']);
            $f['cliente'] = trim((string)$f['cliente']);
            $f['entidad'] = Tg6RazonSocial::nombreCorto($f['codemp'], $f['entidad']); // mismos nombres cortos que TG6
            $f['uuid'] = $f['uuid'] === null ? null : trim((string)$f['uuid']);
            $f['subtotal'] = (float)$f['subtotal'];
            $f['monto'] = (float)$f['monto'];
        }
        unset($f);
        return $rows;
    }

    // ------------------------------------------------------- Control de avisos

    protected const T_CONTROL = '[TG].dbo.pld_avisos_control';
    protected const T_LIQUIDACION = '[TG].dbo.pld_avisos_liquidacion';

    /** Falso mientras no se corra docs/sql/pld_avisos_control.sql (la captura queda deshabilitada). */
    public function hayControlAvisos(): bool
    {
        $r = $this->sql->select(
            "SELECT CASE WHEN COL_LENGTH('" . static::T_CONTROL . "', 'num_tarjetas') IS NULL
                          OR OBJECT_ID('" . static::T_LIQUIDACION . "') IS NULL THEN 0 ELSE 1 END AS x"
        );
        return !empty($r[0]['x']);
    }

    /** @return array<string,array<int,array<string,mixed>>> "codgas|tip|nro" => pagos capturados */
    public function liquidaciones(): array
    {
        $rows = $this->sql->select(
            "SELECT codgas, tip, nro, CONVERT(varchar(10), fecha_pago, 23) AS fecha_pago,
                    CAST(instrumento AS int) AS instrumento, CAST(moneda AS int) AS moneda, monto
               FROM " . static::T_LIQUIDACION . " ORDER BY codgas, tip, nro, renglon"
        ) ?: [];
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[(int)$r['codgas'] . '|' . trim((string)$r['tip']) . '|' . (int)$r['nro']][] = [
                'fecha_pago' => $r['fecha_pago'], 'instrumento' => (int)$r['instrumento'],
                'moneda' => (int)$r['moneda'], 'monto' => (float)$r['monto'],
            ];
        }
        return $mapa;
    }

    /** Sustituye los pagos de una operación. $pagos ya validado; vacío = borrar la captura. */
    public function guardarLiquidacion(int $codgas, string $tip, int $nro, array $pagos, int $userId): void
    {
        $conn = $this->sql->getConnection();
        $propia = !$conn->inTransaction();
        $propia ? $this->sql->beginTransaction() : $conn->exec('SAVE TRANSACTION pld_liq');
        try {
            $this->sql->delete("DELETE FROM " . static::T_LIQUIDACION . " WHERE codgas = ? AND tip = ? AND nro = ?", [$codgas, $tip, $nro]);
            foreach (array_values($pagos) as $i => $p) {
                $this->sql->insert(
                    "INSERT INTO " . static::T_LIQUIDACION . " (codgas, tip, nro, renglon, fecha_pago, instrumento, moneda, monto, actualizado_por)
                     VALUES (?,?,?,?,?,?,?,?,?)",
                    [$codgas, $tip, $nro, $i + 1, $p['fecha_pago'], $p['instrumento'], $p['moneda'], $p['monto'], $userId]
                );
            }
            $this->bitacora($userId, null, null, 'liquidacion_aviso', "$codgas-$tip-$nro: " . count($pagos) . ' pago(s)');
            if ($propia) {
                $this->sql->commit();
            }
        } catch (Throwable $e) {
            $propia ? $this->sql->rollBack() : $conn->exec('ROLLBACK TRANSACTION pld_liq');
            throw $e;
        }
    }

    /** @return array<string,array<string,mixed>> "codemp|clave|AAAA-MM" => captura */
    public function controlAvisos(int $anio): array
    {
        $rows = $this->sql->select(
            "SELECT codemp, cliente_clave, mes, CONVERT(varchar(10), fecha_envio, 23) AS fecha_envio, folio_acuse, folio_portal, observaciones, num_tarjetas, referencia
               FROM " . static::T_CONTROL . " WHERE mes LIKE ?",
            [$anio . '-%']
        ) ?: [];
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[(int)$r['codemp'] . '|' . $r['cliente_clave'] . '|' . $r['mes']] = $r;
        }
        return $mapa;
    }

    public function guardarControlAviso(int $codemp, string $clave, string $mes, array $d, int $userId): void
    {
        $v = [
            $this->fechaONull($d['fecha_envio'] ?? null),
            $this->textoONull(mb_substr((string)($d['folio_acuse'] ?? ''), 0, 60)),
            $this->textoONull(mb_substr((string)($d['folio_portal'] ?? ''), 0, 60)),
            $this->textoONull(mb_substr((string)($d['observaciones'] ?? ''), 0, 500)),
            ctype_digit((string)($d['num_tarjetas'] ?? '')) ? (int)$d['num_tarjetas'] : null,
            $this->textoONull(mb_substr((string)($d['referencia'] ?? ''), 0, 60)),
            $userId,
        ];
        $llave = [$codemp, $clave, $mes];
        $n = $this->sql->updateSafe(
            "UPDATE " . static::T_CONTROL . " SET fecha_envio = ?, folio_acuse = ?, folio_portal = ?, observaciones = ?,
                    num_tarjetas = ?, referencia = ?, actualizado_por = ?, actualizado_at = GETDATE() WHERE codemp = ? AND cliente_clave = ? AND mes = ?",
            array_merge($v, $llave)
        );
        if ($n === false) {
            throw new RuntimeException('No se pudo guardar el seguimiento del aviso');
        }
        if ($n === 0) {
            $this->sql->insert(
                "INSERT INTO " . static::T_CONTROL . " (fecha_envio, folio_acuse, folio_portal, observaciones, num_tarjetas, referencia, actualizado_por, codemp, cliente_clave, mes)
                 VALUES (?,?,?,?,?,?,?,?,?,?)",
                array_merge($v, $llave)
            );
        }
        $this->bitacora($userId, null, null, 'control_aviso', "$codemp $clave $mes; envío {$v[0]}; acuse {$v[1]}");
    }

    // ---------------------------------------------------- Catálogo y expedientes

    public function catalogoDocumentos(): array
    {
        return $this->sql->select("SELECT codigo, nombre, aplica_a, CAST(obligatorio AS int) AS obligatorio FROM " . self::TIPOS . " ORDER BY aplica_a, id") ?: [];
    }

    public function expedientePorRfc(string $rfc): ?array
    {
        $r = $this->sql->select("SELECT " . self::SELECT_EXP . " FROM " . self::EXP . " WHERE rfc = ?", [PldCumplimiento::normalizarRfc($rfc)]);
        return $r ? $r[0] : null;
    }

    public function expedientePorId(int $id): ?array
    {
        $r = $this->sql->select("SELECT " . self::SELECT_EXP . " FROM " . self::EXP . " WHERE id = ?", [$id]);
        return $r ? $r[0] : null;
    }

    /** Cuentas de clientes débito activas que comparten el RFC (para el encabezado del expediente). */
    public function cuentasPorRfc(string $rfc): array
    {
        $rows = $this->sql->select(
            "SELECT C.cod AS codcli, C.den AS cliente, C.regfis FROM [SG12].dbo.Clientes C WITH (NOLOCK)
              WHERE C.tipval = 4 AND C.codest <> -1 AND UPPER(LTRIM(RTRIM(C.rfc))) = ? ORDER BY C.cod",
            [PldCumplimiento::normalizarRfc($rfc)]
        ) ?: [];
        foreach ($rows as &$r) {
            $r['codcli'] = (int)$r['codcli'];
            $r['cliente'] = trim((string)$r['cliente']);
        }
        return $rows;
    }

    /** Todos los expedientes (vista de vigilancia de vencimientos). */
    public function expedientes(): array
    {
        return $this->sql->select("SELECT " . self::SELECT_EXP . " FROM " . self::EXP . " ORDER BY razon_social, rfc") ?: [];
    }

    public function crearExpediente(array $d, int $userId): int
    {
        $rfc = PldCumplimiento::normalizarRfc((string)($d['rfc'] ?? ''));
        if (!preg_match('/^[A-Z&Ñ0-9]{12,13}$/u', $rfc)) {
            throw new InvalidArgumentException('RFC inválido');
        }
        $tipo = (string)($d['tipo_persona'] ?? '');
        if (!in_array($tipo, self::TIPOS_PERSONA, true)) {
            throw new InvalidArgumentException('Tipo de persona inválido');
        }
        $v = $this->valoresEditables($d);
        $id = $this->sql->insert(
            "INSERT INTO " . self::EXP . " (rfc, razon_social, tipo_persona, poderes_en_acta, representante_nombre, representante_rfc_curp,
                    representante_fecha_nacimiento, id_tipo, id_autoridad, id_numero, id_vencimiento, actividad, creado_por, domicilio_coincide_id)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$rfc, $v['razon_social'], $tipo, $v['poderes_en_acta'] ?? 0, $v['representante_nombre'], $v['representante_rfc_curp'],
             $v['representante_fecha_nacimiento'], $v['id_tipo'], $v['id_autoridad'], $v['id_numero'], $v['id_vencimiento'], $v['actividad'], $userId, $v['domicilio_coincide_id'] ?? 0]
        );
        $id = (int)$id;
        $this->bitacora($userId, $id, null, 'alta_expediente', $rfc);
        return $id;
    }

    /** Actualiza solo los campos presentes en $d (lista blanca). */
    public function actualizarExpediente(int $id, array $d, int $userId): void
    {
        if (isset($d['tipo_persona']) && !in_array((string)$d['tipo_persona'], self::TIPOS_PERSONA, true)) {
            throw new InvalidArgumentException('Tipo de persona inválido');
        }
        $v = $this->valoresEditables($d);
        $sets = [];
        $params = [];
        foreach (self::CAMPOS_EDITABLES as $campo) {
            if (array_key_exists($campo, $d)) {
                $sets[] = "$campo = ?";
                $params[] = $campo === 'tipo_persona' ? (string)$d[$campo] : $v[$campo];
            }
        }
        if (!$sets) {
            return;
        }
        $params[] = $id;
        $n = $this->sql->updateSafe("UPDATE " . self::EXP . " SET " . implode(', ', $sets) . ", actualizado_at = GETDATE() WHERE id = ?", $params);
        if ($n === false) {
            throw new RuntimeException('No se pudo actualizar el expediente');
        }
        if ($n === 0) {
            throw new RuntimeException('Expediente no encontrado');
        }
        $this->bitacora($userId, $id, null, 'edita_expediente', implode(', ', array_keys(array_intersect_key($d, array_flip(self::CAMPOS_EDITABLES)))));
    }

    // ------------------------------------------------------------- Documentos

    /** @return array<string,array<string,mixed>> código => fila vigente */
    public function documentosVigentes(int $expedienteId): array
    {
        $rows = $this->sql->select("SELECT " . self::SELECT_DOC . " FROM " . self::DOC . " WHERE expediente_id = ? AND vigente = 1 ORDER BY id", [$expedienteId]) ?: [];
        $mapa = [];
        foreach ($rows as $r) {
            $mapa[$r['tipo_codigo']] = $r;
        }
        return $mapa;
    }

    /** Todas las versiones de un documento, la más nueva primero. */
    public function historialDocumento(int $expedienteId, string $tipoCodigo): array
    {
        return $this->sql->select("SELECT " . self::SELECT_DOC . " FROM " . self::DOC . " WHERE expediente_id = ? AND tipo_codigo = ? ORDER BY id DESC", [$expedienteId, $tipoCodigo]) ?: [];
    }

    public function documentoPorId(int $id): ?array
    {
        $r = $this->sql->select("SELECT " . self::SELECT_DOC . " FROM " . self::DOC . " WHERE id = ?", [$id]);
        return $r ? $r[0] : null;
    }

    /**
     * Registra un archivo ya guardado en la NAS. En una sola transacción: el vigente anterior del
     * mismo tipo pasa a vigente = 0 (con motivo), se inserta el nuevo y se anota la bitácora.
     * Cualquier fallo revierte y borra el archivo huérfano de la NAS.
     *
     * @param array $archivo salida de PldArchivos::guardar
     * @param array $meta ['fecha_emision'=>?, 'fecha_vencimiento'=>?]
     */
    public function agregarDocumento(int $expedienteId, string $tipoCodigo, array $archivo, array $meta, int $userId, ?string $motivo): int
    {
        $conn = $this->sql->getConnection();
        $propia = !$conn->inTransaction();
        $propia ? $this->sql->beginTransaction() : $conn->exec('SAVE TRANSACTION pld_doc');
        try {
            $existe = $this->sql->select("SELECT TOP 1 1 AS x FROM " . self::TIPOS . " WHERE codigo = ?", [$tipoCodigo]);
            if (!$existe) {
                throw new InvalidArgumentException('Tipo de documento desconocido');
            }
            $emision = $this->fechaONull($meta['fecha_emision'] ?? null);
            $vence = $this->fechaONull($meta['fecha_vencimiento'] ?? null);
            $motivo = $this->textoONull($motivo);

            $previo = $this->sql->select("SELECT id FROM " . self::DOC . " WHERE expediente_id = ? AND tipo_codigo = ? AND vigente = 1", [$expedienteId, $tipoCodigo]) ?: [];
            foreach ($previo as $p) {
                $n = $this->sql->updateSafe("UPDATE " . self::DOC . " SET vigente = 0, reemplazado_at = GETDATE(), reemplazado_por = ?, motivo_reemplazo = ? WHERE id = ?", [$userId, $motivo, (int)$p['id']]);
                if ($n === false) {
                    throw new RuntimeException('No se pudo marcar el documento anterior como reemplazado');
                }
            }
            $id = (int)$this->sql->insert(
                "INSERT INTO " . self::DOC . " (expediente_id, tipo_codigo, ruta_nas, nombre_archivo, mime_type, tamano, sha256, fecha_emision, fecha_vencimiento, subido_por)
                 VALUES (?,?,?,?,?,?,?,?,?,?)",
                [$expedienteId, $tipoCodigo, $archivo['ruta_nas'], $archivo['nombre_archivo'], $archivo['mime'], $archivo['tamano'], $archivo['sha256'], $emision, $vence, $userId]
            );
            $this->bitacora($userId, $expedienteId, $id, $previo ? 'reemplaza_documento' : 'sube_documento', $tipoCodigo . ($motivo ? ": $motivo" : ''));
            if ($propia) {
                $this->sql->commit();
            }
            return $id;
        } catch (Throwable $e) {
            $propia ? $this->sql->rollBack() : $conn->exec('ROLLBACK TRANSACTION pld_doc');
            PldArchivos::borrarHuerfano((string)($archivo['ruta_nas'] ?? ''));
            throw $e;
        }
    }

    /** Baja lógica: vigente = 0, sin borrar fila ni archivo. */
    public function bajaDocumento(int $docId, string $motivo, int $userId): void
    {
        $motivo = $this->textoONull($motivo);
        if ($motivo === null) {
            throw new InvalidArgumentException('El motivo de la baja es obligatorio');
        }
        $doc = $this->documentoPorId($docId);
        $n = $this->sql->updateSafe("UPDATE " . self::DOC . " SET vigente = 0, reemplazado_at = GETDATE(), reemplazado_por = ?, motivo_reemplazo = ? WHERE id = ? AND vigente = 1", [$userId, $motivo, $docId]);
        if ($n === false) {
            throw new RuntimeException('No se pudo dar de baja el documento');
        }
        if ($n === 0 || $doc === null) {
            throw new RuntimeException('Documento no encontrado o ya dado de baja');
        }
        $this->bitacora($userId, (int)$doc['expediente_id'], $docId, 'baja_documento', $motivo);
    }

    /** @param string $accion 've_documento' | 'descarga_documento' */
    public function registrarAcceso(int $userId, int $docId, string $accion): void
    {
        if (!in_array($accion, ['ve_documento', 'descarga_documento'], true)) {
            throw new InvalidArgumentException('Acción de acceso inválida');
        }
        $doc = $this->documentoPorId($docId);
        $this->bitacora($userId, $doc ? (int)$doc['expediente_id'] : null, $docId, $accion, null);
    }

    // ---------------------------------------------------------------- Helpers

    private function bitacora(int $userId, ?int $expedienteId, ?int $docId, string $accion, ?string $detalle): void
    {
        $this->sql->insert(
            "INSERT INTO " . self::BIT . " (usuario_id, expediente_id, documento_id, accion, detalle) VALUES (?,?,?,?,?)",
            [$userId, $expedienteId, $docId, $accion, $detalle === null ? null : mb_substr($detalle, 0, 500)]
        );
    }

    /** Valores saneados de los campos editables (los ausentes quedan null). */
    private function valoresEditables(array $d): array
    {
        $v = [];
        foreach (self::CAMPOS_EDITABLES as $campo) {
            $x = $d[$campo] ?? null;
            if (in_array($campo, self::CAMPOS_FECHA, true)) {
                $v[$campo] = $this->fechaONull($x);
            } elseif ($campo === 'poderes_en_acta' || $campo === 'domicilio_coincide_id') {
                $v[$campo] = empty($x) ? 0 : 1;
            } elseif ($campo !== 'tipo_persona') {
                $v[$campo] = $this->textoONull($x);
            }
        }
        return $v;
    }

    private function textoONull($x): ?string
    {
        $t = trim((string)($x ?? ''));
        return $t === '' ? null : $t;
    }

    private function fechaONull($x): ?string
    {
        $t = trim((string)($x ?? ''));
        if ($t === '') {
            return null;
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $t, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new InvalidArgumentException("Fecha inválida: $t");
        }
        return $t;
    }
}

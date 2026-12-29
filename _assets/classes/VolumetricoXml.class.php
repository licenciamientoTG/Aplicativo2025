<?php
/**
 * Lee y vuelve a escribir el reporte mensual de Controles Volumétricos del SAT
 * (Covol, M_..._EXO_XML.xml). No toca la base de datos.
 *
 * Se lee en flujo (XMLReader): los archivos pesan ~35 MB y traen ~48 mil
 * movimientos, así que nunca se cargan completos en memoria.
 * Las llaves de los arreglos son los nombres de columna de la base Volumetricos.
 */
class VolumetricoXml
{
    private const NS_COVOL = 'https://repositorio.cloudb.sat.gob.mx/Covol/xml/Mensuales';

    /** Ruta en el XML (sin la raíz) => columna de dbo.reporte */
    private const ENCABEZADO = [
        'Version' => 'version_formato',
        'RfcContribuyente' => 'rfc_contribuyente',
        'RfcRepresentanteLegal' => 'rfc_representante_legal',
        'RfcProveedor' => 'rfc_proveedor',
        'Caracter/TipoCaracter' => 'tipo_caracter',
        'Caracter/ModalidadPermiso' => 'modalidad_permiso',
        'Caracter/NumPermiso' => 'num_permiso',
        'ClaveInstalacion' => 'clave_instalacion',
        'DescripcionInstalacion' => 'descripcion_instalacion',
        'Geolocalizacion/GeolocalizacionLatitud' => 'latitud',
        'Geolocalizacion/GeolocalizacionLongitud' => 'longitud',
        'NumeroPozos' => 'num_pozos',
        'NumeroTanques' => 'num_tanques',
        'NumeroDuctosEntradaSalida' => 'num_ductos_entrada_salida',
        'NumeroDuctosTransporteDistribucion' => 'num_ductos_transporte',
        'NumeroDispensarios' => 'num_dispensarios',
        'FechaYHoraReporteMes' => 'fecha_reporte',
    ];

    /** Ruta dentro de PRODUCTO => columna de dbo.reporte_producto */
    private const PRODUCTO = [
        'ClaveProducto' => 'clave_producto',
        'ClaveSubProducto' => 'clave_subproducto',
        'Gasolina/ComposOctanajeGasolina' => 'octanaje',
        'Gasolina/GasolinaConCombustibleNoFosil' => 'combustible_no_fosil',
        'Diesel/DieselConCombustibleNoFosil' => 'combustible_no_fosil',
        'MarcaComercial' => 'marca_comercial',
        'REPORTEDEVOLUMENMENSUAL/CONTROLDEEXISTENCIAS/VolumenExistenciasMes/ValorNumerico' => 'existencia_final',
        'REPORTEDEVOLUMENMENSUAL/CONTROLDEEXISTENCIAS/FechaYHoraEstaMedicionMes' => 'fecha_medicion',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/TotalRecepcionesMes' => 'rec_total',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/SumaVolumenRecepcionMes/ValorNumerico' => 'rec_volumen',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/SumaVolumenRecepcionMes/UM' => 'rec_um',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/TotalDocumentosMes' => 'rec_documentos',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/ImporteTotalRecepcionesMensual' => 'rec_importe',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/Complemento/Complemento_Expendio/TERMINALALMYDIST/Almacenamiento/TerminalAlmYDist' => 'almacen_terminal',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/Complemento/Complemento_Expendio/TERMINALALMYDIST/Almacenamiento/PermisoAlmYDist' => 'almacen_permiso',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/Complemento/Complemento_Expendio/TERMINALALMYDIST/Transporte/PermisoTransporte' => 'transporte_permiso',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/Complemento/Complemento_Expendio/TERMINALALMYDIST/Transporte/ClaveDeVehiculo' => 'transporte_vehiculo',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/Complemento/Complemento_Expendio/TERMINALALMYDIST/Transporte/TarifaDeTransporte' => 'transporte_tarifa',
        'REPORTEDEVOLUMENMENSUAL/RECEPCIONES/Complemento/Complemento_Expendio/ACLARACION/Aclaracion' => 'rec_aclaracion',
        'REPORTEDEVOLUMENMENSUAL/ENTREGAS/TotalEntregasMes' => 'ent_total',
        'REPORTEDEVOLUMENMENSUAL/ENTREGAS/SumaVolumenEntregadoMes/ValorNumerico' => 'ent_volumen',
        'REPORTEDEVOLUMENMENSUAL/ENTREGAS/SumaVolumenEntregadoMes/UM' => 'ent_um',
        'REPORTEDEVOLUMENMENSUAL/ENTREGAS/TotalDocumentosMes' => 'ent_documentos',
        'REPORTEDEVOLUMENMENSUAL/ENTREGAS/ImporteTotalEntregasMes' => 'ent_importe',
        'REPORTEDEVOLUMENMENSUAL/ENTREGAS/Complemento/Complemento_Expendio/ACLARACION/Aclaracion' => 'ent_aclaracion',
    ];

    /** Ruta dentro de NACIONAL => columna de dbo.movimiento */
    private const MOVIMIENTO = [
        'RfcClienteOProveedor' => 'rfc',
        'NombreClienteOProveedor' => 'nombre',
        'PermisoProveedor' => 'permiso_proveedor',
        'CFDIs/CFDI' => 'cfdi_uuid',
        'CFDIs/TipoCFDI' => 'tipo_cfdi',
        'CFDIs/PrecioCompra' => 'precio_compra',
        'CFDIs/PrecioDeVentaAlPublico' => 'precio_venta_publico',
        'CFDIs/PrecioVenta' => 'precio_venta',
        'CFDIs/FechaYHoraTransaccion' => 'fecha_transaccion',
        'CFDIs/VolumenDocumentado/ValorNumerico' => 'volumen',
        'CFDIs/VolumenDocumentado/UM' => 'um',
    ];

    /** Ruta dentro de BITACORA => columna de dbo.bitacora */
    private const BITACORA = [
        'BITACORAMENSUAL/NumeroRegistro' => 'numero_registro',
        'BITACORAMENSUAL/FechaYHoraEvento' => 'fecha_evento',
        'BITACORAMENSUAL/UsuarioResponsable' => 'usuario',
        'BITACORAMENSUAL/TipoEvento' => 'tipo_evento',
        'BITACORAMENSUAL/DescripcionEvento' => 'descripcion',
        'BITACORAMENSUAL/IdentificacionComponenteAlarma' => 'componente',
    ];

    /**
     * Recorre el XML y entrega [clase, datos] en este orden:
     *   'encabezado' (una vez), y por cada producto sus 'movimiento' seguidos
     *   de su 'producto'; al final los 'bitacora'.
     * Los movimientos van antes de su producto porque así aparecen los totales.
     *
     * Un dato que no se sabe guardar detiene la lectura: es preferible rechazar
     * el archivo a perder información sin avisar.
     *
     * @throws RuntimeException
     */
    public static function leer(string $ruta): Generator
    {
        $prev = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $r = new XMLReader();
        if (!$r->open($ruta, null, LIBXML_NONET)) {
            throw new RuntimeException('No se pudo abrir el XML.');
        }

        try {
            $pila = [];          // nombres locales desde la raíz
            $texto = '';
            $enc = [];
            $encEntregado = false;
            $prod = $mov = $bit = null;

            while ($r->read()) {
                switch ($r->nodeType) {
                    case XMLReader::DOC_TYPE:
                        throw new RuntimeException('El XML trae un DOCTYPE, no permitido.');

                    case XMLReader::TEXT:
                    case XMLReader::CDATA:
                        $texto .= $r->value;
                        break;

                    case XMLReader::ELEMENT:
                        $nombre = $r->localName;
                        if (!$pila && $nombre !== 'ControlesVolumetricos') {
                            throw new RuntimeException('No es un reporte de Controles Volumétricos del SAT.');
                        }
                        $texto = '';
                        if ($r->isEmptyElement) break;
                        $pila[] = $nombre;
                        if (count($pila) === 2 && ($nombre === 'PRODUCTO' || $nombre === 'BITACORA')) {
                            if (!$encEntregado) {
                                self::validarEncabezado($enc);
                                yield ['encabezado', $enc];
                                $encEntregado = true;
                            }
                            if ($nombre === 'PRODUCTO') $prod = []; else $bit = [];
                        } elseif ($nombre === 'NACIONAL') {
                            $mov = ['tipo' => in_array('RECEPCIONES', $pila, true) ? 'R' : 'E'];
                        }
                        break;

                    case XMLReader::END_ELEMENT:
                        $nombre = $r->localName;
                        if (trim($texto) !== '') {
                            if ($mov !== null) {
                                $desde = array_search('NACIONAL', $pila, true) + 1;
                                self::poner($mov, self::MOVIMIENTO, array_slice($pila, $desde), $texto);
                            } elseif ($prod !== null) {
                                self::poner($prod, self::PRODUCTO, array_slice($pila, 2), $texto);
                            } elseif ($bit !== null) {
                                self::poner($bit, self::BITACORA, array_slice($pila, 2), $texto);
                            } else {
                                self::poner($enc, self::ENCABEZADO, array_slice($pila, 1), $texto);
                            }
                        }
                        $texto = '';
                        array_pop($pila);

                        if ($nombre === 'NACIONAL') {
                            yield ['movimiento', $mov];
                            $mov = null;
                        } elseif (count($pila) === 1 && $nombre === 'PRODUCTO') {
                            if (empty($prod['clave_producto'])) throw new RuntimeException('Un producto no trae ClaveProducto.');
                            yield ['producto', $prod];
                            $prod = null;
                        } elseif (count($pila) === 1 && $nombre === 'BITACORA') {
                            $bit['es_alarma'] = stripos($bit['descripcion'] ?? '', '|Alarma|') !== false ? 1 : 0;
                            yield ['bitacora', $bit];
                            $bit = null;
                        }
                        break;
                }
            }

            $error = libxml_get_last_error();
            if ($error || $pila) {
                throw new RuntimeException('El XML está dañado o incompleto' . ($error ? ' (línea ' . $error->line . ').' : '.'));
            }
            if (!$encEntregado) {
                throw new RuntimeException('El reporte no trae productos.');
            }
        } finally {
            $r->close();
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    private static function validarEncabezado(array $enc): void
    {
        if (empty($enc['fecha_reporte'])) {
            throw new RuntimeException('No es un reporte mensual (los archivos diarios D_ no se guardan).');
        }
        foreach (['num_permiso', 'rfc_contribuyente'] as $c) {
            if (empty($enc[$c])) throw new RuntimeException("El archivo no trae $c.");
        }
    }

    private static function poner(array &$destino, array $mapa, array $ruta, string $valor): void
    {
        $r = implode('/', $ruta);
        if ($r === 'FechaYHoraCorte') { // solo la traen los diarios
            throw new RuntimeException('Es un archivo diario (D_); aquí solo se guardan los mensuales (M_).');
        }
        if (!isset($mapa[$r])) {
            throw new RuntimeException("El archivo trae un dato que no se sabe guardar: $r");
        }
        $columna = $mapa[$r];
        if (array_key_exists($columna, $destino)) {
            throw new RuntimeException("El archivo repite un dato que solo se puede guardar una vez: $r");
        }
        $destino[$columna] = $valor;
    }

    /* ------------------------------------------------------------------ */
    /* Escritura                                                           */
    /* ------------------------------------------------------------------ */

    /**
     * Escribe el XML con el mismo acomodo que el original (un elemento por
     * línea, cierres pegados, CRLF).
     *
     * @param resource $fh
     * @param callable $movimientos fn(int $productoId, string $tipo): iterable
     */
    public static function escribir($fh, array $enc, array $productos, callable $movimientos, iterable $bitacora): void
    {
        $w = static function (string $s) use ($fh): void {
            if (fwrite($fh, $s) !== strlen($s)) throw new RuntimeException('No se pudo escribir el XML.');
        };
        $w('<Covol:ControlesVolumetricos xmlns:Covol="' . self::NS_COVOL . '" xmlns:exp="Complemento_Expendio" xmlns:xs="http://www.w3.org/2001/XMLSchema">');
        $w(self::arbol(self::ENCABEZADO, $enc));

        foreach ($productos as $p) {
            $mapa = self::PRODUCTO;
            unset($mapa[empty($p['octanaje']) ? 'Gasolina/GasolinaConCombustibleNoFosil' : 'Diesel/DieselConCombustibleNoFosil']);
            $parte = static fn(string $prefijo, string $ns = 'Covol') => self::arbol(self::submapa($mapa, $prefijo), $p, $ns);

            $w(self::abre('PRODUCTO'));
            $w(self::arbol(array_filter($mapa, static fn($r) => !str_starts_with($r, 'REPORTE'), ARRAY_FILTER_USE_KEY), $p));
            $w(self::abre('REPORTEDEVOLUMENMENSUAL') . self::abre('CONTROLDEEXISTENCIAS'));
            $w($parte('REPORTEDEVOLUMENMENSUAL/CONTROLDEEXISTENCIAS/') . '</Covol:CONTROLDEEXISTENCIAS>');

            foreach (['R' => 'RECEPCIONES', 'E' => 'ENTREGAS'] as $tipo => $seccion) {
                $w(self::abre($seccion));
                $totales = array_filter(
                    self::submapa($mapa, "REPORTEDEVOLUMENMENSUAL/$seccion/"),
                    static fn($r) => !str_starts_with($r, 'Complemento/'),
                    ARRAY_FILTER_USE_KEY
                );
                $w(self::arbol($totales, $p));
                $w(self::abre('Complemento') . self::abre('Complemento_Expendio'));
                // "Sin Recepciones" / "Sin Entregas": viene en lugar del resto del complemento.
                $aclaracion = $parte("REPORTEDEVOLUMENMENSUAL/$seccion/Complemento/Complemento_Expendio/ACLARACION/", 'exp');
                if ($aclaracion !== '') {
                    $w("\r\n\t<exp:ACLARACION>$aclaracion</exp:ACLARACION>");
                } elseif ($tipo === 'R') {
                    $transporte = self::arbol(self::submapa($mapa, "REPORTEDEVOLUMENMENSUAL/$seccion/Complemento/Complemento_Expendio/TERMINALALMYDIST/"), $p, 'exp');
                    $w($transporte === '' ? "\r\n\t<exp:TERMINALALMYDIST/>" : "\r\n\t<exp:TERMINALALMYDIST>$transporte</exp:TERMINALALMYDIST>");
                }
                foreach ($movimientos((int) $p['id'], $tipo) as $m) {
                    $w("\r\n\t<exp:NACIONAL>" . self::arbol(self::MOVIMIENTO, $m, 'exp') . '</exp:NACIONAL>');
                }
                $w("</Covol:Complemento_Expendio></Covol:Complemento></Covol:$seccion>");
            }
            $w('</Covol:REPORTEDEVOLUMENMENSUAL></Covol:PRODUCTO>');
        }

        foreach ($bitacora as $b) {
            $w(self::abre('BITACORA') . self::arbol(self::BITACORA, $b) . '</Covol:BITACORA>');
        }
        $w("\r\n</Covol:ControlesVolumetricos>");
    }

    private static function abre(string $nombre): string
    {
        return "\r\n\t<Covol:$nombre>";
    }

    /** Entradas del mapa bajo un prefijo, con la ruta ya recortada. */
    private static function submapa(array $mapa, string $prefijo): array
    {
        $out = [];
        foreach ($mapa as $ruta => $col) {
            if (str_starts_with($ruta, $prefijo)) $out[substr($ruta, strlen($prefijo))] = $col;
        }
        return $out;
    }

    /** Convierte columnas en elementos anidados; los NULL no se escriben. */
    private static function arbol(array $mapa, array $datos, string $ns = 'Covol'): string
    {
        $out = '';
        $abiertos = [];
        foreach ($mapa as $ruta => $col) {
            $v = $datos[$col] ?? null;
            if ($v === null) continue;
            $partes = explode('/', $ruta);
            $hoja = array_pop($partes);
            $comun = 0;
            while (isset($abiertos[$comun], $partes[$comun]) && $abiertos[$comun] === $partes[$comun]) $comun++;
            while (count($abiertos) > $comun) $out .= "</$ns:" . array_pop($abiertos) . '>';
            for ($i = $comun; $i < count($partes); $i++) {
                $out .= "\r\n\t<$ns:{$partes[$i]}>";
                $abiertos[] = $partes[$i];
            }
            $out .= "\r\n\t<$ns:$hoja>" . self::valor((string) $v) . "</$ns:$hoja>";
        }
        while ($abiertos) $out .= "</$ns:" . array_pop($abiertos) . '>';
        return $out;
    }

    private static function valor(string $v): string
    {
        if (!strpbrk($v, '&<>"\'')) return $v;
        return '<![CDATA[' . str_replace(']]>', ']]]]><![CDATA[>', $v) . ']]>';
    }
}

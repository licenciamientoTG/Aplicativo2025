/**
 * Volumétricos SAT — carga automática y vista previa.
 *
 * Lee en el navegador el reporte mensual de Controles Volumétricos del SAT
 * (Covol, M_..._EXO_XML.xml), sueltos o dentro de un ZIP, y muestra cómo
 * quedaría la información. Cada archivo se sube solo (comprimido), uno por uno;
 * los que no corresponden a ninguna estación esperan a que se presione Guardar.
 *
 * Los elementos se buscan por nombre local (sin depender del URI del
 * namespace) para tolerar variaciones entre versiones del software.
 *
 * Nombres del SAT que engañan (ver análisis de los archivos de Díaz Gas):
 *  - Recepciones: PrecioCompra = importe total del CFDI.
 *  - Entregas: PrecioVenta = precio por litro, PrecioDeVentaAlPublico =
 *    importe del despacho, PrecioCompra = costo por litro.
 *  - Cada NACIONAL trae un despacho; el UUID se repite (facturas globales).
 */
/* global JSZip, routeUrl, toastr */
(function () {
    'use strict';

    const ESTACIONES = new Map((window.VOL_ESTACIONES || []).map(e => [e.permiso, e]));
    const LANG_URL = '//cdn.datatables.net/plug-ins/1.13.6/i18n/es-ES.json';

    // Archivos: { id, nombre, leerTexto: () => Promise<string>, estado, resumen, error, guardadoId }
    // estado: espera | leyendo | subiendo | guardado | existia | revisar | error
    let fuentes = [];
    let ultimoId = 0;
    let corriendo = false;    // hay una carga en proceso
    let pausa = null;         // motivo por el que se detuvo la fila
    let seleccion = null;     // id de la fuente mostrada
    let detalleCache = null;  // { id, datos } para no releer el archivo recién leído
    const tablas = {};

    /* ------------------------------------------------------------------ */
    /* Formato                                                             */
    /* ------------------------------------------------------------------ */
    const fmtL = n => n == null ? '' : n.toLocaleString('es-MX', { minimumFractionDigits: 3, maximumFractionDigits: 3 });
    const fmtN = n => n == null ? '' : n.toLocaleString('es-MX');
    const fmt$ = n => n == null ? '' : n.toLocaleString('es-MX', { style: 'currency', currency: 'MXN' });
    const fmtP = n => n == null ? '' : n.toLocaleString('es-MX', { style: 'currency', currency: 'MXN', minimumFractionDigits: 3 });
    const fmtPct = n => n == null || !isFinite(n) ? '' : (n * 100).toLocaleString('es-MX', { maximumFractionDigits: 1 }) + '%';
    // Fecha tal como viene en el archivo (hora local de la estación), sin convertir zona.
    const fmtF = s => s ? s.substring(0, 19).replace('T', ' ') : '';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const fmtPeriodo = p => p ? `${MESES[+p.substring(5, 7) - 1]} ${p.substring(0, 4)}` : '';

    /* ------------------------------------------------------------------ */
    /* Lectura del XML                                                     */
    /* ------------------------------------------------------------------ */
    function hijos(el, nombre) {
        const out = [];
        if (el) for (const c of el.children) if (c.localName === nombre) out.push(c);
        return out;
    }
    function hijo(el, nombre) {
        if (el) for (const c of el.children) if (c.localName === nombre) return c;
        return null;
    }
    function txt(el, ...ruta) {
        let cur = el;
        for (const p of ruta) { cur = hijo(cur, p); if (!cur) return null; }
        const t = cur.textContent.trim();
        return t === '' ? null : t;
    }
    function num(el, ...ruta) {
        const t = txt(el, ...ruta);
        if (t === null) return null;
        const n = Number(t);
        return isNaN(n) ? null : n;
    }

    function leerMovimientos(seccion, tipo, producto) {
        const movs = [];
        for (const ce of hijos(hijo(seccion, 'Complemento'), 'Complemento_Expendio')) {
            for (const nac of hijos(ce, 'NACIONAL')) {
                const rfc = txt(nac, 'RfcClienteOProveedor');
                const nombre = txt(nac, 'NombreClienteOProveedor');
                const permiso = txt(nac, 'PermisoProveedor');
                for (const c of hijos(nac, 'CFDIs')) {
                    movs.push({
                        tipo, producto, rfc, nombre, permiso,
                        uuid: (txt(c, 'CFDI') || '').toUpperCase(),
                        tipoCfdi: txt(c, 'TipoCFDI'),
                        precioCompra: num(c, 'PrecioCompra'),
                        precioVentaPublico: num(c, 'PrecioDeVentaAlPublico'),
                        precioVenta: num(c, 'PrecioVenta'),
                        fecha: txt(c, 'FechaYHoraTransaccion'),
                        volumen: num(c, 'VolumenDocumentado', 'ValorNumerico'),
                        um: txt(c, 'VolumenDocumentado', 'UM'),
                    });
                }
            }
        }
        return movs;
    }

    function leerCovol(texto, nombreArchivo) {
        const doc = new DOMParser().parseFromString(texto, 'application/xml');
        if (doc.getElementsByTagName('parsererror').length) {
            throw new Error('El archivo no es un XML válido.');
        }
        const raiz = doc.documentElement;
        if (raiz.localName !== 'ControlesVolumetricos') {
            throw new Error('No es un reporte de Controles Volumétricos del SAT (raíz: ' + raiz.localName + ').');
        }

        const enc = {
            version: txt(raiz, 'Version'),
            rfcContribuyente: txt(raiz, 'RfcContribuyente'),
            rfcRepresentante: txt(raiz, 'RfcRepresentanteLegal'),
            rfcProveedor: txt(raiz, 'RfcProveedor'),
            tipoCaracter: txt(raiz, 'Caracter', 'TipoCaracter'),
            modalidadPermiso: txt(raiz, 'Caracter', 'ModalidadPermiso'),
            permiso: (txt(raiz, 'Caracter', 'NumPermiso') || '').toUpperCase(),
            claveInstalacion: txt(raiz, 'ClaveInstalacion'),
            descripcion: txt(raiz, 'DescripcionInstalacion'),
            latitud: num(raiz, 'Geolocalizacion', 'GeolocalizacionLatitud'),
            longitud: num(raiz, 'Geolocalizacion', 'GeolocalizacionLongitud'),
            pozos: num(raiz, 'NumeroPozos'),
            tanques: num(raiz, 'NumeroTanques'),
            ductosES: num(raiz, 'NumeroDuctosEntradaSalida'),
            ductosTD: num(raiz, 'NumeroDuctosTransporteDistribucion'),
            dispensarios: num(raiz, 'NumeroDispensarios'),
            fechaReporte: txt(raiz, 'FechaYHoraReporteMes'),
        };
        if (!enc.fechaReporte) throw new Error('No es un reporte mensual (los archivos diarios D_ no se guardan).');
        if (!enc.permiso) throw new Error('El archivo no trae número de permiso.');

        const productos = [];
        const movimientos = [];
        for (const p of hijos(raiz, 'PRODUCTO')) {
            const rep = hijo(p, 'REPORTEDEVOLUMENMENSUAL');
            const ex = hijo(rep, 'CONTROLDEEXISTENCIAS');
            const rec = hijo(rep, 'RECEPCIONES');
            const ent = hijo(rep, 'ENTREGAS');
            const prod = {
                clave: txt(p, 'ClaveProducto'),
                subclave: txt(p, 'ClaveSubProducto'),
                marca: txt(p, 'MarcaComercial'),
                octanaje: num(p, 'Gasolina', 'ComposOctanajeGasolina'),
                existencia: num(ex, 'VolumenExistenciasMes', 'ValorNumerico'),
                fechaMedicion: txt(ex, 'FechaYHoraEstaMedicionMes'),
                rec: {
                    total: num(rec, 'TotalRecepcionesMes'),
                    volumen: num(rec, 'SumaVolumenRecepcionMes', 'ValorNumerico'),
                    um: txt(rec, 'SumaVolumenRecepcionMes', 'UM'),
                    documentos: num(rec, 'TotalDocumentosMes'),
                    importe: num(rec, 'ImporteTotalRecepcionesMensual'),
                },
                ent: {
                    total: num(ent, 'TotalEntregasMes'),
                    volumen: num(ent, 'SumaVolumenEntregadoMes', 'ValorNumerico'),
                    um: txt(ent, 'SumaVolumenEntregadoMes', 'UM'),
                    documentos: num(ent, 'TotalDocumentosMes'),
                    importe: num(ent, 'ImporteTotalEntregasMes'),
                },
                nombre: '', entVolCfdi: 0, nRec: 0, nEnt: 0, // se calculan abajo
            };
            prod.nombre = prod.marca || [prod.clave, prod.subclave].filter(Boolean).join(' / ');
            const mr = rec ? leerMovimientos(rec, 'R', prod.nombre) : [];
            const me = ent ? leerMovimientos(ent, 'E', prod.nombre) : [];
            prod.entVolCfdi = me.reduce((s, m) => s + (m.volumen || 0), 0);
            prod.nRec = mr.length;
            prod.nEnt = me.length;
            productos.push(prod);
            for (const m of mr) movimientos.push(m);
            for (const m of me) movimientos.push(m);
        }

        const bitacora = [];
        for (const b of hijos(raiz, 'BITACORA')) {
            for (const bm of hijos(b, 'BITACORAMENSUAL')) {
                const desc = txt(bm, 'DescripcionEvento');
                const comp = txt(bm, 'IdentificacionComponenteAlarma');
                bitacora.push({
                    numero: num(bm, 'NumeroRegistro'),
                    fecha: txt(bm, 'FechaYHoraEvento'),
                    usuario: txt(bm, 'UsuarioResponsable'),
                    tipo: num(bm, 'TipoEvento'),
                    descripcion: desc,
                    componente: comp,
                    alarma: /\|Alarma\|/i.test(desc || ''),
                });
            }
        }

        // Periodo = mes de la medición de existencias; si no viene, la fecha del nombre del archivo.
        let periodo = productos.map(p => p.fechaMedicion).find(Boolean)?.substring(0, 7) || null;
        if (!periodo) {
            const m = /_(\d{4}-\d{2})-\d{2}_/.exec(nombreArchivo);
            periodo = m ? m[1] : null;
        }

        return { enc, periodo, productos, movimientos, bitacora, estacion: ESTACIONES.get(enc.permiso) || null };
    }

    function resumir(d) {
        return {
            enc: d.enc,
            periodo: d.periodo,
            estacion: d.estacion,
            nRec: d.movimientos.filter(m => m.tipo === 'R').length,
            nEnt: d.movimientos.filter(m => m.tipo === 'E').length,
            nAlarmas: d.bitacora.filter(b => b.alarma).length,
        };
    }

    /* ------------------------------------------------------------------ */
    /* Carga de archivos (XML sueltos o ZIP)                               */
    /* ------------------------------------------------------------------ */
    async function expandir(files) {
        const out = [];
        for (const f of files) {
            const nombre = f.name;
            if (/\.zip$/i.test(nombre)) {
                const zip = await JSZip.loadAsync(f);
                zip.forEach((ruta, entrada) => {
                    if (!entrada.dir && /\.xml$/i.test(ruta) && !/(^|\/)__MACOSX\//.test(ruta)) {
                        out.push({ nombre: ruta.split('/').pop(), origen: nombre, leerTexto: () => entrada.async('string'), leerBlob: () => entrada.async('blob') });
                    }
                });
            } else if (/\.xml$/i.test(nombre)) {
                out.push({ nombre, origen: null, leerTexto: () => f.text(), leerBlob: async () => f });
            }
        }
        return out;
    }

    const cuantos = (...estados) => fuentes.filter(f => estados.includes(f.estado)).length;

    function pintarProgreso() {
        const total = fuentes.length;
        const pendientes = cuantos('espera', 'leyendo', 'subiendo');
        const hechos = total - pendientes;
        const actual = fuentes.find(f => f.estado === 'leyendo' || f.estado === 'subiendo');
        const errores = cuantos('error'), revisar = cuantos('revisar');

        let titulo = `Proceso terminado: ${fmtN(total)} ${total === 1 ? 'archivo' : 'archivos'}`;
        if (actual) {
            const r = actual.resumen;
            const cual = r ? `${r.estacion ? r.estacion.nombre : r.enc.descripcion || actual.nombre}, ${fmtPeriodo(r.periodo)}` : actual.nombre;
            titulo = `${actual.estado === 'leyendo' ? 'Leyendo' : 'Subiendo'} ${fmtN(hechos + 1)} de ${fmtN(total)} · ${cual}`;
        } else if (pausa) {
            titulo = 'Carga detenida: ' + pausa;
        } else if (pendientes) {
            titulo = 'Preparando la carga…';
        }
        const partes = [`${fmtN(cuantos('guardado'))} guardados`, `${fmtN(cuantos('existia'))} ya existían`, `${fmtN(errores)} con error`];
        if (revisar) partes.push(`${fmtN(revisar)} por revisar`);
        partes.push(`${fmtN(pendientes)} pendientes`);

        $('#vol_progreso').toggle(total > 0);
        $('#vol_progreso_txt').text(titulo).toggleClass('text-danger', !!pausa);
        $('#vol_progreso_cuenta').text(partes.join(' · '));
        $('#vol_progreso_bar').css('width', (total ? (hechos / total) * 100 : 0) + '%')
            .toggleClass('progress-bar-striped progress-bar-animated', corriendo)
            .toggleClass('bg-success', !pendientes && !errores && !revisar)
            .toggleClass('bg-warning', !corriendo && (!!pausa || errores + revisar > 0));
        $('#vol_reanudar').toggle(!!pausa && !corriendo);
        $('#vol_limpiar').prop('disabled', corriendo);
    }

    function cambiar(f, estado, error = null) {
        f.estado = estado;
        f.error = error;
        pintarArchivos();
    }

    // Deja respirar al navegador entre archivos para que la barra se pinte.
    const respirar = () => new Promise(r => setTimeout(r, 0));

    async function agregar(files) {
        let nuevas;
        try {
            nuevas = await expandir(files);
        } catch (e) {
            toastr.error('No se pudo abrir el ZIP: ' + e.message);
            return;
        }
        if (!nuevas.length) {
            toastr.warning('No se encontraron archivos XML.');
            return;
        }
        for (const f of nuevas) {
            f.id = ++ultimoId;
            f.estado = 'espera';
            fuentes.push(f);
        }
        $('#vol_card_archivos').show();
        if (nuevas.length === 1 && !corriendo) seleccion = null; // un solo archivo: se muestra su detalle
        pintarArchivos();
        procesarFila();
    }

    // Lee y sube uno por uno. Si ya está corriendo, lo recién agregado se forma en la misma fila.
    async function procesarFila() {
        if (corriendo) return;
        corriendo = true;
        pausa = null;
        const antes = { guardado: cuantos('guardado'), existia: cuantos('existia') };
        try {
            let f;
            while (!pausa && (f = fuentes.find(x => x.estado === 'espera'))) {
                if (!f.resumen && !await leer(f)) continue;
                if (!f.resumen.estacion && !f.confirmado) { cambiar(f, 'revisar'); continue; }
                await subir(f);
            }
        } finally {
            corriendo = false;
            pintarArchivos();
        }

        const nuevos = cuantos('guardado') - antes.guardado;
        if (nuevos) $(document).trigger('volumetricos:guardado'); // refresca el tablero una sola vez
        if (pausa) { toastr.error(esc(pausa), 'Carga detenida'); return; }
        const errores = cuantos('error'), revisar = cuantos('revisar');
        const texto = [`${fmtN(nuevos)} guardados`, `${fmtN(cuantos('existia') - antes.existia)} ya existían`];
        if (errores) texto.push(`${fmtN(errores)} con error`);
        if (revisar) texto.push(`${fmtN(revisar)} por revisar`);
        toastr[errores || revisar ? 'warning' : 'success'](texto.join(' · '), 'Carga terminada');
    }

    async function leer(f) {
        cambiar(f, 'leyendo');
        await respirar();
        let datos;
        try {
            datos = leerCovol(await f.leerTexto(), f.nombre);
            f.resumen = resumir(datos);
        } catch (e) {
            cambiar(f, 'error', e.message);
            return false;
        }
        // En memoria solo queda el detalle del que se muestra; los demás se
        // releen al hacer clic, para no cargar 40+ MB por archivo.
        if (seleccion === null) {
            detalleCache = { id: f.id, datos };
            mostrar(f.id).catch(e => console.error(e)); // un fallo de la vista previa no detiene la carga
        }
        return true;
    }

    async function subir(f) {
        cambiar(f, 'subiendo');
        let gz;
        try {
            gz = await new Response((await f.leerBlob()).stream().pipeThrough(new CompressionStream('gzip'))).blob();
        } catch (e) {
            cambiar(f, 'error', 'No se pudo leer el archivo: ' + e.message);
            return;
        }

        let resp;
        try {
            resp = await fetch(routeUrl('volumetricos.guardar') + '?nombre=' + encodeURIComponent(f.nombre), {
                method: 'POST', body: gz, headers: { 'Content-Type': 'application/gzip', Accept: 'application/json' },
            });
        } catch (e) {
            pausar(f, 'No hay conexión con el servidor.');
            return;
        }
        const r = await resp.json().catch(() => null) || {};
        // Sin sesión, sin permiso o sin NAS fallarían todos los que siguen: mejor detener la fila.
        if (resp.status === 401) { pausar(f, 'Tu sesión expiró. Inicia sesión en otra pestaña y reintenta.'); return; }
        if (resp.status === 403 || resp.status === 503) { pausar(f, r.error || 'El servidor no está disponible.'); return; }

        if (r.id) f.guardadoId = r.id;
        if (resp.ok && r.id) {
            f.nota = r.archivo_agregado ? 'Los datos ya estaban; se agregó el archivo original'
                : r.vigente ? null : 'Ya había una versión más reciente de ese mes; esta quedó como anterior';
            f.invalidas = r.invalidas || [];
            cambiar(f, 'guardado');
        } else if (r.id) {
            cambiar(f, 'existia');
        } else {
            cambiar(f, 'error', r.error || 'El servidor no respondió correctamente.');
        }
    }

    // El archivo regresa a la fila para subirse al reanudar.
    function pausar(f, motivo) {
        pausa = motivo;
        cambiar(f, 'espera');
    }

    function reintentar(id) {
        const f = fuentes.find(x => x.id === id);
        if (!f || (f.estado !== 'error' && f.estado !== 'revisar')) return;
        if (f.estado === 'revisar') f.confirmado = true;
        cambiar(f, 'espera');
        procesarFila();
    }

    /* ------------------------------------------------------------------ */
    /* Tabla de archivos leídos                                            */
    /* ------------------------------------------------------------------ */
    const ESTADOS = {
        espera: ['bg-secondary', 'En espera'],
        leyendo: ['bg-primary', 'Leyendo…'],
        subiendo: ['bg-primary', 'Subiendo…'],
        guardado: ['bg-success', 'Guardado'],
        existia: ['bg-info text-dark', 'Ya existía'],
        revisar: ['bg-warning text-dark', 'Sin estación'],
        error: ['bg-danger', 'Error'],
    };

    function estadoDe(f, repetidos) {
        const [clase, texto] = ESTADOS[f.estado];
        const activo = f.estado === 'leyendo' || f.estado === 'subiendo';
        let html = `<span class="badge ${clase}">${activo ? '<span class="spinner-border spinner-border-sm" style="width:.7rem;height:.7rem"></span> ' : ''}${texto}</span>`;
        const r = f.resumen;
        if (r && repetidos.has(r.enc.permiso + '|' + r.periodo)) html += ' <span class="badge bg-info text-dark" title="Hay otro archivo de la misma estación y mes; queda vigente el generado más reciente">Repetido</span>';
        if (f.estado === 'revisar') html += '<div class="small text-muted">El permiso no está en el catálogo; revisa y presiona Guardar</div>';
        if (f.estado === 'error' && r) html += `<div class="small text-danger">${esc(f.error)}</div>`;
        if (f.estado === 'guardado' && f.invalidas?.length) html += `<div class="small text-danger fw-semibold">Con error: existencia inválida en ${esc(f.invalidas.join(', '))}</div>`;
        if (f.estado === 'guardado' && f.nota) html += `<div class="small text-muted">${esc(f.nota)}</div>`;
        return html;
    }

    function accionDe(f) {
        // En otra pestaña: así la descarga no dispara el aviso de salir a media carga.
        if (f.guardadoId) return `<a class="btn btn-sm btn-outline-secondary vol-accion" target="_blank" rel="noopener" href="${esc(routeUrl('volumetricos.descargar', { id: f.guardadoId }))}"><i class="fa-solid fa-download"></i> Descargar XML</a>`;
        if (f.estado === 'revisar') return '<button type="button" class="btn btn-sm btn-primary vol-accion vol-subir"><i class="fa-solid fa-floppy-disk"></i> Guardar</button>';
        if (f.estado === 'error') return '<button type="button" class="btn btn-sm btn-outline-danger vol-accion vol-subir"><i class="fa-solid fa-rotate-right"></i> Reintentar</button>';
        return '';
    }

    function pintarArchivos() {
        const cuenta = {};
        for (const f of fuentes) if (f.resumen) {
            const k = f.resumen.enc.permiso + '|' + f.resumen.periodo;
            cuenta[k] = (cuenta[k] || 0) + 1;
        }
        const repetidos = new Set(Object.keys(cuenta).filter(k => cuenta[k] > 1));

        const filas = fuentes.map(f => {
            const r = f.resumen;
            const archivo = esc(f.nombre) + (f.origen ? `<div class="text-muted small">${esc(f.origen)}</div>` : '');
            if (!r) return `<tr data-id="${f.id}" class="${f.error ? 'table-danger' : ''}"><td>${estadoDe(f, repetidos)}</td><td colspan="7">${esc(f.error)}</td><td class="small text-break">${archivo}</td><td class="text-nowrap">${accionDe(f)}</td></tr>`;
            const est = r.estacion ? esc(r.estacion.nombre) : `<span class="text-muted">${esc(r.enc.descripcion)}</span>`;
            return `<tr data-id="${f.id}" class="${f.id === seleccion ? 'table-active' : ''}">
                <td>${estadoDe(f, repetidos)}</td><td>${est}</td><td>${esc(r.enc.claveInstalacion)}</td><td class="text-nowrap">${esc(r.enc.permiso)}</td>
                <td class="text-nowrap">${esc(fmtPeriodo(r.periodo))}</td><td class="text-nowrap">${esc(fmtF(r.enc.fechaReporte))}</td>
                <td class="vol-num">${fmtN(r.nRec)}</td><td class="vol-num">${fmtN(r.nEnt)}</td>
                <td class="small text-break">${archivo}</td><td class="text-nowrap">${accionDe(f)}</td></tr>`;
        });
        $('#vol_archivos tbody').html(filas.join(''));
        $('#vol_n_archivos').text(fuentes.length);
        pintarProgreso();
    }

    /* ------------------------------------------------------------------ */
    /* Detalle de un archivo                                               */
    /* ------------------------------------------------------------------ */
    async function mostrar(id) {
        const f = fuentes.find(x => x.id === id);
        if (!f || !f.resumen) return;
        seleccion = id;
        pintarArchivos();

        let datos;
        if (detalleCache && detalleCache.id === id) {
            datos = detalleCache.datos;
        } else {
            $('#vol_detalle').css('opacity', .4);
            await respirar();
            try {
                datos = leerCovol(await f.leerTexto(), f.nombre);
                if (seleccion !== id) return; // mientras se leía eligieron otro
                detalleCache = { id, datos };
            } catch (e) {
                toastr.error(e.message);
                return;
            } finally {
                $('#vol_detalle').css('opacity', 1);
            }
        }

        pintarEncabezado(datos, f);
        pintarProductos(datos);
        pintarResumen(datos);
        pintarTablas(datos);
        $('#vol_detalle').show();
    }

    function dato(etiqueta, valor, col = 'col-6 col-md-4 col-xl-3') {
        return `<div class="${col} vol-dato"><small>${esc(etiqueta)}</small><span>${valor === null || valor === '' ? '<span class="text-muted">—</span>' : valor}</span></div>`;
    }

    function pintarEncabezado(d, f) {
        const e = d.enc;
        const est = d.estacion
            ? `${esc(d.estacion.nombre)} <span class="text-muted">(${d.estacion.codigo})</span>`
            : '<span class="text-warning">No encontrada en el catálogo de estaciones</span>';
        $('#vol_det_titulo').html(`${esc(e.descripcion || e.claveInstalacion)} · ${esc(fmtPeriodo(d.periodo))}`);
        $('#vol_det_archivo').text(f.nombre);
        const mapa = e.latitud != null && e.longitud != null
            ? `<a href="https://www.google.com/maps?q=${e.latitud},${e.longitud}" target="_blank" rel="noopener">${e.latitud}, ${e.longitud}</a>`
            : null;
        $('#vol_det_encabezado').html([
            dato('Estación en el aplicativo', est),
            dato('Clave de instalación', esc(e.claveInstalacion)),
            dato('Permiso', esc(e.permiso)),
            dato('Periodo', esc(fmtPeriodo(d.periodo))),
            dato('RFC contribuyente', esc(e.rfcContribuyente)),
            dato('RFC representante legal', esc(e.rfcRepresentante)),
            dato('RFC proveedor del software', esc(e.rfcProveedor)),
            dato('Carácter / modalidad', esc([e.tipoCaracter, e.modalidadPermiso].filter(Boolean).join(' · '))),
            dato('Generado el', esc(fmtF(e.fechaReporte))),
            dato('Tanques / dispensarios', `${fmtN(e.tanques)} / ${fmtN(e.dispensarios)}`),
            dato('Ubicación', mapa),
            dato('Versión del formato', esc(e.version)),
        ].join(''));
    }

    function pintarProductos(d) {
        $('#vol_det_productos').html(d.productos.map(p => {
            const pct = p.ent.volumen ? p.entVolCfdi / p.ent.volumen : null;
            const alerta = pct != null && Math.abs(1 - pct) > 0.05;
            return `<div class="col-md-6 col-xl-4"><div class="card vol-prod"><div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h5 class="card-title mb-0">${esc(p.nombre)}</h5>
                    <span class="badge bg-light text-dark">${esc([p.clave, p.subclave].filter(Boolean).join(' · '))}${p.octanaje ? ' · ' + p.octanaje + ' oct.' : ''}</span>
                </div>
                <div class="row g-2">
                    <div class="col-4"><div class="vol-sub">Existencia final</div><div class="vol-cifra">${Math.abs(p.existencia) >= 1e15 ? '<span class="text-danger">Dato inválido</span>' : fmtN(Math.round(p.existencia ?? 0)) + ' L'}</div></div>
                    <div class="col-4"><div class="vol-sub">Recepciones</div><div class="vol-cifra">${fmtN(Math.round(p.rec.volumen ?? 0))} L</div><div class="vol-sub">${fmtN(p.rec.total)} · ${fmt$(p.rec.importe)}</div></div>
                    <div class="col-4"><div class="vol-sub">Entregas</div><div class="vol-cifra">${fmtN(Math.round(p.ent.volumen ?? 0))} L</div><div class="vol-sub">${fmtN(p.ent.total)} · ${fmt$(p.ent.importe)}</div></div>
                </div>
                <div class="mt-2 small ${alerta ? 'text-warning' : 'text-muted'}">
                    ${alerta ? '<i class="fa-solid fa-triangle-exclamation"></i> ' : ''}Entregas con CFDI: ${fmtN(Math.round(p.entVolCfdi))} L (${fmtPct(pct)} del total)
                </div>
            </div></div></div>`;
        }).join(''));
    }

    function pintarResumen(d) {
        const t = { ex: 0, rn: 0, rv: 0, rd: 0, ri: 0, en: 0, ev: 0, ed: 0, ei: 0, cv: 0 };
        const filas = d.productos.map(p => {
            t.ex += Math.abs(p.existencia) >= 1e15 ? 0 : p.existencia || 0; t.rn += p.rec.total || 0; t.rv += p.rec.volumen || 0; t.rd += p.rec.documentos || 0; t.ri += p.rec.importe || 0;
            t.en += p.ent.total || 0; t.ev += p.ent.volumen || 0; t.ed += p.ent.documentos || 0; t.ei += p.ent.importe || 0; t.cv += p.entVolCfdi;
            return `<tr><td>${esc(p.nombre)}</td><td class="vol-num">${Math.abs(p.existencia) >= 1e15 ? '<span class="text-danger">Dato inválido</span>' : fmtL(p.existencia)}</td>
                <td class="vol-num">${fmtN(p.rec.total)}</td><td class="vol-num">${fmtL(p.rec.volumen)}</td><td class="vol-num">${fmtN(p.rec.documentos)}</td><td class="vol-num">${fmt$(p.rec.importe)}</td>
                <td class="vol-num">${fmtN(p.ent.total)}</td><td class="vol-num">${fmtL(p.ent.volumen)}</td><td class="vol-num">${fmtN(p.ent.documentos)}</td><td class="vol-num">${fmt$(p.ent.importe)}</td>
                <td class="vol-num">${fmtL(p.entVolCfdi)}</td><td class="vol-num">${fmtPct(p.ent.volumen ? p.entVolCfdi / p.ent.volumen : null)}</td></tr>`;
        });
        $('#vol_resumen tbody').html(filas.join(''));
        $('#vol_resumen tfoot').html(`<tr><td>Total</td><td class="vol-num">${fmtL(t.ex)}</td>
            <td class="vol-num">${fmtN(t.rn)}</td><td class="vol-num">${fmtL(t.rv)}</td><td class="vol-num">${fmtN(t.rd)}</td><td class="vol-num">${fmt$(t.ri)}</td>
            <td class="vol-num">${fmtN(t.en)}</td><td class="vol-num">${fmtL(t.ev)}</td><td class="vol-num">${fmtN(t.ed)}</td><td class="vol-num">${fmt$(t.ei)}</td>
            <td class="vol-num">${fmtL(t.cv)}</td><td class="vol-num">${fmtPct(t.ev ? t.cv / t.ev : null)}</td></tr>`);
    }

    function agruparFacturas(movs) {
        const m = new Map();
        for (const x of movs) {
            const k = x.tipo + '|' + x.uuid;
            let g = m.get(k);
            if (!g) {
                g = { tipo: x.tipo, uuid: x.uuid, fecha: x.fecha, nombre: x.nombre, rfc: x.rfc, productos: new Set(), n: 0, volumen: 0, importe: 0 };
                m.set(k, g);
            }
            g.n++;
            g.volumen += x.volumen || 0;
            g.importe += (x.tipo === 'R' ? x.precioCompra : x.precioVentaPublico) || 0;
            g.productos.add(x.producto);
            if (x.fecha && (!g.fecha || x.fecha < g.fecha)) g.fecha = x.fecha;
        }
        return [...m.values()].map(g => ({ ...g, productos: [...g.productos].join(', ') }));
    }

    function tabla(id, data, columns, extra = {}) {
        if (tablas[id]) { tablas[id].clear().rows.add(data).draw(); return; }
        tablas[id] = $('#' + id).DataTable(Object.assign({
            data, columns,
            deferRender: true,
            autoWidth: false, // calcular anchos recorre todos los renglones (~48 mil) y congela la pantalla
            pageLength: 25,
            order: [[0, 'asc']],
            language: { url: LANG_URL },
            dom: 'Bfrtip',
            buttons: [{ extend: 'excelHtml5', text: 'Excel', className: 'btn btn-sm btn-outline-success' }],
        }, extra));
    }

    const T = $.fn.dataTable.render.text();
    // Número: muestra con formato y ordena/busca por el valor crudo.
    const numCol = (data, f) => ({ data, className: 'vol-num', render: (v, type) => type === 'display' ? f(v) : v });
    const fechaCol = data => ({ data, render: (v, type) => type === 'display' ? esc(fmtF(v)) : v });

    function pintarTablas(d) {
        const rec = d.movimientos.filter(m => m.tipo === 'R');
        const ent = d.movimientos.filter(m => m.tipo === 'E');
        const fac = agruparFacturas(d.movimientos);
        $('#vol_n_rec').text(fmtN(rec.length));
        $('#vol_n_ent').text(fmtN(ent.length));
        $('#vol_n_fac').text(fmtN(fac.length));
        $('#vol_n_bit').text(fmtN(d.bitacora.length));

        tabla('vol_tbl_recepciones', rec, [
            fechaCol('fecha'), { data: 'producto', render: T }, { data: 'nombre', render: T }, { data: 'rfc', render: T },
            { data: 'permiso', render: T }, { data: 'uuid', render: T, className: 'small' },
            numCol('volumen', fmtL), numCol('precioCompra', fmt$),
            { data: null, className: 'vol-num', render: (r, type) => { const v = r.volumen ? r.precioCompra / r.volumen : null; return type === 'display' ? fmtP(v) : v; } },
        ]);
        tabla('vol_tbl_entregas', ent, [
            fechaCol('fecha'), { data: 'producto', render: T }, { data: 'nombre', render: T }, { data: 'rfc', render: T },
            { data: 'uuid', render: T, className: 'small' },
            numCol('volumen', fmtL), numCol('precioVenta', fmtP), numCol('precioVentaPublico', fmt$), numCol('precioCompra', fmtP),
        ]);
        tabla('vol_tbl_facturas', fac, [
            { data: 'tipo', render: v => v === 'R' ? '<span class="badge bg-primary">Recepción</span>' : '<span class="badge bg-success">Entrega</span>' },
            { data: 'uuid', render: T, className: 'small' }, fechaCol('fecha'), { data: 'nombre', render: T }, { data: 'rfc', render: T },
            { data: 'productos', render: T }, numCol('n', fmtN), numCol('volumen', fmtL), numCol('importe', fmt$),
        ], { order: [[6, 'desc']] });
        tabla('vol_tbl_bitacora', d.bitacora, [
            numCol('numero', fmtN), fechaCol('fecha'),
            { data: 'tipo', render: (v, type, r) => {
                if (type === 'display') return r.alarma ? `<span class="badge bg-warning text-dark">${v} · alarma</span>` : esc(v);
                if (type === 'filter') return r.alarma ? `${v} alarma` : String(v ?? '');
                return v;
            } },
            { data: 'usuario', render: T }, { data: 'descripcion', render: T }, { data: 'componente', render: T },
        ]);
        $('#vol_solo_alarmas').prop('checked', false);
        tablas.vol_tbl_bitacora.column(2).search('').draw();
    }

    /* ------------------------------------------------------------------ */
    /* Eventos                                                             */
    /* ------------------------------------------------------------------ */
    $(function () {

        const $drop = $('#vol_drop');
        const $input = $('#vol_input');
        $drop.on('click', () => $input.trigger('click'));
        $input.on('change', function () { if (this.files.length) agregar([...this.files]); this.value = ''; });
        $drop.on('dragover dragenter', e => { e.preventDefault(); $drop.addClass('over'); });
        $drop.on('dragleave drop', e => { e.preventDefault(); $drop.removeClass('over'); });
        $drop.on('drop', e => { const fl = e.originalEvent.dataTransfer.files; if (fl.length) agregar([...fl]); });

        $('#vol_archivos tbody').on('click', '.vol-accion', function (e) {
            e.stopPropagation(); // que no abra también el detalle del renglón
            if ($(this).hasClass('vol-subir')) reintentar(+$(this).closest('tr').data('id'));
        });
        $('#vol_archivos tbody').on('click', 'tr', function () { mostrar(+$(this).data('id')); });

        $('#vol_reanudar').on('click', procesarFila);
        window.addEventListener('beforeunload', e => {
            if (corriendo) { e.preventDefault(); e.returnValue = ''; }
        });

        $('#vol_limpiar').on('click', () => {
            if (corriendo) return;
            fuentes = []; seleccion = null; detalleCache = null; pausa = null;
            pintarArchivos();
            $('#vol_card_archivos, #vol_detalle').hide();
        });

        $('#vol_solo_alarmas').on('change', function () {
            tablas.vol_tbl_bitacora?.column(2).search(this.checked ? 'alarma' : '').draw();
        });
    });
})();

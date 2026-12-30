/**
 * Volumétricos SAT — Tablero estaciones × meses.
 *
 * obtenerAnio() pide al servidor los reportes vigentes del año; los meses
 * cerrados sin reporte quedan como 'falta' y los futuros como 'na'.
 *
 * Estructura de una celda:
 *   { estado: 'ok'|'error'|'falta'|'na', id, archivo, generado,
 *     versiones, productos: [{ nombre, existencia (null si es inválida), invalida, rec{total,volumen,documentos,importe},
 *     ent{total,volumen,documentos,importe}, entVolCfdi }] }
 */
/* global bootstrap, routeUrl, toastr */
(function () {
    'use strict';

    const MESES = ['Ene', 'Feb', 'Mar', 'Abr', 'May', 'Jun', 'Jul', 'Ago', 'Sep', 'Oct', 'Nov', 'Dic'];
    const MESES_L = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    const fmtN = n => n == null ? '' : Math.round(n).toLocaleString('es-MX');
    const fmtM$ = n => n == null ? '' : '$' + (n / 1e6).toLocaleString('es-MX', { maximumFractionDigits: 1 }) + ' M';
    const fmtML = n => n == null ? '' : (n / 1e6).toLocaleString('es-MX', { maximumFractionDigits: 2 }) + ' M L';
    const crudo = n => n == null ? '' : String(+Number(n).toFixed(3)); // sin comas ni ceros de más, como el Excel
    const fmtPct = n => n == null || !isFinite(n) ? '' : (n * 100).toLocaleString('es-MX', { maximumFractionDigits: 1 }) + '%';
    const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const ESTACIONES = (window.VOL_ESTACIONES || [])
        .filter(e => e.activa)
        .sort((a, b) => a.nombre.localeCompare(b.nombre, 'es', { numeric: true }));

    // Último mes cerrado: el reporte mensual de un mes se genera a inicios del siguiente.
    const HOY = new Date();
    const ULTIMO_CERRADO = (() => { const d = new Date(HOY.getFullYear(), HOY.getMonth() - 1, 1); return d.getFullYear() * 12 + d.getMonth(); })();
    const ANIO_MIN = 2023;
    const ANIO_MAX = Math.floor(ULTIMO_CERRADO / 12);

    let datosAnio = null; // { anio, celdas: Map('codigo|mes' -> celda) }

    /* ================================================================== */
    /* Datos                                                               */
    /* ================================================================== */
    // Los meses cerrados sin reporte guardado son 'falta' y los futuros 'na'.
    async function obtenerAnio(anio) {
        const resp = await fetch(routeUrl('volumetricos.reportes') + '?anio=' + anio, { headers: { Accept: 'application/json' } });
        const reportes = await resp.json();
        if (!resp.ok) throw new Error(reportes.error || 'No se pudo consultar.');

        const celdas = new Map();
        for (const e of ESTACIONES) {
            for (let mes = 1; mes <= 12; mes++) {
                const ym = anio * 12 + (mes - 1);
                celdas.set(`${e.codigo}|${mes}`, { estado: ym > ULTIMO_CERRADO ? 'na' : 'falta' });
            }
        }
        const n = v => Number(v ?? 0); // SQL Server manda los decimales como texto
        for (const r of reportes) {
            celdas.set(`${r.codigo_estacion}|${r.mes}`, {
                id: r.id, estado: r.productos.some(p => p.existencia_invalida) ? 'error' : 'ok', archivo: r.archivo_nombre, generado: r.generado,
                versiones: n(r.versiones), conOriginal: n(r.con_original) === 1,
                productos: r.productos.map(p => ({
                    nombre: p.marca_comercial || p.clave_producto, existencia: p.existencia_invalida ? null : n(p.existencia_final), invalida: !!p.existencia_invalida, entVolCfdi: n(p.ent_vol_cfdi),
                    rec: { total: n(p.rec_total), volumen: n(p.rec_volumen), documentos: n(p.rec_documentos), importe: n(p.rec_importe) },
                    ent: { total: n(p.ent_total), volumen: n(p.ent_volumen), documentos: n(p.ent_documentos), importe: n(p.ent_importe) },
                })),
            });
        }
        return { anio, celdas };
    }

    /* ================================================================== */
    /* Pintado                                                             */
    /* ================================================================== */
    function estacionesVisibles() {
        const rfc = $('#vt_rfc').val();
        const filtro = $('#vt_filtro').val();
        const q = ($('#vt_buscar').val() || '').trim().toLowerCase();
        return ESTACIONES.filter(e => {
            if (rfc && e.rfc !== rfc) return false;
            if (q && !(e.nombre.toLowerCase().includes(q) || e.permiso.toLowerCase().includes(q))) return false;
            if (filtro) {
                const estados = MESES.map((_, i) => datosAnio.celdas.get(`${e.codigo}|${i + 1}`).estado);
                if (filtro === 'faltantes' && !estados.includes('falta')) return false;
                if (filtro === 'errores' && !estados.includes('error')) return false;
            }
            return true;
        });
    }

    function celdaHtml(e, mes, c) {
        const base = `data-codigo="${e.codigo}" data-mes="${mes}"`;
        const ver = c.versiones > 1 ? `<span class="vt-ver">${c.versiones}</span>` : '';
        switch (c.estado) {
            case 'ok': return `<td class="vt-celda vt-click vt-ok" ${base} title="Cargado · generado ${esc(c.generado)}"><i class="fa-solid fa-check"></i>${ver}</td>`;
            case 'error': return `<td class="vt-celda vt-click vt-error" ${base} title="Con error: existencia inválida en ${esc(c.productos.filter(p => p.invalida).map(p => p.nombre).join(', '))}"><i class="fa-solid fa-triangle-exclamation"></i>${ver}</td>`;
            case 'falta': return `<td class="vt-celda vt-click vt-falta" ${base} title="Falta el volumétrico"></td>`;
            default: return '<td class="vt-celda vt-na">–</td>';
        }
    }

    function pintar() {
        const visibles = estacionesVisibles();
        const porMes = MESES.map(() => ({ cargados: 0, esperados: 0 }));
        let cargados = 0, esperados = 0, faltan = 0, conError = 0, volumen = 0, importe = 0;

        $('#vt_grid thead').html(`<tr><th class="vt-est">Estación</th><th>Empresa</th>${MESES.map(m => `<th class="text-center">${m}</th>`).join('')}<th class="vol-num">Cargados</th></tr>`);

        const filas = visibles.map(e => {
            let fc = 0, fe = 0;
            const tds = MESES.map((_, i) => {
                const c = datosAnio.celdas.get(`${e.codigo}|${i + 1}`);
                if (c.estado !== 'na') { fe++; porMes[i].esperados++; }
                if (c.estado === 'ok' || c.estado === 'error') {
                    fc++; porMes[i].cargados++;
                    if (c.estado === 'error') conError++;
                    for (const pr of c.productos) { volumen += pr.ent.volumen || 0; importe += pr.ent.importe || 0; }
                }
                if (c.estado === 'falta') faltan++;
                return celdaHtml(e, i + 1, c);
            }).join('');
            cargados += fc; esperados += fe;
            const completo = fe && fc === fe;
            return `<tr><td class="vt-est"><div class="fw-semibold">${esc(e.nombre)}</div><div class="text-muted small">${esc(e.permiso)}</div></td>
                <td class="small text-muted">${esc(e.rfc || '')}</td>${tds}
                <td class="vol-num ${completo ? 'text-success' : fe ? 'text-danger' : 'text-muted'}">${fe ? `${fc}/${fe}` : '–'}</td></tr>`;
        });
        $('#vt_grid tbody').html(filas.join('') || `<tr><td colspan="15" class="text-center text-muted py-4">Ninguna estación coincide con el filtro</td></tr>`);
        $('#vt_grid tfoot').html(`<tr><td class="vt-est">Total (${visibles.length} estaciones)</td><td></td>${porMes.map(m => `<td class="text-center small">${m.esperados ? `${m.cargados}/${m.esperados}` : '–'}</td>`).join('')}<td class="vol-num">${cargados}/${esperados}</td></tr>`);

        const kpi = (titulo, valor, sub, color = '') => `<div class="col-6 col-lg-3"><div class="card vt-kpi"><div class="card-body py-3">
            <div class="text-muted small">${titulo}</div><div class="vt-kpi-valor ${color}">${valor}</div><div class="vt-kpi-sub">${sub}</div></div></div></div>`;
        $('#vt_kpis').html([
            kpi('Archivos cargados', `${fmtN(cargados)} <span class="fs-6 text-muted">/ ${fmtN(esperados)}</span>`, `${fmtPct(esperados ? cargados / esperados : null)} de los esperados en ${datosAnio.anio}`),
            kpi('Faltantes', fmtN(faltan), faltan ? 'meses cerrados sin volumétrico' : 'todo al corriente', faltan ? 'text-danger' : 'text-success'),
            kpi('Con error', fmtN(conError), 'archivos con datos inválidos en el XML', conError ? 'text-danger' : ''),
            kpi('Volumen entregado', fmtML(volumen), `importe ${fmtM$(importe)} (archivos cargados)`),
        ].join(''));
        $('#vt_titulo_anio').text(datosAnio.anio);
    }

    function abrirCelda(codigo, mes) {
        const e = ESTACIONES.find(x => x.codigo === codigo);
        const c = datosAnio.celdas.get(`${codigo}|${mes}`);
        if (!e || !c || c.estado === 'na') return;
        const periodo = `${MESES_L[mes - 1]} ${datosAnio.anio}`;
        $('#vt_modal_titulo').text(`${e.nombre} · ${periodo}`);
        $('#vt_modal_sub').text(`${e.permiso} · ${e.rfc || ''}`);

        let html;
        if (c.estado === 'falta') {
            html = `<div class="text-center py-4">
                <i class="fa-solid fa-file-circle-xmark fa-3x text-danger mb-3"></i>
                <h5>No se ha cargado el volumétrico de ${esc(periodo)}</h5>
                <p class="text-muted">Súbelo desde la pestaña de carga; el mes y la estación se detectan solos.</p>
                <button type="button" class="btn btn-primary" id="vt_ir_cargar"><i class="fa-solid fa-file-arrow-up"></i> Ir a cargar archivos</button>
            </div>`;
        } else {
            const filas = c.productos.map(pr => {
                const precio = pr.ent.volumen ? pr.ent.importe / pr.ent.volumen : null;
                return `<tr><td>${esc(pr.nombre)}</td><td class="vol-num">${crudo(pr.ent.volumen)}</td><td class="vol-num">${pr.ent.total}</td>
                    <td class="vol-num">${crudo(pr.ent.importe)}</td><td class="vol-num">${crudo(precio)}</td></tr>`;
            }).join('');
            const origen = c.archivo ? `<span class="small text-muted">${esc(c.archivo)}</span>` : '';
            const dato = (k, v) => `<div class="col-6 col-md-3 vol-dato"><small>${k}</small><span>${v}</span></div>`;
            const fechaArchivo = (/_(\d{4}-\d{2}-\d{2})_/.exec(c.archivo || '') || [])[1] || periodo;
            const malos = c.productos.filter(p => p.invalida).map(p => esc(p.nombre));
            const aviso = malos.length ? `<div class="alert alert-danger py-2"><i class="fa-solid fa-triangle-exclamation"></i> Existencia final inválida en <b>${malos.join(', ')}</b>: el XML trae un número imposible. Hay que pedir el archivo corregido y subirlo.</div>` : '';
            html = `<div class="mb-3">${origen}</div>${aviso}
                <div class="row g-3 mb-3">
                    ${dato('Periodo', esc(fechaArchivo))}
                    ${dato('Estado', c.estado === 'error' ? '<span class="badge bg-danger">Con error</span>' : '<span class="badge bg-success">Cargado</span>')}
                    ${dato('Generado el', esc(c.generado))}
                    ${dato('Versiones', c.versiones > 1 ? `${c.versiones} <span class="text-muted small">(vigente: la más reciente)</span>` : '1')}
                </div>
                <h6>COMPRAS / RECEPCIONES</h6>
                <div id="vt_compras" class="mb-3"><span class="spinner-border spinner-border-sm"></span> Cargando compras…</div>
                <h6>VENTAS (resumen)</h6>
                <div class="table-responsive"><table class="table table-sm table-bordered mb-2">
                    <thead class="table-light"><tr><th>Combustible</th><th class="vol-num">Litros vendidos</th><th class="vol-num"># Operaciones</th><th class="vol-num">Importe total ($)</th><th class="vol-num">Precio prom. venta ($/L)</th></tr></thead>
                    <tbody>${filas}</tbody>
                </table></div>
                <div class="d-flex gap-2 mt-3">
                    <a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="${esc(routeUrl('volumetricos.descargar', { id: c.id }))}"><i class="fa-solid fa-download"></i> Descargar XML</a>
                    <span class="small text-muted align-self-center">${c.conOriginal ? 'Archivo original' : 'Sin archivo original: se genera con los datos guardados. Vuelve a subir el mismo XML para conservarlo.'}</span>
                </div>`;
        }
        $('#vt_modal_cuerpo').html(html);
        mostrarModal();
        if (c.id) cargarCompras(c.id);
    }

    // El Excel redondea a centavos y luego a enteros; en otro orden puede variar 1 peso.
    const importe = m => Math.round(Math.round(m.precio_compra * m.volumen * 100) / 100);

    // Se muestra como el Excel del reporte: "Precio" es PrecioCompra (total del
    // CFDI) e "Importe" = Precio × Litros. Así lo pidió el usuario; no son $/L ni $ reales.
    async function cargarCompras(id) {
        const $destino = $('#vt_compras'); // si abren otro mes, este elemento ya no está en la página
        try {
            const resp = await fetch(routeUrl('volumetricos.compras', { id }), { headers: { Accept: 'application/json' } });
            const compras = await resp.json();
            if (!resp.ok) throw new Error(compras.error || 'No se pudo consultar.');
            if (!compras.length) { $destino.html('<span class="text-muted">Sin compras en el mes.</span>'); return; }
            const filas = compras.map(m => `<tr><td>${esc(m.fecha)}</td><td>${esc(m.combustible)}</td><td>${esc(m.proveedor)}</td><td>${esc(m.rfc)}</td><td>${esc(m.cfdi)}</td>
                <td class="vol-num">${crudo(m.precio_compra)}</td><td class="vol-num">${crudo(m.volumen)}</td><td class="vol-num">${importe(m)}</td></tr>`);
            $destino.html(`<div class="table-responsive"><table class="table table-sm table-bordered small text-nowrap mb-0">
                <thead class="table-light"><tr><th>Fecha</th><th>Combustible</th><th>Proveedor</th><th>RFC Proveedor</th><th>CFDI</th><th class="vol-num">Precio ($/L)</th><th class="vol-num">Litros</th><th class="vol-num">Importe ($)</th></tr></thead>
                <tbody>${filas.join('')}</tbody></table></div>`);
        } catch (e) {
            $destino.html(`<span class="text-danger">No se pudieron cargar las compras: ${esc(e.message)}</span>`);
        }
    }

    function mostrarModal() {
        const el = document.getElementById('vt_modal');
        if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).show();
        else $(el).modal('show');
    }
    function cerrarModal() {
        const el = document.getElementById('vt_modal');
        if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).hide();
        else $(el).modal('hide');
    }

    async function cargarAnio() {
        const anio = +$('#vt_anio').val();
        try {
            const datos = await obtenerAnio(anio);
            if (anio !== +$('#vt_anio').val()) return; // cambiaron de año mientras respondía
            datosAnio = datos;
            pintar();
        } catch (e) {
            toastr.error('No se pudo cargar el tablero: ' + esc(e.message));
        }
    }

    $(function () {
        if (!$('#vt_grid').length) return;

        for (let a = ANIO_MAX; a >= ANIO_MIN; a--) $('#vt_anio').append(`<option value="${a}">${a}</option>`);
        $('#vt_anio').val(ANIO_MAX);

        const porRfc = {};
        for (const e of ESTACIONES) if (e.rfc) porRfc[e.rfc] = (porRfc[e.rfc] || 0) + 1;
        Object.keys(porRfc).sort((a, b) => porRfc[b] - porRfc[a]).forEach(rfc => {
            $('#vt_rfc').append(`<option value="${esc(rfc)}">${esc(rfc)} (${porRfc[rfc]})</option>`);
        });

        $('#vt_anio').on('change', cargarAnio);
        $('#vt_rfc, #vt_filtro').on('change', () => datosAnio && pintar());
        $('#vt_buscar').on('input', () => datosAnio && pintar());
        $(document).on('volumetricos:guardado', cargarAnio);
        $('#vt_grid').on('click', '.vt-click', function () { abrirCelda(+$(this).data('codigo'), +$(this).data('mes')); });
        $(document).on('click', '#vt_ir_cargar', () => {
            cerrarModal();
            const link = document.getElementById('vol_tab_cargar_link');
            if (window.bootstrap && bootstrap.Tab) bootstrap.Tab.getOrCreateInstance(link).show();
            else $(link).tab('show');
        });

        cargarAnio();
    });
})();

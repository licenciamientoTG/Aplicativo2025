// Pestaña "Comparativo" de /income/control_dispatches: lanza el trabajo en el ApiER, muestra el avance
// y ofrece el Excel. Las acciones viven en Income::comparativo_iniciar / _estado / _descargar.
(function () {
    'use strict';

    var CADA_MS = 3000;
    var MAX_FALLAS = 5;
    var ESTADOS = ['Facturado en ambos', 'Solo en estación', 'Solo en corporativo', 'Sin facturar'];
    var CLAVE_JOB = 'comparativo_job_id';
    var seguimiento = 0; // se incrementa al cambiar de trabajo para ignorar respuestas viejas

    function $id(id) { return document.getElementById(id); }

    function escHtml(s) {
        return String(s === null || s === undefined ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function dinero(n) {
        return Number(n || 0).toLocaleString('es-MX', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function mensaje(texto, clase) {
        var el = $id('cmp_mensaje');
        el.className = clase || 'text-muted';
        el.textContent = texto;
    }

    function ocultarResultados() {
        ['cmp_descarga', 'cmp_resumen_caja', 'cmp_errores_caja'].forEach(function (id) { $id(id).hidden = true; });
    }

    function barra(hechas, total) {
        var pct = total > 0 ? Math.round(hechas * 100 / total) : 0;
        var el = $id('cmp_barra');
        el.style.width = pct + '%';
        el.setAttribute('aria-valuenow', String(pct));
        $id('cmp_avance').hidden = false;
    }

    function ocupado(si) {
        $id('cmp_generar').disabled = si;
    }

    function diasDelRango(desde, hasta) {
        return Math.round((new Date(hasta + 'T00:00:00') - new Date(desde + 'T00:00:00')) / 86400000) + 1;
    }

    function mostrarErrores(errores) {
        var caja = $id('cmp_errores_caja');
        if (!errores || !errores.length) { caja.hidden = true; return; }
        $id('cmp_errores').innerHTML = errores.map(function (e) {
            return '<li>' + escHtml(e.estacion || 'General') + ' (' + escHtml(e.codgas) + '): ' + escHtml(e.mensaje) + '</li>';
        }).join('');
        caja.hidden = false;
    }

    function mostrarResumen(resumen) {
        if (!resumen) { $id('cmp_resumen_caja').hidden = true; return; }
        $id('cmp_resumen').innerHTML = ESTADOS.map(function (estado) {
            var r = resumen[estado] || { despachos: 0, importe: 0 };
            return '<tr><td>' + escHtml(estado) + '</td><td class="text-end">' + Number(r.despachos).toLocaleString('es-MX') +
                '</td><td class="text-end">$' + dinero(r.importe) + '</td></tr>';
        }).join('');
        $id('cmp_resumen_caja').hidden = false;
    }

    function terminar(estado, jobId) {
        ocupado(false);
        try { sessionStorage.removeItem(CLAVE_JOB); } catch (e) { /* sin almacenamiento: no pasa nada */ }
        barra(estado.hechas || 0, estado.total || 0);
        mostrarErrores(estado.errores);
        if (estado.estado === 'listo') {
            var conAvisos = estado.errores && estado.errores.length;
            mensaje(conAvisos ? 'Listo, pero algunas estaciones fallaron (revisa el aviso). El Excel trae las demás.' : 'Listo.',
                conAvisos ? 'text-warning' : 'text-success');
            $id('cmp_descargar').href = '/income/comparativo_descargar?job_id=' + encodeURIComponent(jobId);
            $id('cmp_descarga').hidden = false;
            mostrarResumen(estado.resumen);
        } else if (estado.estado === 'interrumpido') {
            mensaje('El trabajo se interrumpió (por ejemplo, por un reinicio del servidor). Vuelve a generarlo.', 'text-danger');
        } else {
            mensaje('El trabajo terminó con error. Revisa el detalle e inténtalo de nuevo.', 'text-danger');
        }
    }

    function seguir(jobId, token, fallas) {
        fetch('/income/comparativo_estado?job_id=' + encodeURIComponent(jobId), { credentials: 'same-origin' })
            .then(function (r) {
                if (r.status === 404 || r.status === 400) { return null; } // el trabajo ya no existe (limpieza o id viejo)
                if (!r.ok) { throw new Error('HTTP ' + r.status); }
                return r.json();
            })
            .then(function (estado) {
                if (token !== seguimiento) { return; }
                if (estado === null) {
                    ocupado(false);
                    try { sessionStorage.removeItem(CLAVE_JOB); } catch (e) { /* ignorar */ }
                    mensaje('Ese trabajo ya no existe. Genera uno nuevo.', 'text-muted');
                    return;
                }
                if (estado.estado === 'listo' || estado.estado === 'error' || estado.estado === 'interrumpido') {
                    terminar(estado, jobId);
                    return;
                }
                barra(estado.hechas || 0, estado.total || 0);
                mensaje(estado.estado === 'en_cola' ? 'En cola…' :
                    (estado.etapa === 'excel' ? 'Armando el Excel (puede tardar unos minutos con rangos grandes)…' :
                        'Procesando estaciones: ' + (estado.hechas || 0) + ' de ' + (estado.total || '?') + '…'));
                setTimeout(function () { seguir(jobId, token, 0); }, CADA_MS);
            })
            .catch(function () {
                if (token !== seguimiento) { return; }
                if (fallas + 1 >= MAX_FALLAS) {
                    ocupado(false);
                    mensaje('Se perdió la comunicación con el servidor. El trabajo puede seguir corriendo: recarga la página en un momento.', 'text-danger');
                    return;
                }
                setTimeout(function () { seguir(jobId, token, fallas + 1); }, CADA_MS);
            });
    }

    function seguirTrabajo(jobId) {
        seguimiento += 1;
        try { sessionStorage.setItem(CLAVE_JOB, jobId); } catch (e) { /* sin almacenamiento: no pasa nada */ }
        ocupado(true);
        seguir(jobId, seguimiento, 0);
    }

    window.iniciarComparativo = function () {
        var desde = $id('cmp_from').value;
        var hasta = $id('cmp_until').value;
        if (!desde || !hasta || hasta < desde) {
            mensaje('Revisa las fechas: la final no puede ser anterior a la inicial.', 'text-danger');
            return;
        }
        if (diasDelRango(desde, hasta) > 92) {
            mensaje('El rango máximo es de 92 días.', 'text-danger');
            return;
        }
        ocultarResultados();
        $id('cmp_avance').hidden = true;
        mensaje('Enviando…');
        ocupado(true);
        var cuerpo = new URLSearchParams({
            from: desde, until: hasta, codgas: $id('cmp_codgas').value, modo: $id('cmp_modo').value
        });
        fetch('/income/comparativo_iniciar', { method: 'POST', body: cuerpo, credentials: 'same-origin' })
            .then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (datos) { return { status: r.status, datos: datos }; });
            })
            .then(function (r) {
                if (r.status === 202 && r.datos.job_id) {
                    barra(0, 0);
                    mensaje('En cola…');
                    seguirTrabajo(r.datos.job_id);
                } else if (r.status === 409) {
                    if (r.datos.job_id_activo) {
                        mensaje('Ya hay un trabajo en curso; te muestro su avance.', 'text-warning');
                        seguirTrabajo(r.datos.job_id_activo);
                    } else {
                        ocupado(false);
                        mensaje('Ya hay otro trabajo en curso. Espera a que termine e inténtalo de nuevo.', 'text-warning');
                    }
                } else {
                    ocupado(false);
                    mensaje(r.datos.error || r.datos.detail || 'No se pudo iniciar el trabajo (HTTP ' + r.status + ').', 'text-danger');
                }
            })
            .catch(function () {
                ocupado(false);
                mensaje('No se pudo comunicar con el servidor.', 'text-danger');
            });
    };

    function arrancar() {
        var boton = $id('cmp_generar');
        if (!boton) { return; }
        boton.addEventListener('click', window.iniciarComparativo);
        var previo = null;
        try { previo = sessionStorage.getItem(CLAVE_JOB); } catch (e) { /* ignorar */ }
        if (previo) {
            mensaje('Retomando el trabajo anterior…');
            seguirTrabajo(previo);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', arrancar);
    } else {
        arrancar();
    }
})();

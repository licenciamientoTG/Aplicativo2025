(function ($) {
  'use strict';
  $(function () {
    var $root = $('#urovoInventory');
    if (!$root.length) return;
    var stations = [], rows = [], currentTerminal = null, searchTimer, currentPage = 1, pageSize = 10, returnToSummary = false, dashboardLoading=false, stationReportLoading=false, pendingStationFocus=null, modalReturnFocus=null, supportsPopover='popover' in HTMLElement.prototype, dashboardSort={type:'station',key:'company',direction:1};
    var labels = { estacion: 'En estación', almacen: 'Stock (Corpo)', soporte_01: 'Soporte 01', soporte_02: 'Soporte 02', reparacion: 'En reparación', perdida: 'Extraviado', baja_definitiva: 'Baja definitiva' };
    var conditionLabels = { operativa: 'Operativa', dañada: 'Dañada', desconocida: 'Desconocida', extraviada: 'Extraviada' };
    var damageTypes = [['pantalla_quebrada','Pantalla quebrada'],['pantalla_negra','Pantalla Negra'],['carcasa_exterior','Carcasa Exterior'],['puerto_carga_punta','Puerto de Carga (Punta)'],['usb_danado','USB dañado'],['falta_bateria','Falta batería'],['touch','Touch'],['modo_seguro','Modo Seguro'],['impresora','Impresora'],['tapa_impresora','Tapa de impresora'],['boton_encendido','Botón de encendido'],['tapa_bateria','Tapa de batería'],['lector_tarjetas','Lector de Tarjetas'],['otro','Otro']];
    function showModal(id) { var el=document.getElementById(id); if(!hasOpenModal())modalReturnFocus=document.activeElement; if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).show(); else $('#' + id).modal('show'); }
    function hideModal(id) { var el=document.getElementById(id); if (window.bootstrap && bootstrap.Modal) bootstrap.Modal.getOrCreateInstance(el).hide(); else $('#' + id).modal('hide'); }
    function esc(value) { return $('<div>').text(value == null ? '' : String(value)).html(); }
    function escAttr(value) { return String(value == null ? '' : value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function val(obj, keys) { for (var i = 0; i < keys.length; i++) if (obj && obj[keys[i]] != null) return obj[keys[i]]; return ''; }
    function conditionText(value) { return conditionLabels[value] || value || '—'; }
    function conditionClass(value) { return ({ operativa:'is-operativa', dañada:'is-dañada', desconocida:'is-desconocida', extraviada:'is-extraviada' })[value] || 'is-desconocida'; }
    function terminalType(value) { var type=String(value || 'urovo').toLowerCase(); return type==='verifone'||type==='bankaool'?type:'urovo'; }
    function terminalLabel(type) { return ({urovo:'Urovo',verifone:'Verifone',bankaool:'Bankaool'})[type]||'Urovo'; }
    function terminalBadge(value) { var type=terminalType(value); return '<span class="terminal-type-badge is-'+type+'">'+esc(terminalLabel(type).toUpperCase())+'</span>'; }
    function damageListHtml(name, selected) { selected = Array.isArray(selected) ? selected : []; var other=selected.filter(function(v){return typeof v==='string'&&v.indexOf('otro:')===0;})[0]||'', checked=selected.indexOf('otro')>=0||!!other, description=other?other.slice(5).trim():''; return '<fieldset class="urovo-damage-list" hidden><legend>Daños detectados</legend><div>' + damageTypes.map(function (d) { return '<label><input type="checkbox" data-damage-type="' + escAttr(d[0]) + '" name="' + escAttr(name) + '"' + ((d[0]==='otro'?checked:selected.indexOf(d[0])>=0) ? ' checked' : '') + '> ' + esc(d[1]) + '</label>'; }).join('') + '</div><label class="urovo-damage-other"'+(checked?'':' hidden')+'><span>Describe el otro daño</span><input type="text" class="form-control form-control-sm" data-damage-other maxlength="500" value="'+escAttr(description)+'" placeholder="Escribe el daño" aria-label="Describe el otro daño"></label></fieldset>'; }
    function selectedDamages($scope) { var types=$scope.find('[data-damage-type]:checked').map(function () { return $(this).attr('data-damage-type'); }).get(), $other=$scope.find('[data-damage-type="otro"]:checked'); if($other.length){var text=String($scope.find('[data-damage-other]').val()||'').trim();if(text)types[types.indexOf('otro')]='otro: '+text;} return types; }
    function hasIncompleteOther($scope) { return $scope.find('[data-damage-type="otro"]:checked').length>0&&!String($scope.find('[data-damage-other]').val()||'').trim(); }
    function toggleDamage($select) { $select.closest('td, .urovo-condition-edit, .urovo-move-form').find('.urovo-damage-list').prop('hidden', $select.val() !== 'dañada'); }
    function toggleNoSerial($checkbox) { var $row=$checkbox.closest('tr'), enabled=$checkbox.is(':checked'), $serial=$row.find('[data-field="serial"]'); $row.toggleClass('is-no-serial',enabled); $serial.prop('disabled',enabled).prop('required',!enabled).val(enabled?'':$serial.val()).prop('hidden',enabled); $row.find('.urovo-no-serial-label').prop('hidden',!enabled); }
    function mojoLink(value) { var number = String(value || '').replace(/\D/g, ''); return number ? '<a href="https://totalgas.mojohelpdesk.com/mc/tickets/' + escAttr(number) + '" target="_blank" rel="noopener noreferrer">Abrir ticket Mojo #' + esc(number) + '</a>' : '—'; }
    function damageValues(row) { var v = val(row,['damage_types','damage_types_json']); if (typeof v === 'string') { try { v = JSON.parse(v); } catch (_) { v = []; } } return Array.isArray(v) ? v : []; }
    function damageNames(values) { return (values || []).map(function (key) { if(typeof key==='string'&&key.indexOf('otro:')===0)return 'Otro: '+key.slice(5).trim(); for (var i=0;i<damageTypes.length;i++) if (damageTypes[i][0]===key) return damageTypes[i][1]; return key; }).join(', '); }
    function damageDetails(values) { var names=damageNames(values); return names ? '<small class="urovo-damage-summary">Daños: '+esc(names)+'</small>' : ''; }
    function hasOpenModal() { return $('.modal.show').length > 0; }
    function stopToastTimer($toast) { var timer=$toast.data('toastTimer'); if(timer)window.clearTimeout(timer); $toast.removeData('toastTimer'); }
    function scheduleToastDismiss($toast) {
      var remaining=3000, started=Date.now();
      function startTimer() { if(!$toast[0].isConnected)return; started=Date.now(); $toast.data('toastTimer',window.setTimeout(function(){ if($toast[0].contains(document.activeElement)){remaining=0;return;} removeToast($toast,false); },remaining)); }
      function pauseTimer() { var timer=$toast.data('toastTimer'); if(timer){window.clearTimeout(timer);$toast.removeData('toastTimer');remaining=Math.max(0,remaining-(Date.now()-started));} }
      $toast.on('focusin',pauseTimer).on('focusout',function(){window.setTimeout(function(){if(!$toast[0].contains(document.activeElement)){if(remaining<=0)removeToast($toast,false);else startTimer();}},0);});
      startTimer();
    }
    function removeToast($toast,manual) {
      if(!$toast.length)return;
      var wasFocused=$toast[0].contains(document.activeElement), returnFocus=$toast.data('returnFocus'), $region=$toast.parent();
      stopToastTimer($toast); $toast.remove();
      if(!$region.find('.urovo-toast').length){var region=$region[0];if(supportsPopover&&typeof region.hidePopover==='function'&&region.matches(':popover-open'))region.hidePopover();$region.prop('hidden',true);}
      if(manual&&wasFocused&&returnFocus&&document.contains(returnFocus))$(returnFocus).trigger('focus');
    }
    function toast(text,type) {
      var item={text:String(text||''),type:type||'success'}, $modal=$('.modal.show').last();
      if(!item.text)return;
      var $region=$modal.length?$modal.find('.urovo-modal-toast-region').first():$('#urovoToastRegion'), region=$region[0];
      if(!$region.length){$region=$('#urovoToastRegion');region=$region[0];}
      var hadFocus=$region.find('.urovo-toast').toArray().some(function(el){return el.contains(document.activeElement);});
      $region.find('.urovo-toast').each(function(){stopToastTimer($(this));}); $region.empty().prop('hidden',false);
      if(!$modal.length&&supportsPopover&&typeof region.showPopover==='function'&&!region.matches(':popover-open'))region.showPopover();
      var $toast=$('<article class="urovo-toast" role="status"></article>').addClass(item.type==='error'?'is-error':(item.type==='warning'?'is-warning':'is-success'));
      var $text=$('<p class="urovo-toast-text"></p>').text(item.text), $close=$('<button type="button" class="urovo-toast-close" aria-label="Cerrar notificación">&times;</button>');
      $toast.append($text,$close).data('returnFocus',$modal.length?(modalReturnFocus||document.activeElement):(modalReturnFocus||(document.activeElement!==document.body?document.activeElement:null)));
      $region.append($toast); scheduleToastDismiss($toast);
      if(hadFocus)$close.trigger('focus');
      if(typeof $text[0].ariaNotify==='function'){try{$text[0].ariaNotify(item.text);}catch(_) {}}
    }
    $(document).on('click','.urovo-toast-close',function(){removeToast($(this).closest('.urovo-toast'),true);});
    $(document).on('hidden.bs.modal','#urovoBatchModal,#urovoDetailModal,#urovoSummaryModal',function(){
      $(this).find('.urovo-modal-toast-region .urovo-toast').each(function(){stopToastTimer($(this));});
      $(this).find('.urovo-modal-toast-region').empty().prop('hidden',true); modalReturnFocus=null;
    });
    function message(text,type) { toast(text,type); }
    function request(url, method, data) { if (data) data.csrf_token = $root.attr('data-csrf') || ''; return $.ajax({ url: url, method: method, contentType: 'application/json', dataType: 'json', data: data ? JSON.stringify(data) : undefined, headers: { 'X-CSRF-Token': $root.attr('data-csrf') || '' } }); }
    function selectedStation() { return $('#urovoStation').val() || ''; }
    function fillStations() { var options = '<option value="">Selecciona estación…</option>'; stations.forEach(function (s) { options += '<option value="' + escAttr(s.Codigo) + '">' + esc(s.Nombre) + '</option>'; }); $('#urovoBatchStation,#urovoMoveStation').html(options); var top = '<option value="">Todas las ubicaciones</option>'; stations.forEach(function (s) { top += '<option value="' + escAttr(s.Codigo) + '">' + esc(s.Nombre) + '</option>'; }); $('#urovoStation').html(top); }
    function locationText(row) { var type = val(row, ['ubicacion_tipo','location_type','LocationType', 'status', 'Status']); var name = val(row, ['estacion_nombre','station_name', 'NombreEstacion', 'station', 'proveedor','provider', 'location_name']); return (labels[type] || type || 'Sin ubicación') + (name ? ' · ' + name : ''); }
    function historyLocation(e, side) { var type=val(e,['ubicacion_'+side+'_tipo']); var station=val(e,[side+'_estacion_nombre','estacion_'+side+'_nombre',side+'_estacion_codigo','estacion_'+side+'_codigo']); var provider=val(e,['proveedor_'+side+'_nombre','proveedor_'+side]); var place=type==='estacion'?station:(type==='reparacion'?provider:''); return (labels[type]||type||'Sin ubicación')+(place?' · '+place:''); }
    function historyReason(raw) {
      if (!raw) return '';
      var text = String(raw), prefix = '', obj = null, start = text.indexOf('{');
      if (start >= 0) {
        prefix = text.slice(0, start).replace(/[;:\s]+$/, '').trim();
        try { obj = JSON.parse(text.slice(start)); } catch (_) { obj = null; }
      } else {
        try { obj = JSON.parse(text); } catch (_) { obj = null; }
      }
      if (!obj || typeof obj !== 'object' || Array.isArray(obj)) return text;
      var names = { modelo:'Modelo', ip:'IP', mac:'MAC', imei:'IMEI', condition:'Condición', condicion:'Condición', fecha_compra:'Fecha de compra', fin_garantia:'Fin de garantía', accesorios:'Accesorios', notas:'Notas', damage_types:'Daños', damage_types_json:'Daños', mojo_ticket_number:'Ticket Mojo', 'Tipos de daño':'Daños', 'Ticket Mojo':'Ticket Mojo' };
      function damageText(value) {
        if (Array.isArray(value)) return damageNames(value);
        var str = String(value || '');
        try { var parsed = JSON.parse(str); if (Array.isArray(parsed)) return damageNames(parsed); } catch (_) {}
        return str || '—';
      }
      var details = Object.keys(obj).map(function (key) {
        var value = obj[key], isDamage = key.toLowerCase().indexOf('daño') >= 0 || key === 'damage_types' || key === 'damage_types_json';
        if (value && typeof value === 'object' && ('anterior' in value || 'nuevo' in value || 'old' in value || 'new' in value || 'from' in value || 'to' in value)) {
          var oldValue = value.anterior != null ? value.anterior : (value.old != null ? value.old : value.from);
          var newValue = value.nuevo != null ? value.nuevo : (value.new != null ? value.new : value.to);
          return (names[key] || key) + ': ' + (isDamage ? damageText(oldValue) : String(oldValue || '—')) + ' → ' + (isDamage ? damageText(newValue) : String(newValue || '—'));
        }
        return (names[key] || key) + ': ' + (isDamage ? damageText(value) : String(value));
      }).join('; ');
      return (prefix ? prefix + ': ' : '') + details;
    }
    function historyItem(e) { var rawType=val(e,['tipo_evento','event','action','movement','tipo'])||'movimiento'; var names={alta:'Alta',baja:'Baja',traslado:'Traslado',ajuste:'Ajuste',movimiento:'Movimiento'}; var from=historyLocation(e,'origen'), to=historyLocation(e,'destino'); var route=(from||to)?'<p>'+esc(from)+' → '+esc(to)+'</p>':''; return '<article class="urovo-event"><i></i><div><strong>'+esc(names[rawType]||rawType)+'</strong>'+route+'<p>'+esc(historyReason(val(e,['motivo','reason','cambios','descripcion','description'])||''))+'</p><small>'+esc(val(e,['fecha_evento','effective_date','fecha','created_at'])||'')+' · '+esc(val(e,['actor_nombre','actor','user','usuario'])||'Usuario no informado')+'</small></div></article>'; }
    function renderRows() {
      var total=rows.length, pages=Math.max(1,Math.ceil(total/pageSize));
      currentPage=Math.min(Math.max(1,currentPage),pages);
      var start=(currentPage-1)*pageSize, shown=rows.slice(start,start+pageSize);
      $('#urovoPageLabel').text(total ? 'Página '+currentPage+' de '+pages+' · '+total+' terminales' : 'Sin terminales');
      $('#urovoPagePrev').prop('disabled',currentPage<=1);
      $('#urovoPageNext').prop('disabled',currentPage>=pages);
      if (!shown.length) {
        $('#urovoRows').html('<tr><td colspan="6" class="urovo-empty">No hay terminales que coincidan con estos filtros.</td></tr>');
        return;
      }
      $('#urovoRows').html(shown.map(function(r){
        var id=val(r,['id','Id','terminal_id']), serial=val(r,['numero_serie','serial','Serie','serial_number']), model=val(r,['modelo','model','Modelo']);
        var status=val(r,['ubicacion_tipo','location_type','LocationType','status']), damages=damageValues(r), ticket=val(r,['mojo_ticket_number']);
        var condition=val(r,['condicion','condition','Condicion']);
        var movement=val(r,['last_movement','actualizado_en','moved_at','updated_at','FechaMovimiento'])||'—';
        return '<tr>'+
          '<td data-label="Serie / modelo"><strong>'+esc(serial||'Sin serie')+'</strong><small>'+esc(model||'Modelo no indicado')+'</small></td>'+
          '<td data-label="Tipo">'+terminalBadge(r.tipo_terminal)+'</td>'+
          '<td data-label="Ubicación"><span class="urovo-status '+(status==='reparacion'?'is-repair':'')+'">'+esc(locationText(r))+'</span></td>'+
          '<td data-label="Condición"><span class="urovo-condition '+conditionClass(condition)+'">'+esc(conditionText(condition))+'</span>'+damageDetails(damages)+(ticket?'<small class="urovo-ticket-summary">Ticket Mojo: '+mojoLink(ticket)+'</small>':'')+'</td>'+
          '<td data-label="Último movimiento">'+esc(movement)+'</td>'+
          '<td data-label="Acción"><button type="button" class="btn btn-sm btn-outline-primary js-urovo-detail" data-id="'+escAttr(id)+'" aria-label="Ver detalle de '+escAttr(serial||'terminal sin número de serie')+'">Ver detalle</button></td>'+
        '</tr>';
      }).join(''));
    }

    function renderSummaryDetail(detail) {
      var terminals = detail.terminals || [];
      var serialCount=terminals.filter(function(t){return !!t.numero_serie;}).length, noSerialCount=terminals.length-serialCount;
      var html = '<p class="urovo-summary-total">Con serie: <strong>' + esc(serialCount) + '</strong> · Sin serie: <strong>' + esc(noSerialCount) + '</strong> · Total: <strong>' + esc(terminals.length) + '</strong></p>';
      html += terminals.length ? '<div class="urovo-summary-scroll" tabindex="0" role="region" aria-label="Terminales registradas en esta estación"><table class="table urovo-summary-table"><caption class="sr-only">Terminales, condición y último movimiento de esta estación</caption><thead><tr><th scope="col">Serie / modelo</th><th scope="col">Tipo</th><th scope="col">Condición</th><th scope="col">Último movimiento</th><th scope="col">Acción</th></tr></thead><tbody>' + terminals.map(function (t) {
        var row = $.extend({}, t, { id:t.id, numero_serie:t.numero_serie, modelo:t.modelo, condicion:t.condicion, ubicacion_tipo:'estacion', estacion_nombre:detail.station && detail.station.station_name, last_movement:t.last_movement });
        return '<tr><td data-label="Serie / modelo"><strong>' + esc(t.numero_serie || 'Sin serie') + '</strong><small>' + esc(t.modelo || 'Modelo no indicado') + '</small></td><td data-label="Tipo">' + terminalBadge(t.tipo_terminal) + '</td><td data-label="Condición">' + esc(conditionText(t.condicion)) + '</td><td data-label="Último movimiento">' + esc(t.last_movement || '—') + '</td><td data-label="Acción"><button type="button" class="btn btn-sm btn-outline-primary js-summary-history" data-id="' + escAttr(t.id) + '" data-row="' + escAttr(JSON.stringify(row)) + '">Ver historial</button></td></tr>';
      }).join('') + '</tbody></table></div>' : '<p class="urovo-empty">No hay terminales registradas en esta estación.</p>';
      return html;
    }
    function loadSummary() {
      var $list = $('#urovoSummaryRows');
      $list.html('<p class="urovo-empty">Cargando resumen…</p>');
      request('/inventario-urovo/summary/', 'GET').done(function (data) {
        if (!data || data.success !== true || !Array.isArray(data.rows)) { $list.empty(); toast('No fue posible cargar el resumen.','error'); return; }
        if (!data.rows.length) { $list.html('<p class="urovo-empty">No hay estaciones para mostrar.</p>'); return; }
        var grandTotal = data.rows.reduce(function (sum, r) { return sum + (Number(r.total_count) || 0); }, 0);
        var conditions = ['operativa', 'dañada', 'desconocida', 'extraviada'];
        var conditionNames = { operativa:'Operativa', dañada:'Dañada', desconocida:'Desconocida', extraviada:'Extraviada' };
        var grandConditions = conditions.map(function (condition) {
          var total = data.rows.reduce(function (sum, r) { return sum + (Number((r.conditions || {})[condition]) || 0); }, 0);
          return '<article class="urovo-summary-condition-card is-' + escAttr(condition) + '"><span>' + esc(conditionNames[condition]) + '</span><strong>' + esc(total) + '</strong></article>';
        }).join('');
        $list.html('<section class="urovo-summary-overview" aria-label="Total de terminales en estaciones"><div class="urovo-summary-grand-total"><span>Total de terminales en estaciones</span><strong>' + esc(grandTotal) + '</strong></div><div class="urovo-summary-condition-grid" aria-label="Total por condición">' + grandConditions + '</div></section>' + data.rows.map(function (r, index) {
          var id = 'urovoSummaryDetail' + index;
          var breakdown = conditions.map(function (condition) { var counts = r.conditions || {}; return '<span class="urovo-condition-count is-' + escAttr(condition) + '"><span>' + esc(conditionNames[condition]) + '</span><strong>' + esc(counts[condition] == null ? 0 : counts[condition]) + '</strong></span>'; }).join('');
          return '<section class="urovo-summary-station"><div class="urovo-summary-station-head"><button type="button" class="urovo-summary-toggle" data-station="' + escAttr(r.station_id) + '" aria-controls="' + id + '" aria-expanded="false"><i class="fas fa-chevron-right" aria-hidden="true"></i><span>' + esc(r.station_name || 'Estación sin nombre') + '</span></button><div class="urovo-summary-counts"><span class="urovo-summary-total-count">Total <strong>' + esc(r.total_count) + '</strong></span><div class="urovo-summary-condition-counts" aria-label="Conteo por condición">' + breakdown + '</div></div></div><div class="urovo-summary-detail" id="' + id + '" hidden></div></section>';
        }).join(''));
      }).fail(function () { $list.empty(); toast('No se pudo cargar el resumen. Cierra y vuelve a abrir para intentar de nuevo.','error'); });
    }
    $('#urovoSummaryOpen').on('click', function () { showModal('urovoSummaryModal'); loadSummary(); });
    $('#dashboardTab').on('shown.bs.tab',function(){ $('#inventoryPanel,#stationReportPanel,#movementsPanel').prop('hidden',true).attr('tabindex','-1'); $('#dashboardPanel').prop('hidden',false).attr('tabindex','0'); loadDashboard(); });
    $('#inventoryTab').on('shown.bs.tab',function(){ $('#dashboardPanel,#stationReportPanel,#movementsPanel').prop('hidden',true).attr('tabindex','-1'); $('#inventoryPanel').prop('hidden',false).attr('tabindex','0'); });
    $('#stationReportTab').on('shown.bs.tab',function(){ $('#inventoryPanel,#dashboardPanel,#movementsPanel').prop('hidden',true).attr('tabindex','-1'); $('#stationReportPanel').prop('hidden',false).attr('tabindex','0'); loadStationReport(pendingStationFocus); });
    var movementsPage=1,movementsPageSize=25,movementsLoading=false;
    $('#movementsTab').on('shown.bs.tab',function(){ $('#inventoryPanel,#dashboardPanel,#stationReportPanel').prop('hidden',true).attr('tabindex','-1'); $('#movementsPanel').prop('hidden',false).attr('tabindex','0'); loadMovements(); });
    $('#urovoMovementsRefresh').on('click',function(){movementsPage=1;loadMovements();});
    $('#urovoMovementsPrev').on('click',function(){if(!movementsLoading&&movementsPage>1){movementsPage--;loadMovements();}});
    $('#urovoMovementsNext').on('click',function(){if(!movementsLoading){movementsPage++;loadMovements();}});
    $('#urovoDashboardRows').on('click','.urovo-dashboard-station-link',function(){var stationId=String($(this).data('station-id'));pendingStationFocus=stationId;$('#urovoStationReportStation').val(stationId);if($('#stationReportTab').hasClass('active')){loadStationReport(stationId);}else if(window.bootstrap&&bootstrap.Tab){bootstrap.Tab.getOrCreateInstance(document.getElementById('stationReportTab')).show();}else{$('#stationReportTab').tab('show');}});
    $('#urovoDashboardRows').closest('table').on('click keydown','.js-dashboard-sort',function(event){if(event.type==='keydown'&&event.key!=='Enter'&&event.key!==' ')return;if(event.type==='keydown')event.preventDefault();var header=$(this),type=header.data('type'),key=header.data('key');dashboardSort.direction=dashboardSort.type===type&&dashboardSort.key===key?-dashboardSort.direction:1;dashboardSort.type=type;dashboardSort.key=key;header.closest('table').find('.js-dashboard-sort').attr('aria-sort','none');header.attr('aria-sort',dashboardSort.direction===1?'ascending':'descending');if(window.urovoDashboardData)renderDashboard(window.urovoDashboardData);});
    $('#urovoDashboardRefresh').on('click',loadDashboard); $('#urovoDashboardType').on('change',applyDashboardTypeFilter); $('#urovoDashboardMojoToggle').on('click',function(){var expanded=$(this).attr('aria-expanded')==='true';$(this).attr('aria-expanded',String(!expanded)).text(expanded?'Mostrar Mojo Abierto':'Ocultar Mojo Abierto');$('.urovo-dashboard-mojo-column').prop('hidden',expanded);$('.urovo-dashboard-table thead [scope="colgroup"]').attr('colspan',expanded?3:4);}); $('#urovoDashboardExport').on('click',function(){window.location.href='/inventario-urovo/dashboard/export/?'+$.param({terminal_type:$('#urovoDashboardType').val()||'all'});}); applyDashboardTypeFilter();
    function stationReportMessage(message){$('#urovoStationReportTable').children('tbody').remove().end().append('<tbody><tr><td colspan="6" class="urovo-empty">'+esc(message)+'</td></tr></tbody>');}
    function renderStationReport(reportRows,focusStationId){if(!reportRows.length){stationReportMessage('No hay terminales ubicadas en estaciones para este filtro.');return;}var groups=[];reportRows.forEach(function(row){var stationId=String(row.station_id||''),group=groups[groups.length-1];if(!group||group.station_id!==stationId){group={station_id:stationId,station_name:row.station_name||'Estación sin nombre',station_company:row.station_company||'—',rows:[]};groups.push(group);}group.rows.push(row);});var markup=groups.map(function(group){return '<tbody class="urovo-station-report-group">'+group.rows.map(function(row,index){var type=terminalType(row.tipo_terminal),serial=String(row.numero_serie||'').trim()||'Desconocido',hasOpen=Number(row.tiene_tickets_abiertos)===1,ticketId=String(row.open_ticket_mojo_id||'').replace(/\D/g,''),companyCell=index===0?'<th scope="rowgroup" rowspan="'+group.rows.length+'" class="urovo-station-report-company">'+esc(group.station_company)+'</th>':'',stationCell=index===0?'<th scope="rowgroup" rowspan="'+group.rows.length+'" class="urovo-station-report-station" data-station-id="'+escAttr(group.station_id)+'" tabindex="-1">'+esc(group.station_name)+'</th>':'';var openCell=hasOpen&&ticketId?'<a class="urovo-open-ticket-link" target="_blank" rel="noopener noreferrer" href="https://totalgas.mojohelpdesk.com/mc/tickets/'+escAttr(ticketId)+'" aria-label="Abrir ticket Mojo #'+escAttr(ticketId)+' de '+escAttr(terminalLabel(type))+' en '+escAttr(group.station_name)+'"><span class="urovo-open-ticket-flag is-open">Sí</span></a>':'<span class="urovo-open-ticket-flag '+(hasOpen?'is-open':'is-clear')+'">'+(hasOpen?'Sí':'No')+'</span>';return '<tr>'+companyCell+stationCell+'<td>'+esc(terminalLabel(type))+'</td><td>'+esc(serial)+'</td><td>'+esc(conditionText(row.condicion))+'</td><td>'+openCell+'</td></tr>';}).join('')+'</tbody>';}).join('');$('#urovoStationReportTable').children('tbody').remove().end().append(markup);if(focusStationId){var target=$('#urovoStationReportTable [data-station-id="'+escAttr(focusStationId)+'"]');if(target.length){target[0].focus({preventScroll:true});target[0].scrollIntoView({behavior:'smooth',block:'center'});}pendingStationFocus=null;}}
    function loadStationReport(focusStationId){if(stationReportLoading)return;stationReportLoading=true;stationReportMessage('Cargando reporte…');var query=$.param({station_id:$('#urovoStationReportStation').val()||''});request('/inventario-urovo/station-report/?'+query,'GET').done(function(data){if(!data||data.success!==true){stationReportMessage('No se pudo cargar el reporte.');toast('No fue posible cargar el reporte por estación.','error');return;}renderStationReport(data.rows||[],focusStationId);}).fail(function(){stationReportMessage('No se pudo cargar el reporte.');toast('Error al consultar el reporte por estación.','error');}).always(function(){stationReportLoading=false;});}
    $('#urovoStationReportStation').on('change',loadStationReport);$('#urovoStationReportRefresh').on('click',loadStationReport);$('#urovoStationReportExport').on('click',function(){window.location.href='/inventario-urovo/station-report/export/?'+$.param({station_id:$('#urovoStationReportStation').val()||''});});
    function movementLocation(type,station,provider){var place=type==='estacion'?station:(type==='reparacion'?provider:'');return (labels[type]||type||'Sin ubicación')+(place?' · '+place:'');}
    function movementEventLabel(type){return ({alta:'Alta',baja:'Baja definitiva',traslado:'Traslado',cambio_condicion:'Cambio de condición',reparacion:'Reparación',ajuste:'Ajuste de datos',movimiento:'Movimiento'})[type]||type||'Movimiento';}
    function movementReason(raw){var text=String(raw||'').trim();if(!text||text.toLowerCase()==='alta')return '';if(/^ajuste:\s*/i.test(text)){text=text.replace(/^ajuste:\s*/i,'').trim();if(isMovementChangePayload(text))return '';}
      var split=text.lastIndexOf(';');if(split>=0){var suffix=text.slice(split+1).trim();if(isMovementChangePayload(suffix))text=text.slice(0,split).trim();}
      return isMovementChangePayload(text)?'':text;
    }
    function isMovementChangePayload(text){try{var value=JSON.parse(text);if(!value||typeof value!=='object'||Array.isArray(value))return false;var keys=Object.keys(value);return keys.length>0&&keys.every(function(key){var change=value[key];return change&&typeof change==='object'&&!Array.isArray(change)&&('from'in change||'to'in change);});}catch(e){return false;}}
    function movementMessage(text){$('#urovoMovementsRows').html('<tr><td colspan="8" class="urovo-empty">'+esc(text)+'</td></tr>');}
    function renderMovements(data){var rows=data.rows||[],pagination=data.pagination||{},page=Number(pagination.page)||movementsPage,totalPages=Math.max(1,Number(pagination.total_pages)||1),total=Number(pagination.total)||0;movementsPage=page;$('#urovoMovementsRows').html(rows.length?rows.map(function(row){var condition=(row.condicion_anterior||row.condicion_nueva)?(conditionText(row.condicion_anterior)+' → '+conditionText(row.condicion_nueva)):'—',serial=String(row.numero_serie||'').trim()||'Sin serie',kind=movementEventLabel(row.tipo_evento),reason=movementReason(row.motivo),from=movementLocation(row.ubicacion_origen_tipo,row.origen_estacion_nombre,row.proveedor_origen),to=movementLocation(row.ubicacion_destino_tipo,row.destino_estacion_nombre,row.proveedor_destino);return '<tr><th scope="row" class="urovo-movements-terminal"><strong>'+esc(serial)+'</strong><small>'+esc(row.modelo||'Modelo no indicado')+' · '+esc(terminalLabel(terminalType(row.tipo_terminal)))+'</small></th><td>'+esc(row.fecha_evento||'—')+'</td><td>'+esc(kind)+'</td><td>'+esc(from)+'</td><td>'+esc(to)+'</td><td>'+esc(condition)+'</td><td class="urovo-movement-reason">'+(reason?esc(reason):'')+'</td><td>'+esc(row.actor_nombre||'Usuario no informado')+'</td></tr>';}).join(''):'<tr><td colspan="8" class="urovo-empty">No hay movimientos para mostrar.</td></tr>');$('#urovoMovementsCount').text(total?(total+' '+(total===1?'movimiento':'movimientos')):'Sin movimientos');$('#urovoMovementsPage').text('Página '+page+' de '+totalPages);$('#urovoMovementsPrev').prop('disabled',page<=1);$('#urovoMovementsNext').prop('disabled',page>=totalPages)}
    function loadMovements(){if(movementsLoading)return;movementsLoading=true;movementMessage('Cargando movimientos…');$('#urovoMovementsCount').text('Cargando movimientos…');$('#urovoMovementsPrev,#urovoMovementsNext').prop('disabled',true);request('/inventario-urovo/movements/?'+$.param({page:movementsPage,page_size:movementsPageSize}),'GET').done(function(data){if(!data||data.success!==true||!Array.isArray(data.rows)){movementMessage('No se pudo cargar el historial de movimientos.');$('#urovoMovementsCount').text('Error al cargar movimientos');$('#urovoMovementsPage').text('Página — de —');return;}renderMovements(data);}).fail(function(){movementMessage('No se pudo cargar el historial de movimientos. Actualiza para intentar de nuevo.');$('#urovoMovementsCount').text('Error al cargar movimientos');$('#urovoMovementsPage').text('Página — de —');}).always(function(){movementsLoading=false;});}
    $('#urovoSummaryRows').on('click', '.urovo-summary-toggle', function () {
      var $button = $(this), $detail = $('#' + $button.attr('aria-controls'));
      if ($button.attr('aria-expanded') === 'true') { $button.attr('aria-expanded', 'false'); $detail.prop('hidden', true); return; }
      $button.attr('aria-expanded', 'true'); $detail.prop('hidden', false);
      if ($detail.data('loaded') || $detail.data('loading')) return;
      $detail.data('loading', true).html('<p class="urovo-summary-note">Cargando detalle…</p>');
      request('/inventario-urovo/summary/' + encodeURIComponent($button.data('station')) + '/', 'GET').done(function (detail) {
        if (!detail || detail.success !== true) { $detail.empty(); toast('No fue posible cargar el detalle de esta estación.','error'); return; }
        $detail.html(renderSummaryDetail(detail)).data('loaded', true);
      }).fail(function () { $detail.empty(); toast('Error al consultar el detalle. Vuelve a cerrar y desplegar esta estación para reintentar.','error'); }).always(function () { $detail.data('loading', false); });
    });
    $('#urovoDetailModal').on('hidden.bs.modal',function(){if(returnToSummary){returnToSummary=false;showModal('urovoSummaryModal');}});
    $('#urovoSummaryRows').on('click', '.js-summary-history', function () { var row = {}, id=$(this).attr('data-id'); try { row = JSON.parse($(this).attr('data-row') || '{}'); } catch (_) {} returnToSummary=true; $('#urovoSummaryModal').one('hidden.bs.modal',function(){openDetail(id,row);}); hideModal('urovoSummaryModal'); });
    function load() {
      var stationId=selectedStation(); var params = $.param({ station_id: stationId, status: $('#urovoStatus').val(), condition: $('#urovoCondition').val(), terminal_type: $('#urovoType').val(), q: $('#urovoSearch').val() });
      request('/inventario-urovo/data/?' + params, 'GET').done(function (data) { if (!data || data.success !== true) { message('No fue posible cargar el inventario.', 'error'); return; } stations = data.stations || []; rows = data.rows || []; fillStations(); $('#urovoStation').val(stationId); renderRows(); $('#urovoResultCount').text(rows.length + (rows.length === 1 ? ' terminal' : ' terminales')); }).fail(function () { $('#urovoRows').html('<tr><td colspan="6" class="urovo-empty">No se pudo cargar el inventario. Actualiza para intentar de nuevo.</td></tr>'); message('Error al consultar el inventario.', 'error'); });
    }
    function renderDashboard(data) {
      window.urovoDashboardData=data;
      var entries=(data.rows||[]).slice().sort(function(a,b){var left,right;if(dashboardSort.type==='station'){left=String(a[dashboardSort.key==='company'?'station_company':'station_name']||'');right=String(b[dashboardSort.key==='company'?'station_company':'station_name']||'');return dashboardSort.direction*left.localeCompare(right,'es')||String(a.station_name||'').localeCompare(String(b.station_name||''),'es');}left=Number((a[dashboardSort.type]||{})[dashboardSort.key])||0;right=Number((b[dashboardSort.type]||{})[dashboardSort.key])||0;return dashboardSort.direction*(left-right)||String(a.station_company||'').localeCompare(String(b.station_company||''),'es')||String(a.station_name||'').localeCompare(String(b.station_name||''),'es');});
      var totals=data.totals||{}, types=['urovo','verifone','bankaool'];
      function cells(type,row){var item=row[type]||{},objective=Number(item.objetivo)||0,functioning=Number(item.funcionando)||0,difference=Number(item.diferencia)||0,low=objective>0&&functioning*2<=objective;return '<td class="text-right '+type+'-column">'+esc(objective)+'</td><td class="text-right '+type+'-column'+(low?' is-low':'')+'"><span>'+esc(functioning)+'</span>'+(low?'<small class="urovo-dashboard-risk"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> Bajo el mínimo</small>':'')+'</td><td class="text-right '+type+'-column '+(difference<0?'is-short':(difference>0?'is-surplus':''))+'">'+(difference>0?'+':'')+esc(difference)+'</td>';}
      function mojoLink(row,type){var count=Number(((row.mojo_abierto||{})[type]))||0,href='/operations/terminal_incident_report?'+$.param({station:row.station_id,type:type,status:'open'});return '<a class="urovo-dashboard-mojo-link" href="'+escAttr(href)+'" aria-label="Ver '+count+' tickets Mojo abiertos de '+terminalLabel(type)+' en '+escAttr(row.station_name)+'">'+esc(count)+'</a>';}
      var showMojo=$('#urovoDashboardMojoToggle').attr('aria-expanded')==='true';
      function mojoCell(row,type){return '<td class="text-center '+type+'-column urovo-dashboard-mojo-column urovo-dashboard-mojo-'+type+'"'+(showMojo?'':' hidden')+'>'+mojoLink(row,type)+'</td>';}
      $('#urovoDashboardRows').html(entries.length?entries.map(function(row){var typeCells=types.map(function(type){return cells(type,row)+mojoCell(row,type);}).join('');return '<tr><td class="urovo-dashboard-company">'+esc(row.station_company||'—')+'</td><th scope="row" class="urovo-dashboard-station"><button type="button" class="urovo-dashboard-station-link" data-station-id="'+escAttr(row.station_id)+'">'+esc(row.station_name)+'</button></th>'+typeCells+'</tr>';}).join(''):'<tr><td colspan="14" class="urovo-empty">No hay objetivos para mostrar.</td></tr>');
      function updateCards(label,data){var objective=Number(data.total_objetivo)||0,functioning=Number(data.total_funcionando)||0,damaged=Number(data.total_danadas_estacion)||0,stock=Number(data.total_stock)||0,support01=Number(data.total_soporte_01)||0,support02=Number(data.total_soporte_02)||0,repair=Number(data.total_reparacion)||0;
        $('#urovoDashboard'+label+'TotalMissing').text(Number(data.faltante_total)||0);
        $('#urovoDashboard'+label+'TotalBreakdown').text('Funcionando '+label+': '+functioning+' + Dañadas en estaciones: '+damaged+' + Stock '+label+': '+stock+' + Soporte 01: '+support01+' + Soporte 02: '+support02+' + Reparación '+label+': '+repair+' − Objetivo '+label+': '+objective);
      }
      types.forEach(function(type){updateCards(terminalLabel(type),totals[type]||{});});
      renderLocationSummary(data.location_summary||{});
      function totalCells(type,data){var objective=Number(data.total_objetivo)||0,functioning=Number(data.total_funcionando)||0,difference=functioning-objective;return '<td class="text-right '+type+'-column">'+esc(objective)+'</td><td class="text-right '+type+'-column">'+esc(functioning)+'</td><td class="text-right '+type+'-column '+(difference<0?'is-short':(difference>0?'is-surplus':''))+'">'+(difference>0?'+':'')+esc(difference)+'</td><td class="'+type+'-column urovo-dashboard-mojo-column urovo-dashboard-mojo-'+type+'"'+(showMojo?'':' hidden')+'></td>';}
      $('#urovoDashboardTotalsRow').html('<tr><td></td><th scope="row">Total</th>'+types.map(function(type){return totalCells(type,totals[type]||{});}).join('')+'</tr>');
      applyDashboardTypeFilter();
    }
    function renderLocationSummary(summary){
      var selected=$('#urovoDashboardType').val()||'all',types=selected==='all'?['urovo','verifone','bankaool']:[selected],total=function(location,condition){return types.reduce(function(sum,type){var item=(summary[type]||{})[location]||{};return sum+(condition?Number(item[condition])||0:Number(item)||0);},0);};
      var station=summaryTotals(summary,types,'estacion'),stock=summaryTotals(summary,types,'stock');
      $('#urovoDashStationTotal').text(station.total);$('#urovoDashStationBreakdown').text('Operativas: '+station.operativa+' · Dañadas: '+station.dañada);
      $('#urovoDashStockTotal').text(stock.total);$('#urovoDashStockBreakdown').text('Operativas: '+stock.operativa+' · Dañadas: '+stock.dañada);
      $('#urovoDashSupport01').text(total('soporte_01'));$('#urovoDashSupport02').text(total('soporte_02'));$('#urovoDashRepair').text(total('reparacion'));
      var values=[total('stock','dañada'),total('stock','operativa'),total('soporte_01'),total('soporte_02'),total('reparacion')],sum=values.reduce(function(a,b){return a+b;},0);
      $('#urovoStockDamaged').text(values[0]);$('#urovoStockOperational').text(values[1]);$('#urovoStockSupport01').text(values[2]);$('#urovoStockSupport02').text(values[3]);$('#urovoStockRepair').text(values[4]);$('#urovoStockTotal,#urovoStockGrandTotal').text(sum);
    }
    function summaryTotals(summary,types,key){return types.reduce(function(out,type){var value=(summary[type]||{})[key]||{};out.total+=Number(value.total)||0;out.operativa+=Number(value.operativa)||0;out.dañada+=Number(value.dañada)||0;return out;},{total:0,operativa:0,dañada:0});}
    function applyDashboardTypeFilter(){var selected=$('#urovoDashboardType').val()||'all';$('.urovo-dashboard-card').each(function(){$(this).toggle(selected==='all'||$(this).data('terminal-type')===selected);});$('#dashboardPanel .urovo-dashboard-cards').toggleClass('has-single-card',selected!=='all'&&$('#dashboardPanel .urovo-dashboard-card[data-terminal-type="'+selected+'"]').length===1);['urovo','verifone','bankaool'].forEach(function(type){$('.'+type+'-column').toggleClass('is-type-hidden',selected!=='all'&&selected!==type);});if(window.urovoDashboardData)renderLocationSummary(window.urovoDashboardData.location_summary||{});}
    function loadDashboard() {
      if(dashboardLoading)return; dashboardLoading=true;
      $('#urovoDashboardRows').html('<tr><td colspan="10" class="urovo-empty">Cargando dashboard…</td></tr>');
      request('/inventario-urovo/dashboard/','GET').done(function(data){if(!data||data.success!==true){$('#urovoDashboardRows').html('<tr><td colspan="10" class="urovo-empty">No hay datos para mostrar.</td></tr>');toast('No fue posible cargar el dashboard.','error');return;}renderDashboard(data);}).fail(function(){$('#urovoDashboardRows').html('<tr><td colspan="10" class="urovo-empty">No hay datos para mostrar.</td></tr>');toast('Error al consultar el dashboard. Actualiza para intentar de nuevo.','error');}).always(function(){dashboardLoading=false;});
    }
    function captureRow() { var fields = [['serial','Serie'],['terminal_type','Tipo de terminal'],['model','Modelo'],['condition','Condición'],['ip','IP'],['mac','MAC'],['imei','IMEI'],['purchase_date','Compra'],['warranty_until','Garantía'],['accessories','Accesorios'],['notes','Notas'],['mojo_ticket_number','Ticket Mojo']]; return '<tr><td class="urovo-capture-no-serial" data-label="Sin serie"><label class="urovo-check"><input type="checkbox" data-no-serial aria-label="Registrar terminal sin número de serie"> Sin número de serie</label></td>' + fields.map(function (field, ix) { var name=field[0], label=field[1], advanced=ix>3?' urovo-advanced-cell':''; if (name === 'terminal_type') return '<td class="urovo-capture-field" data-label="'+label+'"><select class="form-control form-control-sm" data-field="terminal_type" aria-label="Tipo de terminal"><option value="urovo" selected>Urovo</option><option value="verifone">Verifone</option><option value="bankaool">Bankaool</option></select></td>'; if (name === 'condition') return '<td class="urovo-capture-field'+advanced+'" data-label="'+label+'"><select class="form-control form-control-sm" data-field="condition" aria-label="Condición"><option value="desconocida" selected>Desconocida</option><option value="operativa">Operativa</option><option value="dañada">Dañada</option><option value="extraviada">Extraviada</option></select>'+damageListHtml('batch_damage_types', [])+'</td>'; var type = name === 'purchase_date' || name === 'warranty_until' ? 'date' : 'text'; var value = name === 'model' ? ' value="I9000S"' : ''; var numeric = name === 'mojo_ticket_number' ? ' inputmode="numeric" pattern="[0-9]*" maxlength="30"' : ''; var serial=name==='serial'; return '<td class="urovo-capture-field' + advanced + (serial?' urovo-serial-cell':'') + '" data-label="' + escAttr(label) + '"><input class="form-control form-control-sm" data-field="' + escAttr(name) + '" type="' + escAttr(type) + '"' + numeric + value + (serial?' required':'') + ' aria-label="' + escAttr(label) + '" placeholder="' + escAttr(label) + '">'+(serial?'<span class="urovo-no-serial-label" hidden>Terminal sin número de serie</span>':'')+'</td>'; }).join('') + '<td class="urovo-capture-options"><button type="button" class="btn btn-link btn-sm js-row-options" aria-expanded="false">Campos opcionales</button></td><td class="urovo-capture-remove"><button type="button" class="urovo-remove-row" aria-label="Quitar fila">×</button></td></tr>'; }
    function batchLocation() { var provider = $('#urovoBatchLocation').val() === 'reparacion'; $('.urovo-provider-field').prop('hidden', !provider); $('.urovo-batch-station').prop('hidden', $('#urovoBatchLocation').val() !== 'estacion'); }
    function moveLocation() { var type = $('#urovoMoveLocation').val(); $('.urovo-move-station').prop('hidden', type !== 'estacion'); $('.urovo-move-provider').prop('hidden', type !== 'reparacion'); }
    function locationPayload(prefix, type) { var d = { location_type: type }; var st = $('#' + prefix + 'Station').val(); var provider = $('#' + prefix + 'Provider').val(); if (type === 'estacion') d.station_id = st; if (type === 'reparacion') d.provider = provider; return d; }
    function openDetail(id, rowOverride, successNotice) { currentTerminal=id; request('/inventario-urovo/terminal/'+encodeURIComponent(id)+'/history/','GET').done(function(data){var row=$.extend({},rows.filter(function(r){return String(val(r,['id','Id','terminal_id']))===String(id);})[0]||{},rowOverride||{}), damages=damageValues(row), ticket=val(row,['mojo_ticket_number']),serial=val(row,['numero_serie','serial','Serie','serial_number']); $('#urovoDetailTitle').text(serial||'Terminal sin número de serie'); $('#urovoDetailMeta').text(locationText(row)); var fields=[['terminal_type','Tipo de terminal',terminalType(row.tipo_terminal)],['model','Modelo',val(row,['modelo','model','Modelo'])],['ip','IP',val(row,['ip','IP'])],['mac','MAC',val(row,['mac','MAC'])],['imei','IMEI',val(row,['imei','IMEI'])],['purchase_date','Compra',val(row,['fecha_compra','purchase_date','FechaCompra'])],['warranty_until','Garantía',val(row,['fin_garantia','warranty_until','FinGarantia'])],['condition','Condición',val(row,['condicion','condition','Condicion'])],['accessories','Accesorios',val(row,['accesorios','accessories','Accesorios'])],['notes','Notas',val(row,['notas','notes','Notas'])]]; $('#urovoDetailFields').html(fields.map(function(f){if(f[0]==='terminal_type')return '<label><small>'+esc(f[1])+'</small><select class="form-control form-control-sm js-urovo-edit" data-field="terminal_type"><option value="urovo">Urovo</option><option value="verifone">Verifone</option><option value="bankaool">Bankaool</option></select></label>';if(f[0]==='condition')return '<div class="urovo-condition-edit"><label><small>'+esc(f[1])+'</small><select class="form-control form-control-sm js-urovo-edit" data-field="condition"><option value="operativa">Operativa</option><option value="dañada">Dañada</option><option value="desconocida">Desconocida</option><option value="extraviada">Extraviada</option></select></label>'+damageListHtml('detail_damage_types',damages)+'</div>';return '<label><small>'+esc(f[1])+'</small><input class="form-control form-control-sm js-urovo-edit" data-field="'+escAttr(f[0])+'" value="'+escAttr(f[2])+'"></label>';}).join('')+'<label><small>Ticket Mojo</small><input class="form-control form-control-sm js-urovo-edit" data-field="mojo_ticket_number" inputmode="numeric" pattern="[0-9]*" maxlength="30" value="'+escAttr(ticket)+'"><span class="urovo-ticket-link">'+mojoLink(ticket)+'</span></label><div class="urovo-edit-action"><button type="button" class="btn btn-sm btn-outline-primary" id="urovoSaveEdit">Guardar datos</button></div>'); $('#urovoDetailFields [data-field="terminal_type"]').val(terminalType(row.tipo_terminal)); $('#urovoDetailFields [data-field="condition"]').val(val(row,['condicion','condition','Condicion'])||'desconocida'); toggleDamage($('#urovoDetailFields [data-field="condition"]')); var h=data.history||[]; $('#urovoHistory').html(h.length?h.map(historyItem).join(''):'<p class="urovo-empty">Sin movimientos registrados.</p>'); $('#urovoMoveStation').val(selectedStation()); $('#urovoMoveReason').val(''); $('#urovoMoveStatus').val(val(row,['condicion','condition','Condicion'])||'desconocida'); $('#urovoMoveStatus').trigger('change'); $('#urovoMoveDamage').remove(); $('.urovo-move-form .urovo-damage-list').remove(); $('.urovo-move-form .row #urovoMoveReason').closest('.col-12').before('<div class="col-12" id="urovoMoveDamage"></div>'); $('#urovoMoveDamage').html(damageListHtml('move_damage_types',damages));  toggleDamage($('#urovoMoveStatus')); $('#urovoMoveTicket').attr('maxlength','30').val(ticket); $('#urovoMoveTicketLink').html(mojoLink(ticket)); showModal('urovoDetailModal'); if(successNotice)toast(successNotice,'success');}).fail(function(){if(returnToSummary){returnToSummary=false;showModal('urovoSummaryModal');}message('No se pudo cargar el historial.','error');}); }

    $('#urovoRefresh').on('click', load); $('#urovoStation,#urovoStatus,#urovoCondition,#urovoType').on('change', function(){currentPage=1;load();}); $('#urovoSearch').on('input', function () { currentPage=1;clearTimeout(searchTimer); searchTimer = setTimeout(load, 250); }); $('#urovoPagePrev').on('click',function(){if(currentPage>1){currentPage--;renderRows();}}); $('#urovoPageNext').on('click',function(){if(currentPage<Math.ceil(rows.length/pageSize)){currentPage++;renderRows();}});
    $('#urovoAddBatch').on('click', function () { $('#urovoCaptureRows').html(captureRow()).removeClass('show-advanced'); $('.urovo-capture').removeClass('show-advanced'); $('#urovoToggleAdvanced').attr('aria-expanded','false').text('Mostrar campos opcionales'); $('#urovoBatchStation').val(selectedStation()); batchLocation(); showModal('urovoBatchModal'); });
    function batchMessage(text,type) { toast(text,type); }
    function clearBatchFieldError($field) {
      var errorId=$field.attr('aria-describedby');
      if(errorId) $field.attr('aria-describedby',errorId.split(/\s+/).filter(function(id){return id&&id!==$field.data('batch-error-id');}).join(' '));
      $field.removeAttr('aria-invalid').removeData('batch-error-id');
      $field.closest('.urovo-batch-field').find('.urovo-field-error').remove();
      $field.closest('td').find('.urovo-field-error').remove();
    }
    function batchFieldError($field,text) {
      if(!$field||!$field.length)return;
      clearBatchFieldError($field);
      var id='urovoBatchError'+Math.random().toString(36).slice(2), $error=$('<span class="urovo-field-error" role="alert"></span>').attr('id',id).text(text);
      var $container=$field.closest('td');
      if(!$container.length)$container=$field.closest('.urovo-batch-field');
      if(!$container.length)$container=$field.parent();
      $container.prepend($error);
      var describedBy=String($field.attr('aria-describedby')||'').trim();
      $field.attr('aria-invalid','true').attr('aria-describedby',(describedBy?describedBy+' ':'')+id).data('batch-error-id',id);
      $field.trigger('focus');
    }
    function clearBatchErrors() { $('#urovoBatchModal .urovo-field-error').remove(); $('#urovoBatchModal [aria-invalid="true"]').removeAttr('aria-invalid').each(function(){var $field=$(this),id=$field.data('batch-error-id'),described=String($field.attr('aria-describedby')||'').split(/\s+/).filter(function(value){return value&&value!==id;}).join(' ');if(described)$field.attr('aria-describedby',described);else$field.removeAttr('aria-describedby');$field.removeData('batch-error-id');}); }
    function showBatchFailure(text) {
      var normalized=String(text||'').toLowerCase(), $field;
      if(/estaci[oó]n/.test(normalized)) $field=$('#urovoBatchStation');
      else if(/proveedor/.test(normalized)) $field=$('#urovoBatchProvider');
      else if(/problema|daño|dañ/.test(normalized)) $field=$('#urovoCaptureRows [data-damage-other]').first();
      else if(/garant[ií]a/.test(normalized)) $field=$('#urovoCaptureRows [data-field="warranty_until"]').first();
      else if(/fecha de compra|compra/.test(normalized)) $field=$('#urovoCaptureRows [data-field="purchase_date"]').first();
      else if(/\bip\b/.test(normalized)) $field=$('#urovoCaptureRows [data-field="ip"]').first();
      else if(/\bmac\b/.test(normalized)) $field=$('#urovoCaptureRows [data-field="mac"]').first();
      else if(/imei/.test(normalized)) $field=$('#urovoCaptureRows [data-field="imei"]').first();
      else if(/condici[oó]n/.test(normalized)) $field=$('#urovoCaptureRows [data-field="condition"]').first();
      else if(/tipo de terminal/.test(normalized)) $field=$('#urovoCaptureRows [data-field="terminal_type"]').first();
      else $field=$('#urovoCaptureRows [data-field="serial"]:enabled').first();
      if(!$field.length)$field=$('#urovoBatchLocation');
      batchFieldError($field,text);
    }
    function modalMessage(id,text,type) { toast(text,type); }
    $('#urovoAddRow').on('click', function () { var advancedOpen=$('#urovoToggleAdvanced').attr('aria-expanded')==='true';var $row=$(captureRow()).toggleClass('show-advanced',advancedOpen);$row.find('.js-row-options').attr('aria-expanded',String(advancedOpen)).text(advancedOpen?'Ocultar campos opcionales':'Campos opcionales');$('#urovoCaptureRows').append($row);$('#urovoCaptureRows tr:last [data-field="serial"]').trigger('focus'); });
    $('#urovoCaptureRows').on('click','.js-row-options',function(){var $button=$(this),$row=$button.closest('tr'),open=!$row.hasClass('show-advanced');$row.toggleClass('show-advanced',open);$button.attr('aria-expanded',String(open)).text(open?'Ocultar campos opcionales':'Campos opcionales');var allOpen=$('#urovoCaptureRows tr').length>0&&$('#urovoCaptureRows tr').filter(function(){return !$(this).hasClass('show-advanced');}).length===0;$('#urovoToggleAdvanced').attr('aria-expanded',String(allOpen)).text(allOpen?'Ocultar campos opcionales':'Mostrar campos opcionales');$('#urovoCaptureRows').toggleClass('show-advanced',allOpen);$('.urovo-capture').toggleClass('show-advanced',allOpen);});
    $('#urovoCaptureRows').on('change','[data-no-serial]',function(){toggleNoSerial($(this));});
    $('#urovoCaptureRows,#urovoDetailFields,.urovo-move-form').on('change','[data-damage-type="otro"]',function(){var $box=$(this),$field=$box.closest('.urovo-damage-list').find('[data-damage-other]'),active=$box.is(':checked');$field.closest('.urovo-damage-other').prop('hidden',!active);$field.prop('required',active);if(!active)$field.val('');});
    $('#urovoToggleAdvanced').on('click', function () { var show = $(this).attr('aria-expanded') !== 'true'; $(this).attr('aria-expanded', String(show)).text(show ? 'Ocultar campos opcionales' : 'Mostrar campos opcionales'); $('#urovoCaptureRows tr').toggleClass('show-advanced', show); $('#urovoCaptureRows .js-row-options').attr('aria-expanded', String(show)).text(show ? 'Ocultar campos opcionales' : 'Campos opcionales'); $('#urovoCaptureRows,.urovo-capture').toggleClass('show-advanced', show); });
    $('#urovoCaptureRows').on('click', '.urovo-remove-row', function () { if ($('#urovoCaptureRows tr').length > 1) $(this).closest('tr').remove(); else $(this).closest('tr').find('input').val(''); });
    $('#urovoBatchLocation').on('change', batchLocation); $('#urovoCaptureRows').on('change','[data-field=condition]',function(){toggleDamage($(this));}); $('#urovoMoveStatus').on('change',function(){toggleDamage($(this));}); $('#urovoDetailFields').on('change','[data-field=condition]',function(){toggleDamage($(this));}); $('#urovoDetailFields').on('input','[data-field=mojo_ticket_number]',function(){var n=String($(this).val()||'').replace(/\D/g,'');$('#urovoDetailFields .urovo-ticket-link').html(mojoLink(n));}); $('#urovoMoveTicket').on('input',function(){var n=String($(this).val()||'').replace(/\D/g,'');$('#urovoMoveTicketLink').html(mojoLink(n));});
    $('#urovoSaveBatch').on('click', function () {
      clearBatchErrors();
      var $rows=$('#urovoCaptureRows tr'), rowItems=[];
      for(var rowIndex=0;rowIndex<$rows.length;rowIndex++){
        var $row=$($rows[rowIndex]);
        if(hasIncompleteOther($row)){batchFieldError($row.find('[data-damage-other]'),'Describe el daño seleccionado como “Otro”.');return;}
        var item={};
        $row.find('[data-field]').each(function(){item[$(this).data('field')]=$(this).val();});
        item.no_serial=$row.find('[data-no-serial]').is(':checked');
        item.serial=item.no_serial?'':String(item.serial||'').trim();
        item.damage_types=selectedDamages($row);
        item.mojo_ticket_number=String(item.mojo_ticket_number||'').replace(/\D/g,'');
        if(item.no_serial||item.serial!=='')rowItems.push({row:$row,item:item});
      }
      if(!rowItems.length){batchFieldError($('#urovoCaptureRows tr:first [data-field="serial"]'),'Captura el número de serie o marca “Sin número de serie”.');return;}
      var type=$('#urovoBatchLocation').val(),payload=locationPayload('urovoBatch',type);
      payload.items=rowItems.map(function(entry){return entry.item;});
      $('#urovoSaveBatch').prop('disabled',true);
      request('/inventario-urovo/batch/','POST',payload).done(function(d){
        $('#urovoSaveBatch').prop('disabled',false);
        if(!d||d.success!==true){showBatchFailure(d&&d.message||'No fue posible guardar los equipos.');return;}
        var inserted=d.inserted||[],skipped=d.skipped||[];
        if(skipped.length){
          var insertedCounts={},skippedCounts={},consumed={};
          inserted.forEach(function(entry){var key=String(entry.serial||'').trim().toLocaleUpperCase();insertedCounts[key]=(insertedCounts[key]||0)+1;});
          skipped.forEach(function(entry){var key=String(entry.serial||'').trim().toLocaleUpperCase();skippedCounts[key]=(skippedCounts[key]||0)+1;});
          rowItems.forEach(function(candidate){var key=candidate.item.serial.toLocaleUpperCase(),used=consumed[key]||0;consumed[key]=used+1;if(used<(insertedCounts[key]||0))candidate.row.remove();else if(used<(insertedCounts[key]||0)+(skippedCounts[key]||0))batchFieldError(candidate.row.find('[data-field="serial"]'),'Esta serie ya está registrada. Captura una serie distinta.');});
          load();return;
        }
        $('#urovoBatchModal').one('hidden.bs.modal',function(){toast(inserted.length+' equipos guardados.','success');});
        load();hideModal('urovoBatchModal');
      }).fail(function(xhr){$('#urovoSaveBatch').prop('disabled',false);showBatchFailure(xhr.responseJSON&&xhr.responseJSON.message||'Error al guardar los equipos.');});
    });
    $('#urovoCaptureRows').on('input change','[data-field],[data-no-serial],[data-damage-other]',function(){clearBatchFieldError($(this));});
    $('#urovoBatchStation,#urovoBatchProvider,#urovoBatchLocation').on('input change',function(){clearBatchFieldError($(this));});
    $('#urovoRows').on('click', '.js-urovo-detail', function () { openDetail($(this).data('id')); });
    $('#urovoDetailFields').on('click', '#urovoSaveEdit', function () { if(hasIncompleteOther($('#urovoDetailFields'))){modalMessage('#urovoDetailNotice','Describe el problema marcado como “Otro”.','error');return;} var payload = {}; $('#urovoDetailFields .js-urovo-edit').each(function () { payload[$(this).data('field')] = $(this).val(); }); payload.damage_types=selectedDamages($('#urovoDetailFields')); payload.mojo_ticket_number=String(payload.mojo_ticket_number||'').replace(/\D/g,''); request('/inventario-urovo/terminal/' + encodeURIComponent(currentTerminal) + '/edit/', 'POST', payload).done(function (d) { if (!d || d.success !== true) { modalMessage('#urovoDetailNotice',d && d.message || 'No fue posible guardar los datos.','error'); return; } var current = rows.filter(function (r) { return String(val(r,['id','Id','terminal_id'])) === String(currentTerminal); })[0] || {}; var updated = $.extend({},current,payload,d.row || {}); openDetail(currentTerminal,updated,'Datos actualizados.'); load(); }).fail(function () { modalMessage('#urovoDetailNotice','Error al actualizar los datos.','error'); }); });
    $('#urovoMoveLocation').on('change', moveLocation); $('#urovoSaveMove').on('click', function () { if(hasIncompleteOther($('.urovo-move-form'))){modalMessage('#urovoDetailNotice','Describe el problema marcado como “Otro”.','error');return;} var type = $('#urovoMoveLocation').val(), payload = locationPayload('urovoMove', type); payload.status = $('#urovoMoveStatus').val(); payload.damage_types=selectedDamages($('.urovo-move-form')); payload.mojo_ticket_number=String($('#urovoMoveTicket').val()||'').replace(/\D/g,''); payload.reason = $('#urovoMoveReason').val(); if ((type === 'estacion' && !payload.station_id) || (type === 'reparacion' && !payload.provider.trim())) { modalMessage('#urovoDetailNotice','Completa el destino del movimiento.','error'); return; } request('/inventario-urovo/terminal/' + encodeURIComponent(currentTerminal) + '/move/', 'POST', payload).done(function (d) { if (!d || d.success !== true) { modalMessage('#urovoDetailNotice',d && d.message || 'No fue posible registrar el movimiento.','error'); return; } $('#urovoDetailModal').one('hidden.bs.modal',function(){message('Movimiento registrado.', 'success');}); hideModal('urovoDetailModal'); load(); }).fail(function (xhr) { modalMessage('#urovoDetailNotice',xhr.responseJSON&&xhr.responseJSON.message||'Error al registrar el movimiento.','error'); }); });
    load();
  });
})(jQuery);

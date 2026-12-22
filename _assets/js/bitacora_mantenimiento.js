(() => {
  'use strict';
  const $ = id => document.getElementById(id), root = $('bm'), station = $('bm-station'), status = $('bm-status');
  const state = {programaciones: [], registros: [], firmas: [], loadedStation: null, loadSequence: 0};
  const localDate = d => `${d.getFullYear()}-${String(d.getMonth()+1).padStart(2,'0')}-${String(d.getDate()).padStart(2,'0')}`;
  const today = localDate(new Date());
  const day = s => new Date(`${s}T12:00:00`);
  const datePart = value => String(value || '').slice(0,10);
  function message(text) { status.textContent = text; }
  function cell(row, value) { const td = row.insertCell(); td.textContent = value == null ? '' : String(value); return td; }
  async function request(path, data, stationId = station.value) {
    const options = data ? {method:'POST', headers:{'Content-Type':'application/json'}, body:JSON.stringify({...data, estacion:stationId, csrf_token:root.dataset.csrf})} : {headers:{Accept:'application/json'}};
    const response = await fetch(`/bitacora_mantenimiento/${path}${data ? '' : '?estacion='+encodeURIComponent(stationId)}`, options);
    const result = await response.json();
    if (!response.ok || !result.success) throw new Error(result.message || 'No fue posible completar la operación.');
    return result;
  }
  async function load() {
    const stationId=station.value, sequence=++state.loadSequence;
    state.loadedStation=null; $('bm-print')?.replaceChildren(); state.programaciones=[]; state.registros=[]; state.firmas=[]; render();
    if (!stationId) return;
    try {
      const result=await request('listar',null,stationId);
      if(sequence!==state.loadSequence || station.value!==stationId) return;
      Object.assign(state,result); state.loadedStation=stationId; render(); message('Datos actualizados.');
    } catch(e) { if(sequence===state.loadSequence && station.value===stationId) message(e.message); }
  }
  function calendar() {
    const [year,month] = $('p-month').value.split('-').map(Number), area=$('bm-calendar'); area.replaceChildren();
    if (!year || !month) return;
    ['L','M','M','J','V','S','D'].forEach(label=>{const el=document.createElement('strong');el.textContent=label;area.appendChild(el)});
    const offset=(new Date(year,month-1,1).getDay()+6)%7;
    for(let i=0;i<offset;i++) area.appendChild(document.createElement('span'));
    for(let n=1;n<=new Date(year,month,0).getDate();n++) {
      const d=new Date(year,month-1,n), value=localDate(d), b=document.createElement('button');
      b.type='button'; b.textContent=n; b.disabled=d.getDay()===0||d.getDay()===6; b.setAttribute('aria-label',`${value}${b.disabled?' (fin de semana, no disponible)':''}`);
      if(value===$('p-date').value) b.classList.add('bm-day-selected');
      b.addEventListener('click',()=>{$('p-date').value=value; $('p-date').setCustomValidity('');calendar()}); area.appendChild(b);
    }
  }
  function validateDate() { const input=$('p-date'), value=input.value; const weekend=value && [0,6].includes(day(value).getDay()); input.setCustomValidity(weekend?'Selecciona un día de lunes a viernes.':''); }
  function renderPrograms() {
    const body=$('bm-programs');body.replaceChildren();
    const programs=($('bm-sign') ? state.programaciones.filter(p=>p.ActivadoEn && !p.RegistroId) : [...state.programaciones]).sort((a,b)=>datePart(a.FechaProgramada).localeCompare(datePart(b.FechaProgramada)));
    programs.forEach(p=>{
      const tr=body.insertRow();cell(tr,datePart(p.FechaProgramada));cell(tr,p.Actividad);cell(tr,`${p.FirmasActuales || 0} / ${p.FirmasRequeridas}`);
      const action=cell(tr,'');
      if(!$('bm-sign')) { action.textContent=p.RegistroId ? 'Registrado' : (p.ActivadoEn ? 'Disponible para firma' : 'Programado'); return; }
      if(p.RegistroId) { action.textContent='Registrado'; return; }
      if(!p.ActivadoEn) { action.textContent='Pendiente del mes programado'; return; }
      if(root.dataset.readOnly==='1') { action.textContent='Pendiente de firma'; return; }
      const b=document.createElement('button'); b.type='button'; b.className='btn btn-sm btn-outline-primary'; b.textContent='Firmar';
      b.addEventListener('click',()=>{
        const previous=state.firmas.find(f=>String(f.ProgramaId)===String(p.Id));
        $('bm-sign').dataset.programacionId=p.Id; $('bm-sign-activity').textContent=p.Actividad;
        $('s-date').value=previous ? datePart(previous.FechaReal) : '';
        $('s-provider').value=previous?.Proveedor || p.Proveedor || '';
        $('s-month').value=($('s-date').value || datePart(p.FechaProgramada)).slice(0,7);
        $('bm-sign-panel').hidden=false; signCalendar(); $('s-month').focus();
      });action.appendChild(b);
    });
    if(!programs.length){const tr=body.insertRow();const c=cell(tr,$('bm-sign') ? 'No hay actividades pendientes de firma para esta estación.' : 'No hay programaciones para esta estación.');c.colSpan=4;}
  }
  function signCalendar() {
    const [year,month]=$('s-month').value.split('-').map(Number), area=$('s-calendar');area.replaceChildren();if(!year||!month)return;
    ['L','M','M','J','V','S','D'].forEach(t=>{const el=document.createElement('strong');el.textContent=t;area.appendChild(el)});
    for(let i=0;i<(new Date(year,month-1,1).getDay()+6)%7;i++)area.appendChild(document.createElement('span'));
    for(let n=1;n<=new Date(year,month,0).getDate();n++){const d=new Date(year,month-1,n),value=localDate(d),b=document.createElement('button');b.type='button';b.textContent=n;b.disabled=[0,6].includes(d.getDay());b.setAttribute('aria-label',`${value}${b.disabled?' (fin de semana, no disponible)':''}`);if(value===$('s-date').value)b.classList.add('bm-day-selected');b.addEventListener('click',()=>{$('s-date').value=value;$('s-date').setCustomValidity('');signCalendar()});area.appendChild(b);}
  }
  $('s-month')?.addEventListener('change',signCalendar);
  $('s-date')?.addEventListener('change',()=>{const value=$('s-date').value;$('s-date').setCustomValidity(value&&[0,6].includes(day(value).getDay())?'Selecciona un día de lunes a viernes.':'');if(value){$('s-month').value=value.slice(0,7);signCalendar()}});
  $('s-cancel')?.addEventListener('click',()=>{$('bm-sign-panel').hidden=true});
  $('bm-sign')?.addEventListener('submit',async e=>{e.preventDefault();const form=e.currentTarget,button=form.querySelector('button[type=submit],button:not([type])');if(!form.reportValidity())return;button.disabled=true;try{await request('firmar',{programacion_id:form.dataset.programacionId,...Object.fromEntries(new FormData(form))});$('bm-sign-panel').hidden=true;await load();message('Firma guardada.');}catch(err){message(err.message)}finally{button.disabled=false}});
  function filtered() { const from=$('bm-from').value,to=$('bm-to').value; return (!from || !to || from>to) ? [] : state.registros.filter(r=>{const d=datePart(r.FechaBitacora);return d>=from&&d<=to}); }
  function names(r) {
    const signatures=state.firmas.filter(f=>String(f.ProgramaId)===String(r.ProgramaId));
    const signers=signatures.length ? signatures.map(f=>f.NombreUsuario || f.UsuarioNombre || `Usuario ${f.UsuarioId}`).join(', ') : (r.NombreCapturadoPor || r.CapturadoPorNombre || `Usuario ${r.CapturadoPor}`);
    return r.Proveedor ? `${r.Proveedor} (proveedor); ${signers}` : signers;
  }
  function renderRecords(){ const body=$('bm-records');body.replaceChildren(); filtered().forEach(r=>{const tr=body.insertRow();cell(tr,datePart(r.FechaBitacora));cell(tr,r.Actividad);cell(tr,names(r));}); if(!body.rows.length){const tr=body.insertRow();const c=cell(tr,(!$('bm-from').value || !$('bm-to').value || $('bm-from').value>$('bm-to').value) ? 'Selecciona un periodo válido.' : 'No hay registros en este periodo.');c.colSpan=3;} }
  function renderAnnual(){const body=$('bm-annual');if(!body)return;body.replaceChildren();const year=$('bm-year').value;const programs=state.programaciones.filter(p=>datePart(p.FechaProgramada).slice(0,4)===year).sort((a,b)=>datePart(a.FechaProgramada).localeCompare(datePart(b.FechaProgramada)));programs.forEach(p=>{const tr=body.insertRow();cell(tr,datePart(p.FechaProgramada));cell(tr,p.Actividad);cell(tr,`${p.FirmasActuales || 0} / ${p.FirmasRequeridas}`);cell(tr,p.RegistroId ? 'Registrado' : p.ActivadoEn ? 'Disponible para firma' : 'Programado');});if(!programs.length){const c=cell(body.insertRow(),'No hay programaciones para este año.');c.colSpan=4;}}
  function render(){renderAnnual();renderPrograms();if($('bm-records')) renderRecords();}
  function rangeFeedback(){const from=$('bm-from').value,to=$('bm-to').value,invalid=!!(from&&to&&from>to);$('bm-to').setCustomValidity(invalid?'La fecha final debe ser posterior a la inicial.':'');$('bm-range').textContent=invalid?'La fecha inicial debe ser anterior o igual a la fecha final.':(from&&to ? 'Periodo: '+day(from).toLocaleDateString('es-MX')+' al '+day(to).toLocaleDateString('es-MX') : 'Selecciona ambas fechas.');renderRecords();}
  function period(){const kind=$('bm-period').value,custom=kind==='custom';$('bm-reference-wrap').hidden=custom;$('bm-from-wrap').hidden=!custom;$('bm-to-wrap').hidden=!custom;if(!custom){const value=$('bm-reference').value;if(!value){$('bm-from').value='';$('bm-to').value='';rangeFeedback();return;}const ref=day(value),year=ref.getFullYear(),month=ref.getMonth();let start,end;if(kind==='week'){start=new Date(year,month,ref.getDate(),12);start.setDate(start.getDate()-((start.getDay()+6)%7));end=new Date(start.getFullYear(),start.getMonth(),start.getDate()+6,12);}else{const n=kind==='quarter'?3:kind==='half'?6:kind==='year'?12:1,first=Math.floor(month/n)*n;start=new Date(year,first,1,12);end=new Date(year,first+n,0,12);}$('bm-from').value=localDate(start);$('bm-to').value=localDate(end);}rangeFeedback();}
  // Horarios ilustrativos exclusivamente para el lote temporal de demostración.
  function testHours(record) {
    if (!record || Number(record.CapturadoPor)!==28 || !String(record.Actividad||'').startsWith('[PRUEBA] PRUEBA-BIT-2026-20261221230429-30c7dcd6 - ')) return ['', ''];
    const dayOfMonth=datePart(record.FechaBitacora).slice(-2);
    return ({'05':['08:00','09:30'],'15':['10:00','11:30'],'25':['14:00','15:00']})[dayOfMonth] || ['', ''];
  }
  let printing = false;
  async function printRecords(){if(root.dataset.preview==='1'){message('La impresión no está disponible en la vista previa.');return;}if(printing)return;if(!station.value){message('Selecciona una estación.');return;}if(state.loadedStation!==station.value){message('Espera a que termine la consulta de esta estación.');return;}if(!$('bm-from').value || !$('bm-to').value){message('Selecciona ambas fechas del periodo.');return;}if($('bm-from').value>$('bm-to').value){message('La fecha inicial debe ser anterior a la fecha final.');return;}const records=filtered(),pages=Math.max(1,Math.ceil(records.length/15)),details=[];
    records.forEach((r,index)=>{const description=String(r.Actividad||''),responsible=names(r);if(description.length>100||responsible.length>28||/[\r\n]/.test(description+responsible))details.push({ref:index+1,index,id:r.Id,description,responsible});});
    const selectedStation=station.value,from=$('bm-from').value,to=$('bm-to').value,button=$('bm-print-button');
    printing=true;button.disabled=true;message('Generando folios de impresión…');
    try {
      const response=await fetch('/bitacora-mantenimiento/folios/',{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({estacion:selectedStation,desde:from,hasta:to,ids:records.map(r=>r.Id),ids_anexos:details.map(d=>d.id),csrf_token:root.dataset.csrf})});
      const result=await response.json();if(!response.ok||!result.success)throw new Error(result.message||'No fue posible generar los folios.');
      const folios=result.folios,total=pages+details.length;
      if(!Array.isArray(folios)||folios.length!==total||folios.some(x=>!Number.isSafeInteger(Number(x))||Number(x)<1)||new Set(folios.map(String)).size!==total)throw new Error('La respuesta de folios es inválida; revisa la emisión antes de volver a imprimir.');
      if(station.value!==selectedStation||state.loadedStation!==selectedStation||$('bm-from').value!==from||$('bm-to').value!==to)throw new Error('La selección cambió durante la emisión. Los folios generados ya fueron utilizados; consulta nuevamente.');
      const area=$('bm-print');area.replaceChildren();for(let page=0;page<pages;page++){const section=document.createElement('section');section.className='bm-page';const header=document.createElement('header');header.className='bm-print-header';const logo=document.createElement('img');logo.src=root.dataset.printLogo;logo.alt='TotalGas';const h=document.createElement('h2');h.textContent='BITÁCORA DE REGISTRO DE MANTENIMIENTO';const code=document.createElement('span');code.textContent='BITÁCORA - 3 · F-10-02-01 · REV. 1';header.append(logo,h,code);section.appendChild(header);const system=document.createElement('p');system.className='bm-print-system';system.textContent='SISTEMA DE ADMINISTRACIÓN DE SEGURIDAD INDUSTRIAL, SEGURIDAD OPERATIVA Y PROTECCIÓN AL MEDIO AMBIENTE';section.appendChild(system);const info=document.createElement('p');info.textContent=`Estación: ${station.selectedOptions[0].textContent} · Periodo: ${$('bm-from').value} al ${$('bm-to').value} · Folio: ${folios[page]} · Hoja ${page+1} de ${total}`;section.appendChild(info);const meta=document.createElement('p'),data=station.selectedOptions[0].dataset;meta.textContent=[data.denominacion&&`Empresa: ${data.denominacion}`,data.permiso&&`Permiso CRE: ${data.permiso}`,data.estacion&&`E.S.: ${data.estacion}`,data.domicilio&&`Domicilio: ${data.domicilio}`,data.ciudad&&`Ciudad: ${data.ciudad}`].filter(Boolean).join(' · ');section.appendChild(meta);const table=document.createElement('table');const cols=document.createElement('colgroup');[9,40,7,7,21,16].forEach(width=>{const col=document.createElement('col');col.style.width=width+'%';cols.appendChild(col)});table.appendChild(cols);const head=table.createTHead().insertRow();[['FECHA',2,1],['DESCRIPCIÓN DE LA ACTIVIDAD',2,1],['HORA',1,2],['NOMBRE',1,1],['FIRMA',2,1]].forEach(([text,rowspan,colspan])=>{const th=document.createElement('th');th.textContent=text;th.rowSpan=rowspan;th.colSpan=colspan;head.appendChild(th)});const sub=table.tHead.insertRow();['Inicio','Final','Persona que realiza la actividad'].forEach(text=>{const th=document.createElement('th');th.scope='col';th.textContent=text;sub.appendChild(th)});const body=table.createTBody();for(let i=0;i<15;i++){const r=records[page*15+i],tr=body.insertRow();cell(tr,r?datePart(r.FechaBitacora):'');const description=r?String(r.Actividad||''):'' , responsible=r?names(r):''; const ref=page*15+i+1; cell(tr,(description.length>100||/[\r\n]/.test(description))?`Ver detalle ${ref}`:description);const [inicio,fin]=testHours(r);cell(tr,inicio);cell(tr,fin);cell(tr,(responsible.length>28||/[\r\n]/.test(responsible))?`Ver detalle ${ref}`:responsible);cell(tr,'');}section.appendChild(table);const footer=document.createElement('footer');footer.className='bm-print-footer';footer.textContent=`PÁG. ${page+1} DE ${total} · REV. 1 · ESTE DOCUMENTO ES CONTROLADO POR LO QUE NO DEBERÁ FOTOCOPIARSE O IMPRIMIRSE SIN LA AUTORIZACIÓN DE LA ESTACIÓN`;section.appendChild(footer);area.appendChild(section);}details.forEach((item,i)=>{const appendix=document.createElement('section');appendix.className='bm-appendix';const title=document.createElement('h2');title.textContent='Detalle de registro';const info=document.createElement('p');info.textContent=`Estación: ${station.selectedOptions[0].textContent} · Folio: ${folios[pages+i]} · Hoja ${pages+i+1} de ${total}`;const heading=document.createElement('h3');heading.textContent=`Detalle ${item.ref} · Folio de registro: ${folios[Math.floor(item.index/15)]}`;const description=document.createElement('p');description.textContent=`Actividad: ${item.description}`;const responsible=document.createElement('p');responsible.textContent=`Responsable(s): ${item.responsible}`;appendix.append(title,info,heading,description,responsible);area.appendChild(appendix);});
      await Promise.all(Array.from(area.querySelectorAll('img'),img=>typeof img.decode==='function'?img.decode().catch(()=>{}):Promise.resolve()));
      message('Folios generados. Se asignan aunque se cancele la impresión.');window.print();
    } catch(e) { message(e.message || 'No fue posible preparar la impresión.'); }
    finally { printing=false;button.disabled=false; }
  }
  async function submit(event,path){event.preventDefault();if(!station.value){message('Selecciona una estación.');station.focus();return;}if(path==='programar'){validateDate();if(!event.target.reportValidity())return;}const submittedStation=station.value,button=event.target.querySelector('button[type=submit],button:not([type])');button.disabled=true;try{await request(path,{...Object.fromEntries(new FormData(event.target)),...(path==='programar' ? {firmas_requeridas:document.getElementById('p-signatures').value} : {})});event.target.reset();if(path==='programar'){$('p-month').value=today.slice(0,7);calendar();await loadResponsible();}if(station.value===submittedStation){await load();message('Registro guardado.');}}catch(e){message(e.message)}finally{button.disabled=false}}
  let responsibleSequence=0;
  async function loadResponsible() {
    if(root.dataset.canProgram!=='1' || !$('p-type')) return;
    const seq=++responsibleSequence, type=$('p-type').value, stationId=station.value, isProvider=type==='proveedor';
    $('p-provider-wrap').hidden=!isProvider; $('p-provider').required=isProvider;
    if(!isProvider) $('p-provider').value='';
    $('p-user-wrap').hidden=isProvider; $('p-user').required=!isProvider; $('p-user').disabled=isProvider;
    if(isProvider) $('p-signatures').value='1'; $('p-signatures').disabled=isProvider;
    const needsStation=type==='encargado';
    $('p-user').replaceChildren(new Option(needsStation && !stationId ? 'Selecciona una estación' : 'Cargando responsables...',''));
    if(isProvider || (needsStation && !stationId)) return;
    try {
      const response=await fetch(`/bitacora_mantenimiento/responsables?tipo=${encodeURIComponent(type)}${needsStation ? '&estacion='+encodeURIComponent(stationId) : ''}`,{headers:{Accept:'application/json'}});
      const result=await response.json();if(!response.ok || !result.success)throw new Error(result.message || 'No fue posible cargar responsables.');
      if(seq!==responsibleSequence || (needsStation && station.value!==stationId) || $('p-type').value!==type)return;
      $('p-user').replaceChildren(new Option('Selecciona un responsable',''));
      result.usuarios.forEach(u=>$('p-user').add(new Option(u.Nombre,u.Id)));
    } catch(e) {if(seq===responsibleSequence){$('p-user').replaceChildren(new Option('No fue posible cargar responsables',''));message(e.message);}}
  }
  $('p-type')?.addEventListener('change',loadResponsible);
  station.addEventListener('change',()=>{if($('bm-sign-panel')) $('bm-sign-panel').hidden=true;load();loadResponsible();});$('bm-program')?.addEventListener('submit',e=>submit(e,'programar'));$('bm-manual')?.addEventListener('submit',e=>submit(e,'manual'));
  $('p-month')?.addEventListener('change',calendar);$('p-date')?.addEventListener('change',()=>{validateDate();if($('p-date').value){$('p-month').value=$('p-date').value.slice(0,7);calendar();}});
  $('bm-period')?.addEventListener('change',period);$('bm-reference')?.addEventListener('change',period);$('bm-from')?.addEventListener('change',rangeFeedback);$('bm-to')?.addEventListener('change',rangeFeedback);$('bm-print-button')?.addEventListener('click',printRecords);
  $('bm-preview-open')?.addEventListener('click',()=>{const select=$('bm-preview-station');if(!select.value){select.setCustomValidity('Selecciona una estación.');select.reportValidity();return;}window.location.href='/bitacora_mantenimiento/index?vista_estacion='+encodeURIComponent(select.value);});
  $('bm-preview-station')?.addEventListener('change',e=>e.target.setCustomValidity(''));
  if(root.dataset.preview==='1' && $('bm-annual-link') && station.options.length===2) $('bm-annual-link').href='/bitacora_mantenimiento/anual?vista_estacion='+encodeURIComponent(station.options[1].value);
  $('bm-year')?.addEventListener('change',renderAnnual); if($('bm-year')) $('bm-year').value=today.slice(0,4); $('bm-preview')?.addEventListener('click',()=>{if(!station.value){const panel=document.getElementById('bm-preview-panel');panel.hidden=false;document.getElementById('bm-preview-station').focus();return;} window.location.href='/bitacora_mantenimiento/index?vista_estacion='+encodeURIComponent(station.value);}); if(root.dataset.encargado==='1' && station.options.length===2) { station.selectedIndex=1; load(); } if($('p-month')) { $('p-month').value=today.slice(0,7);calendar();loadResponsible(); } if($('bm-period')) { $('bm-reference').value=today; period(); }render();
})();

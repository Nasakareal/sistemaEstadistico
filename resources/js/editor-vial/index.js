import 'pixi.js/unsafe-eval';
import { Application, Container, Graphics, Text, Rectangle } from 'pixi.js';
import Matter from 'matter-js';
import {motionPlans,MAX_ROUTE_POINTS,normalizeRoute,routePoints,positionAt,durationOf,observedSpeed,normalizeHeading,headingModeFor,headingModes} from './trajectory';
import {VEHICLE_CATALOG,VEHICLE_GROUPS,BUILDING_TYPES,vehicleSpec,buildingSpec,validColor,vehicleArtwork,buildingArtwork,drawThumbnail} from './asset-catalog';

const bundleUrl = document.currentScript?.src;
if (bundleUrl) __webpack_public_path__ = new URL('../', bundleUrl).href;

const $ = id => document.getElementById(id);
const kinds = {rail:'Vía férrea',road:'Calle',median:'Camellón',junction:'Área de unión',building:'Edificación',vehicle:'Vehículo',crosswalk:'Paso peatonal',sign:'Señal',car:'Automóvil',truck:'Camioneta',measure:'Medición',note:'Observación',contact:'Contacto observado'};
const infrastructure = new Set(['rail','road','median','junction','building','crosswalk','sign']);
const vehicleKinds = new Set(['car','truck','vehicle','train']);
const clone = value => JSON.parse(JSON.stringify(value));
const uid = () => globalThis.crypto?.randomUUID?.() || Date.now().toString(36)+Math.random().toString(36).slice(2);
const finite = (value, fallback=0, min=-10000, max=10000) => typeof value === 'number' && Number.isFinite(value) ? Math.max(min,Math.min(max,value)) : fallback;
const point = p => ({x:finite(p?.x),y:finite(p?.y)});
const len = (a,b) => Math.hypot(a.x-b.x,a.y-b.y);
const blank = () => ({version:1,name:'Proyecto sin título',autoJoin:true,referenceNote:'',labelMode:'participants',routeVisibility:'all',northAngle:null,elements:[]});
const surfaces={
    asphalt:{label:'Asfalto',color:0x454e58},
    concrete:{label:'Concreto hidráulico',color:0x8b9095},
    pavers:{label:'Adoquín',color:0x897a70},
    stone:{label:'Empedrado',color:0x77776f},
    gravel:{label:'Grava',color:0x847f6a},
    dirt:{label:'Terracería',color:0x997c58}
};
const surfaceType = value=>Object.prototype.hasOwnProperty.call(surfaces,value)?value:'asphalt';
const roadSurface = e=>surfaces[surfaceType(e.surface)];
const auxTypes={deceleration:'Desaceleración',acceleration:'Aceleración',other:'Auxiliar'};
const taperTypes={start:'En A',end:'En B',both:'Ambos extremos',none:'Sin transición'};
function normalizeAux(raw){
    if(!raw||typeof raw!=='object')return null;
    const start=finite(raw.start,0,0,99),end=finite(raw.end,100,1,100);
    if(end-start<1)return null;
    return {side:raw.side==='left'?'left':'right',type:Object.prototype.hasOwnProperty.call(auxTypes,raw.type)?raw.type:'other',start,end,width:finite(raw.width,3.2,1.5,5),taper:Object.prototype.hasOwnProperty.call(taperTypes,raw.taper)?raw.taper:'both',taperPct:finite(raw.taperPct,35,5,50)};
}
function auxWidthAt(aux,t){
    const start=aux.start/100,end=aux.end/100,span=end-start;
    if(t<start||t>end||span<=0)return 0;
    const ramp=span*aux.taperPct/100;
    let factor=1;
    if(aux.taper==='start'||aux.taper==='both')factor=Math.min(factor,(t-start)/ramp);
    if(aux.taper==='end'||aux.taper==='both')factor=Math.min(factor,(end-t)/ramp);
    return aux.width*Math.max(0,factor);
}
function totalAuxWidth(e,side,t){
    return Math.max(0,...(e.aux||[]).filter(a=>a.side===side).map(a=>auxWidthAt(a,t)));
}
function profileBreaks(e){
    const out=[0,1],epsilon=.00001;
    for(const aux of e.aux||[]){
        const a=aux.start/100,b=aux.end/100,ramp=(b-a)*aux.taperPct/100;
        out.push(Math.max(0,a-epsilon),a,b,Math.min(1,b+epsilon));
        if(aux.taper==='start'||aux.taper==='both')out.push(a+ramp);
        if(aux.taper==='end'||aux.taper==='both')out.push(b-ramp);
    }
    return [...new Set(out)].sort((a,b)=>a-b);
}
function roadPoint(e,t,offset){
    const d=len(e.a,e.b),dx=(e.b.x-e.a.x)/d,dy=(e.b.y-e.a.y)/d;
    return {x:e.a.x+(e.b.x-e.a.x)*t-dy*offset,y:e.a.y+(e.b.y-e.a.y)*t+dx*offset};
}
function profilePoints(e,shoulder=false,extra=0){
    const values=profileBreaks(e),half=roadWidth(e)/2;
    const edge=(t,side)=>half+totalAuxWidth(e,side,t)+(shoulder?(side==='left'?e.shoulderLeft:e.shoulderRight)||0:0)+extra;
    return [...values.map(t=>roadPoint(e,t,-edge(t,'left'))),...values.slice().reverse().map(t=>roadPoint(e,t,edge(t,'right')))];
}
function medianPoints(e,inset=0){
    const d=len(e.a,e.b),r=Math.min(e.width/2,d/2),radius=Math.max(.05,r-inset);
    const aCenter=r/d,bCenter=1-r/d,points=[];
    for(let i=0;i<=10;i++){const angle=Math.PI/2+Math.PI*i/10;points.push(roadPoint(e,aCenter+Math.cos(angle)*radius/d,Math.sin(angle)*radius));}
    for(let i=0;i<=10;i++){const angle=-Math.PI/2+Math.PI*i/10;points.push(roadPoint(e,bCenter+Math.cos(angle)*radius/d,Math.sin(angle)*radius));}
    return points;
}
function projectOnRoad(p,e){
    const dx=e.b.x-e.a.x,dy=e.b.y-e.a.y,d=dx*dx+dy*dy;
    const t=d?Math.max(0,Math.min(1,((p.x-e.a.x)*dx+(p.y-e.a.y)*dy)/d)):0;
    return {x:e.a.x+t*dx,y:e.a.y+t*dy,t};
}
function nearestConnection(p,otherEnd,roads,excludeId){
    let best=null;
    const consider=(q,d,limit)=>{if(d<=limit&&(!best||d<best.distance))best={point:{x:q.x,y:q.y},distance:d};};
    for(const road of roads){
        if(road.id===excludeId||road.kind!=='road')continue;
        for(const end of [road.a,road.b])consider(end,len(p,end),1.25);
        const q=projectOnRoad(p,road);
        if(q.t<=.001||q.t>=.999)continue;
        const roadLen=len(road.a,road.b);
        const ownLen=otherEnd?len(p,otherEnd):0;
        const transverse=!ownLen||Math.abs((p.x-otherEnd.x)*(road.b.y-road.a.y)-(p.y-otherEnd.y)*(road.b.x-road.a.x))/(ownLen*roadLen)>.25;
        consider(q,len(p,q),transverse?roadWidth(road)/2+.65:.8);
    }
    return best;
}
function connectedRoadEnds(road,roads){
    const a=nearestConnection(road.a,road.b,roads,road.id)?.point||road.a;
    const b=nearestConnection(road.b,a,roads,road.id)?.point||road.b;
    return len(a,b)>.25?{a,b}:{a:road.a,b:road.b};
}
const dividerLabels = {dashed:'Discontinua',solid:'Continua',double:'Doble continua',solid_dashed:'Continua / discontinua',dashed_solid:'Discontinua / continua',none:'Sin línea'};
const directionLabels = {forward:'A → B',backward:'B → A',shared:'Doble sentido compartido'};
const defaultDirections = (count,mode='two_way') => Array.from({length:count},(_,i)=>mode==='forward'?'forward':mode==='backward'?'backward':mode==='shared'||count===1?'shared':i<Math.floor(count/2)?'backward':'forward');
function roadOptions(e,raw=e){
    const previousDirections=raw.directions;
    const previousAux=raw.aux;
    e.showArrows=raw.showArrows!==false;
    e.shoulderLeft=finite(raw.shoulderLeft,0,0,5);
    e.shoulderRight=finite(raw.shoulderRight,0,0,5);
    e.aux=Array.isArray(previousAux)?previousAux.slice(0,4).map(normalizeAux).filter(Boolean):[];
    e.directions=defaultDirections(e.lanes).map((v,i)=>Object.prototype.hasOwnProperty.call(directionLabels,previousDirections?.[i])?previousDirections[i]:v);
    e.dividers=Array.from({length:e.lanes-1},(_,i)=>Object.prototype.hasOwnProperty.call(dividerLabels,raw.dividers?.[i])?raw.dividers[i]:e.directions[i]===e.directions[i+1]?'dashed':'solid');
    e.edges=['left','right'].map((_,i)=>['solid','dashed','none'].includes(raw.edges?.[i])?raw.edges[i]:'solid');
    return e;
}
const roadMode = e=>e.directions.every(x=>x==='shared')?'shared':e.directions.every(x=>x==='forward')?'forward':e.directions.every(x=>x==='backward')?'backward':e.directions.every((x,i)=>x===defaultDirections(e.lanes)[i])?'two_way':'custom';
function resizeRoad(e,length,angle){
    const c=centerOf(e),r=angle*Math.PI/180,dx=Math.cos(r)*length/2,dy=Math.sin(r)*length/2;
    e.a={x:c.x-dx,y:c.y-dy};e.b={x:c.x+dx,y:c.y+dy};
}
const roadAngle = e=>Math.atan2(e.b.y-e.a.y,e.b.x-e.a.x)*180/Math.PI;
const clean = raw => {
    if (!raw || raw.version !== 1 || !Array.isArray(raw.elements) || raw.elements.length>500) throw Error('Formato de escenario incompatible.');
    const ids=new Map();
    const result={version:1,name:String(raw.name||'Proyecto sin título').slice(0,100),autoJoin:raw.autoJoin!==false,referenceNote:String(raw.referenceNote||'').slice(0,200),labelMode:['all','participants','selected'].includes(raw.labelMode)?raw.labelMode:'participants',routeVisibility:['all','selected','none'].includes(raw.routeVisibility)?raw.routeVisibility:'all',northAngle:typeof raw.northAngle==='number'?finite(raw.northAngle,null,-360,360):null,elements:raw.elements.map(value=>{
        if (!value || !Object.prototype.hasOwnProperty.call(kinds,value.kind)) throw Error('Elemento desconocido.');
        const e={id:uid(),kind:value.kind,name:String(value.name||kinds[value.kind]).slice(0,100),a:point(value.a),angle:finite(value.angle,0,-360,360),folderId:String(value.folderId||'').slice(0,80),folderName:String(value.folderName||'').slice(0,100)};
        if(typeof value.id==='string'&&!ids.has(value.id))ids.set(value.id,e.id);
        if (e.kind==='road'||e.kind==='measure'||e.kind==='median'||e.kind==='junction'){
            e.b=point(value.b);
            if(len(e.a,e.b)<0.1) throw Error('Segmento sin longitud.');
        }
        if(e.kind==='rail'){e.direction=value.direction==='reverse'?'reverse':'forward';e.speed=observedSpeed(value.speed)??40;e.wagons=Math.round(finite(value.wagons,4,0,40));e.wagonLength=finite(value.wagonLength,12,4,30);e.railGauge=finite(value.railGauge,1.435,1,2);}
        if(e.kind==='road'){
            e.lanes=Math.round(finite(value.lanes,2,1,8));
            e.laneWidth=finite(value.laneWidth,3.5,2,5);
            e.sidewalk=Boolean(value.sidewalk);
            e.surface=surfaceType(value.surface);
            e.surfacePriority=value.surfacePriority===1?1:0;
            roadOptions(e,value);
        }
        if(e.kind==='median')e.width=finite(value.width,3,0.5,20);
        if(e.kind==='junction'){e.width=finite(value.width,10,.5,40);e.surface=surfaceType(value.surface);}
        if(e.kind==='train'){e.length=finite(value.length,24,8,500);e.width=finite(value.width,3.2,2,6);e.wagons=Math.round(finite(value.wagons,2,0,40));e.wagonLength=finite(value.wagonLength,12,4,30);e.direction=value.direction==='reverse'?'reverse':'forward';e.damage=finite(value.damage,0,0,100);e.damageZone=['front','rear','left','right'].includes(value.damageZone)?value.damageZone:'front';e.massKg=finite(value.massKg,100000,1000,5000000);e.driveSpeed=observedSpeed(value.driveSpeed)??40;e.route=normalizeRoute(value.route);e.routeSource=String(value.routeSource||'').slice(0,200);e.headingMode=headingModeFor({...e,headingMode:value.headingMode});}
        if(vehicleKinds.has(e.kind)&&e.kind!=='train'){
            const spec=vehicleSpec(value.model,e.kind);
            e.model=spec.id;e.length=finite(value.length,spec.length,.5,25);e.width=finite(value.width,spec.width,.25,4);
            e.color=validColor(value.color,spec.color);e.moving=Boolean(value.moving);e.massKg=finite(value.massKg,1500,10,80000);e.driveSpeed=observedSpeed(value.driveSpeed);e.roundTurns=value.roundTurns!==false;e.route=normalizeRoute(value.route);e.observedSpeed=observedSpeed(value.observedSpeed);e.speedSource=String(value.speedSource||'').slice(0,200);e.routeSource=String(value.routeSource||'').slice(0,200);e.headingMode=headingModeFor({...e,headingMode:value.headingMode});
        }
        if(e.kind==='building'){
            e.buildingType=Object.prototype.hasOwnProperty.call(BUILDING_TYPES,value.buildingType)?value.buildingType:'house';
            const spec=buildingSpec(e.buildingType);
            e.length=finite(value.length,spec.length,.3,100);e.width=finite(value.width,spec.width,.2,100);e.color=validColor(value.color,spec.color);
        }
        if(e.kind==='note'||e.kind==='contact') e.description=String(value.description||'').slice(0,200);
        if(e.kind==='contact'){
            e.proposal=value.proposal===true;e.contactTime=typeof value.contactTime==='number'?finite(value.contactTime,null,0,600):null;
            e.participantIds=Array.isArray(value.participantIds)?value.participantIds.filter(id=>typeof id==='string').slice(0,500):[];
        }
        return e;
    })};
    const valid=new Set(result.elements.filter(e=>vehicleKinds.has(e.kind)).map(e=>e.id));
    for(const e of result.elements)if(e.kind==='contact')e.participantIds=[...new Set(e.participantIds.map(id=>ids.get(id)).filter(id=>valid.has(id)))];
    return result;
};
const centerOf = e => e.b?{x:(e.a.x+e.b.x)/2,y:(e.a.y+e.b.y)/2}:e.a;
const translated = (e,dx,dy) => {
    e.a.x+=dx;e.a.y+=dy;
    if(e.b){e.b.x+=dx;e.b.y+=dy;}
    return e;
};
const segmentDistance = (p,a,b) => {
    const dx=b.x-a.x,dy=b.y-a.y,d=dx*dx+dy*dy;
    const t=d?Math.max(0,Math.min(1,((p.x-a.x)*dx+(p.y-a.y)*dy)/d)):0;
    return len(p,{x:a.x+t*dx,y:a.y+t*dy});
};
const local = (e,p) => {
    const angle=-e.angle*Math.PI/180,dx=p.x-e.a.x,dy=p.y-e.a.y;
    return {x:dx*Math.cos(angle)-dy*Math.sin(angle),y:dx*Math.sin(angle)+dy*Math.cos(angle)};
};
const dimension = e=>{
    const spec=vehicleKinds.has(e.kind)?vehicleSpec(e.model,e.kind):buildingSpec(e.buildingType);
    return {l:e.kind==='train'?e.length||24:e.length||spec.length,w:e.kind==='train'?e.width||3.2:e.width||spec.width};
};
const colorInput=c=>'#'+validColor(c,0xb1a89a).toString(16).padStart(6,'0');
function roadAlignedAngle(p,roads){
    let best=null;
    for(const e of roads){
        const q=projectOnRoad(p,e),d=len(p,q);
        if(d>roadWidth(e)/2+Math.max(totalAuxWidth(e,'left',q.t),totalAuxWidth(e,'right',q.t))||best&&best.d<=d)continue;
        const length=len(e.a,e.b),offset=(-(e.b.y-e.a.y)*(p.x-q.x)+(e.b.x-e.a.x)*(p.y-q.y))/length;
        const lane=Math.max(0,Math.min(e.lanes-1,Math.floor((offset+roadWidth(e)/2)/e.laneWidth)));
        let angle=roadAngle(e)+(e.directions[lane]==='backward'?180:0);
        if(angle>180)angle-=360;
        best={angle,d};
    }
    return best?.angle??0;
}
const roadWidth = e=>e.kind==='junction'?e.width:e.lanes*e.laneWidth;
const line = (g,a,b,color,width=0.08,alpha=1)=>g.moveTo(a.x,a.y).lineTo(b.x,b.y).stroke({color,width,alpha});
const polygon = (g,points,color)=>g.poly(points.flatMap(p=>[p.x,p.y])).fill(color);
const routePalette=[0x38bdf8,0xfbbf24,0xa78bfa,0x34d399,0xf472b6,0xf97316,0x67e8f9,0xe2e8f0];
const routeNumber=i=>'V'+(i+1);
const routeColor=i=>routePalette[i%routePalette.length];
function reviewScene(scene){
    const roads=scene.elements.filter(e=>e.kind==='road'),vehicles=scene.elements.filter(e=>vehicleKinds.has(e.kind)),contacts=scene.elements.filter(e=>e.kind==='contact');
    const measured=scene.elements.filter(e=>e.kind==='measure'),notes=scene.elements.filter(e=>e.kind==='note');
    const items=[];
    items.push({label:'Infraestructura vial',detail:roads.length?roads.length+' vías dibujadas':'Sin vías registradas',ok:roads.length>0});
    items.push({label:'Orientación del plano',detail:!Number.isFinite(scene.northAngle)?'Norte no indicado':'Norte indicado por el operador',ok:Number.isFinite(scene.northAngle)});
    items.push({label:'Mediciones y observaciones',detail:measured.length+' mediciones · '+notes.length+' observaciones',ok:measured.length+notes.length>0});
    if(vehicles.length){
        const routes=vehicles.filter(e=>e.route?.length),sourced=routes.filter(e=>e.routeSource?.trim());
        items.push({label:'Participantes',detail:vehicles.length+' registrados · '+routes.length+' con recorrido',ok:routes.length===vehicles.length});
        items.push({label:'Fuentes de los recorridos',detail:sourced.length+' de '+routes.length+' recorridos con fuente',ok:routes.length>0&&sourced.length===routes.length});
    }
    if(contacts.length){
        const valid=new Set(vehicles.map(e=>e.id));
        const linked=contacts.filter(e=>e.description?.trim()&&(e.participantIds||[]).filter(id=>valid.has(id)).length>=2);
        items.push({label:'Registros de contacto',detail:linked.length+' de '+contacts.length+' con fuente y participantes',ok:linked.length===contacts.length});
    }
    return items;
}
const htmlEscape=value=>String(value??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function buildReviewReport(snapshot,image,viewLabel){
    const h=htmlEscape,vehicles=snapshot.elements.filter(e=>vehicleKinds.has(e.kind)),contacts=snapshot.elements.filter(e=>e.kind==='contact');
    const roads=snapshot.elements.filter(e=>e.kind==='road'),records=snapshot.elements.filter(e=>e.kind==='measure'||e.kind==='note');
    const vehicleNames=new Map(vehicles.map((e,i)=>[e.id,routeNumber(i)+' · '+e.name]));
    const imageMarkup=typeof image==='string'&&/^data:image\/png;base64,[A-Za-z0-9+/=]+$/.test(image)?'<img class="diagram" alt="Croquis de la vista exportada" src="'+image+'">':'<p>No se incluyó una captura del croquis.</p>';
    const table=(headers,rows)=>rows.length?'<table><thead><tr>'+headers.map(v=>'<th>'+h(v)+'</th>').join('')+'</tr></thead><tbody>'+rows.map(row=>'<tr>'+row.map(v=>'<td>'+h(v)+'</td>').join('')+'</tr>').join('')+'</tbody></table>':'<p>Sin registros.</p>';
    const heading=title=>'<h2>'+h(title)+'</h2>';
    const date=new Intl.DateTimeFormat('es-MX',{dateStyle:'medium',timeStyle:'short'}).format(new Date());
    return '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'+h(snapshot.name)+'</title><style>@page{size:A4;margin:15mm}*{box-sizing:border-box}body{font:14px/1.5 Arial,sans-serif;color:#172536;max-width:1000px;margin:24px auto;padding:0 20px}h1{font-size:25px;margin:0}h2{font-size:17px;margin:22px 0 8px;border-bottom:1px solid #bccbd5;padding-bottom:5px}p{margin:7px 0}.notice{background:#f3f6f8;padding:10px;border-left:4px solid #507087}.diagram{width:100%;height:auto;display:block;border:1px solid #bac9d2;margin:10px 0}table{border-collapse:collapse;width:100%;table-layout:auto;margin:10px 0;font-size:12px}th,td{text-align:left;vertical-align:top;border:1px solid #c7d2db;padding:7px;overflow-wrap:anywhere}th{background:#e4ebf1}tr{break-inside:avoid}small{color:#536474}@media print{body{margin:0;padding:0;max-width:none}h2{break-after:avoid}thead{display:table-header-group}.diagram{max-height:175mm;object-fit:contain}}</style></head><body><header><small>Seguridad Vial · Revisión documental</small><h1>'+h(snapshot.name)+'</h1><p>Exportado: '+h(date)+'</p></header><p class="notice">Croquis ilustrativo basado en datos introducidos por el operador. No acredita precisión topográfica, dinámica de impacto ni validez pericial.</p>'+heading('Croquis')+'<p>'+h(viewLabel)+'</p>'+imageMarkup+(snapshot.referenceNote?'<p>'+h(snapshot.referenceNote)+'</p>':'')+heading('Revisión de información')+table(['Aspecto','Registro','Revisión'],reviewScene(snapshot).map(v=>[v.label,v.detail,v.ok?'Registrado':'Revisar si corresponde']))+heading('Participantes')+table(['Identificación','Modelo genérico','Posiciones añadidas','Fuente del recorrido','Velocidad declarada / fuente'],vehicles.map((e,i)=>[vehicleNames.get(e.id),e.kind==='train'?'Tren · '+e.wagons+' vagones':vehicleSpec(e.model,e.kind).label,e.route?.length||0,e.routeSource||'Sin fuente',e.observedSpeed==null?'Sin dato':e.observedSpeed+' km/h · '+(e.speedSource||'Sin fuente')]))+heading('Parámetros de simulación · hipótesis')+table(['Vehículo','Velocidad de prueba','Masa supuesta','Ruta'],vehicles.map(e=>{const direct=contacts.some(c=>c.proposal&&c.participantIds.length===2&&c.participantIds.includes(e.id));return [vehicleNames.get(e.id),e.driveSpeed!=null?e.driveSpeed+' km/h':direct?'30 km/h':'Tiempos registrados',(e.massKg??1500)+' kg',direct?'Recta sincronizada':e.driveSpeed==null?'Original':e.roundTurns===false?'Por segmentos':'Curvas suavizadas'];}))+heading('Contactos documentados')+table(['Marca','Participantes vinculados','Tiempo anotado','Evidencia'],contacts.map((e,i)=>['C'+(i+1)+' · '+(e.proposal?'[Propuesta] ':'')+e.name,(e.participantIds||[]).map(id=>vehicleNames.get(id)).filter(Boolean).join(', ')||'Sin identificar',e.contactTime==null?'Sin dato':e.contactTime+' s',e.description||'Sin fuente']))+heading('Infraestructura')+table(['Vía','Carriles','Material','Longitud dibujada'],roads.map(e=>[e.name,e.lanes,surfaces[surfaceType(e.surface)].label,len(e.a,e.b).toFixed(2)+' m']))+heading('Mediciones y observaciones')+table(['Tipo','Nombre','Registro'],records.map(e=>[kinds[e.kind],e.name,e.kind==='measure'?len(e.a,e.b).toFixed(2)+' m':e.description||'Sin observación']))+'</body></html>';
}
function parseRecordedPositions(text){
    const lines=String(text).replace(/^\uFEFF/,'').trim().split(/\r?\n/).filter(line=>line.trim());
    if(lines.length<3||lines.length>MAX_ROUTE_POINTS+2)throw Error('La tabla debe contener una posición inicial y entre 1 y 100 posiciones adicionales.');
    const separator=lines[0].includes(';')?';':',';
    const header=lines.shift().split(separator).map(v=>v.trim().toLowerCase());
    if(header.join(',')!=='tiempo_s,x_m,y_m,orientacion_grados')throw Error('Encabezado requerido: tiempo_s,x_m,y_m,orientacion_grados');
    const rows=lines.map((line,i)=>{
        const cells=line.split(separator).map(v=>v.trim());
        if(cells.length!==4||cells.some(v=>!v||!/^[-+]?(?:\d+(?:\.\d+)?|\.\d+)$/.test(v)))throw Error('Datos numéricos no válidos en la fila '+(i+2));
        const [time,x,y,angle]=cells.map(Number);
        if(![time,x,y,angle].every(Number.isFinite)||time<0||time>600||Math.abs(x)>10000||Math.abs(y)>10000||Math.abs(angle)>360)throw Error('Valor fuera del intervalo admitido en la fila '+(i+2));
        return {time:Math.round(time*100)/100,x,y,angle};
    });
    if(rows[0].time!==0||rows.some((p,i)=>i>0&&p.time<=rows[i-1].time))throw Error('Los tiempos deben comenzar en 0 y aumentar sin duplicados.');
    return {start:rows[0],route:rows.slice(1)};
}
function hasVisualOverlap(poses){
    const boxes=poses.map(p=>{
        const angle=p.angle*Math.PI/180,c=Math.cos(angle),s=Math.sin(angle),x=p.a.x,y=p.a.y,hl=p.l/2,hw=p.w/2;
        const u={x:c,y:s},v={x:-s,y:c},rx=Math.abs(c)*hl+Math.abs(s)*hw,ry=Math.abs(s)*hl+Math.abs(c)*hw;
        return {x,y,hl,hw,u,v,minX:x-rx,maxX:x+rx,minY:y-ry,maxY:y+ry};
    }).sort((a,b)=>a.minX-b.minX);
    const dot=(a,b)=>a.x*b.x+a.y*b.y;
    for(let i=0;i<boxes.length;i++){
        const a=boxes[i];
        for(let j=i+1;j<boxes.length;j++){
            const b=boxes[j];
            if(b.minX>=a.maxX)break;
            if(a.maxY<=b.minY||b.maxY<=a.minY)continue;
            const delta={x:b.x-a.x,y:b.y-a.y};
            const overlap=[a.u,a.v,b.u,b.v].every(axis=>{
                const ar=a.hl*Math.abs(dot(a.u,axis))+a.hw*Math.abs(dot(a.v,axis));
                const br=b.hl*Math.abs(dot(b.u,axis))+b.hw*Math.abs(dot(b.v,axis));
                return Math.abs(dot(delta,axis))<ar+br-.000001;
            });
            if(overlap)return true;
        }
    }
    return false;
}

async function boot(){
    const root=$('editor-vial');
    if(!root)return;
    const host=$('ev-stage'),storageKey='sv.editor-vial.v1.'+root.dataset.user;
    const app=new Application();
    await app.init({resizeTo:host,background:0x101c26,antialias:true,autoDensity:true,resolution:Math.min(window.devicePixelRatio||1,2)});
    host.appendChild(app.canvas);
    app.canvas.style.cursor='default';
    const world=new Container(),grid=new Graphics(),roads=new Graphics(),markings=new Graphics(),paths=new Graphics(),objects=new Graphics(),labels=new Container(),overlay=new Graphics();
    world.addChild(grid,roads,markings,paths,objects,labels,overlay);
    const hud=new Container(),hudGraphics=new Graphics(),hudLabels=new Container();hud.addChild(hudGraphics,hudLabels);
    app.stage.addChild(world,hud);
    let scene=blank(),templates=[],selected=null,tool='select',pending=null,hover=null,drag=null,history=[],redoHistory=[],lastSize={w:0,h:0},simulation=null,playing=false,elapsed=0,accumulator=0,dirty=false;
    let chosenVehicle='sedanCompact',chosenBuilding='house',routeDisplayId=null,routeEditOnce=false,inspectorSelection=null,fullscreenFallback=false,fullscreenAnchor=null,reviewBlocked=false,contactFocus=null,exportClean=false;
    const folderState=new Map();
    const camera={x:0,y:0,zoom:1},scale=()=>18*camera.zoom;
    const status=message=>{$('ev-status').textContent=message;};
    const readStorage=(key,fallback)=>{try{return JSON.parse(localStorage.getItem(key)||'null')??fallback;}catch{return fallback;}};
    try{const draft=readStorage(storageKey,null);if(draft)scene=clean(draft);}catch{status('Borrador incompatible.');}
    templates=readStorage(storageKey+'.templates',[]);
    if(!Array.isArray(templates))templates=[];
    const selectedElement=()=>scene.elements.find(e=>e.id===selected);
    function setInspector(name){
        for(const btn of root.querySelectorAll('[data-inspector]')){
            const active=btn.dataset.inspector===name;
            btn.classList.toggle('active',active);btn.setAttribute('aria-pressed',String(active));
            $('ev-inspector-'+btn.dataset.inspector).hidden=!active;
        }
        root.querySelector('.ev-right').scrollTop=0;
    }
    for(const btn of root.querySelectorAll('[data-inspector]'))btn.onclick=()=>setInspector(btn.dataset.inspector);
    function fullscreenState(active){
        root.classList.toggle('ev-fullscreen',active);document.body.classList.toggle('ev-editor-fullscreen',active);
        const button=$('ev-fullscreen');button.setAttribute('aria-pressed',String(active));
        button.innerHTML=active?'<i class="fas fa-compress"></i> Salir de pantalla completa':'<i class="fas fa-expand"></i> Pantalla completa';
        requestAnimationFrame(()=>{app.resize?.();draw();});
    }
    function exitFallback(){
        if(!fullscreenFallback)return;
        fullscreenFallback=false;
        if(fullscreenAnchor?.parentNode){fullscreenAnchor.replaceWith(root);fullscreenAnchor=null;}
        fullscreenState(false);$('ev-fullscreen').focus();
    }
    $('ev-fullscreen').onclick=async()=>{
        if(fullscreenFallback){exitFallback();return;}
        if(document.fullscreenElement===root){await document.exitFullscreen();return;}
        if(root.requestFullscreen){
            try{await root.requestFullscreen();fullscreenState(true);return;}catch{}
        }
        fullscreenAnchor=document.createElement('span');fullscreenAnchor.hidden=true;root.before(fullscreenAnchor);
        document.body.appendChild(root);fullscreenFallback=true;fullscreenState(true);
    };
    document.addEventListener('fullscreenchange',()=>{if(!fullscreenFallback)fullscreenState(document.fullscreenElement===root);});
    const sceneRoads=()=>scene.elements.filter(e=>e.kind==='road');
    const participants=()=>scene.elements.filter(e=>vehicleKinds.has(e.kind));
    const contacts=()=>scene.elements.filter(e=>e.kind==='contact');
    function activeContact(){return contacts().find(e=>e.id===contactFocus)||contacts()[0]||null;}
    const contactNumber=i=>'C'+(i+1);
    function routeStatus(e){
        if(plans.get(e.id)?.direct)return 'Propuesta · '+plans.get(e.id).speed+' km/h';
        if(!e.route?.length)return 'Sin recorrido registrado';
        return e.routeSource?.trim()?e.route.length+' posiciones adicionales':e.route.length+' posiciones · falta fuente';
    }
    function openVehicleRoute(id){
        if(simulation||!participants().some(e=>e.id===id))return;
        selected=id;setTool('select');refresh();setInspector('route');
    }
    function removeElement(id){
        before();scene.elements=scene.elements.filter(e=>e.id!==id);
        for(const e of contacts()){e.participantIds=(e.participantIds||[]).filter(p=>p!==id);if(e.participantIds.length!==2)e.proposal=false;}
        if(selected===id)selected=null;
        if(contactFocus===id)contactFocus=null;
        setTool('select');changed();refresh();
    }
    let plans=new Map(),duration=0,staticView='';
    const proposal=()=>contacts().find(c=>c.proposal&&c.participantIds.length===2);
    function prepareMotion(){
        plans=motionPlans(participants(),proposal());
        duration=Math.max(0,...Array.from(plans.values(),v=>v.duration));
        const messages=[];
        for(const [i,e] of participants().entries()){
            const plan=plans.get(e.id);
            if(plan.direct)messages.push('V'+(i+1)+' · '+plan.speed+' km/h · '+(plan.speed?'sale a '+plan.delay.toFixed(2)+' s':'detenido'));
        }
        $('ev-plan-summary').textContent=messages.length?'Propuesta en línea recta · '+messages.join(' / '):'Elige un vehículo para ajustar su velocidad y recorrido.';
        $('ev-demo-cointzio').hidden=Boolean(scene.elements.length||simulation);
        $('ev-aim').disabled=Boolean(simulation);
    }
    function overlapAt(time){
        return hasVisualOverlap(participants().map(e=>({...plans.get(e.id).pose(time),...dimension(e)})));
    }
    function blockReview(){
        reviewBlocked=true;playing=false;
        status('Reproducción detenida: los contornos aproximados se superponen.');
    }
    const canLabel=e=>scene.labelMode==='all'||e.id===selected||(scene.labelMode==='participants'&&vehicleKinds.has(e.kind));
    const categoryOf=e=>vehicleKinds.has(e.kind)?'Vehículos':e.kind==='building'?'Edificaciones':e.kind==='road'?'Vías':e.kind==='median'||e.kind==='junction'?'Camellones y uniones':e.kind==='measure'||e.kind==='note'||e.kind==='contact'?'Mediciones y observaciones':'Señalización';
    const assignFolder=(elements,name)=>{
        const id=uid();
        for(const e of elements){e.folderId=id;e.folderName=name;}
    };
    const snapConnection=(p,otherEnd,excludeId)=>scene.autoJoin?nearestConnection(p,otherEnd,sceneRoads(),excludeId)?.point||p:p;
    const pushSnapshot=(stack,snapshot)=>{stack.push(snapshot);if(stack.length>40)stack.shift();};
    const before=()=>{pushSnapshot(history,clone(scene));redoHistory=[];};
    const changed=()=>{dirty=true;status('Cambios sin guardar');};
    const save=()=>{
        try{localStorage.setItem(storageKey,JSON.stringify(scene));dirty=false;status('Borrador local guardado');}
        catch{status('No fue posible guardar. Exporta el proyecto.');}
    };
    const screenSize=()=>({w:app.screen.width,h:app.screen.height});
    const center=()=>{const s=screenSize();camera.x=s.w/2;camera.y=s.h/2;};
    center();
    const toWorld=p=>({x:(p.x-camera.x)/scale(),y:(p.y-camera.y)/scale()});
    const toScreen=e=>{const r=app.canvas.getBoundingClientRect();return {x:e.clientX-r.left,y:e.clientY-r.top};};
    const snap=p=>({x:Math.round(p.x*4)/4,y:Math.round(p.y*4)/4});
    const label=(value,p,color=0xcbd5e1)=>{
        const t=new Text({text:String(value),style:{fontFamily:'Arial',fontSize:13,fill:color,fontWeight:'600',stroke:{color:0x101c26,width:4}}});
        t.anchor.set(.5);t.scale.set(1/scale());t.position.set(p.x,p.y);labels.addChild(t);
    };
    const rotated=(e,x,y)=>{const a=e.angle*Math.PI/180;return {x:e.a.x+x*Math.cos(a)-y*Math.sin(a),y:e.a.y+x*Math.sin(a)+y*Math.cos(a)};};
    function drawArtwork(g,e,art){
        const d=dimension(e);
        for(const shape of art)polygon(g,shape.points.map(([rawX,rawY])=>{
            let x=rawX,y=rawY;
            const severity=(e.damage||0)/100,crush=.34*severity;
            if(e.damageZone==='front'&&x>.18)x-=crush*((x-.18)/.32);
            if(e.damageZone==='rear'&&x<-.18)x+=crush*((-x-.18)/.32);
            if(e.damageZone==='left'&&y<-.18)y+=crush*((-y-.18)/.32);
            if(e.damageZone==='right'&&y>.18)y-=crush*((y-.18)/.32);
            return rotated(e,x*d.l,y*d.w);
        }),shape.color);
    }
    function box(g,e,l,w,color){
        polygon(g,[rotated(e,-l/2,-w/2),rotated(e,l/2,-w/2),rotated(e,l/2,w/2),rotated(e,-l/2,w/2)],color);
    }
    function roadLine(g,e,offset,color,width,dashed=false){
        const d=len(e.a,e.b),nx=-(e.b.y-e.a.y)/d,ny=(e.b.x-e.a.x)/d;
        const a={x:e.a.x+nx*offset,y:e.a.y+ny*offset},b={x:e.b.x+nx*offset,y:e.b.y+ny*offset};
        if(!dashed){line(g,a,b,color,width);return;}
        for(let i=0;i<d;i+=5){const j=Math.min(i+2.7,d);line(g,{x:a.x+(b.x-a.x)*i/d,y:a.y+(b.y-a.y)*i/d},{x:a.x+(b.x-a.x)*j/d,y:a.y+(b.y-a.y)*j/d},color,width);}
    }
    function clippedIntervals(a,b,e,neighbors){
        const blocks=[];
        const dx=b.x-a.x,dy=b.y-a.y;
        for(const other of neighbors){
            if(other.id===e.id)continue;
            const l=len(other.a,other.b),ux=(other.b.x-other.a.x)/l,uy=(other.b.y-other.a.y)/l;
            if(Math.abs(dx*uy-dy*ux)/Math.max(.0001,Math.hypot(dx,dy))<.12)continue;
            const ax=a.x-other.a.x,ay=a.y-other.a.y;
            let lo=0,hi=1;
            const limits=[[ax*ux+ay*uy,dx*ux+dy*uy,0,l],[-ax*uy+ay*ux,-dx*uy+dy*ux,-roadWidth(other)/2,roadWidth(other)/2]];
            for(const [p,d,min,max] of limits){
                if(Math.abs(d)<.000001){if(p<min||p>max){lo=1;hi=0;break;}continue;}
                const t1=(min-p)/d,t2=(max-p)/d;
                lo=Math.max(lo,Math.min(t1,t2));hi=Math.min(hi,Math.max(t1,t2));
            }
            if(hi>lo)blocks.push([lo,hi]);
        }
        blocks.sort((a,b)=>a[0]-b[0]);
        let start=0;const visible=[];
        for(const [lo,hi] of blocks){if(lo>start)visible.push([start,lo]);start=Math.max(start,hi);}
        if(start<1)visible.push([start,1]);
        return visible;
    }
    function roadMarks(e,offset,color,style,neighbors,startT=0,endT=1){
        if(style==='none')return;
        const length=len(e.a,e.b),ux=(e.b.x-e.a.x)/length,uy=(e.b.y-e.a.y)/length;
        const a={x:e.a.x-uy*offset,y:e.a.y+ux*offset},b={x:e.b.x-uy*offset,y:e.b.y+ux*offset};
        const segment=(i,j)=>line(markings,{x:a.x+ux*i,y:a.y+uy*i},{x:a.x+ux*j,y:a.y+uy*j},color,.11);
        for(const interval of clippedIntervals(a,b,e,neighbors)){
            const from=Math.max(interval[0],startT),to=Math.min(interval[1],endT);if(to<=from)continue;
            if(style==='solid'){segment(from*length,to*length);continue;}
            for(let i=Math.floor(from*length/5)*5;i<to*length;i+=5){
                const start=Math.max(i,from*length),end=Math.min(i+2.7,to*length);
                if(end>start)segment(start,end);
            }
        }
    }
    function directionalArrow(e,offset,direction,neighbors){
        if(direction==='shared')return;
        const d=len(e.a,e.b),ux=(e.b.x-e.a.x)/d,uy=(e.b.y-e.a.y)/d,sgn=direction==='forward'?1:-1;
        const a={x:e.a.x-uy*offset,y:e.a.y+ux*offset},b={x:e.b.x-uy*offset,y:e.b.y+ux*offset};
        for(const [lo,hi] of clippedIntervals(a,b,e,neighbors)){
            if((hi-lo)*d<5)continue;
            const t=(lo+hi)/2,p={x:a.x+(b.x-a.x)*t,y:a.y+(b.y-a.y)*t};
            const front={x:p.x+ux*sgn*.85,y:p.y+uy*sgn*.85},back={x:p.x-ux*sgn*.85,y:p.y-uy*sgn*.85};
            line(markings,back,front,0xd8e2eb,.14);
            line(markings,front,{x:front.x-ux*sgn*.55-uy*.36,y:front.y-uy*sgn*.55+ux*.36},0xd8e2eb,.14);
            line(markings,front,{x:front.x-ux*sgn*.55+uy*.36,y:front.y-uy*sgn*.55-ux*.36},0xd8e2eb,.14);
        }
    }
    function edgeWithAux(e,side,neighbors){
        const index=side==='left'?0:1,sgn=side==='left'?-1:1,half=roadWidth(e)/2,breaks=profileBreaks(e);
        for(let i=0;i<breaks.length-1;i++){
            const a=breaks[i],b=breaks[i+1],mid=(a+b)/2;
            const active=totalAuxWidth(e,side,mid)>.01;
            roadMarks(e,sgn*(half-.14),0xf1f5f9,active?'dashed':e.edges[index],neighbors,a,b);
            if(active){
                const x=roadPoint(e,a,sgn*(half+totalAuxWidth(e,side,a)-.14)),y=roadPoint(e,b,sgn*(half+totalAuxWidth(e,side,b)-.14));
                if(len(x,y)>.001)for(const [lo,hi] of clippedIntervals(x,y,e,neighbors))line(markings,{x:x.x+(y.x-x.x)*lo,y:x.y+(y.y-x.y)*lo},{x:x.x+(y.x-x.x)*hi,y:x.y+(y.y-x.y)*hi},0xf1f5f9,.12);
            }
        }
    }
    function roadFill(g,e,width,color){
        const d=len(e.a,e.b),nx=-(e.b.y-e.a.y)/d*width/2,ny=(e.b.x-e.a.x)/d*width/2;
        polygon(g,[{x:e.a.x+nx,y:e.a.y+ny},{x:e.b.x+nx,y:e.b.y+ny},{x:e.b.x-nx,y:e.b.y-ny},{x:e.a.x-nx,y:e.a.y-ny}],color);
    }
    const headingHandle=e=>rotated(e,dimension(e).l/2+24/scale(),0);
    function drawHud(){
        hudGraphics.clear();for(const t of hudLabels.removeChildren())t.destroy();
        const {w,h}=screenSize();
        if(w<120||h<80)return;
        const text=(value,x,y)=>{
            const t=new Text({text:value,style:{fontFamily:'Arial',fontSize:13,fontWeight:'600',fill:0xe2e8f0,stroke:{color:0x101c26,width:4}}});
            t.anchor.set(.5);t.position.set(x,y);hudLabels.addChild(t);
        };
        const candidates=[.5,1,2,5,10,20,50,100,200],meters=candidates.filter(m=>m*scale()<=100).at(-1)||.5;
        const width=meters*scale(),x=15,y=h-16;
        line(hudGraphics,{x,y},{x:x+width,y},0xe2e8f0,2.5);
        line(hudGraphics,{x,y:y-5},{x,y:y+5},0xe2e8f0,2);
        line(hudGraphics,{x:x+width,y:y-5},{x:x+width,y:y+5},0xe2e8f0,2);
        text(meters+' m',x+width/2,y-13);
        if(Number.isFinite(scene.northAngle)){
            const angle=(scene.northAngle-90)*Math.PI/180,cx=w-45,cy=44,tip={x:cx+Math.cos(angle)*21,y:cy+Math.sin(angle)*21},back={x:cx-Math.cos(angle)*13,y:cy-Math.sin(angle)*13};
            line(hudGraphics,back,tip,0xe2e8f0,2.5);
            for(const sign of [-1,1])line(hudGraphics,tip,{x:tip.x-Math.cos(angle)*9+Math.sin(angle)*7*sign,y:tip.y-Math.sin(angle)*9-Math.cos(angle)*7*sign},0xe2e8f0,2.5);
            text('N',cx+Math.cos(angle)*31,cy+Math.sin(angle)*31);
        }
    }
    function draw(){
        world.position.set(camera.x,camera.y);world.scale.set(scale());
        for(const g of [objects,overlay])g.clear();
        for(const t of labels.removeChildren())t.destroy();
        const s=screenSize(),lo=toWorld({x:0,y:0}),hi=toWorld({x:s.w,y:s.h});
        const step=camera.zoom<.5?10:5;$('ev-grid-size').textContent='Cuadrícula: '+step+' m';
        if(drag?.id&&!simulation)plans=motionPlans(participants(),proposal());
        const key=[camera.x,camera.y,camera.zoom,s.w,s.h,scene.routeVisibility,selected].join('/');
        const rebuild=!simulation||staticView!==key;
        staticView=simulation?key:'';
        if(rebuild){
        for(const g of [grid,roads,markings,paths])g.clear();
        for(let x=Math.floor(lo.x/step)*step;x<hi.x;x+=step)line(grid,{x,y:lo.y},{x,y:hi.y},0x324657,x===0?2/scale():1/scale(),.55);
        for(let y=Math.floor(lo.y/step)*step;y<hi.y;y+=step)line(grid,{x:lo.x,y},{x:hi.x,y},0x324657,y===0?2/scale():1/scale(),.55);
        const rails=scene.elements.filter(e=>e.kind==='rail');
        const roadElements=sceneRoads().sort((a,b)=>(a.surfacePriority||0)-(b.surfacePriority||0));
        const junctions=scene.elements.filter(e=>e.kind==='junction'),markingNeighbors=[...roadElements,...junctions];
        for(const rail of rails){
            const dx=rail.b.x-rail.a.x,dy=rail.b.y-rail.a.y,d=Math.hypot(dx,dy),nx=-dy/d,ny=dx/d;
            for(let t=0;t<d;t+=1.8){const x=rail.a.x+dx*t/d,y=rail.a.y+dy*t/d;line(roads,{x:x+nx*.8,y:y+ny*.8},{x:x-nx*.8,y:y-ny*.8},0x927b60,.13);}
            for(const o of [-.72,.72])line(roads,{x:rail.a.x+nx*o,y:rail.a.y+ny*o},{x:rail.b.x+nx*o,y:rail.b.y+ny*o},0xaeb7bb,.2);
            label('Vía férrea · '+rail.direction+' · '+rail.speed+' km/h',centerOf(rail),0xd6c49c);
        }
        for(const e of roadElements)if(e.sidewalk)polygon(roads,profilePoints(e,true,1),0x85939a);
        for(let i=0;i<roadElements.length;i++){
            const e=roadElements[i];
            for(let j=i+1;j<roadElements.length;j++){
                const other=roadElements[j];
                for(const a of [e.a,e.b])for(const b of [other.a,other.b])if(len(a,b)<.05)roads.circle((a.x+b.x)/2,(a.y+b.y)/2,Math.max(roadWidth(e),roadWidth(other))/2).fill(roadSurface(other).color);
            }
        }
        for(const e of roadElements)if(e.shoulderLeft||e.shoulderRight)polygon(roads,profilePoints(e,true),0x656e75);
        for(const e of junctions)roadFill(roads,e,e.width,roadSurface(e).color);
        for(const e of roadElements)polygon(roads,profilePoints(e),roadSurface(e).color);
        for(const e of scene.elements.filter(e=>e.kind==='median')){
            polygon(roads,medianPoints(e),0x8c9690);
            polygon(roads,medianPoints(e,.22),0x375941);
        }
        for(const e of roadElements){
            const w=roadWidth(e);
            edgeWithAux(e,'left',markingNeighbors);
            edgeWithAux(e,'right',markingNeighbors);
            for(let i=1;i<e.lanes;i++){
                const offset=-w/2+i*e.laneWidth,style=e.dividers[i-1],color=e.directions[i-1]!==e.directions[i]?0xf5ce66:0xe2e8f0;
                if(style==='double'||style==='solid_dashed'||style==='dashed_solid'){
                    roadMarks(e,offset-.13,color,style==='dashed_solid'?'dashed':'solid',markingNeighbors);
                    roadMarks(e,offset+.13,color,style==='solid_dashed'?'dashed':'solid',markingNeighbors);
                }else roadMarks(e,offset,color,style,markingNeighbors);
            }
            if(e.showArrows!==false)for(let i=0;i<e.lanes;i++)directionalArrow(e,-w/2+(i+.5)*e.laneWidth,e.directions[i],markingNeighbors);
        }
        }
        for(const e of sceneRoads()){
            if(canLabel(e))label(e.name,{x:e.a.x+(e.b.x-e.a.x)*.25,y:e.a.y+(e.b.y-e.a.y)*.25});
        }
        const vehicles=participants(),vehicleIndex=new Map(vehicles.map((e,i)=>[e.id,i])),contactIndex=new Map(contacts().map((e,i)=>[e.id,i]));
        if(rebuild&&simulation?.mode!=='physics'&&scene.routeVisibility!=='none'){
            for(const [i,e] of vehicles.entries()){
                const plan=plans.get(e.id);
                if(!plan||plan.frames.length<2||(scene.routeVisibility==='selected'&&e.id!==selected))continue;
                const color=routeColor(i),frames=plan.frames,active=e.id===selected;
                const thickness=(active?3.2:2.3)/scale();
                for(let j=1;j<frames.length;j++)line(paths,frames[j-1],frames[j],color,thickness,.9);
                for(const [j,p] of frames.entries()){
                    if(plan.speed!=null&&j&&j!==frames.length-1)continue;
                    paths.circle(p.x,p.y,(j===0||j===frames.length-1?4.5:3)/scale()).fill(color);
                    if(!exportClean&&!simulation&&active&&tool==='route'&&j===frames.length-1)label(p.time.toFixed(1)+' s',{x:p.x,y:p.y-16/scale()},color);
                }
            }
        }
        for(const source of scene.elements){
            if(source.kind==='road'||source.kind==='rail'||source.kind==='median'||source.kind==='junction')continue;
            let e=source;
            const body=simulation?.bodies?.get(e.id);
            if(body)e={...e,a:{x:body.position.x/20,y:body.position.y/20},angle:body.angle*180/Math.PI};
            else if(simulation?.mode==='route'&&vehicleKinds.has(e.kind))e={...e,...plans.get(e.id).pose(elapsed)};
            if(vehicleKinds.has(e.kind)){
                if(e.kind==='train'){
                    const count=e.wagons||0,car=e.wagonLength||12,total=dimension(e).l;
                    box(objects,e,total,dimension(e).w,0x334454);
                    for(let i=0;i<=count;i++){const x=total/2-(i+.5)*Math.min(car,total/(count+1));box(objects,{...e,a:rotated(e,x,0)},Math.min(car,total/(count+1))-.25,dimension(e).w-.35,i===0?0xd5d9d7:0x65798a);}
                    for(let i=0;i<=count+1;i++){const x=total/2-i*total/(count+1),q=rotated(e,x,0),a=rotated(e,x,-dimension(e).w/2),b=rotated(e,x,dimension(e).w/2);line(objects,a,b,0x202b34,.15);}
                }else drawArtwork(objects,e,vehicleArtwork(vehicleSpec(e.model,e.kind),e.color));

                if(canLabel(source)){
                    const i=vehicleIndex.get(source.id),labelText=scene.labelMode==='all'?routeNumber(i)+' · '+e.name:routeNumber(i);
                    label(labelText,{x:e.a.x,y:e.a.y-dimension(e).w/2-14/scale()},routeColor(i));
                }
            }else if(e.kind==='building'){
                drawArtwork(objects,e,buildingArtwork(e.buildingType,e.color));
            }else if(e.kind==='crosswalk'){
                for(let i=-3;i<=3;i++)box(objects,{...e,a:rotated(e,0,i*.72)},2.5,.42,0xe2e8f0);
            }else if(e.kind==='sign'){
                objects.circle(e.a.x,e.a.y,.7).fill(0xf5ce66).stroke({color:0x101c26,width:.12});
                label('!',e.a,0x111827);
                if(canLabel(e))label(e.name,{x:e.a.x,y:e.a.y-1.3});
            }else if(e.kind==='contact'){
                const r=11/scale(),col=0xfbbf24;
                overlay.circle(e.a.x,e.a.y,r).stroke({color:col,width:2/scale()});
                line(overlay,{x:e.a.x-r,y:e.a.y},{x:e.a.x+r,y:e.a.y},col,2/scale());
                line(overlay,{x:e.a.x,y:e.a.y-r},{x:e.a.x,y:e.a.y+r},col,2/scale());
                if(canLabel(e)||scene.labelMode==='participants')label(contactNumber(contactIndex.get(e.id))+(scene.labelMode==='all'?' · '+e.name:''),{x:e.a.x,y:e.a.y-23/scale()},col);
            }else if(e.kind==='note'){
                objects.circle(e.a.x,e.a.y,.45).fill(0x38bdf8);
                label(e.description||e.name,{x:e.a.x,y:e.a.y-1.25},0x7dd3fc);
            }else if(e.kind==='measure'){
                line(objects,e.a,e.b,0x38bdf8,.11);
                for(const p of [e.a,e.b])objects.circle(p.x,p.y,.18).fill(0x38bdf8);
                label(len(e.a,e.b).toFixed(2)+' m',centerOf(e),0x7dd3fc);
            }
        }
        const current=selectedElement();
        if(current&&!simulation&&!exportClean){
            if(current.kind==='road'||current.kind==='rail'||current.kind==='median'||current.kind==='junction'){
                const outline=current.kind==='road'?profilePoints(current,true):current.kind==='junction'?profilePoints({...current,lanes:1,laneWidth:current.width,aux:[],shoulderLeft:0,shoulderRight:0}):current.kind==='rail'?[]:medianPoints(current);
                for(let i=0;i<outline.length;i++)line(overlay,outline[i],outline[(i+1)%outline.length],0x38bdf8,.14);
            }
            for(const p of current.b?[current.a,current.b]:[current.a])overlay.circle(p.x,p.y,Math.max(.6,8/scale())).stroke({color:0x38bdf8,width:2/scale()});
            if(current.kind==='train'){field(props,'Vagones','number',current.wagons,v=>current.wagons=Math.round(finite(v,2,0,40)),{min:0,max:40,step:1});field(props,'Longitud total del tren (m)','number',current.length,v=>current.length=finite(v,24,8,500),{min:8,max:500,step:1});dropdown(props,'Sentido','direction' in current?current.direction:'forward',{forward:'Hacia adelante',reverse:'En reversa'},v=>current.direction=v);field(props,'Velocidad (km/h)','number',current.driveSpeed,v=>current.driveSpeed=finite(v,40,0,200),{min:0,max:200,step:1});}
            if(current.kind==='road'){
                label('A',current.a,0x7dd3fc);label('B',current.b,0x7dd3fc);
                if(camera.zoom>=.45)for(const aux of current.aux){
                    const t=(aux.start+aux.end)/200,offset=(aux.side==='left'?-1:1)*(roadWidth(current)/2+auxWidthAt(aux,t)/2);
                    label(auxTypes[aux.type],roadPoint(current,t,offset),0x7dd3fc);
                }
            }
            if(current.kind==='median'||current.kind==='junction'||current.kind==='building'||current.kind==='rail')label(current.name,centerOf(current),0x7dd3fc);
            if(vehicleKinds.has(current.kind)||current.kind==='building'){
                const d=dimension(current),outline=[rotated(current,-d.l/2,-d.w/2),rotated(current,d.l/2,-d.w/2),rotated(current,d.l/2,d.w/2),rotated(current,-d.l/2,d.w/2)];
                for(let i=0;i<outline.length;i++)line(overlay,outline[i],outline[(i+1)%outline.length],0x38bdf8,.11);
                if(vehicleKinds.has(current.kind)&&tool==='select'){
                    const front=rotated(current,d.l/2,0),handle=headingHandle(current);
                    line(overlay,front,handle,0x7dd3fc,2/scale());
                    overlay.circle(handle.x,handle.y,8/scale()).fill(0x16465d).stroke({color:0x7dd3fc,width:2/scale()});
                    label('Frente',{x:handle.x,y:handle.y-16/scale()},0x7dd3fc);
                }
            }
        }
        if(!exportClean&&pending&&hover&&len(pending,hover)>.1){line(overlay,pending,hover,0x7dd3fc,2/scale());label(len(pending,hover).toFixed(2)+' m',{x:(pending.x+hover.x)/2,y:(pending.y+hover.y)/2},0x7dd3fc);}
        $('ev-zoom').textContent=Math.round(camera.zoom*100)+'%';drawHud();
    }
    function field(container,labelText,type,value,change,options={}){
        const label=document.createElement('label');label.textContent=labelText;
        const input=document.createElement('input');input.type=type;
        if(type==='checkbox')input.checked=Boolean(value);else input.value=value;
        for(const [key,val] of Object.entries(options))input[key]=val;
        input.addEventListener('change',()=>{if(simulation)return;before();change(type==='checkbox'?input.checked:type==='number'?input.valueAsNumber:input.value);changed();refresh();});
        label.appendChild(input);container.appendChild(label);
    }
    function dropdown(container,labelText,value,choices,change){
        const label=document.createElement('label');label.textContent=labelText;
        const input=document.createElement('select');
        for(const [key,name] of Object.entries(choices))input.add(new Option(name,key));
        input.value=value;
        input.addEventListener('change',()=>{if(simulation)return;before();change(input.value);changed();refresh();});
        label.appendChild(input);container.appendChild(label);
    }
    function listFolder(target,key,title,children,openDefault){
        const details=document.createElement('details');details.className='ev-folder';details.dataset.folder=key;
        const summary=document.createElement('summary');summary.textContent=title;details.appendChild(summary);
        const body=document.createElement('div');body.className='ev-folder-body';details.appendChild(body);
        details.open=folderState.has(key)?folderState.get(key):openDefault;
        details.ontoggle=()=>folderState.set(key,details.open);
        children(body);target.appendChild(details);
        return details;
    }
    function renderFolders(list){
        for(const old of list.querySelectorAll('details[data-folder]'))folderState.set(old.dataset.folder,old.open);
        list.replaceChildren();
        const groups=new Map();
        for(const e of scene.elements){
            const key=e.folderId||'project';
            if(!groups.has(key))groups.set(key,{name:e.folderId?e.folderName||'Escenario':'Elementos del proyecto',items:[]});
            groups.get(key).items.push(e);
        }
        for(const [key,group] of groups){
            const selectedInside=group.items.some(e=>e.id===selected);
            const parent=listFolder(list,key,group.name+' ('+group.items.length+')',body=>{
                const categories=new Map();
                for(const e of group.items){const category=categoryOf(e);if(!categories.has(category))categories.set(category,[]);categories.get(category).push(e);}
                for(const [name,items] of categories){
                    const hasSelection=items.some(e=>e.id===selected);
                    const child=listFolder(body,key+'::'+name,name+' ('+items.length+')',inner=>{
                        for(const e of items){
                            const button=document.createElement('button');button.type='button';button.className='ev-object'+(e.id===selected?' active':'');
                            button.textContent=e.name;button.title=e.name;
                            button.onclick=()=>{if(simulation)return;selected=e.id;setTool('select');refresh();};
                            inner.appendChild(button);
                        }
                    },hasSelection||name==='Vehículos');
                    if(hasSelection)child.open=true;
                }
            },true);
            if(selectedInside)parent.open=true;
        }
        if(!groups.size){const p=document.createElement('p');p.className='ev-model-note';p.textContent='Agrega o inserta elementos para comenzar.';list.appendChild(p);}
    }
    function updateRouteControls(){
        const active=tool==='route'&&!simulation,button=$('ev-route-add');
        button.classList.toggle('active',active);button.setAttribute('aria-pressed',String(active));
        button.textContent=active?'Terminar recorrido':'Marcar recorrido';
        $('ev-route-instruction').textContent=active?'Haz clic en las posiciones observadas, una tras otra. Cuando termines, pulsa Terminar recorrido.':'La posición del vehículo en el plano es el inicio. Marca las posiciones siguientes. El tiempo avanza 1 s por punto como referencia; corrígelo con tus registros.';
        const e=selectedElement(),manual=e&&vehicleKinds.has(e.kind)&&headingModeFor(e)==='recorded';
        if(e&&plans.get(e.id)?.speed!=null)$('ev-route-instruction').textContent='Marca la ruta en orden. La duración se calcula por distancia y velocidad. El trazado manual desactiva la propuesta recta.';
        $('ev-route-angle-field').hidden=!manual;
        $('ev-route-angle').disabled=Boolean(simulation)||!manual;
    }
    function renderRoutePanel(current){
        const panel=$('ev-route-panel'),list=$('ev-route-list'),picker=$('ev-route-vehicle'),legend=$('ev-route-legend');
        picker.replaceChildren(new Option('Selecciona un vehículo',''));legend.replaceChildren();
        const vehicles=participants();
        $('ev-route-view').value=scene.routeVisibility;
        $('ev-contact-add').disabled=Boolean(simulation);
        for(const [i,e] of vehicles.entries()){
            const name=routeNumber(i)+' · '+e.name;
            picker.add(new Option(name,e.id));
            const button=document.createElement('button');button.type='button';button.className='ev-route-person'+(e.id===selected?' active':'');button.disabled=Boolean(simulation);
            const swatch=document.createElement('span');swatch.className='ev-route-swatch';swatch.style.backgroundColor='#'+routeColor(i).toString(16).padStart(6,'0');
            const info=document.createElement('span');info.className='ev-route-person-text';info.textContent=name;
            const count=document.createElement('small');count.textContent=routeStatus(e);info.appendChild(count);
            button.append(swatch,info);button.onclick=()=>openVehicleRoute(e.id);legend.appendChild(button);
        }
        legend.hidden=!vehicles.length;
        picker.disabled=Boolean(simulation)||!vehicles.length;picker.hidden=!vehicles.length;
        panel.hidden=!current||!vehicleKinds.has(current.kind);
        $('ev-route-empty').hidden=!panel.hidden;
        picker.value=panel.hidden?'':current.id;
        if(panel.hidden){routeDisplayId=null;return;}
        const plan=plans.get(current.id);
        $('ev-drive-speed').value=plan.speed??'';
        $('ev-round').checked=current.roundTurns!==false;
        $('ev-drive-info').textContent=plan.speed==null?'Reproducción por tiempos originales.':!plan.speed?'Vehículo detenido.':plan.frames.length<2?'Marca un recorrido o elige un encuentro.':(plan.direct?'Recta propuesta':'Ruta simulada')+' · '+plan.length.toFixed(1)+' m · '+(plan.duration-plan.delay).toFixed(2)+' s de marcha';
        $('ev-route-time').parentNode&&($('ev-route-time').parentNode.hidden=plan.speed!=null);
        const count=normalizeRoute(current.route).length;
        $('ev-route-progress').textContent=count?count+' '+(count===1?'posición añadida':'posiciones añadidas'):'Posición inicial lista';
        $('ev-observed-speed').value=current.observedSpeed??'';
        $('ev-speed-source').value=current.speedSource||'';
        $('ev-route-source').value=current.routeSource||'';
        $('ev-initial-angle').value=normalizeHeading(current.angle).toFixed(1);
        $('ev-heading-mode').value=headingModeFor(current);
        if(routeDisplayId!==current.id){
            routeDisplayId=current.id;
            $('ev-route-time').value=Math.min(600,(current.route?.at(-1)?.time||0)+1).toFixed(1);
            $('ev-route-angle').value=normalizeHeading(current.route?.at(-1)?.angle??current.angle).toFixed(1);
        }
        for(const input of panel.querySelectorAll('input,button,select'))input.disabled=Boolean(simulation);
        updateRouteControls();
        list.replaceChildren();
        const start=document.createElement('div');start.className='ev-route-row';
        const startText=document.createElement('span');startText.textContent='0.0 s · Inicio';
        const viewStart=document.createElement('button');viewStart.type='button';viewStart.textContent='Ver';viewStart.onclick=()=>focusPoint(current.a);
        start.append(startText,viewStart);list.appendChild(start);
        $('ev-route-clear').disabled=Boolean(simulation)||!count;
        $('ev-route-fit').disabled=false;
        for(const p of normalizeRoute(current.route)){
            const row=document.createElement('div');row.className='ev-route-row';
            const caption=document.createElement('span');caption.textContent=plan.speed==null?p.time.toFixed(2)+' s':'Punto '+list.children.length;
            const view=document.createElement('button');view.type='button';view.textContent='Ver';view.onclick=()=>focusPoint(p);
            const edit=document.createElement('button');edit.type='button';edit.textContent='Ajustar';edit.disabled=Boolean(simulation);
            edit.onclick=()=>{focusPoint(p);$('ev-route-time').value=p.time;$('ev-route-angle').value=normalizeHeading(p.angle);setTool('route');routeEditOnce=true;updateRouteControls();};
            const remove=document.createElement('button');remove.type='button';remove.textContent='Quitar';remove.disabled=Boolean(simulation);
            remove.onclick=()=>{before();current.route=normalizeRoute(current.route).filter(x=>x.time!==p.time);routeDisplayId=null;changed();refresh();};
            const angleButton=document.createElement('button');angleButton.type='button';angleButton.textContent='Giro';angleButton.disabled=Boolean(simulation);
            const form=document.createElement('div');form.className='ev-point-angle';form.hidden=true;
            const angleLabel=document.createElement('label');angleLabel.textContent='Orientación registrada (°)';
            const angleInput=document.createElement('input');angleInput.type='number';angleInput.min=-360;angleInput.max=360;angleInput.step=.1;angleInput.value=normalizeHeading(p.angle).toFixed(1);
            const apply=document.createElement('button');apply.type='button';apply.textContent='Aplicar';
            angleLabel.appendChild(angleInput);form.append(angleLabel,apply);
            angleButton.onclick=()=>{form.hidden=!form.hidden;if(!form.hidden)angleInput.focus();};
            apply.onclick=()=>{
                const value=Number(angleInput.value);if(simulation||angleInput.value===''||!Number.isFinite(value)||Math.abs(value)>360)return;
                before();current.route=normalizeRoute(current.route).map(x=>x.time===p.time?{...x,angle:normalizeHeading(value)}:x);current.headingMode='recorded';clearPair(current);current.driveSpeed=null;changed();refresh();
            };
            row.append(caption,view,edit,angleButton,remove,form);list.appendChild(row);
        }
    }
    function renderContactPanel(current){
        const records=contacts(),vehicles=participants(),list=$('ev-contact-records'),linkedList=$('ev-contact-participants');
        if(current?.kind==='contact')contactFocus=current.id;
        const record=activeContact();contactFocus=record?.id||null;
        list.replaceChildren(new Option('Seleccionar contacto',''));
        for(const [i,e] of records.entries())list.add(new Option(contactNumber(i)+' · '+e.name,e.id));
        list.value=record?.id||'';list.disabled=Boolean(simulation)||!records.length;
        $('ev-contact-empty').hidden=Boolean(record);
        $('ev-contact-record').hidden=!record;
        $('ev-contact-new').disabled=Boolean(simulation);
        if(!record)return;
        $('ev-auto').textContent=record.proposal?'Quitar propuesta y ver originales':'Generar dos rutas rectas';
        $('ev-contact-name').value=record.name;
        $('ev-contact-time').value=record.contactTime??'';
        $('ev-contact-source').value=record.description||'';
        for(const el of $('ev-contact-record').querySelectorAll('input,button,textarea'))el.disabled=Boolean(simulation);
        linkedList.replaceChildren();
        const links=new Set(record.participantIds||[]),linked=vehicles.filter(e=>links.has(e.id));
        const recorded=linked.filter(e=>e.route?.length);
        const sourced=recorded.filter(e=>e.routeSource?.trim());
        const missing=[];
        if(linked.length<2)missing.push('Identifica los participantes');
        if(!record.description?.trim())missing.push('Agrega la fuente de la marca');
        if(linked.length>recorded.length)missing.push('Registra los recorridos faltantes');
        if(recorded.length>sourced.length)missing.push('Indica la fuente de los recorridos');
        $('ev-contact-summary').textContent=linked.length+' vinculados · '+recorded.length+' con recorrido';
        $('ev-contact-missing').textContent=missing.length?missing.join(' · ')+'.':'Datos básicos registrados. Pendiente revisión técnica.';
        $('ev-contact-missing').classList.toggle('ev-evidence-complete',!missing.length);
        for(const [i,e] of vehicles.entries()){
            const row=document.createElement('div');row.className='ev-contact-person';
            const labelEl=document.createElement('label');labelEl.className='ev-contact-person-label';
            const check=document.createElement('input');check.type='checkbox';check.checked=links.has(e.id);check.disabled=Boolean(simulation);
            const title=document.createElement('span');title.textContent=routeNumber(i)+' · '+e.name;
            check.onchange=()=>{
                if(simulation)return;
                before();const next=new Set(record.participantIds||[]);
                if(check.checked)next.add(e.id);else next.delete(e.id);
                record.participantIds=[...next];record.proposal=false;changed();refresh();
            };
            labelEl.append(check,title);
            const detail=document.createElement('small');detail.textContent=routeStatus(e);
            const action=document.createElement('button');action.type='button';action.textContent='Velocidad y recorrido';action.disabled=Boolean(simulation)||!links.has(e.id);
            action.onclick=()=>openVehicleRoute(e.id);
            row.append(labelEl,detail,action);linkedList.appendChild(row);
        }
        if(!vehicles.length){
            const text=document.createElement('p');text.className='ev-model-note';text.textContent='Añade los vehículos que se identifiquen en tus registros.';linkedList.appendChild(text);
        }
    }
    function renderSceneReview(){
        $('ev-north-angle').value=scene.northAngle??'';
        $('ev-north-angle').disabled=Boolean(simulation);
        const list=$('ev-scene-review');list.replaceChildren();
        for(const item of reviewScene(scene)){
            const row=document.createElement('div');row.className='ev-review-item';
            const title=document.createElement('strong');title.textContent=item.label;
            const detail=document.createElement('span');detail.textContent=item.detail;
            const state=document.createElement('small');state.textContent=item.ok?'Registrado':'Revisar si corresponde';state.className=item.ok?'ev-review-ok':'ev-review-pending';
            row.append(title,detail,state);list.appendChild(row);
        }
    }
    function refresh(){
        prepareMotion();
        $('ev-name').value=scene.name;
        $('ev-auto-join').checked=scene.autoJoin;
        $('ev-label-mode').value=scene.labelMode;
        $('ev-reference-note').textContent=scene.referenceNote||'';
        $('ev-reference-note').hidden=!scene.referenceNote;
        const current=selectedElement(),props=$('ev-properties'),list=$('ev-objects');
        props.replaceChildren();
        $('ev-selection').textContent=current?current.name:'Sin selección';
        if(inspectorSelection!==selected){
            inspectorSelection=selected;
            if(current)setInspector(vehicleKinds.has(current.kind)?'route':current.kind==='contact'?'contact':'properties');
        }
        $('ev-delete').disabled=!current||Boolean(simulation);
        $('ev-undo').disabled=!history.length||Boolean(simulation);$('ev-redo').disabled=!redoHistory.length||Boolean(simulation);
        if(current){
            field(props,'Nombre','text',current.name,v=>current.name=v.slice(0,100),{maxLength:100});
            const folders=Object.fromEntries(scene.elements.filter(e=>e.folderId).map(e=>[e.folderId,e.folderName||'Escenario']));
            if(Object.keys(folders).length)dropdown(props,'Carpeta',current.folderId||'',{'':'Elementos del proyecto',...folders},v=>{current.folderId=v;current.folderName=folders[v]||'';});
            if(current.kind==='rail'){dropdown(props,'Sentido del tren',current.direction,{forward:'A → B',reverse:'B → A'},v=>current.direction=v);field(props,'Velocidad del tren (km/h)','number',current.speed,v=>current.speed=finite(v,40,0,200),{min:0,max:200,step:1});field(props,'Vagones','number',current.wagons,v=>current.wagons=Math.round(finite(v,4,0,40)),{min:0,max:40,step:1});field(props,'Longitud de vagón (m)','number',current.wagonLength,v=>current.wagonLength=finite(v,12,4,30),{min:4,max:30,step:.5});field(props,'Ancho de vía (m)','number',current.railGauge,v=>current.railGauge=finite(v,1.435,1,2),{min:1,max:2,step:.001});}
            if(current.kind==='train'){field(props,'Vagones','number',current.wagons,v=>current.wagons=Math.round(finite(v,2,0,40)),{min:0,max:40,step:1});field(props,'Longitud total del tren (m)','number',current.length,v=>current.length=finite(v,24,8,500),{min:8,max:500,step:1});dropdown(props,'Sentido','direction' in current?current.direction:'forward',{forward:'Hacia adelante',reverse:'En reversa'},v=>current.direction=v);field(props,'Velocidad (km/h)','number',current.driveSpeed,v=>current.driveSpeed=finite(v,40,0,200),{min:0,max:200,step:1});}
            if(vehicleKinds.has(current.kind)&&current.kind!=='train'){field(props,'Daño visual (%)','number',current.damage||0,v=>current.damage=finite(v,0,0,100),{min:0,max:100,step:5});dropdown(props,'Zona de deformación',current.damageZone||'front',{front:'Frente',rear:'Parte trasera',left:'Lado izquierdo',right:'Lado derecho'},v=>current.damageZone=v);}
            if(current.kind==='road'){
                field(props,'Giro (°)','number',Math.round(roadAngle(current)*10)/10,v=>resizeRoad(current,len(current.a,current.b),finite(v,roadAngle(current),-360,360)),{min:-360,max:360,step:1});
                field(props,'Longitud (m)','number',Math.round(len(current.a,current.b)*100)/100,v=>resizeRoad(current,finite(v,len(current.a,current.b),1,500),roadAngle(current)),{min:1,max:500,step:.5});
                field(props,'Carriles','number',current.lanes,v=>{
                    const previous=clone(current),mode=roadMode(current);
                    current.lanes=Math.round(finite(v,current.lanes,1,8));
                    if(mode==='forward'||mode==='backward'||mode==='two_way'||mode==='shared'){
                        previous.directions=defaultDirections(current.lanes,mode);
                    }
                    roadOptions(current,previous);
                },{min:1,max:8,step:1});
                field(props,'Ancho de carril (m)','number',current.laneWidth,v=>current.laneWidth=finite(v,current.laneWidth,2,5),{min:2,max:5,step:.1});
                field(props,'Banquetas','checkbox',current.sidewalk,v=>current.sidewalk=v);
                field(props,'Mostrar flechas de circulación','checkbox',current.showArrows,v=>current.showArrows=v);
                field(props,'Acotamiento izquierdo (m)','number',current.shoulderLeft,v=>current.shoulderLeft=finite(v,current.shoulderLeft,0,5),{min:0,max:5,step:.1});
                field(props,'Acotamiento derecho (m)','number',current.shoulderRight,v=>current.shoulderRight=finite(v,current.shoulderRight,0,5),{min:0,max:5,step:.1});
                const addAux=document.createElement('button');addAux.type='button';addAux.textContent='+ Carril auxiliar';addAux.disabled=current.aux.length>=4;
                addAux.onclick=()=>{if(simulation||current.aux.length>=4)return;before();current.aux.push(normalizeAux({side:'right',type:'deceleration',start:10,end:45,width:3.2,taper:'start'}));changed();refresh();};
                props.appendChild(addAux);
                current.aux.forEach((aux,index)=>{
                    const group=document.createElement('div');group.className='ev-aux-properties';
                    const title=document.createElement('strong');title.textContent='Carril auxiliar '+(index+1);group.appendChild(title);
                    dropdown(group,'Función',aux.type,auxTypes,v=>aux.type=v);
                    dropdown(group,'Lado respecto de A → B',aux.side,{left:'Izquierdo',right:'Derecho'},v=>aux.side=v);
                    field(group,'Inicio (% desde A)','number',aux.start,v=>aux.start=finite(v,aux.start,0,aux.end-1),{min:0,max:aux.end-1,step:1});
                    field(group,'Fin (% desde A)','number',aux.end,v=>aux.end=finite(v,aux.end,aux.start+1,100),{min:aux.start+1,max:100,step:1});
                    field(group,'Ancho (m)','number',aux.width,v=>aux.width=finite(v,aux.width,1.5,5),{min:1.5,max:5,step:.1});
                    dropdown(group,'Transición de ancho',aux.taper,taperTypes,v=>aux.taper=v);
                    field(group,'Longitud de transición (%)','number',aux.taperPct,v=>aux.taperPct=finite(v,aux.taperPct,5,50),{min:5,max:50,step:5});
                    const remove=document.createElement('button');remove.type='button';remove.textContent='Quitar carril auxiliar';
                    remove.onclick=()=>{if(simulation)return;before();current.aux.splice(index,1);changed();refresh();};group.appendChild(remove);props.appendChild(group);
                });
                dropdown(props,'Material de vía',surfaceType(current.surface),Object.fromEntries(Object.entries(surfaces).map(([key,value])=>[key,value.label])),v=>current.surface=v);
                dropdown(props,'Pavimento en el encuentro',String(current.surfacePriority||0),{'0':'Normal','1':'Prioritario'},v=>current.surfacePriority=Number(v));
                const joinButton=document.createElement('button');joinButton.type='button';joinButton.textContent='Conectar extremos';
                joinButton.onclick=()=>{if(simulation)return;const ends=connectedRoadEnds(current,sceneRoads());if(len(ends.a,current.a)<.001&&len(ends.b,current.b)<.001){status('No hay otra vía lo suficientemente cerca.');return;}before();Object.assign(current,ends);changed();refresh();};
                props.appendChild(joinButton);
                dropdown(props,'Sentido de circulación',roadMode(current),{two_way:'Doble sentido',forward:'Un sentido · A → B',backward:'Un sentido · B → A',shared:'Doble sentido compartido',custom:'Por carril'},v=>{if(v!=='custom')current.directions=defaultDirections(current.lanes,v);});
                for(let i=0;i<current.lanes;i++){
                    dropdown(props,'Carril '+(i+1),current.directions[i],directionLabels,v=>current.directions[i]=v);
                    if(i<current.lanes-1)dropdown(props,'Línea '+(i+1)+' / '+(i+2),current.dividers[i],dividerLabels,v=>current.dividers[i]=v);
                }
                dropdown(props,'Borde izquierdo',current.edges[0],{solid:'Continuo',dashed:'Discontinuo',none:'Sin línea'},v=>current.edges[0]=v);
                dropdown(props,'Borde derecho',current.edges[1],{solid:'Continuo',dashed:'Discontinuo',none:'Sin línea'},v=>current.edges[1]=v);
            }
            if(current.kind==='median'||current.kind==='junction'){
                field(props,current.kind==='median'?'Ancho de camellón (m)':'Ancho de unión (m)','number',current.width,v=>current.width=finite(v,current.width,.5,current.kind==='junction'?40:20),{min:.5,max:current.kind==='junction'?40:20,step:.1});
                if(current.kind==='junction')dropdown(props,'Material de unión',surfaceType(current.surface),Object.fromEntries(Object.entries(surfaces).map(([k,v])=>[k,v.label])),v=>current.surface=v);
                field(props,'Giro (°)','number',Math.round(roadAngle(current)*10)/10,v=>resizeRoad(current,len(current.a,current.b),finite(v,roadAngle(current),-360,360)),{min:-360,max:360,step:1});
                field(props,'Longitud (m)','number',Math.round(len(current.a,current.b)*100)/100,v=>resizeRoad(current,finite(v,len(current.a,current.b),1,500),roadAngle(current)),{min:1,max:500,step:.5});
            }
            if(!current.b&&current.kind!=='contact'){
                field(props,'Orientación inicial (°)','number',current.angle,v=>current.angle=normalizeHeading(Number.isFinite(v)?v:current.angle),{min:-360,max:360,step:1});
            }
            if(vehicleKinds.has(current.kind)&&current.kind!=='train'){
                const spec=vehicleSpec(current.model,current.kind),preview=document.createElement('canvas');preview.width=180;preview.height=85;preview.className='ev-prop-preview';drawThumbnail(preview,vehicleArtwork(spec,current.color),dimension(current).l,dimension(current).w);props.appendChild(preview);
                dropdown(props,'Modelo de vehículo',spec.id,Object.fromEntries(VEHICLE_CATALOG.map(v=>[v.id,v.label])),v=>{const next=vehicleSpec(v);current.model=next.id;current.length=next.length;current.width=next.width;current.color=next.color;});
                field(props,'Longitud (m)','number',dimension(current).l,v=>current.length=finite(v,dimension(current).l,.5,25),{min:.5,max:25,step:.1});
                field(props,'Ancho (m)','number',dimension(current).w,v=>current.width=finite(v,dimension(current).w,.25,4),{min:.25,max:4,step:.05});
                field(props,'Color','color',colorInput(current.color),v=>current.color=parseInt(v.slice(1),16));
                field(props,'Masa supuesta (kg)','number',current.massKg??1500,v=>current.massKg=finite(v,1500,10,80000),{min:10,max:80000,step:1});
                const hint=document.createElement('small');hint.className='ev-model-note';hint.textContent='Modelo genérico. Ajusta las medidas al vehículo real.';props.appendChild(hint);
            }
            if(current.kind==='building'){
                dropdown(props,'Tipo de edificación',current.buildingType,Object.fromEntries(Object.entries(BUILDING_TYPES).map(([key,v])=>[key,v.label])),v=>{const next=buildingSpec(v);current.buildingType=v;current.length=next.length;current.width=next.width;current.color=next.color;});
                field(props,'Longitud (m)','number',dimension(current).l,v=>current.length=finite(v,dimension(current).l,.3,100),{min:.3,max:100,step:.1});
                field(props,'Ancho (m)','number',dimension(current).w,v=>current.width=finite(v,dimension(current).w,.2,100),{min:.2,max:100,step:.1});
                field(props,'Color del techo','color',colorInput(current.color),v=>current.color=parseInt(v.slice(1),16));
            }
            if(current.kind==='note')field(props,'Observación o fuente','text',current.description||'',v=>current.description=v.slice(0,200),{maxLength:200});
            if(current.b){const p=document.createElement('div');p.textContent='Longitud: '+len(current.a,current.b).toFixed(2)+' m';props.appendChild(p);}
        }
        renderFolders(list);
        renderRoutePanel(current);
        renderContactPanel(current);
        renderSceneReview();
        syncPlayback();
        draw();
    }
    const hints={train:'Coloca el tren y configura sus vagones, sentido y velocidad.',rail:'Marca el inicio y el final de la vía férrea.',select:'Selecciona y arrastra un elemento.',pan:'Arrastra para mover la vista.',road:'Marca el inicio y el final de la calle.',median:'Marca los extremos del camellón.',junction:'Marca los extremos del área que unirá el pavimento.',route:'Haz clic en la posición documentada del vehículo.',building:'Haz clic para colocar la edificación.',vehicle:'Haz clic para colocar el vehículo seleccionado.',crosswalk:'Haz clic para colocar un paso peatonal.',sign:'Haz clic para colocar una señal.',car:'Haz clic para colocar un automóvil.',truck:'Haz clic para colocar una camioneta.',measure:'Marca dos puntos para medir.',note:'Haz clic para colocar una observación.',contact:'Marca el lugar del contacto según la evidencia disponible.',moveContact:'Marca la ubicación corregida de este registro.'};
    function setTool(value){
        tool=value;pending=null;hover=null;routeEditOnce=false;
        for(const btn of root.querySelectorAll('[data-tool]'))btn.classList.toggle('active',btn.dataset.tool===value);
        for(const btn of root.querySelectorAll('[data-model]')){const active=value==='vehicle'&&btn.dataset.model===chosenVehicle;btn.classList.toggle('active',active);btn.setAttribute('aria-pressed',String(active));}
        $('ev-help').textContent=hints[value];app.canvas.style.cursor=value==='pan'?'grab':value==='select'?'default':'crosshair';updateRouteControls();
        $('ev-contact-new').classList.toggle('active',value==='contact');$('ev-contact-move').classList.toggle('active',value==='moveContact');draw();
    }
    function hit(p){
        const list=[...scene.elements].reverse();
        return [...list.filter(e=>e.kind!=='road'&&e.kind!=='junction'),...list.filter(e=>e.kind==='road'),...list.filter(e=>e.kind==='junction')].find(e=>{
            if(e.kind==='road'){
                const q=projectOnRoad(p,e),d=len(e.a,e.b),offset=(-(e.b.y-e.a.y)*(p.x-q.x)+(e.b.x-e.a.x)*(p.y-q.y))/d,side=offset<0?'left':'right';
                return len(p,q)<roadWidth(e)/2+totalAuxWidth(e,side,q.t)+(side==='left'?e.shoulderLeft:e.shoulderRight);
            }
            if(e.b)return segmentDistance(p,e.a,e.b)<(e.kind==='median'||e.kind==='junction'?e.width/2:.5);
            const q=local(e,p);
            if(vehicleKinds.has(e.kind)||e.kind==='building'){const d=dimension(e);return Math.abs(q.x)<d.l/2+.2&&Math.abs(q.y)<d.w/2+.2;}
            if(e.kind==='crosswalk')return Math.abs(q.x)<1.5&&Math.abs(q.y)<2.6;
            return len(p,e.a)<1.1;
        });
    }
    function create(kind,a,b){
        if(scene.elements.length>=500){status('Límite de 500 elementos.');return;}
        before();
        const e={kind,id:uid(),name:kinds[kind]+' '+(scene.elements.filter(x=>x.kind===kind).length+1),a,angle:0};
        if(b)e.b=b;
        if(kind==='rail'){Object.assign(e,{direction:'forward',speed:40,wagons:4,wagonLength:12,railGauge:1.435});}
        if(kind==='road'){
            roadOptions(Object.assign(e,{lanes:2,laneWidth:3.5,sidewalk:true,surface:'asphalt',surfacePriority:0}));
            if(scene.autoJoin)Object.assign(e,connectedRoadEnds(e,sceneRoads()));
        }
        if(kind==='median')e.width=3;
        if(kind==='junction')Object.assign(e,{width:10,surface:'asphalt'});
        if(kind==='train'){Object.assign(e,{name:'Tren 1',length:24,width:3.2,wagons:2,wagonLength:12,direction:'forward',damage:0,massKg:100000,driveSpeed:40,route:[],routeSource:'',headingMode:'track',color:0x718096});}
        if(vehicleKinds.has(kind)&&kind!=='train'){
            const spec=vehicleSpec(kind==='vehicle'?chosenVehicle:null,kind);
            Object.assign(e,{model:spec.id,length:spec.length,width:spec.width,color:spec.color,name:spec.label+' '+(scene.elements.filter(x=>vehicleKinds.has(x.kind)).length+1),moving:false,driveSpeed:30,roundTurns:true,route:[],observedSpeed:null,speedSource:'',routeSource:'',headingMode:'track',angle:$('ev-align-vehicle').checked?roadAlignedAngle(a,sceneRoads()):0});
        }
        if(kind==='building'){
            const spec=buildingSpec(chosenBuilding);
            Object.assign(e,{buildingType:chosenBuilding,length:spec.length,width:spec.width,color:spec.color,name:spec.label+' '+(scene.elements.filter(x=>x.kind==='building').length+1)});
        }
        if(kind==='note')e.description='Nueva observación';
        if(kind==='contact'){e.description='';e.contactTime=null;e.participantIds=[];contactFocus=e.id;
            if(participants().length===2){
                for(const c of contacts())c.proposal=false;
                e.participantIds=participants().map(v=>v.id);e.proposal=true;
                e.name='Encuentro propuesto';scene.routeVisibility='all';
            }}
        scene.elements.push(e);selected=e.id;if(vehicleKinds.has(kind))setTool('select');changed();refresh();
    }
    app.canvas.addEventListener('pointerdown',event=>{
        const p=toScreen(event),w=toWorld(p);
        if(tool==='pan'||event.button===1||event.button===2){drag={camera:true,p,x:camera.x,y:camera.y};app.canvas.setPointerCapture(event.pointerId);return;}
        if(simulation||event.button!==0)return;
        if(tool==='route'){
            const e=selectedElement(),time=Number($('ev-route-time').value);let angle=Number($('ev-route-angle').value);
            if(!e||!vehicleKinds.has(e.kind)||!Number.isFinite(time)||time<=0||time>600||!Number.isFinite(angle)||angle< -360||angle>360){status('Selecciona un vehículo y escribe tiempo y orientación válidos.');return;}
            const t=Math.round(time*100)/100,frames=routePoints(e),old=normalizeRoute(e.route).filter(p=>p.time!==t);
            if(old.length>=MAX_ROUTE_POINTS){status('Límite de posiciones documentadas.');return;}
            const q=snap(w);
            const mode=headingModeFor(e);
            if(mode!=='recorded'){
                const previous=frames.filter(p=>p.time<t).at(-1)||frames[0];
                angle=len(previous,q)>.01?normalizeHeading(Math.atan2(q.y-previous.y,q.x-previous.x)*180/Math.PI+(mode==='reverse'?180:0)):previous.angle;
            }
            before();clearPair(e);e.route=normalizeRoute([...old,{time:t,x:q.x,y:q.y,angle}]);
            const next=Math.max(t,e.route.at(-1)?.time||0)+1;
            $('ev-route-time').value=Math.min(600,next).toFixed(2);
            if(routeEditOnce||next>600)setTool('select');
            changed();refresh();
            if(tool==='route')$('ev-help').textContent='Posición añadida. Marca otra o termina el recorrido.';
            return;
        }
        if(tool==='road'||tool==='rail'||tool==='measure'||tool==='median'||tool==='junction'){
            if(tool==='rail'&&!pending){pending=snap(w);hover=pending;draw();return;}
            const q=tool==='road'?snapConnection(snap(w),pending,null):snap(w);
            if(!pending){pending=q;hover=q;draw();return;}
            if(len(pending,q)<.25)return;
            const a=pending;pending=null;hover=null;create(tool,a,q);return;
        }
        if(tool==='contact'){
            const q=snap(w),near=contacts().find(e=>len(e.a,q)<=Math.max(.4,16/scale()));
            if(near){selected=near.id;contactFocus=near.id;if(!near.proposal&&participants().length===2){before();for(const c of contacts())c.proposal=false;near.proposal=true;near.participantIds=participants().map(v=>v.id);scene.routeVisibility='all';changed();}setTool('select');refresh();setInspector('contact');status('Se seleccionó la marca existente. No se añadió una duplicada.');return;}
            create(tool,q);setTool('select');setInspector('contact');return;
        }
        if(tool==='moveContact'){
            const record=activeContact();if(!record){setTool('select');return;}
            before();record.a=snap(w);selected=record.id;setTool('select');changed();refresh();setInspector('contact');return;
        }
        if(tool!=='select'){create(tool,snap(w));return;}
        const active=selectedElement();
        if(active&&vehicleKinds.has(active.kind)&&len(w,headingHandle(active))<=12/scale()){
            drag={id:active.id,rotation:true,p:w,original:clone(active),snapshot:clone(scene),moved:false};app.canvas.setPointerCapture(event.pointerId);return;
        }
        if(active?.b){
            const endpoint=['a','b'].find(key=>len(w,active[key])<=Math.max(.65,12/scale()));
            if(endpoint){drag={id:active.id,endpoint,p:w,original:clone(active),snapshot:clone(scene),moved:false};app.canvas.setPointerCapture(event.pointerId);return;}
        }
        const e=hit(w);selected=e?.id||null;
        if(e){drag={id:e.id,p:w,original:clone(e),snapshot:clone(scene),moved:false};app.canvas.setPointerCapture(event.pointerId);}
        refresh();
    });
    app.canvas.addEventListener('pointermove',event=>{
        const p=toScreen(event),w=toWorld(p);
        $('ev-coordinate').textContent='X: '+w.x.toFixed(1)+' m · Y: '+w.y.toFixed(1)+' m';
        if(drag?.camera){camera.x=drag.x+p.x-drag.p.x;camera.y=drag.y+p.y-drag.p.y;draw();return;}
        if(drag?.id){
            const e=scene.elements.find(x=>x.id===drag.id);if(!e)return;
            if(drag.rotation){
                if(len(w,e.a)>.05){
                    const angle=normalizeHeading(Math.atan2(w.y-e.a.y,w.x-e.a.x)*180/Math.PI);
                    drag.moved=drag.moved||Math.abs(normalizeHeading(angle-e.angle))>.1;
                    e.angle=angle;$('ev-initial-angle').value=angle.toFixed(1);draw();
                }
                return;
            }
            const delta={x:Math.round((w.x-drag.p.x)*4)/4,y:Math.round((w.y-drag.p.y)*4)/4};
            if(drag.endpoint){
                const opposite=drag.endpoint==='a'?e.b:e.a,target=e.kind==='road'?snapConnection(snap(w),opposite,e.id):snap(w);
                if(len(target,opposite)>.25){drag.moved=drag.moved||len(target,e[drag.endpoint])>.001;e[drag.endpoint]=target;}
            }else{
                Object.assign(e,translated(clone(drag.original),delta.x,delta.y));drag.moved=drag.moved||delta.x!==0||delta.y!==0;
            }
            draw();return;
        }
        if(tool==='select'&&!simulation){
            const e=selectedElement();app.canvas.style.cursor=e&&vehicleKinds.has(e.kind)&&len(w,headingHandle(e))<=12/scale()?'grab':'default';
        }
        if(pending){hover=tool==='road'?snapConnection(snap(w),pending,null):snap(w);draw();}
    });
    function endDrag(){
        if(drag?.id){
            const e=scene.elements.find(x=>x.id===drag.id);
            if(drag.moved){
                if(e?.kind==='road'&&scene.autoJoin&&!drag.endpoint){
                    const a=nearestConnection(e.a,e.b,sceneRoads(),e.id),b=nearestConnection(e.b,e.a,sceneRoads(),e.id);
                    const match=a&&b?(a.distance<=b.distance?{from:e.a,to:a.point}:{from:e.b,to:b.point}):a?{from:e.a,to:a.point}:b?{from:e.b,to:b.point}:null;
                    if(match)translated(e,match.to.x-match.from.x,match.to.y-match.from.y);
                }
                pushSnapshot(history,drag.snapshot);redoHistory=[];changed();
            }
            refresh();
        }
        drag=null;
    }
    app.canvas.addEventListener('pointerup',endDrag);
    app.canvas.addEventListener('pointercancel',endDrag);
    app.canvas.addEventListener('contextmenu',event=>event.preventDefault());
    function zoom(factor,p){const anchor=toWorld(p);camera.zoom=Math.max(.2,Math.min(5,camera.zoom*factor));camera.x=p.x-anchor.x*scale();camera.y=p.y-anchor.y*scale();draw();}
    app.canvas.addEventListener('wheel',event=>{event.preventDefault();zoom(event.deltaY<0?1.15:1/1.15,toScreen(event));},{passive:false});
    const centerScreen=()=>{const {w,h}=screenSize();return {x:w/2,y:h/2};};
    function focusPoint(p){
        const c=centerScreen();camera.x=c.x-p.x*scale();camera.y=c.y-p.y*scale();draw();
    }
    $('ev-zoom-in').onclick=()=>zoom(1.2,centerScreen());
    $('ev-zoom-out').onclick=()=>zoom(1/1.2,centerScreen());
    function fitElements(elements){
        if(!elements.length){camera.zoom=1;center();draw();return;}
        const positions=[];
        for(const e of elements){
            let padding=.7;
            if(vehicleKinds.has(e.kind)||e.kind==='building'){const d=dimension(e);padding=Math.hypot(d.l,d.w)/2;}
            else if(e.kind==='road')padding=roadWidth(e)/2+Math.max(e.shoulderLeft||0,e.shoulderRight||0,...(e.aux||[]).map(a=>a.width||0))+(e.sidewalk?1:0);
            else if(e.kind==='median'||e.kind==='junction')padding=e.width/2;
            const points=e.b?[e.a,e.b]:vehicleKinds.has(e.kind)?routePoints(e):[e.a];
            for(const p of points)positions.push({x:p.x-padding,y:p.y-padding},{x:p.x+padding,y:p.y+padding});
        }
        const minX=Math.min(...positions.map(p=>p.x)),maxX=Math.max(...positions.map(p=>p.x)),minY=Math.min(...positions.map(p=>p.y)),maxY=Math.max(...positions.map(p=>p.y)),s=screenSize();
        camera.zoom=Math.max(.2,Math.min(2,Math.max(30,s.w-80)/(18*Math.max(6,maxX-minX)),Math.max(30,s.h-80)/(18*Math.max(6,maxY-minY))));
        camera.x=s.w/2-(minX+maxX)/2*scale();camera.y=s.h/2-(minY+maxY)/2*scale();draw();
    }
    $('ev-center').onclick=()=>fitElements(scene.elements);
    $('ev-route-fit').onclick=()=>{const e=selectedElement();if(e&&vehicleKinds.has(e.kind))fitElements([e]);};
    for(const btn of root.querySelectorAll('[data-tool]'))btn.onclick=()=>{if(!simulation||btn.dataset.tool==='pan')setTool(btn.dataset.tool);};
    $('ev-delete').onclick=()=>{if(simulation||!selectedElement())return;removeElement(selected);};
    $('ev-undo').onclick=()=>{if(simulation||!history.length)return;pushSnapshot(redoHistory,clone(scene));scene=history.pop();selected=null;setTool('select');changed();refresh();};
    $('ev-redo').onclick=()=>{if(simulation||!redoHistory.length)return;pushSnapshot(history,clone(scene));scene=redoHistory.pop();selected=null;setTool('select');changed();refresh();};
    $('ev-north-angle').onchange=()=>{
        if(simulation)return;
        const value=$('ev-north-angle').value;before();scene.northAngle=value===''?null:finite(Number(value),null,-360,360);changed();refresh();
    };
    $('ev-name').addEventListener('change',()=>{scene.name=$('ev-name').value.trim()||'Proyecto sin título';changed();});
    $('ev-auto-join').onchange=()=>{if(simulation){$('ev-auto-join').checked=scene.autoJoin;return;}before();scene.autoJoin=$('ev-auto-join').checked;changed();refresh();};
    $('ev-label-mode').onchange=()=>{before();scene.labelMode=$('ev-label-mode').value;changed();draw();};
    function clearPair(e){
        for(const c of contacts())if(c.participantIds.includes(e.id))c.proposal=false;
    }
    function changeSpeed(speed){
        const e=selectedElement();
        if(simulation||!plans.has(e?.id))return;
        if(speed!==null&&observedSpeed(speed)===null){status('Escribe una velocidad de 0 a 300 km/h.');renderRoutePanel(e);return;}
        before();
        if(speed===null)clearPair(e);
        e.driveSpeed=observedSpeed(speed);changed();refresh();
    }
    $('ev-drive-speed').onchange=()=>changeSpeed($('ev-drive-speed').value===''?null:Number($('ev-drive-speed').value));
    $('ev-park').onclick=()=>changeSpeed(0);
    $('ev-recorded').onclick=()=>changeSpeed(null);
    $('ev-slower').onclick=()=>changeSpeed(Math.max(0,(plans.get(selected)?.speed??30)-5));
    $('ev-faster').onclick=()=>changeSpeed(Math.min(300,(plans.get(selected)?.speed??30)+5));
    $('ev-round').onchange=()=>{
        const e=selectedElement();if(simulation||!plans.has(e?.id))return;
        before();e.roundTurns=$('ev-round').checked;changed();refresh();
    };
    $('ev-aim').onclick=()=>{
        if(simulation)return;
        if(participants().length<2){status('Coloca dos vehículos en el plano.');return;}
        setInspector('contact');setTool('contact');
        $('ev-help').textContent=participants().length===2?'Haz clic donde quieres que se encuentren.':'Marca el lugar y selecciona dos participantes.';
    };
    $('ev-auto').onclick=()=>{
        const c=activeContact();if(!c||simulation)return;
        if(!c.proposal&&c.participantIds.length!==2&&participants().length!==2){status('Selecciona dos participantes en Contacto.');return;}
        before();
        const enable=!c.proposal;
        for(const item of contacts())item.proposal=false;
        if(enable){
            if(participants().length===2)c.participantIds=participants().map(e=>e.id);
            c.proposal=true;scene.routeVisibility='all';
        }
        changed();refresh();
    };
    $('ev-observed-speed').onchange=()=>{
        const e=selectedElement();if(simulation||!e||!vehicleKinds.has(e.kind))return;
        const value=$('ev-observed-speed').value;before();e.observedSpeed=value===''?null:observedSpeed(Number(value));changed();renderRoutePanel(e);
    };
    $('ev-speed-source').onchange=()=>{const e=selectedElement();if(simulation||!e||!vehicleKinds.has(e.kind))return;before();e.speedSource=$('ev-speed-source').value.slice(0,200);changed();};
    $('ev-route-vehicle').onchange=()=>{
        if(simulation)return;
        selected=$('ev-route-vehicle').value||null;setTool('select');refresh();setInspector('route');
    };
    function changeInitialHeading(getValue){
        const e=selectedElement();if(simulation||!e||!vehicleKinds.has(e.kind))return;
        const value=getValue(e.angle);if(!Number.isFinite(value))return;
        const angle=normalizeHeading(value);if(Math.abs(normalizeHeading(angle-e.angle))<.001){$('ev-initial-angle').value=angle.toFixed(1);return;}
        before();e.angle=angle;if(!e.route?.length)$('ev-route-angle').value=angle.toFixed(1);changed();refresh();
    }
    $('ev-rotate-left').onclick=()=>changeInitialHeading(a=>a-90);
    $('ev-rotate-right').onclick=()=>changeInitialHeading(a=>a+90);
    $('ev-rotate-flip').onclick=()=>changeInitialHeading(a=>a+180);
    $('ev-initial-angle').onchange=()=>changeInitialHeading(()=> $('ev-initial-angle').value===''?NaN:Number($('ev-initial-angle').value));
    $('ev-heading-mode').onchange=()=>{
        const e=selectedElement(),mode=$('ev-heading-mode').value;
        if(simulation||!e||!vehicleKinds.has(e.kind)||!headingModes.includes(mode))return;
        before();e.headingMode=mode;if(mode==='recorded'){clearPair(e);e.driveSpeed=null;}routeDisplayId=null;changed();refresh();
    };
    $('ev-route-view').onchange=()=>{
        before();scene.routeVisibility=$('ev-route-view').value;changed();draw();
    };
    $('ev-contact-add').onclick=()=>{
        if(simulation)return;
        setInspector('contact');
        if(contacts().length){renderContactPanel(selectedElement());return;}
        setTool('contact');
    };
    $('ev-contact-new').onclick=()=>{if(!simulation)setTool(tool==='contact'?'select':'contact');};
    $('ev-contact-move').onclick=()=>{if(!simulation&&activeContact())setTool(tool==='moveContact'?'select':'moveContact');};
    $('ev-contact-records').onchange=()=>{
        if(simulation)return;
        contactFocus=$('ev-contact-records').value||null;
        const record=activeContact();selected=record?.id||null;setTool('select');refresh();setInspector('contact');
    };
    function updateContact(change){
        const record=activeContact();if(simulation||!record)return;
        before();change(record);changed();refresh();setInspector('contact');
    }
    $('ev-contact-name').onchange=()=>updateContact(e=>{e.name=$('ev-contact-name').value.trim().slice(0,100)||'Contacto observado';});
    $('ev-contact-source').onchange=()=>updateContact(e=>{e.description=$('ev-contact-source').value.trim().slice(0,200);});
    $('ev-contact-time').onchange=()=>updateContact(e=>{const v=$('ev-contact-time').value;e.contactTime=v===''?null:finite(Number(v),null,0,600);});
    $('ev-contact-remove').onclick=()=>{
        const record=activeContact();
        if(!simulation&&record&&confirm('¿Eliminar solamente esta marca? Los recorridos de los vehículos se conservarán.')){removeElement(record.id);setInspector('contact');}
    };
    $('ev-route-source').onchange=()=>{
        const e=selectedElement();if(simulation||!e||!vehicleKinds.has(e.kind))return;
        before();e.routeSource=$('ev-route-source').value.trim().slice(0,200);changed();refresh();
    };
    $('ev-route-clear').onclick=()=>{
        const e=selectedElement();if(simulation||!e||!vehicleKinds.has(e.kind)||!e.route?.length)return;
        if(!confirm('¿Borrar el recorrido de '+e.name+'? Se conservarán el vehículo, su posición inicial y sus vínculos.'))return;
        before();clearPair(e);e.route=[];e.routeSource='';routeDisplayId=null;setTool('select');changed();refresh();
    };
    $('ev-route-import').onclick=()=>{if(!simulation&&vehicleKinds.has(selectedElement()?.kind))$('ev-route-file').click();};
    $('ev-route-file').onchange=async()=>{
        const file=$('ev-route-file').files[0],e=selectedElement();$('ev-route-file').value='';
        if(!file||simulation||!e||!vehicleKinds.has(e.kind))return;
        try{
            if(file.size>80_000)throw Error('Archivo de posiciones demasiado grande.');
            const data=parseRecordedPositions(await file.text());
            if(simulation||selectedElement()?.id!==e.id||!scene.elements.includes(e))throw Error('Selecciona el mismo vehículo e inténtalo de nuevo.');
            if(!confirm('¿Cargar '+(data.route.length+1)+' posiciones registradas y sustituir el recorrido y la posición inicial de '+e.name+'?'))return;
            before();clearPair(e);e.driveSpeed=null;e.a={x:data.start.x,y:data.start.y};e.angle=data.start.angle;e.route=data.route;e.routeSource=file.name.slice(0,200);e.headingMode='recorded';
            routeDisplayId=null;setTool('select');changed();refresh();status('Posiciones registradas importadas. Revisa su fuente y escala.');
        }catch(error){status(error.message||'No fue posible importar las posiciones.');}
    };
    $('ev-route-add').onclick=()=>{
        const e=selectedElement();
        if(simulation||!e||!vehicleKinds.has(e.kind))return;
        if(tool==='route'){setTool('select');return;}
        setTool('route');setInspector('route');$('ev-help').textContent='Marca las posiciones observadas en el plano. Termina el recorrido con el botón de la derecha.';
    };
    $('ev-route-play').onclick=toggleRoute;
    $('ev-folder-collapse').onclick=()=>{for(const d of $('ev-objects').querySelectorAll('details'))d.open=false;};
    $('ev-folder-expand').onclick=()=>{for(const d of $('ev-objects').querySelectorAll('details'))d.open=true;};
    $('ev-save').onclick=save;
    $('ev-new').onclick=()=>{if(dirty&&!confirm('¿Descartar cambios sin guardar?'))return;resetPhysics();scene=blank();selected=null;history=[];redoHistory=[];center();setTool('select');changed();refresh();};
    function downloadFile(content,type,extension,name=scene.name){
        const url=URL.createObjectURL(new Blob([content],{type})),a=document.createElement('a');
        a.href=url;a.download=(name.replace(/[^a-zA-Z0-9_-]+/g,'-')||'escenario')+extension;a.click();
        setTimeout(()=>URL.revokeObjectURL(url),1000);
    }
    $('ev-export').onclick=()=>downloadFile(JSON.stringify(scene,null,2),'application/json','.json');
    $('ev-report').onclick=async()=>{
        if($('ev-report').disabled)return;
        $('ev-report').disabled=true;
        try{
            if(playing){playing=false;syncPlayback();}
            const snapshot=clone(scene),view=simulation?.mode==='route'?'Vista de revisión · tiempo ilustrativo '+elapsed.toFixed(1)+' s':simulation?.mode==='physics'?'Demostración visual, no reconstrucción física pericial':'Vista de edición · posiciones iniciales';
            exportClean=true;draw();
            let image='';
            try{
                const {w,h}=screenSize();
                image=await app.renderer.extract.base64({target:app.stage,frame:new Rectangle(0,0,w,h),format:'png',resolution:1,clearColor:0x101c26});
            }catch{
                if(!confirm('No fue posible capturar el croquis. ¿Exportar solamente los registros del informe?')){status('Informe cancelado');return;}
            }
            downloadFile(buildReviewReport(snapshot,image,view),'text/html;charset=utf-8','.html',snapshot.name+'-informe');
            status('Informe exportado. Ábrelo e imprímelo o guárdalo como PDF.');
        }catch(error){status('No se pudo exportar el informe: '+(error.message||'error desconocido'));}
        finally{exportClean=false;draw();$('ev-report').disabled=false;}
    };
    $('ev-import').onclick=()=>$('ev-file').click();
    $('ev-file').onchange=async()=>{
        const file=$('ev-file').files[0];$('ev-file').value='';if(!file)return;
        if(file.size>2_000_000){status('Archivo demasiado grande');return;}
        if(dirty&&!confirm('¿Reemplazar el proyecto actual?'))return;
        try{const imported=clean(JSON.parse(await file.text()));resetPhysics();before();scene=imported;selected=null;setTool('select');changed();refresh();$('ev-center').click();}catch(error){status(error.message||'No se pudo importar');}
    };
    function refreshCatalog(){
        const category=$('ev-vehicle-category').value,query=$('ev-vehicle-search').value.trim().toLowerCase(),catalog=$('ev-vehicle-catalog');
        catalog.replaceChildren();
        const matches=VEHICLE_CATALOG.filter(v=>(!category||v.category===category)&&(!query||(v.label+' '+v.category).toLowerCase().includes(query)));
        for(const spec of matches){
            const button=document.createElement('button');button.type='button';button.className='ev-catalog-card'+(tool==='vehicle'&&chosenVehicle===spec.id?' active':'');button.dataset.model=spec.id;button.setAttribute('aria-pressed',String(tool==='vehicle'&&chosenVehicle===spec.id));
            const preview=document.createElement('canvas');preview.width=88;preview.height=45;drawThumbnail(preview,vehicleArtwork(spec),spec.length,spec.width);
            const text=document.createElement('span');text.textContent=spec.label;
            button.append(preview,text);button.onclick=()=>{if(simulation)return;chosenVehicle=spec.id;setTool('vehicle');$('ev-help').textContent='Colocar: '+spec.label;refreshCatalog();};
            catalog.appendChild(button);
        }
        $('ev-vehicle-count').textContent=matches.length+' / '+VEHICLE_CATALOG.length;
    }
    for(const category of VEHICLE_GROUPS)$('ev-vehicle-category').add(new Option(category,category));
    $('ev-vehicle-category').onchange=refreshCatalog;
    $('ev-vehicle-search').oninput=refreshCatalog;
    for(const [id,spec] of Object.entries(BUILDING_TYPES))$('ev-building-type').add(new Option(spec.label,id));
    $('ev-building-type').onchange=()=>{chosenBuilding=$('ev-building-type').value;};
    $('ev-place-building').onclick=()=>{if(simulation)return;chosenBuilding=$('ev-building-type').value;setTool('building');};
    $('ev-demo-cointzio').onclick=()=>{
        if(simulation||scene.elements.length)return;
        insertPreset('cointzio',true);
    };
    function insertPreset(name,demo=false){
        if(simulation)return;
        const c=toWorld(centerScreen());
        const addRoad=(a,b,lanes=2,flow='two_way',label='Calle',surface='asphalt',surfacePriority=0)=>roadOptions({id:uid(),kind:'road',name:label,a:{x:a[0]+c.x,y:a[1]+c.y},b:{x:b[0]+c.x,y:b[1]+c.y},lanes,laneWidth:3.5,sidewalk:true,angle:0,directions:defaultDirections(lanes,flow),surface,surfacePriority});
        const elements={
            cross:()=>[addRoad([-38,0],[38,0],2,'two_way','Calle principal'),addRoad([0,-32],[0,32],2,'two_way','Calle transversal')],
            tee:()=>[addRoad([-38,0],[38,0],2,'two_way','Calle principal'),addRoad([0,0],[0,32],2,'two_way','Calle lateral')],
            oblique:()=>[addRoad([-38,0],[38,0],2,'two_way','Calle principal'),addRoad([0,0],[23,30],2,'two_way','Entronque oblicuo')],
            avenue:()=>[addRoad([-46,-5],[46,-5],2,'backward','Avenida · calzada norte'),addRoad([-46,5],[46,5],2,'forward','Avenida · calzada sur'),addRoad([0,-33],[0,33],2,'two_way','Calle transversal')],
            mixed:()=>[addRoad([-38,0],[38,0],2,'two_way','Vía de asfalto','asphalt',1),addRoad([0,-32],[0,32],2,'two_way','Vía de concreto','concrete')],
            cointzio:()=>{
                const angle=-55*Math.PI/180;
                const rotate=(s,t)=>[s*Math.cos(angle)-t*Math.sin(angle),s*Math.sin(angle)+t*Math.cos(angle)];
                const r=(s1,t1,s2,t2,lanes,flow,label,extra={})=>roadOptions(Object.assign(addRoad(rotate(s1,t1),rotate(s2,t2),lanes,flow,label),extra));
                const median=(s1,s2)=>{
                    const a=rotate(s1,0),b=rotate(s2,0);
                    return {id:uid(),kind:'median',name:'Camellón central',a:{x:c.x+a[0],y:c.y+a[1]},b:{x:c.x+b[0],y:c.y+b[1]},angle:0,width:7.4};
                };
                const building=(s,t,type,length,width,extraAngle=0)=>{
                    const p=rotate(s,t),spec=buildingSpec(type);
                    return {id:uid(),kind:'building',name:spec.label+' (referencia)',buildingType:type,a:{x:c.x+p[0],y:c.y+p[1]},angle:-55+extraAngle,length,width,color:spec.color};
                };
                return [
                    r(-50,-11.7,50,-11.7,2,'backward','Morelia → Pátzcuaro',{surfacePriority:1,sidewalk:false,shoulderLeft:1.5,shoulderRight:.8,aux:[
                        {side:'right',type:'deceleration',start:57,end:100,width:3.2,taper:'end',taperPct:40},
                        {side:'right',type:'acceleration',start:0,end:43,width:3.2,taper:'start',taperPct:40}
                    ]}),
                    r(-50,11.7,50,11.7,2,'forward','Pátzcuaro → Morelia',{surfacePriority:1,sidewalk:false,shoulderLeft:.8,shoulderRight:1.5,aux:[
                        {side:'left',type:'deceleration',start:0,end:43,width:3.2,taper:'start',taperPct:40},
                        {side:'left',type:'acceleration',start:57,end:100,width:3.2,taper:'end',taperPct:40}
                    ]}),
                    {id:uid(),kind:'junction',name:'Pavimento continuo del retorno',a:{x:c.x+rotate(0,-11.7)[0],y:c.y+rotate(0,-11.7)[1]},b:{x:c.x+rotate(0,11.7)[0],y:c.y+rotate(0,11.7)[1]},angle:0,width:17,surface:'asphalt'},
                    r(0,-27,46,-27,2,'two_way','Av. 30 de Septiembre',{laneWidth:3.0}),
                    r(-46,-27,0,-27,2,'two_way','Av. Cointzio',{laneWidth:3.2}),
                    r(0,-27,0,-11.7,2,'two_way','Av. Cointzio · entronque',{laneWidth:3.2,sidewalk:false,edges:['none','none']}),
                    r(0,11.7,0,38,1,'shared','Monarca',{surface:'dirt',laneWidth:3.2,sidewalk:false,showArrows:false,edges:['none','none'],dividers:[]}),
                    median(-50,-5.5),median(5.5,50),
                    ...[-34,-23,-12,12,23,34].map((s,i)=>building(s,-19.5,i%3===0?'shop':'house',8,5)),
                    ...[-31,-18,16,29].map((s,i)=>building(s,-36,i%2?'gable':'house',9,7)),
                    ...[-27,-15,15,29].map((s,i)=>building(s,22,i===2?'warehouse':'shop',i===2?12:9,7)),
                    building(10,32,'house',8,7,90),building(-12,32,'shop',9,8,90)
                ];
            }
        }[name]?.();
        if(!elements||scene.elements.length+elements.length>500){status('No se puede insertar el cruce.');return;}
        before();
        if(demo){
            const point=(s,t)=>{
                const a=-55*Math.PI/180;
                return {x:c.x+s*Math.cos(a)-t*Math.sin(a),y:c.y+s*Math.sin(a)+t*Math.cos(a)};
            };
            const vehicle=(a,angle,color,driveSpeed,name)=>({
                id:uid(),kind:'car',model:'sedanCompact',name,a,angle,color,driveSpeed,roundTurns:true,
                headingMode:'track',length:4.55,width:1.8,massKg:1500,route:[],routeSource:'',speedSource:'',observedSpeed:null
            });
            const first=vehicle(point(34,-9.95),125,0xf2f4fa,45,'Sedán blanco');
            const second=vehicle(point(-1.7,-25),35,0xe54b42,22,'Sedán rojo');
            elements.push(first,second,{id:uid(),kind:'contact',name:'Encuentro de ejemplo',a:point(-1.7,-9.95),angle:0,
                participantIds:[first.id,second.id],proposal:true,description:'Ejemplo ficticio',contactTime:null});
            scene.routeVisibility='all';scene.name='Cointzio · ejemplo ficticio';
        }
        assignFolder(elements,{cross:'Cruce de cuatro ramas',tee:'Intersección en T',oblique:'Entronque oblicuo',avenue:'Avenida con calzadas separadas',mixed:'Auditoría urbana',cointzio:'Morelia · Cointzio'}[name]||'Escenario vial');scene.elements.push(...elements);if(name==='cointzio')scene.referenceNote='Cointzio: vías interpretadas de tus capturas y correcciones; edificaciones esquemáticas. Dimensiones aproximadas, no periciales.';selected=null;setTool('select');changed();refresh();$('ev-center').click();
        if(name==='cointzio')status('Cointzio · reconstrucción aproximada según captura; medidas no levantadas en campo.');
    }
    $('ev-preset-insert').onclick=()=>insertPreset($('ev-preset-list').value);
    $('ev-regional-insert').onclick=()=>insertPreset($('ev-regional-list').value);
    function refreshTemplates(){
        const select=$('ev-template-list');select.replaceChildren(new Option('Elegir escenario',''));
        templates.forEach((t,i)=>select.add(new Option(String(t?.name||'Escenario'),String(i))));
    }
    $('ev-template-save').onclick=()=>{
        if(simulation)return;
        const elements=scene.elements.filter(e=>infrastructure.has(e.kind));
        if(!elements.length){status('Agrega infraestructura primero.');return;}
        const name=prompt('Nombre del escenario vial:',scene.name)?.trim().slice(0,100);if(!name)return;
        const preset={version:1,name,referenceNote:scene.referenceNote||'',elements:clone(elements)};
        try{const next=[...templates,preset].slice(-50);localStorage.setItem(storageKey+'.templates',JSON.stringify(next));templates=next;refreshTemplates();status('Escenario guardado en biblioteca local.');}catch{status('No hay espacio para guardar el escenario.');}
    };
    $('ev-template-insert').onclick=()=>{
        if(simulation||$('ev-template-list').value==='')return;
        try{
            const data=clean(templates[Number($('ev-template-list').value)]),elements=data.elements.filter(e=>infrastructure.has(e.kind));
            if(!elements.length||scene.elements.length+elements.length>500)throw Error('No se puede insertar el escenario.');
            const centers=elements.map(centerOf),cx=centers.reduce((sum,p)=>sum+p.x,0)/centers.length,cy=centers.reduce((sum,p)=>sum+p.y,0)/centers.length,at=toWorld(centerScreen());
            before();assignFolder(elements,data.name);scene.elements.push(...elements.map(e=>translated(e,at.x-cx,at.y-cy)));if(data.referenceNote)scene.referenceNote=data.referenceNote;selected=null;changed();refresh();
        }catch(error){status(error.message);}
    };
    function syncPlayback(){
        const routeActive=simulation?.mode==='route',physicalActive=simulation?.mode==='physics';
        $('ev-response').hidden=!routeActive||!reviewBlocked||elapsed<=0;
        $('ev-play').disabled=physicalActive||duration<=0;
        $('ev-preview-mode').hidden=!simulation;
        $('ev-preview-mode-label').textContent=playing?'Reproducción en curso':'Vista de revisión pausada';
        $('ev-edit-preview').textContent='Volver a editar';
        const empty=participants().filter(e=>!plans.get(e.id)?.duration).length;
        $('ev-playback-guide').hidden=physicalActive||empty===0;
        $('ev-playback-guide').textContent=empty?(duration>0?empty+' '+(empty===1?'vehículo permanece':'vehículos permanecen')+' en posición inicial.': 'Selecciona un vehículo y marca su ruta o elige un encuentro.'):'';
        $('ev-physics').disabled=routeActive;
        $('ev-play').textContent=routeActive?(playing?'Pausar recorrido':reviewBlocked||elapsed>=duration?'Repetir desde inicio':'Continuar recorrido'):'Reproducir todos';
        $('ev-review-warning').hidden=!routeActive||!reviewBlocked;
        $('ev-reset').textContent=routeActive?'Editar posiciones':'Volver a editar';
        $('ev-route-play').textContent=$('ev-play').textContent;
        $('ev-route-play').disabled=$('ev-play').disabled;
        $('ev-physics').textContent=physicalActive?(playing?'Pausar demostración':'Continuar demostración'):'Movimiento libre sin rutas';
        $('ev-timeline').max=String(duration||1);
        $('ev-timeline').disabled=physicalActive||!duration;
        $('ev-timeline').value=String(routeActive?elapsed:0);
        $('ev-time').textContent=routeActive?elapsed.toFixed(1)+' / '+duration.toFixed(1)+' s':physicalActive?elapsed.toFixed(1)+' s':'0.0 / '+duration.toFixed(1)+' s';
    }
    function resetPhysics(){
        playing=false;elapsed=0;accumulator=0;reviewBlocked=false;
        if(simulation?.engine){Matter.Composite.clear(simulation.engine.world,false);Matter.Engine.clear(simulation.engine);}
        simulation=null;refresh();
    }
    function advance(target){
        if(!simulation.interval){
            let maxSpeed=1;
            for(const plan of plans.values()){
                if(plan.speed!=null)maxSpeed=Math.max(maxSpeed,plan.speed/3.6);
                else for(let i=1;i<plan.frames.length;i++){
                    const a=plan.frames[i-1],b=plan.frames[i];
                    maxSpeed=Math.max(maxSpeed,len(a,b)/(b.time-a.time));
                }
            }
            simulation.interval=1/Math.min(1200,Math.max(60,Math.ceil(maxSpeed*10)));
        }
        if(plans.size<2){elapsed=target;return;}
        if(overlapAt(elapsed)){blockReview();return;}
        if(simulation.stop!=null&&target>=simulation.stop){elapsed=simulation.stop;blockReview();return;}
        elapsed=Math.max(elapsed,Math.min(target,simulation.checked||0));
        while(elapsed<target){
            const next=Math.min(target,elapsed+simulation.interval);
            if(overlapAt(next)){
                let upper=next;
                for(let i=0;i<12;i++){
                    const mid=(elapsed+upper)/2;
                    if(overlapAt(mid))upper=mid;else elapsed=mid;
                }
                simulation.stop=elapsed;blockReview();return;
            }
            elapsed=next;simulation.checked=elapsed;
        }
    }
    function toggleRoute(){
        if(simulation?.mode==='physics')return;
        
        if(!duration){status('Selecciona un vehículo y añade una posición documentada.');return;}
        if(playing){playing=false;syncPlayback();return;}
        if(!simulation){setTool('select');simulation={mode:'route',duration};elapsed=0;pending=null;drag=null;}
        if(reviewBlocked||elapsed>=duration){elapsed=0;simulation.stop=null;simulation.checked=0;}
        reviewBlocked=false;
        if(overlapAt(elapsed)){blockReview();refresh();return;}
        playing=true;status('Reproducción 2D · revisión visual');refresh();
    }
    function startPhysics(response){
        const vehicles=participants();
        if(!vehicles.length){status('Agrega un participante primero.');return;}
        const engine=Matter.Engine.create({gravity:{x:0,y:0,scale:0},positionIterations:10,velocityIterations:8}),bodies=new Map();
        for(const e of vehicles){
            const plan=plans.get(e.id),d=dimension(e),pose=response?plan.pose(elapsed):e;
            const angle=pose.angle*Math.PI/180;
            const body=Matter.Bodies.rectangle(pose.a.x*20,pose.a.y*20,d.l*20,d.w*20,{angle,restitution:.12,friction:.5,frictionAir:.018});
            Matter.Body.setMass(body,e.massKg??1500);
            const speed=(plan.speed??0)/3.6;
            let vx=Math.cos(angle)*speed,vy=Math.sin(angle)*speed;
            if(response){
                const dt=Math.min(elapsed,.001),prior=plan.pose(elapsed-dt);
                vx=(pose.a.x-prior.a.x)/dt;vy=(pose.a.y-prior.a.y)/dt;
            }
            Matter.Body.setVelocity(body,{x:vx*20/60,y:vy*20/60});
            Matter.Composite.add(engine.world,body);bodies.set(e.id,body);
        }
        for(const e of scene.elements.filter(e=>e.kind==='building')){
            const d=dimension(e);
            Matter.Composite.add(engine.world,Matter.Bodies.rectangle(e.a.x*20,e.a.y*20,d.l*20,d.w*20,{angle:e.angle*Math.PI/180,isStatic:true}));
        }
        setTool('select');staticView='';accumulator=0;
        simulation={mode:'physics',engine,bodies,until:elapsed+(response?6:30)};
        pending=null;drag=null;playing=true;
        status('Dinámica ilustrativa · masas y rozamiento supuestos · sin valor pericial');refresh();
    }
    $('ev-response').onclick=()=>{
        if(simulation?.mode==='route'&&reviewBlocked&&elapsed>0)startPhysics(true);
    };
    function togglePhysics(){
        if(simulation?.mode==='route')return;
        if(!simulation){startPhysics(false);return;}
        if(elapsed>=simulation.until){status('Vuelve a editar para reiniciar.');return;}
        playing=!playing;syncPlayback();
    }
    $('ev-play').onclick=toggleRoute;
    $('ev-physics').onclick=togglePhysics;
    $('ev-timeline').oninput=()=>{
        if(!duration||simulation?.mode==='physics')return;
        const target=Number($('ev-timeline').value);
        if(!simulation){setTool('select');simulation={mode:'route',duration};pending=null;drag=null;refresh();}
        playing=false;
        const next=Math.max(0,Math.min(duration,target));
        if(next<elapsed)elapsed=0;
        reviewBlocked=false;advance(next);
        if(!reviewBlocked)status('Revisión de trayectorias');
        syncPlayback();draw();
    };
    $('ev-reset').onclick=()=>{resetPhysics();status(dirty?'Cambios sin guardar':'Edición restablecida');};
    $('ev-edit-preview').onclick=()=>{$('ev-reset').click();};
    document.addEventListener('keydown',event=>{
        if(event.key==='Escape'&&fullscreenFallback){exitFallback();return;}
        if(/INPUT|TEXTAREA|SELECT/.test(document.activeElement?.tagName||''))return;
        if(event.key==='Escape'){if(simulation)resetPhysics();else setTool('select');}
        if(event.key==='Delete')$('ev-delete').click();
        if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='z'){event.preventDefault();$(event.shiftKey?'ev-redo':'ev-undo').click();}
        if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='y'){event.preventDefault();$('ev-redo').click();}
        if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='s'){event.preventDefault();save();}
    });
    window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
    app.ticker.add(ticker=>{
        const s=screenSize();
        if(s.w!==lastSize.w||s.h!==lastSize.h){if(lastSize.w){camera.x+=(s.w-lastSize.w)/2;camera.y+=(s.h-lastSize.h)/2;}lastSize=s;draw();}
        if(!playing||!simulation)return;
        if(simulation.mode==='route'){
            const target=Math.min(simulation.duration,elapsed+Math.min(ticker.elapsedMS??ticker.deltaMS,500)*(Number($('ev-rate').value)||1)/1000);
            advance(target);
            if(!reviewBlocked&&elapsed>=simulation.duration){playing=false;status('Recorrido concluido. Edita posiciones o repite.');}
        }else{
            accumulator+=Math.min(ticker.elapsedMS??ticker.deltaMS,500)*(Number($('ev-rate').value)||1);
            while(accumulator>=1000/480&&elapsed<simulation.until){Matter.Engine.update(simulation.engine,1000/480);elapsed+=1/480;accumulator-=1000/480;}
            if(elapsed>=simulation.until){playing=false;status('Restablece para editar.');}
        }
        syncPlayback();draw();
    });
    refreshCatalog();refreshTemplates();refresh();$('ev-center').click();status('Simulación 2D · velocidades y encuentros disponibles');
}

boot().catch(error=>{console.error(error);const status=$('ev-status');if(status)status.textContent='Error al iniciar el editor: '+(error?.message||'Error desconocido');});






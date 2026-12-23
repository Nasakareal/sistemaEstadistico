import fs from 'node:fs';
import assert from 'node:assert/strict';
import vm from 'node:vm';
const projectFile=path=>new URL('../../'+path,import.meta.url);
const read=path=>fs.readFileSync(projectFile(path),'utf8');
const moduleFrom=path=>import('data:text/javascript;base64,'+Buffer.from(read(path)).toString('base64'));
const catalog=await moduleFrom('resources/js/editor-vial/asset-catalog.js');
const trajectory=await moduleFrom('resources/js/editor-vial/trajectory.js');
const source=read('resources/js/editor-vial/index.js');
const blade=read('resources/views/admin/settings/editor_vial/index.blade.php');
class El{
 constructor(){this.children=[];this.dataset={};this.style={};this.value='';this.hidden=false;this.checked=false;this.disabled=false;this.events={};this.classes=new Set();this.classList={toggle:(n,b)=>b?this.classes.add(n):this.classes.delete(n),add:n=>this.classes.add(n),remove:n=>this.classes.delete(n)};}
 appendChild(e){this.children.push(e);e.parentNode=this;return e}
 append(...a){a.forEach(e=>this.appendChild(e))}
 replaceChildren(...a){this.children=[];this.append(...a)}
 add(e){this.appendChild(e)}
 addEventListener(n,f){this.events[n]=f}
 setAttribute(n,v){this[n]=v}
 setPointerCapture(){}
 querySelectorAll(){return []}
 querySelector(){return new El()}
 getBoundingClientRect(){return {left:0,top:0}}
 before(e){e.parentNode=this.parentNode}
 replaceWith(e){e.parentNode=this.parentNode}
 focus(){}
 click(){return this.onclick?.()}
}
const ids=Object.fromEntries([...blade.matchAll(/id="([^"]+)"/g)].map(m=>[m[1],new El()]));
const root=ids['editor-vial'];root.dataset.user='123';
const tools=[...blade.matchAll(/data-tool="([^"]+)"/g)].map(m=>Object.assign(new El(),{dataset:{tool:m[1]}}));
const tabs=[...blade.matchAll(/data-inspector="([^"]+)"/g)].map(m=>Object.assign(new El(),{dataset:{inspector:m[1]}}));
root.querySelectorAll=s=>s==='[data-tool]'?tools:s==='[data-inspector]'?tabs:[];
const body=new El();body.appendChild(root);
const doc={getElementById:id=>ids[id],createElement:()=>new El(),body,addEventListener(){},activeElement:null};
const storage=new Map();const localStorage={getItem:k=>storage.get(k)||null,setItem:(k,v)=>storage.set(k,v)};
const vec=()=>({set(){}});
class Container{constructor(){this.children=[];this.position=vec();this.scale=vec()}addChild(...x){this.children.push(...x)}removeChildren(){return this.children.splice(0)}}
class Graphics{clear(){return this}poly(){return this}fill(){return this}moveTo(){return this}lineTo(){return this}stroke(){return this}circle(){return this}}
class Text{constructor(){this.anchor=vec();this.scale=vec();this.position=vec()}destroy(){}}
let canvas,tick,downloaded;
class Rectangle{constructor(x,y,width,height){Object.assign(this,{x,y,width,height})}}
class Application{constructor(){this.screen={width:1000,height:650};this.canvas=canvas=new El();this.stage=new Container();this.ticker={add:f=>tick=f};this.renderer={extract:{base64:async()=> 'data:image/png;base64,iVBORw0KGgo='}}}async init(){}resize(){}}
class Option{constructor(name,value){this.textContent=name;this.value=value}}
const input=(name,value,checked=false)=>{ids[name].value=value;ids[name].checked=checked};
input('ev-align-vehicle','',true);input('ev-vehicle-category','');input('ev-vehicle-search','');input('ev-route-time','1');input('ev-route-angle','0');
const Matter=await import(process.env.MATTER_TEST_PATH||'matter-js').then(m=>m.default);
const context={...catalog,...trajectory,drawThumbnail(){},document:doc,window:{addEventListener(){},devicePixelRatio:1},localStorage,Application,Container,Graphics,Text,Option,Rectangle,Math,Matter,Blob,URL:{createObjectURL:blob=>{downloaded=blob;return 'blob:test'},revokeObjectURL(){}},setTimeout:f=>f(),requestAnimationFrame:f=>f(),console,confirm:()=>true,globalThis:{crypto:{randomUUID:()=>Math.random().toString(36).slice(2)}}};
const code=source.slice(source.indexOf('const $ ='),source.lastIndexOf('boot().catch'))+'boot()';
await vm.runInNewContext(code,context);
const clickPoint=(x,y)=>{canvas.events.pointerdown({clientX:x,clientY:y,button:0,pointerId:1});canvas.events.pointerup({})};
tools.find(x=>x.dataset.tool==='car').click();clickPoint(400,300);
assert.equal(ids['ev-inspector-route'].hidden,false);
assert.equal(ids['ev-route-panel'].hidden,false);
assert.equal(ids['ev-route-progress'].textContent,'Posición inicial lista');
ids['ev-route-add'].click();assert.equal(ids['ev-route-add'].textContent,'Terminar recorrido');
clickPoint(450,320);clickPoint(470,340);
assert.equal(ids['ev-route-progress'].textContent,'2 posiciones añadidas');
ids['ev-route-add'].click();assert.equal(ids['ev-route-add'].textContent,'Marcar recorrido');
ids['ev-route-play'].click();tick({deltaMS:50});
assert.equal(ids['ev-route-play'].textContent,'Pausar recorrido');
ids['ev-reset'].click();
ids['ev-save'].click();
const saved=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(saved.elements.length,1);
assert.equal(saved.elements[0].route.length,2);
assert.equal(saved.elements[0].route[0].time,1);
assert.equal(saved.elements[0].route[1].time,2);
await ids['ev-fullscreen'].click();assert.equal(root.classList?root.classes.has('ev-fullscreen'):false,true);
await ids['ev-fullscreen'].click();assert.equal(root.classes.has('ev-fullscreen'),false);
assert.equal(ids['ev-route-legend'].children.length,1);
tools.find(x=>x.dataset.tool==='car').click();clickPoint(470,340);
assert.equal(ids['ev-route-legend'].children.length,2);
ids['ev-route-view'].value='selected';ids['ev-route-view'].onchange();
ids['ev-route-view'].value='all';ids['ev-route-view'].onchange();
ids['ev-route-play'].click();
for(let i=0;i<50;i++)tick({deltaMS:50});
assert.equal(ids['ev-review-warning'].hidden,false);
assert.equal(ids['ev-play'].textContent,'Repetir desde inicio');
ids['ev-reset'].click();
assert.equal(ids['ev-review-warning'].hidden,true);
ids['ev-contact-add'].click();clickPoint(650,400);
ids['ev-save'].click();
const updated=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(updated.elements.filter(e=>e.kind==='contact').length,1);
assert.equal(updated.elements.filter(e=>e.kind==='car').length,2);
assert.equal(updated.elements[0].route.length,2);
assert.equal(updated.routeVisibility,'all');
const check=vm.runInNewContext(source.slice(source.indexOf('function hasVisualOverlap'),source.indexOf('async function boot'))+'hasVisualOverlap');
assert.equal(check([{a:{x:0,y:0},angle:0,l:2,w:2},{a:{x:3,y:0},angle:0,l:2,w:2}]),false);
assert.equal(check([{a:{x:0,y:0},angle:0,l:2,w:2},{a:{x:2,y:0},angle:0,l:2,w:2}]),false);
assert.equal(check([{a:{x:0,y:0},angle:0,l:2,w:2},{a:{x:0,y:0},angle:45,l:2,w:2}]),true);
console.log('Verified route marking, playback, stop on visual overlap, reset, route colors, visibility, contact marker persistence, and full-screen fallback with DOM/render stubs.');
assert.equal(ids['ev-inspector-contact'].hidden,false);
assert.equal(ids['ev-contact-record'].hidden,false);
assert.equal(ids['ev-contact-participants'].children.length,2);
for(let i=0;i<2;i++){
 const checkbox=ids['ev-contact-participants'].children[i].children[0].children[0];
 checkbox.checked=true;checkbox.onchange();
}
assert.equal(ids['ev-contact-summary'].textContent,'2 vinculados · 1 con recorrido');
ids['ev-contact-source'].value='Registro de prueba';ids['ev-contact-source'].onchange();
ids['ev-contact-time'].value='4';ids['ev-contact-time'].onchange();
ids['ev-contact-new'].click();clickPoint(650,400);
ids['ev-save'].click();
let data=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(data.elements.filter(e=>e.kind==='contact').length,1);
let contact=data.elements.find(e=>e.kind==='contact');
assert.equal(contact.participantIds.length,2);
assert.equal(contact.description,'Registro de prueba');
assert.equal(contact.contactTime,4);
assert.equal(data.elements.find(e=>e.kind==='car').route.length,2);
const core=source.slice(source.indexOf('const $ ='),source.indexOf('async function boot'));
const reopened=vm.runInNewContext(core+'\nclean(raw)',{...context,raw:data});
const record=reopened.elements.find(e=>e.kind==='contact');
assert.equal(record.participantIds.length,2);
assert(record.participantIds.every(id=>reopened.elements.some(e=>e.kind==='car'&&e.id===id)));
assert(record.participantIds.every(id=>!contact.participantIds.includes(id)));
const importFn=vm.runInNewContext(core+'\nparseRecordedPositions',{...context});
const header='tiempo_s,x_m,y_m,orientacion_grados\n';
assert.equal(importFn(header+'0,1,2,0\n2,3,4,10').route.length,1);
assert.throws(()=>importFn(header+'0,1,2,0\n0,3,4,10'));
assert.throws(()=>importFn(header+'0,1,2,0\n2,,4,10'));
assert.throws(()=>importFn(header+'0,1,2,0\n2,3,4,999'));
ids['ev-contact-participants'].children[0].children[2].click();
assert.equal(ids['ev-inspector-route'].hidden,false);
ids['ev-route-source'].value='Levantamiento de prueba';ids['ev-route-source'].onchange();
ids['ev-save'].click();
data=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(data.elements.find(e=>e.kind==='car').routeSource,'Levantamiento de prueba');
ids['ev-route-file'].files=[{name:'registro.csv',size:100,text:async()=>header+'0,1,2,0\n2,3,4,10'}];
await ids['ev-route-file'].onchange();
ids['ev-save'].click();
data=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(data.elements.find(e=>e.kind==='car').route.length,1);
assert.equal(data.elements.find(e=>e.kind==='car').routeSource,'registro.csv');
ids['ev-delete'].click();ids['ev-save'].click();
data=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(data.elements.find(e=>e.kind==='contact').participantIds.length,1);
ids['ev-undo'].click();ids['ev-save'].click();
data=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(data.elements.find(e=>e.kind==='contact').participantIds.length,2);
console.log('Verified linked contact records, duplicate prevention, evidence metadata, stable import mapping, strict position-table validation, file import, deletion cleanup, and undo.');
const selectedVehicle=data.elements.find(e=>e.kind==='car');
ids['ev-route-vehicle'].value=selectedVehicle.id;ids['ev-route-vehicle'].onchange();
ids['ev-initial-angle'].value='0';ids['ev-initial-angle'].onchange();
ids['ev-rotate-right'].click();ids['ev-save'].click();
let rotated=JSON.parse(storage.get('sv.editor-vial.v1.123')).elements.find(e=>e.id===selectedVehicle.id);
assert.equal(rotated.angle,90);
assert.deepEqual(rotated.route,selectedVehicle.route);
ids['ev-rotate-left'].click();ids['ev-rotate-flip'].click();ids['ev-save'].click();
rotated=JSON.parse(storage.get('sv.editor-vial.v1.123')).elements.find(e=>e.id===selectedVehicle.id);
assert.equal(rotated.angle,-180);
ids['ev-initial-angle'].value='0';ids['ev-initial-angle'].onchange();
const sx=500+rotated.a.x*18,sy=325+rotated.a.y*18,handleX=sx+rotated.length*9+24;
canvas.events.pointerdown({clientX:handleX,clientY:sy,button:0,pointerId:1});
canvas.events.pointermove({clientX:sx,clientY:sy+60,button:0,pointerId:1});
canvas.events.pointerup({});
ids['ev-save'].click();
rotated=JSON.parse(storage.get('sv.editor-vial.v1.123')).elements.find(e=>e.id===selectedVehicle.id);
assert.equal(rotated.angle,90);
assert.deepEqual(rotated.route,selectedVehicle.route);
ids['ev-heading-mode'].value='reverse';ids['ev-heading-mode'].onchange();ids['ev-save'].click();
rotated=JSON.parse(storage.get('sv.editor-vial.v1.123')).elements.find(e=>e.id===selectedVehicle.id);
assert.equal(rotated.headingMode,'reverse');
const row=ids['ev-route-list'].children[1],form=row.children[5];
row.children[3].click();assert.equal(form.hidden,false);
form.children[0].children[0].value='45';form.children[1].click();ids['ev-save'].click();
rotated=JSON.parse(storage.get('sv.editor-vial.v1.123')).elements.find(e=>e.id===selectedVehicle.id);
assert.equal(rotated.headingMode,'recorded');assert.equal(rotated.route[0].angle,45);
ids['ev-route-play'].click();assert.equal(ids['ev-preview-mode'].hidden,false);
ids['ev-edit-preview'].click();assert.equal(ids['ev-preview-mode'].hidden,true);
console.log('Verified initial angle buttons, independent drag handle, saved heading mode, per-pose angle edit, route preservation and preview exit.');

ids['ev-north-angle'].value='0';ids['ev-north-angle'].onchange();ids['ev-save'].click();
let audited=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(audited.northAngle,0);
ids['ev-undo'].click();ids['ev-save'].click();
assert.equal(JSON.parse(storage.get('sv.editor-vial.v1.123')).northAngle,null);
ids['ev-redo'].click();ids['ev-save'].click();
audited=JSON.parse(storage.get('sv.editor-vial.v1.123'));assert.equal(audited.northAngle,0);
assert(ids['ev-scene-review'].children.length>=3);
const reportBuilder=vm.runInNewContext(core+'\nbuildReviewReport',{...context});
const report=reportBuilder({...audited,name:'<script>malicioso</script>'},'data:image/png;base64,iVBORw0KGgo=','Vista de prueba');
assert(!report.includes('<script>'));assert(report.includes('&lt;script&gt;'));
assert(report.includes('Contactos documentados'));assert(report.includes('data:image/png;base64,'));
assert(!reportBuilder(audited,'javascript:alert(1)','Vista').includes('javascript:'));
await ids['ev-report'].click();
assert(downloaded instanceof Blob);assert.equal(downloaded.type,'text/html;charset=utf-8');
const html=await downloaded.text();assert(html.includes('Croquis'));assert(html.includes('data:image/png;base64,'));
console.log('Verified scene review, north reference persistence, undo and redo, report HTML escaping, and image-report download flow with renderer stubs.');

{
const {headingModeFor,positionAt,normalizeHeading}=trajectory;
const fixture={a:{x:0,y:0},angle:0,route:[{time:1,x:4,y:0,angle:0},{time:2,x:4,y:4,angle:90}],headingMode:'track'};
const near=(a,b)=>assert(Math.abs(normalizeHeading(a-b))<.05);
near(positionAt(fixture,.5).angle,0);
near(positionAt(fixture,1.5).angle,90);
near(positionAt(fixture,1).angle,45);
near(positionAt(fixture,1.00001).angle,45);
near(positionAt(fixture,2).angle,90);
near(positionAt({...fixture,headingMode:'reverse'},.5).angle,180);
assert.deepEqual(positionAt({...fixture,headingMode:'reverse'},.5).a,positionAt(fixture,.5).a);
near(positionAt({...fixture,headingMode:'recorded'},1.5).angle,45);
near(positionAt({...fixture,angle:170,headingMode:'recorded',route:[{time:1,x:1,y:0,angle:-170}]},.5).angle,180);
const stopping={...fixture,route:[{time:1,x:4,y:0,angle:0},{time:2,x:4,y:0,angle:0}]};
near(positionAt(stopping,1.5).angle,0);
assert.equal(headingModeFor({...fixture,headingMode:undefined}),'track');
assert.equal(headingModeFor({...fixture,headingMode:undefined,routeSource:'measurements.csv'}),'recorded');
assert.equal(headingModeFor({...fixture,headingMode:undefined,route:[{time:1,x:1,y:0,angle:45}]}),'recorded');
assert.deepEqual(positionAt(fixture,1.5).a,{x:4,y:2});
console.log('Verified straight and angled visual segments, continuous transitions, shortest angle wrap, recorded angles, reverse orientation, stationary segments, migration, and unmodified position interpolation.');

}

{
 const v={id:'a',a:{x:0,y:0},angle:0,driveSpeed:36,route:[{x:12,y:0,time:1,angle:0},{x:12,y:3,time:2,angle:90},{x:12,y:25,time:3,angle:90}]};
 const path=trajectory.motionPlans([v]).get(v.id);
 assert(path.length<37&&path.length>34);
 for(let i=1;i<path.duration*100;i++){
  const a=path.pose((i-1)/100),b=path.pose(i/100);
  assert(Math.abs(Math.hypot(b.a.x-a.a.x,b.a.y-a.a.y)-.1)<.001);
  assert(Math.abs(trajectory.normalizeHeading(b.angle-a.angle))<10);
 }
 assert.equal(trajectory.motionPlans([{...v,driveSpeed:72}]).get(v.id).duration,path.duration/2);
 assert.equal(trajectory.motionPlans([{...v,driveSpeed:0}]).get(v.id).duration,0);
 assert.equal(trajectory.motionPlans([{...v,driveSpeed:null}]).get(v.id).duration,3);
 const pair=trajectory.motionPlans([v,{...v,id:'b',a:{x:20,y:-5},driveSpeed:18}],{a:{x:20,y:0},participantIds:['a','b']});
 assert.equal(pair.get('b').delay,1);
 assert.deepEqual(pair.get('a').pose(2).a,pair.get('b').pose(2).a);
 console.log('Curves, constant distance per tick, speed changes, stopped vehicles, source timing and paired arrival passed.');
}
ids['ev-new'].click();
const place=(x,y,speed)=>{
 tools.find(x=>x.dataset.tool==='car').click();clickPoint(x,y);
 input('ev-drive-speed',String(speed));ids['ev-drive-speed'].onchange();
};
place(200,325,36);place(800,325,36);
ids['ev-aim'].click();clickPoint(500,325);
ids['ev-save'].click();
const staged=JSON.parse(storage.get('sv.editor-vial.v1.123'));
assert.equal(staged.elements[2].proposal,true);
assert.equal(staged.elements[0].driveSpeed,36);
assert.equal(staged.elements[1].driveSpeed,36);
assert.equal(staged.elements[0].route.length,0);
assert(Number(ids['ev-timeline'].max)>1);
ids['ev-timeline'].value=ids['ev-timeline'].max;ids['ev-timeline'].oninput();
assert.equal(ids['ev-response'].hidden,false);
const stop=Number(ids['ev-timeline'].value);
assert(stop>0&&stop<Number(ids['ev-timeline'].max));
ids['ev-timeline'].value='0';ids['ev-timeline'].oninput();
ids['ev-play'].click();
for(let n=0;n<60;n++)tick({deltaMS:50});
assert(Math.abs(Number(ids['ev-timeline'].value)-stop)<.00001);
let engine;
const update=Matter.Engine.update;
Matter.Engine.update=(e,dt)=>{engine=e;return update(e,dt)};
ids['ev-response'].click();
tick({deltaMS:50});
const [left,right]=engine.world.bodies;
assert(Math.abs(left.velocity.x)<1&&Math.abs(right.velocity.x)<1);
for(let n=0;n<100;n++)tick({deltaMS:50});
assert(left.position.x<right.position.x);
Matter.Engine.update=update;
ids['ev-reset'].click();
ids['ev-auto'].click();assert.equal(ids['ev-play'].disabled,true);
ids['ev-undo'].click();assert.equal(ids['ev-play'].disabled,false);
console.log('Paired routes, seek clamp, replay, Matter.js head-on response, restoration and undo passed.');
ids['ev-new'].click();
ids['ev-demo-cointzio'].click();
assert.equal(ids['ev-demo-cointzio'].hidden,true);
ids['ev-play'].click();
for(let n=0;n<80;n++)tick({deltaMS:50});
assert.equal(ids['ev-response'].hidden,false);
const lateralTime=Number(ids['ev-timeline'].value);
assert(lateralTime>2&&lateralTime<2.86);
let collisions=0;
Matter.Engine.update=(e,dt)=>{const result=update(e,dt);collisions+=e.pairs.collisionStart.length;return result};
ids['ev-response'].click();tick({deltaMS:100});
assert(collisions>0);
Matter.Engine.update=update;
console.log('Cointzio demo reached lateral contact at '+lateralTime.toFixed(3)+' s and triggered Matter.js collision.');
{
 const train={id:'tr',kind:'train',a:{x:0,y:0},angle:0,direction:'reverse',driveSpeed:36,wagons:4,wagonLength:12,headingMode:'track',route:[{x:10,y:0,time:1,angle:0}]};
 const plan=trajectory.motionPlans([train]).get(train.id);
 assert.equal(plan.speed,36);
 assert.equal(plan.length,10);
 assert(Math.abs(trajectory.normalizeHeading(plan.pose(.5).angle-180))<.1);
 console.log('Train reverse heading, speed and wagon route footprint passed.');
}

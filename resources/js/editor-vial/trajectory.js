export const MAX_ROUTE_POINTS=100;
const bounded=(value,min,max)=>typeof value==='number'&&Number.isFinite(value)?Math.min(max,Math.max(min,value)):null;
export function normalizeRoute(raw){
    if(!Array.isArray(raw))return [];
    const byTime=new Map();
    for(const item of raw.slice(0,MAX_ROUTE_POINTS)){
        if(!item||typeof item!=='object')continue;
        const time=bounded(item.time,.01,600),x=bounded(item.x,-10000,10000),y=bounded(item.y,-10000,10000),angle=bounded(item.angle,-360,360);
        if(time===null||x===null||y===null||angle===null)continue;
        const t=Math.round(time*100)/100;
        byTime.set(t,{time:t,x,y,angle});
    }
    return [...byTime.values()].sort((a,b)=>a.time-b.time);
}
export function routePoints(vehicle){
    return [{time:0,x:vehicle.a.x,y:vehicle.a.y,angle:vehicle.angle||0},...normalizeRoute(vehicle.route)];
}
export const headingModes=['track','recorded','reverse'];
export function normalizeHeading(value){
    return Number.isFinite(value)?((value+180)%360+360)%360-180:0;
}
function angularDelta(a,b){return normalizeHeading(b-a);}
function blendAngle(a,b,t){return a+angularDelta(a,b)*t;}
function directionBetween(a,b){
    const dx=b.x-a.x,dy=b.y-a.y;
    return Math.hypot(dx,dy)>.01?Math.atan2(dy,dx)*180/Math.PI:null;
}
export function headingModeFor(vehicle){
    if(headingModes.includes(vehicle.headingMode))return vehicle.headingMode;
    const frames=routePoints(vehicle);
    if(frames.length===1)return 'track';
    if(/\.csv$/i.test(vehicle.routeSource||''))return 'recorded';
    let moving=0;
    for(let i=1;i<frames.length;i++){
        const direction=directionBetween(frames[i-1],frames[i]);
        if(direction===null){
            if(Math.abs(angularDelta(frames[i-1].angle,frames[i].angle))>.25)return 'recorded';
            continue;
        }
        moving++;
        if(Math.abs(angularDelta(direction,frames[i].angle))>.25)return 'recorded';
    }
    return moving?'track':'recorded';
}
function visualHeadings(frames,mode){
    const offset=mode==='reverse'?180:0,headings=[];
    for(let i=1;i<frames.length;i++){
        const direction=directionBetween(frames[i-1],frames[i]);
        headings.push(direction===null?(headings.at(-1)??frames[0].angle):normalizeHeading(direction+offset));
    }
    return headings;
}
export function positionAt(vehicle,time){
    const frames=routePoints(vehicle),first=frames[0],last=frames[frames.length-1],mode=headingModeFor(vehicle);
    const automatic=mode!=='recorded',headings=automatic?visualHeadings(frames,mode):[];
    if(!Number.isFinite(time)||time<=0)return {a:{x:first.x,y:first.y},angle:first.angle};
    if(time>=last.time)return {a:{x:last.x,y:last.y},angle:automatic?(headings.at(-1)??last.angle):last.angle};
    for(let i=1;i<frames.length;i++){
        const b=frames[i],a=frames[i-1];
        if(time>b.time)continue;
        const t=(time-a.time)/(b.time-a.time);
        let angle=blendAngle(a.angle,b.angle,t);
        if(automatic){
            const current=headings[i-1],previous=headings[i-2],next=headings[i];
            const begin=previous===undefined?first.angle:blendAngle(previous,current,.5);
            const end=next===undefined?current:blendAngle(current,next,.5);
            const easing=v=>v*v*(3-2*v);
            angle=current;
            if(t<.15)angle=blendAngle(begin,current,easing(t/.15));
            else if(t>.85)angle=blendAngle(current,end,easing((t-.85)/.15));
        }
        return {a:{x:a.x+(b.x-a.x)*t,y:a.y+(b.y-a.y)*t},angle};
    }
    return {a:{x:last.x,y:last.y},angle:last.angle};
}
export function durationOf(elements){
    return elements.reduce((max,e)=>Math.max(max,...normalizeRoute(e.route).map(p=>p.time)),0);
}
export function observedSpeed(value){
    return typeof value==='number'&&Number.isFinite(value)&&value>=0&&value<=300?Math.round(value*10)/10:null;
}

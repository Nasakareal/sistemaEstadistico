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
export function positionAt(vehicle,time){
    const frames=routePoints(vehicle),first=frames[0],last=frames[frames.length-1];
    if(!Number.isFinite(time)||time<=0)return {a:{x:first.x,y:first.y},angle:first.angle};
    if(time>=last.time)return {a:{x:last.x,y:last.y},angle:last.angle};
    for(let i=1;i<frames.length;i++){
        const b=frames[i],a=frames[i-1];
        if(time>b.time)continue;
        const t=(time-a.time)/(b.time-a.time),delta=((b.angle-a.angle+180)%360+360)%360-180;
        return {a:{x:a.x+(b.x-a.x)*t,y:a.y+(b.y-a.y)*t},angle:a.angle+delta*t};
    }
    return {a:{x:last.x,y:last.y},angle:last.angle};
}
export function durationOf(elements){
    return elements.reduce((max,e)=>Math.max(max,...normalizeRoute(e.route).map(p=>p.time)),0);
}
export function observedSpeed(value){
    return typeof value==='number'&&Number.isFinite(value)&&value>=0&&value<=300?Math.round(value*10)/10:null;
}

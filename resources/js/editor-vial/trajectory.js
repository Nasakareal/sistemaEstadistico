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

export function motionPlans(vehicles,contact){
    const plans=new Map();
    const distance=(a,b)=>Math.hypot(b.x-a.x,b.y-a.y);
    const mix=(a,b,t)=>({x:a.x+(b.x-a.x)*t,y:a.y+(b.y-a.y)*t});
    const pair=vehicles.filter(v=>contact?.participantIds.includes(v.id));
    for(const v of vehicles){
        const direct=pair.length===2&&pair.includes(v);
        const speed=v.driveSpeed??(direct?30:null);
        const points=direct?[v.a,contact.a]:routePoints(v);
        if(speed==null){
            plans.set(v.id,{frames:points,duration:points.at(-1).time,delay:0,pose:t=>positionAt(v,t),speed:null});
            continue;
        }
        const frames=[{...v.a,time:0}],offset=(v.headingMode==='reverse'||v.kind==='train'&&v.direction==='reverse')?180:0;
        let length=0;
        function add(p){
            const last=frames.at(-1),d=distance(last,p);
            if(d<1e-7)return;
            length+=d;
            frames.push({x:p.x,y:p.y,time:speed?length*3.6/speed:0});
        }
        for(let i=1;i<points.length;i++){
            const a=points[i-1],b=points[i],c=points[i+1];
            if(!c||v.roundTurns===false){add(b);continue;}
            const x=distance(a,b),y=distance(b,c),r=Math.min(10,.45*x,.45*y);
            if(!r){add(b);continue;}
            const start=mix(b,a,r/x),end=mix(b,c,r/y);
            add(start);
            for(let k=1;k<=32;k++){
                const t=k/32;
                add(mix(mix(start,b,t),mix(b,end,t),t));
            }
        }
        const plan={frames,speed,direct,length,delay:0,duration:frames.at(-1).time};
        plan.pose=time=>{
            if(!speed||frames.length<2)return {a:v.a,angle:v.angle};
            const t=Math.max(0,Math.min(time-plan.delay,frames.at(-1).time));
            let lo=1,hi=frames.length-1;
            while(lo<hi){
                const mid=(lo+hi)>>1;
                if(frames[mid].time<t)lo=mid+1;
                else hi=mid;
            }
            const a=frames[lo-1],b=frames[lo];
            const heading=i=>{
                const p=frames[i-1],q=frames[i];
                return Math.atan2(q.y-p.y,q.x-p.x)*180/Math.PI;
            };
            const u=(t-a.time)/(b.time-a.time),angle=heading(lo);
            const start=lo===1?angle:blendAngle(heading(lo-1),angle,.5);
            const end=lo===frames.length-1?angle:blendAngle(angle,heading(lo+1),.5);
            const window=Math.min(.5,.25/distance(a,b));
            const yaw=u<window?blendAngle(start,angle,u/window):u>1-window?blendAngle(end,angle,(u-1+window)/window):angle;
            return {a:mix(a,b,u),angle:normalizeHeading(yaw+offset)};
        };
        plans.set(v.id,plan);
    }
    if(pair.length===2){
        const group=pair.map(v=>plans.get(v.id)),arrival=Math.max(...group.map(p=>p.duration));
        for(const p of group)if(p.speed){p.delay=arrival-p.duration;p.duration=arrival;}
    }
    return plans;
}

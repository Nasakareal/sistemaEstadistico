const models = [
    ['city','Urbano pequeño','Automóviles','hatch',3.55,1.65,0x60a5fa],
    ['hatch3','Hatchback 3 puertas','Automóviles','hatch',3.90,1.70,0xf59e0b],
    ['hatch5','Hatchback 5 puertas','Automóviles','hatch',4.10,1.77,0x7dd3fc],
    ['sedanSub','Sedán subcompacto','Automóviles','sedan',4.25,1.72,0xa3b6c8],
    ['sedanCompact','Sedán compacto','Automóviles','sedan',4.55,1.80,0xdce3eb],
    ['sedanMedium','Sedán mediano','Automóviles','sedan',4.80,1.85,0x94a3b8],
    ['sedanFull','Sedán grande','Automóviles','sedan',5.10,1.94,0x64748b],
    ['coupe','Coupé','Automóviles','coupe',4.45,1.84,0xf97316],
    ['sport','Deportivo','Automóviles','sport',4.50,1.95,0xdc2626],
    ['convertible','Convertible','Automóviles','convertible',4.42,1.82,0x22c55e],
    ['wagon','Familiar / station wagon','Automóviles','wagon',4.75,1.84,0xeab308],
    ['evCompact','Eléctrico compacto','Automóviles','hatch',4.20,1.82,0x22d3ee],
    ['crossCompact','Crossover compacto','SUV y pickups','suv',4.25,1.80,0x14b8a6],
    ['suvSmall','SUV compacta','SUV y pickups','suv',4.50,1.85,0x6b8f71],
    ['suvMedium','SUV mediana','SUV y pickups','suv',4.75,1.94,0x64748b],
    ['suvFull','SUV grande','SUV y pickups','suv',5.25,2.00,0xcbd5e1],
    ['pickupSingle','Pickup cabina sencilla','SUV y pickups','pickupSingle',5.00,1.85,0xd1d5db],
    ['pickupExtra','Pickup cabina extendida','SUV y pickups','pickupExtra',5.20,1.90,0xfbbf24],
    ['pickupCrew','Pickup doble cabina','SUV y pickups','pickupCrew',5.35,1.95,0x3d8aa7],
    ['pickupFull','Pickup tamaño completo','SUV y pickups','pickupCrew',5.85,2.03,0xe2e8f0],
    ['minivan','Miniván familiar','Vans y utilitarios','van',4.85,1.86,0x94a3b8],
    ['vanPanel','Van panel de carga','Vans y utilitarios','panel',4.85,1.90,0xe2e8f0],
    ['vanPassenger','Van de pasajeros','Vans y utilitarios','van',5.20,2.00,0x67e8f9],
    ['vanHigh','Van de techo alto','Vans y utilitarios','panel',6.00,2.05,0xcbd5e1],
    ['vanMinibus','Microbús tipo van','Vans y utilitarios','van',6.70,2.10,0xfacc15],
    ['boxLight','Camión ligero de caja','Carga','box',6.00,2.15,0xf8fafc],
    ['boxMedium','Camión de reparto mediano','Carga','box',8.00,2.40,0x3b82f6],
    ['rigidHeavy','Camión rígido pesado','Carga','box',10.00,2.50,0xe2e8f0],
    ['flatbed','Camión de plataforma','Carga','flatbed',8.50,2.45,0xf59e0b],
    ['dump','Camión de volteo','Carga','dump',8.00,2.50,0xc2410c],
    ['tankRigid','Camión cisterna','Carga','tank',8.50,2.50,0x38bdf8],
    ['towFlatbed','Grúa de plataforma','Carga','flatbed',7.50,2.35,0xffc857],
    ['tractor','Tractocamión sin remolque','Carga','tractor',6.50,2.50,0x2563eb],
    ['semiBox','Tractocamión con caja','Carga','semiBox',16.50,2.55,0xe2e8f0],
    ['semiFlat','Tractocamión plataforma','Carga','semiFlat',16.50,2.55,0x64748b],
    ['semiTank','Tractocamión cisterna','Carga','semiTank',16.50,2.55,0x0ea5e9],
    ['semiDump','Tractocamión góndola','Carga','semiDump',15.50,2.55,0xf97316],
    ['microbus','Microbús urbano','Transporte colectivo','bus',7.00,2.25,0x22c55e],
    ['midibus','Autobús mediano','Transporte colectivo','bus',9.20,2.45,0x38bdf8],
    ['cityBus','Autobús urbano','Transporte colectivo','bus',12.00,2.55,0x3b82f6],
    ['coach','Autobús foráneo','Transporte colectivo','coach',13.00,2.55,0x94a3b8],
    ['articBus','Autobús articulado','Transporte colectivo','articBus',18.00,2.55,0x22c55e],
    ['scooter','Motocicleta tipo scooter','Dos ruedas','scooter',1.85,.68,0xf59e0b],
    ['motorUrban','Motocicleta urbana','Dos ruedas','motorcycle',2.05,.78,0xdc2626],
    ['motorSport','Motocicleta deportiva','Dos ruedas','motorcycle',2.10,.82,0x2563eb],
    ['motorTour','Motocicleta de turismo','Dos ruedas','touring',2.40,.95,0x64748b],
    ['motorCargo','Motocicleta de reparto','Dos ruedas','deliveryMoto',2.20,.85,0x22c55e],
    ['bicycle','Bicicleta','Dos ruedas','bicycle',1.80,.62,0x22d3ee],
    ['ebike','Bicicleta eléctrica','Dos ruedas','bicycle',1.90,.66,0x84cc16],
    ['ambulance','Ambulancia tipo van','Emergencias','ambulance',5.95,2.08,0xf1f5f9],
    ['patrolSedan','Unidad policial genérica','Emergencias','patrol',4.80,1.88,0xe2e8f0],
    ['patrolPickup','Pickup de servicio genérica','Emergencias','rescuePickup',5.35,1.95,0xe2e8f0],
    ['fireTruck','Unidad de bomberos genérica','Emergencias','fire',8.50,2.48,0xdc2626]
];
export const VEHICLE_CATALOG = models.map(([id,label,category,shape,length,width,color])=>({id,label,category,shape,length,width,color}));
const vehicleIndex = Object.fromEntries(VEHICLE_CATALOG.map(v=>[v.id,v]));
export const VEHICLE_GROUPS = [...new Set(VEHICLE_CATALOG.map(v=>v.category))];
export function vehicleSpec(id,kind){
    return Object.prototype.hasOwnProperty.call(vehicleIndex,id)?vehicleIndex[id]:vehicleIndex[kind==='truck'?'pickupCrew':'sedanCompact'];
}
export const BUILDING_TYPES = {
    house:{label:'Casa · techo plano',length:8,width:6,color:0xb1a89a},
    gable:{label:'Casa · techo a dos aguas',length:9,width:7,color:0x9a5c45},
    shop:{label:'Local comercial',length:10,width:7,color:0x99a6b3},
    warehouse:{label:'Bodega / nave',length:18,width:12,color:0x8fa0ac},
    wall:{label:'Muro / barda',length:12,width:.35,color:0xa8a29e}
};
export const buildingSpec=id=>Object.prototype.hasOwnProperty.call(BUILDING_TYPES,id)?BUILDING_TYPES[id]:BUILDING_TYPES.house;
export function validColor(value,fallback){
    return typeof value==='number'&&Number.isInteger(value)&&value>=0&&value<=0xffffff?value:fallback;
}
const shade=(color,factor)=>[16,8,0].reduce((acc,shift)=>acc|(Math.max(0,Math.min(255,Math.round(((color>>shift)&255)*factor)))<<shift),0);
const rect=(x,y,w,h)=>[[x,y],[x+w,y],[x+w,y+h],[x,y+h]];
const rounded=(x,y,w,h,rx,ry)=>{
    rx=Math.min(w/2,rx);ry=Math.min(h/2,ry);
    const points=[];
    for(const [cx,cy,start] of [[x+w-rx,y+ry,-90],[x+w-rx,y+h-ry,0],[x+rx,y+h-ry,90],[x+rx,y+ry,180]]){
        for(let i=0;i<=4;i++){const a=(start+i*22.5)*Math.PI/180;points.push([cx+rx*Math.cos(a),cy+ry*Math.sin(a)]);}
    }
    return points;
};
const ellipse=(x,y,rx,ry)=>Array.from({length:20},(_,i)=>[x+rx*Math.cos(i*Math.PI/10),y+ry*Math.sin(i*Math.PI/10)]);
export function vehicleArtwork(model,color){
    const spec=typeof model==='string'?vehicleSpec(model):model,base=validColor(color,spec.color),dark=0x17212c,glass=0x263f50,lightGlass=0x456273,art=[];
    const add=(points,c)=>art.push({points,color:c});
    const rr=(x,y,w,h,rx,ry,c)=>add(rounded(x,y,w,h,rx,ry),c);
    const r=(x,y,w,h,c)=>add(rect(x,y,w,h),c);
    const body=(x,y,w,h,rx=.045,ry=.085,c=base)=>{
        rr(x-.005,y-.015,w+.01,h+.03,rx+.005,ry+.015,dark);
        rr(x,y,w,h,rx,ry,c);
        rr(x+.008,y+.02,w-.016,.04,rx,.02,shade(c,1.2));
        rr(x+.008,y+h-.06,w-.016,.04,rx,.02,shade(c,.76));
    };
    const wheels=(axes,width=.115)=>{
        for(const x of axes)for(const y of [-.49,.49-width])rr(x-.047,y,.094,width,.015,.035,0x101820);
    };
    const lights=(front=.475,rear=-.475,half=.40)=>{
        for(const y of [-half,half-.10]){
            rr(front-.025,y,.03,.10,.01,.02,0xe9f5ff);
            rr(rear,y,.03,.10,.01,.02,0xe54a48);
        }
    };
    const mirrors=(x=.15)=>{for(const y of [-.50,.43])rr(x,y,.05,.07,.015,.02,shade(base,.82));};
    const cab=(back,front)=>{
        const w=front-back;
        rr(back,-.37,w,.74,.045,.1,glass);
        add([[front-w*.23,-.33],[front-.014,-.29],[front-.014,.29],[front-w*.23,.33]],lightGlass);
        rr(back+.018,-.265,w*.64,.53,.035,.07,shade(base,1.07));
        for(const y of [-.37,.30])r(back+.035,y,w*.52,.07,dark);
    };
    const bed=(back,front,style='flat')=>{
        body(back,-.43,front-back,.86,.025,.045,style==='dump'?shade(base,.9):shade(base,.83));
        r(back+.013,-.335,front-back-.026,.67,style==='dump'?shade(base,.65):0x53606b);
        if(style==='dump'||style==='flat')for(let x=back+.035;x<front-.02;x+=.055)r(x,-.33,.009,.66,shade(base,1.12));
        if(style==='box'){rr(back+.02,-.37,front-back-.04,.74,.015,.025,shade(base,1.08));r(back+.025,-.02,front-back-.05,.04,shade(base,.90));}
        if(style==='tank'){rr(back+.025,-.36,front-back-.05,.72,.055,.26,shade(base,1.18));for(const x of [back+(front-back)*.25,back+(front-back)*.65])r(x,-.34,.009,.68,shade(base,.72));}
    };
    const shape=spec.shape;
    if(['sedan','hatch','wagon','coupe','sport','convertible','suv','patrol'].includes(shape)){
        wheels([-.30,.29]);
        const sport=['coupe','sport','convertible'].includes(shape);
        const rear=['hatch','wagon','suv'].includes(shape)?-.43:-.28;
        add([[-.50,-.28],[-.46,-.40],[-.30,-.47],[.30,-.47],[.43,-.38],[.50,-.24],[.50,.24],[.43,.38],[.30,.47],[-.30,.47],[-.46,.40],[-.50,.28]],dark);
        add([[-.485,-.26],[-.445,-.39],[-.30,-.445],[.28,-.445],[.42,-.36],[.485,-.23],[.485,.23],[.42,.36],[.28,.445],[-.30,.445],[-.445,.39],[-.485,.26]],base);
        rr(-.43,-.405,.78,.04,.03,.02,shade(base,1.25));rr(-.43,.37,.78,.04,.03,.02,shade(base,.72));
        cab(rear,sport?.20:.26);
        rr(.28,-.28,.15,.56,.02,.06,shade(base,1.13));
        if(rear>-.40)rr(-.455,-.29,.13,.58,.025,.06,shade(base,.90));
        if(shape==='convertible'){rr(-.26,-.27,.40,.54,.03,.06,0x26323c);for(const y of [-.16,.08])rr(-.06,y,.10,.10,.02,.03,0x9ca3af);}
        if(shape==='suv'||shape==='wagon'){for(const y of [-.29,.27])rr(rear+.05,y,.40,.025,.012,.012,0x66737d);}
        if(shape==='patrol'){r(-.40,-.38,.78,.07,0x263a52);r(-.40,.31,.78,.07,0x263a52);rr(.02,-.28,.075,.56,.012,.025,0x1e293b);r(.025,-.26,.065,.24,0x3b82f6);r(.025,.02,.065,.24,0xef4444);}
        lights();mirrors();
    }else if(['pickupSingle','pickupExtra','pickupCrew','rescuePickup'].includes(shape)){
        wheels([-.28,.30]);body(-.49,-.45,.98,.90);
        const cabBack=shape==='pickupSingle'?.015:shape==='pickupExtra'?-.08:-.16;
        bed(-.47,cabBack-.02,'flat');cab(cabBack,.28);rr(.30,-.29,.14,.58,.02,.06,shade(base,1.13));lights();mirrors();
        if(shape==='rescuePickup'){r(.025,-.27,.055,.25,0x3b82f6);r(.025,.02,.055,.25,0xef4444);}
    }else if(['van','panel','ambulance','bus','coach','articBus'].includes(shape)){
        wheels(shape==='articBus'?[-.36,-.03,.35]:[-.32,.32]);
        body(-.49,-.445,.98,.89,.045,.09);
        if(shape==='articBus'){for(let x=-.04;x<.06;x+=.015)r(x,-.44,.009,.88,0x475569);}
        for(const y of [-.39,.28]){
            if(shape==='panel'||shape==='ambulance'){r(-.43,y,.55,.11,shade(base,.82));}
            else for(let x=-.43;x<.28;x+=.105)rr(x,y,.075,.11,.012,.02,glass);
        }
        rr(.33,-.34,.12,.68,.025,.08,lightGlass);rr(-.34,-.25,.62,.50,.035,.06,shade(base,1.10));
        if(['bus','coach','articBus'].includes(shape)){rr(-.15,-.15,.28,.30,.025,.04,shade(base,.82));for(let x=-.10;x<.10;x+=.04)r(x,-.12,.012,.24,0x8b9eab);}
        if(shape==='ambulance'){r(-.28,-.09,.22,.18,0xef4444);r(-.23,-.20,.12,.40,0xef4444);rr(.26,-.30,.055,.60,.012,.025,0xef4444);}
        lights();mirrors(.34);
    }else if(['box','flatbed','dump','tank','tractor','semiBox','semiFlat','semiTank','semiDump','fire'].includes(shape)){
        const semi=shape.startsWith('semi'),cabBack=semi?.22:.12;
        if(semi){wheels([-.40,-.31,.16,.38]);r(.10,-.27,.24,.54,0x34424e);}
        else wheels([-.32,-.22,.34]);
        if(shape!=='tractor'){
            const style=shape==='box'||shape==='semiBox'?'box':shape==='dump'||shape==='semiDump'?'dump':shape==='tank'||shape==='semiTank'?'tank':'flat';
            bed(-.49,cabBack-.035,style);
        }else{
            body(-.48,-.39,.56,.78,.02,.04,0x56616b);rr(-.34,-.15,.16,.30,.03,.04,0x111c27);
        }
        body(cabBack,-.445,.49-cabBack,.89,.04,.075);cab(cabBack+.025,.44);lights();mirrors(.35);
        if(shape==='fire'){rr(-.36,-.12,.46,.24,.02,.02,0xcbd5e1);for(let x=-.33;x<.06;x+=.055)r(x,-.10,.015,.20,0x78838e);r(.21,-.25,.035,.50,0xef4444);}
    }else{
        const bicycle=shape==='bicycle',scooter=shape==='scooter';
        for(const x of [-.35,.35])rr(x-.11,-.08,.22,.16,.03,.055,0x101820);
        r(-.32,-.025,.63,.05,0x78909c);rr(-.26,-.16,.24,.32,.025,.06,dark);
        if(bicycle){r(-.18,-.045,.34,.09,base);rr(-.23,-.11,.12,.22,.02,.045,dark);}
        else{
            rr(-.12,-.27,.34,.54,.06,.17,base);rr(.05,-.18,.12,.36,.03,.07,shade(base,1.2));rr(-.20,-.22,.19,.44,.03,.09,0x26323c);
            if(scooter)rr(.14,-.32,.20,.64,.055,.16,base);
            if(shape==='touring'||shape==='deliveryMoto')rr(-.40,-.26,.18,.52,.025,.05,shade(base,.85));
        }
        r(.23,-.43,.035,.86,0x1a2832);for(const y of [-.51,.43])rr(.22,y,.08,.08,.02,.028,shade(base,.8));rr(.40,-.10,.07,.20,.02,.04,0xe9f5ff);rr(-.44,-.09,.06,.18,.02,.04,0xe54a48);
    }
    return art;
}
export function buildingArtwork(type,color){
    const spec=buildingSpec(type),base=validColor(color,spec.color),art=[],add=(points,c)=>art.push({points,color:c});
    add(rect(-.5,-.5,1,1),0x27303a);
    add(rect(-.475,-.45,.95,.9),base);
    if(type==='wall'){add(rect(-.49,-.28,.98,.56),shade(base,1.15));return art;}
    if(type==='gable'){
        add([[-.46,-.42],[.46,-.42],[.46,0],[-.46,0]],shade(base,1.18));
        add(rect(-.46,0,.92,.42),shade(base,.72));
        add(rect(-.46,-.012,.92,.024),0x6b4b3c);
    }else if(type==='warehouse'){
        for(let x=-.43;x<.43;x+=.09)add(rect(x,-.43,.012,.86),shade(base,.84));
        add(rect(-.39,-.035,.78,.07),shade(base,1.17));
    }else{
        add(rect(-.43,-.39,.86,.78),shade(base,1.12));
        add(rect(-.37,-.31,.74,.62),base);
        add(rect(.22,-.24,.12,.19),shade(base,.65));
        add(rect(-.32,.13,.13,.14),shade(base,.81));
    }
    return art;
}
export function drawThumbnail(canvas,art,length,width){
    const ctx=canvas.getContext('2d');
    if(!ctx)return;
    const factor=Math.min((canvas.width-8)/length,(canvas.height-8)/width);
    ctx.clearRect(0,0,canvas.width,canvas.height);
    ctx.save();ctx.translate(canvas.width/2,canvas.height/2);
    for(const shape of art){
        ctx.beginPath();
        shape.points.forEach(([x,y],i)=>i?ctx.lineTo(x*length*factor,y*width*factor):ctx.moveTo(x*length*factor,y*width*factor));
        ctx.closePath();ctx.fillStyle='#'+shape.color.toString(16).padStart(6,'0');ctx.fill();
    }
    ctx.restore();
}

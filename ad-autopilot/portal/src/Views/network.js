"use strict";

(() => {
    const frame = document.getElementById("network");
    const svg = frame.querySelector("svg");
    const tip = frame.querySelector(".node-tip");
    const markets = JSON.parse(frame.dataset.markets);
    const totals = JSON.parse(frame.dataset.totals);
    const scope = document.getElementById("scope");
    const tableSlot = document.querySelector(".map-table");
    const table = document.querySelector(".table-panel");
    const heading = table.previousElementSibling;
    const context = document.querySelector("[data-context]");
    const summary = context.textContent;
    const stage = document.querySelector(".map-stage");
    const controls = document.querySelectorAll("[data-map]");
    const zoomIn = document.querySelector('[data-map="plus"]');
    const zoomOut = document.querySelector('[data-map="minus"]');
    const focus = ["ctr","cpc_usd","cpa_usd","roas"];
    const labels = ["CTR","CPC","CPA","ROAS"];
    const shades = {
        gold:["#fffbea","#ffdc95","#cc8a42","#513620"],
        rose:["#fff2f7","#ffadc4","#c95b81","#572738"],
        iris:["#faf5ff","#c8b6ff","#9374db","#39295f"],
        jade:["#edfef9","#abf8d7","#50be97","#144737"]
    };
    let scale=1, dx=0, dy=0, drag=null, layer, width, height;
    const radians = a=>a*Math.PI/180;
    const offset = (p,a,x,y=x)=>[p[0]+Math.cos(radians(a))*x,p[1]+Math.sin(radians(a))*y];
    function value(row,key) {
        if (row[key] == null) return "—";
        const decimals = key==="conversions" ? 0 : 2;
        const num = Number(row[key]).toLocaleString("en-US",{minimumFractionDigits:decimals,maximumFractionDigits:decimals});
        if (key==="roas") return num+"×";
        if (key==="ctr") return num+"%";
        return key==="conversions" ? num : "$"+num;
    }

    function selectMarket(code) {
        scope.value=code;
        const selected=markets.find(m=>m.code===code);
        context.textContent=selected ? selected.code+" · "+value(selected.metrics,"spend")+" spend" : summary;
        const bars=document.querySelector(".pulse-bars");
        bars.replaceChildren();
        bars.setAttribute("aria-label",selected ? "Spend by campaign" : "Daily spend");
        const series=selected ? selected.campaigns.map(item=>Number(item.spend)) : JSON.parse(frame.dataset.spend).map(Number);
        const max=series.reduce((peak,n)=>Math.max(peak,n),.01);
        const spacing=96/series.length;
        for(const [index,amount] of series.entries()){
            const x=(index+.5)*spacing;
            const bar=svgNode(bars,"line",{x1:x,x2:x,y1:50,y2:50-47*amount/max,stroke:"currentColor",
                "stroke-dasharray":"2 2","stroke-width":Math.min(7,spacing*.68)});
            svgNode(bar,"title",{},(selected ? selected.campaigns[index].campaign_name : "Day "+(index+1))+" · "+value({spend:amount},"spend"));
        }
        document.querySelectorAll("[data-field]").forEach(field=>{
            field.textContent=value(selected?.metrics ?? totals,field.dataset.field);
            field.classList.toggle("long-value",field.textContent.length>11);
        });
        let matches=0;
        for(const alert of document.querySelectorAll(".signal")) {
            alert.hidden=Boolean(code && code!==alert.dataset.region);
            if (!alert.hidden) matches++;
        }
        document.querySelector(".quiet").hidden=matches>0;
        document.querySelector(".flag-list").scrollTop=0;
        for(const group of svg.querySelectorAll("[data-code]")) {
            const active=group.dataset.code===code;
            group.setAttribute("aria-pressed",String(active));
            group.classList.toggle("dimmed",Boolean(code && !active && group.dataset.code));
        }
        tip.hidden=true;
    }
    scope.addEventListener("change",()=>{
        if (markets.length>7 && !stage.hidden) draw();
        else selectMarket(scope.value);
    });

    function paintDefs() {
        const defs=svgNode(svg,"defs",{});
        for (const [name,colors] of Object.entries(shades)) {
            const light=svgNode(defs,"radialGradient",{id:name,cx:".32",cy:".22",r:".82"});
            const aura=svgNode(defs,"radialGradient",{id:name+"Glow"});
            colors.forEach((color,i)=>svgNode(light,"stop",{offset:[0,.32,.76,1][i],"stop-color":color}));
            svgNode(aura,"stop",{offset:0,"stop-color":colors[1],"stop-opacity":.68});
            svgNode(aura,"stop",{offset:1,"stop-color":colors[2],"stop-opacity":0});
        }
    }
    function orb(group,[cx,cy],r,color) {
        const [white,light]=shades[color];
        const ring=(radius,attrs)=>svgNode(group,"circle",{cx,cy,r:radius,fill:"none",...attrs});
        ring(r*2.9,{fill:"url(#"+color+"Glow)"});
        if (r>=7) {
            ring(r*1.6,{stroke:light,opacity:.55,"stroke-dasharray":"1 2","stroke-width":r*.16});
            ring(r*1.41,{stroke:white,opacity:.55,"stroke-width":.75});
            ring(r*1.22,{stroke:light,opacity:.8,"stroke-width":1.2});
        }
        if (r>20) {
            ring(r*1.85,{stroke:"#ffe5b6","stroke-width":7,"stroke-dasharray":"1 4",opacity:.8});
            ring(r*1.68,{stroke:"#fff2ca","stroke-width":2,opacity:.7});
            ring(r*2.12,{stroke:light,opacity:.48,"stroke-dasharray":"3 5"});
        }
        ring(r,{fill:"url(#"+color+")",stroke:white,"stroke-width":.8});
        ring(r+2,{stroke:light,"stroke-width":.6,opacity:.7});
        svgNode(group,"ellipse",{cx:cx-r*.32,cy:cy-r*.46,rx:r*.27,ry:r*.14,fill:"#fff",opacity:.65,transform:"rotate(-38 "+cx+" "+cy+")"});
    }
    function beam(group,from,to,tone,weight) {
        const [x1,y1]=from,[x2,y2]=to;
        const stroke=shades[tone][1];
        if(weight===2) {
            const angle=Math.atan2(y2-y1,x2-x1)*180/Math.PI;
            for(const sign of [-1,1]) {
                const [x,y]=offset(from,angle+90,sign*7);
                svgNode(group,"line",{x1:x,y1:y,x2,y2,stroke,"stroke-width":.65,opacity:.48});
                const [sx,sy]=offset(from,angle+90,sign*10);
                svgNode(group,"line",{x1:sx,y1:sy,x2,y2,stroke,"stroke-width":.75,"stroke-dasharray":"1 4",opacity:.5});
            }
            svgNode(group,"line",{x1,y1,x2,y2,stroke,"stroke-width":4,opacity:.19,class:"haze"});
        }
        svgNode(group,"line",{x1,y1,x2,y2,stroke,"stroke-width":weight===2?1.35:.85,
            "stroke-dasharray":weight===0?"2 2":"none",opacity:weight===0?.65:.92});
        if(weight===2) {
            const x=x1+.68*(x2-x1),y=y1+.68*(y2-y1);
            svgNode(group,"circle",{cx:x,cy:y,r:11,fill:"url(#goldGlow)"});
            svgNode(group,"circle",{cx:x,cy:y,r:1.8,fill:"#ffffea"});
        }
    }
    function caption(group,x,y,text,sub,anchor="middle") {
        const g=svgNode(group,"g",{transform:"translate("+x+" "+y+")","text-anchor":anchor});
        svgNode(g,"text",{class:"node-title"},text);
        if (sub) {
            const w=sub.length*6.9+13;
            const left=anchor==="middle"?-w/2:anchor==="end"?-w:0;
            svgNode(g,"rect",{x:left,y:6,width:w,height:19,rx:5,class:"value-chip"});
            svgNode(g,"text",{x:left+w/2,y:19,"text-anchor":"middle",class:"node-value"},sub);
        }
    }
    function tooltip(node,text) {
        node.addEventListener("pointerenter",event=>{
            if (drag || event.pointerType==="touch") return;
            tip.textContent=text;
            tip.hidden=false;
            const rect=frame.getBoundingClientRect();
            tip.style.left=Math.max(0,Math.min(width-tip.offsetWidth,event.clientX-rect.left+10))+"px";
            tip.style.top=Math.max(0,Math.min(height-tip.offsetHeight,event.clientY-rect.top+14))+"px";
        });
        node.addEventListener("pointerleave",()=>tip.hidden=true);
    }
    function button(code,label) {
        const node=svgNode(layer,"g",{"data-code":code,role:"button","aria-label":label,tabindex:0});
        node.addEventListener("click",()=>selectMarket(code));
        node.addEventListener("keydown",event=>{
            if (["Enter"," "].includes(event.key)) {
                event.preventDefault();
                selectMarket(code);
            }
        });
        return node;
    }
    function draw() {
        if (!frame.clientWidth || !frame.clientHeight) return;
        width=frame.clientWidth; height=frame.clientHeight;
        const compact=width<570 || height<415;
        const center=[width*.5,height*.48];
        const factor=Math.min(1.22,width/800,height/620);
        const radius=Math.max(.63,factor);
        svg.replaceChildren();
        paintDefs();
        layer=svgNode(svg,"g",{});
        // Decorative star field stays stable through resize and zoom.
        for (let i=1;i<=380;i++) {
            const x=(Math.sin(i*719)+1)*width/2, y=(Math.cos(i*151)+1)*height/2;
            svgNode(layer,"circle",{cx:x,cy:y,r:i%11===0?1.1:.55,opacity:(i%5+1)*.065,fill:"#fff4c4"});
        }
        for (const size of [.19,.37,.57]) {
            svgNode(layer,"circle",{cx:center[0],cy:center[1],r:size*Math.min(width,height),stroke:"var(--accent)",
                opacity:.14,fill:"none","stroke-dasharray":"1 5"});
        }
        const edges=svgNode(layer,"g",{"pointer-events":"none"});
        // Keep labels legible on large imports. Other markets stay available via the picker and table.
        const count=Math.min(7,markets.length);
        const dense=count>5;
        const hubR=24*radius;
        const shown=markets.slice(0,count);
        const chosen=markets.find(m=>m.code===scope.value);
        if(chosen && !shown.includes(chosen)) shown[count-1]=chosen;
        shown.forEach((market,i)=>{
            const angle=count===5?[-155,-87,-18,48,131][i] : -90+i*360/count;
            const p=offset(center,angle,width*(compact ? .308 : .305),height*(compact ? .30 : .313));
            const group=button(market.code,market.name+" · "+market.share+" of spend");
            const wire=svgNode(edges,"g",{});
            beam(wire,center,p,i%2?"jade":"gold",2);
            // A campaign branches into the four SQL-calculated performance metrics.
            const children=market.campaigns;
            const maxChildren=dense || compact ? 1 : 3;
            const visible=children.slice(0,maxChildren);
            const leaves=[];
            visible.forEach((row,j)=>{
                const direction=(count===5?[-177,-47,-48,20,160][i]:angle)+(j-(visible.length-1)/2)*55;
                const point=offset(p,direction,factor*95);
                const satellite=[Math.max(16,Math.min(width-16,point[0])),Math.max(16,Math.min(height-16,point[1]))];
                beam(wire,p,satellite,"iris",1);
                const planet=svgNode(group,"g",{});
                orb(planet,satellite,9*radius,"iris");
                tooltip(planet,row.campaign_name+" · "+row.campaign_id+" · "+value(row,"spend"));
                focus.forEach((key,k)=>{
                    const parent=k<2?p:satellite;
                    const branches=[[-78,148,-63,121],[-132,24,-10,44],[-126,11,-85,15],[-54,179,-22,58],[-128,0,196,126]];
                    const a=count===5 && visible.length===1?branches[i][k]:direction+[-82,81,-31,42][k];
                    const end=offset(parent,a,(k%2?78:56)*factor);
                    if (end[0]<7||end[0]>width-7||end[1]<8||end[1]>height-8) {
                        end.splice(0,2,...offset(parent,a+160,40*factor));
                    }
                    beam(wire,parent,end,"jade",0);
                    const leaf=svgNode(group,"g",{});
                    orb(leaf,end,4.7*radius,"jade");
                    tooltip(leaf,row.campaign_id+" · "+labels[k]+" "+value(row,key));
                    if (!compact && count===5 && children.length===1 && k===0) leaves.push(end);
                });
            });
            for (const leaf of leaves) {
                svgNode(group,"text",{x:leaf[0],y:leaf[1]-12,class:"node-value","text-anchor":"middle"},"CTR "+value(children[0],"ctr"));
            }
            const r=(dense?10:15)*radius;
            orb(group,p,r,"rose");
            const labelY=p[1]+r*1.7+(compact?13:18);
            if (count!==5 && Math.sin(radians(angle))>.75) {
                caption(group,p[0]+r*1.9,labelY-30,compact||dense?market.code:market.name,dense?"":market.share,"start");
            } else {
                caption(group,p[0],labelY,compact||dense?market.code:market.name,dense?"":market.share);
            }
            tooltip(group,market.name+" · "+value(market.metrics,"spend")+" spend · "+children.length+" campaign records");
        });
        const hub=button("","Inspect all markets");
        orb(hub,center,hubR,"gold");
        caption(hub,center[0],center[1]+hubR*2.2+16,"All markets",value(totals,"spend"));
        selectMarket(scope.value);
        transform();
    }
    function transform() {
        const x=width/2, y=height/2;
        dx=Math.max(-x*scale,Math.min(x*scale,dx));
        dy=Math.max(-y*scale,Math.min(y*scale,dy));
        layer?.setAttribute("transform","translate("+(x+dx)+" "+(y+dy)+") scale("+scale+") translate("+(-x)+" "+(-y)+")");
        zoomOut.disabled=scale<=.65;
        zoomIn.disabled=scale>=2.5;
    }
    controls.forEach(control=>control.addEventListener("click",()=>{
        switch(control.dataset.map) {
            case "expand":
                if(document.fullscreenElement) document.exitFullscreen();
                else document.documentElement.requestFullscreen();
                return;
            case "fit": scale=1; dx=dy=0; break;
            case "plus": scale=Math.min(2.5,scale+.25);break;
            case "minus": scale=Math.max(.65,scale-.25);break;
        }
        transform();
    }));
    if (!document.fullscreenEnabled) document.querySelector('[data-map="expand"]').parentElement.hidden=true;
    svg.addEventListener("pointerdown",event=>{
        if (event.button!==0 || event.target.closest("[data-code]")) return;
        tip.hidden=true;
        drag=[event.clientX-dx,event.clientY-dy];
        svg.setPointerCapture(event.pointerId);
    });
    svg.addEventListener("pointermove",event=>{
        if(!drag) return;
        dx=event.clientX-drag[0];dy=event.clientY-drag[1];transform();
    });
    svg.addEventListener("lostpointercapture",()=>drag=null);
    document.querySelectorAll("[data-mode]").forEach(btn=>btn.addEventListener("click",()=>{
        const showTable=btn.dataset.mode==="table";
        document.querySelectorAll("[data-mode]").forEach(item=>item.setAttribute("aria-pressed",String(item===btn)));
        document.querySelectorAll(".map-tools>div:not(:first-child)").forEach(div=>div.hidden=showTable);
        stage.hidden=showTable;
        tableSlot.hidden=!showTable;
        document.querySelector(".map-heading h2").textContent=showTable?"Market breakdown":"Market network";
        document.querySelector(".legend").hidden=showTable;
        if (showTable) tableSlot.append(table);
        else document.querySelector("main").append(table);
        heading.hidden=showTable;
    }));
    new ResizeObserver(draw).observe(frame);
})();


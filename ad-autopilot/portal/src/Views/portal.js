"use strict";

// Set the flag before first paint. Redirects after POST are ordinary navigations.
const navigation = performance.getEntriesByType("navigation")[0];
// Re-check the active client when navigating back to a previously cached form.
window.addEventListener("pageshow", event => {
    if (event.persisted) location.reload();
});
try {
    if (!sessionStorage.getItem("adpilot-entered") || navigation?.type === "reload") {
        document.documentElement.classList.add("starting");
        sessionStorage.setItem("adpilot-entered", "1");
    }
} catch {
    if (navigation?.type === "reload" || !document.referrer) document.documentElement.classList.add("starting");
}
document.addEventListener("DOMContentLoaded", () => {
    const splash = document.getElementById("startup");
    function finish() {
        document.documentElement.classList.remove("starting");
        splash?.remove();
    }
    if (!document.documentElement.classList.contains("starting")) return finish();
    splash.addEventListener("animationend", event => {
        if (event.target === splash) finish();
    });
    // Let the 2000ms CSS animation finish its fade even on a slow first paint.
    splash.addEventListener("animationcancel", event => {
        if (event.target === splash) finish();
    });
    if (getComputedStyle(splash).animationName === "none") finish();
    window.addEventListener("pagehide",finish,{once:true});
});

const systemTheme = matchMedia("(prefers-color-scheme: light)");
let preference = "dark";
try { preference = localStorage.getItem("adpilot-theme") || "dark"; } catch {}
function applyTheme() {
    document.documentElement.dataset.theme = preference === "system" ? (systemTheme.matches ? "light" : "dark") : preference;
    document.querySelectorAll("[data-theme-choice]").forEach(button => {
        button.setAttribute("aria-pressed", String(button.dataset.themeChoice === preference));
    });
}
applyTheme();
systemTheme.addEventListener("change", applyTheme);

document.addEventListener("DOMContentLoaded", () => {
    applyTheme();
    document.querySelectorAll("[data-theme-choice]").forEach(button => button.addEventListener("click", () => {
        preference = button.dataset.themeChoice;
        try { localStorage.setItem("adpilot-theme",preference); } catch {}
        applyTheme();
    }));
    const menu = document.querySelector("#menu");
    const mobile = matchMedia("(max-width: 900px)");
    const overlay = () => mobile.matches || document.body.classList.contains("atlas");
    const navState = () => menu.setAttribute("aria-expanded",String(overlay() ?
        document.body.classList.contains("nav-open") : !document.body.classList.contains("collapsed")));
    function closeNav() {
        document.body.classList.remove("nav-open");
        navState();
    }
    closeNav();
    mobile.addEventListener("change",closeNav);
    menu.addEventListener("click", () => {
        document.body.classList.toggle(overlay() ? "nav-open" : "collapsed");
        if (overlay()) document.querySelector("#sidebar [aria-current]")?.focus();
        navState();
    });
    document.querySelector("#backdrop").addEventListener("click",closeNav);

    const search = document.querySelector("#search");
    const field = search.querySelector("input");
    const results = search.querySelector(".search-results");
    function findPages() {
        results.replaceChildren();
        for (const link of document.querySelectorAll("nav a")) {
            if (link.textContent.toLowerCase().includes(field.value.trim().toLowerCase())) results.append(link.cloneNode(true));
        }
        if (!results.childElementCount) results.textContent = "No matching pages.";
    }
    field.addEventListener("input",findPages);
    field.addEventListener("keydown",event => {
        if (event.key === "Enter") results.querySelector("a")?.click();
    });
    findPages();
    document.addEventListener("keydown",event => {
        if (event.key === "Escape") closeNav();
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "k") {
            event.preventDefault();
            if (!document.querySelector("dialog[open]")) search.showModal();
        }
    });
    document.querySelectorAll("[data-open]").forEach(button=>button.addEventListener("click",()=>{
        document.getElementById(button.dataset.open).showModal();
    }));
    document.querySelectorAll("[data-close]").forEach(button=>button.addEventListener("click",()=>button.closest("dialog").close()));
    document.querySelector(".range select")?.addEventListener("change", event => {
        if (event.target.value !== "0") return event.target.form.requestSubmit();
        document.querySelector("#dates").showModal();
        event.target.form.reset();
    });
    const dates = document.querySelector("#dates form");
    dates?.addEventListener("input",()=>{
        const from = dates.elements.from.valueAsDate;
        if (!from) return;
        dates.elements.to.min = dates.elements.from.value;
        from.setUTCDate(from.getUTCDate()+365);
        dates.elements.to.max = from.toISOString().split("T")[0];
    });
    document.querySelector("[data-print]")?.addEventListener("click",()=>window.print());
    document.querySelectorAll("[data-copy]").forEach(button => button.addEventListener("click",async () => {
        const text = document.getElementById(button.dataset.copy).innerText;
        const original = button.textContent;
        try {
            await navigator.clipboard.writeText(text);
            button.textContent = "Copied";
        } catch { button.textContent = "Select text to copy"; }
        setTimeout(()=>button.textContent=original,1800);
    }));
    setupTables();
    setupChart();
    setupForms();
});

function setupForms() {
    document.querySelector(".composer textarea")?.addEventListener("keydown",event=>{
        if (event.key==="Enter" && !event.shiftKey && !event.isComposing) {
            event.preventDefault();
            event.target.form.requestSubmit();
        }
    });
    document.querySelectorAll(".prompt").forEach(button => button.addEventListener("click", () => {
        const field = button.form.elements.question;
        field.value = button.textContent;
        field.focus();
    }));
    
    const campaign = document.querySelector("select[name=campaign_id]");
    if (campaign) {
        const region = campaign.form.elements.region_code;
        const locales = { US: "en-US", UK: "en-GB", DE: "de-DE", JP: "ja-JP", IN: "hi-IN" };
        const localize = () => {
            campaign.form.elements.locale.value = locales[region.value] || campaign.form.elements.locale.defaultValue;
        };
        function updateMarkets() {
            const previous = region.value;
            region.replaceChildren(...campaign.selectedOptions[0].dataset.regions.split(",").map(code => new Option(code, code)));
            if (Array.from(region.options).some(option=>option.value===previous)) region.value = previous;
            localize();
        }
        campaign.addEventListener("change", updateMarkets);
        region.addEventListener("change", localize);
        updateMarkets();
        const locale = campaign.form.elements.locale;
        if (locale.hasAttribute("data-preserve")) locale.value = locale.defaultValue;
        campaign.form.addEventListener("submit", event => {
            const button = campaign.form.querySelector("button.primary");
            if (button.disabled) return event.preventDefault();
            button.disabled = true;
            button.textContent = "Generating copy…";
        });
    }
    const plan = document.querySelector("[data-plan]");
    if (plan) {
        const {region_code,copy_id,start_date,end_date,destination,daily_budget,audience} = plan.elements;
        function validate() {
            end_date.min = start_date.value;
            region_code.value = region_code.value.toUpperCase();
            for (const option of copy_id.options) {
                option.hidden = Boolean(option.value) && option.dataset.region !== region_code.value;
                if (option.hidden && option.selected) copy_id.value = "";
            }
            const checks = [daily_budget.validity.valid, start_date.validity.valid && end_date.validity.valid,
                destination.validity.valid, Boolean(audience.value.trim()), Boolean(copy_id.value)];
            document.querySelectorAll("[data-check]").forEach((row,i)=>{
                row.className = checks[i] ? "good" : "muted";
                row.textContent = checks[i] ? "Ready" : "Needed";
            });
            plan.querySelector("[value=submit]").disabled = !checks.every(Boolean);
        }
        plan.addEventListener("input",validate);
        validate();
    }
}

function setupTables() {
    function exportRows(tables, filename, all=false) {
        const encode = value => {
            const text = value.trim().replace(/\s+/g," ");
            return '"' + (/^[=+@-]/.test(text) ? "'" : "") + text.replaceAll('"','""') + '"';
        };
        const lines = [];
        for (const table of tables) {
            const rows = [table.tHead.rows[0], ...table.tBodies[0].rows];
            for (const row of rows) {
                if (!all && row.hidden) continue;
                lines.push(Array.from(row.cells, cell=>encode(cell.dataset.value ??
                    Array.from(cell.childNodes,child=>child.textContent).join(" "))).join(","));
            }
            lines.push("");
        }
        const url = URL.createObjectURL(new Blob(["\ufeff",lines.join("\r\n")],{type:"text/csv;charset=utf-8"}));
        const link = document.createElement("a");
        link.href = url;
        link.download = "adpilot-"+filename+".csv";
        link.click();
        setTimeout(()=>URL.revokeObjectURL(url),1000);
    }
    const tables = document.querySelectorAll(".metrics-table");
    document.querySelector("[data-export-all]")?.addEventListener("click",()=>exportRows(tables,"report",true));
    for (const table of tables) {
        const panel = table.closest(".table-panel");
        const body = table.tBodies[0];
        const rows = Array.from(body.rows);
        const filter = panel.querySelector("input[type=search]");
        const download = panel.querySelector("[data-export]");
        download?.addEventListener("click",()=>exportRows([table],download.dataset.export));
        const status = panel.querySelector("select[data-status]");
        const filterRows = ()=>{
            const text = filter.value.trim().toLowerCase();
            for (const row of rows) {
                row.hidden = !row.textContent.toLowerCase().includes(text)
                    || Boolean(status?.value && status.value!==row.dataset.status);
                if (row.dataset.variant) document.getElementById(row.dataset.variant).hidden = row.hidden;
            }
            panel.querySelector("[data-count]").textContent = rows.filter(row=>!row.hidden).length+" matches";
        };
        filter?.addEventListener("input",filterRows);
        status?.addEventListener("change",filterRows);
        table.querySelectorAll("[data-sort]").forEach(button=>button.addEventListener("click",()=>{
            const cell = button.closest("th");
            const index = cell.cellIndex;
            const direction = cell.getAttribute("aria-sort") === "descending" ? 1 : -1;
            table.querySelector("[aria-sort]")?.removeAttribute("aria-sort");
            cell.setAttribute("aria-sort",direction === 1 ? "ascending":"descending");
            const get = row=>row.cells[index].dataset.value ?? row.cells[index].textContent.trim();
            rows.sort((a,b)=>direction*(index ? Number(get(a))-Number(get(b)) : get(a).localeCompare(get(b))));
            body.append(...rows);
        }));
    }
}

function svgNode(parent, type, attrs, text) {
    const node = document.createElementNS("http://www.w3.org/2000/svg", type);
    for (const [key, value] of Object.entries(attrs)) node.setAttribute(key, value);
    if (text !== undefined) node.textContent = text;
    parent.appendChild(node);
    return node;
}


function setupChart() {
    for (const svg of document.querySelectorAll(".spark")) {
        const values = JSON.parse(svg.dataset.series).map(v=>v===null ? null : Number(v));
        const numbers = values.filter(v=>v!==null);
        const min = Math.min(...numbers), max = Math.max(...numbers);
        const points = values.map((v,i)=>v === null ? "" : (i && values[i-1]!==null ? "L":"M") +
            (2+86*i/(values.length-1))+" "+(max===min ? 18 : 31-26*(v-min)/(max-min))).join(" ");
        svgNode(svg,"path",{d:points,fill:"none",stroke:"currentColor","stroke-width":2.3,"stroke-linejoin":"round","stroke-linecap":"round"});
    }
    const plot = document.querySelector(".plot");
    if (!plot) return;
    const daily = JSON.parse(plot.dataset.trend);
    const buttons = document.querySelectorAll(".tabs button");
    const svg = plot.querySelector("svg");
    function render() {
        svg.replaceChildren();
        const selection = document.querySelector('.tabs [aria-pressed="true"]');
        const key = selection.dataset.key;
        svg.setAttribute("aria-label","Daily "+selection.textContent);
        const amounts = daily.map(row=>row[key]).filter(v=>v!==null).map(Number);
        if (!amounts.length) return svgNode(svg,"text",{x:15,y:60},"No data for this metric");
        const max = Math.max(...amounts,0.01);
        const unit = Math.pow(10,Math.floor(Math.log10(max))-1);
        const top = Math.ceil(max/(4*unit))*4*unit;
        const format = value => key==="roas" ? value.toFixed(2)+"×" : "$"+value.toLocaleString("en-US",{maximumFractionDigits:2,notation:"compact"});
        const start = 56, width = svg.clientWidth-start-6, height = svg.clientHeight-38;
        const stride = width/daily.length, bar = Math.min(33, stride*.59);
        const tick = Math.max(1,Math.ceil(53/stride));
        for(let i=0;i<=4;i++){
            const y = 10+height*i/4;
            svgNode(svg,"text",{x:start-10,y:y+4,"text-anchor":"end"},format(top*(4-i)/4));
            svgNode(svg,"line",{x1:start,x2:start+width,y1:y,y2:y,stroke:"var(--stroke)"});
        }
        daily.forEach((row,i)=>{
            const date = new Date(row.report_date+"T00:00:00").toLocaleDateString("en-US",{month:"short",day:"numeric"});
            const center = start+stride*(i+.5);
            if (i%tick===0) svgNode(svg,"text",{x:center,y:height+31,"text-anchor":"middle"},date);
            if (row[key]===null) return;
            const value = Number(row[key]), h = value/top*height;
            const rect = svgNode(svg,"rect",{x:center-bar/2,y:10+height-h,width:bar,height:h,rx:2,
                fill:key==="revenue" ? "var(--green)" : "var(--purple)"});
            svgNode(rect,"title",{},date+" · "+(key==="roas"? value.toFixed(2)+"×" : "$"+value.toFixed(2)));
        });
    }
    buttons.forEach(button=>button.addEventListener("click",()=>{
        buttons.forEach(tab=>tab.setAttribute("aria-pressed",String(tab===button)));
        render();
    }));
    new ResizeObserver(render).observe(plot);
}

const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
try {
const page=await browser.newPage({viewport:{width:1366,height:768},timezoneId:'America/Sao_Paulo'});
await page.setContent('<div id="calendar"></div>');
await page.addScriptTag(fs.existsSync('tmp/fullcalendar-agenda-test.js') ? {path:'tmp/fullcalendar-agenda-test.js'} : {url:'https://cdn.jsdelivr.net/npm/fullcalendar@6.1.15/index.global.min.js'});
const source=fs.readFileSync('public/assets/js/admin.js','utf8');
const a=source.indexOf('moreLinkClick: function (info) {'), b=source.indexOf('\n                });',a);
const handler=source.slice(a,b).replace(/,\s*$/,'');
const groupStart=source.indexOf('            function agendaEventsForDay('), groupEnd=source.indexOf('            function openAgendaDayModal(',groupStart);
const grouping=source.slice(groupStart,groupEnd);
await page.evaluate(({handler,grouping})=>{
window.days=[];const openAgendaDayModal=d=>window.days.push(d);
const openAdminAgendaEvent=info=>window.days.push(info.event.startStr.slice(0,10));
window.App={state:{}};
eval(grouping);
const config=eval('({'+handler+'})');
const events=[];for(let day=1;day<=7;day++)for(let hour=9;hour<=12;hour++)events.push({start:`2026-12-0${day}T${String(hour).padStart(2,'0')}:00:00`,title:'Natação'});
window.cal=new FullCalendar.Calendar(document.getElementById('calendar'),{initialDate:'2026-12-01',initialView:'dayGridMonth',height:600,dayMaxEvents:1,events,...config});App.state.adminAgendaCalendar=cal;cal.render();
},{handler,grouping});
for(const day of ['2026-12-01','2026-12-02','2026-12-04','2026-12-07']){
await page.locator(`[data-date="${day}"] .fc-more-link`).click();
assert.equal(await page.evaluate(()=>days.at(-1)),day);
assert.equal(await page.locator('.fc-popover').count(),0,'Não abrir prévia padrão');
await page.locator(`[data-date="${day}"] .fc-event`).first().click();
assert.equal((await page.evaluate(()=>days.at(-1))).slice(0,10),day, 'Evento e +horários abrem o mesmo dia');
}
require('node:child_process').execFileSync('php', ['tests/agenda_roster_certificates_test.php']);
await page.setContent('<div class="popup-overlay"><div class="popup-card popup-admin-card admin-booking-occurrence-card"><div id="admin-booking-occurrence-modal-content">'+fs.readFileSync('tmp/agenda-roster-fixture.html','utf8')+'</div></div></div>');
await page.addStyleTag({path:'public/assets/css/core.css'});await page.addStyleTag({path:'public/assets/css/admin.css'});
const sizes=await page.locator('[data-booking-row]').evaluateAll(rows=>rows.map(r=>r.getBoundingClientRect().height));
assert(sizes.every(h=>h<220),JSON.stringify(sizes));
assert(await page.locator('.admin-booking-certificates').evaluateAll(groups=>groups.every(group=>{
 const boxes=Array.from(group.children).map(child=>child.getBoundingClientRect());
 return boxes.every(box=>Math.abs(box.top-boxes[0].top)<2);
})), 'Atestados e PAR-Q na mesma linha no computador');
await page.screenshot({path:'tmp/agenda-roster-desktop.png',fullPage:true});
await page.setViewportSize({width:390,height:844});
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth),'Sem transbordamento na tela móvel');
await page.screenshot({path:'tmp/agenda-roster-mobile.png',fullPage:true});
console.log('Calendário real: +horários preserva datas de terça a segunda e não abre prévia. Linhas desktop: '+sizes.join(', ')+'. Tela móvel sem transbordamento.');
}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
require('node:child_process').execFileSync('php',['tests/agenda_roster_certificates_test.php']);
const fixture=fs.readFileSync('tmp/agenda-roster-fixture.html','utf8');
const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
try {
for(const viewport of [{width:1366,height:650},{width:390,height:700}]) {
const page=await browser.newPage({viewport});
await page.route('http://agenda.test/**',route=>route.fulfill(route.request().url()==='http://agenda.test/'?{body:'<main style="height:3000px">Calendário</main>'}:{json:{success:true,html:fixture}}));
await page.goto('http://agenda.test/');
await page.addStyleTag({path:'public/assets/css/core.css'});
await page.addStyleTag({path:'public/assets/css/admin.css'});
await page.addScriptTag({path:'tmp/tutorial-realista/jquery.min.js'});
const source=fs.readFileSync('public/assets/js/admin.js','utf8');
const start=source.indexOf('            function agendaEventsForDay('),end=source.indexOf('            function openAdminAgendaEvent(',start);
await page.addScriptTag({content:'window.App={core:{extrairMensagemErroAjax:()=>({mensagem:"Erro"})},state:{adminAgendaCalendar:{getEvents:()=>[1,2,3].map(id=>({id,startStr:"2026-12-10T"+String(id+11).padStart(2,"0")+":30:00",title:"Natação",extendedProps:{espaco:"Piscina"}}))}}};const adminUrl=p=>p;function openAdminAgendaEvent(){};'+source.slice(start,end)+';window.openDay=openAgendaDayModal;'});
await page.evaluate(()=>openDay('2026-12-10'));
await page.waitForFunction(()=>document.querySelectorAll('[data-booking-row]').length===12);
await page.evaluate(()=>{
for(const group of document.querySelectorAll('.admin-agenda-day-group')) {
 const tbody=group.querySelector('tbody');const originals=[...tbody.children];
 for(let i=0;i<2;i++) for(const row of originals) tbody.append(row.cloneNode(true));
 group.open=true;
}
});
const metrics=await page.evaluate(()=>{
 const modal=document.querySelector('#admin-agenda-day-modal'),body=modal.querySelector('.admin-agenda-day-options');
 return {modal:[modal.clientHeight,modal.scrollHeight],body:[body.clientHeight,body.scrollHeight],groups:[...modal.querySelectorAll('details')].map(g=>[g.clientHeight,g.scrollHeight]),card:modal.querySelector('.popup-card').getBoundingClientRect().toJSON()};
});
console.log(viewport,metrics);
// O conteúdo deve rolar apenas dentro do corpo, com cabeçalho e rodapé na tela.
assert(metrics.card.top>=0 && metrics.card.bottom<=viewport.height,'Modal deve caber inteiro na altura disponível');
const body=page.locator('.admin-agenda-day-options');
await body.evaluate(el=>el.scrollTop=el.scrollHeight);
const last=page.locator('[data-booking-row]').last();
assert(await last.evaluate(el=>{const r=el.getBoundingClientRect(),b=el.closest('.admin-agenda-day-options').getBoundingClientRect();return r.bottom<=b.bottom+1 && r.top>=b.top;}),'Último agendamento deve estar acessível pela rolagem do corpo');
// Voltar ao topo e rolar sobre a tabela não pode prender a navegação numa rolagem interna.
await body.evaluate(el=>el.scrollTop=0);
await page.locator('.admin-agenda-day-group summary').first().scrollIntoViewIfNeeded();
await body.hover();
await page.mouse.wheel(0,100000);
await page.waitForTimeout(200);
assert(await last.evaluate(el=>el.getBoundingClientRect().bottom<=el.closest('.admin-agenda-day-options').getBoundingClientRect().bottom+1),'Roda do mouse deve alcançar o último horário sem recolher os anteriores');
assert.equal(await page.locator('.admin-agenda-day-group[open]').count(),3);
await page.close();
}
console.log('OK: rolagem de três horários com 12 pessoas cada, desktop e celular.');
}finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});

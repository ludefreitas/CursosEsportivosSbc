const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
require('node:child_process').execFileSync('php',['tests/agenda_roster_certificates_test.php']);
const fixture=fs.readFileSync('tmp/agenda-roster-fixture.html','utf8');
const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
try {
const page=await browser.newPage({viewport:{width:1366,height:768}});
let failSecond=true;const calls=[];
await page.route('http://agenda.test/**',async route=>{
const url=new URL(route.request().url());
if(url.pathname==='/')return route.fulfill({body:'<button id="calendar-day">Dia</button>'});
const id=url.searchParams.get('horario_id');calls.push(id);
if(id==='2'&&failSecond){failSecond=false;return route.fulfill({json:{success:false,message:'Falha temporária'}});}
return route.fulfill({json:{success:true,html:fixture}});
});
await page.goto('http://agenda.test/');
await page.addStyleTag({path:'public/assets/css/core.css'});await page.addStyleTag({path:'public/assets/css/admin.css'});
await page.addScriptTag({path:'tmp/tutorial-realista/jquery.min.js'});
const source=fs.readFileSync('public/assets/js/admin.js','utf8');
const start=source.indexOf('            function agendaEventsForDay('),end=source.indexOf('            function openAdminAgendaEvent(',start);
await page.addScriptTag({content:'window.App={core:{extrairMensagemErroAjax:()=>({mensagem:"Erro"})},state:{adminAgendaCalendar:{getEvents:()=>[1,2].map(id=>({id,startStr:"2026-12-04T"+String(id+8).padStart(2,"0")+":00:00",title:"Natação",extendedProps:{espaco:"Piscina"}}))}}};const adminUrl=p=>p;function openAdminAgendaEvent(){};'+source.slice(start,end)+';window.openDay=openAgendaDayModal;'});
await page.evaluate(()=>openDay('2026-12-04'));
await page.getByText('4 agendamento(s)',{exact:true}).waitFor();
assert.equal(await page.locator('.admin-agenda-day-group[open]').count(),0,'Horários iniciam recolhidos');
await page.locator('.admin-agenda-day-group summary').last().click();
await page.getByText('Falha temporária',{exact:true}).waitFor();
assert.equal(await page.locator('.admin-agenda-day-group[open]').count(),1);
assert.equal(await page.locator('#admin-booking-occurrence-close').count(),0,'Sem IDs duplicados dos cabeçalhos individuais');
await page.getByRole('button',{name:'Tentar novamente'}).click();
await page.waitForFunction(()=>document.querySelectorAll('[data-booking-row]').length===8);
assert.equal(await page.locator('.admin-agenda-day-group').count(),2);
await page.locator('.admin-agenda-day-group summary').first().click();
await page.locator('.admin-agenda-day-group summary').last().click();
assert.equal(await page.locator('.admin-agenda-day-group[open]').count(),1);
await page.evaluate(()=>jQuery('.admin-agenda-day-group').trigger('agenda:refresh-certificates'));
await page.waitForFunction(()=>document.querySelectorAll('.admin-agenda-day-roster[aria-busy]').length===0);
assert.equal(await page.locator('.admin-agenda-day-group[open]').count(),1,'Atualização preserva seções recolhidas');
assert.equal(calls.length,5,'Carrega os dois horários, repete falha e atualiza atestados');
await page.locator('.admin-agenda-day-group summary').last().click();
assert(await page.locator('.admin-agenda-day-group').evaluateAll(groups=>groups.every(g=>{
 const last=g.querySelector('[data-booking-row]:last-child');
 return !last || last.getBoundingClientRect().bottom<=g.getBoundingClientRect().bottom;
})), 'Todas as pessoas cabem na seção, sem cortar os últimos agendamentos');
await page.screenshot({path:'tmp/agenda-day-accordion-desktop.png',fullPage:true});
await page.evaluate(()=>{
 for (const id of ['admin-booking-justification-modal','modality-evaluation-modal','staff-notification-modal']) {
 const modal=document.createElement('div');modal.id=id;modal.className='popup-overlay hidden';document.body.append(modal);
 }
});
assert(await page.evaluate(()=>['admin-booking-justification-modal','modality-evaluation-modal','staff-notification-modal'].every(id=>Number(getComputedStyle(document.getElementById(id)).zIndex)>Number(getComputedStyle(document.getElementById('admin-agenda-day-modal')).zIndex))), 'Justificativa, aptidão e notificação ficam acima da chamada');
await page.setViewportSize({width:390,height:844});
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Tela móvel sem transbordamento');
await page.getByRole('button',{name:'Voltar ao calendário',exact:true}).last().click();
assert.equal(await page.locator('#admin-agenda-day-modal').count(),0);
await page.evaluate(()=>openDay('2026-12-04'));
assert.equal(await page.locator('.admin-agenda-day-group[open]').count(),0,'Reabrir no celular inicia recolhido');
await page.getByRole('button',{name:'Voltar ao calendário',exact:true}).last().click();
console.log('Chamada diária: horários inicialmente recolhidos, agendamentos, recolhimento independente, repetição de falha, atualização e tela móvel OK.');
}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

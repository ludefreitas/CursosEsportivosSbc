const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
for(const test of ['admin_person_bookings_test.php','filtered_enrollment_histories_test.php'])require('node:child_process').execFileSync('php',['tests/'+test]);
const enroll=JSON.parse(fs.readFileSync('tmp/filtered-enrollment-fixtures.json','utf8'));
const bookings=JSON.parse(fs.readFileSync('tmp/dashboard-booking-fixtures.json','utf8'));
const view=fs.readFileSync('app/Views/admin/partials/people_panel.php','utf8');
const begin=view.indexOf('<div class="popup-overlay hidden" id="admin-person-enrollments-modal"');
const modal=view.slice(begin,view.indexOf('<div class="popup-overlay hidden admin-person-enrollment-details-modal"',begin));
const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
try{
for(const mobile of [false,true]){
for(const area of ['admin','professor','dashboard']){
const context=await browser.newContext({viewport:mobile?{width:390,height:844}:{width:1366,height:768},isMobile:mobile,hasTouch:mobile});
const page=await context.newPage();page.setDefaultTimeout(8000);const calls=[];
await page.route('http://history.test/**',async route=>{
 const url=new URL(route.request().url());
 if(url.searchParams.get('painel')==='agendamentos')return route.fulfill({json:bookings[(url.searchParams.get('ano_agendamentos')||2025)+':'+(url.searchParams.get('mes_agendamentos')||0)]});
 if(url.searchParams.get('painel')==='inscricoes')return route.fulfill({json:{success:true,html:enroll.dashboard20}});
 if(url.pathname.endsWith('/pessoas/inscricoes')){
  assert.equal(url.pathname,'/'+area+'/pessoas/inscricoes');const season=Number(url.searchParams.get('temporada_id'));calls.push(season);
  if(season===10)await new Promise(r=>setTimeout(r,150));
  return route.fulfill({json:{success:true,...(season?enroll['season'+season]:enroll.initial)}});
 }
 const body=area==='dashboard'?bookings['2025:0'].html+enroll.dashboardInitial:'<div id="admin-people-panel" data-professor-view="'+(area==='professor'?'1':'0')+'"><button data-person-enrollments="1" data-person-id="1" data-person-name="Pessoa de teste">Ver inscrições</button></div>'+modal;
 return route.fulfill({contentType:'text/html; charset=utf-8',body:'<meta name="viewport" content="width=device-width,initial-scale=1">'+body});
});
await page.goto('http://history.test/'+area);const original=page.url();
for(const file of ['core.css','admin.css','home.css'])await page.addStyleTag({path:'public/assets/css/'+file});
await page.addScriptTag({path:'tmp/tutorial-realista/jquery.min.js'});
await page.evaluate(()=>{window.App={core:{buildUrl:p=>p,abrirPopup:(t,m)=>{throw Error(m);},extrairMensagemErroAjax:()=>({mensagem:'Falha'})}};});
if(area==='dashboard'){
 const source=fs.readFileSync('public/assets/js/dashboard.js','utf8');
 const handlers=source.slice(source.indexOf('            let bookingFilterRequest ='),source.indexOf("            $(document).on('click', '[data-booking-justification]'"));
 await page.addScriptTag({content:handlers});await page.addScriptTag({path:'public/assets/js/history-enrollment-filters.js'});
 assert.equal(await page.locator('[data-booking-history-id],[data-dashboard-enrollment-id]').count(),0,'Dashboard inicial sem registros');
 await page.locator('[data-booking-filter="month"] a').filter({hasText:'Maio'}).click();
 await page.waitForFunction(()=>document.querySelectorAll('[data-booking-history-id]').length===2);
 assert.equal(await page.locator('#meus-agendamentos th').count(),0);
 await page.locator('[data-enrollment-season-filter] a').filter({hasText:'2026'}).click();
 await page.locator('[data-dashboard-enrollment-id]').waitFor();
 assert.equal(await page.locator('#minhas-inscricoes-cursos th').count(),0);
 assert.equal(await page.locator('#dashboard-course-enrollment-details-modal').count(),1,'Não duplicar modais nos filtros');
 assert.equal(await page.locator('[data-dashboard-enrollment-cancel]').count(),1,'Preservar cancelamento');
 assert.equal(new URL(page.url()).pathname,'/dashboard','Sem navegação de página');
 assert((await page.locator('[data-dashboard-enrollment-id]').innerText()).includes(' - '));
 await page.screenshot({path:'tmp/compact-history-dashboard-'+(mobile?'mobile':'desktop')+'.png',fullPage:true});
}else{
 await page.addScriptTag({path:'public/assets/js/person-enrollments.js'});
 await page.getByRole('button',{name:'Ver inscrições',exact:true}).click();
 await page.getByText('Selecione uma temporada para consultar as inscrições.').waitFor();
 assert.deepEqual(calls,[0],'Abertura busca somente filtros');assert.equal(await page.locator('[data-person-enrollment-row]').count(),0);
 const first=page.waitForRequest(r=>r.url().includes('temporada_id=10'));
 await page.locator('[data-person-enrollment-season="10"]').click();await first;
 await page.locator('[data-person-enrollment-season="20"]').click();
 await page.waitForFunction(()=>document.querySelector('[data-person-enrollment-row]')?.textContent.includes('Turma B'));
 await page.waitForTimeout(200);
 assert((await page.locator('[data-person-enrollment-row]').innerText()).includes('Turma B'),'Resposta atrasada não substitui seleção');
 assert.equal(await page.locator('#admin-person-enrollments-content th,#admin-person-enrollments-content td').count(),0);
 assert.equal(await page.locator('[data-person-enrollment-details]').evaluate(el=>jQuery(el).data('enrollment').id),5,'Detalhes preservam dados');
 assert.equal(page.url(),original);await page.screenshot({path:'tmp/compact-history-'+area+'-'+(mobile?'mobile':'desktop')+'.png',fullPage:true});
 await page.getByRole('button',{name:'Fechar',exact:true}).click();
 await page.getByRole('button',{name:'Ver inscrições',exact:true}).click();
 await page.getByText('Selecione uma temporada para consultar as inscrições.').waitFor();assert.equal(await page.locator('[data-person-enrollment-row]').count(),0,'Reabrir não carrega temporada anterior');
}
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Sem transbordamento horizontal');
await context.close();
}}
console.log('OK: admin, professor e dashboard; listas iniciais vazias, seleção AJAX, coluna única, ações e escopo preservados em desktop/celular.');
}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

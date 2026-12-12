const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
require('node:child_process').execFileSync('php',['tests/admin_person_bookings_test.php']);
const fixtures=JSON.parse(fs.readFileSync('tmp/person-bookings-fixtures.json','utf8'));
const view=fs.readFileSync('app/Views/admin/partials/people_panel.php','utf8');
const begin=view.indexOf('<div class="popup-overlay hidden" id="admin-person-bookings-modal"');
const modal=view.slice(begin,view.indexOf('<?php } ?>',begin));
assert(view.indexOf('data-person-bookings="1"')>view.indexOf('>Ver inscrições</button>'));
const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
try {
for(const {mobile,professor} of [{mobile:false,professor:false},{mobile:true,professor:false},{mobile:false,professor:true},{mobile:true,professor:true}]){
const area=professor?'professor':'admin';
const context=await browser.newContext({viewport:mobile?{width:390,height:844}:{width:1366,height:768},isMobile:mobile,hasTouch:mobile});
const page=await context.newPage();page.setDefaultTimeout(7000);let fail=true;const requests=[];
await page.route('http://people.test/**',async route=>{
 const url=new URL(route.request().url());
 if(url.pathname==='/'+area)return route.fulfill({contentType:'text/html; charset=utf-8',body:'<meta name="viewport" content="width=device-width, initial-scale=1"><main><div id="admin-people-panel" data-professor-view="'+(professor?'1':'0')+'"></div><p>Lista de pessoas</p><button data-person-enrollments="1">Ver inscrições</button><br><button data-person-bookings="1" data-person-id="2" data-person-name="Dependente">Agendamentos</button></main>'+modal});
 assert.equal(url.pathname,'/'+area+'/pessoas/agendamentos');assert.equal(url.searchParams.get('id'),'2');requests.push(url);
 if(fail){fail=false;return route.fulfill({status:422,json:{success:false,message:'Falha temporária de teste.'}});}
 const year=Number(url.searchParams.get('ano_agendamentos'))||2025,month=Number(url.searchParams.get('mes_agendamentos'))||0;
 if(month===6)await new Promise(resolve=>setTimeout(resolve,200));
 try {await route.fulfill({json:fixtures[year+':'+month]});}catch(e){if(!/closed|cancel|Target page/.test(String(e)))throw e;}
});
await page.goto('http://people.test/'+area+'#admin-usuarios-pessoas');const original=page.url();
for(const file of ['core.css','admin.css','home.css'])await page.addStyleTag({path:'public/assets/css/'+file});
await page.addScriptTag({path:'tmp/tutorial-realista/jquery.min.js'});
await page.evaluate(()=>{window.App={core:{buildUrl:p=>p,extrairMensagemErroAjax:xhr=>({mensagem:xhr.responseJSON?.message||'Falha'})}};window.navigationCount=0;});
await page.addScriptTag({path:'public/assets/js/person-bookings.js'});
await page.getByRole('button',{name:'Agendamentos',exact:true}).click();
await page.getByText('Falha temporária de teste.').waitFor();
assert(await page.locator('#admin-person-bookings-modal').isVisible());
await page.getByRole('button',{name:'Tentar novamente'}).click();

await page.locator('#admin-person-booking-history').waitFor();
assert.equal(await page.locator('#admin-person-bookings-title').innerText(),'Agendamentos de Dependente');
assert.equal(await page.locator('[data-booking-history-id]').count(),0);
assert(await page.getByText('Selecione um mês para consultar os agendamentos.').isVisible());
await page.locator('#admin-person-booking-history [data-booking-filter="year"] a').filter({hasText:'2024'}).click();
await page.getByText('Selecione um mês para consultar os agendamentos.').waitFor();
await page.locator('[data-booking-filter="month"] a').filter({hasText:'Maio'}).click();
await page.waitForFunction(()=>document.querySelector('[data-booking-history-id]')?.textContent.includes('2024'));
assert.equal(page.url(),original,'Filtro não altera página nem URL');
await page.locator('#admin-person-booking-history [data-booking-filter="year"] a').filter({hasText:'2025'}).click();
await page.waitForFunction(()=>document.querySelector('[data-booking-filter="year"] [aria-current]').textContent==='2025');
assert.equal(await page.locator('[data-booking-history-id]').count(),0);
const juneRequest=page.waitForRequest(r=>r.url().includes('mes_agendamentos=6'));
await page.locator('[data-booking-filter="month"] a').filter({hasText:'Junho'}).click();await juneRequest;
await page.locator('[data-booking-filter="month"] a').filter({hasText:'Julho'}).click();
await page.getByText('Nenhum agendamento em Julho de 2025.').waitFor();
await page.waitForTimeout(250);
assert(await page.getByText('Nenhum agendamento em Julho de 2025.').isVisible(),'Resposta antiga não substitui filtro mais recente');
await page.locator('[data-booking-filter="month"] a').filter({hasText:'Maio'}).click();
await page.waitForFunction(()=>document.querySelector('[data-booking-history-id]')!==null);
assert.equal(await page.locator('#admin-person-bookings-content th, #admin-person-bookings-content td').count(),0);
assert((await page.locator('[data-booking-history-id]').innerText()).includes(' - '));
assert.equal(await page.locator('#admin-person-bookings-content [data-dashboard-cancel-booking]').count(),0);
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'Sem transbordamento da página');
assert(await page.locator('.admin-person-bookings-card').evaluate(el=>{const r=el.getBoundingClientRect();return r.top>=0&&r.bottom<=innerHeight;}),'Modal cabe na tela');
await page.screenshot({path:'tmp/person-bookings-'+area+'-'+(mobile?'mobile':'desktop')+'.png',fullPage:true});
await page.keyboard.press('Escape');assert.equal(await page.locator('#admin-person-bookings-modal').isVisible(),false);
assert.equal(await page.evaluate(()=>document.activeElement.matches('[data-person-bookings]')),true,'Restaurar foco');
await page.getByRole('button',{name:'Agendamentos',exact:true}).click();
await page.locator('#admin-person-booking-history').waitFor();
await page.locator('#admin-person-bookings-modal').click({position:{x:2,y:2}});
assert.equal(await page.locator('#admin-person-bookings-modal').isVisible(),false);
assert.equal(page.url(),original);assert(requests.length>=7);
await context.close();
}
console.log('OK: admin/professor inicialmente vazios e em coluna única; anos, meses, falha/repetição, resposta atrasada, desktop/celular, fechamento e foco sem navegação.');
}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

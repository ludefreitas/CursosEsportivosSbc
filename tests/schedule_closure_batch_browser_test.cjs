const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
const source=fs.readFileSync('public/assets/js/admin.js','utf8');
const start=source.indexOf('(function (window, $) {\n    let $selection, $period'),end=source.indexOf('}(window, window.jQuery));',start)+'}(window, window.jQuery));'.length;
const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
try{for(const profile of ['admin','professor']){
const page=await browser.newPage({viewport:{width:1366,height:768}});let posts=[],items=[],failNext=true;
const schedules=[1,2,3].map(id=>({id,local_treino_id:id===3?2:1,local_nome:id===3?'Centro B — Nome completo B':'Centro A — Nome completo A',espaco_nome:'Piscina',modalidade_nome:'Natação',dia_semana:id,hora_inicio:'09:00:00',hora_fim:'10:00:00',ativo:1}));
const errors=[];page.on('pageerror',e=>errors.push(e.message));
await page.route('http://closures.test/**',async route=>{
const u=new URL(route.request().url());
if(u.pathname==='/')return route.fulfill({contentType:"text/html; charset=utf-8",body:`<section data-schedule-closures-panel data-closures-endpoint="/${profile}/horarios-semanais/fechamentos"><button data-closure-list-open>Períodos de agenda fechada</button><div class="popup-overlay hidden" data-closure-list-modal aria-hidden="true"><div class="popup-card popup-admin-card schedule-closures-card" role="dialog" aria-label="Períodos de agenda fechada"><div class="popup-head"><h3>Períodos de agenda fechada</h3><button data-closure-close aria-label="Fechar">×</button></div><div class="popup-body"><button data-schedule-closures>Fechar agenda por período</button><div data-closure-list></div></div></div></div></section>`});
assert.equal(u.pathname,`/${profile}/horarios-semanais/fechamentos`);
if(route.request().method()==='POST'){
const data=Object.fromEntries(new URLSearchParams(route.request().postData()));posts.push(data);assert.equal(data.csrf,'token');
if(failNext){failNext=false;return route.fulfill({status:422,json:{success:false,message:'Falha temporária'}});}
if(data.acao==='excluir')items=[];
else items=[{data_inicio:data.data_inicio,data_fim:data.data_fim,motivo:data.motivo,criado_por_nome:'Professor',situacao:'programado',horarios:schedules.filter(s=>JSON.parse(data.horarios).includes(s.id)),registros:JSON.parse(data.horarios).map(id=>({id:id+10,horario_id:id}))}];
}
return route.fulfill({json:{success:true,csrf:'token',schedules,items}});
});
await page.goto('http://closures.test/');await page.addStyleTag({path:'public/assets/css/core.css'});await page.addStyleTag({path:'public/assets/css/admin.css'});
await page.addScriptTag({path:'tmp/tutorial-realista/jquery.min.js'});
await page.addScriptTag({content:'window.App={core:{abrirPopup:(type,message)=>window.lastError=message,extrairMensagemErroAjax:xhr=>({mensagem:xhr.responseJSON?.message||"Erro"})}};'+source.slice(start,end)});
assert(await page.locator('[data-closure-list-modal]').isHidden(),'Lista oculta antes de abrir o modal');
assert(await page.locator('[data-closure-list-open]').isVisible());
await page.locator('[data-closure-list-open]').click();
await page.getByText('Nenhum período de agenda fechada cadastrado.').waitFor();
await page.locator('[data-schedule-closures]').click();
await page.locator('[data-closure-locations] summary').first().click();
await page.locator('[data-closure-location-all]').first().check();
assert.equal(await page.locator('[data-closure-schedule]:checked').count(),2);
assert(await page.locator('[data-closure-all]').evaluate(el=>el.indeterminate));
await page.screenshot({path:`tmp/schedule-closures-selection-${profile}.png`,fullPage:true});
await page.locator('[data-closure-next]').click();
await page.screenshot({path:`tmp/schedule-closures-period-${profile}.png`,fullPage:true});
await page.locator('[name=data_inicio]').fill('2026-12-10');await page.locator('[name=data_fim]').fill('2026-12-20');await page.locator('[name=motivo]').fill('Manutenção');
await page.getByRole('button',{name:'Salvar período',exact:true}).click();
await page.waitForFunction(()=>window.lastError==='Falha temporária');
assert.equal(await page.locator('[name=motivo]').inputValue(),'Manutenção');
await page.getByRole('button',{name:'Salvar período',exact:true}).click();
await page.locator('[data-closure-edit]').waitFor();
assert.deepEqual(JSON.parse(posts.at(-1).horarios),[1,2]);
assert((await page.locator('[data-closure-list]').innerText()).includes('Programado'));
assert.equal(await page.locator('[data-closure-list] li').count(),2);
const listText=await page.locator('[data-closure-list] ul').innerText();
assert(!/Nome completo|Piscina|Programado/.test(listText),'Lista sem nome completo do local, espaço e status repetido');
assert(listText.includes('Centro A')&&listText.includes('Natação')&&listText.includes('Horário ativo'));
await page.locator('[data-closure-edit]').click();
await page.locator('[data-closure-schedule][value="1"]').uncheck();
await page.locator('[data-closure-locations] summary').nth(1).click();await page.locator('[data-closure-schedule][value="3"]').check();
await page.locator('[data-closure-next]').click();assert.equal(await page.locator('[name=motivo]').inputValue(),'Manutenção');
await page.getByRole('button',{name:'Salvar período',exact:true}).click();
await page.waitForFunction(()=>document.querySelector('#schedule-closures-modal').classList.contains('hidden'));
assert.deepEqual(JSON.parse(posts.at(-1).horarios),[2,3]);assert.equal(JSON.parse(posts.at(-1).registros).length,2);
await page.screenshot({path:`tmp/schedule-closures-${profile}.png`,fullPage:true});
await page.locator('[data-closure-edit]').click();await page.setViewportSize({width:390,height:844});
assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
await page.locator('[data-closure-all]').check();assert.equal(await page.locator('[data-closure-schedule]:checked').count(),3);
await page.locator('[data-closure-all]').uncheck();assert(await page.locator('[data-closure-next]').isDisabled());
await page.locator('#schedule-closures-selection-modal [data-closure-close]').first().click();
page.on('dialog',dialog=>dialog.accept());await page.locator('[data-closure-delete]').click();
await page.getByText('Nenhum período de agenda fechada cadastrado.').waitFor();
await page.locator('[data-closure-list-modal] [data-closure-close]').click();
assert(await page.locator('[data-closure-list-modal]').isHidden());
assert(await page.locator('[data-closure-list-open]').evaluate(el=>el===document.activeElement),'Foco volta ao botão da lista semanal');
assert.deepEqual(errors,[]);await page.close();
console.log(profile+': locais, seleção individual/múltipla/todos, configuração, erro com repetição, lista agrupada, edição, exclusão e tela móvel OK.');
}}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

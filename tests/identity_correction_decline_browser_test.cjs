const fs=require('fs'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
require('node:child_process').execFileSync('php',['tests/identity_correction_decline_test.php']);
const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
try {
for(const mobile of [false,true]){
const context=await browser.newContext({viewport:mobile?{width:390,height:844}:{width:1366,height:768},isMobile:mobile,hasTouch:mobile});
const page=await context.newPage();let fail=true;const payloads=[];
await page.route('http://correction.test/**',async route=>{
 if(route.request().method()==='POST'){
  payloads.push(new URLSearchParams(route.request().postData()));
  if(fail){fail=false;return route.fulfill({status:422,json:{success:false,message:'Falha simulada: pedido preservado.'}});}
  return route.fulfill({json:{success:true}});
 }
 return route.fulfill({body:fs.readFileSync('tmp/identity-correction-decline-fixture.html','utf8')+'<div id="admin-person-editor" class="popup-overlay hidden"><form id="admin-person-form"><input name="cpf" value="não salvar"><button type="button" data-person-correction-decline>Encerrar sem correção</button></form></div><div id="test-message"></div>'});
});
await page.goto('http://correction.test/');
await page.addStyleTag({path:'public/assets/css/core.css'});await page.addStyleTag({path:'public/assets/css/admin.css'});
await page.addScriptTag({path:'tmp/tutorial-realista/jquery.min.js'});
const source=fs.readFileSync('public/assets/js/admin.js','utf8');
const change=source.slice(source.indexOf('            function changeCorrectionReview('),source.indexOf("            $(document).on('click', '[data-correction-request-document]'"));
const handlers=source.slice(source.indexOf("            $(document).on('click', '[data-correction-decline],"),source.indexOf('            function confirmCorrectionNotice('));
await page.addScriptTag({content:`window.App={core:{abrirPopup:(type,message)=>$('#test-message').text(type+': '+message),extrairMensagemErroAjax:xhr=>({mensagem:xhr.responseJSON.message})}};let currentCorrection={id:1,$row:$('[data-identity-correction-row="1"]')};function getPanel(){return $('#admin-person-editor');}function getForm(){return $('#admin-person-form');}function applyIdentityCorrectionFilters(){}function loadValidationNotificationCounts(){};`+change+handlers});
if(mobile){await page.evaluate(()=>$('#admin-person-editor').removeClass('hidden'));await page.locator('[data-person-correction-decline]').click();}
else await page.locator('[data-correction-decline]').click();
assert(await page.locator('#admin-identity-correction-decline').isVisible());
await page.getByRole('button',{name:'Voltar',exact:true}).click();
assert.equal(payloads.length,0,'Cancelar não altera nem notifica');
if(mobile)await page.locator('[data-person-correction-decline]').click();else await page.locator('[data-correction-decline]').click();
await page.locator('#admin-identity-correction-decline textarea').fill('Observação administrativa de teste.');
await page.getByRole('button',{name:'Encerrar e notificar',exact:true}).click();
await page.waitForFunction(()=>document.querySelector('#test-message').textContent.includes('Falha simulada'));
assert.equal(await page.locator('[data-identity-correction-row]').getAttribute('data-correction-status'),'em_analise');
assert(await page.locator('#admin-identity-correction-decline').isVisible(),'Falha mantém a decisão aberta');
await page.getByRole('button',{name:'Encerrar e notificar',exact:true}).click();
await page.waitForFunction(()=>document.querySelector('[data-identity-correction-status]').textContent==='Não realizada');
assert.equal(await page.locator('[data-correction-id], [data-correction-decline], [data-correction-request-document]').count(),0,'Pedido encerrado não pode continuar sendo corrigido');
assert.equal(await page.locator('#admin-identity-correction-decline').isVisible(),false);
assert.equal(await page.locator('#admin-person-editor').isVisible(),false);
for(const payload of payloads){assert.equal(payload.get('status'),'nao_realizada');assert.equal(payload.get('revisao'),'1');assert(payload.get('correcao_csrf'));assert.equal(payload.has('cpf'),false,'Não enviar campos editados da pessoa');}
await context.close();
}
console.log('OK: lista e editor, desktop e celular; cancelar, falha, notificar e encerrar sem enviar alterações pessoais.');
}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

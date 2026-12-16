const fs=require('fs'),assert=require('assert');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
const page=await browser.newPage({viewport:{width:1100,height:950}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><body><main><div id="message" role="alert"></div><div id="identity-correction-modal"><form><input name="documento" type="file"><p class="hidden" data-identity-correction-error></p><button type="submit">Enviar correção</button></form></div><form class="dashboard-certificate-form"><input name="documents[]" type="file" multiple><button type="submit">Enviar condição</button></form><div class="popup-card"><form id="dashboard-health-certificate-form" class="dashboard-health-certificate-form"><input type="hidden" name="target_certificate_type" value="clinico"><input type="file" name="clinico_arquivo"><input type="file" name="dermatologico_arquivo"></form><button type="submit" form="dashboard-health-certificate-form">Enviar atestado</button></div></main></body>');
await page.addStyleTag({content:fs.readFileSync('public/assets/css/core.css','utf8')});
await page.addScriptTag({content:fs.readFileSync('tmp/tutorial-realista/jquery.min.js','utf8')});
const core=fs.readFileSync('public/assets/js/core.js','utf8');const a=core.indexOf('        extrairMensagemErroAjax:'),b=core.indexOf('        validarCampoInline:',a);
await page.addScriptTag({content:'window.App={core:{'+core.slice(a,b)+'}};'});
await page.evaluate(()=>{window.requests=0;App.core.abrirPopup=(type,msg)=>$('#message').text(msg);$.ajax=function(){requests++;const d=$.Deferred();setTimeout(()=>d.reject({status:500,responseJSON:{message:'Não foi possível concluir a operação agora.'}}),10);return d.promise();};});
const dashboard=fs.readFileSync('public/assets/js/dashboard.js','utf8');
for(const selector of ['#identity-correction-modal form','.dashboard-certificate-form','.dashboard-health-certificate-form']){
 const from=dashboard.indexOf("$(document).on('submit', '"+selector+"'"),to=dashboard.indexOf('\n            });',from)+16;await page.addScriptTag({content:dashboard.slice(from,to)});
}
const cases=[['#identity-correction-modal form','documento','[data-identity-correction-error]'],['.dashboard-certificate-form','documents[]','#message'],['.dashboard-health-certificate-form','clinico_arquivo','#message']];
for(const [selector,name,errorSelector] of cases){
 const form=page.locator(selector);await page.evaluate(selector=>$(selector).trigger('submit'),selector);await page.waitForFunction(selector=>document.querySelector(selector).textContent.includes('obrigat'),errorSelector);assert.equal(await page.evaluate(()=>requests),0);
 await form.locator('input[type="file"]').first().setInputFiles({name:'vazio.pdf',mimeType:'application/pdf',buffer:Buffer.from('')});
 await page.evaluate(selector=>$(selector).trigger('submit'),selector);await page.waitForFunction(selector=>document.querySelector(selector).textContent.includes('vazio'),errorSelector);assert.equal(await page.evaluate(()=>requests),0);
 await form.locator('input[type="file"]').first().setInputFiles([]);
}
const unreadable=await page.evaluate(()=>App.core.verificarArquivosEnvio([{size:10,slice:()=>({arrayBuffer:()=>Promise.reject(new Error('NotReadableError'))})}]));assert(unreadable.includes('Não foi possível ler'));assert(unreadable.includes('nuvem'));
for(const [selector,name,errorSelector] of cases){
 const field=page.locator(selector+' [name="'+name+'"]');await field.setInputFiles({name:'documento.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\nconteudo de teste')});
 const count=await page.evaluate(()=>requests);await page.evaluate(selector=>$(selector).trigger('submit'),selector);await page.waitForFunction(count=>requests===count+1,count);
 await page.waitForFunction(selector=>document.querySelector(selector).textContent.includes('conexão instável'),errorSelector);
 const text=await page.locator(errorSelector).innerText();for(const part of ['Downloads','nuvem','tamanho','sessão expirada','servidor'])assert(text.includes(part),part);
 assert.equal(await field.evaluate(e=>e.files.length),1);
}
await page.locator('.dashboard-health-certificate-form [name="clinico_arquivo"]').setInputFiles([]);
await page.locator('.dashboard-health-certificate-form [name="dermatologico_arquivo"]').setInputFiles({name:'outro.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4')});
const count=await page.evaluate(()=>requests);await page.evaluate(()=>$('.dashboard-health-certificate-form').trigger('submit'));await page.waitForFunction(()=>$('#message').text().includes('obrigat'));assert.equal(await page.evaluate(()=>requests),count);
assert.equal(await page.evaluate(()=>App.core.extrairMensagemErroUpload({status:422,responseJSON:{message:'Formato inválido.'}}).mensagem),'Formato inválido.');
assert((await page.evaluate(()=>App.core.extrairMensagemErroUpload({status:413}).mensagem)).includes('nuvem'));
await page.setViewportSize({width:390,height:844});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
console.log('OK: três formulários sem arquivo bloqueados, arquivo vazio/ilegível, alvo clínico/dermatológico, mensagens de falha e formulário preservado.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

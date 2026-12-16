const fs=require('fs'),cp=require('child_process'),assert=require('assert');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
const page=await browser.newPage({viewport:{width:1100,height:950}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
const buttons='<button data-open-identity-correction="cpf" data-person-id="1" data-person-name="Pessoa de exemplo">Corrigir CPF</button><button data-open-identity-correction="data_nascimento" data-person-id="1" data-person-name="Pessoa de exemplo">Corrigir nascimento</button>';
await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><body>'+buttons+cp.execFileSync('php',['tests/fixtures/identity_correction_modal.php'],{encoding:'utf8'})+'</body>');
await page.addStyleTag({content:fs.readFileSync('public/assets/css/core.css','utf8')});
await page.addScriptTag({content:fs.readFileSync('tmp/tutorial-realista/jquery.min.js','utf8')});
const core=fs.readFileSync('public/assets/js/core.js','utf8');
const functions=core.slice(core.indexOf('        validarCampoInline:'),core.indexOf('        iniciarBalaoCpfLoginHeader:'))+core.slice(core.indexOf('        mascararCpf:'),core.indexOf('        mascararTelefone:'));
await page.addScriptTag({content:'window.App={core:{'+functions+'}};'});
await page.evaluate(()=>{window.requests=[];App.core.verificarArquivosEnvio=async()=>'';App.core.extrairMensagemErroUpload=()=>({mensagem:'Falha simulada, mantenha o formulário.'});$.ajax=function(options){requests.push(options.data);const d=$.Deferred();setTimeout(()=>d.reject({status:422}),10);return d.promise();};App.core.iniciarValidacaoFormularios();App.core.mascararCpf('input[data-identity-correction-cpf="1"]');});
const source=fs.readFileSync('public/assets/js/dashboard.js','utf8');
await page.addScriptTag({content:'(function(){'+source.slice(source.indexOf('            let correctionTrigger = null;'),source.indexOf('            let pendingEnrollmentCancellationForm'))+'}());'});
await page.getByRole('button',{name:'Corrigir CPF',exact:true}).click();
const modal=page.locator('#identity-correction-modal'),input=modal.locator('[name="valor"]');
assert.equal(await input.getAttribute('inputmode'),'numeric');
await modal.locator('[name="documento"]').setInputFiles({name:'documento.png',mimeType:'image/png',buffer:Buffer.from('arquivo de teste')});
for(const value of ['123','11111111111','52998224726']){
 await input.fill(value);await modal.getByRole('button',{name:'Enviar solicitação'}).click();assert.equal(await page.evaluate(()=>requests.length),0);assert.equal(await input.getAttribute('aria-invalid'),'true');assert((await modal.locator('.field-validation-message').first().innerText()).includes('CPF válido'));
}
await input.fill('52998224725');assert.equal(await input.inputValue(),'529.982.247-25');
await modal.getByRole('button',{name:'Enviar solicitação'}).click();await page.waitForFunction(()=>requests.length===1);assert.equal(await page.evaluate(()=>requests[0].get('valor')),'529.982.247-25');
await page.waitForFunction(()=>!document.querySelector('#identity-correction-modal [type="submit"]').disabled);
await modal.getByRole('button',{name:'Cancelar',exact:true}).click();await page.getByRole('button',{name:'Corrigir nascimento',exact:true}).click();
assert.equal(await input.getAttribute('type'),'date');assert.equal(await input.getAttribute('data-identity-correction-cpf'),null);
await input.fill('2000-01-01');await modal.locator('[name="documento"]').setInputFiles({name:'documento.png',mimeType:'image/png',buffer:Buffer.from('arquivo de teste')});
await modal.getByRole('button',{name:'Enviar solicitação'}).click();await page.waitForFunction(()=>requests.length===2);assert.equal(await page.evaluate(()=>requests[1].get('valor')),'2000-01-01');
await page.setViewportSize({width:390,height:844});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
console.log('OK: máscara CPF, incompleto/repetido/dígito incorreto bloqueados antes do envio, CPF válido aceito e troca para nascimento preservada.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

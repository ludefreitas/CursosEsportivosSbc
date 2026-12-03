const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const root=path.resolve(__dirname,'..'),src=fs.readFileSync(path.join(root,'public/assets/js/admin.js'),'utf8');
const start=src.indexOf('let healthFilters ='),end=src.indexOf('function getModal()',start);
const selection=src.slice(src.indexOf('function refreshValidationSelection('),src.indexOf("$(document).on('click', '[data-validation-notify]'"));
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 for(const role of ['admin','professor']){
  const html=execFileSync('php',['tests/fixtures/health_validation_filters_panel.php',role],{cwd:root,encoding:'utf8',windowsHide:true});
  if(role==='professor')assert(!html.includes('12345678901'),'Não expor CPF completo nos filtros do professor');
  const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.setContent(html);await page.addStyleTag({path:path.join(root,'public/assets/css/core.css')});
  await page.addScriptTag({path:path.join(root,'tmp/tutorial-realista/jquery.min.js')});
  await page.addScriptTag({path:path.join(root,'public/assets/js/date-entry.js')});
  await page.addScriptTag({content:`window.App=window.App||{};App.admin={};(function($){${selection}\n${src.slice(start,end)}})(jQuery);`});
  const visible=()=>page.locator('[data-health-validation-row]:not(.hidden)').count();
  const set=async(name,value,checked=true)=>{
   const input=page.locator('[name="'+name+'"]'+(name==='health_search'?'':'[value="'+value+'"]'));
   if(name==='health_search')await input.fill(value);else await input.setChecked(checked);
  };
  const clear=()=>page.locator('[data-health-validation-clear]').click();
  assert.equal(await visible(),3);
  await set('health_search','agata');assert.equal(await visible(),1,'Busca ignora acentos');
  await clear();await set('health_search','Maria');assert.equal(await visible(),1,'Busca responsável');
  await clear();await set('health_search','54321');assert.equal(await visible(),3,'Busca CRM');
  await clear();await set('health_search',role==='admin'?'12345678901':'456789');assert.equal(await visible(),2,'Busca CPF exibido');
  await clear();await set('health_type','dermatologico');await set('health_status','reprovado');await set('health_document','ausente');assert.equal(await visible(),1);
  await page.locator('[data-validation-notify-all]').check();assert.equal(await page.locator('[data-validation-notify-row]:checked').count(),1,'Selecionar todos só seleciona resultados filtrados');
  await set('health_type','dermatologico',false);await set('health_type','clinico');assert.equal(await visible(),0);assert.equal(await page.locator('[data-validation-notify-row]:checked').count(),0);assert(await page.locator('[data-health-validation-empty]').isVisible());
  await clear();assert.equal(await page.locator('input[type=date]').count(),0,'Datas removidas');
  await set('health_analysis','analisado');assert.equal(await visible(),2);
  await set('health_status','pendente');assert.equal(await visible(),1,'Pendente já analisado');
  assert((await page.locator('[data-health-validation-row]:not(.hidden)').innerText()).includes('Analisado em:'));
  await set('health_analysis','aguardando_analise');assert.equal(await visible(),2,'Seleção múltipla combina andamentos');
  await set('health_status','reprovado');assert.equal(await visible(),3,'Seleção múltipla combina resultados');
  await clear();await set('health_status','reprovado');
  await page.evaluate(html=>{document.querySelector('#admin-health-certificate-validation-panel').outerHTML=html;App.admin.applyHealthValidationFilters(true);},html);
  assert.equal(await visible(),1,'Mantém filtros após substituir o painel ao validar');assert(await page.locator('[name=health_status][value=reprovado]').isChecked());
  await clear();assert.equal(await visible(),3);assert.deepEqual(errors,[]);await page.close();
 }
 console.log('Admin e professor: filtros múltiplos de análise e resultado, CPF protegido, seleção e restauração OK.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

const fs=require('fs'),cp=require('child_process'),assert=require('assert');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
const page=await browser.newPage({viewport:{width:1000,height:950}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><body><main>'+cp.execFileSync('php',['tests/fixtures/slot_allocation_forms.php'],{encoding:'utf8'})+'</main>');
for(const name of ['core','admin'])await page.addStyleTag({content:fs.readFileSync('public/assets/css/'+name+'.css','utf8')});
await page.addScriptTag({content:fs.readFileSync('tmp/tutorial-realista/jquery.min.js','utf8')});
const src=fs.readFileSync('public/assets/js/admin.js','utf8');
const helpers=src.slice(src.indexOf('    const slotCategories'),src.indexOf('    App.admin = Object.assign'));
const from=src.indexOf('iniciarGerenciamentoTemporadasTurmas: function () {')+'iniciarGerenciamentoTemporadasTurmas: function () {'.length;
const handlers=src.slice(from,src.indexOf('            function formatBrazilianDate',from));
const build=src.slice(src.indexOf('            function buildCourseFormData('),src.indexOf('            function saveCourseForm('));
await page.addScriptTag({content:helpers+handlers+build});
for(const id of ['class','weekly','special-create','special-edit']){
 await page.evaluate(id=>initializeSlotFields($('#'+id)),id);const form=page.locator('#'+id),total=form.locator('[name="vagas_totais"]'),general=form.locator('[name="vagas_geral"]'),pcd=form.locator('[name="vagas_pcd"]');
 assert.equal(await form.locator('[data-slot-low-total]').count(),0);
 await total.fill('5');assert.equal(await general.inputValue(),'2');assert(await general.evaluate(e=>e.readOnly));assert(await pcd.evaluate(e=>e.readOnly));assert.equal(await pcd.getAttribute('min'),'1');assert.equal(await form.locator('[data-slot-low-total]').count(),1);
 for(const [number,generalValue]of [['3','0'],['4','1'],['5','2'],['6','3'],['7','4']]){await total.fill(number);assert.equal(await general.inputValue(),generalValue);for(const category of ['pcd','plm','pvs']){const input=form.locator('[name="vagas_'+category+'"]');assert.equal(await input.inputValue(),'1');assert(await input.evaluate(e=>e.readOnly));}assert(await form.evaluate(e=>e.checkValidity()));}
 await total.fill('8');assert.equal(await general.inputValue(),'5');assert(await general.evaluate(e=>e.readOnly));assert.equal(await form.locator('[data-slot-low-total]').count(),0);
 await total.fill('13');assert.equal(await form.locator('[data-slot-suggestion]').count(),1);assert.equal(await form.locator('[data-slot-low-total]').count(),0);await form.getByRole('button',{name:'Total inferior de 12 vagas',exact:true}).click();assert.equal(await total.inputValue(),'12');assert.equal(await general.inputValue(),'9');
 await total.fill('3');assert.equal(await general.inputValue(),'0');assert(await form.evaluate(e=>e.checkValidity()));await total.fill('2');assert(!(await total.evaluate(e=>e.validity.valid)));
 await form.locator('[name="sem_vagas_gerais"]').check();assert(await total.isDisabled());assert.equal(await form.locator('[data-slot-low-total]').count(),0);assert.equal(await pcd.getAttribute('min'),'0');await pcd.fill('2');
 await form.locator('[name="sem_vagas_gerais"]').uncheck();await total.fill('20');assert.equal(await general.inputValue(),'14');assert.equal(await pcd.inputValue(),'2');assert(await form.evaluate(e=>e.checkValidity()));
}
await page.evaluate(()=>{const f=$('#class');f.find('[name="vagas_geral"]').val('1');f.find('[name="vagas_pcd"]').val('2');f.find('[name="vagas_plm"], [name="vagas_pvs"]').val('1');initializeSlotFields(f,{vagas_geral:1,vagas_pcd:2,vagas_plm:1,vagas_pvs:1,vagas_espera_geral:1});});
const cf=page.locator('#class');assert.equal(await cf.locator('[data-slot-low-total]').count(),0);assert.equal(await cf.locator('[name="vagas_pcd"]').inputValue(),'1');assert.equal(await cf.locator('[name="vagas_geral"]').inputValue(),'2');
assert(await cf.locator('[name="vagas_geral"]').evaluate(e=>e.readOnly));assert.equal(await page.evaluate(()=>buildCourseFormData($('#class')).get('vagas_totais')),'5');
await page.setViewportSize({width:390,height:844});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
console.log('OK: quatro formulários, distribuição automática bloqueada, soma, mínimos, automática, alertas, modo sem geral, edição e celular.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

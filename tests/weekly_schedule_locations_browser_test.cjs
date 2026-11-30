const fs=require('fs'),path=require('path'),assert=require('node:assert/strict'),{execFileSync}=require('child_process');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const root=path.resolve(__dirname,'..'),source=fs.readFileSync(path.join(root,'public/assets/js/admin.js'),'utf8');
const start=source.indexOf("            $(document).on('click', '[data-weekday-toggle=\"1\"]'"),end=source.indexOf("            $(document).on('click', '#admin-weekly-schedule-create-open'",start);
assert(start>0&&end>start);
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 for(const role of ['admin','professor']){
 const html=execFileSync('php',['tests/fixtures/weekly_schedule_locations_panel.php',role],{cwd:root,encoding:'utf8',windowsHide:true});
 const page=await browser.newPage({viewport:{width:1366,height:900}});await page.setContent(html);
 for(const file of ['core.css','admin.css'])await page.addStyleTag({path:path.join(root,'public/assets/css',file)});
 await page.addScriptTag({path:path.join(root,'tmp/tutorial-realista/jquery.min.js')});await page.addScriptTag({content:source.slice(start,end)});
 const day=page.locator('[aria-controls="admin-weekday-schedules-2"]'),content=page.locator('#admin-weekday-schedules-2');
 assert.equal(await page.locator('[data-weekly-schedule-row]').count(),4,'Horários não podem ser duplicados');
 assert.equal(await content.isVisible(),false);await day.click();assert.equal(await day.getAttribute('aria-expanded'),'true');
 const locations=content.locator('details');assert.equal(await locations.count(),2,'Somente locais com horários neste dia');
 assert.match(await locations.nth(0).locator('summary').innerText(),/Baetão[\s\S]*1 horário/);
 assert.match(await locations.nth(1).locator('summary').innerText(),/Orquídeas[\s\S]*2 horário/);
 assert.equal(await content.locator('[data-weekly-schedule-row]:visible').count(),0,'Dia abre locais recolhidos');
 await locations.nth(1).locator('summary').click();assert.equal(await content.locator('[data-weekly-schedule-row]:visible').count(),2);
 assert.equal(await content.locator('[data-weekly-schedule-id="2"][data-weekly-schedule-row]').isVisible(),false);
 assert.equal(await locations.nth(1).locator('[data-weekly-schedule-edit]').count(),2,'Ações preservadas');
 assert((await locations.nth(1).locator('[data-weekly-schedule-edit]').first().getAttribute('data-weekly-schedule-detail-url')).startsWith('/'+role+'/'));
 await locations.nth(1).locator('summary').click();assert.equal(await content.locator('[data-weekly-schedule-row]:visible').count(),0);
 await locations.nth(0).locator('summary').focus();await page.keyboard.press('Enter');assert.equal(await content.locator('[data-weekly-schedule-row]:visible').count(),1,'Expansão por teclado');
 await day.click();assert.equal(await content.isVisible(),false);await day.click();assert.equal(await content.locator('[data-weekly-schedule-row]:visible').count(),1,'Recolher dia preserva estado dos locais');
 const empty=page.locator('[aria-controls="admin-weekday-schedules-3"]');await empty.click();assert.equal(await page.locator('#admin-weekday-schedules-3 details').count(),0);assert.match(await page.locator('#admin-weekday-schedules-3').innerText(),/Nenhum horário/);
 for(const width of [390,320]){await page.setViewportSize({width,height:900});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1),'Layout sem rolagem horizontal na página');}
 await page.close();
 }
 console.log('Admin e professor: dia → locais → horários, contagens, ações, teclado e layout móvel OK.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

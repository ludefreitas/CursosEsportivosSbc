const fs=require('fs'),assert=require('assert'),cp=require('child_process');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
for(const type of ['age','certificate']){
const page=await browser.newPage({viewport:{width:850,height:1000}});const errors=[];page.on('pageerror',e=>errors.push(e.message));
const fixture=type==='age'?'class_age_criterion_panel':'class_certificate_rules_panel';
const filter=type==='age'?'data-age-filter':'data-certificate-filter';
await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><body class="admin-page">'+cp.execFileSync('php',['tests/fixtures/'+fixture+'.php'],{encoding:'utf8'})+'</body>');
for(const name of ['core','admin','professor'])await page.addStyleTag({content:fs.readFileSync('public/assets/css/'+name+'.css','utf8')});
await page.addScriptTag({content:fs.readFileSync('tmp/tutorial-realista/jquery.min.js','utf8')});
await page.addScriptTag({content:fs.readFileSync('public/assets/js/'+(type==='age'?'class-age-criterion':'class-certificate-rules')+'.js','utf8')});
await page.addScriptTag({content:fs.readFileSync('public/assets/js/class-filter-collapse.js','utf8')});
await page.evaluate(filter=>{const group=document.querySelector('['+filter+'="temporada"]');for(let i=3;i<24;i++){const b=group.querySelector('button').cloneNode(true);b.textContent='Temporada de exemplo '+i;b.setAttribute(filter+'-value',String(i));group.appendChild(b);}},filter);
const group=page.locator('['+filter+'="temporada"]'),more=group.locator('..').locator('[data-compact-filter-more]');
await more.waitFor({state:'visible'});assert.equal(await more.innerText(),'Mais');
await more.click();assert.equal(await more.innerText(),'Menos');assert.equal(await more.getAttribute('aria-expanded'),'true');
await more.click();assert.equal(await more.innerText(),'Mais');
await more.click();await group.locator('['+filter+'-value="1"]').click();
const local=page.locator('['+filter+'="local"]');await local.locator('['+filter+'-value="1"]').waitFor();
await page.evaluate(filter=>{const group=document.querySelector('['+filter+'="local"]');for(let i=3;i<24;i++){const b=group.querySelector('button').cloneNode(true);b.textContent='Centro esportivo de exemplo '+i;b.setAttribute(filter+'-value',String(i));group.appendChild(b);}},filter);
const localMore=local.locator('..').locator('[data-compact-filter-more]');await localMore.waitFor({state:'visible'});await localMore.click();assert.equal(await localMore.innerText(),'Menos');
await local.locator('['+filter+'-value="1"]').click();await page.locator('['+filter+'="modalidade"] ['+filter+'-value="1"]').click();
assert.equal(await page.locator('[data-'+type+'-class]:visible').count(),2);
await page.evaluate(type=>{
    const article=document.createElement('article');article.className='class-timeline';article.setAttribute(type==='age'?'data-class-status-browser':'data-class-timeline','');
    article.innerHTML='<div class="admin-class-filter-block"><div class="class-timeline-options">'+Array.from({length:20},(_,i)=>'<button type="button" class="admin-class-filter-button btn btn-secondary">Filtro de exemplo '+i+'</button>').join('')+'</div></div>';document.body.appendChild(article);
},type);
const extra=page.locator('.class-timeline [data-compact-filter-more]');await extra.waitFor({state:'visible'});await extra.click();assert.equal(await extra.innerText(),'Menos');await extra.click();assert.equal(await extra.innerText(),'Mais');
await page.setViewportSize({width:390,height:844});await page.waitForTimeout(150);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
assert.deepEqual(errors,[]);await page.close();
}
console.log('OK: Mais/Menos nos filtros de idade e atestados, opções dinâmicas, filtros preservados e celular.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

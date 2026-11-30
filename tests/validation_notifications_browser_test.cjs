const fs=require('fs'),path=require('path'),assert=require('node:assert/strict');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
const root=path.resolve(__dirname,'..'),s=fs.readFileSync(path.join(root,'public/assets/js/admin.js'),'utf8');
const code=s.slice(s.indexOf('function validationNotificationTarget('),s.indexOf('const slotCategories ='));
(async()=>{const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});try{
 const page=await browser.newPage(),requests=[],errors=[];page.on('pageerror',e=>errors.push(e.message));
 await page.route('http://notifications.test/**',async route=>{
  const u=new URL(route.request().url());if(u.pathname==='/')return route.fulfill({body:'<button data-staff-notifications-open="1">Histórico geral</button>'+['condicao','atestado','condicao'].map((t,i)=>`<button data-validation-notifications data-validation-notification-type="${t}" data-person-id="${i===2?2:1}" data-validation-reference="${t==='atestado'?10:'pcd'}" data-validation-person-name="Pessoa" disabled>Carregando</button>`).join('')});
  requests.push(u);
  if(u.pathname.includes('quantidades'))return route.fulfill({json:{success:true,counts:{'condicao:1:pcd':2,'atestado:1:10':1}}});
  if(u.pathname==='/notificacoes/enviadas')return route.fulfill({json:{success:true,is_admin:true,authors:[],pagination:{pagina:1,paginas:1,total:1},items:[{assunto:'Regularizar documento',mensagem:'<img src=x onerror=alert(1)>',autor_nome:'Admin',created_at:'2026-11-30',alunos:['Pessoa'],total_destinatarios:1,total_lidas:1,entregas:[{destinatario_nome:'Responsável',visualizada_em:'2026-11-30',created_at:'2026-11-29'}]}]}});
  throw new Error('Requisição inesperada: '+u);
 });
 await page.goto('http://notifications.test/');await page.addStyleTag({path:path.join(root,'public/assets/css/core.css')});await page.addScriptTag({path:path.join(root,'tmp/tutorial-realista/jquery.min.js')});
 await page.addScriptTag({content:`window.App={core:{buildUrl:p=>p,extrairMensagemErroAjax:()=>({mensagem:'Erro'})}};(function($){${code}\nwindow.loadCounts=loadValidationNotificationCounts;})(jQuery);`});
 await page.evaluate(()=>loadCounts());await page.getByRole('button',{name:'2 notificação(ões) enviada(s)',exact:true}).waitFor();
 assert.equal(requests.filter(u=>u.pathname.includes('quantidades')).length,1,'Contagens em lote, sem consulta por linha');
 await page.locator('[data-validation-notifications]').nth(0).click();await page.locator('.sent-notification-item').waitFor();
 let request=requests.filter(u=>u.pathname.endsWith('enviadas')).at(-1);assert.equal(request.searchParams.get('pessoa_id'),'1');assert.equal(request.searchParams.get('condicao_slug'),'pcd');assert.equal(request.searchParams.get('tipo'),'condicao');
 assert((await page.locator('[data-sent-person-history]').getAttribute('href')).endsWith('/notificacoes/historico?pessoa_id=1'));
 assert((await page.locator('[data-sent-notifications-results]').innerText()).includes('Visualizada em'));assert.equal(await page.locator('[data-sent-notifications-results] img').count(),0,'Mensagens escapadas');
 await page.locator('[data-sent-notifications-close]').first().click();await page.locator('[data-validation-notifications]').nth(1).click();
 await page.waitForFunction(()=>jQuery('#sent-notifications-modal').data('validationContext').tipo==='atestado');
 await page.waitForTimeout(100);request=requests.filter(u=>u.pathname.endsWith('enviadas')).at(-1);assert.equal(request.searchParams.get('atestado_id'),'10');assert.equal(request.searchParams.get('condicao_slug'),null);
 await page.locator('[data-sent-notifications-close]').first().click();await page.locator('[data-staff-notifications-open]').click();await page.waitForTimeout(100);
 request=requests.filter(u=>u.pathname.endsWith('enviadas')).at(-1);assert.equal(request.searchParams.get('pessoa_id'),null,'Histórico geral não herda filtro da solicitação');
 assert.deepEqual(errors,[]);console.log('Links, contagens em lote, modal, escopo da solicitação e histórico do usuário OK.');
}finally{await browser.close();}})().catch(e=>{console.error(e);process.exitCode=1;});

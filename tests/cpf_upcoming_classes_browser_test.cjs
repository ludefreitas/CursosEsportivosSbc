const fs=require('fs'),assert=require('assert');
const {chromium}=require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async()=>{
 const browser=await chromium.launch({executablePath:'C:/Program Files/Google/Chrome/Application/chrome.exe',headless:true});
 try{
  const page=await browser.newPage({viewport:{width:1000,height:950}}),errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.setContent('<meta name="viewport" content="width=device-width,initial-scale=1"><body class="pagina-home"><main><div id="home-location-classes-content"></div></main><div class="popup-overlay" id="home-course-cpf-modal"><div class="popup-card"><div class="popup-body" id="home-course-cpf-content"></div></div></div><div id="home-token-alert-modal" class="hidden"></div><div class="popup-overlay hidden" id="home-course-vacancies-modal" aria-hidden="true"><div class="popup-card"><h3>Vagas da turma</h3><p id="home-course-vacancies-subtitle"></p><div id="home-course-vacancies-content"></div><button type="button" data-home-course-detail-close="1">Fechar</button></div></div></body>');
  for(const file of ['core','home'])await page.addStyleTag({content:fs.readFileSync('public/assets/css/'+file+'.css','utf8')});
  await page.addScriptTag({content:fs.readFileSync('tmp/tutorial-realista/jquery.min.js','utf8')});
  const source=fs.readFileSync('public/assets/js/home.js','utf8');
  const extract=(a,b)=>source.slice(source.indexOf('            function '+a),source.indexOf('            function '+b));
  const click=source.split('\n').find(line=>line.includes("$(document).on('click', '[data-home-course-vacancies]'"));
  const close=source.split('\n').find(line=>line.includes("$(document).on('click', '[data-home-course-detail-close=\"1\"]'"));
  await page.evaluate(code=>{
   window.exampleClass={id:7,local_treino_id:1,nome:'Alongamento',modalidade_nome:'Alongamento',temporada_nome:'2027',status:'planejada',inscricoes_inicio:'2026-12-18 10:00:00',inscricoes_fim:'2027-01-11T07:00:00',matriculas_inicio:'2027-01-12 08:00:00',matriculas_fim:'2027-01-20 17:00:00',aulas_inicio:'2027-02-01',aulas_fim:'2027-12-15',cpf_inscricao_aberta:false,cpf_periodo_inicial:true,cpf_inscricao_inicio_descricao:'18/12/2026, às 10:00',cpf_inscricao_fim_descricao:'11/01/2027, às 07:00',cpf_vagas_disponiveis:20,cpf_vagas_espera_disponiveis:5};
   window.cpfFlow={options:{person:{nome_completo:'Pessoa de exemplo'},locations:[{id:1,nome_local:'Centro Esportivo Orquídeas',apelido_local:'Orquídeas'}],classes:[exampleClass]},locationId:'1'};
   window.setCpfStep=()=>{};window.classAgeCriterionText=()=> 'Adultos';window.appendClassAgeExceptions=()=>{};window.appendClassPublicNotices=()=>{};window.classSeasonLabel=c=>c.temporada_nome||'';window.classesById={};window.selectedModality=null;
   window.App={core:{hideLoading:()=>{},buildUrl:p=>p,abrirPopup:()=>{},extrairMensagemErroAjax:()=>({mensagem:'Erro de teste'})}};
   window.requests=[];$.ajax=function(options){requests.push(options);const d=$.Deferred();setTimeout(()=>d.resolve({details:{class:{...exampleClass,vagas_geral_disponiveis:20,espera_geral_disponivel:5}}}),10);return d.promise();};
   (0,eval)(code);
  },extract('classDetails','classAgeCriterionText')+extract('renderVacanciesModal','loadClasses')+extract('renderCpfLocations','renderCpfConfirmation')+click+'\n'+close);
  await page.evaluate(()=>renderCpfLocations());
  assert(await page.getByText('clique aqui para consultar >').isVisible());
  assert(await page.getByText('Próxima abertura: 18/12/2026, às 10:00').isVisible());
  await page.evaluate(()=>renderCpfClasses());
  const cpf=page.locator('#home-course-cpf-content');
  assert.equal(await cpf.locator('.home-cpf-seats').count(),0);
  assert(!(await cpf.innerText()).includes('Vagas disponíveis:'));
  assert(await cpf.getByRole('button',{name:'Vagas',exact:true}).isVisible());
  assert(await cpf.getByRole('button',{name:'Aguarde a abertura das inscrições'}).isDisabled());
  assert.equal(await cpf.locator('[data-home-cpf-class]').count(),0);
  async function checkPeriods(card,noticeSelector){
   const text=await card.locator('.home-course-class-periods').innerText();
   for(const expected of ['Matrículas:','12/01/2027 às 08:00','20/01/2027 às 17:00','Aulas:','01/02/2027','15/12/2027'])assert(text.includes(expected),expected);
   assert(await card.evaluate((e,selector)=>!!(e.querySelector(selector).compareDocumentPosition(e.querySelector('.home-course-class-periods'))&Node.DOCUMENT_POSITION_FOLLOWING),noticeSelector));
  }
  await checkPeriods(cpf,'.home-cpf-calendar');
  await cpf.getByRole('button',{name:'Vagas',exact:true}).click();
  const vacancy=page.locator('#home-course-vacancies-modal');await vacancy.waitFor({state:'visible'});
  assert((await vacancy.innerText()).includes('20 vagas'));assert.equal(await vacancy.locator('.home-course-vacancies-grid article').count(),4);assert((await vacancy.innerText()).includes('somente as vagas ou a lista de espera de Público geral'));assert.equal(await page.evaluate(()=>requests[0].data.turma_id),'7');
  await vacancy.getByRole('button',{name:'Fechar',exact:true}).click();
  assert(await page.locator('#home-course-cpf-modal').isVisible());assert.equal(await page.evaluate(()=>cpfFlow.stage),'classes');assert.equal(await page.locator('#home-token-alert-modal').getAttribute('class'),'hidden');
  await page.evaluate(()=>{exampleClass.cpf_inscricao_aberta=true;exampleClass.status='processo_inicial';renderCpfClasses();});
  assert(await cpf.getByRole('button',{name:'Inscrever-se',exact:true}).isEnabled());
  await page.evaluate(()=>{document.querySelector('#home-course-cpf-modal').classList.add('hidden');exampleClass.status='planejada';renderClasses([exampleClass]);});
  const logged=page.locator('#home-location-classes-content');await checkPeriods(logged,'.home-course-enrollment-schedule');
  assert(await logged.getByRole('button',{name:'Vagas',exact:true}).isVisible());
  await logged.getByRole('button',{name:'Vagas',exact:true}).click();await vacancy.waitFor({state:'visible'});await vacancy.getByRole('button',{name:'Fechar',exact:true}).click();
  await page.evaluate(()=>{renderClasses([{...exampleClass,matriculas_inicio:null,matriculas_fim:null,aulas_inicio:null,aulas_fim:null}]);});
  assert.equal((await logged.locator('.home-course-class-periods').innerText()).match(/Não informado/g).length,4);
  const order = await page.evaluate(() => {
   const classes = [
    {...exampleClass, id: 7, vagas_disponiveis: 0, cpf_vagas_disponiveis: 10},
    {...exampleClass, id: 8, vagas_disponiveis: 12, cpf_vagas_disponiveis: 0},
    {...exampleClass, id: 9, vagas_disponiveis: 4, cpf_vagas_disponiveis: 3},
    {...exampleClass, id: 10, vagas_disponiveis: 4, cpf_vagas_disponiveis: 3}
   ];
   renderClasses(classes);
   cpfFlow.options.classes = classes;
   renderCpfClasses();
   const ids = selector => $(selector).find('[data-home-course-vacancies]').map((_, button) => button.dataset.homeCourseVacancies).get();
   return { logged: ids('#home-location-classes-content'), cpf: ids('#home-course-cpf-content') };
  });
  assert.deepEqual(order.logged, ['8', '9', '10', '7']);
  assert.deepEqual(order.cpf, ['7', '9', '10', '8']);
  await page.setViewportSize({width:390,height:844});assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
  assert.deepEqual(errors,[]);
  console.log('OK: botão Vagas nos dois fluxos, consulta sem perder etapa CPF, datas do cronograma abaixo das inscrições, dados ausentes e celular.');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exitCode=1;});

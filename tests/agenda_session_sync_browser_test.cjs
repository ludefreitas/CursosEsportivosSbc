const fs = require('fs');
const assert = require('node:assert/strict');
const { chromium } = require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');
(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        for (const mobile of [false, true]) {
            const context = await browser.newContext({ viewport: mobile ? { width: 390, height: 844 } : { width: 1366, height: 768 }, isMobile: mobile, hasTouch: mobile });
            const page = await context.newPage();
            await page.setContent(`<style>.hidden{display:none}</style>
                <section id="home-training-agenda" data-home-authenticated="0" data-agenda-needs-profile-completion="0"></section>
                <div id="agenda-details-modal" class="hidden"><div id="painel-evento"></div>
                <div id="agenda-access-warning" class="auth-action-notice"><strong>Entre na sua conta para agendar</strong></div>
                <form id="form-agendamento" class="hidden"><input id="horario_id"><input id="data_hora_inicio">
                <div class="auth-action-notice">Entre na sua conta para agendar</div>
                <div id="agenda-person-options" data-agenda-authenticated="0"></div><small id="agenda-person-helper"></small>
                <select id="publico_alvo"><option value="geral">Geral</option></select><input id="aceite" type="checkbox"></form></div>
                <div id="agenda-login-reminder" class="hidden"></div><div id="agenda-profile-reminder" class="hidden"></div>`);
            await page.addScriptTag({ path: 'tmp/tutorial-realista/jquery.min.js' });
            await page.addScriptTag({ path: 'public/assets/js/core.js' });
            await page.addScriptTag({ path: 'public/assets/js/agenda.js' });
            await page.evaluate(() => {
                window.requests = [];
                $.ajax = options => {
                    const deferred = $.Deferred(); requests.push({ options, deferred }); return deferred.promise();
                };
                App.core.fecharPopupCustomizado = selector => $(selector).addClass('hidden');
                App.core.abrirPopupCustomizado = selector => $(selector).removeClass('hidden');
                App.agenda.atualizarElegibilidadeAgenda = () => {
                    $('#agenda-person-options').html('<label><input type="radio" name="person_id" value="10">Pessoa autorizada</label>');
                };
                App.agenda.init();
                window.eventInfo = { event: { id: '12', title: 'Natação', start: new Date('2099-12-10T09:00:00'), end: new Date('2099-12-10T10:00:00'), startStr: '2099-12-10T09:00:00', extendedProps: { idade_minima: 18, idade_maxima: 120, vagas_disponiveis: 2, vagas_total: 5 } } };
                App.agenda.renderizarDetalhesAgenda(eventInfo);
            });
            assert.equal(await page.locator('#agenda-access-warning').isVisible(), true);
            assert.equal(await page.evaluate(() => requests[0].options.cache), false);
            // Página aberta como visitante, mas a sessão agora está autenticada.
            await page.evaluate(() => requests.shift().deferred.resolve({ success: true, people: [{ id: 10 }], needs_profile_completion: false }));
            assert.equal(await page.locator('#home-training-agenda').getAttribute('data-home-authenticated'), '1');
            assert.equal(await page.locator('#form-agendamento').isVisible(), true);
            assert.equal(await page.locator('#agenda-access-warning').isVisible(), false);
            assert.equal(await page.locator('#form-agendamento .auth-action-notice').isVisible(), false);
            // Voltar pelo histórico ou de outro aplicativo não apaga seleções nem aceites.
            await page.locator('#aceite').check();
            await page.locator('input[name="person_id"]').check();
            await page.evaluate(() => window.dispatchEvent(new PageTransitionEvent('pageshow', { persisted: true })));
            assert.equal(await page.evaluate(() => requests.length), 1);
            await page.evaluate(() => requests.shift().deferred.resolve({ success: true, people: [{ id: 10 }], needs_profile_completion: false }));
            assert.equal(await page.locator('#aceite').isChecked(), true);
            assert.equal(await page.locator('input[name="person_id"]').isChecked(), true);
            // Cadastro incompleto é reconhecido como autenticado, com mensagem correta.
            await page.evaluate(() => {
                App.agenda.atualizarPessoasAgendamento(true);
                requests.shift().deferred.resolve({ success: true, needs_profile_completion: true, message: 'Regularize o cadastro do dependente.' });
            });
            assert.equal(await page.locator('#form-agendamento').isVisible(), false);
            assert.equal(await page.locator('#agenda-access-warning').innerText(), 'Regularize o cadastro do dependente.');
            // Uma resposta tardia não reabre o modal fechado.
            await page.evaluate(() => {
                App.agenda.atualizarPessoasAgendamento(true);
                $('#agenda-details-modal').addClass('hidden');
                requests.shift().deferred.resolve({ success: true, needs_profile_completion: false });
            });
            assert.equal(await page.locator('#agenda-details-modal').isVisible(), false);
            // Consultas concorrentes compartilham a requisição; visitante não recebe erro ao abrir a página.
            await page.evaluate(() => {
                $('#agenda-person-options').data('agendaAuthenticated', '0');
                App.agenda.atualizarPessoasAgendamento(true);
                App.agenda.atualizarPessoasAgendamento(true);
            });
            assert.equal(await page.evaluate(() => requests.length), 1);
            await page.evaluate(() => { requests.shift().deferred.reject({ status: 401 }); });
            assert.equal(await page.evaluate(() => App.state.agendaPeopleRequest), null);
            // O mesmo sincronizador chamado pelo login atualiza imediatamente a home.
            await page.evaluate(() => {
                App.agenda.sincronizarAutenticacaoAgenda(false);
                App.agenda.renderizarDetalhesAgenda(eventInfo);
            });
            assert.equal(await page.locator('#form-agendamento').isVisible(), true);
            assert.equal(await page.locator('#agenda-access-warning').isVisible(), false);
            // Falha de rede não deve ser tratada como sessão encerrada.
            await page.evaluate(() => {
                App.agenda.atualizarPessoasAgendamento(true);
                requests.shift().deferred.reject({ status: 0 });
            });
            assert.equal(await page.locator('#form-agendamento').isVisible(), true);
            // Somente um 401 confirmado pelo servidor invalida a interface autenticada.
            const reloaded = page.waitForEvent('load');
            await page.evaluate(() => {
                App.agenda.atualizarPessoasAgendamento(true);
                requests.shift().deferred.reject({ status: 401 });
            });
            await reloaded;
            assert.equal(await page.evaluate(() => typeof window.App), 'undefined');
            await context.close();
        }
        const auth = fs.readFileSync('public/assets/js/auth.js', 'utf8');
        assert.match(auth, /sincronizarAutenticacaoAgenda\(authenticationNeedsProfileCompletion\)/);
        console.log('OK: desktop e celular; sessão recuperada, cadastro incompleto, histórico, seleções preservadas, modal fechado e requisições concorrentes.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });

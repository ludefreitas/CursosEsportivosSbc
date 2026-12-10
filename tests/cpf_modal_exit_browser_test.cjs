const fs = require('fs');
const assert = require('assert');
const { chromium } = require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const page = await browser.newPage();
        const view = fs.readFileSync('app/Views/home/index.php', 'utf8');
        const opening = view.match(/<div id="home-course-cpf-modal"[^\n]+/)[0];
        await page.setContent(opening + '<div class="popup-card"><button data-home-cpf-close="1">Fechar</button><button class="popup-close-icon" data-home-cpf-close="1">X</button><div id="stage"></div><button id="back">Voltar</button></div></div>');
        await page.addStyleTag({ content: '.hidden{display:none}.popup-overlay{position:fixed;inset:0;background:#999}.popup-card{margin:100px;padding:20px;background:white}' });
        await page.addScriptTag({ path: 'tmp/tutorial-realista/jquery.min.js' });
        await page.addScriptTag({ path: 'public/assets/js/core.js' });
        const home = fs.readFileSync('public/assets/js/home.js', 'utf8');
        const handlers = home.slice(home.indexOf("            $(document).on('click', '[data-home-cpf-close"), home.indexOf("            $(document).on('click', '[data-home-course-detail-close"));
        await page.addScriptTag({ content: handlers });
        const steps = home.slice(home.indexOf('            function setCpfStep('), home.indexOf('            function renderCpfStart('));
        await page.addScriptTag({ content: "const cpfFlow={stage:'form'};" + steps + ";window.renderIntroduction=renderCpfIntroduction;window.setTestStep=function(stage){cpfFlow.stage=stage;setCpfStep('', '', '');};" });
        await page.evaluate(() => App.core.iniciarProtecaoFormulariosModal());
        let accept = false;
        let prompts = 0;
        page.on('dialog', async dialog => {
            prompts++;
            assert.equal(dialog.message(), 'Deseja realmente fechar o formulário de inscrição?');
            await (accept ? dialog.accept() : dialog.dismiss());
        });
        // Somente a introdução pode fechar diretamente: clique externo, Fechar e X.
        for (const action of ['outside', 'Fechar', 'X']) {
            await page.evaluate(() => {
                window.renderIntroduction();
                $('#home-course-cpf-modal').removeClass('hidden').attr('aria-hidden', 'false');
            });
            const before = prompts;
            if (action === 'outside') await page.locator('#home-course-cpf-modal').click({ position: { x: 5, y: 5 } });
            else await page.getByRole('button', { name: action, exact: true }).click();
            assert.equal(prompts, before, 'Introdução fecha sem confirmação.');
            assert.equal(await page.locator('#home-course-cpf-modal').getAttribute('aria-hidden'), 'true');
        }
        for (const stage of [ '<form><input name="cpf" value="095.317.708-40"></form>', 'Escolha o local', 'Escolha a turma', '<form><input name="aceite" value="preenchido"></form>']) {
            await page.evaluate(html => {
                window.setTestStep('form');
                $('#stage').html(html);
                $('#home-course-cpf-modal').removeClass('hidden').attr('aria-hidden', 'false');
            }, stage);
            const before = prompts;
            await page.locator('#home-course-cpf-modal').click({ position: { x: 5, y: 5 } });
            assert.equal(prompts, before + 1);
            assert.equal(await page.locator('#home-course-cpf-modal').getAttribute('aria-hidden'), 'false');
            assert.equal(await page.locator('#stage').innerHTML(), stage);
            await page.getByRole('button', { name: 'Fechar', exact: true }).click();
            assert.equal(await page.locator('#home-course-cpf-modal').getAttribute('aria-hidden'), 'false');
            await page.getByRole('button', { name: 'X', exact: true }).click();
            assert.equal(await page.locator('#home-course-cpf-modal').getAttribute('aria-hidden'), 'false');
            const afterClose = prompts;
            await page.getByRole('button', { name: 'Voltar', exact: true }).click();
            assert.equal(prompts, afterClose, 'Voltar não encerra o fluxo.');
            accept = true;
            await page.locator('#home-course-cpf-modal').click({ position: { x: 5, y: 5 } });
            assert.equal(await page.locator('#home-course-cpf-modal').getAttribute('aria-hidden'), 'true');
            accept = false;
        }
        console.log('OK: introdução sem alerta; confirmação nas etapas seguintes, clique fora, X, Fechar, cancelamento preserva dados e Voltar não confirma saída.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });

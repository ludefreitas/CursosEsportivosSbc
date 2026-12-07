const fs = require('fs');
const assert = require('assert');
const { chromium } = require('C:/Users/Aberto/.cache/codex-runtimes/codex-primary-runtime/dependencies/node/node_modules/playwright');

(async () => {
    const browser = await chromium.launch({ executablePath: 'C:/Program Files/Google/Chrome/Application/chrome.exe', headless: true });
    try {
        const page = await browser.newPage();
        const view = fs.readFileSync('app/Views/home/index.php', 'utf8');
        const cases = [
            ['home-all-locations-modal', 'data-home-all-locations-close'],
            ['home-course-modalities-modal', 'data-home-course-modalities-close'],
            ['home-location-modalities-modal', 'data-home-course-flow-close'],
            ['home-modality-locations-modal', 'data-home-course-flow-close'],
            ['home-location-classes-modal', 'data-home-course-flow-close'],
            ['home-course-enrollment-modal', 'data-home-course-detail-close']
        ];
        const html = cases.map(([id, attr]) => {
            const opening = view.split('\n').find(line => line.startsWith('<div id="' + id + '"'));
            assert(opening.includes('data-confirm-modal-exit="1"'));
            return opening + '<div class="popup-card"><button class="popup-close-icon" ' + attr + '="1">X</button><p>Conteúdo preservado</p><button ' + attr + '="1">Fechar</button><button type="button" data-test-continue>Continuar</button></div></div>';
        }).join('');
        await page.setContent('<div id="home-locations-card" data-locations="[]"></div><div id="home-locations-grid"></div>' + html);
        await page.addStyleTag({ content: '.hidden{display:none}.popup-overlay{position:fixed;inset:0;background:#999}.popup-card{margin:100px;padding:20px;background:white}' });
        await page.addScriptTag({ path: 'tmp/tutorial-realista/jquery.min.js' });
        await page.addScriptTag({ path: 'public/assets/js/core.js' });
        await page.addScriptTag({ path: 'public/assets/js/home.js' });
        await page.evaluate(() => {
            App.core.iniciarProtecaoFormulariosModal();
            App.home.iniciarLocaisSugeridos();
            App.home.iniciarNavegacaoDaHome();
            App.home.iniciarFluxoDeCursosPorLocal();
        });
        let accept = false;
        let prompts = 0;
        page.on('dialog', async dialog => {
            prompts++;
            assert.match(dialog.message(), /^Deseja realmente fechar/);
            await (accept ? dialog.accept() : dialog.dismiss());
        });
        for (const [id] of cases) {
            await page.evaluate(id => $('#' + id).removeClass('hidden').attr('aria-hidden', 'false'), id);
            const modal = page.locator('#' + id);
            const before = prompts;
            await modal.locator('[data-test-continue]').click();
            assert.equal(prompts, before, 'Navegar dentro do modal não deve confirmar saída.');
            for (const action of ['outside', 'X', 'Fechar']) {
                if (action === 'outside') await modal.click({ position: { x: 5, y: 5 } });
                else await modal.getByRole('button', { name: action, exact: true }).click();
                assert.equal(await modal.getAttribute('aria-hidden'), 'false', id + ': cancelar mantém a janela aberta.');
                assert(await modal.getByText('Conteúdo preservado', { exact: true }).isVisible());
            }
            assert.equal(prompts, before + 3, id + ': confirmar clique externo, X e Fechar.');
            accept = true;
            await modal.click({ position: { x: 5, y: 5 } });
            assert.equal(await modal.getAttribute('aria-hidden'), 'true', id + ': confirmar fecha a janela.');
            accept = false;
        }
        console.log('OK: seis modais de locais, modalidades, centros esportivos, turmas e inscrição; confirmação, cancelamento e navegação interna.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });

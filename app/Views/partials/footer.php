        </main>
    </div>
    <?php $footerAdminMode = false; require ROOT_PATH . '/app/Views/partials/footer_content.php'; ?>
    <div id="popup-mensagem" class="popup-overlay hidden" aria-hidden="true">
        <div class="popup-card" role="dialog" aria-modal="true" aria-labelledby="popup-titulo">
            <div class="popup-head">
                <h3 id="popup-titulo">Mensagem do sistema</h3>
            </div>
            <div class="popup-body">
                <p id="popup-texto"></p>
            </div>
            <div class="popup-actions">
                <button type="button" class="btn btn-secondary hidden" id="popup-fazer-login">Fazer login</button>
                <button type="button" class="btn btn-primary" id="popup-fechar">Fechar</button>
            </div>
        </div>
    </div>
    <?php
    $sitePopupActions = (array) ($sitePopupAtivo['acoes'] ?? []);
    if ($sitePopupActions === [] && !empty($sitePopupAtivo['rotulo_acao']) && !empty($sitePopupAtivo['url_acao'])) {
        $sitePopupActions[] = ['rotulo' => $sitePopupAtivo['rotulo_acao'], 'url' => $sitePopupAtivo['url_acao']];
    }
    ?>
    <div
        id="popup-site"
        class="popup-overlay popup-site-overlay hidden"
        aria-hidden="true"
        data-open-on-load="<?php echo !empty($sitePopupAtivo) ? '1' : '0'; ?>"
    >
        <div class="popup-card popup-site-card" role="dialog" aria-modal="true" aria-labelledby="popup-site-titulo">
            <button type="button" class="popup-close-icon" data-close-popup="#popup-site" aria-label="Fechar pop-up">&times;</button>
            <div class="popup-site-media<?php echo empty($sitePopupAtivo['imagem_url']) ? ' hidden' : ''; ?>">
                <img
                    id="popup-site-imagem"
                    src="<?php echo !empty($sitePopupAtivo['imagem_url']) ? e((string) $sitePopupAtivo['imagem_url']) : ''; ?>"
                    alt="Imagem do pop-up"
                >
            </div>
            <div class="popup-head popup-site-head<?php echo empty($sitePopupAtivo['titulo']) ? ' hidden' : ''; ?>">
                <h3 id="popup-site-titulo"><?php echo e((string) ($sitePopupAtivo['titulo'] ?? '')); ?></h3>
            </div>
            <div class="popup-body popup-site-body">
                <p id="popup-site-texto-principal" class="<?php echo empty($sitePopupAtivo['texto_principal']) ? 'hidden' : ''; ?>"><?php echo e((string) ($sitePopupAtivo['texto_principal'] ?? '')); ?></p>
                <p id="popup-site-texto-secundario" class="popup-site-secondary <?php echo empty($sitePopupAtivo['texto_secundario']) ? 'hidden' : ''; ?>"><?php echo e((string) ($sitePopupAtivo['texto_secundario'] ?? '')); ?></p>
            </div>
            <div class="popup-actions popup-site-actions<?php echo $sitePopupActions === [] ? ' hidden' : ''; ?>" id="popup-site-actions">
                <?php foreach ($sitePopupActions as $actionIndex => $action) { ?>
                    <a<?php echo $actionIndex === 0 ? ' id="popup-site-acao"' : ''; ?> href="<?php echo e((string) ($action['url'] ?? '#')); ?>" class="btn btn-primary">
                        <?php echo e((string) ($action['rotulo'] ?? 'Abrir')); ?>
                    </a>
                <?php } ?>
            </div>
        </div>
    </div>
    <div id="popup-preview-site" class="popup-overlay popup-site-overlay hidden" aria-hidden="true">
        <div class="popup-card popup-site-card" role="dialog" aria-modal="true" aria-labelledby="popup-preview-titulo">
            <button type="button" class="popup-close-icon" id="popup-preview-site-close" data-close-popup="#popup-preview-site" aria-label="Fechar pré-visualização">&times;</button>
            <div class="popup-site-media hidden" id="popup-preview-media">
                <img id="popup-preview-imagem" src="" alt="Imagem do pop-up">
            </div>
            <div class="popup-head popup-site-head hidden" id="popup-preview-head">
                <h3 id="popup-preview-titulo"></h3>
            </div>
            <div class="popup-body popup-site-body">
                <p id="popup-preview-texto-principal" class="hidden"></p>
                <p id="popup-preview-texto-secundario" class="popup-site-secondary hidden"></p>
            </div>
            <div class="popup-actions popup-site-actions hidden" id="popup-preview-actions">
                <a id="popup-preview-acao" href="#" class="btn btn-primary" target="_blank" rel="noopener noreferrer"></a>
            </div>
            <div class="popup-actions popup-site-footer-actions" id="popup-preview-footer-actions">
                <button type="button" class="btn btn-secondary" id="popup-preview-site-close-footer" data-close-popup="#popup-preview-site">Fechar</button>
            </div>
        </div>
    </div>
    <div id="popup-route-modal" class="popup-overlay hidden" aria-hidden="true">
        <div class="popup-card popup-route-card" role="dialog" aria-modal="true">
            <div class="popup-route-body" id="popup-route-content"></div>
        </div>
    </div>
    <div id="popup-profile-completion-confirm" class="popup-overlay hidden" aria-hidden="true">
        <div class="popup-card popup-profile-completion-card" role="dialog" aria-modal="true" aria-labelledby="popup-profile-completion-title">
            <div class="popup-head">
                <h3 id="popup-profile-completion-title" class="notice-title-with-icon">
                    <span class="notice-warning-icon" aria-hidden="true">!</span>
                    <span>Complete seu cadastro para continuar</span>
                </h3>
            </div>
            <div class="popup-body">
                <p id="popup-profile-completion-texto">
                    Antes de acessar esta área, você precisa completar seu cadastro.
                </p>
            </div>
            <div class="popup-actions">
                <button type="button" class="btn btn-secondary" data-close-popup="#popup-profile-completion-confirm">Agora não</button>
                <button type="button" class="btn btn-primary" id="popup-profile-completion-open">Completar cadastro</button>
            </div>
        </div>
    </div>
    <div id="app-loading-overlay" class="app-loading-overlay hidden" aria-hidden="true">
        <div class="app-loading-card" role="status" aria-live="polite">
            <span class="app-loading-spinner" aria-hidden="true"></span>
            <p id="app-loading-text">Carregando...</p>
        </div>
    </div>
    <div id="external-person-choice-modal" class="popup-overlay hidden" aria-hidden="true">
        <div class="popup-card external-person-choice-card" role="dialog" aria-modal="true" aria-labelledby="external-person-choice-title">
            <button
                type="button"
                class="popup-close-icon"
                id="external-person-choice-close"
                data-external-person-choice-close="1"
                aria-label="Fechar lista de pessoas encontradas"
                title="Fechar"
            >&times;</button>
            <div class="popup-head">
                <div>
                    <h3 id="external-person-choice-title">Encontramos dados em nosso sistema</h3>
                    <p class="muted">Selecione a pessoa correta para preencher o formulário ou continue manualmente.</p>
                </div>
            </div>
            <div class="popup-body">
                <div id="external-person-choice-results" class="external-person-results" aria-live="polite"></div>
            </div>
            <div class="popup-actions">
                <button type="button" class="btn btn-warning" id="external-person-choice-manual">Preencher manualmente</button>
                <button type="button" class="btn btn-secondary" id="external-person-choice-close-footer" data-external-person-choice-close="1">Fechar</button>
            </div>
        </div>
    </div>
    <script>
        window.APP_BASE_URL = <?php echo json_encode(url('/'), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE); ?>;
    </script>
    <script src="<?php echo e(asset_url('js/sus-card.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/core.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/cep-address.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/date-entry.js')); ?>"></script>
    <div class="popup-overlay hidden" id="par-q-modal" aria-hidden="true">
        <div class="popup-card par-q-modal-card" role="dialog" aria-modal="true" aria-labelledby="par-q-modal-title">
            <div class="popup-head">
                <h3 id="par-q-modal-title">Questionário de Prontidão para Atividade Física (PAR-Q)</h3>
                <button type="button" class="popup-close-icon" data-par-q-close aria-label="Fechar">&times;</button>
            </div>
            <div class="popup-body" data-par-q-content></div>
        </div>
    </div>
    <script src="<?php echo e(asset_url('js/par-q.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/auth.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/agenda.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/admin.js')); ?>"></script>
    <?php if (in_array(current_path(), ['/admin','/professor'], true)) { ?><script src="<?php echo e(asset_url('js/person-bookings.js')); ?>"></script><script src="<?php echo e(asset_url('js/person-enrollments.js')); ?>"></script><?php } ?>
    <?php if (current_path()==='/admin') { ?><script src="<?php echo e(asset_url('js/enrollment-removal.js')); ?>"></script><?php } ?>
    <?php if (in_array(current_path(), ['/admin','/professor'], true)) { ?><script src="<?php echo e(asset_url('js/enrollment-movements.js')); ?>"></script><script src="<?php echo e(asset_url('js/class-filter-collapse.js')); ?>"></script><script src="<?php echo e(asset_url('js/class-age-criterion.js')); ?>"></script><script src="<?php echo e(asset_url('js/class-certificate-rules.js')); ?>"></script><script src="<?php echo e(asset_url('js/class-levels.js')); ?>"></script><script src="<?php echo e(asset_url('js/profile-pending.js')); ?>"></script><?php } ?>
    <?php if (in_array(current_path(), ['/admin', '/professor'], true)) { ?><script src="<?php echo e(asset_url('js/chart-themes.js')); ?>"></script><script src="<?php echo e(asset_url('js/course-attendance-charts.js')); ?>"></script><script src="<?php echo e(asset_url('js/admin-charts.js')); ?>"></script><script src="<?php echo e(asset_url('js/agenda-charts.js')); ?>"></script><?php } ?>
    <?php if (in_array(current_path(), ['/professor', '/estagiario'], true)) { ?><script src="<?php echo e(asset_url('js/professor.js')); ?>"></script><?php } ?>
    <script src="<?php echo e(asset_url('js/dashboard.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/history-enrollment-filters.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/modality-evaluation.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/home.js')); ?>"></script>
    <?php if (current_path() === '/') { ?><script src="<?php echo e(asset_url('js/course-interest.js')); ?>"></script><?php } ?>
    <script src="<?php echo e(asset_url('js/app.js')); ?>"></script>
    <script src="<?php echo e(asset_url('js/form-field-help.js')); ?>"></script>
    <?php if (in_array(current_path(), ['/admin', '/professor'], true)) { ?><script src="<?php echo e(asset_url('js/people-charts.js')); ?>"></script><script src="<?php echo e(asset_url('js/indicator-slides.js')); ?>"></script><?php } ?>
    <?php if (current_path() === '/grades-de-horario') { ?><script src="<?php echo e(asset_url('js/schedule-grid.js')); ?>"></script><?php } ?>
<script src="<?php echo e(asset_url('js/pdf-branding.js')); ?>"></script>
<script src="<?php echo e(asset_url('js/admin-responsibility.js')); ?>"></script>
<script src="<?php echo e(asset_url('js/dependent-transfer.js')); ?>"></script>
</body>
</html>

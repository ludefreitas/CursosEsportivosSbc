<section class="content-card">
    <div class="section-head">
        <div>
            <span class="eyebrow">Acompanhamento esportivo</span>
            <h1><?php echo !empty($internView) ? 'Área do estagiário' : e((string) ($professorPageConfig['titulo'] ?? 'Área do professor')); ?></h1>
            <?php if (!empty($professorPageConfig['comunicado'])) { ?><p class="muted"><?php echo nl2br(e((string) $professorPageConfig['comunicado'])); ?></p><?php } ?>
            <?php if (!empty($professorPageConfig['texto_secundario'])) { ?><p class="professor-page-secondary-text"><?php echo nl2br(e((string) $professorPageConfig['texto_secundario'])); ?></p><?php } ?>
            <?php if (!empty($professorPageConfig['imagem_url'])) { ?><div class="professor-page-image"><img src="<?php echo e((string) $professorPageConfig['imagem_url']); ?>" alt="Imagem do quadro Acompanhamento esportivo" loading="lazy"></div><?php } ?>
            <?php if (!empty($professorPageConfig['acoes'])) { ?><div class="hero-actions top-gap"><?php foreach ($professorPageConfig['acoes'] as $action) { ?><a href="<?php echo e((string) $action['url']); ?>" class="<?php echo ($action['tipo'] ?? '') === 'link' ? 'course-season-summary-link' : 'btn btn-secondary'; ?>"<?php echo str_starts_with((string) $action['url'], '/') ? '' : ' target="_blank" rel="noopener noreferrer"'; ?>><?php echo e((string) $action['rotulo']); ?></a><?php } ?></div><?php } ?>
        </div>
    </div>
</section>

<div class="admin-sections-shell">
    <nav class="content-card admin-nav-card" aria-label="Menu da área do <?php echo !empty($internView) ? 'estagiário' : 'professor'; ?>">
        <div class="admin-nav">
            <button type="button" class="admin-nav-button" data-admin-nav-target="agenda">Agenda</button>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="ajuda">Ajuda e tutoriais<span class="admin-nav-subtitle">Professor</span></button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="validar-atestados">Atestados de saúde para validar</button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="validar-condicoes">Condições que precisam de validação</button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="cronograma-turmas">Cronograma turmas</button><?php } ?>
            <?php if (empty($internView)) { ?><a href="<?php echo e(url('/grades-de-horario') . '?origem=professor'); ?>" class="admin-nav-button">Grades de horário</a><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="graficos-agendamento">Gráficos e indicadores <span class="admin-nav-subtitle">Agenda</span></button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="graficos">Gráficos e indicadores <span class="admin-nav-subtitle">Turmas</span></button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="graficos-pessoas">Gráficos e indicadores <span class="admin-nav-subtitle">Pessoas</span></button><?php } ?>
            <button type="button" class="admin-nav-button is-active" data-admin-nav-target="inicio">Início</button>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="inscricoes">Inscrições em cursos</button><?php } ?>
            <button type="button" class="admin-nav-button" data-staff-notifications-open="1">Minhas notificações</button>
            <button type="button" class="admin-nav-button" data-admin-nav-target="minhas-turmas">Minhas turmas</button>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="modalidades">Modalidades</button><?php } ?>
            <button type="button" class="admin-nav-button" data-admin-nav-target="usuarios-pessoas">Pessoas - alunos</button>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="status-turmas">Status turmas</button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="turmas-criterio-etario">Turmas por critério etário</button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="turmas-atestados">Turmas por atestados</button><?php } ?>
            <?php if (empty($internView)) { ?><button type="button" class="admin-nav-button" data-admin-nav-target="turmas-nivel">Turmas por nível</button><?php } ?>
        </div>
    </nav>

    <div
        class="admin-section-host"
        id="admin-section-host"
        data-admin-section-host="1"
        data-admin-section-url="<?php echo e(url('/professor/secao')); ?>"
        data-admin-base-path="/professor"
        data-professor-mode="1"
    >
        <?php
        $sectionName = 'inicio';
        $professorView = true;
        require ROOT_PATH . '/app/Views/admin/partials/section_content.php';
        ?>
    </div>
</div>

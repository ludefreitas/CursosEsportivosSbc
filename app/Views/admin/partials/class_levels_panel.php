<?php
$listedLevelClasses = (array) ($levelClasses ?? []);
$levelSeasons = [];
foreach ($listedLevelClasses as $class) { $levelSeasons[(int) $class['temporada_id']] = (string) $class['temporada_nome']; }
?>
<section class="content-card" data-level-panel data-save-url="<?php echo e(url(!empty($professorView) ? '/professor/turmas/niveis' : '/admin/turmas/niveis')); ?>" data-csrf="<?php echo e((string) ($_SESSION['class_levels_csrf'] ?? '')); ?>">
    <div class="section-head"><div><h2>Turmas por nível</h2></div></div>
    <div class="age-criterion-filters">
        <div class="admin-class-filter-block"><strong>Temporadas</strong><div class="professor-class-filter-buttons" data-level-filter="temporada" role="group" aria-label="Temporadas">
            <?php foreach ($levelSeasons as $id => $name) { ?><button type="button" class="btn btn-secondary admin-class-filter-button" data-level-filter-value="<?php echo (int) $id; ?>" aria-pressed="false"><?php echo e($name); ?></button><?php } ?>
        </div></div>
        <div class="admin-class-filter-block"><strong>Locais</strong><div class="professor-class-filter-buttons" data-level-filter="local" role="group" aria-label="Locais"><span class="muted">Selecione uma temporada.</span></div></div>
        <div class="admin-class-filter-block"><strong>Modalidades do local</strong><div class="professor-class-filter-buttons" data-level-filter="modalidade" role="group" aria-label="Modalidades do local"><span class="muted">Selecione um local.</span></div></div>
        <div class="admin-class-filter-block"><strong>Níveis aceitos</strong><div class="professor-class-filter-buttons" data-level-filter="nivel" role="group" aria-label="Níveis aceitos">
            <button type="button" class="btn btn-secondary admin-class-filter-button is-active" data-level-filter-value="" aria-pressed="true">Todos os níveis</button>
            <button type="button" class="btn btn-secondary admin-class-filter-button" data-level-filter-value="sem_limite" aria-pressed="false">Sem limitação de nível</button>
            <?php foreach (modality_level_labels() as $value => $label) { ?>
                <button type="button" class="btn btn-secondary admin-class-filter-button" data-level-filter-value="<?php echo e($value); ?>" aria-pressed="false"><?php echo e($label); ?></button>
            <?php } ?>
        </div></div>
    </div>
    <p class="muted" data-level-list-status role="status">Selecione a temporada, o local e a modalidade para consultar as turmas.</p>
    <div class="course-class-grid" data-level-class-list>
    <?php foreach ($listedLevelClasses as $class) { $acceptedLevels = normalize_modality_levels($class['niveis_aceitos_json'] ?? null); $criterion = normalize_age_rule_mode((string) ($class['criterio_faixa_etaria'] ?? 'idade_exata')); ?>
        <article class="content-card professor-class-card admin-class-card" hidden data-level-class="<?php echo (int) $class['id']; ?>" data-season="<?php echo (int) $class['temporada_id']; ?>" data-location="<?php echo (int) $class['local_treino_id']; ?>" data-location-name="<?php echo e((string) $class['local_nome']); ?>" data-modality="<?php echo (int) $class['modalidade_id']; ?>" data-modality-name="<?php echo e((string) $class['modalidade_nome']); ?>" data-level-values="<?php echo e((string) json_encode($acceptedLevels)); ?>">
            <span class="eyebrow"><?php echo e((string) $class['temporada_nome']); ?></span>
            <h3><span class="course-class-id">[<?php echo (int) $class['id']; ?>]</span> <?php echo e((string) $class['nome']); ?></h3>
            <div class="professor-class-details"><p class="course-class-summary">
                <strong><?php echo e((string) $class['modalidade_nome']); ?></strong> -
                <?php echo e((string) $class['local_nome']); ?>, <?php echo e((string) ($class['espaco_nome'] ?? '')); ?> -
                <strong><?php echo e((string) ($class['dias_semana_descricao'] ?? 'Dias não informados')); ?><?php if (!empty($class['hora_inicio']) && !empty($class['hora_fim'])) { echo e(', ' . substr($class['hora_inicio'], 0, 5) . ' às ' . substr($class['hora_fim'], 0, 5)); } ?></strong> -
                <span data-level-age-summary><?php if ($criterion === 'ano_nascimento') { ?>Ano de nascimento: <?php } ?><?php echo e((string) ($class['faixa_etaria_descricao'] ?? 'Faixa etária não informada')); ?></span> -
                <strong>Professor: <?php echo e((string) (($class['professor_principal_nome'] ?? '') ?: 'Sem professor principal')); ?></strong> -
                Status: <span class="class-status-badge class-status-<?php echo e((string) ($class['status'] ?? 'planejada')); ?>"><?php echo e((string) ($class['status_label'] ?? $class['status'] ?? 'Planejada')); ?></span> -
                <button type="button" class="course-class-details-link" data-course-class-details='<?php echo e((string) json_encode($class, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>'>Detalhes</button>
            </p></div>
            <p><strong>Níveis aceitos:</strong> <span data-level-summary><?php echo e(describe_modality_levels($acceptedLevels)); ?></span></p>
            <fieldset class="age-criterion-radios"><legend>Alterar níveis aceitos</legend>
                <label><input type="checkbox" value="" data-level-change data-level-unrestricted <?php echo $acceptedLevels === [] ? 'checked' : ''; ?>> Sem limitação de nível</label>
                <?php foreach (modality_level_labels() as $value => $label) { ?>
                    <label><input type="checkbox" value="<?php echo e($value); ?>" data-level-change <?php echo in_array($value, $acceptedLevels, true) ? 'checked' : ''; ?>> <?php echo e($label); ?></label>
                <?php } ?>
            </fieldset>
            <p class="muted">Selecione um ou mais níveis. Sem limitação, a turma aceita pessoas com ou sem certificado. Com níveis marcados, é necessário certificado ativo e correspondente nesta modalidade. A alteração é salva automaticamente.</p>
            <span class="muted" data-level-save-status role="status" aria-live="polite"></span>
        </article>
    <?php } ?>
    </div>
</section>
<div class="popup-overlay hidden" id="course-class-details-modal" aria-hidden="true"><div class="popup-card" role="dialog" aria-modal="true" aria-labelledby="course-class-details-title"><div class="popup-head"><div><h3 id="course-class-details-title">Detalhes da turma</h3><p class="muted" data-course-details-subtitle></p></div><button type="button" class="popup-close-icon" data-course-details-close="1" aria-label="Fechar">&times;</button></div><div class="popup-body"><div class="course-class-details-modal-content" data-course-details-content></div><div class="popup-actions"><button type="button" class="btn btn-secondary" data-course-details-close="1">Fechar</button></div></div></div></div>

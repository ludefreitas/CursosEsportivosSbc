<?php
$certificateClasses = (array) ($certificateRuleClasses ?? []);
$certificateSeasons = [];
foreach ($certificateClasses as $class) { $certificateSeasons[(int) $class['temporada_id']] = (string) $class['temporada_nome']; }
?>
<section class="content-card" data-certificate-panel data-save-url="<?php echo e(url(!empty($professorView) ? '/professor/turmas/atestados' : '/admin/turmas/atestados')); ?>" data-csrf="<?php echo e((string) ($_SESSION['class_certificate_rule_csrf'] ?? '')); ?>">
    <div class="section-head"><div><h2>Turmas por atestados</h2></div></div>
    <div class="age-criterion-filters">
        <div class="admin-class-filter-block"><strong>Temporadas</strong><div class="professor-class-filter-buttons" data-certificate-filter="temporada" role="group" aria-label="Temporadas">
            <?php foreach ($certificateSeasons as $id => $name) { ?><button type="button" class="btn btn-secondary admin-class-filter-button" data-certificate-filter-value="<?php echo (int) $id; ?>" aria-pressed="false"><?php echo e($name); ?></button><?php } ?>
        </div></div>
        <div class="admin-class-filter-block"><strong>Locais</strong><div class="professor-class-filter-buttons" data-certificate-filter="local" role="group" aria-label="Locais"><span class="muted">Selecione uma temporada.</span></div></div>
        <div class="admin-class-filter-block"><strong>Modalidades do local</strong><div class="professor-class-filter-buttons" data-certificate-filter="modalidade" role="group" aria-label="Modalidades do local"><span class="muted">Selecione um local.</span></div></div>
        <div class="admin-class-filter-block"><strong>Exigência de atestados</strong><div class="professor-class-filter-buttons" data-certificate-filter="exigencia" role="group" aria-label="Exigência de atestados">
            <button type="button" class="btn btn-secondary admin-class-filter-button is-active" data-certificate-filter-value="" aria-pressed="true">Todas as regras</button>
            <button type="button" class="btn btn-secondary admin-class-filter-button" data-certificate-filter-value="dois" aria-pressed="false">Exigem dois atestados</button>
            <button type="button" class="btn btn-secondary admin-class-filter-button" data-certificate-filter-value="clinico" aria-pressed="false">Exigem apenas clínico</button>
            <button type="button" class="btn btn-secondary admin-class-filter-button" data-certificate-filter-value="dermatologico" aria-pressed="false">Exigem apenas dermatológico</button>
        </div></div>
    </div>
    <p class="muted" data-certificate-list-status role="status">Selecione a temporada, o local e a modalidade para consultar as turmas.</p>
    <div class="course-class-grid" data-certificate-class-list>
    <?php foreach ($certificateClasses as $class) { $criterion = normalize_age_rule_mode((string) ($class['criterio_faixa_etaria'] ?? 'idade_exata')); ?>
        <article class="content-card professor-class-card admin-class-card" hidden data-certificate-class="<?php echo (int) $class['id']; ?>" data-season="<?php echo (int) $class['temporada_id']; ?>" data-location="<?php echo (int) $class['local_treino_id']; ?>" data-location-name="<?php echo e((string) $class['local_nome']); ?>" data-modality="<?php echo (int) $class['modalidade_id']; ?>" data-modality-name="<?php echo e((string) $class['modalidade_nome']); ?>" data-criterion="<?php echo e($criterion); ?>">
            <span class="eyebrow"><?php echo e((string) $class['temporada_nome']); ?></span>
            <h3><span class="course-class-id">[<?php echo (int) $class['id']; ?>]</span> <?php echo e((string) $class['nome']); ?></h3>
            <div class="professor-class-details"><p class="course-class-summary">
                <strong><?php echo e((string) $class['modalidade_nome']); ?></strong> -
                <?php echo e((string) $class['local_nome']); ?>, <?php echo e((string) ($class['espaco_nome'] ?? '')); ?> -
                <strong><?php echo e((string) ($class['dias_semana_descricao'] ?? 'Dias não informados')); ?><?php if (!empty($class['hora_inicio']) && !empty($class['hora_fim'])) { echo e(', ' . substr($class['hora_inicio'], 0, 5) . ' às ' . substr($class['hora_fim'], 0, 5)); } ?></strong> -
                <span data-certificate-summary><?php if ($criterion === 'ano_nascimento') { ?>Ano de nascimento: <?php } ?><?php echo e((string) ($class['faixa_etaria_descricao'] ?? 'Faixa etária não informada')); ?></span> -
                <strong>Professor: <?php echo e((string) (($class['professor_principal_nome'] ?? '') ?: 'Sem professor principal')); ?></strong> -
                Status: <span class="class-status-badge class-status-<?php echo e((string) ($class['status'] ?? 'planejada')); ?>"><?php echo e((string) ($class['status_label'] ?? $class['status'] ?? 'Planejada')); ?></span> -
                <button type="button" class="course-class-details-link" data-course-class-details='<?php echo e((string) json_encode($class, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); ?>'>Detalhes</button>
            </p></div>
            <?php foreach (['clinico' => 'Clínico', 'dermatologico' => 'Dermatológico'] as $type => $label) {
                $stored = (string) ($class['regra_atestado_' . $type] ?? 'global');
                $effective = \App\Services\HealthCertificateRules::requires($class, $type, 'global') ? 'exigir' : 'dispensar';
            ?>
            <fieldset class="age-criterion-radios" data-certificate-type="<?php echo e($type); ?>" data-rule="<?php echo e($stored); ?>" data-effective="<?php echo e($effective); ?>">
                <legend><?php echo e($label); ?></legend>
                <?php foreach (['exigir'=>'Exigir', 'dispensar'=>'Dispensar'] as $value=>$text) { ?>
                <label><input type="radio" name="atestado_<?php echo e($type); ?>_<?php echo (int) $class['id']; ?>" value="<?php echo e($value); ?>" data-certificate-change <?php echo $effective === $value ? 'checked' : ''; ?>> <?php echo e($text); ?></label>
                <?php } ?>
                <small class="muted" data-certificate-inherited><?php echo $stored === 'global' ? 'Segue a regra global.' : ''; ?></small>
            </fieldset>
            <?php } ?>
            <span class="muted" data-certificate-save-status role="status" aria-live="polite"></span>
        </article>
    <?php } ?>
    </div>
</section>
<div class="popup-overlay hidden" id="course-class-details-modal" aria-hidden="true"><div class="popup-card" role="dialog" aria-modal="true" aria-labelledby="course-class-details-title"><div class="popup-head"><div><h3 id="course-class-details-title">Detalhes da turma</h3><p class="muted" data-course-details-subtitle></p></div><button type="button" class="popup-close-icon" data-course-details-close="1" aria-label="Fechar">&times;</button></div><div class="popup-body"><div class="course-class-details-modal-content" data-course-details-content></div><div class="popup-actions"><button type="button" class="btn btn-secondary" data-course-details-close="1">Fechar</button></div></div></div></div>

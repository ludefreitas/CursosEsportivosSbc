<?php $dependent = $dependent ?? []; ?>
<?php $healthSummary = $dependent['health_certificates_summary'] ?? []; ?>
<tr id="dependente-<?php echo e((string) ($dependent['id'] ?? '0')); ?>" data-dependent-row-id="<?php echo e((string) ($dependent['id'] ?? '0')); ?>">
    <td><?php echo e((string) ($dependent['nome_completo'] ?? '')); ?></td>
    <td><?php echo e(format_cpf((string) ($dependent['cpf'] ?? ''))); ?></td>
    <td><?php echo e(format_birth_date_with_age($dependent['data_nascimento'] ?? null)); ?></td>
    <td>
        <?php $correctionPerson = $dependent; require ROOT_PATH . '/app/Views/dashboard/partials/identity_correction_buttons.php'; ?>
        <button
            type="button"
            class="btn btn-compact dashboard-dependent-data-button"
            data-open-dependent-modal="1"
            data-person-id="<?php echo e((string) ($dependent['id'] ?? '0')); ?>"
        >Clique para visualizar ou editar dados</button>
        <?php if (\App\Services\SusCardService::pending((string)($dependent['numero_cartao_sus'] ?? ''))) { ?><small class="sus-card-pending"><?php echo e(\App\Services\SusCardService::label((string)($dependent['numero_cartao_sus'] ?? ''))); ?></small><?php } ?>
    </td>
    <td>
        <?php $status = $healthSummary['clinico'] ?? ['class' => 'is-nao-enviado', 'icon' => '--', 'label' => 'Não enviado']; ?>
        <div class="dashboard-health-status-item">
            <span class="dashboard-health-status-badge <?php echo e((string) ($status['class'] ?? 'is-nao-enviado')); ?>">
                <span class="dashboard-health-status-icon"><?php echo e((string) ($status['icon'] ?? '--')); ?></span>
                <span><?php echo e((string) ($status['label'] ?? 'Não enviado')); ?></span>
                <?php if (!empty($status['new_under_review'])) { ?><small>Um novo atestado está em análise.</small><?php } ?>
            </span>
            <button
                type="button"
                class="btn btn-secondary btn-compact"
                data-open-health-certificates-modal="1"
                data-person-id="<?php echo e((string) ($dependent['id'] ?? '0')); ?>"
                data-certificate-type="clinico"
                id="documentacao-atestado-<?php echo e((string) ($dependent['id'] ?? '0')); ?>-clinico"
            >Atualizar atestado clínico</button>
        </div>
    </td>
    <td>
        <?php $status = $healthSummary['dermatologico'] ?? ['class' => 'is-nao-enviado', 'icon' => '--', 'label' => 'Não enviado']; ?>
        <div class="dashboard-health-status-item">
            <span class="dashboard-health-status-badge <?php echo e((string) ($status['class'] ?? 'is-nao-enviado')); ?>">
                <span class="dashboard-health-status-icon"><?php echo e((string) ($status['icon'] ?? '--')); ?></span>
                <span><?php echo e((string) ($status['label'] ?? 'Não enviado')); ?></span>
                <?php if (!empty($status['new_under_review'])) { ?><small>Um novo atestado está em análise.</small><?php } ?>
            </span>
            <button
                type="button"
                class="btn btn-secondary btn-compact"
                data-open-health-certificates-modal="1"
                data-person-id="<?php echo e((string) ($dependent['id'] ?? '0')); ?>"
                data-certificate-type="dermatologico"
                id="documentacao-atestado-<?php echo e((string) ($dependent['id'] ?? '0')); ?>-dermatologico"
            >Atualizar atestado dermatológico</button>
        </div>
    </td>
    <td><?php $parQPersonId = (int) $dependent['id']; $parQStaff = false; $parQRecord = isset($parQRecords) ? ($parQRecords[$parQPersonId] ?? null) : (\App\Services\ParQService::summaries([$parQPersonId])[$parQPersonId] ?? null); require ROOT_PATH . '/app/Views/partials/par_q_link.php'; ?></td>
    <td>
        <?php $hasConditionAction = false; ?>
        <div class="chips-wrap">
            <?php if ((int) ($dependent['eh_pcd'] ?? 0) === 1) { ?>
                <?php $hasConditionAction = true; ?>
                <button
                    type="button"
                    class="btn btn-secondary btn-compact"
                    data-open-certificates-modal="1"
                    data-person-id="<?php echo e((string) ($dependent['id'] ?? '0')); ?>"
                    data-condition-slug="pcd"
                    id="documentacao-condicao-<?php echo e((string) ($dependent['id'] ?? '0')); ?>-pcd"
                ><?php echo e(condition_public_label('pcd')); ?> — enviar/atualizar documentação</button>
            <?php } ?>
            <?php if ((int) ($dependent['eh_pvs'] ?? 0) === 1) { ?>
                <?php $hasConditionAction = true; ?>
                <button
                    type="button"
                    class="btn btn-secondary btn-compact"
                    data-open-certificates-modal="1"
                    data-person-id="<?php echo e((string) ($dependent['id'] ?? '0')); ?>"
                    data-condition-slug="pvs"
                    id="documentacao-condicao-<?php echo e((string) ($dependent['id'] ?? '0')); ?>-pvs"
                ><?php echo e(condition_public_label('pvs')); ?> — enviar/atualizar documentação</button>
            <?php } ?>
            <?php if ((int) ($dependent['eh_plm'] ?? 0) === 1) { ?>
                <?php $hasConditionAction = true; ?>
                <button
                    type="button"
                    class="btn btn-secondary btn-compact"
                    data-open-certificates-modal="1"
                    data-person-id="<?php echo e((string) ($dependent['id'] ?? '0')); ?>"
                    data-condition-slug="plm"
                    id="documentacao-condicao-<?php echo e((string) ($dependent['id'] ?? '0')); ?>-plm"
                ><?php echo e(condition_public_label('plm')); ?> — enviar/atualizar documentação</button>
            <?php } ?>
        </div>
        <?php if (!$hasConditionAction) { ?>
            <span class="muted">Não declarado</span>
        <?php } ?>
    </td>
</tr>

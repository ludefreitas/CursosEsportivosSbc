<?php
$healthCertificateValidationRows = $healthCertificateValidationRows ?? [];
?>

<article class="content-card top-gap" id="admin-health-certificate-validation-panel">
    <h2>Atestados de saúde para validar</h2>
    <p class="muted">Esta fila mostra os atestados clínicos e dermatológicos enviados pelos usuários e dependentes que ainda aguardam análise administrativa.</p>

    <form class="stack-form top-gap" data-health-validation-filter data-manual-submit="1">
        <label><span>Buscar por nome, CPF exibido, responsável ou CRM</span><input type="search" name="health_search" placeholder="Digite para filtrar a lista" autocomplete="off"></label>
        <div class="grid-three">
            <label><span>Tipo de atestado</span><select name="health_type"><option value="">Todos os tipos</option><option value="clinico">Clínico</option><option value="dermatologico">Dermatológico</option></select></label>
            <label><span>Status</span><select name="health_status"><option value="">Todos os status</option><option value="pendente">Pendente</option><option value="reprovado">Reprovado</option></select></label>
            <label><span>Documento</span><select name="health_document"><option value="">Todos</option><option value="enviado">Com arquivo anexado</option><option value="ausente">Sem arquivo anexado</option></select></label>
        </div>
        <div class="grid-two">
            <label><span>Solicitação de validação — de</span><input type="date" name="health_from"></label>
            <label><span>Solicitação de validação — até</span><input type="date" name="health_to"></label>
        </div>
        <div><button type="button" class="btn btn-secondary" data-health-validation-clear>Limpar filtros</button></div>
    </form>
    <p class="muted" role="status" aria-live="polite" data-health-validation-count><?php echo count($healthCertificateValidationRows); ?> atestado(s) na lista.</p>

    <?php if ($healthCertificateValidationRows !== []) { ?>
        <div class="admin-inline-links top-gap">
            <label class="checkbox-chip">
                <input type="checkbox" data-validation-notify-all>
                <span>Selecionar todos</span>
            </label>
            <button type="button" class="btn btn-primary" data-validation-notify="atestado" disabled>Notificar selecionados</button>
            <span class="muted" data-validation-notify-count aria-live="polite"></span>
        </div>
    <?php } ?>

    <div class="table-wrap">
        <table class="data-table admin-validation-table">
            <thead>
                <tr>
                    <th scope="col"><span class="sr-only">Seleção</span></th>
                    <th scope="col"><span class="sr-only">Dados do atestado</span></th>
                    <th scope="col">Ações</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($healthCertificateValidationRows === []) { ?>
                    <tr>
                        <td colspan="3" class="muted">Nenhum atestado aguardando validação neste momento.</td>
                    </tr>
                <?php } ?>

                <?php foreach ($healthCertificateValidationRows as $row) { ?>
                    <?php $filterCpf = !empty($professorView) ? format_cpf_professor((string) ($row['cpf'] ?? '')) : format_cpf((string) ($row['cpf'] ?? '')); ?>
                    <tr data-health-validation-row
                        data-health-search="<?php echo e(implode(' ', [(string) ($row['nome_completo'] ?? ''), $filterCpf, preg_replace('/\D+/', '', $filterCpf), (string) ($row['nome_responsavel'] ?? ''), (string) ($row['crm_medico'] ?? '')])); ?>"
                        data-health-type="<?php echo e((string) ($row['tipo_atestado'] ?? '')); ?>"
                        data-health-status="<?php echo e((string) ($row['status_validacao'] ?? 'pendente')); ?>"
                        data-health-document="<?php echo !empty($row['caminho_arquivo']) ? 'enviado' : 'ausente'; ?>"
                        data-health-date="<?php echo e(substr((string) ($row['solicitado_em'] ?? ''), 0, 10)); ?>">
                        <td class="responsive-table-full-cell" data-responsive-full-cell>
                            <label class="checkbox-chip"><span>Selecionar</span><input type="checkbox" data-validation-notify-row value="<?php echo e((string) $row['id']); ?>"
                                data-validation-notify-label="<?php echo e($row['nome_completo'] . ' · ' . $row['tipo_label']); ?>"
                                aria-label="<?php echo e('Selecionar ' . $row['nome_completo'] . ' — ' . $row['tipo_label']); ?>"></label>
                        </td>
                        <td class="responsive-table-full-cell" data-responsive-full-cell>
                            <div class="admin-validation-details">
                                <span>Nome: <strong><?php echo e((string) ($row['nome_completo'] ?? '')); ?></strong></span>
                                <span><?php $validationNotificationType = 'atestado'; require __DIR__ . '/validation_notifications_link.php'; ?></span>
                                <strong><?php echo e(!empty($professorView) ? format_cpf_professor((string) ($row['cpf'] ?? '')) : format_cpf((string) ($row['cpf'] ?? ''))); ?></strong>
                                <span>Responsável: <strong><?php echo e((string) (($row['nome_responsavel'] ?? '') !== '' ? $row['nome_responsavel'] : '-')); ?></strong></span>
                                <span>Tipo: <strong><?php echo e((string) ($row['tipo_label'] ?? 'Atestado')); ?></strong></span>
                                <span>Emissão declarada: <strong><?php echo e(!empty($row['data_emissao']) ? date('d/m/Y', strtotime((string) $row['data_emissao'])) : '-'); ?></strong></span>
                                <?php if (!empty($row['caminho_arquivo']) && !empty($row['documento_enviado_em'])) { ?>
                                    <span>Documento enviado em: <strong><?php echo e(date('d/m/Y', strtotime($row['documento_enviado_em']))); ?></strong></span>
                                <?php } ?>
                                <span>Solicitação de validação: <strong><?php echo !empty($row['solicitado_em'])
                                    ? e(date('d/m/Y', strtotime($row['solicitado_em'])))
                                    : 'Data não registrada'; ?></strong></span>
                                <span>CRM: <strong><?php echo e((string) (($row['crm_medico'] ?? '') !== '' ? $row['crm_medico'] : '-')); ?></strong></span>
                                <span>Atendimento: <strong><?php echo e((string) ($row['local_atendimento_label'] ?? '-')); ?></strong></span>
                                <span>Status: <strong><?php echo e(ucfirst((string) ($row['status_validacao'] ?? 'pendente'))); ?></strong></span>
                                <span>Pendência: <strong><?php echo e((string) ($row['pendencia_validacao'] ?? '')); ?></strong></span>
                            </div>
                        </td>
                        <td>
                            <div class="admin-validation-actions">
                                <button
                                    type="button"
                                    class="link-button"
                                    data-open-health-certificate-validation="1"
                                    data-person-id="<?php echo e((string) ($row['pessoa_id'] ?? '0')); ?>"
                                    data-certificate-type="<?php echo e((string) ($row['tipo_atestado'] ?? '')); ?>"
                                >Validar atestado</button>
                                <button type="button" class="link-button" data-notification-send="atestado" data-person-id="<?php echo e((string) ($row['pessoa_id'] ?? '0')); ?>" data-certificate-type="<?php echo e((string) ($row['tipo_atestado'] ?? '')); ?>">Notificar responsável</button>
                            </div>
                        </td>
                    </tr>
                <?php } ?>
                <tr class="hidden" data-health-validation-empty><td colspan="3" class="muted">Nenhum atestado encontrado para os filtros selecionados.</td></tr>
            </tbody>
        </table>
    </div>
</article>

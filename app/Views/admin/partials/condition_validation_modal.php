<?php
$person = $person ?? [];
$condition = $condition ?? [];
$certificate = $certificate ?? null;
$documents = $documents ?? [];
$pendingReason = $pending_reason ?? null;
$currentStatus = (string) ($certificate['status'] ?? 'pendente');
$currentValidationNote = (string) ($certificate['observacao_validacao'] ?? '');
$currentIssueDate = (string) ($certificate['data_emissao'] ?? '');
$currentValidityTerm = (string) ($certificate['prazo_validade_meses'] ?? '');
if ($currentValidityTerm === '' && in_array($currentStatus, ['validado', 'validado_parcial'], true) && empty($certificate['validade_certificado'])) {
    $currentValidityTerm = 'indeterminado';
}
$currentValidatedCid = (string) ($certificate['codigo_cid_validado'] ?? '');
$currentValidatedDisease = (string) ($certificate['doenca_validada'] ?? '');
$disabilityTypeOptions = $disability_type_options ?? [];
$selectedDisabilityTypes = $certificate['tipos_deficiencia_pcd_lista'] ?? [];
$selectedDisabilityLabels = [];

foreach ($selectedDisabilityTypes as $selectedType) {
    if (isset($disabilityTypeOptions[$selectedType])) {
        $selectedDisabilityLabels[] = (string) $disabilityTypeOptions[$selectedType];
    }
}
?>
<div class="popup-head admin-popup-head">
    <div>
        <h3 id="admin-condition-validation-title"><?php echo !empty($internView) ? 'Consultar condição especial' : 'Validar condição especial'; ?></h3>
        <p class="muted">Analise a documentação de <?php echo e((string) ($person['nome_completo'] ?? '')); ?> sem sair desta página.</p>
    </div>
    <button type="button" class="popup-close-icon" id="admin-condition-validation-close" aria-label="Fechar validação">&times;</button>
</div>

<div class="popup-body admin-popup-body admin-condition-validation-body">
    <div class="popup-meta-list">
        <p><strong>Nome:</strong> <?php echo e((string) ($person['nome_completo'] ?? '-')); ?></p>
        <p><strong>CPF:</strong> <?php echo e(!empty($professorView) ? format_cpf_professor((string) ($person['cpf'] ?? '')) : format_cpf((string) ($person['cpf'] ?? ''))); ?></p>
        <p><strong>Responsável:</strong> <?php echo e((string) (($person['nome_responsavel'] ?? '') !== '' ? $person['nome_responsavel'] : '-')); ?></p>
        <p><strong>Condição:</strong> <?php echo e((string) ($condition['label'] ?? '-')); ?><?php if ((string) ($condition['slug'] ?? '') === 'pvs') { ?> · <strong>NIS:</strong> <?php echo e(trim((string) ($person['numero_nis'] ?? '')) !== '' ? (string) $person['numero_nis'] : 'Não informado'); ?><?php } ?></p>
        <?php $analysisCertificate = $certificate ?? []; require __DIR__ . '/validation_analysis_summary.php'; ?>
        <p><strong>Resultado atual:</strong> <?php echo e(['pendente' => 'Pendente', 'validado' => 'Validado', 'validado_parcial' => 'Validado parcialmente', 'reprovado' => 'Reprovado'][$certificate['status'] ?? 'pendente'] ?? 'Não informado'); ?></p>
        <p><strong>Última atualização da condição:</strong>
            <?php if (!empty($certificate['ultima_atualizacao_pessoa_id'])) { ?>
                <?php echo e((string) ($certificate['ultima_atualizacao_pessoa_nome'] ?? 'Pessoa não identificada')); ?>
                [ <?php echo e((string) $certificate['ultima_atualizacao_pessoa_id']); ?> ]
                <?php $conditionUpdatedAt = $certificate['validado_em'] ?? $certificate['updated_at'] ?? null; ?>
                <?php if (!empty($conditionUpdatedAt)) { ?>
                    — atualizada em <?php echo e(date('d/m/Y H:i', strtotime((string) $conditionUpdatedAt))); ?>
                <?php } ?>
            <?php } else { ?>
                Ainda não registrada
            <?php } ?>
        </p>
        <p><strong>Resumo informado pela pessoa:</strong> <?php echo e((string) ($certificate['descricao_resumida'] ?? '-')); ?></p>
        <?php if (in_array((string) ($condition['slug'] ?? ''), ['pcd', 'plm'], true)) { ?>
            <p><strong>CID declarado:</strong> <?php echo e((string) ($certificate['codigo_cid_declarado'] ?? '-')); ?></p>
            <p><strong>Doença declarada:</strong> <?php echo e((string) ($certificate['doenca_declarada'] ?? '-')); ?></p>
        <?php } ?>
        <?php if ((string) ($condition['slug'] ?? '') === 'pcd') { ?>
            <p><strong>Deficiencias declaradas:</strong> <?php echo e($selectedDisabilityLabels !== [] ? implode(', ', $selectedDisabilityLabels) : '-'); ?></p>
        <?php } ?>
        <p><strong>Observações informadas pela pessoa:</strong> <?php echo e((string) ($certificate['observacoes'] ?? '-')); ?></p>
        <p><strong>Data de emissão:</strong> <?php echo e(!empty($certificate['data_emissao']) ? date('d/m/Y', strtotime((string) $certificate['data_emissao'])) : '-'); ?></p>
        <p><strong>Pendencia atual:</strong> <?php echo e((string) ($pendingReason ?? 'Nenhuma')); ?></p>
    </div>

    <div class="admin-condition-validation-documents">
        <strong>Documentos enviados</strong>
        <?php if ($documents === []) { ?>
            <p class="muted">Nenhum PDF foi enviado para esta condição ainda.</p>
        <?php } else { ?>
            <div class="admin-document-links">
                <?php foreach ($documents as $document) { ?>
                    <a
                        href="<?php echo e(url((!empty($professorView) ? '/professor/certificados/arquivo' : '/admin/certificados/arquivo') . '?document_id=' . (int) ($document['id'] ?? 0))); ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    ><span class="dashboard-certificate-file-icon" aria-hidden="true">PDF</span><?php echo e((string) ($document['nome_original'] ?? 'documento.pdf')); ?></a>
                <?php } ?>
            </div>
        <?php } ?>
    </div>

    <p class="muted">Ao salvar, o documento será marcado como analisado, inclusive se o resultado continuar pendente. Um novo envio volta para aguardando análise.</p>
    <form method="POST" action="<?php echo e(url(!empty($professorView) ? '/professor/certificados/validacao/salvar' : '/admin/certificados/validacao/salvar')); ?>" class="stack-form" id="admin-condition-validation-form" data-manual-submit="1">
        <?php if (!empty($internView)) { ?><fieldset disabled><?php } ?>
        <input type="hidden" name="person_id" value="<?php echo e((string) ($person['id'] ?? '0')); ?>">
        <input type="hidden" name="condition_slug" value="<?php echo e((string) ($condition['slug'] ?? '')); ?>">

        <div class="grid-two">
            <label>
                <span>Resultado da validação <button type="button" class="field-help-button" aria-label="Ajuda sobre status do certificado" data-field-help-message="Selecione Validado quando toda a documentação comprovar a condição. Use Validado parcial quando houver alguma limitação ou pendência descrita na observação. Use Reprovado quando os documentos não comprovarem a condição.">?</button></span>
                <select name="status" id="admin-condition-validation-status" <?php echo $documents === [] ? 'disabled' : ''; ?> required>
                    <option value="pendente" <?php echo $currentStatus === 'pendente' ? 'selected' : ''; ?>>Pendente</option>
                    <option value="reprovado" <?php echo $currentStatus === 'reprovado' ? 'selected' : ''; ?>>Reprovado</option>
                    <option value="validado" <?php echo $currentStatus === 'validado' ? 'selected' : ''; ?>>Validado</option>
                    <option value="validado_parcial" <?php echo $currentStatus === 'validado_parcial' ? 'selected' : ''; ?>>Validado parcial</option>
                </select>
            </label>
            <label>
                <span>Data de emissão do documento <button type="button" class="field-help-button" aria-label="Ajuda sobre data de emissão do documento" data-field-help-message="Informe a data que consta no documento analisado. O sistema calculará a validade a partir desta data e do prazo selecionado.">?</button></span>
                <input type="date" name="data_emissao" id="admin-condition-validation-issue-date" value="<?php echo e($currentIssueDate); ?>" <?php echo $documents === [] ? 'disabled' : ''; ?>>
                <small class="muted">Obrigatória para certificado validado ou validado parcialmente.</small>
            </label>
            <label>
                <span>Prazo de validade <button type="button" class="field-help-button" aria-label="Ajuda sobre prazo de validade" data-field-help-message="Escolha por quanto tempo o documento será aceito a partir da data de emissão. No prazo indeterminado, a condição permanece vigente até que seja alterada ou reavaliada.">?</button></span>
                <select name="prazo_validade_meses" id="admin-condition-validation-validity-term" <?php echo $documents === [] ? 'disabled' : ''; ?>>
                    <option value="">Selecione o prazo</option>
                    <?php foreach ([6, 12, 18, 24, 36] as $months) { ?><option value="<?php echo $months; ?>" <?php echo $currentValidityTerm === (string) $months ? 'selected' : ''; ?>><?php echo str_pad((string) $months, 2, '0', STR_PAD_LEFT); ?> meses</option><?php } ?>
                    <option value="indeterminado" <?php echo $currentValidityTerm === 'indeterminado' ? 'selected' : ''; ?>>Prazo indeterminado</option>
                </select>
                <small class="muted">Obrigatório para certificado validado ou validado parcialmente.</small>
                <small class="muted" data-condition-validity-preview>Selecione a data de emissão e o prazo para conferir a validade calculada.</small>
            </label>
        </div>

        <?php if (in_array((string) ($condition['slug'] ?? ''), ['pcd', 'plm'], true)) { ?>
            <label>
                <span>CID validado</span>
                <input type="text" name="codigo_cid_validado" id="admin-condition-validation-cid" data-cid-code="1" maxlength="5" placeholder="A00.0" value="<?php echo e($currentValidatedCid); ?>" <?php echo $documents === [] ? 'disabled' : ''; ?>>
                <small class="muted">Para <?php echo e(condition_public_label('pcd')); ?> e <?php echo e(condition_public_label('plm')); ?>, informe o CID validado no formato A00.0 quando o status for validado ou validado parcial.</small>
            </label>
            <label>
                <span>Doença validada</span>
                <input type="text" name="doenca_validada" value="<?php echo e($currentValidatedDisease); ?>" <?php echo $documents === [] ? 'disabled' : ''; ?>>
            </label>
        <?php } ?>

        <label>
            <span>Observação da validação / reprovação</span>
            <textarea name="observacao_validacao" id="admin-condition-validation-note" rows="4" placeholder="Explique a decisão e, se houver, o que falta para validar." <?php echo $documents === [] ? 'disabled' : ''; ?>><?php echo e($currentValidationNote); ?></textarea>
            <small class="muted">Ao manter pendente, reprovar ou validar parcialmente, explique o que falta ou o motivo da decisão.</small>
        </label>

        <?php if ($documents === []) { ?>
            <p class="muted">Enquanto não houver PDF enviado para esta condição, não há como concluir a validação administrativa.</p>
        <?php } ?>

        <?php if (!empty($internView)) { ?></fieldset><?php } ?>
        <div class="popup-builder-actions">
            <button type="button" class="btn btn-secondary" id="admin-condition-validation-cancel">Fechar/Cancelar</button>
            <?php if (empty($internView)) { ?><button type="submit" class="btn btn-primary" <?php echo $documents === [] ? 'disabled' : ''; ?>>Salvar análise</button><?php } ?>
        </div>
    </form>
</div>

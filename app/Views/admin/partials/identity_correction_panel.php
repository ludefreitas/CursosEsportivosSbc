<?php
use App\Services\IdentityCorrectionService;

$correctionToken = IdentityCorrectionService::token();
?>
<article class="content-card top-gap" id="admin-identity-corrections"
    data-correction-token="<?php echo e($correctionToken); ?>"
    data-correction-review-url="<?php echo e(url('/admin/correcao-de-dados/analisar')); ?>">
    <h2>Solicitações de correção de dados</h2>
    <p class="muted">Confira o documento oficial e o dado solicitado antes de editar o cadastro.</p>
    <form class="stack-form top-gap" data-identity-correction-filter data-manual-submit="1">
        <div class="grid-two">
            <fieldset class="identity-correction-filter-group">
                <legend>Status</legend>
                <?php foreach (IdentityCorrectionService::STATUSES as $status => $statusLabel) { ?>
                    <label class="checkbox-chip"><input type="checkbox" name="correction_status" value="<?php echo e($status); ?>"><span><?php echo e($statusLabel); ?></span></label>
                <?php } ?>
            </fieldset>
            <fieldset class="identity-correction-filter-group">
                <legend>Tipo de correção</legend>
                <?php foreach (IdentityCorrectionService::FIELDS as $field => $fieldLabel) { ?>
                    <label class="checkbox-chip"><input type="checkbox" name="correction_type" value="<?php echo e($field); ?>"><span><?php echo e(ucfirst($fieldLabel)); ?></span></label>
                <?php } ?>
            </fieldset>
        </div>
        <p class="muted">Selecione uma ou mais opções por grupo. Sem seleção, todas as opções do grupo são consideradas.</p>
        <div><button type="button" class="btn btn-secondary" data-identity-correction-clear>Limpar filtros</button></div>
    </form>
    <p class="muted" role="status" aria-live="polite" data-identity-correction-count><?php echo count($identityCorrections); ?> solicitação(ões) na lista.</p>
    <div class="table-wrap">
        <table class="data-table admin-validation-table">
            <thead><tr><th scope="col"><span class="sr-only">Solicitação</span></th><th scope="col">Ações</th></tr></thead>
            <tbody>
                <?php if ($identityCorrections === []) { ?>
                    <tr><td colspan="2">Nenhuma solicitação de correção registrada.</td></tr>
                <?php } ?>
                <?php foreach ($identityCorrections as $correction) {
                    $id = (int) $correction['id'];
                    $personId = (int) $correction['pessoa_id'];
                    $waitingForDocument = $correction['status'] === 'aguardando_documento';
                    $label = IdentityCorrectionService::FIELDS[$correction['campo']];
                    $value = $correction['campo'] === 'cpf'
                        ? format_cpf($correction['valor_solicitado'])
                        : date('d/m/Y', strtotime($correction['valor_solicitado']));
                    ?>
                    <tr data-identity-correction-row="<?php echo $id; ?>" data-correction-revision="<?php echo (int) $correction['revisao']; ?>"
                        data-correction-status="<?php echo e($correction['status']); ?>" data-correction-type="<?php echo e($correction['campo']); ?>">
                        <td class="responsive-table-full-cell" data-responsive-full-cell>
                            <div class="admin-validation-details">
                                <span>Pessoa: <strong data-correction-person><?php echo e($correction['nome_completo']); ?></strong>
                                    <button type="button" class="link-button" data-validation-notifications data-validation-notification-type="correcao"
                                        data-person-id="<?php echo $personId; ?>" data-validation-person-name="<?php echo e($correction['nome_completo']); ?>"
                                        title="Notificações de cadastro desta pessoa" disabled>Carregando notificações…</button></span>
                                <span>Solicitante: <strong><?php echo e($correction['solicitante']); ?></strong></span>
                                <span>Dado solicitado: <strong><?php echo e($label); ?></strong></span>
                                <span>Valor informado: <strong><?php echo e($value); ?></strong></span>
                                <span>Pedido em: <strong><?php echo e(date('d/m/Y H:i', strtotime($correction['criado_em']))); ?></strong></span>
                                <span>Andamento: <strong data-identity-correction-status><?php echo e(IdentityCorrectionService::STATUSES[$correction['status']]); ?></strong></span>
                                <?php if (!empty($correction['motivo_encerramento'])) { ?><span>Motivo: <strong><?php echo e($correction['motivo_encerramento']); ?></strong></span><?php } ?>
                                <?php $priorCount = (int) $correction['pedidos_anteriores']; ?>
                                <span>Histórico: <strong><?php echo e(match ($priorCount) {
                                    0 => 'Primeiro pedido para este dado',
                                    1 => '1 pedido anterior para este dado',
                                    default => $priorCount . ' pedidos anteriores para este dado',
                                }); ?></strong></span>
                            </div>
                        </td>
                        <td>
                            <div class="admin-validation-actions">
                                <a href="<?php echo e(url('/admin/correcao-de-dados/documento') . '?id=' . $id); ?>" target="_blank" rel="noopener noreferrer">Ver documento</a>
                                <button type="button" class="link-button" data-notification-send="pessoa" data-person-id="<?php echo $personId; ?>">Notificar responsável</button>
                                <?php if (!in_array($correction['status'], ['concluido', 'nao_realizada'], true)) { ?>
                                    <button type="button" class="link-button" data-person-edit="1" data-person-id="<?php echo $personId; ?>"
                                        data-correction-id="<?php echo $id; ?>" data-correction-label="<?php echo e($label); ?>"
                                        data-correction-value="<?php echo e($value); ?>"
                                        data-correction-resume="<?php echo $waitingForDocument ? '1' : '0'; ?>"><?php echo $waitingForDocument ? 'Retomar correção' : 'Corrigir dados'; ?></button>
                                    <button type="button" class="link-button" data-correction-decline>Encerrar sem correção</button>
                                    <button type="button" class="link-button<?php echo $waitingForDocument ? ' hidden' : ''; ?>" data-correction-request-document>Solicitar novo documento</button>
                                <?php } ?>
                            </div>
                        </td>
                    </tr>
                <?php } ?>
                <tr class="hidden" data-identity-correction-empty><td colspan="2" class="muted">Nenhuma solicitação encontrada para os filtros selecionados.</td></tr>
            </tbody>
        </table>
    </div>
</article>
<div class="popup-overlay hidden" id="admin-identity-document-request" aria-hidden="true">
    <div class="popup-card" role="dialog" aria-modal="true" aria-labelledby="admin-identity-document-request-title">
        <div class="popup-head"><h3 id="admin-identity-document-request-title">Solicitar novo documento</h3></div>
        <form class="popup-body stack-form" data-manual-submit="1">
            <p data-correction-document-context></p>
            <label>Motivo a enviar ao solicitante
                <select name="motivo" required>
                    <option value="">Selecione uma mensagem</option>
                    <?php foreach (IdentityCorrectionService::DOCUMENT_REASONS as $reason => [$label, $message]) { ?>
                        <option value="<?php echo e($reason); ?>" data-correction-document-message="<?php echo e($message); ?>"><?php echo e($label); ?></option>
                    <?php } ?>
                </select>
            </label>
            <p class="alert-inline hidden" data-correction-document-preview aria-live="polite"></p>
            <div class="popup-actions">
                <button type="button" class="btn btn-secondary" data-correction-document-cancel>Cancelar</button>
                <button type="submit" class="btn btn-primary">Enviar solicitação</button>
            </div>
        </form>
    </div>
</div>
<div class="popup-overlay hidden" id="admin-identity-correction-confirm" aria-hidden="true">
    <div class="popup-card" role="dialog" aria-modal="true" aria-labelledby="admin-identity-confirm-title">
        <div class="popup-head"><h3 id="admin-identity-confirm-title">Avisar o responsável?</h3></div>
        <div class="popup-body">
            <p data-correction-confirm-question>Você deseja notificar o responsável de que a correção foi concluída?</p>
            <div class="hidden" data-correction-preview>
                <p><strong>Assunto: Correção de cadastro concluída</strong></p>
                <p data-correction-preview-text></p>
            </div>
            <div class="popup-actions">
                <button type="button" class="btn btn-secondary" data-correction-confirm="cancel">Cancelar</button>
                <button type="button" class="btn btn-secondary" data-correction-confirm="no">Não enviar</button>
                <button type="button" class="btn btn-primary" data-correction-confirm="yes">Sim, enviar</button>
                <button type="button" class="btn btn-primary hidden" data-correction-confirm="confirm">Confirmar</button>
            </div>
        </div>
    </div>
</div>

<div class="popup-overlay hidden" id="admin-identity-correction-decline" aria-hidden="true">
    <div class="popup-card" role="dialog" aria-modal="true" aria-labelledby="admin-identity-decline-title">
        <div class="popup-head"><h3 id="admin-identity-decline-title">Encerrar sem correção</h3></div>
        <form class="popup-body stack-form" data-manual-submit="1">
            <p>Os dados do cadastro não serão alterados. O solicitante receberá uma notificação sobre o encerramento.</p>
            <p>Se a conta estiver inativa ou não possuir mais vínculo com a pessoa do pedido, essa situação será informada automaticamente. A conta inativa poderá consultar o aviso quando recuperar o acesso.</p>
            <label><span>Motivo ou observação para o solicitante</span><textarea name="motivo" rows="4" maxlength="1500" placeholder="Obrigatório para outros motivos. Evite informar dados pessoais de alguém que não esteja mais vinculado ao solicitante."></textarea></label>
            <div class="popup-actions"><button type="button" class="btn btn-secondary" data-correction-decline-cancel>Voltar</button><button type="submit" class="btn btn-primary">Encerrar e notificar</button></div>
        </form>
    </div>
</div>

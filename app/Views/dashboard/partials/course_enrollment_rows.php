<?php
$courseEnrollments = $courseEnrollmentHistory['enrollments'];
$enrollmentBookingFilters = array_filter([
    'ano_agendamentos' => (int) ($_GET['ano_agendamentos'] ?? 0),
    'mes_agendamentos' => (int) ($_GET['mes_agendamentos'] ?? 0),
]);
?>
<div id="dashboard-course-enrollments-panel" data-selected-enrollment-season="<?php echo (int) $courseEnrollmentHistory['season']; ?>">
<section class="content-card" id="minhas-inscricoes-cursos">
    <h2>Minhas inscrições em cursos</h2>
    <?php if ($courseEnrollmentHistory['seasons'] !== []) { ?>
        <nav class="chips-wrap dashboard-history-filters" data-enrollment-season-filter aria-label="Temporadas das inscrições">
            <?php foreach ($courseEnrollmentHistory['seasons'] as $seasonId => $seasonName) { ?>
                <?php $seasonUrl = url('/dashboard') . '?' . http_build_query($enrollmentBookingFilters + ['temporada_inscricoes' => $seasonId]) . '#minhas-inscricoes-cursos'; ?>
                <a class="chip" href="<?php echo e($seasonUrl); ?>" <?php if ($seasonId === $courseEnrollmentHistory['season']) { ?>aria-current="page"<?php } ?>><?php echo e($seasonName); ?></a>
            <?php } ?>
        </nav>
    <?php } ?>
    <?php if ($courseEnrollments === []) { ?>
        <p class="muted" role="status"><?php echo $courseEnrollmentHistory['seasons'] !== [] && empty($courseEnrollmentHistory['season']) ? 'Selecione uma temporada para consultar as inscrições.' : 'Nenhuma inscrição encontrada.'; ?></p>
    <?php } else { ?>
        <ul class="compact-history-list" aria-label="Inscrições">
            <?php foreach ($courseEnrollments as $enrollment) { ?>
                <?php
                $enrollmentDetails = [
                    'id' => (int) ($enrollment['id'] ?? 0),
                    'ordem' => (string) ($enrollment['numero_ordem'] ?? '-'),
                    'pessoa' => (string) ($enrollment['nome_completo'] ?? ''),
                    'nascimento' => format_birth_date_with_age($enrollment['data_nascimento'] ?? null),
                    'turma' => ((int) ($enrollment['turma_id'] ?? 0) > 0 ? '[' . (int) $enrollment['turma_id'] . '] ' : '') . (string) ($enrollment['turma_nome'] ?? ''),
                    'informacao_turma' => (string) ($enrollment['turma_observacao'] ?? ''),
                    'modalidade' => (string) ($enrollment['modalidade_nome'] ?? ''),
                    'temporada' => (string) ($enrollment['temporada_nome'] ?? ''),
                    'status' => (string) ($enrollment['status_label'] ?? ''),
                    'local' => (string) ($enrollment['local_nome'] ?? ''),
                    'espaco' => (string) ($enrollment['espaco_nome'] ?? ''),
                    'dias' => (string) ($enrollment['dias_semana_descricao'] ?? ''),
                    'horario' => substr((string) ($enrollment['hora_inicio'] ?? ''), 0, 5) . ' às ' . substr((string) ($enrollment['hora_fim'] ?? ''), 0, 5),
                    'tipo_inscricao' => (string) ($enrollment['tipo_inscricao_label'] ?? 'Não identificado'),
                    'inscrita_em' => !empty($enrollment['created_at']) ? date('d/m/Y H:i', strtotime((string) $enrollment['created_at'])) : '-',
                    'publico_alvo' => strtoupper((string) ($enrollment['publico_alvo'] ?? 'geral')),
                    'excecao_condicao' => !empty($enrollment['excecao_condicao']) ? condition_public_label((string) $enrollment['excecao_condicao']) : '',
                    'posicao_lista' => (string) ($enrollment['posicao_lista_espera'] ?? ''),
                    'motivo' => (string) ($enrollment['motivo_status'] ?? ''),
                    'temporada_encerrada' => !empty($enrollment['temporada_encerrada']),
                    'proximas_acoes' => (array) ($enrollment['proximas_acoes'] ?? []),
                ];
                $enrollmentDetailsJson = htmlspecialchars((string) json_encode($enrollmentDetails, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8');
                ?>
                <?php $canCancel = !in_array((string) ($enrollment['status'] ?? ''), ['cancelada', 'excluida', 'excluida_por_falta', 'desistente', 'suspensa'], true) && in_array((string) ($enrollment['status'] ?? ''), ['aguardando_matricula', 'lista_espera', 'matriculada'], true) && empty($enrollment['temporada_encerrada']); ?>
                <li data-dashboard-enrollment-id="<?php echo (int)$enrollment['id']; ?>">
                    <span><?php echo e(implode(' - ', [
                        (string)($enrollment['numero_ordem']??'-'), (string)$enrollment['nome_completo'],
                        (string)$enrollment['turma_nome'], (string)$enrollment['modalidade_nome'],
                        (string)$enrollment['temporada_nome'], (string)$enrollment['local_nome'], (string)$enrollment['status_label']
                    ])); ?></span>
                    <span aria-hidden="true"> - </span><button type="button" class="link-button dashboard-course-enrollment-details-open" data-details="<?php echo $enrollmentDetailsJson; ?>">Ver detalhes</button>
                    <span aria-hidden="true"> - </span><span class="compact-history-actions"><a class="btn enrollment-declaration-button" data-declaration-has-frequency="<?php echo !empty($enrollment['possui_frequencia']) ? '1' : '0'; ?>" href="<?php echo e(url('/cursos/declaracao/emitir') . '?inscricao_id=' . (int) $enrollment['id']); ?>" target="_blank" rel="noopener">Declaração</a><?php if ($canCancel) { ?><form method="POST" action="<?php echo e(url('/cursos/inscricoes/cancelar')); ?>" data-dashboard-enrollment-cancel="1" data-manual-submit="1" data-person-name="<?php echo e((string) $enrollment['nome_completo']); ?>" data-class-name="<?php echo e((string) $enrollment['turma_nome']); ?>"><input type="hidden" name="inscricao_id" value="<?php echo e((string) $enrollment['id']); ?>"><button type="submit" class="btn btn-secondary">Cancelar</button></form><?php } ?><?php if (!empty($professorEnrollmentDeletionEnabled)) { ?><form method="POST" action="<?php echo e(url('/cursos/inscricoes/excluir-definitivamente')); ?>" data-dashboard-enrollment-delete="1" data-manual-submit="1" data-person-name="<?php echo e((string) $enrollment['nome_completo']); ?>" data-class-name="<?php echo e((string) $enrollment['turma_nome']); ?>"><input type="hidden" name="inscricao_id" value="<?php echo e((string) $enrollment['id']); ?>"><button type="submit" class="btn btn-danger">Excluir definitivamente</button></form><?php } ?></span>
                </li>
            <?php } ?>
        </ul>
    <?php } ?>
</section>

<div id="dashboard-course-enrollment-details-modal" class="popup-overlay hidden" aria-hidden="true">
    <div class="popup-card course-enrollment-info-card" role="dialog" aria-modal="true" aria-labelledby="dashboard-course-enrollment-details-title">
        <div class="popup-head">
            <h3 id="dashboard-course-enrollment-details-title">Detalhes da inscrição</h3>
            <button type="button" class="popup-close-icon" data-dashboard-course-enrollment-close="1" aria-label="Fechar detalhes">&times;</button>
        </div>
        <div id="dashboard-course-enrollment-details-body" class="popup-body"></div>
        <div class="popup-actions"><button type="button" class="btn btn-secondary" data-dashboard-course-enrollment-close="1">Fechar</button></div>
    </div>
</div>

<div id="dashboard-course-enrollment-cancel-modal" class="popup-overlay hidden" aria-hidden="true">
    <div class="popup-card course-enrollment-info-card" role="dialog" aria-modal="true" aria-labelledby="dashboard-course-enrollment-cancel-title">
        <div class="popup-head"><h3 id="dashboard-course-enrollment-cancel-title">Cancelar inscrição</h3><button type="button" class="popup-close-icon" data-dashboard-enrollment-cancel-close="1" aria-label="Fechar confirmação">&times;</button></div>
        <div class="popup-body"><p id="dashboard-course-enrollment-cancel-question"></p><div class="alert-inline"><strong>Atenção:</strong> esta ação é definitiva. A inscrição será cancelada e não poderá ser recuperada ou alterada posteriormente.</div></div>
        <div class="popup-actions"><button type="button" class="btn btn-secondary" data-dashboard-enrollment-cancel-close="1">Manter inscrição</button><button type="button" class="btn btn-danger" data-dashboard-enrollment-cancel-confirm="1">Sim, cancelar definitivamente</button></div>
    </div>
</div>
<div id="dashboard-course-enrollment-delete-modal" class="popup-overlay hidden" aria-hidden="true">
    <div class="popup-card course-enrollment-info-card" role="dialog" aria-modal="true" aria-labelledby="dashboard-course-enrollment-delete-title">
        <div class="popup-head"><h3 id="dashboard-course-enrollment-delete-title">Excluir inscrição definitivamente</h3><button type="button" class="popup-close-icon" data-dashboard-enrollment-delete-close="1" aria-label="Fechar confirmação">&times;</button></div>
        <div class="popup-body"><p id="dashboard-course-enrollment-delete-question"></p><div class="alert-inline"><strong>Atenção:</strong> a inscrição e seu histórico serão removidos definitivamente. A exclusão será bloqueada se houver alguma chamada registrada.</div></div>
        <div class="popup-actions"><button type="button" class="btn btn-secondary" data-dashboard-enrollment-delete-close="1">Manter inscrição</button><button type="button" class="btn btn-danger" data-dashboard-enrollment-delete-confirm="1">Sim, excluir definitivamente</button></div>
    </div>
</div>
</div>

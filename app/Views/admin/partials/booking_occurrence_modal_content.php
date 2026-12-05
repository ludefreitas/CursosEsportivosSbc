<?php
$occurrence = $occurrence ?? [];
$bookings = $bookings ?? [];
$parQRecords = \App\Services\ParQService::summaries(array_column($bookings ?? [], 'pessoa_id'));
require __DIR__ . '/attendance_health_certificates.php';
$currentAdminName = (string) ($currentAdminName ?? '');
?>
<div class="admin-popup-head">
    <div>
        <h2 id="admin-booking-occurrence-title"><?php echo e((string) ($occurrence['title'] ?? 'Chamada da ocorrência')); ?></h2>
        <p class="muted">
            <?php echo e((string) ($occurrence['subtitle'] ?? '')); ?>
            <?php if (!empty($occurrence['data_label']) || !empty($occurrence['hora_label'])) { ?>
                <?php echo e(' - ' . (string) ($occurrence['data_label'] ?? '') . ' as ' . (string) ($occurrence['hora_label'] ?? '')); ?>
            <?php } ?>
        </p>
    </div>
    <button type="button" class="popup-close-icon" id="admin-booking-occurrence-close" aria-label="Fechar chamada da ocorrência">&times;</button>
</div>

<?php if ($bookings === []) { ?>
    <p class="muted">Nenhum agendamento foi encontrado para esta ocorrência.</p>
<?php } else { ?>
    <div class="table-wrap">
        <table class="data-table admin-booking-occurrence-table">
            <thead>
                <tr>
                    <th>Pessoa</th>
                    <th><?php echo !empty($internView) ? 'PAR-Q' : 'Atestados e PAR-Q'; ?></th>
                    <th>Chamada</th>
                    <th>Status</th>
                    <th>Motivo da justificativa</th>
                    <th>Ação</th>
                    <?php if (empty($internView)) { ?><th>Fez a chamada</th><?php } ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($bookings as $booking) { ?>
                    <?php
                    $canManageAttendance = (int) ($booking['chamada_liberada'] ?? 0) === 1;
                    $bookingStatus = (string) ($booking['status'] ?? 'agendado');
                    ?>
                    <?php
                    $cs = $certificateState($booking['atestado_clinico_validado_id'] ?? null, $booking['atestado_clinico_validade'] ?? null, (string) ($booking['atestado_clinico_status'] ?? ''));
                    $ds = $certificateState($booking['atestado_dermatologico_validado_id'] ?? null, $booking['atestado_dermatologico_validade'] ?? null, (string) ($booking['atestado_dermatologico_status'] ?? ''));
                    $background = !empty($internView) ? '#fff' : 'linear-gradient(90deg,' . $stateColor[$cs] . ' 0%,' . $stateColor[$cs] . ' 44%,' . $stateColor[$ds] . ' 56%,' . $stateColor[$ds] . ' 100%)';
                    ?>
                    <tr style="background:<?php echo e($background); ?>" data-booking-row="<?php echo e((string) $booking['id']); ?>">
                        <td data-label="Pessoa" class="admin-booking-person-inline">
                            <div class="admin-booking-person-details">
                                <strong><?php echo e((string) ($booking['nome_completo'] ?? '')); ?></strong>
                                <span>CPF: <?php echo e(!empty($professorView) ? format_cpf_professor((string) ($booking['cpf'] ?? '')) : format_cpf((string) ($booking['cpf'] ?? ''))); ?></span>
                                <span><?php echo e($booking['idade'] === null ? 'Idade não informada' : (string) $booking['idade'] . ' anos'); ?></span>
                                <?php if (trim((string) ($booking['condicoes'] ?? '')) !== '') { ?><span><?php echo e((string) $booking['condicoes']); ?></span><?php } ?>
                                <?php if (trim((string) ($booking['telefone_whatsapp'] ?? '')) !== '') { ?><?php if (!empty($internView)) { ?><span>WhatsApp: <?php echo e((string) $booking['telefone_whatsapp']); ?></span><?php } else { ?><a href="<?php echo e((string) $booking['whatsapp_url']); ?>" target="_blank" rel="noopener noreferrer">WhatsApp: <?php echo e((string) $booking['telefone_whatsapp']); ?></a><?php } ?><?php } ?>
                                <?php if (trim((string) ($booking['email'] ?? '')) !== '') { ?><span><?php echo e((string) $booking['email']); ?></span><?php } ?>
                                <?php $evaluationPersonId = (int) ($booking['pessoa_id'] ?? 0); $evaluationModalityId = (int) ($booking['modalidade_id'] ?? 0); $evaluationAllowEdit = true; require __DIR__ . '/modality_evaluation_links.php'; ?>
                                <?php if (empty($internView)) { ?><button type="button" class="link-button" data-notification-send="agendamento" data-booking-id="<?php echo e((string) $booking['id']); ?>">Notificar responsável</button><?php } ?>
                            </div>
                        </td>
                        <td data-label="Atestados e PAR-Q"><div class="class-attendance-certificates admin-booking-certificates"><?php if (empty($internView)) { ?><span><?php $renderCertificate($booking, 'clinico', 'Atestado clínico'); ?></span><span><?php $renderCertificate($booking, 'dermatologico', 'Atestado dermatológico'); ?></span><?php } ?><span><?php $parQPersonId = (int) ($booking['pessoa_id'] ?? 0); $parQStaff = true; $parQRecord = $parQRecords[$parQPersonId] ?? null; require ROOT_PATH . '/app/Views/partials/par_q_link.php'; ?></span></div></td>
                        <td data-label="Chamada" data-booking-short-status="1"><strong><?php echo e((string) ($booking['status_sigla'] ?? '-')); ?></strong></td>
                        <td data-label="Status" data-booking-status-cell="1">
                            <span class="chip admin-booking-status-chip admin-booking-status-<?php echo e($bookingStatus); ?>" data-booking-status-chip="1">
                                <?php echo e((string) ($booking['status_label'] ?? 'Agendado')); ?>
                            </span>
                        </td>
                        <td data-label="Motivo da justificativa" data-booking-justification-cell="1"><?php if (trim((string) ($booking['justificativa_motivo'] ?? '')) !== '') { echo e((string) $booking['justificativa_motivo']); } ?></td>
                        <td data-label="Ação">
                            <?php if ($bookingStatus !== 'cancelado') { ?>
                                <div class="admin-booking-status-actions<?php echo !$canManageAttendance ? ' is-disabled' : ''; ?>" data-booking-status-group="<?php echo e((string) $booking['id']); ?>" data-current-status="<?php echo e($bookingStatus); ?>">
                                    <label class="admin-booking-status-option admin-booking-status-option-presente">
                                        <input type="checkbox" class="admin-booking-status-checkbox" data-booking-id="<?php echo e((string) $booking['id']); ?>" data-status="presente" data-booking-type="<?php echo e((string) ($booking['tipo_horario'] ?? '')); ?>" data-booking-person="<?php echo e((string) ($booking['nome_completo'] ?? '')); ?>" data-current-level="<?php echo e((string) ($booking['nivel_atual_nome'] ?? 'Sem certificado de nível')); ?>" <?php echo $bookingStatus === 'presente' ? 'checked' : ''; ?> <?php echo !$canManageAttendance ? 'disabled' : ''; ?>>
                                        <span>Presente</span>
                                    </label>
                                    <label class="admin-booking-status-option admin-booking-status-option-falta">
                                        <input type="checkbox" class="admin-booking-status-checkbox" data-booking-id="<?php echo e((string) $booking['id']); ?>" data-status="falta" <?php echo $bookingStatus === 'falta' ? 'checked' : ''; ?> <?php echo !$canManageAttendance ? 'disabled' : ''; ?>>
                                        <span>Ausente</span>
                                    </label>
                                    <label class="admin-booking-status-option admin-booking-status-option-justificado">
                                        <input
                                            type="checkbox"
                                            class="admin-booking-status-checkbox"
                                            data-booking-id="<?php echo e((string) $booking['id']); ?>"
                                            data-status="justificado"
                                            data-current-justification="<?php echo e((string) ($booking['justificativa_motivo'] ?? '')); ?>"
                                            data-booking-person="<?php echo e((string) ($booking['nome_completo'] ?? '')); ?>"
                                            data-booking-birth-date="<?php echo e((string) ($booking['data_nascimento'] ?? '')); ?>"
                                            data-booking-reference-date="<?php echo e(!empty($booking['data_agendada']) ? date('Y-m-d', strtotime((string) $booking['data_agendada'])) : ''); ?>"
                                            data-booking-date="<?php echo e(!empty($booking['data_agendada']) ? date('d/m/Y \à\s H:i', strtotime((string) $booking['data_agendada'])) : '-'); ?>"
                                            <?php echo $bookingStatus === 'justificado' ? 'checked' : ''; ?>
                                            <?php echo !$canManageAttendance ? 'disabled' : ''; ?>
                                        >
                                        <span>Justificar</span>
                                    </label>
                                </div>
                                <?php if (!$canManageAttendance) { ?>
                                    <small class="muted">Liberado somente a partir do horário agendado.</small>
                                <?php } ?>
                            <?php } ?>
                        </td>
                        <?php if (empty($internView)) { ?><td data-label="Fez a chamada" data-booking-caller-cell="1"><?php echo e(trim((string) ($booking['chamada_por_nome'] ?? '')) !== '' ? (string) $booking['chamada_por_nome'] : '-'); ?></td><?php } ?>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
<?php } ?>

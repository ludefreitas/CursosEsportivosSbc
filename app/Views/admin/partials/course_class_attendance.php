<?php
if (!empty($internView)) {
    require __DIR__ . '/intern_class_attendance.php';
    return;
}
$class = (array) ($attendance['class'] ?? []); $students = (array) ($attendance['students'] ?? []);
$activeStudents = array_values(array_filter($students, static fn(array $r): bool => ($r['matricula_status'] ?? '') === 'matriculada'));
$parQRecords = \App\Services\ParQService::summaries(array_column($activeStudents ?? [], 'pessoa_id'));
$suspendedStudents = array_values(array_filter($students, static fn(array $r): bool => ($r['matricula_status'] ?? '') === 'suspensa'));
$absenceExcludedStudents = array_values(array_filter($students, static fn(array $r): bool => ($r['matricula_status'] ?? '') === 'excluida_por_falta'));
$absenceReasonLabel = static function (array $student): string { return match ((string) ($student['motivo_status'] ?? '')) { 'auto_faltas_percentual' => '(-75%)', 'auto_faltas_consecutivas' => '(3 faltas)', 'auto_faltas_percentual_consecutivas' => '(-75% / 3 faltas)', default => '' }; };
require __DIR__ . '/attendance_health_certificates.php';
?>
<div class="class-attendance-heading" data-class-attendance-date="<?php echo e((string)$attendance['date']); ?>"><h3>[<?php echo e((string)($class['id']??'')); ?>] <?php echo e((string)($class['nome']??'Turma')); ?></h3><p><strong><?php echo e((new DateTimeImmutable((string)$attendance['date']))->format('d/m/Y')); ?></strong> · <?php echo e((string)($class['dias_semana_descricao']??'')); ?><?php if (!empty($class['hora_inicio'])) { ?>, <?php echo e(substr((string)$class['hora_inicio'],0,5)); ?> às <?php echo e(substr((string)$class['hora_fim'],0,5)); ?><?php } ?></p></div>
<?php if ($activeStudents===[]) { ?><p class="muted">Nenhum aluno com matrícula ativa nesta turma.</p><?php } else { ?><div class="class-attendance-list"><?php foreach($activeStudents as $student) { $status=(string)($student['chamada_status']??''); $cs=$certificateState($student['atestado_clinico_validado_id']??null,$student['atestado_clinico_validade']??null,(string)($student['atestado_clinico_status']??'')); $ds=$certificateState($student['atestado_dermatologico_validado_id']??null,$student['atestado_dermatologico_validade']??null,(string)($student['atestado_dermatologico_status']??'')); $bg='linear-gradient(90deg,'.$stateColor[$cs].' 0%,'.$stateColor[$cs].' 44%,'.$stateColor[$ds].' 56%,'.$stateColor[$ds].' 100%)'; ?>
<article class="class-attendance-student" style="background:<?php echo e($bg); ?>" data-class-attendance-row="<?php echo e((string)$student['inscricao_id']); ?>"><div class="class-attendance-student-head"><span class="class-attendance-mark is-<?php echo e($status?:'pending'); ?>" data-class-attendance-mark><?php echo ['presente'=>'✓','ausente'=>'×','justificado'=>'J'][$status]??'−'; ?></span><strong><?php echo e((string)$student['nome_completo']); ?></strong><div class="class-attendance-student-actions"><button type="button" class="link-button class-enrollment-action" data-class-enrollment-action="suspensa" data-enrollment-id="<?php echo e((string)$student['inscricao_id']); ?>" data-person-name="<?php echo e((string)$student['nome_completo']); ?>">Suspender matrícula</button>
<?php $evaluationPersonId = (int) $student['pessoa_id']; $evaluationModalityId = (int) ($class['modalidade_id'] ?? 0); $evaluationAllowEdit = true; require __DIR__ . '/modality_evaluation_links.php'; ?></div></div>
<div class="class-attendance-certificates"><span><?php $renderCertificate($student,'clinico','Atestado clínico'); ?></span><span><?php $renderCertificate($student,'dermatologico','Atestado dermatológico'); ?></span><span><?php $parQPersonId = (int) $student['pessoa_id']; $parQStaff = true; $parQRecord = $parQRecords[$parQPersonId] ?? null; require ROOT_PATH . '/app/Views/partials/par_q_link.php'; ?></span></div><div class="class-attendance-options"><?php foreach(['presente'=>'Presente','ausente'=>'Ausente','justificado'=>'Justificar'] as $value=>$label) { ?><label class="class-attendance-<?php echo e($value); ?>"><input type="checkbox" data-class-attendance-status="<?php echo e($value); ?>" data-enrollment-id="<?php echo e((string)$student['inscricao_id']); ?>" data-person-name="<?php echo e((string)$student['nome_completo']); ?>" data-birth-date="<?php echo e((string)($student['data_nascimento']??'')); ?>" data-current-justification="<?php echo e((string)($student['justificativa']??'')); ?>" <?php echo $status===$value?'checked':''; ?>> <?php echo e($label); ?></label><?php } ?></div></article><?php } ?></div><?php } ?>
<?php if ($suspendedStudents !== []) { ?>
<section class="class-attendance-suspended">
    <h3>Matrículas suspensas</h3>
    <?php foreach ($suspendedStudents as $student) { ?>
    <div>
        <span>
            <strong><?php echo e((string) $student['nome_completo']); ?></strong>
            <small><?php echo e((string) ($student['motivo_status'] ?? '')); ?></small>
            <small><?php echo !empty($student['suspensa_fim']) ? 'Retorno em ' . e((new DateTimeImmutable($student['suspensa_fim']))->format('d/m/Y H:i')) : 'Suspensão anterior sem prazo definido'; ?></small>
            <small><?php echo !empty($student['suspensao_libera_vaga']) ? 'Vaga liberada' : 'Vaga reservada'; ?> · <?php echo e(strtoupper((string) ($student['publico_alvo'] ?? 'geral'))); ?></small>
        </span>
        <span>
            <button type="button" class="link-button class-enrollment-action" data-class-enrollment-action="matriculada" data-enrollment-id="<?php echo (int) $student['inscricao_id']; ?>" data-person-name="<?php echo e($student['nome_completo']); ?>">Rematricular</button>
            <button type="button" class="link-button class-enrollment-action" data-class-enrollment-action="renovar_suspensao" data-suspension-end="<?php echo e((string) ($student['suspensa_fim'] ?? '')); ?>" data-enrollment-id="<?php echo (int) $student['inscricao_id']; ?>" data-person-name="<?php echo e($student['nome_completo']); ?>">Renovar suspensão</button>
            <button type="button" class="link-button class-enrollment-action is-danger" data-class-enrollment-action="desistente" data-enrollment-id="<?php echo (int) $student['inscricao_id']; ?>" data-person-name="<?php echo e($student['nome_completo']); ?>">Marcar como desistente</button>
        </span>
    </div>
    <?php } ?>
</section>
<?php } ?>
<?php if ($absenceExcludedStudents!==[]) { ?><section class="class-attendance-suspended class-attendance-absence-excluded"><h3>Matrículas excluídas por falta</h3><?php foreach($absenceExcludedStudents as $student) { ?><div><span><strong><?php echo e((string)$student['nome_completo']); ?></strong><small>Excluída por falta <?php echo e($absenceReasonLabel($student)); ?></small></span><button type="button" class="link-button class-enrollment-action" data-class-enrollment-action="matriculada" data-enrollment-id="<?php echo e((string)$student['inscricao_id']); ?>" data-person-name="<?php echo e((string)$student['nome_completo']); ?>">Rematricular</button></div><?php } ?></section><?php } ?>

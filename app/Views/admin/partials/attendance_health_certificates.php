<?php
$today = new DateTimeImmutable('today'); $warningLimit = $today->modify('+30 days');
$certificateState = static function ($id, $validity, string $status = 'validado') use ($today, $warningLimit): string { if (empty($id) || $status !== 'validado') return 'none'; if (empty($validity)) return 'valid'; $date = new DateTimeImmutable((string)$validity); return $date < $today ? 'expired' : ($date <= $warningLimit ? 'warning' : 'valid'); };
$stateColor = ['none'=>'#fff','valid'=>'#ddf7df','warning'=>'#fff0d5','expired'=>'#fde0e0'];
$documentBase = !empty($professorView) ? '/professor/atestados/arquivo' : '/admin/atestados/arquivo';
$renderCertificate = static function(array $student, string $type, string $label) use ($certificateState, $documentBase): void {
    $certificateId=$student['atestado_'.$type.'_validado_id']??null; $fileId=$student['atestado_'.$type.'_arquivo_id']??null; $origin=(string)($student['atestado_'.$type.'_origem']??''); $status=(string)($student['atestado_'.$type.'_status']??''); $validity=trim((string)($student['atestado_'.$type.'_validade']??'')); $state=$certificateState($certificateId,$validity,$status);
    if ($origin!=='importado') {
        $shortLabel=str_replace('Atestado ','',$label);
        if ($fileId) { ?><a class="class-attendance-pdf" href="<?php echo e(url($documentBase.'?certificate_id='.(int)$fileId)); ?>" target="_blank" rel="noopener" title="Abrir PDF" aria-label="Abrir PDF do atestado">PDF</a><?php }
        ?><button type="button" class="link-button class-attendance-certificate-name is-<?php echo e($state); ?>" <?php if ($fileId) { ?>data-open-health-certificate-validation="1"<?php } else { ?>data-missing-health-certificate="1" data-certificate-label="<?php echo e(mb_strtolower($shortLabel,'UTF-8')); ?>"<?php } ?> data-person-id="<?php echo e((string)$student['pessoa_id']); ?>" data-certificate-type="<?php echo e($type); ?>"><?php echo $status==='validado'?e($shortLabel):'['.e($shortLabel).']'; ?><?php if ($state==='expired') { ?><span class="class-certificate-state is-expired" title="Atestado vencido">?</span><?php } elseif ($state==='warning') { ?><span class="class-certificate-state is-warning" title="Atestado a vencer">▲</span><?php } elseif ($state==='valid') { ?><span class="class-certificate-state is-valid" title="Atestado em vigor">✓</span><?php } ?></button><?php if (!empty($student['atestado_'.$type.'_novo_envio'])) { ?><small class="health-certificate-new-submission">Novo atestado <strong><?php echo $type === 'clinico' ? 'CLÍNICO' : 'DERMATOLÓGICO'; ?></strong> inserido</small><?php } ?><?php
        return;
    }
    $statusLabel=$origin===''?'Não enviado':($status==='validado'?'Validado':($status==='reprovado'?'Reprovado':'Pendente')); $icon=''; $iconClass=''; $message='';
    if ($state==='expired') { $statusLabel='Vencido'; $icon='!'; $iconClass='is-expired'; $message=$label.' vencido'.($validity!==''?' em '.(new DateTimeImmutable($validity))->format('d/m/Y'):'').'.'; }
    elseif ($state==='warning') { $statusLabel='A vencer'; $icon='!'; $iconClass='is-warning'; $message=$label.' vence em '.(new DateTimeImmutable($validity))->format('d/m/Y').'.'; }
    elseif ($state==='valid') { $icon='OK'; $iconClass='is-ok'; $message=$label.' validado'.($validity!==''?' até '.(new DateTimeImmutable($validity))->format('d/m/Y'):'').'.'; }
    elseif ($status==='reprovado') { $icon='!'; $iconClass='is-expired'; $message=$label.' reprovado e aguardando regularização.'; }
    elseif ($status!=='') { $icon='!'; $iconClass='is-warning'; $message=$label.' aguardando validação administrativa.'; }
    ?><span class="health-certificate-summary"><span class="health-certificate-summary-text"><strong><?php echo e($label); ?></strong><small><span class="muted">(importado)</span> <span class="muted"><?php echo e($statusLabel); ?></span><?php if ($icon!=='') { ?> <button type="button" class="admin-status-icon-button <?php echo e($iconClass); ?>" data-certificate-status-alert="1" data-alert-level="erro" data-alert-message="<?php echo e($message); ?>" title="<?php echo e($message); ?>"><?php if ($iconClass==='is-expired') { ?><span class="admin-status-icon-circle">!</span><?php } elseif ($iconClass==='is-warning') { ?><span class="admin-status-icon-triangle">!</span><?php } else { ?><span class="admin-status-icon-ok">OK</span><?php } ?></button><?php } ?></small></span></span><?php
    if (!empty($student['atestado_' . $type . '_novo_envio'])) {
        $newFileId = (int) ($student['atestado_' . $type . '_novo_arquivo_id'] ?? 0);
        ?><small class="health-certificate-new-submission">Novo atestado <strong><?php echo $type === 'clinico' ? 'CLÍNICO' : 'DERMATOLÓGICO'; ?></strong> inserido — aguardando validação</small><?php
        if ($newFileId > 0) {
            ?><a class="class-attendance-pdf" href="<?php echo e(url($documentBase . '?certificate_id=' . $newFileId)); ?>" target="_blank" rel="noopener" title="Abrir novo PDF">PDF novo</a>
            <button type="button" class="link-button" data-open-health-certificate-validation="1" data-person-id="<?php echo e((string) ($student['pessoa_id'] ?? 0)); ?>" data-certificate-type="<?php echo e($type); ?>">Analisar novo atestado</button><?php
        }
    }

};

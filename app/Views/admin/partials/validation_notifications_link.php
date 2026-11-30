<?php
$notificationPersonId = (int) ($row[$validationNotificationType === 'condicao' ? 'person_id' : 'pessoa_id'] ?? 0);
$notificationReference = $validationNotificationType === 'condicao' ? (string) ($row['condicao_slug'] ?? '') : (string) ($row['id'] ?? '');
?>
<button type="button" class="link-button" data-validation-notifications
    data-validation-notification-type="<?php echo e($validationNotificationType); ?>"
    data-person-id="<?php echo $notificationPersonId; ?>"
    data-validation-reference="<?php echo e($notificationReference); ?>"
    data-validation-person-name="<?php echo e((string) ($row['nome_completo'] ?? '')); ?>"
    disabled>Carregando notificações…</button>

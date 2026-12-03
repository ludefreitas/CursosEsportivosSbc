<?php
require __DIR__ . '/condition_validation_filters_test.php';
$analysisMethod = new ReflectionMethod(App\Services\AdminService::class, 'withValidationAnalysis');
$record = ['id' => 101, 'status' => 'pendente', 'status_validacao' => 'pendente'];
$eventInsert = $db->prepare('INSERT INTO logs_auditoria VALUES (?, ?, ?, ?, ?, ?)');
foreach (['certificados_pessoa' => 'certificado', 'atestados_saude' => 'atestado_saude'] as $entity => $prefix) {
    $db->exec('DELETE FROM logs_auditoria WHERE entidade_id=101');
    $analyze = static fn($row = null) => $analysisMethod->invoke($service, [$row ?? $record], $entity)[0];
    validationFilterCheck($analyze()['analise_status'] === 'aguardando_analise', 'Documento pendente sem revisão aguarda análise.');
    $eventInsert->execute([101, 101, '2026-12-02 21:00:00', '{"status":"pendente"}', $entity, $prefix . '.validacao_admin_atualizada']);
    $reviewed = $analyze();
    validationFilterCheck($reviewed['analise_status'] === 'analisado' && $reviewed['analisado_em'] === '2026-12-02 21:00:00', 'Salvar pendente registra análise e data.');
    $eventInsert->execute([102, 101, '2026-12-02 21:00:00', '{}', $entity, 'notificacao.enviada']);
    validationFilterCheck($analyze()['analise_status'] === 'analisado', 'Notificação não altera a análise.');
    $resetEvent = $prefix === 'certificado' ? 'certificado.documentacao_substituida' : 'atestado_saude.documento_atualizado';
    $eventInsert->execute([103, 101, '2026-12-02 21:00:00', '{}', $entity, $resetEvent]);
    validationFilterCheck($analyze()['analise_status'] === 'aguardando_analise' && $analyze()['analisado_em'] === null, 'Novo envio reinicia análise, mesmo no mesmo segundo.');
    $eventInsert->execute([104, 101, '2026-12-02 21:00:00', '{}', $entity, 'notificacao.enviada']);
    validationFilterCheck($analyze()['analise_status'] === 'aguardando_analise', 'Notificar documento novo não equivale a analisar.');
    $eventInsert->execute([105, 101, '2026-12-02 22:00:00', '{"status":"reprovado"}', $entity, $prefix . '.validacao_admin_atualizada']);
    validationFilterCheck($analyze()['analisado_em'] === '2026-12-02 22:00:00', 'Nova análise substitui a data anterior.');
    $db->exec('DELETE FROM logs_auditoria WHERE entidade_id=101');
    validationFilterCheck($analyze(array_replace($record, ['status'=>'reprovado','status_validacao'=>'reprovado']))['analise_status'] === 'analisado', 'Reprovação legada já foi analisada, sem inventar data.');
}
$eventInsert->execute([200, 1, '2026-12-02 22:00:00', '{"status":"pendente"}', 'certificados_pessoa', 'certificado.validacao_admin_atualizada']);
$rows = $service->listPeopleRequiringConditionValidation('Ana', ['pcd'], ['pendente'], ['enviada'], true, ['analisado']);
validationFilterCheck(count($rows) === 1 && $rows[0]['analise_status'] === 'analisado', 'Combinar análise com resultado pendente, condição, texto e documento.');
validationFilterCheck($service->listPeopleRequiringConditionValidation('Ana', [], [], [], true, ['aguardando_analise']) === [], 'Analisado não deve aparecer no filtro aguardando.');
$eventInsert->execute([201, 1, '2026-12-02 22:01:00', '{}', 'certificados_pessoa', 'certificado.documentacao_substituida']);
$rows = $service->listPeopleRequiringConditionValidation('Ana', [], [], [], true, ['aguardando_analise']);
validationFilterCheck(count($rows) === 1 && $rows[0]['analisado_em'] === null, 'Filtro da lista acompanha o novo envio.');
echo "Análise: pendente analisado, datas, notificações, reenvio, legado e filtros combinados OK.\n";

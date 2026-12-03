<?php
require __DIR__ . '/people_chart_service_test.php';
$analysisDb = peopleChartFixture();
// Último envio mais recente que a criação inicial; análise pendente é análise realizada.
$analysisDb->exec("UPDATE certificados_pessoa SET status='pendente' WHERE id=2;
    UPDATE atestados_saude SET status_validacao='pendente',validado_em=NULL,created_at='2026-01-01 10:00:00' WHERE id=1;
    UPDATE atestados_saude SET created_at='2026-01-01 10:00:00' WHERE id=2;");
$insertAnalysis = $analysisDb->prepare('INSERT INTO logs_auditoria(id,entidade_id,tipo_entidade,tipo_evento,payload_json,created_at) VALUES (?, ?, ?, ?, ?, ?)');
foreach ([
    [101, 2, 'certificados_pessoa', 'certificado.documentacao_substituida', '{}', '2026-12-01 10:00:00'],
    [102, 2, 'certificados_pessoa', 'certificado.validacao_admin_atualizada', '{"status":"pendente"}', '2026-12-02 10:00:00'],
    [103, 1, 'atestados_saude', 'atestado_saude.documento_atualizado', '{}', '2026-12-01 10:00:00'],
    [104, 1, 'atestados_saude', 'atestado_saude.validacao_admin_atualizada', '{"status":"pendente"}', '2026-12-02 10:00:00'],
    [105, 2, 'atestados_saude', 'notificacao.enviada', '{}', '2026-12-02 10:00:00'],
] as $event) $insertAnalysis->execute($event);
$analysisDb->exec('PRAGMA query_only=ON');
$analysisService = new App\Services\PeopleChartService($analysisDb);
$chartValues = static function ($report, $id): array {
    return array_column(array_column($report['slides'], null, 'id')[$id]['rows'], 'count', 'label');
};
$analysisReport = $analysisService->report([]);
peopleChartCheck($chartValues($analysisReport, 'certificate_analysis_pcd') === ['Analisado'=>1], 'Condição pendente analisada não aguarda análise.');
peopleChartCheck($chartValues($analysisReport, 'certificate_pcd') === ['Pendente'=>1], 'Resultado permanece separado do andamento.');
peopleChartCheck($chartValues($analysisReport, 'certificate_analysis_pvs') === ['Sem documentação'=>1], 'Sem PDF não é análise em espera de documento enviado.');
peopleChartCheck($chartValues($analysisReport, 'health_clinico_analysis') === ['Analisado'=>1], 'Atestado pendente com revisão é analisado.');
peopleChartCheck($chartValues($analysisReport, 'health_clinico_review') === ['Pendente'=>1], 'Resultado do atestado permanece pendente.');
peopleChartCheck($chartValues($analysisReport, 'health_clinico_delay') === ['Em 1 a 7 dias'=>1], 'Prazo usa último reenvio, não a criação antiga, incluindo resultado pendente.');
peopleChartCheck($chartValues($analysisReport, 'health_clinico_fields')['Data da análise informado'] === 1, 'Preenchimento usa a data real da análise pendente.');
peopleChartCheck($chartValues($analysisReport, 'health_dermatologico_analysis') === ['Aguardando análise'=>1], 'Notificação não é análise.');
peopleChartCheck($chartValues($analysisReport, 'health_dermatologico_delay') === ['Aguardando análise'=>1], 'Documento não analisado não entra como análise com data desconhecida.');
peopleChartCheck($chartValues($analysisReport, 'clinical')['Validado e vigente'] === 1, 'Manter regra de vigência do importado, independente da análise interna.');
$teacherReport = (new App\Services\PeopleChartService($analysisDb, includeUserRoles:false))->report([]);
peopleChartCheck($chartValues($teacherReport, 'health_clinico_analysis') === $chartValues($analysisReport, 'health_clinico_analysis'), 'Professor recebe o mesmo agregado.');
$filtered = $analysisService->report(['city'=>'São Paulo']);
peopleChartCheck($chartValues($filtered, 'certificate_analysis_pcd') === [] && $chartValues($filtered, 'health_clinico_analysis') === [], 'Novos gráficos respeitam os filtros de pessoas.');
foreach (['entidade_id','payload_json','Ana de teste','CRM PRIVADO','OBSERVAÇÃO PRIVADA'] as $private) peopleChartCheck(!str_contains(json_encode($analysisReport), $private), 'Relatório só expõe agregados.');
$analysisDb->exec('PRAGMA query_only=OFF');
$insertAnalysis->execute([106, 2, 'certificados_pessoa', 'certificado.documentacao_substituida', '{}', '2026-12-02 10:00:00']);
$insertAnalysis->execute([107, 1, 'atestados_saude', 'atestado_saude.documento_atualizado', '{}', '2026-12-02 10:00:00']);
$analysisDb->exec('PRAGMA query_only=ON');
$resetReport = $analysisService->report([]);
peopleChartCheck($chartValues($resetReport, 'certificate_analysis_pcd') === ['Aguardando análise'=>1], 'Reenvio da condição reinicia análise no mesmo segundo.');
peopleChartCheck($chartValues($resetReport, 'health_clinico_analysis') === ['Aguardando análise'=>1], 'Reenvio do atestado reinicia análise no mesmo segundo.');
peopleChartCheck($chartValues($resetReport, 'health_clinico_delay') === ['Aguardando análise'=>1], 'Análise anterior não compõe o prazo do novo envio.');
peopleChartCheck($chartValues($resetReport, 'health_clinico_fields')['Data da análise informado'] === 0, 'Data antiga não conta como análise do novo envio.');
$analysisDb->exec('PRAGMA query_only=OFF');
$analysisDb->exec("UPDATE pessoas SET eh_pcd=0 WHERE id=1");
$analysisDb->exec('PRAGMA query_only=ON');
peopleChartCheck($chartValues($analysisService->report([]), 'certificate_analysis_pcd') === [], 'Condição desmarcada fica fora da fila de análise.');
echo "Gráficos da análise: resultado pendente, reenvio, prazo, notificações, filtros, importações, permissões e privacidade OK.\n";

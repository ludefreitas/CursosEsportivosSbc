<?php

require __DIR__ . '/../app/Services/ProfileService.php';

$service = (new ReflectionClass(App\Services\ProfileService::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod($service, 'buildHealthCertificateStatusMeta');
$today = new DateTimeImmutable('today');
$sent = ['status_validacao' => 'pendente', 'caminho_arquivo' => '/uploads/atestados/teste.pdf'];
$cases = [
    'sem registro' => [null, 'Não enviado'],
    'sem arquivo' => [['status_validacao' => 'pendente', 'observacao_validacao' => 'Envie o PDF.'], 'Não enviado'],
    'novo envio' => [$sent, 'Em análise'],
    'observação em branco' => [array_merge($sent, ['observacao_validacao' => '  ']), 'Em análise'],
    'observação do usuário não é pendência da equipe' => [array_merge($sent, ['observacoes' => 'Preciso atualizar.']), 'Em análise'],
    'pendência da equipe' => [array_merge($sent, ['observacao_validacao' => 'Envie um PDF legível.']), 'Pendente'],
    'vencido aguardando análise' => [array_merge($sent, ['validade_certificado' => $today->modify('-1 day')->format('Y-m-d')]), 'Vencido'],
    'vencido validado' => [['status_validacao' => 'validado', 'validade_certificado' => $today->modify('-1 day')->format('Y-m-d')], 'Vencido'],
    'vence hoje' => [['status_validacao' => 'validado', 'validade_certificado' => $today->format('Y-m-d')], 'A vencer'],
    'validado' => [['status_validacao' => 'validado', 'validade_certificado' => $today->modify('+90 days')->format('Y-m-d')], 'Validado'],
    'reprovado' => [array_merge($sent, ['status_validacao' => 'reprovado']), 'Reprovado'],
    'reenvio limpa pendência' => [array_merge($sent, ['observacao_validacao' => null, 'validade_certificado' => null]), 'Em análise'],
];
foreach ($cases as $scenario => [$record, $expected]) {
    $result = $method->invoke($service, $record);
    if ($result['label'] !== $expected) {
        throw new RuntimeException($scenario . ': esperado ' . $expected . ', recebido ' . $result['label']);
    }
}

// Confere a orientação visível no modal e o escape do texto registrado pela equipe.
define('ROOT_PATH', dirname(__DIR__));
function e($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function url($path): string { return $path; }
$person = ['id' => 1, 'nome_completo' => 'Pessoa de Teste'];
$certificates = [['slug' => 'clinico', 'status_label' => 'Pendente', 'record' => array_merge($sent, ['observacao_validacao' => 'Envie PDF <legível>.'])]];
ob_start();
require __DIR__ . '/../app/Views/dashboard/partials/health_certificates_modal.php';
$html = ob_get_clean();
if (!str_contains($html, 'Orientação da equipe:') || !str_contains($html, 'Envie PDF &lt;legível&gt;.')) {
    throw new RuntimeException('Modal deve mostrar a pendência da equipe com escape de HTML.');
}
foreach (['+90 days' => 'Validado', '+15 days' => 'A vencer', '-1 day' => 'Vencido'] as $offset => $expected) {
    $previous = ['status_validacao' => 'validado', 'validade_certificado' => $today->modify($offset)->format('Y-m-d')];
    foreach (['atestado_anterior' => $previous, 'novo_em_analise' => true] as $field => $value) {
        $record = $field === 'atestado_anterior' ? $sent : $previous;
        $record[$field] = $value;
        $meta = $method->invoke($service, $record);
        if ($meta['label'] !== $expected || empty($meta['new_under_review']) || $meta['effective_expiry'] !== $previous['validade_certificado']) {
            throw new RuntimeException('Preservar status anterior e informar novo envio: ' . $expected);
        }
    }
}
$reviewed = array_merge($sent, ['atestado_anterior' => $previous, 'observacao_validacao' => 'PDF ilegível.']);
if ($method->invoke($service, $reviewed)['label'] !== 'Pendente') {
    throw new RuntimeException('Pendência registrada deve substituir o aviso de análise.');
}
echo "OK: status inicial, pendências, validade anterior e novo envio em análise.\n";

require __DIR__ . '/../app/Core/Database.php';
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
$db->exec('CREATE TABLE logs_auditoria(id INTEGER PRIMARY KEY, entidade_id INTEGER, tipo_entidade TEXT, tipo_evento TEXT, payload_json TEXT)');
$insert = $db->prepare('INSERT INTO logs_auditoria(entidade_id,tipo_entidade,tipo_evento,payload_json) VALUES (?, "atestados_saude", ?, ?)');
$insert->execute([10, 'atestado_saude.documento_atualizado', json_encode(['antes' => ['status_validacao' => 'validado', 'validade_certificado' => '2030-01-01']])]);
$insert->execute([10, 'atestado_saude.documento_atualizado', json_encode(['antes' => $sent])]);
$insert->execute([11, 'atestado_saude.documento_atualizado', json_encode(['antes' => ['status_validacao' => 'validado', 'validade_certificado' => '2030-01-01']])]);
$insert->execute([11, 'atestado_saude.validacao_admin_atualizada', '{}']);
$insert->execute([11, 'atestado_saude.documento_atualizado', json_encode(['antes' => array_merge($sent, ['observacao_validacao' => 'Corrigir documento.'])])]);
$history = new ReflectionMethod($service, 'attachPreviousHealthCertificates');
$records = $history->invoke($service, [array_merge($sent, ['id' => 10]), array_merge($sent, ['id' => 11]), array_merge($sent, ['id' => 12])]);
if (($records[0]['atestado_anterior']['validade_certificado'] ?? '') !== '2030-01-01'
    || isset($records[1]['atestado_anterior']) || isset($records[2]['atestado_anterior'])) {
    throw new RuntimeException('Histórico deve preservar validade em reenvios e respeitar nova decisão da equipe.');
}
echo "OK: consulta em lote ao histórico, reenvios sucessivos e limite da última análise.\n";

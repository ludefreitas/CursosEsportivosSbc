<?php
// Exercita os SELECTs e JOINs reais das três listagens, sem acessar o banco da aplicação.
$db = new PDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('IF', static fn($condition, $yes, $no) => $condition ? $yes : $no, 3);
$db->exec('CREATE TABLE pessoas(id INTEGER PRIMARY KEY, cpf TEXT);
CREATE TABLE atestados_saude(id INTEGER PRIMARY KEY,pessoa_id INTEGER,tipo_atestado TEXT,status_validacao TEXT,validade_certificado TEXT,validado_em TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE atestados_saude_importados(id INTEGER PRIMARY KEY,cpf TEXT,tipo_atestado TEXT,status_importacao TEXT,validade_certificado TEXT,data_atualizacao_origem TEXT,id_externo INTEGER);');
$db->exec("INSERT INTO pessoas VALUES(1,'cpf-teste');
INSERT INTO atestados_saude VALUES(10,1,'clinico','pendente',NULL,NULL,'2026-12-08','2026-12-09'),(11,1,'dermatologico','pendente',NULL,NULL,'2026-12-08','2026-12-09');
INSERT INTO atestados_saude_importados VALUES(100,'cpf-teste','clinico','ativo','2099-12-31','2026-12-01',100),(101,'cpf-teste','dermatologico','ativo','2099-12-31','2026-12-01',101);");
$count = 0;
foreach (['AdminService.php','CourseEnrollmentService.php'] as $file) {
    $source = file_get_contents(__DIR__.'/../app/Services/'.$file);
    preg_match_all('/(?:COALESCE\(aic\.id, ac\.id\) AS atestado_clinico_validado_id|CASE WHEN aic\.id IS NULL THEN ac\.id ELSE NULL END AS atestado_clinico_id),[\s\S]*?\s+FROM (?:pessoas p|inscricoes_turma i)/', $source, $selects, PREG_OFFSET_CAPTURE);
    foreach ($selects[0] as [$projection,$offset]) {
        $projection = preg_replace('/\s+FROM (?:pessoas p|inscricoes_turma i)$/', '', $projection);
        preg_match_all('/LEFT JOIN atestados_saude(?:_importados)? (?:ac|ad|aic|aid) ON[^\r\n]+/', substr($source,$offset), $joins);
        $sql = 'SELECT p.id AS pessoa_id, '.$projection.' FROM pessoas p '.implode(' ',array_slice($joins[0],0,4)).' WHERE p.id=1';
        $row=$db->query($sql)->fetch(PDO::FETCH_ASSOC);
        foreach (['clinico','dermatologico'] as $type) {
            if ($row['atestado_'.$type.'_origem'] !== 'importado' || $row['atestado_'.$type.'_status'] !== 'validado'
                || $row['atestado_'.$type.'_validade'] !== '2099-12-31' || (int)$row['atestado_'.$type.'_novo_envio'] !== 1
                || (int)$row['atestado_'.$type.'_novo_arquivo_id'] < 10) throw new RuntimeException($file.': importado deve prevalecer com novo PDF pendente');
        }
        // Vencimento do legado não pode ser mascarado pelo novo documento.
        $db->exec("UPDATE atestados_saude_importados SET validade_certificado='2020-01-01'");
        if ($db->query($sql)->fetch(PDO::FETCH_ASSOC)['atestado_clinico_validade'] !== '2020-01-01') throw new RuntimeException('Preservar vencimento');
        // Após validação e substituição do legado, prevalece o interno.
        $db->exec("UPDATE atestados_saude_importados SET status_importacao='substituido'; UPDATE atestados_saude SET status_validacao='validado',validade_certificado='2099-06-01',validado_em='2026-12-10',updated_at='2026-12-10'");
        $row=$db->query($sql)->fetch(PDO::FETCH_ASSOC);
        if ($row['atestado_clinico_origem'] !== 'interno' || (int)$row['atestado_clinico_novo_envio'] !== 0) throw new RuntimeException('Substituição deve usar o interno');
        // Pendente sem legado ativo não pode aparecer como validado.
        $db->exec("UPDATE atestados_saude SET status_validacao='pendente',validade_certificado=NULL,validado_em=NULL");
        if ($db->query($sql)->fetch(PDO::FETCH_ASSOC)['atestado_clinico_status'] !== 'pendente') throw new RuntimeException('Não validar novo envio automaticamente');
        $db->exec("UPDATE atestados_saude_importados SET status_importacao='ativo',validade_certificado='2099-12-31'; UPDATE atestados_saude SET updated_at='2026-12-09'");
        $count++;
    }
}
if ($count !== 3) throw new RuntimeException('Esperadas três consultas de listagem, encontradas '.$count);
require __DIR__.'/agenda_roster_certificates_test.php';
$student = ['pessoa_id'=>1,'atestado_clinico_validado_id'=>100,'atestado_clinico_validade'=>'2099-12-31','atestado_clinico_status'=>'validado','atestado_clinico_origem'=>'importado','atestado_clinico_novo_envio'=>1,'atestado_clinico_novo_arquivo_id'=>10];
ob_start(); $renderCertificate($student,'clinico','Atestado clínico'); $html=ob_get_clean();
foreach (['(importado)','Validado','aguardando validação','certificate_id=10','data-open-health-certificate-validation="1"'] as $needle) {
    if (!str_contains($html,$needle)) throw new RuntimeException('Exibição incompleta: '.$needle);
}
// Exercita também o renderizador específico da lista de inscrições.
$viewSource = file_get_contents(__DIR__.'/../app/Views/admin/partials/course_enrollment_panel.php');
$begin = strpos($viewSource, '$renderEnrollmentCertificate =');
$end = strpos($viewSource, "\n};", $begin);
if ($begin === false || $end === false) throw new RuntimeException('Renderizador de inscrições não encontrado');
$certificateDocumentBase = '/admin/atestados/arquivo';
eval(substr($viewSource, $begin, $end - $begin + 3));
ob_start(); $renderEnrollmentCertificate($student, 'clinico', 'Atestado clínico'); $enrollmentHtml = ob_get_clean();
foreach (['(importado)', 'Validado', 'aguardando validação', 'certificate_id=10', 'data-open-health-certificate-validation="1"'] as $needle) {
    if (!str_contains($enrollmentHtml, $needle)) throw new RuntimeException('Lista de inscrições incompleta: '.$needle);
}
echo "OK: três consultas reais; importado com novo envio, vencido, substituído e pendente sem legado; PDF e análise disponíveis.\n";

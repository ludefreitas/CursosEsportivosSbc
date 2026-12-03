<?php
require_once __DIR__ . '/../app/Services/ValidationAnalysisService.php';
require_once __DIR__ . '/../app/Services/ConditionDeclarationHistoryService.php';
require __DIR__ . '/../app/Helpers/functions.php';
require __DIR__ . '/../app/Core/Database.php';
require __DIR__ . '/../app/Services/AdminService.php';
$initialService = new App\Services\AdminService();
if ($initialService->listPeopleRequiringConditionValidation(' ', [], [], [], true) !== []) {
    throw new RuntimeException('A consulta inicial deve ficar vazia sem acessar o banco.');
}
$db = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $db);
$db->sqliteCreateFunction('JSON_LENGTH', static fn($json) => count(json_decode($json ?? '[]', true) ?? []));
$db->exec("CREATE TABLE pessoas (id INTEGER PRIMARY KEY,nome_completo TEXT,cpf TEXT,data_nascimento TEXT,telefone_whatsapp TEXT,created_at TEXT,eh_pcd INTEGER,eh_plm INTEGER,eh_pvs INTEGER);
    CREATE TABLE vinculos_responsaveis (id INTEGER,dependente_pessoa_id INTEGER,responsavel_pessoa_id INTEGER,data_fim TEXT);
    CREATE TABLE logs_auditoria (id INTEGER,entidade_id INTEGER,created_at TEXT,payload_json TEXT,tipo_entidade TEXT,tipo_evento TEXT);
    CREATE TABLE certificados_pessoa (id INTEGER,pessoa_id INTEGER,tipo_certificado_id INTEGER,status TEXT,updated_at TEXT,created_at TEXT);
    CREATE TABLE tipos_certificados (id INTEGER,slug TEXT,nome TEXT);
    CREATE TABLE documentos_certificados (id INTEGER,certificado_pessoa_id INTEGER,nome_original TEXT,caminho_armazenado TEXT,mime_type TEXT,created_at TEXT);
    INSERT INTO pessoas VALUES
    (1,'Ana PCD','11122233344','1980-01-01','(11) 98765-4321','2026-11-01',1,0,0),
    (2,'Bruna PLM','22233344455','1980-01-01','11955554444','2026-11-01',0,1,0),
    (3,'Carla PVS','33344455566','1980-01-01',NULL,'2026-11-01',0,0,1),
    (4,'Dora validada','44455566677','1980-01-01',NULL,'2026-11-01',1,0,0),
    (5,'Responsável','55566677788','1980-01-01','+55 (11) 98888-7777','2026-11-01',0,0,0);
    INSERT INTO vinculos_responsaveis VALUES (1,3,5,NULL);
    INSERT INTO tipos_certificados VALUES (1,'pcd','PCD'),(2,'plm','PLM'),(3,'pvs','PVS');
    INSERT INTO certificados_pessoa VALUES
    (1,1,1,'pendente','2026-11-01','2026-11-01'),
    (2,2,2,'validado_parcial','2026-11-01','2026-11-01'),
    (3,3,3,'reprovado','2026-11-01','2026-11-01'),
    (4,4,1,'validado','2026-11-01','2026-11-01');
    INSERT INTO documentos_certificados SELECT id,id,'documento.pdf','arquivo.pdf','application/pdf','2026-11-01' FROM certificados_pessoa;");
$service = new App\Services\AdminService();
function validationFilterCheck(bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
}
$ids = static fn($search = '', $conditions = [], $statuses = [], $documentation = []) => array_map('intval', array_column(
    $service->listPeopleRequiringConditionValidation($search, $conditions, $statuses, $documentation), 'person_id'
));
validationFilterCheck($ids() === [1,2,3], 'Validados devem permanecer fora da fila.');
validationFilterCheck($ids('', ['plm']) === [2], 'Filtrar PLM.');
validationFilterCheck($ids('', ['pcd','pvs']) === [1,3], 'Combinar condições por OU.');
validationFilterCheck($ids('', [], ['validado_parcial']) === [2], 'Filtrar validação parcial.');
validationFilterCheck($ids('', [], ['pendente','reprovado']) === [1,3], 'Combinar status por OU.');
validationFilterCheck($ids('Ana') === [1], 'Buscar por nome.');
validationFilterCheck($ids('111.222.333-44') === [1], 'Buscar CPF com máscara.');
validationFilterCheck($ids('11987654321') === [1], 'Buscar telefone sem máscara.');
validationFilterCheck($ids('(11) 98765-4321') === [1], 'Buscar telefone com máscara.');
validationFilterCheck($ids('11988887777') === [3], 'Buscar pelo telefone do responsável.');
validationFilterCheck($ids('11987654321', ['pcd'], ['pendente']) === [1], 'Combinar busca, condição e status.');
validationFilterCheck(count($service->listPeopleRequiringConditionValidation('Ana', [], [], [], true)) === 1, 'A primeira letra ou texto deve habilitar a consulta.');
validationFilterCheck($ids('11987654321', ['pvs'], ['pendente']) === [], 'Filtros não podem ampliar o resultado de outra condição.');
$db->exec('DELETE FROM documentos_certificados WHERE certificado_pessoa_id=2');
$db->exec("INSERT INTO pessoas VALUES (6,'Eva sem certificado','66677788899','1980-01-01',NULL,'2026-11-01',1,0,0)");
validationFilterCheck($ids('', [], [], ['enviada']) === [1,3], 'Documentação enviada exige PDF anexado.');
$withoutDocuments = $ids('', [], [], ['nao_enviada']);
sort($withoutDocuments);
validationFilterCheck($withoutDocuments === [2,6], 'Sem documentação inclui certificado sem PDF e condição sem certificado.');
validationFilterCheck($ids('', ['plm'], ['validado_parcial'], ['nao_enviada']) === [2], 'Combinar condição, status e ausência de documentação.');
validationFilterCheck($ids('Ana', ['pcd'], ['pendente'], ['enviada']) === [1], 'Combinar busca e todos os filtros.');
$allDocumentation = $ids('', [], [], ['enviada','nao_enviada']);
sort($allDocumentation);
validationFilterCheck($allDocumentation === [1,2,3,6], 'Ambas as opções devem incluir os dois grupos sem incluir validados.');
echo "Condições de validação: busca por nome, CPF, telefone, responsável, filtros combinados e exclusão dos validados verificados.\n";

// Histórico de condições desmarcadas: somente mediante filtro explícito.
$db->exec("INSERT INTO pessoas VALUES
 (7,'Gabi desmarcada','77788899900','1980-01-01',NULL,'2026-11-01',0,0,0),
 (8,'Helena antiga','88899900011','1980-01-01',NULL,'2026-11-01',0,0,0),
 (9,'Iara edição administrativa','99900011122','1980-01-01',NULL,'2026-11-01',0,0,0),
 (10,'Joana nunca declarou','00011122233','1980-01-01',NULL,'2026-11-01',0,0,0),
 (11,'Katia redeclarada','11100022233','1980-01-01',NULL,'2026-11-01',1,0,0),
 (12,'Lia trocou condição','22200033344','1980-01-01',NULL,'2026-11-01',0,1,0)");
$insertHistory=$db->prepare('INSERT INTO logs_auditoria(id,entidade_id,created_at,payload_json,tipo_entidade,tipo_evento) VALUES (?,?,?,?,?,?)');
$events=[
 [1,7,'2026-11-10 09:00:00',['condicoes_declaradas'=>['pcd']],'pessoa.cadastro_completo'],
 [2,7,'2026-11-20 14:30:00',['condicoes_desmarcadas'=>['pcd']],'dependente.atualizado'],
 [3,8,'2026-11-08 08:00:00',['condicoes_declaradas'=>['pvs']],'dependente.salvo'],
 [4,9,'2026-11-21 10:15:00',['antes'=>['eh_plm'=>1],'depois'=>['eh_plm'=>0]],'admin.pessoa_usuario_alterados'],
 [5,11,'2026-11-15 10:00:00',['condicoes_desmarcadas'=>['pcd']],'dependente.atualizado'],
 [6,11,'2026-11-16 10:00:00',['condicoes_declaradas'=>['pcd']],'dependente.atualizado'],
 [7,12,'2026-11-22 11:00:00',['condicoes_declaradas'=>['plm'],'condicoes_desmarcadas'=>['pcd']],'dependente.atualizado'],
];
foreach($events as [$id,$personId,$when,$payload,$event])$insertHistory->execute([$id,$personId,$when,json_encode($payload),'pessoas',$event]);
$unchecked=$service->listPeopleRequiringConditionValidation('',[],['desmarcada']);
$byPerson=array_column($unchecked,null,'person_id');
validationFilterCheck(count($unchecked)===4,'Somente condições com evidência histórica podem aparecer como desmarcadas.');
validationFilterCheck($byPerson[7]['desmarcado_em']==='2026-11-20 14:30:00','Data exata da desmarcação no cadastro.');
validationFilterCheck($byPerson[8]['desmarcado_em']===null,'Não inventar a data de desmarcação antiga.');
validationFilterCheck($byPerson[9]['desmarcado_em']==='2026-11-21 10:15:00','Recuperar transição de auditoria administrativa antiga.');
validationFilterCheck($byPerson[12]['condicao_slug']==='pcd','Troca de condição mantém o histórico da condição anterior.');
validationFilterCheck(!in_array(7,$ids(),true),'Lista normal não deve incluir condições desmarcadas.');
validationFilterCheck($ids('', ['pcd'], ['desmarcada'])===[7,12],'Combinar status histórico com condição.');
validationFilterCheck($ids('Gabi',[],['desmarcada'],['nao_enviada'])===[7],'Combinar busca, histórico e ausência de documentação.');
validationFilterCheck(!isset($byPerson[11]),'Condição redeclarada não pode permanecer desmarcada.');
$insertHistory->execute([8,7,'2026-11-23 10:00:00',json_encode(['condicoes_declaradas'=>['pcd']]),'pessoas','dependente.atualizado']);
$insertHistory->execute([9,7,'2026-11-24 16:45:00',json_encode(['condicoes_desmarcadas'=>['pcd']]),'pessoas','dependente.atualizado']);
$latest=$service->listPeopleRequiringConditionValidation('Gabi',[],['desmarcada']);
validationFilterCheck($latest[0]['desmarcado_em']==='2026-11-24 16:45:00','Usar a última desmarcação após redeclaração.');
require_once __DIR__.'/../app/Services/ProfileService.php';
$profile=(new ReflectionClass(App\Services\ProfileService::class))->newInstanceWithoutConstructor();
$method=new ReflectionMethod($profile,'newlyUncheckedConditions');
validationFilterCheck($method->invoke($profile,[],['eh_pcd'=>1])===['pcd'],'Detectar desmarcação por ausência do checkbox.');
validationFilterCheck($method->invoke($profile,['eh_pcd'=>'1'],['eh_pcd'=>1])===[],'Salvar condição inalterada não gera nova desmarcação.');
validationFilterCheck($method->invoke($profile,[],['eh_pcd'=>0])===[],'Nunca marcada não é condição desmarcada.');
define('ROOT_PATH',dirname(__DIR__));
foreach([false,true] as $professorView){
 $_GET=['validation_statuses'=>['desmarcada']];$conditionValidationRows=$unchecked;
 ob_start();require ROOT_PATH.'/app/Views/admin/partials/condition_validation_panel.php';$html=ob_get_clean();
 validationFilterCheck(str_contains($html,'20/11/2026 14:30')&&str_contains($html,'Data não registrada no histórico'),'Exibir datas conhecidas e desconhecidas nas duas áreas.');
 validationFilterCheck(!str_contains($html,'data-open-condition-validation')&&!str_contains($html,'data-notification-send='),'Histórico não oferece validação nem aviso de pendência.');
 validationFilterCheck(str_contains($html,'data-validation-notifications'),'Preservar histórico de notificações.');
}
echo "Condição desmarcada: filtro, datas de auditoria, histórico antigo, redeclaração e ações nas duas áreas OK.\n";

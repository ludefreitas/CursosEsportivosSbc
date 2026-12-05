<?php
namespace App\Core { class Database { public static \PDO $pdo; public static function connection(): \PDO { return self::$pdo; } } }
namespace App\Services { class AuditLogService { public static function record(...$args):void {} } }
namespace {
require __DIR__.'/../app/Services/ScheduleClosureService.php';
use App\Services\ScheduleClosureService;
function checkBatch($ok,$message){if(!$ok)throw new \RuntimeException($message);}
$db=new \PDO('sqlite::memory:');$db->setAttribute(\PDO::ATTR_ERRMODE,\PDO::ERRMODE_EXCEPTION);\App\Core\Database::$pdo=$db;
$db->exec('CREATE TABLE fechamentos_horario_semanal(id INTEGER PRIMARY KEY AUTOINCREMENT, horario_semanal_id INTEGER,data_inicio TEXT,data_fim TEXT,motivo TEXT,criado_por_conta_id INTEGER); CREATE TABLE contas(id INTEGER,cpf TEXT); CREATE TABLE pessoas(cpf TEXT,nome_completo TEXT);');
$service=new ScheduleClosureService();$schedules=[];
foreach([1,2,3] as $id)$schedules[]=['id'=>$id,'local_treino_id'=>1,'local_nome'=>'Local','dia_semana'=>2,'hora_inicio'=>'09:00','hora_fim'=>'10:00','modalidade_nome'=>'Natação','ativo'=>1];
$input=['data_inicio'=>'2026-12-10','data_fim'=>'2026-12-20','motivo'=>'Manutenção','horarios'=>'[1,2]'];
$service->mutateBatch($schedules,42,$input);
$context=$service->context($schedules);checkBatch(count($context['items'])===1&&count($context['items'][0]['horarios'])===2,'Agrupar os horários no período');
$records=$context['items'][0]['registros'];
$service->mutateBatch($schedules,55,array_merge($input,['horarios'=>'[2,3]','registros'=>json_encode($records)]));
$context=$service->context($schedules);checkBatch(count($context['items'])===1,'Editar mantém o grupo e a autoria');
$ids=array_map('intval',array_column($context['items'][0]['horarios'],'id'));sort($ids);checkBatch($ids===[2,3],'Trocar horários selecionados');
checkBatch($db->query('SELECT DISTINCT criado_por_conta_id FROM fechamentos_horario_semanal')->fetchAll(\PDO::FETCH_COLUMN)===[42],'Preservar autor ao incluir horários durante edição');
$records=$context['items'][0]['registros'];$before=$db->query('SELECT * FROM fechamentos_horario_semanal ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC);
foreach([
 array_merge($input,['horarios'=>'[3]','registros'=>json_encode($records),'data_fim'=>'2026-01-01']),
 array_merge($input,['horarios'=>'[[1]]','registros'=>json_encode($records)]),
 array_merge($input,['horarios'=>'[999]','registros'=>json_encode($records)]),
 array_merge($input,['registros'=>'[{"id":999,"horario_id":1}]']),
 ['acao'=>'excluir','registros'=>'[{"id":1,"horario_id":999}]'],
 array_merge($input,['registros'=>json_encode([$records[0],$records[0]])])
] as $invalid){
 $rejected=false;try{$service->mutateBatch($schedules,55,$invalid);}catch(\RuntimeException $e){$rejected=true;}
 checkBatch($rejected,'Rejeitar datas, seleção ou registros inválidos');
 checkBatch($db->query('SELECT * FROM fechamentos_horario_semanal ORDER BY id')->fetchAll(\PDO::FETCH_ASSOC)===$before,'Rollback integral sem alteração parcial');
}
$limited=$service->context([$schedules[1]]);checkBatch(count($limited['schedules'])===1&&count($limited['items'][0]['horarios'])===1,'Contexto restrito aos horários autorizados');
$service->mutateBatch($schedules,55,['acao'=>'excluir','registros'=>json_encode($records)]);
checkBatch($service->context($schedules)['items']===[],'Excluir todos os horários do período');
echo "Fechamentos em lote: seleção múltipla, agrupamento, edição, autoria, exclusão, permissões e rollback OK.\n";
}

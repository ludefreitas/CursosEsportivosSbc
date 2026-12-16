<?php
namespace App\Core {
    class Auth { public static bool $logged=false; public static int $account=0; public static function check(): bool{return self::$logged;} public static function id(): ?int{return self::$logged?self::$account:null;} }
}
namespace App\Services {
    class EnrollmentSuspensionService { public function __construct(\PDO $pdo){} public function processExpired(?int $id=null): void{} }
    class ParQService { public static function assertEligible(int $id):void{} public static function blockReason(?array $record):?string{return null;} public static function summaries(array $ids):array{return array_fill_keys($ids,['eligible'=>true]);} }
}
namespace {
require __DIR__.'/fixtures/enrollment_movement_database.php';
require __DIR__.'/../app/Helpers/functions.php';
require __DIR__.'/../app/Core/Database.php';
require __DIR__.'/../app/Services/CourseEnrollmentService.php';
require __DIR__.'/../app/Services/HealthCertificateRules.php';
require __DIR__.'/../app/Services/EnrollmentOpeningService.php';
require __DIR__.'/../app/Services/AuditLogService.php';
// SQLite não implementa bloqueio de linha; a adaptação existe somente neste teste CLI.
class ConditionQuotaDatabase extends PDO {
    public function prepare(string $query,array $options=[]):PDOStatement|false{$query=str_replace(' FOR UPDATE','',$query);if(str_starts_with(trim($query),'UPDATE '))$query=preg_replace('/ LIMIT 1$/','',$query);return parent::prepare($query,$options);}
}
$source=movementDatabase();$db=new ConditionQuotaDatabase('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
foreach($source->query("SELECT name,sql FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")->fetchAll() as $table){
    $db->exec($table['sql']);foreach($source->query('SELECT * FROM '.$table['name'])->fetchAll() as $row){$stmt=$db->prepare('INSERT INTO '.$table['name'].'('.implode(',',array_keys($row)).') VALUES('.implode(',',array_fill(0,count($row),'?')).')');$stmt->execute(array_values($row));}
}
$db->sqliteCreateFunction('NOW',static fn()=>date('Y-m-d H:i:s'));$db->sqliteCreateFunction('CURDATE',static fn()=>date('Y-m-d'));
(new ReflectionProperty(App\Core\Database::class,'connection'))->setValue(null,$db);
$db->exec("DELETE FROM inscricoes_turma; DELETE FROM turmas_chamadas; DELETE FROM logs_auditoria;
ALTER TABLE turmas ADD COLUMN espaco_treino_id INTEGER DEFAULT 1; ALTER TABLE turmas ADD COLUMN exigir_token_inscricao INTEGER DEFAULT 0; ALTER TABLE turmas ADD COLUMN inscricoes_abertas INTEGER DEFAULT 0; ALTER TABLE turmas ADD COLUMN niveis_aceitos_json TEXT; ALTER TABLE turmas ADD COLUMN regra_atestado_clinico TEXT DEFAULT 'dispensar'; ALTER TABLE turmas ADD COLUMN regra_atestado_dermatologico TEXT DEFAULT 'dispensar';
ALTER TABLE pessoas ADD COLUMN cadastro_completo INTEGER DEFAULT 1;
ALTER TABLE temporadas ADD COLUMN permitir_inscricao_por_cpf INTEGER DEFAULT 1; ALTER TABLE temporadas ADD COLUMN permitir_inscricao_logada INTEGER DEFAULT 1; ALTER TABLE temporadas ADD COLUMN limite_inscricoes_periodo INTEGER DEFAULT 100;
ALTER TABLE cronogramas_modalidade ADD COLUMN data_inicio TEXT DEFAULT '2000-01-01'; ALTER TABLE cronogramas_modalidade ADD COLUMN inscricoes_inicio TEXT DEFAULT '2000-01-01 00:00:00'; ALTER TABLE cronogramas_modalidade ADD COLUMN inscricoes_fim TEXT DEFAULT '2099-12-31 23:59:59'; ALTER TABLE cronogramas_modalidade ADD COLUMN matriculas_inicio TEXT; ALTER TABLE cronogramas_modalidade ADD COLUMN matriculas_fim TEXT; ALTER TABLE cronogramas_modalidade ADD COLUMN permitir_inscricao_periodo_matricula INTEGER DEFAULT 0; ALTER TABLE cronogramas_modalidade ADD COLUMN inscricoes_abertas_inicio TEXT; ALTER TABLE cronogramas_modalidade ADD COLUMN inscricoes_abertas_fim TEXT; ALTER TABLE cronogramas_modalidade ADD COLUMN permitir_multiplas_inscricoes_modalidade INTEGER DEFAULT 0; ALTER TABLE cronogramas_modalidade ADD COLUMN limite_inscricoes_modalidade INTEGER DEFAULT 1; ALTER TABLE cronogramas_modalidade ADD COLUMN data_liberacao_multiplas_inscricoes_modalidade TEXT;
ALTER TABLE modalidades ADD COLUMN tipo_ambiente TEXT DEFAULT 'terrestre';
ALTER TABLE certificados_pessoa ADD COLUMN updated_at TEXT DEFAULT '2026-01-01'; ALTER TABLE certificados_pessoa ADD COLUMN created_at TEXT DEFAULT '2026-01-01';
ALTER TABLE inscricoes_turma ADD COLUMN suspensao_libera_vaga INTEGER DEFAULT 0;
CREATE TABLE espacos_treino(id INTEGER,nome TEXT); INSERT INTO espacos_treino VALUES(1,'Sala');
CREATE TABLE vinculos_responsaveis(responsavel_pessoa_id INTEGER,dependente_pessoa_id INTEGER,data_fim TEXT);
DROP TABLE tokens_inscricao_turma; CREATE TABLE tokens_inscricao_turma(id INTEGER,numero_token TEXT,turma_id INTEGER,cpf TEXT,publico_alvo TEXT,status TEXT,ativo INTEGER,validade TEXT);
UPDATE turmas SET status='processo_inicial', idade_minima=0,idade_maxima=120,vagas_geral=50,vagas_pcd=2,vagas_plm=2,vagas_pvs=2,vagas_espera_geral=20,vagas_espera_pcd=1,vagas_espera_plm=1,vagas_espera_pvs=1;
INSERT INTO tipos_certificados VALUES(1,'pcd'),(2,'plm'),(3,'pvs');");
function quotaCpf(int $number):string{$value=str_pad((string)$number,9,'0',STR_PAD_LEFT);for($length=9;$length<11;$length++){$sum=0;for($i=0;$i<$length;$i++)$sum+=(int)$value[$i]*($length+1-$i);$digit=($sum*10)%11;$value.=$digit===10?'0':(string)$digit;}return $value;}
foreach([101=>'geral',102=>'pcd',103=>'plm',104=>'pvs'] as $id=>$condition){
    $db->prepare('UPDATE pessoas SET cpf=:cpf,eh_pcd=:pcd,eh_plm=:plm,eh_pvs=:pvs WHERE id=:id')->execute([':cpf'=>quotaCpf($id),':pcd'=>(int)($condition==='pcd'),':plm'=>(int)($condition==='plm'),':pvs'=>(int)($condition==='pvs'),':id'=>$id]);
    $db->prepare('INSERT INTO contas(id,cpf) VALUES(:id,:cpf)')->execute([':id'=>$id,':cpf'=>quotaCpf($id)]);
    if($condition!=='geral'){$type=['pcd'=>1,'plm'=>2,'pvs'=>3][$condition];$db->exec("INSERT INTO certificados_pessoa(id,pessoa_id,tipo_certificado_id,status,validade_certificado) VALUES($id,$id,$type,'validado','2099-12-31'); INSERT INTO documentos_certificados VALUES($id,$id);");}
}
$service=new App\Services\CourseEnrollmentService();
function quotaCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function quotaClear():void{global $db;$db->exec('DELETE FROM inscricoes_turma; DELETE FROM logs_auditoria;');}
function quotaEnroll(int $person,string $condition,bool $logged=false):array{global $service;App\Core\Auth::$logged=$logged;App\Core\Auth::$account=$person;return $service->enroll(['turma_id'=>1,'cpf'=>$logged?'':quotaCpf($person),'pessoa_id'=>$logged?$person:0,'flow_token'=>$logged?'':'flow-teste','condicao_inscricao'=>$condition,'publico_alvo'=>'pvs','aceite_termos'=>1,'aceite_edital'=>1]);}
function quotaDenied(callable $action):void{global $db;$before=$db->query('SELECT COUNT(*) FROM inscricoes_turma')->fetchColumn();try{$action();}catch(RuntimeException $e){if($e instanceof PDOException)throw $e;quotaCheck($before===$db->query('SELECT COUNT(*) FROM inscricoes_turma')->fetchColumn(),'Não deve criar inscrição ao rejeitar.');return;}throw new RuntimeException('Inscrição indevida aceita.');}
foreach([false,true] as $logged){
 foreach([101=>'geral',102=>'pcd',103=>'plm',104=>'pvs'] as $id=>$condition){quotaClear();$result=quotaEnroll($id,$condition,$logged);$row=$db->query('SELECT * FROM inscricoes_turma')->fetch();quotaCheck($row['publico_alvo']===$condition && $row['status']==='aguardando_matricula','Usar a cota da pessoa e ignorar cota adulterada.');quotaCheck($row['tipo_inscricao']===($logged?'conta':'cpf'),'Fluxo correto.');}
}
foreach(['pcd','plm','pvs'] as $other){quotaClear();quotaDenied(fn()=>quotaEnroll(101,$other));}
foreach([102,103,104] as $special){quotaClear();quotaDenied(fn()=>quotaEnroll($special,'geral'));}
$db->exec("UPDATE turmas SET idade_minima=7,idade_maxima=8,excecoes_idade_json='{".'"plm":{"enabled":true,"min":0,"max":120}'."}' WHERE id=1");
foreach([false,true] as $logged){quotaClear();quotaEnroll(103,'plm',$logged);$row=$db->query('SELECT * FROM inscricoes_turma')->fetch();quotaCheck($row['publico_alvo']==='plm' && $row['excecao_condicao']==='plm','A exceção de idade não troca a cota.');}
$db->exec('UPDATE turmas SET idade_minima=0,idade_maxima=120,vagas_plm=0,vagas_espera_plm=1 WHERE id=1');
foreach([false,true] as $logged){quotaClear();quotaEnroll(103,'plm',$logged);quotaCheck($db->query('SELECT status FROM inscricoes_turma')->fetchColumn()==='lista_espera','Usar apenas a fila da condição quando cota regular esgotada.');}
$db->exec('UPDATE turmas SET vagas_espera_plm=0 WHERE id=1');foreach([false,true] as $logged){quotaClear();quotaDenied(fn()=>quotaEnroll(103,'plm',$logged));}
$db->exec("UPDATE turmas SET vagas_plm=2,vagas_espera_plm=1 WHERE id=1;UPDATE certificados_pessoa SET status='pendente' WHERE pessoa_id=103;");
foreach([false,true] as $logged){quotaClear();quotaDenied(fn()=>quotaEnroll(103,'plm',$logged));}
$db->exec("UPDATE certificados_pessoa SET status='validado',validade_certificado='2000-01-01' WHERE pessoa_id=103;");
foreach([false,true] as $logged){quotaClear();quotaDenied(fn()=>quotaEnroll(103,'plm',$logged));}
// A conferência no modal logado deve usar a mesma cota da confirmação, inclusive com exceção etária.
quotaClear();$db->exec("UPDATE certificados_pessoa SET validade_certificado='2099-12-31' WHERE pessoa_id=103; UPDATE turmas SET vagas_plm=0,vagas_espera_plm=0,idade_minima=7,idade_maxima=8 WHERE id=1;");
App\Core\Auth::$logged=true;App\Core\Auth::$account=103;
$details=$service->getClassEnrollmentDetails(1);$linked=$details['people'][0];
quotaCheck($linked['publico_alvo']==='plm' && $linked['condicao_excecao_idade']==='plm' && !$linked['elegivel'],'Modal não oferece vagas de outras condições.');
$findClass=new ReflectionMethod(App\Services\CourseEnrollmentService::class,'findClass');
$eligibilityMethod=new ReflectionMethod(App\Services\CourseEnrollmentService::class,'cpfClassEligibility');
$person=$db->query('SELECT * FROM pessoas WHERE id=103')->fetch();$class=$findClass->invoke($service,$db,1);
$eligibility=$eligibilityMethod->invoke($service,$db,$person,$class,'plm');
quotaCheck(!$eligibility['eligible'],'A lista por CPF também deve rejeitar cota esgotada, com vagas gerais livres e exceção etária.');
$db->exec('UPDATE turmas SET vagas_plm=1 WHERE id=1');$class=$findClass->invoke($service,$db,1);
$eligibility=$eligibilityMethod->invoke($service,$db,$person,$class,'plm');
quotaCheck($eligibility['eligible'] && $eligibility['age_exception']==='plm','Liberar exceção etária somente com capacidade da própria condição.');
// Dependentes usam a condição do dependente, e não a condição do titular.
$db->exec('UPDATE turmas SET idade_minima=0,idade_maxima=120 WHERE id=1');App\Core\Auth::$account=101;
$dependent=['turma_id'=>1,'pessoa_id'=>102,'aceite_termos'=>1,'aceite_edital'=>1,'publico_alvo'=>'geral'];
quotaDenied(fn()=>$service->enroll($dependent));
$db->exec('INSERT INTO vinculos_responsaveis VALUES(101,102,NULL)');
$service->enroll($dependent);quotaCheck($db->query('SELECT publico_alvo FROM inscricoes_turma')->fetchColumn()==='pcd','Dependente deve ocupar cota própria.');
quotaClear();quotaDenied(fn()=>$service->enroll($dependent+['cpf'=>quotaCpf(101),'flow_token'=>'flow-teste','condicao_inscricao'=>'geral']));
quotaCheck(!$db->inTransaction(),'Encerrar transações rejeitadas.');
echo "OK: inscrição real por CPF e logada, cotas geral/PCD/PLM/PVS, adulteração, exceção etária, fila da condição, cota esgotada e documento pendente/vencido.\n";
}

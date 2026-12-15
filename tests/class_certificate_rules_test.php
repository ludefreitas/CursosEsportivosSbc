<?php
require __DIR__.'/fixtures/enrollment_movement_database.php';
require __DIR__.'/../app/Helpers/functions.php';
require __DIR__.'/../app/Core/Database.php';
require __DIR__.'/../app/Core/Auth.php';
require __DIR__.'/../app/Services/AuditLogService.php';
require __DIR__.'/../app/Services/ClassCertificateRuleService.php';
$db=movementDatabase();
$db->exec("ALTER TABLE turmas ADD COLUMN regra_atestado_clinico TEXT DEFAULT 'global'; ALTER TABLE turmas ADD COLUMN regra_atestado_dermatologico TEXT DEFAULT 'global'; ALTER TABLE turmas ADD COLUMN espaco_treino_id INTEGER DEFAULT 1; ALTER TABLE modalidades ADD COLUMN tipo_ambiente TEXT DEFAULT 'terrestre'; CREATE TABLE espacos_treino(id INTEGER,nome TEXT); INSERT INTO espacos_treino VALUES(1,'Sala');");
(new ReflectionProperty(App\Core\Database::class,'connection'))->setValue(null,$db);
$_SESSION['account_id']=10;
$s=new App\Services\ClassCertificateRuleService();
function checkCertificate($value,$message){if(!$value)throw new RuntimeException($message);}
function deniedCertificate($action){try{$action();}catch(RuntimeException $e){return;}throw new RuntimeException('Operacao indevida aceita');}
checkCertificate(count($s->listClasses())===4,'Lista admin');
checkCertificate(count($s->listClasses(11))===1,'Lista auxiliar');
checkCertificate(count($s->listClasses(99))===0,'Lista sem acesso');
checkCertificate($s->listClasses(10)[0]['dias_semana_descricao']==='Terça-feira e Quinta-feira','Dias da turma');
$before=$db->query('SELECT * FROM turmas WHERE id=1')->fetch();
$s->change(1,'clinico','dispensar','global',10,false);
$after=$db->query('SELECT * FROM turmas WHERE id=1')->fetch();
checkCertificate($after['regra_atestado_clinico']==='dispensar','Persistir');
$after['regra_atestado_clinico']=$before['regra_atestado_clinico'];checkCertificate($after===$before,'Alterar somente campo escolhido');
$s->change(1,'clinico','dispensar','global',10,false);
checkCertificate($db->query('SELECT COUNT(*) FROM logs_auditoria')->fetchColumn()==1,'Idempotencia');
$s->change(1,'dermatologico','exigir','global',11,false);
deniedCertificate(fn()=>$s->change(2,'clinico','dispensar','global',10,false));
deniedCertificate(fn()=>$s->change(1,'clinico','exigir','global',10,false));
deniedCertificate(fn()=>$s->change(1,'invalido','exigir','global',10,true));
deniedCertificate(fn()=>$s->change(999,'clinico','exigir','global',10,true));
$s->change(2,'clinico','exigir','global',40,true);
$db->exec('DROP TABLE logs_auditoria');
deniedCertificate(fn()=>$s->change(2,'clinico','dispensar','exigir',40,true));
checkCertificate($db->query('SELECT regra_atestado_clinico FROM turmas WHERE id=2')->fetchColumn()==='exigir','Rollback auditoria');
checkCertificate(!$db->inTransaction(),'Transacao encerrada');
echo "OK: listagem, permissoes, persistencia exclusiva, auditoria, concorrencia, idempotencia e rollback.\n";

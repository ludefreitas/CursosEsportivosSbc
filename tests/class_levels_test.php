<?php
require __DIR__.'/fixtures/enrollment_movement_database.php';
require __DIR__.'/../app/Helpers/functions.php';
require __DIR__.'/../app/Core/Database.php';
require __DIR__.'/../app/Core/Auth.php';
require __DIR__.'/../app/Services/AuditLogService.php';
require __DIR__.'/../app/Services/ClassCertificateRuleService.php';
require __DIR__.'/../app/Services/ClassLevelService.php';
$db=movementDatabase();
$db->exec("ALTER TABLE turmas ADD COLUMN niveis_aceitos_json TEXT; ALTER TABLE turmas ADD COLUMN espaco_treino_id INTEGER DEFAULT 1; ALTER TABLE modalidades ADD COLUMN tipo_ambiente TEXT DEFAULT 'terrestre'; CREATE TABLE espacos_treino(id INTEGER,nome TEXT); INSERT INTO espacos_treino VALUES(1,'Sala');");
(new ReflectionProperty(App\Core\Database::class,'connection'))->setValue(null,$db);
$_SESSION['account_id']=10;
$s=new App\Services\ClassLevelService();
function levelCheck($ok,$message){if(!$ok)throw new RuntimeException($message);}
function levelDenied($action){try{$action();}catch(RuntimeException $e){return;}throw new RuntimeException('Alteração indevida aceita.');}
levelCheck(count($s->listClasses())===4 && count($s->listClasses(11))===1 && $s->listClasses(99)===[],'Escopo da listagem.');
$before=$db->query('SELECT * FROM turmas WHERE id=1')->fetch();
$rule=$s->change(1,['intermediario','iniciante'],[],10,false);
levelCheck($rule['niveis_aceitos']===['iniciante','intermediario'],'Normalizar ordem dos níveis.');
$after=$db->query('SELECT * FROM turmas WHERE id=1')->fetch();
levelCheck(json_decode($after['niveis_aceitos_json'],true)===['iniciante','intermediario'],'Persistência.');
$after['niveis_aceitos_json']=$before['niveis_aceitos_json'];levelCheck($after===$before,'Alterar exclusivamente os níveis.');
$s->change(1,['iniciante','intermediario'],[],10,false);
levelCheck($db->query('SELECT COUNT(*) FROM logs_auditoria')->fetchColumn()==1,'Idempotência sem auditoria duplicada.');
levelDenied(fn()=>$s->change(1,['avancado'],[],10,false));
levelDenied(fn()=>$s->change(2,['iniciante'],[],10,false));
levelDenied(fn()=>$s->change(999,[],[],10,true));
foreach([['inexistente'],[['iniciante']],['x'=>'iniciante'],'iniciante',null] as $invalid)levelDenied(fn()=>$s->change(1,$invalid,[],10,true));
$rule=$s->change(1,[],['intermediario','iniciante'],11,false);
levelCheck($rule['niveis_aceitos_descricao']==='Sem limitação de nível','Auxiliar pode remover limitação.');
$s->change(2,['treinamento'],[],40,true);
levelCheck($s->listClasses()[1]['niveis_aceitos']===['treinamento'],'Listagem deve usar valor persistido.');
$db->exec('DROP TABLE logs_auditoria');
levelDenied(fn()=>$s->change(2,[],['treinamento'],40,true));
levelCheck($db->query('SELECT niveis_aceitos_json FROM turmas WHERE id=2')->fetchColumn()==='["treinamento"]','Rollback da alteração quando auditoria falha.');
levelCheck(!$db->inTransaction(),'Encerrar transações com falha.');
echo "OK: listagem, múltiplos níveis, sem limitação, principal/auxiliar/admin, bloqueios, concorrência, auditoria e rollback.\n";

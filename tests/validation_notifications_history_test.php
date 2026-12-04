<?php
namespace App\Core {
 class Database { public static \PDO $pdo; public static function connection(): \PDO { return self::$pdo; } }
}
namespace {
 require __DIR__.'/../app/Services/NotificationService.php';
 class NotificationTestPdo extends PDO {
  public array $queries=[];
  public function prepare(string $query, array $options=[]): PDOStatement|false {
   $this->queries[]=$query;
   $query=str_replace("GROUP_CONCAT(DISTINCT aluno.nome_completo ORDER BY aluno.nome_completo SEPARATOR '||')",'GROUP_CONCAT(DISTINCT aluno.nome_completo)',$query);
   return parent::prepare($query,$options);
  }
 }
 function verify($value,$message){if(!$value)throw new RuntimeException($message);}
 $db=new NotificationTestPdo('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);\App\Core\Database::$pdo=$db;
 $db->exec("CREATE TABLE notificacoes(id INTEGER, tipo TEXT,autor_conta_id INTEGER,atestado_id INTEGER,condicao_slug TEXT,assunto TEXT,mensagem TEXT,created_at TEXT);
 CREATE TABLE notificacoes_destinatarios(id INTEGER,notificacao_id INTEGER,pessoa_id INTEGER,destinatario_conta_id INTEGER,created_at TEXT,visualizada_em TEXT,arquivada_em TEXT);
 CREATE TABLE contas(id INTEGER,cpf TEXT);
 CREATE TABLE pessoas(id INTEGER,cpf TEXT,nome_completo TEXT);
 INSERT INTO contas VALUES(7,'777'),(8,'888'),(9,'999');
 INSERT INTO pessoas VALUES(1,'111','Ana'),(2,'222','Bruno'),(7,'777','Professor'),(8,'888','Admin'),(9,'999','Responsável');
 INSERT INTO notificacoes VALUES
 (1,'condicao',7,NULL,'pcd','Assunto','Mensagem','2026-11-30'),(2,'condicao',8,NULL,'pcd','Assunto','Mensagem','2026-11-30'),
 (3,'condicao',7,NULL,'pvs','Assunto','Mensagem','2026-11-30'),(4,'condicao',7,NULL,'pcd','Assunto','Mensagem','2026-11-30'),
 (5,'atestado',7,10,NULL,'Assunto','Mensagem','2026-11-30'),(6,'atestado',7,11,NULL,'Assunto','Mensagem','2026-11-30'),(7,'atestado',7,10,NULL,'Assunto','Mensagem','2026-11-30');
 INSERT INTO notificacoes_destinatarios VALUES(1,1,1,9,'2026-11-30',NULL,NULL),(2,2,1,9,'2026-11-30','2026-11-30','2026-11-30'),(3,3,1,9,'2026-11-30',NULL,NULL),(4,4,2,9,'2026-11-30',NULL,NULL),(5,5,1,9,'2026-11-30',NULL,NULL),(6,6,1,9,'2026-11-30',NULL,NULL),(7,7,2,9,'2026-11-30',NULL,NULL)");
 $service=new \App\Services\NotificationService();$admin=[['slug'=>'admin']];$teacher=[['slug'=>'teacher']];
 $records=[['tipo'=>'condicao','pessoa_id'=>1,'condicao_slug'=>'pcd'],['tipo'=>'condicao','pessoa_id'=>1,'condicao_slug'=>'plm'],['tipo'=>'atestado','pessoa_id'=>1,'atestado_id'=>10]];
 $counts=$service->validationNotificationCounts(8,$admin,$records);
 verify($counts===['condicao:1:pcd'=>2,'condicao:1:plm'=>0,'atestado:1:10'=>1],'Contagens devem separar pessoa, condição e atestado, incluindo notificações arquivadas');
 verify($service->validationNotificationCounts(7,$teacher,$records)['condicao:1:pcd']===1,'Professor só consulta próprios envios');
 $history=$service->sentHistory(8,$admin,['pessoa_id'=>1,'tipo'=>'condicao','condicao_slug'=>'pcd']);
 verify($history['pagination']['total']===2,'Histórico da solicitação deve corresponder à contagem');
 verify(count($history['items'][0]['entregas'])===1,'Detalhes de destinatário disponíveis');
 $own=$service->sentHistory(7,$teacher,['pessoa_id'=>1,'tipo'=>'condicao','condicao_slug'=>'pcd','autor_id'=>8]);
 verify($own['pagination']['total']===1,'Filtro forjado não pode ampliar permissão');
 verify($service->sentHistory(8,$admin,['pessoa_id'=>1,'tipo'=>'atestado','atestado_id'=>10])['pagination']['total']===1,'Separar atestados distintos');
 try{$service->validationNotificationCounts(1,[],$records);throw new LogicException('Acesso indevido');}catch(RuntimeException $e){}
 $db->exec("INSERT INTO notificacoes VALUES
 (8,'pessoa',7,NULL,NULL,'Cadastro','Mensagem','2026-12-04'),
 (9,'correcao_documento',8,NULL,NULL,'Novo documento','Mensagem','2026-12-04'),
 (10,'pessoa',8,NULL,NULL,'Outra pessoa','Mensagem','2026-12-04');
 INSERT INTO notificacoes_destinatarios VALUES
 (8,8,1,9,'2026-12-04',NULL,NULL),(9,9,1,9,'2026-12-04','2026-12-04','2026-12-04'),
 (10,10,2,9,'2026-12-04',NULL,NULL),(11,8,1,8,'2026-12-04',NULL,NULL)");
 $corrections=[['tipo'=>'correcao','pessoa_id'=>1],['tipo'=>'correcao','pessoa_id'=>3]];
 verify($service->validationNotificationCounts(8,$admin,$corrections)===['correcao:1:'=>2,'correcao:3:'=>0],'Cadastro e novo documento somados por pessoa, sem duplicar destinatários ou incluir condições');
 verify($service->validationNotificationCounts(7,$teacher,$corrections)['correcao:1:']===1,'Correções respeitam o autor para professores');
 verify($service->sentHistory(8,$admin,['pessoa_id'=>1,'tipo'=>'correcao'])['pagination']['total']===2,'Histórico de correção corresponde à contagem');
 verify($service->sentHistory(7,$teacher,['pessoa_id'=>1,'tipo'=>'correcao'])['pagination']['total']===1,'Histórico de correção respeita permissões');
 foreach($db->queries as $query)verify(str_starts_with($query,'SELECT '),'Consulta do histórico não pode escrever no banco');
 echo "Notificações por solicitação: contagens, isolamento, permissões e consulta sem escrita OK.\n";
}

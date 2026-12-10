<?php
namespace App\Services {
    class AuditLogService { public static array $records=[]; public static function record(...$args): void { self::$records[]=$args; } }
}
namespace {
require __DIR__.'/../app/Core/Database.php';
require __DIR__.'/../app/Services/IdentityCorrectionService.php';
require __DIR__.'/../app/Services/NotificationService.php';
class CorrectionTestPDO extends PDO {
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        return parent::prepare(str_replace(' FOR UPDATE','',$query),$options);
    }
}
function check($value,string $message): void { if(!$value)throw new RuntimeException($message); }
$db=new CorrectionTestPDO('sqlite::memory:');
$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->sqliteCreateFunction('NOW',static fn()=>date('Y-m-d H:i:s'),0);
(new ReflectionProperty(App\Core\Database::class,'connection'))->setValue(null,$db);
$db->exec('CREATE TABLE pessoas(id INTEGER PRIMARY KEY,cpf TEXT,nome_completo TEXT,data_nascimento TEXT);
CREATE TABLE contas(id INTEGER PRIMARY KEY,cpf TEXT,ativo INTEGER);
CREATE TABLE vinculos_responsaveis(id INTEGER PRIMARY KEY,responsavel_pessoa_id INTEGER,dependente_pessoa_id INTEGER,data_fim TEXT);
CREATE TABLE solicitacoes_correcao_dados(id INTEGER PRIMARY KEY,pessoa_id INTEGER,solicitante_conta_id INTEGER,campo TEXT,status TEXT,revisao INTEGER,valor_solicitado TEXT,motivo_encerramento TEXT,concluido_em TEXT,criado_em TEXT);
CREATE TABLE notificacoes(id INTEGER PRIMARY KEY,autor_conta_id INTEGER,tipo TEXT,assunto TEXT,mensagem TEXT,orientacao_tipo TEXT,orientacao_texto TEXT,orientacao_url TEXT,turma_id INTEGER,atestado_id INTEGER,condicao_slug TEXT,contexto_json TEXT);
CREATE TABLE notificacoes_destinatarios(id INTEGER PRIMARY KEY,notificacao_id INTEGER,pessoa_id INTEGER,inscricao_id INTEGER,agendamento_id INTEGER,status_inscricao_envio TEXT,destinatario_conta_id INTEGER);');
$db->exec("INSERT INTO pessoas VALUES(1,'cpf-titular','Titular','1990-01-01'),(2,'cpf-antigo-dependente','Nome confidencial','2015-01-01'); INSERT INTO contas VALUES(10,'cpf-titular',0)");
$insert=$db->prepare("INSERT INTO solicitacoes_correcao_dados(id,pessoa_id,solicitante_conta_id,campo,status,revisao,valor_solicitado,criado_em) VALUES(?,2,10,'data_nascimento',?,1,'2016-01-01','2026-12-10')");
$service=new App\Services\IdentityCorrectionService();
$original=$db->query('SELECT * FROM pessoas ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$insert->execute([1,'em_analise']);$service->decline(1,1,99);
$row=$db->query('SELECT * FROM solicitacoes_correcao_dados WHERE id=1')->fetch(PDO::FETCH_ASSOC);
check($row['status']==='nao_realizada' && $row['concluido_em']!==null,'Novo status e data de encerramento');
check(str_contains($row['motivo_encerramento'],'inativa e não possui mais vínculo'),'Motivo automático dos dois impedimentos');
check($original===$db->query('SELECT * FROM pessoas ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Não alterar nenhum dado pessoal');
$notice=$db->query('SELECT * FROM notificacoes')->fetch(PDO::FETCH_ASSOC);
$recipient=$db->query('SELECT * FROM notificacoes_destinatarios')->fetch(PDO::FETCH_ASSOC);
check((int)$recipient['destinatario_conta_id']===10 && (int)$recipient['pessoa_id']===1,'Aviso direto à conta original, associado ao próprio titular');
check(!str_contains(json_encode($notice),'Nome confidencial') && !str_contains(json_encode($notice),'cpf-antigo-dependente'),'Não expor dados do antigo dependente');
check(json_decode($notice['contexto_json'],true)['solicitacao_correcao_id']===1,'Identificar pedido no contexto de auditoria');
try{$service->decline(1,1,99);throw new RuntimeException('Repetição aceita');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'mudou'),'Bloquear repetição');}
check((int)$db->query('SELECT COUNT(*) FROM notificacoes')->fetchColumn()===1,'Sem aviso duplicado');
$db->exec('UPDATE contas SET ativo=1');$insert->execute([2,'recebido']);$service->decline(2,1,99);
check(str_contains($db->query('SELECT motivo_encerramento FROM solicitacoes_correcao_dados WHERE id=2')->fetchColumn(),'não possui mais vínculo'),'Detectar perda de vínculo com conta ativa');
$db->exec('INSERT INTO vinculos_responsaveis VALUES(1,1,2,NULL)');$insert->execute([3,'aguardando_documento']);
try{$service->decline(3,1,99);throw new RuntimeException('Motivo vazio aceito');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'Informe o motivo'),'Exigir motivo quando não há impedimento de conta/vínculo');}
check($db->query('SELECT status FROM solicitacoes_correcao_dados WHERE id=3')->fetchColumn()==='aguardando_documento','Falha preserva estado');
$service->decline(3,1,99,'O documento não comprova a alteração solicitada.');
check($db->query('SELECT status FROM solicitacoes_correcao_dados WHERE id=3')->fetchColumn()==='nao_realizada','Permitir decisão administrativa com motivo');
$insert->execute([4,'recebido']);
try{$service->decline(4,2,99,'Teste');throw new RuntimeException('Revisão antiga aceita');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'mudou'),'Bloquear revisão divergente');}
// Falha ao registrar a entrega deve desfazer também status e notificação.
$db->exec("CREATE TRIGGER falha_entrega BEFORE INSERT ON notificacoes_destinatarios BEGIN SELECT RAISE(ABORT,'Falha simulada na entrega'); END;");
$before=(int)$db->query('SELECT COUNT(*) FROM notificacoes')->fetchColumn();
try{$service->decline(4,1,99,'Não foi possível comprovar o dado.');throw new RuntimeException('Falha de entrega ignorada');}catch(PDOException $e){}
check($db->query('SELECT status FROM solicitacoes_correcao_dados WHERE id=4')->fetchColumn()==='recebido','Rollback do encerramento');
check((int)$db->query('SELECT COUNT(*) FROM notificacoes')->fetchColumn()===$before,'Rollback da notificação');
check($original===$db->query('SELECT * FROM pessoas ORDER BY id')->fetchAll(PDO::FETCH_ASSOC),'Cadastro preservado em todos os cenários');
// Renderiza a fila e o modal reais para a verificação de interação em navegador.
if (!defined('ROOT_PATH')) define('ROOT_PATH', dirname(__DIR__));
function e($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url($s): string { return $s; }
function format_cpf($s): string { return $s; }
$identityCorrections=[['id'=>1,'pessoa_id'=>2,'campo'=>'data_nascimento','status'=>'em_analise','criado_em'=>'2026-12-10 10:00:00','revisao'=>1,'nome_completo'=>'Pessoa de teste','solicitante'=>'Responsável de teste','valor_solicitado'=>'2016-01-01','pedidos_anteriores'=>0,'motivo_encerramento'=>null]];
ob_start(); require ROOT_PATH.'/app/Views/admin/partials/identity_correction_panel.php'; $fixture=ob_get_clean();
if (!str_contains($fixture,'data-correction-decline') || !str_contains($fixture,'Não realizada')) throw new RuntimeException('Ação e filtro do novo status devem aparecer');
file_put_contents(ROOT_PATH.'/tmp/identity-correction-decline-fixture.html',$fixture);
echo "OK: conta inativa, vínculo encerrado, motivo obrigatório, status terminal, revisões, notificação privada e rollback sem alterar pessoas.\n";
}

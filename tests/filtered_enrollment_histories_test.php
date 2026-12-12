<?php
require __DIR__.'/dashboard_booking_history_test.php';
require __DIR__.'/../app/Core/Auth.php';
require __DIR__.'/../app/Services/AdminService.php';
require __DIR__.'/../app/Services/CourseEnrollmentService.php';
$_SESSION['account_id']=1;
$db->exec('CREATE TABLE temporadas(id INTEGER PRIMARY KEY,nome TEXT,data_inicio TEXT);
CREATE TABLE turmas(id INTEGER PRIMARY KEY,temporada_id INTEGER,nome TEXT,observacao TEXT,modalidade_id INTEGER,local_treino_id INTEGER,espaco_treino_id INTEGER,dias_semana TEXT,hora_inicio TEXT,hora_fim TEXT);
CREATE TABLE modalidades(id INTEGER PRIMARY KEY,nome TEXT);
CREATE TABLE espacos_treino(id INTEGER PRIMARY KEY,nome TEXT);
CREATE TABLE inscricoes_turma(id INTEGER PRIMARY KEY,pessoa_id INTEGER,turma_id INTEGER,status TEXT,created_at TEXT,updated_at TEXT);
CREATE TABLE inscricoes_turma_historico(inscricao_turma_id INTEGER,status_novo TEXT,criado_em TEXT);');
$db->exec("INSERT INTO temporadas VALUES(10,'Temporada 2025','2025-01-01'),(20,'Temporada 2026','2026-01-01'),(30,'Temporada alheia','2024-01-01'),(40,'Vínculo encerrado','2023-01-01');
INSERT INTO modalidades VALUES(1,'Natação');INSERT INTO locais_treino VALUES(1,'Centro','Centro completo');INSERT INTO espacos_treino VALUES(1,'Piscina');
INSERT INTO turmas VALUES(1,10,'Turma A','Observação',1,1,1,'[2]','09:00','10:00'),(2,20,'Turma B','',1,1,1,'[2]','10:00','11:00'),(3,30,'Outra turma','',1,1,1,'[2]','10:00','11:00'),(4,40,'Antiga turma','',1,1,1,'[2]','10:00','11:00');
INSERT INTO inscricoes_turma VALUES(1,1,1,'matriculada','2025-01-01',NULL),(2,2,2,'lista_espera','2026-01-01',NULL),(3,3,3,'matriculada','2024-01-01',NULL),(4,4,4,'matriculada','2023-01-01',NULL),(5,1,2,'matriculada','2026-01-01',NULL)");
function checkHistory($condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
class FilteredEnrollmentService extends App\Services\CourseEnrollmentService {
 public array $loads=[];
 public function listForAuthenticatedAccount(int $seasonId=0): array {
  $this->loads[]=$seasonId;
  return [['id'=>5,'numero_ordem'=>1,'nome_completo'=>'Pessoa de teste','data_nascimento'=>'1990-01-01','turma_id'=>2,'turma_nome'=>'Turma B','modalidade_nome'=>'Natação','temporada_nome'=>'Temporada 2026','temporada_id'=>$seasonId,'local_nome'=>'Centro','status'=>'matriculada','status_label'=>'Matriculada','possui_frequencia'=>false,'created_at'=>'2026-01-01','proximas_acoes'=>[]]];
 }
}
$service=new FilteredEnrollmentService();$initial=$service->dashboardEnrollments(0);
checkHistory($initial['enrollments']===[]&&$initial['season']===0&&$service->loads===[],'Sem temporada não consultar registros detalhados');
checkHistory(array_keys($initial['seasons'])===[20,10],'Filtros não expõem outra conta nem vínculo encerrado');
$selected=$service->dashboardEnrollments(20);checkHistory($service->loads===[20]&&count($selected['enrollments'])===1,'Buscar somente a temporada escolhida');
$invalid=$service->dashboardEnrollments(30);checkHistory($invalid['enrollments']===[]&&$invalid['season']===0,'Recusar temporada fora do escopo');
checkHistory($service->dashboardEnrollments(0,2)['season']===20,'Preservar acesso explícito por inscrição destacada');
checkHistory($service->dashboardEnrollments(0,3)['season']===0,'Destaque não pode sair do escopo');
$admin=new App\Services\AdminService();$adminInitial=$admin->personEnrollmentHistory(1);
checkHistory($adminInitial['enrollments']===[]&&$adminInitial['season']===0,'Admin inicialmente sem registros');
checkHistory(array_column($admin->personEnrollmentHistory(1,10)['enrollments'],'id')===[1],'Admin filtra pessoa e temporada no SQL');
checkHistory($admin->personEnrollmentHistory(1,30)['enrollments']===[],'Temporada inválida não carrega todas');
function e($s): string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function url($s): string{return $s;}
function format_birth_date_with_age($s): string{return $s??'-';}
$render=static function($history){$courseEnrollmentHistory=$history;ob_start();require __DIR__.'/../app/Views/dashboard/partials/course_enrollment_rows.php';return (string)ob_get_clean();};
$emptyHtml=$render($initial);$selectedHtml=$render($selected);
checkHistory(!str_contains($emptyHtml,'data-dashboard-enrollment-id='),'Painel vazio até selecionar temporada');
checkHistory(str_contains($selectedHtml,'compact-history-list')&&!str_contains($selectedHtml,'<thead>')&&!str_contains($selectedHtml,'<th>'),'Uma coluna sem cabeçalhos');
foreach(['Ver detalhes','Declaração','data-dashboard-enrollment-cancel'] as $needle)checkHistory(str_contains($selectedHtml,$needle),'Preservar ação: '.$needle);
file_put_contents(__DIR__.'/../tmp/filtered-enrollment-fixtures.json',json_encode(['initial'=>$adminInitial,'season10'=>$admin->personEnrollmentHistory(1,10),'season20'=>$admin->personEnrollmentHistory(1,20),'dashboardInitial'=>$emptyHtml,'dashboard20'=>$selectedHtml],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
echo "OK: inscrições aguardam temporada; escopo, filtro SQL, destaque autorizado, layout compacto e ações preservadas.\n";

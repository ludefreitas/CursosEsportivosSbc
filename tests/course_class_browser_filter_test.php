<?php
require __DIR__.'/../app/Services/CourseClassBrowserFilter.php';
use App\Services\CourseClassBrowserFilter;
function browserCheck(bool $ok, string $message): void { if (!$ok) throw new RuntimeException($message); }
$classes = [
 ['id'=>1,'temporada_id'=>1,'local_treino_id'=>10,'local_nome'=>'Alves Dias','modalidade_id'=>20,'modalidade_nome'=>'Alongamento'],
 ['id'=>2,'temporada_id'=>1,'local_treino_id'=>10,'local_nome'=>'Alves Dias','modalidade_id'=>21,'modalidade_nome'=>'Ginástica'],
 ['id'=>3,'temporada_id'=>1,'local_treino_id'=>11,'local_nome'=>'Orquídeas','modalidade_id'=>20,'modalidade_nome'=>'Alongamento'],
 ['id'=>4,'temporada_id'=>2,'local_treino_id'=>12,'local_nome'=>'Outro','modalidade_id'=>22,'modalidade_nome'=>'Outra'],
];
$r=CourseClassBrowserFilter::filter($classes,'turmas-locais',1,10,0);
browserCheck(array_keys($r['secondary_groups'])===[20,21] && $r['classes']===[], 'Local deve listar apenas suas modalidades e aguardar seleção.');
$r=CourseClassBrowserFilter::filter($classes,'turmas-locais',1,10,20);
browserCheck(array_column($r['classes'],'id')===[1],'Filtro local e modalidade incorreto.');
$r=CourseClassBrowserFilter::filter($classes,'turmas',1,20,0);
browserCheck(array_keys($r['secondary_groups'])===[10,11] && $r['classes']===[], 'Modalidade deve listar seus locais e aguardar seleção.');
$r=CourseClassBrowserFilter::filter($classes,'turmas',1,20,11);
browserCheck(array_column($r['classes'],'id')===[3], 'Filtro modalidade e local incorreto.');
$r=CourseClassBrowserFilter::filter($classes,'turmas-locais',1,12,22);
browserCheck($r['secondary_groups']===[] && $r['classes']===[], 'Não deve misturar temporadas.');
$r=CourseClassBrowserFilter::filter($classes,'turmas',1,21,11);
browserCheck($r['classes']===[], 'Não deve aceitar local sem turmas da modalidade.');
echo "Turmas: filtros encadeados por local/modalidade e isolamento por temporada OK.\n";

// Principal e auxiliar devem aparecer uma única vez por turma; papéis são independentes.
$staffClasses = [
 ['id'=>10,'temporada_id'=>1,'professor_conta_id'=>100,'professores_ids'=>[100,101],'estagiarios_ids'=>[200]],
 ['id'=>11,'temporada_id'=>1,'professor_conta_id'=>101,'professores_ids'=>[],'estagiarios_ids'=>[100]],
 ['id'=>12,'temporada_id'=>2,'professor_conta_id'=>102,'professores_ids'=>[101],'estagiarios_ids'=>[201]],
];
$names=[100=>'Zélia',101=>'Ana',102=>'Outro',200=>'João',201=>'Outra'];
$r=CourseClassBrowserFilter::filter($staffClasses,'turmas-professor',1,1,0,$names);
browserCheck($r['groups']===[1=>'Professor',2=>'Estagiário'] && array_keys($r['secondary_groups'])===[101,100] && $r['classes']===[], 'Vínculos e nomes da temporada em ordem.');
$r=CourseClassBrowserFilter::filter($staffClasses,'turmas-professor',1,1,101,$names);
browserCheck(array_column($r['classes'],'id')===[10,11], 'Incluir professor principal e auxiliar sem duplicar.');
$r=CourseClassBrowserFilter::filter($staffClasses,'turmas-professor',1,2,100,$names);
browserCheck(array_column($r['classes'],'id')===[11], 'Não confundir professor e estagiário da mesma conta.');
$r=CourseClassBrowserFilter::filter($staffClasses,'turmas-professor',1,2,201,$names);
browserCheck($r['classes']===[], 'Não misturar estagiários de temporadas diferentes.');
$r=CourseClassBrowserFilter::filter($staffClasses,'turmas-professor',1,99,101,$names);
browserCheck($r['classes']===[] && $r['secondary_groups']===[], 'Bloquear vínculo inválido.');
echo "Turmas por professor: principal, auxiliar, estagiário, ordenação e isolamento OK.\n";
require __DIR__.'/../app/Core/Database.php';
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
$db->exec("CREATE TABLE contas(id INTEGER,cpf TEXT,ativo INTEGER); CREATE TABLE pessoas(cpf TEXT,nome_completo TEXT); CREATE TABLE turmas(professor_conta_id INTEGER); CREATE TABLE turmas_professores(professor_conta_id INTEGER); CREATE TABLE turmas_estagiarios(estagiario_conta_id INTEGER);
INSERT INTO contas VALUES(1,'1',1),(2,'2',0),(3,'3',1),(4,'4',1); INSERT INTO pessoas VALUES('1','Principal'),('2','Auxiliar inativo'),('3','Estagiário'),('4','Sem turma'); INSERT INTO turmas VALUES(1); INSERT INTO turmas_professores VALUES(1),(2); INSERT INTO turmas_estagiarios VALUES(3);");
(new ReflectionProperty(App\Core\Database::class,'connection'))->setValue(null,$db);
$staff=CourseClassBrowserFilter::staffNames();
browserCheck(count($staff)===3 && $staff[2]==='Auxiliar inativo' && $staff[3]==='Estagiário','Resolver nomes dos vínculos, inclusive históricos de contas inativas.');
echo "Nomes da equipe por consulta somente de leitura OK.\n";

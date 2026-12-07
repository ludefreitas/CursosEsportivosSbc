<?php
require __DIR__.'/fixtures/agenda_chart_database.php';
require __DIR__.'/../app/Services/AgendaChartService.php';
if (($argv[1]??'')==='--database') {createAgendaChartDatabase('sqlite:'.$argv[2]);exit;}
use App\Services\AgendaChartService;
function agendaExpect(bool $pass,string $message): void {if(!$pass)throw new RuntimeException($message);}
$db=createAgendaChartDatabase();$service=new AgendaChartService($db,new DateTimeImmutable('2026-10-25 12:00:00'));
$db->exec('ALTER TABLE horarios_semanais ADD COLUMN professor_conta_id INTEGER;
    UPDATE horarios_semanais SET professor_conta_id = CASE id WHEN 1 THEN 101 ELSE 102 END;
    CREATE TABLE horarios_semanais_professores (horario_semanal_id INTEGER, professor_conta_id INTEGER);
    INSERT INTO horarios_semanais_professores VALUES (1,101),(1,103)');
$db->exec('PRAGMA query_only=ON');
$f=['from'=>'2026-10-01','to'=>'2026-10-31'];$r=$service->report($f);$t=$r['totals'];
agendaExpect($r['booking_creation']['total']===8 && $r['booking_creation']['weekdays'][4]['count']===3 && $r['booking_creation']['weekdays'][5]['count']===5, 'Criação na sexta e no sábado, sem confundir com a sessão de segunda-feira.');
agendaExpect($r['booking_creation']['weekdays'][4]['cancelled']===1 && count($r['booking_creation']['weekdays'])===7, 'Incluir cancelados na procura e dias com zero reservas.');
agendaExpect(count($r['booking_creation']['hours'])===24 && $r['booking_creation']['hours'][9]['count']===5 && $r['booking_creation']['hours'][18]['count']===3, 'Agrupar pelo horário da criação, não pelo horário de treino.');
$createdOnly=$service->report(['from'=>'2026-11-01','to'=>'2026-11-01','created_from'=>'2026-10-01','created_to'=>'2026-10-31']);
agendaExpect($createdOnly['booking_creation']['total']===8 && $createdOnly['totals']['reserved']===0, 'Intervalo de criação independente das datas da sessão.');
agendaExpect($t['offered']===66 && $t['sessions']===8 && $t['closed']===2,'Oferta por ocorrência, sessões vazias e exclusão de fechamentos/suspensões.');
agendaExpect($t['reserved']===7 && $t['present']===3 && $t['absent']===1 && $t['justified']===1 && $t['cancelled']===1,'Reconciliação de status.');
agendaExpect($t['pending']===1 && $t['future']===1 && $t['attendance']===60.0 && $t['occupancy']===10.6,'Denominadores e cobertura da chamada.');
agendaExpect($t['available']===59 && $t['called']===5,'Disponibilidade separada da frequência.');
$pcd=$service->report($f+['public'=>'pcd']);agendaExpect($pcd['totals']['offered']===6 && $pcd['totals']['reserved']===1,'Público.');
$status=$service->report($f+['status'=>'falta']);agendaExpect($status['totals']['selected']===1 && $status['totals']['offered']===66 && $status['totals']['reserved']===7,'Filtro de status não altera denominador.');
agendaExpect($status['booking_creation']===$r['booking_creation'], 'Mudança de status não apaga a atividade de criação.');
$future=$service->report(['from'=>'2026-10-26','to'=>'2026-10-31']);agendaExpect($future['totals']['future']===1 && $future['totals']['absent']===0 && $future['totals']['pending']===0 && $future['totals']['attendance']===null,'Futuro não é falta.');
$special=$service->report($f+['type'=>'special']);agendaExpect(!$special['attendance_available'] && $special['totals']['offered']===32 && $special['totals']['unassessed']===1 && $special['totals']['future']===1 && $special['totals']['cancelled']===1,'Especiais sem chamada.');
agendaExpect($special['booking_creation']['total']===3 && $special['booking_creation']['weekdays'][4]['count']===3, 'Criação dos especiais na sexta-feira, independente da data do evento.');
agendaExpect($special['booking_creation']['hours'][10]['count']===3, 'Horário de criação dos especiais.');
$filtered=$service->report($f+['locations'=>['1'],'modalities'=>['1'],'spaces'=>['1'],'hour'=>'08:00','weekday'=>'1','period'=>'manha']);agendaExpect($filtered['totals']['offered']===42 && $filtered['totals']['sessions']===4,'Combinação dos filtros.');
$comparison=$service->report($f+['compare'=>'1']);agendaExpect($comparison['comparison']['to']==='2026-09-30' && $comparison['comparison']['from']==='2026-08-31','Comparação de intervalos inclusivos.');
$principal = new AgendaChartService($db, new DateTimeImmutable('2026-10-25 12:00:00'), 101);
$auxiliar = new AgendaChartService($db, new DateTimeImmutable('2026-10-25 12:00:00'), 103);
$principalReport = $principal->report($f);
agendaExpect($principalReport['totals']['offered'] === 42 && $principalReport['totals']['reserved'] === 6, 'O escopo deve excluir o horário externo e evitar dupla contagem.');
agendaExpect($principalReport['booking_creation']['total']===7 && $auxiliar->report($f)['booking_creation']===$principalReport['booking_creation'], 'Criações respeitam professor principal e auxiliar, sem duplicar reservas.');
agendaExpect($auxiliar->report($f)['totals'] === $principalReport['totals'], 'Auxiliar deve ver os mesmos indicadores do horário vinculado.');
agendaExpect(array_map('intval', array_column($auxiliar->options()['locations'], 'id')) === [1], 'A lista de locais deve respeitar os vínculos.');
agendaExpect($auxiliar->report($f + ['locations' => ['2']])['totals']['offered'] === 0, 'Um filtro externo não pode ampliar o escopo.');
try {
    $auxiliar->report($f + ['type' => 'special']);
    throw new LogicException('Horários especiais foram liberados para o professor.');
} catch (RuntimeException $error) {
    agendaExpect(str_contains($error->getMessage(), 'horários semanais'), 'A consulta deve explicar a disponibilidade do painel.');
}
$paged=$service->report(['from'=>'2026-10-01','to'=>'2027-09-30','page'=>'2']);
agendaExpect($paged['details']['page']===2 && count($paged['details']['items'])===30 && $paged['details']['pages']>2,'Paginação sem truncar os totais.');
foreach([['from'=>'2026-02-30'],['from'=>'2024-01-01'],['from'=>'2027-01-01'],['period'=>'x'],['locations'=>['1 OR 1=1']],['hour'=>'25:00'],['created_from'=>'2026-02-30'],['created_from'=>'2024-01-01'],['created_from'=>'2027-01-01']] as $invalid){try{$service->report(array_merge($f,$invalid));throw new LogicException('Filtro inválido aceito.');}catch(RuntimeException $e){}}
// Capacidade não duplica com reservas, excesso tem disponibilidade zero por sessão/público.
$db->exec('PRAGMA query_only=OFF');
$db->exec("INSERT INTO agendamentos(horario_semanal_id,data_agendada,publico_alvo,status) SELECT 1,'2026-10-05 08:00:00','geral','presente' FROM agendamentos");
$over=$service->report($f);agendaExpect($over['totals']['offered']===66,'Capacidade duplicada.');
agendaExpect($over['totals']['available']===53,'Piso da disponibilidade por público e sessão.');
$db->exec('DROP TABLE agenda_horarios_especiais_inscricoes');
try {$service->report($f+['type'=>'special']);throw new LogicException('Ausência da estrutura não sinalizada.');} catch (RuntimeException $e) {agendaExpect(str_contains($e->getMessage(),'migração separada'),'Mensagem da migração.');}
$creationDb=createAgendaChartDatabase();
$creationDb->exec("UPDATE agendamentos SET created_at=NULL;
    UPDATE agendamentos SET created_at='2026-10-01 00:00:00' WHERE id=1;
    UPDATE agendamentos SET created_at='2026-10-31 23:59:59' WHERE id=2;
    UPDATE agendamentos SET created_at='2026-09-30 23:59:59' WHERE id=3;
    UPDATE agendamentos SET created_at='2026-11-01 00:00:00' WHERE id=4;
    PRAGMA query_only=ON");
$creationService=new AgendaChartService($creationDb,new DateTimeImmutable('2026-10-31 23:59:59'));
agendaExpect($creationService->report($f)['booking_creation']['total']===2, 'Intervalo inclusivo de criação, sem atribuir data aos registros ausentes.');
echo "OK: oferta, frequência, filtros, comparação, criação por dia da semana, limites de datas, cancelamentos e escopo de professor.\n";

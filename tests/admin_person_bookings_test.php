<?php
require __DIR__.'/dashboard_booking_history_test.php';
function expectPersonBookings($condition,string $message): void { if (!$condition) throw new RuntimeException($message); }
$db->exec("INSERT INTO locais_treino VALUES(1,'Local atual','Nome completo'); INSERT INTO horarios_semanais VALUES(1,1,'11:00');
INSERT INTO agendamentos VALUES(6,2,'2025-06-01 10:00:00','cancelado',NULL,NULL,1),(7,2,'2099-12-10 09:00:00','agendado','Local preservado','10:00',1)");
$initial=$service->listForPerson(2,2025);
expectPersonBookings($initial['bookings']===[],'Carga inicial sem registros');
$history=$service->listForPerson(2,2025,6);
expectPersonBookings(array_column($history['bookings'],'id')===[6],'Consulta deve conter somente a pessoa, em ordem decrescente');
expectPersonBookings($history['bookings'][0]['local_nome']==='Local atual' && $history['bookings'][0]['hora_fim']==='11:00','Recuperar local e horário quando não há snapshot');
expectPersonBookings(isset($history['monthsWithBookings'][5],$history['monthsWithBookings'][6]),'Sinalizar meses do ano selecionado');
expectPersonBookings(array_column($service->listForPerson(2,2025,6)['bookings'],'id')===[6],'Filtrar mês sem misturar pessoas');
expectPersonBookings($service->listForPerson(2,2025,7)['bookings']===[],'Mês sem registros');
expectPersonBookings($service->listForPerson(4,2025,5)['bookings'][0]['id']===5,'Admin consulta pessoa mesmo sem vínculo atual');
expectPersonBookings($service->listForPerson(2,2099,12)['bookings'][0]['pode_cancelar']===false,'Consulta administrativa não oferece exclusão do usuário');
expectPersonBookings($service->listForPerson(2,2025,99)['month']===0,'Normalizar mês inválido');
foreach ([0,999] as $invalid) {
 try {$service->listForPerson($invalid);throw new RuntimeException('Pessoa inválida aceita');}
 catch(RuntimeException $e){expectPersonBookings(str_contains($e->getMessage(),'pessoa') || str_contains($e->getMessage(),'Pessoa'),'Rejeitar pessoa inválida');}
}
function e($s): string {return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function url($s): string {return $s;}
$fixtures=[];
foreach ([[2025,0],[2025,5],[2025,6],[2025,7],[2024,0],[2024,5],[2099,0],[2099,12]] as [$fixtureYear,$fixtureMonth]) {
 $bookingHistory=$service->listForPerson(2,$fixtureYear,$fixtureMonth);$bookingAdminPerson=$bookingHistory['person'];
 ob_start();require __DIR__.'/../app/Views/dashboard/partials/booking_history.php';$html=ob_get_clean();
 expectPersonBookings(!str_contains($html,'data-dashboard-cancel-booking'),'Não renderizar exclusão na consulta administrativa');
 expectPersonBookings(!str_contains($html,'<thead>') && !str_contains($html,'<th>'),'Histórico sem cabeçalho e em coluna única');
 expectPersonBookings(str_contains($html,'id=2') && !str_contains($html,'/dashboard?'),'Filtros preservam pessoa e endpoint administrativo');
 $fixtures[$fixtureYear.':'.$fixtureMonth]=['success'=>true,'person'=>$bookingAdminPerson,'html'=>$html];
}
file_put_contents(__DIR__.'/../tmp/person-bookings-fixtures.json',json_encode($fixtures,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
$dashboardFixtures=[];
foreach ([[2025,0],[2025,5],[2025,6],[2025,7],[2024,0]] as [$fixtureYear,$fixtureMonth]) {
 $bookingHistory=$service->listForAccount(1,$fixtureYear,$fixtureMonth);$bookingAdminPerson=null;
 ob_start();require __DIR__.'/../app/Views/dashboard/partials/booking_history.php';$dashboardFixtures[$fixtureYear.':'.$fixtureMonth]=['success'=>true,'html'=>(string)ob_get_clean()];
}
file_put_contents(__DIR__.'/../tmp/dashboard-booking-fixtures.json',json_encode($dashboardFixtures,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
// O painel do usuário conserva a ação de cancelamento e os filtros originais.
$bookingHistory=$service->listForAccount(1,2099,12);unset($bookingAdminPerson);
ob_start();require __DIR__.'/../app/Views/dashboard/partials/booking_history.php';$dashboard=ob_get_clean();
expectPersonBookings(str_contains($dashboard,'data-dashboard-cancel-booking') && str_contains($dashboard,'id="meus-agendamentos"'),'Preservar comportamento do painel do usuário');
echo "OK: histórico individual, filtros, isolamento, snapshots, pessoa sem vínculo, consulta sem exclusão e painel original preservado.\n";

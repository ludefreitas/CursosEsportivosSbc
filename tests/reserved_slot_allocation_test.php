<?php
require __DIR__.'/../app/Helpers/functions.php';
require __DIR__.'/../app/Services/ReservedSlotAllocation.php';
require __DIR__.'/../app/Services/AdminService.php';
use App\Services\ReservedSlotAllocation as Slots;
function slotCheck(bool $ok,string $message):void{if(!$ok)throw new RuntimeException($message);}
function slotDenied(callable $action):void{try{$action();}catch(RuntimeException $e){return;}throw new RuntimeException('Distribuição inválida aceita.');}
$fields=['vagas_geral'=>2,'vagas_pcd'=>1,'vagas_plm'=>1,'vagas_pvs'=>1];
$small=['vagas_totais'=>5]+$fields;
foreach([3=>0,4=>1,5=>2,6=>3,7=>4] as $total=>$general){slotCheck(Slots::fromTotal($total)===['vagas_geral'=>$general,'vagas_pcd'=>1,'vagas_plm'=>1,'vagas_pvs'=>1],'De três a sete: uma reserva para cada condição e restante geral.');}
slotCheck(Slots::fromPayload($small)===$fields,'Distribuição pequena automática com uma vaga em cada condição.');
slotCheck(Slots::fromPayload(['vagas_totais'=>3,'vagas_geral'=>0,'vagas_pcd'=>1,'vagas_plm'=>1,'vagas_pvs'=>1])['vagas_geral']===0,'Total mínimo de três vagas.');
foreach([0,1,2] as $total)slotDenied(fn()=>Slots::fromPayload(['vagas_totais'=>$total]+$fields));
foreach(['vagas_pcd','vagas_plm','vagas_pvs'] as $field)slotCheck(Slots::fromPayload(array_replace($small,[$field=>0]))===$fields,'Ignorar alteração indevida das reservas.');
foreach([['vagas_geral'=>99],['vagas_pcd'=>-1],['vagas_geral'=>'1.5']] as $bad)slotCheck(Slots::fromPayload(array_replace($small,$bad))===$fields,'As categorias enviadas não podem alterar a distribuição.');
slotCheck(Slots::fromPayload(['vagas_totais'=>8])===['vagas_geral'=>5,'vagas_pcd'=>1,'vagas_plm'=>1,'vagas_pvs'=>1],'Oito vagas devem usar regra automática.');
slotCheck(Slots::fromPayload(['vagas_totais'=>20])===['vagas_geral'=>14,'vagas_pcd'=>2,'vagas_plm'=>2,'vagas_pvs'=>2],'Preservar regra 70/10/10/10.');
slotDenied(fn()=>Slots::fromPayload(['vagas_totais'=>13]));
$old=['vagas_geral'=>10,'vagas_pcd'=>1,'vagas_plm'=>1,'vagas_pvs'=>1];slotCheck(Slots::fromPayload(['vagas_totais'=>13]+$old,$old)===$old,'Preservar distribuição histórica ao editar outros dados.');
slotCheck(Slots::fromPayload(['sem_vagas_gerais'=>'1','vagas_pcd'=>2,'vagas_plm'=>0,'vagas_pvs'=>3])===['vagas_geral'=>0,'vagas_pcd'=>2,'vagas_plm'=>0,'vagas_pvs'=>3],'Manter modo exclusivo de cotas.');
$service=(new ReflectionClass(App\Services\AdminService::class))->newInstanceWithoutConstructor();
$weekly=new ReflectionMethod($service,'validateWeeklySchedulePayload');
$special=new ReflectionMethod($service,'validateSpecialSchedulePayload');
$weeklyData=['espaco_treino_id'=>1,'modalidade_id'=>1,'tipo_horario'=>'treino','dia_semana'=>1,'hora_inicio'=>'09:00','hora_fim'=>'10:00','idade_minima'=>0,'idade_maxima'=>120,'janela_agendamento_tipo'=>'semana_atual_proxima']+$small;
$specialData=['titulo'=>'Atividade de teste','data_inicio'=>'2099-02-01T10:00','data_fim'=>'2099-02-01T11:00','data_publicacao_inicio'=>'2099-01-01T10:00','data_publicacao_fim'=>'2099-02-01T09:00']+$small;
foreach([[$weekly,$weeklyData],[$special,$specialData]] as [$method,$data]){
 $result=$method->invoke($service,$data);foreach($fields as $key=>$value)slotCheck($result[$key]===$value,'Validar a mesma distribuição em semanal e especial.');
 $tampered=$method->invoke($service,array_replace($data,['vagas_pcd'=>99,'vagas_geral'=>99]));foreach($fields as $key=>$value)slotCheck($tampered[$key]===$value,'Ignorar categorias adulteradas em horários.');
 $auto=$method->invoke($service,array_replace($data,['vagas_totais'=>20]));slotCheck($auto['vagas_geral']===14 && $auto['vagas_pcd']===2,'Distribuição automática consistente.');
}
echo "OK: automática bloqueada de 3 a 7, mínimos, soma, bloqueio 0 a 2, automática, históricos, modo sem geral e validadores semanal/especial.\n";

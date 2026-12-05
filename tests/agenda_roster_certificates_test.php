<?php
namespace App\Services { class ParQService { public static function summaries(array $ids): array { return []; } public static function state($record): string { return 'missing'; } } }
namespace {
define('ROOT_PATH', dirname(__DIR__));
function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url($s) { return $s; }
function format_cpf($s) { return $s; }
$occurrence = ['title'=>'Natação — Treino','data_label'=>'04/12/2026','hora_label'=>'09:00'];
$bookings=[];
foreach (['valid','expired','warning','missing'] as $i=>$state) {
 $date=match($state) { 'valid'=>date('Y-m-d',strtotime('+60 days')), 'expired'=>'2020-01-01', default=>date('Y-m-d',strtotime('+10 days')) };
 $bookings[]=['id'=>$i+1,'pessoa_id'=>$i+1,'nome_completo'=>'Pessoa de teste '.($i+1),'cpf'=>'09531770840','idade'=>50,'status'=>'agendado','chamada_liberada'=>1,'modalidade_id'=>0,
 'atestado_clinico_validado_id'=>1,'atestado_clinico_validade'=>$date,'atestado_clinico_status'=>'validado','atestado_clinico_origem'=>'importado',
 'atestado_dermatologico_arquivo_id'=>$state==='missing'?null:2,'atestado_dermatologico_validado_id'=>$state==='missing'?null:2,'atestado_dermatologico_validade'=>$date,'atestado_dermatologico_status'=>'validado','atestado_dermatologico_origem'=>'interno'];
}
ob_start(); require ROOT_PATH.'/app/Views/admin/partials/booking_occurrence_modal_content.php'; $html=ob_get_clean();
foreach (['#ddf7df','#fde0e0','#fff0d5','data-open-health-certificate-validation="1"','data-missing-health-certificate="1"','(importado)'] as $needle) if(!str_contains($html,$needle)) throw new \RuntimeException('Ausente: '.$needle);
if (strpos($html,'data-certificate-type="dermatologico"') > strpos($html,'data-par-q')) throw new \RuntimeException('Atestados devem preceder PAR-Q');
file_put_contents(ROOT_PATH.'/tmp/agenda-roster-fixture.html', $html);
$internView = true;
ob_start(); require ROOT_PATH.'/app/Views/admin/partials/booking_occurrence_modal_content.php'; $internHtml=ob_get_clean();
if (str_contains($internHtml, 'data-open-health-certificate-validation') || str_contains($internHtml, 'data-booking-caller-cell')) throw new \RuntimeException('Ações restritas disponíveis ao estagiário');
$internView = false;
$attendance=['class'=>['id'=>1,'nome'=>'Turma de teste'], 'date'=>date('Y-m-d'), 'students'=>array_map(static fn($r)=>$r+['matricula_status'=>'matriculada','inscricao_id'=>$r['id']], $bookings)];
ob_start(); require ROOT_PATH.'/app/Views/admin/partials/course_class_attendance.php'; $classHtml=ob_get_clean();
if (!str_contains($classHtml, 'data-open-health-certificate-validation="1"') || !str_contains($classHtml, '#fde0e0')) throw new \RuntimeException('Regressão na chamada das turmas');
echo "Chamada da agenda: cores, atestados internos/importados e ações OK.\n";
}

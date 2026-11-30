<?php
define('ROOT_PATH',dirname(__DIR__,2));
require ROOT_PATH.'/app/Helpers/functions.php';
$sectionName='agenda';$professorView=($argv[1]??'')==='professor';$internView=false;
$trainingSpaces=$modalities=$courseProfessors=$weeklySchedules=[];
$base=['dia_semana'=>2,'hora_inicio'=>'08:00:00','hora_fim'=>'09:00:00','espaco_nome'=>'Sala de atividades','modalidade_nome'=>'Alongamento','tipo_horario'=>'aula','idade_minima'=>18,'idade_maxima'=>70,'sexo'=>'','ativo'=>1,'vagas_geral'=>10];
$weeklySchedules=[
 array_replace($base,['id'=>1,'local_treino_id'=>10,'local_nome'=>'Orquídeas — Centro Esportivo Eder Simões Barbosa','ativo'=>0]),
 array_replace($base,['id'=>2,'local_treino_id'=>20,'local_nome'=>'Baetão — Complexo Aquático','hora_inicio'=>'09:00:00','hora_fim'=>'10:00:00']),
 array_replace($base,['id'=>3,'local_treino_id'=>10,'local_nome'=>'Orquídeas — Centro Esportivo Eder Simões Barbosa','hora_inicio'=>'10:00:00','hora_fim'=>'11:00:00']),
 array_replace($base,['id'=>4,'dia_semana'=>1,'local_treino_id'=>20,'local_nome'=>'Baetão — Complexo Aquático'])
];
require ROOT_PATH.'/app/Views/admin/partials/section_content.php';

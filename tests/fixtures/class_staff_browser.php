<?php
if (PHP_SAPI !== 'cli') exit;
define('ROOT_PATH', dirname(__DIR__, 2));
require ROOT_PATH.'/app/Helpers/functions.php';
require ROOT_PATH.'/app/Services/CourseClassBrowserFilter.php';
require ROOT_PATH.'/app/Services/EnrollmentSuspensionService.php';
$courseManagementView='turmas-professor';
$canAccessMasterSections=true;
$courseSeasons=[['id'=>1,'nome'=>'2026'],['id'=>2,'nome'=>'2027']];
$courseProfessors=$courseInterns=$courseClasses=[];
$staffNames=[];
for($i=1;$i<=26;$i++){
    $courseProfessors[]=['id'=>100+$i,'nome_completo'=>'Professor de exemplo '.sprintf('%02d',$i)];
    $courseInterns[]=['id'=>200+$i,'nome_completo'=>'Estagiário de exemplo '.sprintf('%02d',$i)];
    $staffNames[100+$i]='Professor de exemplo '.sprintf('%02d',$i);
    $staffNames[200+$i]='Estagiário de exemplo '.sprintf('%02d',$i);
    $courseClasses[]=['id'=>$i,'nome'=>'Turma '.$i,'temporada_id'=>1,'temporada_nome'=>'2026','professor_conta_id'=>100+$i,'professores_ids'=>[100+$i,1990],'estagiarios_ids'=>[200+$i],'professor_principal_nome'=>$staffNames[100+$i],'status'=>'planejada','local_nome'=>'Orquídeas','modalidade_nome'=>'Futebol','hora_inicio'=>'09:00','hora_fim'=>'10:00'];
}
$staffNames[1990]='Professor auxiliar';
$courseClasses[]=['id'=>99,'nome'=>'Outra temporada','temporada_id'=>2,'professor_conta_id'=>101,'professores_ids'=>[101],'estagiarios_ids'=>[]];
if(($argv[1]??'')==='filter'){
    $filter=App\Services\CourseClassBrowserFilter::filter($courseClasses,$courseManagementView,(int)$argv[2],(int)$argv[3],(int)$argv[4],$staffNames);
    $courseClassGroups=$filter['groups']; ob_start();require ROOT_PATH.'/app/Views/admin/partials/course_class_group_buttons.php';$groups=ob_get_clean();
    $courseClassGroups=$filter['secondary_groups'];$secondaryGroupsView=true;ob_start();require ROOT_PATH.'/app/Views/admin/partials/course_class_group_buttons.php';$secondary=ob_get_clean();
    $courseClasses=$filter['classes'];ob_start();require ROOT_PATH.'/app/Views/admin/partials/course_class_card_list.php';$cards=ob_get_clean();
    echo json_encode(['success'=>true,'groups_html'=>$groups,'secondary_html'=>$secondary,'classes_html'=>$cards,'count'=>count($courseClasses)],JSON_UNESCAPED_UNICODE);exit;
}
require ROOT_PATH.'/app/Views/admin/partials/course_management_panel.php';

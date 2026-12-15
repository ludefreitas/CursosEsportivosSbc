<?php
namespace App\Core {
    class Auth { public static function check(): bool { return true; } }
}
namespace App\Services {
    class UserService {
        public static array $roles=[];
        public function currentAccountWithRoles(): array {return ['conta_id'=>1,'roles'=>self::$roles];}
    }
    class ProfileService {
        public function getAuthenticatedPerson(): array {return ['cadastro_completo'=>1];}
        public function getRegistrationBlockForAuthenticatedPerson(): ?array {return null;}
    }
}
namespace {
define('ROOT_PATH',dirname(__DIR__));
require ROOT_PATH.'/app/Helpers/functions.php';
require ROOT_PATH.'/app/Core/Controller.php';
require ROOT_PATH.'/app/Controllers/AdminController.php';
class StaffPermissionResponse extends RuntimeException {}
class StaffPermissionController extends App\Controllers\AdminController {
    protected function isAjaxRequest(): bool {return true;}
    protected function jsonResponse(array $payload,int $statusCode=200): void {throw new StaffPermissionResponse($payload['message']??'', $statusCode);}
}
$controller=(new ReflectionClass(StaffPermissionController::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(App\Controllers\AdminController::class,'userService'))->setValue($controller,new App\Services\UserService());
$allowedMethod=new ReflectionMethod(App\Controllers\AdminController::class,'canManageUserRoles');
$sectionMethod=new ReflectionMethod(App\Controllers\AdminController::class,'buildSectionData');
$_SERVER['REQUEST_URI']='/admin/turmas/filtro';$_SERVER['REQUEST_METHOD']='GET';$_SERVER['SCRIPT_NAME']='/index.php';
foreach(['admin','master_admin','supervisor','coordinator','teacher','intern'] as $role){
    $user=['roles'=>[['slug'=>$role]]];$allowed=in_array($role,['admin','master_admin'],true);
    if($allowedMethod->invoke($controller,$user)!==$allowed)throw new RuntimeException('Permissao incorreta: '.$role);
    if($allowed)continue;
    try{$sectionMethod->invoke($controller,'turmas-professor',$user);throw new LogicException('Secao aberta indevidamente');}
    catch(RuntimeException $e){if(!str_contains($e->getMessage(),'exclusiva'))throw $e;}
    App\Services\UserService::$roles=$user['roles'];$_GET=['tipo'=>'turmas-professor','temporada_id'=>1];
    try{$controller->filterCourseClasses();throw new LogicException('Filtro aberto indevidamente');}
    catch(StaffPermissionResponse $e){if($e->getCode()!==403)throw $e;}
}
echo "OK: turmas por professor exclusivas de admin e master; seção e filtro bloqueados aos demais papéis.\n";
}

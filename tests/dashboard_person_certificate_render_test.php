<?php
namespace App\Core { class Auth { public static function check(): bool { return true; } } }
namespace App\Services {
 class AccountAccessService { public function touchAuthenticatedAccount(): void {} }
 class ProfileService {
  public function getAuthenticatedPerson(): array { return ['id'=>1,'nome_completo'=>'Cadastro básico','cadastro_completo'=>1]; }
  public function getRegistrationBlockForAuthenticatedPerson(): ?array { return null; }
 }
}
namespace {
$testRoot=__DIR__.'/../tmp/view-person-status-regression';
foreach ([$testRoot,$testRoot.'/app',$testRoot.'/app/Views'] as $directory) { if(!is_dir($directory))mkdir($directory); }
define('ROOT_PATH',$testRoot);
function is_ajax_request(): bool {return true;}
file_put_contents($testRoot.'/app/Views/probe.php', '<?php echo json_encode(["person"=>$person,"clinical"=>$person["health_certificates_summary"]["clinico"]["label"]??"Não enviado","dermatological"=>$person["health_certificates_summary"]["dermatologico"]["label"]??"Não enviado","completion"=>$profileCompletionRequired], JSON_UNESCAPED_UNICODE);');
require __DIR__.'/../app/Core/View.php';
$base=['footerContent'=>[],'sitePopupAtivo'=>null,'headerCertificateAlerts'=>[],'headerNotificationSummary'=>[],
 'headerAdminAccessAllowed'=>false,'headerProfessorAccessAllowed'=>false,'headerInternAccessAllowed'=>false];
// modal=1 evita o layout; a preparação real da sessão e extract continuam sendo executados.
$_GET['modal']='1';
foreach ([['Pendente','Em análise'],['Em análise','Não enviado'],['Validado','A vencer']] as [$clinical,$dermatological]) {
 $person=['id'=>1,'nome_completo'=>'Cadastro completo do painel','cadastro_completo'=>1,
  'health_certificates_summary'=>['clinico'=>['label'=>$clinical],'dermatologico'=>['label'=>$dermatological]]];
 ob_start();App\Core\View::render('probe',$base+['person'=>$person]);$result=json_decode(ob_get_clean(),true);
 if(($result['person']??null)!==$person || $result['clinical']!==$clinical || $result['dermatological']!==$dermatological) {
  throw new \RuntimeException('O renderizador substituiu os dados completos do painel pelo cadastro básico; atestado enviado aparece como Não enviado.');
 }
 if($result['completion']!==false)throw new \RuntimeException('Preservar verificação de cadastro completo.');
}
echo "OK: View preserva cadastro e resumos de atestados do controlador, sem confundir Pendente, Em análise, Validado ou Não enviado.\n";
}

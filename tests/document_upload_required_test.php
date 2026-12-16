<?php
namespace App\Core { class Auth {public static function check():bool{return true;}public static function id():?int{return 1;}} }
namespace {
require __DIR__.'/../app/Helpers/functions.php';
require __DIR__.'/../app/Core/Database.php';
require __DIR__.'/../app/Services/DocumentUploadService.php';
require __DIR__.'/../app/Services/CertificateService.php';
require __DIR__.'/../app/Services/ProfileService.php';
require __DIR__.'/../app/Services/IdentityCorrectionService.php';
$db=new PDO('sqlite::memory:');$db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
(new ReflectionProperty(App\Core\Database::class,'connection'))->setValue(null,$db);
$db->exec("CREATE TABLE pessoas(id INTEGER,cpf TEXT,eh_pcd INTEGER,eh_plm INTEGER,eh_pvs INTEGER);CREATE TABLE contas(id INTEGER,cpf TEXT);CREATE TABLE vinculos_responsaveis(responsavel_pessoa_id INTEGER,dependente_pessoa_id INTEGER);
CREATE TABLE certificados_pessoa(id INTEGER,status TEXT);CREATE TABLE atestados_saude(id INTEGER,status_validacao TEXT);CREATE TABLE solicitacoes_correcao_dados(id INTEGER,status TEXT);
INSERT INTO pessoas VALUES(1,'titular',0,0,0),(2,'pcd',1,0,0),(3,'plm',0,1,0),(4,'pvs',0,0,1);INSERT INTO contas VALUES(1,'titular');INSERT INTO vinculos_responsaveis VALUES(1,2),(1,3),(1,4);
INSERT INTO certificados_pessoa VALUES(1,'validado');INSERT INTO atestados_saude VALUES(1,'validado');");
$db->exec('PRAGMA query_only=ON');
function uploadDenied(callable $action,string $expected):void{try{$action();}catch(RuntimeException $e){if($e instanceof PDOException||!str_contains($e->getMessage(),$expected))throw $e;return;}throw new RuntimeException('Envio sem documento foi aceito.');}
$profile=(new ReflectionClass(App\Services\ProfileService::class))->newInstanceWithoutConstructor();
foreach(['','clinico','dermatologico'] as $target){
 uploadDenied(fn()=>$profile->saveManagedHealthCertificates(2,['target_certificate_type'=>$target,'clinico_observacoes'=>'Dados alterados sem novo PDF'],[]),'obrigatório');
 uploadDenied(fn()=>$profile->saveManagedHealthCertificates(2,['target_certificate_type'=>$target],['clinico_arquivo'=>['error'=>UPLOAD_ERR_NO_FILE],'dermatologico_arquivo'=>['error'=>UPLOAD_ERR_NO_FILE]]),'obrigatório');
}
$certificates=new App\Services\CertificateService();
foreach([2=>'pcd',3=>'plm',4=>'pvs'] as $person=>$condition){
 uploadDenied(fn()=>$certificates->saveConditionDocuments($person,$condition,['ciente_prazo_validacao'=>'1'],[]),'obrigatório');
 uploadDenied(fn()=>$certificates->saveConditionDocuments($person,$condition,['ciente_prazo_validacao'=>'1'],['name'=>['arquivo.pdf'],'error'=>[UPLOAD_ERR_PARTIAL],'tmp_name'=>[''],'size'=>[100]]),'interrompido');
}
$correction=new App\Services\IdentityCorrectionService();
foreach(['123','11111111111','52998224726'] as $invalidCpf)uploadDenied(fn()=>$correction->submit(1,['pessoa_id'=>2,'campo'=>'cpf','valor'=>$invalidCpf],[]),'CPF válido');
foreach(['cpf'=>'52998224725','data_nascimento'=>'2000-01-01'] as $field=>$value)uploadDenied(fn()=>$correction->submit(1,['pessoa_id'=>2,'campo'=>$field,'valor'=>$value],[]),'obrigatório');
foreach([UPLOAD_ERR_INI_SIZE=>'tamanho',UPLOAD_ERR_FORM_SIZE=>'tamanho',UPLOAD_ERR_PARTIAL=>'interrompido',UPLOAD_ERR_CANT_WRITE=>'servidor',UPLOAD_ERR_NO_TMP_DIR=>'servidor'] as $error=>$message){
 uploadDenied(fn()=>App\Services\DocumentUploadService::assertReceived(['error'=>$error],'Arquivo obrigatório'),$message);
}
uploadDenied(fn()=>App\Services\DocumentUploadService::assertReceived(['error'=>UPLOAD_ERR_OK,'tmp_name'=>'arquivo-na-nuvem.pdf'],'Arquivo obrigatório'),'Baixe o arquivo');
if($db->query('SELECT status FROM certificados_pessoa')->fetchColumn()!=='validado'||$db->query('SELECT status_validacao FROM atestados_saude')->fetchColumn()!=='validado'||$db->query('SELECT COUNT(*) FROM solicitacoes_correcao_dados')->fetchColumn()!=0||$db->inTransaction())throw new RuntimeException('Envio sem arquivo alterou os registros.');
$_SERVER['CONTENT_LENGTH']=PHP_INT_MAX;uploadDenied(fn()=>App\Services\DocumentUploadService::assertRequestSize(),'tamanho total');unset($_SERVER['CONTENT_LENGTH']);
echo "OK: condição, clínico/dermatológico, CPF/nascimento sem arquivo bloqueados; registros validados preservados; uploads incompletos, ilegíveis e excessivos tratados.\n";
}

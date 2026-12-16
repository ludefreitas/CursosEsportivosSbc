<?php
if(PHP_SAPI!=='cli-server'||getenv('DOCUMENT_UPLOAD_TEST')!=='1'){http_response_code(404);exit;}
$root=dirname(__DIR__,2);
require $root.'/app/Services/DocumentUploadService.php';
require $root.'/app/Services/ProfileService.php';
require $root.'/app/Services/CertificateService.php';
header('Content-Type: application/json; charset=utf-8');
try{
    App\Services\DocumentUploadService::assertRequestSize();
    $file=$_FILES['documento']??[];
    if(($_GET['type']??'')==='condition'){
        $service=new App\Services\CertificateService();$method=new ReflectionMethod($service,'validatePdfFiles');$method->invoke($service,[$file]);
    }else{
        $service=(new ReflectionClass(App\Services\ProfileService::class))->newInstanceWithoutConstructor();$method=new ReflectionMethod($service,'validatePdfFile');$method->invoke($service,$file,'Atestado clínico');
    }
    echo json_encode(['success'=>true]);
}catch(Throwable $error){http_response_code(422);echo json_encode(['success'=>false,'message'=>$error->getMessage()],JSON_UNESCAPED_UNICODE);}

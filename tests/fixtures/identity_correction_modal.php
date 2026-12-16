<?php
if(PHP_SAPI!=='cli')exit;
define('ROOT_PATH',dirname(__DIR__,2));
require ROOT_PATH.'/app/Helpers/functions.php';
require ROOT_PATH.'/app/Services/IdentityCorrectionService.php';
require ROOT_PATH.'/app/Views/dashboard/partials/identity_correction_modal.php';

<?php

declare(strict_types=1);

$requestStartedAt = microtime(true);

// Toda resposta textual da aplicação usa UTF-8 e português do Brasil.
ini_set('default_charset', 'UTF-8');
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

if ($requestPath === '/public' || $requestPath === '/public/') {
    header('Location: /', true, 302);
    exit;
}

if (str_starts_with($requestPath, '/public/')) {
    $redirectPath = substr($requestPath, strlen('/public'));
    $redirectPath = $redirectPath === '' ? '/' : $redirectPath;

    if (!empty($_SERVER['QUERY_STRING'])) {
        $redirectPath .= '?' . $_SERVER['QUERY_STRING'];
    }

    header('Location: ' . $redirectPath, true, 302);
    exit;
}

// Também atende instalações cujo DocumentRoot aponta diretamente para public/.
require_once dirname(__DIR__) . '/app/Services/TutorialVideoStreamService.php';
if (\App\Services\TutorialVideoStreamService::serve(dirname(__DIR__), $requestPath)) exit;

$appConfigFile = dirname(__DIR__) . '/config/app.php';
ob_start();

try {
    $appConfig = require $appConfigFile;
} finally {
    $unexpectedConfigOutput = (string) ob_get_clean();

    if (trim($unexpectedConfigOutput) !== '') {
        error_log('[Configuração] O arquivo config/app.php gerou uma saída inesperada.');
    }
}

session_name($appConfig['session_name']);
session_start();

// HTML e JSON dependem da sessão e não devem reutilizar conteúdo de outra autenticação.
header('Cache-Control: private, no-store, max-age=0');

define('ROOT_PATH', dirname(__DIR__));

require ROOT_PATH . '/app/Helpers/functions.php';

spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relativeClass = substr($class, strlen($prefix));
    $file = ROOT_PATH . '/app/' . str_replace('\\', '/', $relativeClass) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

\App\Core\RequestPerformanceMonitor::start(
    $requestStartedAt,
    (float) ($appConfig['performance_slow_request_seconds'] ?? 2.0)
);

set_exception_handler(function (\Throwable $e): void {
    $requestId = \App\Core\RequestPerformanceMonitor::requestId();
    $requestContext = $requestId !== null ? ' [requisição ' . $requestId . ']' : '';
    error_log('[CursosEsportivosSbc]' . $requestContext . ' ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
    render_error_page(500);
});

$routes = require ROOT_PATH . '/config/routes.php';
$requestMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$currentPath = current_path();

foreach ($routes as [$method, $path, $handler]) {
    if ($method !== $requestMethod || $path !== $currentPath) {
        continue;
    }

    // Uma correção da data de nascimento também encerra sessões já abertas do menor.
    if (\App\Core\Auth::check()) {
        $ageBlock=(new \App\Services\AccountAgeAccessService())->sessionBlockMessage((int)\App\Core\Auth::id());
        if ($ageBlock!==null) {
            \App\Core\Auth::logout();
            if (is_ajax_request()) json_response(['success'=>false,'message'=>$ageBlock,'redirect'=>login_modal_url('/')],403);
            flash('error',$ageBlock);
            redirect_to_login_modal('/');
        }
    }

    try {
        (new \App\Services\AccountAccessService())->touchSessionPresence($currentPath);
    } catch (\Throwable $e) {
        // O controle de presença nunca deve impedir a ação solicitada pelo usuário.
    }

    [$controllerClass, $action] = $handler;
    $controller = new $controllerClass();
    $controller->$action();
    exit;
}

render_error_page(404);

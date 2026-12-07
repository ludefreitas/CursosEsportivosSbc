<?php

namespace App\Controllers {
    function url(string $path): string { return '/cursos' . $path; }
    function redirect(string $path): void { throw new \RuntimeException('redirect:' . $path); }
}

namespace {
    require __DIR__ . '/../app/Core/Auth.php';
    require __DIR__ . '/../app/Core/Controller.php';
    require __DIR__ . '/../app/Services/HumanVerificationService.php';
    require __DIR__ . '/../app/Controllers/AuthController.php';

    class RegistrationModalController extends \App\Controllers\AuthController
    {
        public bool $ajax = true;
        public ?array $response = null;
        public ?string $renderedView = null;

        public function __construct() {}
        protected function isAjaxRequest(): bool { return $this->ajax; }
        protected function jsonResponse(array $payload, int $statusCode = 200): void
        {
            $this->response = $payload;
        }
        protected function view(string $view, array $data = []): void
        {
            $this->renderedView = $view;
        }
    }

    function registrationCheck(bool $condition, string $message): void
    {
        if (!$condition) { throw new \RuntimeException($message); }
    }

    $_SESSION = ['account_id' => 123];
    $controller = new RegistrationModalController();
    $controller->showRegister();
    registrationCheck($controller->response === [
        'success' => true,
        'already_authenticated' => true,
        'redirect' => '/cursos/dashboard',
    ], 'Sessão ativa deve retornar JSON reconhecido pelo modal, sem seguir redirecionamento HTTP.');
    registrationCheck($controller->renderedView === null, 'Não deve inserir uma página completa no modal.');

    $controller = new RegistrationModalController();
    $controller->ajax = false;
    try {
        $controller->showRegister();
        throw new \LogicException('Era esperado um redirecionamento.');
    } catch (\RuntimeException $error) {
        registrationCheck($error->getMessage() === 'redirect:/dashboard', 'Acesso direto deve manter o redirecionamento ao painel.');
    }

    foreach ([true, false] as $ajax) {
        $_SESSION = [];
        $controller = new RegistrationModalController();
        $controller->ajax = $ajax;
        $controller->showRegister();
        registrationCheck($controller->response === null && $controller->renderedView === 'auth/register', 'Visitante deve continuar recebendo o formulário de cadastro.');
    }

    echo "OK: cadastro com sessão ativa no modal, acesso direto e formulário para visitantes.\n";
}

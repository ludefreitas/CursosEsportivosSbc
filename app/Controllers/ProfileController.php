<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\CertificateService;
use App\Services\ExternalPersonService;
use App\Services\ProfileService;
use App\Services\UserService;

class ProfileController extends Controller
{
    private ProfileService $profileService;
    private CertificateService $certificateService;
    private ExternalPersonService $externalPersonService;

    /**
     * Inicializa o controlador de perfil.
     */
    public function __construct()
    {
        $this->profileService = new ProfileService();
        $this->certificateService = new CertificateService();
        $this->externalPersonService = new ExternalPersonService();
    }

    /**
     * Exibe o formulario de complemento do cadastro.
     */
    public function showComplete(): void
    {
        if (!Auth::check()) {
            redirect_to_login_modal('/perfil/completar');
        }

        $person = $this->profileService->getAuthenticatedPerson();
        $this->view('profile/complete', [
            'title' => 'Completar Cadastro',
            'pageClass' => 'pagina-auth',
            'person' => $person,
            'canEditBirthDate' => $this->profileService->authenticatedAccountHasRole('teacher'),
            'registrationBlock' => $this->profileService->getRegistrationBlockForAuthenticatedPerson(),
            'dependents' => $this->profileService->listDependents(),
            'returnTo' => safe_internal_path((string) ($_GET['return_to'] ?? '/dashboard'), '/dashboard'),
        ]);
    }

    /**
     * Salva o cadastro principal do usuário.
     */
    public function complete(): void
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Faca login para continuar.',
                    'redirect' => login_modal_url('/perfil/completar'),
                ], 401);
            }

            redirect_to_login_modal('/perfil/completar');
        }

        remember_old_input($_POST);
        $returnTo = safe_internal_path((string) ($_POST['return_to'] ?? '/dashboard'), '/dashboard');

        try {
            $this->profileService->completeOwnProfile($_POST);
            clear_old_input();
            $person = $this->profileService->getAuthenticatedPerson();
            $parQPath = \App\Services\ParQService::onboardingPath((int) $person['id'], $returnTo);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => \App\Services\SusCardService::pending((string)($_POST['numero_cartao_sus'] ?? '')) ? 'Cadastro salvo com pendência do cartão SUS. Para regularizar, informe os 15 dígitos do Cartão Nacional de Saúde (CNS). Se precisar obter ou confirmar o número, procure uma Unidade Básica de Saúde (UBS) e atualize o cadastro.' : 'Cadastro complementado com sucesso.',
                    'redirect' => url($parQPath),
                    'par_q_person_id' => (int) $person['id'],
                    'header_alerts_html' => $this->renderHeaderCertificateAlertsHtml(),
                ]);
            }

            flash('success', \App\Services\SusCardService::pending((string)($_POST['numero_cartao_sus'] ?? '')) ? 'Cadastro salvo com pendência do cartão SUS. Para regularizar, informe os 15 dígitos do Cartão Nacional de Saúde (CNS). Se precisar obter ou confirmar o número, procure uma Unidade Básica de Saúde (UBS) e atualize o cadastro.' : 'Cadastro complementado com sucesso.');
            redirect($parQPath);
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
            redirect('/perfil/completar?return_to=' . rawurlencode($returnTo));
        }
    }

    /**
     * Lista registros resumidos encontrados no sistema externo.
     */
    public function externalPersonRecords(): void
    {
        if (!Auth::check()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Faça login para consultar os dados.',
                'redirect' => login_modal_url('/dashboard'),
            ], 401);
        }

        try {
            $result = $this->externalPersonService->listByCpf((string) ($_GET['cpf'] ?? ''));
            $this->jsonResponse(['success' => true] + $result);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Retorna os dados do registro externo escolhido pela pessoa.
     */
    public function externalPersonSelected(): void
    {
        if (!Auth::check()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Faça login para consultar os dados.',
                'redirect' => login_modal_url('/dashboard'),
            ], 401);
        }

        try {
            $record = $this->externalPersonService->getSelected(
                (string) ($_GET['cpf'] ?? ''),
                (int) ($_GET['registro_id'] ?? 0)
            );
            $this->jsonResponse([
                'success' => true,
                'registro' => $record,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Cria ou atualiza um dependente do responsável atual.
     */
    public function saveDependent(): void
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Faca login para continuar.',
                    'redirect' => login_modal_url('/dashboard'),
                ], 401);
            }

            redirect_to_login_modal('/dashboard');
        }

        try {
            $dependent = $this->profileService->saveDependent($_POST);
            $parQPath = \App\Services\ParQService::onboardingPath((int) $dependent['id'], '/dashboard');

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => \App\Services\SusCardService::pending((string)($dependent['numero_cartao_sus'] ?? '')) ? 'Cadastro salvo com pendência do cartão SUS. Para regularizar, informe os 15 dígitos do Cartão Nacional de Saúde (CNS). Se precisar obter ou confirmar o número, procure uma Unidade Básica de Saúde (UBS) e atualize o cadastro.' : 'Dependente salvo com sucesso.',
                    'redirect' => url($parQPath),
                    'row_html' => $this->renderDependentRowHtml($dependent),
                    'option_html' => $this->renderDependentOptionHtml($dependent),
                    'header_alerts_html' => $this->renderHeaderCertificateAlertsHtml(),
                    'person_id' => (int) ($dependent['id'] ?? 0),
                ]);
            }

            flash('success', 'Dependente salvo com sucesso.');
            redirect($parQPath);
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/dashboard');
    }

    /**
     * Retorna o modal de consulta e edição de um dependente.
     */
    public function dependentDetails(): void
    {
        if (!Auth::check()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Faca login para continuar.',
                'redirect' => login_modal_url('/dashboard'),
            ], 401);
        }

        try {
            $dependent = $this->profileService->getManagedDependent((int) ($_GET['person_id'] ?? 0));

            $this->jsonResponse([
                'success' => true,
                'html' => $this->renderDependentModalHtml($dependent),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Atualiza os dados editaveis de um dependente.
     */
    public function updateDependent(): void
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Faca login para continuar.',
                    'redirect' => login_modal_url('/dashboard'),
                ], 401);
            }

            redirect_to_login_modal('/dashboard');
        }

        try {
            $dependent = $this->profileService->updateManagedDependent((int) ($_POST['person_id'] ?? 0), $_POST);

            $this->jsonResponse([
                'success' => true,
                'message' => \App\Services\SusCardService::pending((string)($dependent['numero_cartao_sus'] ?? '')) ? 'Cadastro salvo com pendência do cartão SUS. Para regularizar, informe os 15 dígitos do Cartão Nacional de Saúde (CNS). Se precisar obter ou confirmar o número, procure uma Unidade Básica de Saúde (UBS) e atualize o cadastro.' : 'Dependente atualizado com sucesso.',
                'html' => $this->renderDependentModalHtml($dependent),
                'row_html' => $this->renderDependentRowHtml($dependent),
                'header_alerts_html' => $this->renderHeaderCertificateAlertsHtml(),
                'person_id' => (int) $dependent['id'],
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Transfere o dependente para outro responsavel.
     */
    public function transferResponsibleLookup(): void
    {
        if (!Auth::check()) $this->jsonResponse(['success'=>false,'message'=>'Faça login para continuar.'],401);
        try {
            $result=$this->profileService->lookupTransferResponsible((int)($_GET['dependent_person_id'] ?? 0),(string)($_GET['cpf'] ?? ''));
            $this->jsonResponse(['success'=>true]+$result);
        } catch (\RuntimeException $error) { $this->jsonResponse(['success'=>false,'message'=>$error->getMessage()],422); }
    }

    public function transferDependent(): void
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Faca login para continuar.',
                    'redirect' => login_modal_url('/dashboard'),
                ], 401);
            }

            redirect_to_login_modal('/dashboard');
        }

        try {
            $this->profileService->transferDependent($_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Responsável alterado com sucesso. Esta ação fica registrada e não pode ser desfeita pelo sistema.',
                    'redirect' => url('/dashboard'),
                ]);
            }

            flash('success', 'Responsável alterado com sucesso. Esta ação fica registrada e não pode ser desfeita pelo sistema.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/dashboard');
    }

    /**
     * Retorna o conteudo HTML do modal de documentação por pessoa.
     */
    public function certificateModal(): void
    {
        if (!Auth::check()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Faca login para gerenciar documentos.',
                'redirect' => login_modal_url('/dashboard'),
            ], 401);
        }

        try {
            $html = $this->renderCertificateModalHtml(
                $this->certificateService->getManagementData((int) ($_GET['person_id'] ?? 0))
            );

            $this->jsonResponse([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Entrega um PDF de certificado vinculado a conta autenticada.
     */
    public function certificateDocument(): void
    {
        if (!Auth::check()) {
            redirect_to_login_modal('/dashboard');
        }

        try {
            $document = $this->certificateService->getManagedCertificateDocument((int) ($_GET['document_id'] ?? 0));
            $relativePath = (string) ($document['caminho_armazenado'] ?? '');
            $absolutePath = ROOT_PATH . '/public' . $relativePath;

            if ($relativePath === '' || !is_file($absolutePath)) {
                http_response_code(404);
                echo 'Arquivo não encontrado.';
                exit;
            }

            $fileName = basename((string) ($document['nome_original'] ?? 'documento.pdf'));
            $mimeType = (string) ($document['mime_type'] ?? 'application/pdf');

            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            header('Content-Type: ' . $mimeType);
            header('Content-Length: ' . (string) filesize($absolutePath));
            header('Content-Disposition: inline; filename="' . rawurlencode($fileName) . '"');
            header('X-Content-Type-Options: nosniff');
            readfile($absolutePath);
            exit;
        } catch (\Throwable $e) {
            http_response_code(404);
            echo 'Arquivo não encontrado.';
            exit;
        }
    }

    /**
     * Salva ou substitui a documentação de uma condicao especial.
     */
    public function saveCertificateDocuments(): void
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Faca login para continuar.',
                    'redirect' => login_modal_url('/dashboard'),
                ], 401);
            }

            redirect_to_login_modal('/dashboard');
        }

        try {
            \App\Services\DocumentUploadService::assertRequestSize();
            $modalData = $this->certificateService->saveConditionDocuments(
                (int) ($_POST['person_id'] ?? 0),
                (string) ($_POST['condition_slug'] ?? ''),
                $_POST,
                $_FILES['documents'] ?? []
            );

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Documentação atualizada com sucesso. Os arquivos anteriores desta condição foram substituídos pelos novos PDFs enviados.',
                    'html' => $this->renderCertificateModalHtml($modalData),
                    'header_alerts_html' => $this->renderHeaderCertificateAlertsHtml(),
                ]);
            }

            flash('success', 'Documentação atualizada com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/dashboard');
    }

    /**
     * Retorna o modal de atestados clínico e dermatológico do dependente.
     */
    public function healthCertificatesModal(): void
    {
        if (!Auth::check()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Faca login para gerenciar atestados.',
                'redirect' => login_modal_url('/dashboard'),
            ], 401);
        }

        try {
            $html = $this->renderHealthCertificatesModalHtml(
                $this->profileService->getManagedHealthCertificatesData((int) ($_GET['person_id'] ?? 0))
            );

            $this->jsonResponse([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Salva ou substitui os atestados de um dependente.
     */
    public function saveHealthCertificates(): void
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Faca login para continuar.',
                    'redirect' => login_modal_url('/dashboard'),
                ], 401);
            }

            redirect_to_login_modal('/dashboard');
        }

        try {
            \App\Services\DocumentUploadService::assertRequestSize();
            $modalData = $this->profileService->saveManagedHealthCertificates(
                (int) ($_POST['person_id'] ?? 0),
                $_POST,
                $_FILES
            );

            $this->jsonResponse([
                'success' => true,
                'message' => 'Atestados atualizados com sucesso.',
                'html' => $this->renderHealthCertificatesModalHtml($modalData),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Renderiza o conteudo interno do modal de certificados.
     */
    private function renderCertificateModalHtml(array $modalData): string
    {
        ob_start();
        extract($modalData, EXTR_SKIP);
        require ROOT_PATH . '/app/Views/profile/partials/certificates_modal.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza o modal de atestados do dependente.
     */
    private function renderHealthCertificatesModalHtml(array $modalData): string
    {
        ob_start();
        extract($modalData, EXTR_SKIP);
        require ROOT_PATH . '/app/Views/dashboard/partials/health_certificates_modal.php';
        return (string) ob_get_clean();
    }

    /**
     * Reconstroi os alertas do header apos operacoes AJAX de certificados.
     */
    private function renderHeaderCertificateAlertsHtml(): string
    {
        ob_start();
        $headerCertificateAlerts = (new UserService())->authenticatedCertificateAlerts();
        require ROOT_PATH . '/app/Views/partials/header_certificate_alerts.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza o modal de consulta/edicao de dependente.
     */
    private function renderDependentModalHtml(array $dependent): string
    {
        ob_start();
        $canEditBirthDate = $this->profileService->authenticatedAccountHasRole('teacher');
        $authenticatedPerson = $this->profileService->getAuthenticatedPerson();
        $responsibleWhatsapp = (string) ($authenticatedPerson['telefone_whatsapp'] ?? '');
        $responsiblePersonId = (int) ($authenticatedPerson['id'] ?? 0);
        $isResponsiblePerson = (int) ($dependent['id'] ?? 0) === $responsiblePersonId;
        require ROOT_PATH . '/app/Views/dashboard/partials/dependent_modal.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza uma linha da tabela de dependentes.
     */
    private function renderDependentRowHtml(array $dependent): string
    {
        ob_start();
        require ROOT_PATH . '/app/Views/dashboard/partials/dependent_row.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza uma option de dependente para selects do dashboard.
     */
    private function renderDependentOptionHtml(array $dependent): string
    {
        return '<option value="' . e((string) ($dependent['id'] ?? '0')) . '">' . e((string) ($dependent['nome_completo'] ?? '')) . '</option>';
    }
}

<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\AccountAccessService;
use App\Services\AdminService;
use App\Services\AgendaService;
use App\Services\BlogService;
use App\Services\CepService;
use App\Services\ProfileService;
use App\Services\SitePopupService;
use App\Services\UserService;
use App\Services\HomeInfoService;
use App\Services\OfficialCommunicationService;
use App\Services\ExternalPersonService;
use App\Services\ExternalLocationService;
use App\Services\ExternalHealthCertificateService;
use App\Services\SpaceAccessibilityService;
use App\Services\CourseEnrollmentService;
use App\Services\AttendanceListPdfService;
use App\Services\AddressListPdfService;
use App\Services\ModalityPopupService;
use App\Services\LocationPopupService;
use App\Services\TutorialPageService;
use App\Services\AdminChartService;
use App\Services\AgendaChartService;
use DateTimeImmutable;

use App\Services\IdentityCorrectionService;

class AdminController extends Controller
{
    private AdminService $adminService;
    private CepService $cepService;
    private SitePopupService $sitePopupService;
    private UserService $userService;
    private HomeInfoService $homeInfoService;
    private BlogService $blogService;
    private OfficialCommunicationService $officialCommunicationService;
    private ExternalPersonService $externalPersonService;
    private ExternalLocationService $externalLocationService;
    private ExternalHealthCertificateService $externalHealthCertificateService;
    private ModalityPopupService $modalityPopupService;
    private LocationPopupService $locationPopupService;

    /**
     * Inicializa servicos da área administrativa.
     */
    public function __construct()
    {
        $this->adminService = new AdminService();
        $this->cepService = new CepService();
        $this->sitePopupService = new SitePopupService();
        $this->userService = new UserService();
        $this->homeInfoService = new HomeInfoService();
        $this->blogService = new BlogService();
        $this->officialCommunicationService = new OfficialCommunicationService();
        $this->externalPersonService = new ExternalPersonService();
        $this->externalLocationService = new ExternalLocationService();
        $this->externalHealthCertificateService = new ExternalHealthCertificateService();
        $this->modalityPopupService = new ModalityPopupService();
        $this->locationPopupService = new LocationPopupService();
    }

    /**
     * Exibe a área administrativa inicial.
     */
    public function index(): void
    {
        $user = $this->assertAdminAccess();

        $this->view('admin/index', [
            'title' => 'Área Administrativa',
            'user' => $user,
            'canAccessMasterSections' => $this->canAccessMasterSections($user),
            'canEditProfessorPage' => $this->canEditProfessorPage($user),
        ]);
    }

    /**
     * Retorna o HTML de uma seção especifica da área administrativa.
     */
    public function section(): void
    {
        $user = $this->assertAdminAccess();
        $sectionName = (string) ($_GET['nome'] ?? 'inicio');

        try {
            $commonSections = [
                'ajuda',
                'inicio',
                'usuarios-online',
                'graficos',
                'graficos-agendamento',
                'graficos-pessoas',
                'usuarios-pessoas',
                'validar-condicoes',
                'validar-atestados',
                'correcao-de-dados',
                'usuarios',
                'inscricoes',
                'agenda',
                'locais-espacos',
                'modalidades',
                'temporadas',
                'turmas',
                'turmas-locais', 'turmas-professor',
                'turmas-criterio-etario', 'turmas-atestados', 'turmas-nivel',
                'cronograma-turmas',
                'status-turmas',
            ];
            $masterSections = [
                'migracao-cadastros',
                'migracao-atestados',
                'pagina-home',
                'pagina-ajuda',
                'pop-ups',
                'blog',
                'configuracoes',
                'outras-areas',
            ];
            $allowedSections = $this->canAccessMasterSections($user)
                ? array_merge($commonSections, $masterSections)
                : $commonSections;
            if ($this->canEditProfessorPage($user)) { $allowedSections[] = 'pagina-professor'; }

            if (!in_array($sectionName, $allowedSections, true)) {
                throw new \RuntimeException('A seção administrativa solicitada não existe.');
            }

            $sectionData = $this->buildSectionData($sectionName, $user);
            $sectionData['canAccessMasterSections'] = $this->canAccessMasterSections($user);

            ob_start();
            extract($sectionData, EXTR_SKIP);
            require ROOT_PATH . '/app/Views/admin/partials/section_content.php';
            $html = (string) ob_get_clean();

            $this->jsonResponse([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    public function agendaChartData(): void
    {
        $this->assertAdminAccess();
        header('Cache-Control: private, no-store');
        try {
            $this->jsonResponse(['success' => true, 'data' => (new AgendaChartService())->report($_GET)]);
        } catch (\RuntimeException $error) {
            error_log('Gráficos do agendamento: ' . $error->getMessage());
            $message = $error instanceof \PDOException ? 'Não foi possível consultar o agendamento. Verifique os registros do servidor.' : $error->getMessage();
            $this->jsonResponse(['success' => false, 'message' => $message], 422);
        }
    }

    public function peopleChartData(): void
    {
        $this->assertAdminAccess();
        header('Cache-Control: private, no-store');
        try {
            $this->jsonResponse(['success' => true, 'data' => (new \App\Services\PeopleChartService())->report($_GET)]);
        } catch (\Throwable $error) {
            error_log('Indicadores de pessoas: ' . $error->getMessage());
            $this->jsonResponse(['success' => false, 'message' => $error instanceof \PDOException
                ? 'Não foi possível consultar os indicadores de pessoas.' : $error->getMessage()], 422);
        }
    }

    /** Retorna somente totais administrativos, sem dados pessoais de inscritos. */
    public function chartData(): void
    {
        $this->assertAdminAccess();
        header('Cache-Control: private, no-store');
        try {
            $this->jsonResponse(['success' => true, 'data' => (new AdminChartService())->report($_GET)]);
        } catch (\Throwable $error) {
            $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }

    /**
     * Salva o quadro "o que você precisa saber" da home.
     */
    public function saveHomeInfoBox(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $this->homeInfoService->saveHomeInfoBox((int) $user['conta_id'], $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Rascunho do quadro salvo com sucesso.',
                    'content' => $this->homeInfoService->getHomeInfoBoxForAdmin(),
                ]);
            }

            flash('success', 'Quadro da home salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Salva o quadro de comunicacao oficial da home.
     */
    public function saveOfficialCommunication(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $officialCommunication = $this->officialCommunicationService->saveBlogBlock((int) $user['conta_id'], $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Rascunho do quadro do blog salvo com sucesso.',
                    'communication' => $officialCommunication,
                    'card_html' => $this->renderOfficialCommunicationCardHtml($officialCommunication),
                ]);
            }

            flash('success', 'Rascunho do quadro do blog salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Consulta o vínculo atual antes da transferência administrativa.
     */
    public function responsibilityContext(): void
    {
        $this->assertAdminAccess();
        try {
            $_SESSION['responsibility_transfer_csrf'] ??=bin2hex(random_bytes(32));
            $person=(new \App\Services\ResponsibilityTransferService())->context((int)($_GET['id'] ?? 0));
            $this->jsonResponse(['success'=>true,'person'=>$person,'csrf'=>$_SESSION['responsibility_transfer_csrf']]);
        } catch (\RuntimeException $error) { $this->jsonResponse(['success'=>false,'message'=>$error->getMessage()],422); }
    }

    public function responsibilityCandidate(): void
    {
        $this->assertAdminAccess();
        try {
            $result=(new \App\Services\ResponsibilityTransferService())->lookup((string)($_GET['cpf'] ?? ''));
            $this->jsonResponse(['success'=>true]+$result);
        } catch (\RuntimeException $error) { $this->jsonResponse(['success'=>false,'message'=>$error->getMessage()],422); }
    }

    public function transferResponsibility(): void
    {
        $user=$this->assertAdminAccess();
        if (empty($_SESSION['responsibility_transfer_csrf']) || !hash_equals($_SESSION['responsibility_transfer_csrf'],(string)($_POST['csrf'] ?? ''))) $this->jsonResponse(['success'=>false,'message'=>'Reabra a transferência e tente novamente.'],403);
        try {
            (new \App\Services\ResponsibilityTransferService())->transfer((int)($_POST['person_id'] ?? 0),(int)$user['conta_id'],$_POST);
            $this->jsonResponse(['success'=>true,'message'=>'Responsabilidade transferida com sucesso.']);
        } catch (\RuntimeException $error) { $this->jsonResponse(['success'=>false,'message'=>$error->getMessage()],422); }
        catch (\Throwable $error) { $this->jsonResponse(['success'=>false,'message'=>'Não foi possível concluir a transferência. Nenhuma alteração foi aplicada. Tente novamente.'],422); }
    }

    /** Retorna os dados completos de uma pessoa para edição inline. */
    public function profilePending(): void
    {
        $this->assertAdminAccess();
        try {
            $report = (new \App\Services\ProfilePendingService())->report((int) ($_GET['id'] ?? 0), (string) ($_GET['tipo'] ?? 'pessoa'));
            $this->jsonResponse(['success' => true, 'report' => $report]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    public function personDetails(): void
    {
        $this->assertAdminAccess();

        try {
            $person = $this->adminService->getPersonDetails((int) ($_GET['id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'person' => $person,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Retorna os dados completos de um usuario para consulta em modal.
     */
    public function userDetails(): void
    {
        $this->assertAdminAccess();

        try {
            (new AccountAccessService())->revokeExpiredRolesForAccount((int) ($_GET['id'] ?? 0));
            $user = $this->adminService->getUserDetails((int) ($_GET['id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'user' => $user,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Retorna os dependentes do usuário selecionado para consulta em modal.
     */
    public function userDependents(): void
    {
        $this->assertAdminAccess();

        try {
            (new AccountAccessService())->revokeExpiredRolesForAccount((int) ($_GET['conta_id'] ?? 0));
            $payload = $this->adminService->listUserDependents((int) ($_GET['conta_id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'user' => $payload['user'],
                'dependents' => $payload['dependents'],
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Atualiza os papéis ativos do usuário selecionado.
     */
    public function updateUserRoles(): void
    {
        $user = $this->assertRoleManagementAccess();

        try {
            $updatedUser = $this->adminService->updateUserRoles(
                (int) ($_POST['conta_id'] ?? 0),
                (int) ($user['conta_id'] ?? 0),
                $_POST
            );

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Papéis do usuário atualizados com sucesso.',
                    'user' => $updatedUser,
                ]);
            }

            flash('success', 'Papéis do usuário atualizados com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Retorna os dados completos de um horário semanal para edição em modal.
     */
    public function weeklyScheduleDetails(): void
    {
        $this->assertAdminAccess();

        try {
            $schedule = $this->adminService->getWeeklyScheduleDetails((int) ($_GET['id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'schedule' => $schedule,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Retorna os dados completos de um horário especial para edição em modal.
     */
    public function specialScheduleDetails(): void
    {
        $this->assertAdminAccess();

        try {
            $event = $this->adminService->getSpecialScheduleDetails((int) ($_GET['id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'event' => $event,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Retorna os eventos do calendário administrativo da agenda.
     */
    public function calendarEvents(): void
    {
        $this->assertAdminAccess();

        try {
            $events = $this->adminService->listCalendarEventsForManagement(
                (int) ($_GET['local_treino_id'] ?? 0),
                (int) ($_GET['modalidade_id'] ?? 0),
                trim((string) ($_GET['start'] ?? '')),
                trim((string) ($_GET['end'] ?? ''))
            );

            $this->jsonResponse($events);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Retorna a lista de chamada de uma ocorrência especifica da agenda administrativa.
     */
    public function bookingOccurrence(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $scheduleId = (int) ($_GET['horario_id'] ?? 0);
            $startDateTime = trim((string) ($_GET['data_hora_inicio'] ?? ''));
            $bookings = $this->adminService->listOccurrenceBookingsForManagement($scheduleId, $startDateTime);

            try {
                $occurrenceDate = new DateTimeImmutable($startDateTime);
            } catch (\Throwable $e) {
                throw new \RuntimeException('Data e horário da ocorrência são inválidos.');
            }

            $occurrence = [
                'horario_id' => $scheduleId,
                'data_hora_inicio' => $occurrenceDate->format('Y-m-d H:i:s'),
                'data_label' => $occurrenceDate->format('d/m/Y'),
                'hora_label' => $occurrenceDate->format('H:i'),
                'title' => '',
                'subtitle' => '',
            ];

            if ($bookings !== []) {
                $firstBooking = $bookings[0];
                $occurrence['title'] = (string) ($firstBooking['modalidade_nome'] ?? '') . ' - ' . ucfirst((string) ($firstBooking['tipo_horario'] ?? ''));
                $occurrence['subtitle'] = (string) ($firstBooking['local_nome'] ?? '') . ' - ' . (string) ($firstBooking['espaco_nome'] ?? '');
            } else {
                $schedule = $this->adminService->getWeeklyScheduleDetails($scheduleId);
                $occurrence['title'] = (string) ($schedule['modalidade_nome'] ?? '') . ' - ' . ucfirst((string) ($schedule['tipo_horario'] ?? ''));
                $occurrence['subtitle'] = (string) ($schedule['local_nome'] ?? '') . ' - ' . (string) ($schedule['espaco_nome'] ?? '');
            }

            $currentAdminName = (string) ($user['nome_completo'] ?? '');
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/booking_occurrence_modal_content.php';
            $html = (string) ob_get_clean();

            $this->jsonResponse([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Retorna apenas o quadro de pessoas da área administrativa.
     */
    public function peoplePanel(): void
    {
        $this->assertAdminAccess();

        try {
            (new AccountAccessService())->revokeExpiredRoles();
            $peopleLimit = (int) ($_GET['people_limit'] ?? AdminService::DEFAULT_PEOPLE_LIMIT);
            $peopleLimit = max(1, min(AdminService::MAX_PEOPLE_LIMIT, $peopleLimit));
            $usersLimit = (int) ($_GET['users_limit'] ?? AdminService::DEFAULT_PEOPLE_LIMIT);
            $usersLimit = max(1, min(AdminService::MAX_PEOPLE_LIMIT, $usersLimit));
            $peopleSearch = (string) ($_GET['people_search'] ?? '');
            $usersSearch = (string) ($_GET['users_search'] ?? '');
            $usersRole = is_string($_GET['users_role'] ?? '') ? ($_GET['users_role'] ?? '') : '';
            $peopleConditions = AdminService::normalizePeopleConditions($_GET['people_conditions'] ?? []);
            $people = $this->adminService->listUsersAndDependents($peopleLimit, $peopleSearch, $peopleConditions);
            $usersOnly = $this->adminService->listUsersOnly($usersLimit, $usersSearch, $usersRole);
            $peopleUsersTotals = $this->adminService->peopleAndUsersTotals();
            $availableRoles = $this->adminService->listRolesForManagement();
            $peopleLimitMax = AdminService::MAX_PEOPLE_LIMIT;
            $currentAdmin = $this->userService->currentAccountWithRoles();
            $canManageRoles = $currentAdmin ? $this->canManageUserRoles($currentAdmin) : false;
            $canManageAllRoles = $currentAdmin ? $this->canAccessMasterSections($currentAdmin) : false;

            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/people_panel.php';
            $html = (string) ob_get_clean();

            $this->jsonResponse([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /** Retorna somente a lista administrativa da migração externa. */
    public function externalMigrationPanel(): void
    {
        $this->assertAdminAccess();

        try {
            $migrationLimit = max(1, min(
                ExternalPersonService::MAX_LIST_LIMIT,
                (int) ($_GET['migration_limit'] ?? ExternalPersonService::DEFAULT_LIST_LIMIT)
            ));
            $migrationSearch = (string) ($_GET['migration_search'] ?? '');
            $migrationLimitMax = ExternalPersonService::MAX_LIST_LIMIT;
            $migrationRows = $this->externalPersonService->listForAdmin($migrationLimit, $migrationSearch);
            if ((string) ($_GET['skip_summary'] ?? '') === '1') {
                $migrationSummary = [
                    'total' => max(0, (int) ($_GET['summary_total'] ?? 0)),
                    'cpfs' => max(0, (int) ($_GET['summary_cpfs'] ?? 0)),
                    'pendentes' => max(0, (int) ($_GET['summary_pendentes'] ?? 0)),
                    'migrados' => max(0, (int) ($_GET['summary_migrados'] ?? 0)),
                ];
            } else {
                $migrationSummary = $this->externalPersonService->adminSummary();
            }
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/external_migration_panel.php';
            $this->jsonResponse(['success' => true, 'html' => (string) ob_get_clean()]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /** Retorna todos os dados de uma linha importada. */
    public function externalMigrationDetails(): void
    {
        $this->assertAdminAccess();

        try {
            $migrationRecord = $this->externalPersonService->getAdminDetails((int) ($_GET['id'] ?? 0));
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/external_migration_details.php';
            $this->jsonResponse(['success' => true, 'html' => (string) ob_get_clean()]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /** Importa ou atualiza a tabela local a partir do banco de origem. */
    public function importExternalMigration(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $result = $this->externalPersonService->importBatch(
                (int) ($user['conta_id'] ?? 0),
                max(0, (int) ($_POST['cursor'] ?? 0)),
                isset($_POST['base_max_id_externo']) && $_POST['base_max_id_externo'] !== ''
                    ? max(0, (int) $_POST['base_max_id_externo'])
                    : null,
                isset($_POST['alterado_desde']) && trim((string) $_POST['alterado_desde']) !== ''
                    ? trim((string) $_POST['alterado_desde'])
                    : null
            );
            $this->jsonResponse([
                'success' => true,
                'processados' => (int) ($result['processados'] ?? 0),
                'proximo_cursor' => (int) ($result['proximo_cursor'] ?? 0),
                'tem_mais' => !empty($result['tem_mais']),
                'base_max_id_externo' => (int) ($result['base_max_id_externo'] ?? 0),
                'alterado_desde' => (string) ($result['alterado_desde'] ?? ''),
                'message' => (int) ($result['processados'] ?? 0) . ' registros externos foram processados neste lote.',
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /** Importa, em lotes de 100, somente o atestado mais atualizado de cada CPF. */
    public function importExternalHealthCertificates(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $result = $this->externalHealthCertificateService->importBatch(
                trim((string) ($_POST['tipo_atestado'] ?? '')),
                (int) ($user['conta_id'] ?? 0),
                trim((string) ($_POST['cursor_data'] ?? '')),
                max(0, (int) ($_POST['cursor_id'] ?? 0)),
                trim((string) ($_POST['snapshot_data'] ?? '')) !== '' ? trim((string) $_POST['snapshot_data']) : null,
                isset($_POST['snapshot_id']) && $_POST['snapshot_id'] !== '' ? max(0, (int) $_POST['snapshot_id']) : null
            );
            $this->jsonResponse([
                'success' => true,
                'processados' => (int) ($result['processados'] ?? 0),
                'proxima_data' => (string) ($result['proxima_data'] ?? ''),
                'proximo_id' => (int) ($result['proximo_id'] ?? 0),
                'tem_mais' => !empty($result['tem_mais']),
                'snapshot_data' => (string) ($result['snapshot_data'] ?? ''),
                'snapshot_id' => (int) ($result['snapshot_id'] ?? 0),
                'message' => (int) ($result['processados'] ?? 0) . ' atestados foram processados neste lote.',
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /** Exclui uma linha da tabela local de migração. */
    public function deleteExternalMigration(): void
    {
        $this->assertAdminAccess();

        try {
            $this->externalPersonService->deleteForAdmin((int) ($_POST['id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Registro de migração removido com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Entrega um PDF de certificado para consulta na área administrativa.
     */
    public function certificateDocument(): void
    {
        $this->assertAdminAccess();

        try {
            $document = $this->adminService->getCertificateDocumentForAdmin((int) ($_GET['document_id'] ?? 0));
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
     * Retorna o modal de validação administrativa de um certificado de condicao.
     */
    public function conditionValidationModal(): void
    {
        $this->assertAdminAccess();

        try {
            $modalData = $this->adminService->getConditionValidationDetails(
                (int) ($_GET['person_id'] ?? 0),
                (string) ($_GET['condition_slug'] ?? '')
            );

            $this->jsonResponse([
                'success' => true,
                'html' => $this->renderConditionValidationModalHtml($modalData),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Salva a validação administrativa de um certificado de condicao.
     */
    public function saveConditionValidation(): void
    {
        $this->assertAdminAccess();

        try {
            $modalData = $this->adminService->updateConditionValidation(
                (int) ($_POST['person_id'] ?? 0),
                (string) ($_POST['condition_slug'] ?? ''),
                (int) Auth::id(),
                $_POST
            );

            $conditionValidationRows = [];
            $html = $this->renderConditionValidationPanelHtml($conditionValidationRows);

            $this->jsonResponse([
                'success' => true,
                'message' => 'Validação do certificado atualizada com sucesso.',
                'html' => $this->renderConditionValidationModalHtml($modalData),
                'panel_html' => $html,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Retorna o modal de validação administrativa de um atestado de saude.
     */
    public function healthCertificateValidationModal(): void
    {
        $this->assertAdminAccess();

        try {
            $modalData = $this->adminService->getHealthCertificateValidationDetails(
                (int) ($_GET['person_id'] ?? 0),
                (string) ($_GET['certificate_type'] ?? '')
            );

            $this->jsonResponse([
                'success' => true,
                'html' => $this->renderHealthCertificateValidationModalHtml($modalData),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Salva a validação administrativa de um atestado de saude.
     */
    public function saveHealthCertificateValidation(): void
    {
        $this->assertAdminAccess();

        try {
            $modalData = $this->adminService->updateHealthCertificateValidation(
                (int) ($_POST['person_id'] ?? 0),
                (string) ($_POST['certificate_type'] ?? ''),
                (int) Auth::id(),
                $_POST
            );

            $panelHtml = $this->renderHealthCertificateValidationPanelHtml(
                $this->adminService->listPeopleRequiringHealthCertificateValidation()
            );

            $this->jsonResponse([
                'success' => true,
                'message' => 'Validação do atestado atualizada com sucesso.',
                'html' => $this->renderHealthCertificateValidationModalHtml($modalData),
                'panel_html' => $panelHtml,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function identityCorrectionDocument(): void
    {
        $this->assertAdminAccess();
        try {
            $file = (new IdentityCorrectionService())->document((int) ($_GET['id'] ?? 0));
        } catch (\RuntimeException $e) {
            http_response_code(404);
            echo 'Documento não encontrado.';
            return;
        }
        header('Content-Type: ' . $file['documento_mime']);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('Content-Disposition: inline');
        echo $file['documento'];
    }

    public function startIdentityCorrectionReview(): void
    {
        $actor = $this->assertAdminAccess();
        try {
            IdentityCorrectionService::assertToken($_POST);
            $service = new IdentityCorrectionService();
            $id = (int) ($_POST['id'] ?? 0);
            $revision = (int) ($_POST['revisao'] ?? 0);
            $status = (string) ($_POST['status'] ?? '');
            if ($status === 'nao_realizada') {
                $reason = $_POST['motivo'] ?? '';
                $service->decline($id, $revision, (int) $actor['conta_id'], is_string($reason) ? $reason : '');
            } elseif ($status === 'aguardando_documento') {
                $reason = $_POST['motivo'] ?? '';
                $service->requestNewDocument($id, $revision, (int) $actor['conta_id'], is_string($reason) ? $reason : '');
            } else {
                $service->review($id, $revision, $status, ($_POST['retomar'] ?? '') === '1');
            }
            $this->jsonResponse(['success' => true]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Atualiza pessoa e usuário diretamente pela área administrativa.
     */
    public function updatePerson(): void
    {
        $actor = $this->assertAdminAccess();

        try {
            $correctionId = (int) ($_POST['solicitacao_correcao_id'] ?? 0);
            $notify = ($_POST['notificar_correcao'] ?? '') === '1';
            $complete = null;
            if ($correctionId > 0) {
                IdentityCorrectionService::assertToken($_POST);
                $revision = (int) ($_POST['solicitacao_correcao_revisao'] ?? 0);
                $complete = static function (array $person) use ($correctionId, $revision, $actor, $notify): void {
                    (new IdentityCorrectionService())->complete($correctionId, $revision, (int) $actor['conta_id'], $person, $notify);
                };
            }
            $person = $this->adminService->updatePersonAndUser((int) ($_POST['person_id'] ?? 0), $_POST, $complete);
            $message = $correctionId > 0
                ? ($notify ? 'Dados alterados com sucesso! Usuário notificado.' : 'Dados alterados com sucesso!')
                : 'Dados atualizados com sucesso.';

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => $message,
                    'person' => $person,
                ]);
            }

            flash('success', $message);
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Atualiza a chamada de um agendamento do dia na agenda administrativa.
     */
    public function markBookingAttendance(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $status = trim((string) ($_POST['status'] ?? 'presente'));
            $justificationReason = trim((string) ($_POST['justificativa_motivo'] ?? ''));

            $this->adminService->updateBookingAttendanceStatus(
                (int) ($_POST['agendamento_id'] ?? 0),
                $status,
                (int) $user['conta_id'],
                $justificationReason,
                [
                    'avaliar_modalidade' => !empty($_POST['avaliar_modalidade']),
                    'nivel_slug' => trim((string) ($_POST['nivel_slug'] ?? '')),
                    'observacoes_avaliacao' => trim((string) ($_POST['observacoes_avaliacao'] ?? '')),
                    'confirmar_rebaixamento' => !empty($_POST['confirmar_rebaixamento']),
                ]
            );

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Chamada atualizada com sucesso.',
                ]);
            }

            flash('success', 'Chamada atualizada com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Salva um novo pop-up do site.
     */
    public function storeSitePopup(): void
    {
        $user = $this->assertPopupManagementAccess();

        try {
            $this->sitePopupService->create((int) $user['conta_id'], $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Pop-up salvo com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Pop-up salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    public function saveProfessorPage(): void
    {
        $user = $this->assertAdminAccess();
        if (!$this->canEditProfessorPage($user)) {
            $this->jsonResponse(['success' => false, 'message' => 'Somente administrador ou administrador master pode editar a página do professor.'], 403);
            return;
        }
        try {
            (new \App\Services\ProfessorPageService())->save((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Quadro da área do professor atualizado com sucesso.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveTutorialPage(): void
    {
        $user = $this->assertAdminAccess();
        if (!$this->canAccessMasterSections($user)) {
            $this->jsonResponse(['success' => false, 'message' => 'Você não possui permissão para editar a página pública de ajuda.'], 403);
            return;
        }
        try {
            $requestLimit = TutorialPageService::requestLimitBytes();
            if ($requestLimit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $requestLimit) {
                throw new \RuntimeException('Os arquivos ultrapassam o limite total de envio do servidor. Salve menos vídeos de cada vez ou use versões menores.');
            }
            (new TutorialPageService())->save((int) $user['conta_id'], $_POST, $_FILES['video_arquivo'] ?? []);
            $this->jsonResponse(['success' => true, 'message' => 'Página pública de ajuda atualizada com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveStaffTutorialPage(): void
    {
        $user = $this->assertAdminAccess();
        if (!$this->canAccessMasterSections($user)) {
            $this->jsonResponse(['success' => false, 'message' => 'Somente o administrador master pode publicar tutoriais.'], 403);
            return;
        }
        try {
            if (empty($_SESSION['staff_help_csrf']) || !is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['staff_help_csrf'], $_POST['csrf'])) throw new \RuntimeException('Sessão inválida. Abra novamente a ajuda antes de salvar.');
            $area = (string) ($_POST['area'] ?? '');
            if (!in_array($area, ['admin', 'professor'], true)) throw new \RuntimeException('Área de ajuda inválida.');
            $limit = TutorialPageService::requestLimitBytes();
            if ($limit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $limit) throw new \RuntimeException('Limite total de envio excedido. Salve menos vídeos de cada vez.');
            (new TutorialPageService($area))->save((int) $user['conta_id'], $_POST, $_FILES['video_arquivo'] ?? []);
            $this->jsonResponse(['success' => true, 'message' => 'Tutoriais da área do ' . $area . ' atualizados.']);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    /**
     * Atualiza um pop-up do site sem recarregar a página administrativa.
     */
    public function updateSitePopup(): void
    {
        $this->assertPopupManagementAccess();

        try {
            $this->sitePopupService->update((int) ($_POST['site_popup_id'] ?? 0), $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Pop-up atualizado com sucesso.',
                ]);
            }

            flash('success', 'Pop-up atualizado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Arquiva ou reativa um pop-up do site.
     */
    public function updateSitePopupStatus(): void
    {
        $this->assertPopupManagementAccess();

        try {
            $this->sitePopupService->updateStatus(
                (int) ($_POST['site_popup_id'] ?? 0),
                (string) ($_POST['status'] ?? '')
            );

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Status do pop-up atualizado com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Status do pop-up atualizado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Exclui logicamente um pop-up do site.
     */
    public function deleteSitePopup(): void
    {
        $this->assertPopupManagementAccess();

        try {
            $this->sitePopupService->delete((int) ($_POST['site_popup_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Pop-up excluido com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Pop-up excluido com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Exclui definitivamente um pop-up previamente removido.
     */
    public function destroySitePopup(): void
    {
        $this->assertPopupManagementAccess();

        try {
            $this->sitePopupService->destroy((int) ($_POST['site_popup_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Pop-up excluído definitivamente.',
                ]);
            }

            flash('success', 'Pop-up excluído definitivamente.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Salva uma nova postagem do blog.
     */
    public function storePost(): void
    {
        $user = $this->assertAdminAccess();

        try {
            if (($_POST['operacao'] ?? '') === 'editar' && (int) ($_POST['post_id'] ?? 0) <= 0) {
                throw new \RuntimeException('Não foi possível identificar a postagem que será editada.');
            }
            $isEdit = (int) ($_POST['post_id'] ?? 0) > 0;
            $post = $this->blogService->savePost((int) $user['conta_id'], $_POST, $_FILES);
            $message = $isEdit ? 'Postagem atualizada com sucesso.' : 'Postagem salva com sucesso.';

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => $message,
                    'post' => $post,
                ]);
            }

            flash('success', $message);
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Remove uma postagem existente do blog.
     */
    public function deletePost(): void
    {
        $this->assertAdminAccess();

        try {
            $this->blogService->deletePost((int) ($_POST['post_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Postagem removida com sucesso.',
                ]);
            }

            flash('success', 'Postagem removida com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Retorna os dados de uma postagem para edição em modal.
     */
    public function postDetails(): void
    {
        $this->assertAdminAccess();

        try {
            $post = $this->blogService->getPostForAdmin((int) ($_GET['id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'post' => $post,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Cadastra um novo local de treino.
     */
    public function storeTrainingLocation(): void
    {
        $this->assertAdminAccess();

        try {
            $locationId = $this->adminService->createTrainingLocation($_POST);
            $this->externalLocationService->consumeLocation(
                (int) ($_POST['local_externo_migracao_id'] ?? 0),
                $locationId
            );

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Local de treino cadastrado com sucesso.',
                    'locations_html' => $this->renderTrainingLocationRows(),
                    'location' => [
                        'id' => $locationId,
                        'nome_local' => trim((string) ($_POST['nome_local'] ?? '')),
                        'apelido_local' => trim((string) ($_POST['apelido_local'] ?? '')),
                    ],
                ]);
            }

            flash('success', 'Local de treino cadastrado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    public function publishPost(): void
    {
        $this->assertAdminAccess();
        try {
            $post = $this->blogService->publishPost((int) ($_POST['post_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Postagem publicada com sucesso.', 'post' => $post]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function activatePost(): void
    {
        $this->assertAdminAccess();
        try {
            $post = $this->blogService->activatePost((int) ($_POST['post_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Postagem ativada com sucesso.', 'post' => $post]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function publishOfficialCommunication(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $communication = $this->officialCommunicationService->publishBlogBlock((int) $user['conta_id']);
            $this->jsonResponse([
                'success' => true,
                'message' => 'Quadro publicado no blog com sucesso.',
                'communication' => $communication,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveHomeHighlightCards(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveHighlightCards((int) $user['conta_id'], $_POST);
            if ($this->isAjaxRequest()) {
                $this->jsonResponse(['success' => true, 'message' => 'Rascunho dos destaques salvo com sucesso.', 'content' => $this->homeInfoService->getHighlightCardsForAdmin()]);
            }
            flash('success', 'Quadros destacados salvos com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
            }
            flash('error', $e->getMessage());
        }
        redirect('/admin');
    }

    public function saveHomeHeroContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveHeroContent((int) $user['conta_id'], $_POST);
            if ($this->isAjaxRequest()) {
                $this->jsonResponse(['success' => true, 'message' => 'Rascunho do quadro principal salvo com sucesso.', 'content' => $this->homeInfoService->getHeroContentForAdmin()]);
            }
            flash('success', 'Quadro principal salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
            }
            flash('error', $e->getMessage());
        }
        redirect('/admin');
    }

    public function saveHomeHeaderContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveHeaderContent((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Rascunho do logotipo e contato salvo.', 'content' => $this->homeInfoService->getHeaderContentForAdmin()]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveHomeLogoContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveLogoContent((int) $user['conta_id'], $_POST, $_FILES);
            $this->jsonResponse(['success' => true, 'message' => 'Rascunho do logotipo salvo.', 'content' => $this->homeInfoService->getLogoContent(true)]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveHomeContactContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveContactContent((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Rascunho do contato salvo.', 'content' => $this->homeInfoService->getContactContent(true)]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveHomeFooterContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveFooterContent((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Rascunho do rodapé salvo.', 'content' => $this->homeInfoService->getFooterContent(true)]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveHomeCoursesLocationsContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveCoursesLocationsContent((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Rascunho do quadro de locais dos cursos salvo.', 'content' => $this->homeInfoService->getCoursesLocationsContent(true)]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveHomeTrainingLocationsContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveTrainingLocationsContent((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Rascunho do quadro de locais de treinos salvo.', 'content' => $this->homeInfoService->getTrainingLocationsContent(true)]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveHomeCourseModalitiesContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->homeInfoService->saveCourseModalitiesContent((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Rascunho do quadro de modalidades salvo.', 'content' => $this->homeInfoService->getCourseModalitiesContent(true)]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function publishHomeContent(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $content = $this->homeInfoService->publishContent((string) ($_POST['chave'] ?? ''), (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'message' => 'Conteúdo publicado na página Home.', 'content' => $content]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /** Lista os locais copiados do sistema anterior para selecao no cadastro. */
    public function externalTrainingLocations(): void
    {
        $this->assertAdminAccess();

        try {
            $summary = $this->externalLocationService->importOnce();
            $this->jsonResponse([
                'success' => true,
                'summary' => $summary,
                'locations' => $this->externalLocationService->listLocations((string) ($_GET['search'] ?? '')),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /** Lista os espacos do sistema anterior apenas para consulta. */
    public function externalTrainingSpaces(): void
    {
        $this->assertAdminAccess();

        try {
            $summary = $this->externalLocationService->importOnce();
            $this->jsonResponse([
                'success' => true,
                'summary' => $summary,
                'spaces' => $this->externalLocationService->listSpaces((string) ($_GET['search'] ?? '')),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Atualiza um local de treino existente.
     */
    public function updateTrainingLocation(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->updateTrainingLocation($_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Local de treino atualizado com sucesso.',
                    'locations_html' => $this->renderTrainingLocationRows(),
                ]);
            }

            flash('success', 'Local de treino atualizado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Retorna somente as linhas filtradas da lista de locais de treino.
     */
    public function trainingLocationList(): void
    {
        $this->assertAdminAccess();

        try {
            $locationLimit = (int) ($_GET['location_limit'] ?? AdminService::DEFAULT_TRAINING_LOCATION_LIMIT);
            $locationLimit = max(1, min(AdminService::MAX_TRAINING_LOCATION_LIMIT, $locationLimit));
            $trainingLocations = $this->adminService->listTrainingLocationsForManagement(
                (string) ($_GET['location_search'] ?? ''),
                $locationLimit
            );
            $locationPopups = $this->locationPopupService->listAll();

            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/training_location_rows.php';
            $html = (string) ob_get_clean();

            $this->jsonResponse([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Retorna somente as linhas filtradas da lista de espaços de treino.
     */
    public function trainingSpaceList(): void
    {
        $this->assertAdminAccess();

        try {
            $spaceLimit = (int) ($_GET['space_limit'] ?? AdminService::DEFAULT_TRAINING_SPACE_LIMIT);
            $spaceLimit = max(1, min(AdminService::MAX_TRAINING_SPACE_LIMIT, $spaceLimit));
            $trainingSpaces = $this->adminService->listTrainingSpacesForManagement(
                (string) ($_GET['space_search'] ?? ''),
                $spaceLimit
            );

            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/training_space_rows.php';
            $html = (string) ob_get_clean();

            $this->jsonResponse([
                'success' => true,
                'html' => $html,
            ]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            $this->jsonResponse([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function deleteTrainingLocation(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->adminService->deleteTrainingLocation((int) $user['conta_id'], (int) ($_POST['local_treino_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Local de treino excluído com sucesso.']);
        } catch (\Throwable $error) {
            $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }

    public function deleteTrainingSpace(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->adminService->deleteTrainingSpace((int) $user['conta_id'], (int) ($_POST['espaco_treino_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Espaço de treino excluído com sucesso.']);
        } catch (\Throwable $error) {
            $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422);
        }
    }

    public function storeTrainingSpace(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->createTrainingSpace($_POST);
            $this->externalLocationService->consumeSpace((int) ($_POST['espaco_externo_migracao_id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'message' => 'Espaço de treino cadastrado com sucesso.',
                'spaces_html' => $this->renderSpaceManagementFragments()['spaces_html'],
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function updateTrainingSpace(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->updateTrainingSpace($_POST);
            $this->jsonResponse([
                'success' => true,
                'message' => 'Espaço de treino atualizado com sucesso.',
                'spaces_html' => $this->renderSpaceManagementFragments()['spaces_html'],
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    /**
     * Salva uma nova suspensão temporaria de espaco.
     */
    public function storeSpaceSuspension(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $this->adminService->createSpaceSuspension((int) $user['conta_id'], $_POST);

            if ($this->isAjaxRequest()) {
                $fragments = $this->renderSpaceManagementFragments();
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Suspensão de espaço salva com sucesso.',
                    'spaces_html' => $fragments['spaces_html'],
                    'suspensions_html' => $fragments['suspensions_html'],
                ]);
            }

            flash('success', 'Suspensão de espaço salva com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Inativa uma suspensão temporaria de espaco.
     */
    public function deactivateSpaceSuspension(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->deactivateSpaceSuspension((int) ($_POST['suspensao_espaco_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $fragments = $this->renderSpaceManagementFragments();
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Suspensão de espaço inativada com sucesso.',
                    'spaces_html' => $fragments['spaces_html'],
                    'suspensions_html' => $fragments['suspensions_html'],
                ]);
            }

            flash('success', 'Suspensão de espaço inativada com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Exclui uma suspensão futura antes do início da vigência.
     */
    public function deleteFutureSpaceSuspension(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->deleteFutureSpaceSuspension((int) ($_POST['suspensao_espaco_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $fragments = $this->renderSpaceManagementFragments();
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Suspensão futura excluída com sucesso.',
                    'spaces_html' => $fragments['spaces_html'],
                    'suspensions_html' => $fragments['suspensions_html'],
                ]);
            }

            flash('success', 'Suspensão futura excluída com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Salva um novo horário semanal.
     */
    public function storeWeeklySchedule(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $this->adminService->createWeeklySchedule((int) $user['conta_id'], $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário semanal criado com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Horário semanal criado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Atualiza um horário semanal existente.
     */
    public function updateWeeklySchedule(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $schedule = $this->adminService->updateWeeklySchedule(
                (int) ($_POST['horario_semanal_id'] ?? 0),
                (int) $user['conta_id'],
                $_POST
            );

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário semanal atualizado com sucesso.',
                    'schedule' => $schedule,
                ]);
            }

            flash('success', 'Horário semanal atualizado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Inativa um horário semanal existente.
     */
    public function deactivateWeeklySchedule(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->deactivateWeeklySchedule((int) ($_POST['horario_semanal_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário semanal inativado com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Horário semanal inativado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Ativa novamente um horário semanal existente.
     */
    public function activateWeeklySchedule(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->activateWeeklySchedule((int) ($_POST['horario_semanal_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário semanal ativado com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Horário semanal ativado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Salva um novo horário especial para a agenda pública.
     */
    public function storeSpecialSchedule(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $this->adminService->createSpecialSchedule((int) $user['conta_id'], $_POST, $_FILES);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário especial salvo com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Horário especial salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Inativa um horário especial da agenda pública.
     */
    public function deactivateSpecialSchedule(): void
    {
        $this->assertAdminAccess();

        try {
            $this->adminService->deactivateSpecialSchedule((int) ($_POST['agenda_horario_especial_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário especial inativado com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Horário especial inativado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Atualiza um horário especial existente.
     */
    public function updateSpecialSchedule(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $this->adminService->updateSpecialSchedule(
                (int) ($_POST['agenda_horario_especial_id'] ?? 0),
                (int) $user['conta_id'],
                $_POST,
                $_FILES
            );

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário especial atualizado com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Horário especial atualizado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Salva uma excecao de CEP fora do intervalo padrao.
     */
    public function storeCepException(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $this->cepService->createCepException((int) $user['conta_id'], $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'CEP de exceção salvo com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'CEP de exceção salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Remove um CEP da lista de excecoes.
     */
    public function deleteCepException(): void
    {
        $this->assertAdminAccess();

        try {
            $this->cepService->deleteCepException((int) ($_POST['cep_excecao_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'CEP de exceção removido com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'CEP de exceção removido com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Salva um novo intervalo aceito de CEP.
     */
    public function storeAcceptedRange(): void
    {
        $user = $this->assertAdminAccess();

        try {
            $this->cepService->createAcceptedRange((int) $user['conta_id'], $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Intervalo de CEP aceito salvo com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Intervalo de CEP aceito salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Remove um intervalo aceito de CEP.
     */
    public function deleteAcceptedRange(): void
    {
        $this->assertAdminAccess();

        try {
            $this->cepService->deleteAcceptedRange((int) ($_POST['cep_intervalo_id'] ?? 0));

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Intervalo de CEP removido com sucesso.',
                    'redirect' => url('/admin'),
                ]);
            }

            flash('success', 'Intervalo de CEP removido com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ]);
            }

            flash('error', $e->getMessage());
        }

        redirect('/admin');
    }

    /**
     * Garante que a conta atual tenha papel de gestao.
     */
    private function assertAdminAccess(): array
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Faca login para acessar a área administrativa.',
                    'redirect' => login_modal_url('/admin'),
                ], 401);
            }

            redirect_to_login_modal('/admin');
        }

        $profileService = new ProfileService();
        $person = $profileService->getAuthenticatedPerson();
        $registrationBlock = $profileService->getRegistrationBlockForAuthenticatedPerson();

        if ($registrationBlock !== null) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $registrationBlock['mensagem'],
                    'redirect' => profile_completion_modal_url('/admin'),
                ], 403);
            }

            flash('error', $registrationBlock['mensagem']);
            redirect_to_profile_completion_modal('/admin');
        }

        if (!$person || (int) ($person['cadastro_completo'] ?? 0) !== 1) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => 'Complete primeiro seu cadastro para acessar a área administrativa.',
                    'redirect' => profile_completion_modal_url('/admin'),
                ], 403);
            }

            flash('error', 'Complete primeiro seu cadastro para acessar a área administrativa.');
            redirect_to_profile_completion_modal('/admin');
        }

        $user = $this->userService->currentAccountWithRoles();
        $allowed = ['master_admin', 'admin', 'supervisor', 'coordinator'];

        foreach ($allowed as $slug) {
            if (has_role($user['roles'] ?? [], $slug)) {
                $this->assertCurrentAdminRouteAccess($user);
                return $user;
            }
        }

        if ($this->isAjaxRequest()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Seu nível de acesso não permite abrir a área administrativa.',
                'redirect' => url('/'),
            ], 403);
        }

        flash('error', 'Seu nível de acesso não permite abrir a área administrativa.');
        redirect('/');
    }

    /**
     * Restringe a gestão de pop-ups ao Administrador Master.
     */
    private function assertPopupManagementAccess(): array
    {
        $user = $this->assertAdminAccess();

        if ($this->canManageSitePopups($user)) {
            return $user;
        }

        if ($this->isAjaxRequest()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Somente o Administrador Master pode gerenciar os pop-ups do site.',
                'redirect' => url('/admin'),
            ], 403);
        }

        flash('error', 'Somente o Administrador Master pode gerenciar os pop-ups do site.');
        redirect('/admin');
    }

    /**
     * Restringe a gestão de papéis aos administradores.
     */
    private function assertRoleManagementAccess(): array
    {
        $user = $this->assertAdminAccess();

        if ($this->canManageUserRoles($user)) {
            return $user;
        }

        if ($this->isAjaxRequest()) {
            $this->jsonResponse([
                'success' => false,
                'message' => 'Somente administradores podem gerenciar papéis de usuário.',
                'redirect' => url('/admin'),
            ], 403);
        }

        flash('error', 'Somente administradores podem gerenciar papéis de usuário.');
        redirect('/admin');
    }

    /**
     * Informa se a conta atual pode gerenciar pop-ups do site.
     */
    private function canManageSitePopups(array $user): bool
    {
        return $this->canAccessMasterSections($user);
    }

    /**
     * Informa se a conta atual pode gerenciar papeis de usuario.
     */
    private function canManageUserRoles(array $user): bool
    {
        return $this->canAccessMasterSections($user) || has_role($user['roles'] ?? [], 'admin');
    }

    public function assignWeeklyScheduleTeam(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $schedule = $this->adminService->assignWeeklyScheduleTeam((int) ($_POST['horario_semanal_id'] ?? 0), $_POST, (int) ($user['conta_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Equipe do horário atualizada com sucesso.', 'schedule' => $schedule]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    private function canAccessMasterSections(array $user): bool
    {
        return has_role($user['roles'] ?? [], 'master_admin');
    }

    private function canEditProfessorPage(array $user): bool
    {
        return has_role($user['roles'] ?? [], 'master_admin') || has_role($user['roles'] ?? [], 'admin');
    }

    private function assertCurrentAdminRouteAccess(array $user): void
    {
        if ($this->canAccessMasterSections($user)) {
            return;
        }

        $path = current_path();
        // Consultas usadas nos modais de cadastro de locais e espaços.
        if (has_role($user['roles'] ?? [], 'admin')
            && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'
            && in_array($path, ['/admin/migracao-locais/lista', '/admin/migracao-espacos/lista'], true)) {
            return;
        }
        $restrictedPrefixes = [
            '/admin/migracao-',
            '/admin/home-',
            '/admin/comunicacao-oficial',
            '/admin/postagens',
            '/admin/site-popups',
            '/admin/ceps-',
            '/admin/origens-temporada',
        ];

        foreach ($restrictedPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                if ($this->isAjaxRequest()) {
                    $this->jsonResponse([
                        'success' => false,
                        'message' => 'Esta área é exclusiva do Administrador Master.',
                        'redirect' => url('/admin'),
                    ], 403);
                }
                flash('error', 'Esta área é exclusiva do Administrador Master.');
                redirect('/admin');
            }
        }
    }

    /**
     * Monta apenas os dados necessarios para a seção solicitada.
     */

    public function changeClassLevels(): void
    {
        $user = $this->assertAdminAccess();
        try {
            if (empty($_SESSION['class_levels_csrf']) || !is_string($_POST['csrf'] ?? null)
                || !hash_equals($_SESSION['class_levels_csrf'], $_POST['csrf'])) {
                throw new \RuntimeException('Sessão inválida. Abra novamente a página de níveis.');
            }
            if (!is_string($_POST['niveis'] ?? null) || !is_string($_POST['niveis_anteriores'] ?? null)) {
                throw new \RuntimeException('Informe os níveis da turma.');
            }
            $levels = (new \App\Services\ClassLevelService())->change(
                (int) ($_POST['turma_id'] ?? 0), json_decode($_POST['niveis'], true, 512, JSON_THROW_ON_ERROR),
                json_decode($_POST['niveis_anteriores'], true, 512, JSON_THROW_ON_ERROR), (int) $user['conta_id'], true
            );
            $this->jsonResponse(['success' => true, 'level_rule' => $levels]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    public function changeClassCertificateRule(): void
    {
        $user = $this->assertAdminAccess();
        try {
            if (empty($_SESSION['class_certificate_rule_csrf']) || !is_string($_POST['csrf'] ?? null)
                || !hash_equals($_SESSION['class_certificate_rule_csrf'], $_POST['csrf'])) {
                throw new \RuntimeException('Sessão inválida. Abra novamente a página de atestados.');
            }
            $certificateRules = (new \App\Services\ClassCertificateRuleService())->change(
                (int) ($_POST['turma_id'] ?? 0), (string) ($_POST['tipo'] ?? ''), (string) ($_POST['regra'] ?? ''),
                (string) ($_POST['regra_anterior'] ?? ''), (int) $user['conta_id'], true
            );
            $this->jsonResponse(['success' => true, 'certificate_rules' => $certificateRules]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    public function changeClassAgeCriterion(): void
    {
        $user = $this->assertAdminAccess();
        try {
            if (empty($_SESSION['class_age_criterion_csrf']) || !is_string($_POST['csrf'] ?? null)
                || !hash_equals($_SESSION['class_age_criterion_csrf'], $_POST['csrf'])) {
                throw new \RuntimeException('Sessão inválida. Abra novamente a página de critério etário.');
            }
            $ageRule = (new \App\Services\ClassAgeCriterionService())->change(
                (int) ($_POST['turma_id'] ?? 0), (string) ($_POST['criterio'] ?? ''),
                (string) ($_POST['criterio_anterior'] ?? ''), (int) $user['conta_id'], true
            );
            $this->jsonResponse(['success' => true, 'age_rule' => $ageRule]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    private function buildSectionData(string $sectionName, array $user): array
    {
        if ($sectionName === 'turmas-professor' && !$this->canManageUserRoles($user)) {
            throw new \RuntimeException('Esta área é exclusiva do Admin e Admin Master.');
        }
        if ($sectionName === 'turmas-nivel') {
            $_SESSION['class_levels_csrf'] ??= bin2hex(random_bytes(32));
            return ['sectionName' => $sectionName, 'professorView' => false,
                'levelClasses' => (new \App\Services\ClassLevelService())->listClasses()];
        }
        if ($sectionName === 'turmas-atestados') {
            $_SESSION['class_certificate_rule_csrf'] ??= bin2hex(random_bytes(32));
            return ['sectionName'=>$sectionName,'professorView'=>false,'certificateRuleClasses'=>(new \App\Services\ClassCertificateRuleService())->listClasses()];
        }
        if ($sectionName === 'turmas-criterio-etario') {
            $_SESSION['class_age_criterion_csrf'] ??= bin2hex(random_bytes(32));
            $service = new \App\Services\CourseEnrollmentService();
            return ['sectionName' => $sectionName, 'professorView' => false,
                'ageCriterionClasses' => $service->listClassesForManagement()];
        }

        $data = [
            'sectionName' => $sectionName,
        ];

        if ($sectionName === 'graficos-agendamento') {
            $data['agendaChartOptions'] = (new AgendaChartService())->options();
        }
        if ($sectionName === 'graficos-pessoas') {
            $data['peopleChartOptions'] = (new \App\Services\PeopleChartService())->options();
        }

        if ($sectionName === 'graficos') {
            $data['chartOptions'] = (new AdminChartService())->options();
        }

        if ($sectionName === 'usuarios-online') {
            $data['onlineLimit'] = max(1, min(AdminService::MAX_ONLINE_SESSIONS_LIMIT, (int) ($_GET['online_limit'] ?? 25)));
            $data['onlineType'] = trim((string) ($_GET['online_type'] ?? 'todos'));
            $data['onlineDevice'] = trim((string) ($_GET['online_device'] ?? 'todos'));
            $data['onlineSort'] = trim((string) ($_GET['online_sort'] ?? 'atividade'));
            $data['onlineSessions'] = $this->adminService->listOnlineSessions($data['onlineLimit'], $data['onlineType'], $data['onlineDevice'], $data['onlineSort']);
        }

        if ($sectionName === 'inscricoes') {
            $courseEnrollmentService = new CourseEnrollmentService();
            $data['courseEnrollmentSortBy'] = trim((string) ($_GET['ordenar_por'] ?? 'ordem_inscricao'));
            $data['courseEnrollmentSortDirection'] = trim((string) ($_GET['direcao'] ?? 'asc'));
            $data['courseEnrollmentStatusFilter'] = trim((string) ($_GET['status'] ?? 'todos'));
            $data['courseEnrollmentConditionFilter'] = trim((string) ($_GET['condicao'] ?? 'todas'));
            $data['courseEnrollmentClassId'] = max(0, (int) ($_GET['turma_id'] ?? 0));
            $data['courseEnrollmentClassName'] = trim((string) ($_GET['turma_nome'] ?? ''));
            $data['courseEnrollmentGroupBy'] = in_array(($_GET['agrupar_por'] ?? ''), ['local', 'modalidade'], true) ? (string) $_GET['agrupar_por'] : '';
            $data['courseEnrollmentSeasonId'] = max(0, (int) ($_GET['temporada_id'] ?? 0));
            $data['courseEnrollmentGroupId'] = max(0, (int) ($_GET['grupo_id'] ?? 0));
            $data['courseEnrollmentSecondaryGroupId'] = max(0, (int) ($_GET['grupo_secundario_id'] ?? 0));
            $data['courseEnrollmentPage'] = max(1, (int) ($_GET['pagina'] ?? 1));
            $data['courseEnrollmentFilterOptions'] = $courseEnrollmentService->enrollmentManagementFilters($data['courseEnrollmentSeasonId'], $data['courseEnrollmentGroupBy'], $data['courseEnrollmentGroupId']);
            $data['courseEnrollmentsManagement'] = $courseEnrollmentService->listForManagement($data['courseEnrollmentSortBy'], $data['courseEnrollmentSortDirection'], $data['courseEnrollmentStatusFilter'], $data['courseEnrollmentConditionFilter'], $data['courseEnrollmentClassId'], 0, $data['courseEnrollmentSeasonId'], $data['courseEnrollmentGroupBy'], $data['courseEnrollmentGroupId'], $data['courseEnrollmentSecondaryGroupId'], $data['courseEnrollmentPage']);
            $data['courseEnrollmentsByPerson'] = $courseEnrollmentService->enrollmentSummariesByPerson(array_column($data['courseEnrollmentsManagement'], 'pessoa_id'));
            $data['courseEnrollmentStatusSummary'] = $courseEnrollmentService->enrollmentStatusSummaryForManagement($data['courseEnrollmentClassId'], $data['courseEnrollmentSeasonId'], $data['courseEnrollmentGroupBy'], $data['courseEnrollmentGroupId'], $data['courseEnrollmentSecondaryGroupId']);
        }

        if ($sectionName === 'pagina-professor') {
            $data['professorPageConfig'] = (new \App\Services\ProfessorPageService())->get();
        }

        if ($sectionName === 'pagina-ajuda') {
            $data['tutorialPage'] = (new TutorialPageService())->get();
        }

        if ($sectionName === 'ajuda') {
            $data['tutorialHelp'] = (new TutorialPageService('admin'))->get();
            $data['canManageTutorialHelp'] = $this->canAccessMasterSections($user);
            if ($data['canManageTutorialHelp']) {
                $_SESSION['staff_help_csrf'] ??= bin2hex(random_bytes(32));
                $data['tutorialHelpLibraries'] = ['admin' => $data['tutorialHelp'], 'professor' => (new TutorialPageService('professor'))->get()];
            }
        }

        if ($sectionName === 'validar-condicoes') {
            $data['conditionValidationRows'] = $this->adminService->listPeopleRequiringConditionValidation(
                trim((string) ($_GET['validation_search'] ?? '')),
                (array) ($_GET['validation_conditions'] ?? []),
                (array) ($_GET['validation_statuses'] ?? []),
                (array) ($_GET['validation_documentation'] ?? []),
                true,
                (array) ($_GET['validation_analysis'] ?? [])
            );
        }
        if ($sectionName === 'validar-atestados') {
            $data['healthCertificateValidationRows'] = $this->adminService->listPeopleRequiringHealthCertificateValidation();
        }
        if ($sectionName === 'correcao-de-dados') {
            $data['identityCorrections'] = (new IdentityCorrectionService())->list();
        }

        if (in_array($sectionName, ['usuarios-pessoas', 'usuarios'], true)) {
            (new AccountAccessService())->revokeExpiredRoles();
            $peopleLimit = (int) ($_GET['people_limit'] ?? AdminService::DEFAULT_PEOPLE_LIMIT);
            $peopleLimit = max(1, min(AdminService::MAX_PEOPLE_LIMIT, $peopleLimit));
            $usersLimit = (int) ($_GET['users_limit'] ?? AdminService::DEFAULT_PEOPLE_LIMIT);
            $usersLimit = max(1, min(AdminService::MAX_PEOPLE_LIMIT, $usersLimit));
            $data['peopleSearch'] = (string) ($_GET['people_search'] ?? '');
            $data['usersSearch'] = (string) ($_GET['users_search'] ?? '');
            $data['usersRole'] = is_string($_GET['users_role'] ?? '') ? ($_GET['users_role'] ?? '') : '';

            $data['peopleConditions'] = AdminService::normalizePeopleConditions($_GET['people_conditions'] ?? []);
            $data['people'] = $this->adminService->listUsersAndDependents($peopleLimit, (string) $data['peopleSearch'], $data['peopleConditions']);
            $data['usersOnly'] = $this->adminService->listUsersOnly($usersLimit, (string) $data['usersSearch'], $data['usersRole']);
            $data['peopleUsersTotals'] = $this->adminService->peopleAndUsersTotals();
            $data['availableRoles'] = $this->adminService->listRolesForManagement();
            $data['canManageRoles'] = $this->canManageUserRoles($user);
            $data['canManageAllRoles'] = $this->canAccessMasterSections($user);
            $data['peopleLimit'] = $peopleLimit;
            $data['usersLimit'] = $usersLimit;
            $data['peopleLimitMax'] = AdminService::MAX_PEOPLE_LIMIT;
            $data['initialPeopleListView'] = $sectionName === 'usuarios' ? 'users' : 'people';
        }

        if ($sectionName === 'migracao-cadastros') {
            $migrationLimit = (int) ($_GET['migration_limit'] ?? ExternalPersonService::DEFAULT_LIST_LIMIT);
            $migrationLimit = max(1, min(ExternalPersonService::MAX_LIST_LIMIT, $migrationLimit));
            $data['migrationSearch'] = (string) ($_GET['migration_search'] ?? '');
            $data['migrationLimit'] = $migrationLimit;
            $data['migrationLimitMax'] = ExternalPersonService::MAX_LIST_LIMIT;
            $data['migrationRows'] = $this->externalPersonService->listForAdmin($migrationLimit, (string) $data['migrationSearch']);
            $data['migrationSummary'] = $this->externalPersonService->adminSummary();
        }

        if ($sectionName === 'migracao-atestados') {
            foreach (['clinico', 'dermatologico'] as $type) {
                $prefix = $type === 'clinico' ? 'clinical' : 'dermatological';
                $limit = max(1, min(
                    ExternalHealthCertificateService::MAX_LIST_LIMIT,
                    (int) ($_GET[$prefix . '_limit'] ?? ExternalHealthCertificateService::DEFAULT_LIST_LIMIT)
                ));
                $search = trim((string) ($_GET[$prefix . '_search'] ?? ''));
                $data[$prefix . 'Limit'] = $limit;
                $data[$prefix . 'Search'] = $search;
                $data[$prefix . 'Rows'] = $this->externalHealthCertificateService->listForAdmin($limit, $search, $type);
            }
            $data['healthMigrationLimitMax'] = ExternalHealthCertificateService::MAX_LIST_LIMIT;
            $data['healthMigrationSummary'] = $this->externalHealthCertificateService->summary();
        }

        if ($sectionName === 'agenda') {
            $agendaService = new AgendaService();
            $locationId = (int) ($_GET['local_treino_id'] ?? 0);
            $modalityId = (int) ($_GET['modalidade_id'] ?? 0);
            $dailyDate = trim((string) ($_GET['data_agendamento'] ?? date('Y-m-d')));
            $dailyLocationId = (int) ($_GET['agendamento_local_treino_id'] ?? 0);
            $dailySpaceId = (int) ($_GET['agendamento_espaco_treino_id'] ?? 0);

            try {
                $normalizedDailyDate = DateTimeImmutable::createFromFormat('Y-m-d', $dailyDate);
                $dailyDate = $normalizedDailyDate instanceof DateTimeImmutable && $normalizedDailyDate->format('Y-m-d') === $dailyDate
                    ? $normalizedDailyDate->format('Y-m-d')
                    : date('Y-m-d');
            } catch (\Throwable $e) {
                $dailyDate = date('Y-m-d');
            }

            $data['trainingSpaces'] = $this->adminService->listTrainingSpacesForManagement();

            if ($dailySpaceId > 0) {
                $selectedDailySpace = null;

                foreach ($data['trainingSpaces'] as $trainingSpace) {
                    if ((int) ($trainingSpace['id'] ?? 0) === $dailySpaceId) {
                        $selectedDailySpace = $trainingSpace;
                        break;
                    }
                }

                if (
                    $selectedDailySpace === null
                    || (
                        $dailyLocationId > 0
                        && (int) ($selectedDailySpace['local_treino_id'] ?? 0) !== $dailyLocationId
                    )
                ) {
                    $dailySpaceId = 0;
                }
            }

            $data['modalities'] = $this->adminService->listModalitiesForManagement();
            $data['scheduleFilterOptions'] = $agendaService->activeWeeklyScheduleFilterOptions(true);
            $data['selectedLocationId'] = $locationId > 0 ? $locationId : 0;
            $data['selectedModalityId'] = $modalityId > 0 ? $modalityId : 0;
            $data['selectedDailyDate'] = $dailyDate;
            $data['selectedDailyLocationId'] = $dailyLocationId > 0 ? $dailyLocationId : 0;
            $data['selectedDailySpaceId'] = $dailySpaceId > 0 ? $dailySpaceId : 0;
            $data['weeklySchedules'] = $this->adminService->listWeeklySchedulesForManagement($locationId, $modalityId);
            $courseService = new CourseEnrollmentService();
            $data['courseProfessors'] = $courseService->listProfessors();
            $data['courseInterns'] = $courseService->listInterns();
            $data['currentAccountId'] = (int) ($user['conta_id'] ?? 0);
            $data['specialSchedules'] = $this->adminService->listSpecialSchedulesForManagement($locationId, $modalityId);
            $data['dailyBookings'] = $this->adminService->listDailyBookingsForManagement($dailyDate, $dailyLocationId, $dailySpaceId);
            $data['currentAdminName'] = (string) ($user['nome_completo'] ?? '');
        }

        if ($sectionName === 'pop-ups') {
            $data['canManageSitePopups'] = $this->canManageSitePopups($user);
            $data['sitePopups'] = $this->sitePopupService->listAll();
            $data['popupPages'] = $this->sitePopupService->availablePages();
        }

        if ($sectionName === 'pagina-home') {
            $homeScheduleOptions = (new AgendaService())->activeWeeklyScheduleFilterOptions(true);
            $data['homeInfoBox'] = $this->homeInfoService->getHomeInfoBoxForAdmin();
            $data['homeHighlightCards'] = $this->homeInfoService->getHighlightCardsForAdmin();
            $data['homeHeroContent'] = $this->homeInfoService->getHeroContentForAdmin();
            $data['homeHeaderContent'] = array_merge($this->homeInfoService->getLogoContent(true), $this->homeInfoService->getContactContent(true));
            $data['footerContent'] = $this->homeInfoService->getFooterContent(true);
            $data['locations'] = (new AgendaService())->listLocations();
            $data['suggestedLocations'] = array_slice($data['locations'], 0, 3);
            $data['trainingLocations'] = $homeScheduleOptions['locations'] ?? [];
            $data['suggestedTrainingLocations'] = array_slice($data['trainingLocations'], 0, 3);
            $data['trainingModalities'] = $homeScheduleOptions['modalities'] ?? [];
            $data['courseModalities'] = (new AgendaService())->listModalities();
            $data['weeklyTrainingModalityNames'] = (new AgendaService())->activeWeeklyScheduleModalityNames();
            $data['homeCoursesLocationsContent'] = $this->homeInfoService->getCoursesLocationsContent(true);
            $data['homeTrainingLocationsContent'] = $this->homeInfoService->getTrainingLocationsContent(true);
            $data['homeCourseModalitiesContent'] = $this->homeInfoService->getCourseModalitiesContent(true);
            $data['posts'] = $this->blogService->listPublishedPosts(['limit' => 3]);
            $data['homeSpecialEvents'] = $this->adminService->listPublishedSpecialSchedules('home', 3);
            $data['blogSpecialEvents'] = $this->adminService->listPublishedSpecialSchedules('blog', 6);
            $data['homeInfoMaxParagraphs'] = HomeInfoService::MAX_PARAGRAPHS;
            $data['homeInfoMaxTitleLength'] = HomeInfoService::MAX_TITLE_LENGTH;
            $data['homeInfoMaxParagraphLength'] = HomeInfoService::MAX_PARAGRAPH_LENGTH;
        }

        if ($sectionName === 'blog') {
            $data['officialCommunication'] = $this->officialCommunicationService->getBlogBlock(true);
            $data['blogAdminPosts'] = $this->blogService->listPostsForAdmin();
            $data['blogInactivePosts'] = $this->blogService->listInactivePostsForAdmin();
            $data['posts'] = $data['blogAdminPosts'];
            $data['featuredPosts'] = array_slice(array_values(array_filter($data['blogAdminPosts'], static fn (array $post): bool => (int) ($post['destaque'] ?? 0) === 1)), 0, 3);
            $data['categories'] = $this->blogService->listPublicCategories();
            $data['archiveMonths'] = $this->blogService->listArchiveMonths();
            $data['search'] = '';
            $data['selectedCategory'] = '';
            $data['blogSummary'] = $this->blogService->adminSummary();
            $data['blogCategories'] = $this->blogService->listPublicCategories();
            $data['blogSpecialEvents'] = $this->adminService->listPublishedSpecialSchedules('blog', 20);
        }

        if ($sectionName === 'locais-espacos') {
            $data['locationSearch'] = (string) ($_GET['location_search'] ?? '');
            $data['locationLimit'] = (int) ($_GET['location_limit'] ?? AdminService::DEFAULT_TRAINING_LOCATION_LIMIT);
            $data['locationLimit'] = max(1, min(AdminService::MAX_TRAINING_LOCATION_LIMIT, (int) $data['locationLimit']));
            $data['locationLimitMax'] = AdminService::MAX_TRAINING_LOCATION_LIMIT;
            $data['trainingLocations'] = $this->adminService->listTrainingLocationsForManagement(
                (string) $data['locationSearch'],
                (int) $data['locationLimit']
            );
            $data['locationPopups'] = $this->locationPopupService->listAll();
            $data['eligibleLocationManagers'] = $this->adminService->listEligibleLocationManagers();
            $data['spaceSearch'] = (string) ($_GET['space_search'] ?? '');
            $data['spaceLimit'] = (int) ($_GET['space_limit'] ?? AdminService::DEFAULT_TRAINING_SPACE_LIMIT);
            $data['spaceLimit'] = max(1, min(AdminService::MAX_TRAINING_SPACE_LIMIT, (int) $data['spaceLimit']));
            $data['spaceLimitMax'] = AdminService::MAX_TRAINING_SPACE_LIMIT;
            $data['spaceFormLocations'] = $this->adminService->listTrainingLocationsForSpaceForm();
            $data['eligibleSpaceSupervisors'] = $this->adminService->listEligibleSpaceSupervisors();
            $data['spaceAccessibilityOptions'] = (new SpaceAccessibilityService())->options();
            $data['spaceAccessibilityBarrierOptions'] = (new SpaceAccessibilityService())->barrierOptions();
            $data['trainingSpaces'] = $this->adminService->listTrainingSpacesForManagement(
                (string) $data['spaceSearch'],
                (int) $data['spaceLimit']
            );
            $data['spaceSuspensions'] = $this->adminService->listSpaceSuspensionsForManagement();
        }

        if ($sectionName === 'modalidades') {
            $data['modalitySearch'] = (string) ($_GET['modality_search'] ?? '');
            $data['modalityLimit'] = max(1, min(AdminService::MAX_MODALITY_LIMIT, (int) ($_GET['modality_limit'] ?? AdminService::DEFAULT_MODALITY_LIMIT)));
            $data['modalityLimitMax'] = AdminService::MAX_MODALITY_LIMIT;
            $data['modalitiesManagement'] = $this->adminService->listModalitiesForAdmin($data['modalitySearch'], $data['modalityLimit']);
            $data['courseModalitiesManagement'] = $this->adminService->listModalitiesForManagement();
            $courseService = new CourseEnrollmentService();
            $data['courseSeasons'] = $courseService->listSeasonsForManagement();
            $data['modalitySchedules'] = \App\Services\ModalityScheduleHistoryService::attach($courseService->listModalitySchedulesForManagement());
            $data['modalityPopups'] = $this->modalityPopupService->listAll();
            $data['courseLocationsManagement'] = $this->adminService->listTrainingLocationsForSpaceForm();
        }

        if (in_array($sectionName, ['temporadas', 'turmas', 'turmas-locais', 'turmas-professor', 'cronograma-turmas', 'status-turmas'], true)) {
            $courseService = new CourseEnrollmentService();
            $data['courseManagementView'] = $sectionName;
            $data['courseSeasons'] = $courseService->listSeasonsForManagement();
            $data['courseSeasonOrigins'] = $courseService->listSeasonOriginsForManagement();
            $data['courseClasses'] = $courseService->listClassesForManagement();
            $focusedClassId = (int) ($_GET['visualizar_turma'] ?? 0);
            if ($sectionName === 'turmas' && $focusedClassId > 0) {
                $data['focusedClasses'] = array_values(array_filter($data['courseClasses'], static fn(array $class): bool => (int) $class['id'] === $focusedClassId));
            }
            $data['modalitySchedules'] = $courseService->listModalitySchedulesForManagement();
            $data['courseProfessors'] = $courseService->listProfessors();
            $data['courseInterns'] = $courseService->listInterns();
            $data['courseModalitiesManagement'] = $this->adminService->listModalitiesForManagement();
            $data['courseLocationsManagement'] = $this->adminService->listTrainingLocationsForSpaceForm();
            $data['courseSpacesManagement'] = $this->adminService->listTrainingSpacesForManagement();
        }

        if ($sectionName === 'configuracoes') {
            $data['acceptedRanges'] = $this->cepService->listAcceptedRanges();
            $data['cepExceptions'] = $this->cepService->listCepExceptions();
        }

        if ($sectionName === 'outras-areas') {
            $data['courseSeasonOrigins'] = (new CourseEnrollmentService())->listSeasonOriginsForManagement();
        }

        return $data;
    }

    private function renderSeasonOriginRowsHtml(array $courseSeasonOrigins): string
    {
        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/season_origin_rows.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza o modal de validação administrativa de condicao.
     */
    private function renderConditionValidationModalHtml(array $modalData): string
    {
        ob_start();
        extract($modalData, EXTR_SKIP);
        require ROOT_PATH . '/app/Views/admin/partials/condition_validation_modal.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza somente o quadro da fila administrativa de condicoes.
     */
    private function renderConditionValidationPanelHtml(array $conditionValidationRows): string
    {
        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/condition_validation_panel.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza o modal de validação administrativa de atestado de saude.
     */
    private function renderHealthCertificateValidationModalHtml(array $modalData): string
    {
        ob_start();
        extract($modalData, EXTR_SKIP);
        require ROOT_PATH . '/app/Views/admin/partials/health_certificate_validation_modal.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza o card de comunicacao oficial no admin.
     */
    private function renderOfficialCommunicationCardHtml(array $officialCommunication): string
    {
        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/official_communication_card.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza somente o quadro da fila administrativa de atestados.
     */
    private function renderHealthCertificateValidationPanelHtml(array $healthCertificateValidationRows): string
    {
        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/health_certificate_validation_panel.php';
        return (string) ob_get_clean();
    }

    /**
     * Renderiza os fragmentos atualizados da gestão de espaços e suspensões.
     */
    private function renderSpaceManagementFragments(): array
    {
        $spaceSearch = trim((string) ($_POST['space_search'] ?? ''));
        $spaceLimit = (int) ($_POST['space_limit'] ?? AdminService::DEFAULT_TRAINING_SPACE_LIMIT);
        $spaceLimit = max(1, min(AdminService::MAX_TRAINING_SPACE_LIMIT, $spaceLimit));
        $trainingSpaces = $this->adminService->listTrainingSpacesForManagement($spaceSearch, $spaceLimit);
        $spaceSuspensions = $this->adminService->listSpaceSuspensionsForManagement();

        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/training_space_rows.php';
        $spacesHtml = (string) ob_get_clean();

        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/location_suspension_rows.php';
        $suspensionsHtml = (string) ob_get_clean();

        return [
            'spaces_html' => $spacesHtml,
            'suspensions_html' => $suspensionsHtml,
        ];
    }

    public function modalityList(): void
    {
        $this->assertAdminAccess();
        try {
            $modalities = $this->adminService->listModalitiesForAdmin(
                (string) ($_GET['modality_search'] ?? ''),
                (int) ($_GET['modality_limit'] ?? AdminService::DEFAULT_MODALITY_LIMIT)
            );
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/modality_rows.php';
            $this->jsonResponse(['success' => true, 'html' => (string) ob_get_clean()]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) ob_end_clean();
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function modalityDetails(): void
    {
        $this->assertAdminAccess();
        try {
            $this->jsonResponse(['success' => true, 'modality' => $this->adminService->getModalityForManagement((int) ($_GET['id'] ?? 0))]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function storeModality(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $modality = $this->adminService->createModality((int) ($user['conta_id'] ?? 0), $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Modalidade cadastrada com sucesso.', 'modality' => $modality]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function updateModality(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $modality = $this->adminService->updateModality((int) ($user['conta_id'] ?? 0), $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Modalidade atualizada com sucesso.', 'modality' => $modality]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteModality(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->adminService->deleteModality(
                (int) ($user['conta_id'] ?? 0),
                (int) ($_POST['modalidade_id'] ?? 0)
            );
            $this->jsonResponse(['success' => true, 'message' => 'Modalidade excluída com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function modalityScheduleHistory(): void
    {
        $this->assertAdminAccess();
        try {
            $this->jsonResponse(['success'=>true, 'history'=>\App\Services\ModalityScheduleHistoryService::details((int)($_GET['id'] ?? 0))]);
        } catch (\Throwable $e) { $this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422); }
    }

    public function enrollmentMovementCopies(): void
    {
        $user=$this->assertAdminAccess();
        try {
            $result=(new \App\Services\EnrollmentMovementService())->copies((int)($_GET['inscricao_id']??0),(int)$user['conta_id'],true);
            $this->jsonResponse(['success'=>true,'copies'=>$result]);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementPreview(): void
    {
        $user=$this->assertAdminAccess();
        try {
            if(empty($_SESSION['enrollment_movement_csrf'])||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['enrollment_movement_csrf'],$_POST['csrf']))throw new \RuntimeException('Sessão inválida. Abra novamente a movimentação.');
            $result=(new \App\Services\EnrollmentMovementService())->preview($_POST,(int)$user['conta_id'],true);
            $this->jsonResponse(['success'=>true,'compatibility'=>$result]);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementContext(): void
    {
        $user=$this->assertAdminAccess();
        try {
            $_SESSION['enrollment_movement_csrf'] ??= bin2hex(random_bytes(32));
            $context=(new \App\Services\EnrollmentMovementService())->context((int)($_GET['turma_id']??0),(int)$user['conta_id'],true);
            $this->jsonResponse(['success'=>true,'context'=>$context,'csrf'=>$_SESSION['enrollment_movement_csrf']]);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementSave(): void
    {
        $user=$this->assertAdminAccess();
        try {
            if (empty($_SESSION['enrollment_movement_csrf']) || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['enrollment_movement_csrf'],$_POST['csrf'])) throw new \RuntimeException('Sessão de movimentação inválida. Abra novamente o modal.');
            $result=(new \App\Services\EnrollmentMovementService())->move($_POST,(int)$user['conta_id'],true);
            $this->jsonResponse(['success'=>true,'result'=>$result,'message'=>$result['quantidade'].' inscrições enviadas com sucesso.']);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementDelete(): void
    {
        $user=$this->assertAdminAccess();
        try {
            if (empty($_SESSION['enrollment_movement_csrf']) || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['enrollment_movement_csrf'],$_POST['csrf'])) throw new \RuntimeException('Sessão inválida. Atualize a lista de inscrições.');
            if (empty($_POST['confirmar_exclusao'])) throw new \RuntimeException('Confirme a exclusão definitiva.');
            (new \App\Services\EnrollmentMovementService())->delete((int)($_POST['inscricao_id']??0),(int)$user['conta_id']);
            $this->jsonResponse(['success'=>true,'message'=>'Inscrição movida excluída definitivamente. O histórico da movimentação foi preservado.']);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }

    public function modalityScheduleClasses(): void
    {
        $this->assertAdminAccess();
        try {
            $this->jsonResponse(['success'=>true,'schedule'=>(new \App\Services\ModalityScheduleClassService())->list((int)($_GET['id'] ?? 0))]);
        } catch (\Throwable $e) { $this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422); }
    }

    public function storeModalitySchedule(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $result = (new CourseEnrollmentService())->saveModalitySchedule((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => !empty($_POST['cronograma_modalidade_id']) ? 'Cronograma atualizado com sucesso.' : 'Cronograma criado com sucesso.', 'cronograma' => $result]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function deleteModalitySchedule(): void
    {
        $user = $this->assertAdminAccess();
        try {
            (new CourseEnrollmentService())->deleteModalitySchedule((int) $user['conta_id'], (int) ($_POST['cronograma_modalidade_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Cronograma excluído com sucesso.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function storeCourseSeason(): void
    {
        $user = $this->assertAdminAccess();
        try {
            if (($_POST['operacao'] ?? '') === 'editar' && (int) ($_POST['id'] ?? 0) <= 0) {
                throw new \RuntimeException('Não foi possível identificar a temporada que será editada.');
            }
            (new CourseEnrollmentService())->createSeason((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => !empty($_POST['id']) ? 'Temporada atualizada com sucesso.' : 'Temporada criada com sucesso.', 'html' => $this->renderCourseManagementPanelHtml('temporadas')]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function deleteCourseSeason(): void
    {
        $user = $this->assertAdminAccess();
        if (!$this->canAccessMasterSections($user)) {
            $this->jsonResponse(['success' => false, 'message' => 'Somente o administrador master pode excluir temporadas.'], 403);
            return;
        }
        try {
            (new CourseEnrollmentService())->deleteSeason((int) $user['conta_id'], (int) ($_POST['temporada_id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'message' => 'Temporada excluída com sucesso.',
                'html' => $this->renderCourseManagementPanelHtml('temporadas'),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function changeCourseSeasonStatus(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $action = trim((string) ($_POST['acao'] ?? ''));
            if (!in_array($action, ['suspender', 'reativar'], true)) {
                throw new \RuntimeException('A ação informada para a temporada é inválida.');
            }
            (new CourseEnrollmentService())->setSeasonSuspended(
                (int) $user['conta_id'],
                (int) ($_POST['temporada_id'] ?? 0),
                $action === 'suspender'
            );
            $this->jsonResponse([
                'success' => true,
                'message' => $action === 'suspender' ? 'Temporada suspensa com sucesso.' : 'Temporada reativada com sucesso.',
                'html' => $this->renderCourseManagementPanelHtml('temporadas'),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function storeSeasonOrigin(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $service = new CourseEnrollmentService();
            $data = $_POST;
            $data['id'] = 0;
            $service->saveSeasonOrigin((int) $user['conta_id'], $data);
            $this->jsonResponse([
                'success' => true,
                'message' => 'Origem da temporada criada com sucesso.',
                'html' => $this->renderSeasonOriginRowsHtml($service->listSeasonOriginsForManagement()),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function updateSeasonOrigin(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $originId = (int) ($_POST['origem_temporada_id'] ?? 0);
            if ($originId <= 0) {
                throw new \RuntimeException('Não foi possível identificar a origem da temporada que será editada.');
            }
            $service = new CourseEnrollmentService();
            $data = $_POST;
            $data['id'] = $originId;
            $service->saveSeasonOrigin((int) $user['conta_id'], $data);
            $this->jsonResponse([
                'success' => true,
                'message' => 'Origem da temporada atualizada com sucesso.',
                'html' => $this->renderSeasonOriginRowsHtml($service->listSeasonOriginsForManagement()),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteSeasonOrigin(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $service = new CourseEnrollmentService();
            $service->deleteSeasonOrigin(
                (int) $user['conta_id'],
                (int) ($_POST['origem_temporada_id'] ?? 0)
            );
            $this->jsonResponse([
                'success' => true,
                'message' => 'Origem da temporada excluída com sucesso.',
                'html' => $this->renderSeasonOriginRowsHtml($service->listSeasonOriginsForManagement()),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function storeCourseClass(): void
    {
        $user = $this->assertAdminAccess();
        try {
            if (($_POST['operacao'] ?? '') === 'editar' && (int) ($_POST['id'] ?? 0) <= 0) {
                throw new \RuntimeException('Não foi possível identificar a turma que será editada.');
            }
            $classData = $_POST;
            $classData['_atribuir_criador_como_professor'] = 1;
            (new CourseEnrollmentService())->createClass((int) $user['conta_id'], $classData);
            $view = in_array(($_POST['course_management_view'] ?? ''), ['turmas-locais', 'turmas-professor'], true) ? $_POST['course_management_view'] : 'turmas';
            $this->jsonResponse(['success' => true, 'message' => !empty($_POST['id']) ? 'Turma [' . (int) $_POST['id'] . '] atualizada com sucesso.' : 'Turma criada com sucesso.', 'html' => $this->renderCourseManagementPanelHtml($view)]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function removeCourseEnrollment(): void
    {
        $user=$this->assertAdminAccess();
        if(!$this->canAccessMasterSections($user)){
            $this->jsonResponse(['success'=>false,'message'=>'Somente o Admin Master pode remover inscrições definitivamente.'],403);
            return;
        }
        try{
            if(empty($_SESSION['enrollment_removal_csrf']) || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['enrollment_removal_csrf'],$_POST['csrf']))throw new \RuntimeException('Sessão inválida. Atualize a lista de inscritos.');
            $result=(new \App\Services\EnrollmentRemovalService())->remove((int)($_POST['inscricao_id']??0),(int)$user['conta_id'],(string)($_POST['motivo']??''),(string)($_POST['confirmacao']??''));
            $this->jsonResponse(array_merge(['success'=>true],$result));
        }catch(\Throwable $error){$this->jsonResponse(['success'=>false,'message'=>$error->getMessage()],422);}
    }

    public function updateCourseEnrollmentStatus(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $courseEnrollmentService = new CourseEnrollmentService();
            $result = $courseEnrollmentService->changeStatus(
                (int) ($_POST['inscricao_id'] ?? 0),
                trim((string) ($_POST['status'] ?? '')),
                (int) ($user['conta_id'] ?? 0),
                trim((string) ($_POST['motivo'] ?? '')),
                trim((string) ($_POST['suspensa_fim'] ?? '')) ?: null,
                trim((string) ($_POST['token'] ?? '')),
                trim((string) ($_POST['vaga_informada_em'] ?? '')) ?: null,
                !empty($_POST['vaga_informada'])
            );

            $courseEnrollmentSortBy = trim((string) ($_POST['ordenar_por'] ?? 'ordem_inscricao'));
            $courseEnrollmentSortDirection = trim((string) ($_POST['direcao'] ?? 'asc'));
            $courseEnrollmentStatusFilter = trim((string) ($_POST['status_filtro'] ?? 'todos'));
            $courseEnrollmentConditionFilter = trim((string) ($_POST['condicao_filtro'] ?? 'todas'));
            $courseEnrollmentClassId = max(0, (int) ($_POST['turma_id'] ?? 0));
            $courseEnrollmentClassName = trim((string) ($_POST['turma_nome'] ?? ''));
            $courseEnrollmentGroupBy = in_array(($_POST['agrupar_por'] ?? ''), ['local', 'modalidade'], true) ? (string) $_POST['agrupar_por'] : '';
            $courseEnrollmentSeasonId = max(0, (int) ($_POST['temporada_id'] ?? 0));
            $courseEnrollmentGroupId = max(0, (int) ($_POST['grupo_id'] ?? 0));
            $courseEnrollmentSecondaryGroupId = max(0, (int) ($_POST['grupo_secundario_id'] ?? 0));
            $courseEnrollmentPage = max(1, (int) ($_POST['pagina'] ?? 1));
            $courseEnrollmentFilterOptions = $courseEnrollmentService->enrollmentManagementFilters($courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId);
            $courseEnrollmentsManagement = $courseEnrollmentService->listForManagement($courseEnrollmentSortBy, $courseEnrollmentSortDirection, $courseEnrollmentStatusFilter, $courseEnrollmentConditionFilter, $courseEnrollmentClassId, 0, $courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId, $courseEnrollmentSecondaryGroupId, $courseEnrollmentPage);
            $courseEnrollmentsByPerson = $courseEnrollmentService->enrollmentSummariesByPerson(array_column($courseEnrollmentsManagement, 'pessoa_id'));
            $courseEnrollmentStatusSummary = $courseEnrollmentService->enrollmentStatusSummaryForManagement($courseEnrollmentClassId, $courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId, $courseEnrollmentSecondaryGroupId);
            $professorView = false;
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/course_enrollment_panel.php';
            $this->jsonResponse([
                'success' => true,
                'message' => !empty($result['capacity_warning']['message'])
                    ? (string) $result['capacity_warning']['message']
                    : 'Status da inscrição atualizado com sucesso.',
                'warning' => $result['capacity_warning'] ?? null,
                'panel_html' => (string) ob_get_clean(),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function personBookings(): void
    {
        $this->assertAdminAccess();
        try {
            $bookingHistory = (new \App\Services\DashboardBookingService())->listForPerson(
                (int) ($_GET['id'] ?? 0), (int) ($_GET['ano_agendamentos'] ?? 0), (int) ($_GET['mes_agendamentos'] ?? 0)
            );
            $bookingAdminPerson = $bookingHistory['person'];
            ob_start();
            require ROOT_PATH . '/app/Views/dashboard/partials/booking_history.php';
            $html = (string) ob_get_clean();
            $this->jsonResponse(['success' => true, 'person' => $bookingAdminPerson, 'html' => $html]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function personEnrollments(): void
    {
        $this->assertAdminAccess();

        try {
            $this->jsonResponse(array_merge(['success'=>true], $this->adminService->personEnrollmentHistory(
                (int) ($_GET['id'] ?? 0), (int) ($_GET['temporada_id'] ?? 0)
            )));
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function classCopyOptions(): void
    {
        $this->assertAdminAccess();
        try {
            $service = new \App\Services\ClassCopyService();
            $stage = trim((string) ($_GET['etapa'] ?? 'temporadas'));
            if ($stage === 'temporadas') {
                $payload = ['items' => $service->sourceSeasons()];
            } elseif ($stage === 'turmas') {
                $payload = ['items' => $service->sourceClassesForDestinationFilters(
                    trim((string) ($_GET['temporada_origem'] ?? '')),
                    (int) ($_GET['modalidade_destino_id'] ?? 0),
                    (int) ($_GET['local_destino_id'] ?? 0)
                )];
            } elseif ($stage === 'detalhe') {
                $payload = $service->copyData(
                    trim((string) ($_GET['temporada_origem'] ?? '')),
                    (int) ($_GET['turma_origem_id'] ?? 0),
                    (int) ($_GET['temporada_destino_id'] ?? 0),
                    (int) ($_GET['modalidade_destino_id'] ?? 0),
                    (int) ($_GET['local_destino_id'] ?? 0)
                );
            } else {
                throw new \RuntimeException('Etapa de cópia de turma inválida.');
            }
            $this->jsonResponse(array_merge(['success' => true], $payload));
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deactivateCourseRecord(): void
    {
        $user = $this->assertAdminAccess();
        try {
            (new CourseEnrollmentService())->deactivate(trim((string) ($_POST['entidade'] ?? '')), (int) ($_POST['id'] ?? 0), (int) $user['conta_id']);
            $view = trim((string) ($_POST['entidade'] ?? '')) === 'temporada' ? 'temporadas' : (in_array(($_POST['course_management_view'] ?? ''), ['turmas-locais', 'turmas-professor'], true) ? $_POST['course_management_view'] : 'turmas');
            $this->jsonResponse(['success' => true, 'message' => 'Registro inativado com sucesso.', 'html' => $this->renderCourseManagementPanelHtml($view)]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function changeCourseClassStatus(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $result = (new CourseEnrollmentService())->setClassOperationalStatus(
                (int) ($_POST['turma_id'] ?? 0),
                trim((string) ($_POST['status'] ?? '')),
                (int) $user['conta_id']
            );
            $this->jsonResponse([
                'success' => true,
                'message' => 'Status da turma alterado para “' . $result['status_label'] . '”.',
                'status' => $result['status'],
                'status_label' => $result['status_label'],
                'status_cronograma' => $result['status_cronograma'],
                'ativo' => $result['ativo'],
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function courseClassAttendance(): void
    {
        $this->assertAdminAccess();
        try {
            $attendance = (new CourseEnrollmentService())->classAttendanceRoster((int) ($_GET['turma_id'] ?? 0), trim((string) ($_GET['data'] ?? '')));
            ob_start(); require ROOT_PATH . '/app/Views/admin/partials/course_class_attendance.php'; $html = (string) ob_get_clean();
            $this->jsonResponse(['success' => true, 'html' => $html]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function printableCourseClassAttendance(): void
    {
        $this->assertAdminAccess();
        $this->outputAttendanceListPdf((int) ($_GET['turma_id'] ?? 0));
    }

    public function monthlyCourseClassAttendance(): void
    {
        $this->assertAdminAccess();
        try {
            $attendance = (new CourseEnrollmentService())->monthlyAttendanceList((int) ($_GET['turma_id'] ?? 0), trim((string) ($_GET['mes'] ?? '')));
            $attendance['backUrl'] = url('/admin?visualizar_turma=' . (int) $attendance['class']['id']) . '#admin-turmas';
            extract($attendance, EXTR_SKIP);
            require ROOT_PATH . '/app/Views/courses/monthly_attendance_list.php';
        } catch (\Throwable $e) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            echo $e->getMessage();
        }
    }

    public function printableCourseClassAddresses(): void
    {
        $this->assertAdminAccess();
        $this->outputAddressListPdf((int) ($_GET['turma_id'] ?? 0));
    }

    public function enrollmentTokens(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $tokens = (new CourseEnrollmentService())->listEnrollmentTokens((int) ($_GET['turma_id'] ?? 0), (int) $user['conta_id'], true);
            $this->jsonResponse(['success' => true, 'tokens' => $tokens]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function createEnrollmentToken(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $data = $_POST;
            $data['acesso_admin'] = 1;
            $token = (new CourseEnrollmentService())->createExceptionToken((int) $user['conta_id'], $data);
            $this->jsonResponse(['success' => true, 'message' => 'Token criado com sucesso.', 'token' => $token]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function excludeEnrollmentToken(): void
    {
        $user = $this->assertAdminAccess();
        try {
            (new CourseEnrollmentService())->excludeEnrollmentToken((int) ($_POST['token_id'] ?? 0), (int) $user['conta_id'], true);
            $this->jsonResponse(['success' => true, 'message' => 'Token marcado como excluído.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    private function outputAddressListPdf(int $classId): void
    {
        try {
            $data = (new CourseEnrollmentService())->printableAddressList($classId);
            $pdf = (new AddressListPdfService())->render($data['class'], $data['students']);
            while (ob_get_level() > 0) { ob_end_clean(); }
            header('Content-Type: application/pdf');
            header('Content-Length: ' . strlen($pdf));
            header('Content-Disposition: inline; filename="lista-enderecos-turma-' . $classId . '.pdf"');
            header('X-Content-Type-Options: nosniff');
            echo $pdf;
            exit;
        } catch (\Throwable $e) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            echo $e->getMessage();
            exit;
        }
    }

    private function outputAttendanceListPdf(int $classId): void
    {
        try {
            $attendance = (new CourseEnrollmentService())->printableAttendanceList($classId);
            $pdf = (new AttendanceListPdfService())->render($attendance['class'], $attendance['students']);
            while (ob_get_level() > 0) { ob_end_clean(); }
            header('Content-Type: application/pdf');
            header('Content-Length: ' . strlen($pdf));
            header('Content-Disposition: inline; filename="lista-chamada-turma-' . $classId . '.pdf"');
            header('X-Content-Type-Options: nosniff');
            echo $pdf;
            exit;
        } catch (\Throwable $e) {
            http_response_code(422);
            header('Content-Type: text/plain; charset=utf-8');
            echo $e->getMessage();
            exit;
        }
    }

    public function healthCertificateDocument(): void
    {
        $this->assertAdminAccess();
        try { $document=$this->adminService->getHealthCertificateDocumentForAdmin((int)($_GET['certificate_id']??0)); $path=ROOT_PATH.'/public'.(string)($document['caminho_arquivo']??''); if (!is_file($path)) throw new \RuntimeException('Arquivo não encontrado.'); while(ob_get_level()>0) ob_end_clean(); header('Content-Type: application/pdf'); header('Content-Length: '.filesize($path)); header('Content-Disposition: inline; filename="'.rawurlencode(basename((string)($document['nome_arquivo']??'atestado.pdf'))).'"'); header('X-Content-Type-Options: nosniff'); readfile($path); exit; } catch (\Throwable $e) { http_response_code(404); echo 'Arquivo não encontrado.'; exit; }
    }

    public function saveCourseClassAttendance(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $service = new CourseEnrollmentService();
            if (!empty($_POST['acao_matricula'])) {
                $classId=(int)($_POST['turma_id']??0); $date=trim((string)($_POST['data']??''));
                $service->changeAttendanceEnrollmentStatus($classId,(int)($_POST['inscricao_id']??0),trim((string)$_POST['acao_matricula']),(int)$user['conta_id'],$_POST);
                $attendance=$service->classAttendanceRoster($classId,$date); ob_start(); require ROOT_PATH.'/app/Views/admin/partials/course_class_attendance.php';
                $this->jsonResponse(['success'=>true,'message'=>'Matrícula atualizada.','html'=>(string)ob_get_clean()]); return;
            }
            $classId = (int) ($_POST['turma_id'] ?? 0); $date = trim((string) ($_POST['data'] ?? ''));
            $absenceReason = $service->saveClassAttendance($classId, (int) ($_POST['inscricao_id'] ?? 0), $date, trim((string) ($_POST['status'] ?? '')), trim((string) ($_POST['justificativa'] ?? '')), (int) $user['conta_id']);
            if ($absenceReason !== null) { $attendance = $service->classAttendanceRoster($classId, $date); ob_start(); require ROOT_PATH . '/app/Views/admin/partials/course_class_attendance.php'; $this->jsonResponse(['success' => true, 'message' => 'Chamada atualizada e matrícula excluída automaticamente por faltas.', 'auto_excluded' => true, 'html' => (string) ob_get_clean()]); }
            $this->jsonResponse(['success' => true, 'message' => 'Chamada atualizada.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function assignCourseProfessor(): void
    {
        $user = $this->assertAdminAccess();
        try {
            (new CourseEnrollmentService())->assignClassTeam(
                (int) ($_POST['turma_id'] ?? 0),
                (int) ($_POST['professor_principal_conta_id'] ?? 0),
                (array) ($_POST['professor_auxiliar_conta_ids'] ?? []),
                (array) ($_POST['estagiario_conta_ids'] ?? []),
                (int) $user['conta_id']
            );
            $this->jsonResponse(['success' => true, 'message' => 'Equipe da turma atualizada com sucesso.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function deleteCourseClass(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $classId = (int) ($_POST['turma_id'] ?? 0);
            (new CourseEnrollmentService())->deleteClass($classId, (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'message' => 'Turma excluída com sucesso.', 'class_id' => $classId]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function courseManagementPanel(): void
    {
        $this->assertAdminAccess();
        $view = (string) ($_GET['tipo'] ?? 'temporadas');
        $this->jsonResponse(['success' => true, 'html' => $this->renderCourseManagementPanelHtml($view)]);
    }

    public function storeModalityPopup(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->modalityPopupService->save((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Pop-up da modalidade salvo com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteModalityPopup(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->modalityPopupService->delete((int) $user['conta_id'], (int) ($_POST['modalidade_popup_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Pop-up da modalidade excluído com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function storeLocationPopup(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->locationPopupService->save((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Pop-up do local salvo com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deleteLocationPopup(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $this->locationPopupService->delete((int) $user['conta_id'], (int) ($_POST['local_popup_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Pop-up do local excluído com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function filterCourseClasses(): void
    {
        $user = $this->assertAdminAccess();
        if (($_GET['tipo'] ?? '') === 'turmas-professor' && !$this->canManageUserRoles($user)) {
            $this->jsonResponse(['success' => false, 'message' => 'Esta área é exclusiva do Admin e Admin Master.'], 403);
            return;
        }
        $view = (string) ($_GET['tipo'] ?? 'turmas');
        $view = in_array($view, ['turmas-locais', 'turmas-professor'], true) ? $view : 'turmas';
        $seasonId = max(0, (int) ($_GET['temporada_id'] ?? 0));
        $groupId = max(0, (int) ($_GET['grupo_id'] ?? 0));
        if ($seasonId <= 0) {
            $this->jsonResponse(['success' => false, 'message' => 'Selecione uma temporada válida.'], 422);
            return;
        }

        $courseManagementView = $view;
        $allClasses = (new CourseEnrollmentService())->listClassesForManagement();
        $secondaryId = max(0, (int) ($_GET['subgrupo_id'] ?? 0));
        $filter = \App\Services\CourseClassBrowserFilter::filter($allClasses, $view, $seasonId, $groupId, $secondaryId, $view === 'turmas-professor' ? \App\Services\CourseClassBrowserFilter::staffNames() : []);
        $courseClassGroups = $filter['groups'];
        $courseClasses = $filter['classes'];

        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/course_class_group_buttons.php';
        $groupsHtml = (string) ob_get_clean();
        $courseClassGroups = $filter['secondary_groups'];
        $secondaryGroupsView = true;
        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/course_class_group_buttons.php';
        $secondaryHtml = (string) ob_get_clean();
        ob_start();
        if ($groupId > 0 && $secondaryId <= 0) {
            echo '<p class="muted">Selecione ' . ($view === 'turmas-professor' ? 'um professor ou estagiário' : ($view === 'turmas-locais' ? 'uma modalidade' : 'um local')) . ' para consultar as turmas.</p>';
        } else {
            require ROOT_PATH . '/app/Views/admin/partials/course_class_card_list.php';
        }
        $classesHtml = (string) ob_get_clean();
        $this->jsonResponse([
            'success' => true,
            'groups_html' => $groupsHtml,
            'secondary_html' => $secondaryHtml,
            'classes_html' => $classesHtml,
            'count' => count($courseClasses),
        ]);
    }

    private function renderCourseManagementPanelHtml(string $view = 'temporadas'): string
    {
        $currentAdmin = $this->assertAdminAccess();
        if ($view === 'turmas-professor' && !$this->canManageUserRoles($currentAdmin)) { throw new \RuntimeException('Esta área é exclusiva do Admin e Admin Master.'); }
        $canAccessMasterSections = $this->canAccessMasterSections($currentAdmin);
        $courseManagementView = in_array($view, ['turmas', 'turmas-locais', 'turmas-professor'], true) ? $view : 'temporadas';
        $courseService = new CourseEnrollmentService();
        $courseSeasons = $courseService->listSeasonsForManagement();
        $courseSeasonOrigins = $courseService->listSeasonOriginsForManagement();
        $courseClasses = $courseService->listClassesForManagement();
        $modalitySchedules = $courseService->listModalitySchedulesForManagement();
        $courseProfessors = $courseService->listProfessors();
        $courseInterns = $courseService->listInterns();
        $courseModalitiesManagement = $this->adminService->listModalitiesForManagement();
        $courseLocationsManagement = $this->adminService->listTrainingLocationsForSpaceForm();
        $courseSpacesManagement = $this->adminService->listTrainingSpacesForManagement();
        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/course_management_panel.php';
        return (string) ob_get_clean();
    }

    /** Renderiza novamente as linhas da lista de locais apos salvar por AJAX. */
    private function renderTrainingLocationRows(): string
    {
        $locationSearch = trim((string) ($_POST['location_search'] ?? ''));
        $locationLimit = (int) ($_POST['location_limit'] ?? AdminService::DEFAULT_TRAINING_LOCATION_LIMIT);
        $locationLimit = max(1, min(AdminService::MAX_TRAINING_LOCATION_LIMIT, $locationLimit));
        $trainingLocations = $this->adminService->listTrainingLocationsForManagement($locationSearch, $locationLimit);
        $locationPopups = $this->locationPopupService->listAll();

        ob_start();
        require ROOT_PATH . '/app/Views/admin/partials/training_location_rows.php';
        return (string) ob_get_clean();
    }

    public function scheduleClosures(): void
    {
        $user = $this->assertAdminAccess();
        try {
            $schedules = $this->adminService->listWeeklySchedulesForManagement(0, 0, 0);
            $service = new \App\Services\ScheduleClosureService();
            $_SESSION['schedule_closures_csrf'] ??= bin2hex(random_bytes(32));
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['schedule_closures_csrf'], $_POST['csrf'])) throw new \RuntimeException('Sessão inválida. Abra novamente os períodos de fechamento.');
                $service->mutateBatch($schedules, (int) $user['conta_id'], $_POST);
            }
            $this->jsonResponse(array_merge(['success'=>true, 'csrf'=>$_SESSION['schedule_closures_csrf']], $service->context($schedules)));
        } catch (\Throwable $e) {
            $this->jsonResponse(['success'=>false, 'message'=>$e->getMessage()], 422);
        }
    }
}

<?php

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Services\AdminService;
use App\Services\AgendaService;
use App\Services\ProfileService;
use App\Services\UserService;
use App\Services\AttendanceListPdfService;
use App\Services\AddressListPdfService;
use DateTimeImmutable;

class ProfessorController extends Controller
{
    private AdminService $adminService;
    private UserService $userService;

    public function __construct()
    {
        $this->adminService = new AdminService();
        $this->userService = new UserService();
    }

    public function index(): void
    {
        $user = $this->assertProfessorAccess();
        $internView = has_role($user['roles'] ?? [], 'intern') && !has_role($user['roles'] ?? [], 'teacher');
        $this->view('professor/index', ['title' => $internView ? 'Área do estagiário' : 'Área do professor', 'user' => $user, 'pageClass' => 'professor-page', 'professorPageConfig' => (new \App\Services\ProfessorPageService())->get(), 'internView' => $internView]);
    }

    public function section(): void
    {
        $user = $this->assertProfessorAccess();
        $sectionName = (string) ($_GET['nome'] ?? 'inicio');
        if (in_array($sectionName, ['ajuda', 'inscricoes', 'modalidades', 'turmas-criterio-etario', 'turmas-atestados', 'turmas-nivel', 'validar-condicoes', 'validar-atestados', 'graficos', 'graficos-agendamento', 'graficos-pessoas'], true)) { $this->assertProfessorMutationAccess(); }
        if (!in_array($sectionName, ['graficos', 'graficos-agendamento', 'graficos-pessoas', 'ajuda', 'inicio', 'usuarios-pessoas', 'validar-condicoes', 'validar-atestados', 'inscricoes', 'minhas-turmas', 'cronograma-turmas', 'status-turmas', 'agenda', 'modalidades', 'turmas-criterio-etario', 'turmas-atestados', 'turmas-nivel'], true)) {
            $this->jsonResponse(['success' => false, 'message' => 'A seção não está disponível para professores.'], 403);
            return;
        }

        try {
            $data = $this->buildSectionData($sectionName, $user);
            $data['internView'] = has_role($user['roles'] ?? [], 'intern') && !has_role($user['roles'] ?? [], 'teacher');
            ob_start();
            extract($data, EXTR_SKIP);
            require ROOT_PATH . '/app/Views/admin/partials/section_content.php';
            $this->jsonResponse(['success' => true, 'html' => (string) ob_get_clean()]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) { ob_end_clean(); }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function modalityList(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $professorView = true;
            $professorAccountId = (int) $user['conta_id'];
            $modalities = $this->adminService->listModalitiesForManagement();
            $search = trim((string) ($_GET['modality_search'] ?? ''));
            if ($search !== '') $modalities = array_filter($modalities, static fn (array $item): bool => mb_stripos($item['nome'], $search) !== false);
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/modality_rows.php';
            $this->jsonResponse(['success' => true, 'html' => (string) ob_get_clean()]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function modalityDetails(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $id = (int) ($_GET['id'] ?? 0);
            \App\Services\ModalityCreatorService::assertModalityOwner($id, (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'modality' => $this->adminService->getModalityForManagement($id)]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 403); }
    }

    public function saveModality(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $id = (int) ($_POST['modalidade_id'] ?? 0);
            $accountId = (int) $user['conta_id'];
            if ($id > 0) \App\Services\ModalityCreatorService::assertModalityOwner($id, $accountId);
            $modality = $id > 0 ? $this->adminService->updateModality($accountId, $_POST) : $this->adminService->createModality($accountId, $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Modalidade salva com sucesso.', 'modality' => $modality]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function enrollmentMovementCopies(): void
    {
        $user=$this->assertProfessorMutationAccess();
        try {
            $result=(new \App\Services\EnrollmentMovementService())->copies((int)($_GET['inscricao_id']??0),(int)$user['conta_id'],false);
            $this->jsonResponse(['success'=>true,'copies'=>$result]);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementPreview(): void
    {
        $user=$this->assertProfessorMutationAccess();
        try {
            if(empty($_SESSION['enrollment_movement_csrf'])||!is_string($_POST['csrf']??null)||!hash_equals($_SESSION['enrollment_movement_csrf'],$_POST['csrf']))throw new \RuntimeException('Sessão inválida. Abra novamente a movimentação.');
            $result=(new \App\Services\EnrollmentMovementService())->preview($_POST,(int)$user['conta_id'],false);
            $this->jsonResponse(['success'=>true,'compatibility'=>$result]);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementContext(): void
    {
        $user=$this->assertProfessorMutationAccess();
        try {
            $_SESSION['enrollment_movement_csrf'] ??= bin2hex(random_bytes(32));
            $context=(new \App\Services\EnrollmentMovementService())->context((int)($_GET['turma_id']??0),(int)$user['conta_id'],false);
            $this->jsonResponse(['success'=>true,'context'=>$context,'csrf'=>$_SESSION['enrollment_movement_csrf']]);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementSave(): void
    {
        $user=$this->assertProfessorMutationAccess();
        try {
            if (empty($_SESSION['enrollment_movement_csrf']) || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['enrollment_movement_csrf'],$_POST['csrf'])) throw new \RuntimeException('Sessão de movimentação inválida. Abra novamente o modal.');
            $result=(new \App\Services\EnrollmentMovementService())->move($_POST,(int)$user['conta_id'],false);
            $this->jsonResponse(['success'=>true,'result'=>$result,'message'=>$result['quantidade'].' inscrições enviadas com sucesso.']);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }
    public function enrollmentMovementDelete(): void
    {
        $user=$this->assertProfessorMutationAccess();
        try {
            if (empty($_SESSION['enrollment_movement_csrf']) || !is_string($_POST['csrf']??null) || !hash_equals($_SESSION['enrollment_movement_csrf'],$_POST['csrf'])) throw new \RuntimeException('Sessão inválida. Atualize a lista de inscrições.');
            if (empty($_POST['confirmar_exclusao'])) throw new \RuntimeException('Confirme a exclusão definitiva.');
            (new \App\Services\EnrollmentMovementService())->delete((int)($_POST['inscricao_id']??0),(int)$user['conta_id']);
            $this->jsonResponse(['success'=>true,'message'=>'Inscrição movida excluída definitivamente. O histórico da movimentação foi preservado.']);
        }catch(\Throwable $e){$this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422);}
    }

    public function modalityScheduleClasses(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $this->jsonResponse(['success'=>true,'schedule'=>(new \App\Services\ModalityScheduleClassService())->list((int)($_GET['id'] ?? 0))]);
        } catch (\Throwable $e) { $this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422); }
    }

    public function saveModalitySchedule(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            (new \App\Services\CourseEnrollmentService())->saveModalitySchedule((int) $user['conta_id'], $_POST, true);
            $this->jsonResponse(['success' => true, 'message' => 'Cronograma salvo com sucesso.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function peoplePanel(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $data = $this->buildPeopleData();
            $data['internView'] = \App\Services\InternPermissionService::isRestricted($user['roles'] ?? []);
            extract($data, EXTR_SKIP);
            $professorView = true;
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/people_panel.php';
            $this->jsonResponse(['success' => true, 'html' => (string) ob_get_clean()]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) { ob_end_clean(); }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function profilePending(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $report = (new \App\Services\ProfilePendingService())->report((int) ($_GET['id'] ?? 0), (string) ($_GET['tipo'] ?? 'pessoa'));
            $this->jsonResponse(['success' => true, 'report' => $report]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    public function personDetails(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $person = $this->maskCpfData($this->adminService->getPersonDetails((int) ($_GET['id'] ?? 0)));
            if (\App\Services\InternPermissionService::isRestricted($user['roles'] ?? [])) {
                $person = \App\Services\InternPermissionService::studentData($person);
            }
            $this->jsonResponse(['success' => true, 'person' => $person]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function userDetails(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $user = $this->maskCpfData($this->adminService->getUserDetails((int) ($_GET['id'] ?? 0)));
            $this->jsonResponse(['success' => true, 'user' => $user]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function userDependents(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $payload = $this->adminService->listUserDependents((int) ($_GET['conta_id'] ?? 0));
            $this->jsonResponse([
                'success' => true,
                'user' => $this->maskCpfData($payload['user'] ?? []),
                'dependents' => array_map(fn (array $dependent): array => $this->maskCpfData($dependent), $payload['dependents'] ?? []),
            ]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function calendarEvents(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $events = $this->adminService->listCalendarEventsForManagement(
                (int) ($_GET['local_treino_id'] ?? 0),
                (int) ($_GET['modalidade_id'] ?? 0),
                trim((string) ($_GET['start'] ?? '')),
                trim((string) ($_GET['end'] ?? '')),
                (int) ($user['conta_id'] ?? 0)
            );
            $this->jsonResponse($events);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function agendaChartData(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $service = new \App\Services\AgendaChartService(professorAccountId: (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'data' => $service->report($_GET)]);
        } catch (\Throwable $error) {
            $this->jsonResponse(['success' => false, 'message' => $error instanceof \PDOException
                ? 'Não foi possível consultar os indicadores de agendamento.' : $error->getMessage()], 422);
        }
    }

    public function peopleChartData(): void
    {
        $this->assertProfessorMutationAccess();
        header('Cache-Control: private, no-store');
        try {
            $this->jsonResponse(['success' => true, 'data' => (new \App\Services\PeopleChartService(includeUserRoles: false))->report($_GET)]);
        } catch (\Throwable $error) {
            error_log('Indicadores de pessoas: ' . $error->getMessage());
            $this->jsonResponse(['success' => false, 'message' => $error instanceof \PDOException
                ? 'Não foi possível consultar os indicadores de pessoas.' : $error->getMessage()], 422);
        }
    }

    public function chartData(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $service = new \App\Services\AdminChartService(professorAccountId: (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'data' => $service->report($_GET)]);
        } catch (\Throwable $error) {
            $this->jsonResponse(['success' => false, 'message' => $error instanceof \PDOException
                ? 'Não foi possível consultar os indicadores.' : $error->getMessage()], 422);
        }
    }

    public function classBrowser(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $result = (new \App\Services\CourseEnrollmentService())->professorClassBrowser(
                (int) ($user['conta_id'] ?? 0),
                (int) ($_GET['temporada_id'] ?? 0),
                (int) ($_GET['local_treino_id'] ?? 0),
                (int) ($_GET['modalidade_id'] ?? 0)
            );
            if (($result['stage'] ?? '') === 'classes') {
                $courseClasses = (array) ($result['classes'] ?? []);
                $courseManagementView = 'professor-turmas';
                $internView = has_role($user['roles'] ?? [], 'intern') && !has_role($user['roles'] ?? [], 'teacher');
                ob_start();
                require ROOT_PATH . '/app/Views/admin/partials/course_class_card_list.php';
                $result['html'] = (string) ob_get_clean();
                unset($result['classes']);
            }
            $this->jsonResponse(array_merge(['success' => true], $result));
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) { ob_end_clean(); }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function personBookings(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $bookingHistory=(new \App\Services\DashboardBookingService())->listForPerson(
                (int)($_GET['id']??0),(int)($_GET['ano_agendamentos']??0),(int)($_GET['mes_agendamentos']??0));
            $bookingAdminPerson=$bookingHistory['person'];
            $bookingPersonEndpoint=url('/professor/pessoas/agendamentos');
            ob_start(); require ROOT_PATH.'/app/Views/dashboard/partials/booking_history.php'; $html=(string)ob_get_clean();
            $this->jsonResponse(['success'=>true,'person'=>$bookingAdminPerson,'html'=>$html]);
        } catch (\Throwable $e) { $this->jsonResponse(['success'=>false,'message'=>$e->getMessage()],422); }
    }

    public function personEnrollments(): void
    {
        $this->assertProfessorMutationAccess();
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
        $this->assertProfessorMutationAccess();
        try {
            $service = new \App\Services\ClassCopyService();
            $stage = trim((string) ($_GET['etapa'] ?? 'temporadas'));
            if ($stage === 'temporadas') {
                $payload = ['items' => $service->sourceSeasons()];
            } elseif ($stage === 'modalidades') {
                $payload = ['items' => $service->sourceModalities(trim((string) ($_GET['temporada_origem'] ?? '')))];
            } elseif ($stage === 'turmas') {
                $payload = ['items' => $service->sourceClassesForDestinationFilters(trim((string) ($_GET['temporada_origem'] ?? '')), (int) ($_GET['modalidade_destino_id'] ?? 0), (int) ($_GET['local_destino_id'] ?? 0))];
            } elseif ($stage === 'detalhe') {
                $payload = $service->copyData(trim((string) ($_GET['temporada_origem'] ?? '')), (int) ($_GET['turma_origem_id'] ?? 0), (int) ($_GET['temporada_destino_id'] ?? 0), (int) ($_GET['modalidade_destino_id'] ?? 0), (int) ($_GET['local_destino_id'] ?? 0));
            } else {
                throw new \RuntimeException('Etapa de cópia de turma inválida.');
            }
            $this->jsonResponse(array_merge(['success' => true], $payload));
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function saveAssignedClass(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $service = new \App\Services\CourseEnrollmentService();
            $classId = (int) ($_POST['id'] ?? 0);
            $operation = trim((string) ($_POST['operacao'] ?? ''));
            if ($operation === 'editar' && !$service->professorIsAssignedToClass((int) $user['conta_id'], $classId)) {
                throw new \RuntimeException('Você não possui acesso a esta turma ou não está mais atribuído a ela.');
            }
            if (!in_array($operation, ['criar', 'editar'], true) || ($operation === 'criar' && $classId > 0)) {
                throw new \RuntimeException('Não foi possível identificar a operação solicitada para a turma.');
            }
            $service->createClass((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => $operation === 'criar' ? 'Turma criada com sucesso.' : 'Turma [' . $classId . '] atualizada com sucesso.', 'professor_class_refresh' => true]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveAssignedClassTeam(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            if (!has_role($user['roles'] ?? [], 'teacher')) throw new \RuntimeException('Estagiários não podem alterar equipes.');
            $service = new \App\Services\CourseEnrollmentService();
            $classId = (int) ($_POST['turma_id'] ?? 0);
            if (!$service->professorIsAssignedToClass((int) $user['conta_id'], $classId)) {
                throw new \RuntimeException('Você não possui acesso a esta turma ou não está mais atribuído a ela.');
            }
            $service->assignAuxiliaryClassTeam($classId, (array) ($_POST['professor_auxiliar_conta_ids'] ?? []), (array) ($_POST['estagiario_conta_ids'] ?? []), (int) $user['conta_id']);
            $stillAssigned = $service->professorIsAssignedToClass((int) $user['conta_id'], $classId);
            $this->jsonResponse(['success' => true, 'message' => 'Equipe da turma atualizada com sucesso.', 'professor_class_refresh' => true, 'remove_class_id' => $stillAssigned ? 0 : $classId]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveWeeklyScheduleTeam(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            if (!has_role($user['roles'] ?? [], 'teacher')) throw new \RuntimeException('Estagiários não podem alterar equipes.');
            $schedule = $this->adminService->assignWeeklyScheduleAuxiliaryTeam((int) ($_POST['horario_semanal_id'] ?? 0), $_POST, (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'message' => 'Equipe do horário atualizada com sucesso.', 'schedule' => $schedule]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function changeAssignedClassStatus(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $service = new \App\Services\CourseEnrollmentService();
            $classId = (int) ($_POST['turma_id'] ?? 0);
            if (!$service->professorIsAssignedToClass((int) $user['conta_id'], $classId)) {
                throw new \RuntimeException('Você não possui acesso a esta turma ou não está mais atribuído a ela.');
            }
            $result = $service->setClassOperationalStatus($classId, trim((string) ($_POST['status'] ?? '')), (int) $user['conta_id']);
            $this->jsonResponse(array_merge(['success' => true, 'message' => 'Status da turma alterado para “' . $result['status_label'] . '”.'], $result));
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function deleteAssignedClass(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $service = new \App\Services\CourseEnrollmentService();
            $classId = (int) ($_POST['turma_id'] ?? 0);
            if (!$service->professorIsAssignedToClass((int) $user['conta_id'], $classId)) {
                throw new \RuntimeException('Você não está atribuído a esta turma e não pode excluí-la.');
            }
            $service->deleteClass($classId, (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'message' => 'Turma excluída com sucesso.', 'class_id' => $classId]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function classParQRoster(): void
    {
        $user = $this->assertProfessorAccess();
        $accountId = (int) $user['conta_id'];
        $classId = (int) ($_GET['turma_id'] ?? 0);
        $page = max(1, (int) ($_GET['pagina'] ?? 1));
        $service = new \App\Services\CourseEnrollmentService();
        if (!$service->professorIsAssignedToClass($accountId, $classId)) {
            http_response_code(403);
            $this->view('par_q/class_roster', ['title' => 'PAR-Q dos inscritos', 'classId' => 0]);
            return;
        }

        $rows = $service->listForManagement('alfabetica', classId: $classId, professorAccountId: $accountId, page: $page);
        header('Cache-Control: private, no-store');
        $this->view('par_q/class_roster', [
            'title' => 'PAR-Q dos inscritos',
            'classId' => $classId,
            'page' => $page,
            'rows' => $rows,
            'parQRecords' => \App\Services\ParQService::summaries(array_column($rows, 'pessoa_id')),
        ]);
    }

    public function courseClassAttendance(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $service = new \App\Services\CourseEnrollmentService();
            $classId = (int) ($_GET['turma_id'] ?? 0);
            if (!$service->professorIsAssignedToClass((int) $user['conta_id'], $classId)) { throw new \RuntimeException('Você não está atribuído a esta turma.'); }
            $attendance = $service->classAttendanceRoster($classId, trim((string) ($_GET['data'] ?? ''))); $professorView = true;
            $internView = \App\Services\InternPermissionService::isRestricted($user['roles'] ?? []);
            ob_start(); require ROOT_PATH . '/app/Views/admin/partials/course_class_attendance.php'; $html = (string) ob_get_clean();
            $this->jsonResponse(['success' => true, 'html' => $html]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function printableCourseClassAttendance(): void
    {
        $user = $this->assertProfessorMutationAccess();
        $classId = (int) ($_GET['turma_id'] ?? 0);
        $service = new \App\Services\CourseEnrollmentService();
        if (!$service->professorIsAssignedToClass((int) ($user['conta_id'] ?? 0), $classId)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Você não está atribuído a esta turma.';
            exit;
        }

        try {
            $attendance = $service->printableAttendanceList($classId);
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

    public function monthlyCourseClassAttendance(): void
    {
        $user = $this->assertProfessorMutationAccess();
        $classId = (int) ($_GET['turma_id'] ?? 0);
        $service = new \App\Services\CourseEnrollmentService();
        if (!$service->professorIsAssignedToClass((int) ($user['conta_id'] ?? 0), $classId)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Você não está atribuído a esta turma.';
            return;
        }
        try {
            $attendance = $service->monthlyAttendanceList($classId, trim((string) ($_GET['mes'] ?? '')));
            $attendance['backUrl'] = url('/professor?visualizar_turma=' . $classId) . '#admin-minhas-turmas';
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
        $user = $this->assertProfessorMutationAccess();
        $classId = (int) ($_GET['turma_id'] ?? 0);
        $service = new \App\Services\CourseEnrollmentService();
        if (!$service->professorIsAssignedToClass((int) ($user['conta_id'] ?? 0), $classId)) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Você não está atribuído a esta turma.';
            exit;
        }

        try {
            $data = $service->printableAddressList($classId);
            $pdf = (new AddressListPdfService())->render($data['class'], $data['students'], true);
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

    public function saveCourseClassAttendance(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $service = new \App\Services\CourseEnrollmentService();
            $classId = (int) ($_POST['turma_id'] ?? 0);
            if (!$service->professorIsAssignedToClass((int) $user['conta_id'], $classId)) { throw new \RuntimeException('Você não está atribuído a esta turma.'); }
            if (!empty($_POST['acao_matricula'])) {
                $date=trim((string)($_POST['data']??'')); $service->changeAttendanceEnrollmentStatus($classId,(int)($_POST['inscricao_id']??0),trim((string)$_POST['acao_matricula']),(int)$user['conta_id'],$_POST);
                $attendance=$service->classAttendanceRoster($classId,$date); $professorView=true; ob_start(); require ROOT_PATH.'/app/Views/admin/partials/course_class_attendance.php';
                $this->jsonResponse(['success'=>true,'message'=>'Matrícula atualizada.','html'=>(string)ob_get_clean()]); return;
            }
            $date = trim((string) ($_POST['data'] ?? ''));
            $absenceReason = $service->saveClassAttendance($classId, (int) ($_POST['inscricao_id'] ?? 0), $date, trim((string) ($_POST['status'] ?? '')), trim((string) ($_POST['justificativa'] ?? '')), (int) $user['conta_id']);
            if ($absenceReason !== null) { $attendance = $service->classAttendanceRoster($classId, $date); $professorView = true; ob_start(); require ROOT_PATH . '/app/Views/admin/partials/course_class_attendance.php'; $this->jsonResponse(['success' => true, 'message' => 'Chamada atualizada e matrícula excluída automaticamente por faltas.', 'auto_excluded' => true, 'html' => (string) ob_get_clean()]); }
            $this->jsonResponse(['success' => true, 'message' => 'Chamada atualizada.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    /**
     * Cria um horário semanal pela área do professor.
     */
    public function storeWeeklySchedule(): void
    {
        $user = $this->assertProfessorMutationAccess();

        try {
            $this->adminService->createWeeklySchedule((int) ($user['conta_id'] ?? 0), $_POST);

            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => true,
                    'message' => 'Horário semanal criado com sucesso.',
                ]);
            }

            flash('success', 'Horário semanal criado com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }

            flash('error', $e->getMessage());
        }

        redirect('/professor');
    }

    public function storeSpecialSchedule(): void
    {
        $user = $this->assertProfessorMutationAccess();

        try {
            $this->adminService->createSpecialSchedule((int) $user['conta_id'], $_POST, $_FILES);
            if ($this->isAjaxRequest()) {
                $this->jsonResponse(['success' => true, 'message' => 'Horário especial salvo com sucesso.']);
            }
            flash('success', 'Horário especial salvo com sucesso.');
        } catch (\Throwable $e) {
            if ($this->isAjaxRequest()) {
                $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
            }
            flash('error', $e->getMessage());
        }

        redirect('/professor');
    }

    public function weeklyScheduleDetails(): void
    {
        $user = $this->assertProfessorAccess();

        try {
            $this->jsonResponse([
                'success' => true,
                'schedule' => $this->adminService->getWeeklyScheduleDetails((int) ($_GET['id'] ?? 0), (int) ($user['conta_id'] ?? 0)),
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function updateWeeklySchedule(): void
    {
        $user = $this->assertProfessorMutationAccess();

        try {
            $schedule = $this->adminService->updateWeeklySchedule(
                (int) ($_POST['horario_semanal_id'] ?? 0),
                (int) ($user['conta_id'] ?? 0),
                $_POST,
                true
            );
            $this->jsonResponse([
                'success' => true,
                'message' => 'Horário semanal atualizado com sucesso.',
                'schedule' => $schedule,
            ]);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function deactivateWeeklySchedule(): void
    {
        $user = $this->assertProfessorMutationAccess();

        try {
            $this->adminService->deactivateWeeklySchedule((int) ($_POST['horario_semanal_id'] ?? 0), (int) ($user['conta_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Horário semanal inativado com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function activateWeeklySchedule(): void
    {
        $user = $this->assertProfessorMutationAccess();

        try {
            $this->adminService->activateWeeklySchedule((int) ($_POST['horario_semanal_id'] ?? 0), (int) ($user['conta_id'] ?? 0));
            $this->jsonResponse(['success' => true, 'message' => 'Horário semanal ativado com sucesso.']);
        } catch (\Throwable $e) {
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function bookingOccurrence(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $scheduleId = (int) ($_GET['horario_id'] ?? 0);
            $startDateTime = trim((string) ($_GET['data_hora_inicio'] ?? ''));
            $bookings = array_map(fn (array $booking): array => $this->maskCpfData($booking), $this->adminService->listOccurrenceBookingsForManagement($scheduleId, $startDateTime));
            $occurrenceDate = new DateTimeImmutable($startDateTime);
            $occurrence = [
                'horario_id' => $scheduleId,
                'data_hora_inicio' => $occurrenceDate->format('Y-m-d H:i:s'),
                'data_label' => $occurrenceDate->format('d/m/Y'),
                'hora_label' => $occurrenceDate->format('H:i'),
                'title' => '',
                'subtitle' => '',
            ];
            if ($bookings !== []) {
                $first = $bookings[0];
                $occurrence['title'] = (string) ($first['modalidade_nome'] ?? '') . ' - ' . ucfirst((string) ($first['tipo_horario'] ?? ''));
                $occurrence['subtitle'] = (string) ($first['local_nome'] ?? '') . ' - ' . (string) ($first['espaco_nome'] ?? '');
            }
            $currentAdminName = (string) ($user['nome_completo'] ?? '');
            $professorView = true;
            $internView = \App\Services\InternPermissionService::isRestricted($user['roles'] ?? []);
            ob_start();
            require ROOT_PATH . '/app/Views/admin/partials/booking_occurrence_modal_content.php';
            $this->jsonResponse(['success' => true, 'html' => (string) ob_get_clean()]);
        } catch (\Throwable $e) {
            while (ob_get_level() > 0) { ob_end_clean(); }
            $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function markBookingAttendance(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $this->adminService->updateBookingAttendanceStatus(
                (int) ($_POST['agendamento_id'] ?? 0),
                trim((string) ($_POST['status'] ?? 'presente')),
                (int) $user['conta_id'],
                trim((string) ($_POST['justificativa_motivo'] ?? '')),
                [
                    'avaliar_modalidade' => !empty($_POST['avaliar_modalidade']),
                    'nivel_slug' => trim((string) ($_POST['nivel_slug'] ?? '')),
                    'observacoes_avaliacao' => trim((string) ($_POST['observacoes_avaliacao'] ?? '')),
                    'confirmar_rebaixamento' => !empty($_POST['confirmar_rebaixamento']),
                ]
            );
            $this->jsonResponse(['success' => true, 'message' => 'Chamada atualizada com sucesso.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function updateEnrollmentStatus(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $courseEnrollmentService = new \App\Services\CourseEnrollmentService();
            $enrollmentId = (int) ($_POST['inscricao_id'] ?? 0);
            $professorAccountId = (int) ($user['conta_id'] ?? 0);
            if (!$courseEnrollmentService->professorCanManageEnrollment($professorAccountId, $enrollmentId)) {
                throw new \RuntimeException('Você não está atribuído a esta turma e não pode alterar esta inscrição.');
            }
            $result = $courseEnrollmentService->changeStatus(
                $enrollmentId,
                trim((string) ($_POST['status'] ?? '')),
                $professorAccountId,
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
            $courseEnrollmentsManagement = $courseEnrollmentService->listForManagement($courseEnrollmentSortBy, $courseEnrollmentSortDirection, $courseEnrollmentStatusFilter, $courseEnrollmentConditionFilter, $courseEnrollmentClassId, $professorAccountId, $courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId, $courseEnrollmentSecondaryGroupId, $courseEnrollmentPage);
            $courseEnrollmentsByPerson = $courseEnrollmentService->professorEnrollmentSummariesByPerson(array_column($courseEnrollmentsManagement, 'pessoa_id'), $professorAccountId);
            $courseEnrollmentStatusSummary = $courseEnrollmentService->enrollmentStatusSummaryForManagement($courseEnrollmentClassId, $courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId, $courseEnrollmentSecondaryGroupId, $professorAccountId);
            $professorView = true;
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

    public function createEnrollmentToken(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $token = (new \App\Services\CourseEnrollmentService())->createExceptionToken((int) $user['conta_id'], $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Token criado com sucesso.', 'token' => $token]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function enrollmentTokens(): void
    {
        $user = $this->assertProfessorAccess();
        try {
            $tokens = (new \App\Services\CourseEnrollmentService())->listEnrollmentTokens((int) ($_GET['turma_id'] ?? 0), (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'tokens' => $tokens]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function excludeEnrollmentToken(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            (new \App\Services\CourseEnrollmentService())->excludeEnrollmentToken((int) ($_POST['token_id'] ?? 0), (int) $user['conta_id']);
            $this->jsonResponse(['success' => true, 'message' => 'Token marcado como excluído.']);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function conditionValidationModal(): void
    {
        $this->assertProfessorMutationAccess();
        try { $this->renderValidationModal('condition'); }
        catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveConditionValidation(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $data = $this->adminService->updateConditionValidation((int) ($_POST['person_id'] ?? 0), (string) ($_POST['condition_slug'] ?? ''), (int) Auth::id(), $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Validação do certificado atualizada com sucesso.', 'html' => $this->renderValidationHtml('condition', $data), 'panel_html' => $this->renderPanel('condition')]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function healthCertificateValidationModal(): void
    {
        $this->assertProfessorMutationAccess();
        try { $this->renderValidationModal('health'); }
        catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function saveHealthCertificateValidation(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $data = $this->adminService->updateHealthCertificateValidation((int) ($_POST['person_id'] ?? 0), (string) ($_POST['certificate_type'] ?? ''), (int) Auth::id(), $_POST);
            $this->jsonResponse(['success' => true, 'message' => 'Validação do atestado atualizada com sucesso.', 'html' => $this->renderValidationHtml('health', $data), 'panel_html' => $this->renderPanel('health')]);
        } catch (\Throwable $e) { $this->jsonResponse(['success' => false, 'message' => $e->getMessage()], 422); }
    }

    public function certificateDocument(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $document = $this->adminService->getCertificateDocumentForAdmin((int) ($_GET['document_id'] ?? 0));
            $relativePath = (string) ($document['caminho_armazenado'] ?? '');
            $absolutePath = ROOT_PATH . '/public' . $relativePath;
            if ($relativePath === '' || !is_file($absolutePath)) { throw new \RuntimeException('Arquivo não encontrado.'); }
            while (ob_get_level() > 0) { ob_end_clean(); }
            header('Content-Type: ' . (string) ($document['mime_type'] ?? 'application/pdf'));
            header('Content-Length: ' . (string) filesize($absolutePath));
            header('Content-Disposition: inline; filename="' . rawurlencode(basename((string) ($document['nome_original'] ?? 'documento.pdf'))) . '"');
            header('X-Content-Type-Options: nosniff');
            readfile($absolutePath);
            exit;
        } catch (\Throwable $e) { http_response_code(404); echo 'Arquivo não encontrado.'; exit; }
    }

    public function healthCertificateDocument(): void
    {
        $this->assertProfessorMutationAccess();
        try {
            $document = $this->adminService->getHealthCertificateDocumentForAdmin((int) ($_GET['certificate_id'] ?? 0));
            $relativePath = (string) ($document['caminho_arquivo'] ?? '');
            $absolutePath = ROOT_PATH . '/public' . $relativePath;
            if ($relativePath === '' || !is_file($absolutePath)) { throw new \RuntimeException('Arquivo não encontrado.'); }
            while (ob_get_level() > 0) { ob_end_clean(); }
            header('Content-Type: application/pdf');
            header('Content-Length: ' . (string) filesize($absolutePath));
            header('Content-Disposition: inline; filename="' . rawurlencode(basename((string) ($document['nome_arquivo'] ?? 'atestado.pdf'))) . '"');
            header('X-Content-Type-Options: nosniff');
            readfile($absolutePath);
            exit;
        } catch (\Throwable $e) { http_response_code(404); echo 'Arquivo não encontrado.'; exit; }
    }

    private function buildPeopleData(): array
    {
        $internView = \App\Services\InternPermissionService::isRestricted($this->userService->currentAccountWithRoles()['roles'] ?? []);
        $peopleLimit = max(1, min(AdminService::MAX_PEOPLE_LIMIT, (int) ($_GET['people_limit'] ?? AdminService::DEFAULT_PEOPLE_LIMIT)));
        return [
            'people' => $this->adminService->listUsersAndDependents($peopleLimit, (string) ($_GET['people_search'] ?? ''), $internView ? [] : AdminService::normalizePeopleConditions($_GET['people_conditions'] ?? [])),
            'peopleConditions' => $internView ? [] : AdminService::normalizePeopleConditions($_GET['people_conditions'] ?? []),
            'usersOnly' => [],
            'peopleUsersTotals' => $this->adminService->peopleAndUsersTotals(),
            'availableRoles' => [], 'canManageRoles' => false,
            'peopleLimit' => $peopleLimit, 'usersLimit' => $peopleLimit,
            'peopleLimitMax' => AdminService::MAX_PEOPLE_LIMIT,
            'peopleSearch' => (string) ($_GET['people_search'] ?? ''),
            'usersSearch' => '',
        ];
    }


    public function changeClassLevels(): void
    {
        $user = $this->assertProfessorMutationAccess();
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
                json_decode($_POST['niveis_anteriores'], true, 512, JSON_THROW_ON_ERROR), (int) $user['conta_id'], false
            );
            $this->jsonResponse(['success' => true, 'level_rule' => $levels]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    public function changeClassCertificateRule(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            if (empty($_SESSION['class_certificate_rule_csrf']) || !is_string($_POST['csrf'] ?? null)
                || !hash_equals($_SESSION['class_certificate_rule_csrf'], $_POST['csrf'])) {
                throw new \RuntimeException('Sessão inválida. Abra novamente a página de atestados.');
            }
            $certificateRules = (new \App\Services\ClassCertificateRuleService())->change(
                (int) ($_POST['turma_id'] ?? 0), (string) ($_POST['tipo'] ?? ''), (string) ($_POST['regra'] ?? ''),
                (string) ($_POST['regra_anterior'] ?? ''), (int) $user['conta_id'], false
            );
            $this->jsonResponse(['success' => true, 'certificate_rules' => $certificateRules]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    public function changeClassAgeCriterion(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            if (empty($_SESSION['class_age_criterion_csrf']) || !is_string($_POST['csrf'] ?? null)
                || !hash_equals($_SESSION['class_age_criterion_csrf'], $_POST['csrf'])) {
                throw new \RuntimeException('Sessão inválida. Abra novamente a página de critério etário.');
            }
            $ageRule = (new \App\Services\ClassAgeCriterionService())->change(
                (int) ($_POST['turma_id'] ?? 0), (string) ($_POST['criterio'] ?? ''),
                (string) ($_POST['criterio_anterior'] ?? ''), (int) $user['conta_id'], false
            );
            $this->jsonResponse(['success' => true, 'age_rule' => $ageRule]);
        } catch (\Throwable $error) { $this->jsonResponse(['success' => false, 'message' => $error->getMessage()], 422); }
    }

    private function buildSectionData(string $sectionName, array $user): array
    {
        if ($sectionName === 'ajuda') return ['sectionName' => 'ajuda', 'professorView' => true, 'tutorialHelp' => (new \App\Services\TutorialPageService('professor'))->get()];
        if ($sectionName === 'turmas-nivel') {
            $_SESSION['class_levels_csrf'] ??= bin2hex(random_bytes(32));
            return ['sectionName' => $sectionName, 'professorView' => true,
                'levelClasses' => (new \App\Services\ClassLevelService())->listClasses((int) $user['conta_id'])];
        }
        if ($sectionName === 'turmas-atestados') {
            $_SESSION['class_certificate_rule_csrf'] ??= bin2hex(random_bytes(32));
            return ['sectionName'=>$sectionName,'professorView'=>true,'certificateRuleClasses'=>(new \App\Services\ClassCertificateRuleService())->listClasses((int)$user['conta_id'])];
        }
        if ($sectionName === 'turmas-criterio-etario') {
            $_SESSION['class_age_criterion_csrf'] ??= bin2hex(random_bytes(32));
            $service = new \App\Services\CourseEnrollmentService();
            return ['sectionName' => $sectionName, 'professorView' => true,
                'ageCriterionClasses' => $service->listClassesForProfessor((int) $user['conta_id'])];
        }

        if ($sectionName === 'modalidades') {
            $courseService = new \App\Services\CourseEnrollmentService();
            $modalities = $this->adminService->listModalitiesForManagement();
            return ['sectionName' => $sectionName, 'professorView' => true, 'professorAccountId' => (int) $user['conta_id'],
                'modalitiesManagement' => $modalities, 'courseModalitiesManagement' => $modalities,
                'courseSeasons' => $courseService->listSeasonsForManagement(), 'modalitySchedules' => $courseService->listModalitySchedulesForManagement()];
        }
        if ($sectionName === 'inicio') { return ['sectionName' => $sectionName, 'professorView' => true]; }
        if ($sectionName === 'graficos-agendamento') {
            $service = new \App\Services\AgendaChartService(professorAccountId: (int) $user['conta_id']);
            return ['sectionName' => $sectionName, 'professorView' => true, 'agendaChartOptions' => $service->options()];
        }
        if ($sectionName === 'graficos') {
            $service = new \App\Services\AdminChartService(professorAccountId: (int) $user['conta_id']);
            return ['sectionName' => $sectionName, 'professorView' => true, 'chartOptions' => $service->options()];
        }
        if ($sectionName === 'graficos-pessoas') {
            return ['sectionName' => $sectionName, 'professorView' => true,
                'peopleChartOptions' => (new \App\Services\PeopleChartService())->options()];
        }
        if ($sectionName === 'validar-condicoes') {
            return ['sectionName' => $sectionName, 'professorView' => true, 'conditionValidationRows' => $this->adminService->listPeopleRequiringConditionValidation(
                trim((string) ($_GET['validation_search'] ?? '')),
                (array) ($_GET['validation_conditions'] ?? []),
                (array) ($_GET['validation_statuses'] ?? []),
                (array) ($_GET['validation_documentation'] ?? []),
                true,
                (array) ($_GET['validation_analysis'] ?? [])
            )];
        }
        if ($sectionName === 'validar-atestados') {
            return ['sectionName' => $sectionName, 'professorView' => true, 'healthCertificateValidationRows' => $this->adminService->listPeopleRequiringHealthCertificateValidation()];
        }
        if ($sectionName === 'usuarios-pessoas') { return array_merge(['sectionName' => $sectionName, 'professorView' => true], $this->buildPeopleData()); }
        if ($sectionName === 'inscricoes') {
            $courseEnrollmentService = new \App\Services\CourseEnrollmentService();
            $courseEnrollmentSortBy = trim((string) ($_GET['ordenar_por'] ?? 'ordem_inscricao'));
            $courseEnrollmentSortDirection = trim((string) ($_GET['direcao'] ?? 'asc'));
            $courseEnrollmentStatusFilter = trim((string) ($_GET['status'] ?? 'todos'));
            $courseEnrollmentConditionFilter = trim((string) ($_GET['condicao'] ?? 'todas'));
            $courseEnrollmentClassId = max(0, (int) ($_GET['turma_id'] ?? 0));
            $courseEnrollmentClassName = trim((string) ($_GET['turma_nome'] ?? ''));
            $courseEnrollmentGroupBy = in_array(($_GET['agrupar_por'] ?? ''), ['local', 'modalidade'], true) ? (string) $_GET['agrupar_por'] : '';
            $courseEnrollmentSeasonId = max(0, (int) ($_GET['temporada_id'] ?? 0));
            $courseEnrollmentGroupId = max(0, (int) ($_GET['grupo_id'] ?? 0));
            $courseEnrollmentSecondaryGroupId = max(0, (int) ($_GET['grupo_secundario_id'] ?? 0));
            $courseEnrollmentPage = max(1, (int) ($_GET['pagina'] ?? 1));
            $courseEnrollmentFilterOptions = $courseEnrollmentService->enrollmentManagementFilters($courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId);
            $courseEnrollmentsManagement = $courseEnrollmentService->listForManagement($courseEnrollmentSortBy, $courseEnrollmentSortDirection, $courseEnrollmentStatusFilter, $courseEnrollmentConditionFilter, $courseEnrollmentClassId, (int) ($user['conta_id'] ?? 0), $courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId, $courseEnrollmentSecondaryGroupId, $courseEnrollmentPage);
            return [
                'sectionName' => $sectionName,
                'professorView' => true,
                'courseEnrollmentSortBy' => $courseEnrollmentSortBy,
                'courseEnrollmentSortDirection' => $courseEnrollmentSortDirection,
                'courseEnrollmentStatusFilter' => $courseEnrollmentStatusFilter,
                'courseEnrollmentConditionFilter' => $courseEnrollmentConditionFilter,
                'courseEnrollmentClassId' => $courseEnrollmentClassId,
                'courseEnrollmentClassName' => $courseEnrollmentClassName,
                'courseEnrollmentGroupBy' => $courseEnrollmentGroupBy,
                'courseEnrollmentSeasonId' => $courseEnrollmentSeasonId,
                'courseEnrollmentGroupId' => $courseEnrollmentGroupId,
                'courseEnrollmentSecondaryGroupId' => $courseEnrollmentSecondaryGroupId,
                'courseEnrollmentPage' => $courseEnrollmentPage,
                'courseEnrollmentFilterOptions' => $courseEnrollmentFilterOptions,
                'courseEnrollmentsManagement' => $courseEnrollmentsManagement,
                'courseEnrollmentsByPerson' => $courseEnrollmentService->professorEnrollmentSummariesByPerson(array_column($courseEnrollmentsManagement, 'pessoa_id'), (int) ($user['conta_id'] ?? 0)),
                'courseEnrollmentStatusSummary' => $courseEnrollmentService->enrollmentStatusSummaryForManagement($courseEnrollmentClassId, $courseEnrollmentSeasonId, $courseEnrollmentGroupBy, $courseEnrollmentGroupId, $courseEnrollmentSecondaryGroupId, (int) ($user['conta_id'] ?? 0)),
            ];
        }
        if (in_array($sectionName, ['cronograma-turmas', 'status-turmas'], true)) {
            $this->assertProfessorMutationAccess();
            $courseService = new \App\Services\CourseEnrollmentService();
            return ['sectionName' => $sectionName, 'professorView' => true,
                'courseClasses' => $courseService->listClassesForProfessor((int) ($user['conta_id'] ?? 0)),
                'courseSeasons' => $courseService->listSeasonsForManagement(), 'courseSeasonOrigins' => [],
                'modalitySchedules' => $courseService->listModalitySchedulesForManagement(),
                'courseProfessors' => $courseService->listProfessors(), 'courseInterns' => $courseService->listInterns(),
                'courseModalitiesManagement' => $this->adminService->listModalitiesForManagement(),
                'courseLocationsManagement' => $this->adminService->listTrainingLocationsForSpaceForm(),
                'courseSpacesManagement' => $this->adminService->listTrainingSpacesForManagement()];
        }
        if ($sectionName === 'minhas-turmas') {
            $courseService = new \App\Services\CourseEnrollmentService();
            $focusedClassId = (int) ($_GET['visualizar_turma'] ?? 0);
            $focusedClasses = $focusedClassId > 0
                ? array_values(array_filter($courseService->listClassesForProfessor((int) $user['conta_id']), static fn(array $class): bool => (int) $class['id'] === $focusedClassId))
                : [];
            $browser = $courseService->professorClassBrowser((int) ($user['conta_id'] ?? 0));
            return ['sectionName' => $sectionName, 'professorView' => true, 'professorClassSeasons' => (array) ($browser['items'] ?? []), 'focusedClasses' => $focusedClasses,
                'courseSeasons' => $courseService->listSeasonsForManagement(), 'courseSeasonOrigins' => [],
                'modalitySchedules' => $courseService->listModalitySchedulesForManagement(), 'courseProfessors' => $courseService->listProfessors(),
                'courseInterns' => $courseService->listInterns(), 'courseModalitiesManagement' => $this->adminService->listModalitiesForManagement(),
                'courseLocationsManagement' => $this->adminService->listTrainingLocationsForSpaceForm(), 'courseSpacesManagement' => $this->adminService->listTrainingSpacesForManagement()];
        }

        $locationId = (int) ($_GET['local_treino_id'] ?? 0);
        $modalityId = (int) ($_GET['modalidade_id'] ?? 0);
        $dailyDate = trim((string) ($_GET['data_agendamento'] ?? date('Y-m-d')));
        $dailyLocationId = (int) ($_GET['agendamento_local_treino_id'] ?? 0);
        $dailySpaceId = (int) ($_GET['agendamento_espaco_treino_id'] ?? 0);
        $courseService = new \App\Services\CourseEnrollmentService();
        return [
            'sectionName' => 'agenda', 'professorView' => true,
            'trainingSpaces' => $this->adminService->listTrainingSpacesForManagement(),
            'modalities' => $this->adminService->listModalitiesForManagement(),
            'courseProfessors' => $courseService->listProfessors(),
            'courseInterns' => $courseService->listInterns(),
            'scheduleFilterOptions' => (new AgendaService())->activeWeeklyScheduleFilterOptions(true),
            'selectedDailyDate' => $dailyDate, 'selectedDailyLocationId' => $dailyLocationId, 'selectedDailySpaceId' => $dailySpaceId,
            'weeklySchedules' => $this->adminService->listWeeklySchedulesForManagement($locationId, $modalityId, (int) ($user['conta_id'] ?? 0)),
            'currentAccountId' => (int) ($user['conta_id'] ?? 0),
            'specialSchedules' => $this->adminService->listSpecialSchedulesForManagement($locationId, $modalityId),
            'dailyBookings' => array_map(fn (array $booking): array => $this->maskCpfData($booking), $this->adminService->listDailyBookingsForManagement($dailyDate, $dailyLocationId, $dailySpaceId)),
            'currentAdminName' => (string) ($user['nome_completo'] ?? ''),
        ];
    }

    private function renderValidationModal(string $type): void
    {
        $data = $type === 'condition'
            ? $this->adminService->getConditionValidationDetails((int) ($_GET['person_id'] ?? 0), (string) ($_GET['condition_slug'] ?? ''))
            : $this->adminService->getHealthCertificateValidationDetails((int) ($_GET['person_id'] ?? 0), (string) ($_GET['certificate_type'] ?? ''));
        $this->jsonResponse(['success' => true, 'html' => $this->renderValidationHtml($type, $data)]);
    }

    private function renderValidationHtml(string $type, array $data): string
    {
        ob_start();
        $professorView = true;
        $internView = \App\Services\InternPermissionService::isRestricted($this->userService->currentAccountWithRoles()['roles'] ?? []);
        extract($data, EXTR_SKIP);
        require ROOT_PATH . '/app/Views/admin/partials/' . ($type === 'condition' ? 'condition_validation_modal.php' : 'health_certificate_validation_modal.php');
        return (string) ob_get_clean();
    }

    private function renderPanel(string $type): string
    {
        $rows = $type === 'condition' ? [] : $this->adminService->listPeopleRequiringHealthCertificateValidation();
        ob_start();
        $professorView = true;
        if ($type === 'condition') { $conditionValidationRows = $rows; require ROOT_PATH . '/app/Views/admin/partials/condition_validation_panel.php'; }
        else { $healthCertificateValidationRows = $rows; require ROOT_PATH . '/app/Views/admin/partials/health_certificate_validation_panel.php'; }
        return (string) ob_get_clean();
    }

    private function maskCpfData(array $data): array
    {
        foreach (['cpf', 'responsavel1_cpf', 'responsavel2_cpf'] as $key) {
            if (isset($data[$key])) { $data[$key] = format_cpf_professor((string) $data[$key]); }
        }
        return $data;
    }

    private function assertProfessorMutationAccess(): array
    {
        $user = $this->assertProfessorAccess();
        if (\App\Services\InternPermissionService::isRestricted($user['roles'] ?? [])) {
            $this->jsonResponse(['success' => false, 'message' => 'Esta ação não está disponível para estagiários.'], 403);
            exit;
        }
        return $user;
    }
    private function assertProfessorAccess(): array
    {
        if (!Auth::check()) {
            if ($this->isAjaxRequest()) { $this->jsonResponse(['success' => false, 'message' => 'Faça login para acessar a área do professor.', 'redirect' => login_modal_url('/professor')], 401); }
            redirect_to_login_modal('/professor');
        }
        $person = (new ProfileService())->getAuthenticatedPerson();
        if (!$person || (int) ($person['cadastro_completo'] ?? 0) !== 1) {
            if ($this->isAjaxRequest()) { $this->jsonResponse(['success' => false, 'message' => 'Complete primeiro seu cadastro para acessar a área do professor.'], 403); }
            redirect_to_profile_completion_modal('/professor');
        }
        $user = $this->userService->currentAccountWithRoles();
        if ($user && (has_role($user['roles'] ?? [], 'teacher') || has_role($user['roles'] ?? [], 'intern'))) { return $user; }
        if ($this->isAjaxRequest()) { $this->jsonResponse(['success' => false, 'message' => 'Seu nível de acesso não permite abrir a área do professor.', 'redirect' => url('/')], 403); }
        redirect('/');
    }

    public function scheduleClosures(): void
    {
        $user = $this->assertProfessorMutationAccess();
        try {
            $schedules = $this->adminService->listWeeklySchedulesForManagement(0, 0, (int) $user['conta_id']);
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

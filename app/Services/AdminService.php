<?php

namespace App\Services;

use PDO;
use App\Core\Database;
use DateTimeImmutable;
use RuntimeException;

class AdminService
{
    public const ADMIN_ASSIGNABLE_ROLE_SLUGS = ['teacher', 'intern'];

    public const MAX_ONLINE_SESSIONS_LIMIT = 200;
    public const DEFAULT_PEOPLE_LIMIT = 10;
    public const MAX_PEOPLE_LIMIT = 40;
    public const DEFAULT_TRAINING_LOCATION_LIMIT = 10;
    public const MAX_TRAINING_LOCATION_LIMIT = 20;
    public const DEFAULT_TRAINING_SPACE_LIMIT = 10;
    public const MAX_TRAINING_SPACE_LIMIT = 20;
    public const DEFAULT_MODALITY_LIMIT = 10;
    public const MAX_MODALITY_LIMIT = 50;
    private const HEALTH_CERTIFICATE_TYPES = [
        'clinico' => 'Atestado clínico',
        'dermatologico' => 'Atestado dermatológico',
    ];
    private const HEALTH_CERTIFICATE_SERVICE_LOCATIONS = [
        'servico_publico' => 'Serviço público',
        'clinica_particular' => 'Clínica particular',
        'clinica_convenio' => 'Clínica de convênio médico',
    ];

    public function listOnlineSessions(int $limit = 25, string $type = 'todos', string $device = 'todos', string $sort = 'atividade'): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('
            SELECT sa.session_hash, sa.conta_id, sa.caminho, sa.user_agent, sa.iniciada_em, sa.ultima_atividade_em,
                   p.nome_completo, GROUP_CONCAT(DISTINCT papel.slug ORDER BY papel.slug SEPARATOR ",") AS papeis_slugs
            FROM sessoes_ativas sa
            LEFT JOIN contas c ON c.id=sa.conta_id
            LEFT JOIN pessoas p ON p.cpf=c.cpf
            LEFT JOIN conta_papeis cp ON cp.conta_id=c.id
            LEFT JOIN papeis papel ON papel.id=cp.papel_id
            WHERE sa.ultima_atividade_em >= DATE_SUB(NOW(), INTERVAL 3 MINUTE)
            GROUP BY sa.session_hash, sa.conta_id, sa.caminho, sa.user_agent, sa.iniciada_em, sa.ultima_atividade_em, p.nome_completo
        ');
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $roleLabels = ['master_admin' => 'Administrador master', 'admin' => 'Administrador', 'supervisor' => 'Supervisor', 'coordinator' => 'Coordenador', 'teacher' => 'Professor', 'intern' => 'Estagiário'];
        $priority = array_keys($roleLabels);
        foreach ($rows as &$row) {
            $roles = array_values(array_filter(explode(',', (string) ($row['papeis_slugs'] ?? ''))));
            $row['tipo_chaves'] = $roles;
            $row['tipo_chaves'][] = empty($row['conta_id']) ? 'visitante' : 'usuario';
            $row['tipo'] = empty($row['conta_id']) ? 'Visitante não logado' : 'Usuário';
            foreach ($priority as $role) { if (in_array($role, $roles, true)) { $row['tipo'] = $roleLabels[$role]; break; } }
            $agent = strtolower((string) ($row['user_agent'] ?? ''));
            $row['dispositivo'] = preg_match('/ipad|tablet/', $agent) ? 'Tablet' : (preg_match('/mobile|android|iphone|ipod/', $agent) ? 'Celular' : 'Computador');
            $row['nome_exibicao'] = empty($row['conta_id']) ? 'Visitante' : ((string) ($row['nome_completo'] ?? '') ?: 'Usuário sem nome');
        }
        unset($row);
        $authenticatedAccountIds = [];
        $visitors = 0;
        foreach ($rows as $row) {
            if (!empty($row['conta_id'])) { $authenticatedAccountIds[(int) $row['conta_id']] = true; }
            else { $visitors++; }
        }
        $authenticated = count($authenticatedAccountIds);
        $filtered = array_values(array_filter($rows, static function (array $row) use ($type, $device): bool {
            return ($type === 'todos' || in_array($type, $row['tipo_chaves'], true))
                && ($device === 'todos' || strtolower($row['dispositivo']) === $device);
        }));
        usort($filtered, static function (array $a, array $b) use ($sort): int {
            if ($sort === 'nome') return strcasecmp($a['nome_exibicao'], $b['nome_exibicao']);
            if ($sort === 'tipo') return strcasecmp($a['tipo'], $b['tipo']) ?: strcasecmp($a['nome_exibicao'], $b['nome_exibicao']);
            if ($sort === 'dispositivo') return strcasecmp($a['dispositivo'], $b['dispositivo']) ?: strcasecmp($a['nome_exibicao'], $b['nome_exibicao']);
            return strcmp((string) $b['ultima_atividade_em'], (string) $a['ultima_atividade_em']);
        });
        $limit = max(1, min(self::MAX_ONLINE_SESSIONS_LIMIT, $limit));
        return ['rows' => array_slice($filtered, 0, $limit), 'total' => count($rows), 'authenticated' => $authenticated, 'visitors' => $visitors, 'filtered' => count($filtered), 'shown' => min(count($filtered), $limit)];
    }

    /**
     * Mapa fixo das condicoes especiais monitoradas para validação.
     */
    private function certificateConditionMap(): array
    {
        return [
            'pcd' => ['field' => 'eh_pcd', 'label' => condition_public_label('pcd')],
            'pvs' => ['field' => 'eh_pvs', 'label' => condition_public_label('pvs')],
            'plm' => ['field' => 'eh_plm', 'label' => condition_public_label('plm')],
        ];
    }

    /**
     * Tipos de deficiencia aceitos para PCD.
     */
    private function disabilityTypeOptions(): array
    {
        return [
            'auditiva' => 'Auditiva',
            'visual' => 'Visual',
            'intelectual' => 'Intelectual',
            'fisica' => 'Física',
            'autismo' => 'Autismo',
            'tea' => 'TEA (Transtorno do Espectro Autista)',
        ];
    }

    /**
     * Lista usuarios e dependentes para a área administrativa inicial.
     */
    public static function normalizePeopleConditions(mixed $conditions): array
    {
        if (!is_array($conditions) || count($conditions) > 3) { throw new RuntimeException('Selecione condições especiais válidas.'); }
        foreach ($conditions as $condition) if (!is_string($condition) || !in_array($condition, ['pcd','plm','pvs'], true)) {
            throw new RuntimeException('Selecione condições especiais válidas.');
        }
        return array_values(array_unique($conditions));
    }

    public function listUsersAndDependents(int $limit = self::DEFAULT_PEOPLE_LIMIT, string $search = '', array $specialConditions = []): array
    {
        $limit = max(1, min(self::MAX_PEOPLE_LIMIT, $limit));
        $search = trim($search);
        $specialConditions = self::normalizePeopleConditions($specialConditions);
        $normalizedCpfSearch = preg_replace('/\D+/', '', $search) ?? '';
        $pdo = Database::connection();
        $sql = '
            SELECT
                p.id,
                p.nome_completo,
                p.cpf,
                p.sexo,
                p.data_nascimento,
                p.email,
                p.eh_pcd,
                p.eh_pvs,
                p.eh_plm,
                p.cadastro_completo,
                p.created_at,
                c.id AS conta_id,
                c.ativo AS conta_ativa,
                r.nome_completo AS nome_responsavel,
                r.cpf AS cpf_responsavel
            FROM pessoas p
            LEFT JOIN contas c ON c.cpf = p.cpf
            LEFT JOIN vinculos_responsaveis vr ON vr.dependente_pessoa_id = p.id AND vr.data_fim IS NULL
            LEFT JOIN pessoas r ON r.id = vr.responsavel_pessoa_id
        ';

        $params = []; $where = [];

        if ($search !== '') {
            $conditions = [
                'p.nome_completo LIKE :search_name',
            ];
            $params[':search_name'] = '%' . $search . '%';

            if ($normalizedCpfSearch !== '') {
                $conditions[] = 'p.cpf LIKE :search_cpf';
                $params[':search_cpf'] = '%' . $normalizedCpfSearch . '%';
                $conditions[] = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(p.telefone_whatsapp, ''), ' ', ''), '(', ''), ')', ''), '-', ''), '+', '') LIKE :search_phone";
                $params[':search_phone'] = '%' . $normalizedCpfSearch . '%';
                $conditions[] = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(r.telefone_whatsapp, ''), ' ', ''), '(', ''), ')', ''), '-', ''), '+', '') LIKE :search_responsible_phone";
                $params[':search_responsible_phone'] = '%' . $normalizedCpfSearch . '%';
            }

            $where[] = '(' . implode(' OR ', $conditions) . ')';
        }

        if ($specialConditions !== []) {
            $where[] = '(' . implode(' OR ', array_map(static fn(string $condition): string => 'p.eh_' . $condition . '=1', $specialConditions)) . ')';
        }
        if ($where !== []) $sql .= ' WHERE ' . implode(' AND ', $where);

        $sql .= '
            ORDER BY p.created_at DESC, p.id DESC
            LIMIT :limit
        ';

        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $people = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($people === []) {
            return [];
        }

        return $this->attachAdministrativeIndicatorsToPeople($pdo, $people);
    }

    /**
     * Lista somente usuarios com conta criada para consulta administrativa.
     */
    public function listUsersOnly(int $limit = self::DEFAULT_PEOPLE_LIMIT, string $search = '', string $role = ''): array
    {
        $limit = max(1, min(self::MAX_PEOPLE_LIMIT, $limit));
        $search = trim($search);
        $normalizedCpfSearch = preg_replace('/\D+/', '', $search) ?? '';
        $pdo = Database::connection();
        $sql = '
            SELECT
                c.id AS conta_id,
                c.cpf,
                c.ativo AS conta_ativa,
                c.created_at AS conta_criada_em,
                c.ultimo_acesso_em,
                p.id AS pessoa_id,
                p.nome_completo,
                p.email,
                p.telefone_whatsapp,
                p.cadastro_completo,
                COUNT(DISTINCT vr.dependente_pessoa_id) AS total_dependentes,
                GROUP_CONCAT(DISTINCT pa.nome ORDER BY pa.nome SEPARATOR ", ") AS papeis_nomes,
                MAX(cp.atribuido_em) AS ultima_atribuicao_papel_em
            FROM contas c
            INNER JOIN pessoas p ON p.cpf = c.cpf
            LEFT JOIN conta_papeis cp ON cp.conta_id = c.id
            LEFT JOIN papeis pa ON pa.id = cp.papel_id
            LEFT JOIN vinculos_responsaveis vr ON vr.responsavel_pessoa_id = p.id
        ';

        $params = [];

        if ($search !== '') {
            $conditions = [
                'p.nome_completo LIKE :search_name',
                'p.email LIKE :search_email',
            ];
            $params[':search_name'] = '%' . $search . '%';
            $params[':search_email'] = '%' . $search . '%';

            if ($normalizedCpfSearch !== '') {
                $conditions[] = 'c.cpf LIKE :search_cpf';
                $params[':search_cpf'] = '%' . $normalizedCpfSearch . '%';
                $conditions[] = "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(p.telefone_whatsapp, ''), ' ', ''), '(', ''), ')', ''), '-', ''), '+', '') LIKE :search_phone";
                $params[':search_phone'] = '%' . $normalizedCpfSearch . '%';
            }

            $sql .= '
                WHERE (' . implode(' OR ', $conditions) . ')
            ';
        }

        if ($role !== '') {
            $sql .= ($search !== '' ? ' AND ' : ' WHERE ') . 'EXISTS (SELECT 1 FROM conta_papeis filtro_cp INNER JOIN papeis filtro_p ON filtro_p.id=filtro_cp.papel_id WHERE filtro_cp.conta_id=c.id AND filtro_p.slug=:users_role)';
            $params[':users_role'] = $role;
        }

        $sql .= '
            GROUP BY c.id, c.cpf, c.ativo, c.created_at, c.ultimo_acesso_em, p.id, p.nome_completo, p.email, p.telefone_whatsapp, p.cadastro_completo
            ORDER BY c.created_at DESC, c.id DESC
            LIMIT :limit
        ';

        $stmt = $pdo->prepare($sql);

        foreach ($params as $key => $value) {
            $stmt->bindValue($key, $value, PDO::PARAM_STR);
        }

        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $users = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        foreach ($users as &$user) {
            $roleAssignmentBlock = $this->resolveRoleAssignmentBlockForUser($user);
            $user['role_assignment_allowed'] = $roleAssignmentBlock === null ? 1 : 0;
            $user['role_assignment_block_reason'] = $roleAssignmentBlock;
        }
        unset($user);

        return $users;
    }

    /**
     * Retorna os totais gerais exibidos nos quadros de pessoas e usuários.
     */
    public function peopleAndUsersTotals(): array
    {
        $row = Database::connection()->query('
            SELECT
                (SELECT COUNT(*) FROM pessoas) AS total_pessoas,
                (SELECT COUNT(*) FROM contas) AS total_usuarios
        ')->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'people' => (int) ($row['total_pessoas'] ?? 0),
            'users' => (int) ($row['total_usuarios'] ?? 0),
        ];
    }

    /**
     * Lista as inscrições de uma pessoa usando apenas as tabelas já existentes.
     */
    public function personEnrollmentHistory(int $personId, int $requestedSeason = 0): array
    {
        if ($personId <= 0) throw new RuntimeException('Pessoa inválida para consulta de inscrições.');
        $stmt = Database::connection()->prepare('SELECT DISTINCT te.id, te.nome, te.data_inicio
            FROM inscricoes_turma i JOIN turmas t ON t.id=i.turma_id JOIN temporadas te ON te.id=t.temporada_id
            WHERE i.pessoa_id=:pessoa_id ORDER BY te.data_inicio DESC, te.id DESC');
        $stmt->execute([':pessoa_id'=>$personId]);
        $seasons=[];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $season) $seasons[(int)$season['id']]=$season['nome'];
        $selected=isset($seasons[$requestedSeason])?$requestedSeason:0;
        return ['seasons'=>$seasons, 'season'=>$selected, 'enrollments'=>$selected>0?$this->listPersonEnrollments($personId,$selected):[]];
    }

    public function listPersonEnrollments(int $personId, int $seasonId = 0): array
    {
        if ($personId <= 0) {
            throw new RuntimeException('Pessoa inválida para consulta de inscrições.');
        }

        if ($seasonId <= 0) return [];
        $stmt = Database::connection()->prepare('
            SELECT i.*, t.nome AS turma_nome, t.observacao AS turma_observacao, te.nome AS temporada_nome,
                   m.nome AS modalidade_nome,
                   COALESCE(l.apelido_local, l.nome_local) AS local_apelido,
                   e.nome AS espaco_nome, t.dias_semana, t.hora_inicio, t.hora_fim,
                   (SELECT MIN(h.criado_em)
                      FROM inscricoes_turma_historico h
                     WHERE h.inscricao_turma_id = i.id AND h.status_novo = "matriculada") AS data_matricula
            FROM inscricoes_turma i
            INNER JOIN turmas t ON t.id = i.turma_id
            INNER JOIN temporadas te ON te.id = t.temporada_id
            INNER JOIN modalidades m ON m.id = t.modalidade_id
            INNER JOIN locais_treino l ON l.id = t.local_treino_id
            INNER JOIN espacos_treino e ON e.id = t.espaco_treino_id
            WHERE i.pessoa_id = :pessoa_id AND t.temporada_id = :season_id
            ORDER BY i.created_at DESC, i.id DESC
        ');
        $stmt->execute([':pessoa_id' => $personId, ':season_id' => $seasonId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $statusLabels = [
            'aguardando_matricula' => 'Aguardando matrícula',
            'matriculada' => 'Matriculada',
            'lista_espera' => 'Lista de espera',
            'cancelada' => 'Cancelada',
            'excluida' => 'Excluída',
            'excluida_por_falta' => 'Excluída por falta',
            'desistente' => 'Desistente',
            'suspensa' => 'Suspensa',
        ];

        foreach ($rows as &$row) {
            $status = (string) ($row['status'] ?? '');
            $row['status_label'] = $statusLabels[$status] ?? ucfirst(str_replace('_', ' ', $status));
            if ($status === 'matriculada' && empty($row['data_matricula'])) {
                $row['data_matricula'] = $row['updated_at'] ?: $row['created_at'];
            }
        }
        unset($row);

        return $rows;
    }

    /**
     * Busca os dados completos de uma pessoa para edição na área administrativa.
     */
    public function getPersonDetails(int $personId): array
    {
        if ($personId <= 0) {
            throw new RuntimeException('Pessoa inválida para edição.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                p.*,
                c.id AS conta_id,
                c.ativo AS conta_ativa,
                r.nome_completo AS nome_responsavel
            FROM pessoas p
            LEFT JOIN contas c ON c.cpf = p.cpf
            LEFT JOIN vinculos_responsaveis vr ON vr.dependente_pessoa_id = p.id AND vr.data_fim IS NULL
            LEFT JOIN pessoas r ON r.id = vr.responsavel_pessoa_id
            WHERE p.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $personId]);
        $person = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$person) {
            throw new RuntimeException('Pessoa não encontrada.');
        }

        $person['situacao_certificados'] = $this->buildPersonCertificateSituationSummary($pdo, $person);

        return $person;
    }

    /**
     * Busca os dados completos de uma conta de usuário para consulta administrativa.
     */
    public function getUserDetails(int $accountId): array
    {
        if ($accountId <= 0) {
            throw new RuntimeException('Usuário inválido para consulta.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                c.id AS conta_id,
                c.cpf,
                c.ativo AS conta_ativa,
                c.created_at AS conta_criada_em,
                c.ultimo_acesso_em,
                c.ultimo_acesso_ip,
                c.ultimo_acesso_user_agent,
                p.id AS pessoa_id,
                p.nome_completo,
                p.email,
                CASE WHEN EXISTS (SELECT 1 FROM vinculos_responsaveis vr_ativo WHERE vr_ativo.dependente_pessoa_id=p.id AND vr_ativo.data_fim IS NULL)
                    THEN (SELECT responsavel.telefone_whatsapp FROM vinculos_responsaveis vr INNER JOIN pessoas responsavel ON responsavel.id=vr.responsavel_pessoa_id WHERE vr.dependente_pessoa_id=p.id AND vr.data_fim IS NULL ORDER BY vr.id DESC LIMIT 1)
                    ELSE p.telefone_whatsapp END AS telefone_whatsapp,
                p.sexo,
                p.data_nascimento,
                p.cadastro_completo
            FROM contas c
            INNER JOIN pessoas p ON p.cpf = c.cpf
            WHERE c.id = :conta_id
            LIMIT 1
        ');
        $stmt->execute([':conta_id' => $accountId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            throw new RuntimeException('Usuário não encontrado.');
        }

        $stmtRoles = $pdo->prepare('
            SELECT p.id, p.slug, p.nome, cp.atribuido_em
            FROM conta_papeis cp
            INNER JOIN papeis p ON p.id = cp.papel_id
            WHERE cp.conta_id = :conta_id
            ORDER BY p.nome ASC
        ');
        $stmtRoles->execute([':conta_id' => $accountId]);
        $user['roles'] = $stmtRoles->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $user['ultima_atribuicao_papel_em'] = null;

        foreach ($user['roles'] as $role) {
            $assignedAt = trim((string) ($role['atribuido_em'] ?? ''));

            if ($assignedAt === '') {
                continue;
            }

            if ($user['ultima_atribuicao_papel_em'] === null || $assignedAt > (string) $user['ultima_atribuicao_papel_em']) {
                $user['ultima_atribuicao_papel_em'] = $assignedAt;
            }
        }

        $stmtDependents = $pdo->prepare('
            SELECT COUNT(*)
            FROM vinculos_responsaveis vr
            WHERE vr.responsavel_pessoa_id = :pessoa_id
        ');
        $stmtDependents->execute([':pessoa_id' => (int) $user['pessoa_id']]);
        $user['total_dependentes'] = (int) $stmtDependents->fetchColumn();
        $roleAssignmentBlock = $this->resolveRoleAssignmentBlockForUser($user);
        $user['role_assignment_allowed'] = $roleAssignmentBlock === null ? 1 : 0;
        $user['role_assignment_block_reason'] = $roleAssignmentBlock;

        return $user;
    }

    /**
     * Lista os dependentes vinculados ao usuário selecionado.
     */
    public function listUserDependents(int $accountId): array
    {
        $user = $this->getUserDetails($accountId);
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                d.id,
                d.nome_completo,
                d.cpf,
                d.data_nascimento,
                d.email,
                d.telefone_whatsapp,
                d.cadastro_completo,
                vr.data_inicio,
                vr.observacoes
            FROM vinculos_responsaveis vr
            INNER JOIN pessoas d ON d.id = vr.dependente_pessoa_id
            WHERE vr.responsavel_pessoa_id = :pessoa_id
            ORDER BY d.nome_completo ASC, d.id ASC
        ');
        $stmt->execute([':pessoa_id' => (int) $user['pessoa_id']]);

        return [
            'user' => $user,
            'dependents' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [],
        ];
    }

    /**
     * Lista todos os papéis disponíveis para administracao.
     */
    public function listRolesForManagement(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('
            SELECT id, slug, nome
            FROM papeis
            ORDER BY nome ASC, id ASC
        ');

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Atualiza a lista de papeis ativos de um usuario.
     */
    public function updateUserRoles(int $targetAccountId, int $actorAccountId, array $data): array
    {
        $targetAccountId = (int) $targetAccountId;
        $actorAccountId = (int) $actorAccountId;
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($targetAccountId <= 0) {
            throw new RuntimeException('Usuário inválido para atualizar os papéis.');
        }

        if ($actorAccountId <= 0) {
            throw new RuntimeException('Conta administrativa inválida para atualizar os papéis.');
        }

        if ($reason === '') {
            throw new RuntimeException('Informe o motivo da alteração dos papéis.');
        }

        $roleAssignmentBlock = $this->resolveRoleAssignmentBlockForUser($targetUser = $this->getUserDetails($targetAccountId));

        if ($roleAssignmentBlock !== null) {
            throw new RuntimeException('Este usuário não pode receber papéis agora. Motivo: ' . $roleAssignmentBlock);
        }

        $selectedRoleIds = $data['roles'] ?? [];

        if (!is_array($selectedRoleIds)) {
            $selectedRoleIds = [$selectedRoleIds];
        }

        $selectedRoleIds = array_values(array_unique(array_filter(array_map(static function ($value): int {
            return (int) $value;
        }, $selectedRoleIds), static function (int $value): bool {
            return $value > 0;
        })));

        $pdo = Database::connection();

        $stmtActorRoles = $pdo->prepare('
            SELECT p.id, p.slug, p.nome
            FROM conta_papeis cp
            INNER JOIN papeis p ON p.id = cp.papel_id
            WHERE cp.conta_id = :conta_id
            ORDER BY p.nome ASC
        ');
        $stmtActorRoles->execute([':conta_id' => $actorAccountId]);
        $actorRoles = $stmtActorRoles->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $actorIsMasterAdmin = has_role($actorRoles, 'master_admin');

        $activeRoles = $targetUser['roles'] ?? [];
        $activeRoleIds = array_map(static fn (array $role): int => (int) ($role['id'] ?? 0), $activeRoles);
        $activeRoleIds = array_values(array_filter($activeRoleIds, static fn (int $value): bool => $value > 0));
        $activeRoleIdsMap = array_fill_keys($activeRoleIds, true);

        $selectedRoles = [];

        if ($selectedRoleIds !== []) {
            $placeholders = implode(', ', array_fill(0, count($selectedRoleIds), '?'));
            $stmtSelectedRoles = $pdo->prepare('
                SELECT id, slug, nome
                FROM papeis
                WHERE id IN (' . $placeholders . ')
                ORDER BY nome ASC
            ');
            $stmtSelectedRoles->execute($selectedRoleIds);
            $selectedRoles = $stmtSelectedRoles->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }

        if (count($selectedRoles) !== count($selectedRoleIds)) {
            throw new RuntimeException('Um ou mais papéis selecionados não existem mais.');
        }

        $selectedRolesById = [];
        $selectedRoleSlugs = [];

        foreach ($selectedRoles as $role) {
            $roleId = (int) ($role['id'] ?? 0);

            if ($roleId <= 0) {
                continue;
            }

            $selectedRolesById[$roleId] = $role;
            $selectedRoleSlugs[] = (string) ($role['slug'] ?? '');
        }

        if (!$actorIsMasterAdmin) {
            if (!has_role($actorRoles, 'admin')) {
                throw new RuntimeException('Somente administradores podem gerenciar papéis de usuário.');
            }

            if (array_diff($selectedRoleSlugs, self::ADMIN_ASSIGNABLE_ROLE_SLUGS) !== []) {
                throw new RuntimeException('O administrador só pode gerenciar os papéis Professor e Estagiário.');
            }
        }

        $rolesToAdd = array_values(array_filter($selectedRoleIds, static function (int $roleId) use ($activeRoleIdsMap): bool {
            return !isset($activeRoleIdsMap[$roleId]);
        }));
        $rolesToRemove = array_values(array_filter($activeRoles, static function (array $role) use ($selectedRolesById, $actorIsMasterAdmin): bool {
            if (!$actorIsMasterAdmin && !in_array($role['slug'], self::ADMIN_ASSIGNABLE_ROLE_SLUGS, true)) {
                return false;
            }

            return !isset($selectedRolesById[(int) ($role['id'] ?? 0)]);
        }));

        foreach ($rolesToRemove as $role) {
            if ((string) ($role['slug'] ?? '') !== 'master_admin') {
                continue;
            }

            $stmtMasterCount = $pdo->query('
                SELECT COUNT(*)
                FROM conta_papeis cp
                INNER JOIN papeis p ON p.id = cp.papel_id
                WHERE p.slug = "master_admin"
            ');
            $masterCount = (int) $stmtMasterCount->fetchColumn();

            if ($masterCount <= 1) {
                throw new RuntimeException('Não é permitido remover o último papel Administrador Master ativo do sistema.');
            }
        }

        if ($rolesToAdd === [] && $rolesToRemove === []) {
            return $this->getUserDetails($targetAccountId);
        }

        $ip = request_ip();
        $userAgent = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $pdo->beginTransaction();

        try {
            $stmtInsertRole = $pdo->prepare('
                INSERT INTO conta_papeis (conta_id, papel_id, atribuido_em, atribuido_por_conta_id, origem_atribuicao)
                VALUES (:conta_id, :papel_id, NOW(), :atribuido_por_conta_id, :origem_atribuicao)
            ');
            $stmtDeleteRole = $pdo->prepare('
                DELETE FROM conta_papeis
                WHERE conta_id = :conta_id
                  AND papel_id = :papel_id
            ');
            $stmtHistory = $pdo->prepare('
                INSERT INTO conta_papeis_historico (
                    conta_id,
                    papel_id,
                    acao,
                    realizado_por_conta_id,
                    ip_usuario,
                    user_agent,
                    motivo,
                    ultimo_acesso_referencia_em
                ) VALUES (
                    :conta_id,
                    :papel_id,
                    :acao,
                    :realizado_por_conta_id,
                    :ip_usuario,
                    :user_agent,
                    :motivo,
                    :ultimo_acesso_referencia_em
                )
            ');

            foreach ($rolesToAdd as $roleId) {
                $stmtInsertRole->execute([
                    ':conta_id' => $targetAccountId,
                    ':papel_id' => $roleId,
                    ':atribuido_por_conta_id' => $actorAccountId,
                    ':origem_atribuicao' => 'admin_modal',
                ]);

                $stmtHistory->execute([
                    ':conta_id' => $targetAccountId,
                    ':papel_id' => $roleId,
                    ':acao' => 'atribuicao_manual',
                    ':realizado_por_conta_id' => $actorAccountId,
                    ':ip_usuario' => $ip !== '' ? $ip : null,
                    ':user_agent' => $userAgent !== '' ? $userAgent : null,
                    ':motivo' => $reason,
                    ':ultimo_acesso_referencia_em' => $targetUser['ultimo_acesso_em'] ?? null,
                ]);
            }

            foreach ($rolesToRemove as $role) {
                $roleId = (int) ($role['id'] ?? 0);

                if ($roleId <= 0) {
                    continue;
                }

                $stmtHistory->execute([
                    ':conta_id' => $targetAccountId,
                    ':papel_id' => $roleId,
                    ':acao' => 'remocao_manual',
                    ':realizado_por_conta_id' => $actorAccountId,
                    ':ip_usuario' => $ip !== '' ? $ip : null,
                    ':user_agent' => $userAgent !== '' ? $userAgent : null,
                    ':motivo' => $reason,
                    ':ultimo_acesso_referencia_em' => $targetUser['ultimo_acesso_em'] ?? null,
                ]);

                $stmtDeleteRole->execute([
                    ':conta_id' => $targetAccountId,
                    ':papel_id' => $roleId,
                ]);
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        AuditLogService::record('conta.papeis_atualizados', 'contas', $targetAccountId, [
            'motivo' => $reason,
            'papeis_adicionados' => array_values(array_map(static function (int $roleId) use ($selectedRolesById): string {
                return (string) ($selectedRolesById[$roleId]['slug'] ?? '');
            }, $rolesToAdd)),
            'papeis_removidos' => array_values(array_map(static function (array $role): string {
                return (string) ($role['slug'] ?? '');
            }, $rolesToRemove)),
        ]);

        return $this->getUserDetails($targetAccountId);
    }

    /**
     * Informa se a conta pode receber papeis administrativos e devolve o motivo do bloqueio.
     */
    private function resolveRoleAssignmentBlockForUser(array $user): ?string
    {
        if ((int) ($user['conta_ativa'] ?? 0) !== 1) {
            return 'A conta do usuário está inativa.';
        }

        if ((int) ($user['cadastro_completo'] ?? 0) !== 1) {
            return 'O cadastro da pessoa ainda está pendente e precisa ser completado.';
        }

        $personId = (int) ($user['pessoa_id'] ?? 0);

        if ($personId <= 0) {
            return 'Não foi possível localizar a pessoa vinculada a esta conta.';
        }

        $registrationBlock = (new ProfileService())->getRegistrationBlockForPerson($personId);

        if ($registrationBlock !== null) {
            return (string) ($registrationBlock['mensagem'] ?? 'Existe um bloqueio operacional neste cadastro.');
        }

        return null;
    }

    /**
     * Separa o andamento da análise do resultado usando a trilha de auditoria.
     */
    private function withValidationAnalysis(array $certificates, string $entity): array
    {
        return ValidationAnalysisService::enrich(Database::connection(), $certificates, $entity);
    }

    /** Lista condições declaradas que ainda dependem de documentação ou validação. */
    public function listPeopleRequiringConditionValidation(string $search = '', array $conditions = [], array $statuses = [], array $documentation = [], bool $requireFilters = false, array $analysisStatuses = []): array
    {
        $search = trim($search);
        if ($requireFilters && $search === '' && $conditions === [] && $statuses === [] && $documentation === [] && $analysisStatuses === []) {
            return [];
        }
        $pdo = Database::connection();
        $params = [];
        $searchSql = '';
        if ($search !== '') {
            $searchSql = " AND (p.nome_completo LIKE :validation_name";
            $params[':validation_name'] = '%' . $search . '%';
            $digits = preg_replace('/\D+/', '', $search) ?? '';
            if ($digits !== '') {
                $searchSql .= " OR p.cpf LIKE :validation_cpf OR REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(p.telefone_whatsapp, ''), ' ', ''), '(', ''), ')', ''), '-', ''), '+', '') LIKE :validation_phone
                    OR EXISTS (SELECT 1 FROM vinculos_responsaveis busca_vr
                        INNER JOIN pessoas busca_r ON busca_r.id=busca_vr.responsavel_pessoa_id
                        WHERE busca_vr.dependente_pessoa_id=p.id AND busca_vr.data_fim IS NULL
                        AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(busca_r.telefone_whatsapp, ''), ' ', ''), '(', ''), ')', ''), '-', ''), '+', '') LIKE :validation_responsible_phone)";
                $params[':validation_cpf'] = '%' . $digits . '%';
                $params[':validation_phone'] = '%' . $digits . '%';
                $params[':validation_responsible_phone'] = '%' . $digits . '%';
            }
            $searchSql .= ')';
        }
        $includeUnchecked = in_array('desmarcada', $statuses, true);
        $uncheckedPeopleSql = $includeUnchecked ? ' OR EXISTS (
            SELECT 1 FROM logs_auditoria historico_condicao
            WHERE historico_condicao.tipo_entidade="pessoas" AND historico_condicao.entidade_id=p.id
              AND historico_condicao.tipo_evento IN ("pessoa.cadastro_completo", "dependente.salvo", "dependente.atualizado", "admin.pessoa_usuario_alterados")
              AND (JSON_LENGTH(JSON_EXTRACT(historico_condicao.payload_json, "$.condicoes_declaradas")) > 0
                OR JSON_LENGTH(JSON_EXTRACT(historico_condicao.payload_json, "$.condicoes_desmarcadas")) > 0
                OR historico_condicao.tipo_evento="admin.pessoa_usuario_alterados")
        )' : '';
        $stmtPeople = $pdo->prepare('
            SELECT
                p.id,
                p.nome_completo,
                p.cpf,
                p.data_nascimento,
                CASE WHEN EXISTS (SELECT 1 FROM vinculos_responsaveis vr_ativo WHERE vr_ativo.dependente_pessoa_id=p.id AND vr_ativo.data_fim IS NULL)
                    THEN (SELECT responsavel.telefone_whatsapp FROM vinculos_responsaveis vr INNER JOIN pessoas responsavel ON responsavel.id=vr.responsavel_pessoa_id WHERE vr.dependente_pessoa_id=p.id AND vr.data_fim IS NULL ORDER BY vr.id DESC LIMIT 1)
                    ELSE p.telefone_whatsapp END AS telefone_whatsapp,
                p.created_at,
                p.eh_pcd,
                p.eh_pvs,
                p.eh_plm,
                (
                    SELECT responsavel.nome_completo
                    FROM vinculos_responsaveis vr
                    INNER JOIN pessoas responsavel ON responsavel.id = vr.responsavel_pessoa_id
                    WHERE vr.dependente_pessoa_id = p.id AND vr.data_fim IS NULL
                    ORDER BY vr.id DESC
                    LIMIT 1
                ) AS nome_responsavel
            FROM pessoas p
            WHERE (p.eh_pcd = 1 OR p.eh_pvs = 1 OR p.eh_plm = 1' . $uncheckedPeopleSql . ')' . $searchSql . '
            ORDER BY p.nome_completo ASC, p.id ASC
        ');
        $stmtPeople->execute($params);
        $people = $stmtPeople->fetchAll(PDO::FETCH_ASSOC);

        if ($people === []) {
            return [];
        }

        $personIds = array_values(array_unique(array_map(static fn (array $person): int => (int) $person['id'], $people)));
        $placeholders = implode(', ', array_fill(0, count($personIds), '?'));

        $declarationDates = [];
        $conditionHistory = [];
        $lastConditionChange = [];
        $declarations = $pdo->prepare('SELECT entidade_id, created_at, tipo_evento, payload_json
            FROM logs_auditoria
            WHERE tipo_entidade = "pessoas" AND entidade_id IN (' . $placeholders . ')
              AND tipo_evento IN ("pessoa.cadastro_completo", "dependente.salvo", "dependente.atualizado", "admin.pessoa_usuario_alterados")
            ORDER BY created_at DESC, id DESC');
        $declarations->execute($personIds);
        $conditionChanges = ConditionDeclarationHistoryService::summarize($declarations->fetchAll(PDO::FETCH_ASSOC));
        $declarationDates = $conditionChanges['declarations'];
        $conditionHistory = $conditionChanges['known'];
        $lastConditionChange = $conditionChanges['latest'];

        $stmtCertificates = $pdo->prepare('
            SELECT
                cp.*,
                tc.slug AS condicao_slug,
                tc.nome AS condicao_nome
            FROM certificados_pessoa cp
            INNER JOIN tipos_certificados tc ON tc.id = cp.tipo_certificado_id
            WHERE cp.pessoa_id IN (' . $placeholders . ')
              AND tc.slug IN ("pcd", "pvs", "plm")
            ORDER BY cp.pessoa_id ASC, tc.slug ASC, cp.updated_at DESC, cp.created_at DESC, cp.id DESC
        ');
        $stmtCertificates->execute($personIds);
        $certificateRows = $this->withValidationAnalysis($stmtCertificates->fetchAll(PDO::FETCH_ASSOC), 'certificados_pessoa');

        $latestCertificates = [];
        $certificateIds = [];

        foreach ($certificateRows as $certificate) {
            $personId = (int) ($certificate['pessoa_id'] ?? 0);
            $slug = (string) ($certificate['condicao_slug'] ?? '');

            if ($personId <= 0 || $slug === '' || isset($latestCertificates[$personId][$slug])) {
                continue;
            }

            $latestCertificates[$personId][$slug] = $certificate;
            $certificateIds[] = (int) $certificate['id'];
        }

        // Consulta o histórico em lote para evitar uma consulta por condição.
        $statusDates = [];
        if ($certificateIds !== []) {
            $statusPlaceholders = implode(', ', array_fill(0, count($certificateIds), '?'));
            $stmtStatusDates = $pdo->prepare('SELECT entidade_id, tipo_evento, payload_json, created_at
                FROM logs_auditoria
                WHERE tipo_entidade = "certificados_pessoa" AND entidade_id IN (' . $statusPlaceholders . ')
                  AND tipo_evento IN ("certificado.validacao_admin_atualizada", "certificado.documentacao_substituida")
                ORDER BY created_at DESC, id DESC');
            $stmtStatusDates->execute($certificateIds);
            foreach ($stmtStatusDates->fetchAll(PDO::FETCH_ASSOC) as $event) {
                $payload = json_decode((string) ($event['payload_json'] ?? ''), true);
                $eventStatus = $event['tipo_evento'] === 'certificado.documentacao_substituida'
                    ? 'pendente' : (string) ($payload['status'] ?? '');
                $eventCertificateId = (int) $event['entidade_id'];
                if ($eventStatus !== '' && !isset($statusDates[$eventCertificateId][$eventStatus])) {
                    $statusDates[$eventCertificateId][$eventStatus] = $event['created_at'];
                }
            }
        }

        $documentsByCertificate = [];

        if ($certificateIds !== []) {
            $documentPlaceholders = implode(', ', array_fill(0, count($certificateIds), '?'));
            $stmtDocuments = $pdo->prepare('
                SELECT
                    id,
                    certificado_pessoa_id,
                    nome_original,
                    caminho_armazenado,
                    mime_type,
                    created_at
                FROM documentos_certificados
                WHERE certificado_pessoa_id IN (' . $documentPlaceholders . ')
                ORDER BY certificado_pessoa_id ASC, id ASC
            ');
            $stmtDocuments->execute($certificateIds);

            foreach ($stmtDocuments->fetchAll(PDO::FETCH_ASSOC) as $document) {
                $certificateId = (int) ($document['certificado_pessoa_id'] ?? 0);

                if ($certificateId <= 0) {
                    continue;
                }

                if (!isset($documentsByCertificate[$certificateId])) {
                    $documentsByCertificate[$certificateId] = [];
                }

                $documentsByCertificate[$certificateId][] = $document;
            }
        }

        $rows = [];

        foreach ($people as $person) {
            $personId = (int) ($person['id'] ?? 0);

            foreach ($this->certificateConditionMap() as $slug => $meta) {
                if ($conditions !== [] && !in_array($slug, $conditions, true)) continue;
                $isUnchecked = (int) ($person[$meta['field']] ?? 0) !== 1;
                if ($isUnchecked && (!$includeUnchecked || empty($conditionHistory[$personId][$slug]))) {
                    continue;
                }

                $certificate = $latestCertificates[$personId][$slug] ?? null;
                $documents = $certificate ? ($documentsByCertificate[(int) $certificate['id']] ?? []) : [];
                $documentStatus = $documents === [] ? 'nao_enviada' : 'enviada';
                if ($documentation !== [] && !in_array($documentStatus, $documentation, true)) continue;
                $status = $isUnchecked ? 'desmarcada' : trim((string) ($certificate['status'] ?? ''));
                $pendingReason = $isUnchecked ? 'Condição desmarcada no cadastro; não aguarda validação.' : $this->buildConditionValidationPendingReason($certificate, $documents);

                if ($pendingReason === null) {
                    continue;
                }

                $analysisStatus = $isUnchecked ? 'nao_se_aplica' : ($certificate['analise_status'] ?? 'aguardando_analise');
                if ($analysisStatuses !== [] && !in_array($analysisStatus, $analysisStatuses, true)) continue;
                $filterStatus = $status !== '' ? $status : 'pendente';
                if ($statuses !== [] && !in_array($filterStatus, $statuses, true)) continue;
                $rows[] = [
                    'person_id' => $personId,
                    'nome_completo' => $person['nome_completo'],
                    'cpf' => $person['cpf'],
                    'nome_responsavel' => $person['nome_responsavel'],
                    'data_nascimento' => $person['data_nascimento'],
                    'telefone_whatsapp' => $person['telefone_whatsapp'],
                    'condicao_slug' => $slug,
                    'condicao_label' => $meta['label'],
                    'certificado_id' => $certificate['id'] ?? null,
                    'certificado_status' => $filterStatus,
                    'analise_status' => $analysisStatus,
                    'analisado_em' => $isUnchecked ? null : ($certificate['analisado_em'] ?? null),
                    'observacao_validacao' => $certificate['observacao_validacao'] ?? null,
                    'status_atribuido_em' => $isUnchecked
                        ? (!empty($lastConditionChange[$personId][$slug]['desmarcada']) ? $lastConditionChange[$personId][$slug]['data'] : null)
                        : ($statusDates[(int) ($certificate['id'] ?? 0)][$filterStatus]
                            ?? ($filterStatus !== 'pendente' ? ($certificate['validado_em'] ?? null) : null)
                            ?? ($filterStatus === 'pendente'
                                ? ($certificate ? ($certificate['created_at'] ?? null) : ($declarationDates[$personId][$slug] ?? null))
                                : null)),
                    'desmarcado_em' => $isUnchecked && !empty($lastConditionChange[$personId][$slug]['desmarcada']) ? $lastConditionChange[$personId][$slug]['data'] : null,
                    'solicitado_em' => $certificate['created_at'] ?? $declarationDates[$personId][$slug] ?? null,
                    'status_ordenacao' => $isUnchecked ? 'desmarcada' : $this->resolveConditionValidationSortStatus($certificate, $documents),
                    'data_ordenacao' => (string) ($certificate['created_at'] ?? $person['created_at'] ?? ''),
                    'documentos' => $documents,
                    'pendencia_validacao' => $pendingReason,
                ];
            }
        }

        usort($rows, function (array $left, array $right): int {
            $leftPriority = $this->conditionValidationSortPriority((string) ($left['status_ordenacao'] ?? ''));
            $rightPriority = $this->conditionValidationSortPriority((string) ($right['status_ordenacao'] ?? ''));

            if ($leftPriority !== $rightPriority) {
                return $leftPriority <=> $rightPriority;
            }

            $leftDate = trim((string) ($left['data_ordenacao'] ?? ''));
            $rightDate = trim((string) ($right['data_ordenacao'] ?? ''));

            if ($leftDate !== '' && $rightDate !== '' && $leftDate !== $rightDate) {
                return strcmp($leftDate, $rightDate);
            }

            return strcmp((string) ($left['nome_completo'] ?? ''), (string) ($right['nome_completo'] ?? ''));
        });

        return $rows;
    }

    /**
     * Busca um documento de certificado para abertura segura na área administrativa.
     */
    public function getCertificateDocumentForAdmin(int $documentId): array
    {
        if ($documentId <= 0) {
            throw new RuntimeException('Documento inválido.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                dc.id,
                dc.nome_original,
                dc.caminho_armazenado,
                dc.mime_type,
                cp.pessoa_id,
                tc.slug AS condicao_slug,
                p.nome_completo
            FROM documentos_certificados dc
            INNER JOIN certificados_pessoa cp ON cp.id = dc.certificado_pessoa_id
            INNER JOIN tipos_certificados tc ON tc.id = cp.tipo_certificado_id
            INNER JOIN pessoas p ON p.id = cp.pessoa_id
            WHERE dc.id = :documento_id
            LIMIT 1
        ');
        $stmt->execute([':documento_id' => $documentId]);
        $document = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$document) {
            throw new RuntimeException('Documento não encontrado.');
        }

        return $document;
    }

    /**
     * Busca os dados de uma condicao declarada para validação administrativa.
     */
    public function getConditionValidationDetails(int $personId, string $conditionSlug): array
    {
        $conditionSlug = trim(strtolower($conditionSlug));
        $conditionMap = $this->certificateConditionMap();

        if ($personId <= 0 || !isset($conditionMap[$conditionSlug])) {
            throw new RuntimeException('Condição inválida para validação.');
        }

        $pdo = Database::connection();
        $stmtPerson = $pdo->prepare('
            SELECT
                p.id,
                p.nome_completo,
                p.cpf,
                p.data_nascimento,
                CASE WHEN EXISTS (SELECT 1 FROM vinculos_responsaveis vr_ativo WHERE vr_ativo.dependente_pessoa_id=p.id AND vr_ativo.data_fim IS NULL)
                    THEN (SELECT responsavel.telefone_whatsapp FROM vinculos_responsaveis vr INNER JOIN pessoas responsavel ON responsavel.id=vr.responsavel_pessoa_id WHERE vr.dependente_pessoa_id=p.id AND vr.data_fim IS NULL ORDER BY vr.id DESC LIMIT 1)
                    ELSE p.telefone_whatsapp END AS telefone_whatsapp,
                p.eh_pcd,
                p.eh_pvs,
                p.eh_plm,
                (
                    SELECT responsavel.nome_completo
                    FROM vinculos_responsaveis vr
                    INNER JOIN pessoas responsavel ON responsavel.id = vr.responsavel_pessoa_id
                    WHERE vr.dependente_pessoa_id = p.id AND vr.data_fim IS NULL
                    ORDER BY vr.id DESC
                    LIMIT 1
                ) AS nome_responsavel
            FROM pessoas p
            WHERE p.id = :id
            LIMIT 1
        ');
        $stmtPerson->execute([':id' => $personId]);
        $person = $stmtPerson->fetch(PDO::FETCH_ASSOC);

        if (!$person) {
            throw new RuntimeException('Pessoa não encontrada para validação.');
        }

        if ((int) ($person[$conditionMap[$conditionSlug]['field']] ?? 0) !== 1) {
            throw new RuntimeException('Essa condição não está declarada no cadastro desta pessoa.');
        }

        $certificate = $this->findLatestConditionCertificate($pdo, $personId, $conditionSlug);
        if ($certificate) $certificate = $this->withValidationAnalysis([$certificate], 'certificados_pessoa')[0];
        $person['numero_nis'] = $conditionSlug === 'pvs'
            ? (string) ($certificate['numero_nis'] ?? '')
            : '';
        if ($certificate) {
            $certificate['tipos_deficiencia_pcd_lista'] = $this->decodeDisabilityTypes((string) ($certificate['tipos_deficiencia_pcd'] ?? ''));
        }
        $documents = $certificate ? $this->loadCertificateDocuments($pdo, (int) $certificate['id']) : [];

        return [
            'person' => $person,
            'condition' => [
                'slug' => $conditionSlug,
                'label' => $conditionMap[$conditionSlug]['label'],
            ],
            'certificate' => $certificate,
            'documents' => $documents,
            'pending_reason' => $this->buildConditionValidationPendingReason($certificate, $documents),
            'disability_type_options' => $this->disabilityTypeOptions(),
        ];
    }

    /**
     * Atualiza o status administrativo do certificado de uma condicao.
     */
    public function updateConditionValidation(int $personId, string $conditionSlug, int $accountId, array $data): array
    {
        $details = $this->getConditionValidationDetails($personId, $conditionSlug);
        $certificate = $details['certificate'];
        $documents = $details['documents'];

        if ($certificate === null) {
            throw new RuntimeException('Não existe certificado enviado para essa condição ainda.');
        }

        if ($documents === []) {
            throw new RuntimeException('Não existem documentos em PDF enviados para essa condição.');
        }

        $status = trim((string) ($data['status'] ?? ''));
        $issueDate = trim((string) ($data['data_emissao'] ?? ''));
        $validityTerm = trim((string) ($data['prazo_validade_meses'] ?? ''));
        $validationNote = trim((string) ($data['observacao_validacao'] ?? ''));
        $validatedCidCode = strtoupper(trim((string) ($data['codigo_cid_validado'] ?? '')));
        $validatedDisease = trim((string) ($data['doenca_validada'] ?? ''));
        $allowedStatuses = ['pendente', 'reprovado', 'validado', 'validado_parcial'];

        if (!in_array($status, $allowedStatuses, true)) {
            throw new RuntimeException('Selecione um status válido para o certificado.');
        }

        $isValidated = in_array($status, ['validado', 'validado_parcial'], true);
        $validityTerms = ['6' => 6, '12' => 12, '18' => 18, '24' => 24, '36' => 36, 'indeterminado' => null];
        if ($isValidated && ($issueDate === '' || !$this->isValidDate($issueDate))) {
            throw new RuntimeException('Informe uma data de emissão válida para o documento.');
        }
        if ($isValidated && !array_key_exists($validityTerm, $validityTerms)) {
            throw new RuntimeException('Selecione um prazo de validade válido para o documento.');
        }

        $validityMonths = $isValidated ? $validityTerms[$validityTerm] : null;
        $validityDate = null;
        if ($isValidated && $validityMonths !== null) {
            $validityDate = (new \DateTimeImmutable($issueDate))->add(new \DateInterval('P' . $validityMonths . 'M'))->format('Y-m-d');
        }
        $issueDateForStorage = $isValidated ? $issueDate : (string) ($certificate['data_emissao'] ?? '');

        if (in_array($status, ['pendente', 'reprovado', 'validado_parcial'], true) && $validationNote === '') {
            throw new RuntimeException('Informe uma observação explicando a pendência, reprovação ou validação parcial.');
        }

        if (in_array($conditionSlug, ['pcd', 'plm'], true) && in_array($status, ['validado', 'validado_parcial'], true) && $validatedCidCode === '') {
            throw new RuntimeException('Informe o código CID validado para concluir a validação de ' . condition_public_label('pcd') . ' ou ' . condition_public_label('plm') . '.');
        }

        if (in_array($conditionSlug, ['pcd', 'plm'], true) && in_array($status, ['validado', 'validado_parcial'], true) && !$this->isValidCidCode($validatedCidCode)) {
            throw new RuntimeException('Informe o CID validado no formato A00.0.');
        }

        if (in_array($conditionSlug, ['pcd', 'plm'], true) && in_array($status, ['validado', 'validado_parcial'], true) && $validatedDisease === '') {
            throw new RuntimeException('Informe a doença validada para concluir a validação de ' . condition_public_label('pcd') . ' ou ' . condition_public_label('plm') . '.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            UPDATE certificados_pessoa
            SET status = :status,
                data_emissao = :data_emissao,
                prazo_validade_meses = :prazo_validade_meses,
                validade_certificado = :validade_certificado,
                codigo_cid_validado = :codigo_cid_validado,
                doenca_validada = :doenca_validada,
                observacao_validacao = :observacao_validacao,
                validado_por_conta_id = :validado_por_conta_id,
                validado_em = CASE
                    WHEN :validacao_pendente = 1 THEN NULL
                    ELSE NOW()
                END,
                updated_at = NOW()
            WHERE id = :id
        ');
        $stmt->execute([
            ':status' => $status,
            ':data_emissao' => $issueDateForStorage !== '' ? $issueDateForStorage : null,
            ':prazo_validade_meses' => $isValidated && $validityMonths !== null ? $validityMonths : null,
            ':validade_certificado' => $validityDate !== '' ? $validityDate : null,
            ':codigo_cid_validado' => $validatedCidCode !== '' ? $validatedCidCode : null,
            ':doenca_validada' => $validatedDisease !== '' ? $validatedDisease : null,
            ':observacao_validacao' => $validationNote !== '' ? $validationNote : null,
            ':validado_por_conta_id' => $status === 'pendente' ? null : $accountId,
            ':validacao_pendente' => $status === 'pendente' ? 1 : 0,
            ':id' => (int) $certificate['id'],
        ]);

        AuditLogService::record('certificado.validacao_admin_atualizada', 'certificados_pessoa', (int) $certificate['id'], [
            'pessoa_id' => $personId,
            'condicao' => $conditionSlug,
            'status' => $status,
            'data_emissao' => $issueDateForStorage !== '' ? $issueDateForStorage : null,
            'prazo_validade_meses' => $isValidated && $validityMonths !== null ? $validityMonths : ($isValidated ? 'indeterminado' : null),
            'validade_certificado' => $validityDate !== '' ? $validityDate : null,
            'codigo_cid_validado' => $validatedCidCode !== '' ? $validatedCidCode : null,
            'doenca_validada' => $validatedDisease !== '' ? $validatedDisease : null,
            'observacao_validacao' => $validationNote !== '' ? $validationNote : null,
        ]);

        return $this->getConditionValidationDetails($personId, $conditionSlug);
    }

    /**
     * Lista atestados de saude que precisam de validação administrativa.
     */
    public function listPeopleRequiringHealthCertificateValidation(): array
    {
        $pdo = Database::connection();
        $rows = $pdo->query('
            SELECT
                a.id,
                a.pessoa_id,
                a.tipo_atestado,
                a.nome_arquivo,
                a.caminho_arquivo,
                a.data_emissao,
                a.crm_medico,
                a.local_atendimento,
                a.status_validacao,
                a.validado_em,
                a.observacao_validacao,
                a.created_at,
                a.updated_at,
                COALESCE((
                    SELECT MAX(l.created_at)
                    FROM logs_auditoria l
                    WHERE l.tipo_entidade = "atestados_saude" AND l.entidade_id = a.id
                      AND l.tipo_evento = "atestado_saude.documento_atualizado"
                ), a.created_at) AS documento_enviado_em,
                COALESCE((
                    SELECT MAX(l.created_at)
                    FROM logs_auditoria l
                    WHERE l.tipo_entidade = "atestados_saude" AND l.entidade_id = a.id
                      AND l.tipo_evento IN ("atestado_saude.atualizado", "atestado_saude.documento_atualizado")
                ), a.created_at) AS solicitado_em,
                p.nome_completo,
                p.cpf,
                p.data_nascimento,
                CASE WHEN EXISTS (SELECT 1 FROM vinculos_responsaveis vr_ativo WHERE vr_ativo.dependente_pessoa_id=p.id AND vr_ativo.data_fim IS NULL)
                    THEN (SELECT responsavel.telefone_whatsapp FROM vinculos_responsaveis vr INNER JOIN pessoas responsavel ON responsavel.id=vr.responsavel_pessoa_id WHERE vr.dependente_pessoa_id=p.id AND vr.data_fim IS NULL ORDER BY vr.id DESC LIMIT 1)
                    ELSE p.telefone_whatsapp END AS telefone_whatsapp,
                (
                    SELECT responsavel.nome_completo
                    FROM vinculos_responsaveis vr
                    INNER JOIN pessoas responsavel ON responsavel.id = vr.responsavel_pessoa_id
                    WHERE vr.dependente_pessoa_id = p.id AND vr.data_fim IS NULL
                    ORDER BY vr.id DESC
                    LIMIT 1
                ) AS nome_responsavel
            FROM atestados_saude a
            INNER JOIN pessoas p ON p.id = a.pessoa_id
            WHERE a.status_validacao IN ("pendente", "reprovado")
            ORDER BY a.updated_at DESC, a.created_at DESC, a.id DESC
        ')->fetchAll(PDO::FETCH_ASSOC);

        $rows = $this->withValidationAnalysis($rows, 'atestados_saude');
        foreach ($rows as $index => $row) {
            $rows[$index]['tipo_label'] = self::HEALTH_CERTIFICATE_TYPES[(string) ($row['tipo_atestado'] ?? '')] ?? 'Atestado';
            $rows[$index]['pendencia_validacao'] = $this->buildHealthCertificateValidationPendingReason($row);
            $rows[$index]['local_atendimento_label'] = $this->formatHealthCertificateServiceLocationLabel((string) ($row['local_atendimento'] ?? ''));
        }

        return $rows;
    }

    /**
     * Busca os dados de um atestado de saude para validação administrativa.
     */
    public function getHealthCertificateValidationDetails(int $personId, string $certificateType): array
    {
        $certificateType = trim(strtolower($certificateType));

        if ($personId <= 0 || !isset(self::HEALTH_CERTIFICATE_TYPES[$certificateType])) {
            throw new RuntimeException('Atestado inválido para validação.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                a.*,
                p.nome_completo,
                p.cpf,
                p.data_nascimento,
                CASE WHEN EXISTS (SELECT 1 FROM vinculos_responsaveis vr_ativo WHERE vr_ativo.dependente_pessoa_id=p.id AND vr_ativo.data_fim IS NULL)
                    THEN (SELECT responsavel.telefone_whatsapp FROM vinculos_responsaveis vr INNER JOIN pessoas responsavel ON responsavel.id=vr.responsavel_pessoa_id WHERE vr.dependente_pessoa_id=p.id AND vr.data_fim IS NULL ORDER BY vr.id DESC LIMIT 1)
                    ELSE p.telefone_whatsapp END AS telefone_whatsapp,
                (
                    SELECT responsavel.nome_completo
                    FROM vinculos_responsaveis vr
                    INNER JOIN pessoas responsavel ON responsavel.id = vr.responsavel_pessoa_id
                    WHERE vr.dependente_pessoa_id = p.id AND vr.data_fim IS NULL
                    ORDER BY vr.id DESC
                    LIMIT 1
                ) AS nome_responsavel
            FROM atestados_saude a
            INNER JOIN pessoas p ON p.id = a.pessoa_id
            WHERE a.pessoa_id = :pessoa_id
              AND a.tipo_atestado = :tipo_atestado
            ORDER BY a.id DESC
            LIMIT 1
        ');
        $stmt->execute([
            ':pessoa_id' => $personId,
            ':tipo_atestado' => $certificateType,
        ]);
        $certificate = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$certificate) {
            throw new RuntimeException('Não existe atestado enviado para essa pessoa nesse tipo ainda.');
        }
        $certificate = $this->withValidationAnalysis([$certificate], 'atestados_saude')[0];

        return [
            'person' => [
                'id' => (int) ($certificate['pessoa_id'] ?? 0),
                'nome_completo' => (string) ($certificate['nome_completo'] ?? ''),
                'cpf' => (string) ($certificate['cpf'] ?? ''),
                'data_nascimento' => (string) ($certificate['data_nascimento'] ?? ''),
                'telefone_whatsapp' => (string) ($certificate['telefone_whatsapp'] ?? ''),
                'nome_responsavel' => (string) ($certificate['nome_responsavel'] ?? ''),
            ],
            'certificate_type' => [
                'slug' => $certificateType,
                'label' => self::HEALTH_CERTIFICATE_TYPES[$certificateType],
            ],
            'certificate' => $certificate,
            'pending_reason' => $this->buildHealthCertificateValidationPendingReason($certificate),
            'service_location_label' => $this->formatHealthCertificateServiceLocationLabel((string) ($certificate['local_atendimento'] ?? '')),
            'service_location_options' => self::HEALTH_CERTIFICATE_SERVICE_LOCATIONS,
            'validity_month_options' => [6, 12, 18, 24],
        ];
    }

    /**
     * Atualiza a validação administrativa de um atestado de saude.
     */
    public function updateHealthCertificateValidation(int $personId, string $certificateType, int $accountId, array $data): array
    {
        $details = $this->getHealthCertificateValidationDetails($personId, $certificateType);
        $certificate = $details['certificate'];
        $status = trim((string) ($data['status'] ?? ''));
        $validatedIssueDate = trim((string) ($data['data_emissao_validada'] ?? ''));
        $validityMonths = (int) ($data['validade_meses'] ?? 0);
        $validationNote = trim((string) ($data['observacao_validacao'] ?? ''));
        $allowedStatuses = ['pendente', 'reprovado', 'validado'];
        $allowedMonthOptions = [6, 12, 18, 24];

        if (!in_array($status, $allowedStatuses, true)) {
            throw new RuntimeException('Selecione um status válido para o atestado.');
        }

        if ($status === 'validado' && !$this->isValidDate($validatedIssueDate)) {
            throw new RuntimeException('Informe a data de emissão validada para concluir a validação do atestado.');
        }

        if ($status === 'validado' && !in_array($validityMonths, $allowedMonthOptions, true)) {
            throw new RuntimeException('Selecione um prazo de validade em meses válido para o atestado.');
        }

        if (in_array($status, ['pendente', 'reprovado'], true) && $validationNote === '') {
            throw new RuntimeException('Informe uma observação explicando a pendência ou reprovação do atestado.');
        }

        $validityDate = null;

        if ($status === 'validado') {
            $validatedDate = new DateTimeImmutable($validatedIssueDate);
            $validityDate = $validatedDate->modify('+' . $validityMonths . ' months')->format('Y-m-d');
        }

        $stmt = Database::connection()->prepare('
            UPDATE atestados_saude
            SET status_validacao = :status_validacao,
                data_emissao_validada = :data_emissao_validada,
                validade_meses = :validade_meses,
                validade_certificado = :validade_certificado,
                observacao_validacao = :observacao_validacao,
                validado_por_conta_id = :validado_por_conta_id,
                validado_em = CASE
                    WHEN :validacao_pendente = 1 THEN NULL
                    ELSE NOW()
                END,
                updated_at = NOW()
            WHERE id = :id
        ');
        $stmt->execute([
            ':status_validacao' => $status,
            ':data_emissao_validada' => $status === 'validado' ? $validatedIssueDate : null,
            ':validade_meses' => $status === 'validado' ? $validityMonths : null,
            ':validade_certificado' => $validityDate,
            ':observacao_validacao' => $validationNote !== '' ? $validationNote : null,
            ':validado_por_conta_id' => $status === 'pendente' ? null : $accountId,
            ':validacao_pendente' => $status === 'pendente' ? 1 : 0,
            ':id' => (int) ($certificate['id'] ?? 0),
        ]);

        if ($status === 'validado') {
            (new ExternalHealthCertificateService())->markAsReplaced(
                $personId,
                $certificateType,
                (int) ($certificate['id'] ?? 0),
                $accountId
            );
        }

        AuditLogService::record('atestado_saude.validacao_admin_atualizada', 'atestados_saude', (int) ($certificate['id'] ?? 0), [
            'pessoa_id' => $personId,
            'tipo_atestado' => $certificateType,
            'status_validacao' => $status,
            'data_emissao_validada' => $status === 'validado' ? $validatedIssueDate : null,
            'validade_meses' => $status === 'validado' ? $validityMonths : null,
            'validade_certificado' => $validityDate,
            'observacao_validacao' => $validationNote !== '' ? $validationNote : null,
        ]);

        return $this->getHealthCertificateValidationDetails($personId, $certificateType);
    }

    /**
     * Atualiza os dados de pessoa e, quando houver conta, os dados basicos do usuário.
     */
    public function updatePersonAndUser(int $personId, array $data, ?callable $beforeCommit = null): array
    {
        $person = $this->getPersonDetails($personId);
        $reason = trim((string) ($data['reason'] ?? ''));
        $cpf = normalize_cpf((string) ($data['cpf'] ?? ''));
        $fullName = normalize_nome_completo((string) ($data['full_name'] ?? ''));
        $sexo = trim((string) ($data['sexo'] ?? ''));
        $birthDate = trim((string) ($data['birth_date'] ?? ''));
        $phoneWhatsapp = trim((string) ($data['phone_whatsapp'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $storedSusCard = (string) ($person['numero_cartao_sus'] ?? '');
        $submittedSusCard = (string) ($data['numero_cartao_sus'] ?? $storedSusCard);
        $numeroCartaoSus = $this->normalizeNumeroCartaoSus($submittedSusCard);
        $susCardUnchanged = $submittedSusCard === $storedSusCard
            || (!preg_match('/[^0-9.\s-]/u', $submittedSusCard)
                && $numeroCartaoSus === $this->normalizeNumeroCartaoSus($storedSusCard));
        $zipCode = normalize_cep((string) ($data['zip_code'] ?? ''));
        $street = trim((string) ($data['street'] ?? ''));
        $addressNumber = trim((string) ($data['address_number'] ?? ''));
        $addressComplement = trim((string) ($data['address_complement'] ?? ''));
        $neighborhood = trim((string) ($data['neighborhood'] ?? ''));
        $city = trim((string) ($data['city'] ?? ''));
        $state = strtoupper(trim((string) ($data['state'] ?? '')));
        $emergencyContactName = trim((string) ($data['emergency_contact_name'] ?? ''));
        $emergencyContactPhone = trim((string) ($data['emergency_contact_phone'] ?? ''));
        $parent1Name = trim((string) ($data['responsavel1_nome'] ?? ''));
        $parent1Cpf = normalize_cpf((string) ($data['responsavel1_cpf'] ?? ''));
        $parent2Name = trim((string) ($data['responsavel2_nome'] ?? ''));
        $parent2Cpf = normalize_cpf((string) ($data['responsavel2_cpf'] ?? ''));
        $isPcd = (int) ($data['eh_pcd'] ?? 0) === 1 ? 1 : 0;
        $isPvs = (int) ($data['eh_pvs'] ?? 0) === 1 ? 1 : 0;
        $isPlm = (int) ($data['eh_plm'] ?? 0) === 1 ? 1 : 0;
        $cadastroCompleto = (int) ($data['cadastro_completo'] ?? 0) === 1 ? 1 : 0;
        $contaAtiva = (int) ($data['conta_ativa'] ?? 0) === 1 ? 1 : 0;

        if ($reason === '') {
            throw new RuntimeException('Informe o motivo da alteração para registrar a auditoria.');
        }

        if (!validar_nome_cadastro($fullName)) {
            throw new RuntimeException('Informe um nome completo usando apenas letras, espaços, hífen ou apóstrofo.');
        }

        if (!validar_nome_pessoa($emergencyContactName, true)) {
            throw new RuntimeException('Use apenas letras, espaços, hífen ou apóstrofo no nome do contato de emergência.');
        }

        if (!validar_nome_pessoa($parent1Name, true)) {
            throw new RuntimeException('Use apenas letras, espaços, hífen ou apóstrofo no nome do responsável 1.');
        }

        if (!validar_nome_pessoa($parent2Name)) {
            throw new RuntimeException('Use apenas letras, espaços, hífen ou apóstrofo no nome do responsável 2.');
        }

        if (!validar_cpf($cpf)) {
            throw new RuntimeException('Informe um CPF válido para a pessoa.');
        }

        if (!in_array($sexo, ['masculino', 'feminino', 'Sexo não declarado'], true)) {
            throw new RuntimeException('Selecione obrigatoriamente o sexo da pessoa.');
        }

        if (calculate_age($birthDate) === null) {
            throw new RuntimeException('Informe uma data de nascimento válida.');
        }

        if ($susCardUnchanged) {
            $numeroCartaoSus = $storedSusCard;
        } else {
            SusCardService::assertOptional($submittedSusCard);
        }

        if ($zipCode !== '' && strlen($zipCode) !== 8) {
            throw new RuntimeException('Informe um CEP válido com 8 dígitos.');
        }

        if ($state !== '' && strlen($state) !== 2) {
            throw new RuntimeException('Informe a UF com 2 caracteres.');
        }

        $responsavel1Valido = $parent1Name !== '' && validar_cpf($parent1Cpf);
        $responsavel2Valido = $parent2Name !== '' && validar_cpf($parent2Cpf);

        if (!$responsavel1Valido && !$responsavel2Valido) {
            throw new RuntimeException('Informe pelo menos um responsável com nome e CPF válidos.');
        }

        if ($parent1Name !== '' && !validar_cpf($parent1Cpf)) {
            throw new RuntimeException('Informe um CPF válido para o responsável 1.');
        }

        if ($parent2Name !== '' && !validar_cpf($parent2Cpf)) {
            throw new RuntimeException('Informe um CPF válido para o responsável 2.');
        }

        $pdo = Database::connection();
        $stmtCpfCheck = $pdo->prepare('
            SELECT id
            FROM pessoas
            WHERE cpf = :cpf AND id <> :id
            LIMIT 1
        ');
        $stmtCpfCheck->execute([
            ':cpf' => $cpf,
            ':id' => $personId,
        ]);

        if ($stmtCpfCheck->fetchColumn()) {
            throw new RuntimeException('Já existe outra pessoa cadastrada com este CPF.');
        }

        $before = [
            'cpf' => $person['cpf'],
            'nome_completo' => $person['nome_completo'],
            'sexo' => $person['sexo'],
            'data_nascimento' => $person['data_nascimento'],
            'telefone_whatsapp' => $person['telefone_whatsapp'],
            'email' => $person['email'],
            'numero_cartao_sus' => $person['numero_cartao_sus'],
            'cep' => $person['cep'],
            'logradouro' => $person['logradouro'],
            'numero_endereco' => $person['numero_endereco'],
            'complemento' => $person['complemento'],
            'bairro' => $person['bairro'],
            'cidade' => $person['cidade'],
            'uf' => $person['uf'],
            'contato_emergencia_nome' => $person['contato_emergencia_nome'],
            'contato_emergencia_telefone' => $person['contato_emergencia_telefone'],
            'responsavel1_nome' => $person['responsavel1_nome'],
            'responsavel1_cpf' => $person['responsavel1_cpf'],
            'responsavel2_nome' => $person['responsavel2_nome'],
            'responsavel2_cpf' => $person['responsavel2_cpf'],
            'eh_pcd' => (int) ($person['eh_pcd'] ?? 0),
            'eh_pvs' => (int) ($person['eh_pvs'] ?? 0),
            'eh_plm' => (int) ($person['eh_plm'] ?? 0),
            'cadastro_completo' => (int) $person['cadastro_completo'],
            'conta_ativa' => isset($person['conta_ativa']) ? (int) $person['conta_ativa'] : null,
        ];

        $pdo->beginTransaction();

        try {
            $baseParams = [
                ':nome_completo' => $fullName,
                ':sexo' => $sexo,
                ':data_nascimento' => $birthDate,
                ':telefone_whatsapp' => $phoneWhatsapp,
                ':email' => $email,
                ':numero_cartao_sus' => $numeroCartaoSus ?: null,
                ':cep' => $zipCode ?: null,
                ':logradouro' => $street,
                ':numero_endereco' => $addressNumber,
                ':complemento' => $addressComplement ?: null,
                ':bairro' => $neighborhood,
                ':cidade' => $city,
                ':uf' => $state,
                ':contato_emergencia_nome' => $emergencyContactName,
                ':contato_emergencia_telefone' => $emergencyContactPhone,
                ':responsavel1_nome' => $parent1Name ?: null,
                ':responsavel1_cpf' => $parent1Cpf ?: null,
                ':responsavel2_nome' => $parent2Name ?: null,
                ':responsavel2_cpf' => $parent2Cpf ?: null,
                ':eh_pcd' => $isPcd,
                ':eh_pvs' => $isPvs,
                ':eh_plm' => $isPlm,
                ':cadastro_completo' => $cadastroCompleto,
                ':id' => $personId,
            ];

            if (!empty($person['conta_id']) && $cpf !== (string) $person['cpf']) {
                $stmt = $pdo->prepare('
                    UPDATE pessoas p
                    INNER JOIN contas c ON c.cpf = p.cpf
                    SET p.cpf = :pessoa_cpf,
                        c.cpf = :conta_cpf,
                        p.nome_completo = :nome_completo,
                        p.sexo = :sexo,
                        p.data_nascimento = :data_nascimento,
                        p.telefone_whatsapp = :telefone_whatsapp,
                        p.email = :email,
                        p.numero_cartao_sus = :numero_cartao_sus,
                        p.cep = :cep,
                        p.logradouro = :logradouro,
                        p.numero_endereco = :numero_endereco,
                        p.complemento = :complemento,
                        p.bairro = :bairro,
                        p.cidade = :cidade,
                        p.uf = :uf,
                        p.contato_emergencia_nome = :contato_emergencia_nome,
                        p.contato_emergencia_telefone = :contato_emergencia_telefone,
                        p.responsavel1_nome = :responsavel1_nome,
                        p.responsavel1_cpf = :responsavel1_cpf,
                        p.responsavel2_nome = :responsavel2_nome,
                        p.responsavel2_cpf = :responsavel2_cpf,
                        p.eh_pcd = :eh_pcd,
                        p.eh_pvs = :eh_pvs,
                        p.eh_plm = :eh_plm,
                        p.cadastro_completo = :cadastro_completo,
                        p.updated_at = NOW()
                    WHERE p.id = :id
                ');
                $stmt->execute(array_merge($baseParams, [
                    ':pessoa_cpf' => $cpf,
                    ':conta_cpf' => $cpf,
                ]));
            } else {
                $stmt = $pdo->prepare('
                    UPDATE pessoas
                    SET cpf = :cpf,
                        nome_completo = :nome_completo,
                        sexo = :sexo,
                        data_nascimento = :data_nascimento,
                        telefone_whatsapp = :telefone_whatsapp,
                        email = :email,
                        numero_cartao_sus = :numero_cartao_sus,
                        cep = :cep,
                        logradouro = :logradouro,
                        numero_endereco = :numero_endereco,
                        complemento = :complemento,
                        bairro = :bairro,
                        cidade = :cidade,
                        uf = :uf,
                        contato_emergencia_nome = :contato_emergencia_nome,
                        contato_emergencia_telefone = :contato_emergencia_telefone,
                        responsavel1_nome = :responsavel1_nome,
                        responsavel1_cpf = :responsavel1_cpf,
                        responsavel2_nome = :responsavel2_nome,
                        responsavel2_cpf = :responsavel2_cpf,
                        eh_pcd = :eh_pcd,
                        eh_pvs = :eh_pvs,
                        eh_plm = :eh_plm,
                        cadastro_completo = :cadastro_completo,
                        updated_at = NOW()
                    WHERE id = :id
                ');
                $stmt->execute(array_merge($baseParams, [
                    ':cpf' => $cpf,
                ]));
            }

            if (!empty($person['conta_id'])) {
                $stmtConta = $pdo->prepare('
                    UPDATE contas
                    SET ativo = :ativo
                    WHERE id = :id
                ');
                $stmtConta->execute([
                    ':ativo' => $contaAtiva,
                    ':id' => (int) $person['conta_id'],
                ]);
            }

            if ($beforeCommit !== null) {
                $beforeCommit($this->getPersonDetails($personId));
            }
            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();

            $message = $e->getMessage();

            if (str_contains($message, 'fk_contas_pessoa_cpf') && str_contains($message, 'Integrity constraint violation')) {
                throw new RuntimeException('Não foi possível alterar o CPF porque o banco ainda está com a chave estrangeira antiga entre contas e pessoas. Execute a migração database/migracao_ajustar_fk_contas_cpf_on_update_cascade.sql e tente novamente.');
            }

            throw $e;
        }

        $updated = $this->getPersonDetails($personId);

        AuditLogService::record('admin.pessoa_usuario_alterados', 'pessoas', $personId, [
            'motivo' => $reason,
            'cpf' => $updated['cpf'],
            'conta_id' => !empty($updated['conta_id']) ? (int) $updated['conta_id'] : null,
            'antes' => $before,
            'depois' => [
                'cpf' => $updated['cpf'],
                'nome_completo' => $updated['nome_completo'],
                'sexo' => $updated['sexo'],
                'data_nascimento' => $updated['data_nascimento'],
                'telefone_whatsapp' => $updated['telefone_whatsapp'],
                'email' => $updated['email'],
                'numero_cartao_sus' => $updated['numero_cartao_sus'],
                'cep' => $updated['cep'],
                'logradouro' => $updated['logradouro'],
                'numero_endereco' => $updated['numero_endereco'],
                'complemento' => $updated['complemento'],
                'bairro' => $updated['bairro'],
                'cidade' => $updated['cidade'],
                'uf' => $updated['uf'],
                'contato_emergencia_nome' => $updated['contato_emergencia_nome'],
                'contato_emergencia_telefone' => $updated['contato_emergencia_telefone'],
                'responsavel1_nome' => $updated['responsavel1_nome'],
                'responsavel1_cpf' => $updated['responsavel1_cpf'],
                'responsavel2_nome' => $updated['responsavel2_nome'],
                'responsavel2_cpf' => $updated['responsavel2_cpf'],
                'eh_pcd' => (int) ($updated['eh_pcd'] ?? 0),
                'eh_pvs' => (int) ($updated['eh_pvs'] ?? 0),
                'eh_plm' => (int) ($updated['eh_plm'] ?? 0),
                'cadastro_completo' => (int) $updated['cadastro_completo'],
                'conta_ativa' => isset($updated['conta_ativa']) ? (int) $updated['conta_ativa'] : null,
            ],
        ]);

        return $updated;
    }

    /**
     * Lista espacos de treino para formularios administrativos.
     */
    public function listTrainingSpacesForManagement(string $search = '', ?int $limit = null): array
    {
        SpaceSuspensionService::expireElapsed();
        $pdo = Database::connection();
        $search = trim($search);
        $sql = '
            SELECT
                et.id,
                et.nome,
                et.tipo_espaco,
                et.capacidade_base,
                et.acessibilidade_deficiencias_indisponiveis,
                et.acessibilidade_barreiras,
                et.supervisor_espaco,
                et.ativo,
                lt.id AS local_treino_id,
                lt.apelido_local AS local_apelido,
                (
                    SELECT COUNT(*)
                    FROM suspensoes_espaco_treino s
                    WHERE s.espaco_treino_id = et.id
                      AND s.ativo = 1
                ) AS total_suspensoes_ativas,
                (
                    SELECT COUNT(*)
                    FROM suspensoes_espaco_treino s
                    WHERE s.espaco_treino_id = et.id
                ) AS total_suspensoes,
                CASE
                    WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                        THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local
                END AS local_nome,
                supervisor_pessoa.nome_completo AS supervisor_espaco_nome
            FROM espacos_treino et
            INNER JOIN locais_treino lt ON lt.id = et.local_treino_id
            LEFT JOIN contas supervisor_conta ON supervisor_conta.id = et.supervisor_espaco
            LEFT JOIN pessoas supervisor_pessoa ON supervisor_pessoa.cpf = supervisor_conta.cpf
        ';
        $params = [];

        if ($search !== '') {
            $sql .= '
                WHERE et.nome LIKE :search_space
                   OR et.tipo_espaco LIKE :search_type
                   OR lt.nome_local LIKE :search_location
                   OR lt.apelido_local LIKE :search_nickname
                   OR supervisor_pessoa.nome_completo LIKE :search_supervisor
            ';
            $searchLike = '%' . $search . '%';
            $params = [
                ':search_space' => $searchLike,
                ':search_type' => $searchLike,
                ':search_location' => $searchLike,
                ':search_nickname' => $searchLike,
                ':search_supervisor' => $searchLike,
            ];
        }

        $sql .= ' ORDER BY lt.nome_local, et.nome';

        if ($limit !== null) {
            $limit = max(1, min(self::MAX_TRAINING_SPACE_LIMIT, $limit));
            $sql .= ' LIMIT ' . $limit;
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        $spaces = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $accessibility = new SpaceAccessibilityService();
        foreach ($spaces as &$space) {
            $space['acessibilidade_deficiencias_indisponiveis_lista'] = $accessibility->decode(
                (string) ($space['acessibilidade_deficiencias_indisponiveis'] ?? '')
            );
            $space['acessibilidade_deficiencias_indisponiveis_rotulos'] = $accessibility->labels(
                $space['acessibilidade_deficiencias_indisponiveis_lista']
            );
            $space['acessibilidade_barreiras_lista'] = $accessibility->normalizeBarriers(
                (string) ($space['acessibilidade_barreiras'] ?? ''),
                $space['acessibilidade_deficiencias_indisponiveis_lista']
            );
            $space['acessibilidade_barreiras_rotulos'] = $accessibility->barrierLabels(
                $space['acessibilidade_barreiras_lista']
            );
        }
        unset($space);

        return $spaces;
    }

    public function listEligibleSpaceSupervisors(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('
            SELECT DISTINCT c.id AS conta_id, p.nome_completo
            FROM contas c
            INNER JOIN pessoas p ON p.cpf = c.cpf
            INNER JOIN conta_papeis cp ON cp.conta_id = c.id
            INNER JOIN papeis pa ON pa.id = cp.papel_id
            WHERE c.ativo = 1
              AND pa.slug = "supervisor"
            ORDER BY p.nome_completo
        ');

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function listTrainingLocationsForSpaceForm(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query("
            SELECT id, nome_local, apelido_local
            FROM locais_treino
            WHERE ativo = 1
            ORDER BY COALESCE(NULLIF(TRIM(apelido_local), ''), nome_local), nome_local, id
        ");

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createTrainingSpace(array $data): int
    {
        $payload = $this->validateTrainingSpacePayload($data);
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            INSERT INTO espacos_treino (local_treino_id, supervisor_espaco, nome, tipo_espaco, capacidade_base, acessibilidade_deficiencias_indisponiveis, acessibilidade_barreiras, ativo)
            VALUES (:local_treino_id, :supervisor_espaco, :nome, :tipo_espaco, :capacidade_base, :acessibilidade_deficiencias_indisponiveis, :acessibilidade_barreiras, :ativo)
        ');
        $stmt->execute($payload);

        $spaceId = (int) $pdo->lastInsertId();
        AuditLogService::record('admin.espaco_treino_criado', 'espacos_treino', $spaceId, ['depois' => $data]);
        return $spaceId;
    }

    public function updateTrainingSpace(array $data): void
    {
        $spaceId = (int) ($data['espaco_treino_id'] ?? 0);

        if ($spaceId <= 0) {
            throw new RuntimeException('Espaço de treino inválido.');
        }

        $payload = $this->validateTrainingSpacePayload($data);
        $beforeStmt = Database::connection()->prepare('SELECT * FROM espacos_treino WHERE id = :id LIMIT 1');
        $beforeStmt->execute([':id' => $spaceId]);
        $before = $beforeStmt->fetch(PDO::FETCH_ASSOC);
        $payload[':id'] = $spaceId;
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            UPDATE espacos_treino
            SET local_treino_id = :local_treino_id,
                supervisor_espaco = :supervisor_espaco,
                nome = :nome,
                tipo_espaco = :tipo_espaco,
                capacidade_base = :capacidade_base,
                acessibilidade_deficiencias_indisponiveis = :acessibilidade_deficiencias_indisponiveis,
                acessibilidade_barreiras = :acessibilidade_barreiras,
                ativo = :ativo
            WHERE id = :id
        ');
        $stmt->execute($payload);

        if ($stmt->rowCount() === 0) {
            $check = $pdo->prepare('SELECT 1 FROM espacos_treino WHERE id = :id');
            $check->execute([':id' => $spaceId]);
            if (!$check->fetchColumn()) {
                throw new RuntimeException('Espaço de treino não encontrado.');
            }
        }
        AuditLogService::record('admin.espaco_treino_atualizado', 'espacos_treino', $spaceId, ['antes' => $before, 'depois' => $data]);
    }

    /**
     * Retorna um atestado de saúde para visualização por usuário autorizado.
     */
    public function getHealthCertificateDocumentForAdmin(int $certificateId): array
    {
        if ($certificateId <= 0) {
            throw new RuntimeException('Atestado inválido.');
        }

        $stmt = Database::connection()->prepare('SELECT id, pessoa_id, tipo_atestado, nome_arquivo, caminho_arquivo FROM atestados_saude WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $certificateId]);
        $document = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$document) {
            throw new RuntimeException('Atestado não encontrado.');
        }

        return $document;
    }

    private function validateTrainingSpacePayload(array $data): array
    {
        $locationId = (int) ($data['local_treino_id'] ?? 0);
        $supervisorId = (int) ($data['supervisor_espaco'] ?? 0);
        $name = trim((string) ($data['nome'] ?? ''));
        $type = trim((string) ($data['tipo_espaco'] ?? ''));
        $capacity = max(0, (int) ($data['capacidade_base'] ?? 0));
        $accessibilityService = new SpaceAccessibilityService();
        $selectedAccessibility = $accessibilityService->normalize($data['acessibilidade_deficiencias_indisponiveis'] ?? []);
        $unavailableAccessibility = $accessibilityService->encode($selectedAccessibility);
        $accessibilityBarriers = $accessibilityService->normalizeBarriers($data['acessibilidade_barreiras'] ?? [], $selectedAccessibility);
        foreach ($selectedAccessibility as $disability) {
            if (empty($accessibilityBarriers[$disability])) {
                $label = $accessibilityService->options()[$disability] ?? $disability;
                throw new RuntimeException('Informe pelo menos uma barreira de acessibilidade para a deficiência ' . $label . '.');
            }
        }
        $active = isset($data['ativo']) && (string) $data['ativo'] === '0' ? 0 : 1;
        $pdo = Database::connection();

        if ($locationId <= 0 || $name === '' || $type === '') {
            throw new RuntimeException('Informe o local, o nome e o tipo do espaço.');
        }

        $hasPool = $this->isPoolSpaceDescription($name, $type);
        if (!$hasPool && in_array('piscina_sem_equipamento_transferencia', $accessibilityBarriers['fisica'] ?? [], true)) {
            throw new RuntimeException('A barreira de entrada e saída da água só pode ser usada quando o nome ou o tipo do espaço indicar uma piscina.');
        }

        $locationCheck = $pdo->prepare('SELECT 1 FROM locais_treino WHERE id = :id');
        $locationCheck->execute([':id' => $locationId]);
        if (!$locationCheck->fetchColumn()) {
            throw new RuntimeException('Local de treino não encontrado.');
        }

        if ($supervisorId > 0) {
            $supervisorCheck = $pdo->prepare('
                SELECT 1
                FROM contas c
                INNER JOIN conta_papeis cp ON cp.conta_id = c.id
                INNER JOIN papeis p ON p.id = cp.papel_id
                WHERE c.id = :id AND c.ativo = 1 AND p.slug = "supervisor"
                LIMIT 1
            ');
            $supervisorCheck->execute([':id' => $supervisorId]);
            if (!$supervisorCheck->fetchColumn()) {
                throw new RuntimeException('Selecione um usuário ativo com o papel de Supervisor.');
            }
        }

        return [
            ':local_treino_id' => $locationId,
            ':supervisor_espaco' => $supervisorId > 0 ? $supervisorId : null,
            ':nome' => $name,
            ':tipo_espaco' => $type,
            ':capacidade_base' => $capacity,
            ':acessibilidade_deficiencias_indisponiveis' => $unavailableAccessibility,
            ':acessibilidade_barreiras' => $accessibilityService->encodeBarriers($accessibilityBarriers, $selectedAccessibility),
            ':ativo' => $active,
        ];
    }

    private function isPoolSpaceDescription(string $name, string $type): bool
    {
        $description = mb_strtolower(trim($name . ' ' . $type), 'UTF-8');
        $transliterated = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $description);
        $normalized = strtolower($transliterated !== false ? $transliterated : $description);
        $normalized = trim((string) preg_replace('/[^a-z0-9]+/', ' ', $normalized));

        if (str_contains($normalized, 'piscin')
            || preg_match('/tanque.*natacao/', $normalized) === 1
            || preg_match('/(complexo|centro|area).*aquatic/', $normalized) === 1
            || str_contains($normalized, 'natatorio')) {
            return true;
        }

        foreach (preg_split('/\s+/', $normalized) ?: [] as $word) {
            if (strlen($word) >= 5 && levenshtein($word, 'piscina') <= 2) {
                return true;
            }
        }

        return false;
    }

    /**
     * Lista os locais de treino cadastrados.
     */
    public function listTrainingLocationsForManagement(
        string $search = '',
        int $limit = self::DEFAULT_TRAINING_LOCATION_LIMIT
    ): array
    {
        $pdo = Database::connection();
        $search = trim($search);
        $limit = max(1, min(self::MAX_TRAINING_LOCATION_LIMIT, $limit));
        $sql = '
            SELECT
                lt.id,
                lt.nome_local,
                lt.apelido_local,
                lt.admin_local,
                lt.coord_local,
                lt.slug,
                lt.cep,
                lt.logradouro,
                lt.numero_endereco,
                lt.complemento,
                lt.bairro,
                lt.cidade,
                lt.uf,
                lt.ativo,
                admin_pessoa.nome_completo AS admin_local_nome,
                coord_pessoa.nome_completo AS coord_local_nome
            FROM locais_treino lt
            LEFT JOIN contas admin_conta ON admin_conta.id = lt.admin_local
            LEFT JOIN pessoas admin_pessoa ON admin_pessoa.cpf = admin_conta.cpf
            LEFT JOIN contas coord_conta ON coord_conta.id = lt.coord_local
            LEFT JOIN pessoas coord_pessoa ON coord_pessoa.cpf = coord_conta.cpf
        ';
        $params = [];

        if ($search !== '') {
            $sql .= '
                WHERE lt.nome_local LIKE :search_name
                   OR lt.apelido_local LIKE :search_nickname
                   OR lt.cep LIKE :search_zip_code
                   OR lt.logradouro LIKE :search_street
                   OR lt.numero_endereco LIKE :search_number
                   OR lt.bairro LIKE :search_district
                   OR lt.cidade LIKE :search_city
                   OR lt.uf LIKE :search_state
                   OR admin_pessoa.nome_completo LIKE :search_admin
                   OR coord_pessoa.nome_completo LIKE :search_coordinator
            ';
            $searchLike = '%' . $search . '%';
            $params = [
                ':search_name' => $searchLike,
                ':search_nickname' => $searchLike,
                ':search_zip_code' => $searchLike,
                ':search_street' => $searchLike,
                ':search_number' => $searchLike,
                ':search_district' => $searchLike,
                ':search_city' => $searchLike,
                ':search_state' => $searchLike,
                ':search_admin' => $searchLike,
                ':search_coordinator' => $searchLike,
            ];
        }

        $sql .= ' ORDER BY lt.nome_local LIMIT ' . $limit;
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cadastra um local de treino com endereço estruturado.
     */
    public function createTrainingLocation(array $data): int
    {
        $name = trim((string) ($data['nome_local'] ?? ''));
        $nickname = trim((string) ($data['apelido_local'] ?? ''));
        $localAdminId = (int) ($data['admin_local'] ?? 0);
        $localCoordinatorId = (int) ($data['coord_local'] ?? 0);
        $zipCode = normalize_cep((string) ($data['cep'] ?? ''));
        $street = trim((string) ($data['logradouro'] ?? ''));
        $number = trim((string) ($data['numero_endereco'] ?? ''));
        $complement = trim((string) ($data['complemento'] ?? ''));
        $district = trim((string) ($data['bairro'] ?? ''));
        $city = trim((string) ($data['cidade'] ?? ''));
        $state = strtoupper(trim((string) ($data['uf'] ?? '')));
        $active = isset($data['ativo']) && (string) $data['ativo'] === '0' ? 0 : 1;

        if ($name === '') {
            throw new RuntimeException('Informe o nome completo do local de treino.');
        }

        if ($nickname === '') {
            throw new RuntimeException('Informe o apelido do local de treino.');
        }

        if (strlen($zipCode) !== 8) {
            throw new RuntimeException('Informe um CEP válido com 8 dígitos.');
        }

        if ($street === '' || $district === '' || $city === '' || strlen($state) !== 2) {
            throw new RuntimeException('Selecione um endereço válido na lista de resultados do CEP.');
        }

        if ($number === '') {
            throw new RuntimeException('Informe o número do endereço do local de treino.');
        }

        $pdo = Database::connection();
        $this->assertEligibleLocationManager($pdo, $localAdminId, 'administrador do local');
        $this->assertEligibleLocationManager($pdo, $localCoordinatorId, 'coordenador do local');
        $slugBase = slugify($name);
        $slug = $slugBase !== '' ? $slugBase : 'local-treino';
        $suffix = 2;
        $check = $pdo->prepare('SELECT COUNT(*) FROM locais_treino WHERE slug = :slug');

        while (true) {
            $check->execute([':slug' => $slug]);

            if ((int) $check->fetchColumn() === 0) {
                break;
            }

            $slug = $slugBase . '-' . $suffix;
            $suffix++;
        }

        $stmt = $pdo->prepare('
            INSERT INTO locais_treino (
                nome_local, apelido_local, admin_local, coord_local, slug, cep, logradouro, numero_endereco, complemento, bairro, cidade, uf, ativo
            ) VALUES (
                :nome_local, :apelido_local, :admin_local, :coord_local, :slug, :cep, :logradouro, :numero_endereco, :complemento, :bairro, :cidade, :uf, :ativo
            )
        ');
        $stmt->execute([
            ':nome_local' => $name,
            ':apelido_local' => $nickname,
            ':admin_local' => $localAdminId > 0 ? $localAdminId : null,
            ':coord_local' => $localCoordinatorId > 0 ? $localCoordinatorId : null,
            ':slug' => $slug,
            ':cep' => $zipCode,
            ':logradouro' => $street,
            ':numero_endereco' => $number,
            ':complemento' => $complement !== '' ? $complement : null,
            ':bairro' => $district,
            ':cidade' => $city,
            ':uf' => $state,
            ':ativo' => $active,
        ]);

        $locationId = (int) $pdo->lastInsertId();
        AuditLogService::record('admin.local_treino_criado', 'locais_treino', $locationId, ['depois' => $data]);
        return $locationId;
    }

    /**
     * Atualiza os dados de um local de treino existente.
     */
    public function deleteTrainingLocation(int $accountId, int $locationId): void
    {
        $this->deleteTrainingRecord('local', $accountId, $locationId);
    }

    public function deleteTrainingSpace(int $accountId, int $spaceId): void
    {
        $this->deleteTrainingRecord('espaco', $accountId, $spaceId);
    }

    private function deleteTrainingRecord(string $kind, int $accountId, int $id): void
    {
        $location = $kind === 'local';
        $label = $location ? 'Local' : 'Espaço';
        $table = $location ? 'locais_treino' : 'espacos_treino';
        if ($id <= 0) throw new RuntimeException($label . ' de treino inválido para exclusão.');
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $find = $pdo->prepare("SELECT * FROM {$table} WHERE id = :id");
            $find->execute([':id' => $id]);
            $before = $find->fetch(PDO::FETCH_ASSOC);
            if (!$before) throw new RuntimeException($label . ' de treino não encontrado.');
            try {
                $delete = $pdo->prepare("DELETE FROM {$table} WHERE id = :id");
                $delete->execute([':id' => $id]);
            } catch (\PDOException $error) {
                if ($error->getCode() === '23000' || str_contains($error->getMessage(), 'FOREIGN KEY constraint failed')) {
                    throw new RuntimeException('Este ' . ($location ? 'local' : 'espaço') . ' não pode ser excluído porque possui vínculos com outros cadastros, como ' . ($location ? 'espaços, turmas, agendas ou pop-ups' : 'turmas, agendas ou suspensões') . '. Inative-o em Editar para preservar o histórico.', 0, $error);
                }
                throw $error;
            }
            if ($delete->rowCount() !== 1) throw new RuntimeException($label . ' de treino não encontrado.');
            AuditLogService::record($location ? 'admin.local_treino_excluido' : 'admin.espaco_treino_excluido', $table, $id, ['antes' => $before, 'conta_id' => $accountId]);
            $pdo->commit();
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    public function updateTrainingLocation(array $data): void
    {
        $locationId = (int) ($data['local_treino_id'] ?? 0);
        $name = trim((string) ($data['nome_local'] ?? ''));
        $nickname = trim((string) ($data['apelido_local'] ?? ''));
        $localAdminId = (int) ($data['admin_local'] ?? 0);
        $localCoordinatorId = (int) ($data['coord_local'] ?? 0);
        $zipCode = normalize_cep((string) ($data['cep'] ?? ''));
        $street = trim((string) ($data['logradouro'] ?? ''));
        $number = trim((string) ($data['numero_endereco'] ?? ''));
        $complement = trim((string) ($data['complemento'] ?? ''));
        $district = trim((string) ($data['bairro'] ?? ''));
        $city = trim((string) ($data['cidade'] ?? ''));
        $state = strtoupper(trim((string) ($data['uf'] ?? '')));
        $active = isset($data['ativo']) && (string) $data['ativo'] === '0' ? 0 : 1;

        if ($locationId <= 0) {
            throw new RuntimeException('Local de treino inválido para edição.');
        }

        if ($name === '') {
            throw new RuntimeException('Informe o nome completo do local de treino.');
        }

        if ($nickname === '') {
            throw new RuntimeException('Informe o apelido do local de treino.');
        }

        if (strlen($zipCode) !== 8) {
            throw new RuntimeException('Informe um CEP válido com 8 dígitos.');
        }

        if ($street === '' || $district === '' || $city === '' || strlen($state) !== 2) {
            throw new RuntimeException('Selecione um endereço válido na lista de resultados do CEP.');
        }

        if ($number === '') {
            throw new RuntimeException('Informe o número do endereço do local de treino.');
        }

        $pdo = Database::connection();
        $this->assertEligibleLocationManager($pdo, $localAdminId, 'administrador do local');
        $this->assertEligibleLocationManager($pdo, $localCoordinatorId, 'coordenador do local');
        $check = $pdo->prepare('SELECT * FROM locais_treino WHERE id = :id LIMIT 1');
        $check->execute([':id' => $locationId]);
        $before = $check->fetch(PDO::FETCH_ASSOC);

        if (!$before) {
            throw new RuntimeException('Local de treino não encontrado.');
        }

        $stmt = $pdo->prepare('
            UPDATE locais_treino
            SET
                nome_local = :nome_local,
                apelido_local = :apelido_local,
                admin_local = :admin_local,
                coord_local = :coord_local,
                cep = :cep,
                logradouro = :logradouro,
                numero_endereco = :numero_endereco,
                complemento = :complemento,
                bairro = :bairro,
                cidade = :cidade,
                uf = :uf,
                ativo = :ativo
            WHERE id = :id
        ');
        $stmt->execute([
            ':nome_local' => $name,
            ':apelido_local' => $nickname,
            ':admin_local' => $localAdminId > 0 ? $localAdminId : null,
            ':coord_local' => $localCoordinatorId > 0 ? $localCoordinatorId : null,
            ':cep' => $zipCode,
            ':logradouro' => $street,
            ':numero_endereco' => $number,
            ':complemento' => $complement !== '' ? $complement : null,
            ':bairro' => $district,
            ':cidade' => $city,
            ':uf' => $state,
            ':ativo' => $active,
            ':id' => $locationId,
        ]);
        AuditLogService::record('admin.local_treino_atualizado', 'locais_treino', $locationId, ['antes' => $before, 'depois' => $data]);
    }

    /**
     * Lista contas que podem administrar ou coordenar um local.
     */
    public function listEligibleLocationManagers(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('
            SELECT
                c.id AS conta_id,
                p.nome_completo,
                GROUP_CONCAT(DISTINCT pa.nome ORDER BY pa.nome SEPARATOR ", ") AS papeis
            FROM contas c
            INNER JOIN pessoas p ON p.cpf = c.cpf
            INNER JOIN conta_papeis cp ON cp.conta_id = c.id
            INNER JOIN papeis pa ON pa.id = cp.papel_id
            WHERE c.ativo = 1
              AND pa.slug IN ("admin", "coordinator", "supervisor", "teacher")
            GROUP BY c.id, p.nome_completo
            ORDER BY p.nome_completo
        ');

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Impede a associação de contas sem um papel autorizado ao local.
     */
    private function assertEligibleLocationManager(PDO $pdo, int $accountId, string $fieldLabel): void
    {
        if ($accountId <= 0) {
            return;
        }

        $stmt = $pdo->prepare('
            SELECT COUNT(*)
            FROM contas c
            INNER JOIN conta_papeis cp ON cp.conta_id = c.id
            INNER JOIN papeis pa ON pa.id = cp.papel_id
            WHERE c.id = :conta_id
              AND c.ativo = 1
              AND pa.slug IN ("admin", "coordinator", "supervisor", "teacher")
        ');
        $stmt->execute([':conta_id' => $accountId]);

        if ((int) $stmt->fetchColumn() === 0) {
            throw new RuntimeException(
                'Selecione para ' . $fieldLabel . ' um usuário ativo com papel de Administrador, Coordenador, Supervisor ou Professor.'
            );
        }
    }

    /**
     * Lista modalidades para formularios administrativos.
     */
    public function listModalitiesForManagement(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('
            SELECT id, nome, tipo_ambiente, ativo
            FROM modalidades
            ORDER BY nome
        ');

        return ModalityCreatorService::attach($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'modalidades');
    }

    /** Lista modalidades para a seção administrativa de gerenciamento. */
    public function listModalitiesForAdmin(string $search = '', int $limit = self::DEFAULT_MODALITY_LIMIT): array
    {
        $search = trim($search);
        $limit = max(1, min(self::MAX_MODALITY_LIMIT, $limit));
        $sql = 'SELECT m.id, m.nome, m.slug, m.tipo_ambiente, m.ativo,
                    COUNT(DISTINCT hs.id) AS total_horarios,
                    SUM(CASE WHEN hs.ativo = 1 THEN 1 ELSE 0 END) AS horarios_ativos
                FROM modalidades m
                LEFT JOIN horarios_semanais hs ON hs.modalidade_id = m.id';
        $params = [];

        if ($search !== '') {
            $like = '%' . $search . '%';
            $sql .= ' WHERE m.nome LIKE :busca_nome
                       OR m.tipo_ambiente LIKE :busca_ambiente
                       OR (m.ativo = 1 AND :status_ativo LIKE :busca_status_ativo)
                       OR (m.ativo = 0 AND :status_inativo LIKE :busca_status_inativo)';
            $params = [
                ':busca_nome' => $like,
                ':busca_ambiente' => '%' . (slugify($search) ?: $search) . '%',
                ':status_ativo' => 'ativo ativa',
                ':busca_status_ativo' => $like,
                ':status_inativo' => 'inativo inativa',
                ':busca_status_inativo' => $like,
            ];
        }

        $sql .= ' GROUP BY m.id, m.nome, m.slug, m.tipo_ambiente, m.ativo
                  ORDER BY m.nome ASC LIMIT :limite';
        $stmt = Database::connection()->prepare($sql);
        foreach ($params as $key => $value) $stmt->bindValue($key, $value, PDO::PARAM_STR);
        $stmt->bindValue(':limite', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return ModalityCreatorService::attach($stmt->fetchAll(PDO::FETCH_ASSOC) ?: [], 'modalidades');
    }

    public function getModalityForManagement(int $modalityId): array
    {
        if ($modalityId <= 0) throw new RuntimeException('Modalidade inválida.');
        $stmt = Database::connection()->prepare('SELECT id, nome, slug, tipo_ambiente, ativo FROM modalidades WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $modalityId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('Modalidade não encontrada.');
        return $row;
    }

    public function createModality(int $accountId, array $data): array
    {
        $payload = $this->validateModalityPayload($data);
        $this->assertUniqueModalityName($payload['nome']);
        $slug = $this->generateUniqueModalitySlug($payload['nome']);
        $stmt = Database::connection()->prepare('INSERT INTO modalidades (nome, slug, tipo_ambiente, ativo) VALUES (:nome, :slug, :tipo, :ativo)');
        $stmt->execute([':nome' => $payload['nome'], ':slug' => $slug, ':tipo' => $payload['tipo_ambiente'], ':ativo' => $payload['ativo']]);
        $id = (int) Database::connection()->lastInsertId();
        AuditLogService::record('admin.modalidade_criada', 'modalidades', $id, ['nome' => $payload['nome'], 'tipo_ambiente' => $payload['tipo_ambiente'], 'ativo' => $payload['ativo'], 'conta_id' => $accountId]);
        return $this->getModalityForManagement($id);
    }

    public function updateModality(int $accountId, array $data): array
    {
        $id = (int) ($data['modalidade_id'] ?? 0);
        $current = $this->getModalityForManagement($id);
        $payload = $this->validateModalityPayload($data);
        $this->assertUniqueModalityName($payload['nome'], $id);

        if ((int) $current['ativo'] === 1 && $payload['ativo'] === 0) {
            $check = Database::connection()->prepare('SELECT COUNT(*) FROM horarios_semanais WHERE modalidade_id = :id AND ativo = 1');
            $check->execute([':id' => $id]);
            if ((int) $check->fetchColumn() > 0) {
                throw new RuntimeException('Esta modalidade possui horários semanais ativos. Inative esses horários antes de desativar a modalidade.');
            }
        }

        $stmt = Database::connection()->prepare('UPDATE modalidades SET nome = :nome, tipo_ambiente = :tipo, ativo = :ativo WHERE id = :id');
        $stmt->execute([':id' => $id, ':nome' => $payload['nome'], ':tipo' => $payload['tipo_ambiente'], ':ativo' => $payload['ativo']]);
        AuditLogService::record('admin.modalidade_atualizada', 'modalidades', $id, ['antes' => $current, 'depois' => $payload, 'conta_id' => $accountId]);
        return $this->getModalityForManagement($id);
    }

    public function deleteModality(int $accountId, int $modalityId): void
    {
        $modality = $this->getModalityForManagement($modalityId);
        $pdo = Database::connection();
        $relations = [
            'turmas' => 'turmas',
            'horarios_semanais' => 'horários semanais',
            'agenda_horarios_especiais' => 'horários especiais',
            'local_modalidade' => 'locais de treino',
            'certificados_nivel_modalidade' => 'certificados',
            'avaliacoes_fisicas' => 'avaliações físicas',
            'cronogramas_modalidade' => 'cronogramas de temporadas',
        ];
        $dependencies = [];

        foreach ($relations as $table => $label) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE modalidade_id = :id");
            $stmt->execute([':id' => $modalityId]);
            if ((int) $stmt->fetchColumn() > 0) $dependencies[] = $label;
        }

        if ($dependencies !== []) {
            throw new RuntimeException(
                'Esta modalidade não pode ser excluída porque possui vínculos com ' . implode(', ', $dependencies) . '. Inative-a para preservar o histórico.'
            );
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('DELETE FROM modalidades WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => $modalityId]);
            if ($stmt->rowCount() !== 1) throw new RuntimeException('Modalidade não encontrada.');
            AuditLogService::record('admin.modalidade_excluida', 'modalidades', $modalityId, [
                'modalidade' => $modality,
                'conta_id' => $accountId,
            ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    private function validateModalityPayload(array $data): array
    {
        $name = trim((string) ($data['nome'] ?? ''));
        $environment = trim((string) ($data['tipo_ambiente'] ?? ''));
        $active = (int) ($data['ativo'] ?? 1) === 1 ? 1 : 0;
        if ($name === '') throw new RuntimeException('Informe o nome da modalidade.');
        if (mb_strlen($name) > 150) throw new RuntimeException('O nome da modalidade deve ter no máximo 150 caracteres.');
        if (!in_array($environment, ['aquatica', 'terrestre'], true)) throw new RuntimeException('Selecione um tipo de ambiente válido.');
        return ['nome' => $name, 'tipo_ambiente' => $environment, 'ativo' => $active];
    }

    private function assertUniqueModalityName(string $name, int $ignoreId = 0): void
    {
        $sql = 'SELECT id FROM modalidades WHERE LOWER(TRIM(nome)) = LOWER(TRIM(:nome))';
        $params = [':nome' => $name];
        if ($ignoreId > 0) { $sql .= ' AND id <> :id'; $params[':id'] = $ignoreId; }
        $sql .= ' LIMIT 1';
        $stmt = Database::connection()->prepare($sql);
        $stmt->execute($params);
        if ($stmt->fetchColumn()) throw new RuntimeException('Já existe uma modalidade cadastrada com esse nome.');
    }

    private function generateUniqueModalitySlug(string $name): string
    {
        $base = substr(slugify($name) ?: 'modalidade', 0, 140);
        $slug = $base;
        $suffix = 2;
        $stmt = Database::connection()->prepare('SELECT COUNT(*) FROM modalidades WHERE slug = :slug');
        while (true) {
            $stmt->execute([':slug' => $slug]);
            if ((int) $stmt->fetchColumn() === 0) return $slug;
            $slug = $base . '-' . $suffix++;
        }
    }

    /**
     * Lista suspensoes de espaco para a área administrativa.
     */
    public function listSpaceSuspensionsForManagement(): array
    {
        SpaceSuspensionService::expireElapsed();
        $pdo = Database::connection();
        $stmt = $pdo->query('
            SELECT
                s.id,
                s.espaco_treino_id,
                s.criado_por_conta_id,
                s.data_inicio,
                s.data_fim,
                s.motivo,
                s.ativo,
                s.created_at,
                CASE
                    WHEN s.ativo = 1 AND CURDATE() BETWEEN s.data_inicio AND s.data_fim THEN 1
                    ELSE 0
                END AS pode_inativar,
                et.nome AS espaco_nome,
                lt.id AS local_treino_id,
                criador_pessoa.nome_completo AS criado_por_nome,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome
            FROM suspensoes_espaco_treino s
            INNER JOIN espacos_treino et ON et.id = s.espaco_treino_id
            INNER JOIN locais_treino lt ON lt.id = et.local_treino_id
            LEFT JOIN contas criador_conta ON criador_conta.id = s.criado_por_conta_id
            LEFT JOIN pessoas criador_pessoa ON criador_pessoa.cpf = criador_conta.cpf
            ORDER BY s.ativo DESC, s.data_inicio DESC, s.id DESC
        ');

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lista horários semanais para a área administrativa.
     */
    public function listWeeklySchedulesForManagement(int $locationId = 0, int $modalityId = 0, int $creatorAccountId = 0): array
    {
        $pdo = Database::connection();
        $sql = '
            SELECT
                hs.id,
                hs.criado_por_conta_id,
                hs.local_treino_id,
                hs.professor_conta_id,
                hs.tipo_horario,
                hs.niveis_aceitos_json,
                hs.dia_semana,
                hs.hora_inicio,
                hs.hora_fim,
                hs.idade_minima,
                hs.idade_maxima,
                hs.criterio_faixa_etaria,
                hs.regra_atestado_clinico,
                hs.regra_atestado_dermatologico,
                hs.sexo,
                hs.vagas_geral,
                hs.vagas_pcd,
                hs.vagas_plm,
                hs.vagas_pvs,
                hs.janela_agendamento_tipo,
                hs.janela_abertura_dia_semana,
                hs.janela_abertura_hora,
                hs.janela_fechamento_dia_semana,
                hs.janela_fechamento_hora,
                hs.janela_dias_antecedencia,
                hs.janela_horas_antes_fechamento,
                hs.ativo,
                hs.data_inativacao,
                hs.created_at,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome,
                et.nome AS espaco_nome,
                m.nome AS modalidade_nome,
                principal.nome_completo AS professor_principal_nome,
                (SELECT GROUP_CONCAT(DISTINCT pa.nome_completo ORDER BY pa.nome_completo SEPARATOR ", ") FROM horarios_semanais_professores hspn INNER JOIN contas ca ON ca.id=hspn.professor_conta_id INNER JOIN pessoas pa ON pa.cpf=ca.cpf WHERE hspn.horario_semanal_id=hs.id AND hspn.professor_conta_id<>hs.professor_conta_id) AS professores_auxiliares_nomes,
                (SELECT GROUP_CONCAT(DISTINCT pe.nome_completo ORDER BY pe.nome_completo SEPARATOR ", ") FROM horarios_semanais_estagiarios hsen INNER JOIN contas ce ON ce.id=hsen.estagiario_conta_id INNER JOIN pessoas pe ON pe.cpf=ce.cpf WHERE hsen.horario_semanal_id=hs.id) AS estagiarios_nomes,
                (SELECT GROUP_CONCAT(DISTINCT hsp_ids.professor_conta_id ORDER BY hsp_ids.professor_conta_id SEPARATOR ",") FROM horarios_semanais_professores hsp_ids WHERE hsp_ids.horario_semanal_id=hs.id) AS professores_ids_csv,
                (SELECT GROUP_CONCAT(DISTINCT hse_ids.estagiario_conta_id ORDER BY hse_ids.estagiario_conta_id SEPARATOR ",") FROM horarios_semanais_estagiarios hse_ids WHERE hse_ids.horario_semanal_id=hs.id) AS estagiarios_ids_csv
            FROM horarios_semanais hs
            INNER JOIN locais_treino lt ON lt.id = hs.local_treino_id
            INNER JOIN espacos_treino et ON et.id = hs.espaco_treino_id
            INNER JOIN modalidades m ON m.id = hs.modalidade_id
            LEFT JOIN contas principal_conta ON principal_conta.id=hs.professor_conta_id
            LEFT JOIN pessoas principal ON principal.cpf=principal_conta.cpf
        ';

        $params = [];
        $conditions = [];

        if ($locationId > 0) {
            $conditions[] = 'hs.local_treino_id = :local_treino_id';
            $params[':local_treino_id'] = $locationId;
        }

        if ($modalityId > 0) {
            $conditions[] = 'hs.modalidade_id = :modalidade_id';
            $params[':modalidade_id'] = $modalityId;
        }

        if ($creatorAccountId > 0) {
            $conditions[] = '(hs.professor_conta_id = :professor_principal_id OR EXISTS (SELECT 1 FROM horarios_semanais_professores hsp WHERE hsp.horario_semanal_id = hs.id AND hsp.professor_conta_id = :professor_auxiliar_id) OR EXISTS (SELECT 1 FROM horarios_semanais_estagiarios hse WHERE hse.horario_semanal_id = hs.id AND hse.estagiario_conta_id = :estagiario_id))';
            $params[':professor_principal_id'] = $creatorAccountId;
            $params[':professor_auxiliar_id'] = $creatorAccountId;
            $params[':estagiario_id'] = $creatorAccountId;
        }

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= '
            ORDER BY hs.dia_semana ASC, hs.hora_inicio ASC, hs.hora_fim ASC, hs.ativo DESC, hs.id ASC
        ';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $schedules = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        foreach ($schedules as &$schedule) {
            $schedule['professores_ids'] = array_values(array_filter(array_map('intval', explode(',', (string) ($schedule['professores_ids_csv'] ?? '')))));
            $schedule['estagiarios_ids'] = array_values(array_filter(array_map('intval', explode(',', (string) ($schedule['estagiarios_ids_csv'] ?? '')))));
            unset($schedule['professores_ids_csv'], $schedule['estagiarios_ids_csv']);
        }
        unset($schedule);
        return $schedules;
    }

    /**
     * Lista eventos sazonais/especiais para exibicao e gestao administrativa.
     */
    public function listSpecialSchedulesForManagement(int $locationId = 0, int $modalityId = 0): array
    {
        $pdo = Database::connection();
        $sql = '
            SELECT
                ah.id,
                ah.local_treino_id,
                ah.espaco_treino_id,
                ah.modalidade_id,
                ah.titulo,
                ah.descricao,
                ah.data_inicio,
                ah.data_fim,
                ah.idade_minima,
                ah.idade_maxima,
                ah.vagas_geral,
                ah.vagas_pcd,
                ah.vagas_plm,
                ah.vagas_pvs,
                ah.data_publicacao_inicio,
                ah.data_publicacao_fim,
                ah.publicar_pagina_inicial,
                ah.publicar_blog,
                ah.imagem_url,
                ah.url_destino,
                ah.rotulo_acao,
                ah.ativo,
                ah.created_at,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome,
                et.nome AS espaco_nome,
                m.nome AS modalidade_nome
            FROM agenda_horarios_especiais ah
            LEFT JOIN locais_treino lt ON lt.id = ah.local_treino_id
            LEFT JOIN espacos_treino et ON et.id = ah.espaco_treino_id
            LEFT JOIN modalidades m ON m.id = ah.modalidade_id
        ';

        $params = [];
        $conditions = [];

        if ($locationId > 0) {
            $conditions[] = 'ah.local_treino_id = :local_treino_id';
            $params[':local_treino_id'] = $locationId;
        }

        if ($modalityId > 0) {
            $conditions[] = 'ah.modalidade_id = :modalidade_id';
            $params[':modalidade_id'] = $modalityId;
        }

        if ($conditions !== []) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }

        $sql .= ' ORDER BY ah.ativo DESC, ah.data_inicio ASC, ah.id ASC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Retorna um horário especial pronto para preencher o modal de edição.
     */
    public function getSpecialScheduleDetails(int $scheduleId): array
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário especial inválido.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                ah.*,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome,
                et.nome AS espaco_nome,
                m.nome AS modalidade_nome
            FROM agenda_horarios_especiais ah
            LEFT JOIN locais_treino lt ON lt.id = ah.local_treino_id
            LEFT JOIN espacos_treino et ON et.id = ah.espaco_treino_id
            LEFT JOIN modalidades m ON m.id = ah.modalidade_id
            WHERE ah.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $scheduleId]);
        $schedule = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$schedule) {
            throw new RuntimeException('Horário especial não encontrado.');
        }

        return $schedule;
    }

    /**
     * Lista os agendamentos de um dia para controle administrativo de presenca.
     */
    public function listDailyBookingsForManagement(string $date, int $locationId = 0, int $spaceId = 0): array
    {
        $date = trim($date);

        if (!$this->isValidDate($date)) {
            $date = date('Y-m-d');
        }

        $pdo = Database::connection();
        $sql = '
            SELECT
                a.id,
                a.data_agendada,
                a.publico_alvo,
                a.status,
                a.chamada_por_conta_id,
                a.justificativa_motivo,
                a.updated_at,
                p.id AS pessoa_id,
                p.nome_completo,
                p.cpf,
                p.email,
                p.telefone_whatsapp,
                vr.id AS vinculo_responsavel_id,
                responsavel.telefone_whatsapp AS responsavel_whatsapp,
                p.data_nascimento,
                p.eh_pcd,
                p.eh_pvs,
                p.eh_plm,
                hs.modalidade_id,
                COALESCE(a.tipo_horario_snapshot, hs.tipo_horario) AS tipo_horario,
                COALESCE(a.modalidade_nome_snapshot, m.nome) AS modalidade_nome,
                COALESCE(a.local_treino_id_snapshot, lt.id) AS local_treino_id,
                COALESCE(a.local_nome_snapshot, CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END) AS local_nome,
                COALESCE(a.espaco_treino_id_snapshot, et.id) AS espaco_treino_id,
                COALESCE(a.espaco_nome_snapshot, et.nome) AS espaco_nome,
                chamada_pessoa.nome_completo AS chamada_por_nome
            FROM agendamentos a
            INNER JOIN pessoas p ON p.id = a.pessoa_id
            LEFT JOIN vinculos_responsaveis vr ON vr.dependente_pessoa_id=p.id AND vr.data_fim IS NULL
            LEFT JOIN pessoas responsavel ON responsavel.id=vr.responsavel_pessoa_id
            INNER JOIN horarios_semanais hs ON hs.id = a.horario_semanal_id
            INNER JOIN locais_treino lt ON lt.id = hs.local_treino_id
            INNER JOIN espacos_treino et ON et.id = hs.espaco_treino_id
            INNER JOIN modalidades m ON m.id = hs.modalidade_id
            LEFT JOIN contas chamada_conta ON chamada_conta.id = a.chamada_por_conta_id
            LEFT JOIN pessoas chamada_pessoa ON chamada_pessoa.cpf = chamada_conta.cpf
            WHERE DATE(a.data_agendada) = :data_agendamento
        ';

        $params = [
            ':data_agendamento' => $date,
        ];

        if ($locationId > 0) {
            $sql .= ' AND COALESCE(a.local_treino_id_snapshot, hs.local_treino_id) = :local_treino_id';
            $params[':local_treino_id'] = $locationId;
        }

        if ($spaceId > 0) {
            $sql .= ' AND COALESCE(a.espaco_treino_id_snapshot, hs.espaco_treino_id) = :espaco_treino_id';
            $params[':espaco_treino_id'] = $spaceId;
        }

        $sql .= '
            ORDER BY lt.nome_local ASC, et.nome ASC, CASE WHEN a.status = "cancelado" THEN 1 ELSE 0 END ASC, a.data_agendada ASC, p.nome_completo ASC
        ';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $this->hydrateManagementBookingsRows($stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Lista os agendamentos de uma ocorrência especifica para chamada administrativa.
     */
    public function listOccurrenceBookingsForManagement(int $scheduleId, string $startDateTime): array
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário semanal inválido para a chamada administrativa.');
        }

        $startDateTime = trim($startDateTime);

        if ($startDateTime === '') {
            throw new RuntimeException('Data e horário da ocorrência não informados.');
        }

        try {
            $occurrenceDate = new DateTimeImmutable($startDateTime);
        } catch (\Throwable $e) {
            throw new RuntimeException('Data e horário da ocorrência são inválidos.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                a.id,
                a.data_agendada,
                a.publico_alvo,
                a.status,
                a.chamada_por_conta_id,
                a.justificativa_motivo,
                a.updated_at,
                p.id AS pessoa_id,
                p.nome_completo,
                p.cpf,
                p.email,
                p.telefone_whatsapp,
                vr.id AS vinculo_responsavel_id,
                responsavel.telefone_whatsapp AS responsavel_whatsapp,
                p.data_nascimento,
                p.eh_pcd,
                p.eh_pvs,
                p.eh_plm,
                hs.id AS horario_semanal_id,
                hs.modalidade_id,
                COALESCE(a.tipo_horario_snapshot, hs.tipo_horario) AS tipo_horario,
                COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.horario_snapshot_json, "$.vagas_geral")) AS UNSIGNED), hs.vagas_geral) AS vagas_geral,
                COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.horario_snapshot_json, "$.vagas_pcd")) AS UNSIGNED), hs.vagas_pcd) AS vagas_pcd,
                COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.horario_snapshot_json, "$.vagas_plm")) AS UNSIGNED), hs.vagas_plm) AS vagas_plm,
                COALESCE(CAST(JSON_UNQUOTE(JSON_EXTRACT(a.horario_snapshot_json, "$.vagas_pvs")) AS UNSIGNED), hs.vagas_pvs) AS vagas_pvs,
                COALESCE(a.modalidade_nome_snapshot, m.nome) AS modalidade_nome,
                COALESCE(a.local_treino_id_snapshot, lt.id) AS local_treino_id,
                COALESCE(a.local_nome_snapshot, CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END) AS local_nome,
                COALESCE(a.espaco_treino_id_snapshot, et.id) AS espaco_treino_id,
                COALESCE(a.espaco_nome_snapshot, et.nome) AS espaco_nome,
                chamada_pessoa.nome_completo AS chamada_por_nome
            FROM agendamentos a
            INNER JOIN pessoas p ON p.id = a.pessoa_id
            LEFT JOIN vinculos_responsaveis vr ON vr.dependente_pessoa_id=p.id AND vr.data_fim IS NULL
            LEFT JOIN pessoas responsavel ON responsavel.id=vr.responsavel_pessoa_id
            INNER JOIN horarios_semanais hs ON hs.id = a.horario_semanal_id
            INNER JOIN locais_treino lt ON lt.id = hs.local_treino_id
            INNER JOIN espacos_treino et ON et.id = hs.espaco_treino_id
            INNER JOIN modalidades m ON m.id = hs.modalidade_id
            LEFT JOIN contas chamada_conta ON chamada_conta.id = a.chamada_por_conta_id
            LEFT JOIN pessoas chamada_pessoa ON chamada_pessoa.cpf = chamada_conta.cpf
            WHERE a.horario_semanal_id = :horario_semanal_id
              AND a.data_agendada = :data_agendada
            ORDER BY CASE WHEN a.status = "cancelado" THEN 1 ELSE 0 END ASC, p.nome_completo ASC
        ');
        $stmt->execute([
            ':horario_semanal_id' => $scheduleId,
            ':data_agendada' => $occurrenceDate->format('Y-m-d H:i:s'),
        ]);

        $rows = $this->hydrateManagementBookingsRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        if ($rows === []) return [];
        $personIds = array_values(array_unique(array_map('intval', array_column($rows, 'pessoa_id'))));
        $health = $pdo->prepare("SELECT p.id AS pessoa_id,
                COALESCE(aic.id, ac.id) AS atestado_clinico_validado_id,
                COALESCE(aic.validade_certificado, ac.validade_certificado) AS atestado_clinico_validade,
                CASE WHEN aic.id IS NOT NULL THEN 'importado' WHEN ac.id IS NOT NULL THEN 'interno' ELSE '' END AS atestado_clinico_origem,
                CASE WHEN aic.id IS NOT NULL THEN 'validado' ELSE ac.status_validacao END AS atestado_clinico_status,
                CASE WHEN aic.id IS NULL THEN ac.id ELSE NULL END AS atestado_clinico_arquivo_id,
                CASE WHEN ac.id IS NOT NULL AND (ac.validado_em IS NULL OR ac.validado_em < COALESCE(ac.updated_at, ac.created_at)) THEN 1 ELSE 0 END AS atestado_clinico_novo_envio,
                ac.id AS atestado_clinico_novo_arquivo_id,
                COALESCE(aid.id, ad.id) AS atestado_dermatologico_validado_id,
                COALESCE(aid.validade_certificado, ad.validade_certificado) AS atestado_dermatologico_validade,
                CASE WHEN aid.id IS NOT NULL THEN 'importado' WHEN ad.id IS NOT NULL THEN 'interno' ELSE '' END AS atestado_dermatologico_origem,
                CASE WHEN aid.id IS NOT NULL THEN 'validado' ELSE ad.status_validacao END AS atestado_dermatologico_status,
                CASE WHEN aid.id IS NULL THEN ad.id ELSE NULL END AS atestado_dermatologico_arquivo_id,
                CASE WHEN ad.id IS NOT NULL AND (ad.validado_em IS NULL OR ad.validado_em < COALESCE(ad.updated_at, ad.created_at)) THEN 1 ELSE 0 END AS atestado_dermatologico_novo_envio,
                ad.id AS atestado_dermatologico_novo_arquivo_id
            FROM pessoas p
            LEFT JOIN atestados_saude ac ON ac.id=(SELECT a.id FROM atestados_saude a WHERE a.pessoa_id=p.id AND a.tipo_atestado='clinico' ORDER BY a.id DESC LIMIT 1)
            LEFT JOIN atestados_saude ad ON ad.id=(SELECT a.id FROM atestados_saude a WHERE a.pessoa_id=p.id AND a.tipo_atestado='dermatologico' ORDER BY a.id DESC LIMIT 1)
            LEFT JOIN atestados_saude_importados aic ON aic.id=(SELECT ai.id FROM atestados_saude_importados ai WHERE ai.cpf=p.cpf AND ai.tipo_atestado='clinico' AND ai.status_importacao='ativo' ORDER BY ai.data_atualizacao_origem DESC, ai.id_externo DESC LIMIT 1)
            LEFT JOIN atestados_saude_importados aid ON aid.id=(SELECT ai.id FROM atestados_saude_importados ai WHERE ai.cpf=p.cpf AND ai.tipo_atestado='dermatologico' AND ai.status_importacao='ativo' ORDER BY ai.data_atualizacao_origem DESC, ai.id_externo DESC LIMIT 1)
            WHERE p.id IN (" . implode(',', array_fill(0, count($personIds), '?')) . ")");
        $health->execute($personIds);
        $byPerson = [];
        foreach ($health->fetchAll(PDO::FETCH_ASSOC) as $record) $byPerson[(int) $record['pessoa_id']] = $record;
        foreach ($rows as &$row) $row = array_merge($row, $byPerson[(int) $row['pessoa_id']] ?? []);
        unset($row);
        return $rows;
    }

    /**
     * Monta os eventos do FullCalendar administrativo para os horários semanais cadastrados.
     */
    public function listCalendarEventsForManagement(int $locationId = 0, int $modalityId = 0, string $rangeStart = '', string $rangeEnd = '', int $professorAccountId = 0): array
    {
        if ($locationId <= 0 || $modalityId <= 0) {
            return [];
        }

        $schedules = $this->listWeeklySchedulesForManagement($locationId, $modalityId, $professorAccountId);
        $allowedScheduleIds = array_fill_keys(array_map(static fn (array $schedule): int => (int) ($schedule['id'] ?? 0), $schedules), true);
        $range = $this->resolveAdminCalendarRange($rangeStart, $rangeEnd);
        $today = new DateTimeImmutable('today');
        $bookedOccurrences = $this->loadBookedWeeklyScheduleOccurrences($range['start'], $range['end']);
        $weeklyEvents = [];

        foreach ($schedules as $schedule) {
            foreach ($this->buildAdminCalendarOccurrencesForRange($schedule, $range['start'], $range['end'], $today) as $occurrence) {
                if ((int) ($schedule['ativo'] ?? 0) !== 1) {
                    $occurrenceStart = str_replace('T', ' ', (string) ($occurrence['extendedProps']['occurrence_start'] ?? $occurrence['start'] ?? ''));
                    $occurrenceKey = (int) ($schedule['id'] ?? 0) . '|' . $occurrenceStart;

                    if (!isset($bookedOccurrences[$occurrenceKey])) {
                        continue;
                    }
                }

                $occurrenceStart = str_replace('T', ' ', (string) ($occurrence['extendedProps']['occurrence_start'] ?? $occurrence['start'] ?? ''));
                $weeklyEvents[(int) ($schedule['id'] ?? 0) . '|' . $occurrenceStart] = $occurrence;
            }
        }

        // Agendamentos existentes conservam o retrato aceito pelo usuário,
        // mesmo após uma edição do cadastro do horário semanal.
        foreach ($this->loadBookingSnapshotOccurrences($locationId, $modalityId, $range['start'], $range['end']) as $snapshot) {
            if ($professorAccountId > 0 && !isset($allowedScheduleIds[(int) ($snapshot['horario_semanal_id'] ?? 0)])) continue;
            $start = new DateTimeImmutable((string) $snapshot['data_agendada']);
            $endParts = array_map('intval', explode(':', (string) $snapshot['hora_fim']));
            $end = $start->setTime($endParts[0] ?? 0, $endParts[1] ?? 0, $endParts[2] ?? 0);
            if ($end <= $start) $end = $end->modify('+1 day');
            $schedule = [
                'id' => (int) $snapshot['horario_semanal_id'], 'ativo' => 1,
                'modalidade_nome' => (string) $snapshot['modalidade_nome'],
                'tipo_horario' => (string) $snapshot['tipo_horario'],
                'local_nome' => (string) $snapshot['local_nome'],
                'espaco_nome' => (string) $snapshot['espaco_nome'],
            ];
            $key = (int) $snapshot['horario_semanal_id'] . '|' . $start->format('Y-m-d H:i:s');
            $weeklyEvents[$key] = $this->buildAdminCalendarEvent($schedule, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'));
        }

        $events = array_values($weeklyEvents);

        foreach ($this->loadSpecialSchedulesForManagementCalendar($locationId, $modalityId, $range['start'], $range['end']) as $specialSchedule) {
            $events[] = $specialSchedule;
        }

        usort($events, static function (array $left, array $right): int {
            return strcmp((string) ($left['start'] ?? ''), (string) ($right['start'] ?? ''));
        });

        return $events;
    }

    /**
     * Retorna um horário semanal pronto para preencher o formulario de edição.
     */
    public function getWeeklyScheduleDetails(int $scheduleId, int $creatorAccountId = 0): array
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário semanal inválido.');
        }

        $pdo = Database::connection();
        $sql = '
            SELECT
                hs.*,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome,
                et.nome AS espaco_nome,
                m.nome AS modalidade_nome
            FROM horarios_semanais hs
            INNER JOIN locais_treino lt ON lt.id = hs.local_treino_id
            INNER JOIN espacos_treino et ON et.id = hs.espaco_treino_id
            INNER JOIN modalidades m ON m.id = hs.modalidade_id
            WHERE hs.id = :id
        ';
        $params = [':id' => $scheduleId];
        if ($creatorAccountId > 0) {
            $sql .= ' AND (hs.professor_conta_id = :professor_principal_id OR EXISTS (SELECT 1 FROM horarios_semanais_professores hsp WHERE hsp.horario_semanal_id = hs.id AND hsp.professor_conta_id = :professor_auxiliar_id) OR EXISTS (SELECT 1 FROM horarios_semanais_estagiarios hse WHERE hse.horario_semanal_id = hs.id AND hse.estagiario_conta_id = :estagiario_id))';
            $params[':professor_principal_id'] = $creatorAccountId;
            $params[':professor_auxiliar_id'] = $creatorAccountId;
            $params[':estagiario_id'] = $creatorAccountId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $schedule = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$schedule) {
            throw new RuntimeException('Horário semanal não encontrado.');
        }

        $schedule['professores_ids'] = $this->weeklyScheduleTeamIds($pdo, $scheduleId, 'professor');
        $schedule['estagiarios_ids'] = $this->weeklyScheduleTeamIds($pdo, $scheduleId, 'estagiario');

        return $schedule;
    }

    /**
     * Atualiza a chamada de um agendamento, respeitando horário e regras de justificativa.
     */
    public function updateBookingAttendanceStatus(int $bookingId, string $status, int $accountId, string $justificationReason = '', array $evaluation = []): void
    {
        $booking = $this->findBookingForManagement($bookingId);
        $currentStatus = (string) ($booking['status'] ?? '');
        $normalizedStatus = trim($status);
        $justificationReason = trim($justificationReason);

        if (!in_array($normalizedStatus, ['presente', 'falta', 'justificado'], true)) {
            throw new RuntimeException('O status de chamada informado é inválido.');
        }

        if ($currentStatus === 'cancelado') {
            throw new RuntimeException('Agendamentos cancelados não podem receber chamada.');
        }

        if (!$this->canManageBookingAttendance($booking)) {
            throw new RuntimeException('A chamada só pode ser registrada a partir da data e horário agendados.');
        }

        if ($normalizedStatus === 'justificado' && $justificationReason === '') {
            throw new RuntimeException('Informe o motivo da justificativa.');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
        $stmt = $pdo->prepare('
            UPDATE agendamentos
            SET status = :status,
                chamada_por_conta_id = :chamada_por_conta_id,
                justificativa_motivo = :justificativa_motivo,
                updated_at = NOW()
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute([
            ':id' => $bookingId,
            ':status' => $normalizedStatus,
            ':chamada_por_conta_id' => $accountId,
            ':justificativa_motivo' => $normalizedStatus === 'justificado' ? $justificationReason : null,
        ]);

        if ($normalizedStatus === 'presente' && !empty($evaluation['avaliar_modalidade'])) {
            $this->recordModalityEvaluation($pdo, $booking, $accountId, $evaluation);
        }

        AuditLogService::record('agendamento.chamada_atualizada', 'agendamentos', $bookingId, [
            'pessoa_id' => (int) ($booking['pessoa_id'] ?? 0),
            'horario_semanal_id' => (int) ($booking['horario_semanal_id'] ?? 0),
            'data_agendada' => (string) ($booking['data_agendada'] ?? ''),
            'status_anterior' => $currentStatus,
            'status_novo' => $normalizedStatus,
            'justificativa_motivo' => $normalizedStatus === 'justificado' ? $justificationReason : null,
            'marcado_por_conta_id' => $accountId,
        ]);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    /**
     * Cria uma nova suspensão temporaria de espaco.
     */
    public function createSpaceSuspension(int $accountId, array $data): void
    {
        $spaceId = (int) ($data['espaco_treino_id'] ?? 0);
        $startDate = trim((string) ($data['data_inicio'] ?? ''));
        $endDate = trim((string) ($data['data_fim'] ?? ''));
        $reason = trim((string) ($data['motivo'] ?? ''));
        $active = 1;

        if ($spaceId <= 0) {
            throw new RuntimeException('Selecione o espaço de treino para a suspensão.');
        }

        if (!$this->isValidDate($startDate) || !$this->isValidDate($endDate)) {
            throw new RuntimeException('Informe datas válidas para o período de suspensão.');
        }

        if ($startDate > $endDate) {
            throw new RuntimeException('A data inicial da suspensão não pode ser maior que a data final.');
        }

        $space = $this->findTrainingSpaceById($spaceId);
        $pdo = Database::connection();
        SpaceSuspensionService::expireElapsed();

        if ($active === 1) {
            $stmtOverlap = $pdo->prepare('
                SELECT id
                FROM suspensoes_espaco_treino
                WHERE espaco_treino_id = :espaco_treino_id
                  AND ativo = 1
                  AND NOT (:data_fim < data_inicio OR :data_inicio > data_fim)
                LIMIT 1
            ');
            $stmtOverlap->execute([
                ':espaco_treino_id' => $spaceId,
                ':data_inicio' => $startDate,
                ':data_fim' => $endDate,
            ]);

            if ($stmtOverlap->fetchColumn()) {
                throw new RuntimeException('Já existe uma suspensão ativa que se sobrepõe a este período para o espaço selecionado.');
            }
        }

        $stmt = $pdo->prepare('
            INSERT INTO suspensoes_espaco_treino (espaco_treino_id, criado_por_conta_id, data_inicio, data_fim, motivo, ativo)
            VALUES (:espaco_treino_id, :criado_por_conta_id, :data_inicio, :data_fim, :motivo, 1)
        ');
        $stmt->execute([
            ':espaco_treino_id' => $spaceId,
            ':criado_por_conta_id' => $accountId,
            ':data_inicio' => $startDate,
            ':data_fim' => $endDate,
            ':motivo' => $reason !== '' ? $reason : null,
        ]);

        AuditLogService::record('admin.suspensao_espaco_criada', 'suspensoes_espaco_treino', (int) $pdo->lastInsertId(), [
            'conta_id' => $accountId,
            'espaco_treino_id' => $spaceId,
            'espaco_nome' => $space['nome'],
            'local_nome' => $space['local_nome'],
            'data_inicio' => $startDate,
            'data_fim' => $endDate,
            'motivo' => $reason,
            'ativo' => $active,
        ]);
    }

    /**
     * Inativa uma suspensão de espaco.
     */
    public function deactivateSpaceSuspension(int $suspensionId): void
    {
        if ($suspensionId <= 0) {
            throw new RuntimeException('Suspensão inválida.');
        }

        $pdo = Database::connection();
        SpaceSuspensionService::expireElapsed();

        $stmtCurrent = $pdo->prepare('
            SELECT id, espaco_treino_id, data_inicio, data_fim, ativo, CURDATE() AS data_corrente
            FROM suspensoes_espaco_treino
            WHERE id = :id
            LIMIT 1
        ');
        $stmtCurrent->execute([':id' => $suspensionId]);
        $current = $stmtCurrent->fetch(PDO::FETCH_ASSOC);

        if (!$current) {
            throw new RuntimeException('Suspensão não encontrada.');
        }

        if ((int) $current['ativo'] !== 1) {
            throw new RuntimeException('Esta suspensão já está inativa.');
        }

        if ((string) $current['data_corrente'] < (string) $current['data_inicio']
            || (string) $current['data_corrente'] > (string) $current['data_fim']) {
            throw new RuntimeException('A suspensão só pode ser inativada manualmente durante o período de vigência.');
        }

        $stmt = $pdo->prepare('
            UPDATE suspensoes_espaco_treino
            SET ativo = 0
            WHERE id = :id
              AND ativo = 1
        ');
        $stmt->execute([':id' => $suspensionId]);

        AuditLogService::record('admin.suspensao_espaco_inativada', 'suspensoes_espaco_treino', $suspensionId, [
            'espaco_treino_id' => (int) $current['espaco_treino_id'],
            'data_inicio' => (string) $current['data_inicio'],
            'data_fim' => (string) $current['data_fim'],
            'ativo_anterior' => 1,
            'ativo_novo' => 0,
            'motivo_inativacao' => 'Inativação manual durante o período de vigência.',
        ]);
    }

    /**
     * Exclui uma suspensão que ainda não iniciou.
     */
    public function deleteFutureSpaceSuspension(int $suspensionId): void
    {
        if ($suspensionId <= 0) {
            throw new RuntimeException('Suspensão inválida.');
        }

        $pdo = Database::connection();
        SpaceSuspensionService::expireElapsed();
        $pdo->beginTransaction();

        try {
            $stmtCurrent = $pdo->prepare('
                SELECT id, espaco_treino_id, criado_por_conta_id, data_inicio, data_fim, motivo, ativo, CURDATE() AS data_corrente
                FROM suspensoes_espaco_treino
                WHERE id = :id
                LIMIT 1
                FOR UPDATE
            ');
            $stmtCurrent->execute([':id' => $suspensionId]);
            $current = $stmtCurrent->fetch(PDO::FETCH_ASSOC);

            if (!$current) {
                throw new RuntimeException('Suspensão não encontrada.');
            }

            if ((int) $current['ativo'] !== 1 || (string) $current['data_corrente'] >= (string) $current['data_inicio']) {
                throw new RuntimeException('Somente uma suspensão que ainda está aguardando o início pode ser excluída.');
            }

            $stmtDelete = $pdo->prepare('
                DELETE FROM suspensoes_espaco_treino
                WHERE id = :id
                  AND ativo = 1
                  AND CURDATE() < data_inicio
            ');
            $stmtDelete->execute([':id' => $suspensionId]);

            if ($stmtDelete->rowCount() === 0) {
                throw new RuntimeException('Não foi possível excluir a suspensão porque o período de vigência já começou.');
            }

            AuditLogService::record('admin.suspensao_espaco_excluida', 'suspensoes_espaco_treino', $suspensionId, [
                'espaco_treino_id' => (int) $current['espaco_treino_id'],
                'criado_por_conta_id' => (int) ($current['criado_por_conta_id'] ?? 0),
                'data_inicio' => (string) $current['data_inicio'],
                'data_fim' => (string) $current['data_fim'],
                'motivo' => (string) ($current['motivo'] ?? ''),
                'ativo_anterior' => 1,
                'motivo_exclusao' => 'Suspensão excluída antes do início.',
            ]);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            throw $e;
        }
    }

    /**
     * Cria um novo horário semanal.
     */
    public function createWeeklySchedule(int $accountId, array $data): void
    {
        $payload = $this->validateWeeklySchedulePayload($data);
        $space = $this->findTrainingSpaceById((int) $payload['espaco_treino_id']);
        $modality = $this->findModalityById((int) $payload['modalidade_id']);
        $pdo = Database::connection();
        $mainProfessorId = $this->accountHasActiveRole($pdo, $accountId, 'teacher') ? $accountId : null;
        $this->assertWeeklyScheduleNoOverlap($pdo, $payload);

        $stmt = $pdo->prepare('
            INSERT INTO horarios_semanais (
                criado_por_conta_id,
                professor_conta_id,
                local_treino_id,
                espaco_treino_id,
                modalidade_id,
                tipo_horario,
                dispensar_avaliacao_previa,
                niveis_aceitos_json,
                dia_semana,
                hora_inicio,
                hora_fim,
                idade_minima,
                idade_maxima,
                criterio_faixa_etaria,
                regra_atestado_clinico,
                regra_atestado_dermatologico,
                sexo,
                vagas_geral,
                vagas_pcd,
                vagas_plm,
                vagas_pvs,
                janela_agendamento_tipo,
                janela_abertura_dia_semana,
                janela_abertura_hora,
                janela_fechamento_dia_semana,
                janela_fechamento_hora,
                janela_dias_antecedencia,
                janela_horas_antes_fechamento,
                ativo,
                data_inativacao
            ) VALUES (
                :criado_por_conta_id,
                :professor_conta_id,
                :local_treino_id,
                :espaco_treino_id,
                :modalidade_id,
                :tipo_horario,
                :dispensar_avaliacao_previa,
                :niveis_aceitos_json,
                :dia_semana,
                :hora_inicio,
                :hora_fim,
                :idade_minima,
                :idade_maxima,
                :criterio_faixa_etaria,
                :regra_atestado_clinico,
                :regra_atestado_dermatologico,
                :sexo,
                :vagas_geral,
                :vagas_pcd,
                :vagas_plm,
                :vagas_pvs,
                :janela_agendamento_tipo,
                :janela_abertura_dia_semana,
                :janela_abertura_hora,
                :janela_fechamento_dia_semana,
                :janela_fechamento_hora,
                :janela_dias_antecedencia,
                :janela_horas_antes_fechamento,
                :ativo,
                :data_inativacao
            )
        ');
        $stmt->execute([
            ':criado_por_conta_id' => $accountId,
            ':professor_conta_id' => $mainProfessorId,
            ':local_treino_id' => (int) $space['local_treino_id'],
            ':espaco_treino_id' => (int) $payload['espaco_treino_id'],
            ':modalidade_id' => (int) $payload['modalidade_id'],
            ':tipo_horario' => $payload['tipo_horario'],
            ':dispensar_avaliacao_previa' => (int) $payload['dispensar_avaliacao_previa'],
            ':niveis_aceitos_json' => $payload['niveis_aceitos_json'],
            ':dia_semana' => (int) $payload['dia_semana'],
            ':hora_inicio' => $payload['hora_inicio'],
            ':hora_fim' => $payload['hora_fim'],
            ':idade_minima' => (int) $payload['idade_minima'],
            ':idade_maxima' => (int) $payload['idade_maxima'],
            ':criterio_faixa_etaria' => $payload['criterio_faixa_etaria'],
            ':regra_atestado_clinico' => $payload['regra_atestado_clinico'],
            ':regra_atestado_dermatologico' => $payload['regra_atestado_dermatologico'],
            ':sexo' => $payload['sexo'] !== '' ? $payload['sexo'] : null,
            ':vagas_geral' => (int) $payload['vagas_geral'],
            ':vagas_pcd' => (int) $payload['vagas_pcd'],
            ':vagas_plm' => (int) $payload['vagas_plm'],
            ':vagas_pvs' => (int) $payload['vagas_pvs'],
            ':janela_agendamento_tipo' => $payload['janela_agendamento_tipo'],
            ':janela_abertura_dia_semana' => $payload['janela_abertura_dia_semana'] > 0 ? (int) $payload['janela_abertura_dia_semana'] : null,
            ':janela_abertura_hora' => $payload['janela_abertura_hora'] !== '' ? $payload['janela_abertura_hora'] : null,
            ':janela_fechamento_dia_semana' => $payload['janela_fechamento_dia_semana'] > 0 ? (int) $payload['janela_fechamento_dia_semana'] : null,
            ':janela_fechamento_hora' => $payload['janela_fechamento_hora'] !== '' ? $payload['janela_fechamento_hora'] : null,
            ':janela_dias_antecedencia' => (int) $payload['janela_dias_antecedencia'],
            ':janela_horas_antes_fechamento' => (int) $payload['janela_horas_antes_fechamento'],
            ':ativo' => (int) $payload['ativo'],
            ':data_inativacao' => (int) $payload['ativo'] === 1 ? null : date('Y-m-d'),
        ]);

        $scheduleId = (int) $pdo->lastInsertId();
        if ($mainProfessorId !== null) {
            $this->syncWeeklyScheduleTeam($pdo, $scheduleId, ['principal_id' => $mainProfessorId, 'auxiliares_ids' => [], 'estagiarios_ids' => []]);
        }
        AuditLogService::record('admin.horario_semanal_criado', 'horarios_semanais', $scheduleId, [
            'conta_id' => $accountId,
            'local_treino_id' => (int) $space['local_treino_id'],
            'local_nome' => $space['local_nome'],
            'espaco_treino_id' => (int) $payload['espaco_treino_id'],
            'espaco_nome' => $space['nome'],
            'modalidade_id' => (int) $payload['modalidade_id'],
            'modalidade_nome' => $modality['nome'],
            'tipo_horario' => $payload['tipo_horario'],
            'dispensar_avaliacao_previa' => (int) $payload['dispensar_avaliacao_previa'],
            'dia_semana' => (int) $payload['dia_semana'],
            'hora_inicio' => $payload['hora_inicio'],
            'hora_fim' => $payload['hora_fim'],
            'idade_minima' => (int) $payload['idade_minima'],
            'idade_maxima' => (int) $payload['idade_maxima'],
            'criterio_faixa_etaria' => $payload['criterio_faixa_etaria'],
            'regra_atestado_clinico' => $payload['regra_atestado_clinico'],
            'regra_atestado_dermatologico' => $payload['regra_atestado_dermatologico'],
            'sexo' => $payload['sexo'],
            'vagas_geral' => (int) $payload['vagas_geral'],
            'vagas_pcd' => (int) $payload['vagas_pcd'],
            'vagas_plm' => (int) $payload['vagas_plm'],
            'vagas_pvs' => (int) $payload['vagas_pvs'],
            'janela_agendamento_tipo' => $payload['janela_agendamento_tipo'],
            'janela_abertura_dia_semana' => $payload['janela_abertura_dia_semana'],
            'janela_abertura_hora' => $payload['janela_abertura_hora'],
            'janela_fechamento_dia_semana' => $payload['janela_fechamento_dia_semana'],
            'janela_fechamento_hora' => $payload['janela_fechamento_hora'],
            'janela_dias_antecedencia' => (int) $payload['janela_dias_antecedencia'],
            'janela_horas_antes_fechamento' => (int) $payload['janela_horas_antes_fechamento'],
            'ativo' => (int) $payload['ativo'],
            'data_inativacao' => (int) $payload['ativo'] === 1 ? null : date('Y-m-d'),
        ]);
    }

    /**
     * Atualiza um horário semanal existente com as mesmas validacoes da criacao.
     */
    public function updateWeeklySchedule(int $scheduleId, int $accountId, array $data, bool $onlyOwnSchedule = false): array
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário semanal inválido.');
        }

        $existingSchedule = $this->getWeeklyScheduleDetails($scheduleId, $onlyOwnSchedule ? $accountId : 0);
        $payload = $this->validateWeeklySchedulePayload($data, $existingSchedule);
        $space = $this->findTrainingSpaceById((int) $payload['espaco_treino_id']);
        $modality = $this->findModalityById((int) $payload['modalidade_id']);
        $pdo = Database::connection();
        $this->assertWeeklyScheduleNoOverlap($pdo, $payload, $scheduleId);
        $existingInactiveDate = trim((string) ($existingSchedule['data_inativacao'] ?? ''));
        $isBecomingInactive = (int) ($existingSchedule['ativo'] ?? 0) === 1 && (int) $payload['ativo'] !== 1;
        $inactiveDate = (int) $payload['ativo'] === 1
            ? null
            : ($isBecomingInactive ? date('Y-m-d') : ($existingInactiveDate !== '' ? $existingInactiveDate : date('Y-m-d')));

        $stmt = $pdo->prepare('
            UPDATE horarios_semanais
            SET
                local_treino_id = :local_treino_id,
                espaco_treino_id = :espaco_treino_id,
                modalidade_id = :modalidade_id,
                tipo_horario = :tipo_horario,
                dispensar_avaliacao_previa = :dispensar_avaliacao_previa,
                niveis_aceitos_json = :niveis_aceitos_json,
                dia_semana = :dia_semana,
                hora_inicio = :hora_inicio,
                hora_fim = :hora_fim,
                idade_minima = :idade_minima,
                idade_maxima = :idade_maxima,
                criterio_faixa_etaria = :criterio_faixa_etaria,
                regra_atestado_clinico = :regra_atestado_clinico,
                regra_atestado_dermatologico = :regra_atestado_dermatologico,
                sexo = :sexo,
                vagas_geral = :vagas_geral,
                vagas_pcd = :vagas_pcd,
                vagas_plm = :vagas_plm,
                vagas_pvs = :vagas_pvs,
                janela_agendamento_tipo = :janela_agendamento_tipo,
                janela_abertura_dia_semana = :janela_abertura_dia_semana,
                janela_abertura_hora = :janela_abertura_hora,
                janela_fechamento_dia_semana = :janela_fechamento_dia_semana,
                janela_fechamento_hora = :janela_fechamento_hora,
                janela_dias_antecedencia = :janela_dias_antecedencia,
                janela_horas_antes_fechamento = :janela_horas_antes_fechamento,
                ativo = :ativo,
                data_inativacao = :data_inativacao
            WHERE id = :id
        ');
        $stmt->execute([
            ':id' => $scheduleId,
            ':local_treino_id' => (int) $space['local_treino_id'],
            ':espaco_treino_id' => (int) $payload['espaco_treino_id'],
            ':modalidade_id' => (int) $payload['modalidade_id'],
            ':tipo_horario' => $payload['tipo_horario'],
            ':dispensar_avaliacao_previa' => (int) $payload['dispensar_avaliacao_previa'],
            ':niveis_aceitos_json' => $payload['niveis_aceitos_json'],
            ':dia_semana' => (int) $payload['dia_semana'],
            ':hora_inicio' => $payload['hora_inicio'],
            ':hora_fim' => $payload['hora_fim'],
            ':idade_minima' => (int) $payload['idade_minima'],
            ':idade_maxima' => (int) $payload['idade_maxima'],
            ':criterio_faixa_etaria' => $payload['criterio_faixa_etaria'],
            ':regra_atestado_clinico' => $payload['regra_atestado_clinico'],
            ':regra_atestado_dermatologico' => $payload['regra_atestado_dermatologico'],
            ':sexo' => $payload['sexo'] !== '' ? $payload['sexo'] : null,
            ':vagas_geral' => (int) $payload['vagas_geral'],
            ':vagas_pcd' => (int) $payload['vagas_pcd'],
            ':vagas_plm' => (int) $payload['vagas_plm'],
            ':vagas_pvs' => (int) $payload['vagas_pvs'],
            ':janela_agendamento_tipo' => $payload['janela_agendamento_tipo'],
            ':janela_abertura_dia_semana' => $payload['janela_abertura_dia_semana'] > 0 ? (int) $payload['janela_abertura_dia_semana'] : null,
            ':janela_abertura_hora' => $payload['janela_abertura_hora'] !== '' ? $payload['janela_abertura_hora'] : null,
            ':janela_fechamento_dia_semana' => $payload['janela_fechamento_dia_semana'] > 0 ? (int) $payload['janela_fechamento_dia_semana'] : null,
            ':janela_fechamento_hora' => $payload['janela_fechamento_hora'] !== '' ? $payload['janela_fechamento_hora'] : null,
            ':janela_dias_antecedencia' => (int) $payload['janela_dias_antecedencia'],
            ':janela_horas_antes_fechamento' => (int) $payload['janela_horas_antes_fechamento'],
            ':ativo' => (int) $payload['ativo'],
            ':data_inativacao' => $inactiveDate,
        ]);

        AuditLogService::record('admin.horario_semanal_atualizado', 'horarios_semanais', $scheduleId, [
            'conta_id' => $accountId,
            'antes' => $existingSchedule,
            'depois' => [
                'local_treino_id' => (int) $space['local_treino_id'],
                'espaco_treino_id' => (int) $payload['espaco_treino_id'],
                'modalidade_id' => (int) $payload['modalidade_id'],
                'tipo_horario' => $payload['tipo_horario'],
                'dispensar_avaliacao_previa' => (int) $payload['dispensar_avaliacao_previa'],
                'dia_semana' => (int) $payload['dia_semana'],
                'hora_inicio' => $payload['hora_inicio'],
                'hora_fim' => $payload['hora_fim'],
                'idade_minima' => (int) $payload['idade_minima'],
                'idade_maxima' => (int) $payload['idade_maxima'],
                'criterio_faixa_etaria' => $payload['criterio_faixa_etaria'],
                'regra_atestado_clinico' => $payload['regra_atestado_clinico'],
                'regra_atestado_dermatologico' => $payload['regra_atestado_dermatologico'],
                'sexo' => $payload['sexo'],
                'vagas_geral' => (int) $payload['vagas_geral'],
                'vagas_pcd' => (int) $payload['vagas_pcd'],
                'vagas_plm' => (int) $payload['vagas_plm'],
                'vagas_pvs' => (int) $payload['vagas_pvs'],
                'janela_agendamento_tipo' => $payload['janela_agendamento_tipo'],
                'janela_abertura_dia_semana' => $payload['janela_abertura_dia_semana'],
                'janela_abertura_hora' => $payload['janela_abertura_hora'],
                'janela_fechamento_dia_semana' => $payload['janela_fechamento_dia_semana'],
                'janela_fechamento_hora' => $payload['janela_fechamento_hora'],
                'janela_dias_antecedencia' => (int) $payload['janela_dias_antecedencia'],
                'janela_horas_antes_fechamento' => (int) $payload['janela_horas_antes_fechamento'],
                'ativo' => (int) $payload['ativo'],
                'data_inativacao' => $inactiveDate,
            ],
        ]);

        // A alteração pode retirar o próprio professor da equipe. O salvamento deve
        // concluir normalmente; nas próximas consultas o horário deixa de aparecer.
        return $this->getWeeklyScheduleDetails($scheduleId);
    }

    public function assignWeeklyScheduleTeam(int $scheduleId, array $data, int $accountId): array
    {
        if ($scheduleId <= 0) throw new RuntimeException('Horário semanal inválido.');
        $pdo = Database::connection();
        $this->getWeeklyScheduleDetails($scheduleId);
        $team = $this->validateWeeklyScheduleTeam($pdo, $data, 0);
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE horarios_semanais SET professor_conta_id=:professor WHERE id=:id')->execute([':professor' => $team['principal_id'], ':id' => $scheduleId]);
            $this->syncWeeklyScheduleTeam($pdo, $scheduleId, $team);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
        AuditLogService::record('admin.horario_semanal_equipe_atribuida', 'horarios_semanais', $scheduleId, ['conta_id' => $accountId, 'professor_principal_conta_id' => $team['principal_id'], 'professores_auxiliares_ids' => $team['auxiliares_ids'], 'estagiarios_ids' => $team['estagiarios_ids']]);
        return $this->getWeeklyScheduleDetails($scheduleId);
    }

    public function assignWeeklyScheduleAuxiliaryTeam(int $scheduleId, array $data, int $accountId): array
    {
        $pdo = Database::connection();
        if (!$this->weeklyScheduleIsAssignedToProfessor($pdo, $scheduleId, $accountId)) throw new RuntimeException('Você não possui acesso a este horário semanal.');
        $stmt = $pdo->prepare('SELECT professor_conta_id FROM horarios_semanais WHERE id=:id LIMIT 1');
        $stmt->execute([':id' => $scheduleId]);
        $mainId = (int) $stmt->fetchColumn();
        if ($mainId <= 0) throw new RuntimeException('O horário não possui professor principal definido.');
        $data['professor_principal_conta_id'] = $mainId;
        return $this->assignWeeklyScheduleTeam($scheduleId, $data, $accountId);
    }

    /**
     * Inativa um horário semanal.
     */
    public function deactivateWeeklySchedule(int $scheduleId, int $creatorAccountId = 0): void
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário semanal inválido.');
        }

        $pdo = Database::connection();
        if ($creatorAccountId > 0 && !$this->weeklyScheduleIsAssignedToProfessor($pdo, $scheduleId, $creatorAccountId)) {
            throw new RuntimeException('Horário semanal não encontrado ou não atribuído a este professor.');
        }
        $sql = '
            UPDATE horarios_semanais
            SET ativo = 0,
                data_inativacao = CURDATE()
            WHERE id = :id
        ';
        $params = [':id' => $scheduleId];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Horário semanal não encontrado ou não atribuído a este professor.');
        }

        AuditLogService::record('admin.horario_semanal_inativado', 'horarios_semanais', $scheduleId, [
            'data_inativacao' => date('Y-m-d'),
        ]);
    }

    /**
     * Reativa um horário semanal e limpa a data de inativacao.
     */
    public function activateWeeklySchedule(int $scheduleId, int $creatorAccountId = 0): void
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário semanal inválido.');
        }

        $pdo = Database::connection();
        if ($creatorAccountId > 0 && !$this->weeklyScheduleIsAssignedToProfessor($pdo, $scheduleId, $creatorAccountId)) {
            throw new RuntimeException('Horário semanal não encontrado ou não atribuído a este professor.');
        }
        $sql = '
            UPDATE horarios_semanais
            SET ativo = 1,
                data_inativacao = NULL
            WHERE id = :id
        ';
        $params = [':id' => $scheduleId];
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Horário semanal não encontrado ou não atribuído a este professor.');
        }

        AuditLogService::record('admin.horario_semanal_ativado', 'horarios_semanais', $scheduleId, []);
    }

    /**
     * Cria um evento sazonal/especial para a agenda pública.
     */
    public function createSpecialSchedule(int $accountId, array $data, array $files = []): void
    {
        $payload = $this->validateSpecialSchedulePayload($data, $files);
        $space = null;

        if ((int) $payload['espaco_treino_id'] > 0) {
            $space = $this->findTrainingSpaceById((int) $payload['espaco_treino_id']);
            $payload['local_treino_id'] = (int) ($space['local_treino_id'] ?? 0);
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            INSERT INTO agenda_horarios_especiais (
                local_treino_id,
                espaco_treino_id,
                modalidade_id,
                titulo,
                descricao,
                data_inicio,
                data_fim,
                idade_minima,
                idade_maxima,
                vagas_geral,
                vagas_pcd,
                vagas_plm,
                vagas_pvs,
                data_publicacao_inicio,
                data_publicacao_fim,
                publicar_pagina_inicial,
                publicar_blog,
                imagem_url,
                url_destino,
                rotulo_acao,
                ativo
            ) VALUES (
                :local_treino_id,
                :espaco_treino_id,
                :modalidade_id,
                :titulo,
                :descricao,
                :data_inicio,
                :data_fim,
                :idade_minima,
                :idade_maxima,
                :vagas_geral,
                :vagas_pcd,
                :vagas_plm,
                :vagas_pvs,
                :data_publicacao_inicio,
                :data_publicacao_fim,
                :publicar_pagina_inicial,
                :publicar_blog,
                :imagem_url,
                :url_destino,
                :rotulo_acao,
                :ativo
            )
        ');
        $stmt->execute([
            ':local_treino_id' => (int) $payload['local_treino_id'] > 0 ? (int) $payload['local_treino_id'] : null,
            ':espaco_treino_id' => (int) $payload['espaco_treino_id'] > 0 ? (int) $payload['espaco_treino_id'] : null,
            ':modalidade_id' => (int) $payload['modalidade_id'] > 0 ? (int) $payload['modalidade_id'] : null,
            ':titulo' => $payload['titulo'],
            ':descricao' => $payload['descricao'] !== '' ? $payload['descricao'] : null,
            ':data_inicio' => $payload['data_inicio'],
            ':data_fim' => $payload['data_fim'],
            ':idade_minima' => (int) $payload['idade_minima'],
            ':idade_maxima' => (int) $payload['idade_maxima'],
            ':vagas_geral' => (int) $payload['vagas_geral'],
            ':vagas_pcd' => (int) $payload['vagas_pcd'],
            ':vagas_plm' => (int) $payload['vagas_plm'],
            ':vagas_pvs' => (int) $payload['vagas_pvs'],
            ':data_publicacao_inicio' => $payload['data_publicacao_inicio'],
            ':data_publicacao_fim' => $payload['data_publicacao_fim'],
            ':publicar_pagina_inicial' => (int) $payload['publicar_pagina_inicial'],
            ':publicar_blog' => (int) $payload['publicar_blog'],
            ':imagem_url' => $payload['imagem_url'] !== '' ? $payload['imagem_url'] : null,
            ':url_destino' => $payload['url_destino'] !== '' ? $payload['url_destino'] : null,
            ':rotulo_acao' => $payload['rotulo_acao'] !== '' ? $payload['rotulo_acao'] : null,
            ':ativo' => (int) $payload['ativo'],
        ]);

        AuditLogService::record('admin.agenda_horario_especial_criado', 'agenda_horarios_especiais', (int) $pdo->lastInsertId(), [
            'conta_id' => $accountId,
            'titulo' => $payload['titulo'],
            'data_inicio' => $payload['data_inicio'],
            'data_fim' => $payload['data_fim'],
            'idade_minima' => (int) $payload['idade_minima'],
            'idade_maxima' => (int) $payload['idade_maxima'],
            'vagas_geral' => (int) $payload['vagas_geral'],
            'vagas_pcd' => (int) $payload['vagas_pcd'],
            'vagas_plm' => (int) $payload['vagas_plm'],
            'vagas_pvs' => (int) $payload['vagas_pvs'],
            'data_publicacao_inicio' => $payload['data_publicacao_inicio'],
            'data_publicacao_fim' => $payload['data_publicacao_fim'],
            'publicar_pagina_inicial' => (int) $payload['publicar_pagina_inicial'],
            'publicar_blog' => (int) $payload['publicar_blog'],
        ]);
    }

    /**
     * Atualiza um horário especial existente.
     */
    public function updateSpecialSchedule(int $scheduleId, int $accountId, array $data, array $files = []): array
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário especial inválido.');
        }

        $existingSchedule = $this->getSpecialScheduleDetails($scheduleId);
        if ($this->isPastSpecialSchedule($existingSchedule)) {
            throw new RuntimeException('Horários especiais já encerrados ficam disponíveis somente para consulta e não podem ser editados.');
        }

        $payload = $this->validateSpecialSchedulePayload($data, $files);
        $space = null;

        if ((int) $payload['espaco_treino_id'] > 0) {
            $space = $this->findTrainingSpaceById((int) $payload['espaco_treino_id']);
            $payload['local_treino_id'] = (int) ($space['local_treino_id'] ?? 0);
        } else {
            $payload['local_treino_id'] = 0;
        }

        if ($payload['imagem_url'] === '' && (int) (($files['imagem_arquivo']['error'] ?? UPLOAD_ERR_NO_FILE)) === UPLOAD_ERR_NO_FILE) {
            $payload['imagem_url'] = (string) ($existingSchedule['imagem_url'] ?? '');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            UPDATE agenda_horarios_especiais
            SET
                local_treino_id = :local_treino_id,
                espaco_treino_id = :espaco_treino_id,
                modalidade_id = :modalidade_id,
                titulo = :titulo,
                descricao = :descricao,
                data_inicio = :data_inicio,
                data_fim = :data_fim,
                idade_minima = :idade_minima,
                idade_maxima = :idade_maxima,
                vagas_geral = :vagas_geral,
                vagas_pcd = :vagas_pcd,
                vagas_plm = :vagas_plm,
                vagas_pvs = :vagas_pvs,
                data_publicacao_inicio = :data_publicacao_inicio,
                data_publicacao_fim = :data_publicacao_fim,
                publicar_pagina_inicial = :publicar_pagina_inicial,
                publicar_blog = :publicar_blog,
                imagem_url = :imagem_url,
                url_destino = :url_destino,
                rotulo_acao = :rotulo_acao,
                ativo = :ativo,
                updated_at = NOW()
            WHERE id = :id
        ');
        $stmt->execute([
            ':id' => $scheduleId,
            ':local_treino_id' => (int) $payload['local_treino_id'] > 0 ? (int) $payload['local_treino_id'] : null,
            ':espaco_treino_id' => (int) $payload['espaco_treino_id'] > 0 ? (int) $payload['espaco_treino_id'] : null,
            ':modalidade_id' => (int) $payload['modalidade_id'] > 0 ? (int) $payload['modalidade_id'] : null,
            ':titulo' => $payload['titulo'],
            ':descricao' => $payload['descricao'] !== '' ? $payload['descricao'] : null,
            ':data_inicio' => $payload['data_inicio'],
            ':data_fim' => $payload['data_fim'],
            ':idade_minima' => (int) $payload['idade_minima'],
            ':idade_maxima' => (int) $payload['idade_maxima'],
            ':vagas_geral' => (int) $payload['vagas_geral'],
            ':vagas_pcd' => (int) $payload['vagas_pcd'],
            ':vagas_plm' => (int) $payload['vagas_plm'],
            ':vagas_pvs' => (int) $payload['vagas_pvs'],
            ':data_publicacao_inicio' => $payload['data_publicacao_inicio'],
            ':data_publicacao_fim' => $payload['data_publicacao_fim'],
            ':publicar_pagina_inicial' => (int) $payload['publicar_pagina_inicial'],
            ':publicar_blog' => (int) $payload['publicar_blog'],
            ':imagem_url' => $payload['imagem_url'] !== '' ? $payload['imagem_url'] : null,
            ':url_destino' => $payload['url_destino'] !== '' ? $payload['url_destino'] : null,
            ':rotulo_acao' => $payload['rotulo_acao'] !== '' ? $payload['rotulo_acao'] : null,
            ':ativo' => (int) $payload['ativo'],
        ]);

        AuditLogService::record('admin.agenda_horario_especial_atualizado', 'agenda_horarios_especiais', $scheduleId, [
            'conta_id' => $accountId,
            'antes' => $existingSchedule,
            'depois' => $payload,
        ]);

        return $this->getSpecialScheduleDetails($scheduleId);
    }

    /**
     * Inativa um evento sazonal/especial.
     */
    public function deactivateSpecialSchedule(int $scheduleId): void
    {
        if ($scheduleId <= 0) {
            throw new RuntimeException('Horário especial inválido.');
        }

        $schedule = $this->getSpecialScheduleDetails($scheduleId);
        if ($this->isPastSpecialSchedule($schedule)) {
            throw new RuntimeException('Horários especiais já encerrados ficam disponíveis somente para consulta e não podem ser alterados.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('UPDATE agenda_horarios_especiais SET ativo = 0, updated_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $scheduleId]);

        AuditLogService::record('admin.agenda_horario_especial_inativado', 'agenda_horarios_especiais', $scheduleId, []);
    }

    private function isPastSpecialSchedule(array $schedule): bool
    {
        $end = trim((string) ($schedule['data_fim'] ?? ''));
        if ($end === '') {
            return false;
        }

        try {
            return new DateTimeImmutable($end) < new DateTimeImmutable();
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Busca um espaco de treino pelo identificador.
     */
    private function findTrainingSpaceById(int $spaceId): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                et.id,
                et.nome,
                et.local_treino_id,
                et.ativo,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome
            FROM espacos_treino et
            INNER JOIN locais_treino lt ON lt.id = et.local_treino_id
            WHERE et.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $spaceId]);
        $space = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$space) {
            throw new RuntimeException('Espaço de treino não encontrado.');
        }

        return $space;
    }

    /**
     * Busca uma modalidade pelo identificador.
     */
    private function findModalityById(int $modalityId): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT id, nome, ativo
            FROM modalidades
            WHERE id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $modalityId]);
        $modality = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$modality) {
            throw new RuntimeException('Modalidade não encontrada.');
        }

        return $modality;
    }

    /**
     * Normaliza um valor de horário HTML para o formato do banco.
     */
    private function normalizeTimeValue(string $value): string
    {
        $value = trim($value);

        if ($value === '') {
            return '';
        }

        if (preg_match('/^\d{2}:\d{2}$/', $value) === 1) {
            return $value . ':00';
        }

        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $value) === 1) {
            return $value;
        }

        return '';
    }

    /**
     * Valida e normaliza os dados recebidos para criacao ou edição de horário.
     */
    private function validateWeeklySchedulePayload(array $data, array $existingSchedule = []): array
    {
        $reservedOnly = ($data['sem_vagas_gerais'] ?? null) === '1';
        $slots = $reservedOnly
            ? ReservedSlotAllocation::withoutGeneral($data)
            : ReservedSlotAllocation::fromTotal($data['vagas_totais'] ?? null);
        $existingSlots = array_map('intval', array_intersect_key($existingSchedule, $slots));
        if (!$reservedOnly && !empty($existingSlots['vagas_geral'])
            && $existingSlots['vagas_pcd'] === $existingSlots['vagas_plm']
            && $existingSlots['vagas_plm'] === $existingSlots['vagas_pvs']
            && array_sum($existingSlots) === array_sum($slots)) {
            $slots = $existingSlots;
        }
        $payload = [
            'espaco_treino_id' => (int) ($data['espaco_treino_id'] ?? 0),
            'modalidade_id' => (int) ($data['modalidade_id'] ?? 0),
            'tipo_horario' => trim((string) ($data['tipo_horario'] ?? '')),
            'dispensar_avaliacao_previa' => !empty($data['dispensar_avaliacao_previa']) ? 1 : 0,
            'niveis_aceitos_json' => json_encode(normalize_modality_levels($data['niveis_aceitos'] ?? []), JSON_UNESCAPED_UNICODE),
            'dia_semana' => (int) ($data['dia_semana'] ?? 0),
            'hora_inicio' => $this->normalizeTimeValue((string) ($data['hora_inicio'] ?? '')),
            'hora_fim' => $this->normalizeTimeValue((string) ($data['hora_fim'] ?? '')),
            'idade_minima' => (int) ($data['idade_minima'] ?? 0),
            'idade_maxima' => (int) ($data['idade_maxima'] ?? 0),
            'criterio_faixa_etaria' => normalize_age_rule_mode((string) ($data['criterio_faixa_etaria'] ?? 'idade_exata')),
            'regra_atestado_clinico' => trim((string) ($data['regra_atestado_clinico'] ?? 'global')),
            'regra_atestado_dermatologico' => trim((string) ($data['regra_atestado_dermatologico'] ?? 'global')),
            'sexo' => trim((string) ($data['sexo'] ?? '')),
            'janela_agendamento_tipo' => trim((string) ($data['janela_agendamento_tipo'] ?? 'semana_atual_proxima')),
            'janela_abertura_dia_semana' => (int) ($data['janela_abertura_dia_semana'] ?? 0),
            'janela_abertura_hora' => $this->normalizeTimeValue((string) ($data['janela_abertura_hora'] ?? '')),
            'janela_fechamento_dia_semana' => (int) ($data['janela_fechamento_dia_semana'] ?? 0),
            'janela_fechamento_hora' => $this->normalizeTimeValue((string) ($data['janela_fechamento_hora'] ?? '')),
            'janela_dias_antecedencia' => (int) ($data['janela_dias_antecedencia'] ?? 7),
            'janela_horas_antes_fechamento' => (int) ($data['janela_horas_antes_fechamento'] ?? 2),
            'ativo' => (int) ($data['ativo'] ?? 1) === 1 ? 1 : 0,
        ];

        if ($payload['janela_agendamento_tipo'] === 'antecedência') {
            $payload['janela_agendamento_tipo'] = 'antecedencia';
        }

        if ($payload['espaco_treino_id'] <= 0) {
            throw new RuntimeException('Selecione o espaço de treino do horário semanal.');
        }

        if ($payload['modalidade_id'] <= 0) {
            throw new RuntimeException('Selecione a modalidade do horário semanal.');
        }

        if (!in_array($payload['tipo_horario'], ['avaliacao', 'treino', 'aula'], true)) {
            throw new RuntimeException('Selecione um tipo válido para o horário semanal.');
        }

        if ($payload['tipo_horario'] === 'avaliacao') {
            $payload['dispensar_avaliacao_previa'] = 1;
        }

        if ($payload['dia_semana'] < 1 || $payload['dia_semana'] > 7) {
            throw new RuntimeException('Selecione um dia da semana válido para o horário semanal.');
        }

        if ($payload['hora_inicio'] === '' || $payload['hora_fim'] === '') {
            throw new RuntimeException('Informe horários inicial e final válidos.');
        }

        if ($payload['hora_inicio'] >= $payload['hora_fim']) {
            throw new RuntimeException('O horário inicial precisa ser anterior ao horário final.');
        }

        if ($payload['idade_minima'] < 0 || $payload['idade_maxima'] < 0 || $payload['idade_minima'] > $payload['idade_maxima']) {
            throw new RuntimeException('Informe uma faixa etária válida para o horário semanal.');
        }

        if (!in_array($payload['criterio_faixa_etaria'], ['idade_exata', 'ano_nascimento'], true)) {
            throw new RuntimeException('Selecione um critério etário válido para o horário semanal.');
        }

        if (!in_array($payload['regra_atestado_clinico'], ['global', 'exigir', 'dispensar'], true)) {
            throw new RuntimeException('Selecione uma regra válida para o atestado clínico.');
        }

        if (!in_array($payload['regra_atestado_dermatologico'], ['global', 'exigir', 'dispensar'], true)) {
            throw new RuntimeException('Selecione uma regra válida para o atestado dermatológico.');
        }

        if (!in_array($payload['sexo'], ['', 'masculino', 'feminino'], true)) {
            throw new RuntimeException('Selecione um sexo válido para o horário semanal ou deixe livre.');
        }

        if (!in_array($payload['janela_agendamento_tipo'], ['semana_atual_proxima', 'janela_semanal_fixa', 'antecedencia'], true)) {
            throw new RuntimeException('Selecione uma regra válida para a janela de agendamento.');
        }

        if ($payload['janela_agendamento_tipo'] === 'janela_semanal_fixa') {
            if ($payload['janela_abertura_dia_semana'] < 1 || $payload['janela_abertura_dia_semana'] > 7 || $payload['janela_abertura_hora'] === '') {
                throw new RuntimeException('Informe dia e hora válidos para a abertura semanal da agenda.');
            }

            if ($payload['janela_fechamento_dia_semana'] < 1 || $payload['janela_fechamento_dia_semana'] > 7 || $payload['janela_fechamento_hora'] === '') {
                throw new RuntimeException('Informe dia e hora válidos para o fechamento semanal da agenda.');
            }

            if ($payload['janela_abertura_dia_semana'] === $payload['janela_fechamento_dia_semana']
                && $payload['janela_abertura_hora'] === $payload['janela_fechamento_hora']) {
                throw new RuntimeException('A abertura e o fechamento da janela semanal não podem ocorrer no mesmo dia e horário.');
            }
        }

        if ($payload['janela_agendamento_tipo'] === 'antecedencia') {
            if ($payload['janela_dias_antecedencia'] < 0) {
                throw new RuntimeException('A antecedência de abertura não pode ser negativa.');
            }

            if ($payload['janela_horas_antes_fechamento'] < 0) {
                throw new RuntimeException('As horas antes do fechamento não podem ser negativas.');
            }

            if (($payload['janela_dias_antecedencia'] * 24) <= $payload['janela_horas_antes_fechamento']) {
                throw new RuntimeException('Na regra por antecedência, a abertura precisa ocorrer antes do fechamento da agenda.');
            }
        }

        return $payload + $slots;
    }

    /**
     * Valida o cadastro de um evento sazonal/informativo da agenda.
     */
    private function validateSpecialSchedulePayload(array $data, array $files = []): array
    {
        $payload = [
            'local_treino_id' => (int) ($data['local_treino_id'] ?? 0),
            'espaco_treino_id' => (int) ($data['espaco_treino_id'] ?? 0),
            'modalidade_id' => (int) ($data['modalidade_id'] ?? 0),
            'titulo' => trim((string) ($data['titulo'] ?? '')),
            'descricao' => trim((string) ($data['descricao'] ?? '')),
            'data_inicio' => trim((string) ($data['data_inicio'] ?? '')),
            'data_fim' => trim((string) ($data['data_fim'] ?? '')),
            'idade_minima' => (int) ($data['idade_minima'] ?? 0),
            'idade_maxima' => (int) ($data['idade_maxima'] ?? 120),
            'vagas_geral' => (int) ($data['vagas_geral'] ?? 0),
            'vagas_pcd' => (int) ($data['vagas_pcd'] ?? 0),
            'vagas_plm' => (int) ($data['vagas_plm'] ?? 0),
            'vagas_pvs' => (int) ($data['vagas_pvs'] ?? 0),
            'data_publicacao_inicio' => trim((string) ($data['data_publicacao_inicio'] ?? '')),
            'data_publicacao_fim' => trim((string) ($data['data_publicacao_fim'] ?? '')),
            'publicar_pagina_inicial' => (int) ($data['publicar_pagina_inicial'] ?? 0) === 1 ? 1 : 0,
            'publicar_blog' => (int) ($data['publicar_blog'] ?? 0) === 1 ? 1 : 0,
            'imagem_url' => trim((string) ($data['imagem_url'] ?? '')),
            'url_destino' => trim((string) ($data['url_destino'] ?? '')),
            'rotulo_acao' => trim((string) ($data['rotulo_acao'] ?? '')),
            'ativo' => (int) ($data['ativo'] ?? 1) === 1 ? 1 : 0,
        ];
        $uploadedImage = $files['imagem_arquivo'] ?? null;

        if ($payload['titulo'] === '') {
            throw new RuntimeException('Informe o título do horário especial.');
        }

        if ($payload['data_inicio'] === '' || $payload['data_fim'] === '') {
            throw new RuntimeException('Informe início e fim válidos para o horário especial.');
        }

        if ($payload['data_publicacao_inicio'] === '' || $payload['data_publicacao_fim'] === '') {
            throw new RuntimeException('Informe o inicio e o fim da públicação do horário especial.');
        }

        try {
            $start = new DateTimeImmutable($payload['data_inicio']);
            $end = new DateTimeImmutable($payload['data_fim']);
            $publishStart = new DateTimeImmutable($payload['data_publicacao_inicio']);
            $publishEnd = new DateTimeImmutable($payload['data_publicacao_fim']);
        } catch (\Throwable $e) {
            throw new RuntimeException('As datas do horário especial são inválidas.');
        }

        if ($end <= $start) {
            throw new RuntimeException('O fim do horário especial precisa ser posterior ao inicio.');
        }

        if ($publishEnd <= $publishStart) {
            throw new RuntimeException('O fechamento da agenda precisa ser posterior à abertura da agenda.');
        }

        if ($publishEnd > $start) {
            throw new RuntimeException('A agenda para inscrições deve ser encerrada antes ou exatamente no início do horário especial.');
        }

        if ($payload['idade_minima'] < 0 || $payload['idade_maxima'] < 0 || $payload['idade_minima'] > $payload['idade_maxima']) {
            throw new RuntimeException('Informe uma faixa etária válida para o horário especial.');
        }

        foreach (['vagas_geral', 'vagas_pcd', 'vagas_plm', 'vagas_pvs'] as $field) {
            if ((int) $payload[$field] < 0) {
                throw new RuntimeException('As vagas do horário especial não podem ser negativas.');
            }
        }

        if (
            (int) $payload['vagas_geral']
            + (int) $payload['vagas_pcd']
            + (int) $payload['vagas_plm']
            + (int) $payload['vagas_pvs'] <= 0
        ) {
            throw new RuntimeException('Informe pelo menos uma vaga para o horário especial.');
        }

        if ($payload['imagem_url'] !== '' && !filter_var($payload['imagem_url'], FILTER_VALIDATE_URL) && !str_starts_with($payload['imagem_url'], '/')) {
            throw new RuntimeException('Informe uma URL de imagem válida ou use um caminho interno iniciado por "/".');
        }

        if (is_array($uploadedImage) && (int) ($uploadedImage['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $payload['imagem_url'] = $this->storeSpecialScheduleImage($uploadedImage);
        }

        return $payload;
    }

    /**
     * Salva a imagem opcional de um horário especial e devolve o caminho publico.
     */
    private function storeSpecialScheduleImage(array $file): string
    {
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Não foi possível enviar a imagem do horário especial.');
        }

        $tmpName = (string) ($file['tmp_name'] ?? '');
        $originalName = trim((string) ($file['name'] ?? 'imagem'));

        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException('Arquivo de imagem inválido.');
        }

        $mime = mime_content_type($tmpName) ?: '';
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];

        if (!isset($allowedMimes[$mime])) {
            throw new RuntimeException('A imagem do horário especial deve estar em JPG, PNG ou WEBP.');
        }

        if ((int) ($file['size'] ?? 0) > 5 * 1024 * 1024) {
            throw new RuntimeException('A imagem do horário especial deve ter no máximo 5 MB.');
        }

        $directory = ROOT_PATH . '/public/uploads/agenda-horarios-especiais';

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Não foi possível preparar a pasta da imagem do horário especial.');
        }

        $baseName = preg_replace('/[^a-z0-9]+/i', '-', pathinfo($originalName, PATHINFO_FILENAME));
        $baseName = trim((string) $baseName, '-');
        $baseName = $baseName !== '' ? strtolower($baseName) : 'horario-especial';
        $storedName = $baseName . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(4)) . '.' . $allowedMimes[$mime];
        $absolutePath = $directory . DIRECTORY_SEPARATOR . $storedName;

        if (!move_uploaded_file($tmpName, $absolutePath)) {
            throw new RuntimeException('Não foi possível salvar a imagem do horário especial.');
        }

        return '/uploads/agenda-horarios-especiais/' . $storedName;
    }

    /**
     * Bloqueia sobreposicao de horários ativos no mesmo espaco, inclusive na edição.
     */
    private function assertWeeklyScheduleNoOverlap(\PDO $pdo, array $payload, int $ignoreScheduleId = 0): void
    {
        if ((int) $payload['ativo'] !== 1) {
            return;
        }

        $sql = '
            SELECT id
            FROM horarios_semanais
            WHERE espaco_treino_id = :espaco_treino_id
              AND dia_semana = :dia_semana
              AND tipo_horario = :tipo_horario
              AND ativo = 1
              AND NOT (:hora_fim <= hora_inicio OR :hora_inicio >= hora_fim)
        ';
        $params = [
            ':espaco_treino_id' => (int) $payload['espaco_treino_id'],
            ':dia_semana' => (int) $payload['dia_semana'],
            ':tipo_horario' => $payload['tipo_horario'],
            ':hora_inicio' => $payload['hora_inicio'],
            ':hora_fim' => $payload['hora_fim'],
        ];

        if ($ignoreScheduleId > 0) {
            $sql .= ' AND id <> :id';
            $params[':id'] = $ignoreScheduleId;
        }

        $sql .= ' LIMIT 1';

        $stmtOverlap = $pdo->prepare($sql);
        $stmtOverlap->execute($params);

        if ($stmtOverlap->fetchColumn()) {
            throw new RuntimeException('Já existe um horário semanal ativo do mesmo tipo neste espaço com sobreposição de dia e horário.');
        }
    }

    /**
     * Valida se uma string esta no formato de data do banco.
     */
    private function isValidDate(string $value): bool
    {
        if ($value === '') {
            return false;
        }

        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value;
    }

    /**
     * Traduz a pendencia atual do atestado para a fila administrativa.
     */
    private function buildHealthCertificateValidationPendingReason(array $certificate): string
    {
        $status = trim((string) ($certificate['status_validacao'] ?? ''));

        if ($status === 'reprovado') {
            return 'O atestado foi reprovado e aguarda novo envio ou nova análise.';
        }

        return 'O atestado foi enviado e aguarda validação administrativa.';
    }

    /**
     * Traduz o local de atendimento do atestado.
     */
    private function formatHealthCertificateServiceLocationLabel(string $value): string
    {
        return self::HEALTH_CERTIFICATE_SERVICE_LOCATIONS[$value] ?? '-';
    }

    /**
     * Traduz a pendencia atual da condicao declarada para a fila administrativa.
     */
    private function buildConditionValidationPendingReason(?array $certificate, array $documents): ?string
    {
        if ($certificate === null) {
            return 'Declarou a condição, mas ainda não enviou documentação.';
        }

        if ($documents === []) {
            return 'Enviou ou iniciou o cadastro da condição, mas ainda não há PDF anexado.';
        }

        $status = trim((string) ($certificate['status'] ?? ''));

        if ($status === 'pendente' || $status === '') {
            return 'Enviou a documentação e ela ainda precisa ser validada.';
        }

        if ($status === 'validado_parcial') {
            return 'O certificado foi validado parcialmente e ainda exige regularização complementar.';
        }

        if ($status === 'reprovado') {
            return 'A documentação anterior foi reprovada e precisa de novo envio ou ajuste.';
        }

        if ($status === 'validado') {
            return null;
        }

        return 'A documentação desta condição ainda precisa de análise administrativa.';
    }

    /**
     * Define o grupo de ordenacao da fila de validação.
     */
    private function resolveConditionValidationSortStatus(?array $certificate, array $documents): string
    {
        if ($certificate === null || $documents === []) {
            return 'pendente';
        }

        $status = trim((string) ($certificate['status'] ?? ''));

        if ($status === 'pendente' || $status === '') {
            return 'pendente';
        }

        if ($status === 'validado_parcial') {
            return 'validado_parcial';
        }

        if ($status === 'reprovado') {
            return 'reprovado';
        }

        return $status;
    }

    /**
     * Traduz o grupo de ordenacao em prioridade numerica.
     */
    private function conditionValidationSortPriority(string $status): int
    {
        return match ($status) {
            'pendente' => 1,
            'validado_parcial' => 2,
            'reprovado' => 3,
            default => 4,
        };
    }

    /**
     * Busca o certificado mais recente de uma condicao por pessoa.
     */
    private function findLatestConditionCertificate(\PDO $pdo, int $personId, string $conditionSlug): ?array
    {
        $stmt = $pdo->prepare('
            SELECT
                cp.*,
                tc.slug AS condicao_slug,
                tc.nome AS condicao_nome,
                pessoa_atualizadora.id AS ultima_atualizacao_pessoa_id,
                pessoa_atualizadora.nome_completo AS ultima_atualizacao_pessoa_nome
            FROM certificados_pessoa cp
            INNER JOIN tipos_certificados tc ON tc.id = cp.tipo_certificado_id
            LEFT JOIN contas conta_atualizadora ON conta_atualizadora.id = cp.validado_por_conta_id
            LEFT JOIN pessoas pessoa_atualizadora ON pessoa_atualizadora.cpf = conta_atualizadora.cpf
            WHERE cp.pessoa_id = :pessoa_id
              AND tc.slug = :slug
            ORDER BY cp.updated_at DESC, cp.created_at DESC, cp.id DESC
            LIMIT 1
        ');
        $stmt->execute([
            ':pessoa_id' => $personId,
            ':slug' => $conditionSlug,
        ]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Decodifica os tipos de deficiencia armazenados no certificado.
     */
    private function decodeDisabilityTypes(string $value): array
    {
        $value = trim($value);

        if ($value === '') {
            return [];
        }

        $decoded = json_decode($value, true);

        if (!is_array($decoded)) {
            return [];
        }

        $allowed = array_keys($this->disabilityTypeOptions());
        $normalized = [];

        foreach ($decoded as $item) {
            $slug = trim(strtolower((string) $item));

            if ($slug === '' || !in_array($slug, $allowed, true) || in_array($slug, $normalized, true)) {
                continue;
            }

            $normalized[] = $slug;
        }

        return $normalized;
    }

    /**
     * Valida o formato padrao do CID: A00.0.
     */
    private function isValidCidCode(string $value): bool
    {
        return (bool) preg_match('/^[A-Z][0-9]{2}\.[0-9]$/', $value);
    }

    /**
     * Garante as colunas mais novas do fluxo de atestados de saude.
     */
    private function ensureHealthCertificateSchema(): void
    {
        // Estrutura gerenciada somente por migrações explícitas.
        return;

        static $ensured = false;

        if ($ensured) {
            return;
        }

        $pdo = Database::connection();
        $columns = [];
        $stmt = $pdo->query('SHOW COLUMNS FROM atestados_saude');

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[(string) ($column['Field'] ?? '')] = true;
        }

        $alterations = [];

        if (!isset($columns['data_emissao_validada'])) {
            $alterations[] = 'ADD COLUMN data_emissao_validada DATE NULL AFTER data_emissao';
        }

        if (!isset($columns['validade_meses'])) {
            $alterations[] = 'ADD COLUMN validade_meses TINYINT UNSIGNED NULL AFTER data_emissao_validada';
        }

        if (!isset($columns['crm_medico'])) {
            $alterations[] = 'ADD COLUMN crm_medico VARCHAR(40) NULL AFTER validade_meses';
        }

        if (!isset($columns['local_atendimento'])) {
            $alterations[] = 'ADD COLUMN local_atendimento ENUM("servico_publico", "clinica_particular", "clinica_convenio") NULL AFTER crm_medico';
        }

        if (!isset($columns['validado_em'])) {
            $alterations[] = 'ADD COLUMN validado_em DATETIME NULL AFTER validado_por_conta_id';
        }

        if (!isset($columns['observacao_validacao'])) {
            $alterations[] = 'ADD COLUMN observacao_validacao TEXT NULL AFTER observacoes';
        }

        if ($alterations !== []) {
            $pdo->exec('ALTER TABLE atestados_saude ' . implode(', ', $alterations));
        }

        $ensured = true;
    }

    /**
     * Garante a coluna do criterio etario nos horários semanais.
     */
    private function ensureWeeklyScheduleAgeRuleSchema(): void
    {
        // Estrutura gerenciada somente por migrações explícitas.
        return;

        static $ensured = false;

        if ($ensured) {
            return;
        }

        $pdo = Database::connection();
        $columns = [];
        $stmt = $pdo->query('SHOW COLUMNS FROM horarios_semanais');

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[(string) ($column['Field'] ?? '')] = true;
        }

        if (!isset($columns['criterio_faixa_etaria'])) {
            $pdo->exec('ALTER TABLE horarios_semanais ADD COLUMN criterio_faixa_etaria ENUM("idade_exata", "ano_nascimento") NOT NULL DEFAULT "idade_exata" AFTER idade_maxima');
        }

        if (!isset($columns['dispensar_avaliacao_previa'])) {
            $pdo->exec('ALTER TABLE horarios_semanais ADD COLUMN dispensar_avaliacao_previa TINYINT(1) NOT NULL DEFAULT 0 AFTER tipo_horario');
            $pdo->exec('UPDATE horarios_semanais SET dispensar_avaliacao_previa=1 WHERE tipo_horario="avaliacao"');
        }

        if (!isset($columns['niveis_aceitos_json'])) {
            $pdo->exec('ALTER TABLE horarios_semanais ADD COLUMN niveis_aceitos_json JSON NULL AFTER dispensar_avaliacao_previa');
        }

        if (!isset($columns['criado_por_conta_id'])) {
            $pdo->exec('ALTER TABLE horarios_semanais ADD COLUMN criado_por_conta_id BIGINT UNSIGNED NULL AFTER id, ADD INDEX idx_horarios_semanais_criador (criado_por_conta_id)');
            $pdo->exec("UPDATE horarios_semanais hs
                SET hs.criado_por_conta_id = (
                    SELECT la.conta_id
                    FROM logs_auditoria la
                    WHERE la.tipo_entidade = 'horarios_semanais'
                      AND la.entidade_id = hs.id
                      AND la.tipo_evento = 'admin.horario_semanal_criado'
                      AND la.conta_id IS NOT NULL
                    ORDER BY la.id ASC
                    LIMIT 1
                )
                WHERE hs.criado_por_conta_id IS NULL");
        }

        $ensured = true;
    }

    private function validateWeeklyScheduleTeam(PDO $pdo, array $data, int $creatorAccountId): array
    {
        $principalId = (int) ($data['professor_principal_conta_id'] ?? 0);
        if ($principalId <= 0 && $this->accountHasActiveRole($pdo, $creatorAccountId, 'teacher')) {
            $principalId = $creatorAccountId;
        }
        if ($principalId <= 0 || !$this->accountHasActiveRole($pdo, $principalId, 'teacher')) {
            throw new RuntimeException('Selecione um professor principal ativo para o horário semanal.');
        }
        $auxiliaryIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['professor_auxiliar_conta_ids'] ?? [])), static fn (int $id): bool => $id > 0 && $id !== $principalId)));
        foreach ($auxiliaryIds as $id) {
            if (!$this->accountHasActiveRole($pdo, $id, 'teacher')) throw new RuntimeException('Um dos professores auxiliares selecionados não possui acesso ativo de professor.');
        }
        $internIds = array_values(array_unique(array_filter(array_map('intval', (array) ($data['estagiario_conta_ids'] ?? [])), static fn (int $id): bool => $id > 0)));
        foreach ($internIds as $id) {
            if (!$this->accountHasActiveRole($pdo, $id, 'intern')) throw new RuntimeException('Um dos estagiários selecionados não possui acesso ativo de estagiário.');
        }
        return ['principal_id' => $principalId, 'auxiliares_ids' => $auxiliaryIds, 'estagiarios_ids' => $internIds];
    }

    private function accountHasActiveRole(PDO $pdo, int $accountId, string $role): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM contas c INNER JOIN conta_papeis cp ON cp.conta_id=c.id INNER JOIN papeis p ON p.id=cp.papel_id WHERE c.id=:id AND c.ativo=1 AND p.slug=:role');
        $stmt->execute([':id' => $accountId, ':role' => $role]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function syncWeeklyScheduleTeam(PDO $pdo, int $scheduleId, array $team): void
    {
        $pdo->prepare('DELETE FROM horarios_semanais_professores WHERE horario_semanal_id=:id')->execute([':id' => $scheduleId]);
        $insertProfessor = $pdo->prepare('INSERT INTO horarios_semanais_professores (horario_semanal_id, professor_conta_id) VALUES (:horario, :conta)');
        foreach (array_merge([(int) $team['principal_id']], (array) $team['auxiliares_ids']) as $id) $insertProfessor->execute([':horario' => $scheduleId, ':conta' => $id]);
        $pdo->prepare('DELETE FROM horarios_semanais_estagiarios WHERE horario_semanal_id=:id')->execute([':id' => $scheduleId]);
        $insertIntern = $pdo->prepare('INSERT INTO horarios_semanais_estagiarios (horario_semanal_id, estagiario_conta_id) VALUES (:horario, :conta)');
        foreach ((array) $team['estagiarios_ids'] as $id) $insertIntern->execute([':horario' => $scheduleId, ':conta' => $id]);
    }

    private function weeklyScheduleTeamIds(PDO $pdo, int $scheduleId, string $type): array
    {
        $isIntern = $type === 'estagiario';
        $stmt = $pdo->prepare('SELECT ' . ($isIntern ? 'estagiario_conta_id' : 'professor_conta_id') . ' FROM ' . ($isIntern ? 'horarios_semanais_estagiarios' : 'horarios_semanais_professores') . ' WHERE horario_semanal_id=:id ORDER BY 1');
        $stmt->execute([':id' => $scheduleId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    private function weeklyScheduleIsAssignedToProfessor(PDO $pdo, int $scheduleId, int $accountId): bool
    {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM horarios_semanais hs WHERE hs.id=:horario AND (hs.professor_conta_id=:principal OR EXISTS (SELECT 1 FROM horarios_semanais_professores hsp WHERE hsp.horario_semanal_id=hs.id AND hsp.professor_conta_id=:auxiliar) OR EXISTS (SELECT 1 FROM horarios_semanais_estagiarios hse WHERE hse.horario_semanal_id=hs.id AND hse.estagiario_conta_id=:estagiario))');
        $stmt->execute([':horario' => $scheduleId, ':principal' => $accountId, ':auxiliar' => $accountId, ':estagiario' => $accountId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function ensureModalityLevelSchema(): void
    {
        // Estrutura gerenciada somente por migrações explícitas.
        return;

        static $ensured = false;
        if ($ensured) { return; }
        $pdo = Database::connection();
        $columns = [];
        foreach ($pdo->query('SHOW COLUMNS FROM certificados_nivel_modalidade')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[(string) ($column['Field'] ?? '')] = true;
        }
        $alterations = [];
        if (!isset($columns['tipo_movimentacao'])) { $alterations[] = "ADD COLUMN tipo_movimentacao ENUM('concessao','evolucao','rebaixamento') NOT NULL DEFAULT 'concessao' AFTER observacoes"; }
        if (!isset($columns['nivel_anterior_id'])) { $alterations[] = 'ADD COLUMN nivel_anterior_id BIGINT UNSIGNED NULL AFTER tipo_movimentacao'; }
        if (!isset($columns['avaliacao_fisica_id'])) { $alterations[] = 'ADD COLUMN avaliacao_fisica_id BIGINT UNSIGNED NULL AFTER nivel_anterior_id'; }
        if ($alterations !== []) { $pdo->exec('ALTER TABLE certificados_nivel_modalidade ' . implode(', ', $alterations)); }
        $levelStmt = $pdo->prepare('INSERT IGNORE INTO niveis_modalidade (slug, nome) VALUES (:slug, :nome)');
        foreach (modality_level_labels() as $slug => $name) { $levelStmt->execute([':slug' => $slug, ':nome' => $name]); }
        $ensured = true;
    }

    /** Garante que relatórios administrativos possam usar o retrato histórico. */
    private function ensureBookingSnapshotSchema(): void
    {
        // Estrutura gerenciada somente por migrações explícitas.
        return;

        static $ensured = false;
        if ($ensured) return;
        $pdo = Database::connection();
        $columns = [];
        foreach ($pdo->query('SHOW COLUMNS FROM agendamentos')->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[(string) ($column['Field'] ?? '')] = true;
        }
        $definitions = [
            'horario_dia_semana_snapshot' => 'TINYINT UNSIGNED NULL', 'horario_inicio_snapshot' => 'TIME NULL',
            'horario_fim_snapshot' => 'TIME NULL', 'tipo_horario_snapshot' => 'VARCHAR(30) NULL',
            'local_treino_id_snapshot' => 'BIGINT UNSIGNED NULL', 'local_nome_snapshot' => 'VARCHAR(255) NULL',
            'espaco_treino_id_snapshot' => 'BIGINT UNSIGNED NULL', 'espaco_nome_snapshot' => 'VARCHAR(255) NULL',
            'modalidade_id_snapshot' => 'BIGINT UNSIGNED NULL', 'modalidade_nome_snapshot' => 'VARCHAR(180) NULL',
            'horario_snapshot_json' => 'JSON NULL',
        ];
        $alterations = [];
        foreach ($definitions as $name => $definition) {
            if (!isset($columns[$name])) $alterations[] = 'ADD COLUMN ' . $name . ' ' . $definition;
        }
        if ($alterations !== []) $pdo->exec('ALTER TABLE agendamentos ' . implode(', ', $alterations));
        $pdo->exec("UPDATE agendamentos a
            INNER JOIN horarios_semanais hs ON hs.id=a.horario_semanal_id
            INNER JOIN locais_treino lt ON lt.id=hs.local_treino_id
            INNER JOIN espacos_treino et ON et.id=hs.espaco_treino_id
            INNER JOIN modalidades m ON m.id=hs.modalidade_id
            SET a.horario_dia_semana_snapshot=hs.dia_semana,
                a.horario_inicio_snapshot=TIME(a.data_agendada), a.horario_fim_snapshot=hs.hora_fim,
                a.tipo_horario_snapshot=hs.tipo_horario,
                a.local_treino_id_snapshot=hs.local_treino_id,
                a.local_nome_snapshot=COALESCE(NULLIF(TRIM(lt.apelido_local), ''),lt.nome_local),
                a.espaco_treino_id_snapshot=hs.espaco_treino_id, a.espaco_nome_snapshot=et.nome,
                a.modalidade_id_snapshot=hs.modalidade_id, a.modalidade_nome_snapshot=m.nome,
                a.horario_snapshot_json=JSON_OBJECT('versao',1,'dia_semana',hs.dia_semana,
                    'hora_inicio',TIME_FORMAT(TIME(a.data_agendada),'%H:%i:%s'),'hora_fim',hs.hora_fim,
                    'tipo_horario',hs.tipo_horario,'dispensar_avaliacao_previa',hs.dispensar_avaliacao_previa,
                    'local_treino_id',hs.local_treino_id,
                    'local_nome',COALESCE(NULLIF(TRIM(lt.apelido_local), ''),lt.nome_local),
                    'espaco_treino_id',hs.espaco_treino_id,'espaco_nome',et.nome,
                    'modalidade_id',hs.modalidade_id,'modalidade_nome',m.nome,
                    'idade_minima',hs.idade_minima,'idade_maxima',hs.idade_maxima,
                    'criterio_faixa_etaria',hs.criterio_faixa_etaria,'sexo',hs.sexo,
                    'regra_atestado_clinico',hs.regra_atestado_clinico,
                    'regra_atestado_dermatologico',hs.regra_atestado_dermatologico,
                    'vagas_geral',hs.vagas_geral,'vagas_pcd',hs.vagas_pcd,
                    'vagas_plm',hs.vagas_plm,'vagas_pvs',hs.vagas_pvs)
            WHERE a.horario_snapshot_json IS NULL");
        $ensured = true;
    }

    /**
     * Resume a situação atual dos certificados das condicoes declaradas da pessoa.
     */
    private function buildPersonCertificateSituationSummary(\PDO $pdo, array $person): string
    {
        $items = [];
        $today = new \DateTimeImmutable('today');
        $conditionMap = $this->certificateConditionMap();
        $stmt = $pdo->prepare('
            SELECT
                cp.status,
                cp.validade_certificado,
                (
                    SELECT COUNT(*)
                    FROM documentos_certificados dc
                    WHERE dc.certificado_pessoa_id = cp.id
                ) AS documentos_enviados
            FROM certificados_pessoa cp
            INNER JOIN tipos_certificados tc ON tc.id = cp.tipo_certificado_id
            WHERE cp.pessoa_id = :pessoa_id
              AND tc.slug = :slug
            ORDER BY cp.updated_at DESC, cp.created_at DESC, cp.id DESC
            LIMIT 1
        ');

        foreach ($conditionMap as $slug => $meta) {
            if ((int) ($person[$meta['field']] ?? 0) !== 1) {
                continue;
            }

            $stmt->execute([
                ':pessoa_id' => (int) ($person['id'] ?? 0),
                ':slug' => $slug,
            ]);
            $certificate = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($certificate === null || (int) ($certificate['documentos_enviados'] ?? 0) <= 0) {
                $items[] = $meta['label'] . ': documentação não enviada';
                continue;
            }

            $status = trim((string) ($certificate['status'] ?? ''));
            $expiry = trim((string) ($certificate['validade_certificado'] ?? ''));

            if ($status === 'pendente') {
                $items[] = $meta['label'] . ': validação pendente';
                continue;
            }

            if ($status === 'reprovado') {
                $items[] = $meta['label'] . ': documentação reprovada';
                continue;
            }

            if ($status === 'validado_parcial') {
                if ($expiry !== '') {
                    try {
                        $expiryDate = new \DateTimeImmutable($expiry);

                        if ($expiryDate < $today) {
                            $items[] = $meta['label'] . ': validado parcialmente e vencido em ' . $expiryDate->format('d/m/Y');
                            continue;
                        }
                    } catch (\Throwable $e) {
                    }
                }

                $items[] = $meta['label'] . ': validado parcialmente';
                continue;
            }

            if ($status === 'validado') {
                if ($expiry !== '') {
                    try {
                        $expiryDate = new \DateTimeImmutable($expiry);

                        if ($expiryDate < $today) {
                            $items[] = $meta['label'] . ': vencido em ' . $expiryDate->format('d/m/Y');
                            continue;
                        }

                        $items[] = $meta['label'] . ': validado até ' . $expiryDate->format('d/m/Y');
                        continue;
                    } catch (\Throwable $e) {
                    }
                }

                $items[] = $meta['label'] . ': validado';
                continue;
            }

            $items[] = $meta['label'] . ': situação indefinida';
        }

        return $items !== [] ? implode(' | ', $items) : 'Nenhuma condição declarada';
    }

    /**
     * Enriqueçe a listagem administrativa com o status visual das condicoes declaradas.
     */
    private function attachAdministrativeIndicatorsToPeople(\PDO $pdo, array $people): array
    {
        $personIds = array_values(array_unique(array_map(static fn (array $person): int => (int) ($person['id'] ?? 0), $people)));
        $personIds = array_values(array_filter($personIds, static fn (int $id): bool => $id > 0));

        if ($personIds === []) {
            return $people;
        }

        $placeholders = implode(', ', array_fill(0, count($personIds), '?'));
        $stmt = $pdo->prepare('
            SELECT
                cp.id,
                cp.pessoa_id,
                cp.status,
                cp.validade_certificado,
                tc.slug AS condicao_slug,
                (
                    SELECT COUNT(*)
                    FROM documentos_certificados dc
                    WHERE dc.certificado_pessoa_id = cp.id
                ) AS documentos_enviados
            FROM certificados_pessoa cp
            INNER JOIN tipos_certificados tc ON tc.id = cp.tipo_certificado_id
            WHERE cp.pessoa_id IN (' . $placeholders . ')
              AND tc.slug IN ("pcd", "pvs", "plm")
            ORDER BY cp.pessoa_id ASC, tc.slug ASC, cp.updated_at DESC, cp.created_at DESC, cp.id DESC
        ');
        $stmt->execute($personIds);
        $latestByPersonAndSlug = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $personId = (int) ($row['pessoa_id'] ?? 0);
            $slug = (string) ($row['condicao_slug'] ?? '');

            if ($personId <= 0 || $slug === '' || isset($latestByPersonAndSlug[$personId][$slug])) {
                continue;
            }

            $latestByPersonAndSlug[$personId][$slug] = $row;
        }

        $healthStmt = $pdo->prepare('
            SELECT
                id,
                pessoa_id,
                tipo_atestado,
                status_validacao,
                validade_certificado,
                "interno" AS origem_atestado,
                updated_at,
                created_at
            FROM atestados_saude
            WHERE pessoa_id IN (' . $placeholders . ')
            ORDER BY pessoa_id ASC, tipo_atestado ASC, updated_at DESC, created_at DESC, id DESC
        ');
        $healthStmt->execute($personIds);
        $latestHealthByPersonAndType = [];

        foreach ($healthStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $personId = (int) ($row['pessoa_id'] ?? 0);
            $type = (string) ($row['tipo_atestado'] ?? '');

            if ($personId <= 0 || $type === '' || isset($latestHealthByPersonAndType[$personId][$type])) {
                continue;
            }

            $latestHealthByPersonAndType[$personId][$type] = $row;
        }

        $importedHealthStmt = $pdo->prepare('
            SELECT
                i.id,
                p.id AS pessoa_id,
                i.tipo_atestado,
                "validado" AS status_validacao,
                i.validade_certificado,
                "importado" AS origem_atestado,
                i.updated_at,
                i.created_at
            FROM atestados_saude_importados i
            INNER JOIN pessoas p ON p.cpf = i.cpf
            WHERE p.id IN (' . $placeholders . ')
              AND i.status_importacao = "ativo"
            ORDER BY p.id ASC, i.tipo_atestado ASC, i.data_atualizacao_origem DESC, i.id_externo DESC
        ');
        $importedHealthStmt->execute($personIds);

        foreach ($importedHealthStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $personId = (int) ($row['pessoa_id'] ?? 0);
            $type = (string) ($row['tipo_atestado'] ?? '');

            if ($personId > 0 && $type !== '') {
                // O legado ativo prevalece até ser substituído por uma validação interna.
                $latestHealthByPersonAndType[$personId][$type] = $row;
            }
        }

        foreach ($people as &$person) {
            $person['condition_indicators'] = [];
            $person['health_certificate_indicators'] = [];
            $personId = (int) ($person['id'] ?? 0);

            foreach ($this->certificateConditionMap() as $slug => $meta) {
                if ((int) ($person[$meta['field']] ?? 0) !== 1) {
                    continue;
                }

                $certificate = $latestByPersonAndSlug[$personId][$slug] ?? null;
                $person['condition_indicators'][] = $this->buildConditionIndicator($slug, $meta['label'], $certificate);
            }

            foreach (self::HEALTH_CERTIFICATE_TYPES as $type => $label) {
                $healthCertificate = $latestHealthByPersonAndType[$personId][$type] ?? null;

                if ($healthCertificate === null) {
                    continue;
                }

                $person['health_certificate_indicators'][] = $this->buildHealthCertificateIndicator($type, $label, $healthCertificate);
            }
        }
        unset($person);

        return $people;
    }

    /**
     * Monta o indicador visual de uma condicao declarada para a lista administrativa.
     */
    private function buildConditionIndicator(string $slug, string $label, ?array $certificate): array
    {
        $status = trim((string) ($certificate['status'] ?? ''));
        $documentsSent = (int) ($certificate['documentos_enviados'] ?? 0) > 0;
        $expiry = trim((string) ($certificate['validade_certificado'] ?? ''));
        $today = new \DateTimeImmutable('today');
        $warningLimit = $today->modify('+2 months');
        $iconType = 'none';
        $iconMessage = '';
        $statusLabel = 'Declarada';

        if ($certificate === null || !$documentsSent) {
            $statusLabel = 'Sem documentação';
        } elseif ($status === 'pendente') {
            $statusLabel = 'Validação pendente';
        } elseif ($status === 'reprovado') {
            $statusLabel = 'Reprovado';
        } elseif ($status === 'validado_parcial') {
            $statusLabel = 'Validado parcial';
        } elseif ($status === 'validado') {
            $statusLabel = 'Validado';
        } elseif ($status !== '') {
            $statusLabel = ucfirst(str_replace('_', ' ', $status));
        }

        if (in_array($status, ['validado', 'validado_parcial'], true)) {
            if ($expiry !== '') {
                try {
                    $expiryDate = new \DateTimeImmutable($expiry);

                    if ($expiryDate < $today) {
                        $iconType = 'expired';
                        $iconMessage = 'O certificado de ' . $label . ' venceu em ' . $expiryDate->format('d/m/Y') . '.';
                    } elseif ($expiryDate <= $warningLimit) {
                        $iconType = 'warning';
                        $iconMessage = 'O certificado de ' . $label . ' vai vencer em ' . $expiryDate->format('d/m/Y') . '.';
                    } else {
                        $iconType = 'ok';
                    }
                } catch (\Throwable $e) {
                    $iconType = 'ok';
                }
            } else {
                $iconType = 'ok';
            }
        }

        return [
            'slug' => $slug,
            'label' => $label,
            'status_label' => $statusLabel,
            'icon_type' => $iconType,
            'icon_message' => $iconMessage,
        ];
    }

    /**
     * Monta o indicador visual de um atestado de saude para a lista administrativa.
     */
    private function buildHealthCertificateIndicator(string $type, string $label, array $certificate): array
    {
        $status = trim((string) ($certificate['status_validacao'] ?? ''));
        $expiry = trim((string) ($certificate['validade_certificado'] ?? ''));
        $today = new \DateTimeImmutable('today');
        $warningLimit = $today->modify('+30 days');
        $iconType = 'none';
        $iconMessage = '';
        $statusLabel = 'Pendente';

        if ($status === 'reprovado') {
            $statusLabel = 'Reprovado';
        } elseif ($status === 'validado') {
            $statusLabel = 'Validado';
        } elseif ($status !== '') {
            $statusLabel = ucfirst(str_replace('_', ' ', $status));
        }

        if ($status === 'validado' && $expiry !== '') {
            try {
                $expiryDate = new \DateTimeImmutable($expiry);

                if ($expiryDate < $today) {
                    $statusLabel = 'Vencido';
                    $iconType = 'expired';
                    $iconMessage = $label . ' vencido em ' . $expiryDate->format('d/m/Y') . '.';
                } elseif ($expiryDate <= $warningLimit) {
                    $statusLabel = 'A vencer';
                    $iconType = 'warning';
                    $iconMessage = $label . ' vence em ' . $expiryDate->format('d/m/Y') . '.';
                } else {
                    $iconType = 'ok';
                    $iconMessage = $label . ' válido até ' . $expiryDate->format('d/m/Y') . '.';
                }
            } catch (\Throwable $e) {
                $iconType = 'ok';
            }
        } elseif ($status === 'validado') {
            $iconType = 'ok';
        }

        if ($status === 'reprovado') {
            $iconType = 'expired';
            $iconMessage = $label . ' reprovado e aguardando regularização.';
        }

        if ($status === 'pendente' || $status === '') {
            $iconType = 'warning';
            $iconMessage = $label . ' aguardando validação administrativa.';
        }

        return [
            'slug' => $type,
            'label' => $label,
            'status_label' => $statusLabel,
            'icon_type' => $iconType,
            'icon_message' => $iconMessage,
            'origem_atestado' => (string) ($certificate['origem_atestado'] ?? 'interno'),
            'can_open_validation' => (string) ($certificate['origem_atestado'] ?? 'interno') !== 'importado',
        ];
    }

    /**
     * Busca um agendamento com os campos necessarios para o controle administrativo.
     */
    private function findBookingForManagement(int $bookingId): array
    {
        if ($bookingId <= 0) {
            throw new RuntimeException('Agendamento inválido para controle de presença.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                a.id,
                a.pessoa_id,
                a.horario_semanal_id,
                a.data_agendada,
                a.publico_alvo,
                a.status,
                p.nome_completo,
                hs.modalidade_id,
                hs.tipo_horario
            FROM agendamentos a
            INNER JOIN pessoas p ON p.id = a.pessoa_id
            INNER JOIN horarios_semanais hs ON hs.id = a.horario_semanal_id
            WHERE a.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $bookingId]);
        $booking = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$booking) {
            throw new RuntimeException('Agendamento não encontrado.');
        }

        return $booking;
    }

    private function recordModalityEvaluation(PDO $pdo, array $booking, int $accountId, array $data): void
    {
        if ((string) ($booking['tipo_horario'] ?? '') !== 'avaliacao') {
            throw new RuntimeException('A avaliação de modalidade só pode ser registrada em um horário do tipo Avaliação.');
        }
        $personId = (int) ($booking['pessoa_id'] ?? 0);
        $modalityId = (int) ($booking['modalidade_id'] ?? 0);
        $levelSlug = strtolower(trim((string) ($data['nivel_slug'] ?? '')));
        $notes = trim((string) ($data['observacoes_avaliacao'] ?? ''));

        $level = null;
        if ($levelSlug !== '') {
            if (!isset(modality_level_labels()[$levelSlug])) {
                throw new RuntimeException('Selecione um nível válido para o certificado.');
            }
            $levelStmt = $pdo->prepare('SELECT id, slug, nome FROM niveis_modalidade WHERE slug = :slug LIMIT 1');
            $levelStmt->execute([':slug' => $levelSlug]);
            $level = $levelStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            if ($level === null) { throw new RuntimeException('O nível selecionado não está cadastrado no sistema.'); }
        }

        $currentStmt = $pdo->prepare("SELECT cnm.id, cnm.nivel_modalidade_id, cnm.status, nm.slug, nm.nome
            FROM certificados_nivel_modalidade cnm
            INNER JOIN niveis_modalidade nm ON nm.id = cnm.nivel_modalidade_id
            WHERE cnm.pessoa_id = :pessoa AND cnm.modalidade_id = :modalidade
            ORDER BY cnm.id DESC LIMIT 1 FOR UPDATE");
        $currentStmt->execute([':pessoa' => $personId, ':modalidade' => $modalityId]);
        $current = $currentStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        $movement = 'concessao';
        if ($level !== null) ModalityEvaluationService::validateLevelTransition($current,$level);

        if ($level !== null && $current !== null) {
            $comparison = modality_level_rank((string) $level['slug']) <=> modality_level_rank((string) $current['slug']);
            if ($comparison === 0 && ($current['status'] ?? 'ativo')==='ativo') { throw new RuntimeException('A pessoa já possui certificado ativo neste nível.'); }
            if ($comparison < 0) {
                if (empty($data['confirmar_rebaixamento']) || $notes === '') {
                    throw new RuntimeException('Para rebaixar o nível, confirme expressamente a decisão e informe uma justificativa técnica.');
                }
                $movement = 'rebaixamento';
            } else {
                $movement = 'evolucao';
            }
        }

        $evaluationStmt = $pdo->prepare('INSERT INTO avaliacoes_fisicas
            (pessoa_id, modalidade_id, data_avaliacao, situacao, nivel_modalidade_id, observacoes, validado_por_conta_id)
            VALUES (:pessoa, :modalidade, :data, "apto", :nivel, :observacoes, :conta)');
        $evaluationStmt->execute([
            ':pessoa' => $personId, ':modalidade' => $modalityId,
            ':data' => (string) ($booking['data_agendada'] ?? date('Y-m-d H:i:s')),
            ':nivel' => $level !== null ? (int) $level['id'] : null,
            ':observacoes' => $notes !== '' ? $notes : null, ':conta' => $accountId,
        ]);
        $evaluationId = (int) $pdo->lastInsertId();

        if ($level !== null) {
            if ($current !== null) {
                $pdo->prepare("UPDATE certificados_nivel_modalidade SET status = 'inativo' WHERE id = :id LIMIT 1")
                    ->execute([':id' => (int) $current['id']]);
            }
            $certificateStmt = $pdo->prepare('INSERT INTO certificados_nivel_modalidade
                (pessoa_id, modalidade_id, nivel_modalidade_id, status, validado_por_conta_id, observacoes, tipo_movimentacao, nivel_anterior_id, avaliacao_fisica_id)
                VALUES (:pessoa, :modalidade, :nivel, "ativo", :conta, :observacoes, :movimento, :nivel_anterior, :avaliacao)');
            $certificateStmt->execute([
                ':pessoa' => $personId, ':modalidade' => $modalityId, ':nivel' => (int) $level['id'],
                ':conta' => $accountId, ':observacoes' => $notes !== '' ? $notes : null,
                ':movimento' => $movement, ':nivel_anterior' => $current !== null ? (int) $current['nivel_modalidade_id'] : null,
                ':avaliacao' => $evaluationId,
            ]);
        }

        AuditLogService::record('avaliacao_modalidade.registrada', 'avaliacoes_fisicas', $evaluationId, [
            'pessoa_id' => $personId, 'modalidade_id' => $modalityId,
            'nivel_anterior' => $current['slug'] ?? null, 'nivel_novo' => $level['slug'] ?? null,
            'movimentacao' => $level !== null ? $movement : 'apto_sem_certificado', 'conta_id' => $accountId,
        ]);
    }

    /**
     * Informa se o agendamento ja pode receber marcacao de chamada.
     */
    private function canManageBookingAttendance(array $booking, ?DateTimeImmutable $now = null): bool
    {
        $status = (string) ($booking['status'] ?? '');

        if ($status === 'cancelado') {
            return false;
        }

        $dateTime = trim((string) ($booking['data_agendada'] ?? ''));

        if ($dateTime === '') {
            return false;
        }

        try {
            $bookingDate = new DateTimeImmutable($dateTime);
        } catch (\Throwable $e) {
            return false;
        }

        $now = $now ?? new DateTimeImmutable();

        return $now >= $bookingDate;
    }

    /**
     * Enriquece os agendamentos administrativos com campos derivados.
     */
    private function hydrateManagementBookingsRows(array $rows): array
    {
        $now = new DateTimeImmutable();
        $pdo = Database::connection();
        $levelStmt = $pdo->prepare("SELECT nm.slug, nm.nome FROM certificados_nivel_modalidade cnm INNER JOIN niveis_modalidade nm ON nm.id=cnm.nivel_modalidade_id WHERE cnm.pessoa_id=:pessoa AND cnm.modalidade_id=:modalidade AND cnm.status='ativo' ORDER BY cnm.id DESC LIMIT 1");

        foreach ($rows as &$row) {
            $row['idade'] = calculate_age($row['data_nascimento'] ?? null);
            $row['condicoes'] = $this->formatDeclaredConditionsSummary($row);
            $row['publico_alvo_label'] = $this->formatBookingTargetLabel((string) ($row['publico_alvo'] ?? 'geral'));
            $row['status_label'] = $this->formatBookingStatusLabel((string) ($row['status'] ?? ''));
            $row['chamada_liberada'] = $this->canManageBookingAttendance($row, $now);
            $row['status_sigla'] = $this->formatBookingStatusShortLabel((string) ($row['status'] ?? ''));
            $levelStmt->execute([':pessoa' => (int) ($row['pessoa_id'] ?? 0), ':modalidade' => (int) ($row['modalidade_id'] ?? 0)]);
            $currentLevel = $levelStmt->fetch(PDO::FETCH_ASSOC) ?: null;
            $row['nivel_atual_slug'] = (string) ($currentLevel['slug'] ?? '');
            $row['nivel_atual_nome'] = (string) ($currentLevel['nome'] ?? 'Sem certificado de nível');
            $row['telefone_whatsapp'] = (string) (!empty($row['vinculo_responsavel_id']) ? ($row['responsavel_whatsapp'] ?? '') : ($row['telefone_whatsapp'] ?? ''));
            $phoneDigits = preg_replace('/\D+/', '', (string) $row['telefone_whatsapp']) ?: '';
            if ($phoneDigits !== '' && !str_starts_with($phoneDigits, '55')) {
                $phoneDigits = '55' . $phoneDigits;
            }
            $row['whatsapp_url'] = $phoneDigits !== '' ? 'https://wa.me/' . $phoneDigits : '';
        }
        unset($row);

        return $rows;
    }

    /**
     * Resolve o intervalo visivel solicitado pelo FullCalendar administrativo.
     *
     * @return array{start: DateTimeImmutable, end: DateTimeImmutable}
     */
    private function resolveAdminCalendarRange(string $rangeStart, string $rangeEnd): array
    {
        try {
            $start = $rangeStart !== '' ? new DateTimeImmutable($rangeStart) : null;
        } catch (\Throwable $e) {
            $start = null;
        }

        try {
            $end = $rangeEnd !== '' ? new DateTimeImmutable($rangeEnd) : null;
        } catch (\Throwable $e) {
            $end = null;
        }

        if (!$start instanceof DateTimeImmutable || !$end instanceof DateTimeImmutable || $end <= $start) {
            $today = new DateTimeImmutable('today');
            $start = $today->modify('monday this week')->setTime(0, 0, 0);
            $end = $start->modify('+14 day');
        }

        return [
            'start' => $start,
            'end' => $end,
        ];
    }

    /** Indexa as ocorrências semanais que possuem ao menos um agendamento. */
    private function loadBookedWeeklyScheduleOccurrences(DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $stmt = Database::connection()->prepare('
            SELECT DISTINCT horario_semanal_id, data_agendada
            FROM agendamentos
            WHERE data_agendada >= :data_inicio
              AND data_agendada < :data_fim
        ');
        $stmt->execute([
            ':data_inicio' => $start->format('Y-m-d H:i:s'),
            ':data_fim' => $end->format('Y-m-d H:i:s'),
        ]);

        $occurrences = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $date = trim((string) ($row['data_agendada'] ?? ''));

            if ($date !== '') {
                $occurrences[(int) ($row['horario_semanal_id'] ?? 0) . '|' . $date] = true;
            }
        }

        return $occurrences;
    }

    /** Carrega uma ocorrência por horário/data usando seu retrato histórico. */
    private function loadBookingSnapshotOccurrences(int $locationId, int $modalityId, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $stmt = Database::connection()->prepare('SELECT a.horario_semanal_id, a.data_agendada,
                COALESCE(a.horario_fim_snapshot, hs.hora_fim) AS hora_fim,
                COALESCE(a.tipo_horario_snapshot, hs.tipo_horario) AS tipo_horario,
                COALESCE(a.local_nome_snapshot, lt.apelido_local, lt.nome_local) AS local_nome,
                COALESCE(a.espaco_nome_snapshot, et.nome) AS espaco_nome,
                COALESCE(a.modalidade_nome_snapshot, m.nome) AS modalidade_nome
            FROM agendamentos a
            INNER JOIN horarios_semanais hs ON hs.id=a.horario_semanal_id
            INNER JOIN locais_treino lt ON lt.id=hs.local_treino_id
            INNER JOIN espacos_treino et ON et.id=hs.espaco_treino_id
            INNER JOIN modalidades m ON m.id=hs.modalidade_id
            WHERE a.data_agendada>=:inicio AND a.data_agendada<:fim
              AND COALESCE(a.local_treino_id_snapshot,hs.local_treino_id)=:local
              AND COALESCE(a.modalidade_id_snapshot,hs.modalidade_id)=:modalidade
            GROUP BY a.horario_semanal_id, a.data_agendada, hora_fim, tipo_horario, local_nome, espaco_nome, modalidade_nome');
        $stmt->execute([':inicio' => $start->format('Y-m-d H:i:s'), ':fim' => $end->format('Y-m-d H:i:s'),
            ':local' => $locationId, ':modalidade' => $modalityId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Gera as ocorrências do calendário administrativo dentro do intervalo visível.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildAdminCalendarOccurrencesForRange(array $schedule, DateTimeImmutable $rangeStart, DateTimeImmutable $rangeEnd, DateTimeImmutable $today): array
    {
        $events = [];
        $cursor = $rangeStart->setTime(0, 0, 0);
        $lastDay = $rangeEnd->modify('-1 day')->setTime(0, 0, 0);
        $weekday = (int) ($schedule['dia_semana'] ?? 0);
        try {
            $createdAt = new DateTimeImmutable((string) ($schedule['created_at'] ?? ''));
        } catch (\Throwable $e) {
            $createdAt = $today;
        }

        $createdDate = $createdAt->setTime(0, 0, 0);
        while ($cursor <= $lastDay) {
            $isoWeekday = (int) $cursor->format('N');

            if ($isoWeekday !== $weekday) {
                $cursor = $cursor->modify('+1 day');
                continue;
            }

            if ($cursor < $createdDate) {
                $cursor = $cursor->modify('+1 day');
                continue;
            }

            $events[] = $this->buildAdminCalendarEvent(
                $schedule,
                $cursor->format('Y-m-d') . ' ' . (string) ($schedule['hora_inicio'] ?? '00:00:00'),
                $cursor->format('Y-m-d') . ' ' . (string) ($schedule['hora_fim'] ?? '00:00:00')
            );

            $cursor = $cursor->modify('+1 day');
        }

        return $events;
    }

    /**
     * Resolve a data-limite historica para um horário atualmente inativo.
     */
    private function resolveInactiveScheduleBoundary(array $schedule): ?DateTimeImmutable
    {
        if ((int) ($schedule['ativo'] ?? 0) === 1) {
            return null;
        }

        $rawDate = trim((string) ($schedule['data_inativacao'] ?? ''));

        if ($rawDate === '') {
            return new DateTimeImmutable('today');
        }

        try {
            return (new DateTimeImmutable($rawDate))->setTime(0, 0, 0);
        } catch (\Throwable $e) {
            return new DateTimeImmutable('today');
        }
    }

    /**
     * Monta um evento do FullCalendar administrativo.
     *
     * @param array<string, mixed> $schedule
     * @return array<string, mixed>
     */
    private function buildAdminCalendarEvent(array $schedule, string $startDateTime, string $endDateTime): array
    {
        $classNames = [];

        if ((int) ($schedule['ativo'] ?? 0) !== 1) {
            $classNames[] = 'admin-agenda-event-inactive';
        }

        return [
            'id' => (string) ($schedule['id'] ?? ''),
            'title' => (string) ($schedule['modalidade_nome'] ?? '') . ' - ' . ucfirst((string) ($schedule['tipo_horario'] ?? ''))
                . ((int) ($schedule['ativo'] ?? 0) !== 1 ? ' (INATIVO)' : ''),
            'start' => str_replace(' ', 'T', $startDateTime),
            'end' => str_replace(' ', 'T', $endDateTime),
            'classNames' => $classNames,
            'extendedProps' => [
                'occurrence_start' => $startDateTime,
                'local' => (string) ($schedule['local_nome'] ?? ''),
                'espaco' => (string) ($schedule['espaco_nome'] ?? ''),
                'modalidade' => (string) ($schedule['modalidade_nome'] ?? ''),
                'tipo_horario' => (string) ($schedule['tipo_horario'] ?? ''),
                'horario_ativo' => (int) ($schedule['ativo'] ?? 0) === 1,
            ],
        ];
    }

    /**
     * Carrega horários especiais para o FullCalendar administrativo.
     *
     * @return array<int, array<string, mixed>>
     */
    private function loadSpecialSchedulesForManagementCalendar(int $locationId, int $modalityId, DateTimeImmutable $start, DateTimeImmutable $end): array
    {
        $pdo = Database::connection();
        $sql = '
            SELECT
                ah.id,
                ah.titulo,
                ah.descricao,
                ah.data_inicio,
                ah.data_fim,
                ah.idade_minima,
                ah.idade_maxima,
                ah.criterio_faixa_etaria,
                ah.vagas_geral,
                ah.vagas_pcd,
                ah.vagas_plm,
                ah.vagas_pvs,
                ah.data_publicacao_inicio,
                ah.data_publicacao_fim,
                ah.imagem_url,
                ah.url_destino,
                ah.rotulo_acao,
                ah.ativo,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome,
                et.nome AS espaco_nome,
                m.nome AS modalidade_nome
            FROM agenda_horarios_especiais ah
            LEFT JOIN locais_treino lt ON lt.id = ah.local_treino_id
            LEFT JOIN espacos_treino et ON et.id = ah.espaco_treino_id
            LEFT JOIN modalidades m ON m.id = ah.modalidade_id
            WHERE NOT (:range_end <= ah.data_inicio OR :range_start >= ah.data_fim)
        ';
        $params = [
            ':range_start' => $start->format('Y-m-d H:i:s'),
            ':range_end' => $end->format('Y-m-d H:i:s'),
        ];

        if ($locationId > 0) {
            $sql .= ' AND ah.local_treino_id = :local_treino_id';
            $params[':local_treino_id'] = $locationId;
        }

        if ($modalityId > 0) {
            $sql .= ' AND ah.modalidade_id = :modalidade_id';
            $params[':modalidade_id'] = $modalityId;
        }

        $sql .= ' ORDER BY ah.data_inicio ASC, ah.id ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $events = [];

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $classNames = ['agenda-special-event'];

            if ((int) ($row['ativo'] ?? 0) !== 1) {
                $classNames[] = 'admin-agenda-event-inactive';
            }

            $events[] = [
                'id' => 'special-schedule-' . (string) ($row['id'] ?? ''),
                'title' => (string) ($row['titulo'] ?? 'Horário especial'),
                'start' => str_replace(' ', 'T', (string) ($row['data_inicio'] ?? '')),
                'end' => str_replace(' ', 'T', (string) ($row['data_fim'] ?? '')),
                'classNames' => $classNames,
                'extendedProps' => [
                    'is_special' => true,
                    'special_schedule_id' => (int) ($row['id'] ?? 0),
                    'occurrence_start' => (string) ($row['data_inicio'] ?? ''),
                    'local' => (string) ($row['local_nome'] ?? ''),
                    'espaco' => (string) ($row['espaco_nome'] ?? ''),
                    'modalidade' => (string) ($row['modalidade_nome'] ?? ''),
                    'tipo_horario' => 'horário especial',
                    'idade_minima' => (int) ($row['idade_minima'] ?? 0),
                    'idade_maxima' => (int) ($row['idade_maxima'] ?? 120),
                    'criterio_faixa_etaria' => normalize_age_rule_mode((string) ($row['criterio_faixa_etaria'] ?? 'idade_exata')),
                    'special_description' => (string) ($row['descricao'] ?? ''),
                    'special_image_url' => (string) ($row['imagem_url'] ?? ''),
                    'special_cta_url' => (string) ($row['url_destino'] ?? ''),
                    'special_cta_label' => trim((string) ($row['rotulo_acao'] ?? '')) !== '' ? (string) $row['rotulo_acao'] : 'Abrir detalhes',
                    'vagas_geral' => (int) ($row['vagas_geral'] ?? 0),
                    'vagas_pcd' => (int) ($row['vagas_pcd'] ?? 0),
                    'vagas_plm' => (int) ($row['vagas_plm'] ?? 0),
                    'vagas_pvs' => (int) ($row['vagas_pvs'] ?? 0),
                    'data_publicacao_inicio' => (string) ($row['data_publicacao_inicio'] ?? ''),
                    'data_publicacao_fim' => (string) ($row['data_publicacao_fim'] ?? ''),
                    'ativo' => (int) ($row['ativo'] ?? 0),
                ],
            ];
        }

        return $events;
    }

    /**
     * Resume as condicoes declaradas da pessoa no agendamento.
     */
    private function formatDeclaredConditionsSummary(array $person): string
    {
        $conditions = [];

        if ((int) ($person['eh_pcd'] ?? 0) === 1) {
            $conditions[] = condition_public_label('pcd');
        }

        if ((int) ($person['eh_pvs'] ?? 0) === 1) {
            $conditions[] = condition_public_label('pvs');
        }

        if ((int) ($person['eh_plm'] ?? 0) === 1) {
            $conditions[] = condition_public_label('plm');
        }

        return $conditions !== [] ? implode(', ', $conditions) : '';
    }

    /**
     * Traduz o publico alvo do agendamento para exibicao.
     */
    private function formatBookingTargetLabel(string $target): string
    {
        return match ($target) {
            'pcd' => condition_public_label('pcd'),
            'plm' => condition_public_label('plm'),
            'pvs' => condition_public_label('pvs'),
            default => 'Geral',
        };
    }

    /**
     * Traduz o status do agendamento para exibicao.
     */
    private function formatBookingStatusLabel(string $status): string
    {
        return match ($status) {
            'agendado' => 'Agendado',
            'presente' => 'Compareceu',
            'falta' => 'Ausente',
            'justificado' => 'Justificado',
            'cancelado' => 'Cancelado',
            default => 'Indefinido',
        };
    }

    /**
     * Retorna a sigla visual da chamada administrativa.
     */
    private function formatBookingStatusShortLabel(string $status): string
    {
        return match ($status) {
            'presente' => 'P',
            'falta' => 'X',
            'justificado' => 'J',
            default => '-',
        };
    }

    /**
     * Carrega documentos de um certificado.
     */
    private function loadCertificateDocuments(\PDO $pdo, int $certificateId): array
    {
        $stmt = $pdo->prepare('
            SELECT id, nome_original, caminho_armazenado, mime_type, created_at
            FROM documentos_certificados
            WHERE certificado_pessoa_id = :certificado_pessoa_id
            ORDER BY id ASC
        ');
        $stmt->execute([':certificado_pessoa_id' => $certificateId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Busca postagens ativas do blog.
     */
    public function listPosts(): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->query('
            SELECT pb.*, p.nome_completo AS autor_nome
            FROM postagens_blog pb
            INNER JOIN contas c ON c.id = pb.criado_por_conta_id
            INNER JOIN pessoas p ON p.cpf = c.cpf
            WHERE pb.ativo = 1
            ORDER BY pb.created_at DESC
        ');

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lista horários especiais visiveis em um canal publico.
     */
    public function listPublishedSpecialSchedules(string $channel, int $limit = 6): array
    {
        $column = $channel === 'blog' ? 'publicar_blog' : 'publicar_pagina_inicial';
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                ah.*,
                CASE WHEN NULLIF(TRIM(lt.apelido_local), "") IS NOT NULL
                    THEN CONCAT(lt.apelido_local, " — ", lt.nome_local)
                    ELSE lt.nome_local END AS local_nome,
                et.nome AS espaco_nome,
                m.nome AS modalidade_nome
            FROM agenda_horarios_especiais ah
            LEFT JOIN locais_treino lt ON lt.id = ah.local_treino_id
            LEFT JOIN espacos_treino et ON et.id = ah.espaco_treino_id
            LEFT JOIN modalidades m ON m.id = ah.modalidade_id
            WHERE ah.ativo = 1
              AND ah.' . $column . ' = 1
              AND NOW() BETWEEN ah.data_publicacao_inicio AND ah.data_publicacao_fim
              AND NOW() < ah.data_inicio
            ORDER BY ah.data_inicio ASC, ah.id DESC
            LIMIT :limite
        ');
        $stmt->bindValue(':limite', max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function ensureSpecialScheduleSchema(): void
    {
        // Estrutura gerenciada somente por migrações explícitas.
        return;

        static $ensured = false;

        if ($ensured) {
            return;
        }

        $pdo = Database::connection();
        $oldTable = $pdo->query("SHOW TABLES LIKE 'agenda_eventos_especiais'")->fetchColumn();
        $newTable = $pdo->query("SHOW TABLES LIKE 'agenda_horarios_especiais'")->fetchColumn();

        if ($oldTable && !$newTable) {
            $pdo->exec('RENAME TABLE agenda_eventos_especiais TO agenda_horarios_especiais');
        }

        $oldRegistrationsTable = $pdo->query("SHOW TABLES LIKE 'agenda_eventos_especiais_inscricoes'")->fetchColumn();
        $newRegistrationsTable = $pdo->query("SHOW TABLES LIKE 'agenda_horarios_especiais_inscricoes'")->fetchColumn();

        if ($oldRegistrationsTable && !$newRegistrationsTable) {
            $pdo->exec('RENAME TABLE agenda_eventos_especiais_inscricoes TO agenda_horarios_especiais_inscricoes');
        }

        $columns = [];
        $stmt = $pdo->query('SHOW COLUMNS FROM agenda_horarios_especiais');

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $columns[(string) ($column['Field'] ?? '')] = true;
        }

        $alterations = [];

        if (!isset($columns['criterio_faixa_etaria'])) {
            $alterations[] = 'ADD COLUMN criterio_faixa_etaria ENUM("idade_exata", "ano_nascimento") NOT NULL DEFAULT "idade_exata" AFTER idade_maxima';
        }

        if (!isset($columns['vagas_geral'])) {
            $alterations[] = 'ADD COLUMN vagas_geral INT NOT NULL DEFAULT 9999 AFTER criterio_faixa_etaria';
        }

        if (!isset($columns['vagas_pcd'])) {
            $alterations[] = 'ADD COLUMN vagas_pcd INT NOT NULL DEFAULT 0 AFTER vagas_geral';
        }

        if (!isset($columns['vagas_plm'])) {
            $alterations[] = 'ADD COLUMN vagas_plm INT NOT NULL DEFAULT 0 AFTER vagas_pcd';
        }

        if (!isset($columns['vagas_pvs'])) {
            $alterations[] = 'ADD COLUMN vagas_pvs INT NOT NULL DEFAULT 0 AFTER vagas_plm';
        }

        if ($alterations !== []) {
            $pdo->exec('ALTER TABLE agenda_horarios_especiais ' . implode(', ', $alterations));
        }

        $ensured = true;
    }

    /**
     * Cria uma nova postagem do blog institucional.
     */
    public function createPost(int $accountId, array $data): void
    {
        $title = trim((string) ($data['titulo'] ?? ''));
        $summary = trim((string) ($data['resumo'] ?? ''));
        $content = trim((string) ($data['conteudo'] ?? ''));

        if ($title === '' || $summary === '' || $content === '') {
            throw new RuntimeException('Preencha título, resumo e conteúdo da postagem.');
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            INSERT INTO postagens_blog (titulo, slug, resumo, conteudo, criado_por_conta_id, ativo)
            VALUES (:titulo, :slug, :resumo, :conteudo, :criado_por_conta_id, 1)
        ');
        $stmt->execute([
            ':titulo' => $title,
            ':slug' => slugify($title . '-' . date('YmdHis')),
            ':resumo' => $summary,
            ':conteudo' => $content,
            ':criado_por_conta_id' => $accountId,
        ]);

        AuditLogService::record('blog.postagem_criada', 'postagens_blog', (int) $pdo->lastInsertId(), [
            'titulo' => $title,
        ]);
    }

    /**
     * Desativa uma postagem existente do blog.
     */
    public function deletePost(int $postId): void
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('UPDATE postagens_blog SET ativo = 0, updated_at = NOW() WHERE id = :id');
        $stmt->execute([':id' => $postId]);

        AuditLogService::record('blog.postagem_removida', 'postagens_blog', $postId, []);
    }

    /**
     * Mantem apenas os digitos do cartao SUS.
     */
    private function normalizeNumeroCartaoSus(string $value): string
    {
        return preg_replace('/\D+/', '', trim($value)) ?? '';
    }

}

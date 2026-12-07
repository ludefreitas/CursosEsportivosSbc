<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use PDO;
use RuntimeException;

class ProfileService
{
    private CepService $cepService;
    private ExternalPersonService $externalPersonService;
    private const HEALTH_CERTIFICATE_TYPES = [
        'clinico' => 'Atestado clínico',
        'dermatologico' => 'Atestado dermatológico',
    ];
    private const HEALTH_CERTIFICATE_SERVICE_LOCATIONS = [
        'servico_publico' => 'Serviço público',
        'clinica_particular' => 'Clínica particular',
        'clinica_convenio' => 'Clínica de convênio médico',
    ];

    public function __construct()
    {
        $this->cepService = new CepService();
        $this->externalPersonService = new ExternalPersonService();
    }

    /**
     * Busca a pessoa autenticada.
     */
    public function getAuthenticatedPerson(): ?array
    {
        if (!Auth::check()) {
            return null;
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT c.id AS conta_id, p.*
            FROM contas c
            INNER JOIN pessoas p ON p.cpf = c.cpf
            WHERE c.id = :conta_id
            LIMIT 1
        ');
        $stmt->execute([':conta_id' => Auth::id()]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function authenticatedAccountHasRole(string $roleSlug): bool
    {
        if (!Auth::check() || trim($roleSlug) === '') {
            return false;
        }

        $stmt = Database::connection()->prepare('
            SELECT 1
            FROM conta_papeis cp
            INNER JOIN papeis p ON p.id = cp.papel_id
            WHERE cp.conta_id = :conta_id AND p.slug = :papel
            LIMIT 1
        ');
        $stmt->execute([
            ':conta_id' => Auth::id(),
            ':papel' => trim($roleSlug),
        ]);

        return (bool) $stmt->fetchColumn();
    }

    /**
     * Completa o cadastro principal do próprio responsavel.
     */
    public function completeOwnProfile(array $data): void
    {
        $person = $this->getAuthenticatedPerson();

        if (!$person) {
            throw new RuntimeException('Usuário não autenticado.');
        }

        $bloqueio = $this->getRegistrationBlockForPerson((int) $person['id']);

        if ($bloqueio !== null) {
            throw new RuntimeException($bloqueio['mensagem']);
        }

        $canEditBirthDate = $this->authenticatedAccountHasRole('teacher');
        $birthDate = trim((string) ($canEditBirthDate ? ($data['birth_date'] ?? '') : ($person['data_nascimento'] ?? '')));
        $age = calculate_age($birthDate);

        if ($age === null || $birthDate > date('Y-m-d') || $age < 18) {
            throw new RuntimeException('A conta não possui uma data de nascimento válida de pessoa maior de idade. Procure o suporte para corrigir o cadastro.');
        }

        $data['birth_date'] = $birthDate;

        if (!validar_nome_cadastro((string) ($data['full_name'] ?? ''))) {
            throw new RuntimeException('Informe um nome completo usando apenas letras, espaços, hífen ou apóstrofo.');
        }

        $this->validarSelecaoUnicaCondicao($data);
        $this->validarSexoInformado((string) ($data['sexo'] ?? ''));
        $this->validarResponsaveisInformados($data);
        $this->validarNumeroCartaoSus((string) ($data['numero_cartao_sus'] ?? ''));
        $this->validarTelefoneEmergenciaDiferenteDoResponsavel(
            (string) ($data['emergency_contact_phone'] ?? ''),
            (string) ($data['phone_whatsapp'] ?? '')
        );
        $this->validarWhatsappContraEmergenciasDosDependentes((int) $person['id'], (string) ($data['phone_whatsapp'] ?? ''));
        $this->cepService->validarCepOuFalhar((string) ($data['zip_code'] ?? ''));

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('
                UPDATE pessoas
                SET nome_completo = :nome_completo,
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
                    cadastro_completo = 1,
                    updated_at = NOW()
                WHERE id = :id
            ');
            $stmt->execute($this->mapearDadosPessoa($data, (int) $person['id'], false));

            $this->vincularResponsavel($pdo, (int) $person['id'], (int) $person['id'], 'Vínculo inicial do próprio usuário como seu dependente.');
            $this->externalPersonService->markCpfAsMigrated((string) $person['cpf'], (int) $person['id']);

            $pdo->commit();

            AuditLogService::record('pessoa.cadastro_completo', 'pessoas', (int) $person['id'], [
                'cpf' => $person['cpf'],
                'condicoes_declaradas' => $this->newlyDeclaredConditions($data, $person),
                'condicoes_desmarcadas' => $this->newlyUncheckedConditions($data, $person),
            ]);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Lista dependentes do responsável logado.
     */
    public function listDependents(): array
    {
        $person = $this->getAuthenticatedPerson();

        if (!$person) {
            return [];
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT p.*, vr.id AS vinculo_id
            FROM vinculos_responsaveis vr
            INNER JOIN pessoas p ON p.id = vr.dependente_pessoa_id
            WHERE vr.responsavel_pessoa_id = :responsavel_pessoa_id
              AND vr.data_fim IS NULL
            ORDER BY p.nome_completo
        ');
        $stmt->execute([':responsavel_pessoa_id' => $person['id']]);

        $dependents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return $this->attachHealthCertificatesSummary($dependents);
    }

    /**
     * Cria ou atualiza um dependente do responsável logado.
     */
    public function saveDependent(array $data): array
    {
        $responsible = $this->getAuthenticatedPerson();

        if (!$responsible || (int) $responsible['cadastro_completo'] !== 1) {
            throw new RuntimeException('Complete seu próprio cadastro antes de cadastrar dependentes.');
        }

        $bloqueio = $this->getRegistrationBlockForPerson((int) $responsible['id']);

        if ($bloqueio !== null) {
            throw new RuntimeException($bloqueio['mensagem']);
        }

        $cpf = normalize_cpf((string) ($data['cpf'] ?? ''));
        $birthDate = trim((string) ($data['birth_date'] ?? ''));
        $age = calculate_age($birthDate);
        $data['phone_whatsapp'] = (string) ($responsible['telefone_whatsapp'] ?? '');

        if (!validar_cpf($cpf)) {
            throw new RuntimeException('Informe um CPF válido para o dependente.');
        }

        if ($age === null) {
            throw new RuntimeException('Informe uma data de nascimento válida para o dependente.');
        }

        if (!validar_nome_cadastro((string) ($data['full_name'] ?? ''))) {
            throw new RuntimeException('Informe um nome completo para o dependente usando apenas letras, espaços, hífen ou apóstrofo.');
        }

        $this->validarSelecaoUnicaCondicao($data);
        $this->validarSexoInformado((string) ($data['sexo'] ?? ''));
        $this->validarResponsaveisInformados($data);
        $this->validarNumeroCartaoSus((string) ($data['numero_cartao_sus'] ?? ''));
        $this->validarTelefoneEmergenciaDiferenteDoResponsavel(
            (string) ($data['emergency_contact_phone'] ?? ''),
            (string) ($responsible['telefone_whatsapp'] ?? '')
        );
        $this->cepService->validarCepOuFalhar((string) ($data['zip_code'] ?? ''));

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmtExisting = $pdo->prepare('
                SELECT p.id, p.nome_completo, rp.nome_completo AS nome_responsavel
                FROM pessoas p
                LEFT JOIN vinculos_responsaveis vr ON vr.dependente_pessoa_id = p.id
                LEFT JOIN pessoas rp ON rp.id = vr.responsavel_pessoa_id
                WHERE p.cpf = :cpf
                LIMIT 1
            ');
            $stmtExisting->execute([':cpf' => $cpf]);
            $existingPerson = $stmtExisting->fetch(PDO::FETCH_ASSOC);

            if ($existingPerson) {
                $responsibleName = trim((string) ($existingPerson['nome_responsavel'] ?? ''));
                if ($responsibleName === '') {
                    $responsibleName = trim((string) ($existingPerson['nome_completo'] ?? ''));
                }
                throw new RuntimeException(
                    'Este CPF já está cadastrado no sistema.'
                    . ' Pessoa cadastrada: ' . trim((string) ($existingPerson['nome_completo'] ?? '')) . '.'
                    . ($responsibleName !== '' ? ' Responsável: ' . $responsibleName . '.' : '')
                    . ' Não é possível prosseguir com um novo cadastro para este CPF.'
                );
            }

            $stmtInsert = $pdo->prepare('
                    INSERT INTO pessoas (
                        nome_completo, cpf, sexo, data_nascimento, telefone_whatsapp, email, numero_cartao_sus, cep, logradouro,
                        numero_endereco, complemento, bairro, cidade, uf, contato_emergencia_nome,
                        contato_emergencia_telefone, responsavel1_nome, responsavel1_cpf,
                        responsavel2_nome, responsavel2_cpf, eh_pcd, eh_pvs, eh_plm, cadastro_completo
                    ) VALUES (
                        :nome_completo, :cpf, :sexo, :data_nascimento, :telefone_whatsapp, :email, :numero_cartao_sus, :cep, :logradouro,
                        :numero_endereco, :complemento, :bairro, :cidade, :uf, :contato_emergencia_nome,
                        :contato_emergencia_telefone, :responsavel1_nome, :responsavel1_cpf,
                        :responsavel2_nome, :responsavel2_cpf, :eh_pcd, :eh_pvs, :eh_plm, 1
                    )
            ');
            $stmtInsert->execute($this->mapearDadosPessoa($data, null, true));
            $dependentId = (int) $pdo->lastInsertId();

            $this->vincularResponsavel($pdo, $dependentId, (int) $responsible['id'], 'Cadastro ou atualizacao de dependente pelo responsavel atual.');
            $this->externalPersonService->markCpfAsMigrated($cpf, $dependentId);

            $pdo->commit();

            AuditLogService::record('dependente.salvo', 'pessoas', $dependentId, [
                'responsavel_pessoa_id' => (int) $responsible['id'],
                'cpf' => $cpf,
                'condicoes_declaradas' => $this->newlyDeclaredConditions($data),
            ]);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        return $this->getManagedDependent($dependentId);
    }

    /**
     * Busca um dependente vinculado ao responsavel autenticado.
     */
    public function getManagedDependent(int $personId): array
    {
        $responsible = $this->getAuthenticatedPerson();

        if (!$responsible) {
            throw new RuntimeException('Usuário não autenticado.');
        }

        if ($personId <= 0) {
            throw new RuntimeException('Dependente inválido.');
        }

        if ($personId===(int)$responsible['id']) return $this->attachHealthCertificatesSummary([$responsible])[0];

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT p.*, vr.id AS vinculo_id
            FROM vinculos_responsaveis vr
            INNER JOIN pessoas p ON p.id = vr.dependente_pessoa_id
            WHERE vr.responsavel_pessoa_id = :responsavel_pessoa_id
              AND p.id = :pessoa_id
            LIMIT 1
        ');
        $stmt->execute([
            ':responsavel_pessoa_id' => (int) $responsible['id'],
            ':pessoa_id' => $personId,
        ]);
        $dependent = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$dependent) {
            throw new RuntimeException('A pessoa selecionada não está vinculada a sua conta.');
        }

        $dependents = $this->attachHealthCertificatesSummary([$dependent]);

        if (!isset($dependents[0])) {
            throw new RuntimeException('Não foi possível carregar os atestados deste dependente.');
        }

        return $dependents[0];
    }

    /**
     * Atualiza um dependente vinculado ao responsável autenticado.
     */
    public function updateManagedDependent(int $personId, array $data): array
    {
        $responsible = $this->getAuthenticatedPerson();

        if (!$responsible || (int) $responsible['cadastro_completo'] !== 1) {
            throw new RuntimeException('Complete seu próprio cadastro antes de editar dependentes.');
        }

        $bloqueio = $this->getRegistrationBlockForPerson((int) $responsible['id']);

        if ($bloqueio !== null) {
            throw new RuntimeException($bloqueio['mensagem']);
        }

        $dependent = $this->getManagedDependent($personId);
        if ($personId === (int) $responsible['id']) {
            $this->completeOwnProfile($data);
            return $this->getManagedDependent($personId);
        }
        $birthDate = trim((string) ($dependent['data_nascimento'] ?? ''));

        if ($this->authenticatedAccountHasRole('teacher')) {
            $birthDate = trim((string) ($data['birth_date'] ?? ''));
            if (calculate_age($birthDate) === null || $birthDate > date('Y-m-d')) {
                throw new RuntimeException('Informe uma data de nascimento válida para o dependente.');
            }
        }

        if (!validar_nome_cadastro((string) ($data['full_name'] ?? ''))) {
            throw new RuntimeException('Informe um nome completo para o dependente usando apenas letras, espaços, hífen ou apóstrofo.');
        }

        $this->validarSelecaoUnicaCondicao($data);
        $this->validarSexoInformado((string) ($data['sexo'] ?? ''));
        $this->validarResponsaveisInformados($data);
        $this->validarNumeroCartaoSus((string) ($data['numero_cartao_sus'] ?? ''));
        $this->validarTelefoneEmergenciaDiferenteDoResponsavel(
            (string) ($data['emergency_contact_phone'] ?? ''),
            (string) ($responsible['telefone_whatsapp'] ?? '')
        );
        $this->cepService->validarCepOuFalhar((string) ($data['zip_code'] ?? ''));

        $stmt = Database::connection()->prepare('
            UPDATE pessoas
            SET nome_completo = :nome_completo,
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
                cadastro_completo = 1,
                updated_at = NOW()
            WHERE id = :id
        ');
        $stmt->execute([
            ':id' => (int) $dependent['id'],
            ':nome_completo' => normalize_nome_completo((string) ($data['full_name'] ?? '')),
            ':sexo' => trim((string) ($data['sexo'] ?? '')),
            ':data_nascimento' => $birthDate,
            ':telefone_whatsapp' => trim((string) ($responsible['telefone_whatsapp'] ?? '')),
            ':email' => trim((string) ($data['email'] ?? '')),
            ':numero_cartao_sus' => $this->normalizeNumeroCartaoSus((string) ($data['numero_cartao_sus'] ?? '')) ?: null,
            ':cep' => normalize_cep((string) ($data['zip_code'] ?? '')),
            ':logradouro' => trim((string) ($data['street'] ?? '')),
            ':numero_endereco' => trim((string) ($data['address_number'] ?? '')),
            ':complemento' => trim((string) ($data['address_complement'] ?? '')),
            ':bairro' => trim((string) ($data['neighborhood'] ?? '')),
            ':cidade' => trim((string) ($data['city'] ?? '')),
            ':uf' => strtoupper(trim((string) ($data['state'] ?? ''))),
            ':contato_emergencia_nome' => trim((string) ($data['emergency_contact_name'] ?? '')),
            ':contato_emergencia_telefone' => trim((string) ($data['emergency_contact_phone'] ?? '')),
            ':responsavel1_nome' => trim((string) ($data['responsavel1_nome'] ?? '')) ?: null,
            ':responsavel1_cpf' => normalize_cpf((string) ($data['responsavel1_cpf'] ?? '')) ?: null,
            ':responsavel2_nome' => trim((string) ($data['responsavel2_nome'] ?? '')) ?: null,
            ':responsavel2_cpf' => normalize_cpf((string) ($data['responsavel2_cpf'] ?? '')) ?: null,
            ':eh_pcd' => (int) (($data['eh_pcd'] ?? 0) === '1' || (int) ($data['eh_pcd'] ?? 0) === 1 ? 1 : 0),
            ':eh_pvs' => (int) (($data['eh_pvs'] ?? 0) === '1' || (int) ($data['eh_pvs'] ?? 0) === 1 ? 1 : 0),
            ':eh_plm' => (int) (($data['eh_plm'] ?? 0) === '1' || (int) ($data['eh_plm'] ?? 0) === 1 ? 1 : 0),
        ]);

        $this->externalPersonService->markCpfAsMigrated((string) $dependent['cpf'], (int) $dependent['id']);

        AuditLogService::record('dependente.atualizado', 'pessoas', (int) $dependent['id'], [
            'responsavel_pessoa_id' => (int) $responsible['id'],
            'cpf' => (string) $dependent['cpf'],
            'condicoes_declaradas' => $this->newlyDeclaredConditions($data, $dependent),
            'condicoes_desmarcadas' => $this->newlyUncheckedConditions($data, $dependent),
        ]);

        return $this->getManagedDependent((int) $dependent['id']);
    }

    /**
     * Transfere um dependente para outro responsavel existente.
     */
    public function lookupTransferResponsible(int $dependentId,string $cpf): array
    {
        $responsible=$this->getAuthenticatedPerson();
        if (!$responsible) throw new RuntimeException('Faça login para continuar.');
        if ($dependentId<=0) throw new RuntimeException('Selecione primeiro o dependente que deseja transferir.');
        $stmt=Database::connection()->prepare('SELECT id FROM vinculos_responsaveis WHERE dependente_pessoa_id=:person AND responsavel_pessoa_id=:owner AND data_fim IS NULL LIMIT 1');
        $stmt->execute([':person'=>$dependentId,':owner'=>(int)$responsible['id']]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('A pessoa selecionada não está vinculada à sua conta.');
        return (new ResponsibilityTransferService())->lookup($cpf);
    }

    public function transferDependent(array $data): void
    {
        $currentResponsible = $this->getAuthenticatedPerson();

        if (!$currentResponsible) {
            throw new RuntimeException('Usuário não autenticado.');
        }

        $bloqueio = $this->getRegistrationBlockForPerson((int) $currentResponsible['id']);

        if ($bloqueio !== null) {
            throw new RuntimeException($bloqueio['mensagem']);
        }

        $dependentId = (int) ($data['dependent_person_id'] ?? 0);
        $newResponsibleCpf = normalize_cpf((string) ($data['new_responsible_cpf'] ?? ''));
        $reason = trim((string) ($data['reason'] ?? ''));

        if ($dependentId <= 0 || !validar_cpf($newResponsibleCpf) || $reason === '') {
            throw new RuntimeException('Informe dependente, CPF do novo responsável e motivo da alteração.');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $stmtLink = $pdo->prepare('
                SELECT vr.*, p.data_nascimento
                FROM vinculos_responsaveis vr
                INNER JOIN pessoas p ON p.id = vr.dependente_pessoa_id
                WHERE vr.dependente_pessoa_id = :dependente_pessoa_id
                LIMIT 1
            ');
            $stmtLink->execute([':dependente_pessoa_id' => $dependentId]);
            $link = $stmtLink->fetch(PDO::FETCH_ASSOC);

            if (!$link || (int) $link['responsavel_pessoa_id'] !== (int) $currentResponsible['id']) {
                throw new RuntimeException('Apenas o responsável atual pode transferir este dependente.');
            }

            if ((int) $link['dependente_pessoa_id'] === (int) $currentResponsible['id']) {
                throw new RuntimeException('O próprio usuário responsável não pode transferir sua autorresponsabilidade por este formulário.');
            }

            $stmtNewResponsible = $pdo->prepare('
                SELECT p.id, p.nome_completo, p.data_nascimento, p.telefone_whatsapp,
                       p.contato_emergencia_nome, p.contato_emergencia_telefone,
                       c.id AS conta_id
                FROM pessoas p
                INNER JOIN contas c ON c.cpf = p.cpf
                WHERE c.cpf = :cpf AND c.ativo = 1
                LIMIT 1
            ');
            $stmtNewResponsible->execute([':cpf' => $newResponsibleCpf]);
            $newResponsible = $stmtNewResponsible->fetch(PDO::FETCH_ASSOC);

            if (!$newResponsible) {
                throw new RuntimeException('O novo responsável precisa estar cadastrado no sistema.');
            }

            if (is_minor_by_birth_date($newResponsible['data_nascimento'] ?? null) === true) {
                throw new RuntimeException('O novo responsável não pode ser menor de idade.');
            }

            $this->validarTelefoneEmergenciaDiferenteDoResponsavel(
                (string) ($newResponsible['contato_emergencia_telefone'] ?? ''),
                (string) ($newResponsible['telefone_whatsapp'] ?? '')
            );

            $stmtUpdate = $pdo->prepare('
                UPDATE vinculos_responsaveis
                SET responsavel_pessoa_id = :responsavel_pessoa_id,
                    observacoes = :observacoes,
                    conta_criadora_id = :conta_criadora_id,
                    updated_at = NOW()
                WHERE id = :id
            ');
            $stmtUpdate->execute([
                ':responsavel_pessoa_id' => $newResponsible['id'],
                ':observacoes' => $reason,
                ':conta_criadora_id' => Auth::id(),
                ':id' => $link['id'],
            ]);

            $stmtDependentContact = $pdo->prepare('
                UPDATE pessoas
                SET telefone_whatsapp = :telefone_whatsapp,
                    contato_emergencia_nome = :contato_emergencia_nome,
                    contato_emergencia_telefone = :contato_emergencia_telefone,
                    updated_at = NOW()
                WHERE id = :dependente_id
            ');
            $stmtDependentContact->execute([
                ':telefone_whatsapp' => (string) ($newResponsible['telefone_whatsapp'] ?? ''),
                ':contato_emergencia_nome' => (string) ($newResponsible['contato_emergencia_nome'] ?? ''),
                ':contato_emergencia_telefone' => (string) ($newResponsible['contato_emergencia_telefone'] ?? ''),
                ':dependente_id' => $dependentId,
            ]);

            $stmtLog = $pdo->prepare('
                INSERT INTO historico_transferencia_responsavel (
                    dependente_pessoa_id, antigo_responsavel_pessoa_id, novo_responsavel_pessoa_id,
                    observacoes, data_transferencia, conta_criadora_id
                ) VALUES (
                    :dependente_pessoa_id, :antigo_responsavel_pessoa_id, :novo_responsavel_pessoa_id,
                    :observacoes, NOW(), :conta_criadora_id
                )
            ');
            $stmtLog->execute([
                ':dependente_pessoa_id' => $dependentId,
                ':antigo_responsavel_pessoa_id' => $currentResponsible['id'],
                ':novo_responsavel_pessoa_id' => $newResponsible['id'],
                ':observacoes' => $reason,
                ':conta_criadora_id' => Auth::id(),
            ]);

            $pdo->commit();

            AuditLogService::record('dependente.transferido', 'pessoas', $dependentId, [
                'antigo_responsavel_pessoa_id' => (int) $currentResponsible['id'],
                'novo_responsavel_pessoa_id' => (int) $newResponsible['id'],
                'motivo' => $reason,
            ]);
        } catch (\Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /**
     * Monta os dados do modal de atestados de um dependente gerenciado.
     */
    public function getManagedHealthCertificatesData(int $personId): array
    {
        $person = $this->getManagedDependent($personId);
        $records = $this->loadHealthCertificatesIndexedByType((int) $person['id']);
        $importedRecords = $this->loadImportedHealthCertificatesIndexedByType((string) ($person['cpf'] ?? ''));
        $certificates = [];

        foreach (self::HEALTH_CERTIFICATE_TYPES as $slug => $label) {
            $certificate = $records[$slug] ?? null;
            $importedCertificate = $importedRecords[$slug] ?? null;
            $displayRecord = $certificate;
            if ($importedCertificate !== null) {
                $displayRecord = $importedCertificate;
                $displayRecord['novo_em_analise'] = $certificate !== null
                    && ($certificate['status_validacao'] ?? '') === 'pendente'
                    && trim((string) ($certificate['observacao_validacao'] ?? '')) === '';
            }
            $statusMeta = $this->buildHealthCertificateStatusMeta($displayRecord);
            $certificates[] = [
                'slug' => $slug,
                'label' => $label,
                'record' => $certificate,
                'imported_record' => $importedCertificate,
                'status_key' => $statusMeta['key'],
                'status_icon' => $statusMeta['icon'],
                'status_class' => $statusMeta['class'],
                'status_label' => $statusMeta['label'],
                'new_under_review' => $statusMeta['new_under_review'] ?? false,
                'effective_expiry' => $statusMeta['effective_expiry'] ?? null,
            ];
        }

        return [
            'person' => $person,
            'certificates' => $certificates,
            'service_location_options' => self::HEALTH_CERTIFICATE_SERVICE_LOCATIONS,
        ];
    }

    private function loadImportedHealthCertificatesIndexedByType(string $cpf): array
    {
        $cpf = normalize_cpf($cpf);
        if (!validar_cpf($cpf)) return [];
        $stmt = Database::connection()->prepare('SELECT *, "validado" AS status_validacao
            FROM atestados_saude_importados
            WHERE cpf = :cpf AND status_importacao = "ativo"');
        $stmt->execute([':cpf' => $cpf]);
        $indexed = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $indexed[(string) ($row['tipo_atestado'] ?? '')] = $row;
        }
        return $indexed;
    }

    /**
     * Salva os atestados enviados para um dependente gerenciado.
     */
    public function saveManagedHealthCertificates(int $personId, array $data, array $files): array
    {
        $person = $this->getManagedDependent($personId);
        $pdo = Database::connection();
        $existingRecords = $this->loadHealthCertificatesIndexedByType((int) $person['id']);
        $updatedAnything = false;
        $movedFiles = [];
        $oldPathsToDelete = [];

        $pdo->beginTransaction();

        try {
            foreach (self::HEALTH_CERTIFICATE_TYPES as $slug => $label) {
                $file = $files[$slug . '_arquivo'] ?? null;
                $normalized = $this->normalizeSingleUploadedFile($file);
                $issuedAt = trim((string) ($data[$slug . '_data_emissao'] ?? ''));
                $crm = strtoupper(trim((string) ($data[$slug . '_crm_medico'] ?? '')));
                $serviceLocation = trim((string) ($data[$slug . '_local_atendimento'] ?? ''));
                $notes = trim((string) ($data[$slug . '_observacoes'] ?? ''));

                if ($normalized === null) {
                    if (!isset($existingRecords[$slug])) {
                        continue;
                    }
                } else {
                    $updatedAnything = true;
                }

                if ($issuedAt !== '' && !$this->isValidDate($issuedAt)) {
                    throw new RuntimeException('Informe uma data de emissão válida para ' . strtolower($label) . '.');
                }

                if ($crm !== '' && !$this->isValidMedicalCrm($crm)) {
                    throw new RuntimeException('Informe um CRM válido para ' . strtolower($label) . '.');
                }

                if ($serviceLocation !== '' && !isset(self::HEALTH_CERTIFICATE_SERVICE_LOCATIONS[$serviceLocation])) {
                    throw new RuntimeException('Selecione um local de atendimento válido para ' . strtolower($label) . '.');
                }

                $existingRecord = $existingRecords[$slug] ?? null;
                $metadataChanged = $existingRecord !== null && (
                    trim((string) ($existingRecord['data_emissao'] ?? '')) !== $issuedAt
                    || strtoupper(trim((string) ($existingRecord['crm_medico'] ?? ''))) !== $crm
                    || trim((string) ($existingRecord['local_atendimento'] ?? '')) !== $serviceLocation
                    || trim((string) ($existingRecord['observacoes'] ?? '')) !== $notes
                );

                if ($normalized === null && !$metadataChanged) {
                    continue;
                }

                $updatedAnything = true;

                if ($normalized === null && $existingRecord !== null) {
                    $stmt = $pdo->prepare('
                        UPDATE atestados_saude
                        SET data_emissao = :data_emissao,
                            data_emissao_validada = NULL,
                            validade_meses = NULL,
                            crm_medico = :crm_medico,
                            local_atendimento = :local_atendimento,
                            validade_certificado = NULL,
                            status_validacao = "pendente",
                            validado_por_conta_id = NULL,
                            validado_em = NULL,
                            observacoes = :observacoes,
                            observacao_validacao = NULL,
                            updated_at = NOW()
                        WHERE id = :id
                    ');
                    $stmt->execute([
                        ':data_emissao' => $issuedAt !== '' ? $issuedAt : null,
                        ':crm_medico' => $crm !== '' ? $crm : null,
                        ':local_atendimento' => $serviceLocation !== '' ? $serviceLocation : null,
                        ':observacoes' => $notes !== '' ? $notes : null,
                        ':id' => (int) $existingRecord['id'],
                    ]);
                    AuditLogService::record('atestado_saude.atualizado', 'atestados_saude', (int) $existingRecord['id'], [
                        'antes' => $existingRecord,
                        'pessoa_id' => (int) $person['id'],
                        'tipo_atestado' => $slug,
                    ]);
                    continue;
                }

                $validated = $this->validatePdfFile($normalized, $label);

                $storageDirectory = $this->ensureHealthCertificateStorageDirectory((int) $person['id'], $slug);
                $storedFileName = $this->buildStoredPdfFileName((string) $validated['name']);
                $absolutePath = $storageDirectory . DIRECTORY_SEPARATOR . $storedFileName;
                $relativePath = '/uploads/atestados/' . (int) $person['id'] . '/' . $slug . '/' . $storedFileName;

                if (!move_uploaded_file((string) $validated['tmp_name'], $absolutePath)) {
                    throw new RuntimeException('Não foi possível salvar o arquivo de ' . strtolower($label) . '.');
                }

                $movedFiles[] = $absolutePath;

                if (isset($existingRecords[$slug])) {
                    $oldPath = trim((string) ($existingRecords[$slug]['caminho_arquivo'] ?? ''));

                    if ($oldPath !== '') {
                        $oldPathsToDelete[] = $oldPath;
                    }

                    $stmt = $pdo->prepare('
                        UPDATE atestados_saude
                        SET nome_arquivo = :nome_arquivo,
                            caminho_arquivo = :caminho_arquivo,
                            data_emissao = :data_emissao,
                            data_emissao_validada = NULL,
                            validade_meses = NULL,
                            crm_medico = :crm_medico,
                            local_atendimento = :local_atendimento,
                            validade_certificado = NULL,
                            status_validacao = "pendente",
                            validado_por_conta_id = NULL,
                            validado_em = NULL,
                            observacoes = :observacoes,
                            observacao_validacao = NULL,
                            updated_at = NOW()
                        WHERE id = :id
                    ');
                    $stmt->execute([
                        ':nome_arquivo' => (string) $validated['name'],
                        ':caminho_arquivo' => $relativePath,
                        ':data_emissao' => $issuedAt !== '' ? $issuedAt : null,
                        ':crm_medico' => $crm !== '' ? $crm : null,
                        ':local_atendimento' => $serviceLocation !== '' ? $serviceLocation : null,
                        ':observacoes' => $notes !== '' ? $notes : null,
                        ':id' => (int) $existingRecords[$slug]['id'],
                    ]);
                    AuditLogService::record('atestado_saude.documento_atualizado', 'atestados_saude', (int) $existingRecords[$slug]['id'], [
                        'antes' => $existingRecords[$slug],
                        'pessoa_id' => (int) $person['id'],
                        'tipo_atestado' => $slug,
                        'novo_arquivo' => (string) $validated['name'],
                    ]);
                } else {
                    $stmt = $pdo->prepare('
                        INSERT INTO atestados_saude (
                            pessoa_id,
                            tipo_atestado,
                            nome_arquivo,
                            caminho_arquivo,
                            data_emissao,
                            data_emissao_validada,
                            validade_meses,
                            crm_medico,
                            local_atendimento,
                            validade_certificado,
                            status_validacao,
                            validado_em,
                            observacoes,
                            observacao_validacao,
                            created_at
                        ) VALUES (
                            :pessoa_id,
                            :tipo_atestado,
                            :nome_arquivo,
                            :caminho_arquivo,
                            :data_emissao,
                            NULL,
                            NULL,
                            :crm_medico,
                            :local_atendimento,
                            NULL,
                            "pendente",
                            NULL,
                            :observacoes,
                            NULL,
                            NOW()
                        )
                    ');
                    $stmt->execute([
                        ':pessoa_id' => (int) $person['id'],
                        ':tipo_atestado' => $slug,
                        ':nome_arquivo' => (string) $validated['name'],
                        ':caminho_arquivo' => $relativePath,
                        ':data_emissao' => $issuedAt !== '' ? $issuedAt : null,
                        ':crm_medico' => $crm !== '' ? $crm : null,
                        ':local_atendimento' => $serviceLocation !== '' ? $serviceLocation : null,
                        ':observacoes' => $notes !== '' ? $notes : null,
                    ]);
                    AuditLogService::record('atestado_saude.criado', 'atestados_saude', (int) $pdo->lastInsertId(), [
                        'pessoa_id' => (int) $person['id'],
                        'tipo_atestado' => $slug,
                        'arquivo' => (string) $validated['name'],
                    ]);
                }
            }

            if (!$updatedAnything) {
                throw new RuntimeException('Envie um PDF novo ou altere os dados declarados de ao menos um atestado.');
            }

            $pdo->commit();
        } catch (\Throwable $e) {
            $pdo->rollBack();

            foreach ($movedFiles as $absolutePath) {
                if (is_file($absolutePath)) {
                    @unlink($absolutePath);
                }
            }

            throw $e;
        }

        foreach ($oldPathsToDelete as $oldPath) {
            $absoluteOldPath = ROOT_PATH . '/public' . $oldPath;

            if (is_file($absoluteOldPath)) {
                @unlink($absoluteOldPath);
            }
        }

        AuditLogService::record('dependente.atestados_atualizados', 'pessoas', (int) $person['id'], [
            'pessoa_id' => (int) $person['id'],
        ]);

        return $this->getManagedHealthCertificatesData((int) $person['id']);
    }

    /**
     * Valida se ao menos um responsavel externo foi informado corretamente.
     */
    private function validarResponsaveisInformados(array $data): void
    {
        $responsavel1Nome = trim((string) ($data['responsavel1_nome'] ?? $data['parent1_name'] ?? ''));
        $responsavel1Cpf = normalize_cpf((string) ($data['responsavel1_cpf'] ?? $data['parent1_cpf'] ?? ''));
        $responsavel2Nome = trim((string) ($data['responsavel2_nome'] ?? $data['parent2_name'] ?? ''));
        $responsavel2Cpf = normalize_cpf((string) ($data['responsavel2_cpf'] ?? $data['parent2_cpf'] ?? ''));
        $contatoEmergenciaNome = trim((string) ($data['emergency_contact_name'] ?? $data['contato_emergencia_nome'] ?? ''));

        if (!validar_nome_pessoa($responsavel1Nome)) {
            throw new RuntimeException('Use apenas letras, espaços, hífen ou apóstrofo no nome do responsável 1.');
        }

        if (!validar_nome_pessoa($responsavel2Nome)) {
            throw new RuntimeException('Use apenas letras, espaços, hífen ou apóstrofo no nome do responsável 2.');
        }

        if (!validar_nome_pessoa($contatoEmergenciaNome)) {
            throw new RuntimeException('Use apenas letras, espaços, hífen ou apóstrofo no nome do contato de emergência.');
        }

        $ok1 = $responsavel1Nome !== '' && validar_cpf($responsavel1Cpf);
        $ok2 = $responsavel2Nome !== '' && validar_cpf($responsavel2Cpf);

        if (!$ok1 && !$ok2) {
            throw new RuntimeException('Informe pelo menos um responsável com nome e CPF válidos.');
        }
    }

    private function validarWhatsappContraEmergenciasDosDependentes(int $responsibleId, string $whatsapp): void
    {
        $digits = preg_replace('/\D+/', '', $whatsapp) ?? '';
        if ($digits === '') return;
        $stmt = Database::connection()->prepare('SELECT p.contato_emergencia_telefone
            FROM vinculos_responsaveis vr
            INNER JOIN pessoas p ON p.id = vr.dependente_pessoa_id
            WHERE vr.responsavel_pessoa_id = :responsible_id AND p.id <> :own_id');
        $stmt->execute([':responsible_id' => $responsibleId, ':own_id' => $responsibleId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $phone) {
            if ($digits === (preg_replace('/\D+/', '', (string) $phone) ?? '')) {
                throw new RuntimeException('O WhatsApp não pode ser igual ao telefone de emergência de nenhum dos seus dependentes. Informe outro número ou atualize primeiro o contato de emergência correspondente.');
            }
        }
    }

    private function validarTelefoneEmergenciaDiferenteDoResponsavel(string $emergencyPhone, string $responsiblePhone): void
    {
        $emergencyDigits = preg_replace('/\D+/', '', $emergencyPhone) ?? '';
        $responsibleDigits = preg_replace('/\D+/', '', $responsiblePhone) ?? '';

        if ($emergencyDigits !== '' && $responsibleDigits !== '' && $emergencyDigits === $responsibleDigits) {
            throw new RuntimeException('O telefone do contato de emergência deve ser diferente do WhatsApp do usuário responsável.');
        }
    }

    /**
     * Garante que no maximo uma condicao especial seja marcada por pessoa.
     */
    private function newlyDeclaredConditions(array $data, array $previous = []): array
    {
        return array_values(array_filter(['pcd', 'pvs', 'plm'], static function (string $slug) use ($data, $previous): bool {
            $key = 'eh_' . $slug;
            return (int) ($data[$key] ?? 0) === 1 && (int) ($previous[$key] ?? 0) !== 1;
        }));
    }

    private function newlyUncheckedConditions(array $data, array $previous): array
    {
        return array_values(array_filter(['pcd', 'pvs', 'plm'], static function (string $slug) use ($data, $previous): bool {
            $key = 'eh_' . $slug;
            return (int) ($previous[$key] ?? 0) === 1 && (int) ($data[$key] ?? 0) !== 1;
        }));
    }

    private function validarSelecaoUnicaCondicao(array $data): void
    {
        $selected = 0;

        foreach (['eh_pcd', 'eh_pvs', 'eh_plm'] as $field) {
            if (($data[$field] ?? null) === '1' || (int) ($data[$field] ?? 0) === 1) {
                $selected++;
            }
        }

        if ($selected > 1) {
            throw new RuntimeException('Selecione somente uma condição entre ' . condition_public_labels() . ' para este cadastro.');
        }
    }

    /**
     * Valida o sexo informado no cadastro de pessoa.
     */
    private function validarSexoInformado(string $sexo): void
    {
        if (!in_array($sexo, ['masculino', 'feminino', 'Sexo não declarado'], true)) {
            throw new RuntimeException('Selecione obrigatoriamente o sexo da pessoa: masculino, feminino ou Sexo não declarado.');
        }
    }

    /**
     * Valida o numero do cartao SUS quando informado.
     */
    private function validarNumeroCartaoSus(string $value): void
    {
        SusCardService::assertOptional($value);
    }

    /**
     * Retorna eventual bloqueio do usuário autenticado.
     */
    public function getRegistrationBlockForAuthenticatedPerson(): ?array
    {
        $person = $this->getAuthenticatedPerson();

        if (!$person) {
            return null;
        }

        return $this->getRegistrationBlockForPerson((int) $person['id']);
    }

    /**
     * Retorna bloqueio operacional de agenda quando existe pessoa vinculada com cadastro incompleto.
     */
    public function getSchedulingBlockForAuthenticatedAccount(): ?array
    {
        $person = $this->getAuthenticatedPerson();

        if (!$person) {
            return null;
        }

        if ((int) ($person['cadastro_completo'] ?? 0) !== 1) {
            return [
                'tipo' => 'proprio_cadastro_incompleto',
                'mensagem' => 'O cadastro de ' . $person['nome_completo'] . ' ainda não está completo. Complete-o antes de fazer agendamentos ou inscrições.',
                'person_id' => (int) $person['id'],
                'nome_pessoa' => (string) $person['nome_completo'],
            ];
        }

        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT p.id, p.nome_completo, p.cadastro_completo
            FROM vinculos_responsaveis vr
            INNER JOIN pessoas p ON p.id = vr.dependente_pessoa_id
            WHERE vr.responsavel_pessoa_id = :responsavel_pessoa_id
            ORDER BY CASE WHEN p.id = :responsavel_ordenacao THEN 0 ELSE 1 END, p.nome_completo
        ');
        $stmt->execute([
            ':responsavel_pessoa_id' => (int) $person['id'],
            ':responsavel_ordenacao' => (int) $person['id'],
        ]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $linkedPerson) {
            if ((int) ($linkedPerson['cadastro_completo'] ?? 0) === 1) {
                continue;
            }

            $isSelf = (int) $linkedPerson['id'] === (int) $person['id'];

            return [
                'tipo' => $isSelf ? 'proprio_cadastro_incompleto' : 'dependente_cadastro_incompleto',
                'mensagem' => $isSelf
                    ? 'O cadastro de ' . $linkedPerson['nome_completo'] . ' ainda não está completo. Complete-o antes de fazer agendamentos ou inscrições.'
                    : 'O cadastro de ' . $linkedPerson['nome_completo'] . ' ainda não está completo. Complete os dados dessa pessoa no seu painel antes de fazer agendamentos ou inscrições.',
                'person_id' => (int) $linkedPerson['id'],
                'nome_pessoa' => (string) $linkedPerson['nome_completo'],
            ];
        }

        return null;
    }

    /**
     * Retorna bloqueio quando a pessoa ainda esta vinculada como dependente de outro responsavel.
     */
    public function getRegistrationBlockForPerson(int $personId): ?array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('
            SELECT
                p.nome_completo,
                vr.responsavel_pessoa_id,
                rp.nome_completo AS nome_responsavel,
                rp.cpf AS cpf_responsavel
            FROM pessoas p
            LEFT JOIN vinculos_responsaveis vr ON vr.dependente_pessoa_id = p.id
            LEFT JOIN pessoas rp ON rp.id = vr.responsavel_pessoa_id
            WHERE p.id = :id
            LIMIT 1
        ');
        $stmt->execute([':id' => $personId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return null;
        }

        $responsavelOutro = !empty($row['responsavel_pessoa_id']) && (int) $row['responsavel_pessoa_id'] !== $personId;

        if (!$responsavelOutro || empty($row['nome_responsavel'])) {
            return null;
        }

        return [
            'tipo' => 'dependente_de_outro_responsavel',
            'mensagem' => 'Seu CPF está cadastrado como dependente de ' . $row['nome_responsavel'] . '. Antes de continuar, esta pessoa precisa transferir a responsabilidade para o seu CPF pelo formulário próprio do sistema.',
            'nome_responsavel' => $row['nome_responsavel'],
            'cpf_responsavel' => $row['cpf_responsavel'],
        ];
    }

    /**
     * Insere ou atualiza o vinculo de responsabilidade do dependente.
     */
    private function vincularResponsavel(\PDO $pdo, int $dependentId, int $responsibleId, string $notes): void
    {
        $stmtLink = $pdo->prepare('
            INSERT INTO vinculos_responsaveis (dependente_pessoa_id, responsavel_pessoa_id, data_inicio, observacoes, conta_criadora_id)
            VALUES (:dependente_pessoa_id, :responsavel_pessoa_id, CURDATE(), :observacoes, :conta_criadora_id)
            ON DUPLICATE KEY UPDATE
                responsavel_pessoa_id = VALUES(responsavel_pessoa_id),
                data_fim = NULL,
                observacoes = VALUES(observacoes),
                conta_criadora_id = VALUES(conta_criadora_id),
                updated_at = NOW()
        ');
        $stmtLink->execute([
            ':dependente_pessoa_id' => $dependentId,
            ':responsavel_pessoa_id' => $responsibleId,
            ':observacoes' => $notes,
            ':conta_criadora_id' => Auth::id(),
        ]);
    }

    /**
     * Monta o payload padrao de pessoa para inserts e updates.
     */
    private function mapearDadosPessoa(array $data, ?int $id = null, bool $includeCpf = false): array
    {
        $payload = [
            ':nome_completo' => normalize_nome_completo((string) ($data['full_name'] ?? $data['nome_completo'] ?? '')),
            ':sexo' => trim((string) ($data['sexo'] ?? '')),
            ':data_nascimento' => trim((string) ($data['birth_date'] ?? '')),
            ':telefone_whatsapp' => trim((string) ($data['phone_whatsapp'] ?? '')),
            ':email' => trim((string) ($data['email'] ?? '')),
            ':numero_cartao_sus' => $this->normalizeNumeroCartaoSus((string) ($data['numero_cartao_sus'] ?? '')) ?: null,
            ':cep' => normalize_cep((string) ($data['zip_code'] ?? '')),
            ':logradouro' => trim((string) ($data['street'] ?? '')),
            ':numero_endereco' => trim((string) ($data['address_number'] ?? '')),
            ':complemento' => trim((string) ($data['address_complement'] ?? '')),
            ':bairro' => trim((string) ($data['neighborhood'] ?? '')),
            ':cidade' => trim((string) ($data['city'] ?? '')),
            ':uf' => strtoupper(trim((string) ($data['state'] ?? ''))),
            ':contato_emergencia_nome' => trim((string) ($data['emergency_contact_name'] ?? '')),
            ':contato_emergencia_telefone' => trim((string) ($data['emergency_contact_phone'] ?? '')),
            ':responsavel1_nome' => trim((string) ($data['responsavel1_nome'] ?? $data['parent1_name'] ?? '')) ?: null,
            ':responsavel1_cpf' => normalize_cpf((string) ($data['responsavel1_cpf'] ?? $data['parent1_cpf'] ?? '')) ?: null,
            ':responsavel2_nome' => trim((string) ($data['responsavel2_nome'] ?? $data['parent2_name'] ?? '')) ?: null,
            ':responsavel2_cpf' => normalize_cpf((string) ($data['responsavel2_cpf'] ?? $data['parent2_cpf'] ?? '')) ?: null,
            ':eh_pcd' => (int) (($data['eh_pcd'] ?? 0) === '1' || (int) ($data['eh_pcd'] ?? 0) === 1 ? 1 : 0),
            ':eh_pvs' => (int) (($data['eh_pvs'] ?? 0) === '1' || (int) ($data['eh_pvs'] ?? 0) === 1 ? 1 : 0),
            ':eh_plm' => (int) (($data['eh_plm'] ?? 0) === '1' || (int) ($data['eh_plm'] ?? 0) === 1 ? 1 : 0),
        ];

        if ($id !== null) {
            $payload[':id'] = $id;
        }

        if ($includeCpf) {
            $payload[':cpf'] = normalize_cpf((string) ($data['cpf'] ?? ''));
        }

        return $payload;
    }

    /**
     * Mantem apenas os digitos do cartao SUS.
     */
    private function normalizeNumeroCartaoSus(string $value): string
    {
        return preg_replace('/\D+/', '', trim($value)) ?? '';
    }

    /**
     * Carrega atestados da pessoa indexados por tipo.
     */
    private function loadHealthCertificatesIndexedByType(int $personId): array
    {
        $stmt = Database::connection()->prepare('
            SELECT *
            FROM atestados_saude
            WHERE pessoa_id = :pessoa_id
            ORDER BY updated_at DESC, created_at DESC, id DESC
        ');
        $stmt->execute([':pessoa_id' => $personId]);
        $indexed = [];

        foreach ($this->attachPreviousHealthCertificates($stmt->fetchAll(PDO::FETCH_ASSOC)) as $row) {
            $slug = (string) ($row['tipo_atestado'] ?? '');

            if ($slug === '' || isset($indexed[$slug])) {
                continue;
            }

            $indexed[$slug] = $row;
        }

        return $indexed;
    }

    /**
     * Normaliza upload simples.
     */
    private function normalizeSingleUploadedFile($file): ?array
    {
        if (!is_array($file) || !isset($file['error'])) {
            return null;
        }

        $error = (int) $file['error'];

        if ($error === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if ($error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Um dos arquivos enviados apresentou erro e não pode ser processado.');
        }

        return $file;
    }

    /**
     * Valida upload de um PDF.
     */
    private function validatePdfFile(array $file, string $label): array
    {
        $tmpName = (string) ($file['tmp_name'] ?? '');

        if ($tmpName === '' || !is_uploaded_file($tmpName)) {
            throw new RuntimeException('Não foi possível validar o arquivo de ' . strtolower($label) . '.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmpName);
        $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));

        if (!in_array($mime, ['application/pdf', 'application/x-pdf'], true) || $extension !== 'pdf') {
            throw new RuntimeException('O arquivo de ' . strtolower($label) . ' precisa estar em PDF.');
        }

        return [
            'name' => (string) ($file['name'] ?? 'atestado.pdf'),
            'tmp_name' => $tmpName,
        ];
    }

    /**
     * Valida o CRM informado no atestado.
     */
    private function isValidMedicalCrm(string $value): bool
    {
        return (bool) preg_match('/^[A-Z]{0,4}\s*\d{4,10}$/', trim($value));
    }

    /**
     * Garante a pasta de armazenamento do atestado.
     */
    private function ensureHealthCertificateStorageDirectory(int $personId, string $type): string
    {
        $directory = ROOT_PATH . '/public/uploads/atestados/' . $personId . '/' . $type;

        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Não foi possível preparar a pasta de armazenamento dos atestados.');
        }

        return $directory;
    }

    /**
     * Monta um nome seguro para PDF enviado.
     */
    private function buildStoredPdfFileName(string $originalName): string
    {
        $base = strtolower(pathinfo($originalName, PATHINFO_FILENAME));
        $base = preg_replace('/[^a-z0-9\-]+/', '-', $base) ?: 'documento';
        $base = trim((string) $base, '-');

        return date('Ymd-His') . '-' . substr(bin2hex(random_bytes(4)), 0, 8) . '-' . $base . '.pdf';
    }

    /**
     * Garante as colunas mais novas do fluxo de atestados de saude.
     */
    private function ensureHealthCertificateSchema(): void
    {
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
     * Anexa um resumo dos atestados a cada dependente da lista.
     */
    private function attachHealthCertificatesSummary(array $dependents): array
    {
        if ($dependents === []) {
            return [];
        }

        $personIds = [];

        foreach ($dependents as $dependent) {
            $personId = (int) ($dependent['id'] ?? 0);

            if ($personId > 0) {
                $personIds[] = $personId;
            }
        }

        if ($personIds === []) {
            return $dependents;
        }

        $recordsByPerson = $this->loadHealthCertificatesSummaryForPeople($personIds);

        foreach ($dependents as $index => $dependent) {
            $personId = (int) ($dependent['id'] ?? 0);
            $summary = [];

            foreach (self::HEALTH_CERTIFICATE_TYPES as $slug => $label) {
                $record = $recordsByPerson[$personId][$slug] ?? null;
                $summary[$slug] = $this->buildHealthCertificateStatusMeta($record, $label);
            }

            $dependents[$index]['health_certificates_summary'] = $summary;
        }

        return $dependents;
    }

    /**
     * Carrega o ultimo atestado de cada tipo para varias pessoas.
     */
    private function loadHealthCertificatesSummaryForPeople(array $personIds): array
    {
        $personIds = array_values(array_unique(array_filter(array_map('intval', $personIds), static fn (int $id): bool => $id > 0)));

        if ($personIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [];

        foreach ($personIds as $index => $personId) {
            $placeholder = ':pessoa_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $personId;
        }

        $stmt = Database::connection()->prepare('
            SELECT *
            FROM atestados_saude
            WHERE pessoa_id IN (' . implode(', ', $placeholders) . ')
            ORDER BY pessoa_id, tipo_atestado, updated_at DESC, created_at DESC, id DESC
        ');
        $stmt->execute($params);

        $indexed = [];

        foreach ($this->attachPreviousHealthCertificates($stmt->fetchAll(PDO::FETCH_ASSOC)) as $row) {
            $personId = (int) ($row['pessoa_id'] ?? 0);
            $slug = (string) ($row['tipo_atestado'] ?? '');

            if ($personId <= 0 || $slug === '' || isset($indexed[$personId][$slug])) {
                continue;
            }

            $indexed[$personId][$slug] = $row;
        }

        $stmtImported = Database::connection()->prepare('SELECT i.*, p.id AS pessoa_id, "validado" AS status_validacao
            FROM atestados_saude_importados i
            INNER JOIN pessoas p ON p.cpf = i.cpf
            WHERE p.id IN (' . implode(', ', $placeholders) . ')
              AND i.status_importacao = "ativo"');
        $stmtImported->execute($params);
        foreach ($stmtImported->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $personId = (int) ($row['pessoa_id'] ?? 0);
            $slug = (string) ($row['tipo_atestado'] ?? '');
            if ($personId > 0 && $slug !== '') {
                // Enquanto não for substituído por validação interna, o legado é o certificado efetivo.
                $current = $indexed[$personId][$slug] ?? null;
                $row['novo_em_analise'] = $current !== null
                    && ($current['status_validacao'] ?? '') === 'pendente'
                    && trim((string) ($current['observacao_validacao'] ?? '')) === '';
                $indexed[$personId][$slug] = $row;
            }
        }

        return $indexed;
    }

    /**
     * Calcula o status visual do atestado.
     */
    private function buildHealthCertificateStatusMeta(?array $record, ?string $label = null): array
    {
        $previous = $record['atestado_anterior'] ?? null;
        if ($previous !== null && ($record['status_validacao'] ?? '') === 'pendente'
            && trim((string) ($record['observacao_validacao'] ?? '')) === '') {
            $meta = $this->buildHealthCertificateStatusMeta($previous, $label);
            $meta['new_under_review'] = true;
            $meta['effective_expiry'] = $previous['validade_certificado'] ?? null;
            return $meta;
        }
        if (!empty($record['novo_em_analise'])) {
            unset($record['novo_em_analise']);
            $meta = $this->buildHealthCertificateStatusMeta($record, $label);
            $meta['new_under_review'] = true;
            $meta['effective_expiry'] = $record['validade_certificado'] ?? null;
            return $meta;
        }
        if ($record === null || (
            ($record['status_validacao'] ?? '') === 'pendente'
            && trim((string) ($record['caminho_arquivo'] ?? '')) === ''
        )) {
            return [
                'key' => 'nao-enviado',
                'class' => 'is-nao-enviado',
                'icon' => '--',
                'label' => 'Não enviado',
                'type_label' => $label ?? 'Atestado',
            ];
        }

        $status = (string) ($record['status_validacao'] ?? '');
        $expiry = trim((string) ($record['validade_certificado'] ?? ''));

        if ($expiry !== '' && in_array($status, ['pendente', 'validado'], true)) {
            try {
                if (new \DateTimeImmutable($expiry) < new \DateTimeImmutable('today')) {
                    return [
                        'key' => 'vencido',
                        'class' => 'is-vencido',
                        'icon' => 'VX',
                        'label' => 'Vencido',
                        'type_label' => $label ?? 'Atestado',
                    ];
                }
            } catch (\Throwable $e) {
            }
        }

        if ($status === 'pendente') {
            // Novos envios limpam a observação; só há pendência após a equipe
            // registrar o que precisa ser corrigido na validação.
            $hasPendingNote = trim((string) ($record['observacao_validacao'] ?? '')) !== '';
            return [
                'key' => $hasPendingNote ? 'pendente' : 'em-analise',
                'class' => 'is-pendente',
                'icon' => $hasPendingNote ? 'AG' : 'AN',
                'label' => $hasPendingNote ? 'Pendente' : 'Em análise',
                'type_label' => $label ?? 'Atestado',
            ];
        }

        if ($status === 'reprovado') {
            return [
                'key' => 'reprovado',
                'class' => 'is-reprovado',
                'icon' => 'RE',
                'label' => 'Reprovado',
                'type_label' => $label ?? 'Atestado',
            ];
        }

        if ($status === 'validado' && $expiry !== '') {
            try {
                $expiryDate = new \DateTimeImmutable($expiry);
                $today = new \DateTimeImmutable('today');
                $warningDate = $today->modify('+30 days');

                if ($expiryDate <= $warningDate) {
                    return [
                        'key' => 'a-vencer',
                        'class' => 'is-a-vencer',
                        'icon' => 'AV',
                        'label' => 'A vencer',
                        'type_label' => $label ?? 'Atestado',
                    ];
                }
            } catch (\Throwable $e) {
            }
        }

        if ($status === 'validado') {
            return [
                'key' => 'validado',
                'class' => 'is-validado',
                'icon' => 'OK',
                'label' => 'Validado',
                'type_label' => $label ?? 'Atestado',
            ];
        }

        return [
            'key' => 'enviado',
            'class' => 'is-enviado',
            'icon' => 'AR',
            'label' => 'Arquivo enviado',
            'type_label' => $label ?? 'Atestado',
        ];
    }

    /** Recupera a validade anterior já registrada na auditoria, sem alterar o banco. */
    private function attachPreviousHealthCertificates(array $records): array
    {
        $ids = [];
        foreach ($records as $record) {
            if (($record['status_validacao'] ?? '') === 'pendente'
                && trim((string) ($record['observacao_validacao'] ?? '')) === ''
                && (int) ($record['id'] ?? 0) > 0) {
                $ids[] = (int) $record['id'];
            }
        }
        if ($ids === []) { return $records; }
        $stmt = Database::connection()->prepare('SELECT entidade_id, tipo_evento, payload_json
            FROM logs_auditoria WHERE tipo_entidade = "atestados_saude"
            AND entidade_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
            AND tipo_evento IN ("atestado_saude.documento_atualizado", "atestado_saude.atualizado", "atestado_saude.validacao_admin_atualizada")
            ORDER BY id DESC');
        $stmt->execute($ids);
        $previous = [];
        $resolved = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $event) {
            $id = (int) $event['entidade_id'];
            if (isset($resolved[$id])) { continue; }
            if ($event['tipo_evento'] === 'atestado_saude.validacao_admin_atualizada') {
                $resolved[$id] = true;
                continue;
            }
            $payload = json_decode((string) $event['payload_json'], true);
            $before = $payload['antes'] ?? null;
            if (is_array($before) && ($before['status_validacao'] ?? '') === 'validado') {
                $previous[$id] = $before;
                $resolved[$id] = true;
            } elseif (is_array($before) && ($before['status_validacao'] ?? '') === 'reprovado') {
                $resolved[$id] = true;
            }
        }
        foreach ($records as &$record) {
            if (isset($previous[(int) ($record['id'] ?? 0)])) {
                $record['atestado_anterior'] = $previous[(int) $record['id']];
            }
        }
        unset($record);
        return $records;
    }

    /**
     * Valida data simples no formato Y-m-d.
     */
    private function isValidDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('Y-m-d', $value);
        return $date instanceof \DateTimeImmutable && $date->format('Y-m-d') === $value;
    }
}

<?php
namespace App\Services;

use App\Core\Database;
use PDO;
use RuntimeException;

class ClassLevelService
{
    public function listClasses(?int $professorId = null): array
    {
        $classes = (new ClassCertificateRuleService())->listClasses($professorId);
        foreach ($classes as &$class) {
            $class['niveis_aceitos'] = self::canonical(normalize_modality_levels($class['niveis_aceitos_json'] ?? null));
            $class['niveis_aceitos_descricao'] = describe_modality_levels($class['niveis_aceitos']);
        }
        unset($class);
        return $classes;
    }

    public function change(int $classId, mixed $levels, mixed $previous, int $actorId, bool $admin): array
    {
        if ($classId < 1) throw new RuntimeException('Informe uma turma válida.');
        $levels = self::validate($levels);
        $previous = self::validate($previous);
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            $lock = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $statement = $pdo->prepare('SELECT id, professor_conta_id, niveis_aceitos_json FROM turmas WHERE id=:id' . $lock);
            $statement->execute([':id' => $classId]);
            $class = $statement->fetch(PDO::FETCH_ASSOC);
            if (!$class) throw new RuntimeException('Turma não encontrada.');
            if (!$admin && (int) $class['professor_conta_id'] !== $actorId) {
                $assigned = $pdo->prepare('SELECT 1 FROM turmas_professores WHERE turma_id=:turma AND professor_conta_id=:professor');
                $assigned->execute([':turma' => $classId, ':professor' => $actorId]);
                if (!$assigned->fetchColumn()) throw new RuntimeException('Você não possui acesso para alterar esta turma.');
            }
            $current = self::canonical(normalize_modality_levels($class['niveis_aceitos_json'] ?? null));
            if ($current !== $previous && $current !== $levels) {
                throw new RuntimeException('Os níveis desta turma foram alterados por outro usuário. Consulte novamente a lista.');
            }
            if ($current !== $levels) {
                $statement = $pdo->prepare('UPDATE turmas SET niveis_aceitos_json=:niveis WHERE id=:id');
                $statement->execute([':niveis' => json_encode($levels), ':id' => $classId]);
                AuditLogService::record('turma_niveis_alterados', 'turma', $classId, [
                    'niveis_anteriores' => $current, 'niveis_novos' => $levels, 'conta_id' => $actorId,
                ]);
            }
            $pdo->commit();
            return ['niveis_aceitos' => $levels, 'niveis_aceitos_json' => json_encode($levels),
                'niveis_aceitos_descricao' => describe_modality_levels($levels)];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    }

    private static function validate(mixed $levels): array
    {
        if (!is_array($levels) || !array_is_list($levels)) throw new RuntimeException('Informe uma lista válida de níveis.');
        $allowed = modality_level_labels();
        foreach ($levels as $level) {
            if (!is_string($level) || !isset($allowed[$level])) throw new RuntimeException('Informe somente níveis válidos.');
        }
        return self::canonical($levels);
    }

    private static function canonical(array $levels): array
    {
        return array_values(array_intersect(array_keys(modality_level_labels()), $levels));
    }
}

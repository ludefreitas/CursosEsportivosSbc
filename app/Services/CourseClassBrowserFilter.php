<?php
namespace App\Services;

final class CourseClassBrowserFilter
{
    public static function staffNames(): array
    {
        $rows = \App\Core\Database::connection()->query('SELECT c.id, p.nome_completo FROM contas c
            INNER JOIN pessoas p ON p.cpf = c.cpf
            WHERE EXISTS (SELECT 1 FROM turmas t WHERE t.professor_conta_id = c.id)
               OR EXISTS (SELECT 1 FROM turmas_professores tp WHERE tp.professor_conta_id = c.id)
               OR EXISTS (SELECT 1 FROM turmas_estagiarios te WHERE te.estagiario_conta_id = c.id)')->fetchAll(\PDO::FETCH_ASSOC);
        return array_column($rows, 'nome_completo', 'id');
    }

    public static function filter(array $classes, string $view, int $seasonId, int $groupId, int $secondaryId, array $staffNames = []): array
    {
        if ($view === 'turmas-professor') {
            return self::filterByStaff($classes, $seasonId, $groupId, $secondaryId, $staffNames);
        }
        $byLocation = $view === 'turmas-locais';
        $primary = $byLocation ? 'local_treino_id' : 'modalidade_id';
        $primaryName = $byLocation ? 'local_nome' : 'modalidade_nome';
        $secondary = $byLocation ? 'modalidade_id' : 'local_treino_id';
        $secondaryName = $byLocation ? 'modalidade_nome' : 'local_nome';
        $groups = $secondaryGroups = $filtered = [];
        foreach ($classes as $class) {
            if ((int) ($class['temporada_id'] ?? 0) !== $seasonId) continue;
            $id = (int) ($class[$primary] ?? 0);
            if ($id > 0) $groups[$id] = (string) ($class[$primaryName] ?? '');
            if ($groupId <= 0 || $id !== $groupId) continue;
            $secondId = (int) ($class[$secondary] ?? 0);
            if ($secondId > 0) $secondaryGroups[$secondId] = (string) ($class[$secondaryName] ?? '');
            if ($secondaryId > 0 && $secondId === $secondaryId) $filtered[] = $class;
        }
        natcasesort($groups);
        natcasesort($secondaryGroups);
        return ['groups' => $groups, 'secondary_groups' => $secondaryGroups, 'classes' => $filtered];
    }

    private static function filterByStaff(array $classes, int $seasonId, int $role, int $accountId, array $names): array
    {
        $groups = $people = $filtered = [];
        foreach ($classes as $class) {
            if ((int) ($class['temporada_id'] ?? 0) !== $seasonId) continue;
            $professors = array_map('intval', (array) ($class['professores_ids'] ?? []));
            $professors[] = (int) ($class['professor_conta_id'] ?? 0);
            $assignments = [1 => array_unique(array_filter($professors)), 2 => array_map('intval', (array) ($class['estagiarios_ids'] ?? []))];
            foreach ([1 => 'Professor', 2 => 'Estagiário'] as $type => $label) {
                if (!empty($assignments[$type])) $groups[$type] = $label;
            }
            foreach (($assignments[$role] ?? []) as $id) {
                if ($id > 0) $people[$id] = (string) ($names[$id] ?? ('Conta [' . $id . ']'));
            }
            if ($accountId > 0 && in_array($accountId, $assignments[$role] ?? [], true)) $filtered[] = $class;
        }
        natcasesort($people);
        return ['groups' => $groups, 'secondary_groups' => $people, 'classes' => $filtered];
    }
}

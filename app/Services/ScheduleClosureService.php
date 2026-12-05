<?php
namespace App\Services;

use App\Core\Database;
use DateTimeImmutable;
use PDO;
use RuntimeException;

final class ScheduleClosureService
{
    public static function validateDates(string $start, string $end): void
    {
        foreach ([$start, $end] as $value) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
            if (!$date || $date->format('Y-m-d') !== $value) throw new RuntimeException('Informe datas válidas para o início e o fim do fechamento.');
        }
        if ($end < $start) throw new RuntimeException('A data final deve ser igual ou posterior à data inicial.');
    }

    public static function status(string $start, string $end, string $today): string
    {
        return $today < $start ? 'programado' : ($today > $end ? 'concluido' : 'em_vigor');
    }

    public function list(int $scheduleId): array
    {
        $stmt = Database::connection()->prepare('SELECT f.*, p.nome_completo AS criado_por_nome FROM fechamentos_horario_semanal f LEFT JOIN contas c ON c.id=f.criado_por_conta_id LEFT JOIN pessoas p ON p.cpf=c.cpf WHERE f.horario_semanal_id=:horario ORDER BY f.data_inicio DESC, f.data_fim DESC, f.id DESC');
        $stmt->execute([':horario' => $scheduleId]);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $today = date('Y-m-d');
        foreach ($items as &$item) $item['situacao'] = self::status($item['data_inicio'], $item['data_fim'], $today);
        return $items;
    }

    public function save(int $scheduleId, int $accountId, array $data, ?int $creatorAccountId = null): void
    {
        $start = trim((string) ($data['data_inicio'] ?? ''));
        $end = trim((string) ($data['data_fim'] ?? ''));
        self::validateDates($start, $end);
        $reason = trim((string) ($data['motivo'] ?? ''));
        if ($reason === '' || mb_strlen($reason) > 1000) throw new RuntimeException('Informe o motivo do fechamento, com até 1.000 caracteres.');
        $id = (int) ($data['id'] ?? 0);
        $pdo = Database::connection();
        $params = [':horario' => $scheduleId, ':inicio' => $start, ':fim' => $end, ':motivo' => $reason];
        if ($id > 0) {
            $this->requireRecord($scheduleId, $id);
            $params[':id'] = $id;
            $stmt = $pdo->prepare('UPDATE fechamentos_horario_semanal SET data_inicio=:inicio, data_fim=:fim, motivo=:motivo WHERE id=:id AND horario_semanal_id=:horario');
        } else {
            $params[':conta'] = $creatorAccountId ?? $accountId;
            $stmt = $pdo->prepare('INSERT INTO fechamentos_horario_semanal (horario_semanal_id, data_inicio, data_fim, motivo, criado_por_conta_id) VALUES (:horario, :inicio, :fim, :motivo, :conta)');
        }
        $stmt->execute($params);
        AuditLogService::record('horario.fechamento_salvo', 'fechamentos_horario_semanal', $id ?: (int) $pdo->lastInsertId(), ['conta_id' => $accountId, 'horario_id' => $scheduleId]);
    }

    private function requireRecord(int $scheduleId, int $id): void
    {
        $stmt = Database::connection()->prepare('SELECT id FROM fechamentos_horario_semanal WHERE id=:id AND horario_semanal_id=:horario');
        $stmt->execute([':id' => $id, ':horario' => $scheduleId]);
        if (!$stmt->fetchColumn()) throw new RuntimeException('Período de fechamento não encontrado neste horário.');
    }

    public function delete(int $scheduleId, int $id, int $accountId): void
    {
        $this->requireRecord($scheduleId, $id);
        $stmt = Database::connection()->prepare('DELETE FROM fechamentos_horario_semanal WHERE id=:id AND horario_semanal_id=:horario');
        $stmt->execute([':id' => $id, ':horario' => $scheduleId]);
        AuditLogService::record('horario.fechamento_excluido', 'fechamentos_horario_semanal', $id, ['conta_id' => $accountId, 'horario_id' => $scheduleId]);
    }

    public function context(array $schedules): array
    {
        $byId = [];
        foreach ($schedules as $schedule) {
            $id = (int) $schedule['id'];
            $byId[$id] = array_intersect_key($schedule, array_flip(['id', 'local_treino_id', 'local_nome', 'espaco_nome', 'modalidade_nome', 'dia_semana', 'hora_inicio', 'hora_fim', 'ativo']));
        }
        $groups = [];
        if ($byId !== []) {
            $stmt = Database::connection()->prepare('SELECT f.*, p.nome_completo AS criado_por_nome FROM fechamentos_horario_semanal f LEFT JOIN contas c ON c.id=f.criado_por_conta_id LEFT JOIN pessoas p ON p.cpf=c.cpf WHERE f.horario_semanal_id IN (' . implode(',', array_fill(0, count($byId), '?')) . ') ORDER BY f.data_inicio DESC, f.data_fim DESC, f.id DESC');
            $stmt->execute(array_keys($byId));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $record) {
                $key = json_encode([$record['data_inicio'], $record['data_fim'], $record['motivo'], (int) $record['criado_por_conta_id']]);
                if (!isset($groups[$key])) $groups[$key] = ['data_inicio'=>$record['data_inicio'], 'data_fim'=>$record['data_fim'], 'motivo'=>$record['motivo'], 'criado_por_nome'=>$record['criado_por_nome'], 'situacao'=>self::status($record['data_inicio'], $record['data_fim'], date('Y-m-d')), 'horarios'=>[], 'registros'=>[]];
                $scheduleId = (int) $record['horario_semanal_id'];
                $groups[$key]['horarios'][$scheduleId] = $byId[$scheduleId];
                $groups[$key]['registros'][] = ['id'=>(int)$record['id'], 'horario_id'=>$scheduleId];
            }
        }
        foreach ($groups as &$group) $group['horarios'] = array_values($group['horarios']);
        unset($group);
        return ['schedules'=>array_values($byId), 'items'=>array_values($groups)];
    }

    public function mutateBatch(array $schedules, int $accountId, array $data): void
    {
        $allowed = array_fill_keys(array_map('intval', array_column($schedules, 'id')), true);
        $selected = json_decode((string) ($data['horarios'] ?? '[]'), true);
        $records = json_decode((string) ($data['registros'] ?? '[]'), true);
        if (!is_array($selected) || !array_is_list($selected) || !is_array($records) || !array_is_list($records)) throw new RuntimeException('Seleção de horários inválida.');
        foreach ($selected as $id) if ((!is_int($id) && (!is_string($id) || !ctype_digit($id))) || (int)$id <= 0) throw new RuntimeException('Seleção de horários inválida.');
        $selected = array_values(array_unique(array_map('intval', $selected)));
        $deleting = ($data['acao'] ?? '') === 'excluir';
        if (!$deleting && $selected === []) throw new RuntimeException('Selecione pelo menos um horário.');
        foreach ($selected as $id) if (!isset($allowed[$id])) throw new RuntimeException('Você não pode gerenciar um dos horários selecionados.');
        $seen = [];
        foreach ($records as $record) {
            if (!is_array($record) || (int)($record['id'] ?? 0) <= 0 || !isset($allowed[(int)($record['horario_id'] ?? 0)]) || isset($seen[(int)$record['id']])) throw new RuntimeException('Período inválido ou sem permissão de acesso.');
            $seen[(int)$record['id']] = true;
        }
        if ($deleting && $records === []) throw new RuntimeException('Selecione um período para excluir.');
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            // Todos os registros são conferidos antes de qualquer alteração do lote.
            foreach ($records as $record) $this->requireRecord((int)$record['horario_id'], (int)$record['id']);
            $creatorAccountId = $accountId;
            if ($records !== []) {
                $author = $pdo->prepare('SELECT criado_por_conta_id FROM fechamentos_horario_semanal WHERE id=:id AND horario_semanal_id=:horario');
                $author->execute([':id'=>(int)$records[0]['id'], ':horario'=>(int)$records[0]['horario_id']]);
                $creatorAccountId = (int)$author->fetchColumn();
            }
            $kept = [];
            foreach ($records as $record) {
                $scheduleId = (int)$record['horario_id'];
                if ($deleting || !in_array($scheduleId, $selected, true)) $this->delete($scheduleId, (int)$record['id'], $accountId);
                else { $this->save($scheduleId, $accountId, array_merge($data, ['id'=>(int)$record['id']])); $kept[$scheduleId] = true; }
            }
            if (!$deleting) foreach ($selected as $scheduleId) if (!isset($kept[$scheduleId])) $this->save($scheduleId, $accountId, array_merge($data, ['id'=>0]), $creatorAccountId);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    public static function loadMap(string $start, string $end): array
    {
        $stmt = Database::connection()->prepare('SELECT horario_semanal_id, data_inicio, data_fim, motivo FROM fechamentos_horario_semanal WHERE data_inicio<=:fim AND data_fim>=:inicio ORDER BY data_inicio DESC, id DESC');
        $stmt->execute([':inicio' => $start, ':fim' => $end]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $map[(int) $row['horario_semanal_id']][] = $row;
        return $map;
    }

    public static function message(array $map, int $scheduleId, string $date): ?string
    {
        $reasons = [];
        foreach ($map[$scheduleId] ?? [] as $period) {
            if ($date >= $period['data_inicio'] && $date <= $period['data_fim']) $reasons[] = (string) $period['motivo'];
        }
        return $reasons === [] ? null : 'A agenda para este horário está temporariamente fechada. Motivo: ' . implode('; ', array_unique($reasons));
    }

    public static function contains(array $map, int $scheduleId, string $date): bool
    {
        foreach ($map[$scheduleId] ?? [] as $period) {
            if ($date >= $period['data_inicio'] && $date <= $period['data_fim']) return true;
        }
        return false;
    }
}

<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use DateTimeImmutable;
use PDO;

class DashboardBookingService
{
    public function listForAccount(int $accountId, int $requestedYear, int $requestedMonth = 0): array
    {
        $scope = ' FROM agendamentos a INNER JOIN pessoas p ON p.id=a.pessoa_id
            INNER JOIN contas c ON c.id=:account_id
            WHERE (p.cpf=c.cpf OR EXISTS (SELECT 1 FROM vinculos_responsaveis vr
                INNER JOIN pessoas pr ON pr.id=vr.responsavel_pessoa_id
                WHERE vr.dependente_pessoa_id=p.id AND pr.cpf=c.cpf AND vr.data_fim IS NULL))';
        return $this->listHistory($scope, [':account_id' => $accountId], $requestedYear, $requestedMonth);
    }

    /** Consulta administrativa; o controlador deve autorizar o acesso antes desta chamada. */
    public function listForPerson(int $personId, int $requestedYear = 0, int $requestedMonth = 0): array
    {
        if ($personId <= 0) throw new \RuntimeException('Selecione uma pessoa válida.');
        $stmt = Database::connection()->prepare('SELECT id, nome_completo FROM pessoas WHERE id = ?');
        $stmt->execute([$personId]);
        $person = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$person) throw new \RuntimeException('Pessoa não encontrada.');
        $history = $this->listHistory(' FROM agendamentos a INNER JOIN pessoas p ON p.id=a.pessoa_id WHERE p.id=:person_id', [':person_id' => $personId], $requestedYear, $requestedMonth);
        $history['person'] = $person;
        foreach ($history['bookings'] as &$booking) $booking['pode_cancelar'] = false;
        unset($booking);
        return $history;
    }

    private function listHistory(string $scope, array $parameters, int $requestedYear, int $requestedMonth): array
    {
        $pdo = Database::connection();
        $stmt = $pdo->prepare('SELECT DISTINCT YEAR(a.data_agendada) AS ano' . $scope);
        $stmt->execute($parameters);
        $years = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        $currentYear = (int) date('Y');
        $year = $requestedYear >= 1900 && $requestedYear <= 9998 ? $requestedYear : $currentYear;
        $years = array_values(array_unique(array_merge($years, [$currentYear, $year])));
        rsort($years, SORT_NUMERIC);
        $month = $requestedMonth >= 1 && $requestedMonth <= 12 ? $requestedMonth : 0;
        // Carrega somente os indicadores; nenhum registro detalhado até a escolha de um mês.
        $stmt = $pdo->prepare('SELECT DISTINCT MONTH(a.data_agendada)' . $scope
            . ' AND a.data_agendada >= :year_start AND a.data_agendada < :year_end');
        $stmt->execute($parameters + [':year_start' => sprintf('%04d-01-01 00:00:00', $year), ':year_end' => sprintf('%04d-01-01 00:00:00', $year + 1)]);
        $monthsWithBookings = array_fill_keys(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), true);
        $visibleBookings = [];
        if ($month > 0) {
            $stmt = $pdo->prepare('SELECT a.*, p.nome_completo,
                COALESCE(a.local_nome_snapshot, (SELECT COALESCE(NULLIF(lt.apelido_local, \'\'),lt.nome_local)
                    FROM horarios_semanais hs INNER JOIN locais_treino lt ON lt.id=hs.local_treino_id WHERE hs.id=a.horario_semanal_id)) AS local_nome,
                COALESCE(a.horario_fim_snapshot, (SELECT hs.hora_fim FROM horarios_semanais hs WHERE hs.id=a.horario_semanal_id)) AS hora_fim'
                . $scope . ' AND a.data_agendada >= :start AND a.data_agendada < :end ORDER BY a.data_agendada DESC, a.id DESC');
            $start = sprintf('%04d-%02d-01 00:00:00', $year, $month);
            $end = (new DateTimeImmutable($start))->modify('+1 month')->format('Y-m-d H:i:s');
            $stmt->execute($parameters + [':start' => $start, ':end' => $end]);
            $now = new DateTimeImmutable();
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $booking) {
                $booking['pode_cancelar'] = self::canCancel($booking, $now);
                $visibleBookings[] = $booking;
            }
        }
        return [
            'years' => $years,
            'year' => $year,
            'month' => $month,
            'monthsWithBookings' => $monthsWithBookings,
            'bookings' => $visibleBookings,
        ];
    }

    public static function canCancel(array $booking, DateTimeImmutable $now): bool
    {
        return ($booking['status'] ?? '') === 'agendado'
            && $now <= (new DateTimeImmutable($booking['data_agendada']))->modify('-2 hours');
    }
}

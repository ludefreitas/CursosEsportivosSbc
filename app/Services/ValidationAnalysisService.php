<?php

namespace App\Services;

use PDO;

/** Regras compartilhadas pelas filas e pelos gráficos de validação. */
final class ValidationAnalysisService
{
    public static function enrich(PDO $pdo, array $certificates, string $entity): array
    {
        if ($certificates === []) return [];
        $isCondition = $entity === 'certificados_pessoa';
        $reviewEvent = $isCondition ? 'certificado.validacao_admin_atualizada' : 'atestado_saude.validacao_admin_atualizada';
        $resetEvents = $isCondition ? ['certificado.documentacao_substituida'] : ['atestado_saude.atualizado', 'atestado_saude.documento_atualizado'];
        $events = array_merge([$reviewEvent], $resetEvents);
        $ids = array_column($certificates, 'id');
        $idSlots = implode(', ', array_fill(0, count($ids), '?'));
        $eventSlots = implode(', ', array_fill(0, count($events), '?'));
        // Só o último evento relevante conta; notificações não alteram a análise.
        $stmt = $pdo->prepare('SELECT l.entidade_id, l.tipo_evento, l.created_at, reset_event.created_at AS enviado_em
            FROM logs_auditoria l
            INNER JOIN (SELECT MAX(id) AS id, MAX(CASE WHEN tipo_evento <> ? THEN id END) AS reset_id FROM logs_auditoria
                WHERE tipo_entidade = ? AND entidade_id IN (' . $idSlots . ')
                  AND tipo_evento IN (' . $eventSlots . ') GROUP BY entidade_id) latest ON latest.id = l.id
            LEFT JOIN logs_auditoria reset_event ON reset_event.id = latest.reset_id');
        $stmt->execute(array_merge([$reviewEvent, $entity], $ids, $events));
        $latest = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $event) $latest[(int) $event['entidade_id']] = $event;
        foreach ($certificates as &$certificate) {
            $event = $latest[(int) $certificate['id']] ?? null;
            $status = (string) ($certificate[$isCondition ? 'status' : 'status_validacao'] ?? 'pendente');
            $analyzed = $event ? $event['tipo_evento'] === $reviewEvent
                : in_array($status, ['validado', 'validado_parcial', 'reprovado'], true);
            $certificate['analise_enviado_em'] = $event['enviado_em'] ?? $certificate['created_at'] ?? null;
            $certificate['analise_status'] = $analyzed ? 'analisado' : 'aguardando_analise';
            $certificate['analisado_em'] = $analyzed ? ($event['created_at'] ?? $certificate['validado_em'] ?? null) : null;
        }
        unset($certificate);
        return $certificates;
    }

}

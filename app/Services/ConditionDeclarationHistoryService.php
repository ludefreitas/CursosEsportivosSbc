<?php

namespace App\Services;

final class ConditionDeclarationHistoryService
{
    /** Recebe eventos do mais recente para o mais antigo, incluindo o desempate por id. */
    public static function summarize(array $events): array
    {
        $declaredDates = $known = $latest = [];
        foreach ($events as $event) {
            $personId = (int) $event['entidade_id'];
            $payload = json_decode((string) ($event['payload_json'] ?? ''), true) ?: [];
            $declared = (array) ($payload['condicoes_declaradas'] ?? []);
            $unchecked = (array) ($payload['condicoes_desmarcadas'] ?? []);
            if ($event['tipo_evento'] === 'admin.pessoa_usuario_alterados') {
                foreach (['pcd', 'pvs', 'plm'] as $slug) {
                    $field = 'eh_' . $slug;
                    $before = (int) ($payload['antes'][$field] ?? 0);
                    $after = (int) ($payload['depois'][$field] ?? 0);
                    if ($before === 1 || $after === 1) $known[$personId][$slug] = true;
                    if (!array_key_exists($field, $payload['antes'] ?? []) || !array_key_exists($field, $payload['depois'] ?? [])) continue;
                    if ($before === 1 && $after === 0) $unchecked[] = $slug;
                    if ($before === 0 && $after === 1) $declared[] = $slug;
                }
            }
            foreach (['declaradas'=>$declared, 'desmarcadas'=>$unchecked] as $change => $slugs) {
                foreach ($slugs as $slug) {
                    if (!in_array($slug, ['pcd', 'pvs', 'plm'], true)) continue;
                    $known[$personId][$slug] = true;
                    $latest[$personId][$slug] ??= ['desmarcada'=>$change === 'desmarcadas', 'data'=>$event['created_at']];
                    if ($change === 'declaradas') $declaredDates[$personId][$slug] ??= $event['created_at'];
                }
            }
        }
        return ['declarations'=>$declaredDates, 'known'=>$known, 'latest'=>$latest];
    }
}

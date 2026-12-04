<section class="content-card">
    <h1>Notificações enviadas do usuário</h1>
    <p class="muted">Histórico filtrado para a pessoa selecionada. <?php echo !empty($history['is_admin']) ? 'Visão administrativa dos envios.' : 'Somente notificações enviadas por você.'; ?></p>
    <?php if (empty($history['items'])) { ?><p>Nenhuma notificação encontrada para este usuário.</p><?php } ?>
    <div class="stack-form">
    <?php foreach ($history['items'] ?? [] as $item) { ?>
        <article class="content-card">
            <h2><?php echo e((string) $item['assunto']); ?></h2>
            <p><?php echo nl2br(e((string) $item['mensagem'])); ?></p>
            <p class="muted">Enviada em <?php echo e(date('d/m/Y H:i:s', strtotime($item['created_at']))); ?> por <?php echo e((string) $item['autor_nome']); ?>.</p>
            <p>Pessoa: <?php echo e(implode(' · ', $item['alunos'])); ?> · <?php echo (int) $item['total_lidas']; ?> leitura(s) · <?php echo (int) $item['total_arquivadas']; ?> arquivada(s)</p>
            <?php foreach ($item['entregas'] ?? [] as $delivery) { ?>
                <p class="muted">Destinatário: <?php echo e((string) ($delivery['destinatario_nome'] ?? '-')); ?> · <?php echo !empty($delivery['visualizada_em']) ? 'Visualizada em ' . e(date('d/m/Y H:i:s', strtotime($delivery['visualizada_em']))) : 'Não visualizada'; ?><?php if (!empty($delivery['arquivada_em'])) { ?> · Arquivada em <?php echo e(date('d/m/Y H:i:s', strtotime($delivery['arquivada_em']))); ?><?php } ?></p>
            <?php } ?>
        </article>
    <?php } ?>
    </div>
    <?php $pagination = $history['pagination']; $page = (int) $pagination['pagina']; ?>
    <div class="hero-actions top-gap">
        <?php if ($page > 1) { ?><a class="btn btn-secondary" href="<?php echo e(url('/notificacoes/historico?pessoa_id=' . $personId . '&pagina=' . ($page - 1))); ?>">Anterior</a><?php } ?>
        <span>Página <?php echo $page; ?> de <?php echo (int) $pagination['paginas']; ?> · <?php echo (int) $pagination['total']; ?> notificação(ões)</span>
        <?php if ($page < (int) $pagination['paginas']) { ?><a class="btn btn-secondary" href="<?php echo e(url('/notificacoes/historico?pessoa_id=' . $personId . '&pagina=' . ($page + 1))); ?>">Próxima</a><?php } ?>
    </div>
</section>

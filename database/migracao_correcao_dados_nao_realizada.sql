-- Executar explicitamente antes de publicar o novo fluxo. Não executar pelo HTTP.
-- Migração para instalações existentes; executar uma única vez, após backup.
ALTER TABLE solicitacoes_correcao_dados
    MODIFY COLUMN status ENUM('recebido', 'em_analise', 'aguardando_documento', 'concluido', 'nao_realizada') NOT NULL DEFAULT 'recebido',
    ADD COLUMN motivo_encerramento TEXT NULL AFTER concluido_em;

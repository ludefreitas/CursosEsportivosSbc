<?php
define('ROOT_PATH', dirname(__DIR__, 2));
require ROOT_PATH . '/app/Helpers/functions.php';
$professorView = ($argv[1] ?? '') === 'professor';
$base = ['pessoa_id'=>1,'nome_completo'=>'Ágata Souza','cpf'=>'12345678901','nome_responsavel'=>'João Lima','tipo_atestado'=>'clinico','tipo_label'=>'Clínico','status_validacao'=>'pendente','analise_status'=>'aguardando_analise','analisado_em'=>null,'caminho_arquivo'=>'/teste.pdf','data_emissao'=>'2026-11-01','documento_enviado_em'=>'2026-11-25','solicitado_em'=>'2026-11-25 10:00:00','crm_medico'=>'54321','local_atendimento_label'=>'Rede pública','pendencia_validacao'=>'Aguardando análise'];
$healthCertificateValidationRows = [
 ['id'=>1]+$base,
 array_replace($base,['id'=>2,'pessoa_id'=>2,'nome_completo'=>'Bruno Santos','cpf'=>'98765432100','nome_responsavel'=>'Maria Silva','tipo_atestado'=>'dermatologico','tipo_label'=>'Dermatológico','status_validacao'=>'reprovado','analise_status'=>'analisado','analisado_em'=>'2026-11-28 12:00:00','caminho_arquivo'=>'','solicitado_em'=>'2026-11-28 11:00:00']),
 array_replace($base,['id'=>3,'pessoa_id'=>3,'nome_completo'=>'Carla Lima','analise_status'=>'analisado','analisado_em'=>'2026-11-28 12:00:00','solicitado_em'=>null])
];
require ROOT_PATH . '/app/Views/admin/partials/health_certificate_validation_panel.php';

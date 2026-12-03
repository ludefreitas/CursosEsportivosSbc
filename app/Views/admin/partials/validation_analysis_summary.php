<?php
$analysisStatus = $analysisCertificate['analise_status'] ?? 'aguardando_analise';
?>
<span>Análise: <strong><?php echo $analysisStatus === 'analisado' ? 'Analisado' : 'Aguardando análise'; ?></strong></span>
<?php if ($analysisStatus === 'analisado') { ?>
<span>Analisado em: <strong><?php echo !empty($analysisCertificate['analisado_em']) ? e(date('d/m/Y H:i', strtotime($analysisCertificate['analisado_em']))) : 'Data não registrada no histórico'; ?></strong></span>
<?php } ?>

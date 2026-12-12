<?php
$bookingMonthNames = [1=>'Janeiro',2=>'Fevereiro',3=>'Março',4=>'Abril',5=>'Maio',6=>'Junho',7=>'Julho',8=>'Agosto',9=>'Setembro',10=>'Outubro',11=>'Novembro',12=>'Dezembro'];
$bookingAdminPerson = $bookingAdminPerson ?? null;
$bookingPersonEndpoint = $bookingPersonEndpoint ?? url('/admin/pessoas/agendamentos');
$bookingSeason = (int) ($_GET['temporada_inscricoes'] ?? 0);
$bookingFilterUrl = static function (int $year, int $month = 0) use ($bookingSeason, $bookingAdminPerson, $bookingPersonEndpoint): string {
    if ($bookingAdminPerson !== null) return $bookingPersonEndpoint . '?' . http_build_query(['id'=>(int)$bookingAdminPerson['id'],'ano_agendamentos'=>$year,'mes_agendamentos'=>$month]);
    return url('/dashboard') . '?' . http_build_query(array_filter(['ano_agendamentos'=>$year,'mes_agendamentos'=>$month,'temporada_inscricoes'=>$bookingSeason])) . '#meus-agendamentos';
};
?>
<section class="content-card" id="<?php echo $bookingAdminPerson !== null ? 'admin-person-booking-history' : 'meus-agendamentos'; ?>">
    <?php if ($bookingAdminPerson === null) { ?><h2>Meus agendamentos e dos meus dependentes</h2><?php } ?>
    <nav class="chips-wrap dashboard-history-filters" data-booking-filter="year" aria-label="Anos dos agendamentos">
        <?php foreach ($bookingHistory['years'] as $filterYear) { ?><a class="chip" href="<?php echo e($bookingFilterUrl($filterYear)); ?>" <?php if ($filterYear === $bookingHistory['year']) { ?>aria-current="page"<?php } ?>><?php echo e((string)$filterYear); ?></a><?php } ?>
    </nav>
    <nav class="chips-wrap dashboard-history-filters" data-booking-filter="month" aria-label="Meses dos agendamentos">
        <a class="chip" href="<?php echo e($bookingFilterUrl($bookingHistory['year'])); ?>" <?php if ($bookingHistory['month'] === 0) { ?>aria-current="page"<?php } ?>>Selecionar mês</a>
        <?php foreach ($bookingMonthNames as $filterMonth => $monthName) { $hasBookings=isset($bookingHistory['monthsWithBookings'][$filterMonth]); ?>
        <a class="chip <?php echo $hasBookings?'booking-month-has-records':'booking-month-empty'; ?>" href="<?php echo e($bookingFilterUrl($bookingHistory['year'],$filterMonth)); ?>" aria-label="<?php echo e($monthName.($hasBookings?' com agendamentos':' sem agendamentos')); ?>" <?php if ($filterMonth === $bookingHistory['month']) { ?>aria-current="page"<?php } ?>><?php echo e($monthName); ?></a>
        <?php } ?>
    </nav>
    <?php if ($bookingHistory['month'] === 0) { ?>
        <p class="muted" role="status">Selecione um mês para consultar os agendamentos.</p>
    <?php } elseif (!$bookingHistory['bookings']) { ?>
        <p class="alert-inline" role="status">Nenhum agendamento em <?php echo e($bookingMonthNames[$bookingHistory['month']]); ?> de <?php echo $bookingHistory['year']; ?>.</p>
    <?php } else { ?>
        <?php if ($bookingAdminPerson === null) { ?><p class="muted">Você pode excluir um agendamento até duas horas antes do início. A exclusão cancela a reserva da vaga.</p><?php } ?>
        <ul class="compact-history-list" aria-label="Agendamentos">
        <?php $weekdays=['domingo','segunda-feira','terça-feira','quarta-feira','quinta-feira','sexta-feira','sábado']; ?>
        <?php foreach ($bookingHistory['bookings'] as $booking) { $date=new DateTimeImmutable($booking['data_agendada']); $status=(string)$booking['status']; ?>
            <li data-booking-history-id="<?php echo (int)$booking['id']; ?>">
                <span><?php echo e($date->format('d/m/Y').' - '.$weekdays[(int)$date->format('w')].' - '.$date->format('H:i').(!empty($booking['hora_fim'])?' às '.substr($booking['hora_fim'],0,5):'').' - '.$booking['nome_completo'].' - '.($booking['local_nome']??'')); ?></span>
                <span class="history-separator" aria-hidden="true"> - </span>
                <?php if ($status==='justificado') { ?><button type="button" class="link-button" data-booking-justification="<?php echo e((string)($booking['justificativa_motivo']??'')); ?>">Ausência justificada</button>
                <?php } else { echo e(match($status){'presente'=>'Compareceu','falta'=>'Faltou','cancelado'=>'Cancelado',default=>'Aguardando chamada'}); } ?>
                <?php if ($bookingAdminPerson===null && $booking['pode_cancelar']) { ?><span class="history-separator" aria-hidden="true"> - </span><form class="compact-history-action" method="POST" action="<?php echo e(url('/agenda/cancelar')); ?>" data-dashboard-cancel-booking="1" data-manual-submit="1"><input type="hidden" name="agendamento_id" value="<?php echo (int)$booking['id']; ?>"><button type="submit" class="link-button">Excluir</button></form><?php } ?>
            </li>
        <?php } ?>
        </ul>
    <?php } ?>
</section>

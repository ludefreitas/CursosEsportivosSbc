(function (window, $) {
    'use strict';
    let request = null, sequence = 0, personId = null, opener = null;
    let filters = { year: 0, month: 0 };
    let endpoint = '/admin/pessoas/agendamentos';
    function close() {
        sequence++;
        if (request) request.abort();
        request = null; personId = null;
        $('#admin-person-bookings-modal').addClass('hidden').attr('aria-hidden', 'true');
        $('#admin-person-bookings-content').removeAttr('aria-busy').empty();
        if (opener && opener.isConnected) opener.focus();
    }
    function load(year, month, focusFilter) {
        const version = ++sequence;
        if (request) request.abort();
        const selectedPerson = personId;
        filters = { year: Number(year) || 0, month: Number(month) || 0 };
        const $content = $('#admin-person-bookings-content').attr('aria-busy', 'true');
        if (!$content.children().length) $content.append($('<p>', { text: 'Carregando agendamentos…', class: 'muted' }));
        request = $.ajax({
            url: window.App.core.buildUrl(endpoint), method: 'GET', dataType: 'json', cache: false,
            data: { id: selectedPerson, ano_agendamentos: filters.year, mes_agendamentos: filters.month }
        }).done(function (response) {
            if (version !== sequence || selectedPerson !== personId) return;
            if (!response || response.success !== true || !response.person || Number(response.person.id) !== Number(selectedPerson)) {
                showError('Não foi possível consultar os agendamentos.'); return;
            }
            $('#admin-person-bookings-title').text('Agendamentos de ' + String(response.person.nome_completo || 'pessoa selecionada'));
            $content.html(response.html);
            if ($content[0]) $content[0].scrollTop = 0;
            if (focusFilter) $content.find('[data-booking-filter="' + focusFilter + '"] [aria-current="page"]').first().trigger('focus');
        }).fail(function (xhr, status) {
            if (status === 'abort' || version !== sequence || selectedPerson !== personId) return;
            showError(window.App.core.extrairMensagemErroAjax(xhr).mensagem);
        }).always(function () {
            if (version === sequence) { request = null; $content.removeAttr('aria-busy'); }
        });
    }
    function showError(message) {
        $('#admin-person-bookings-content').empty().append(
            $('<p>', { class: 'alert-inline', role: 'alert', text: message }),
            $('<button>', { type: 'button', class: 'btn btn-secondary', 'data-person-bookings-retry': '1', text: 'Tentar novamente' })
        );
    }
    $(document).on('click.personBookings', '[data-person-bookings="1"]', function (event) {
        event.preventDefault();
        const $modal = $('#admin-person-bookings-modal');
        if (!$modal.length) return;
        endpoint = $('#admin-people-panel').attr('data-professor-view') === '1' ? '/professor/pessoas/agendamentos' : '/admin/pessoas/agendamentos';
        personId = String($(this).attr('data-person-id') || '0'); opener = this;
        $('#admin-person-bookings-title').text('Agendamentos de ' + String($(this).attr('data-person-name') || 'pessoa selecionada'));
        $('#admin-person-bookings-content').empty();
        $modal.removeClass('hidden').attr('aria-hidden', 'false');
        $modal.find('[data-close-person-bookings]').first().trigger('focus');
        load(0, 0);
    });
    $(document).on('click.personBookings', '#admin-person-bookings-content [data-booking-filter] a', function (event) {
        event.preventDefault();
        const url = new URL(this.href, window.location.href);
        load(url.searchParams.get('ano_agendamentos'), url.searchParams.get('mes_agendamentos'), $(this).closest('[data-booking-filter]').attr('data-booking-filter'));
    });
    $(document).on('click.personBookings', '[data-person-bookings-retry]', function () { load(filters.year, filters.month); });
    $(document).on('click.personBookings', '[data-close-person-bookings], #admin-person-bookings-modal', function (event) {
        if (event.target === this || $(event.target).closest('[data-close-person-bookings]').length) close();
    });
    $(document).on('keydown.personBookings', '#admin-person-bookings-modal', function (event) {
        if (event.key === 'Escape') { event.preventDefault(); close(); return; }
        if (event.key !== 'Tab') return;
        const controls = $(this).find('button, a[href], input, select, textarea').filter(':visible').not(':disabled').get();
        if (!controls.length) return;
        if (event.shiftKey && document.activeElement === controls[0]) { event.preventDefault(); controls[controls.length - 1].focus(); }
        else if (!event.shiftKey && document.activeElement === controls[controls.length - 1]) { event.preventDefault(); controls[0].focus(); }
    });
}(window, window.jQuery));

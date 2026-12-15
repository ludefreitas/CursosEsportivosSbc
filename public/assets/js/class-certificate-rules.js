(function (window, $) {
    'use strict';
    function cards($panel) { return $panel.find('[data-certificate-class]'); }
    function refresh($panel) {
        const selected = name => String($panel.find('[data-certificate-filter="' + name + '"] .is-active').attr('data-certificate-filter-value') || '');
        const season = selected('temporada'), location = selected('local');
        const modality = selected('modalidade'), requirement = selected('exigencia');
        let count = 0;
        cards($panel).each(function () {
            const clinical = $(this).find('[data-certificate-type="clinico"]').attr('data-effective') === 'exigir';
            const dermal = $(this).find('[data-certificate-type="dermatologico"]').attr('data-effective') === 'exigir';
            const matches = !requirement || (requirement === 'dois' && clinical && dermal) || (requirement === 'clinico' && clinical && !dermal) || (requirement === 'dermatologico' && !clinical && dermal);
            const visible = !!(matches && season && location && modality && this.dataset.season === season && this.dataset.location === location && this.dataset.modality === modality);
            this.hidden = !visible;
            if (visible) count++;
        });
        $panel.find('[data-certificate-list-status]').text(season && location && modality ? count + (count === 1 ? ' turma encontrada.' : ' turmas encontradas.') : 'Selecione a temporada, o local e a modalidade para consultar as turmas.');
    }
    function refill($group, $cards, key, placeholder) {
        const values = new Map();
        $cards.each(function () { values.set(this.dataset[key], this.dataset[key + 'Name']); });
        $group.empty();
        if (!values.size) $group.append($('<span>', { class: 'muted', text: placeholder }));
        Array.from(values).sort((a, b) => a[1].localeCompare(b[1], 'pt-BR')).forEach(function (item) {
            $group.append($('<button>', { type: 'button', class: 'btn btn-secondary admin-class-filter-button', 'data-certificate-filter-value': item[0], 'aria-pressed': 'false', text: item[1] }));
        });

    }
    $(document).on('click', '[data-certificate-filter-value]', function () {
        const $group = $(this).closest('[data-certificate-filter]');
        $group.find('[data-certificate-filter-value]').removeClass('is-active').attr('aria-pressed', 'false');
        $(this).addClass('is-active').attr('aria-pressed', 'true');
        const $panel = $(this).closest('[data-certificate-panel]');
        const selected = name => String($panel.find('[data-certificate-filter="' + name + '"] .is-active').attr('data-certificate-filter-value') || '');
        const season = selected('temporada');
        const $seasonCards = cards($panel).filter(function () { return this.dataset.season === season; });
        if ($group.attr('data-certificate-filter') === 'temporada') {
            refill($panel.find('[data-certificate-filter="local"]'), $seasonCards, 'location', 'Nenhum local com turmas nesta temporada.');
            refill($panel.find('[data-certificate-filter="modalidade"]'), $(), 'modality', 'Selecione um local.');
        }
        const location = selected('local');
        if ($group.attr('data-certificate-filter') === 'local') {
            refill($panel.find('[data-certificate-filter="modalidade"]'), $seasonCards.filter(function () { return this.dataset.location === location; }), 'modality', 'Selecione a modalidade');
        }
        refresh($panel);
    });
    $(document).on('click', '[data-certificate-change]', function () {
        const $input = $(this), $field = $input.closest('[data-certificate-type]');
        const $card = $input.closest('[data-certificate-class]'), $panel = $card.closest('[data-certificate-panel]');
        const previous = $field.attr('data-rule'), effective = $field.attr('data-effective'), rule = $input.val();
        if (previous === rule) return;
        const $radios = $card.find('[data-certificate-change]');
        $radios.prop('disabled', true);
        $card.find('[data-certificate-save-status]').text('Salvando…');
        $.ajax({ url: $panel.attr('data-save-url'), method: 'POST', dataType: 'json', suppressGlobalLoading: true,
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            data: { turma_id: $card.attr('data-certificate-class'), tipo: $field.attr('data-certificate-type'), regra: rule, regra_anterior: previous, csrf: $panel.attr('data-csrf') }
        }).done(function (response) {
            if (!response.success || !response.certificate_rules) { failed(response.message); return; }
            const rules = response.certificate_rules;
            $card.find('[data-certificate-type]').each(function () {
                const $group = $(this), value = rules['regra_atestado_' + $group.attr('data-certificate-type')];
                if (value !== 'exigir' && value !== 'dispensar') return;
                $group.attr('data-rule', value).attr('data-effective', value);
                $group.find('input').each(function () { this.checked = this.value === value; });
                $group.find('[data-certificate-inherited]').text('');
            });
            const $details = $card.find('[data-course-class-details]');
            let record = {};
            try { record = JSON.parse($details.attr('data-course-class-details') || '{}'); } catch (error) {}
            Object.assign(record, rules);
            $details.attr('data-course-class-details', JSON.stringify(record));
            $card.find('[data-certificate-save-status]').text('Regra salva.');
            refresh($panel);
        }).fail(function (xhr) { failed((xhr.responseJSON || {}).message); })
            .always(function () { $radios.prop('disabled', false); });
        function failed(message) {
            $field.find('input').each(function () { this.checked = this.value === effective; });
            $card.find('[data-certificate-save-status]').text(message || 'Não foi possível salvar. Tente novamente.');
        }
    });
}(window, window.jQuery));

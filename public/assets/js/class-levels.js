(function (window, $) {
    'use strict';
    function savedLevels($card) {
        try { return JSON.parse($card.attr('data-level-values') || '[]'); } catch (error) { return []; }
    }
    function selectLevels($card, levels) {
        $card.find('[data-level-change]').each(function () { this.checked = this.value === '' ? levels.length === 0 : levels.includes(this.value); });
    }
    function cards($panel) { return $panel.find('[data-level-class]'); }
    function refresh($panel) {
        const selected = name => String($panel.find('[data-level-filter="' + name + '"] .is-active').attr('data-level-filter-value') || '');
        const season = selected('temporada'), location = selected('local');
        const modality = selected('modalidade'), level = selected('nivel');
        let count = 0;
        cards($panel).each(function () {
            const levels = savedLevels($(this));
            const matches = !level || (level === 'sem_limite' ? levels.length === 0 : levels.includes(level));
            const visible = !!(matches && season && location && modality && this.dataset.season === season && this.dataset.location === location && this.dataset.modality === modality);
            this.hidden = !visible;
            if (visible) count++;
        });
        $panel.find('[data-level-list-status]').text(season && location && modality ? count + (count === 1 ? ' turma encontrada.' : ' turmas encontradas.') : 'Selecione a temporada, o local e a modalidade para consultar as turmas.');
    }
    function refill($group, $cards, key, placeholder) {
        const values = new Map();
        $cards.each(function () { values.set(this.dataset[key], this.dataset[key + 'Name']); });
        $group.empty();
        if (!values.size) $group.append($('<span>', { class: 'muted', text: placeholder }));
        Array.from(values).sort((a, b) => a[1].localeCompare(b[1], 'pt-BR')).forEach(function (item) {
            $group.append($('<button>', { type: 'button', class: 'btn btn-secondary admin-class-filter-button', 'data-level-filter-value': item[0], 'aria-pressed': 'false', text: item[1] }));
        });

    }
    $(document).on('click', '[data-level-filter-value]', function () {
        const $group = $(this).closest('[data-level-filter]');
        $group.find('[data-level-filter-value]').removeClass('is-active').attr('aria-pressed', 'false');
        $(this).addClass('is-active').attr('aria-pressed', 'true');
        const $panel = $(this).closest('[data-level-panel]');
        const selected = name => String($panel.find('[data-level-filter="' + name + '"] .is-active').attr('data-level-filter-value') || '');
        const season = selected('temporada');
        const $seasonCards = cards($panel).filter(function () { return this.dataset.season === season; });
        if ($group.attr('data-level-filter') === 'temporada') {
            refill($panel.find('[data-level-filter="local"]'), $seasonCards, 'location', 'Nenhum local com turmas nesta temporada.');
            refill($panel.find('[data-level-filter="modalidade"]'), $(), 'modality', 'Selecione um local.');
        }
        const location = selected('local');
        if ($group.attr('data-level-filter') === 'local') {
            refill($panel.find('[data-level-filter="modalidade"]'), $seasonCards.filter(function () { return this.dataset.location === location; }), 'modality', 'Selecione a modalidade');
        }
        refresh($panel);
    });
    $(document).on('change', '[data-level-change]', function () {
        const $card = $(this).closest('[data-level-class]'), $panel = $card.closest('[data-level-panel]');
        const previous = savedLevels($card);
        if (this.value === '' && this.checked) $card.find('[data-level-change]').not(this).prop('checked', false);
        const levels = $card.find('[data-level-change]:checked').map(function () { return this.value || null; }).get();
        selectLevels($card, levels);
        const $inputs = $card.find('[data-level-change]');
        $inputs.prop('disabled', true);
        $card.find('[data-level-save-status]').text('Salvando…');
        $.ajax({ url: $panel.attr('data-save-url'), method: 'POST', dataType: 'json', suppressGlobalLoading: true,
            headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
            data: { turma_id: $card.attr('data-level-class'), niveis: JSON.stringify(levels), niveis_anteriores: JSON.stringify(previous), csrf: $panel.attr('data-csrf') }
        }).done(function (response) {
            if (!response.success || !response.level_rule) { failed(response.message); return; }
            const rule = response.level_rule;
            $card.attr('data-level-values', JSON.stringify(rule.niveis_aceitos));
            selectLevels($card, rule.niveis_aceitos);
            $card.find('[data-level-summary]').text(rule.niveis_aceitos_descricao);
            const $details = $card.find('[data-course-class-details]');
            let record = {};
            try { record = JSON.parse($details.attr('data-course-class-details') || '{}'); } catch (error) {}
            Object.assign(record, rule);
            $details.attr('data-course-class-details', JSON.stringify(record));
            $card.find('[data-level-save-status]').text('Níveis salvos.');
            refresh($panel);
        }).fail(function (xhr) { failed((xhr.responseJSON || {}).message); })
            .always(function () { $inputs.prop('disabled', false); });
        function failed(message) {
            selectLevels($card, previous);
            $card.find('[data-level-save-status]').text(message || 'Não foi possível salvar. Tente novamente.');
        }
    });
}(window, window.jQuery));

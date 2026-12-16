(function (window, $) {
    'use strict';
    let scheduled = false;
    function layout() {
        scheduled = false;
        $('[data-age-filter], [data-certificate-filter], [data-level-filter], [data-class-status-browser] .admin-class-filter-block .class-timeline-options, [data-class-timeline] .admin-class-filter-block .class-timeline-options').each(function () {
            const $options = $(this);
            if (!$options.parent().is('[data-compact-class-filter]')) {
                $options.addClass('compact-class-filter-options').wrap('<div class="admin-class-filter-line" data-compact-class-filter></div>');
                $options.after($('<button>', { type: 'button', class: 'link-button admin-class-filter-more hidden', 'data-compact-filter-more': '', 'aria-expanded': 'false', text: 'Mais' }));
            }
            const $line = $options.parent(), $more = $line.find('[data-compact-filter-more]');
            if (!$options.is(':visible')) return;
            const expanded = $line.hasClass('is-expanded');
            $more.addClass('hidden');
            $options.removeClass('is-expanded');
            const overflow = this.scrollWidth > this.clientWidth + 2;
            $more.toggleClass('hidden', !overflow);
            $options.toggleClass('is-expanded', expanded && overflow);
            const label = expanded && overflow ? 'Menos' : 'Mais';
            if ($more.text() !== label) $more.text(label);
            $more.attr('aria-expanded', expanded && overflow ? 'true' : 'false');
        });
    }
    function schedule() {
        if (scheduled) return;
        scheduled = true;
        window.requestAnimationFrame(layout);
    }
    $(document).on('click', '[data-compact-filter-more]', function () {
        $(this).parent().toggleClass('is-expanded');
        layout();
    });
    $(window).on('resize.compactClassFilters', schedule);
    $(function () {
        new MutationObserver(schedule).observe(document.body, { childList: true, subtree: true });
        schedule();
    });
}(window, window.jQuery));

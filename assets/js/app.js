/* MICROFINANCE SYSTEM — shared UI behaviour */
(function ($) {
    'use strict';

    /* sidebar toggle */
    $('#sidebarToggle').on('click', function (e) {
        e.stopPropagation();
        $('body').toggleClass('sidebar-open');
    });

    /* close drawer when tapping the overlay (anywhere outside sidebar) */
    $(document).on('click', function (e) {
        if ($('body').hasClass('sidebar-open')
            && $(e.target).closest('#sidebar').length === 0
            && $(e.target).closest('#sidebarToggle').length === 0) {
            $('body').removeClass('sidebar-open');
        }
    });

    /* notifications: auto mark-read view */
    $(document).on('click', '.notif-item[data-id]', function () {
        var id = $(this).data('id');
        if (!id) return;
        $.get('mark-notification-read.php?id=' + id);
        var badge = $('#notifBadge');
        var n = parseInt(badge.text(), 10) || 0;
        badge.text(Math.max(0, n - 1));
        if (n <= 1) badge.hide();
    });

    /* DataTables for any table marked data-datatable */
    $('table[data-datatable]').each(function () {
        $(this).DataTable({
            pageLength: 15,
            lengthMenu: [[10, 15, 25, 50, -1], [10, 15, 25, 50, 'All']],
            language: {
                search: '<i class="fa-solid fa-magnifying-glass me-1"></i>',
                emptyTable: 'No records found'
            },
            order: []
        });
    });

    /* auto-fade alerts */
    window.setTimeout(function () {
        $('.alert-auto').fadeOut(500);
    }, 5000);

    /* confirm helpers */
    $(document).on('submit', 'form[data-confirm]', function (e) {
        if (!window.confirm($(this).data('confirm'))) {
            e.preventDefault();
        }
    });

    $('.confirm-link').on('click', function (e) {
        var msg = $(this).data('confirm') || 'Are you sure?';
        if (!window.confirm(msg)) e.preventDefault();
    });
})(jQuery);
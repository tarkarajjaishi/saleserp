(function ($) {
    'use strict';
    var config = window.partnerHistoryConfig, labels = config.labels, tables = {};
    function escape(value) { return $('<span>').text(value == null ? '' : String(value)).html().replace(/"/g, '&quot;').replace(/'/g, '&#39;'); }
    function current() { return $('.partner-page .tab-pane.active table').first().attr('id'); }
    function status(message, error) {
        $('#partner-status').prop('hidden', !message).toggleClass('is-error', !!error).find('span').text(message || '');
        $('#partner-retry').prop('hidden', !error);
    }
    function setRange(start, end, updatePicker) {
        var input = $('#partner-date-range'), picker = input.data('daterangepicker');
        if (updatePicker && picker) {
            picker.setStartDate(start);
            picker.setEndDate(end);
        }
        input.val(start.format('YYYY-MM-DD') + ' To ' + end.format('YYYY-MM-DD'));
        $('#partner-from').val(start.format('YYYY-MM-DD'));
        $('#partner-to').val(end.format('YYYY-MM-DD'));
    }
    function datesValid() {
        var from = $('#partner-from').val(), to = $('#partner-to').val();
        var valid = !from || !to || from <= to;
        $('#partner-date-range')[0].setCustomValidity(valid ? '' : labels.invalid_dates);
        if (!valid) status(labels.invalid_dates, false);
        return valid;
    }
    function load(id) {
        var entry = tables[id];
        if (!entry) return;
        if (!entry.api) entry.api = $('#' + id).DataTable(entry.options);
        else if (datesValid()) entry.api.ajax.reload();
        entry.api.columns.adjust();
        if (entry.api.responsive) entry.api.responsive.recalc();
        if (entry.failed) status(labels.error, true);
        else if (entry.loading) status(labels.loading, false);
        else status('', false);
    }
    window.partnerTable = function (selector, options) {
        var id = selector.slice(1);
        if ((id === 'recent-sales' || id === 'recent-purchase') && !config.canView) {
            var pane = $(selector).closest('.tab-pane');
            $('#lpp-tabs a[href="#' + pane.attr('id') + '"]').closest('li').remove();
            pane.remove();
            return;
        }
        var entry = {options: options, api: null, loading: false, failed: false};
        tables[id] = entry;
        options.dom = '<"row"lB>rtip';
        options.pageLength = 10;
        options.deferRender = true;
        options.serverSide = true;
        options.ordering = false;
        options.lengthMenu = [10, 25, 50, 100];
        options.language = {emptyTable: labels.empty, zeroRecords: labels.no_matches, loadingRecords: labels.loading,
            info: labels.showing, infoEmpty: labels.no_rows, infoFiltered: labels.filtered,
            lengthMenu: labels.length, paginate: {next: labels.next, previous: labels.previous}};
        options.columns.forEach(function (column) {
            if (!column.render) column.render = $.fn.dataTable.render.text();
        });
        (options.buttons || []).forEach(function (button) {
            button.titleAttr = button.extend === 'pdfHtml5' ? labels.pdf : labels.csv;
            button.className = button.extend === 'pdfHtml5' ? 'btn btn-sm btn-danger' : 'btn btn-sm btn-warning';
            button.attr = {'aria-label': button.titleAttr};
        });
        var printButton = {
            extend: 'print',
            text: '<i class="ti ti-printer" aria-hidden="true"></i>',
            titleAttr: labels.print,
            attr: {'aria-label': labels.print},
            className: 'btn btn-sm btn-primary',
            title: options.printTitle || ((options.buttons || [])[0] || {}).title || document.title,
            exportOptions: {columns: ':visible:not(.not-exported)', rows: ':visible'}
        };
        if (options.printUrl) {
            printButton.titleAttr = labels.print_ledger;
            printButton.attr = {'aria-label': labels.print_ledger};
            printButton.action = function () {
                var printUrl = new URL(options.printUrl, window.location.href);
                var from = $('#partner-from').val(), to = $('#partner-to').val();
                var search = $('#partner-search').val().trim();
                if (from) printUrl.searchParams.set('from', from);
                if (to) printUrl.searchParams.set('to', to);
                if (search) printUrl.searchParams.set('search', search);
                window.open(printUrl.toString(), '_blank', 'noopener');
            };
        }
        options.buttons = (options.buttons || []).concat(printButton);
        var url = options.ajax;
        options.ajax = function (data, callback) {
            entry.loading = true; entry.failed = false;
            if (current() === id) status(labels.loading, false);
            $.getJSON(url, {partner_history: 1, draw: data.draw, start: data.start, length: data.length,
                search: {value: $('#partner-search').val()}, from: $('#partner-from').val(), to: $('#partner-to').val()}).done(function (response) {
                entry.loading = false;
                callback(response);
                if (current() === id) status('', false);
            }).fail(function () {
                entry.loading = false; entry.failed = true;
                callback({data: [], draw: data.draw, recordsTotal: 0, recordsFiltered: 0});
                if (current() === id) status(labels.error, true);
            });
        };
        if ($(selector).closest('.tab-pane').hasClass('active')) load(id);
    };
    window.partnerSource = function (field) {
        return function (value, type, row) {
            if (type !== 'display') return value || '';
            if (!config.canView || row.is_opening_balance || !/^\d+$/.test(String(row.source_id))) return escape(value || '—');
            return '<button type="button" class="partner-source" data-reference="' + escape(row[field] || value) + '">' + escape(value || labels.source) + '</button>';
        };
    };
    window.partnerActions = function (id, type, row) {
        if (type !== 'display' || !/^\d+$/.test(String(id)) || !config.canView) return '';
        var html = config.kind === 'sale'
            ? '<a class="btn btn-sm btn-outline-primary view-sale" href="' + config.invoiceBase + '/' + id + '">' + escape(labels.document) + '</a> '
            : '<button type="button" class="btn btn-sm btn-outline-primary view-purchase" data-id="' + id + '">' + escape(labels.view) + '</button> ';
        if (config.kind !== 'sale' && row.document && !/[\\/]/.test(row.document)) html += '<a class="btn btn-sm btn-light" rel="noopener" target="_blank" href="' + config.documentBase + '/' + encodeURIComponent(row.document) + '">' + escape(labels.document) + '</a> ';
        if (config.canEdit) html += '<a class="btn btn-sm btn-light" href="' + config.transactionBase + '/' + id + '/edit">' + escape(labels.edit) + '</a>';
        return html;
    };
    window.partnerOpeningPaymentActions = function (id, type, row) {
        if (type !== 'display' || !row.opening_correctable || !/^\d+$/.test(String(id))) return '';
        var buttons = '';
        if (config.canEditOpeningPayment) {
            buttons += '<button type="button" class="btn btn-sm btn-outline-primary opening-payment-edit" data-id="' + id + '">' + escape(config.openingPaymentLabels.edit) + '</button> ';
        }
        if (config.canReverseOpeningPayment) {
            buttons += '<button type="button" class="btn btn-sm btn-outline-danger opening-payment-reverse" data-id="' + id + '">' + escape(config.openingPaymentLabels.reverse) + '</button>';
        }
        return buttons;
    };
    $(function () {
        if ($.fn.datepicker) {
            $('.opening-payment-date').datepicker({format: 'yyyy-mm-dd', autoclose: true});
        }
        $(document).on('click', '.opening-payment-edit, .opening-payment-reverse', function () {
            var id = String($(this).data('id'));
            if (!/^\d+$/.test(id)) return;
            var tableId = config.kind === 'sale' ? 'recent-sales-payment' : 'recent-payment';
            var entry = tables[tableId];
            if (!entry || !entry.api) return;
            var tr = $(this).closest('tr');
            var row = entry.api.row(tr.hasClass('child') ? tr.prev() : tr).data();
            if (!row || !row.opening_correctable || String(row.id) !== id) return;
            var url = config.openingPaymentBase + '/' + id;
            if ($(this).hasClass('opening-payment-edit')) {
                $('#opening-payment-edit-form').attr('action', url);
                $('#opening-payment-edit-reference').text(row.payment_reference);
                $('#opening-payment-amount').val(row.amount_raw);
                $('#opening-payment-date').val(row.payment_date);
                $('#opening-payment-note').val(row.payment_note || '');
                $('#opening-payment-edit-modal').modal('show');
            } else {
                $('#opening-payment-reverse-form').attr('action', url);
                $('#opening-payment-reverse-reference').text(row.payment_reference);
                $('#opening-payment-reverse-modal').modal('show');
            }
        });
        var rangePicker = $('#partner-date-range').data('daterangepicker');
        if (rangePicker) setRange(rangePicker.startDate, rangePicker.endDate, false);
        $('#lpp-tabs a').each(function () {
            var target = $(this).attr('href');
            $(this).attr({'aria-controls': target.slice(1), 'aria-selected': $(this).hasClass('active') ? 'true' : 'false'});
        });
        $('#lpp-tabs a').on('shown.bs.tab.partner', function () {
            $('#lpp-tabs a').attr('aria-selected', 'false'); $(this).attr('aria-selected', 'true');
            history.replaceState(null, '', $(this).attr('href')); load(current());
        });
        var searchTimer;
        $('#partner-search').on('input', function () { clearTimeout(searchTimer); searchTimer = setTimeout(function () { if (datesValid()) load(current()); }, 250); });
        $('#partner-date-range').on('apply.daterangepicker', function (event, picker) {
            setRange(picker.startDate, picker.endDate, false);
            if (datesValid()) load(current());
        });
        $('#partner-reset').on('click', function () {
            $('#partner-search').val('');
            setRange(moment('2000-01-01'), moment(), true);
            load(current());
        });
        $('#partner-retry').on('click', function () { var entry = tables[current()]; if (entry && entry.api) entry.api.ajax.reload(); });
        $(document).on('click', '.partner-source', function () {
            $('#partner-search').val($(this).attr('data-reference'));
            setRange(moment('2000-01-01'), moment(), true);
            var target = config.kind === 'sale' ? '#sales-latest' : '#purchase-latest';
            $('#lpp-tabs a').filter(function () { return $(this).attr('href') === target; }).tab('show');
            load(current());
        });
        // Wait until page-specific registrations have completed before restoring a tab.
        setTimeout(function () {
            $('#lpp-tabs a').filter(function () { return $(this).attr('href') === location.hash; }).tab('show');
        }, 0);
    });
})(jQuery);

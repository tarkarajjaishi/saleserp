/* SalePro Wave 2: bounded discovery, on-demand hydration, and serialized AJAX.
 * Line calculations remain in the owning quotation/transfer view.
 */
(function (window, $) {
    'use strict';
    function mount(options) {
        var input = $(options.input);
        if (!input.length || !$.ui || !$.ui.autocomplete) return;
        var generation = 0, active = null, queued = null, selecting = false;
        var feedback = $('<div class="small mt-2" role="status" aria-live="polite"></div>');
        input.closest('.search-box').after(feedback);
        function notify(message, retry) {
            feedback.empty().text(message || '');
            if (retry) $('<button type="button" class="btn btn-link btn-sm p-0 ml-2">Retry search</button>')
                .on('click', function () { input.autocomplete('search', input.val()); }).appendTo(feedback);
        }
        function settle(job, result) {
            if (!job.done) { job.done = true; job.callback(Array.isArray(result) ? result : []); }
        }
        function run() {
            if (active || !queued) return;
            var job = queued; queued = null;
            if (job.generation !== generation || input.val().trim() !== job.term) {
                settle(job, []); run(); return;
            }
            var warehouse = String(options.warehouse() || '');
            if (!warehouse || (options.customer && !options.customer())) {
                settle(job, []); notify('Select the required warehouse and customer first.'); run(); return;
            }
            active = job;
            var slow = setTimeout(function () {
                if (active === job && !job.done) notify('Still searching…');
            }, 4000);
            $.ajax({
                url: options.lookupUrl, dataType: 'json', timeout: 15000,
                data: {workflow: options.workflow, warehouse_id: warehouse, term: job.term}
            }).done(function (rows) {
                var safe = Array.isArray(rows) ? rows.filter(function (r) {
                    return r && Number.isSafeInteger(Number(r.product_id)) && Number(r.product_id) > 0 &&
                        typeof r.code === 'string' && typeof r.name === 'string' &&
                        typeof r.label === 'string';
                }) : [];
                if (job.generation === generation && input.val().trim() === job.term) {
                    notify(safe.length ? '' : 'No matching products.'); settle(job, safe);
                } else settle(job, []);
            }).fail(function (xhr, status) {
                settle(job, []);
                if (job.generation !== generation) return;
                if (xhr.status === 401 || xhr.status === 419) notify('Session expired. Please sign in again.', false);
                else if (xhr.status === 403) notify('You do not have permission to search products.', false);
                else notify(status === 'timeout' ? 'Search timed out.' : 'Search unavailable.', true);
            }).always(function () {
                clearTimeout(slow); if (active === job) active = null; run();
            });
        }
        function invalidate() {
            generation++;
            if (queued) settle(queued, []);
            queued = null; notify('');
        }
        input.on('input', function () { if (!input.val().trim()) invalidate(); });
        function hydrate(productIds, done, failure) {
            var warehouse = options.warehouse();
            if (!warehouse) { if (failure) failure(); return; }
            $.ajax({
                url: options.hydrateUrl(warehouse), dataType: 'json', timeout: 15000,
                data: {ids: productIds}
            }).done(function (data) {
                if (String(options.warehouse() || '') !== String(warehouse)) { if (failure) failure(); return; }
                if (!Array.isArray(data) || !Array.isArray(data[0])) { if (failure) failure(); return; }
                options.merge(data); if (done) done(data);
            }).fail(function () { if (failure) failure(); });
        }
        input.autocomplete({
            minLength: 1, delay: 250, appendTo: input.closest('.search-box').parent(),
            source: function (request, response) {
                var term = String(request.term || '').trim();
                if (queued) settle(queued, []);
                var job = {term: term, generation: generation, callback: response, done: false};
                if (!term) { settle(job, []); invalidate(); return; }
                queued = job; run();
            },
            focus: function (event) { event.preventDefault(); },
            select: function (event, ui) {
                event.preventDefault();
                if (selecting || !ui.item || !ui.item.product_id) return false;
                selecting = true; invalidate();
                var product = ui.item, warehouse = String(options.warehouse() || '');
                notify('Loading product…');
                hydrate([product.product_id], function () {
                    selecting = false;
                    if (String(options.warehouse() || '') !== warehouse) { notify('Warehouse changed. Search again.'); return; }
                    var value = options.resolveValue(product);
                    if (!value) { notify('This product is not available in the selected warehouse.', true); return; }
                    notify(''); options.select(value); input.val('');
                }, function () { selecting = false; notify('Unable to load selected product.', true); });
                return false;
            }
        });
        input.autocomplete('instance')._renderItem = function (ul, item) {
            return $('<li>').append($('<div>').text(item.label)).appendTo(ul);
        };
        $(options.warehouseSelector).on('change', function () {
            invalidate(); input.val('');
            if (typeof options.clear === 'function') options.clear();
        });
        // Editing existing transactions only: hydrate their selected product identities,
        // rather than downloading the entire warehouse catalogue.
        if (typeof options.existingProductIds === 'function') {
            var unique = Array.from(new Set(options.existingProductIds().map(Number).filter(function (x) {return x > 0;})));
            var next = function () {
                if (!unique.length) return;
                hydrate(unique.splice(0, 80), next, function () { notify('Could not load current stock data. Retry or reload.'); });
            };
            next();
        }
    }
    window.SaleProWorkflowRemoteSearch = {mount: mount};
})(window, jQuery);

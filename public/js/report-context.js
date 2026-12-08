(function (root) {
    'use strict';
    function create(options) {
        var form = document.querySelector(options.form), url = new URL(location.href);
        var key = 'salepro.report.v1:' + options.scope + ':' + location.pathname;
        var defaults = options.defaults, fields = Object.keys(defaults), table = options.table;
        var extra = table ? ['report_search', 'report_direction', 'report_start', 'report_length'] : [];
        var keys = fields.concat(extra), state = Object.assign({}, defaults), fromUrl = false;
        function normalize(input) {
            var result = Object.assign({}, defaults);
            fields.forEach(function (name) {
                var value = String(input[name] == null ? defaults[name] : input[name]);
                var control = form.elements.namedItem(name);
                if (control && control.tagName === 'SELECT') {
                    if (!Array.from(control.options).some(function (o) { return o.value === value; })) value = String(defaults[name]);
                } else if (/date$/.test(name)) {
                    if (!/^\d{4}-\d{2}-\d{2}$/.test(value) || isNaN(Date.parse(value))) value = String(defaults[name]);
                } else if (value.length > 191) value = String(defaults[name]);
                result[name] = value;
            });
            if (result.start_date > result.end_date) { result.start_date = defaults.start_date; result.end_date = defaults.end_date; }
            if (table) {
                result.report_search = String(input.report_search || '').slice(0, 191);
                result.report_direction = input.report_direction === 'asc' ? 'asc' : 'desc';
                result.report_start = /^\d+$/.test(String(input.report_start)) ? Math.min(Number(input.report_start), 1000000) : 0;
                result.report_length = [10,25,50,100,500].includes(Number(input.report_length)) ? Number(input.report_length) : 10;
            }
            return result;
        }
        if (url.searchParams.get('context_reset') !== '1') {
            var supplied = {};
            keys.forEach(function (k) { if (url.searchParams.has(k)) { supplied[k] = url.searchParams.get(k); fromUrl = true; } });
            if (fromUrl) state = normalize(supplied);
            else { try { state = normalize(JSON.parse(sessionStorage.getItem(key)) || {}); } catch (_) { state = normalize({}); } }
        } else { try { sessionStorage.removeItem(key); } catch (_) {} state = normalize({}); }
        function render() {
            fields.forEach(function (name) { var control = form.elements.namedItem(name); if (control) control.value = state[name]; });
            var picker = form.querySelector('.daterangepicker-field');
            if (picker && state.start_date && state.end_date) {
                picker.value = state.start_date + ' To ' + state.end_date;
                if (root.jQuery && root.moment) { var instance = root.jQuery(picker).data('daterangepicker'); if (instance) { instance.setStartDate(root.moment(state.start_date, 'YYYY-MM-DD', true)); instance.setEndDate(root.moment(state.end_date, 'YYYY-MM-DD', true)); } }
            }
            if (root.jQuery && root.jQuery.fn.selectpicker) root.jQuery(form).find('.selectpicker').selectpicker('refresh');
            var summary = document.querySelector(options.summary);
            if (summary) summary.textContent = fields.map(function (name) {
                var control = form.elements.namedItem(name), value = state[name];
                if (control && control.tagName === 'SELECT') value = control.selectedOptions.length ? control.selectedOptions[0].textContent : value;
                return value ? (options.labels[name] || name) + ': ' + value : '';
            }).filter(Boolean).concat(state.report_search ? [options.searchLabel + ': ' + state.report_search] : []).join(' · ');
        }
        function save() {
            var current = {};
            fields.forEach(function (name) { var control = form.elements.namedItem(name); current[name] = control ? control.value : state[name]; });
            state = normalize(Object.assign({}, state, current));
            var next = new URL(location.href); next.searchParams.delete('context_reset');
            keys.forEach(function (k) { next.searchParams.set(k, state[k]); });
            history.replaceState(null, '', next.href);
            try { sessionStorage.setItem(key, JSON.stringify(state)); } catch (_) {}
            render();
        }
        render();
        if (options.serverRendered && !fromUrl && url.searchParams.get('context_reset') !== '1'
            && fields.some(function (k) { return String(state[k]) !== String(defaults[k]); })) {
            fields.forEach(function (k) { url.searchParams.set(k, state[k]); }); location.replace(url.href);
        }
        form.addEventListener('submit', function () { save(); });
        document.querySelector(options.reset).addEventListener('click', function (event) {
            event.preventDefault(); try { sessionStorage.removeItem(key); } catch (_) {}
            location.assign(location.pathname + '?context_reset=1');
        });
        return { state: function () { return Object.assign({}, state); }, save: save,
            tableChanged: function (api) {
                state.report_search = api.search(); state.report_direction = api.order()[0][1];
                state.report_start = api.page.info().start; state.report_length = api.page.len(); save();
            } };
    }
    root.SaleProReportContext = { create: create };
})(window);

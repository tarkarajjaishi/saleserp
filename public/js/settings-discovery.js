(function (root) {
    'use strict';
    root.SaleProSettingsDiscovery = function (options) {
        var form = document.querySelector(options.form), input = document.querySelector(options.input);
        var results = document.querySelector(options.results), status = document.querySelector(options.status);
        var highlighted;
        function clearHighlight() { if (highlighted) highlighted.classList.remove('settings-discovery-target'); }
        function search() {
            results.replaceChildren(); clearHighlight();
            var words = input.value.trim().toLocaleLowerCase().split(/\s+/).filter(Boolean), count = 0;
            if (!words.length) { status.textContent = options.hint; return; }
            form.querySelectorAll('.form-group').forEach(function (group) {
                if (group.closest('[hidden]') || getComputedStyle(group).display === 'none' || !group.getClientRects().length) return;
                var controls = Array.from(group.querySelectorAll('input,select,textarea')).filter(function (c) { return !c.disabled && c.type !== 'hidden'; });
                if (!controls.length) return;
                var label = group.querySelector('label'); if (!label) return;
                var entry = options.tasks[controls[0].name] || { group: options.other, synonyms: '' };
                var title = label.textContent.trim(), text = (title + ' ' + group.textContent + ' ' + entry.group + ' ' + entry.synonyms).toLocaleLowerCase();
                if (!words.every(function (w) { return text.includes(w); })) return;
                count++;
                var button = document.createElement('button'); button.type = 'button'; button.className = 'list-group-item list-group-item-action';
                button.textContent = entry.group + ' — ' + title;
                button.addEventListener('click', function () {
                    clearHighlight(); highlighted = group; group.classList.add('settings-discovery-target');
                    group.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    var target = group.querySelector('.bootstrap-select button') || controls[0]; target.focus({ preventScroll: true });
                });
                results.appendChild(button);
            });
            status.textContent = count ? options.found.replace(':count', count) : options.empty;
        }
        input.addEventListener('input', search);
        input.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') { input.value = ''; search(); }
            if (event.key === 'ArrowDown' && results.firstElementChild) { event.preventDefault(); results.firstElementChild.focus(); }
            if (event.key === 'Enter') { event.preventDefault(); if (results.firstElementChild) results.firstElementChild.click(); }
        });
        document.querySelector(options.clear).addEventListener('click', function () { input.value = ''; search(); input.focus(); });
        search();
    };
})(window);

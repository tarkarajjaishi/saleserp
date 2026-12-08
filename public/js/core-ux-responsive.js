/* Responsive shell for the three Core UX journeys; report/settings logic stays independent. */
(function ($) {
    'use strict';
    $(function () {
        var sidebar = document.getElementById('main-navigation');
        var toggle = document.getElementById('toggle-btn');
        var close = sidebar.querySelector('.c2-nav-close');
        var page = document.querySelector('.page');
        var desktop = window.matchMedia('(min-width: 1200px)');
        var wasDesktop = desktop.matches;
        var backdrop = document.createElement('div');
        backdrop.className = 'c2-nav-backdrop';
        backdrop.hidden = true;
        document.body.appendChild(backdrop);
        function setOpen(open, returnFocus) {
            sidebar.classList.toggle('shrink', !open);
            sidebar.setAttribute('aria-hidden', String(!open));
            toggle.setAttribute('aria-expanded', String(open));
            page.classList.toggle('active', desktop.matches && !open);
            page.classList.remove('active-sm');
            backdrop.hidden = desktop.matches || !open;
            document.body.classList.toggle('c2-nav-open', !desktop.matches && open);
            if (returnFocus) toggle.focus();
            else if (!desktop.matches && open) close.focus();
        }
        toggle.addEventListener('click', function () { setOpen(sidebar.classList.contains('shrink'), false); });
        close.addEventListener('click', function () { setOpen(false, true); });
        backdrop.addEventListener('click', function () { setOpen(false, true); });
        document.addEventListener('keydown', function (event) {
            if (desktop.matches || sidebar.classList.contains('shrink')) return;
            if (event.key === 'Escape') { event.preventDefault(); setOpen(false, true); }
            if (event.key === 'Tab') {
                var targets = Array.from(sidebar.querySelectorAll('a[href],button,[tabindex="0"]')).filter(function (el) { return el.getClientRects().length && !el.disabled; });
                var first = targets[0], last = targets[targets.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first.focus(); }
            }
        });
        function resize() {
            if (wasDesktop === desktop.matches) return;
            wasDesktop = desktop.matches;
            setOpen(wasDesktop, sidebar.contains(document.activeElement));
        }
        if (desktop.addEventListener) desktop.addEventListener('change', resize);
        else desktop.addListener(resize);
        window.addEventListener('resize', resize);
        window.addEventListener('pageshow', function () { wasDesktop = desktop.matches; setOpen(wasDesktop, false); });
        setOpen(desktop.matches, false);
        document.querySelectorAll('.table-responsive').forEach(function (region) { region.tabIndex = 0; });
    });
})(jQuery);

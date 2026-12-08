(function () {
    'use strict';
    var layout = document.getElementById('pos-layout');
    if (!layout) return;
    function placeThemeControl() {
        if (!['fast_retail', 'restaurant'].includes(layout.dataset.posExperience)) return;
        var toolbar = document.querySelector('.pos-experience-options');
        var control = document.getElementById('open-customizer');
        if (toolbar && control) {
            // Preserve the existing control and its handlers, but do not float it
            // over the total/Pay button on barcode-first and short viewports.
            toolbar.appendChild(control);
            control.type = 'button';
            control.setAttribute('aria-label', document.documentElement.dir === 'rtl' ? 'إعدادات المظهر' : 'Theme settings');
        }
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', placeThemeControl);
    else placeThemeControl();
    function hasUnfinishedOrder() {
        // A layout reload cannot migrate an unsaved cart or an in-progress
        // restaurant order. Check both Classic and NextGen mount points.
        var draftInput = document.querySelector('.payment-form input[name="sale_id"]');
        return Boolean(
            document.querySelector('#tbody-id input.product-code, #myTable tbody input.product-id') ||
            (draftInput && draftInput.value) ||
            document.querySelector('#pos-restaurant-floor[data-current-sale-id]:not([data-current-sale-id=""])') ||
            document.querySelector('[data-restaurant-order-mount] input.product-code')
        );
    }
    document.addEventListener('click', function (event) {
        var link = event.target.closest('[data-pos-switch-link], .pos-demo-view-link[href], .pos-restaurant-classic-link, .pos-restaurant-floor__actions a, .pos-settlement-classic-fallback a');
        if (!link) return;
        var target = new URL(link.href, window.location.href);
        var experience = target.searchParams.get('experience');
        var workflow = target.searchParams.get('workflow');
        if (!experience && !workflow) return;
        var sameLayout = !experience || experience === layout.dataset.posExperience;
        var sameWorkflow = !workflow || workflow === layout.dataset.posWorkflow;
        if (sameLayout && sameWorkflow) { event.preventDefault(); return; }
        if (!hasUnfinishedOrder()) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        var message = document.documentElement.dir === 'rtl'
            ? 'احفظ أو أكمل الطلب الحالي قبل تغيير واجهة نقطة البيع أو نوع البيع.'
            : 'Save or complete the current order before changing POS view or sales workflow.';
        if (window.SaleProToast) window.SaleProToast.show(message);
    }, true);
})();

(function () {
    'use strict';

    var layout = document.getElementById('pos-layout');
    if (!layout || layout.dataset.posExperience !== 'fast_retail') {
        return;
    }

    var presentationButtons = Array.prototype.slice.call(
        layout.querySelectorAll('[data-pos-presentation]')
    );
    var search = layout.querySelector('.search-box');
    var searchMount = layout.querySelector('[data-fast-retail-search-mount]');
    var resultsTitle = layout.querySelector('[data-retail-results-title]');
    var contextTitle = layout.querySelector('.pos-retail-context strong');
    var operationFields = layout.querySelector('[data-fast-retail-operation-fields]');

    if (search && searchMount) {
        searchMount.appendChild(search);
    }

    if (operationFields) {
        ['#coupon-code', '#shipping-cost-val', '#sales_agent_id'].forEach(function (selector) {
            var control = layout.querySelector(selector);
            if (!control) return;
            var field = control.closest('.pos-header-field, .col-sm-3');
            if (field) operationFields.appendChild(field);
        });
    }

    var actionTargets = {
        'multiple-payment': '#multiple-payment-btn',
        'credit-sale': '#credit-sale-btn',
        installment: '#installmentPlanBtn',
        recent: 'button[data-target="#recentTransaction"]'
    };

    Array.prototype.forEach.call(layout.querySelectorAll('[data-fast-retail-action]'), function (proxy) {
        var target = layout.querySelector(actionTargets[proxy.dataset.fastRetailAction]);
        if (!target) {
            proxy.hidden = true;
            return;
        }

        var syncDisabled = function () {
            proxy.disabled = Boolean(target.disabled);
            proxy.setAttribute('aria-disabled', proxy.disabled ? 'true' : 'false');
        };
        syncDisabled();
        new MutationObserver(syncDisabled).observe(target, { attributes: true, attributeFilter: ['disabled'] });
        proxy.addEventListener('click', function () {
            if (!target.disabled) target.click();
        });
    });

    layout.addEventListener('keydown', function (event) {
        var editControl = event.target.closest('.edit-product[role="button"]');
        if (editControl && (event.key === 'Enter' || event.key === ' ')) {
            event.preventDefault();
            editControl.click();
        }
    });

    function syncPricingState() {
        var pending = Boolean(layout.querySelector('#tbody-id tr[data-pos-pricing-pending]'));
        layout.classList.toggle('is-pricing-pending', pending);
        Array.prototype.forEach.call(layout.querySelectorAll('#main-pay-btn, #draft-btn'), function (button) {
            if (pending) {
                if (button.dataset.fastRetailWasDisabled === undefined) {
                    button.dataset.fastRetailWasDisabled = button.disabled ? 'true' : 'false';
                }
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
            } else if (button.dataset.fastRetailWasDisabled !== undefined) {
                button.disabled = button.dataset.fastRetailWasDisabled === 'true';
                button.removeAttribute('aria-busy');
                delete button.dataset.fastRetailWasDisabled;
            }
        });
        var pay = document.getElementById('main-pay-btn');
        var visiblePay = document.getElementById('fast-retail-pay-btn');
        if (pay && visiblePay) {
            visiblePay.disabled = pay.disabled;
            visiblePay.classList.toggle('is-disabled', pay.disabled);
        }
    }

    var cartBody = layout.querySelector('#tbody-id');
    if (cartBody) {
        new MutationObserver(syncPricingState).observe(cartBody, {
            attributes: true,
            attributeFilter: ['data-pos-pricing-pending'],
            childList: true,
            subtree: true
        });
        syncPricingState();
    }

    function replacePresentationQuery(presentation) {
        if (!window.history || typeof window.history.replaceState !== 'function') {
            return;
        }

        var url = new URL(window.location.href);
        url.searchParams.set('presentation', presentation);
        window.history.replaceState(window.history.state, '', url.toString());
    }

    function setPresentation(presentation) {
        if (presentation !== 'barcode' && presentation !== 'touch') {
            presentation = 'touch';
        }

        layout.dataset.retailPresentation = presentation;
        presentationButtons.forEach(function (button) {
            button.setAttribute(
                'aria-pressed',
                button.dataset.posPresentation === presentation ? 'true' : 'false'
            );
        });
        replacePresentationQuery(presentation);

        if (resultsTitle) {
            resultsTitle.textContent = presentation === 'touch' ? 'Browse products' : 'Suggested products';
        }
        if (contextTitle) {
            contextTitle.textContent = presentation === 'touch' ? 'Touch Grid workspace' : 'Barcode-first workspace';
        }

        if (presentation === 'barcode') {
            var searchInput = document.getElementById('product-search-input');
            if (searchInput) {
                searchInput.focus();
            }
        }
    }

    presentationButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            setPresentation(button.dataset.posPresentation);
        });
    });

    Array.prototype.forEach.call(layout.querySelectorAll('[data-retail-category]'), function (button) {
        button.addEventListener('click', function () {
            Array.prototype.forEach.call(layout.querySelectorAll('[data-retail-category]'), function (candidate) {
                candidate.classList.toggle('is-active', candidate === button);
            });
            var category = button.dataset.retailCategory;
            if (category === 'all') {
                var featured = document.getElementById('featured-filter');
                if (featured) featured.click();
                return;
            }
            var source = layout.querySelector('.category-img[data-category="' + category + '"]');
            if (source) source.click();
        });
    });

    var clearButton = layout.querySelector('[data-pos-clear-cart]');
    if (clearButton) {
        clearButton.addEventListener('click', function () {
            var cancelButton = document.getElementById('cancel-btn');
            if (cancelButton) cancelButton.click();
        });
    }

    document.addEventListener('keydown', function (event) {
        if (event.key === 'F2') {
            event.preventDefault();
            var input = document.getElementById('product-search-input');
            if (input) input.focus();
        }
        if (event.key === 'F4') {
            event.preventDefault();
            var checkout = document.getElementById('main-pay-btn');
            if (checkout && !checkout.disabled) checkout.click();
        }
    });

    setPresentation(layout.dataset.retailPresentation || 'touch');
})();

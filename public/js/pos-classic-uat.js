/* SalePro Owner UAT — Classic v15 consolidated toolbar and compact checkout.
 * Relocates original DOM controls, never clones sale inputs or payment handlers. */
(function () {
  'use strict';

  function init() {
    var root = document.querySelector('#pos-layout[data-pos-experience="classic"]');
    if (!root || root.dataset.classicV15Mounted === 'true') return;
    var form = root.querySelector('.pos-cart-pane > form.payment-form');
    var host = root.querySelector('[data-classic-unified-header]');
    var card = form && form.querySelector('.pos-fast-header-card');
    var tools = root.querySelector('.pos-catalog-pane > header');
    var search = form && form.querySelector(':scope > .search-box');
    var slot = root.querySelector('[data-classic-search-slot]');
    var checkout = form && form.querySelector('[data-classic-checkout-panel]');
    if (!form || !host || !card || !tools || !search || !slot || !checkout) return;
    root.dataset.classicV15Mounted = 'true';

    // The header is visually shared; every original sale input stays bound to
    // the one original form. The utility nav (including its own forms) is a sibling.
    if (!form.id) form.id = 'pos-classic-sale-form';
    card.querySelectorAll('input[name], select[name], textarea[name], button[name]').forEach(function (control) {
      control.setAttribute('form', form.id);
    });
    host.appendChild(card);
    host.appendChild(tools);

    // Position the ORIGINAL More collapse underneath its visible trigger.
    // The controls retain their Laravel form association and Bootstrap behavior.
    var moreTrigger = card.querySelector('.more-options');
    var collapseRoot = card.querySelector('#pos-collapse');
    var morePanel = collapseRoot && collapseRoot.querySelector('#moreOptions');
    if (moreTrigger && collapseRoot && morePanel) {
      function positionMore() {
        var triggerRect = moreTrigger.getBoundingClientRect();
        var viewportWidth = document.documentElement.clientWidth;
        var viewportHeight = window.innerHeight;
        var outerMargin = 12;
        var desiredWidth = Math.min(780, viewportWidth - outerMargin * 2);
        var left = Math.max(outerMargin, Math.min(viewportWidth - desiredWidth - outerMargin,
          document.documentElement.dir === 'rtl' || document.body.classList.contains('rtl')
            ? triggerRect.left : triggerRect.right - desiredWidth));
        var top = Math.max(outerMargin, Math.min(triggerRect.bottom + 8, viewportHeight - 180));
        collapseRoot.style.setProperty('--classic-more-left', Math.round(left) + 'px');
        collapseRoot.style.setProperty('--classic-more-top', Math.round(top) + 'px');
        collapseRoot.style.setProperty('--classic-more-width', Math.round(desiredWidth) + 'px');
        collapseRoot.style.setProperty('--classic-more-max-height', Math.max(145, viewportHeight - top - outerMargin) + 'px');
      }
      moreTrigger.addEventListener('click', positionMore, true);
      if (window.jQuery) {
        window.jQuery(morePanel).on('show.bs.collapse', positionMore);
        window.jQuery(collapseRoot).find('> .pos-panel').on('show.bs.collapse', positionMore);
      }
      window.addEventListener('resize', positionMore, {passive:true});
      window.addEventListener('scroll', function () {
        if (morePanel.classList.contains('show')) positionMore();
      }, {passive:true});
      positionMore();
    }

    // One existing search input, still part of the sale form.
    search.querySelectorAll('input[name], select[name], textarea[name], button[name]').forEach(function (control) {
      control.setAttribute('form', form.id);
    });
    slot.appendChild(search);

    // Keep the original discount, coupon, tax, shipping controls and IDs.
    // Move each original input group to its own expandable pane.
    var totals = form.querySelector('.totals');
    var chips = document.createElement('div');
    chips.className = 'pos-classic-adjustment-chips';
    var panels = document.createElement('div');
    panels.className = 'pos-classic-adjustment-panels';
    checkout.appendChild(chips);
    checkout.appendChild(panels);
    var configs = [
      ['discount', '#order-discount-val', 'Discount'],
      ['coupon', '#coupon-code', 'Coupon'],
      ['tax', '#order-tax-rate-select', 'Tax'],
      ['shipping', '#shipping-cost-val', 'Shipping']
    ];
    configs.forEach(function (entry) {
      var field = totals && totals.querySelector(entry[1]);
      if (!field) return; // permission/feature aware
      var column = field.closest('.col-sm-3');
      if (!column) return;
      var title = column.querySelector('.totals-title');
      var caption = title && title.firstChild && title.firstChild.textContent.trim() || entry[2];
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'pos-classic-adjustment-chip';
      button.setAttribute('aria-expanded', 'false');
      button.textContent = '+ ' + caption;
      var pane = document.createElement('div');
      pane.className = 'pos-classic-adjustment-pane';
      pane.hidden = true;
      pane.appendChild(column);
      chips.appendChild(button);
      panels.appendChild(pane);
      button.addEventListener('click', function () {
        var opening = pane.hidden;
        panels.querySelectorAll('.pos-classic-adjustment-pane').forEach(function (item) { item.hidden = true; });
        chips.querySelectorAll('button').forEach(function (item) { item.setAttribute('aria-expanded', 'false'); });
        if (opening) {
          pane.hidden = false;
          button.setAttribute('aria-expanded', 'true');
          // No new calculation logic: focus the authoritative input.
          if (field.matches('input:not([type="hidden"])')) field.focus();
        }
      });
    });

    var summary = document.createElement('div');
    summary.className = 'pos-classic-checkout-summary';
    summary.innerHTML = '<div class="pos-classic-subtotal-line"><span data-classic-subtotal-caption></span><strong data-classic-subtotal-value></strong></div>'
      + '<div class="pos-classic-total-line"><strong></strong><strong data-classic-total-value></strong></div>';
    checkout.appendChild(summary);
    var item = totals && totals.querySelector('#item');
    var subtotal = totals && totals.querySelector('#subtotal');
    var grand = form.querySelector('#grand-total');
    var amountCaption = checkout.getAttribute('data-subtotal-label') || 'Subtotal';
    var itemsLabel = checkout.getAttribute('data-items-label') || 'Items';
    var totalLabel = checkout.getAttribute('data-total-label') || 'Total';
    summary.querySelector('.pos-classic-total-line > strong:first-child').textContent = totalLabel;
    function sync() {
      var count = item && item.textContent.trim().match(/^\s*([0-9,]+)/);
      var n = count ? count[1] : '0';
      summary.querySelector('[data-classic-subtotal-caption]').textContent = n + ' ' + itemsLabel + ' · ' + amountCaption;
      summary.querySelector('[data-classic-subtotal-value]').textContent = subtotal ? subtotal.textContent.trim() : '0.00';
      summary.querySelector('[data-classic-total-value]').textContent = grand ? grand.textContent.trim() : '0.00';
    }
    sync();
    if (typeof MutationObserver !== 'undefined') {
      [item, subtotal, grand].filter(Boolean).forEach(function (node) {
        new MutationObserver(sync).observe(node, {subtree:true, characterData:true, childList:true});
      });
    }
    if (totals) totals.classList.add('pos-classic-original-totals-hidden');

    var tabs = Array.prototype.slice.call(root.querySelectorAll('[data-classic-workspace-tabs] [data-classic-tab]'));
    var cartCount = root.querySelector('[data-classic-cart-count]');
    function updateCount() {
      if (!cartCount) return;
      var count = item && item.textContent.trim().match(/^\s*([\d,]+)/);
      cartCount.textContent = count ? count[1] : '0';
    }
    function select(tab) {
      if (tab !== 'products' && tab !== 'cart') return;
      root.setAttribute('data-classic-active-tab', tab);
      tabs.forEach(function (button) {
        button.setAttribute('aria-pressed', String(button.getAttribute('data-classic-tab') === tab));
      });
    }
    tabs.forEach(function (button) {
      button.addEventListener('click', function () { select(button.getAttribute('data-classic-tab')); });
    });
    select('products');
    updateCount();
    if (item && typeof MutationObserver !== 'undefined') {
      new MutationObserver(updateCount).observe(item, {childList:true, characterData:true, subtree:true});
    }
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init, {once:true});
  else init();
}());

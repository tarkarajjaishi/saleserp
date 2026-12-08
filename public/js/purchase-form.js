/* Shared purchase input precision, transport and in-place product creation. */
(function (root, factory) {
    var api = factory(root);
    root.SaleProPurchase = api;
    if (typeof module === 'object' && module.exports) module.exports = api;
}(typeof window === 'undefined' ? globalThis : window, function (root) {
    'use strict';
    var config = root.purchaseFormConfig || {};
    var decimals = Math.min(4, Math.max(0, Number(config.decimals == null ? 2 : config.decimals)));
    function translate(key, fallback, values) {
        var text = config.messages && config.messages[key];
        // Laravel returns the requested key when a translation is unavailable.
        // Keep recovery instructions readable during an upgrade or stale cache.
        if (typeof text !== 'string' || text.trim() === '' || text === 'db.' + fallback) text = fallback;
        Object.keys(values || {}).forEach(function (name) { text = text.split(':' + name).join(String(values[name])); });
        return text;
    }
    var lineKeys = ['product_purchase_id', 'product_id', 'product_code', 'qty', 'recieved', 'purchase_unit', 'unit_cost',
        'raw_unit_cost', 'unit_discount', 'net_unit_cost', 'net_unit_margin', 'net_unit_margin_type',
        'net_unit_price', 'discount', 'tax_rate', 'tax', 'subtotal', 'batch_no', 'expired_date', 'imei_number'];
    var transportNames = new Set(lineKeys.concat(['product_batch_id', 'product_cost', 'profit_margin',
        'profit_margin_type', 'product_price']).map(function (key) { return key + '[]'; }));
    function numeric(value) { var result = Number(value); return Number.isFinite(result) ? result : 0; }
    function unit(value) {
        var result = numeric(value).toFixed(10).replace(/\.?0+$/, '');
        return result === '-0' || result === '' ? '0' : result;
    }
    function escapeHtml(value) { return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[char]; }); }
    function money(value) {
        var factor = Math.pow(10, decimals), amount = numeric(value);
        return (Math.round((amount + Number.EPSILON * Math.max(1, Math.abs(amount))) * factor) / factor).toFixed(decimals);
    }
    function unitDisplay(value) {
        var result = unit(value), pieces = result.split('.');
        return pieces[0] + (decimals || pieces[1] ? '.' + (pieces[1] || '').padEnd(decimals, '0') : '');
    }
    function calculateLine(line) {
        var quantity = numeric(line.qty), cost = numeric(line.raw_unit_cost), discount = numeric(line.unit_discount);
        var rate = numeric(line.tax_rate), discounted = cost - discount;
        var net = Number(line.tax_method) === 1 ? discounted : discounted / (1 + rate / 100);
        var gross = Number(line.tax_method) === 1 ? discounted * (1 + rate / 100) : discounted;
        return {
            raw_unit_cost: unit(cost), unit_discount: unit(discount), unit_cost: unit(gross), net_unit_cost: unit(net),
            net_unit_margin: unit(line.net_unit_margin), net_unit_margin_type: line.net_unit_margin_type || 'percentage',
            net_unit_price: unit(line.net_unit_price), discount: money(discount * quantity), tax_rate: unit(rate),
            tax: money((gross - net) * quantity), subtotal: money(gross * quantity)
        };
    }
    function convertUnitAmount(amount, fromOperator, fromFactor, toOperator, toFactor) {
        var base = fromOperator === '*' ? numeric(amount) / numeric(fromFactor) : numeric(amount) * numeric(fromFactor);
        return unit(toOperator === '*' ? base * numeric(toFactor) : base / numeric(toFactor));
    }
    function validateModal() {
        var form = root.document.querySelector('#editModal form');
        if (form) return form.reportValidity();
        var inputs = root.document.querySelectorAll('#editModal input, #editModal select');
        return Array.prototype.every.call(inputs, function (input) { return input.reportValidity(); });
    }
    function rowAt(index) { return root.document.querySelectorAll('#myTable tbody > tr')[index]; }
    function ensureInput(row, name, className) {
        var input = row.querySelector('input[name="' + name + '[]"]');
        if (!input) {
            input = root.document.createElement('input'); input.type = 'hidden'; input.name = name + '[]';
            if (className) input.className = className;
            (row.querySelector('td') || row).appendChild(input);
        }
        return input;
    }
    function writeRow(index, line) {
        var row = rowAt(index); if (!row) return;
        var data = calculateLine(line);
        var classes = {discount: 'discount-value', tax_rate: 'tax-rate', tax: 'tax-value', subtotal: 'subtotal-value'};
        Object.keys(data).forEach(function (key) {
            ensureInput(row, key, classes[key] || key).value = data[key];
            var displayClass = key === 'subtotal' ? 'sub-total' : key;
            row.querySelectorAll('td.' + displayClass).forEach(function (cell) {
                cell.textContent = key === 'net_unit_margin_type' ? data[key]
                    : (['discount', 'tax', 'subtotal'].indexOf(key) >= 0 ? money(data[key]) : unitDisplay(data[key]));
            });
        });
        return data;
    }
    function bindPriceFields() {
        var $ = root.jQuery; if (!$) return;
        var $cost = $('[name="edit_unit_cost"]'), $margin = $('[name="edit_profit_margin"]');
        var $price = $('[name="edit_product_price"]'), $type = $('[name="edit_profit_margin_type"]');
        function recalcPrice() {
            var cost = numeric($cost.val()), margin = numeric($margin.val());
            $price.val(unit($type.val() === 'flat' ? cost + margin : cost * (1 + margin / 100)));
        }
        $cost.add($margin).off('input.purchasePrice').on('input.purchasePrice', recalcPrice);
        $price.off('input.purchasePrice').on('input.purchasePrice', function () {
            var cost = numeric($cost.val()), price = numeric($price.val());
            $margin.val(unit($type.val() === 'flat' ? price - cost : (cost > 0 ? (price - cost) * 100 / cost : 0)));
        });
        // Only an intentional field change recalculates a price. Opening a modal never dispatches this event.
        $type.off('change.purchasePrice').on('change.purchasePrice', recalcPrice);
    }
    function collectLines(form) {
        return Array.prototype.map.call(form.querySelectorAll('#myTable tbody > tr'), function (row, index) {
            var line = {};
            lineKeys.forEach(function (key) {
                var input = row.querySelector('[name="' + key + '[]"]');
                line[key] = input ? input.value : '';
            });
            // Existing saved rows already have precise snapshots. For untouched old rows,
            // formCost() supplies the reconstructed original cost in the row arrays.
            if (line.raw_unit_cost === '') {
                var operators = String((root.unit_operator || [])[index] || '*,').split(',');
                var factors = String((root.unit_operation_value || [])[index] || '1,').split(',');
                var factor = numeric(factors[0]) || 1, base = numeric((root.product_cost || [])[index]);
                line.raw_unit_cost = unit(operators[0] === '*' ? base * factor : base / factor);
            }
            if (line.unit_discount === '') line.unit_discount = unit((root.product_discount || [])[index]);
            if (!line.net_unit_margin_type) line.net_unit_margin_type = 'percentage';
            if (!line.net_unit_margin) line.net_unit_margin = '0';
            if (!line.net_unit_price) line.net_unit_price = '0';
            // Recovery metadata only. The server resolves the authoritative tax method.
            line._tax_method = String((root.tax_method || [])[index] || '1');
            line._tax_name = String((root.tax_name || [])[index] || 'No Tax');
            return line;
        });
    }
    function setTransportFields(form, lines) {
        ['purchase_lines', 'purchase_line_count'].forEach(function (name) {
            var input = form.querySelector('input[name="' + name + '"]');
            if (!input) { input = root.document.createElement('input'); input.type = 'hidden'; input.name = name; form.appendChild(input); }
            input.value = name === 'purchase_lines' ? JSON.stringify(lines) : String(lines.length);
        });
    }
    function compactFormData(form, data) {
        var lines = collectLines(form);
        transportNames.forEach(function (name) { data.delete(name); });
        data.set('purchase_lines', JSON.stringify(lines)); data.set('purchase_line_count', String(lines.length));
        return lines;
    }
    function message(text) {
        if (root.SaleProToast && root.SaleProToast.show) root.SaleProToast.show(text);
        else if (root.console) root.console.warn(text);
    }
    function installTransport(form) {
        // formdata runs after validation, including native submit()/multipart uploads.
        // Each invoice has one JSON field regardless of its number of line inputs.
        form.addEventListener('formdata', function (event) { compactFormData(form, event.formData); });
        form.addEventListener('submit', function (event) {
            if (event.defaultPrevented) return;
            if (form.dataset.purchaseSubmitting === 'true') { event.preventDefault(); return; }
            if (!form.checkValidity()) { event.preventDefault(); form.reportValidity(); return; }
            if (form.dataset.purchaseRestoring === 'true' || form.dataset.purchaseRestoreFailed === 'true') {
                event.preventDefault(); message(translate('restoreBeforeSubmit', 'Please finish restoring the purchase before submitting.')); return;
            }
            setTransportFields(form, collectLines(form));
            form.dataset.purchaseSubmitting = 'true';
            root.setTimeout(function () { if (event.defaultPrevented) delete form.dataset.purchaseSubmitting; }, 0);
            if (!('onformdata' in form)) {
                var controls = Array.prototype.filter.call(form.elements, function (input) { return transportNames.has(input.name); });
                controls.forEach(function (input) { input.dataset.purchaseName = input.name; input.removeAttribute('name'); });
                root.setTimeout(function () { controls.forEach(function (input) { input.name = input.dataset.purchaseName; delete input.dataset.purchaseName; }); }, 0);
            }
        });
    }
    function refreshRows() {
        var oldIndex = root.rowindex, calculateTotal = root.calculateTotal;
        root.calculateTotal = function () {};
        try {
            root.document.querySelectorAll('#myTable tbody > tr').forEach(function (row, index) {
                root.rowindex = index;
                if (typeof root.calculateRowProductData === 'function') root.calculateRowProductData(numeric(row.querySelector('.qty').value));
            });
        } finally {
            root.rowindex = oldIndex; root.calculateTotal = calculateTotal;
        }
        if (typeof calculateTotal === 'function') calculateTotal();
    }
    function restoreOldLines(form) {
        var old = config.oldLines;
        if (!old) return Promise.resolve();
        try { if (typeof old === 'string') old = JSON.parse(old); } catch (error) { return Promise.resolve(); }
        if (!Array.isArray(old) || !old.length) return Promise.resolve();
        var $ = root.jQuery, body = form.querySelector('#myTable tbody');
        var notice = root.document.createElement('p'); notice.className = 'alert alert-info'; notice.setAttribute('role', 'status');
        notice.textContent = translate('restoringLines', 'Restoring your purchase lines…'); body.closest('.table-responsive').before(notice);
        delete form.dataset.purchaseRestoreFailed;
        form.dataset.purchaseRestoring = 'true';
        body.innerHTML = '';
        ['product_cost', 'product_discount', 'profit_margin', 'profit_margin_type', 'product_price', 'tax_rate', 'tax_name', 'tax_method',
            'unit_name', 'unit_operator', 'unit_operation_value', 'is_imei'].forEach(function (name) { if (Array.isArray(root[name])) root[name].length = 0; });
        return old.slice().reverse().reduce(function (promise, line) {
            return promise.then(function () {
                return Promise.resolve(root.productSearch(line.product_code, {forceNew: true})).then(function () {
                    var row = body.firstElementChild;
                    if (!row || row.querySelector('.product-code').value !== line.product_code) throw new Error(translate('restoreProductFailed', 'A purchase product could not be restored: :code', {code: line.product_code}));
                    var index = Array.prototype.indexOf.call(body.children, row);
                    var position = String(root.unit_name[index]).split(',').indexOf(line.purchase_unit);
                    if (position < 0) throw new Error(translate('restoreUnitFailed', 'A purchase unit could not be restored for product :code', {code: line.product_code}));
                    ['unit_name', 'unit_operator', 'unit_operation_value'].forEach(function (key) {
                        var values = String(root[key][index]).split(',').filter(function (value) { return value !== ''; });
                        if (position > 0) { var chosen = values.splice(position, 1)[0]; values.unshift(chosen); root[key][index] = values.join(',') + ','; }
                    });
                    var operator = String(root.unit_operator[index]).split(',')[0], factor = numeric(String(root.unit_operation_value[index]).split(',')[0]) || 1;
                    var raw = numeric(line.raw_unit_cost);
                    root.product_cost[index] = operator === '*' ? raw / factor : raw * factor;
                    root.product_discount[index] = numeric(line.unit_discount);
                    root.tax_rate[index] = numeric(line.tax_rate);
                    if (line._tax_method) root.tax_method[index] = numeric(line._tax_method);
                    if (line._tax_name) root.tax_name[index] = line._tax_name;
                    if (root.profit_margin) root.profit_margin[index] = numeric(line.net_unit_margin);
                    if (root.profit_margin_type) root.profit_margin_type[index] = line.net_unit_margin_type;
                    if (root.product_price) root.product_price[index] = numeric(line.net_unit_price);
                    lineKeys.forEach(function (key) { if (line[key] != null) ensureInput(row, key).value = line[key]; });
                    root.rowindex = index; root.calculateRowProductData(numeric(line.qty));
                    notice.textContent = translate('restoringLines', 'Restoring your purchase lines…') + ' ' + body.children.length + '/' + old.length;
                });
            });
        }, Promise.resolve()).then(function () {
            delete form.dataset.purchaseRestoring; notice.remove();
        }).catch(function (error) {
            delete form.dataset.purchaseRestoring; form.dataset.purchaseRestoreFailed = 'true';
            notice.className = 'alert alert-danger'; notice.textContent = (error.message || translate('restoreFailed', 'Purchase lines could not be restored.')) + ' ' + translate('retainRecovery', 'Keep this page open; your submitted lines are retained here.') + ' ';
            var retry = root.document.createElement('button'); retry.type = 'button'; retry.className = 'btn btn-outline-danger btn-sm'; retry.textContent = translate('retryRestore', 'Retry restoring lines');
            retry.addEventListener('click', function () { notice.remove(); restoreOldLines(form); }); notice.appendChild(retry);
        });
    }
    function installQuickCreate(form) {
        var $ = root.jQuery, modal = root.document.getElementById('purchase-product-modal');
        var button = root.document.getElementById('purchase-create-product');
        if (!$ || !modal || !button) return;
        var quickForm = modal.querySelector('form'), errorBox = modal.querySelector('[data-product-errors]');
        var submit = quickForm.querySelector('[type="submit"]'), options = null, createdProduct = null;
        function error(text) { errorBox.textContent = text || ''; errorBox.hidden = !text; }
        function fill(select, rows, label) {
            select.innerHTML = ''; rows.forEach(function (row) { select.add(new Option(row[label], row.id)); });
        }
        function loadUnits() {
            var base = quickForm.elements.unit_id.value;
            var related = options.units.filter(function (item) { return String(item.id) === base || String(item.base_unit) === base; });
            fill(quickForm.elements.purchase_unit_id, related, 'unit_name');
            fill(quickForm.elements.sale_unit_id, related, 'unit_name');
            quickForm.elements.purchase_unit_id.value = base; quickForm.elements.sale_unit_id.value = base;
            var baseName = quickForm.elements.unit_id.selectedOptions[0] ? quickForm.elements.unit_id.selectedOptions[0].textContent : '';
            var code = options.base_currency ? options.base_currency.code : '';
            modal.querySelectorAll('[data-product-base-amount-label]').forEach(function (label) { label.textContent = (config.productUnitLabel || 'Product Unit') + ': ' + baseName + (code ? ' · ' + code : ''); });
        }
        quickForm.elements.unit_id.addEventListener('change', loadUnits);
        button.addEventListener('click', function () {
            error(''); createdProduct = null; quickForm.reset(); submit.textContent = config.addProductLabel || 'Add Product'; submit.disabled = true; $(modal).modal('show');
            var term = String(form.querySelector('#lims_productcodeSearch').value || '').trim();
            if (/^[0-9A-Za-z._-]+$/.test(term)) quickForm.elements.code.value = term;
            $.getJSON(config.productOptionsUrl).done(function (data) {
                if (!data.can_create) { error(translate('createForbidden', 'You do not have permission to create products.')); return; }
                options = data; fill(quickForm.elements.category_id, options.categories, 'name');
                fill(quickForm.elements.unit_id, options.units.filter(function (item) { return !item.base_unit || String(item.base_unit) === '0'; }), 'unit_name');
                quickForm.elements.tax_id.innerHTML = ''; quickForm.elements.tax_id.add(new Option(config.noTaxLabel || 'No Tax', ''));
                options.taxes.forEach(function (tax) { quickForm.elements.tax_id.add(new Option(tax.name, tax.id)); });
                loadUnits(); submit.disabled = false; quickForm.elements.name.focus();
            }).fail(function (xhr) { error(xhr.status === 403 ? translate('createForbidden', 'You do not have permission to create products.') : translate('optionsFailed', 'Product details could not be loaded. Close this window and try again.')); });
        });
        quickForm.addEventListener('submit', function (event) {
            event.preventDefault(); if (!quickForm.reportValidity()) return;
            submit.disabled = true; error('');
            function insert(product) {
                return Promise.resolve(root.productSearch(product.code)).then(function () {
                    $(modal).modal('hide'); createdProduct = null; message(translate('createdAndAdded', 'Product created and added to the purchase.'));
                }).catch(function () {
                    error(translate('createdButNotAdded', 'The product was created, but could not be added to the purchase. Click Add to purchase to retry.'));
                    submit.textContent = translate('addToPurchase', 'Add to purchase');
                }).finally(function () { submit.disabled = false; });
            }
            if (createdProduct) { insert(createdProduct); return; }
            $.ajax({url: config.productCreateUrl, method: 'POST', data: $(quickForm).serialize(), dataType: 'json',
                headers: {'X-CSRF-TOKEN': config.csrfToken}}).done(function (data) {
                    createdProduct = data.product; insert(createdProduct);
                }).fail(function (xhr) {
                    var data = xhr.responseJSON || {}, errors = data.errors;
                    error(errors ? Object.keys(errors).map(function (key) { return errors[key].join(' '); }).join('\n')
                        : (data.message || translate('createFailed', 'The product could not be created. Check the details and try again.')));
                    submit.disabled = false;
                });
        });
    }
    function boot() {
        var document = root.document; if (!document) return;
        var form = document.getElementById('purchase-form'); if (!form) return;
        if (form.dataset.purchaseInstalled === 'true') return;
        form.dataset.purchaseInstalled = 'true';
        root.document.querySelectorAll('#editModal input[type=number]').forEach(function (input) {
            input.required = true; input.step = input.name === 'edit_qty' ? '0.000001' : 'any';
            if (input.name !== 'edit_profit_margin') input.min = input.name === 'edit_qty' ? '0.000001' : '0';
        });
        bindPriceFields(); installTransport(form); installQuickCreate(form);
        Object.keys(config.oldHeaders || {}).forEach(function (name) {
            var input = form.querySelector('[name="' + name + '"]');
            if (input && config.oldHeaders[name] != null) input.value = config.oldHeaders[name];
        });
        if (config.oldHeaders && config.oldHeaders.exchange_rate != null) root.exchangeRate = numeric(config.oldHeaders.exchange_rate) || 1;
        if (root.jQuery) root.jQuery(form).find('.selectpicker').selectpicker('refresh');
        if (!config.oldLines) refreshRows();
        restoreOldLines(form);
    }
    if (root.document) {
        if (root.document.readyState === 'loading') root.document.addEventListener('DOMContentLoaded', function () { root.setTimeout(boot, 0); });
        else root.setTimeout(boot, 0);
    }
    return {validateModal: validateModal, convertUnitAmount: convertUnitAmount, escape: escapeHtml, unit: unit, unitDisplay: unitDisplay, money: money, calculateLine: calculateLine, writeRow: writeRow,
        bindPriceFields: bindPriceFields, collectLines: collectLines, compactFormData: compactFormData, refreshRows: refreshRows, boot: boot};
}));

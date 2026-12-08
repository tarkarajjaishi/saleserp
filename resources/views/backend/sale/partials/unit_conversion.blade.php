// Quantities are stored in base units. Only the displayed limit/price uses the selected unit.
var SaleProUnits = (function () {
    function factor(operator, value) {
        if (operator === 'n/a' && value === 'n/a') return 1; // Legacy combo/service rows.
        value = Number(value);
        if ((operator !== '*' && operator !== '/') || !Number.isFinite(value) || value <= 0) {
            throw new Error('Invalid unit conversion.');
        }
        return operator === '*' ? value : 1 / value;
    }

    function toBaseQuantity(quantity, operator, value) {
        return Number(quantity) * factor(operator, value);
    }

    function fromBaseQuantity(quantity, operator, value) {
        return Number(quantity) / factor(operator, value);
    }

    function priceToBase(price, operator, value) {
        return Number(price) / factor(operator, value);
    }

    function priceFromBase(price, operator, value) {
        return Number(price) * factor(operator, value);
    }

    function selected(operators, values, names) {
        return {
            operator: String(operators || '*,').split(',')[0],
            value: String(values || '1,').split(',')[0],
            name: String(names || '').split(',')[0]
        };
    }

    function syncStock($row, operators, values, names, enforceStock) {
        var $input = $row.find('.qty');
        var unit = selected(operators, values, names);
        var productType = String($row.find('.product_type').val() || '').trim();
        if (productType !== 'standard' && productType !== 'combo') {
            $input.removeAttr('max');
            return {base: NaN, available: NaN};
        }
        var raw = $input.attr('data-stock-base');
        // Legacy/restored rows may only have max; capture it once before changing its unit.
        if (raw === undefined) {
            raw = $input.attr('max');
            if (raw !== undefined) $input.attr('data-stock-base', raw);
        }
        var base = Number.parseFloat(raw);
        if (!Number.isFinite(base)) {
            $input.removeAttr('max');
            return {base: base, available: NaN};
        }
        var available = Math.max(0, fromBaseQuantity(base, unit.operator, unit.value));
        // Avoid a binary floating-point tail appearing as a stock limit (e.g. 539.9999999999999).
        available = Number(available.toFixed(10));
        if (enforceStock) $input.attr('max', available);
        else $input.removeAttr('max');
        $row.find('.in-stock').text(available + (unit.name && unit.name !== 'n/a' ? ' ' + unit.name : ''));
        return {base: base, available: available};
    }

    function bindEditor($select, $price, $discount) {
        var initial = $select.find(':selected');
        $select.data('salepro-unit-operator', initial.data('operator'));
        $select.data('salepro-unit-value', initial.data('operation-value'));
        $select.off('change.saleproUnits').on('change.saleproUnits', function () {
            var previousOperator = $select.data('salepro-unit-operator');
            var previousValue = $select.data('salepro-unit-value');
            var next = $select.find(':selected');
            var operator = next.data('operator');
            var value = next.data('operation-value');
            if (previousOperator !== undefined && previousValue !== undefined) {
                [$price, $discount].forEach(function ($field) {
                    var amount = Number.parseFloat($field.val());
                    if (Number.isFinite(amount)) {
                        var base = priceToBase(amount, previousOperator, previousValue);
                        $field.val(Number(priceFromBase(base, operator, value).toFixed(10)));
                    }
                });
            }
            $select.data('salepro-unit-operator', operator);
            $select.data('salepro-unit-value', value);
        });
    }

    return {factor: factor, toBaseQuantity: toBaseQuantity, fromBaseQuantity: fromBaseQuantity,
        priceToBase: priceToBase, priceFromBase: priceFromBase, selected: selected, syncStock: syncStock,
        bindEditor: bindEditor};
}());

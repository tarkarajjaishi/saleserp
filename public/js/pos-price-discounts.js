/* Sale-time POS prices. Monetary inputs use the selected sale unit's tax basis. */
(function (root, factory) {
    'use strict';
    var api = factory();
    if (typeof module === 'object' && module.exports) module.exports = api;
    else root.SaleProPosPricing = api;
}(typeof window !== 'undefined' ? window : this, function () {
    'use strict';

    function amount(value, fallback) {
        if (value === null || value === undefined || value === '') return fallback;
        var result = Number(value);
        return Number.isFinite(result) && result >= 0 ? result : fallback;
    }

    function decimal(value) {
        return Number(value).toFixed(10);
    }

    function round(value, places) {
        // Match the server's half-up currency rounding at decimal boundaries such
        // as 0.0745 OMR, where binary toFixed(3) can otherwise produce 0.074.
        var parts = String(Number(value)).split('e');
        var shifted = Number(parts[0] + 'e' + (Number(parts[1] || 0) + places));
        var integer = Math.round(shifted + Number.EPSILON * Math.max(1, Math.abs(shifted)));
        return Number(integer + 'e-' + places);
    }

    function lookup(data, context) {
        context = context || {};
        var exchange = amount(context.exchangeRate, 1);
        var group = Number(context.customerGroupRate || 0);
        var scale = (exchange > 0 ? exchange : 1) * (Number.isFinite(group) && group > -1 ? 1 + group : 1);
        var discount = amount(data.discount, 0);
        var regular = amount(data.regular_price, amount(data.price, 0) + discount);
        if (context.priceType === 'wholesale') {
            var authoritativeWholesale = amount(data.wholesale_regular_price, NaN);
            var wholesale = amount(data.wholesale_price, 0);
            if (Number.isFinite(authoritativeWholesale)) regular = authoritativeWholesale;
            else if (wholesale > 0) regular = wholesale;
            // Retail promotions are not a second discount on the wholesale price.
            discount = amount(data.wholesale_discount, 0);
        }
        discount = Math.min(regular, discount);
        return {
            referenceBasePrice: regular * scale,
            enteredBasePrice: regular * scale,
            explicitBaseDiscount: discount * scale,
            pricingScale: scale,
            manual: false,
            restored: false
        };
    }

    function parseSnapshot(value) {
        if (typeof value === 'string') {
            try { value = JSON.parse(value); } catch (error) { return null; }
        }
        if (!value || Number(value.version) !== 1) return null;
        var reference = amount(value.reference_unit_price, NaN);
        var entered = amount(value.entered_unit_price, NaN);
        var discount = amount(value.unit_discount, NaN);
        var method = Number(value.tax_method);
        if (![reference, entered, discount].every(Number.isFinite) || discount > entered || (method !== 1 && method !== 2)) return null;
        return {
            version: 1,
            reference_unit_price: reference,
            entered_unit_price: entered,
            unit_discount: discount,
            tax_method: method
        };
    }

    function restore(value, unitFactor) {
        var snapshot = parseSnapshot(value);
        if (!snapshot || !Number.isFinite(unitFactor) || unitFactor <= 0) return null;
        return {
            referenceBasePrice: snapshot.reference_unit_price / unitFactor,
            enteredBasePrice: snapshot.entered_unit_price / unitFactor,
            explicitBaseDiscount: snapshot.unit_discount / unitFactor,
            taxMethod: snapshot.tax_method,
            manual: true,
            restored: true
        };
    }

    function details(referenceBase, enteredBase, explicitUnitDiscount, unitFactor, quantity, taxMethod) {
        var reference = amount(referenceBase, 0) * unitFactor;
        var entered = amount(enteredBase, 0) * unitFactor;
        var explicit = Math.min(entered, amount(explicitUnitDiscount, 0));
        var effective = Math.max(0, entered - explicit);
        var comparison = Math.max(reference, entered);
        var totalUnitDiscount = Math.max(0, comparison - effective);
        return {
            effectiveUnitPrice: effective,
            comparisonUnitPrice: comparison,
            unitDiscount: totalUnitDiscount,
            lineDiscount: totalUnitDiscount * amount(quantity, 0),
            snapshot: {
                version: 1,
                reference_unit_price: decimal(reference),
                entered_unit_price: decimal(entered),
                unit_discount: decimal(explicit),
                tax_method: Number(taxMethod) === 1 ? 1 : 2
            }
        };
    }

    return {amount: amount, round: round, lookup: lookup, parseSnapshot: parseSnapshot, restore: restore, details: details};
}));

// Product discovery only; productSearch(value) remains the purchase line resolver.
var lims_productcodeSearch = $('#lims_productcodeSearch');
var purchaseLookupRequest = null;
var purchaseLookupQueued = null;
var purchaseLookupGeneration = 0;

// Never insert informational elements *inside* .input-group. Bootstrap flex
// can otherwise shrink the search input to almost nothing on mobile.
var purchaseLookupFeedback = $('<div>', {'class': 'purchase-search-feedback mt-1'});
var purchaseLookupStatus = $('<div>', {
    'class': 'small', 'role': 'status', 'aria-live': 'polite'
}).hide();
var purchaseLookupRetry = $('<button>', {
    type: 'button', 'class': 'btn btn-link btn-sm p-0', text: 'Retry search'
}).hide();
purchaseLookupFeedback.append(purchaseLookupStatus, purchaseLookupRetry);
lims_productcodeSearch.closest('.search-box').after(purchaseLookupFeedback);

function setPurchaseSearchFeedback(message, retry) {
    purchaseLookupStatus.text(message).toggle(Boolean(message));
    purchaseLookupRetry.toggle(Boolean(message && retry));
}

function invalidatePurchaseLookup() {
    purchaseLookupGeneration++;
    // Settle the obsolete UI callback now, but let its transport finish. This
    // also removes jQuery UI's loading state when the field is cleared.
    if (purchaseLookupRequest) purchaseLookupRequest.respond([]);
    if (purchaseLookupQueued) {
        purchaseLookupQueued.respond([]);
        purchaseLookupQueued = null;
    }
    // Aborting XHR does not cancel PHP/MySQL work. Keep one request in flight
    // and replace only the queued term, rather than starting a worker per key.
    setPurchaseSearchFeedback('', false);
}

function validPurchaseLookupRow(row) {
    return row && typeof row === 'object' &&
        typeof row.code === 'string' &&
        typeof row.name === 'string' &&
        typeof row.value === 'string' &&
        typeof row.label === 'string' &&
        Number.isInteger(row.product_id) &&
        typeof row.variant === 'boolean';
}

// A clear/changed field invalidates both AJAX data and stale error text.
// Do this immediately, not only on the next jQuery UI search callback.
lims_productcodeSearch.on('input', function() {
    invalidatePurchaseLookup();
    $(this).autocomplete('close');
});

purchaseLookupRetry.on('click', function() {
    var term = String(lims_productcodeSearch.val() || '').trim();
    if (term) {
        setPurchaseSearchFeedback('', false);
        lims_productcodeSearch.autocomplete('search', term);
    }
});

lims_productcodeSearch.autocomplete({
    minLength: 1,
    delay: 200,
    source: function(request, response) {
        invalidatePurchaseLookup();
        var term = String(request.term || '').trim();
        var generation = purchaseLookupGeneration;
        if (!term) { response([]); return; }

        var settled = false;
        var job = {term: term, generation: generation, respond: function(rows) {
            if (!settled) { settled = true; response(rows); }
        }};
        purchaseLookupQueued = job;
        setPurchaseSearchFeedback('Searching products…', false);
        runPurchaseLookup();
    },
    response: function(event, ui) {
        if (ui.content && ui.content.length === 1 &&
            validPurchaseLookupRow(ui.content[0]) &&
            ui.content[0].code.toLowerCase() ===
                String($(this).val() || '').trim().toLowerCase()) {
            $(this).autocomplete('close');
            productSearch(ui.content[0].value);
        }
    },
    select: function(event, ui) {
        event.preventDefault();
        invalidatePurchaseLookup();
        if (ui.item && validPurchaseLookupRow(ui.item)) productSearch(ui.item.value);
        return false;
    }
});

function runPurchaseLookup() {
    if (purchaseLookupRequest || !purchaseLookupQueued) return;
    var job = purchaseLookupQueued;
    purchaseLookupQueued = null;
    var term = job.term;
    var generation = job.generation;
    var response = job.respond;
    if (generation !== purchaseLookupGeneration ||
        String(lims_productcodeSearch.val() || '').trim() !== term) {
        response([]); return;
    }
    purchaseLookupRequest = job;
    setPurchaseSearchFeedback('Searching products…', false);
    // Cold PHP startup can exceed eight seconds on uncached/shared hosts.
    // Keep the single-flight queue and show progress instead of inviting a
    // second request while the first is still running on the server.
    var slowFeedbackTimer = setTimeout(function() {
        if (generation === purchaseLookupGeneration &&
            String(lims_productcodeSearch.val() || '').trim() === term) {
            setPurchaseSearchFeedback('Search is taking longer than usual. Please wait…', false);
        }
    }, 4000);
    $.ajax({
        url: @json(route('purchases.lookup')),
        method: 'GET',
        dataType: 'json',
        timeout: 15000,
        data: {term: term},
        success: function(rows) {
            if (generation !== purchaseLookupGeneration ||
                String(lims_productcodeSearch.val() || '').trim() !== term) {
                response([]); return;
            }
            if (!Array.isArray(rows) || !rows.every(validPurchaseLookupRow)) {
                response([]);
                setPurchaseSearchFeedback('Unexpected product-search response. Please retry.', true);
                return;
            }
            setPurchaseSearchFeedback('', false);
            response(rows);
            if (!rows.length) {
                setPurchaseSearchFeedback('No matching products.', false);
            }
        },
        error: function(requestXhr, status) {
            response([]);
            if (status === 'abort' || generation !== purchaseLookupGeneration ||
                String(lims_productcodeSearch.val() || '').trim() !== term) return;
            if (requestXhr.status === 401 || requestXhr.status === 419) {
                setPurchaseSearchFeedback('Your session has expired. Please sign in again.', false);
            } else if (requestXhr.status === 403) {
                setPurchaseSearchFeedback('You do not have permission to search purchase products.', false);
            } else if (requestXhr.status === 503) {
                setPurchaseSearchFeedback('Product search is being prepared. Please try again later.', true);
            } else if (requestXhr.status === 429) {
                setPurchaseSearchFeedback('Too many requests. Try again shortly.', true);
            } else if (status === 'timeout') {
                setPurchaseSearchFeedback('Product search timed out. Please retry.', true);
            } else if (status === 'parsererror' && requestXhr.status === 200) {
                setPurchaseSearchFeedback('Session may have expired. Please reload or sign in again.', true);
            } else {
                setPurchaseSearchFeedback('Product search is unavailable. Please retry.', true);
            }
        },
        complete: function() {
            clearTimeout(slowFeedbackTimer);
            response([]); // Balance jQuery UI's pending count on every path.
            purchaseLookupRequest = null;
            runPurchaseLookup();
        }
    });
}

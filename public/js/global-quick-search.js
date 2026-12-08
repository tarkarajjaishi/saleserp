(function ($) {
    'use strict';
    $(function () {
        var search = $('#salepro-global-search'), input = $('#salepro-global-search-input');
        if (!search.length || !input.length) return;
        var output = $('#salepro-global-search-results'), timer, current, sequence = 0;

        function setExpanded(expanded) {
            input.attr('aria-expanded', expanded ? 'true' : 'false');
        }

        function closeResults() {
            output.empty();
            setExpanded(false);
        }

        function list(rows) {
            output.empty();
            if (!Array.isArray(rows) || !rows.length) {
                $('<div class="p-3 text-muted">No matching records.</div>').appendTo(output);
                setExpanded(true);
                return;
            }
            rows.forEach(function (item) {
                if (!item || typeof item.url !== 'string' || !/^https?:\/\//.test(item.url)) return;
                var entry = $('<a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"></a>');
                entry.attr({href: item.url, role: 'option'}).append($('<span></span>').text(item.title || ''))
                    .append($('<small class="text-muted ml-2"></small>').text(item.type || ''));
                output.append(entry);
            });
            setExpanded(Boolean(output.children().length));
        }

        function showRequestError(xhr, status) {
            var message = 'Search unavailable. Please retry.';
            if (xhr.status === 401 || xhr.status === 419) {
                message = 'Search could not verify your session. Refresh this page and try again.';
            } else if (xhr.status === 403) {
                message = 'Search is not available for this account.';
            } else if (xhr.status === 429) {
                message = 'Too many searches. Please wait a moment and retry.';
            } else if (status === 'timeout') {
                message = 'Search timed out. Please retry.';
            }
            output.empty().append($('<div class="p-3 text-danger"></div>').text(message));
            setExpanded(true);
        }

        function requestResults(q, stamp, authRetry) {
            current = $.ajax({
                url: search.data('url'),
                data: {q: q},
                dataType: 'json',
                cache: false,
                timeout: 15000
            }).done(function (rows) {
                if (stamp === sequence) list(rows);
            }).fail(function (xhr, status) {
                if (status === 'abort' || stamp !== sequence) return;
                if ((xhr.status === 401 || xhr.status === 419) && !authRetry) {
                    timer = setTimeout(function () {
                        if (stamp === sequence) requestResults(q, stamp, true);
                    }, 350);
                    return;
                }
                showRequestError(xhr, status);
            }).always(function () {
                if (stamp === sequence) current = null;
            });
        }

        function runSearch() {
            var q = input.val().trim(), stamp = ++sequence;
            clearTimeout(timer);
            if (current) { current.abort(); current = null; }
            if (!q) { closeResults(); return; }
            output.empty().append($('<div class="p-3 text-muted">Searching…</div>'));
            setExpanded(true);
            timer = setTimeout(function () {
                requestResults(q, stamp, false);
            }, 250);
        }

        function focusSearch() {
            input.trigger('focus');
            if (!input.val().trim()) return;
            if (output.children().length) setExpanded(true);
            else runSearch();
        }

        input.on('input', runSearch);
        input.on('focus', function () {
            if (input.val().trim() && !output.children().length) runSearch();
        });
        $(document).on('keydown', function (event) {
            var tag = (event.target.tagName || '').toLowerCase();
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault(); focusSearch(); return;
            }
            if (event.key === '/' && !['input','textarea','select'].includes(tag) && !$(event.target).is('[contenteditable]')) {
                event.preventDefault(); focusSearch(); return;
            }
            if (event.key === 'Escape' && search.has(event.target).length) {
                closeResults();
                input.trigger('blur');
            }
        });
        $(document).on('mousedown', function (event) {
            if (!search.is(event.target) && !search.has(event.target).length) closeResults();
        });
    });
})(jQuery);

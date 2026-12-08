(function () {
    'use strict';

    var shell = document.getElementById('pos-restaurant-floor');
    var layout = document.getElementById('pos-layout');
    if (!shell || !layout || layout.dataset.posExperience !== 'restaurant') return;

    var grid = shell.querySelector('[data-restaurant-floor-grid]');
    var status = shell.querySelector('[data-restaurant-floor-status]');
    var refresh = shell.querySelector('[data-restaurant-floor-refresh]');
    var serviceButtons = shell.querySelectorAll('[data-restaurant-service]');
    var kds = shell.querySelector('[data-restaurant-kds]');
    var kdsBoard = shell.querySelector('[data-kds-board]');
    var kdsStatus = shell.querySelector('[data-kds-status]');
    var kdsCount = shell.querySelector('[data-kds-count]');
    var settlement = shell.querySelector('[data-restaurant-settlement]');
    var navigation = shell.querySelectorAll('[data-restaurant-view]');
    var panels = shell.querySelectorAll('[data-restaurant-panel]');
    var zones = shell.querySelector('[data-restaurant-zones]');
    var orderMount = shell.querySelector('[data-restaurant-order-mount]');
    var takeawayMount = shell.querySelector('[data-restaurant-takeaway-mount]');
    var orderEmpty = shell.querySelector('[data-restaurant-order-empty]');
    var posContainer = layout.querySelector(':scope > .container-fluid');
    var activeView = shell.dataset.initialView || 'floor';
    var contextType = shell.dataset.currentSaleId
        ? (activeView === 'takeaway' ? 'takeaway' : 'order') : null;
    var paymentInFlight = false;
    var paymentIntent = null;
    var labels = document.documentElement.dir === 'rtl' ? {
        available: 'متاحة', occupied: 'مشغولة', ready: 'جاهزة للتقديم', preparing: 'قيد التحضير', draft: 'مسودة',
        seats: 'مقاعد', order: 'طلب', waiter: 'النادل', elapsed: 'المدة', total: 'الفاتورة', resume: 'فتح الطلب',
        select: 'اختيار الطاولة', multiple: 'توجد عدة طلبات؛ استخدم قائمة المسودات الكلاسيكية.', empty: 'لا توجد طاولات مهيأة لهذا المستودع.',
        failed: 'تعذر تحميل حالة الصالة. استخدم نقطة البيع الكلاسيكية أو حاول مرة أخرى.', selected: 'تم اختيار الطاولة. أكمل الطلب باستخدام عناصر الطلب الحالية.',
        queued: 'في الانتظار', preparing: 'قيد التحضير', ready: 'جاهز', served: 'تم التقديم', notes: 'ملاحظات', markPreparing: 'بدء التحضير', markReady: 'جاهز', markServed: 'تم التقديم', kitchenUnavailable: 'لوحة المطبخ غير متاحة لهذا المستخدم.', totalDue: 'الإجمالي', paid: 'المدفوع', outstanding: 'المتبقي', locked: 'مكتمل ومقفل', completeBlocked: 'يجب إكمال الدفع وتقديم عناصر المطبخ أولاً.', chooseTable: 'اختر طاولة', noAddedCourse: 'أضف صنفاً أو زد الكمية قبل الإرسال.', courseSent: 'تم إرسال الكورس. جارٍ تحديث الطلب…', allZones: 'الكل', noTickets: 'لا توجد تذاكر في هذه الحالة.', service: 'الخدمة', payment: 'الدفع', kitchen: 'المطبخ', open: 'مفتوح', unpaid: 'غير مدفوع', settled: 'مدفوع', active: 'نشط', clear: 'خالص', item: 'صنف', quantity: 'الكمية', noBillItems: 'لا توجد أصناف في الفاتورة.',
    } : {
        available: 'Available', occupied: 'Occupied', ready: 'Ready for service', preparing: 'Preparing', draft: 'Draft',
        seats: 'seats', order: 'Order', waiter: 'Waiter', elapsed: 'Elapsed', total: 'Bill', resume: 'Resume order',
        select: 'Select table', multiple: 'Multiple orders are open; use the Classic draft list.', empty: 'No tables are configured for this warehouse.',
        failed: 'The live floor could not be loaded. Use Classic POS or try again.', selected: 'Table selected. Continue with the existing order controls.',
        queued: 'Queued', preparing: 'Preparing', ready: 'Ready', served: 'Served', notes: 'Notes', markPreparing: 'Start preparing', markReady: 'Mark ready', markServed: 'Mark served', kitchenUnavailable: 'Kitchen board is unavailable for this user.', totalDue: 'Total', paid: 'Paid', outstanding: 'Outstanding', locked: 'Completed and locked', completeBlocked: 'Complete payment and serve kitchen items first.', chooseTable: 'Choose a table', noAddedCourse: 'Add a product or increase a quantity before sending.', courseSent: 'Course sent. Refreshing the order…', allZones: 'All', noTickets: 'No tickets in this state.', service: 'Service', payment: 'Payment', kitchen: 'Kitchen', open: 'Open', unpaid: 'Unpaid', settled: 'Paid', active: 'Active', clear: 'Clear', item: 'item', quantity: 'Qty', noBillItems: 'No bill items are available.',
    };

    function mountOrder(type) {
        if (!posContainer) return;
        var mount = type === 'takeaway' ? takeawayMount : orderMount;
        if (mount && posContainer.parentElement !== mount) mount.appendChild(posContainer);
        posContainer.hidden = contextType !== type;
        if (orderEmpty) orderEmpty.hidden = contextType === 'order';
    }

    function switchView(view) {
        activeView = view;
        panels.forEach(function (panel) { panel.hidden = panel.dataset.restaurantPanel !== view; });
        navigation.forEach(function (button) {
            var selected = button.dataset.restaurantView === view;
            button.classList.toggle('is-active', selected);
            button.setAttribute('aria-selected', selected ? 'true' : 'false');
        });
        if (view === 'order') mountOrder('order');
        if (view === 'takeaway') mountOrder('takeaway');
        if (view === 'kitchen') loadKitchen();
        if (view === 'settlement') loadSettlement();
    }

    function money(value) {
        var amount = Number(value || 0);
        var formatted = new Intl.NumberFormat(document.documentElement.lang || undefined, {
            minimumFractionDigits: 2, maximumFractionDigits: 2
        }).format(Number.isFinite(amount) ? amount : 0);
        return shell.dataset.currency + formatted;
    }

    function elapsed(openedAt) {
        if (!openedAt) return '—';
        var opened = new Date(String(openedAt).replace(' ', 'T'));
        if (Number.isNaN(opened.getTime())) return '—';
        var minutes = Math.max(0, Math.floor((Date.now() - opened.getTime()) / 60000));
        if (minutes < 60) return minutes + 'm';
        return Math.floor(minutes / 60) + 'h ' + (minutes % 60) + 'm';
    }

    function appendText(parent, tag, text, className) {
        var element = document.createElement(tag);
        if (className) element.className = className;
        element.textContent = text;
        parent.appendChild(element);
        return element;
    }

    function selectAvailableTable(table, card) {
        var tableSelect = document.getElementById('table_id');
        var serviceSelect = document.getElementById('service_id');
        if (!tableSelect || !tableSelect.querySelector('option[value="' + table.id + '"]')) return;

        if (serviceSelect) {
            var dineIn = Array.prototype.find.call(serviceSelect.options, function (option) {
                return String(option.dataset.requiresTable) === '1';
            });
            if (dineIn) {
                window.jQuery(serviceSelect).val(dineIn.value).selectpicker('refresh').trigger('change');
            }
        }
        window.jQuery(tableSelect).val(String(table.id)).selectpicker('refresh').trigger('change');
        grid.querySelectorAll('.is-selected').forEach(function (item) { item.classList.remove('is-selected'); });
        card.classList.add('is-selected');
        status.textContent = labels.selected;
        contextType = 'order';
        var count = shell.querySelector('[data-active-order-count]');
        if (count) count.textContent = '1';
        switchView('order');
    }

    function syncServiceButtons() {
        var serviceSelect = document.getElementById('service_id');
        if (!serviceSelect) return;
        serviceButtons.forEach(function (button) {
            button.setAttribute('aria-pressed', String(button.dataset.restaurantService) === String(serviceSelect.value) ? 'true' : 'false');
        });
    }

    function selectService(button) {
        var serviceSelect = document.getElementById('service_id');
        if (!serviceSelect || !serviceSelect.querySelector('option[value="' + button.dataset.restaurantService + '"]')) return;
        window.jQuery(serviceSelect).val(button.dataset.restaurantService).selectpicker('refresh').trigger('change');
        if (button.dataset.requiresTable !== '1') {
            var tableSelect = document.getElementById('table_id');
            var waiterSelect = document.getElementById('waiter_id');
            if (tableSelect) window.jQuery(tableSelect).val('').selectpicker('refresh').trigger('change');
            if (waiterSelect) window.jQuery(waiterSelect).val('').selectpicker('refresh');
            grid.querySelectorAll('.is-selected').forEach(function (item) { item.classList.remove('is-selected'); });
            status.textContent = labels.selected.replace('Table selected', button.textContent.trim()).replace('تم اختيار الطاولة', button.textContent.trim());
            contextType = 'takeaway';
            switchView('takeaway');
        }
        syncServiceButtons();
    }

    function resumeOrder(table) {
        if (!table.sale_id || Number(table.open_order_count || 0) !== 1) {
            status.textContent = labels.multiple;
            return;
        }
        var target = new URL(shell.dataset.resumeUrl + '/' + table.sale_id, window.location.origin);
        target.searchParams.set('warehouse_id', shell.dataset.warehouseId);
        target.searchParams.set('workflow', 'restaurant');
        target.searchParams.set('experience', 'restaurant');
        window.location.assign(target.toString());
    }

    function tableCard(table, floorNames) {
        var occupied = table.status === 'occupied';
        var card = document.createElement('button');
        card.type = 'button';
        card.className = 'pos-restaurant-table ' + (occupied ? 'is-occupied' : 'is-available');
        if (table.readiness) card.classList.add('is-' + String(table.readiness).replace(/[^a-z_-]/gi, ''));
        card.dataset.tableId = String(table.id);

        var head = document.createElement('span');
        head.className = 'pos-restaurant-table__head';
        appendText(head, 'strong', table.name || ('#' + table.id));
        appendText(head, 'small', (table.capacity || 0) + ' ' + labels.seats);
        card.appendChild(head);
        appendText(card, 'span', occupied ? (table.readiness === 'ready' ? labels.ready : labels[table.readiness] || labels.occupied) : labels.available, 'pos-restaurant-table__state');

        if (occupied) {
            var details = document.createElement('span');
            details.className = 'pos-restaurant-table__details';
            appendText(details, 'span', labels.order + ' #' + table.sale_id);
            appendText(details, 'span', labels.waiter + ': ' + (table.waiter_name || '—'));
            appendText(details, 'span', labels.elapsed + ': ' + elapsed(table.opened_at));
            appendText(details, 'span', labels.total + ': ' + money(table.total));
            card.appendChild(details);
        }

        var foot = document.createElement('span');
        foot.className = 'pos-restaurant-table__foot';
        appendText(foot, 'small', floorNames[table.floor_id] || '');
        appendText(foot, 'strong', occupied ? labels.resume : labels.select);
        card.appendChild(foot);
        card.addEventListener('click', function () { occupied ? resumeOrder(table) : selectAvailableTable(table, card); });
        return card;
    }

    function render(payload) {
        var tables = Object.values(payload.tables || {});
        var floorNames = {};
        (payload.floors || []).forEach(function (floor) { floorNames[floor.id] = floor.name; });
        tables.sort(function (a, b) {
            if (a.status !== b.status) return a.status === 'occupied' ? -1 : 1;
            return String(a.name || '').localeCompare(String(b.name || ''));
        });
        function renderZone(floorId) {
            grid.replaceChildren();
            tables.filter(function (table) { return !floorId || String(table.floor_id) === String(floorId); })
                .forEach(function (table) { grid.appendChild(tableCard(table, floorNames)); });
        }
        if (zones) {
            zones.replaceChildren();
            [{ id: '', name: labels.allZones }].concat((payload.floors || []).map(function (floor) { return { id: floor.id, name: floor.name }; }))
                .forEach(function (floor, index) {
                    var button = appendText(zones, 'button', floor.name);
                    button.type = 'button';
                    if (index === 0) button.className = 'is-active';
                    button.addEventListener('click', function () {
                        zones.querySelectorAll('button').forEach(function (item) { item.classList.remove('is-active'); });
                        button.classList.add('is-active'); renderZone(floor.id);
                    });
                });
        }
        renderZone('');
        shell.querySelector('[data-floor-count="available"]').textContent = tables.filter(function (table) { return table.status === 'available'; }).length;
        shell.querySelector('[data-floor-count="occupied"]').textContent = tables.filter(function (table) { return table.status === 'occupied'; }).length;
        shell.querySelector('[data-floor-count="ready"]').textContent = tables.filter(function (table) { return table.readiness === 'ready'; }).length;
        status.textContent = tables.length ? '' : labels.empty;
    }

    async function loadFloor() {
        refresh.disabled = true;
        shell.classList.add('is-loading');
        try {
            var url = new URL(shell.dataset.floorUrl, window.location.origin);
            url.searchParams.set('warehouse_id', shell.dataset.warehouseId);
            var response = await fetch(url.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error('floor_status_' + response.status);
            render(await response.json());
        } catch (error) {
            status.textContent = labels.failed;
        } finally {
            refresh.disabled = false;
            shell.classList.remove('is-loading');
        }
    }

    function kitchenAction(url, label) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-sm btn-outline-primary';
        button.textContent = label;
        button.addEventListener('click', async function () {
            button.disabled = true;
            try {
                var response = await fetch(url, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json', 'X-CSRF-TOKEN': shell.dataset.csrfToken }
                });
                var payload = await response.json();
                if (!response.ok) throw new Error(payload.message || 'kitchen_action_failed');
                await Promise.all([loadKitchen(), loadFloor()]);
            } catch (error) {
                kdsStatus.textContent = error.message;
                button.disabled = false;
            }
        });
        return button;
    }

    function renderKitchen(payload) {
        var tickets = payload.tickets || [];
        kdsBoard.replaceChildren();
        kdsCount.textContent = String(tickets.length);
        var states = ['queued', 'preparing', 'ready', 'served'];
        states.forEach(function (state) {
            var column = document.createElement('section');
            column.className = 'pos-kds-column is-' + state;
            var heading = document.createElement('h2');
            appendText(heading, 'span', labels[state]);
            appendText(heading, 'strong', String(tickets.filter(function (ticket) { return ticket.state === state; }).length), 'pos-restaurant-count');
            column.appendChild(heading);
            var stateTickets = tickets.filter(function (ticket) { return ticket.state === state; });
            if (!stateTickets.length) appendText(column, 'p', labels.noTickets, 'pos-kds-empty');
            stateTickets.forEach(function (ticket) {
            var card = document.createElement('article');
            card.className = 'pos-kds-ticket is-' + ticket.state;
            var head = document.createElement('header');
            appendText(head, 'strong', '#' + ticket.sale_id + ' · ' + (ticket.table || ticket.service || '—'));
            appendText(head, 'span', labels[ticket.state] || ticket.state, 'pos-kds-ticket__state');
            card.appendChild(head);
            appendText(card, 'small', (ticket.waiter || '—') + ' · ' + elapsed(ticket.opened_at));
            var list = document.createElement('ul');
            ticket.items.forEach(function (item) {
                var row = document.createElement('li');
                appendText(row, 'span', item.qty + ' × ' + item.name);
                var issued = item.issued_context;
                var rtl = document.documentElement.dir === 'rtl';
                appendText(row, 'small', issued
                    ? (rtl ? 'موقع الإصدار: ' : 'Issued at: ') + (issued.table || issued.service || '—')
                    : (rtl ? 'موقع الإصدار القديم غير مسجل' : 'Legacy issued location not recorded'),
                    'pos-kds-ticket__origin' + (issued ? '' : ' is-missing'));
                if (item.modifiers) appendText(row, 'small', item.modifiers);
                if (item.status === 0) row.appendChild(kitchenAction(item.preparing_url, labels.markPreparing));
                if (item.status === 1) row.appendChild(kitchenAction(item.ready_url, labels.markReady));
                list.appendChild(row);
            });
            card.appendChild(list);
            if (ticket.notes && ticket.notes.length) appendText(card, 'p', labels.notes + ': ' + ticket.notes.join(' · '), 'pos-kds-ticket__notes');
            if (ticket.state === 'ready') card.appendChild(kitchenAction(ticket.served_url, labels.markServed));
                column.appendChild(card);
            });
            kdsBoard.appendChild(column);
        });
        kdsStatus.textContent = '';
    }

    async function loadKitchen() {
        if (!kds) return;
        try {
            var url = new URL(shell.dataset.kitchenUrl, window.location.origin);
            url.searchParams.set('warehouse_id', shell.dataset.warehouseId);
            var response = await fetch(url.toString(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!response.ok) throw new Error(labels.kitchenUnavailable);
            renderKitchen(await response.json());
        } catch (error) {
            kdsStatus.textContent = error.message || labels.kitchenUnavailable;
        }
    }

    function renderSettlement(data) {
        var metrics = settlement.querySelector('[data-settlement-metrics]');
        var ledger = settlement.querySelector('[data-settlement-ledger]');
        var balance = settlement.querySelector('[data-settlement-balance]');
        var amount = settlement.querySelector('[data-settlement-amount]');
        var pay = settlement.querySelector('[data-settlement-pay]');
        var complete = settlement.querySelector('[data-settlement-complete]');
        var transferTable = settlement.querySelector('[data-transfer-table]');
        var transferButton = settlement.querySelector('[data-transfer-submit]');
        var orderLines = settlement.querySelector('[data-settlement-order-lines]');
        var orderTotal = settlement.querySelector('[data-settlement-order-total]');
        var state = settlement.querySelector('[data-settlement-state]');
        metrics.replaceChildren();
        [[labels.totalDue, data.total], [labels.paid, data.paid], [labels.outstanding, data.outstanding]].forEach(function (metric) {
            var item = document.createElement('span'); appendText(item, 'small', metric[0]); appendText(item, 'strong', money(metric[1])); metrics.appendChild(item);
        });
        ledger.replaceChildren();
        data.payments.forEach(function (payment) {
            var row = document.createElement('div'); appendText(row, 'span', payment.method + ' · ' + payment.reference); appendText(row, 'strong', money(payment.amount)); ledger.appendChild(row);
        });
        orderLines.replaceChildren();
        var billRows = Array.from(document.querySelectorAll('#myTable tbody tr')).filter(function (row) { return row.querySelector('.product-id'); });
        if (!billRows.length) appendText(orderLines, 'p', labels.noBillItems, 'pos-settlement-empty');
        billRows.forEach(function (billRow) {
            var line = document.createElement('div');
            var copy = document.createElement('span');
            var name = billRow.querySelector('.edit-product');
            var code = billRow.querySelector('.product-code');
            var qty = billRow.querySelector('.qty');
            var subtotal = billRow.querySelector('.subtotal-value');
            appendText(copy, 'strong', name ? name.textContent.trim() : labels.item);
            appendText(copy, 'small', (code ? code.value : '') + ' · ' + labels.quantity + ' ' + (qty ? qty.value : '0'));
            line.appendChild(copy);
            appendText(line, 'strong', money(subtotal ? subtotal.value : 0));
            orderLines.appendChild(line);
        });
        orderTotal.textContent = money(data.total);
        state.replaceChildren();
        [[labels.service, data.locked ? labels.locked : labels.open], [labels.payment, Number(data.outstanding) > 0 ? labels.unpaid : labels.settled], [labels.kitchen, data.active_kitchen ? labels.active : labels.clear]].forEach(function (entry) {
            var row = document.createElement('div'); appendText(row, 'span', entry[0]); appendText(row, 'strong', entry[1]); state.appendChild(row);
        });
        balance.textContent = data.locked ? labels.locked : money(data.outstanding);
        amount.value = data.outstanding > 0 ? Number(data.outstanding).toFixed(2) : '';
        amount.max = String(data.outstanding);
        pay.disabled = paymentInFlight || data.locked || data.outstanding <= 0;
        complete.disabled = !data.can_complete;
        complete.title = data.can_complete ? '' : labels.completeBlocked;
        transferTable.replaceChildren();
        var placeholder = document.createElement('option');
        placeholder.value = ''; placeholder.textContent = labels.chooseTable; transferTable.appendChild(placeholder);
        (data.transfer.tables || []).forEach(function (table) {
            var option = document.createElement('option'); option.value = String(table.id); option.textContent = table.name; transferTable.appendChild(option);
        });
        transferButton.disabled = !data.transfer.available;
    }

    async function settlementRequest(url, body) {
        var response = await fetch(url, {
            method: body ? 'POST' : 'GET', credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': shell.dataset.csrfToken },
            body: body ? JSON.stringify(body) : undefined
        });
        var payload = await response.json();
        if (!response.ok) {
            var errors = payload.errors ? Object.values(payload.errors).flat().join(' ') : payload.message;
            var failure = new Error(errors || 'settlement_failed');
            failure.status = response.status;
            throw failure;
        }
        settlement.dataset.currentTableId = String(payload.settlement.transfer.current_table_id || '');
        renderSettlement(payload.settlement);
    }

    async function loadSettlement() {
        if (!settlement || !shell.dataset.settlementUrl) return;
        var message = settlement.querySelector('[data-settlement-status]');
        try { await settlementRequest(shell.dataset.settlementUrl); message.textContent = ''; }
        catch (error) { message.textContent = error.message; }
    }

    function uuid() {
        return window.crypto && crypto.randomUUID ? crypto.randomUUID() : '00000000-0000-4000-8000-' + String(Date.now()).padStart(12, '0').slice(-12);
    }

    function rowValue(row, selector) {
        var input = row.querySelector(selector);
        return input ? input.value : '';
    }

    function initializeSubmittedRows() {
        if (!shell.dataset.courseUrl) return;
        document.querySelectorAll('#myTable tbody tr').forEach(function (row) {
            var quantity = row.querySelector('.qty');
            if (!quantity || row.dataset.submittedQty !== undefined) return;
            row.dataset.submittedQty = String(Number(quantity.value || 0));
            quantity.min = row.dataset.submittedQty;
            var remove = row.querySelector('.ibtnDel, .product-delete');
            if (remove) { remove.disabled = true; remove.setAttribute('aria-disabled', 'true'); }
        });
        document.querySelectorAll('#submit-btn, #draft-btn').forEach(function (button) {
            button.disabled = true; button.setAttribute('aria-disabled', 'true');
        });
        var sendCourse = shell.querySelector('[data-restaurant-course-submit]');
        if (sendCourse) sendCourse.disabled = false;
    }

    function coursePayload() {
        var fields = ['product_id', 'qty', 'product_code', 'product_variant_id', 'variant_id', 'product_batch_id', 'imei_number', 'sale_unit', 'net_unit_price', 'discount', 'tax_rate', 'tax', 'subtotal', 'topping_product'];
        var payload = { idempotency_key: shell.dataset.courseRequestKey || uuid() };
        fields.forEach(function (field) { payload[field] = []; });
        document.querySelectorAll('#myTable tbody tr').forEach(function (row) {
            var quantity = row.querySelector('.qty');
            var product = row.querySelector('.product-id');
            if (!quantity || !product) return;
            var initial = Number(row.dataset.submittedQty || 0);
            var delta = Number(quantity.value || 0) - initial;
            if (!(delta > 0)) return;
            payload.product_id.push(rowValue(row, '.product-id'));
            payload.qty.push(String(delta));
            payload.product_code.push(rowValue(row, '.product-code'));
            payload.product_variant_id.push(rowValue(row, '.product-variant-id'));
            payload.variant_id.push(rowValue(row, '.variant-id'));
            payload.product_batch_id.push(rowValue(row, '.product-batch-id'));
            payload.imei_number.push(rowValue(row, '.imei-number'));
            payload.sale_unit.push(rowValue(row, '.sale-unit') || 'n/a');
            payload.net_unit_price.push(rowValue(row, '.net_unit_price'));
            payload.discount.push(rowValue(row, '.discount-value') || '0');
            payload.tax_rate.push(rowValue(row, '.tax-rate') || '0');
            payload.tax.push(rowValue(row, '.tax-value') || '0');
            payload.subtotal.push(rowValue(row, '.subtotal-value') || '0');
            payload.topping_product.push(rowValue(row, '.topping_product'));
        });
        return payload;
    }

    var fallback = shell.querySelector('[data-restaurant-payment-fallback]');
    if (fallback) {
        var contextFields = ['customer_id', 'warehouse_id', 'table_id', 'waiter_id', 'service_id'];
        var savedContext = contextFields.map(function (id) { var field = document.getElementById(id); return field ? field.value : null; });
        fallback.addEventListener('click', function (event) {
            var changed = contextFields.some(function (id, i) { var field = document.getElementById(id); return field && field.value !== savedContext[i]; });
            var unsent = Array.from(document.querySelectorAll('#myTable tbody tr')).some(function (row) {
                var quantity = row.querySelector('.qty');
                return row.dataset.posPricingPending !== undefined
                    || (quantity && (row.dataset.submittedQty === undefined || Number(quantity.value) !== Number(row.dataset.submittedQty)));
            });
            if (changed || unsent || paymentInFlight || paymentIntent) {
                event.preventDefault();
                if (window.SaleProToast) window.SaleProToast.show(document.documentElement.dir === 'rtl'
                    ? 'أرسل الأصناف الجديدة واحفظ سياق الطلب أو استعده قبل الانتقال للتحصيل.'
                    : 'Send added items and save or restore order context before opening Classic collection. Resolve any pending payment first.');
            }
        });
    }
    refresh.addEventListener('click', loadFloor);
    navigation.forEach(function (button) { button.addEventListener('click', function () { switchView(button.dataset.restaurantView); }); });
    shell.querySelectorAll('[data-restaurant-go-floor]').forEach(function (button) { button.addEventListener('click', function () { switchView('floor'); }); });
    serviceButtons.forEach(function (button) {
        button.addEventListener('click', function () { selectService(button); });
    });
    var serviceSelect = document.getElementById('service_id');
    if (serviceSelect) serviceSelect.addEventListener('change', syncServiceButtons);
    if (settlement) {
        settlement.querySelector('[data-settlement-pay]').addEventListener('click', async function () {
            if (paymentInFlight) return;
            var message = settlement.querySelector('[data-settlement-status]');
            var button = this;
            var amount = settlement.querySelector('[data-settlement-amount]');
            var method = settlement.querySelector('[data-settlement-method]');
            paymentIntent = paymentIntent || {
                amount: amount.value, paid_by_id: method.value, idempotency_key: uuid()
            };
            paymentInFlight = true;
            button.disabled = true;
            amount.disabled = true;
            method.disabled = true;
            try {
                await settlementRequest(shell.dataset.paymentUrl, paymentIntent);
                paymentIntent = null;
                message.textContent = '';
                loadFloor();
            } catch (error) {
                // A rejected validation/auth request can be corrected. An unknown
                // network/server outcome must retry the original immutable intent.
                if ([403, 409, 422].includes(error.status)) paymentIntent = null;
                message.textContent = error.message;
            } finally {
                paymentInFlight = false;
                amount.disabled = !!paymentIntent;
                method.disabled = !!paymentIntent;
                button.disabled = !paymentIntent && Number(amount.max || 0) <= 0;
            }
        });
        settlement.querySelector('[data-settlement-complete]').addEventListener('click', async function () {
            var message = settlement.querySelector('[data-settlement-status]');
            try { await settlementRequest(shell.dataset.completeUrl, {}); message.textContent = labels.locked; loadFloor(); }
            catch (error) { message.textContent = error.message; }
        });
        settlement.querySelector('[data-transfer-submit]').addEventListener('click', async function () {
            var message = settlement.querySelector('[data-settlement-status]');
            var button = this;
            button.disabled = true;
            try {
                var response = await fetch(shell.dataset.transferUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': shell.dataset.csrfToken }, body: JSON.stringify({ from_table_id: settlement.dataset.currentTableId, table_id: settlement.querySelector('[data-transfer-table]').value }) });
                var payload = await response.json();
                if (!response.ok) throw new Error(payload.errors ? Object.values(payload.errors).flat().join(' ') : payload.message);
                window.location.reload();
            } catch (error) { message.textContent = error.message; button.disabled = false; }
        });
    }
    var courseButton = shell.querySelector('[data-restaurant-course-submit]');
    if (courseButton) {
        var waitForSubmittedRows = function (attempt) {
            if (window.POS_CART_RESTORED) {
                initializeSubmittedRows();
                return;
            }
            if (attempt < 200) window.setTimeout(function () { waitForSubmittedRows(attempt + 1); }, 100);
        };
        document.addEventListener('salepro:cart-restored', initializeSubmittedRows, { once: true });
        waitForSubmittedRows(0);
        courseButton.addEventListener('click', async function () {
            var message = shell.querySelector('[data-restaurant-course-status]');
            var payload = coursePayload();
            if (!payload.product_id.length) { message.textContent = labels.noAddedCourse; return; }
            shell.dataset.courseRequestKey = payload.idempotency_key;
            courseButton.disabled = true;
            try {
                var response = await fetch(shell.dataset.courseUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': shell.dataset.csrfToken }, body: JSON.stringify(payload) });
                var result = await response.json();
                if (!response.ok) throw new Error(result.errors ? Object.values(result.errors).flat().join(' ') : result.message);
                message.textContent = labels.courseSent;
                window.location.reload();
            } catch (error) { message.textContent = error.message; courseButton.disabled = false; }
        });
    }
    syncServiceButtons();
    if (shell.dataset.orderLocked === 'true') {
        document.querySelectorAll('#myTable .minus, #myTable .plus, #myTable .qty, #myTable .product-delete, #submit-btn, #draft-btn, .product-img').forEach(function (control) {
            control.disabled = true;
            control.setAttribute('aria-disabled', 'true');
        });
    }
    if (posContainer) {
        posContainer.classList.add('pos-restaurant-order-layout');
        var restaurantSearch = posContainer.querySelector('.search-box');
        var restaurantSearchMount = posContainer.querySelector('[data-fast-retail-search-mount]');
        if (restaurantSearch && restaurantSearchMount) restaurantSearchMount.appendChild(restaurantSearch);
        posContainer.querySelectorAll('[data-retail-category]').forEach(function (button) {
            button.addEventListener('click', function () {
                posContainer.querySelectorAll('[data-retail-category]').forEach(function (candidate) { candidate.classList.toggle('is-active', candidate === button); });
                if (button.dataset.retailCategory === 'all') {
                    var featured = document.getElementById('featured-filter');
                    if (featured) featured.click();
                    return;
                }
                var source = posContainer.querySelector('.category-img[data-category="' + button.dataset.retailCategory + '"]');
                if (source) source.click();
            });
        });
        mountOrder(contextType || 'order');
        if (!contextType) posContainer.hidden = true;
    }
    switchView(activeView);
    loadFloor();
})();

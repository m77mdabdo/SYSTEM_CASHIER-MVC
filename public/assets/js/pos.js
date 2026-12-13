/**
 * Point of sale.
 *
 * The browser sends item ids, modifier ids, quantities and tenders — prices,
 * discounts and VAT are always computed on the server; totals here are a
 * preview. A ticket loaded from the server carries a version: if another
 * device changed it meanwhile, the server answers 409 and we reload it.
 */
(() => {
    'use strict';

    const root = document.getElementById('pos');
    if (!root) return;

    const { api, toast, t, money, readJson, confirm } = window.POS;
    const data = readJson('pos-data');
    const itemsById = new Map(data.items.map((i) => [i.id, i]));
    const groupsById = new Map(data.modifier_groups.map((g) => [g.id, g]));
    const optionsById = new Map(data.modifier_groups.flatMap((g) => g.options.map((o) => [o.id, o])));
    const $ = (id) => document.getElementById(id);
    const els = {
        grid: $('pos-grid'), rail: $('pos-categories'), search: $('pos-search'), lines: $('pos-lines'), sums: $('pos-sums'),
        number: $('pos-number'), where: $('pos-where'), setup: $('pos-setup'), dine: $('pos-dine'), table: $('pos-table'),
        guests: $('pos-guests'), customer: $('pos-customer'), printerButton: $('pos-printer'), printerStatus: $('pos-printer-status'), outbox: $('pos-outbox'), outboxLabel: $('pos-outbox-label'), phone: $('pos-phone'), customerHint: $('pos-customer-hint'), clear: $('pos-clear'), clearLabel: $('pos-clear-label'),
        discount: $('pos-discount'), bill: $('pos-bill'), send: $('pos-send'), sendLabel: $('pos-send-label'),
        pay: $('pos-pay'), payTotal: $('pos-pay-total'), floor: $('pos-floor'), tickets: $('pos-tickets'), clock: $('pos-clock'),
    };

    /** Build an element: h('div', {class: 'x', onclick}, child, 'text'). Text is always set as text. */
    function h(tag, attrs = {}, ...children) {
        const el = document.createElement(tag);
        for (const [key, value] of Object.entries(attrs)) {
            if (value === null || value === undefined || value === false) continue;
            if (key.startsWith('on')) el.addEventListener(key.slice(2), value);
            else if (key === 'class') el.className = value;
            else if (key === 'dataset') Object.assign(el.dataset, value);
            else el.setAttribute(key, value === true ? '' : value);
        }
        for (const child of children.flat()) {
            if (child === null || child === undefined || child === false) continue;
            el.append(child instanceof Node ? child : document.createTextNode(String(child)));
        }
        return el;
    }
    const icon = (name) => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('class', 'icon icon--sm');
        svg.setAttribute('aria-hidden', 'true');
        const use = document.createElementNS('http://www.w3.org/2000/svg', 'use');
        use.setAttribute('href', `#i-${name}`);
        svg.append(use);
        return svg;
    };
    const cur = (minor) => `${money(minor)} ${data.currency}`;
    const sortedKey = (mods) => mods.slice().sort((a, b) => a - b).join(',');

    // ------------------------------------------------------------ state
    function newKey() {
        if (window.crypto?.randomUUID) return window.crypto.randomUUID();
        const b = window.crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
        const x = [...b].map((v) => v.toString(16).padStart(2, '0')).join('');
        return `${x.slice(0, 8)}-${x.slice(8, 12)}-${x.slice(12, 16)}-${x.slice(16, 20)}-${x.slice(20)}`;
    }
    const blank = () => ({
        ticket: null,             // the server ticket being edited, or null for a new order
        lines: [],                // lines not sent yet: {id, qty, note, mods: [optionIds]}
        type: 'takeaway', tableId: null, guests: '', customer: '', phone: '',
        discount: null,           // for a new order: {type, value, reason, approval}
        key: newKey(),
    });
    let state = restore() ?? blank();
    let tickets = [];
    let filter = { category: '', query: '' };
    let busy = false;
    let view = 'order';

    function persist() {
        // Only a new, unsent order lives in the browser; tickets live on the server.
        try {
            if (state.ticket) sessionStorage.removeItem(data.storage_key);
            else sessionStorage.setItem(data.storage_key, JSON.stringify({ ...state, discount: state.discount ? { ...state.discount, approval: null } : null }));
        } catch { /* storage may be unavailable */ }
    }
    function restore() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(data.storage_key) || 'null');
            if (!saved || !Array.isArray(saved.lines)) return null;
            saved.lines = saved.lines.filter((l) => itemsById.has(l.id) && (l.mods || []).every((m) => optionsById.has(m)));
            saved.ticket = null;
            return saved;
        } catch { return null; }
    }

    // ------------------------------------------------------------ money preview
    function unitPrice(line) {
        return itemsById.get(line.id).price + line.mods.reduce((s, m) => s + (optionsById.get(m)?.price ?? 0), 0);
    }
    function preview() {
        const sentItems = state.ticket ? state.ticket.items_total_minor : 0;
        const fresh = state.lines.reduce((s, l) => s + unitPrice(l) * l.qty, 0);
        const itemsTotal = sentItems + fresh;
        const spec = state.ticket
            ? (state.ticket.discount_type ? { type: state.ticket.discount_type, value: state.ticket.discount_value } : null)
            : state.discount;
        let discount = 0;
        if (spec?.type === 'percent') discount = Math.floor((itemsTotal * spec.value * 2 + 10000) / 20000);
        if (spec?.type === 'amount') discount = spec.value;
        discount = Math.min(discount, itemsTotal);
        const base = itemsTotal - discount;
        const rate = data.tax_rate_bps;
        let subtotal; let tax; let total;
        if (data.prices_include_tax) {
            const d = 10000 + rate;
            tax = Math.floor((2 * base * rate + d) / (2 * d));
            subtotal = base - tax; total = base;
        } else {
            tax = Math.floor((base * rate + 5000) / 10000);
            subtotal = base; total = base + tax;
        }
        return { itemsTotal, fresh, discount, subtotal, tax, total };
    }

    // ------------------------------------------------------------ menu
    function renderMenu() {
        if (data.items.length === 0) return;
        const q = filter.query.trim().toLowerCase();
        const visible = data.items.filter((i) =>
            (filter.category === '' || String(i.category_id) === filter.category)
            && (q === '' || i.name.toLowerCase().includes(q) || i.sku.toLowerCase().includes(q)));
        const counts = new Map();
        for (const l of state.lines) counts.set(l.id, (counts.get(l.id) ?? 0) + l.qty);
        els.grid.replaceChildren(...visible.map((item) => h('button', { type: 'button', class: `tile hue-${item.hue}`, dataset: { id: item.id } },
            h('span', { class: 'tile__name' }, item.name),
            h('span', { class: 'tile__foot' },
                h('span', { class: 'tile__price' }, money(item.price)),
                item.groups.length ? h('span', { class: 'tile__mods', title: t('pos.mods_add') }, icon('list-plus')) : null),
            counts.get(item.id) ? h('span', { class: 'tile__qty' }, counts.get(item.id)) : null)));
        if (visible.length === 0) els.grid.append(h('p', { class: 'empty' }, t('pos.no_match')));
        els.rail.querySelectorAll('[data-category]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.category === filter.category)));
    }

    async function addItem(id) {
        const item = itemsById.get(id);
        let mods = [];
        if (item.groups.length) {
            mods = await pickModifiers(item);
            if (mods === null) return;
        }
        const key = sortedKey(mods);
        const line = state.lines.find((l) => l.id === id && !l.note && sortedKey(l.mods) === key);
        if (line) line.qty = Math.min(999, line.qty + 1);
        else state.lines.push({ id, qty: 1, note: '', mods });
        update();
        els.lines.lastElementChild?.scrollIntoView({ block: 'nearest' });
    }

    // ------------------------------------------------------------ ticket
    function renderTicket() {
        const tk = state.ticket;
        els.number.textContent = tk ? `#${tk.number}` : t('pos.new_order');
        // Each part isolated so a Latin table name ("T3") never reorders the Arabic around it.
        const where = [];
        if (tk) where.push(tk.type === 'dine_in' ? `${t('pos.table')} ${tk.table ?? ''}` : t('pos.takeaway'));
        if (tk?.guests) where.push(`${tk.guests} ${t('pos.guests')}`);
        if (tk?.customer_name) where.push(tk.customer_name);
        els.where.replaceChildren(...where.flatMap((part, i) => [i ? ' · ' : null, h('bdi', {}, part)]).filter(Boolean));
        els.setup.hidden = !!tk;
        els.clearLabel.textContent = tk ? t('pos.new_order') : t('pos.clear');

        root.querySelectorAll('[data-type]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.type === state.type)));
        els.dine.hidden = state.type !== 'dine_in';
        if (els.table.options.length === 0) {
            els.table.append(new Option(t('pos.pick_table'), ''), ...data.tables.map((tb) => new Option(tb.name, String(tb.id))));
        }
        els.table.value = state.tableId ? String(state.tableId) : '';
        if (document.activeElement !== els.guests) els.guests.value = state.guests;
        if (document.activeElement !== els.customer) els.customer.value = state.customer;
        if (document.activeElement !== els.phone) els.phone.value = state.phone ?? '';
        if (!state.phone) els.customerHint.hidden = true;

        const rows = [];
        if (tk) {
            let round = 0;
            for (const line of tk.items) {
                if (line.round !== round) {
                    round = line.round;
                    rows.push(h('li', { class: 'lines__round' }, `${t('pos.round')} ${round} · ${t('pos.sent')}`));
                }
                rows.push(sentLine(line));
            }
            if (state.lines.length) rows.push(h('li', { class: 'lines__round' }, t('pos.new_items')));
        }
        state.lines.forEach((line, index) => rows.push(newLine(line, index)));
        if (rows.length === 0) {
            rows.push(h('li', { class: 'lines__empty' }, icon('receipt'), h('span', {}, t('pos.empty_cart'))));
        }
        els.lines.replaceChildren(...rows);
    }

    function sentLine(line) {
        return h('li', { class: `line is-sent${line.voided ? ' is-voided' : ''}` },
            h('span', { class: 'line__qty' }, line.qty),
            h('div', { class: 'line__body' },
                h('div', { class: 'line__name' }, line.name),
                line.modifiers.length ? h('div', { class: 'line__mods' }, line.modifiers.join(' · ')) : null,
                line.note ? h('div', { class: 'line__note' }, line.note) : null),
            h('div', { class: 'line__price' },
                money(line.total_minor),
                !line.voided && !state.ticket.is_paid
                    ? h('div', {}, h('button', { type: 'button', class: 'icon-btn', title: t('pos.void'), 'aria-label': `${t('pos.void')} ${line.name}`, onclick: () => voidLine(line) }, icon('ban')))
                    : null));
    }

    function newLine(line, index) {
        const item = itemsById.get(line.id);
        const note = h('input', { class: 'input', maxlength: '120', placeholder: t('pos.note_placeholder'), 'aria-label': t('pos.note_placeholder'), value: line.note });
        note.addEventListener('input', () => { line.note = note.value; persist(); });
        return h('li', { class: `line${state.ticket ? ' is-new' : ''}` },
            h('span', { class: 'line__qty' }, line.qty),
            h('div', { class: 'line__body' },
                h('div', { class: 'line__name' }, item.name),
                line.mods.length ? h('div', { class: 'line__mods' }, line.mods.map((m) => optionsById.get(m)?.name).filter(Boolean).join(' · ')) : null),
            h('div', { class: 'line__price' }, money(unitPrice(line) * line.qty)),
            h('div', { class: 'line__tools' },
                h('span', { class: 'stepper' },
                    h('button', { type: 'button', 'aria-label': '−', onclick: () => step(index, -1) }, '−'),
                    h('output', {}, line.qty),
                    h('button', { type: 'button', 'aria-label': '+', onclick: () => step(index, 1) }, '+')),
                note,
                h('button', { type: 'button', class: 'icon-btn', 'aria-label': t('pos.remove'), onclick: () => { state.lines.splice(index, 1); update(); } }, icon('x'))));
    }

    function step(index, delta) {
        const line = state.lines[index];
        line.qty = Math.min(999, line.qty + delta);
        if (line.qty < 1) state.lines.splice(index, 1);
        update();
    }

    function renderSums() {
        const p = preview();
        const rows = [];
        const add = (label, value, cls = '') => rows.push(h('dt', { class: cls }, label), h('dd', { class: cls }, value));
        if (p.discount > 0) {
            add(t('pos.items_total'), money(p.itemsTotal));
            add(t('pos.discount'), h('bdi', { dir: 'ltr' }, `−${money(p.discount)}`), 'sums__discount');
        }
        add(t('pos.subtotal'), money(p.subtotal));
        add(t('pos.vat'), money(p.tax));
        add(t('pos.total'), cur(p.total), 'sums__total');
        els.sums.replaceChildren(...rows);

        const tk = state.ticket;
        const hasLines = state.lines.length > 0 || (tk && tk.items.some((l) => !l.voided));
        const isDine = (tk ? tk.type : state.type) === 'dine_in';
        els.send.hidden = !(state.lines.length > 0 && (isDine || tk));
        els.sendLabel.textContent = tk ? t('pos.send_more') : t('pos.send');
        els.bill.hidden = !tk || state.lines.length > 0;
        els.discount.disabled = !hasLines;
        els.payTotal.textContent = hasLines ? cur(p.total) : '';
        els.pay.disabled = busy || !hasLines || (!tk && state.type === 'dine_in' && !state.tableId);
        els.send.disabled = busy || (!tk && state.type === 'dine_in' && !state.tableId);
    }

    function update() {
        renderMenu();
        renderTicket();
        renderSums();
        persist();
    }

    // ------------------------------------------------------------ server calls
    function draftPayload(extra = {}) {
        return {
            idempotency_key: state.key,
            type: state.type,
            dining_table_id: state.type === 'dine_in' ? state.tableId : null,
            guests: state.type === 'dine_in' && state.guests ? Number(state.guests) : null,
            customer_name: state.customer.trim() || null,
            customer_phone: (state.phone ?? '').trim() || null,
            items: state.lines.map((l) => ({ id: l.id, qty: l.qty, note: l.note || null, modifiers: l.mods })),
            ...extra,
        };
    }
    const linesPayload = () => state.lines.map((l) => ({ id: l.id, qty: l.qty, note: l.note || null, modifiers: l.mods }));

    async function call(url, body) {
        try {
            return (await api(url, { method: 'POST', body })).data;
        } catch (error) {
            if (error.status === 409 && state.ticket) {
                toast(t('pos.conflict'), 'error', 6000);
                await openTicket(state.ticket.id, { keepLines: true });
            }
            throw error;
        }
    }
    const ticketUrl = (id, path = '') => `${data.urls.tickets}/${id}${path}`;

    /**
     * Make sure the server has everything on screen: create the ticket (unpaid)
     * or add the new round, then apply a pending discount. Returns the ticket.
     */
    async function sync() {
        if (!state.ticket) {
            let tk = await call(data.urls.orders, draftPayload());
            if (state.discount) {
                tk = await call(ticketUrl(tk.id, '/discount'), {
                    version: tk.version, type: state.discount.type, value: state.discount.input, reason: state.discount.reason, approval: state.discount.approval,
                });
            }
            state.ticket = tk; state.lines = []; state.discount = null;
            return tk;
        }
        if (state.lines.length) {
            state.ticket = await call(ticketUrl(state.ticket.id, '/items'), { version: state.ticket.version, items: linesPayload() });
            state.lines = [];
        }
        return state.ticket;
    }

    async function send() {
        if (busy) return;
        busy = true; update();
        try {
            const tk = await sync();
            toast(`${t('pos.saved_send')} #${tk.number}`, 'success');
            const wasDine = tk.type === 'dine_in';
            reset();
            if (wasDine) setView('tables');
        } catch (error) {
            if (error.status !== 409) toast(error.status ? error.message : t('pos.offline_retry'), 'error', 6000);
        } finally {
            busy = false; update(); refreshTickets();
        }
    }

    async function pay() {
        if (busy) return;
        const due = preview().total;
        const tenders = await paymentDialog(due);
        if (!tenders) return;
        busy = true; update();
        try {
            let done;
            if (!state.ticket) {
                // Counter sale: one request places, discounts and pays (retry-safe by idempotency key).
                const d = state.discount;
                const payload = draftPayload({
                    payments: tenders,
                    discount: d ? { type: d.type, value: d.input, reason: d.reason || null, approval: d.approval || null } : null,
                });
                const receipt = receiptSnapshot(tenders);
                try {
                    done = await call(data.urls.orders, payload);
                } catch (error) {
                    if (error.status !== 0) throw error;
                    // No connection: keep the sale on this device and send it when the network is back.
                    // Its own time goes with it, so reports and the invoice show when it really happened.
                    payload.sold_at = receipt.at.toISOString().replace(/\.\d{3}Z$/, 'Z');
                    queueSale(payload, due, tenders);
                    reset();
                    showQueued(due, tenders, receipt);
                    return;
                }
            } else {
                const tk = await sync();
                done = await call(ticketUrl(tk.id, '/pay'), { version: tk.version, payments: tenders });
            }
            reset();
            showDone(done);
        } catch (error) {
            if (error.status !== 409) toast(error.status ? error.message : t('pos.offline_retry'), 'error', 6000);
        } finally {
            busy = false; update(); refreshTickets();
        }
    }

    function reset() {
        state = blank();
        update();
    }

    async function openTicket(id, { keepLines = false } = {}) {
        const lines = keepLines ? state.lines : [];
        try {
            const { data: tk } = await api(ticketUrl(id));
            state = { ...blank(), ticket: tk, lines, type: tk.type, tableId: tk.table_id };
            setView('order');
            update();
        } catch (error) {
            toast(error.status ? error.message : t('pos.offline_retry'), 'error');
        }
    }

    // ------------------------------------------------------------ approvals, voids and discounts
    /** Run fn(approval) — directly if allowed, otherwise after a manager types their PIN. */
    async function withApproval(kind, fn) {
        if (data.can[kind]) return fn(null);
        let approvers = [];
        try { approvers = (await api(`${data.urls.approvers}?for=${kind}`)).data.approvers; } catch { /* shown as empty */ }
        return approvalDialog(approvers, fn);
    }

    async function voidLine(line) {
        const reason = await reasonDialog(t('pos.void_title'), line.name, t('pos.void_reasons').split('|'));
        if (!reason) return;
        try {
            await withApproval('void', async (approval) => {
                state.ticket = await call(ticketUrl(state.ticket.id, `/lines/${line.id}/void`), { version: state.ticket.version, reason, approval });
                update();
            });
        } catch (error) {
            if (error && error.status !== 409) toast(error.status ? error.message : t('pos.offline_retry'), 'error');
        }
    }

    async function discount() {
        const current = state.ticket
            ? (state.ticket.discount_type ? { type: state.ticket.discount_type } : null)
            : state.discount;
        const choice = await discountDialog(current);
        if (!choice) return;
        if (choice.type === 'none') {
            if (state.ticket) {
                try { state.ticket = await call(ticketUrl(state.ticket.id, '/discount'), { version: state.ticket.version, type: 'none' }); } catch (e) { if (e.status !== 409) toast(e.message, 'error'); }
            }
            state.discount = null; update();
            return;
        }
        try {
            await withApproval('discount', async (approval) => {
                if (state.ticket) {
                    state.ticket = await call(ticketUrl(state.ticket.id, '/discount'), { version: state.ticket.version, type: choice.type, value: choice.input, reason: choice.reason, approval });
                } else {
                    // A new order keeps the discount until it is sent; the server checks it then.
                    const minor = parseMoney(choice.input);
                    state.discount = { ...choice, value: minor, approval };
                }
                update();
            });
        } catch (error) {
            if (error && error.status !== 409) toast(error.status ? error.message : t('pos.offline_retry'), 'error');
        }
    }

    // ------------------------------------------------------------ dialogs
    function dialog(cls, title, body, actions) {
        const d = h('dialog', { class: `dialog ${cls}` },
            h('div', { class: 'dialog__body' }, h('h2', { class: 'dialog__title' }, title), body),
            h('div', { class: 'dialog__foot' }, ...actions));
        document.body.append(d);
        d.addEventListener('close', () => d.remove());
        d.showModal();
        return d;
    }

    /** "12.5" → 1250, invalid → null */
    function parseMoney(value) {
        const v = String(value).trim();
        if (!/^\d{1,9}(\.\d{1,2})?$/.test(v)) return null;
        const [whole, fraction = ''] = v.split('.');
        return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    }

    function keypad(onKey) {
        const keys = ['1', '2', '3', '4', '5', '6', '7', '8', '9', '.', '0', 'back'];
        return h('div', { class: 'keypad' }, keys.map((k) => h('button', {
            type: 'button', 'aria-label': k === 'back' ? t('pos.remove') : k, onclick: () => onKey(k),
        }, k === 'back' ? icon('delete') : k)));
    }

    function pickModifiers(item) {
        return new Promise((resolve) => {
            const groups = item.groups.map((id) => groupsById.get(id)).filter(Boolean);
            const chosen = new Map(groups.map((g) => [g.id, new Set()]));
            let result = null;
            const add = h('button', { type: 'button', class: 'btn btn--primary' });
            const refresh = () => {
                const ready = groups.every((g) => chosen.get(g.id).size >= g.min);
                const extra = [...chosen.values()].flatMap((s) => [...s]).reduce((sum, id) => sum + optionsById.get(id).price, 0);
                add.disabled = !ready;
                add.textContent = `${t('pos.mods_add')} · ${money(item.price + extra)}`;
                d.querySelectorAll('[data-option]').forEach((b) => b.setAttribute('aria-pressed', String(chosen.get(Number(b.dataset.group)).has(Number(b.dataset.option)))));
            };
            const body = h('div', { class: 'mods' }, groups.map((g) => h('fieldset', { class: 'mods__group' },
                h('legend', {}, h('span', {}, g.name), h('small', {}, g.min > 0
                    ? (g.min === g.max ? t('pos.mods_pick', { count: g.min }) : t('pos.mods_range', { min: g.min, max: g.max }))
                    : t('pos.mods_optional', { max: g.max }))),
                h('div', { class: 'mods__options' }, g.options.map((o) => h('button', {
                    type: 'button', class: 'choice', dataset: { group: g.id, option: o.id }, 'aria-pressed': 'false',
                    onclick: () => {
                        const set = chosen.get(g.id);
                        if (set.has(o.id)) set.delete(o.id);
                        else if (g.max === 1) { set.clear(); set.add(o.id); }
                        else if (set.size < g.max) set.add(o.id);
                        refresh();
                    },
                }, h('span', {}, o.name), h('small', {}, o.price > 0 ? `+${money(o.price)}` : '')))))));
            const cancel = h('button', { type: 'button', class: 'btn', onclick: () => d.close() }, t('pos.cancel'));
            add.addEventListener('click', () => { result = [...chosen.values()].flatMap((s) => [...s]); d.close(); });
            const d = dialog('dialog--mods', item.name, body, [cancel, add]);
            d.addEventListener('close', () => { resolve(result); els.search.focus(); });
            refresh();
        });
    }

    /** Resolves with the tenders [{method, amount}] or null. */
    function paymentDialog(due) {
        return new Promise((resolve) => {
            const tenders = [];
            let method = 'cash';
            let entry = '';
            let result = null;
            const paidSoFar = () => tenders.reduce((s, x) => s + x.minor, 0);
            const cardSoFar = () => tenders.filter((x) => x.method === 'card').reduce((s, x) => s + x.minor, 0);

            const display = h('div', { class: 'pay__display', 'aria-live': 'polite' });
            const list = h('ul', { class: 'pay__tenders' });
            const status = h('div', { class: 'pay__status' });
            const quick = h('div', { class: 'pay__quick' });
            const methodButtons = ['cash', 'card'].map((m) => h('button', {
                type: 'button', class: 'choice', 'aria-pressed': String(m === method),
                onclick: () => { method = m; entry = ''; refresh(); },
            }, icon(m === 'cash' ? 'banknote' : 'credit-card'), t(`pos.${m}`)));
            const addBtn = h('button', { type: 'button', class: 'btn', onclick: () => addTender() }, t('pos.add_tender'));
            const finish = h('button', { type: 'button', class: 'btn btn--accent btn--lg', onclick: () => complete() }, t('pos.complete_payment'));

            const remaining = () => Math.max(0, due - paidSoFar());
            function addTender(amount = parseMoney(entry || '0')) {
                const left = remaining();
                if (amount === null || amount <= 0) return;
                if (method === 'card' && amount > left) amount = left;
                if (method === 'card' && amount === 0) return;
                tenders.push({ method, minor: amount });
                entry = '';
                refresh();
            }
            function complete() {
                if (entry !== '') addTender();
                // Nothing typed: the rest is paid exactly with the selected method.
                if (remaining() > 0 && paidSoFar() === 0 && tenders.length === 0) tenders.push({ method, minor: due });
                if (paidSoFar() < due) { refresh(); return; }
                result = tenders.map((x) => ({ method: x.method, amount: money(x.minor).replace(/,/g, '') }));
                d.close();
            }
            function refresh() {
                methodButtons.forEach((b, i) => b.setAttribute('aria-pressed', String(['cash', 'card'][i] === method)));
                display.textContent = entry === '' ? money(method === 'card' ? remaining() : remaining()) : entry;
                display.classList.toggle('muted', entry === '');
                list.replaceChildren(...tenders.map((x, i) => h('li', {},
                    h('span', {}, icon(x.method === 'cash' ? 'banknote' : 'credit-card'), ' ', t(`pos.${x.method}`)),
                    h('span', {}, money(x.minor), ' ', h('button', { type: 'button', class: 'icon-btn', 'aria-label': t('pos.remove'), onclick: () => { tenders.splice(i, 1); refresh(); } }, icon('x'))))));
                const paid = paidSoFar();
                const change = paid - due;
                status.className = `pay__status${change > 0 ? ' is-change' : ''}`;
                status.replaceChildren(
                    h('span', {}, change >= 0 && paid > 0 ? t('pos.change_label') : t('pos.remaining')),
                    h('span', {}, cur(change >= 0 && paid > 0 ? change : remaining())));
                const left = remaining();
                const notes = [left];
                for (const n of [500, 1000, 5000, 10000, 20000, 50000]) {
                    const r = Math.ceil(left / n) * n;
                    if (r > left && !notes.includes(r)) notes.push(r);
                    if (notes.length === 4) break;
                }
                quick.hidden = method !== 'cash' || left === 0;
                quick.replaceChildren(...notes.map((amt, i) => h('button', { type: 'button', onclick: () => addTender(amt) }, i === 0 ? t('pos.exact') : money(amt))));
                addBtn.disabled = left === 0;
                finish.disabled = left > 0 && entry === '' && tenders.length > 0;
                finish.textContent = left === 0 ? t('pos.complete_payment') : `${t('pos.complete_payment')} · ${t(`pos.${method}`)}`;
            }

            const body = h('div', { class: 'pay' },
                h('div', { class: 'pay__left' },
                    h('div', { class: 'pay__due' }, h('span', { class: 'pay__due-label' }, t('pos.total_due')), h('span', { class: 'pay__due-value' }, cur(due))),
                    h('div', { class: 'pay__methods' }, methodButtons),
                    quick, list, status),
                h('div', { class: 'stack-sm' }, display, keypad((k) => {
                    if (k === 'back') entry = entry.slice(0, -1);
                    else if (k === '.' && (entry.includes('.') || entry === '')) return;
                    else if (/\.\d\d$/.test(entry)) return;
                    else entry += k;
                    refresh();
                }), addBtn));
            const cancel = h('button', { type: 'button', class: 'btn', onclick: () => d.close() }, t('pos.cancel'));
            const d = dialog('dialog--wide', t('pos.pay'), body, [cancel, finish]);
            d.addEventListener('close', () => resolve(result));
            d.addEventListener('keydown', (e) => {
                if (/^[0-9.]$/.test(e.key)) { entry += e.key; refresh(); }
                if (e.key === 'Backspace') { entry = entry.slice(0, -1); refresh(); }
                if (e.key === 'Enter') { e.preventDefault(); complete(); }
            });
            refresh();
            finish.focus();
        });
    }

    function reasonDialog(title, subject, presets) {
        return new Promise((resolve) => {
            let result = null;
            const input = h('input', { class: 'input', maxlength: '160', placeholder: t('pos.reason'), 'aria-label': t('pos.reason') });
            const ok = h('button', { type: 'button', class: 'btn btn--danger' }, t('pos.void'));
            const refresh = () => { ok.disabled = input.value.trim().length < 3; };
            input.addEventListener('input', refresh);
            const body = h('div', { class: 'stack' },
                h('p', { class: 'muted' }, subject),
                h('div', { class: 'choices' }, presets.map((p) => h('button', { type: 'button', class: 'choice', onclick: () => { input.value = p; refresh(); } }, p))),
                input);
            ok.addEventListener('click', () => { result = input.value.trim(); d.close(); });
            const d = dialog('', title, body, [h('button', { type: 'button', class: 'btn', onclick: () => d.close() }, t('pos.cancel')), ok]);
            d.addEventListener('close', () => resolve(result));
            refresh();
        });
    }

    function discountDialog(current) {
        return new Promise((resolve) => {
            let result = null;
            let type = 'percent';
            const value = h('input', { class: 'input', inputmode: 'decimal', dir: 'ltr', 'aria-label': t('pos.discount') });
            const reason = h('input', { class: 'input', maxlength: '160', placeholder: t('pos.reason'), 'aria-label': t('pos.reason') });
            const kinds = ['percent', 'amount'].map((k) => h('button', { type: 'button', class: 'choice', onclick: () => { type = k; refresh(); } }, t(`pos.${k}`)));
            const presets = h('div', { class: 'choices' }, [5, 10, 15, 20, 50].map((p) => h('button', { type: 'button', class: 'choice', onclick: () => { type = 'percent'; value.value = String(p); refresh(); } }, `${p}%`)));
            const apply = h('button', { type: 'button', class: 'btn btn--primary' }, t('pos.apply'));
            const refresh = () => {
                kinds.forEach((b, i) => b.setAttribute('aria-pressed', String(['percent', 'amount'][i] === type)));
                const v = parseMoney(value.value);
                apply.disabled = v === null || v <= 0 || (type === 'percent' && v > 10000);
            };
            value.addEventListener('input', refresh);
            apply.addEventListener('click', () => {
                const input = value.value.trim();
                // Percent travels as basis points ("12.5" → 1250); amount as minor units.
                result = { type, input, value: parseMoney(input), reason: reason.value.trim() || null };
                d.close();
            });
            const actions = [h('button', { type: 'button', class: 'btn', onclick: () => d.close() }, t('pos.cancel'))];
            if (current) actions.unshift(h('button', { type: 'button', class: 'btn btn--ghost', onclick: () => { result = { type: 'none' }; d.close(); } }, t('pos.discount_remove')));
            actions.push(apply);
            const body = h('div', { class: 'stack' }, h('div', { class: 'pay__methods' }, kinds), presets, value, reason);
            const d = dialog('', t('pos.discount'), body, actions);
            d.addEventListener('close', () => resolve(result));
            refresh();
            value.focus();
        });
    }

    function approvalDialog(approvers, fn) {
        return new Promise((resolve, reject) => {
            let who = approvers[0]?.id ?? null;
            let pin = '';
            const dots = h('div', { class: 'pay__display', 'aria-live': 'polite' });
            const error = h('p', { class: 'field__error', role: 'alert' });
            const people = h('div', { class: 'choices' }, approvers.map((a) => h('button', {
                type: 'button', class: 'choice', dataset: { user: a.id }, onclick: () => { who = a.id; refresh(); },
            }, a.name)));
            const ok = h('button', { type: 'button', class: 'btn btn--primary' }, t('pos.approve'));
            const refresh = () => {
                people.querySelectorAll('[data-user]').forEach((b) => b.setAttribute('aria-pressed', String(Number(b.dataset.user) === who)));
                dots.textContent = '•'.repeat(pin.length) || '—';
                ok.disabled = who === null || pin.length < 4;
            };
            ok.addEventListener('click', async () => {
                ok.disabled = true;
                try {
                    await fn({ user_id: who, pin });
                    d.close();
                    resolve(true);
                } catch (e) {
                    pin = '';
                    error.textContent = e?.message ?? t('pos.offline_retry');
                    if (e?.status === 409 || e?.status === 429) { d.close(); reject(e); return; }
                    refresh();
                }
            });
            const body = h('div', { class: 'stack' },
                h('p', { class: 'muted' }, approvers.length ? t('pos.approval_hint') : t('pos.no_approvers')),
                people, dots, error,
                keypad((k) => { if (k === 'back') pin = pin.slice(0, -1); else if (/\d/.test(k) && pin.length < 6) pin += k; refresh(); }));
            const d = dialog('', t('pos.approval_title'), body, [h('button', { type: 'button', class: 'btn', onclick: () => { d.close(); resolve(false); } }, t('pos.cancel')), ok]);
            refresh();
        });
    }

    // ------------------------------------------------------------ offline sales
    // A paid counter sale made without a connection waits here (localStorage,
    // this browser only) and is sent again with the same idempotency key, so a
    // sale the server did receive is never recorded twice.
    const outboxKey = data.outbox_key;
    const readOutbox = () => { try { return JSON.parse(localStorage.getItem(outboxKey) || '[]'); } catch { return []; } };
    function writeOutbox(list) {
        try { localStorage.setItem(outboxKey, JSON.stringify(list)); } catch { /* storage full or blocked */ }
        renderOutbox();
    }
    function queueSale(payload, due, tenders) {
        writeOutbox([...readOutbox(), { payload, total: due, paid: tenders.reduce((s, x) => s + (x.amount ? parseMoney(x.amount) ?? 0 : 0), 0), at: Date.now(), error: null }]);
    }
    const changeFor = (due, tenders) => {
        const cash = tenders.filter((x) => x.method === 'cash').reduce((s, x) => s + (parseMoney(x.amount ?? '') ?? 0), 0);
        const card = tenders.filter((x) => x.method === 'card').reduce((s, x) => s + (parseMoney(x.amount ?? '') ?? 0), 0);
        return Math.max(0, cash - Math.max(0, due - card));
    };
    function showQueued(due, tenders, receipt) {
        const change = changeFor(due, tenders);
        if (data.auto_print) printOfflineReceipt(receipt, { drawer: receipt.cash > 0 });
        else if (receipt.cash > 0) kickDrawer();
        const print = h('button', { type: 'button', class: 'btn', onclick: () => printOfflineReceipt(receipt) }, icon('printer'), t('pos.print_offline'));
        const next = h('button', { type: 'button', class: 'btn btn--primary' }, t('pos.new_order'));
        const body = h('div', { class: 'done' },
            h('span', { class: 'done__icon' }, icon('wifi-off')),
            h('p', {}, t('pos.outbox_saved_hint')),
            h('p', { class: 'done__change' }, change > 0 ? `${t('pos.change_due')}: ${cur(change)}` : cur(due)));
        const d = dialog('', t('pos.outbox_saved'), body, [print, next]);
        next.addEventListener('click', () => d.close());
        d.addEventListener('close', () => els.search.focus());
        next.focus();
    }
    let flushing = false;
    async function flushOutbox() {
        if (flushing || !navigator.onLine) return;
        const pending = readOutbox().filter((x) => !x.error);
        if (!pending.length) return;
        flushing = true;
        let sent = 0;
        try {
            for (const entry of pending) {
                try {
                    await api(data.urls.orders, { method: 'POST', body: entry.payload });
                    writeOutbox(readOutbox().filter((x) => x.payload.idempotency_key !== entry.payload.idempotency_key));
                    sent++;
                } catch (error) {
                    // Still offline, signed out or a server hiccup: try again later, in order.
                    if (error.status === 0 || error.status === 401 || error.status === 419 || error.status >= 500) break;
                    // Refused for good (an item removed, the shift closed): keep it for a manager to see.
                    writeOutbox(readOutbox().map((x) => (x.payload.idempotency_key === entry.payload.idempotency_key ? { ...x, error: error.message } : x)));
                }
            }
        } finally {
            flushing = false;
            if (sent) { toast(t('pos.outbox_sent', { count: sent }), 'success'); refreshTickets(); }
        }
    }
    function renderOutbox() {
        const list = readOutbox();
        const failed = list.filter((x) => x.error).length;
        els.outbox.hidden = list.length === 0;
        els.outbox.classList.toggle('pbar__chip--danger', failed > 0);
        els.outboxLabel.textContent = failed > 0 ? t('pos.outbox_failed', { count: failed }) : t('pos.outbox_pending', { count: list.length });
    }
    function showOutbox() {
        const list = readOutbox();
        const rows = list.map((x) => h('li', { class: 'outbox__row' },
            h('span', {}, new Date(x.at).toLocaleTimeString(document.documentElement.lang, { hour: '2-digit', minute: '2-digit' })),
            h('strong', {}, cur(x.total)),
            x.error ? h('span', { class: 'outbox__error' }, x.error) : h('span', { class: 'muted' }, t('pos.outbox_waiting'))));
        const close = h('button', { type: 'button', class: 'btn' }, t('pos.cancel'));
        const retry = h('button', { type: 'button', class: 'btn btn--primary' }, t('pos.outbox_retry'));
        const actions = [close, retry];
        if (list.some((x) => x.error)) {
            actions.unshift(h('button', { type: 'button', class: 'btn btn--danger', onclick: async () => {
                d.close();
                if (await confirm({ title: t('pos.outbox_discard'), message: t('pos.outbox_discard_confirm'), confirmLabel: t('pos.outbox_discard') })) {
                    writeOutbox(readOutbox().filter((x) => !x.error));
                }
            } }, t('pos.outbox_discard')));
        }
        const d = dialog('', t('pos.outbox_title'), h('ul', { class: 'outbox' }, rows), actions);
        close.addEventListener('click', () => d.close());
        retry.addEventListener('click', () => {
            writeOutbox(readOutbox().map((x) => ({ ...x, error: null })));
            d.close();
            flushOutbox();
        });
    }

    /** Everything an offline receipt shows, taken before the cart is cleared. */
    function receiptSnapshot(tenders) {
        const p = preview();
        const lines = state.lines.map((l) => ({
            name: itemsById.get(l.id)?.name ?? '',
            mods: (l.mods || []).map((m) => optionsById.get(m)?.name).filter(Boolean),
            qty: l.qty,
            total: unitPrice(l) * l.qty,
        }));
        const cash = tenders.filter((x) => x.method === 'cash').reduce((s, x) => s + (parseMoney(x.amount ?? '') ?? 0), 0);
        const card = tenders.filter((x) => x.method === 'card').reduce((s, x) => s + (parseMoney(x.amount ?? '') ?? 0), 0);
        const cardPaid = tenders.some((x) => x.method === 'card') ? (card || Math.max(0, p.total - cash)) : 0;
        return { at: new Date(), ref: state.key.slice(0, 8).toUpperCase(), lines, ...p, cash, card: cardPaid, change: changeFor(p.total, tenders) };
    }

    /** ZATCA phase-1 QR: TLV (seller, VAT no., time, total, VAT) in base64, same as the server's. */
    function zatcaPayload(total, vat, at) {
        const enc = new TextEncoder();
        const decimal = (minor) => (minor / 100).toFixed(2);
        const fields = [data.receipt.name, data.receipt.vat_number, at.toISOString().replace(/\.\d{3}Z$/, 'Z'), decimal(total), decimal(vat)];
        const bytes = [];
        fields.forEach((value, i) => {
            const v = enc.encode(value).slice(0, 255);
            bytes.push(i + 1, v.length, ...v);
        });
        return btoa(String.fromCharCode(...bytes));
    }

    const pad = (n) => String(n).padStart(2, '0');
    const stamp = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())} ${pad(d.getHours())}:${pad(d.getMinutes())}`;

    /** The offline receipt in the shape the thermal printer driver draws. */
    function offlineReceiptData(r) {
        const rc = data.receipt;
        const totals = [];
        if (r.discount) totals.push([t('pos.discount'), `-${money(r.discount)}`, false]);
        totals.push([t('pos.subtotal'), money(r.subtotal), false], [t('pos.vat'), money(r.tax), false], [t('pos.total'), cur(r.total), true]);
        if (r.cash) totals.push([t('pos.paid_cash'), money(r.cash), false]);
        if (r.card) totals.push([t('pos.paid_card'), money(r.card), false]);
        if (r.change) totals.push([t('pos.change_label'), money(r.change), false]);
        return {
            width: rc.width,
            rtl: document.documentElement.dir === 'rtl',
            header: [rc.name, rc.address, rc.phone, rc.vat_number ? `${t('pos.vat_number')}: ${rc.vat_number}` : null].filter(Boolean),
            title: t('pos.offline_receipt_title'),
            big: r.ref,
            meta: [[t('pos.offline_receipt_ref'), r.ref], ['', stamp(r.at)]],
            lines: r.lines.map((l) => ({ name: l.name, detail: l.mods.join(' · '), qty: l.qty, total: money(l.total) })),
            totals,
            qr: rc.vat_number ? zatcaPayload(r.total, r.tax, r.at) : null,
            notes: [t('pos.offline_receipt_note'), rc.footer].filter(Boolean),
        };
    }

    /** A provisional receipt printed from this page, so it works with no connection at all. */
    async function printOfflineReceipt(r, { drawer = false } = {}) {
        if (printer?.connected) {
            try { await printer.print(offlineReceiptData(r), { drawer }); return; } catch { toast(t('pos.printer_failed'), 'error'); }
        }
        const rc = data.receipt;
        const row = (label, value, cls = '') => h('div', { class: `offline-receipt__row ${cls}` }, h('span', {}, label), h('bdi', { dir: 'ltr' }, value));
        let qr = null;
        if (rc.vat_number && typeof window.qrcode === 'function') {
            const code = window.qrcode(0, 'M');
            code.addData(zatcaPayload(r.total, r.tax, r.at));
            code.make();
            qr = h('img', { class: 'offline-receipt__qr', src: code.createDataURL(4, 2), alt: 'ZATCA QR' });
        }
        const area = h('div', { class: `offline-receipt paper-${rc.width}`, id: 'print-area' },
            h('h1', {}, rc.name),
            rc.address ? h('p', {}, rc.address) : null,
            rc.vat_number ? h('p', {}, `${t('pos.vat_number')}: `, h('bdi', { dir: 'ltr' }, rc.vat_number)) : null,
            h('p', { class: 'offline-receipt__title' }, t('pos.offline_receipt_title')),
            h('p', {}, `${t('pos.offline_receipt_ref')} `, h('bdi', { dir: 'ltr' }, r.ref), ' · ', h('bdi', { dir: 'ltr' }, stamp(r.at))),
            h('div', { class: 'offline-receipt__lines' }, r.lines.map((l) => h('div', { class: 'offline-receipt__line' },
                h('span', {}, `${l.qty} × ${l.name}`, l.mods.length ? h('small', {}, l.mods.join(' · ')) : null),
                h('bdi', { dir: 'ltr' }, money(l.total))))),
            r.discount ? row(t('pos.discount'), `-${money(r.discount)}`) : null,
            row(t('pos.subtotal'), money(r.subtotal)),
            row(t('pos.vat'), money(r.tax)),
            row(t('pos.total'), cur(r.total), 'offline-receipt__grand'),
            r.cash ? row(t('pos.paid_cash'), money(r.cash)) : null,
            r.card ? row(t('pos.paid_card'), money(r.card)) : null,
            r.change ? row(t('pos.change_label'), money(r.change)) : null,
            qr,
            h('p', { class: 'offline-receipt__note' }, t('pos.offline_receipt_note')),
            rc.footer ? h('p', {}, rc.footer) : null);
        document.getElementById('print-area')?.remove();
        document.body.append(area);
        window.print();
    }

    // ------------------------------------------------------------ receipt printer (ESC/POS over Web Serial)
    const printer = window.EscPos ? new window.EscPos.Printer(data.printer_key) : null;

    /** The server's receipt to the thermal printer when one is connected, else the browser's print. */
    async function printOrder(order, { drawer = false } = {}) {
        if (printer?.connected) {
            try {
                const { data: receipt } = await api(data.urls.receipt_data.replace('__ID__', String(order.id)));
                await printer.print(receipt, { drawer });
                return;
            } catch {
                toast(t('pos.printer_failed'), 'error', 6000);
            }
        }
        printReceipt(order.receipt_url);
    }

    async function kickDrawer() {
        if (!printer?.connected || !printer.settings.drawer) return;
        try { await printer.openDrawer(); } catch { toast(t('pos.printer_failed'), 'error'); }
    }

    function renderPrinter() {
        els.printerStatus.textContent = printer?.connected ? t('pos.printer_connected') : t('pos.printer_none');
    }

    function printerDialog() {
        const body = h('div', { class: 'stack' });
        const close = h('button', { type: 'button', class: 'btn' }, t('pos.cancel'));
        const d = dialog('', t('pos.printer_title'), body, [close]);
        close.addEventListener('click', () => d.close());
        const draw = () => {
            if (!printer || !window.EscPos.Printer.supported()) {
                body.replaceChildren(h('p', {}, t('pos.printer_unsupported')));
                return;
            }
            const baud = h('select', { class: 'select', id: 'printer-baud', onchange: () => { printer.settings.baud = Number(baud.value); printer.save(); } },
                [9600, 19200, 38400, 57600, 115200].map((b) => h('option', { value: String(b), selected: printer.settings.baud === b }, String(b))));
            const toggle = (key, label) => h('label', { class: 'checkbox' },
                h('input', { type: 'checkbox', checked: !!printer.settings[key], onchange: (e) => { printer.settings[key] = e.target.checked; printer.save(); } }), h('span', {}, label));
            const busyAction = (label, cls, fn) => h('button', { type: 'button', class: `btn ${cls}`, onclick: async (e) => {
                e.target.disabled = true;
                try { await fn(); } catch (error) { if (error?.name !== 'NotFoundError') toast(t('pos.printer_failed'), 'error'); }
                e.target.disabled = false;
                renderPrinter(); draw();
            } }, label);
            body.replaceChildren(
                h('p', { class: printer.connected ? 'printer-state printer-state--ok' : 'printer-state' }, icon('printer'), printer.connected ? t('pos.printer_connected') : t('pos.printer_none')),
                h('p', { class: 'muted small' }, t('pos.printer_hint')),
                h('div', { class: 'field' }, h('label', { class: 'label', for: 'printer-baud' }, t('pos.printer_baud')), baud),
                toggle('cut', t('pos.printer_cut')),
                toggle('drawer', t('pos.printer_drawer')),
                h('div', { class: 'row-actions' },
                    printer.connected
                        ? busyAction(t('pos.printer_forget'), '', () => printer.forget())
                        : busyAction(t('pos.printer_connect'), 'btn--primary', () => printer.choose()),
                    printer.connected ? busyAction(t('pos.printer_test'), '', () => printer.print(testReceipt())) : null,
                    printer.connected ? busyAction(t('pos.printer_open_drawer'), '', async () => {
                        await printer.openDrawer();
                        try { await api(data.urls.drawer, { method: 'POST', body: { reason: 'no sale' } }); } catch { /* logged when online */ }
                    }) : null));
        };
        draw();
    }

    function testReceipt() {
        const rc = data.receipt;
        return {
            width: rc.width, rtl: document.documentElement.dir === 'rtl',
            header: [rc.name], title: t('pos.printer_test'), big: '123', meta: [['', stamp(new Date())]],
            lines: [{ name: 'شاورما دجاج — Chicken shawarma', detail: 'جبنة · Cheese', qty: 2, total: '23.00' }],
            totals: [[t('pos.total'), cur(2300), true]], qr: 'TEST', notes: [rc.footer || ''],
        };
    }

    /** Prints the receipt in a hidden frame (no new tab); the page prints itself when loaded. */
    function printReceipt(url) {
        const frame = h('iframe', { class: 'print-frame', src: `${url}?print=1`, title: t('pos.print'), tabindex: '-1', 'aria-hidden': 'true' });
        document.body.append(frame);
        setTimeout(() => frame.remove(), 60000);
    }

    function showDone(order) {
        const cash = (order.cash_minor ?? 0) > 0;
        if (data.auto_print) printOrder(order, { drawer: cash });
        else if (cash) kickDrawer();
        const print = h('button', { type: 'button', class: 'btn', onclick: () => printOrder(order) }, icon('printer'), t('pos.print'));
        const next = h('button', { type: 'button', class: 'btn btn--primary' }, t('pos.new_order'));
        const body = h('div', { class: 'done' },
            h('span', { class: 'stub' }, h('span', { class: 'stub__number' }, `#${order.number}`)),
            h('p', { class: 'done__change' }, order.change_minor > 0 ? `${t('pos.change_due')}: ${cur(order.change_minor)}` : t('pos.payment_done')));
        const d = dialog('', t('pos.order_placed'), body, [print, next]);
        next.addEventListener('click', () => d.close());
        d.addEventListener('close', () => els.search.focus());
        next.focus();
    }

    // ------------------------------------------------------------ tables and open tickets
    async function refreshTickets() {
        try {
            tickets = (await api(data.urls.tickets)).data.tickets;
        } catch { return; }
        const dineIn = tickets.filter((x) => x.type === 'dine_in');
        const setCount = (name, n) => {
            const el = document.querySelector(`[data-count="${name}"]`);
            el.hidden = n === 0;
            el.textContent = n;
        };
        setCount('tables', new Set(dineIn.map((x) => x.table_id)).size);
        setCount('tickets', tickets.length);
        if (view === 'tables') renderFloor();
        if (view === 'tickets') renderTickets();
    }

    const minutesAgo = (iso) => Math.max(0, Math.floor((Date.now() - Date.parse(iso)) / 60000));

    function ticketCard(tk, title) {
        const age = minutesAgo(tk.placed_at);
        return h('button', { type: 'button', class: `table-card is-busy${age >= 45 ? ' is-late' : ''}`, onclick: () => openTicket(tk.id) },
            h('span', { class: 'table-card__name' }, title),
            h('span', { class: 'table-card__meta' }, [`#${tk.number}`, `${age} ${t('pos.min_ago')}`, tk.guests ? `${tk.guests} ${t('pos.guests')}` : null, tk.customer_name]
                .filter(Boolean).flatMap((part, i) => [i ? ' · ' : null, h('bdi', {}, part)]).filter(Boolean)),
            h('span', { class: 'table-card__total' }, cur(tk.total_minor)));
    }

    function renderFloor() {
        if (data.tables.length === 0) {
            els.floor.replaceChildren(h('div', { class: 'empty floor__empty' }, icon('armchair'), h('h3', {}, t('pos.no_tables'))));
            return;
        }
        const byTable = new Map();
        for (const tk of tickets) if (tk.type === 'dine_in') byTable.set(tk.table_id, [...(byTable.get(tk.table_id) ?? []), tk]);
        els.floor.replaceChildren(...data.tables.map((tb) => {
            const open = byTable.get(tb.id) ?? [];
            if (open.length === 1) return ticketCard(open[0], tb.name);
            if (open.length > 1) {
                // Several tickets on one table (split groups): show each.
                return h('div', { class: 'stack-sm' }, open.map((tk) => ticketCard(tk, tb.name)));
            }
            return h('button', {
                type: 'button', class: 'table-card',
                onclick: () => { reset(); state.type = 'dine_in'; state.tableId = tb.id; setView('order'); update(); },
            }, h('span', { class: 'table-card__name' }, tb.name), h('span', { class: 'table-card__meta' }, `${tb.seats} ${t('pos.seats')} · ${t('pos.free')}`));
        }));
    }

    function renderTickets() {
        if (tickets.length === 0) {
            els.tickets.replaceChildren(h('div', { class: 'empty floor__empty' }, icon('clock'), h('h3', {}, t('pos.no_tickets'))));
            return;
        }
        els.tickets.replaceChildren(...tickets.map((tk) => ticketCard(tk, tk.type === 'dine_in' ? `${t('pos.table')} ${tk.table ?? ''}` : (tk.customer_name || t('pos.takeaway')))));
    }

    function setView(next) {
        view = next;
        root.dataset.view = next;
        document.querySelectorAll('[data-view]').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.view === next)));
        root.querySelectorAll('[data-pane]').forEach((p) => { p.hidden = p.dataset.pane !== next; });
        if (next === 'tables') renderFloor();
        if (next === 'tickets') renderTickets();
        if (next !== 'order') refreshTickets();
    }

    // ------------------------------------------------------------ events
    els.grid.addEventListener('click', (e) => {
        const tile = e.target.closest('.tile');
        if (tile) addItem(Number(tile.dataset.id));
    });
    els.rail.addEventListener('click', (e) => {
        const b = e.target.closest('[data-category]');
        if (!b) return;
        filter.category = b.dataset.category;
        renderMenu();
    });
    els.search.addEventListener('input', () => { filter.query = els.search.value; renderMenu(); });
    els.search.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            const first = els.grid.querySelector('.tile');
            if (first) { addItem(Number(first.dataset.id)); els.search.select(); }
        }
    });
    root.querySelectorAll('[data-type]').forEach((b) => b.addEventListener('click', () => {
        state.type = b.dataset.type;
        if (state.type !== 'dine_in') state.tableId = null;
        update();
    }));
    els.table.addEventListener('change', () => { state.tableId = els.table.value ? Number(els.table.value) : null; update(); });
    els.guests.addEventListener('input', () => { state.guests = els.guests.value; persist(); });
    els.customer.addEventListener('input', () => { state.customer = els.customer.value; persist(); });

    // A known phone fills in the name and tells the cashier this is a regular.
    let phoneTimer = null;
    let phoneLookup = null;
    els.phone.addEventListener('input', () => {
        state.phone = els.phone.value;
        persist();
        clearTimeout(phoneTimer);
        phoneLookup?.abort();
        const digits = state.phone.replace(/[^0-9\u0660-\u0669]/g, '');
        if (digits.length < 7) { els.customerHint.hidden = true; return; }
        phoneTimer = setTimeout(async () => {
            phoneLookup = new AbortController();
            try {
                const { data: found } = await api(`${data.urls.customers}?phone=${encodeURIComponent(state.phone)}`, { signal: phoneLookup.signal });
                const c = found.customer;
                if (c?.name && !state.customer.trim()) { state.customer = c.name; els.customer.value = c.name; persist(); }
                els.customerHint.textContent = c
                    ? [t('pos.customer_returning').replace(':count', String(c.visits)), c.notes].filter(Boolean).join(' · ')
                    : t('pos.customer_new');
                els.customerHint.hidden = false;
            } catch { /* lookup is a convenience; the order still saves the phone */ }
        }, 350);
    });
    els.clear.addEventListener('click', async () => {
        if (state.lines.length && !(await confirm({ title: t('pos.clear'), message: state.ticket ? t('pos.discard_changes') : t('pos.clear_confirm'), confirmLabel: t('pos.clear') }))) return;
        reset();
    });
    els.send.addEventListener('click', send);
    els.pay.addEventListener('click', pay);
    els.discount.addEventListener('click', discount);
    els.bill.addEventListener('click', () => state.ticket && window.open(`${state.ticket.receipt_url}?print=1`, '_blank', 'noopener'));
    document.querySelectorAll('.pbar__tab').forEach((b) => b.addEventListener('click', () => setView(b.dataset.view)));
    document.addEventListener('keydown', (e) => {
        if (document.querySelector('dialog[open]')) return;
        if (e.key === '/' && document.activeElement !== els.search) { e.preventDefault(); els.search.focus(); }
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey) && !els.pay.disabled) { e.preventDefault(); pay(); }
    });
    document.addEventListener('click', (e) => {
        const menu = document.querySelector('.pbar__menu[open]');
        if (menu && !menu.contains(e.target)) menu.removeAttribute('open');
    });

    // Clock and background refresh of open tickets (tables view, counters).
    const tick = () => { els.clock.textContent = new Date().toLocaleTimeString(document.documentElement.lang, { hour: '2-digit', minute: '2-digit' }); };
    tick();
    setInterval(tick, 15000);
    setInterval(() => { if (!document.hidden) refreshTickets(); }, 15000);

    els.outbox.addEventListener('click', showOutbox);
    els.printerButton?.addEventListener('click', () => { document.querySelector('.pbar__menu')?.removeAttribute('open'); printerDialog(); });
    printer?.restore().then(renderPrinter);
    renderPrinter();
    window.addEventListener('online', flushOutbox);
    setInterval(flushOutbox, 20000);

    update();
    refreshTickets();
    renderOutbox();
    flushOutbox();
})();

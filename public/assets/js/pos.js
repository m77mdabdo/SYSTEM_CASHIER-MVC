/**
 * Point of sale screen.
 * The browser only sends item ids, modifier ids, quantities and notes — prices and VAT
 * are always recomputed on the server. Totals here are a live preview.
 */
(() => {
    'use strict';

    const root = document.getElementById('pos');
    if (!root) return;

    const { api, toast, t, money, readJson, confirm } = window.POS;
    const data = readJson('pos-data');
    const itemsById = new Map(data.items.map((item) => [item.id, item]));
    const groupsById = new Map(data.modifier_groups.map((group) => [group.id, group]));
    const optionsById = new Map(data.modifier_groups.flatMap((group) => group.options.map((o) => [o.id, o])));
    const $ = (id) => document.getElementById(id);

    const els = {
        search: $('pos-search'), grid: $('pos-grid'), cats: $('pos-categories'), cart: $('pos-cart'),
        tableWrap: $('pos-table-wrap'), table: $('pos-table'), subtotal: $('pos-subtotal'), tax: $('pos-tax'),
        total: $('pos-total'), cash: $('pos-cash'), paid: $('pos-paid'), quick: $('pos-quick'), change: $('pos-change'),
        pay: $('pos-pay'), payLabel: $('pos-pay-label'), clear: $('pos-clear'),
    };

    // ---------------------------------------------------------------- state
    const blank = () => ({ lines: [], type: 'takeaway', tableId: null, method: 'cash', paid: '', key: newKey() });
    let state = restore() ?? blank();
    let filter = { category: '', query: '' };
    let submitting = false;

    function newKey() {
        if (window.crypto?.randomUUID) return window.crypto.randomUUID();
        const b = window.crypto.getRandomValues(new Uint8Array(16));
        b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80;
        const h = [...b].map((x) => x.toString(16).padStart(2, '0')).join('');
        return `${h.slice(0, 8)}-${h.slice(8, 12)}-${h.slice(12, 16)}-${h.slice(16, 20)}-${h.slice(20)}`;
    }

    function persist() {
        try { sessionStorage.setItem(data.storage_key, JSON.stringify(state)); } catch { /* storage may be unavailable */ }
    }

    function restore() {
        try {
            const saved = JSON.parse(sessionStorage.getItem(data.storage_key) || 'null');
            if (!saved || !Array.isArray(saved.lines)) return null;
            saved.lines = saved.lines
                .map((line) => ({ ...line, mods: Array.isArray(line.mods) ? line.mods : [] }))
                .filter((line) => itemsById.has(line.id) && line.mods.every((id) => optionsById.has(id)));
            return saved;
        } catch { return null; }
    }

    // ---------------------------------------------------------------- money
    function totals() {
        const sum = state.lines.reduce((acc, line) => acc + unitPrice(line) * line.qty, 0);
        const rate = data.tax_rate_bps;
        if (data.prices_include_tax) {
            const denominator = 10000 + rate;
            const tax = Math.floor((2 * sum * rate + denominator) / (2 * denominator));
            return { subtotal: sum - tax, tax, total: sum };
        }
        const tax = Math.floor((sum * rate + 5000) / 10000);
        return { subtotal: sum, tax, total: sum + tax };
    }

    /** "12.5" → 1250, invalid → null */
    function parseMoney(value) {
        const v = String(value).trim();
        if (!/^\d{1,9}(\.\d{1,2})?$/.test(v)) return null;
        const [whole, fraction = ''] = v.split('.');
        return Number(whole) * 100 + Number(fraction.padEnd(2, '0'));
    }

    // ---------------------------------------------------------------- menu
    function renderMenu() {
        const query = filter.query.toLowerCase();
        const visible = data.items.filter((item) =>
            (filter.category === '' || String(item.category_id) === filter.category) &&
            (query === '' || item.name.toLowerCase().includes(query) || item.sku.toLowerCase().includes(query)));

        if (data.items.length === 0) return;
        els.grid.replaceChildren(...visible.map(tile));
        if (visible.length === 0) {
            const empty = document.createElement('p');
            empty.className = 'empty';
            empty.textContent = t('pos.no_match');
            els.grid.append(empty);
        }
    }

    function tile(item) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'tile';
        button.dataset.id = item.id;
        const name = document.createElement('span');
        name.className = 'tile__name';
        name.textContent = item.name;
        const price = document.createElement('span');
        price.className = 'tile__price';
        price.textContent = `${money(item.price)} ${data.currency}`;
        button.append(name, price);
        const qty = state.lines.filter((l) => l.id === item.id).reduce((a, l) => a + l.qty, 0);
        if (qty > 0) {
            const badge = document.createElement('span');
            badge.className = 'tile__qty';
            badge.textContent = qty;
            button.append(badge);
        }
        return button;
    }

    // ---------------------------------------------------------------- cart
    function unitPrice(line) {
        return itemsById.get(line.id).price + line.mods.reduce((sum, id) => sum + (optionsById.get(id)?.price ?? 0), 0);
    }

    async function addItem(id) {
        const item = itemsById.get(id);
        let mods = [];
        if (item.groups.length > 0) {
            mods = await pickModifiers(item);
            if (mods === null) return;
        }
        const key = mods.slice().sort((a, b) => a - b).join(',');
        const line = state.lines.find((l) => l.id === id && !l.note && l.mods.slice().sort((a, b) => a - b).join(',') === key);
        if (line) line.qty = Math.min(999, line.qty + 1);
        else state.lines.push({ id, qty: 1, note: '', mods });
        update();
        const el = els.grid.querySelector(`.tile[data-id="${id}"]`);
        el?.classList.remove('is-flash');
        void el?.offsetWidth;
        el?.classList.add('is-flash');
    }

    function renderCart() {
        if (state.lines.length === 0) {
            const li = document.createElement('li');
            li.className = 'cart__empty';
            li.innerHTML = '<svg class="icon" aria-hidden="true"><use></use></svg><span></span>';
            li.querySelector('use').setAttribute('href', `${data.icons}#i-receipt`);
            li.querySelector('span').textContent = t('pos.empty_cart');
            els.cart.replaceChildren(li);
            return;
        }

        els.cart.replaceChildren(...state.lines.map((line, index) => {
            const item = itemsById.get(line.id);
            const li = document.createElement('li');
            li.className = 'cart__line';
            li.dataset.index = index;
            li.innerHTML = `
                <div><div class="cart__name"></div><div class="cart__unit"></div></div>
                <div class="cart__sum"></div>
                <div class="cart__controls">
                    <span class="stepper">
                        <button type="button" data-step="-1" aria-label="-">−</button>
                        <output></output>
                        <button type="button" data-step="1" aria-label="+">+</button>
                    </span>
                    <input class="input cart__note" maxlength="120">
                </div>`;
            li.querySelector('.cart__name').textContent = item.name;
            if (line.mods.length) {
                const mods = document.createElement('div');
                mods.className = 'cart__mods';
                mods.textContent = line.mods.map((m) => optionsById.get(m)?.name).filter(Boolean).join(' · ');
                li.querySelector('.cart__name').after(mods);
            }
            li.querySelector('.cart__unit').textContent = `${money(unitPrice(line))} × ${line.qty}`;
            li.querySelector('.cart__sum').textContent = money(unitPrice(line) * line.qty);
            li.querySelector('output').textContent = line.qty;
            const note = li.querySelector('.cart__note');
            note.value = line.note;
            note.placeholder = t('pos.note_placeholder');
            note.setAttribute('aria-label', t('pos.note_placeholder'));
            return li;
        }));
    }

    function renderTotals() {
        const { subtotal, tax, total } = totals();
        els.subtotal.textContent = money(subtotal);
        els.tax.textContent = money(tax);
        els.total.textContent = money(total);

        const isCash = state.method === 'cash';
        els.cash.hidden = !isCash;
        root.querySelectorAll('[data-method]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.method === state.method)));

        if (isCash) {
            if (document.activeElement !== els.paid) els.paid.value = state.paid;
            const paid = state.paid === '' ? total : parseMoney(state.paid);
            els.change.className = 'pos__change';
            if (total === 0) {
                els.change.textContent = '';
            } else if (paid === null || paid < total) {
                els.change.textContent = t('pos.insufficient');
                els.change.classList.add('is-short');
            } else {
                els.change.textContent = `${t('pos.change_due')}: ${money(paid - total)} ${data.currency}`;
                els.change.classList.add('is-ok');
            }
            renderQuickCash(total);
        }

        const count = state.lines.reduce((a, l) => a + l.qty, 0);
        document.getElementById('pos-jump-count').textContent = count;
        document.getElementById('pos-jump-total').textContent = `${money(total)} ${data.currency}`;
        els.payLabel.textContent = count === 0 ? t('pos.pay') : `${t('pos.pay')} · ${money(total)} ${data.currency}`;
        els.pay.disabled = !canPay();
    }

    function renderQuickCash(total) {
        const notes = [5, 10, 50, 100, 200, 500].map((n) => n * 100);
        const options = [total];
        for (const note of notes) {
            const rounded = Math.ceil(total / note) * note;
            if (rounded > total && !options.includes(rounded)) options.push(rounded);
            if (options.length === 4) break;
        }
        els.quick.replaceChildren(...options.map((amount, i) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.dataset.amount = amount;
            b.textContent = i === 0 ? t('pos.exact') : money(amount);
            return b;
        }));
    }

    function renderType() {
        root.querySelectorAll('[data-type]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.type === state.type)));
        els.tableWrap.hidden = state.type !== 'dine_in';
        if (state.type === 'dine_in' && els.table.options.length === 0) {
            const placeholder = new Option(t('pos.pick_table'), '');
            els.table.append(placeholder, ...data.tables.map((table) =>
                new Option(table.busy ? `${table.name} · ${t('pos.busy')}` : table.name, String(table.id))));
        }
        els.table.value = state.tableId ? String(state.tableId) : '';
    }

    function canPay() {
        if (submitting || state.lines.length === 0) return false;
        if (state.type === 'dine_in' && !state.tableId) return false;
        if (state.method === 'cash' && state.paid !== '') {
            const paid = parseMoney(state.paid);
            if (paid === null || paid < totals().total) return false;
        }
        return true;
    }

    function update() {
        renderMenu();
        renderCart();
        renderType();
        renderTotals();
        persist();
    }

    // ---------------------------------------------------------------- pay
    async function pay() {
        if (!canPay()) return;
        submitting = true;
        els.pay.classList.add('is-loading');
        els.payLabel.textContent = t('pos.paying');

        const payload = {
            idempotency_key: state.key,
            type: state.type,
            dining_table_id: state.type === 'dine_in' ? state.tableId : null,
            payment_method: state.method,
            paid: state.method === 'cash' && state.paid !== '' ? state.paid : null,
            items: state.lines.map((l) => ({ id: l.id, qty: l.qty, note: l.note || null, modifiers: l.mods })),
        };

        try {
            const { data: order } = await api(data.endpoint, { method: 'POST', body: payload });
            state = blank();
            persist();
            showDone(order);
        } catch (error) {
            // Keep the same idempotency key: retrying can never charge twice.
            const message = error.status ? error.message : t('pos.offline_retry');
            toast(message, 'error', 6000);
        } finally {
            submitting = false;
            els.pay.classList.remove('is-loading');
            update();
        }
    }

    /** Resolves with the chosen modifier ids, or null if the cashier cancels. */
    function pickModifiers(item) {
        return new Promise((resolve) => {
            const groups = item.groups.map((id) => groupsById.get(id)).filter(Boolean);
            const chosen = new Map(groups.map((g) => [g.id, new Set()]));
            const dialog = document.createElement('dialog');
            dialog.className = 'dialog dialog--mods';
            dialog.innerHTML = `
                <form method="dialog" class="dialog__body">
                    <h2 class="dialog__title"></h2>
                    <div class="mods"></div>
                </form>
                <div class="dialog__foot">
                    <button type="button" class="btn js-cancel"></button>
                    <button type="button" class="btn btn--primary js-add"></button>
                </div>`;
            dialog.querySelector('.dialog__title').textContent = item.name;
            dialog.querySelector('.js-cancel').textContent = t('pos.cancel');
            const addButton = dialog.querySelector('.js-add');

            const body = dialog.querySelector('.mods');
            for (const group of groups) {
                const fieldset = document.createElement('fieldset');
                fieldset.className = 'mods__group';
                const legend = document.createElement('legend');
                legend.innerHTML = '<span></span><small></small>';
                legend.querySelector('span').textContent = group.name;
                legend.querySelector('small').textContent = group.min > 0
                    ? (group.min === group.max ? t('pos.mods_pick', { count: group.min }) : t('pos.mods_range', { min: group.min, max: group.max }))
                    : t('pos.mods_optional', { max: group.max });
                const list = document.createElement('div');
                list.className = 'mods__options';
                for (const option of group.options) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'mods__option';
                    button.dataset.group = group.id;
                    button.dataset.option = option.id;
                    button.setAttribute('aria-pressed', 'false');
                    button.innerHTML = '<span></span><small></small>';
                    button.querySelector('span').textContent = option.name;
                    button.querySelector('small').textContent = option.price > 0 ? `+${money(option.price)}` : '';
                    list.append(button);
                }
                fieldset.append(legend, list);
                body.append(fieldset);
            }

            const refresh = () => {
                const ready = groups.every((g) => chosen.get(g.id).size >= g.min);
                const extra = [...chosen.values()].flatMap((s) => [...s]).reduce((sum, id) => sum + optionsById.get(id).price, 0);
                addButton.disabled = !ready;
                addButton.textContent = `${t('pos.mods_add')} · ${money(item.price + extra)}`;
                dialog.querySelectorAll('.mods__option').forEach((b) =>
                    b.setAttribute('aria-pressed', String(chosen.get(Number(b.dataset.group)).has(Number(b.dataset.option)))));
            };

            body.addEventListener('click', (e) => {
                const button = e.target.closest('.mods__option');
                if (!button) return;
                const group = groupsById.get(Number(button.dataset.group));
                const set = chosen.get(group.id);
                const id = Number(button.dataset.option);
                if (set.has(id)) set.delete(id);
                else if (group.max === 1) { set.clear(); set.add(id); }
                else if (set.size < group.max) set.add(id);
                refresh();
            });

            let result = null;
            const close = (value) => { result = value; dialog.close(); };
            dialog.querySelector('.js-cancel').addEventListener('click', () => close(null));
            addButton.addEventListener('click', () => close([...chosen.values()].flatMap((s) => [...s])));
            dialog.addEventListener('close', () => { dialog.remove(); resolve(result); els.search.focus(); });
            document.body.append(dialog);
            refresh();
            dialog.showModal();
        });
    }

    function showDone(order) {
        const dialog = document.createElement('dialog');
        dialog.className = 'dialog';
        dialog.innerHTML = `
            <div class="dialog__body done">
                <p class="muted js-title"></p>
                <p class="done__number"></p>
                <p class="done__change"></p>
            </div>
            <div class="dialog__foot">
                <a class="btn js-print" target="_blank" rel="noopener"></a>
                <button class="btn btn--primary js-new" type="button"></button>
            </div>`;
        dialog.querySelector('.js-title').textContent = t('pos.order_placed');
        dialog.querySelector('.done__number').textContent = `#${order.number}`;
        dialog.querySelector('.done__change').textContent = order.change_minor > 0
            ? `${t('pos.change_due')}: ${money(order.change_minor)} ${data.currency}` : '';
        const print = dialog.querySelector('.js-print');
        print.href = `${order.receipt_url}?print=1`;
        print.textContent = t('pos.print');
        const next = dialog.querySelector('.js-new');
        next.textContent = t('pos.new_order');
        const close = () => { dialog.close(); dialog.remove(); els.search.focus(); };
        next.addEventListener('click', close);
        dialog.addEventListener('close', () => dialog.remove());
        document.body.append(dialog);
        dialog.showModal();
        next.focus();
    }

    // ---------------------------------------------------------------- events
    els.grid.addEventListener('click', (e) => {
        const button = e.target.closest('.tile');
        if (button) addItem(Number(button.dataset.id));
    });

    els.cats.addEventListener('click', (e) => {
        const chip = e.target.closest('[data-category]');
        if (!chip) return;
        filter.category = chip.dataset.category;
        els.cats.querySelectorAll('[data-category]').forEach((c) => c.setAttribute('aria-pressed', String(c === chip)));
        renderMenu();
    });

    els.search.addEventListener('input', () => { filter.query = els.search.value.trim(); renderMenu(); });
    els.search.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') {
            const first = els.grid.querySelector('.tile');
            if (first) { addItem(Number(first.dataset.id)); els.search.select(); }
        } else if (e.key === 'Escape') {
            els.search.value = ''; filter.query = ''; renderMenu();
        }
    });

    els.cart.addEventListener('click', (e) => {
        const step = e.target.closest('[data-step]');
        if (!step) return;
        const index = Number(step.closest('.cart__line').dataset.index);
        const line = state.lines[index];
        line.qty += Number(step.dataset.step);
        if (line.qty <= 0) state.lines.splice(index, 1);
        line.qty = Math.min(999, line.qty);
        update();
    });

    els.cart.addEventListener('change', (e) => {
        if (!e.target.matches('.cart__note')) return;
        state.lines[Number(e.target.closest('.cart__line').dataset.index)].note = e.target.value.trim().slice(0, 120);
        persist();
    });

    root.addEventListener('click', (e) => {
        const type = e.target.closest('[data-type]');
        if (type) { state.type = type.dataset.type; update(); return; }
        const method = e.target.closest('[data-method]');
        if (method) { state.method = method.dataset.method; update(); return; }
        const quick = e.target.closest('[data-amount]');
        if (quick) { state.paid = money(Number(quick.dataset.amount)).replaceAll(',', ''); update(); }
    });

    els.table.addEventListener('change', () => { state.tableId = els.table.value ? Number(els.table.value) : null; update(); });
    els.paid.addEventListener('input', () => { state.paid = els.paid.value.trim(); renderTotals(); persist(); });
    els.pay.addEventListener('click', pay);
    els.clear.addEventListener('click', async () => {
        if (state.lines.length && !(await confirm({ message: t('pos.clear_confirm'), confirmLabel: t('pos.clear') }))) return;
        state = blank();
        update();
    });

    document.addEventListener('keydown', (e) => {
        const typing = e.target.matches('input, textarea, select');
        if (e.key === '/' && !typing) { e.preventDefault(); els.search.focus(); }
        if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); pay(); }
    });

    update();
    els.search.focus();
})();

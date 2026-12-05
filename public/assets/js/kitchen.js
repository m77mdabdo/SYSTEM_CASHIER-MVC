/**
 * Kitchen display: conditional polling (If-None-Match → 304 when nothing changed),
 * elapsed-time colouring, one-tap status moves and an optional chime for new orders.
 */
(() => {
    'use strict';

    const root = document.getElementById('kds');
    if (!root) return;

    const { api, toast, t, readJson } = window.POS;
    const cfg = readJson('kds-data');
    const status = document.getElementById('kds-status');
    const soundButton = document.getElementById('kds-sound');
    const next = { pending: 'start', preparing: 'ready', ready: 'served' };

    let etag = null;
    let orders = [];
    let known = new Set();
    let clockOffset = 0;
    let soundOn = false;
    let audio = null;
    let failures = 0;

    // A screen can follow one station (grill, drinks…); remembered on this device.
    const stationSelect = document.getElementById('kds-station');
    let station = '';
    try { station = localStorage.getItem(cfg.storage_key) ?? ''; } catch { /* storage may be blocked */ }
    if (stationSelect) {
        if (![...stationSelect.options].some((o) => o.value === station)) station = '';
        stationSelect.value = station;
        stationSelect.addEventListener('change', () => {
            station = stationSelect.value;
            try { localStorage.setItem(cfg.storage_key, station); } catch { /* ignore */ }
            etag = null;
            known = new Set();
            clearTimeout(timer);
            poll();
        });
    } else {
        station = '';
    }
    let timer = null;

    async function poll() {
        try {
            const url = station ? `${cfg.feed}?station=${encodeURIComponent(station)}` : cfg.feed;
            const response = await fetch(url, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', ...(etag ? { 'If-None-Match': etag } : {}) },
            });
            if (response.status === 401) { window.location.reload(); return; }
            if (response.status !== 304) {
                if (!response.ok) throw new Error(String(response.status));
                const data = await response.json();
                etag = response.headers.get('ETag');
                clockOffset = Date.parse(data.server_time) - Date.now();
                const fresh = data.orders.filter((o) => o.status === 'pending' && !known.has(o.id));
                if (known.size > 0 && fresh.length > 0) chime();
                known = new Set(data.orders.map((o) => o.id));
                orders = data.orders;
                render();
            }
            failures = 0;
            status.textContent = '';
        } catch {
            failures += 1;
            status.textContent = t('kitchen.offline');
        } finally {
            // Back off gently when the network is down.
            timer = setTimeout(poll, failures === 0 ? cfg.interval : Math.min(30000, cfg.interval * 2 ** failures));
        }
    }

    function minutes(order) {
        return Math.max(0, Math.floor((Date.now() + clockOffset - Date.parse(order.placed_at)) / 60000));
    }

    function render() {
        for (const column of ['pending', 'preparing', 'ready']) {
            const list = root.querySelector(`[data-list="${column}"]`);
            const items = orders.filter((o) => o.status === column);
            root.querySelector(`[data-count="${column}"]`).textContent = items.length;
            if (items.length === 0) {
                const empty = document.createElement('p');
                empty.className = 'kds__empty';
                empty.textContent = t('kitchen.empty');
                list.replaceChildren(empty);
                continue;
            }
            list.replaceChildren(...items.map(card));
        }
    }

    function card(order) {
        const el = document.createElement('article');
        el.className = 'ticket';
        el.dataset.id = order.id;
        const age = minutes(order);
        el.dataset.age = age >= 20 ? 'late' : age >= 10 ? 'warn' : 'ok';
        el.innerHTML = `
            <header class="ticket__head">
                <span class="ticket__number"></span>
                <span class="ticket__meta"></span>
                <span class="ticket__age"></span>
            </header>
            <ul class="ticket__items"></ul>
            <p class="ticket__note" hidden></p>`;
        el.querySelector('.ticket__number').textContent = `#${order.number}`;
        el.querySelector('.ticket__meta').textContent = order.type === 'dine_in'
            ? `${t('kitchen.dine_in')} · ${order.table ?? ''}` : t('kitchen.takeaway');
        el.querySelector('.ticket__age').textContent = `${age} ${t('kitchen.min')}`;
        el.querySelector('.ticket__items').replaceChildren(...order.items.map((item) => {
            const li = document.createElement('li');
            const qty = document.createElement('b');
            qty.textContent = `${item.qty}×`;
            const name = document.createElement('span');
            name.textContent = item.name;
            li.append(qty, name);
            if (item.modifiers && item.modifiers.length) {
                const mods = document.createElement('small');
                mods.className = 'ticket__mods';
                mods.textContent = item.modifiers.join(' · ');
                li.append(mods);
            }
            if (item.note) {
                const note = document.createElement('small');
                note.textContent = item.note;
                li.append(note);
            }
            return li;
        }));
        if (order.note) {
            const note = el.querySelector('.ticket__note');
            note.hidden = false;
            note.textContent = order.note;
        }
        if (cfg.can_update) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = `btn btn--lg btn--block ticket__action ticket__action--${order.status}`;
            button.dataset.advance = order.id;
            button.dataset.from = order.status;
            button.textContent = t(`kitchen.${next[order.status]}`);
            el.append(button);
        }
        return el;
    }

    root.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-advance]');
        if (!button || button.disabled) return;
        button.disabled = true;
        const id = Number(button.dataset.advance);
        try {
            const { data } = await api(cfg.advance.replace('__ID__', String(id)), { method: 'POST', body: { from: button.dataset.from } });
            // Optimistic local update; the next poll brings the authoritative state.
            orders = data.status === 'completed' ? orders.filter((o) => o.id !== id) : orders.map((o) => (o.id === id ? data : o));
            render();
        } catch (error) {
            toast(error.status === 422 ? t('kitchen.moved') : error.message, 'error');
            etag = null;
        } finally {
            button.disabled = false;
        }
    });

    // Optional chime (Web Audio; browsers need a click before playing sound).
    function chime() {
        if (!soundOn || !audio) return;
        const now = audio.currentTime;
        [880, 1320].forEach((frequency, i) => {
            const osc = audio.createOscillator();
            const gain = audio.createGain();
            osc.frequency.value = frequency;
            gain.gain.setValueAtTime(0.0001, now + i * 0.18);
            gain.gain.exponentialRampToValueAtTime(0.25, now + i * 0.18 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + i * 0.18 + 0.35);
            osc.connect(gain).connect(audio.destination);
            osc.start(now + i * 0.18);
            osc.stop(now + i * 0.18 + 0.4);
        });
    }

    soundButton?.addEventListener('click', () => {
        soundOn = !soundOn;
        audio ??= new (window.AudioContext || window.webkitAudioContext)();
        soundButton.setAttribute('aria-pressed', String(soundOn));
        soundButton.querySelector('span').textContent = t(soundOn ? 'kitchen.sound_on' : 'kitchen.sound_off');
        soundButton.querySelector('use')?.setAttribute('href', soundButton.querySelector('use').getAttribute('href').replace(/#i-.*/, soundOn ? '#i-bell' : '#i-bell-off'));
        if (soundOn) chime();
    });

    // Refresh elapsed times every 30 s without a request.
    setInterval(render, 30000);
    poll();
})();

/**
 * Shared front-end behaviour. No framework, no inline scripts (strict CSP).
 * - Instant navigation for back-office pages: links and GET forms load the next
 *   page with fetch and swap only the main area (no full reload, history kept).
 * - JSON API helper with CSRF, toasts, confirm dialogs.
 * Exposes window.POS = { api, toast, t, money, confirm, readJson, ApiError }.
 */
(() => {
    'use strict';

    const csrf = () => document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    let strings = readJson('i18n');

    function readJson(id, root = document) {
        const node = root.getElementById ? root.getElementById(id) : root.querySelector(`#${id}`);
        if (!node) return {};
        try { return JSON.parse(node.textContent || '{}'); } catch { return {}; }
    }

    function t(key, replace = {}) {
        let line = strings[key] ?? key;
        for (const [name, value] of Object.entries(replace)) line = line.replaceAll(':' + name, String(value));
        return line;
    }

    /** 1150 → "11.50" */
    function money(minor) {
        const sign = minor < 0 ? '-' : '';
        const abs = Math.abs(minor);
        return `${sign}${Math.floor(abs / 100).toLocaleString('en-US')}.${String(abs % 100).padStart(2, '0')}`;
    }

    class ApiError extends Error {
        constructor(message, status, errors = {}, data = null) {
            super(message);
            this.status = status;
            this.errors = errors;
            this.data = data;
        }
    }

    async function api(url, { method = 'GET', body, headers = {}, signal } = {}) {
        let response;
        try {
            response = await fetch(url, {
                method,
                signal,
                credentials: 'same-origin',
                headers: {
                    Accept: 'application/json',
                    ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
                    ...(method !== 'GET' ? { 'X-CSRF-Token': csrf() } : {}),
                    ...headers,
                },
                body: body !== undefined ? JSON.stringify(body) : undefined,
            });
        } catch (error) {
            if (error.name === 'AbortError') throw error;
            throw new ApiError(t('js.network_error'), 0);
        }

        if (response.status === 304) return { status: 304, data: null, response };
        let data = null;
        try { data = await response.json(); } catch { data = null; }

        if (!response.ok) {
            if (response.status === 401) window.location.reload();
            throw new ApiError(data?.message || t('js.network_error'), response.status, data?.errors || {}, data);
        }
        return { status: response.status, data, response };
    }

    function toast(message, type = 'info', timeout = 3600) {
        let stack = document.querySelector('.toast-stack');
        if (!stack) {
            stack = document.createElement('div');
            stack.className = 'toast-stack';
            stack.setAttribute('role', 'status');
            stack.setAttribute('aria-live', 'polite');
            document.body.append(stack);
        }
        const item = document.createElement('div');
        item.className = `toast toast--${type}`;
        item.textContent = message;
        stack.append(item);
        setTimeout(() => item.remove(), timeout);
    }

    /** Promise-based confirm dialog; resolves to false, or { reason } when confirmed. */
    function confirmDialog({ title, message, confirmLabel, danger = true, withReason = false }) {
        return new Promise((resolve) => {
            const dialog = document.createElement('dialog');
            dialog.className = 'dialog';
            dialog.innerHTML = `
                <form method="dialog">
                    <div class="dialog__body">
                        <h2 class="dialog__title"></h2>
                        <p class="secondary js-message"></p>
                        ${withReason ? `<div class="field"><label class="label" for="dlg-reason"></label>
                            <textarea id="dlg-reason" class="textarea" required maxlength="255"></textarea></div>` : ''}
                    </div>
                    <div class="dialog__foot">
                        <button type="button" class="btn js-cancel"></button>
                        <button type="submit" class="btn ${danger ? 'btn--danger-solid' : 'btn--primary'} js-confirm"></button>
                    </div>
                </form>`;
            dialog.querySelector('.dialog__title').textContent = title || t('js.confirm_title');
            dialog.querySelector('.js-message').textContent = message || '';
            dialog.querySelector('.js-cancel').textContent = t('js.cancel');
            dialog.querySelector('.js-confirm').textContent = confirmLabel || t('js.confirm');
            const reason = dialog.querySelector('#dlg-reason');
            if (reason) dialog.querySelector('label[for="dlg-reason"]').textContent = t('js.reason');

            const close = (value) => { dialog.close(); dialog.remove(); resolve(value); };
            dialog.querySelector('.js-cancel').addEventListener('click', () => close(false));
            dialog.addEventListener('cancel', (e) => { e.preventDefault(); close(false); });
            dialog.querySelector('form').addEventListener('submit', (e) => {
                e.preventDefault();
                if (reason && reason.value.trim() === '') { reason.focus(); return; }
                close({ reason: reason ? reason.value.trim() : '' });
            });
            document.body.append(dialog);
            dialog.showModal();
            (reason || dialog.querySelector('.js-confirm')).focus();
        });
    }

    // ------------------------------------------------------------ instant navigation
    const progress = () => document.querySelector('.nav-progress');
    const prefetched = new Map();

    function canSwap(url) {
        return url.origin === location.origin
            && document.querySelector('[data-main]') !== null
            && !document.body.hasAttribute('data-full-page');
    }

    function fetchPage(url) {
        const key = url.toString();
        const cached = prefetched.get(key);
        if (cached && Date.now() - cached.at < 10_000) return cached.promise;
        const promise = fetch(key, { credentials: 'same-origin', headers: { Accept: 'text/html', 'X-Instant': '1' } })
            .then(async (response) => ({ response, html: await response.text() }));
        prefetched.set(key, { at: Date.now(), promise });
        return promise;
    }

    async function visit(url, { push = true } = {}) {
        progress()?.classList.add('is-loading');
        try {
            const { response, html } = await fetchPage(url);
            prefetched.clear();
            const finalUrl = new URL(response.url);
            const next = new DOMParser().parseFromString(html, 'text/html');
            const main = next.querySelector('[data-main]');
            if (!response.ok && response.status !== 404 && response.status !== 403 || !main || next.body.hasAttribute('data-full-page')) {
                location.assign(finalUrl);
                return;
            }
            document.title = next.title;
            document.querySelector('[data-main]').replaceWith(main);
            const nav = next.querySelector('[data-nav]');
            if (nav) document.querySelector('[data-nav]')?.replaceWith(nav);
            const token = next.querySelector('meta[name="csrf-token"]')?.content;
            if (token) document.querySelector('meta[name="csrf-token"]').content = token;
            strings = { ...strings, ...readJson('i18n', next) };
            if (push) history.pushState({ instant: true }, '', finalUrl);
            else if (finalUrl.href !== location.href) history.replaceState({ instant: true }, '', finalUrl);
            window.scrollTo(0, 0);
            document.querySelector('.sidebar')?.classList.remove('is-open');
            afterRender();
        } catch {
            location.assign(url);
        } finally {
            progress()?.classList.remove('is-loading');
        }
    }

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        if (link.target || link.hasAttribute('download') || link.hasAttribute('data-full')) return;
        const url = new URL(link.href, location.href);
        if (!canSwap(url) || (url.pathname === location.pathname && url.search === location.search && url.hash)) return;
        event.preventDefault();
        visit(url);
    });

    // Prefetch on hover so most clicks render instantly.
    document.addEventListener('pointerover', (event) => {
        const link = event.target.closest?.('a[href]');
        if (!link || link.target || link.hasAttribute('data-full') || link.hasAttribute('download')) return;
        const url = new URL(link.href, location.href);
        if (canSwap(url) && url.href !== location.href) fetchPage(url).catch(() => prefetched.delete(url.toString()));
    }, { passive: true });

    window.addEventListener('popstate', () => {
        if (document.querySelector('[data-main]')) visit(new URL(location.href), { push: false });
    });

    // ------------------------------------------------------------ forms
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;

        // Forms with data-confirm ask first; data-confirm-reason adds a required reason.
        if (form.dataset.confirm && form.dataset.confirmed !== '1') {
            event.preventDefault();
            const result = await confirmDialog({
                title: form.dataset.confirmTitle,
                message: form.dataset.confirm,
                confirmLabel: form.dataset.confirmLabel,
                withReason: form.hasAttribute('data-confirm-reason'),
            });
            if (!result) return;
            if (form.hasAttribute('data-confirm-reason')) {
                let input = form.querySelector('input[name="reason"]');
                if (!input) {
                    input = Object.assign(document.createElement('input'), { type: 'hidden', name: 'reason' });
                    form.append(input);
                }
                input.value = result.reason;
            }
            form.dataset.confirmed = '1';
            form.requestSubmit(event.submitter ?? undefined);
            return;
        }

        // GET forms (filters, search) navigate instantly.
        // getAttribute: a field named "method" or "action" would shadow form.method / form.action.
        if ((form.getAttribute('method') || 'get').toLowerCase() === 'get' && !form.hasAttribute('data-full')) {
            const url = new URL(form.getAttribute('action') || location.href, location.href);
            url.search = new URLSearchParams(new FormData(form)).toString();
            if (canSwap(url)) {
                event.preventDefault();
                visit(url);
                return;
            }
        }

        // Guard against double submits.
        const button = event.submitter;
        if (button) setTimeout(() => button.classList.add('is-loading'), 0);
    });

    document.addEventListener('change', (event) => {
        const el = event.target;
        if (el instanceof HTMLElement && el.matches('[data-autosubmit]')) el.closest('form')?.requestSubmit();
    });

    document.addEventListener('click', (event) => {
        const toggle = event.target.closest('[data-toggle-sidebar]');
        const sidebar = document.querySelector('.sidebar');
        if (toggle && sidebar) { sidebar.classList.toggle('is-open'); return; }
        if (sidebar?.classList.contains('is-open') && !event.target.closest('.sidebar')) sidebar.classList.remove('is-open');
    });

    // Colour inputs mirror into their text field (settings).
    document.addEventListener('input', (event) => {
        const el = event.target;
        if (el instanceof HTMLInputElement && el.dataset.mirror) {
            const target = document.getElementById(el.dataset.mirror);
            if (target) target.value = el.value;
        }
    });

    // PIN keypad on the lock screen (touch devices; typing still works).
    document.addEventListener('click', (event) => {
        const key = event.target.closest('[data-pin-pad] [data-key]');
        if (!key) return;
        const input = key.closest('form').querySelector('input[name="pin"]');
        if (key.dataset.key === 'back') input.value = input.value.slice(0, -1);
        else if (input.value.length < 6) input.value += key.dataset.key;
        input.focus();
    });

    document.addEventListener('click', (event) => {
        if (event.target.closest('[data-print-page]')) window.print();
    });

    // Demo logins on the sign-in page: fill the form and sign in.
    document.addEventListener('click', (event) => {
        const button = event.target.closest('[data-demo-login]');
        const form = document.querySelector('form[action$="/login"]');
        if (!button || !form) return;
        form.querySelector('input[name="email"]').value = button.dataset.demoLogin;
        form.querySelector('input[name="password"]').value = document.querySelector('[data-demo-password]')?.textContent.trim() ?? '';
        form.requestSubmit();
    });

    function afterRender() {
        const flash = readJson('flash');
        if (flash.success) toast(flash.success, 'success');
        if (flash.error) toast(flash.error, 'error', 6000);
    }

    afterRender();
    window.POS = { api, toast, t, money, confirm: confirmDialog, readJson, ApiError };
})();

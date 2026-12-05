/**
 * Shared front-end behaviour (no framework, no inline scripts — CSP friendly).
 * Exposes window.POS = { api, toast, t, money, confirm }.
 */
(() => {
    'use strict';

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';
    const strings = readJson('i18n');

    function readJson(id) {
        const node = document.getElementById(id);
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
        const whole = Math.floor(abs / 100).toLocaleString('en-US');
        return `${sign}${whole}.${String(abs % 100).padStart(2, '0')}`;
    }

    class ApiError extends Error {
        constructor(message, status, errors = {}) {
            super(message);
            this.status = status;
            this.errors = errors;
        }
    }

    async function api(url, { method = 'GET', body, headers = {}, signal } = {}) {
        const response = await fetch(url, {
            method,
            signal,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                ...(body !== undefined ? { 'Content-Type': 'application/json' } : {}),
                ...(method !== 'GET' ? { 'X-CSRF-Token': csrf } : {}),
                ...headers,
            },
            body: body !== undefined ? JSON.stringify(body) : undefined,
        });

        if (response.status === 304) return { status: 304, data: null, response };

        let data = null;
        try { data = await response.json(); } catch { data = null; }

        if (!response.ok) {
            if (response.status === 401) window.location.reload();
            throw new ApiError(data?.message || t('js.network_error'), response.status, data?.errors || {});
        }
        return { status: response.status, data, response };
    }

    function toast(message, type = 'info', timeout = 3800) {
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
                        <p class="muted js-message"></p>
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

    // Forms with data-confirm ask before submitting; data-confirm-reason adds a required reason field.
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.dataset.confirm || form.dataset.confirmed === '1') return;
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
        form.requestSubmit();
    });

    // Prevent double submits on regular forms.
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || event.defaultPrevented) return;
        const button = event.submitter;
        if (button) setTimeout(() => button.classList.add('is-loading'), 0);
    });

    // Selects that submit their form on change (filters).
    document.addEventListener('change', (event) => {
        const el = event.target;
        if (el instanceof HTMLElement && el.matches('[data-autosubmit]')) el.closest('form')?.requestSubmit();
    });

    // Mobile sidebar.
    document.addEventListener('click', (event) => {
        const toggle = event.target.closest('[data-toggle-sidebar]');
        const sidebar = document.querySelector('.sidebar');
        if (toggle && sidebar) { sidebar.classList.toggle('is-open'); return; }
        if (sidebar?.classList.contains('is-open') && !event.target.closest('.sidebar')) sidebar.classList.remove('is-open');
    });

    // Server flash messages → toasts.
    const flash = readJson('flash');
    if (flash.success) toast(flash.success, 'success');
    if (flash.error) toast(flash.error, 'error', 6000);

    window.POS = { api, toast, t, money, confirm: confirmDialog, readJson, ApiError };
})();

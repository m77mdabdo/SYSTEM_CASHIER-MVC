// Thermal receipt printing without the print dialog: the receipt is drawn on a
// canvas (so Arabic shapes correctly on any printer) and sent as an ESC/POS
// raster image over Web Serial, followed by a cut and, for cash, a drawer kick.
// Works in Chrome and Edge with a USB or serial receipt printer.
(() => {
    'use strict';

    const ESC = 0x1b;
    const GS = 0x1d;

    /** ESC/POS bytes for a monochrome image: GS v 0, 8 dots per byte, MSB first, black = 1. */
    function raster(image) {
        const { width, height, data } = image;
        const bytesPerRow = Math.ceil(width / 8);
        const out = new Uint8Array(8 + bytesPerRow * height);
        out.set([GS, 0x76, 0x30, 0x00, bytesPerRow & 0xff, bytesPerRow >> 8, height & 0xff, height >> 8]);
        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                const i = (y * width + x) * 4;
                // Transparent counts as white; dark enough counts as ink.
                const lum = data[i + 3] < 128 ? 255 : 0.299 * data[i] + 0.587 * data[i + 1] + 0.114 * data[i + 2];
                if (lum < 160) out[8 + y * bytesPerRow + (x >> 3)] |= 0x80 >> (x & 7);
            }
        }
        return out;
    }

    const commands = {
        init: () => new Uint8Array([ESC, 0x40]),
        center: () => new Uint8Array([ESC, 0x61, 0x01]),
        feed: (lines) => new Uint8Array([ESC, 0x64, lines]),
        // Feed to the cutter, then a partial cut.
        cut: () => new Uint8Array([GS, 0x56, 0x42, 0x03]),
        // Pulse drawer pin 2 (most drawers) for 50 ms on / 500 ms off.
        drawer: () => new Uint8Array([ESC, 0x70, 0x00, 0x19, 0xfa]),
    };

    function concat(parts) {
        const length = parts.reduce((n, p) => n + p.length, 0);
        const out = new Uint8Array(length);
        let at = 0;
        for (const part of parts) { out.set(part, at); at += part.length; }
        return out;
    }

    /**
     * Draws a receipt. r = {title, rtl, header: [lines], meta: [[label, value]],
     * lines: [{name, detail, qty, total}], totals: [[label, value, bold]], qr, notes: [lines]}
     */
    function draw(r, dots) {
        const pad = 8;
        const width = dots;
        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = 4000;
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, width, canvas.height);
        ctx.fillStyle = '#000';
        ctx.direction = r.rtl ? 'rtl' : 'ltr';
        const base = dots >= 576 ? 24 : 20;
        const font = (size, weight = 400) => `${weight} ${size}px Plex, system-ui, sans-serif`;
        const start = r.rtl ? width - pad : pad;
        const end = r.rtl ? pad : width - pad;
        let y = pad;

        const text = (value, { size = base, weight = 400, align = 'start' } = {}) => {
            ctx.font = font(size, weight);
            // Phone numbers, codes and other text with no Arabic letters read left to right.
            ctx.direction = r.rtl && /[\u0600-\u06FF]/.test(String(value)) ? 'rtl' : (r.rtl ? 'ltr' : ctx.direction);
            ctx.textAlign = align === 'center' ? 'center' : (align === 'start' ? (r.rtl ? 'right' : 'left') : (r.rtl ? 'left' : 'right'));
            const x = align === 'center' ? width / 2 : (align === 'start' ? start : end);
            ctx.fillText(value, x, y + size);
        };
        // Wraps long names inside the given width (start side).
        const wrap = (value, maxWidth, size, weight = 400) => {
            ctx.font = font(size, weight);
            const words = String(value).split(/\s+/);
            const rows = [];
            let row = '';
            for (const word of words) {
                const next = row ? `${row} ${word}` : word;
                if (ctx.measureText(next).width > maxWidth && row) { rows.push(row); row = word; } else { row = next; }
            }
            if (row) rows.push(row);
            return rows;
        };
        const pair = (label, value, { size = base, weight = 400 } = {}) => {
            text(label, { size, weight });
            ctx.save(); ctx.direction = 'ltr'; text(value, { size, weight, align: 'end' }); ctx.restore();
            y += Math.round(size * 1.45);
        };
        const rule = () => {
            ctx.fillRect(pad, y + 6, width - pad * 2, 2);
            y += 16;
        };

        text(r.header[0], { size: base + 8, weight: 600, align: 'center' });
        y += Math.round((base + 8) * 1.4);
        for (const line of r.header.slice(1)) {
            text(line, { size: base - 2, align: 'center' });
            y += Math.round(base * 1.35);
        }
        rule();
        text(r.title, { weight: 600, align: 'center' });
        y += Math.round(base * 1.5);
        if (r.big) {
            ctx.save(); ctx.direction = 'ltr'; text(r.big, { size: base * 2, weight: 600, align: 'center' }); ctx.restore();
            y += Math.round(base * 2.5);
        }
        for (const [label, value] of r.meta) pair(label, value, { size: base - 2 });
        rule();
        for (const line of r.lines) {
            const qtyText = `${line.qty} ×`;
            ctx.font = font(base);
            const amountWidth = 120;
            const rows = wrap(`${qtyText} ${line.name}`, width - pad * 2 - amountWidth, base);
            rows.forEach((row, i) => {
                text(row);
                if (i === 0) { ctx.save(); ctx.direction = 'ltr'; text(line.total, { align: 'end' }); ctx.restore(); }
                y += Math.round(base * 1.35);
            });
            if (line.detail) {
                for (const row of wrap(line.detail, width - pad * 2 - amountWidth, base - 4)) {
                    text(row, { size: base - 4 });
                    y += Math.round(base * 1.2);
                }
            }
        }
        rule();
        for (const [label, value, bold] of r.totals) pair(label, value, { size: bold ? base + 4 : base, weight: bold ? 600 : 400 });
        if (r.qr && typeof window.qrcode === 'function') {
            const code = window.qrcode(0, 'M');
            code.addData(r.qr);
            code.make();
            const count = code.getModuleCount();
            const cell = Math.max(2, Math.floor((dots >= 576 ? 240 : 200) / count));
            const size = cell * count;
            const left = Math.floor((width - size) / 2);
            y += 12;
            for (let row = 0; row < count; row++) {
                for (let col = 0; col < count; col++) {
                    if (code.isDark(row, col)) ctx.fillRect(left + col * cell, y + row * cell, cell, cell);
                }
            }
            y += size + 12;
        }
        for (const note of r.notes) {
            for (const row of wrap(note, width - pad * 2, base - 4)) {
                text(row, { size: base - 4, align: 'center' });
                y += Math.round(base * 1.25);
            }
        }
        y += pad;
        return ctx.getImageData(0, 0, width, y);
    }

    /** Bytes for one receipt: init, image, feed, cut, and the drawer kick when asked. */
    function job(receipt, { dots = 576, cut = true, drawer = false } = {}) {
        return concat([
            commands.init(),
            commands.center(),
            raster(draw(receipt, dots)),
            commands.feed(4),
            ...(cut ? [commands.cut()] : []),
            ...(drawer ? [commands.drawer()] : []),
        ]);
    }

    /** One receipt printer per browser, remembered between visits (Web Serial). */
    class Printer {
        constructor(storageKey) {
            this.storageKey = storageKey;
            this.port = null;
            try { this.settings = { baud: 9600, cut: true, drawer: true, ...JSON.parse(localStorage.getItem(storageKey) || '{}') }; } catch { this.settings = { baud: 9600, cut: true, drawer: true }; }
        }

        static supported() { return 'serial' in navigator; }

        save() { try { localStorage.setItem(this.storageKey, JSON.stringify(this.settings)); } catch { /* private mode */ } }

        get connected() { return this.port !== null; }

        /** Reopens a printer this browser was allowed to use before (no prompt). */
        async restore() {
            if (!Printer.supported() || !this.settings.enabled) return false;
            const ports = await navigator.serial.getPorts();
            if (!ports.length) return false;
            return this.open(ports[0]);
        }

        /** Asks the user to pick the printer (needs a click). */
        async choose() {
            const port = await navigator.serial.requestPort();
            const ok = await this.open(port);
            this.settings.enabled = ok;
            this.save();
            return ok;
        }

        async open(port) {
            try {
                if (!port.writable) await port.open({ baudRate: Number(this.settings.baud) || 9600 });
                this.port = port;
                return true;
            } catch {
                this.port = null;
                return false;
            }
        }

        async forget() {
            try { await this.port?.close(); } catch { /* already closed */ }
            try { await this.port?.forget?.(); } catch { /* older Chrome */ }
            this.port = null;
            this.settings.enabled = false;
            this.save();
        }

        async write(bytes) {
            if (!this.port?.writable) throw new Error('printer');
            const writer = this.port.writable.getWriter();
            try { await writer.write(bytes); } finally { writer.releaseLock(); }
        }

        async print(receipt, { drawer = false } = {}) {
            await this.write(job(receipt, {
                dots: receipt.width === 58 ? 384 : 576,
                cut: this.settings.cut,
                drawer: drawer && this.settings.drawer,
            }));
        }

        async openDrawer() { await this.write(concat([commands.init(), commands.drawer()])); }
    }

    window.EscPos = { raster, commands, draw, job, Printer };
})();

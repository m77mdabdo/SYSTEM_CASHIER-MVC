// ESC/POS encoder: exact bytes the printer receives. Run: node --test "tests/js/*.test.mjs"
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import vm from 'node:vm';

const context = { window: {}, navigator: {}, localStorage: { getItem: () => null, setItem: () => {} }, document: {} };
vm.createContext(context);
vm.runInContext(readFileSync(new URL('../../public/assets/js/escpos.js', import.meta.url), 'utf8'), context);
const { raster, commands, Printer } = context.window.EscPos;

/** A width × height RGBA image, black where paint(x, y) is true. */
function image(width, height, paint) {
    const data = new Uint8ClampedArray(width * height * 4).fill(255);
    for (let y = 0; y < height; y++) {
        for (let x = 0; x < width; x++) {
            if (paint(x, y)) data.fill(0, (y * width + x) * 4, (y * width + x) * 4 + 3);
        }
    }
    return { width, height, data };
}

test('raster header is GS v 0 with width in bytes and height in dots', () => {
    const bytes = raster(image(20, 3, () => false));
    assert.deepEqual([...bytes.slice(0, 8)], [0x1d, 0x76, 0x30, 0x00, 3, 0, 3, 0]);
    assert.equal(bytes.length, 8 + 3 * 3);
});

test('black dots are set bits, most significant first, rows padded to whole bytes', () => {
    // Row 0: first dot black. Row 1: dots 8 and 9 black (second byte). Row 2: last dot (19) black.
    const bytes = raster(image(20, 3, (x, y) => (y === 0 && x === 0) || (y === 1 && (x === 8 || x === 9)) || (y === 2 && x === 19)));
    assert.deepEqual([...bytes.slice(8)], [0x80, 0, 0, 0, 0xc0, 0, 0, 0, 0x10]);
});

test('transparent pixels print as white', () => {
    const img = image(8, 1, () => true);
    img.data.fill(0); // fully transparent black
    assert.deepEqual([...raster(img).slice(8)], [0]);
});

test('large images keep 16-bit sizes', () => {
    const bytes = raster(image(576, 300, () => false));
    assert.deepEqual([...bytes.slice(4, 8)], [72, 0, 300 & 0xff, 300 >> 8]);
});

test('cut and drawer commands', () => {
    assert.deepEqual([...commands.cut()], [0x1d, 0x56, 0x42, 0x03]);
    assert.deepEqual([...commands.drawer()], [0x1b, 0x70, 0x00, 0x19, 0xfa]);
    assert.deepEqual([...commands.init()], [0x1b, 0x40]);
});

test('printer settings default to cut and drawer at 9600 baud', () => {
    const p = new Printer('k');
    assert.equal(p.settings.baud, 9600);
    assert.equal(p.settings.cut, true);
    assert.equal(p.settings.drawer, true);
    assert.equal(p.connected, false);
});

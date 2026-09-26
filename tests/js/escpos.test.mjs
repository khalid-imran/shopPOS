// Run with: node tests/js/escpos.test.mjs
import assert from 'node:assert/strict';
import { EscPos, isPrintableAscii, toAscii } from '../../resources/js/printing/escpos.js';
import { qrBitmap } from '../../resources/js/printing/bitmap.js';

const text = (bytes) => Buffer.from(bytes).toString('latin1');
let passed = 0;
const test = (name, fn) => {
    fn();
    passed++;
    console.log(`  ✓ ${name}`);
};

test('ASCII fallback keeps receipts readable', () => {
    assert.equal(toAscii('৳ 508.75 — Café × 2'), 'Tk 508.75 - Cafe x 2');
    assert.equal(toAscii('চাল'), '???');
    assert.ok(isPrintableAscii('Total ৳ 50 — thanks'));
    assert.ok(!isPrintableAscii('মিনিকেট চাল'));
});

test('init, align, bold and size emit the right ESC/POS codes', () => {
    const out = new EscPos().init().align('center').bold(true).size(2, 2).encode();
    assert.deepEqual([...out], [0x1b, 0x40, 0x1b, 0x61, 1, 0x1b, 0x45, 1, 0x1d, 0x21, 0x11]);
});

test('pair() right-aligns to the paper width and wraps long names', () => {
    const p = new EscPos({ columns: 32 });
    p.pair('Subtotal', '508.75');
    const line = text(p.encode()).split('\n')[0];
    assert.equal(line.length, 32);
    assert.ok(line.startsWith('Subtotal') && line.endsWith('508.75'));

    const long = new EscPos({ columns: 32 }).pair('Parachute Coconut Oil 200ml extra large bottle', '1,80,000.00');
    const lines = text(long.encode()).split('\n').filter(Boolean);
    assert.ok(lines.length >= 2);
    assert.ok(lines.every((l) => l.length <= 32));
    assert.ok(lines.at(-1).endsWith('1,80,000.00'));
});

test('wrapped() never exceeds the column count', () => {
    const p = new EscPos({ columns: 32 }).wrapped('Goods once sold are exchangeable within 7 days with invoice. Thank you!');
    for (const l of text(p.encode()).split('\n').filter(Boolean)) assert.ok(l.length <= 32, l);
});

test('raster() uses GS v 0 in bands with correct width/height bytes', () => {
    const bitmap = { width: 384, height: 100, data: new Uint8Array(48 * 100).fill(0xff) };
    const out = new EscPos().raster(bitmap, 64).encode();
    // first band header: GS v 0 m xL xH yL yH
    assert.deepEqual([...out.slice(0, 8)], [0x1d, 0x76, 0x30, 0, 48, 0, 64, 0]);
    const second = 8 + 48 * 64;
    assert.deepEqual([...out.slice(second, second + 8)], [0x1d, 0x76, 0x30, 0, 48, 0, 36, 0]);
    assert.equal(out.length, 8 * 2 + 48 * 100);
});

test('QR bitmap fits the head width and is centred', () => {
    for (const width of [384, 576]) {
        const qr = qrBitmap('RS-000644', width, 6);
        assert.equal(qr.width, width);
        assert.equal(qr.data.length, (width / 8) * qr.height);
        assert.ok(qr.height <= width);
        // left margin is blank (centred), and there is black somewhere in the middle
        assert.equal(qr.data[(width / 8) * Math.floor(qr.height / 2)], 0);
        assert.ok(qr.data.some((b) => b !== 0));
    }
});

test('cut and feed', () => {
    assert.deepEqual([...new EscPos().feed(3).cut().encode()], [0x1b, 0x64, 3, 0x1d, 0x56, 0x42, 3]);
});

console.log(`OK — ${passed} ESC/POS encoder checks passed`);

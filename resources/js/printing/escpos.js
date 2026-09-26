/**
 * Minimal ESC/POS command encoder for 58 mm / 80 mm thermal receipt printers.
 * Text is sent as ASCII (most printers ship with a Latin code page only);
 * anything else — Bangla, logos, QR codes — goes through raster images.
 */

const ESC = 0x1b;
const GS = 0x1d;
const LF = 0x0a;

// Common typographic characters -> ASCII look-alikes; everything else non-ASCII becomes '?'.
const ASCII_MAP = {
    '৳': 'Tk', '—': '-', '–': '-', '‘': "'", '’': "'", '“': '"', '”': '"', '…': '...', '×': 'x', '·': '-', ' ': ' ', '−': '-',
};

export function toAscii(text) {
    return String(text ?? '')
        .replace(/[৳—–‘’“”…×· −]/g, (c) => ASCII_MAP[c])
        .normalize('NFKD')
        .replace(/[̀-ͯ]/g, '')
        .replace(/[^\x20-\x7e\n]/g, '?');
}

/** True when the text can be printed as plain ASCII without losing anything important. */
export function isPrintableAscii(text) {
    return !/[^\x20-\x7e\n৳—–‘’“”…×· −]/.test(String(text ?? ''));
}

export class EscPos {
    constructor({ columns = 32 } = {}) {
        this.columns = columns;
        this.chunks = [];
    }

    raw(bytes) {
        this.chunks.push(bytes instanceof Uint8Array ? bytes : Uint8Array.from(bytes));
        return this;
    }

    init() {
        return this.raw([ESC, 0x40]);
    }

    align(where = 'left') {
        return this.raw([ESC, 0x61, { left: 0, center: 1, right: 2 }[where] ?? 0]);
    }

    bold(on = true) {
        return this.raw([ESC, 0x45, on ? 1 : 0]);
    }

    /** width/height multipliers 1..2 */
    size(width = 1, height = 1) {
        return this.raw([GS, 0x21, ((width - 1) << 4) | (height - 1)]);
    }

    text(str) {
        const ascii = toAscii(str);
        const bytes = new Uint8Array(ascii.length);
        for (let i = 0; i < ascii.length; i++) bytes[i] = ascii.charCodeAt(i);
        return this.raw(bytes);
    }

    line(str = '') {
        return this.text(str).raw([LF]);
    }

    /** Word-wrap to the paper width (in characters for the current text size). */
    wrapped(str, columns = this.columns) {
        for (const paragraph of toAscii(str).split('\n')) {
            let current = '';
            for (const word of paragraph.split(/\s+/).filter(Boolean)) {
                if (!current) current = word;
                else if ((current + ' ' + word).length <= columns) current += ' ' + word;
                else {
                    this.line(current.slice(0, columns));
                    current = word.length > columns ? word.slice(0, columns) : word;
                }
            }
            this.line(current);
        }
        return this;
    }

    /** "Left ........ Right" on one line; the left side wraps if it does not fit. */
    pair(left, right, columns = this.columns) {
        const l = toAscii(left);
        const r = toAscii(right);
        if (l.length + r.length + 1 <= columns) {
            return this.line(l + ' '.repeat(columns - l.length - r.length) + r);
        }
        this.wrapped(l, columns);
        return this.line(' '.repeat(Math.max(0, columns - r.length)) + r);
    }

    rule(char = '-') {
        return this.line(char.repeat(this.columns));
    }

    feed(lines = 1) {
        return this.raw([ESC, 0x64, Math.min(255, lines)]);
    }

    /** Partial cut after feeding; printers without a cutter ignore it. */
    cut() {
        return this.raw([GS, 0x56, 0x42, 0x03]);
    }

    /**
     * Print a 1-bit bitmap with GS v 0, in bands so small printer buffers keep up.
     * @param {{width:number, height:number, data:Uint8Array}} bitmap packed rows, MSB first, 1 = black
     */
    raster(bitmap, band = 64) {
        const bytesPerRow = bitmap.width / 8;
        for (let y = 0; y < bitmap.height; y += band) {
            const rows = Math.min(band, bitmap.height - y);
            this.raw([GS, 0x76, 0x30, 0x00, bytesPerRow & 0xff, (bytesPerRow >> 8) & 0xff, rows & 0xff, (rows >> 8) & 0xff]);
            this.raw(bitmap.data.subarray(y * bytesPerRow, (y + rows) * bytesPerRow));
        }
        return this;
    }

    encode() {
        const total = this.chunks.reduce((s, c) => s + c.length, 0);
        const out = new Uint8Array(total);
        let offset = 0;
        for (const c of this.chunks) {
            out.set(c, offset);
            offset += c.length;
        }
        return out;
    }
}

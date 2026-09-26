import QRCode from 'qrcode';

/** Printable dot widths: 58 mm heads have 384 dots, 80 mm heads 576 (8 dots/mm). */
export const DOTS = { '58mm': 384, '80mm': 576 };

/**
 * Canvas -> packed 1-bit bitmap (1 = black), padded to `width` dots and centred.
 * Text-like images use a plain threshold (crisp); photos/logos use Floyd–Steinberg.
 */
export function canvasToBitmap(canvas, width, { dither = false, threshold = 160 } = {}) {
    const w = Math.min(canvas.width, width);
    const h = canvas.height;
    const ctx = canvas.getContext('2d', { willReadFrequently: true });
    const { data } = ctx.getImageData(0, 0, w, h);

    const gray = new Float32Array(w * h);
    for (let i = 0; i < w * h; i++) {
        const a = data[i * 4 + 3] / 255;
        const lum = 0.299 * data[i * 4] + 0.587 * data[i * 4 + 1] + 0.114 * data[i * 4 + 2];
        gray[i] = lum * a + 255 * (1 - a); // transparent -> white
    }

    if (dither) {
        for (let y = 0; y < h; y++) {
            for (let x = 0; x < w; x++) {
                const i = y * w + x;
                const old = gray[i];
                const val = old < 128 ? 0 : 255;
                const err = old - val;
                gray[i] = val;
                if (x + 1 < w) gray[i + 1] += (err * 7) / 16;
                if (y + 1 < h) {
                    if (x > 0) gray[i + w - 1] += (err * 3) / 16;
                    gray[i + w] += (err * 5) / 16;
                    if (x + 1 < w) gray[i + w + 1] += err / 16;
                }
            }
        }
    }

    const bytesPerRow = width / 8;
    const out = new Uint8Array(bytesPerRow * h);
    const offset = Math.floor((width - w) / 2);
    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            if (gray[y * w + x] < (dither ? 128 : threshold)) {
                const px = x + offset;
                out[y * bytesPerRow + (px >> 3)] |= 0x80 >> (px & 7);
            }
        }
    }
    return { width, height: h, data: out };
}

/** QR code drawn straight from the module matrix — no canvas, pixel-perfect. */
export function qrBitmap(text, width, moduleDots = 6) {
    const qr = QRCode.create(String(text), { errorCorrectionLevel: 'M' });
    const size = qr.modules.size;
    const quiet = 2;
    const dots = (size + quiet * 2) * moduleDots;
    const scale = dots > width ? Math.floor(width / (size + quiet * 2)) : moduleDots;
    const qrDots = (size + quiet * 2) * scale;

    const bytesPerRow = width / 8;
    const out = new Uint8Array(bytesPerRow * qrDots);
    const offset = Math.floor((width - qrDots) / 2);
    for (let r = 0; r < size; r++) {
        for (let c = 0; c < size; c++) {
            if (!qr.modules.get(r, c)) continue;
            for (let dy = 0; dy < scale; dy++) {
                const y = (r + quiet) * scale + dy;
                for (let dx = 0; dx < scale; dx++) {
                    const x = offset + (c + quiet) * scale + dx;
                    out[y * bytesPerRow + (x >> 3)] |= 0x80 >> (x & 7);
                }
            }
        }
    }
    return { width, height: qrDots, data: out };
}

/** Load an image URL and scale it to fit maxWidth x maxHeight dots (same-origin, so the canvas is readable). */
export async function imageBitmap(url, width, { maxWidth = width * 0.6, maxHeight = 140 } = {}) {
    const img = await new Promise((resolve, reject) => {
        const el = new Image();
        el.crossOrigin = 'anonymous';
        el.onload = () => resolve(el);
        el.onerror = reject;
        el.src = url;
    });
    const scale = Math.min(maxWidth / img.naturalWidth, maxHeight / img.naturalHeight, 1);
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(8, Math.round(img.naturalWidth * scale));
    canvas.height = Math.max(1, Math.round(img.naturalHeight * scale));
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#fff';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
    return canvasToBitmap(canvas, width, { dither: true });
}

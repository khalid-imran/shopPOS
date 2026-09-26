/**
 * USB / Bluetooth barcode scanners behave like keyboards: a burst of very fast
 * keystrokes ending in Enter. This watches keystrokes anywhere on the page that
 * are NOT going into a text field and reports complete scans.
 * (When the POS search box is focused it handles Enter itself.)
 */
export function listenForScans(onScan, { minLength = 4, maxGap = 45 } = {}) {
    let buffer = '';
    let last = 0;
    let timer = null;

    const reset = () => {
        buffer = '';
        clearTimeout(timer);
    };

    const handler = (e) => {
        const target = e.target;
        const typing = target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName));
        if (typing || e.ctrlKey || e.metaKey || e.altKey) return;

        const now = performance.now();
        if (now - last > maxGap * 3) buffer = '';
        last = now;

        if (e.key === 'Enter') {
            if (buffer.length >= minLength) {
                e.preventDefault();
                onScan(buffer);
            }
            reset();
            return;
        }
        if (e.key.length === 1) {
            buffer += e.key;
            clearTimeout(timer);
            timer = setTimeout(reset, 300);
        }
    };

    window.addEventListener('keydown', handler, true);
    return () => window.removeEventListener('keydown', handler, true);
}

/** Tracks typing speed in an input so we can tell a scan from a person typing. */
export function createScanDetector(maxAvgGap = 35) {
    let times = [];
    return {
        key(e) {
            if (e.key.length === 1) times.push(performance.now());
        },
        wasScan(length) {
            if (length < 4 || times.length < 4) return false;
            const recent = times.slice(-length);
            const avg = (recent[recent.length - 1] - recent[0]) / Math.max(1, recent.length - 1);
            return avg < maxAvgGap;
        },
        reset() {
            times = [];
        },
    };
}

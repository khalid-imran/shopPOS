import { nextTick } from 'vue';

const PAGE_SIZES = {
    '58mm': '@page { size: 58mm auto; margin: 2mm 3mm; }',
    '80mm': '@page { size: 80mm auto; margin: 3mm 4mm; }',
    A4: '@page { size: A4; margin: 12mm; }',
    labels: '@page { size: A4; margin: 8mm; }',
};

/**
 * Prints whatever is currently rendered in #print-root using the browser print
 * dialog, with an @page rule for the chosen paper size.
 */
export async function printNow(paper = '80mm') {
    await settle();

    let style = document.getElementById('print-page-style');
    if (!style) {
        style = document.createElement('style');
        style.id = 'print-page-style';
        document.head.appendChild(style);
    }
    style.textContent = PAGE_SIZES[paper] || PAGE_SIZES['80mm'];

    return new Promise((resolve) => {
        const done = () => {
            window.removeEventListener('afterprint', done);
            resolve();
        };
        window.addEventListener('afterprint', done);
        window.print();
        // Some Android browsers never fire afterprint.
        setTimeout(done, 1500);
    });
}

/** Wait until #print-root has rendered, including async bits like the QR code image. */
export async function settle() {
    await nextTick();
    await new Promise((r) => setTimeout(r, 120));
    await waitForImages(document.getElementById('print-root'));
}

function waitForImages(root) {
    if (!root) return Promise.resolve();
    const imgs = [...root.querySelectorAll('img')].filter((i) => !i.complete);
    return Promise.all(imgs.map((img) => new Promise((r) => {
        img.onload = img.onerror = r;
        setTimeout(r, 1500);
    })));
}

/** Render #print-root to a PDF download (lazy-loads html2pdf). */
export async function downloadPdf(filename, paper = 'A4') {
    await settle();
    const root = document.getElementById('print-root');
    const { default: html2pdf } = await import('html2pdf.js');
    root.style.display = 'block';
    root.style.position = 'fixed';
    root.style.left = '-10000px';
    try {
        const width = paper === '58mm' ? 58 : paper === '80mm' ? 80 : 210;
        await html2pdf()
            .set({
                margin: paper === 'A4' ? 10 : 3,
                filename,
                image: { type: 'jpeg', quality: 0.95 },
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'mm', format: paper === 'A4' ? 'a4' : [width, 297], orientation: 'portrait' },
            })
            .from(root.firstElementChild || root)
            .save();
    } finally {
        root.removeAttribute('style');
    }
}

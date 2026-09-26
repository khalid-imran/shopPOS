/**
 * Integer-only cart maths — a line-by-line mirror of app/Services/CartCalculator.php.
 * Money is paisa, qty is converted to milli-units, percentages to basis points.
 * BigInt is used for products that could exceed Number.MAX_SAFE_INTEGER.
 * Verified against tests/fixtures/cart-cases.json by tests/js/calc.test.mjs.
 */

export function milli(qty) {
    return Math.round(Number(qty || 0) * 1000);
}

export function basisPoints(percent) {
    return Math.round(Number(percent || 0) * 100);
}

/** Round-half-up integer division for non-negative integers (as BigInt-safe). */
export function divRound(a, b) {
    const A = BigInt(a);
    const B = BigInt(b);
    if (B === 0n) return 0;
    if (A < 0n) return -divRound(-A, B);
    return Number((2n * A + B) / (2n * B));
}

export function discountAmount(base, type, value) {
    const v = Number(value || 0);
    if (base <= 0 || v <= 0) return 0;
    if (type === 'fixed') return Math.min(Math.round(v), base);
    if (type === 'percent') return divRound(BigInt(base) * BigInt(Math.min(basisPoints(v), 10000)), 10000);
    return 0;
}

export function allocate(amount, weights, total) {
    if (amount <= 0 || total <= 0) return weights.map(() => 0);
    const A = BigInt(amount);
    const T = BigInt(total);
    const shares = [];
    const remainders = [];
    weights.forEach((w, i) => {
        const num = A * BigInt(w);
        shares[i] = Number(num / T);
        remainders[i] = num % T;
    });
    let left = amount - shares.reduce((s, x) => s + x, 0);
    const order = weights.map((_, i) => i).sort((a, b) => (remainders[b] > remainders[a] ? 1 : remainders[b] < remainders[a] ? -1 : a - b));
    for (const i of order) {
        if (left <= 0) break;
        shares[i]++;
        left--;
    }
    return shares;
}

/**
 * @param {Array<{qty:number, unit_price:number, discount_type?:string|null, discount_value?:number, tax_rate?:number}>} lines
 */
export function calculate(lines, cartDiscountType = null, cartDiscountValue = 0) {
    let subtotal = 0;
    const out = lines.map((line) => {
        const qtyM = milli(line.qty);
        const gross = divRound(BigInt(qtyM) * BigInt(Math.round(line.unit_price)), 1000);
        const discount = discountAmount(gross, line.discount_type, line.discount_value);
        const lineTotal = gross - discount;
        subtotal += lineTotal;
        return { qty_m: qtyM, gross, discount, line_total: lineTotal, tax_rate: Number(line.tax_rate || 0) };
    });

    const cartDiscount = discountAmount(subtotal, cartDiscountType, cartDiscountValue);
    const shares = allocate(cartDiscount, out.map((l) => l.line_total), subtotal);

    let tax = 0;
    out.forEach((l, i) => {
        const taxable = l.line_total - shares[i];
        const lineTax = divRound(BigInt(taxable) * BigInt(basisPoints(l.tax_rate)), 10000);
        l.cart_discount_share = shares[i];
        l.tax = lineTax;
        l.net_total = taxable + lineTax;
        tax += lineTax;
    });

    return { lines: out, subtotal, discount: cartDiscount, tax, total: subtotal - cartDiscount + tax };
}

/** Refund for returning `qty` of a sold line, from what was actually paid. */
export function refundFor(netTotal, refundedSoFar, soldQty, returnedSoFar, qty) {
    const soldM = milli(soldQty);
    const qtyM = milli(qty);
    if (qtyM >= soldM - milli(returnedSoFar)) return netTotal - refundedSoFar;
    return divRound(BigInt(netTotal) * BigInt(qtyM), soldM);
}

// Run with: node tests/js/calc.test.mjs
// Checks the browser cart maths against the same fixture as tests/Unit/CartCalculatorTest.php.
import { readFileSync } from 'node:fs';
import { calculate } from '../../resources/js/utils/calc.js';

const cases = JSON.parse(readFileSync(new URL('../fixtures/cart-cases.json', import.meta.url), 'utf8'));
let failures = 0;

cases.forEach((c, i) => {
    const r = calculate(c.lines, c.discount_type, c.discount_value);
    const got = { subtotal: r.subtotal, discount: r.discount, tax: r.tax, total: r.total, net: r.lines.map((l) => l.net_total) };
    if (JSON.stringify(got) !== JSON.stringify(c.expected)) {
        failures++;
        console.error(`case #${i} mismatch\n expected ${JSON.stringify(c.expected)}\n got      ${JSON.stringify(got)}`);
    }
});

if (failures) {
    console.error(`${failures} of ${cases.length} cases differ from the PHP calculator`);
    process.exit(1);
}
console.log(`OK — ${cases.length} cart cases match the PHP calculator`);

import { discountAmount } from './calc';
import { money, number } from './format';

/**
 * Standing product discounts ("offers") set in Inventory.
 *   fixed   → discount_value is paisa off per unit
 *   percent → discount_value is a percentage
 * At the POS an offer becomes an ordinary line discount, so the offline and
 * server totals stay identical (see calc.js / CartCalculator.php).
 */
export function hasOffer(product) {
    return ['fixed', 'percent'].includes(product?.discount_type) && Number(product?.discount_value) > 0;
}

/** Price of one unit after the offer (paisa). */
export function offerPrice(product) {
    if (!hasOffer(product)) return product?.price ?? 0;
    return product.price - discountAmount(product.price, product.discount_type, product.discount_value);
}

/** Short badge text: "-10%" or "-৳5". */
export function offerLabel(product) {
    if (!hasOffer(product)) return '';
    return product.discount_type === 'percent'
        ? `-${number(product.discount_value, 2)}%`
        : `-${money(product.discount_value)}`;
}

/** The line discount an offer gives for `qty` units: percent stays a percent, fixed scales with quantity. */
export function offerLineDiscount(offer, qty) {
    if (!offer) return { discount_type: 'fixed', discount_value: 0 };
    return offer.type === 'percent'
        ? { discount_type: 'percent', discount_value: Number(offer.value) }
        : { discount_type: 'fixed', discount_value: Math.round(Number(offer.value) * Number(qty)) };
}

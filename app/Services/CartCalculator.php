<?php

namespace App\Services;

/**
 * Integer-only cart maths. All money is in paisa, quantities are converted to
 * milli-units and percentages to basis points so the server and the offline
 * client (resources/js/utils/calc.js) produce byte-identical totals.
 */
class CartCalculator
{
    /**
     * @param  array<int, array{qty: float|int|string, unit_price: int, discount_type?: ?string, discount_value?: float|int|null, tax_rate?: float|int|null}>  $lines
     * @return array{lines: array<int, array>, subtotal: int, discount: int, tax: int, total: int}
     */
    public static function calculate(array $lines, ?string $cartDiscountType = null, float|int|null $cartDiscountValue = 0): array
    {
        $out = [];
        $subtotal = 0;

        foreach ($lines as $i => $line) {
            $qtyM = self::milli($line['qty']);
            $price = (int) $line['unit_price'];
            $gross = self::divRound($qtyM * $price, 1000);
            $discount = self::discount($gross, $line['discount_type'] ?? null, $line['discount_value'] ?? 0);
            $lineTotal = $gross - $discount;
            $subtotal += $lineTotal;

            $out[$i] = [
                'qty_m' => $qtyM,
                'gross' => $gross,
                'discount' => $discount,
                'line_total' => $lineTotal,
                'tax_rate' => (float) ($line['tax_rate'] ?? 0),
            ];
        }

        $cartDiscount = self::discount($subtotal, $cartDiscountType, $cartDiscountValue ?? 0);
        $shares = self::allocate($cartDiscount, array_column($out, 'line_total'), $subtotal);

        $tax = 0;
        $keys = array_keys($out);
        foreach ($keys as $pos => $i) {
            $share = $shares[$pos];
            $taxable = $out[$i]['line_total'] - $share;
            $lineTax = self::divRound($taxable * self::basisPoints($out[$i]['tax_rate']), 10000);
            $out[$i]['cart_discount_share'] = $share;
            $out[$i]['tax'] = $lineTax;
            $out[$i]['net_total'] = $taxable + $lineTax;
            $tax += $lineTax;
        }

        return [
            'lines' => $out,
            'subtotal' => $subtotal,
            'discount' => $cartDiscount,
            'tax' => $tax,
            'total' => $subtotal - $cartDiscount + $tax,
        ];
    }

    /** Amount of a line discount or cart discount. Fixed values are paisa; percent values are percentages. */
    public static function discount(int $base, ?string $type, float|int|string|null $value): int
    {
        $value = (float) ($value ?? 0);
        if ($base <= 0 || $value <= 0) {
            return 0;
        }

        return match ($type) {
            'fixed' => min((int) round($value), $base),
            'percent' => self::divRound($base * min(self::basisPoints($value), 10000), 10000),
            default => 0,
        };
    }

    /**
     * Split $amount across $weights proportionally using the largest-remainder
     * method so the parts always add up exactly and never exceed their weight.
     *
     * @param  array<int, int>  $weights
     * @return array<int, int>
     */
    public static function allocate(int $amount, array $weights, int $total): array
    {
        $weights = array_values($weights);
        if ($amount <= 0 || $total <= 0) {
            return array_fill(0, count($weights), 0);
        }

        $shares = [];
        $remainders = [];
        foreach ($weights as $i => $w) {
            $num = $amount * $w;
            $shares[$i] = intdiv($num, $total);
            $remainders[$i] = $num % $total;
        }

        $left = $amount - array_sum($shares);
        $order = array_keys($weights);
        usort($order, fn ($a, $b) => $remainders[$b] <=> $remainders[$a] ?: $a <=> $b);
        foreach ($order as $i) {
            if ($left <= 0) {
                break;
            }
            $shares[$i]++;
            $left--;
        }

        return $shares;
    }

    /** Refund for returning $qty of a line, based on what was actually paid. */
    public static function refundFor(int $netTotal, int $refundedSoFar, float $soldQty, float $returnedSoFar, float $qty): int
    {
        $soldM = self::milli($soldQty);
        $qtyM = self::milli($qty);
        if ($qtyM >= $soldM - self::milli($returnedSoFar)) {
            return $netTotal - $refundedSoFar; // last units absorb any rounding
        }

        return self::divRound($netTotal * $qtyM, $soldM);
    }

    public static function lineCost(int $unitCost, float|int|string $qty): int
    {
        return self::divRound(self::milli($qty) * $unitCost, 1000);
    }

    public static function milli(float|int|string $qty): int
    {
        return (int) round(((float) $qty) * 1000);
    }

    public static function basisPoints(float|int|string $percent): int
    {
        return (int) round(((float) $percent) * 100);
    }

    /** Round-half-up integer division for non-negative operands. */
    public static function divRound(int $a, int $b): int
    {
        if ($b === 0) {
            return 0;
        }
        if ($a < 0) {
            return -self::divRound(-$a, $b);
        }

        return intdiv(2 * $a + $b, 2 * $b);
    }
}

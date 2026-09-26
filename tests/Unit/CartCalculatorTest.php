<?php

namespace Tests\Unit;

use App\Services\CartCalculator;
use PHPUnit\Framework\TestCase;

/**
 * The same fixture is checked against resources/js/utils/calc.js by
 * tests/js/calc.test.mjs, so offline receipts always match the server.
 */
class CartCalculatorTest extends TestCase
{
    public function test_matches_shared_fixture(): void
    {
        $cases = json_decode(file_get_contents(__DIR__.'/../fixtures/cart-cases.json'), true);
        $this->assertNotEmpty($cases);

        foreach ($cases as $i => $case) {
            $result = CartCalculator::calculate($case['lines'], $case['discount_type'], $case['discount_value']);
            $this->assertSame($case['expected'], [
                'subtotal' => $result['subtotal'],
                'discount' => $result['discount'],
                'tax' => $result['tax'],
                'total' => $result['total'],
                'net' => array_values(array_column($result['lines'], 'net_total')),
            ], "case #$i");
        }
    }

    public function test_allocation_always_sums_exactly(): void
    {
        for ($i = 0; $i < 500; $i++) {
            $weights = array_map(fn () => random_int(0, 50000), range(1, random_int(1, 8)));
            $total = array_sum($weights);
            $amount = random_int(0, $total);
            $shares = CartCalculator::allocate($amount, $weights, $total);
            $this->assertSame($total > 0 ? $amount : 0, array_sum($shares));
            foreach ($shares as $k => $share) {
                $this->assertLessThanOrEqual($weights[$k], $share);
            }
        }
    }
}

<?php
// Regenerate with: php tests/fixtures/generate-cart-cases.php
require __DIR__.'/../../vendor/autoload.php';

use App\Services\CartCalculator;

mt_srand(20260926);
$cases = [
    ['lines' => [['qty' => 2, 'unit_price' => 6000], ['qty' => 1.25, 'unit_price' => 13500]], 'discount_type' => null, 'discount_value' => 0],
    ['lines' => [
        ['qty' => 3, 'unit_price' => 10000, 'discount_type' => 'percent', 'discount_value' => 10, 'tax_rate' => 5],
        ['qty' => 1, 'unit_price' => 5000, 'discount_type' => 'fixed', 'discount_value' => 1000, 'tax_rate' => 0],
    ], 'discount_type' => 'fixed', 'discount_value' => 3100],
    ['lines' => [['qty' => 3, 'unit_price' => 1000, 'discount_type' => 'fixed', 'discount_value' => 1000]], 'discount_type' => 'percent', 'discount_value' => 12.5],
    ['lines' => [['qty' => 0.333, 'unit_price' => 7777, 'tax_rate' => 7.5], ['qty' => 1.005, 'unit_price' => 199]], 'discount_type' => 'percent', 'discount_value' => 33.33],
];
$types = [null, 'fixed', 'percent'];
for ($i = 0; $i < 200; $i++) {
    $lines = [];
    for ($n = 0, $c = mt_rand(1, 7); $n < $c; $n++) {
        $t = $types[mt_rand(0, 2)];
        $lines[] = [
            'qty' => mt_rand(0, 1) ? mt_rand(1, 20) : mt_rand(1, 50000) / 1000,
            'unit_price' => mt_rand(100, 500000),
            'discount_type' => $t,
            'discount_value' => $t === 'fixed' ? mt_rand(0, 50000) : ($t === 'percent' ? mt_rand(0, 10000) / 100 : 0),
            'tax_rate' => mt_rand(0, 3) === 0 ? mt_rand(0, 1500) / 100 : 0,
        ];
    }
    $t = $types[mt_rand(0, 2)];
    $cases[] = ['lines' => $lines, 'discount_type' => $t, 'discount_value' => $t === 'fixed' ? mt_rand(0, 200000) : ($t === 'percent' ? mt_rand(0, 5000) / 100 : 0)];
}
foreach ($cases as &$case) {
    $r = CartCalculator::calculate($case['lines'], $case['discount_type'], $case['discount_value']);
    $case['expected'] = [
        'subtotal' => $r['subtotal'], 'discount' => $r['discount'], 'tax' => $r['tax'], 'total' => $r['total'],
        'net' => array_values(array_column($r['lines'], 'net_total')),
    ];
}
file_put_contents(__DIR__.'/cart-cases.json', json_encode($cases, JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION));
echo count($cases)." cases written\n";

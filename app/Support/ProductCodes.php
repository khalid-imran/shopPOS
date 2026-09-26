<?php

namespace App\Support;

use App\Models\Product;

/** Auto-generated SKUs and in-store EAN-13 barcodes (prefix 2x is reserved for in-store use). */
class ProductCodes
{
    public static function sku(): string
    {
        $next = Product::withTrashed()->count() + 1;
        do {
            $sku = 'P'.str_pad((string) $next++, 5, '0', STR_PAD_LEFT);
        } while (Product::withTrashed()->where('sku', $sku)->exists());

        return $sku;
    }

    public static function ean13(): string
    {
        do {
            $body = '2'.random_int(0, 9).str_pad((string) random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
            $code = $body.self::ean13CheckDigit($body);
        } while (Product::withTrashed()->where('barcode', $code)->exists());

        return $code;
    }

    public static function ean13CheckDigit(string $twelveDigits): int
    {
        $sum = 0;
        foreach (str_split($twelveDigits) as $i => $digit) {
            $sum += (int) $digit * ($i % 2 === 0 ? 1 : 3);
        }

        return (10 - $sum % 10) % 10;
    }
}

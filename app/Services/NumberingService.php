<?php

namespace App\Services;

use App\Models\InvoiceSetting;
use App\Models\Sale;
use App\Models\SaleReturn;

/**
 * Sequential invoice / return numbers per shop. The settings row is locked so
 * concurrent sales never get the same number, and numbers are never reused.
 */
class NumberingService
{
    public function nextInvoiceNo(int $shopId): string
    {
        $settings = InvoiceSetting::withoutGlobalScopes()->where('shop_id', $shopId)->lockForUpdate()->firstOrFail();

        do {
            $number = $settings->prefix.str_pad((string) $settings->next_number, 6, '0', STR_PAD_LEFT);
            $settings->next_number++;
        } while (Sale::withoutGlobalScopes()->where('shop_id', $shopId)->where('invoice_no', $number)->exists());

        $settings->save();

        return $number;
    }

    public function nextReturnNo(int $shopId): string
    {
        $settings = InvoiceSetting::withoutGlobalScopes()->where('shop_id', $shopId)->lockForUpdate()->firstOrFail();

        do {
            $number = $settings->prefix.'R-'.str_pad((string) $settings->next_return_number, 6, '0', STR_PAD_LEFT);
            $settings->next_return_number++;
        } while (SaleReturn::withoutGlobalScopes()->where('shop_id', $shopId)->where('return_no', $number)->exists());

        $settings->save();

        return $number;
    }
}

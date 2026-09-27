<?php

namespace Database\Seeders;

use App\Models\Shop;
use App\Models\User;
use App\Services\DemoCatalog;
use Illuminate\Database\Seeder;

/**
 * Base for the demo-shop seeders: creates a shop + owner login and loads one of
 * the 100-product demo catalogues with some sales history. Safe to re-run — an
 * existing demo owner is left alone.
 *
 *   php artisan db:seed --class=GroceryDemoSeeder
 *   php artisan db:seed --class=CosmeticsDemoSeeder
 *   php artisan db:seed --class=GeneralStoreDemoSeeder
 */
abstract class DemoShopSeeder extends Seeder
{
    public const DEFAULT_PASSWORD = '12345678';

    /** @return array{type: string, shop: string, address: string, owner: string, email: string, mobile: string, prefix: string, header: string, paper: string} */
    abstract protected function demo(): array;

    public function run(DemoCatalog $catalog): void
    {
        $d = $this->demo();

        if (User::where('email', $d['email'])->orWhere('mobile', $d['mobile'])->exists()) {
            $this->command?->warn("  {$d['shop']} already exists — skipped.");

            return;
        }

        $shop = Shop::create(['name' => $d['shop'], 'address' => $d['address'], 'phone' => $d['mobile'], 'email' => $d['email']]);
        // The shop behind the landing page's "Try the live demo" is shared and protected.
        $shop->forceFill(['is_demo' => in_array(config('shopkeeper.demo.login'), [$d['email'], $d['mobile']], true)])->save();
        $shop->invoiceSetting->update([
            'prefix' => $d['prefix'],
            'paper_size' => $d['paper'],
            'header_text' => $d['header'],
            'footer_text' => 'Goods once sold are exchangeable within 7 days with invoice.',
        ]);
        $shop->users()->create([
            'name' => $d['owner'],
            'email' => $d['email'],
            'mobile' => $d['mobile'],
            'password' => env('DEMO_OWNER_PASSWORD', self::DEFAULT_PASSWORD),
        ]);

        $result = $catalog->load($shop, $d['type'], (int) env('DEMO_SALES_DAYS', 30));

        $this->command?->info(sprintf(
            '  %s: %d products, %d sample sales — login %s or %s',
            $d['shop'], $result['created'], $result['sales'], $d['email'], $d['mobile'],
        ));
    }
}

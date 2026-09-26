<?php

namespace Database\Seeders;

use App\Models\Admin;
use Illuminate\Database\Seeder;

/**
 * php artisan migrate --seed            → operator admin + all three demo shops
 * SEED_DEMO_SHOP=false                  → operator admin only
 * php artisan db:seed --class=CosmeticsDemoSeeder   → one demo shop on its own
 *
 * Every seeded login uses the password 12345678 unless ADMIN_PASSWORD / DEMO_OWNER_PASSWORD are set.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        Admin::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@shopkeeper.test')],
            ['name' => 'Operator', 'password' => env('ADMIN_PASSWORD', DemoShopSeeder::DEFAULT_PASSWORD)],
        );
        $this->command?->info('  Operator admin: '.env('ADMIN_EMAIL', 'admin@shopkeeper.test').' at /admin');

        if (filter_var(env('SEED_DEMO_SHOP', true), FILTER_VALIDATE_BOOL)) {
            $this->call([GroceryDemoSeeder::class, CosmeticsDemoSeeder::class, GeneralStoreDemoSeeder::class]);
        }
    }
}

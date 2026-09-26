<?php

namespace Database\Seeders;

class CosmeticsDemoSeeder extends DemoShopSeeder
{
    protected function demo(): array
    {
        return [
            'type' => 'cosmetics',
            'shop' => 'Nabila Beauty Corner',
            'address' => 'Bashundhara City, Level 4, Dhaka',
            'owner' => 'Nabila Akter',
            'email' => 'cosmetics@demo.test',
            'mobile' => '01711000002',
            'prefix' => 'NB-',
            'header' => '100% original products',
            'paper' => '80mm',
        ];
    }
}

<?php

namespace Database\Seeders;

class GroceryDemoSeeder extends DemoShopSeeder
{
    protected function demo(): array
    {
        return [
            'type' => 'grocery',
            'shop' => 'Rahim General Store',
            'address' => 'M.K. Road, Jashore',
            'owner' => 'Rahim Uddin',
            'email' => 'grocery@demo.test',
            'mobile' => '01711000001',
            'prefix' => 'RS-',
            'header' => 'Thank you for shopping with us!',
            'paper' => '58mm',
        ];
    }
}

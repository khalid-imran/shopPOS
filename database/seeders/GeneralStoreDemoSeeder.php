<?php

namespace Database\Seeders;

class GeneralStoreDemoSeeder extends DemoShopSeeder
{
    protected function demo(): array
    {
        return [
            'type' => 'general',
            'shop' => 'Jashore Variety Store',
            'address' => 'Chowrasta, Jashore',
            'owner' => 'Karim Hossain',
            'email' => 'general@demo.test',
            'mobile' => '01711000003',
            'prefix' => 'JV-',
            'header' => 'Everything for your home',
            'paper' => '80mm',
        ];
    }
}

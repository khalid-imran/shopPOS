<?php

/*
| Public, marketing-facing settings: pricing on the landing page, the public
| demo shop and how customers can reach us. Override any of these in .env.
*/
return [

    'pricing' => [
        'install_fee' => (int) env('PRICE_INSTALL_FEE', 5000),   // taka, one-time setup
        'monthly_fee' => (int) env('PRICE_MONTHLY_FEE', 1000),   // taka per shop per month
    ],

    // The shared demo shop anyone can try from the landing page. It is reset nightly (demo:reset).
    'demo' => [
        'login' => env('PUBLIC_DEMO_LOGIN', 'grocery@demo.test'),
        'password' => env('PUBLIC_DEMO_PASSWORD', '12345678'),
        'seeder' => env('PUBLIC_DEMO_SEEDER', \Database\Seeders\GroceryDemoSeeder::class),
    ],

    'contact' => [
        'phone' => env('CONTACT_PHONE', '01711-000000'),
        'email' => env('CONTACT_EMAIL', 'hello@shopkeeper.test'),
        'whatsapp' => env('CONTACT_WHATSAPP', '8801711000000'),
    ],
];

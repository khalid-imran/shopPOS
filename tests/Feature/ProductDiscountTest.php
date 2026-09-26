<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductDiscountTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_offer_is_saved_and_sent_to_the_pos_catalogue(): void
    {
        $owner = $this->owner();
        $this->actingAsOwner($owner);

        $percent = $this->postJson('/api/products', [
            'title' => 'Sunsilk 180ml', 'unit' => 'pcs', 'price' => 29000, 'discount_type' => 'percent', 'discount_value' => 10,
        ])->assertCreated()
            ->assertJsonPath('discount_type', 'percent')
            ->assertJsonPath('discounted_price', 26100)
            ->json();

        // Fixed offers are paisa off per unit.
        $this->postJson('/api/products', [
            'title' => 'Lux 100g', 'unit' => 'pcs', 'price' => 6000, 'discount_type' => 'fixed', 'discount_value' => 500,
        ])->assertCreated()->assertJsonPath('discounted_price', 5500);

        $catalog = collect($this->getJson('/api/pos/catalog')->json('products'))->keyBy('title');
        $this->assertSame('percent', $catalog['Sunsilk 180ml']['discount_type']);
        $this->assertEquals(10, $catalog['Sunsilk 180ml']['discount_value']);
        $this->assertSame(5500, $catalog['Lux 100g']['discounted_price']);

        // Editing can remove the offer.
        $this->putJson("/api/products/{$percent['id']}", [
            'title' => 'Sunsilk 180ml', 'unit' => 'pcs', 'price' => 29000, 'discount_type' => null, 'discount_value' => 0,
        ])->assertOk()->assertJsonPath('discount_type', null)->assertJsonPath('discounted_price', 29000);

        // A product without the discount fields in the request keeps them when edited.
        $lux = $catalog['Lux 100g'];
        $this->putJson("/api/products/{$lux['id']}", ['title' => 'Lux Soap 100g', 'unit' => 'pcs', 'price' => 6000])
            ->assertOk()->assertJsonPath('discount_type', 'fixed');
    }

    public function test_offer_limits_are_validated(): void
    {
        $owner = $this->owner();
        $this->actingAsOwner($owner);

        $this->postJson('/api/products', ['title' => 'A', 'unit' => 'pcs', 'price' => 1000, 'discount_type' => 'percent', 'discount_value' => 150])
            ->assertJsonValidationErrors('discount_value');
        $this->postJson('/api/products', ['title' => 'B', 'unit' => 'pcs', 'price' => 1000, 'discount_type' => 'fixed', 'discount_value' => 1500])
            ->assertJsonValidationErrors('discount_value');
        $this->postJson('/api/products', ['title' => 'C', 'unit' => 'pcs', 'price' => 1000, 'discount_type' => 'bogus', 'discount_value' => 5])
            ->assertJsonValidationErrors('discount_type');
    }

    public function test_sale_with_the_offer_applied_deducts_it(): void
    {
        $owner = $this->owner();
        $p = $this->product($owner->shop, ['price' => 6000]);

        // The POS sends the offer as a line discount: 10% on 3 x 60 = 180 - 18 = 162.
        $this->actingAsOwner($owner)->postJson('/api/sales', $this->salePayload(
            [['product_id' => $p->id, 'qty' => 3, 'discount_type' => 'percent', 'discount_value' => 10]],
            ['payments' => [['method' => 'cash', 'amount' => 16200]]],
        ))->assertCreated()
            ->assertJsonPath('total', 16200)
            ->assertJsonPath('items.0.discount', 1800)
            ->assertJsonPath('items.0.line_total', 16200);
    }

    public function test_csv_round_trip_keeps_offers(): void
    {
        $owner = $this->owner();
        $this->actingAsOwner($owner);

        $csv = "title,price,discount_type,discount\nRice 1kg,80,percent,5\nOil 1L,185,fixed,15\nSalt,40,,\n";
        $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('products.csv', $csv);
        $this->post('/api/products/import', ['file' => $file])->assertOk()->assertJsonPath('created', 3);

        $catalog = collect($this->getJson('/api/pos/catalog')->json('products'))->keyBy('title');
        $this->assertSame(7600, $catalog['Rice 1kg']['discounted_price']);
        $this->assertSame(17000, $catalog['Oil 1L']['discounted_price']);
        $this->assertNull($catalog['Salt']['discount_type']);

        $export = $this->get('/api/products/export')->streamedContent();
        $this->assertStringContainsString('discount_type,discount', $export);
        $this->assertStringContainsString('percent,5', $export);
        $this->assertStringContainsString('fixed,15.00', $export);
    }
}

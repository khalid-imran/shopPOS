<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Lead;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LandingTest extends TestCase
{
    use RefreshDatabase;

    private function enquiry(array $overrides = []): array
    {
        return array_merge([
            'type' => 'demo', 'name' => 'Salma Akter', 'shop_name' => 'Salma Cosmetics',
            'mobile' => '01712-345678', 'email' => 'salma@example.com', 'business_type' => 'cosmetics',
            'city' => 'Mirpur', 'message' => 'Please show me on Saturday.',
        ], $overrides);
    }

    public function test_landing_page_shows_pricing_demo_login_and_the_form(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('5,000')->assertSee('1,000')
            ->assertSee(config('shopkeeper.demo.login'))
            ->assertSee(route('enquiry'), false)
            ->assertSee('/shop/login', false);
    }

    public function test_portal_lives_under_shop_and_old_links_redirect(): void
    {
        $this->get('/shop')->assertOk()->assertViewIs('app');
        $this->get('/shop/inventory/new')->assertOk()->assertViewIs('app');
        $this->get('/pos')->assertRedirect('/shop/pos')->assertStatus(301);
        $this->get('/settings/printer')->assertRedirect('/shop/settings/printer');
        $this->get('/nothing-here')->assertNotFound();
    }

    public function test_enquiry_is_stored_and_reaches_the_admin_panel(): void
    {
        $this->post('/enquiry', $this->enquiry())
            ->assertRedirect(route('landing').'#contact')
            ->assertSessionHas('lead_sent', 'demo');

        $lead = Lead::sole();
        $this->assertSame('01712345678', $lead->mobile, 'spaces and dashes are stripped');
        $this->assertSame('new', $lead->status);
        $this->assertSame('cosmetics', $lead->suggestedCatalog());

        $admin = Admin::create(['name' => 'Op', 'email' => 'op@example.com', 'password' => '12345678']);
        $this->actingAs($admin, 'admin');
        $this->get('/admin')->assertOk()->assertSee('New enquiry');
        $this->get('/admin/leads')->assertOk()->assertSee('Salma Akter')->assertSee('Salma Cosmetics');
        $this->get("/admin/leads/{$lead->id}")->assertOk()->assertSee('Convert to customer');
    }

    public function test_enquiry_validation_honeypot_and_rate_limit(): void
    {
        $this->post('/enquiry', $this->enquiry(['mobile' => 'call me', 'name' => '']))
            ->assertSessionHasErrorsIn('lead', ['mobile', 'name']);
        $this->assertSame(0, Lead::count());

        // Bots that fill the hidden field get a "thank you" but nothing is saved.
        $this->post('/enquiry', $this->enquiry(['website' => 'http://spam.example']))
            ->assertSessionHas('lead_sent');
        $this->assertSame(0, Lead::count());

        $this->post('/enquiry', $this->enquiry())->assertRedirect();
        $this->post('/enquiry', $this->enquiry())->assertStatus(429);
    }

    public function test_admin_converts_an_enquiry_into_a_customer_who_can_log_in(): void
    {
        $lead = Lead::create($this->enquiry(['mobile' => '01712345678', 'status' => 'new']));
        $admin = Admin::create(['name' => 'Op', 'email' => 'op@example.com', 'password' => '12345678']);
        $this->actingAs($admin, 'admin');

        $this->post("/admin/leads/{$lead->id}/convert")->assertRedirect(route('admin.shops.create', ['lead' => $lead->id]));
        $this->assertSame('contacted', $lead->fresh()->status);
        $this->assertNotNull($lead->fresh()->contacted_at);

        // The create-shop form is pre-filled from the enquiry.
        $this->get(route('admin.shops.create', ['lead' => $lead->id]))->assertOk()
            ->assertSee('Salma Cosmetics')->assertSee('01712345678')->assertSee('name="lead_id"', false);

        $this->post('/admin/shops', [
            'shop_name' => 'Salma Cosmetics', 'owner_name' => 'Salma Akter', 'mobile' => '01712345678',
            'email' => 'salma@example.com', 'password' => 'salma-pass-1', 'address' => 'Mirpur 10', 'lead_id' => $lead->id,
        ])->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, 'converted'));

        $shop = Shop::where('name', 'Salma Cosmetics')->sole();
        $lead->refresh();
        $this->assertSame('converted', $lead->status);
        $this->assertSame($shop->id, $lead->shop_id);
        $this->assertNotNull($lead->converted_at);
        $this->assertSame('Mirpur 10', $shop->address);

        // Converting again just opens the customer.
        $this->post("/admin/leads/{$lead->id}/convert")->assertRedirect(route('admin.shops.show', $shop));

        $this->withHeader('Referer', 'http://localhost/shop/login')
            ->postJson('/api/login', ['login' => '01712345678', 'password' => 'salma-pass-1'])
            ->assertOk()->assertJsonPath('shop.name', 'Salma Cosmetics')->assertJsonPath('shop.is_demo', false);
    }

    public function test_admin_updates_follow_up_status_and_notes(): void
    {
        $lead = Lead::create($this->enquiry(['status' => 'new']));
        $this->actingAs(Admin::create(['name' => 'Op', 'email' => 'op@example.com', 'password' => '12345678']), 'admin');

        $this->put("/admin/leads/{$lead->id}", ['status' => 'contacted', 'admin_note' => 'Visiting Saturday'])->assertRedirect();
        $this->assertSame('contacted', $lead->fresh()->status);
        $this->assertSame('Visiting Saturday', $lead->fresh()->admin_note);
        $this->assertNotNull($lead->fresh()->contacted_at);

        $this->put("/admin/leads/{$lead->id}", ['status' => 'bogus'])->assertSessionHasErrors('status');
        $this->get('/admin/leads?status=contacted&q=Salma')->assertOk()->assertSee('Salma Akter');
        $this->get('/admin/leads?status=closed')->assertOk()->assertDontSee('Salma Akter');
    }

    public function test_leads_are_admin_only(): void
    {
        $this->get('/admin/leads')->assertRedirect('/admin/login');
    }

    private function demoOwner(): User
    {
        $owner = $this->owner(['name' => 'Demo Grocery']);
        $owner->shop->forceFill(['is_demo' => true])->save();
        $owner->update(['email' => config('shopkeeper.demo.login')]);

        return $owner->fresh();
    }

    public function test_one_click_demo_signs_in_to_the_demo_shop(): void
    {
        $owner = $this->demoOwner();

        $this->post('/demo')->assertRedirect('/shop');
        $this->assertAuthenticatedAs($owner, 'web');
    }

    public function test_demo_button_refuses_a_shop_that_is_not_flagged_as_demo(): void
    {
        $owner = $this->demoOwner();
        $owner->shop->forceFill(['is_demo' => false])->save();

        $this->post('/demo')->assertRedirect(route('landing').'#demo')->assertSessionHas('demo_error');
        $this->assertGuest('web');
    }

    public function test_demo_shop_cannot_change_its_login_or_password(): void
    {
        $owner = $this->demoOwner();
        $regular = $this->owner();

        $this->actingAsOwner($owner)->putJson('/api/settings/password', [
            'current_password' => 'password', 'password' => 'hijacked1', 'password_confirmation' => 'hijacked1',
        ])->assertForbidden();
        $this->putJson('/api/settings/account', ['name' => 'Hacker', 'email' => 'mine@example.com'])->assertForbidden();
        $this->assertSame(config('shopkeeper.demo.login'), $owner->fresh()->email);

        // Normal shops are unaffected.
        $this->actingAsOwner($regular)->putJson('/api/settings/account', ['name' => 'Karim', 'email' => 'karim@example.com'])->assertOk();
    }

    public function test_demo_reset_rebuilds_the_demo_shop_and_keeps_leads(): void
    {
        $this->seed(\Database\Seeders\GroceryDemoSeeder::class);
        $old = User::where('email', config('shopkeeper.demo.login'))->sole();
        $this->assertTrue($old->shop->is_demo);
        $lead = Lead::create($this->enquiry(['status' => 'converted', 'shop_id' => $old->shop_id]));

        $this->artisan('demo:reset')->assertSuccessful();

        $new = User::where('email', config('shopkeeper.demo.login'))->sole();
        $this->assertNotSame($old->shop_id, $new->shop_id);
        $this->assertTrue($new->shop->is_demo);
        $this->assertNull(Shop::find($old->shop_id));
        $this->assertNull($lead->fresh()->shop_id, 'the enquiry survives the reset');
    }

    public function test_demo_reset_never_deletes_a_real_customer(): void
    {
        $customer = $this->owner(['name' => 'Real Customer']);
        $customer->update(['email' => config('shopkeeper.demo.login')]);

        $this->artisan('demo:reset')->assertFailed();
        $this->assertNotNull(Shop::find($customer->shop_id));
    }
}

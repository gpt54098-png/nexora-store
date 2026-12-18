<?php

namespace Tests\Feature;

use App\Models\ShippingZone;
use App\Models\User;
use Database\Seeders\DeliveryZonesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * شاشة إعدادات المتجر: بلال بيكتب الأرقام من جوه، والمتجر بيتغيّر على طول —
 * من غير rebuild ولا deploy، ومفيش رقم وهمي لو الحقل فاضي.
 */
class StoreSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DeliveryZonesSeeder::class);
    }

    private function asOwner(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'owner']));
    }

    public function test_the_screen_is_admin_only(): void
    {
        // من غير تسجيل دخول: مفيش وصول لهوية المتجر.
        $this->getJson('/api/store-settings')->assertStatus(401);
        $this->putJson('/api/store-settings', ['phone' => '01000000000'])->assertStatus(401);
    }

    public function test_a_saved_phone_appears_on_the_storefront_immediately(): void
    {
        $this->asOwner();

        $this->assertNull($this->getJson('/api/store/settings')->json('store.phone'));

        $this->putJson('/api/store-settings', ['phone' => '01012345678', 'whatsapp' => '01098765432'])
            ->assertStatus(200);

        $storefront = $this->getJson('/api/store/settings')->json('store');
        $this->assertSame('01012345678', $storefront['phone']);
        $this->assertSame('01098765432', $storefront['whatsapp']);
    }

    public function test_a_saved_wallet_number_turns_that_method_on(): void
    {
        $this->asOwner();

        $this->assertCount(1, $this->getJson('/api/store/payment-methods')->json('methods'));

        $this->putJson('/api/store-settings', ['vodafone_cash' => '01012345678'])->assertStatus(200);

        $methods = collect($this->getJson('/api/store/payment-methods')->json('methods'))->keyBy('key');
        $this->assertTrue($methods['vodafone_cash']['available']);
        $this->assertSame('01012345678', $methods['vodafone_cash']['number']);
        $this->assertFalse($methods['instapay']['available'], 'إنستاباي من غير رقم = مش جاهزة');
    }

    public function test_a_saved_whatsapp_number_turns_on_the_confirmation_channel(): void
    {
        $this->asOwner();

        $this->assertNull($this->getJson('/api/store-settings')->json('confirmation_channel'));

        $this->putJson('/api/store-settings', ['whatsapp' => '01098765432'])->assertStatus(200);

        $this->assertSame('whatsapp', $this->getJson('/api/store-settings')->json('confirmation_channel'));
    }

    public function test_a_bad_number_is_rejected_at_the_field(): void
    {
        $this->asOwner();

        foreach (['12345', '0201234567', '0101234567a', '010123456789'] as $bad) {
            $this->putJson('/api/store-settings', ['whatsapp' => $bad])
                ->assertStatus(422)
                ->assertJsonValidationErrors('whatsapp');
        }

        $this->assertNull($this->getJson('/api/store/settings')->json('store.whatsapp'));
    }

    public function test_delivery_windows_are_saved_per_zone(): void
    {
        $this->asOwner();

        $zone = ShippingZone::query()->orderBy('sort_order')->firstOrFail();

        $this->putJson('/api/store-settings', [
            'delivery_times' => [$zone->id => '٤٨ ساعة'],
        ])->assertStatus(200);

        $zones = collect($this->getJson('/api/store/delivery-zones')->json('zones'))->keyBy('id');
        $this->assertSame('٤٨ ساعة', $zones[$zone->id]['delivery_time']);
    }

    public function test_an_unknown_zone_is_rejected(): void
    {
        $this->asOwner();

        $this->putJson('/api/store-settings', ['delivery_times' => [99999 => 'يوم']])
            ->assertStatus(422);
    }
}

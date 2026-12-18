<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Trader;
use App\Models\TraderPrice;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TraderPortalTest extends TestCase
{
    use RefreshDatabase;

    private function traderUser(array $traderAttributes = []): array
    {
        $trader = Trader::create(array_merge([
            'name' => 'تاجر تجريبي', 'phone' => '01111111111', 'credit_limit' => 1000,
        ], $traderAttributes));

        $user = User::create([
            'name' => $trader->name, 'email' => 'trader'.uniqid().'@example.com',
            'password' => bcrypt('password'), 'role' => 'trader', 'trader_id' => $trader->id,
        ]);

        return [$trader, $user];
    }

    public function test_the_trader_sees_their_own_price_not_the_retail_one(): void
    {
        [$trader, $user] = $this->traderUser();
        $product = Product::create([
            'name' => 'صنف جملة', 'sale_mode' => 'piece', 'retail_price' => 100, 'wholesale_price' => 90,
        ]);
        TraderPrice::create(['trader_id' => $trader->id, 'product_id' => $product->id, 'price' => 80]);

        $this->actingAs($user)->getJson('/api/trader/products')
            ->assertOk()
            ->assertJsonPath('data.0.my_price', 80)
            ->assertJsonMissingPath('data.0.retail_price');
    }

    public function test_a_trader_cannot_order_for_another_trader(): void
    {
        [$trader, $user] = $this->traderUser();
        [$other] = $this->traderUser(['phone' => '01222222222']);

        $product = Product::create(['name' => 'صنف', 'sale_mode' => 'piece', 'retail_price' => 100, 'wholesale_price' => 90]);
        app(StockService::class)->setAbsolute($product, 50, 'opening');

        $this->actingAs($user)->postJson('/api/trader/orders', [
            'trader_id' => $other->id,
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 2]],
        ])->assertCreated();

        $this->assertSame($trader->id, \App\Models\Order::first()->trader_id, 'الأوردر بيتسجل على التاجر صاحب الحساب');
    }

    public function test_a_credit_order_above_the_limit_is_refused_with_an_arabic_message(): void
    {
        [$trader, $user] = $this->traderUser(['credit_limit' => 100]);
        $product = Product::create(['name' => 'صنف', 'sale_mode' => 'piece', 'retail_price' => 100, 'wholesale_price' => 100]);
        app(StockService::class)->setAbsolute($product, 50, 'opening');

        $this->actingAs($user)->postJson('/api/trader/orders', [
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 3]],
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'حد الائتمان'));
    }

    public function test_the_statement_shows_the_running_balance(): void
    {
        [$trader, $user] = $this->traderUser(['credit_limit' => 5000]);
        $product = Product::create(['name' => 'صنف', 'sale_mode' => 'piece', 'retail_price' => 100, 'wholesale_price' => 50]);
        app(StockService::class)->setAbsolute($product, 50, 'opening');

        $this->actingAs($user)->postJson('/api/trader/orders', [
            'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 4]],
        ])->assertCreated();

        $this->actingAs($user)->getJson('/api/trader/statement')
            ->assertOk()
            ->assertJsonPath('balance', 200)
            ->assertJsonPath('lines.0.balance', 200)
            ->assertJsonPath('available_credit', 4800);
    }
}

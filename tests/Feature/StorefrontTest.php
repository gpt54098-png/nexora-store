<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    public function test_categories_come_with_their_product_counts(): void
    {
        $category = Category::create(['name' => 'شيكولاتة', 'slug' => 'choco']);
        Product::create(['name' => 'صنف أ', 'sale_mode' => 'piece', 'category_id' => $category->id, 'retail_price' => 10]);
        Product::create(['name' => 'صنف ب', 'sale_mode' => 'piece', 'category_id' => $category->id, 'retail_price' => 20]);
        Product::create(['name' => 'صنف موقوف', 'sale_mode' => 'piece', 'category_id' => $category->id, 'is_active' => false]);

        $this->getJson('/api/store/categories')
            ->assertOk()
            ->assertJsonPath('categories.0.name', 'شيكولاتة')
            ->assertJsonPath('categories.0.products_count', 2);
    }

    public function test_a_product_with_no_stock_is_shown_as_out_and_its_weight_prices_are_computed_on_the_server(): void
    {
        $product = Product::create([
            'name' => 'شيكولاتة بالوزن',
            'sale_mode' => 'weight',
            'retail_price' => 240,
            'box_quantity' => 1000,
            'box_price' => 220,
        ]);

        $this->getJson("/api/store/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('product.is_out', true)
            ->assertJsonPath('product.options.0.unit', 'quarter')
            ->assertJsonPath('product.options.0.price', 60)
            ->assertJsonPath('product.options.1.price', 120)
            ->assertJsonPath('product.options.2.price', 240);

        app(StockService::class)->setAbsolute($product, 1500, 'opening');

        $this->getJson("/api/store/products/{$product->id}")
            ->assertOk()
            ->assertJsonPath('product.is_out', false)
            ->assertJsonPath('product.available', 1500);
    }

    public function test_the_public_list_never_leaks_wholesale_prices(): void
    {
        $product = Product::create([
            'name' => 'صنف جملة',
            'sale_mode' => 'piece',
            'retail_price' => 100,
            'wholesale_price' => 80,
        ]);

        $response = $this->getJson('/api/store/products')->assertOk();

        $this->assertStringNotContainsString('wholesale_price', json_encode($response->json()));
        $this->assertSame($product->id, $response->json('data.0.id'));
    }
}

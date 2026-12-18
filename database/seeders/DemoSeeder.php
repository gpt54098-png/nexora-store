<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Trader;
use App\Models\User;
use App\Services\OrderService;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo data for screenshots and walkthroughs ONLY.
 *
 * Every name here is made up and every number is a placeholder. The shop starts
 * empty in production: this seeder is never run by the installer.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        Setting::put('demo_mode', '1');
        Setting::put('company_name', 'شركة تجريبية للعرض');
        Setting::put('whatsapp_owner_number', '01000000000');

        // No password is stored in the repo: it comes from DEMO_PASSWORD or is
        // generated and printed once when the seeder runs.
        $demoPassword = env('DEMO_PASSWORD') ?: \Illuminate\Support\Str::password(14);

        User::updateOrCreate(
            ['email' => 'demo@nexora.store'],
            [
                'name' => 'مستخدم تجريبي',
                'password' => Hash::make($demoPassword),
                'role' => 'owner',
                'phone' => '01000000000',
            ],
        );

        $stock = app(StockService::class);

        $catalogue = [
            ['قسم تجريبي أ', 'شيكولاتة تجريبية بالوزن', 'weight', 240, 200, 1000, 220, 5000, 1050, 3000, 800],
            ['قسم تجريبي أ', 'شيكولاتة تجريبية بالبندق', 'weight', 320, 280, 1000, 300, 5000, 1450, 1500, 400],
            ['قسم تجريبي ب', 'ملبس تجريبي مشكل', 'weight', 180, 150, 1000, 165, 5000, 780, 8000, 500],
            ['قسم تجريبي ب', 'مكسرات تجريبية', 'weight', 420, 380, 1000, 400, 5000, 1900, 0, 700],
            ['قسم تجريبي ج', 'علبة هدايا تجريبية صغيرة', 'piece', 150, 120, 1, 140, 12, 1500, 24, 5],
            ['قسم تجريبي ج', 'علبة هدايا تجريبية كبيرة', 'piece', 300, 250, 1, 280, 6, 1500, 10, 3],
            ['قسم تجريبي ج', 'بوكس تجريبي ٥٠٠ جرام', 'piece', 130, 110, 1, 120, 20, 2200, 12, 2],
        ];

        foreach ($catalogue as [$categoryName, $name, $mode, $retail, $wholesale, $boxQty, $boxPrice, $cartonQty, $cartonPrice, $opening, $threshold]) {
            $category = Category::firstOrCreate(['name' => $categoryName], ['slug' => 'demo-'.md5($categoryName)]);

            $product = Product::updateOrCreate(['name' => $name], [
                'category_id' => $category->id,
                'sale_mode' => $mode,
                'retail_price' => $retail,
                'wholesale_price' => $wholesale,
                'box_quantity' => $boxQty,
                'box_price' => $boxPrice,
                'carton_quantity' => $cartonQty,
                'carton_price' => $cartonPrice,
                'low_stock_threshold' => $threshold,
            ]);

            if ((float) $stock->available($product->id) === 0.0) {
                $stock->setAbsolute($product, (float) $opening, 'opening', null, 'بيانات تجريبية');
            }
        }

        $this->command?->warn('حساب العرض التجريبي: demo@nexora.store — كلمة السر: '.$demoPassword);

        $trader = Trader::firstOrCreate(
            ['name' => 'تاجر تجريبي'],
            ['phone' => '01111111111', 'company_name' => 'شركة تجريبية', 'credit_limit' => 20000],
        );

        // One product carries a price agreed with this trader, so both price
        // sources ("سعرك الخاص" and "سعر الجملة") are visible in the demo.
        $negotiated = Product::where('name', 'شيكولاتة تجريبية بالبندق')->first();
        if ($negotiated) {
            \App\Models\TraderPrice::updateOrCreate(
                ['trader_id' => $trader->id, 'product_id' => $negotiated->id],
                ['price' => 265, 'carton_price' => 1380],
            );
        }

        // A demo trader login, so the wholesale screens can be shown.
        User::updateOrCreate(
            ['email' => 'trader@nexora.store'],
            [
                'name' => $trader->name,
                'password' => Hash::make($demoPassword),
                'role' => 'trader',
                'trader_id' => $trader->id,
                'phone' => $trader->phone,
            ],
        );

        if (Order::count() === 0) {
            $orderService = app(OrderService::class);
            $products = Product::orderBy('id')->get();

            $orderService->create([
                'customer_name' => 'عميل تجريبي',
                'phone' => '01000000001',
                'address' => 'عنوان تجريبي',
                'items' => [['product_id' => $products[0]->id, 'unit' => 'quarter', 'quantity' => 2]],
            ]);

            $orderService->create([
                'channel' => 'wholesale',
                'trader_id' => $trader->id,
                'payment_method' => 'credit',
                'customer_name' => 'تاجر تجريبي',
                'phone' => '01111111111',
                'items' => [['product_id' => $products[4]->id, 'unit' => 'box', 'quantity' => 3]],
            ]);
        }
    }
}

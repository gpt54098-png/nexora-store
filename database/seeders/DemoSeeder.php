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

        // Demo chocolate catalogue. Names, brands and prices are invented for the
        // design review; photos are free-licence stock (see docs/DEMO-ASSETS.md).
        $catalogue = [
            ['شوكولاتة داكنة', 'شوكولاتة داكنة ٧٠٪', 'نوار كاكاو', 'weight', 480, 400, 250, 130, 5000, 1850, 12000, 2000, 'dark-70',
                'كاكاو أحادي المنشأ، تحميص هادي، ونهاية طويلة من غير مرارة. تُقطّع من بلوك طازج كل يوم.'],
            ['شوكولاتة داكنة', 'شوكولاتة داكنة ٨٥٪', 'نوار كاكاو', 'weight', 560, 470, 250, 150, 5000, 2150, 6000, 1500, 'dark-85',
                'نسبة كاكاو عالية وقوام كثيف، للي بيحب الطعم الجاف والقوي.'],
            ['شوكولاتة داكنة', 'ترافل داكن بالكاكاو', 'نوار كاكاو', 'piece', 45, 38, 12, 520, 144, 4300, 60, 20, 'truffle-dark',
                'ترافل بقلب جاناش داكن ومغطى بمسحوق كاكاو. يُحفظ بارد ويُقدّم في درجة حرارة الغرفة.'],
            ['شوكولاتة بالحليب', 'شوكولاتة بالحليب كلاسيك', 'ميزون بلان', 'weight', 420, 350, 250, 115, 5000, 1650, 9000, 2000, 'milk-bars',
                'حليب كامل وكاكاو متوازن — الطعم اللي بيتذكّر منه الكبار والصغار.'],
            ['شوكولاتة بالحليب', 'شوكولاتة بالبندق', 'ميزون بلان', 'weight', 520, 440, 250, 145, 5000, 2000, 4500, 1500, 'hazelnut',
                'بندق محمّص كامل داخل شوكولاتة بالحليب، قرمشة واضحة مع كل قضمة.'],
            ['شوكولاتة بالحليب', 'شوكولاتة بالتوت الأحمر', 'ميزون بلان', 'piece', 55, 46, 9, 450, 0, null, 40, 12, 'strawberry',
                'توت أحمر مجفف داخل شوكولاتة داكنة — حموضة خفيفة تكسر حلاوة الشوكولاتة.'],
            ['هدايا وعلب', 'علبة هدايا خشب فاخرة', 'كاكاو هاوس', 'piece', 950, 820, 1, 950, 6, 4700, 12, 4, 'gift-wood',
                'علبة خشب بإغلاق مغناطيسي، ٢٤ قطعة مشكلة، ومعاها كارت إهداء بخط اليد.'],
            ['هدايا وعلب', 'علبة برالين مشكل ٢٤ قطعة', 'كاكاو هاوس', 'piece', 620, 530, 1, 620, 12, 5900, 18, 6, 'praline-box',
                '٢٤ قطعة من البرالين بحشوات البندق والكراميل والقهوة، في علبة مقسّمة.'],
            ['هدايا وعلب', 'علبة ترافل ذهبي', 'كاكاو هاوس', 'piece', 480, 410, 1, 480, 12, 4500, 0, 5, 'truffle-gold',
                'ترافل مغلّف بورق ذهبي — أكتر علبة بتتطلب في المناسبات.'],
            ['خامات وطهي', 'كوفيرتير داكن ٧٠٪', 'كاكاو هاوس', 'weight', 390, 330, 500, 190, 5000, 1500, 15000, 3000, 'couverture',
                'أقراص كوفيرتير للتقطيع والصب — تلميع ممتاز وثبات في درجة حرارة الصالون.'],
            ['خامات وطهي', 'كاكاو خام غير محلى', 'نوار كاكاو', 'weight', 340, 290, 250, 90, 5000, 1350, 3000, 800, 'cocoa',
                'مسحوق كاكاو طبيعي غير محلى، دهني قليلًا — للمخبوزات والمشروبات.'],
            ['جملة وكراتين', 'كرتونة شوكولاتة مشكلة (١٢ علبة)', 'نوار كاكاو', 'piece', 4200, 3800, 1, 4200, 1, 4200, 8, 2, 'crates',
                'كرتونة جملة فيها ١٢ علبة مشكلة — سعر الكرتونة للجملة فقط.'],
        ];

        // Net weight for packaged items (grams). Products sold by weight stay null.
        $weights = [
            'ترافل داكن بالكاكاو' => 150,
            'شوكولاتة بالتوت الأحمر' => 120,
            'علبة هدايا خشب فاخرة' => 500,
            'علبة برالين مشكل ٢٤ قطعة' => 300,
            'علبة ترافل ذهبي' => 250,
            'كرتونة شوكولاتة مشكلة (١٢ علبة)' => 3600,
        ];

        // Extra demo angles (same subject, different shot) so the gallery has something to show.
        $galleries = [
            'شوكولاتة داكنة ٧٠٪' => ['/demo/hero-dark.jpg', '/demo/category-dark.jpg'],
            'علبة برالين مشكل ٢٤ قطعة' => ['/demo/truffle-gold.jpg'],
            'علبة هدايا خشب فاخرة' => ['/demo/truffle-dark.jpg'],
        ];

        foreach ($catalogue as [$categoryName, $name, $brand, $mode, $retail, $wholesale, $boxQty, $boxPrice, $cartonQty, $cartonPrice, $opening, $threshold, $image, $description]) {
            $category = Category::firstOrCreate(
                ['name' => $categoryName],
                [
                    'slug' => 'demo-'.md5($categoryName),
                    'image_path' => '/demo/'.match ($categoryName) {
                        'شوكولاتة داكنة' => 'category-dark',
                        'شوكولاتة بالحليب' => 'category-milk',
                        'هدايا وعلب' => 'gift-wood',
                        'خامات وطهي' => 'couverture',
                        default => 'crates',
                    }.'.jpg',
                ],
            );

            $product = Product::updateOrCreate(['name' => $name], [
                'category_id' => $category->id,
                'brand' => $brand,
                'weight_grams' => $weights[$name] ?? null,
                'sale_mode' => $mode,
                'retail_price' => $retail,
                'wholesale_price' => $wholesale,
                'box_quantity' => $boxQty,
                'box_price' => $boxPrice,
                'carton_quantity' => $cartonQty ?: null,
                'carton_price' => $cartonPrice,
                'low_stock_threshold' => $threshold,
                'image_path' => '/demo/'.$image.'.jpg',
                'description' => $description,
                'gallery' => $galleries[$name] ?? null,
            ]);

            if ((float) $stock->available($product->id) === 0.0 && $opening > 0) {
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
        $negotiated = Product::where('name', 'شوكولاتة بالبندق')->first();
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

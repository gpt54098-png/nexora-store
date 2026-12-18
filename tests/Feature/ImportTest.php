<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Services\ImportService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportTest extends TestCase
{
    use RefreshDatabase;

    private function csv(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'csvtest_').'.csv';
        file_put_contents($path, $contents);

        return $path;
    }

    public function test_preview_says_what_will_import_and_what_will_fail_and_why(): void
    {
        $existing = Product::create(['name' => 'شوكولاتة تجريبية', 'sale_mode' => 'piece', 'retail_price' => 10]);

        $path = $this->csv(<<<'CSV'
الاسم,نوع البيع,سعر القطاعي,سعر الجملة,المخزون,القسم
شيكولاتة تجريبية,قطعة,120,100,20,تجريبي
شوكولاته تجريبيه,قطعة,130,110,15,تجريبي
صنف جديد أ,وزن,200,,5000,تجريبي
صنف جديد ب,قطعة,سعر غلط,50,10,تجريبي
صنف جديد ج,قطعة,90,70,-5,تجريبي
CSV);

        $analysis = app(ImportService::class)->analyze($path);

        $this->assertSame(5, $analysis['summary']['total']);
        // «شيكولاتة» and «شوكولاتة» are different words (ي ≠ و), so only the exact
        // spelling with a different ة/ه matches the existing product.
        $this->assertSame(2, $analysis['summary']['create']);
        $this->assertSame(1, $analysis['summary']['update'], 'المطابقة بالاسم بعد التطبيع العربي');
        $this->assertSame(2, $analysis['summary']['error']);
        $this->assertNull($analysis['rows'][0]['product_id']);
        $this->assertSame($existing->id, $analysis['rows'][1]['product_id'], 'ة/ه متساويين في التطبيع');
        $this->assertStringContainsString('سعر غلط', $analysis['rows'][3]['messages'][0]);
        $this->assertStringContainsString('سالبة', $analysis['rows'][4]['messages'][0]);

        @unlink($path);
    }

    public function test_commit_imports_good_rows_updates_existing_and_never_deletes(): void
    {
        $existing = Product::create(['name' => 'صنف قديم', 'sale_mode' => 'piece', 'retail_price' => 10]);
        $untouched = Product::create(['name' => 'صنف مش في الملف', 'sale_mode' => 'piece', 'retail_price' => 5]);

        $path = $this->csv(<<<'CSV'
الاسم,نوع البيع,سعر القطاعي,المخزون
صنف قديم,قطعة,15,7
صنف جديد أ,وزن,200,5000
صنف جديد ب,قطعة,سعر غلط,10
CSV);

        $import = app(ImportService::class)->commit($path, 'products');

        $this->assertSame(3, $import->total_rows);
        $this->assertSame(1, $import->created_rows);
        $this->assertSame(1, $import->updated_rows);
        $this->assertSame(1, $import->failed_rows);

        $this->assertSame(15.0, $existing->fresh()->retail_price);
        $this->assertSame(7.0, app(StockService::class)->available($existing->id));
        $this->assertSame('import', \App\Models\StockMove::latest('id')->first()->reason);

        $this->assertSame(3, Product::count(), 'الصنف اللي مش في الملف لازم يفضل موجود');
        $this->assertNotNull($untouched->fresh());

        // Running the same file again updates, it does not duplicate.
        app(ImportService::class)->commit($path, 'products');
        $this->assertSame(3, Product::count());

        @unlink($path);
    }

    public function test_a_file_without_a_name_column_is_refused_with_a_clear_message(): void
    {
        $path = $this->csv("سعر,مخزون\n10,5\n");

        $this->expectException(\App\Exceptions\BusinessException::class);

        app(ImportService::class)->analyze($path);
    }
}

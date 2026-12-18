<?php

namespace Tests\Feature;

use App\Exceptions\OutOfStockException;
use App\Models\Order;
use App\Models\Product;
use App\Services\OrderService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The point of the whole inventory engine: two buyers racing for the last unit.
 * These tests fork real processes, each with its own MySQL connection, so the
 * race is real and not simulated.
 */
class StockConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_two_simultaneous_orders_cannot_take_the_last_unit(): void
    {
        $product = $this->product(['name' => 'صنف تجريبي - آخر قطعة', 'retail_price' => 100]);
        app(StockService::class)->setAbsolute($product, 1, 'opening');

        $startAt = microtime(true) + 1.0;
        $results = $this->race(2, $startAt, function () use ($product) {
            app(OrderService::class)->create([
                'channel' => 'online',
                'customer_name' => 'عميل تجريبي',
                'phone' => '01000000000',
                'payment_method' => 'cash',
                'items' => [['product_id' => $product->id, 'unit' => 'piece', 'quantity' => 1]],
            ]);
        });

        $this->assertSame(1, $results['ok'], 'لازم أوردر واحد بس ينجح');
        $this->assertSame(1, $results['out_of_stock'], 'التاني لازم يترفض بسبب المخزون');
        $this->assertSame(0.0, app(StockService::class)->available($product->id), 'المخزون لازم يكون صفر');
        $this->assertSame(1, Order::count(), 'أوردر واحد بس اللي يتسجل');
        $this->assertEquals(1, (float) Order::where('status', 'new')->first()->items()->sum('quantity_base'), 'الخصم مرة واحدة');
    }

    public function test_a_second_order_waits_for_the_row_lock_and_then_fails(): void
    {
        $product = $this->product(['name' => 'صنف تجريبي - قفل', 'retail_price' => 50]);
        app(StockService::class)->setAbsolute($product, 1, 'opening');

        // First child holds the stock row inside a transaction for 400ms.
        $startAt = microtime(true) + 1.0;
        $results = $this->race(2, $startAt, function (int $index) use ($product) {
            DB::transaction(function () use ($product, $index) {
                app(StockService::class)->take($product, 1, 'sale');
                if ($index === 1) {
                    usleep(400_000);
                }
            });
        });

        $this->assertSame(1, $results['ok']);
        $this->assertSame(1, $results['out_of_stock']);
        $this->assertSame(0.0, app(StockService::class)->available($product->id));
    }

    /**
     * Run $work in N forked children that all start at the same instant.
     * Each child gets its own database connection, so MySQL sees real concurrency.
     *
     * @return array{ok:int,out_of_stock:int,other:int}
     */
    private function race(int $count, float $startAt, callable $work): array
    {
        $logDir = sys_get_temp_dir().'/nexora-race-'.bin2hex(random_bytes(4));
        mkdir($logDir);

        $pids = [];

        for ($index = 1; $index <= $count; $index++) {
            $pid = pcntl_fork();

            if ($pid === 0) {
                try {
                    DB::purge();
                    DB::reconnect();
                    $this->waitUntil($startAt);
                    $work($index);
                    file_put_contents($logDir."/$index.ok", 'ok');
                } catch (OutOfStockException $e) {
                    file_put_contents($logDir."/$index.out_of_stock", $e->getMessage());
                } catch (\Throwable $e) {
                    file_put_contents($logDir."/$index.other", get_class($e).': '.$e->getMessage());
                }

                exit(0);
            }

            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        $files = array_map('basename', glob($logDir.'/*') ?: []);
        array_map('unlink', glob($logDir.'/*') ?: []);
        @rmdir($logDir);

        return [
            'ok' => count(preg_grep('/\.ok$/', $files)),
            'out_of_stock' => count(preg_grep('/\.out_of_stock$/', $files)),
            'other' => count(preg_grep('/\.other$/', $files)),
        ];
    }

    private function waitUntil(float $time): void
    {
        while (microtime(true) < $time) {
            usleep(500);
        }
    }

    private function product(array $attributes = []): Product
    {
        return Product::create(array_merge([
            'name' => 'صنف تجريبي',
            'sale_mode' => 'piece',
            'retail_price' => 10,
        ], $attributes));
    }
}

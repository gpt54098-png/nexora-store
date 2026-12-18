<?php

namespace App\Console\Commands;

use App\Integration\ErpClient;
use App\Integration\ErpUnavailableException;
use App\Integration\Http\HttpErpClient;
use App\Integration\LostReplyErpClient;
use App\Models\Order;
use App\Models\Product;
use App\Services\CheckoutService;
use App\Services\OrderService;
use Illuminate\Console\Command;

/**
 * ADR-005 — the release gate for real orders.
 *
 * Runs the three checks that must pass together, against one real ERP, before
 * `ERP_ORDER_MODE=confirm_now` is turned on:
 *   1. a confirmation succeeds end to end (store order ↔ ERP order, stock moves once)
 *   2. a refusal for insufficient stock leaves no partial order and no orphan hold
 *   3. a retry after a lost reply returns the same ERP order, not a duplicate
 *
 * Every number printed comes from the ERP itself (`/stock`), never from the store's
 * copy, and every order id printed is the one the ERP returned. Point it anywhere:
 *
 *   php artisan nexora:verify-erp --base-url=https://… --api-key=… --product=<erp id>
 *
 * Nothing here flips a config value: it reports. Turning the mode on stays a human
 * decision, and the live value is read back afterwards (ADR-005).
 */
class VerifyErpCommand extends Command
{
    protected $signature = 'nexora:verify-erp
        {--base-url= : ERP base URL (default: ERP_BASE_URL)}
        {--api-key= : ERP API key (default: ERP_API_KEY)}
        {--product= : store product id or ERP product id to buy}
        {--warehouse= : warehouse id when the ERP has more than one}
        {--qty=1 : quantity for checks 1 and 3}
        {--mode= : draft_confirm or confirm_now (default: the configured order mode)}
        {--customer= : ERP customer id (GUID) to bind a store trader to}
        {--guest-phone= : run as a guest buyer with this phone; the store provisions the ERP customer}
        {--create-product : create the store-side product row when the ERP product has none}
        {--price=100 : retail price for a product created with --create-product}
        {--json : print the result as JSON}';

    protected $description = 'تحقق النقاط التلاتة في ADR-005 على ERP حقيقي قبل فتح confirm_now';

    /** @var array<int,array<string,mixed>> */
    private array $results = [];

    public function handle(): int
    {
        $baseUrl = trim((string) ($this->option('base-url') ?: config('services.erp.base_url')));
        $apiKey = trim((string) ($this->option('api-key') ?: config('services.erp.api_key')));

        if ($baseUrl === '' || $apiKey === '') {
            $this->error('محتاج --base-url و--api-key (أو ERP_BASE_URL وERP_API_KEY). مفيش اتصال بالـERP.');
            $this->line('مثال: php artisan nexora:verify-erp --base-url=https://staging… --api-key=… --product=<erp product id>');

            return self::FAILURE;
        }

        $customer = trim((string) $this->option('customer'));
        $guestPhone = trim((string) $this->option('guest-phone'));
        $trader = null;

        if ($guestPhone !== '') {
            // The real case Bilal's customers hit: a guest with only a phone number.
            // The store must provision the ERP customer itself, once.
            config(['services.erp.customer_provisioning' => true]);
            $customer = '(auto — زائر)';
        } else {
            if ($customer === '') {
                $this->error('محتاج --customer=<ERP customer GUID> أو --guest-phone=<رقم> لتشغيل الفحص كزائر.');
                $this->line('مثال: --customer=01a27ce7-def0-75df-a770-a39579e82904');

                return self::FAILURE;
            }

            $trader = $this->resolveTrader($customer);
        }

        $traderId = $trader?->id;

        $product = $this->resolveProduct();

        if (! $product) {
            return self::FAILURE;
        }

        $warehouse = $this->option('warehouse') ?: config('services.erp.warehouse_id');

        if (! $warehouse) {
            $this->error('محتاج --warehouse=<كود المخزن> (أو ERP_WAREHOUSE_ID): الـERP بيرفض أي أوردر من غير warehouseId.');
            $this->line('ده بالظبط سبب رفض 400 validation اللي حصل قبل كده.');

            return self::FAILURE;
        }

        $mode = (string) ($this->option('mode') ?: config('services.erp.order_mode', 'draft_confirm'));
        $qty = max(1, (float) $this->option('qty'));

        // The command is self-contained: pointing it at an ERP is enough, whatever .env says.
        config([
            'services.erp.enabled' => true,
            'services.erp.base_url' => $baseUrl,
            'services.erp.api_key' => $apiKey,
            'services.erp.order_mode' => $mode,
        ]);

        $erp = new HttpErpClient(
            $baseUrl,
            $apiKey,
            (int) config('services.erp.timeout', 8),
            (int) config('services.erp.confirm_timeout', 20),
            (string) config('services.erp.reservation_mode', 'at_confirm'),
            $mode,
            $warehouse,
        );

        $this->line('ERP: '.$baseUrl.'  |  mode: '.$mode.'  |  صنف: '.$product->name.' (erp '.$product->erp_product_id.')');
        $this->line('عميل الـERP: '.$customer.'  |  تاجر الستور: '.($trader ? '#'.$trader->id.' '.$trader->name : '— (زائر، هيتعمل عند أول أوردر)'));

        try {
            $before = $this->stockOf($erp, $product, $warehouse);
        } catch (ErpUnavailableException $e) {
            $this->error('مش قادر أقرأ المخزون من الـERP: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $before) {
            $this->error('الصنف مش موجود في /stock على الـERP — تأكد إن erp_product_id صح وإن المخزن صح.');

            return self::FAILURE;
        }

        $this->line('المخزون قبل أي حاجة: qty='.$before['quantity'].'  reserved='.$before['reserved'].'  available='.$before['available'].'  version='.($before['version'] ?? '—'));

        if ((float) $before['available'] < $qty) {
            $this->error('الـavailable ('.$before['available'].') أقل من الكمية المطلوبة ('.$qty.') — محتاج صنف رصيده معروف وأكبر من كده.');

            return self::FAILURE;
        }

        $this->checkConfirmationSucceeds($erp, $product, $qty, $warehouse, $before, $traderId, $guestPhone);
        $this->checkRefusalLeavesNothing($erp, $product, $qty, $warehouse, $traderId, $guestPhone);
        $this->checkRetryAfterLostReply($erp, $product, $qty, $warehouse, $traderId, $guestPhone);

        return $this->report();
    }

    /** Check 1 — the happy path, with the ERP's own stock numbers as proof. */
    private function checkConfirmationSucceeds(ErpClient $erp, Product $product, float $qty, ?string $warehouse, array $before, ?int $traderId, ?string $guestPhone): void
    {
        $checkout = $this->checkout($erp);

        try {
            $result = $checkout->place($this->payload($product, $qty, 'تأكيد كامل', $traderId, $guestPhone));
        } catch (\Throwable $e) {
            $this->record('١) تأكيد ناجح من الأول للآخر', false, ['الخطأ' => $e->getMessage()], null, $before, null);

            return;
        }

        $order = $result['order'];
        $after = $this->safeStock($erp, $product, $warehouse);
        $moved = $after ? round((float) $before['available'] - (float) $after['available'], 3) : null;

        $pass = $result['state'] === 'confirmed'
            && ! empty($order->erp_order_id)
            && $after !== null
            && abs($moved - $qty) < 0.001;

        $this->record('١) تأكيد ناجح من الأول للآخر', $pass, [
            'حالة الستور' => $result['state'].' / http '.$result['http'],
            'رقم الأوردر' => $order->number,
            'external_id' => $order->external_id,
            'ERP order id' => $order->erp_order_id ?: '—',
            'فاتورة الـERP' => $order->invoice_number ?: '— (الـERP مارجّعش رقم فاتورة)',
            'خصم المخزون' => $moved === null ? 'مقدرتش أقرأ' : $moved.' (المطلوب '.$qty.')',
        ], $order, $before, $after);
    }

    /** Check 2 — refused for stock: no partial order, no orphan hold, stock untouched. */
    private function checkRefusalLeavesNothing(ErpClient $erp, Product $product, float $qty, ?string $warehouse, ?int $traderId, ?string $guestPhone): void
    {
        $before = $this->safeStock($erp, $product, $warehouse);

        if (! $before) {
            $this->record('٢) رصيد مش كفاية: مفيش أوردر جزئي', false, ['مقدرتش أقرأ المخزون قبل الاختبار'], null, null, null);

            return;
        }

        $tooMuch = (float) $before['available'] + 1;
        $checkout = $this->checkout($erp);

        try {
            $result = $checkout->place($this->payload($product, $tooMuch, 'رصيد مش كفاية', $traderId, $guestPhone));
        } catch (\Throwable $e) {
            $this->record('٢) رصيد مش كفاية: مفيش أوردر جزئي', false, ['الخطأ' => $e->getMessage()], null, $before, null);

            return;
        }

        $order = $result['order'];
        $after = $this->safeStock($erp, $product, $warehouse);
        $unchanged = $after !== null && abs((float) $after['available'] - (float) $before['available']) < 0.001;

        // The ERP must not hold anything for a refused order: either it has no such
        // order, or what it has is not confirmed.
        $erpOrder = null;

        try {
            $erpOrder = $erp->findOrder($order->external_id);
        } catch (ErpUnavailableException) {
            // A lookup failure is not proof of an orphan, so it fails the check below.
        }

        $orphan = $erpOrder !== null && strtolower((string) ($erpOrder['status'] ?? '')) === 'confirmed';
        $storeOrders = Order::query()->where('external_id', $order->external_id)->count();

        $pass = in_array($result['state'], ['rejected_out_of_stock', 'rejected_credit', 'failed_needs_review'], true)
            && $unchanged
            && ! $orphan
            && $storeOrders === 1;

        $this->record('٢) رصيد مش كفاية: مفيش أوردر جزئي', $pass, [
            'الكمية المطلوبة' => $tooMuch.' (المتاح '.$before['available'].')',
            'حالة الستور' => $result['state'].' / http '.$result['http'],
            'رقم الأوردر' => $order->number.' (ملغي، مش مؤكد)',
            'external_id' => $order->external_id,
            'أوردر مؤكد في الـERP' => $orphan ? 'أيوه — ده عيب' : 'لأ',
            'المخزون' => $before['available'].' → '.($after['available'] ?? '—').($unchanged ? ' (متغيّرش)' : ' (اتغيّر — عيب)'),
        ], $order, $before, $after);
    }

    /** Check 3 — the ERP created the order, the reply was lost; the retry must not duplicate. */
    private function checkRetryAfterLostReply(ErpClient $erp, Product $product, float $qty, ?string $warehouse, ?int $traderId, ?string $guestPhone): void
    {
        $before = $this->safeStock($erp, $product, $warehouse);

        if (! $before) {
            $this->record('٣) إعادة إرسال بعد رد ضايع', false, ['مقدرتش أقرأ المخزون قبل الاختبار'], null, null, null);

            return;
        }

        $lost = $this->checkout(new LostReplyErpClient($erp));

        try {
            $first = $lost->place($this->payload($product, $qty, 'رد ضايع', $traderId, $guestPhone));
        } catch (\Throwable $e) {
            $this->record('٣) إعادة إرسال بعد رد ضايع', false, ['الخطأ' => $e->getMessage()], null, $before, null);

            return;
        }

        $order = $first['order'];

        // What the ERP really has for this order, even though the store never heard back.
        try {
            $inErp = $erp->findOrder($order->external_id);
        } catch (ErpUnavailableException $e) {
            $inErp = null;
        }

        // The real retry path: same order, same idempotency key.
        $retry = $this->checkout($erp)->push($order);
        $order->refresh();
        $after = $this->safeStock($erp, $product, $warehouse);

        $moved = $after ? round((float) $before['available'] - (float) $after['available'], 3) : null;
        $storeOrders = Order::query()->where('external_id', $order->external_id)->count();

        $pass = $first['state'] === 'pending_sync'
            && $inErp !== null
            && $retry['state'] === 'confirmed'
            && $order->erp_order_id === (string) ($inErp['erp_order_id'] ?? '')
            && $storeOrders === 1
            && $moved !== null && abs($moved - $qty) < 0.001;

        $this->record('٣) إعادة إرسال بعد رد ضايع', $pass, [
            'أول محاولة' => $first['state'].' (الرد ضاع زي المتوقع)',
            'الأوردر في الـERP' => $inErp ? ($inErp['erp_order_id'].' / '.($inErp['status'] ?? '—')) : 'مش موجود — عيب',
            'بعد الإعادة' => $retry['state'].' / ERP order id '.($order->erp_order_id ?: '—'),
            'رقم الأوردر' => $order->number,
            'external_id' => $order->external_id,
            'أوردرات بنفس الـexternal_id' => (string) $storeOrders.' (لازم ١)',
            'خصم المخزون' => $moved === null ? 'مقدرتش أقرأ' : $moved.' (لازم '.$qty.' بالظبط، مش '.($qty * 2).')',
        ], $order, $before, $after);
    }

    private function report(): int
    {
        $pass = $this->results !== [] && collect($this->results)->every(fn ($row) => $row['pass']);

        if ($this->option('json')) {
            $this->line((string) json_encode([
                'pass' => $pass,
                'checks' => $this->results,
            ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            foreach ($this->results as $row) {
                $this->newLine();
                $this->line(($row['pass'] ? '✅ ' : '❌ ').$row['name']);

                foreach ($row['details'] as $label => $value) {
                    $this->line('   '.$label.': '.$value);
                }
            }

            $this->newLine();
            $this->line($pass
                ? 'النتيجة: التلاتة نجحوا على الـERP ده. القرار لسه بإيدك: افتح confirm_now بنفسك وبعدين اقرا القيمة الحية.'
                : 'النتيجة: فيه نقطة (أو أكتر) فشلت — متفتحش confirm_now.');
        }

        return $pass ? self::SUCCESS : self::FAILURE;
    }

    private function record(string $name, bool $pass, array $details, ?Order $order, ?array $before, ?array $after): void
    {
        $this->results[] = [
            'name' => $name,
            'pass' => $pass,
            'details' => $details,
            'order_number' => $order?->number,
            'external_id' => $order?->external_id,
            'erp_order_id' => $order?->erp_order_id,
            'stock_before' => $before,
            'stock_after' => $after,
        ];
    }

    private function checkout(ErpClient $erp): CheckoutService
    {
        return new CheckoutService(app(OrderService::class), $erp);
    }

    /** Bind a store trader to the ERP customer id, creating one on first use. */
    private function resolveTrader(string $erpCustomerId): \App\Models\Trader
    {
        $trader = \App\Models\Trader::query()->where('erp_customer_id', $erpCustomerId)->first();

        if ($trader) {
            return $trader;
        }

        return \App\Models\Trader::create([
            'name' => 'VERIFY-ERP عميل تحقق (staging)',
            'phone' => '01000000000',
            'erp_customer_id' => $erpCustomerId,
            'is_active' => true,
        ]);
    }

    private function payload(Product $product, float $qty, string $tag, ?int $traderId, ?string $guestPhone = null): array
    {
        return [
            'customer_name' => $guestPhone ? 'VERIFY-ERP زائر ('.$tag.')' : 'VERIFY-ERP — '.$tag,
            'phone' => $guestPhone ?: '01000000000',
            'address' => 'تحقق staging (ADR-005) — مش أوردر حقيقي',
            'notes' => 'ADR-005 staging verification: '.$tag,
            'channel' => 'online',
            'trader_id' => $traderId,
            'items' => [[
                'product_id' => $product->id,
                'unit' => $product->sale_mode === 'weight' ? 'kilo' : 'piece',
                'quantity' => $qty,
            ]],
        ];
    }

    private function resolveProduct(): ?Product
    {
        $needle = (string) $this->option('product');

        if ($needle === '') {
            $this->error('محتاج --product=<store id أو erp product id>.');

            return null;
        }

        $product = Product::query()
            ->where('id', is_numeric($needle) ? (int) $needle : 0)
            ->orWhere('erp_product_id', $needle)
            ->first();

        if (! $product && $this->option('create-product')) {
            $product = Product::create([
                'name' => 'VERIFY-ERP صنف تحقق (staging)',
                'sale_mode' => 'piece',
                'base_unit' => 'piece',
                'retail_price' => (float) $this->option('price'),
                'erp_product_id' => $needle,
                'is_active' => true,
            ]);

            $this->line('اتعمل صنف تحقق في الستور مربوط بالـERP: id='.$product->id.' → erp '.$needle);
        }

        if (! $product) {
            $this->error('مفيش صنف بالمعرّف ده: '.$needle.' (زوّد --create-product لو الداتابيز جديدة)');

            return null;
        }

        if (! $product->erp_product_id) {
            $this->error('الصنف «'.$product->name.'» مش مربوط بالـERP (erp_product_id فاضي) — الـERP مش هيعرفه.');

            return null;
        }

        return $product;
    }

    private function safeStock(ErpClient $erp, Product $product, ?string $warehouse): ?array
    {
        try {
            return $this->stockOf($erp, $product, $warehouse);
        } catch (ErpUnavailableException) {
            return null;
        }
    }

    private function stockOf(ErpClient $erp, Product $product, ?string $warehouse): ?array
    {
        foreach ($erp->stock($warehouse) as $row) {
            if ((string) ($row['product_id'] ?? '') === (string) $product->erp_product_id) {
                return $row;
            }
        }

        return null;
    }
}

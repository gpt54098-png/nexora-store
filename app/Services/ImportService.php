<?php

namespace App\Services;

use App\Exceptions\BusinessException;
use App\Models\Category;
use App\Models\Import;
use App\Models\Product;
use App\Models\User;
use App\Support\Arabic;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Excel/CSV import with a preview step.
 *
 * Rules: match products by their Arabic-normalised name (or SKU), update what
 * exists, create what is new, and never delete anything. Rows that fail are
 * reported with the line number and the reason, and the rest still import.
 */
final class ImportService
{
    /** Accepted header spellings, Arabic and English. */
    private const COLUMNS = [
        'name' => ['name', 'الاسم', 'اسم الصنف', 'الصنف'],
        'sku' => ['sku', 'الكود', 'كود'],
        'category' => ['category', 'القسم', 'التصنيف'],
        'sale_mode' => ['sale_mode', 'نوع البيع', 'البيع'],
        'retail_price' => ['retail_price', 'سعر القطاعي', 'القطاعي', 'سعر التجزئه'],
        'wholesale_price' => ['wholesale_price', 'سعر الجمله', 'الجمله'],
        'box_quantity' => ['box_quantity', 'كميه البوكس', 'عدد البوكس'],
        'box_price' => ['box_price', 'سعر البوكس'],
        'carton_quantity' => ['carton_quantity', 'كميه الكرتونه', 'عدد الكرتونه'],
        'carton_price' => ['carton_price', 'سعر الكرتونه'],
        'low_stock_threshold' => ['low_stock_threshold', 'حد التنبيه'],
        'stock' => ['stock', 'المخزون', 'الكميه'],
    ];

    public function __construct(private readonly StockService $stock = new StockService) {}

    /** Read the file into raw rows, keyed by the product fields. */
    public function readRows(string $path): array
    {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $matrix = match ($extension) {
            'xlsx', 'xls' => $this->readSpreadsheet($path),
            default => $this->readCsv($path),
        };

        if (empty($matrix)) {
            throw new BusinessException('الملف فاضي أو مش مقروء.');
        }

        $header = array_shift($matrix);
        $map = $this->mapHeader($header);

        if (! isset($map['name'])) {
            throw new BusinessException('الملف لازم يكون فيه عمود «الاسم».');
        }

        $rows = [];

        foreach ($matrix as $index => $cells) {
            if ($this->isBlankRow($cells)) {
                continue;
            }

            // Every known field starts empty, so a file that leaves a column out is fine.
            $row = ['line' => $index + 2, 'raw' => array_fill_keys(array_keys(self::COLUMNS), null)];

            foreach ($map as $field => $columnIndex) {
                $row['raw'][$field] = isset($cells[$columnIndex]) ? trim((string) $cells[$columnIndex]) : null;
            }

            $rows[] = $row;
        }

        return $rows;
    }

    /** Validate every row and say what would happen, without writing anything. */
    public function analyze(string $path): array
    {
        $rows = $this->readRows($path);
        $seen = [];
        $analyzed = [];

        foreach ($rows as $row) {
            $analyzed[] = $this->analyzeRow($row, $seen);
        }

        $summary = [
            'total' => count($analyzed),
            'create' => count(array_filter($analyzed, fn ($row) => $row['action'] === 'create')),
            'update' => count(array_filter($analyzed, fn ($row) => $row['action'] === 'update')),
            'error' => count(array_filter($analyzed, fn ($row) => $row['action'] === 'error')),
        ];

        return ['rows' => $analyzed, 'summary' => $summary];
    }

    public function commit(string $path, string $type = 'products', ?User $user = null): Import
    {
        $analysis = $this->analyze($path);

        $import = DB::transaction(function () use ($analysis, $path, $type, $user) {
            $created = 0;
            $updated = 0;
            $failed = 0;

            foreach ($analysis['rows'] as $row) {
                if ($row['action'] === 'error') {
                    $failed++;

                    continue;
                }

                $data = $row['data'];
                $product = $row['product_id'] ? Product::find($row['product_id']) : null;

                if ($product) {
                    $product->fill($data);
                    $product->save();
                    $updated++;
                } else {
                    $product = Product::create($data);
                    $created++;
                }

                if (array_key_exists('stock', $data) && $data['stock'] !== null) {
                    $this->stock->setAbsolute($product, (float) $data['stock'], 'import', $user?->id, 'استيراد من '.basename($path));
                }
            }

            return Import::create([
                'filename' => basename($path),
                'type' => $type,
                'status' => 'committed',
                'total_rows' => $analysis['summary']['total'],
                'created_rows' => $created,
                'updated_rows' => $updated,
                'failed_rows' => $failed,
                'report' => $analysis,
                'user_id' => $user?->id,
            ]);
        }, 3);

        return $import;
    }

    private function analyzeRow(array $row, array &$seen): array
    {
        $raw = $row['raw'];
        $errors = [];
        $name = trim((string) ($raw['name'] ?? ''));

        if ($name === '') {
            return ['line' => $row['line'], 'name' => '', 'action' => 'error', 'messages' => ['الاسم فاضي.'], 'data' => null, 'product_id' => null];
        }

        $normalized = Arabic::normalize($name);

        if (isset($seen[$normalized])) {
            $errors[] = 'الصنف مكرر في الملف (نفس اسم السطر '.$seen[$normalized].').';
        } else {
            $seen[$normalized] = $row['line'];
        }

        $saleMode = $this->saleMode($raw['sale_mode'] ?? null);
        $numbers = [];

        foreach (['retail_price', 'wholesale_price', 'box_quantity', 'box_price', 'carton_quantity', 'carton_price', 'low_stock_threshold', 'stock'] as $field) {
            $value = $this->number($raw[$field] ?? null);

            if ($value === false) {
                $errors[] = 'قيمة غير رقمية في «'.$this->label($field).'»: '.$raw[$field];

                continue;
            }

            if ($value !== null && $value < 0) {
                $errors[] = 'قيمة سالبة في «'.$this->label($field).'».';

                continue;
            }

            $numbers[$field] = $value;
        }

        $existing = Product::query()
            ->where(fn ($query) => $query->where('name_normalized', $normalized))
            ->orWhere(fn ($query) => $query->where('sku', $raw['sku'] ?? ''))
            ->first();

        if ($errors) {
            return ['line' => $row['line'], 'name' => $name, 'action' => 'error', 'messages' => $errors, 'data' => null, 'product_id' => $existing?->id];
        }

        $category = null;

        if (! empty($raw['category'])) {
            $category = Category::firstOrCreate(
                ['name' => trim($raw['category'])],
                ['slug' => Str::slug($raw['category']) ?: 'cat-'.substr(md5($raw['category']), 0, 8)],
            );
        }

        $data = array_filter([
            'name' => $name,
            'sku' => ($raw['sku'] ?? null) ?: null,
            'category_id' => $category?->id,
            'sale_mode' => $saleMode,
            'retail_price' => $numbers['retail_price'] ?? null,
            'wholesale_price' => $numbers['wholesale_price'] ?? null,
            'box_quantity' => $numbers['box_quantity'] ?? null,
            'box_price' => $numbers['box_price'] ?? null,
            'carton_quantity' => $numbers['carton_quantity'] ?? null,
            'carton_price' => $numbers['carton_price'] ?? null,
            'low_stock_threshold' => $numbers['low_stock_threshold'] ?? null,
        ], fn ($value) => $value !== null);

        if (array_key_exists('stock', $numbers) && $numbers['stock'] !== null) {
            $data['stock'] = $numbers['stock'];
        }

        return [
            'line' => $row['line'],
            'name' => $name,
            'action' => $existing ? 'update' : 'create',
            'messages' => $existing ? ['موجود بالفعل — هيتم تحديث بياناته.'] : ['صنف جديد.'],
            'data' => $data,
            'product_id' => $existing?->id,
        ];
    }

    private function saleMode(?string $value): string
    {
        $normalized = Arabic::normalize($value);

        return match (true) {
            in_array($normalized, ['weight', 'وزن', 'بالوزن', 'كيلو', 'kg'], true) => 'weight',
            default => 'piece',
        };
    }

    /** null = empty cell, false = not a number. */
    private function number(?string $value): float|false|null
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $value = str_replace([' ', ','], ['', ''], trim($value));

        return is_numeric($value) ? (float) $value : false;
    }

    private function label(string $field): string
    {
        return self::COLUMNS[$field][1] ?? $field;
    }

    private function mapHeader(array $header): array
    {
        $map = [];

        foreach ($header as $index => $title) {
            $normalized = Arabic::normalize((string) $title);

            foreach (self::COLUMNS as $field => $aliases) {
                foreach ($aliases as $alias) {
                    if ($normalized === Arabic::normalize($alias)) {
                        $map[$field] = $index;

                        continue 3;
                    }
                }
            }
        }

        return $map;
    }

    private function isBlankRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (trim((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    private function readCsv(string $path): array
    {
        $handle = fopen($path, 'r');

        if (! $handle) {
            throw new BusinessException('مش قادر أفتح الملف.');
        }

        $first = fgets($handle);
        $delimiter = substr_count((string) $first, ';') > substr_count((string) $first, ',') ? ';' : ',';
        rewind($handle);

        $rows = [];

        while (($cells = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rows[] = array_map(fn ($cell) => preg_replace('/^\x{FEFF}/u', '', (string) $cell), $cells);
        }

        fclose($handle);

        return $rows;
    }

    private function readSpreadsheet(string $path): array
    {
        if (! class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            throw new BusinessException('قراءة Excel محتاجة مكتبة phpoffice/phpspreadsheet. حوّل الملف CSV أو شغّل composer install.');
        }

        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet();

        return $sheet->toArray(null, true, false, false);
    }
}

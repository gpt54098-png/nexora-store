<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::query()
            ->with(['stock', 'category'])
            ->when($request->filled('q'), function ($query) use ($request) {
                $term = '%'.$request->string('q').'%';
                $query->where(fn ($inner) => $inner->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            })
            ->when($request->filled('category_id'), fn ($query) => $query->where('category_id', $request->integer('category_id')))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate($request->integer('per_page', 50));

        return response()->json($products);
    }

    public function store(Request $request)
    {
        $product = Product::create($this->validated($request));

        return response()->json(['product' => $product->load('stock')], 201);
    }

    public function update(Request $request, Product $product)
    {
        $product->update($this->validated($request, $product));

        return response()->json(['product' => $product->load('stock')]);
    }

    /** Products are never deleted: they carry order history. Deactivate instead. */
    public function deactivate(Product $product)
    {
        $product->update(['is_active' => false]);

        return response()->json(['product' => $product]);
    }

    /**
     * Product photo: square crop, resized to 800px, saved as JPEG.
     * The file lives on the server; only the path goes in the database.
     */
    public function uploadImage(Request $request, Product $product)
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192'],
        ]);

        $source = @imagecreatefromstring(file_get_contents($request->file('image')->getRealPath()));

        if (! $source) {
            throw new \App\Exceptions\BusinessException('الصورة مش مقروءة. جرّب JPG أو PNG.');
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $side = min($width, $height);
        $crop = imagecrop($source, [
            'x' => (int) (($width - $side) / 2),
            'y' => (int) (($height - $side) / 2),
            'width' => $side,
            'height' => $side,
        ]) ?: $source;

        $square = imagescale($crop, 800, 800);

        $directory = storage_path('app/public/products');
        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        $filename = 'product-'.$product->id.'-'.now()->timestamp.'.jpg';
        imagejpeg($square, $directory.'/'.$filename, 82);

        // Remove the previous photo so old files don't pile up.
        if ($product->image_path && str_starts_with($product->image_path, '/storage/products/')) {
            @unlink($directory.'/'.basename($product->image_path));
        }

        $product->update(['image_path' => '/storage/products/'.$filename]);

        return response()->json(['product' => $product->fresh('stock')]);
    }

    public function categories()
    {
        return response()->json(['categories' => Category::query()->orderBy('sort_order')->get()]);
    }

    private function validated(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($product?->id)],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'sale_mode' => ['required', Rule::in(['weight', 'piece'])],
            'retail_price' => ['nullable', 'numeric', 'min:0'],
            'wholesale_price' => ['nullable', 'numeric', 'min:0'],
            'box_quantity' => ['nullable', 'numeric', 'gt:0'],
            'box_price' => ['nullable', 'numeric', 'min:0'],
            'carton_quantity' => ['nullable', 'numeric', 'gt:0'],
            'carton_price' => ['nullable', 'numeric', 'min:0'],
            'low_stock_threshold' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer'],
        ]);
    }
}

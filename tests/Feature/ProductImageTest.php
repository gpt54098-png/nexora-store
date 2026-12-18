<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_uploaded_photo_is_cropped_to_a_square_jpeg_and_saved(): void
    {
        $user = User::create(['name' => 'مالك', 'email' => 'owner@example.com', 'password' => bcrypt('password'), 'role' => 'owner']);
        $product = Product::create(['name' => 'صنف تجريبي', 'sale_mode' => 'piece', 'retail_price' => 10]);

        // A wide PNG: the upload must crop it to a square.
        $image = imagecreatetruecolor(1200, 600);
        imagefill($image, 0, 0, imagecolorallocate($image, 20, 184, 166));
        $path = tempnam(sys_get_temp_dir(), 'img').'.png';
        imagepng($image, $path);

        $response = $this->actingAs($user)->post("/api/products/{$product->id}/image", [
            'image' => new UploadedFile($path, 'photo.png', 'image/png', null, true),
        ]);

        $response->assertOk();
        $stored = $response->json('product.image_path');
        $this->assertStringStartsWith('/storage/products/', $stored);

        $file = storage_path('app/public/products/'.basename($stored));
        $this->assertFileExists($file);

        [$width, $height] = getimagesize($file);
        $this->assertSame(800, $width);
        $this->assertSame(800, $height);
        $this->assertSame('image/jpeg', mime_content_type($file));

        @unlink($file);
    }

    public function test_a_non_image_file_is_refused(): void
    {
        $user = User::create(['name' => 'مالك', 'email' => 'owner2@example.com', 'password' => bcrypt('password'), 'role' => 'owner']);
        $product = Product::create(['name' => 'صنف تجريبي', 'sale_mode' => 'piece']);

        $path = tempnam(sys_get_temp_dir(), 'bad').'.txt';
        file_put_contents($path, 'not an image');

        $this->actingAs($user)->post("/api/products/{$product->id}/image", [
            'image' => new UploadedFile($path, 'x.txt', 'text/plain', null, true),
        ])->assertStatus(422);
    }
}

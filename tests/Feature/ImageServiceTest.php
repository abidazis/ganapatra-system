<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\ImageService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\InteractsWithCatalogData;
use Tests\TestCase;

class ImageServiceTest extends TestCase
{
    use InteractsWithCatalogData;
    use RefreshDatabase;

    private ImageService $service;

    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public_uploads');
        $this->service = app(ImageService::class);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_uploaded_image_extension_comes_from_detected_mime_and_creates_medium_and_thumb(): void
    {
        $product = $this->makeProduct();
        $source = $this->createPng(1200, 600);

        $uploaded = new UploadedFile($source, 'shell.php', 'image/png', null, true);
        $path = $this->service->storeProductImage($uploaded, $product->id);

        $expectedExtension = $this->service->supportsWebp() ? 'webp' : 'png';
        $this->assertStringEndsWith('.'.$expectedExtension, $path);
        $this->assertStringNotContainsString('shell', $path);

        $thumbPath = ImageService::thumbPath($path);
        Storage::disk('public_uploads')->assertExists([$path, $thumbPath]);

        $mediumSize = getimagesize(Storage::disk('public_uploads')->path($path));
        $thumbSize = getimagesize(Storage::disk('public_uploads')->path($thumbPath));

        $this->assertSame(900, $mediumSize[0]);
        $this->assertSame(450, $mediumSize[1]);
        $this->assertSame(400, $thumbSize[0]);
        $this->assertSame(200, $thumbSize[1]);

        $this->service->deleteImageFiles($path);
        Storage::disk('public_uploads')->assertMissing([$path, $thumbPath]);
    }

    public function test_image_dimensions_over_5000_are_rejected(): void
    {
        $product = $this->makeProduct();
        $source = $this->createPng(5001, 10);
        $uploaded = new UploadedFile($source, 'lebar.png', 'image/png', null, true);

        try {
            $this->service->storeProductImage($uploaded, $product->id);
            $this->fail('Gambar dengan lebar > 5000 px seharusnya ditolak.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('5000', $exception->errors()['images'][0]);
        }

        Storage::disk('public_uploads')->assertDirectoryEmpty('products');
    }

    public function test_non_image_file_is_rejected(): void
    {
        $product = $this->makeProduct();
        $temp = tempnam(sys_get_temp_dir(), 'fake');
        file_put_contents($temp, '<?php echo "hack";');
        $this->tempFiles[] = $temp;

        $uploaded = new UploadedFile($temp, 'foto.jpg', 'image/jpeg', null, true);

        $this->expectException(ValidationException::class);

        $this->service->storeProductImage($uploaded, $product->id);
    }

    public function test_exif_orientation_is_fixed_and_metadata_stripped(): void
    {
        $product = $this->makeProduct();
        $source = $this->createJpegWithOrientation(200, 100, 6);

        $uploaded = new UploadedFile($source, 'miring.jpg', 'image/jpeg', null, true);
        $path = $this->service->storeProductImage($uploaded, $product->id);
        $storedPath = Storage::disk('public_uploads')->path($path);

        $size = getimagesize($storedPath);

        // Orientasi EXIF 6 (putar 90°) menukar lebar dan tinggi menjadi 100x200.
        $this->assertSame(100, $size[0]);
        $this->assertSame(200, $size[1]);

        $raw = file_get_contents($storedPath);
        $this->assertStringNotContainsString('Exif', $raw);
    }

    public function test_admin_can_upload_images_and_thumbnail_is_first_image(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $product = $this->makeProduct();

        $source = $this->createPng(800, 600);
        $uploaded = new UploadedFile($source, 'produk.png', 'image/png', null, true);

        $this->actingAs($owner)
            ->post(route('admin.catalog.products.images.store', $product), [
                'images' => [$uploaded],
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $product->refresh();
        $image = $product->images()->firstOrFail();

        $this->assertSame($image->path, $product->thumbnail_path);
        Storage::disk('public_uploads')->assertExists([$image->path, ImageService::thumbPath($image->path)]);
    }

    public function test_admin_upload_rejects_oversized_dimensions(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $product = $this->makeProduct();

        $source = $this->createPng(5001, 10);
        $uploaded = new UploadedFile($source, 'besar.png', 'image/png', null, true);

        $this->actingAs($owner)
            ->from(route('admin.catalog.products.edit', $product))
            ->post(route('admin.catalog.products.images.store', $product), [
                'images' => [$uploaded],
            ])
            ->assertSessionHasErrors('images');

        $this->assertDatabaseCount('product_images', 0);
    }

    private function createPng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, 20, 40, 80);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $color);

        $path = tempnam(sys_get_temp_dir(), 'png').'.png';
        imagepng($image, $path);
        imagedestroy($image);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function createJpegWithOrientation(int $width, int $height, int $orientation): string
    {
        $image = imagecreatetruecolor($width, $height);
        $color = imagecolorallocate($image, 200, 180, 40);
        imagefilledrectangle($image, 0, 0, $width - 1, $height - 1, $color);

        $path = tempnam(sys_get_temp_dir(), 'jpg').'.jpg';
        imagejpeg($image, $path, 90);
        imagedestroy($image);

        $jpeg = file_get_contents($path);
        $tiff = "II*\x00\x08\x00\x00\x00"
            ."\x01\x00"
            ."\x12\x01\x03\x00\x01\x00\x00\x00".pack('v', $orientation)."\x00\x00"
            ."\x00\x00\x00\x00";
        $segmentData = "Exif\x00\x00".$tiff;
        $segment = "\xFF\xE1".pack('n', strlen($segmentData) + 2).$segmentData;

        file_put_contents($path, substr($jpeg, 0, 2).$segment.substr($jpeg, 2));
        $this->tempFiles[] = $path;

        return $path;
    }
}

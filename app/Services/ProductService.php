<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ProductService
{
    public function __construct(private ImageService $images) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Product
    {
        $data['slug'] = $this->uniqueSlug((string) ($data['slug'] ?? $data['name']));

        return Product::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        if (array_key_exists('slug', $data)) {
            $data['slug'] = trim((string) $data['slug']) !== ''
                ? $this->uniqueSlug((string) $data['slug'], $product->id)
                : $this->uniqueSlug((string) ($data['name'] ?? $product->name), $product->id);
        }

        $product->update($data);

        return $product->refresh();
    }

    /**
     * Soft delete produk dan hapus permanen seluruh gambar beserta berkasnya.
     */
    public function delete(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            $images = $product->images()->get();

            foreach ($images as $image) {
                $this->images->deleteImageFiles($image->path);
                $image->delete();
            }

            $product->update(['thumbnail_path' => null]);
            $product->delete();
        });
    }

    /**
     * @param  list<UploadedFile>  $files
     */
    public function addImages(Product $product, array $files): void
    {
        $storedPaths = [];

        try {
            DB::transaction(function () use ($product, $files, &$storedPaths): void {
                $sort = (int) $product->images()->max('sort');

                foreach ($files as $file) {
                    $path = $this->images->storeProductImage($file, $product->id);
                    $storedPaths[] = $path;

                    $product->images()->create([
                        'path' => $path,
                        'sort' => ++$sort,
                    ]);
                }

                $this->syncThumbnail($product);
            });
        } catch (Throwable $exception) {
            foreach ($storedPaths as $path) {
                $this->images->deleteImageFiles($path);
            }

            throw $exception;
        }
    }

    public function deleteImage(Product $product, ProductImage $image): void
    {
        DB::transaction(function () use ($product, $image): void {
            $this->images->deleteImageFiles($image->path);
            $image->delete();
            $this->syncThumbnail($product);
        });
    }

    public function updateImageSort(Product $product, ProductImage $image, int $sort): void
    {
        DB::transaction(function () use ($product, $image, $sort): void {
            $image->update(['sort' => $sort]);
            $this->syncThumbnail($product);
        });
    }

    public function syncThumbnail(Product $product): void
    {
        $first = $product->images()->orderBy('sort')->orderBy('id')->first();

        $product->update(['thumbnail_path' => $first?->path]);
    }

    private function uniqueSlug(string $base, ?int $ignoreId = null): string
    {
        $baseSlug = Str::slug($base) ?: 'produk';
        $slug = $baseSlug;
        $counter = 2;

        while (
            Product::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists()
        ) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}

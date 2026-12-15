<?php

namespace App\Models;

use App\Services\ImageService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'category_id',
    'name',
    'slug',
    'description',
    'price_per_day',
    'deposit',
    'late_fee_per_day',
    'is_published',
    'thumbnail_path',
    'meta_title',
    'meta_description',
])]
class Product extends Model
{
    use SoftDeletes;

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function thumbnailUrl(): ?string
    {
        if (! $this->thumbnail_path) {
            return null;
        }

        return app(ImageService::class)->url($this->thumbnail_path);
    }

    public function thumbnailThumbUrl(): ?string
    {
        if (! $this->thumbnail_path) {
            return null;
        }

        return app(ImageService::class)->thumbUrl($this->thumbnail_path);
    }

    protected function casts(): array
    {
        return [
            'price_per_day' => 'integer',
            'deposit' => 'integer',
            'late_fee_per_day' => 'integer',
            'is_published' => 'boolean',
        ];
    }
}

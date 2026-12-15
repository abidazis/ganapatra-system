<?php

namespace App\Models;

use App\Services\ImageService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'path', 'sort'])]
class ProductImage extends Model
{
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function url(): string
    {
        return app(ImageService::class)->url($this->path);
    }

    public function thumbUrl(): string
    {
        return app(ImageService::class)->thumbUrl($this->path);
    }

    protected function casts(): array
    {
        return [
            'sort' => 'integer',
        ];
    }
}

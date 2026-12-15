<?php

namespace App\Http\Requests\Admin;

class UpdateProductRequest extends StoreProductRequest
{
    protected function productId(): ?int
    {
        return $this->route('product')?->id;
    }
}

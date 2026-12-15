<?php

namespace App\Http\Requests\Admin;

class UpdateVariantRequest extends StoreVariantRequest
{
    protected function variantId(): ?int
    {
        return $this->route('variant')?->id;
    }
}

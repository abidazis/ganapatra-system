<?php

namespace App\Http\Requests\Admin;

class UpdateCategoryRequest extends StoreCategoryRequest
{
    protected function categoryId(): ?int
    {
        return $this->route('category')?->id;
    }
}

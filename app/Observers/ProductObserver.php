<?php

namespace App\Observers;

use App\Models\Product;
use App\Services\FileService;

class ProductObserver
{
    public function __construct(private readonly FileService $files) {}

    public function deleting(Product $product): void
    {
        $this->files->deletePublic($product->image_path);
    }
}

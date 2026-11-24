<?php

namespace App\Observers;

use App\Models\Business;
use App\Services\FileService;

class BusinessObserver
{
    public function __construct(private readonly FileService $files) {}

    public function deleting(Business $business): void
    {
        $this->files->deletePublic($business->banner_path);
        $this->files->deletePrivate($business->document_path);

        foreach ($business->products as $product) {
            $this->files->deletePublic($product->image_path);
        }
    }
}

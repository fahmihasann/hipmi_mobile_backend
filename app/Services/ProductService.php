<?php

namespace App\Services;

use App\Models\Business;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class ProductService
{
    public function __construct(private readonly FileService $files) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(Business $business, array $data): Product
    {
        $image = $data['image'] ?? null;
        $attributes = Arr::except($data, ['image']);

        /** @var list<array{0: string, 1: string}> $stored */
        $stored = [];

        try {
            return DB::transaction(function () use ($business, $attributes, $image, &$stored): Product {
                $product = $business->products()->create($attributes);

                if ($image instanceof UploadedFile) {
                    $product->image_path = $this->files->storePublic($image, "products/{$business->id}");
                    $stored[] = ['public', $product->image_path];
                }

                if ($product->isDirty()) {
                    $product->save();
                }

                return $product;
            });
        } catch (Throwable $e) {
            $this->deleteFiles($stored);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Product $product, array $data): Product
    {
        $image = $data['image'] ?? null;
        $removeImage = (bool) ($data['remove_image'] ?? false);

        $attributes = Arr::except($data, ['image', 'remove_image']);

        /** @var list<array{0: string, 1: string}> $stored */
        $stored = [];

        /** @var list<array{0: string, 1: string}> $obsolete */
        $obsolete = [];

        try {
            DB::transaction(function () use ($product, $attributes, $image, $removeImage, &$stored, &$obsolete): void {
                $product->fill($attributes);

                if ($image instanceof UploadedFile) {
                    $path = $this->files->storePublic($image, "products/{$product->business_id}");
                    $stored[] = ['public', $path];

                    if ($product->image_path !== null) {
                        $obsolete[] = ['public', $product->image_path];
                    }

                    $product->image_path = $path;
                } elseif ($removeImage && $product->image_path !== null) {
                    $obsolete[] = ['public', $product->image_path];
                    $product->image_path = null;
                }

                if ($product->isDirty()) {
                    $product->save();
                }
            });
        } catch (Throwable $e) {
            $this->deleteFiles($stored);

            throw $e;
        }

        $this->deleteFiles($obsolete);

        return $product;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $files
     */
    private function deleteFiles(array $files): void
    {
        foreach ($files as [$disk, $path]) {
            if ($disk === 'public') {
                $this->files->deletePublic($path);
            } else {
                $this->files->deletePrivate($path);
            }
        }
    }
}

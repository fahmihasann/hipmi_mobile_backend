<?php

namespace App\Services;

use App\Models\Business;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

class BusinessService
{
    public function __construct(private readonly FileService $files) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $user, array $data): Business
    {
        $banner = $data['banner'] ?? null;
        $document = $data['document'] ?? null;
        $attributes = Arr::except($data, ['banner', 'document']);

        /** @var list<array{0: string, 1: string}> $stored */
        $stored = [];

        try {
            return DB::transaction(function () use ($user, $attributes, $banner, $document, &$stored): Business {
                $business = $user->businesses()->create($attributes);

                if ($banner instanceof UploadedFile) {
                    $business->banner_path = $this->files->storePublic($banner, "banners/{$business->id}");
                    $stored[] = ['public', $business->banner_path];
                }

                if ($document instanceof UploadedFile) {
                    $business->document_path = $this->files->storePrivate($document, "documents/{$business->id}");
                    $stored[] = ['local', $business->document_path];
                }

                if ($business->isDirty()) {
                    $business->save();
                }

                return $business;
            });
        } catch (Throwable $e) {
            $this->deleteFiles($stored);

            throw $e;
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, array $data): Business
    {
        $banner = $data['banner'] ?? null;
        $document = $data['document'] ?? null;
        $removeBanner = (bool) ($data['remove_banner'] ?? false);
        $removeDocument = (bool) ($data['remove_document'] ?? false);

        $attributes = Arr::except($data, [
            'banner',
            'document',
            'remove_banner',
            'remove_document',
        ]);

        /** @var list<array{0: string, 1: string}> $stored */
        $stored = [];

        /** @var list<array{0: string, 1: string}> $obsolete */
        $obsolete = [];

        try {
            DB::transaction(function () use ($business, $attributes, $banner, $document, $removeBanner, $removeDocument, &$stored, &$obsolete): void {
                $business->fill($attributes);

                if ($banner instanceof UploadedFile) {
                    $path = $this->files->storePublic($banner, "banners/{$business->id}");
                    $stored[] = ['public', $path];

                    if ($business->banner_path !== null) {
                        $obsolete[] = ['public', $business->banner_path];
                    }

                    $business->banner_path = $path;
                } elseif ($removeBanner && $business->banner_path !== null) {
                    $obsolete[] = ['public', $business->banner_path];
                    $business->banner_path = null;
                }

                if ($document instanceof UploadedFile) {
                    $path = $this->files->storePrivate($document, "documents/{$business->id}");
                    $stored[] = ['local', $path];

                    if ($business->document_path !== null) {
                        $obsolete[] = ['local', $business->document_path];
                    }

                    $business->document_path = $path;
                } elseif ($removeDocument && $business->document_path !== null) {
                    $obsolete[] = ['local', $business->document_path];
                    $business->document_path = null;
                }

                if ($business->isDirty()) {
                    $business->save();
                } else {
                    $business->touch();
                }
            });
        } catch (Throwable $e) {
            $this->deleteFiles($stored);

            throw $e;
        }

        $this->deleteFiles($obsolete);

        return $business;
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

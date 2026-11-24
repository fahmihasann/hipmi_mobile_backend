<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FileService
{
    public function storePublic(UploadedFile $file, string $directory): string
    {
        return $this->store($file, 'public', $directory);
    }

    public function storePrivate(UploadedFile $file, string $directory): string
    {
        return $this->store($file, 'local', $directory);
    }

    public function deletePublic(?string $path): void
    {
        $this->delete($path, 'public');
    }

    public function deletePrivate(?string $path): void
    {
        $this->delete($path, 'local');
    }

    public function publicUrl(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }

        return Storage::disk('public')->url($path);
    }

    private function store(UploadedFile $file, string $disk, string $directory): string
    {
        $name = Str::uuid()->toString().'.'.$file->extension();

        return $file->storeAs($directory, $name, $disk);
    }

    private function delete(?string $path, string $disk): void
    {
        if ($path === null || $path === '') {
            return;
        }

        Storage::disk($disk)->delete($path);
    }
}

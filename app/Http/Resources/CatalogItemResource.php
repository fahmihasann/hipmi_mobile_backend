<?php

namespace App\Http\Resources;

use App\Services\FileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'owner_name' => $this->whenLoaded('user', fn () => $this->user->name),
            'description' => $this->description,
            'region' => $this->whenLoaded('region', fn () => (new RegionResource($this->region))->resolve()),
            'banner_url' => app(FileService::class)->publicUrl($this->banner_path),
            'products_count' => $this->whenCounted('products'),
        ];
    }
}

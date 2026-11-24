<?php

namespace App\Http\Resources;

use App\Services\FileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CatalogDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'description' => $this->description,
            'banner_url' => app(FileService::class)->publicUrl($this->banner_path),
            'products' => $this->whenLoaded(
                'products',
                fn () => ProductResource::collection($this->products)->resolve(),
            ),
        ];
    }
}

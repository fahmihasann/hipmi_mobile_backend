<?php

namespace App\Http\Resources;

use App\Services\FileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessOwnerResource extends JsonResource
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
            'category' => $this->whenLoaded('category', fn () => (new CategoryResource($this->category))->resolve()),
            'region' => $this->whenLoaded('region', fn () => (new RegionResource($this->region))->resolve()),
            'banner_url' => app(FileService::class)->publicUrl($this->banner_path),
            'has_document' => $this->document_path !== null,
            'document_url' => $this->document_path === null
                ? null
                : url('/api/businesses/'.$this->id.'/document'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'products' => $this->whenLoaded(
                'products',
                fn () => ProductResource::collection($this->products)->resolve(),
            ),
        ];
    }
}

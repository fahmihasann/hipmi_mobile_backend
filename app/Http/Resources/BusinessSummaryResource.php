<?php

namespace App\Http\Resources;

use App\Services\FileService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'region' => $this->whenLoaded('region', fn () => (new RegionResource($this->region))->resolve()),
            'banner_url' => app(FileService::class)->publicUrl($this->banner_path),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

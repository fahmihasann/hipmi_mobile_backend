<?php

namespace App\Http\Resources;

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
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}

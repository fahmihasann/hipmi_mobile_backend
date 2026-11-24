<?php

namespace App\Http\Controllers;

use App\Http\Requests\Catalog\CatalogIndexRequest;
use App\Http\Resources\CatalogDetailResource;
use App\Http\Resources\CatalogItemResource;
use App\Models\Business;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class CatalogController extends Controller
{
    public function index(CatalogIndexRequest $request): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->query('per_page', 10)));
        $search = trim((string) $request->query('search', ''));

        $query = Business::query()
            ->with(['user:id,name', 'region:id,name'])
            ->withCount('products');

        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '\\%_').'%';

            $query->where(function ($query) use ($pattern): void {
                $query->where('name', 'like', $pattern)
                    ->orWhereHas('region', fn ($region) => $region->where('name', 'like', $pattern));
            });
        }

        $paginator = $query
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return ApiResponse::paginated($paginator, CatalogItemResource::class);
    }

    public function show(Business $business): JsonResponse
    {
        $business->load(['products' => fn ($query) => $query->latest()]);

        return ApiResponse::success((new CatalogDetailResource($business))->resolve());
    }
}

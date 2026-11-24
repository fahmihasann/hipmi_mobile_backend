<?php

namespace App\Http\Controllers;

use App\Http\Resources\CategoryResource;
use App\Http\Resources\RegionResource;
use App\Models\Category;
use App\Models\Region;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class ReferenceController extends Controller
{
    public function regions(): JsonResponse
    {
        $regions = Region::query()->orderBy('id')->get();

        return ApiResponse::success(RegionResource::collection($regions)->resolve());
    }

    public function categories(): JsonResponse
    {
        $categories = Category::query()->orderBy('id')->get();

        return ApiResponse::success(CategoryResource::collection($categories)->resolve());
    }
}

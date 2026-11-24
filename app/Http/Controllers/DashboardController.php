<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\Product;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(): JsonResponse
    {
        return ApiResponse::success([
            'members_count' => User::query()->whereNotNull('email_verified_at')->count(),
            'businesses_count' => Business::query()->count(),
            'products_count' => Product::query()->count(),
            'new_businesses_this_month' => Business::query()
                ->whereBetween('created_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->count(),
        ]);
    }
}

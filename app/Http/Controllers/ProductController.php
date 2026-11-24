<?php

namespace App\Http\Controllers;

use App\Http\Requests\Product\StoreProductRequest;
use App\Http\Requests\Product\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Business;
use App\Models\Product;
use App\Services\ProductService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class ProductController extends Controller
{
    public function __construct(private readonly ProductService $products) {}

    public function store(StoreProductRequest $request, Business $business): JsonResponse
    {
        Gate::authorize('createProduct', $business);

        $product = $this->products->create($business, $request->validated());

        return ApiResponse::success(
            (new ProductResource($product))->resolve(),
            'Produk berhasil ditambahkan.',
            201,
        );
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        Gate::authorize('update', $product);

        $product = $this->products->update($product, $request->validated());

        return ApiResponse::success(
            (new ProductResource($product))->resolve(),
            'Produk berhasil diperbarui.',
        );
    }

    public function destroy(Product $product): JsonResponse
    {
        Gate::authorize('delete', $product);

        $product->delete();

        return ApiResponse::success(null, 'Produk berhasil dihapus.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Requests\Business\StoreBusinessRequest;
use App\Http\Requests\Business\UpdateBusinessRequest;
use App\Http\Resources\BusinessOwnerResource;
use App\Http\Resources\BusinessSummaryResource;
use App\Models\Business;
use App\Services\BusinessService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BusinessController extends Controller
{
    public function __construct(private readonly BusinessService $businesses) {}

    public function index(Request $request): JsonResponse
    {
        $perPage = min(50, max(1, (int) $request->query('per_page', 10)));

        $paginator = $request->user()
            ->businesses()
            ->with('region:id,name')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return ApiResponse::paginated($paginator, BusinessSummaryResource::class);
    }

    public function store(StoreBusinessRequest $request): JsonResponse
    {
        $business = $this->businesses->create($request->user(), $request->validated());

        return ApiResponse::success(
            $this->ownerResource($business),
            'Usaha berhasil ditambahkan.',
            201,
        );
    }

    public function show(Business $business): JsonResponse
    {
        Gate::authorize('view', $business);

        return ApiResponse::success($this->ownerResource($business));
    }

    public function update(UpdateBusinessRequest $request, Business $business): JsonResponse
    {
        Gate::authorize('update', $business);

        $business = $this->businesses->update($business, $request->validated());

        return ApiResponse::success(
            $this->ownerResource($business),
            'Usaha berhasil diperbarui.',
        );
    }

    public function destroy(Business $business): JsonResponse
    {
        Gate::authorize('delete', $business);

        $business->delete();

        return ApiResponse::success(null, 'Usaha berhasil dihapus.');
    }

    public function document(Business $business): StreamedResponse
    {
        Gate::authorize('viewDocument', $business);

        $path = $business->document_path;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            throw new ApiException('Dokumen usaha tidak ditemukan.', 'FILE_NOT_FOUND', 404);
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $filename = "dokumen-usaha-{$business->id}.{$extension}";

        return Storage::disk('local')->response($path, $filename, [
            'Content-Disposition' => 'inline; filename="'.$filename.'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function ownerResource(Business $business): array
    {
        $business->load([
            'category:id,name',
            'region:id,name',
            'products' => fn ($query) => $query->latest(),
        ]);

        return (new BusinessOwnerResource($business))->resolve();
    }
}

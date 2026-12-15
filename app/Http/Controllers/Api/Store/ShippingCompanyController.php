<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\StoreShippingCompanyRequest;
use App\Http\Requests\Store\UpdateShippingCompanyRequest;
use App\Models\ShippingCompany;
use App\Services\Store\ShippingCompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShippingCompanyController extends Controller
{
    public function __construct(
        private readonly ShippingCompanyService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->service->paginate(
            filters: $request->only(['search', 'is_active']),
            perPage: $request->integer('per_page', 15),
        );

        return response()->json([
            'success' => true,
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function store(StoreShippingCompanyRequest $request): JsonResponse
    {
        $company = $this->service->create($request->validated());
        $company->load('receivableAccount:id,code,name');

        return response()->json([
            'success' => true,
            'message' => __('store.shipping_company_created'),
            'data' => $this->service->presentCompany($company),
        ], 201);
    }

    public function show(ShippingCompany $shippingCompany): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->service->summary($shippingCompany),
        ]);
    }

    public function update(UpdateShippingCompanyRequest $request, ShippingCompany $shippingCompany): JsonResponse
    {
        $updated = $this->service->update($shippingCompany, $request->validated());

        return response()->json([
            'success' => true,
            'message' => __('store.shipping_company_updated'),
            'data' => $this->service->presentCompany($updated),
        ]);
    }

    public function toggleActive(ShippingCompany $shippingCompany): JsonResponse
    {
        $updated = $this->service->toggleActive($shippingCompany);

        return response()->json([
            'success' => true,
            'message' => __('store.shipping_company_status_updated'),
            'data' => $this->service->presentCompany($updated),
        ]);
    }

    public function summary(ShippingCompany $shippingCompany): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => $this->service->summary($shippingCompany),
        ]);
    }
}

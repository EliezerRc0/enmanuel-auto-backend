<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Support\AccessScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CustomerController extends Controller
{
    /**
     * List the customers related to the business of the authenticated user.
     *
     * A customer is visible when the user owns a lead, an appointment or a sale
     * that references it.
     */
    public function index(Request $request, AccessScope $scope): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Customer::class);

        $query = $scope->customers(Customer::query(), $request->user())
            ->orderByDesc('created_at')
            ->orderBy('id');

        return CustomerResource::collection($query->paginate($this->perPage($request)));
    }

    public function show(Customer $customer): JsonResponse
    {
        Gate::authorize('view', $customer);

        return response()->json([
            'data' => (new CustomerResource($customer))->resolve(),
            'message' => 'Customer retrieved successfully.',
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): JsonResponse
    {
        $data = $request->validated();

        /*
         * consent_at records when the consent was granted, so it follows the
         * flag: granting it stamps the current time and revoking it clears the
         * stamp.
         */
        if (array_key_exists('marketing_consent', $data)) {
            $data['consent_at'] = $data['marketing_consent'] ? ($customer->consent_at ?? now()) : null;
        }

        $customer->update($data);

        return response()->json([
            'data' => (new CustomerResource($customer->fresh()))->resolve(),
            'message' => 'Customer updated successfully.',
        ]);
    }

    private function perPage(Request $request): int
    {
        return max(1, min((int) $request->query('per_page', 15), 100));
    }
}

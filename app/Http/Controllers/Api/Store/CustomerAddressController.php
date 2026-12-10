<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Store;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\StoreCustomerAddressRequest;
use App\Http\Requests\Store\UpdateCustomerAddressRequest;
use App\Models\Contact;
use App\Models\ContactAddress;
use App\Services\Store\CustomerAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CustomerAddressController extends Controller
{
    public function __construct(
        protected CustomerAddressService $addressService,
    ) {}

    /**
     * List all addresses for the authenticated customer contact.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();

        return response()->json([
            'success' => true,
            'data' => $this->addressService->listForCustomer($contact),
        ]);
    }

    /**
     * Create a new address for the authenticated customer contact.
     */
    public function store(StoreCustomerAddressRequest $request): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();
        $address = $this->addressService->addAddress($contact, $request->validated());

        return response()->json([
            'success' => true,
            'message' => __('contacts.address_saved_successfully'),
            'data' => $address,
        ], 201);
    }

    /**
     * Update an address belonging to the authenticated customer contact.
     */
    public function update(UpdateCustomerAddressRequest $request, ContactAddress $address): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();

        if ($address->contact_id !== $contact->id) {
            abort(404);
        }

        $updated = $this->addressService->updateAddress($address, $request->validated());

        return response()->json([
            'success' => true,
            'message' => __('contacts.address_updated_successfully'),
            'data' => $updated,
        ]);
    }

    /**
     * Set one of the authenticated customer's addresses as default.
     */
    public function setDefault(Request $request, ContactAddress $address): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();

        if ($address->contact_id !== $contact->id) {
            abort(404);
        }

        $updated = $this->addressService->setDefault($address);

        return response()->json([
            'success' => true,
            'message' => __('contacts.default_address_set'),
            'data' => $updated,
        ]);
    }

    /**
     * Soft-delete an address belonging to the authenticated customer contact.
     */
    public function destroy(Request $request, ContactAddress $address): JsonResponse
    {
        /** @var Contact $contact */
        $contact = $request->user();

        if ($address->contact_id !== $contact->id) {
            abort(404);
        }

        $this->addressService->deleteAddress($address);

        return response()->json([
            'success' => true,
            'message' => __('contacts.address_deleted_successfully'),
        ]);
    }
}

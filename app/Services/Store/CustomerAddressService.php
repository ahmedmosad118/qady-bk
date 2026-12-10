<?php

declare(strict_types=1);

namespace App\Services\Store;

use App\Models\Contact;
use App\Models\ContactAddress;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class CustomerAddressService
{
    /**
     * List all addresses for the authenticated customer contact with governorate shipping fees.
     */
    public function listForCustomer(Contact $contact): Collection
    {
        return $contact->addresses()
            ->with('governorate:id,name,name_en,shipping_fee')
            ->orderByDesc('is_default')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Add a new address for the customer contact.
     *
     * @param  array<string, mixed>  $data
     */
    public function addAddress(Contact $contact, array $data): ContactAddress
    {
        return DB::transaction(function () use ($contact, $data): ContactAddress {
            if (! $contact->addresses()->exists()) {
                $data['is_default'] = true;
            }

            $address = $contact->addresses()->create([
                'governorate_id' => $data['governorate_id'] ?? null,
                'label' => $data['label'] ?? null,
                'address' => trim((string) $data['address']),
                'city' => $data['city'] ?? null,
                'governorate' => $data['governorate'] ?? null,
                'postal_code' => $data['postal_code'] ?? null,
                'country' => $data['country'] ?? 'مصر',
                'is_default' => (bool) ($data['is_default'] ?? false),
            ]);

            return $address->load('governorate:id,name,name_en,shipping_fee');
        });
    }

    /**
     * Update an existing contact address.
     *
     * @param  array<string, mixed>  $data
     */
    public function updateAddress(ContactAddress $address, array $data): ContactAddress
    {
        return DB::transaction(function () use ($address, $data): ContactAddress {
            $address->update($data);

            return $address->fresh('governorate:id,name,name_en,shipping_fee');
        });
    }

    /**
     * Designate the given address as the contact's default address.
     */
    public function setDefault(ContactAddress $address): ContactAddress
    {
        return DB::transaction(function () use ($address): ContactAddress {
            $address->update(['is_default' => true]);

            return $address->fresh('governorate:id,name,name_en,shipping_fee');
        });
    }

    /**
     * Soft-delete a contact address.
     */
    public function deleteAddress(ContactAddress $address): bool
    {
        return DB::transaction(function () use ($address): bool {
            return (bool) $address->delete();
        });
    }
}

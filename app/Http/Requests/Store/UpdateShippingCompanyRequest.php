<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Models\ShippingCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateShippingCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var ShippingCompany|int|string|null $company */
        $company = $this->route('shippingCompany');
        $companyId = $company instanceof ShippingCompany ? $company->id : $company;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:40',
                Rule::unique('shipping_companies', 'code')->ignore($companyId),
            ],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:150'],
            'receivable_account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'default_commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

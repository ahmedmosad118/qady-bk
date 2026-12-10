<?php

declare(strict_types=1);

namespace App\Http\Requests\Governorate;

use App\Models\Governorate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreGovernorateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Governorate::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('governorates', 'name')->whereNull('deleted_at')],
            'name_en' => ['nullable', 'string', 'max:100'],
            'shipping_fee' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}

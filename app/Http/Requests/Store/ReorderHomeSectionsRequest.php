<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Models\StoreHomeSection;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ReorderHomeSectionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::any(['governorates.update', 'coupons.update']);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', Rule::exists(StoreHomeSection::class, 'id')],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Services\Store\StoreSectionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateStoreSectionsRequest extends FormRequest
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
            'sections' => ['required', 'array', 'min:1', 'max:30'],
            'sections.*.id' => ['required', 'string', 'max:64'],
            'sections.*.type' => ['required', 'string', Rule::in(StoreSectionService::ALLOWED_TYPES)],
            'sections.*.is_visible' => ['required', 'boolean'],
            'sections.*.data' => ['present', 'array'],
        ];
    }
}

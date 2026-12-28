<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Enums\Store\StorePageSlug;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateStorePagesRequest extends FormRequest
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
            'pricing_currency_note' => ['nullable', 'string', 'max:500'],

            'contact' => ['required', 'array'],
            'contact.email' => ['nullable', 'email', 'max:150'],
            'contact.phone' => ['nullable', 'string', 'max:50'],
            'contact.whatsapp' => ['nullable', 'string', 'max:50'],
            'contact.address' => ['nullable', 'string', 'max:500'],
            'contact.working_hours' => ['nullable', 'string', 'max:250'],
            'contact.map_url' => ['nullable', 'url', 'max:1000'],

            'pages' => ['required', 'array', 'min:1'],
            'pages.*.slug' => ['required', 'string', Rule::in(StorePageSlug::values())],
            'pages.*.title' => ['required', 'string', 'max:200'],
            'pages.*.subtitle' => ['nullable', 'string', 'max:400'],
            'pages.*.content' => ['nullable', 'string', 'max:30000'],
            'pages.*.is_published' => ['required', 'boolean'],
        ];
    }
}

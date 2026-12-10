<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCustomerProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof Contact;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email') && is_string($this->email)) {
            $this->merge(['email' => strtolower(trim($this->email))]);
        }

        if ($this->has('phone') && is_string($this->phone)) {
            $normalized = strtr(trim($this->phone), [
                '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
            ]);
            $this->merge(['phone' => preg_replace('/\s+/', '', $normalized) ?? $normalized]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Contact|null $contact */
        $contact = $this->user();
        $contactId = $contact?->id;

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:255', Rule::unique('contacts', 'email')->ignore($contactId)->whereNull('deleted_at')],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30', Rule::unique('contacts', 'phone')->ignore($contactId)->whereNull('deleted_at')],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
        ];
    }
}

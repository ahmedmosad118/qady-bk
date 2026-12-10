<?php

declare(strict_types=1);

namespace App\Http\Requests\Store;

use App\Models\Contact;
use Illuminate\Foundation\Http\FormRequest;

class CustomerChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() instanceof Contact;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed', 'different:current_password'],
        ];
    }
}

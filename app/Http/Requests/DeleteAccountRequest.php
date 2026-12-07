<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\Attributes\ErrorBag;
use Illuminate\Foundation\Http\FormRequest;

#[ErrorBag('userDeletion')]
class DeleteAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => [
                'required',
                'current_password',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($this->user()?->isAdmin()) {
                        $fail("La suppression du compte administrateur n'est pas autorisée.");
                    }
                },
            ],
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\TaskStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateTaskStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'blocked_reason' => [
                Rule::requiredIf($this->input('status') === TaskStatus::BLOCKED->value),
                'nullable',
                'string',
                'max:5000',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'status.required' => 'Le statut est obligatoire.',
            'status.enum' => 'Le statut sélectionné est invalide.',
            'blocked_reason.required' => 'Veuillez indiquer la raison du blocage lorsque la tâche est bloquée.',
            'blocked_reason.string' => 'La raison du blocage doit être un texte.',
            'blocked_reason.max' => 'La raison du blocage ne doit pas dépasser 5000 caractères.',
        ];
    }
}

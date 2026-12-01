<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class ChangePasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $user = $this->user();
        $requiresCurrentPassword = !($user instanceof User) || $user->has_local_password;

        return [
            'current_password' => $requiresCurrentPassword
                ? ['required', 'string']
                : ['sometimes', 'nullable', 'string'],
            'password' => [
                'required',
                'string',
                'max:128',
                Password::min(8)->letters()->numbers()->symbols(),
                'confirmed',
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

use function is_string;
use function parse_url;

use const PHP_URL_HOST;
use const PHP_URL_SCHEME;

use function preg_match;
use function trim;

class ModifyProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $mutations = [];

        if ($this->exists('name') && is_string($this->input('name'))) {
            $mutations['name'] = trim($this->input('name'));
        }

        if ($this->exists('avatar_url') && is_string($this->input('avatar_url'))) {
            $trimmedUrl = trim($this->input('avatar_url'));
            $mutations['avatar_url'] = $trimmedUrl === '' ? null : $trimmedUrl;
        }

        if ($mutations !== []) {
            $this->merge($mutations);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:120'],
            'avatar_url' => [
                'sometimes',
                'nullable',
                'string',
                'max:2048',
                'prohibits:avatar',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null) {
                        return;
                    }

                    if (!is_string($value) || preg_match('/[\x00-\x1F\x7F\s]/', $value) === 1) {
                        $fail('URL avatar mengandung karakter tidak valid.');

                        return;
                    }

                    $scheme = parse_url($value, PHP_URL_SCHEME);
                    $host = parse_url($value, PHP_URL_HOST);

                    if ($scheme !== 'https' || !is_string($host) || $host === '') {
                        $fail('URL avatar wajib menggunakan skema https:// yang valid.');
                    }
                },
            ],
            'avatar' => [
                'sometimes',
                'nullable',
                'file',
                'image',
                'mimes:jpeg,jpg,png,webp',
                'max:2048',
                'dimensions:max_width=2048,max_height=2048',
                'prohibits:avatar_url',
            ],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (
                    !$this->exists('name')
                    && !$this->exists('avatar_url')
                    && !$this->hasFile('avatar')
                ) {
                    $validator->errors()->add(
                        'profile',
                        'Minimal satu atribut profil (name, avatar_url, atau avatar) wajib disertakan.',
                    );
                }
            },
        ];
    }
}

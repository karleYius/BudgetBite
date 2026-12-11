<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProfileUpdateRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'bail',
                'required',
                'string',
                'max:255',
                Rule::when($this->input('email') !== $this->user()->email, [
                    'email',
                    'regex:/\.[a-z]{2,63}\z/i',
                    Rule::unique(User::class)->ignore($this->user()->id),
                ]),
            ],
        ];
    }

    public function messages(): array
    {
        return ['email.regex' => 'Enter a complete email address, including the full domain (for example, gmail.com).'];
    }
}

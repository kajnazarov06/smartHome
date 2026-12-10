<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'username' => ['required_without:email', 'nullable', 'string', 'min:3', 'max:64', 'alpha_dash', 'unique:users,username'],
            'email' => ['required_without:username', 'nullable', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            // The token from the owner's invitation link: required for everyone but the first account (the owner).
            'invitation' => ['sometimes', 'nullable', 'string', 'max:128'],
        ];
    }
}

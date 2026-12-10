<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class InvitationRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Optional note for the owner's list ("Mum's phone").
            'label' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}

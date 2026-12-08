<?php

namespace App\Http\Requests\Reactions;

use Illuminate\Foundation\Http\FormRequest;

class SetReactionRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'value' => ['required', 'integer', 'in:-1,0,1'],
        ];
    }
}

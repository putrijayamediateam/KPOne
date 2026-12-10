<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AskIrisConsultationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('encounters.view.own') && $this->user()->can('ai_chat.use.own');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expected_branch_id' => ['required', 'integer'],
            'note' => ['required', 'string', 'max:20000'],
            'key' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'],
        ];
    }
}

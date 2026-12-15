<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** PNL-MED-3: the medicines and quantities on screen, checked against the visit Panel's medicine list. Nothing is saved. */
class CheckPanelMedicinesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('treatment_plans.view.own') || $this->user()->can('dispensary.update.branch');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expected_branch_id' => ['sometimes', 'integer'],
            'lines' => ['present', 'array', 'max:60'],
            'lines.*.key' => ['required', 'string', 'max:80'],
            'lines.*.medicine' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'min:0', 'max:99999'],
        ];
    }
}

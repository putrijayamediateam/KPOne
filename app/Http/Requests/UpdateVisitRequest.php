<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('visit'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expected_branch_id' => ['required', 'integer'],
            'lock_version' => ['required', 'integer', 'min:1'],
            'queue_lock_version' => ['nullable', 'integer', 'min:1'],
            'visit_type' => ['required', 'in:consultation,otc'],
            'assigned_doctor_user_id' => ['nullable', 'integer', 'required_if:visit_type,consultation'],
            'visit_reason' => ['prohibited'],
            'visit_reason_public_ids' => ['sometimes', 'array', 'max:5'],
            'visit_reason_public_ids.*' => ['required', 'uuid', 'distinct'],
            'priority' => ['required', 'in:normal,urgent'],
            'coverage_type' => ['required', 'in:self_pay,panel'],
            'panel_id' => ['nullable', 'integer', 'required_if:coverage_type,panel'],
            'coverage_member_reference' => ['nullable', 'string', 'max:100'],
            'coverage_panel_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'panel_note_panel_id' => ['nullable', 'integer'],
            'panel_note_idempotency_key' => [Rule::requiredIf(fn (): bool => $this->exists('coverage_panel_note')), 'nullable', 'uuid'],
            'visit_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            // Rebuild page 3: a change saved from the visit pop-up returns to the board instead of the visit page.
            'from' => ['sometimes', 'nullable', 'in:board,queue'],
            'board_tab' => ['sometimes', 'nullable', 'string', 'alpha_dash', 'max:30'],
            'organisation_id' => ['prohibited'],
            'branch_id' => ['prohibited'],
            'patient_id' => ['prohibited'],
            'patient_number' => ['prohibited'],
            'visit_number' => ['prohibited'],
            'idempotency_key' => ['prohibited'],
            'status' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'assigned_doctor_user_id.required_if' => 'Please select a doctor for this consultation.',
            'visit_reason_public_ids.max' => 'A Visit can have up to 5 reasons.',
            'panel_id.required_if' => 'Please select a Panel for this Visit.',
            'coverage_panel_note.max' => 'The Panel note must be 500 characters or fewer.',
            'coverage_member_reference.max' => 'The Panel member reference must be 100 characters or fewer.',
            'lock_version.required' => 'This Visit needs to be reloaded before it can be changed.',
        ];
    }
}

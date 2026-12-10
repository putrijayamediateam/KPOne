<?php

namespace App\Http\Requests;

use App\Domain\Access\BranchAccessService;
use App\Domain\Patient\Services\PatientGuardianService;
use App\Domain\Visit\Assignment\DoctorAssignmentService;
use App\Domain\Visit\Models\Visit;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreVisitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Visit::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'expected_branch_id' => ['required', 'integer'],
            'patient_number' => [
                'nullable', 'string', 'max:20', 'required_without:quick_patient',
                Rule::prohibitedIf(fn (): bool => $this->filled('quick_patient')),
            ],
            'quick_patient' => [
                'nullable', 'array', 'required_without:patient_number',
                Rule::prohibitedIf(fn (): bool => $this->filled('patient_number')),
            ],
            'quick_patient.full_name' => ['required_with:quick_patient', 'string', 'max:255'],
            'quick_patient.date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'quick_patient.email' => ['nullable', 'email', 'max:255'],
            'quick_patient.address_line_1' => ['nullable', 'string', 'max:255'],
            'quick_patient.address_line_2' => ['nullable', 'string', 'max:255'],
            'quick_patient.city' => ['nullable', 'string', 'max:100'],
            'quick_patient.state' => ['nullable', 'string', 'max:100'],
            'quick_patient.postcode' => ['nullable', 'string', 'max:20'],
            'quick_patient.country_code' => ['nullable', 'string', 'size:2'],
            'quick_patient.nationality_code' => ['nullable', 'string', 'size:2'],
            'quick_patient.sex' => ['required_with:quick_patient', 'in:female,male,indeterminate,unknown'],
            'quick_patient.mobile_phone' => [Rule::requiredIf(fn (): bool => $this->filled('quick_patient') && ! app(PatientGuardianService::class)->minor($this->input('quick_patient.date_of_birth'), $this->user())), 'nullable', 'string', 'max:64'],
            'quick_patient.phone_country' => ['sometimes', 'string', 'size:2'],
            'quick_patient.identifiers' => ['required_with:quick_patient', 'nullable', 'array', 'size:1'],
            'quick_patient.identifiers.*.identifier_type' => ['required', 'in:nric,passport'],
            'quick_patient.identifiers.*.issuing_country_code' => ['nullable', 'string', 'size:2'],
            'quick_patient.identifiers.*.value' => ['required', 'string', 'max:100'],
            'quick_patient.duplicate_override' => ['nullable', 'boolean'],
            'visit_type' => ['required', 'in:consultation,otc'],
            // AUTO-1: with automatic assignment available at the branch a blank doctor means "Auto".
            'assigned_doctor_user_id' => ['nullable', 'integer', Rule::requiredIf(fn (): bool => $this->input('visit_type') === 'consultation' && ! $this->autoAssignAvailable() && ! $this->isReplay())],
            'doctor_override_reason' => ['nullable', 'string', Rule::in(DoctorAssignmentService::OVERRIDE_REASONS)],
            'visit_reason' => ['prohibited'],
            'visit_reason_public_ids' => ['nullable', 'array', 'max:5', 'required_if:visit_type,consultation'],
            'visit_reason_public_ids.*' => ['required', 'uuid', 'distinct'],
            'priority' => ['required', 'in:normal,urgent'],
            'coverage_type' => ['required', 'in:self_pay,panel'],
            'panel_id' => ['nullable', 'integer', 'required_if:coverage_type,panel'],
            'coverage_member_reference' => ['nullable', 'string', 'max:100'],
            'coverage_panel_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'panel_note_panel_id' => ['nullable', 'integer'],
            'confirm_repeat' => ['nullable', 'boolean'],
            // Owner, 4 Dec 2026: register and mark not ready to call in one step (consultation only).
            'not_ready' => ['sometimes', 'boolean'],
            'quick_patient.adult_confirmed' => ['sometimes', 'boolean'],
            'quick_patient.adult_confirmation_key' => ['sometimes', 'uuid'],
            'quick_patient.expected_branch_id' => ['sometimes', 'integer'],
            'quick_patient.guardian' => ['sometimes', 'nullable', 'array'],
            'organisation_id' => ['prohibited'],
            'branch_id' => ['prohibited'],
            'visit_number' => ['prohibited'],
            'status' => ['prohibited'],
            'registered_at' => ['prohibited'],
            'registered_by_user_id' => ['prohibited'],
            'updated_by_user_id' => ['prohibited'],
            'cancelled_at' => ['prohibited'],
            'cancelled_by_user_id' => ['prohibited'],
            'lock_version' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'This Registration form has expired. Please start a new Registration.',
            'idempotency_key.uuid' => 'This Registration form has expired. Please start a new Registration.',
            'patient_number.required_without' => 'Please select a Patient or use Quick create.',
            'patient_number.prohibited' => 'Choose either an existing Patient or Quick create, not both.',
            'quick_patient.required_without' => 'Please select a Patient or use Quick create.',
            'quick_patient.prohibited' => 'Choose either an existing Patient or Quick create, not both.',
            'quick_patient.full_name.required_with' => 'Please enter the Patient name.',
            'quick_patient.sex.required_with' => 'Please select the Patient Gender, or choose Unknown.',
            'quick_patient.mobile_phone.required_with' => 'Phone number is required.',
            'quick_patient.mobile_phone.string' => 'Enter a valid phone number for the selected country.',
            'quick_patient.mobile_phone.max' => 'Enter a valid phone number for the selected country.',
            'quick_patient.identifiers.required_with' => 'Choose IC number or Passport.',
            'quick_patient.identifiers.0.value.required' => $this->input('quick_patient.identifiers.0.identifier_type') === 'passport' ? 'Passport number is incomplete.' : 'IC number must have 12 digits.',
            'assigned_doctor_user_id.required_if' => 'Please select a doctor for this consultation.',
            'assigned_doctor_user_id.required' => 'Please select a doctor for this consultation.',
            'visit_reason_public_ids.required_if' => 'Select at least one Visit Reason.',
            'visit_reason_public_ids.max' => 'A Visit can have up to 5 reasons.',
            'panel_id.required_if' => 'Please select a Panel for this Visit.',
            'coverage_panel_note.max' => 'The Panel note must be 500 characters or fewer.',
            'coverage_member_reference.max' => 'The Panel member reference must be 100 characters or fewer.',
        ];
    }

    /** AUTO-1: automatic doctor assignment is switched on for the active branch and its roster is published today. */
    private function autoAssignAvailable(): bool
    {
        $user = $this->user();
        $branch = $user ? app(BranchAccessService::class)->activeBranch($user) : null;

        return $branch !== null && app(DoctorAssignmentService::class)->isAvailable($branch, CarbonImmutable::now());
    }

    /** AUTO-1: a retry of a registration that was already saved keeps its doctor, so a blank doctor is not an error. */
    private function isReplay(): bool
    {
        $user = $this->user();

        return $user !== null && is_string($this->input('idempotency_key')) && Visit::query()->where('organisation_id', $user->organisation_id)
            ->where('idempotency_key', $this->input('idempotency_key'))->exists();
    }
}

<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RedirectsValidationFailuresToDispensaryCase;
use Illuminate\Foundation\Http\FormRequest;

/** Clinic operation (owner, 20 Dec 2026): who pays one medicine line on a Panel visit. */
class SetDispensaryItemPayerRequest extends FormRequest
{
    use RedirectsValidationFailuresToDispensaryCase;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'expected_branch_id' => ['required', 'integer', 'min:1'],
            'case_lock_version' => ['required', 'integer', 'min:1'],
            'item_lock_version' => ['required', 'integer', 'min:1'],
            'payer' => ['required', 'string', 'in:panel,patient'],
            'reason' => ['nullable', 'string', 'max:300'],
        ];
    }
}

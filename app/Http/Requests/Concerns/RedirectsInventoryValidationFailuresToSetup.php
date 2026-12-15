<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\ValidationException;

/**
 * NAV-01, Menu 8 (owner, 15 Dec 2026): the same explicit redirect as RedirectsInventoryValidationFailuresToIndex, for
 * the requests submitted only from the setup steps, which now live on the Setup page (/inventory/setup).
 */
trait RedirectsInventoryValidationFailuresToSetup
{
    /**
     * @throws ValidationException
     */
    protected function failedValidation(Validator $validator): never
    {
        throw (new ValidationException($validator))->redirectTo(route('inventory.setup'));
    }
}

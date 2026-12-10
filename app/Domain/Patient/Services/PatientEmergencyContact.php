<?php

namespace App\Domain\Patient\Services;

use App\Domain\Patient\Models\Patient;
use Illuminate\Validation\ValidationException;

/**
 * Page review (owner, 4 Dec 2026): the patient's emergency contact is a name, a relation and a phone, all three or none.
 * The Create patient screen requires it; once a patient has one it can be changed but not removed. Callers that send
 * none of the fields (trial data, older paths) leave it as it is.
 */
final class PatientEmergencyContact
{
    public const RELATIONSHIPS = ['spouse', 'parent', 'child', 'sibling', 'other_family_member', 'friend', 'other'];

    public const FIELDS = ['emergency_contact_name', 'emergency_contact_relationship', 'emergency_contact_phone'];

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{emergency_contact_name: ?string, emergency_contact_relationship: ?string, emergency_contact_phone: ?string}|null null when the input has no emergency contact field
     */
    public function normalize(array $attributes, bool $required, ?Patient $current = null): ?array
    {
        if (array_intersect_key($attributes, array_flip(self::FIELDS)) === []) {
            if ($required && ! $current) {
                throw ValidationException::withMessages(['emergency_contact_name' => 'Enter the emergency contact name.']);
            }

            return null;
        }

        $text = fn (string $key): string => is_string($attributes[$key] ?? null) ? trim($attributes[$key]) : '';
        $name = $text('emergency_contact_name');
        $relationship = $text('emergency_contact_relationship');
        $phone = $text('emergency_contact_phone');
        $required = $required || $current?->emergency_contact_name !== null;

        if ($name === '' && $relationship === '' && $phone === '' && ! $required) {
            return ['emergency_contact_name' => null, 'emergency_contact_relationship' => null, 'emergency_contact_phone' => null];
        }

        $errors = [];
        if ($name === '') {
            $errors['emergency_contact_name'] = 'Enter the emergency contact name.';
        } elseif (mb_strlen($name) > 255 || preg_match('/\p{C}/u', $name) === 1) {
            $errors['emergency_contact_name'] = 'Enter a valid emergency contact name.';
        }
        if (! in_array($relationship, self::RELATIONSHIPS, true)) {
            $errors['emergency_contact_relationship'] = 'Choose how the emergency contact is related to the patient.';
        }
        $normalized = null;
        try {
            $normalized = (new PatientPhoneNormalizer)->normalize($phone === '' ? null : $phone, $attributes['emergency_contact_phone_country'] ?? 'MY', required: true);
        } catch (ValidationException) {
            $errors['emergency_contact_phone'] = $phone === ''
                ? 'Enter the emergency contact phone number.'
                : 'Enter a valid emergency contact phone number for the selected country.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['emergency_contact_name' => $name, 'emergency_contact_relationship' => $relationship, 'emergency_contact_phone' => $normalized];
    }
}

// EC-1 (owner, 14 Dec 2026): Registration settings decide whether Create patient requires the emergency contact.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');

test('Registration settings: an Emergency contact switch saved with the other requirements', () => {
    const page = read('resources/js/pages/RegistrationSettings/Index.vue');
    assert.match(
        page,
        /key: 'require_emergency_contact' as const,\s*label: 'Emergency contact',/,
    );
    assert.match(
        page,
        /require_emergency_contact: props\.requirements\.requireEmergencyContact,/,
    );
    assert.match(
        page,
        /form\.require_emergency_contact !==\s+props\.requirements\.requireEmergencyContact/,
    );
    assert.match(
        read('resources/js/types/registration-settings.ts'),
        /requireEmergencyContact: boolean;/,
    );
});

test('Create patient: the contact is required only while the setting says so, and a started one must be whole', () => {
    const create = read('resources/js/pages/Patient/Create.vue');
    assert.match(
        create,
        /const checkEmergency = emergencyRequired\.value \|\| emergencyStarted\.value;/,
    );
    assert.match(
        create,
        /emergencyRequired\.value\s*\? 'emergency contact needed'\s*: ''/,
    );
    const fields = read(
        'resources/js/components/patient/PatientFormFields.vue',
    );
    assert.match(
        fields,
        /props\.newPatient &&\s+props\.requirements\?\.requireEmergencyContact !== false\)/,
    );
    assert.match(fields, /v-if="!emergencyRequired"[\s\S]{0,200}>Optional</);
});

import type { GuardianInput } from '@/lib/guardian-contact';
export type PatientIdentifier = {
    id: number;
    type: 'nric' | 'passport';
    issuingCountryCode: string;
    displayValue: string;
    retiredAt: string | null;
    isCurrent: boolean;
};

export type PatientDetail = {
    guardian?: Omit<GuardianInput, 'retry_key'> | null;
    canWhatsapp: boolean;
    patientNumber: string;
    identity: {
        fullName: string;
        dateOfBirth: string | null;
        sex: 'female' | 'male' | 'indeterminate' | 'unknown';
        nationalityCode: string | null;
    };
    contact: { mobilePhone: string | null; email: string | null };
    emergencyContact: {
        name: string;
        relationship: string;
        phone: string;
    } | null;
    address: {
        line1: string | null;
        line2: string | null;
        postcode: string | null;
        city: string | null;
        state: string | null;
        countryCode: string | null;
    };
    identifiers: PatientIdentifier[];
    administrative: {
        lockVersion: number;
        createdAt: string;
        updatedAt: string;
    };
    can: { update: boolean; manageIdentifiers: boolean };
};

export type PatientFormValues = {
    adult_confirmed?: boolean;
    adult_confirmation_key?: string;
    guardian?: GuardianInput | null;
    expected_branch_id?: number;
    phone_country?: string;
    full_name: string;
    date_of_birth: string;
    sex: 'female' | 'male' | 'indeterminate' | 'unknown';
    nationality_code: string;
    mobile_phone: string;
    email: string;
    address_line_1: string;
    address_line_2: string;
    postcode: string;
    city: string;
    state: string;
    country_code: string;
    emergency_contact_name: string;
    emergency_contact_relationship: string;
    emergency_contact_phone: string;
    emergency_contact_phone_country?: string;
};

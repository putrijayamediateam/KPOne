<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InputError from '@/components/InputError.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { SettingsGroup, SettingsRow } from '@/components/ui/settings-list';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import { Textarea } from '@/components/ui/textarea';
import type { PrintLetterhead } from '@/types/letterhead';

// CAT-13: the same details shape the prints use, including the optional second phone.
type Details = PrintLetterhead['details'];
type OrganisationDetails = {
    legal_name: string;
    registration_type: string | null;
    registration_number: string | null;
};
type Letterhead = {
    branchId: number;
    branchName: string;
    organisation: OrganisationDetails;
    details: Details;
    logo: { url: string; mime: string; width: number; height: number } | null;
    organisationVersion: number;
    branchVersion: number;
    configured: boolean;
    footerText: string | null;
    footerVersion: number;
};
// CAT-4: read-only readiness of every active branch for invoices, receipts and the doctor's letters.
type Readiness = {
    branchId: number;
    name: string;
    isActive: boolean;
    status: 'ready' | 'needs_footer' | 'letters_blocked';
    missing: string[];
    blockedLetters: string[];
    logoState: 'none' | 'ok' | 'retired' | 'unavailable';
    detailsComplete: boolean;
    hasFooter: boolean;
};
const props = withDefaults(
    defineProps<{
        letterhead: Letterhead;
        canEdit: boolean;
        readiness?: Readiness[];
    }>(),
    { readiness: () => [] },
);
const readinessLabel = (row: Readiness) =>
    row.status === 'letters_blocked'
        ? `Letters blocked: ${row.blockedLetters.join(', ')}`
        : row.status === 'needs_footer'
          ? 'Needs footer'
          : 'Ready';
const readinessTone = (row: Readiness): 'danger' | 'warning' | 'success' =>
    row.status === 'letters_blocked'
        ? 'danger'
        : row.status === 'needs_footer'
          ? 'warning'
          : 'success';
const logoBroken = (row: Readiness) =>
    row.logoState === 'retired' || row.logoState === 'unavailable';
// A viewer without edit rights can fix only the footer; the rest needs an editor.
const canFix = (row: Readiness) =>
    props.canEdit || (row.detailsComplete && !logoBroken(row));
const shownMissing = (row: Readiness) => row.missing.slice(0, 2);
const hiddenMissing = (row: Readiness) => row.missing.slice(2);
// Where the fix lives in the form (active branch only).
const fixTarget = (row: Readiness) =>
    row.detailsComplete && !logoBroken(row)
        ? '#print-footer-heading'
        : logoBroken(row)
          ? '#logo'
          : '#clinic-details-heading';
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Business details', href: '/business-details' }],
    },
});
const values = () => ({
    ...props.letterhead.details,
    ...props.letterhead.organisation,
    address_line_2: props.letterhead.details.address_line_2 ?? '',
    phone: props.letterhead.details.phone ?? '',
    phone_secondary: props.letterhead.details.phone_secondary ?? '',
    label_address: props.letterhead.details.label_address ?? '',
    email: props.letterhead.details.email ?? '',
    registration_type: props.letterhead.organisation.registration_type ?? 'BRN',
    registration_number:
        props.letterhead.organisation.registration_number ?? '',
    expected_branch_id: props.letterhead.branchId,
    organisation_lock_version: props.letterhead.organisationVersion,
    branch_lock_version: props.letterhead.branchVersion,
    idempotency_key: crypto.randomUUID(),
    remove_logo: false,
    logo: null as File | null,
});
const form = useForm(values());
const footerValues = () => ({
    footer_text: props.letterhead.footerText ?? '',
    expected_branch_id: props.letterhead.branchId,
    lock_version: props.letterhead.footerVersion,
    idempotency_key: crypto.randomUUID(),
});
const footerForm = useForm(footerValues());
const adoptFooter = () => {
    footerForm.defaults(footerValues());
    footerForm.reset();
    footerForm.clearErrors();
};
const saveFooter = () => {
    if (blocked.value || footerForm.processing) {
        return;
    }

    footerForm.post('/business-details/footer', {
        preserveScroll: true,
        onSuccess: async () => {
            await nextTick();
            adoptFooter();
        },
    });
};
const blocked = ref(false);
// Page review (owner pick C, 9 Dec 2026): one section at a time. Every field stays in the page, so the single Save
// still sends everything; the print footer keeps its own form and Save.
type Section = 'clinic' | 'address' | 'logo' | 'labels' | 'footer';
const section = ref<Section>('clinic');
const fileInput = ref<{ clear: () => void } | null>(null);
const preview = ref('');
const clearPreview = () => {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    preview.value = '';
    previewFailed.value = false;

    fileInput.value?.clear();
};
const adopt = () => {
    clearPreview();
    form.defaults(values());
    form.reset();
    form.clearErrors();
    blocked.value = false;
};
const chooseLogo = (event: Event) => {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;

    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    previewFailed.value = false;
    // A new choice replaces the refused one, so its old error no longer applies.
    form.clearErrors('logo');
    preview.value = file ? URL.createObjectURL(file) : '';
    form.logo = file;
    form.remove_logo = false;
};
const removeLogo = () => {
    clearPreview();
    form.logo = null;
    form.remove_logo = true;
};
// CAT-10 (Daniel): the line under the logo button says what will happen on Save.
const logoStatus = computed(() =>
    form.logo
        ? `${form.logo.name} · not saved yet`
        : form.remove_logo
          ? 'Logo will be removed when you save.'
          : props.letterhead.logo
            ? 'Current logo saved.'
            : 'No file chosen',
);
// CAT-10 (Daniel): never preview a file that failed the check. If the chosen file does not load as an image, or
// the server refused it, the box falls back to the saved logo (or "No logo").
const previewFailed = ref(false);
const logoUrl = computed(
    () =>
        (previewFailed.value || form.errors.logo ? '' : preview.value) ||
        (form.remove_logo ? '' : (props.letterhead.logo?.url ?? '')),
);
const previewError = () => {
    if (preview.value) {
        previewFailed.value = true;
    }
};
const save = () => {
    if (!props.canEdit || blocked.value || form.processing) {
        return;
    }

    form.post('/business-details', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: async () => {
            await nextTick();
            adopt();
        },
    });
};
const stop = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        footerForm.footer_text = '';
        footerForm.idempotency_key = crypto.randomUUID();
        clearPreview();

        for (const field of [
            'clinic_name',
            'address_line_1',
            'address_line_2',
            'postcode',
            'city',
            'state',
            'country',
            'phone',
            'phone_secondary',
            'email',
            'legal_name',
            'registration_number',
            'label_address',
        ] as const) {
            form[field] = '';
        }

        form.logo = null;
        form.idempotency_key = crypto.randomUUID();
    }
});
watch(() => props.letterhead.branchId, adopt);
watch(() => props.letterhead.branchId, adoptFooter);
onUnmounted(() => {
    stop();
    clearPreview();
});
const registrationTypes = [
    { value: 'BRN', label: 'Company Registration Number (BRN)' },
];
const addressFields = [
    {
        key: 'address_line_1',
        label: 'Address line 1',
        max: 255,
        required: true,
    },
    {
        key: 'address_line_2',
        label: 'Address line 2',
        max: 255,
        required: false,
    },
    { key: 'postcode', label: 'Postcode', max: 20, required: true },
    { key: 'city', label: 'City', max: 100, required: true },
    { key: 'state', label: 'State', max: 100, required: true },
    { key: 'country', label: 'Country', max: 100, required: true },
] as const;
const generalError = computed(
    () =>
        (form.errors as Record<string, string>).version ||
        (form.errors as Record<string, string>).expected_branch_id ||
        form.errors.idempotency_key,
);
const organisationKeys = [
    'legal_name',
    'registration_type',
    'registration_number',
];
// A validation error in a hidden section would go unseen, so show the section that holds it.
const sectionOf = (key: string): Section =>
    organisationKeys.includes(key)
        ? 'clinic'
        : key === 'logo' || key === 'remove_logo'
          ? 'logo'
          : key === 'label_address'
            ? 'labels'
            : 'address';
const sectionHasError = (name: Section) =>
    name === 'footer'
        ? !!footerForm.errors.footer_text
        : Object.keys(form.errors).some((key) => sectionOf(key) === name);
watch(
    () => form.errors,
    (errors) => {
        const keys = Object.keys(errors);

        if (keys.length > 0) {
            section.value = sectionOf(keys[0]);
        }
    },
);
watch(
    () => footerForm.errors.footer_text,
    (error) => {
        if (error) {
            section.value = 'footer';
        }
    },
);
const sectionTabs = computed(() =>
    (
        [
            ['clinic', 'Clinic-wide'],
            ['address', 'Branch address'],
            ['logo', 'Logo'],
            ['labels', 'Drug labels'],
            ['footer', 'Print footer'],
        ] as const
    ).map(([value, label]) => ({
        value,
        label,
        badge: sectionHasError(value)
            ? { text: '!', srLabel: 'Has an error' }
            : undefined,
    })),
);
const sectionNote = computed(() =>
    section.value === 'clinic'
        ? 'Applies to all branches.'
        : section.value === 'logo'
          ? 'A new or removed logo is kept when you press Save details.'
          : `Applies to ${props.letterhead.branchName} only. Switch branch in the header to change another branch.`,
);
// The printing lines show what the fields already decide; they are status lines, not switches.
const footerOn = computed(() => footerForm.footer_text.trim() !== '');
const printStatus = computed(() => [
    { k: 'Footer on invoices and receipts', on: footerOn.value },
    { k: 'Second phone on letters', on: form.phone_secondary.trim() !== '' },
]);
const readyCount = computed(
    () => props.readiness.filter((row) => row.status === 'ready').length,
);
const previewAddress = computed(() =>
    [
        form.address_line_1,
        form.address_line_2,
        [form.postcode, form.city].filter(Boolean).join(' '),
        form.state,
    ]
        .map((line) => line.trim())
        .filter(Boolean)
        .join(', '),
);
const previewPhone = computed(() =>
    [form.phone, form.phone_secondary]
        .map((line) => line.trim())
        .filter(Boolean)
        .join(' / '),
);
// Demo look: borderless, right-aligned values inside a settings row.
const rowInput =
    'h-11 border-0 bg-transparent px-0 text-right text-muted-foreground shadow-none hover:border-0 focus-visible:ring-0 max-sm:text-left';
// "Fix" in the readiness list opens the section that holds the field, then moves there.
const fixSection = (row: Readiness): Section => {
    const target = fixTarget(row);

    return target === '#print-footer-heading'
        ? 'footer'
        : target === '#logo'
          ? 'logo'
          : 'address';
};
const openFix = async (row: Readiness) => {
    section.value = fixSection(row);
    await nextTick();
    const target = document.querySelector<HTMLElement>(fixTarget(row));
    target?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    target?.focus({ preventScroll: true });
};
// Owner, 9 Dec 2026: a row with a fix opens it from anywhere in the row. The fix is a section of this page, not
// another page, so this opens the section instead of using useRowLink's openRow (which visits an address).
const rowFixable = (row: Readiness) =>
    row.isActive && canFix(row) && (row.missing.length > 0 || !row.hasFooter);
const openRowFix = (event: MouseEvent, row: Readiness) => {
    const target = event.target as HTMLElement | null;

    if (
        !rowFixable(row) ||
        target?.closest('a, button, summary') ||
        window.getSelection?.()?.toString()
    ) {
        return;
    }

    void openFix(row);
};
const reload = () =>
    router.get('/business-details', {}, { preserveState: false });
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
</script>

<template>
    <Head title="Business details" />
    <PageFrame width="default">
        <PageHeader
            title="Business details"
            :description="`Clinic name, address, contact and logo used on invoices, receipts and letters · ${letterhead.branchName}`"
        >
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <template #actions>
                <StatusBadge
                    v-if="!canEdit"
                    status="view_only"
                    label="View only"
                    tone="neutral"
                />
            </template>
        </PageHeader>
        <ClinicSettingsTabs current="business" />
        <p
            v-if="generalError || blocked"
            role="alert"
            class="rounded-lg border border-destructive/30 bg-destructive/5 p-3 text-sm text-destructive"
        >
            {{
                blocked
                    ? 'The branch changed. Reload before continuing.'
                    : generalError
            }}
            <Button
                type="button"
                variant="outline"
                class="ml-2 h-8 text-xs"
                @click="reload"
                >Reload</Button
            >
            <span class="ml-2 text-xs">Reload discards unsaved changes.</span>
        </p>
        <div
            class="grid min-w-0 items-start gap-4 xl:grid-cols-[minmax(0,1fr)_320px] xl:grid-rows-[auto_1fr]"
        >
            <div class="min-w-0 space-y-4 xl:row-span-2">
                <section
                    class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    aria-labelledby="organisation-details-heading"
                    data-test="business-top-card"
                >
                    <div class="flex flex-wrap items-center gap-4">
                        <span
                            aria-hidden="true"
                            class="flex size-14 flex-none items-center justify-center overflow-hidden rounded-[14px] bg-card text-[17px] font-bold text-primary shadow-card"
                        >
                            <img
                                v-if="logoUrl"
                                :src="logoUrl"
                                alt=""
                                class="max-h-full max-w-full object-contain"
                            />
                            <template v-else>{{
                                form.legal_name.slice(0, 2).toUpperCase() ||
                                'KP'
                            }}</template>
                        </span>
                        <span class="min-w-[200px] flex-1">
                            <h2
                                id="organisation-details-heading"
                                class="text-[19px] font-semibold tracking-tight"
                            >
                                {{ form.legal_name || 'Organisation details' }}
                            </h2>
                            <span class="text-[13px] text-muted-foreground"
                                >Printed on invoices, receipts and letters ·
                                {{ letterhead.branchName }}</span
                            >
                        </span>
                        <div
                            v-if="canEdit"
                            class="flex flex-wrap items-center gap-2"
                        >
                            <span
                                class="text-[12.5px] text-muted-foreground"
                                data-testid="saved-note"
                                >{{
                                    form.isDirty
                                        ? 'Unsaved changes'
                                        : 'No unsaved changes'
                                }}</span
                            >
                            <Button
                                v-if="form.isDirty"
                                type="button"
                                variant="outline"
                                class="min-h-11 rounded-full px-4 text-[13px] lg:h-[34px] lg:min-h-0"
                                :disabled="form.processing || blocked"
                                @click="adopt"
                                >Undo changes</Button
                            >
                            <Button
                                type="button"
                                class="min-h-11 rounded-full px-4 text-[13px] font-medium lg:h-[34px] lg:min-h-0"
                                :disabled="
                                    !form.isDirty || form.processing || blocked
                                "
                                data-testid="header-save"
                                @click="save"
                                >{{
                                    form.processing ? 'Saving…' : 'Save details'
                                }}</Button
                            >
                        </div>
                    </div>
                    <dl class="mt-4 grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                        <div class="rounded-xl bg-card/70 p-3">
                            <dt class="text-xs text-muted-foreground">
                                Branches ready to print
                            </dt>
                            <dd class="mt-1 text-[15px] font-semibold">
                                {{ readyCount }} of {{ readiness.length }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card/70 p-3">
                            <dt class="text-xs text-muted-foreground">
                                Company logo
                            </dt>
                            <dd class="mt-1 text-[15px] font-semibold">
                                {{ logoUrl ? 'Set' : 'None' }}
                            </dd>
                        </div>
                        <div class="rounded-xl bg-card/70 p-3">
                            <dt class="text-xs text-muted-foreground">
                                Print footer · {{ letterhead.branchName }}
                            </dt>
                            <dd class="mt-1 text-[15px] font-semibold">
                                {{ footerOn ? 'On' : 'Off' }}
                            </dd>
                        </div>
                    </dl>
                </section>
                <div class="flex min-w-0 flex-col gap-2">
                    <OperationalTabs
                        v-model="section"
                        :tabs="sectionTabs"
                        label="Details sections"
                        variant="pill"
                    />
                    <p class="px-1 text-[12.5px] text-muted-foreground">
                        {{ sectionNote }}
                    </p>
                </div>
                <p v-if="!canEdit" class="text-xs text-muted-foreground">
                    You can view these details. Only an authorised editor can
                    save changes. The print footer can be edited separately.
                </p>
                <form
                    v-show="section !== 'footer'"
                    @submit.prevent="save"
                    class="space-y-3"
                    novalidate
                >
                    <p
                        v-show="section === 'clinic' || section === 'address'"
                        class="px-1 text-xs text-muted-foreground"
                        aria-hidden="true"
                    >
                        * Required
                    </p>
                    <fieldset
                        :disabled="!canEdit || form.processing || blocked"
                        class="min-w-0 space-y-3 disabled:opacity-100"
                    >
                        <div v-show="section === 'address'">
                            <SettingsGroup
                                id="clinic-details-heading"
                                :title="`${letterhead.branchName} branch`"
                            >
                                <SettingsRow
                                    label="Clinic name"
                                    required
                                    for="clinic_name"
                                    :error="form.errors.clinic_name"
                                >
                                    <Input
                                        id="clinic_name"
                                        v-model="form.clinic_name"
                                        :class="rowInput"
                                        aria-required="true"
                                        placeholder="Required"
                                        name="clinic_name"
                                        maxlength="200"
                                        :aria-invalid="
                                            !!form.errors.clinic_name
                                        "
                                        aria-describedby="clinic_name-error"
                                    />
                                </SettingsRow>
                                <SettingsRow
                                    v-for="field in addressFields"
                                    :key="field.key"
                                    :label="field.label"
                                    :required="field.required"
                                    :for="field.key"
                                    :error="form.errors[field.key]"
                                >
                                    <Input
                                        :id="field.key"
                                        v-model="form[field.key]"
                                        :class="rowInput"
                                        :aria-required="
                                            field.required ? 'true' : undefined
                                        "
                                        :placeholder="
                                            field.required
                                                ? 'Required'
                                                : 'Not set'
                                        "
                                        :name="field.key"
                                        :maxlength="field.max"
                                        :aria-invalid="!!form.errors[field.key]"
                                        :aria-describedby="`${field.key}-error`"
                                    />
                                </SettingsRow>
                                <SettingsRow
                                    label="Phone (optional)"
                                    for="phone"
                                    :error="form.errors.phone"
                                >
                                    <Input
                                        id="phone"
                                        v-model="form.phone"
                                        :class="rowInput"
                                        placeholder="Not set"
                                        name="phone"
                                        type="tel"
                                        maxlength="40"
                                        :aria-invalid="!!form.errors.phone"
                                        aria-describedby="phone-help phone-error"
                                    />
                                </SettingsRow>
                                <SettingsRow
                                    label="Second phone (optional)"
                                    for="phone_secondary"
                                    :error="form.errors.phone_secondary"
                                >
                                    <Input
                                        id="phone_secondary"
                                        v-model="form.phone_secondary"
                                        :class="rowInput"
                                        placeholder="Not set"
                                        name="phone_secondary"
                                        type="tel"
                                        maxlength="40"
                                        :aria-invalid="
                                            !!form.errors.phone_secondary
                                        "
                                        aria-describedby="phone_secondary-help phone_secondary-error"
                                    />
                                </SettingsRow>
                                <SettingsRow
                                    label="Clinic email (optional)"
                                    for="email"
                                    :error="form.errors.email"
                                >
                                    <Input
                                        id="email"
                                        v-model="form.email"
                                        :class="rowInput"
                                        placeholder="Not set"
                                        name="email"
                                        type="email"
                                        maxlength="254"
                                        :aria-invalid="!!form.errors.email"
                                        aria-describedby="email-error"
                                    />
                                </SettingsRow>
                                <template #note>
                                    <span id="phone-help"
                                        >Include the country code for numbers
                                        outside Malaysia.</span
                                    >
                                    <span id="phone_secondary-help">
                                        For documents that show two numbers, as
                                        "Tel: A / B".</span
                                    >
                                </template>
                            </SettingsGroup>
                        </div>
                        <section
                            v-show="section === 'logo'"
                            :class="cardClass"
                            aria-labelledby="logo-heading"
                        >
                            <h3
                                id="logo-heading"
                                class="mb-2 text-sm leading-none font-medium"
                            >
                                Company logo
                            </h3>
                            <p class="mb-3 text-xs text-muted-foreground">
                                One logo for all branches. JPG or PNG, up to 2
                                MB and 4096 × 4096 pixels. Preferred aspect
                                ratio 16:9.
                            </p>
                            <div class="flex flex-wrap items-start gap-3">
                                <div
                                    class="flex h-24 w-40 items-center justify-center overflow-hidden rounded-[14px] bg-muted/50 p-2"
                                >
                                    <img
                                        v-if="logoUrl"
                                        :src="logoUrl"
                                        alt="Company logo preview"
                                        class="max-h-full max-w-full object-contain"
                                        @error="previewError"
                                    />
                                    <span
                                        v-else
                                        class="text-xs text-muted-foreground"
                                        >No logo</span
                                    >
                                </div>
                                <div
                                    v-if="canEdit"
                                    class="min-w-0 flex-1 basis-40 space-y-2"
                                >
                                    <!-- CAT-10 (Daniel): a real button, with the file's state on its own line and the error under it. -->
                                    <FileChooseButton
                                        id="logo"
                                        ref="fileInput"
                                        accept="image/jpeg,image/png"
                                        :label="
                                            logoUrl
                                                ? 'Replace logo'
                                                : 'Choose logo'
                                        "
                                        :status="logoStatus"
                                        status-id="logo-file-name"
                                        aria-describedby="logo-error"
                                        data-testid="choose-logo"
                                        @change="chooseLogo"
                                    >
                                        <InputError
                                            id="logo-error"
                                            :message="form.errors.logo"
                                        />
                                    </FileChooseButton>
                                    <Button
                                        v-if="logoUrl"
                                        type="button"
                                        variant="outline"
                                        class="min-h-11 text-xs sm:min-h-9"
                                        @click="removeLogo"
                                        >Remove logo</Button
                                    >
                                </div>
                            </div>
                        </section>
                        <div v-show="section === 'labels'">
                            <SettingsGroup title="Drug labels">
                                <SettingsRow
                                    label="Address on drug labels (optional)"
                                    for="label_address"
                                    :error="form.errors.label_address"
                                >
                                    <Input
                                        id="label_address"
                                        v-model="form.label_address"
                                        :class="rowInput"
                                        name="label_address"
                                        maxlength="96"
                                        placeholder="Full address"
                                        :aria-invalid="
                                            !!form.errors.label_address
                                        "
                                        aria-describedby="label_address-help label_address-error"
                                    />
                                </SettingsRow>
                                <template #note>
                                    <span id="label_address-help"
                                        >Used only on drug labels. Leave empty
                                        to print the full address. Up to 96
                                        characters.</span
                                    >
                                </template>
                            </SettingsGroup>
                        </div>
                        <div v-show="section === 'clinic'">
                            <SettingsGroup title="Clinic">
                                <SettingsRow
                                    label="Legal name"
                                    required
                                    for="legal_name"
                                    :error="form.errors.legal_name"
                                >
                                    <Input
                                        id="legal_name"
                                        v-model="form.legal_name"
                                        :class="rowInput"
                                        aria-required="true"
                                        placeholder="Required"
                                        name="legal_name"
                                        maxlength="200"
                                        :aria-invalid="!!form.errors.legal_name"
                                        aria-describedby="legal_name-error"
                                    />
                                </SettingsRow>
                                <SettingsRow
                                    label="Registration type"
                                    for="registration_type"
                                    :error="form.errors.registration_type"
                                >
                                    <span
                                        id="registration_type-label"
                                        class="sr-only"
                                        >Registration type</span
                                    >
                                    <OperationalSelect
                                        id="registration_type"
                                        v-model="form.registration_type"
                                        :disabled="
                                            !canEdit ||
                                            form.processing ||
                                            blocked
                                        "
                                        label="Registration type"
                                        labelledby="registration_type-label"
                                        describedby="registration_type-error"
                                        :invalid="
                                            !!form.errors.registration_type
                                        "
                                        :options="registrationTypes"
                                    />
                                </SettingsRow>
                                <SettingsRow
                                    label="Registration number (optional)"
                                    for="registration_number"
                                    :error="form.errors.registration_number"
                                >
                                    <Input
                                        id="registration_number"
                                        v-model="form.registration_number"
                                        :class="rowInput"
                                        placeholder="Not set"
                                        name="registration_number"
                                        maxlength="80"
                                        :aria-invalid="
                                            !!form.errors.registration_number
                                        "
                                    />
                                </SettingsRow>
                                <template #note
                                    >Legal identity and registration are shared
                                    across branches.</template
                                >
                            </SettingsGroup>
                        </div>
                    </fieldset>
                </form>
                <form
                    v-show="section === 'footer'"
                    @submit.prevent="saveFooter"
                    :class="cardClass"
                    novalidate
                    aria-labelledby="print-footer-heading"
                >
                    <h2
                        id="print-footer-heading"
                        tabindex="-1"
                        class="text-sm font-semibold focus-visible:outline-none"
                    >
                        Branch print footer
                    </h2>
                    <p
                        id="print-footer-help"
                        class="my-2 text-xs text-muted-foreground"
                    >
                        Optional plain text for this branch’s invoice and
                        receipt print views. Maximum 1,000 characters; no HTML.
                        Saved on its own, without changing clinic details or the
                        logo.
                    </p>
                    <Label for="footer_text" class="mb-2"
                        >Print footer (optional)</Label
                    >
                    <Textarea
                        id="footer_text"
                        v-model="footerForm.footer_text"
                        rows="3"
                        maxlength="1000"
                        :disabled="blocked || footerForm.processing"
                        :aria-invalid="!!footerForm.errors.footer_text"
                        aria-describedby="print-footer-help print-footer-error"
                    />
                    <div
                        class="mt-1 flex items-start justify-between gap-3 text-xs text-muted-foreground"
                    >
                        <InputError
                            id="print-footer-error"
                            :message="footerForm.errors.footer_text"
                        />
                        <span class="ml-auto tabular-nums"
                            >{{ footerForm.footer_text.length }}/1000</span
                        >
                    </div>
                    <p
                        v-if="
                            footerForm.errors.lock_version ||
                            footerForm.errors.idempotency_key ||
                            footerForm.errors.expected_branch_id
                        "
                        role="alert"
                        class="my-2 text-xs text-destructive"
                    >
                        {{
                            footerForm.errors.lock_version ||
                            footerForm.errors.idempotency_key ||
                            footerForm.errors.expected_branch_id
                        }}
                        <button type="button" class="underline" @click="reload">
                            Reload
                        </button>
                    </p>
                    <div class="mt-3 flex justify-end">
                        <Button
                            type="submit"
                            class="min-h-11 text-xs lg:h-8 lg:min-h-0"
                            :disabled="
                                blocked ||
                                footerForm.processing ||
                                !footerForm.isDirty
                            "
                            >{{
                                footerForm.processing
                                    ? 'Saving…'
                                    : 'Save print footer'
                            }}</Button
                        >
                    </div>
                </form>
            </div>
            <section
                :class="[cardClass, 'xl:col-start-2 xl:row-start-1']"
                aria-labelledby="print-preview-heading"
                data-test="business-print-preview"
            >
                <h2 id="print-preview-heading" class="text-sm font-semibold">
                    How the letterhead prints
                </h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    A sketch from the fields, including changes not saved yet.
                </p>
                <div
                    class="mt-3 rounded-lg bg-white p-3 text-[11px] leading-snug text-neutral-800 shadow-[0_1px_3px_rgba(0,0,0,0.12)] ring-1 ring-black/5"
                    aria-hidden="true"
                >
                    <div class="flex items-start gap-2.5">
                        <img
                            v-if="logoUrl"
                            :src="logoUrl"
                            alt=""
                            class="h-9 w-14 flex-none object-contain"
                        />
                        <div class="min-w-0">
                            <p class="font-semibold break-words">
                                {{ form.clinic_name || 'Clinic name' }}
                            </p>
                            <p class="break-words text-neutral-600">
                                {{ previewAddress || 'Address' }}
                            </p>
                            <p
                                v-if="previewPhone || form.email"
                                class="break-words text-neutral-600"
                            >
                                <template v-if="previewPhone"
                                    >Tel: {{ previewPhone }}</template
                                ><template v-if="previewPhone && form.email">
                                    · </template
                                >{{ form.email }}
                            </p>
                        </div>
                    </div>
                    <p
                        class="mt-2 border-t border-neutral-200 pt-1.5 break-words text-neutral-500"
                    >
                        {{ form.legal_name || 'Legal name'
                        }}<template v-if="form.registration_number">
                            · {{ form.registration_type }}
                            {{ form.registration_number }}</template
                        >
                    </p>
                    <div
                        class="mt-6 border-t border-dashed border-neutral-300 pt-1.5 break-words text-neutral-500"
                    >
                        {{ footerForm.footer_text || 'No footer' }}
                    </div>
                </div>
                <ul class="mt-3 space-y-1.5 text-[13px]">
                    <li
                        v-for="line in printStatus"
                        :key="line.k"
                        class="flex items-center justify-between gap-3"
                    >
                        <span>{{ line.k }}</span>
                        <span
                            class="font-medium"
                            :class="
                                line.on
                                    ? 'text-success'
                                    : 'text-muted-foreground'
                            "
                            >{{ line.on ? 'On' : 'Off' }}</span
                        >
                    </li>
                </ul>
                <p class="mt-2 text-xs text-muted-foreground">
                    Changes apply to new prints only. Copies already issued keep
                    what they printed.
                </p>
            </section>
            <section
                :class="[cardClass, 'text-sm xl:col-start-2 xl:row-start-2']"
                aria-labelledby="document-readiness-heading"
                data-testid="document-readiness"
            >
                <h2 id="document-readiness-heading" class="font-semibold">
                    Document readiness
                </h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    Letters: referral, MC and attendance. Invoices and receipts
                    print without a footer, but each branch should have one
                    before real use.
                </p>
                <EmptyState
                    v-if="readiness.length === 0"
                    class="mt-3"
                    title="No active branches."
                    description="Add or switch on a branch in Branches first."
                />
                <!-- In the 320 px column the rows always stack; below 1280 px the column is full width and rows line up from 768 px. -->
                <ul
                    v-else
                    class="mt-3 grid gap-2 xl:[&>li]:grid-cols-1 xl:[&>li]:items-start xl:[&>li]:gap-1"
                    aria-label="Branches"
                >
                    <li
                        v-for="row in readiness"
                        :key="row.branchId"
                        class="grid min-w-0 gap-1 rounded-[10px] bg-muted/40 p-3 md:grid-cols-[minmax(0,14rem)_minmax(0,1fr)_auto] md:items-center md:gap-3"
                        data-testid="readiness-row"
                        :class="
                            rowFixable(row) &&
                            'cursor-pointer hover:bg-muted/70'
                        "
                        @click="openRowFix($event, row)"
                    >
                        <p class="min-w-0 text-sm font-medium break-words">
                            {{ row.name }}
                            <span
                                v-if="row.isActive"
                                class="text-xs font-normal text-muted-foreground"
                                >(this branch)</span
                            >
                        </p>
                        <div class="grid min-w-0 gap-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <StatusBadge
                                    status="document_readiness"
                                    :label="readinessLabel(row)"
                                    :tone="readinessTone(row)"
                                />
                                <StatusBadge
                                    v-if="
                                        !row.hasFooter &&
                                        row.status === 'letters_blocked'
                                    "
                                    status="document_readiness_footer"
                                    label="Needs footer"
                                    tone="warning"
                                />
                            </div>
                            <p
                                v-if="row.missing.length"
                                class="hidden text-xs break-words text-muted-foreground md:block"
                                data-testid="missing-full"
                            >
                                Missing: {{ row.missing.join(', ') }}
                            </p>
                            <p
                                v-if="row.missing.length"
                                class="text-xs break-words text-muted-foreground md:hidden"
                                data-testid="missing-short"
                            >
                                Missing:
                                {{ shownMissing(row).join(', ')
                                }}<template v-if="hiddenMissing(row).length">
                                    · +{{
                                        hiddenMissing(row).length
                                    }}
                                    more</template
                                >
                            </p>
                            <details
                                v-if="hiddenMissing(row).length"
                                class="text-xs text-muted-foreground md:hidden"
                            >
                                <summary
                                    class="flex min-h-11 cursor-pointer items-center font-medium text-foreground"
                                >
                                    Show all {{ row.missing.length }} missing
                                </summary>
                                <p class="break-words">
                                    {{ row.missing.join(', ') }}
                                </p>
                            </details>
                            <p
                                v-if="row.logoState === 'none'"
                                class="text-xs text-muted-foreground"
                            >
                                No logo (optional)
                            </p>
                        </div>
                        <div
                            v-if="row.missing.length || !row.hasFooter"
                            class="min-w-0 text-xs"
                        >
                            <Button
                                v-if="row.isActive && canFix(row)"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 md:min-h-8"
                                as-child
                            >
                                <a
                                    :href="fixTarget(row)"
                                    :aria-label="`Fix below: ${row.name}`"
                                    @click.prevent="openFix(row)"
                                    >Fix</a
                                >
                            </Button>
                            <span
                                v-else-if="row.isActive"
                                class="text-muted-foreground"
                                >Ask an editor to complete these details.</span
                            >
                            <span v-else class="text-muted-foreground"
                                >Switch to {{ row.name }} in the header to
                                edit.</span
                            >
                        </div>
                    </li>
                </ul>
            </section>
        </div>
    </PageFrame>
</template>

<style scoped>
/* View-only and saving states keep the values readable (the shared inputs fade disabled fields). */
fieldset:disabled :deep(input:disabled),
fieldset:disabled :deep([data-slot='select-trigger']:disabled) {
    color: var(--foreground);
    opacity: 1;
}
</style>

<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { useForm } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InputError from '@/components/InputError.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageFrame } from '@/components/ui/page-frame';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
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
const logoBroken = (row: Readiness) =>
    row.logoState === 'retired' || row.logoState === 'unavailable';
// A viewer without edit rights can fix only the footer; the rest needs an editor.
const canFix = (row: Readiness) =>
    props.canEdit || (row.detailsComplete && !logoBroken(row));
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
const saveFooter = (done?: () => void) => {
    if (blocked.value || footerForm.processing) {
        return;
    }

    footerForm.post('/business-details/footer', {
        preserveScroll: true,
        onSuccess: async () => {
            await nextTick();
            adoptFooter();
            done?.();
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
const save = (done?: () => void) => {
    if (!props.canEdit || blocked.value || form.processing) {
        return;
    }

    form.post('/business-details', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: async () => {
            await nextTick();
            adopt();
            done?.();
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
// Rebuild page 12 (owner, 22 Dec 2026): one pop-up like the prototype, every field the page had, in prototype boxes.
const boxFields: {
    key:
        | 'legal_name'
        | 'registration_type'
        | 'registration_number'
        | 'clinic_name'
        | 'address_line_1'
        | 'address_line_2'
        | 'postcode'
        | 'city'
        | 'state'
        | 'country'
        | 'phone'
        | 'phone_secondary'
        | 'email'
        | 'label_address';
    label: string;
    max?: number;
    required?: boolean;
    type?: string;
    help?: string;
}[] = [
    { key: 'legal_name', label: 'Legal name', max: 200, required: true },
    { key: 'registration_type', label: 'Registration type' },
    {
        key: 'registration_number',
        label: 'Registration number (optional)',
        max: 80,
    },
    { key: 'clinic_name', label: 'Clinic name', max: 200, required: true },
    {
        key: 'address_line_1',
        label: 'Address line 1',
        max: 255,
        required: true,
    },
    { key: 'postcode', label: 'Postcode', max: 20, required: true },
    { key: 'address_line_2', label: 'Address line 2', max: 255 },
    { key: 'city', label: 'City', max: 100, required: true },
    { key: 'state', label: 'State', max: 100, required: true },
    { key: 'country', label: 'Country', max: 100, required: true },
    {
        key: 'phone',
        label: 'Phone (optional)',
        max: 40,
        type: 'tel',
        help: 'Include the country code for numbers outside Malaysia.',
    },
    {
        key: 'phone_secondary',
        label: 'Second phone (optional)',
        max: 40,
        type: 'tel',
        help: 'For documents that show two numbers, as "Tel: A / B".',
    },
    {
        key: 'email',
        label: 'Clinic email (optional)',
        max: 254,
        type: 'email',
    },
    {
        key: 'label_address',
        label: 'Address on drug labels (optional)',
        max: 96,
        help: 'Used only on drug labels. Leave empty to print the full address. Up to 96 characters.',
    },
];
const boxInput =
    'border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] !bg-white text-[14px] shadow-none dark:!border-white/20 dark:!bg-card';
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
watch(
    () => form.errors,
    (errors) => {
        const keys = Object.keys(errors);

        if (keys.length > 0) {
            section.value = sectionOf(keys[0]);
            editOpen.value = true;
        }
    },
);
watch(
    () => footerForm.errors.footer_text,
    (error) => {
        if (error) {
            section.value = 'footer';
            editOpen.value = true;
        }
    },
);
// The printing lines show what the fields already decide; they are status lines, not switches.
const editOpen = ref(false);
const openEdit = () => {
    editOpen.value = true;
};
// Closing keeps what was typed (like the old page); Cancel in the pop-up drops it.
const closeEdit = (open: boolean) => {
    if (open || form.processing || footerForm.processing) {
        return;
    }

    editOpen.value = false;
};
// One Save, as in the prototype: the details (editors only) go first, then the branch footer on its own form.
const cancelEdit = () => {
    if (form.processing || footerForm.processing) {
        return;
    }

    if (!blocked.value) {
        adopt();
        adoptFooter();
    }

    editOpen.value = false;
};
const saveAll = () => {
    if (blocked.value || form.processing || footerForm.processing) {
        return;
    }

    const close = () => {
        editOpen.value = false;
    };
    const footerThenClose = () =>
        footerForm.isDirty ? saveFooter(close) : close();

    if (props.canEdit && form.isDirty) {
        save(footerThenClose);
    } else {
        footerThenClose();
    }
};
const summaryTiles = computed(() => [
    { k: 'Clinic name', v: props.letterhead.details.clinic_name || 'Not set' },
    {
        k: 'Address',
        v:
            [
                props.letterhead.details.address_line_1,
                props.letterhead.details.city,
            ]
                .filter(Boolean)
                .join(', ') || 'Not set',
    },
    {
        k: 'Phone',
        v:
            [
                props.letterhead.details.phone,
                props.letterhead.details.phone_secondary,
            ]
                .filter(Boolean)
                .join(' / ') || 'Not set',
    },
    { k: 'Receipt footer', v: props.letterhead.footerText || 'Not set' },
]);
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
    editOpen.value = true;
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
        <SettingsFrame current="business" />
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
        <div class="grid min-w-0 items-start gap-4 lg:grid-cols-2">
            <section
                :class="cardClass"
                aria-labelledby="document-readiness-heading"
                data-testid="document-readiness"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            id="document-readiness-heading"
                            class="text-[15px] font-bold"
                        >
                            Document readiness
                        </h2>
                        <p class="mt-0.5 text-[12px] text-muted-foreground">
                            Branches ready to print invoices, receipts, labels
                            and letters
                        </p>
                    </div>
                    <Button
                        type="button"
                        class="h-9 rounded-full px-[15px] text-[13px] font-bold"
                        data-testid="edit-details"
                        @click="openEdit()"
                        >Edit details</Button
                    >
                </div>
                <EmptyState
                    v-if="readiness.length === 0"
                    class="mt-3"
                    title="No active branches."
                    description="Add or switch on a branch in Branches first."
                />
                <table v-else class="mt-3 w-full text-[13px]">
                    <thead>
                        <tr
                            class="border-b border-black/10 text-left text-[12px] text-[#6e6e73] dark:border-white/10 dark:text-zinc-400"
                        >
                            <th class="px-2.5 py-2 font-semibold">Branch</th>
                            <th class="px-2.5 py-2 font-semibold">
                                Full address
                            </th>
                            <th class="px-2.5 py-2 font-semibold">Footer</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in readiness"
                            :key="row.branchId"
                            class="border-b border-black/5 last:border-0 dark:border-white/5"
                            data-testid="readiness-row"
                            :class="
                                rowFixable(row) &&
                                'cursor-pointer hover:bg-muted/50'
                            "
                            :title="
                                row.isActive
                                    ? undefined
                                    : `Switch to ${row.name} in the side menu to edit.`
                            "
                            @click="openRowFix($event, row)"
                        >
                            <td
                                class="px-2.5 py-3 align-top text-[14px] font-bold"
                            >
                                {{ row.name }}
                                <span
                                    v-if="row.isActive"
                                    class="text-[12px] font-normal text-muted-foreground"
                                    >(this branch)</span
                                >
                            </td>
                            <td class="px-2.5 py-3 align-top">
                                <template v-if="row.missing.length === 0"
                                    >Set</template
                                >
                                <span
                                    v-else
                                    class="text-[#c7141f] dark:text-red-400"
                                    data-testid="missing-full"
                                    >Missing: {{ row.missing.join(', ') }}</span
                                >
                                <p
                                    v-if="row.status === 'letters_blocked'"
                                    class="text-[12px] text-[#c7141f] dark:text-red-400"
                                >
                                    {{ readinessLabel(row) }}
                                </p>
                                <p
                                    v-if="logoBroken(row)"
                                    class="text-[12px] text-[#8a5a00] dark:text-amber-300"
                                >
                                    Logo needs replacing
                                </p>
                                <p
                                    v-if="
                                        row.isActive &&
                                        !canFix(row) &&
                                        row.missing.length
                                    "
                                    class="text-[12px] text-muted-foreground"
                                >
                                    Ask an editor to complete these details.
                                </p>
                            </td>
                            <td class="px-2.5 py-3 align-top">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[12px] font-bold"
                                    :class="
                                        row.hasFooter
                                            ? 'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300'
                                            : 'bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300'
                                    "
                                    >{{
                                        row.hasFooter ? 'Set' : 'Needs footer'
                                    }}</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
            <section
                :class="cardClass"
                aria-labelledby="business-summary-heading"
                data-test="business-top-card"
            >
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            id="business-summary-heading"
                            class="text-[15px] font-bold"
                        >
                            Business details
                        </h2>
                        <p class="mt-0.5 text-[12px] text-muted-foreground">
                            Prints on invoices, receipts and letters
                        </p>
                    </div>
                    <div class="flex items-center gap-2">
                        <StatusBadge
                            v-if="!canEdit"
                            status="view_only"
                            label="View only"
                            tone="neutral"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            class="h-9 rounded-full px-[15px] text-[13px] font-bold"
                            data-testid="edit-summary"
                            @click="openEdit()"
                            >Edit</Button
                        >
                    </div>
                </div>
                <dl class="mt-3 grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div
                        v-for="tile in summaryTiles"
                        :key="tile.k"
                        class="min-w-0 rounded-[12px] bg-black/[0.04] px-2.5 py-2 dark:bg-white/[0.06]"
                    >
                        <dt
                            class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                        >
                            {{ tile.k }}
                        </dt>
                        <dd class="mt-0.5 text-[14px] font-bold break-words">
                            {{ tile.v }}
                        </dd>
                    </div>
                </dl>
            </section>
        </div>
        <Dialog :open="editOpen" @update:open="closeEdit">
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 text-[13px] sm:max-w-[600px]"
                :show-close-button="false"
                data-testid="business-details-dialog"
            >
                <div class="flex items-start justify-between gap-2.5">
                    <div class="min-w-0">
                        <DialogTitle class="text-[19px] font-bold"
                            >Business details</DialogTitle
                        >
                        <DialogDescription
                            class="text-[13px] text-muted-foreground"
                            >Printed on every document ·
                            {{ letterhead.branchName }}</DialogDescription
                        >
                    </div>
                    <button
                        type="button"
                        aria-label="Close"
                        class="grid size-[34px] shrink-0 place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10"
                        data-testid="business-details-close"
                        @click="closeEdit(false)"
                    >
                        ×
                    </button>
                </div>
                <p v-if="!canEdit" class="text-xs text-muted-foreground">
                    You can view these details. Only an authorised editor can
                    save changes. The print footer can be edited separately.
                </p>
                <form @submit.prevent="saveAll" novalidate class="grid gap-3">
                    <fieldset
                        :disabled="!canEdit || form.processing || blocked"
                        class="grid min-w-0 grid-cols-1 gap-x-2.5 gap-y-3 disabled:opacity-100 sm:grid-cols-2"
                    >
                        <h3
                            id="clinic-details-heading"
                            tabindex="-1"
                            class="sr-only"
                        >
                            {{ letterhead.branchName }} branch details
                        </h3>
                        <div v-for="field in boxFields" :key="field.key">
                            <Label
                                :id="`${field.key}-label`"
                                :for="field.key"
                                class="mb-1.5 text-[13px] font-semibold"
                                >{{ field.label
                                }}<template v-if="field.required">
                                    *</template
                                ></Label
                            >
                            <OperationalSelect
                                v-if="field.key === 'registration_type'"
                                id="registration_type"
                                v-model="form.registration_type"
                                :disabled="
                                    !canEdit || form.processing || blocked
                                "
                                label="Registration type"
                                labelledby="registration_type-label"
                                describedby="registration_type-error"
                                :invalid="!!form.errors.registration_type"
                                :options="registrationTypes"
                                :trigger-class="boxInput"
                            />
                            <Input
                                v-else
                                :id="field.key"
                                v-model="form[field.key]"
                                :class="boxInput"
                                :aria-required="
                                    field.required ? 'true' : undefined
                                "
                                :name="field.key"
                                :type="field.type ?? 'text'"
                                :maxlength="field.max"
                                :aria-invalid="!!form.errors[field.key]"
                                :aria-describedby="
                                    field.help
                                        ? `${field.key}-help ${field.key}-error`
                                        : `${field.key}-error`
                                "
                            />
                            <InputError
                                :id="`${field.key}-error`"
                                :message="form.errors[field.key]"
                            />
                            <p
                                :id="`${field.key}-help`"
                                v-if="field.help"
                                class="mt-1 text-[12px] text-muted-foreground"
                            >
                                {{ field.help }}
                            </p>
                        </div>
                        <div class="sm:col-span-2">
                            <Label
                                for="logo"
                                class="mb-1.5 text-[13px] font-semibold"
                                >Company logo</Label
                            >
                            <div
                                class="flex flex-wrap items-center gap-3 rounded-[10px] border border-dashed border-[#c7c7cc] px-3 py-2.5 dark:border-white/20"
                            >
                                <img
                                    v-if="logoUrl"
                                    :src="logoUrl"
                                    alt="Company logo preview"
                                    class="h-10 w-16 object-contain"
                                    @error="previewError"
                                />
                                <div v-if="canEdit" class="min-w-0 flex-1">
                                    <FileChooseButton
                                        id="logo"
                                        ref="fileInput"
                                        accept="image/jpeg,image/png"
                                        :label="
                                            logoUrl
                                                ? 'Replace logo'
                                                : 'Choose file'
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
                                </div>
                                <span v-else class="text-muted-foreground">{{
                                    logoUrl ? 'Current logo saved.' : 'No logo'
                                }}</span>
                                <Button
                                    v-if="canEdit && logoUrl"
                                    type="button"
                                    variant="outline"
                                    class="h-9 rounded-full text-[13px]"
                                    @click="removeLogo"
                                    >Remove logo</Button
                                >
                            </div>
                            <p class="mt-1 text-[12px] text-muted-foreground">
                                One logo for all branches. JPG or PNG, up to 2
                                MB and 4096 × 4096 pixels.
                            </p>
                        </div>
                    </fieldset>
                    <div>
                        <label
                            id="print-footer-heading"
                            for="footer_text"
                            tabindex="-1"
                            class="mb-1.5 block text-[13px] font-semibold focus-visible:outline-none"
                            >Branch print footer</label
                        >
                        <Textarea
                            id="footer_text"
                            v-model="footerForm.footer_text"
                            rows="3"
                            maxlength="1000"
                            class="!rounded-[10px] !border-[1px] border-0 border-solid !border-[#c7c7cc] !bg-white !px-3 !py-2.5 text-[14px] dark:!border-white/20 dark:!bg-card"
                            :disabled="blocked || footerForm.processing"
                            :aria-invalid="!!footerForm.errors.footer_text"
                            aria-describedby="print-footer-error"
                        />
                        <div
                            class="mt-1 flex items-start justify-between gap-3 text-xs text-muted-foreground"
                        >
                            <InputError
                                id="print-footer-error"
                                :message="
                                    footerForm.errors.footer_text ||
                                    footerForm.errors.lock_version ||
                                    footerForm.errors.idempotency_key ||
                                    footerForm.errors.expected_branch_id
                                "
                            />
                            <span class="ml-auto tabular-nums"
                                >{{ footerForm.footer_text.length }}/1000</span
                            >
                        </div>
                    </div>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-10 rounded-full px-4 text-[14px] font-bold"
                            @click="cancelEdit"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-10 rounded-full px-5 text-[14px] font-bold"
                            data-testid="header-save"
                            :disabled="
                                blocked ||
                                form.processing ||
                                footerForm.processing ||
                                !(
                                    (canEdit && form.isDirty) ||
                                    footerForm.isDirty
                                )
                            "
                            >{{
                                form.processing || footerForm.processing
                                    ? 'Saving…'
                                    : 'Save'
                            }}</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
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

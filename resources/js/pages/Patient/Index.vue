<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Patients', href: '/patients' }] },
});
defineProps<{
    canCreate: boolean;
    canSeeMergeRequests?: boolean;
    /** CL3: at most 8 of today's patients at the active branch (null when the viewer may not open visits). */
    today?: Array<{
        patientNumber: string;
        patientName: string;
        queueNumber: string;
        status: 'waiting' | 'serving' | 'done';
    }> | null;
}>();
const branchName = computed(
    () =>
        (
            usePage().props.branchContext as
                { active?: { name: string } } | undefined
        )?.active?.name ?? 'this branch',
);
const todayLabel = new Date().toLocaleDateString('en-GB', {
    weekday: 'long',
    day: 'numeric',
    month: 'short',
});
const canRegisterVisit = computed(
    () =>
        (
            usePage().props.auth as { permissions?: string[] } | undefined
        )?.permissions?.includes('visits.create.branch') ?? false,
);
// The Registration view tabs, as links (this page is the Patients tab).
const frameTabs = [
    { label: 'Today', href: '/registration', active: false },
    {
        label: 'Online Check-in Requests',
        href: '/registration?tab=qr-intake',
        active: false,
    },
    { label: 'Patients', href: '/patients', active: true },
];
const clearSearch = () => {
    form.query = '';
    form.issuing_country_code = '';
    results.value = [];
    total.value = 0;
    currentPage.value = 1;
    lastPage.value = 1;
    error.value = '';
    searched.value = false;
};
const todayStatusLabels = {
    waiting: 'Waiting',
    serving: 'Serving',
    done: 'Done',
} as const;

type Result = {
    canWhatsapp: boolean;
    patientNumber: string;
    fullName: string;
    dateOfBirth: string | null;
    sex: string;
    identifier: { type: string; maskedValue: string } | null;
    maskedPhone: string | null;
    mergedFrom?: string[];
};
const form = reactive({
    query: '',
    search_type: 'name',
    issuing_country_code: '',
});
const searchTypeOptions = [
    { value: 'name', label: 'Name' },
    { value: 'patient_number', label: 'Patient number' },
    { value: 'nric', label: 'NRIC' },
    { value: 'passport', label: 'Passport' },
    { value: 'phone', label: 'Phone' },
];
const results = ref<Result[]>([]);
// CL3: the demo's sort chips, applied in the browser to the page of results already received.
const sortOptions = [
    { value: 'relevance', label: 'Best match' },
    { value: 'name', label: 'Name' },
    { value: 'patient_number', label: 'Patient number' },
    { value: 'dob', label: 'Date of birth' },
] as const;
const sortBy = ref<(typeof sortOptions)[number]['value']>('relevance');
const sortedResults = computed(() => {
    const rows = [...results.value];

    if (sortBy.value === 'name') {
        rows.sort((a, b) => a.fullName.localeCompare(b.fullName));
    } else if (sortBy.value === 'patient_number') {
        rows.sort((a, b) => a.patientNumber.localeCompare(b.patientNumber));
    } else if (sortBy.value === 'dob') {
        rows.sort((a, b) =>
            (a.dateOfBirth ?? '9999').localeCompare(b.dateOfBirth ?? '9999'),
        );
    }

    return rows;
});
const total = ref(0);
const currentPage = ref(1);
const lastPage = ref(1);
const error = ref('');
const loading = ref(false);
const searched = ref(false);
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
const search = async (page = 1) => {
    loading.value = true;
    error.value = '';

    try {
        const response = await fetch('/patients/search', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify({ ...form, page }),
        });
        const payload = await response.json();

        if (!response.ok) {
            const validationErrors = payload.errors as
                Record<string, string[]> | undefined;
            error.value =
                payload.message ??
                (validationErrors
                    ? Object.values(validationErrors)[0]?.[0]
                    : undefined) ??
                'Search could not be completed.';

            return;
        }

        results.value = payload.data;
        total.value = payload.total;
        currentPage.value = payload.currentPage;
        lastPage.value = payload.lastPage;
        searched.value = true;
    } catch {
        error.value = 'Search could not be completed.';
    } finally {
        loading.value = false;
    }
};
const patientHref = (number: string) =>
    '/patients/' + encodeURIComponent(number);
const identifierLabel = (result: Result) =>
    result.identifier
        ? result.identifier.type.toUpperCase() +
          ' · ' +
          result.identifier.maskedValue
        : 'None recorded';
</script>

<template>
    <Head title="Patient directory" />
    <!-- Clean Look port (demo PatientDirectory): the Registration frame with the Patients tab active, the directory card, results, and Today beside them. -->
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header class="flex flex-col gap-3.5">
            <div class="flex flex-wrap items-center gap-3">
                <h1
                    class="text-[26px] font-semibold tracking-[-0.02em] text-foreground"
                >
                    Registration
                </h1>
                <span class="text-[13px] text-muted-foreground">
                    {{ branchName }} · {{ todayLabel }}
                </span>
                <Button
                    v-if="canRegisterVisit"
                    as-child
                    class="ml-auto shrink-0 rounded-full"
                    ><Link href="/registration/create"
                        >Register visit</Link
                    ></Button
                >
            </div>
            <nav
                aria-label="Registration"
                class="flex flex-wrap items-center gap-1.5"
            >
                <Link
                    v-for="tab in frameTabs"
                    :key="tab.label"
                    :href="tab.href"
                    class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13.5px] font-medium lg:min-h-[34px]"
                    :class="
                        tab.active
                            ? 'bg-card text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)]'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-current="tab.active ? 'page' : undefined"
                    >{{ tab.label }}</Link
                >
            </nav>
        </header>

        <div class="flex flex-wrap items-start gap-5">
            <div class="flex min-w-0 flex-[999_1_640px] flex-col gap-4">
                <section class="rounded-[14px] border bg-card shadow-card">
                    <div
                        class="flex flex-wrap items-start gap-3 px-5 pt-4 pb-1"
                    >
                        <div class="min-w-0 basis-full sm:flex-1 sm:basis-0">
                            <h1 class="sr-only">Patient directory</h1>
                            <h2 class="text-[15px] font-semibold">
                                Patient directory
                            </h2>
                            <p class="text-[13px] text-muted-foreground">
                                Find an organisation-level Patient Master
                                record. Search is server-side. Identity and
                                phone values are masked in results.
                            </p>
                        </div>
                        <Button
                            v-if="canSeeMergeRequests"
                            variant="ghost"
                            as-child
                            class="rounded-full bg-muted hover:bg-muted/70"
                            ><Link href="/patient-merges"
                                >Merge requests</Link
                            ></Button
                        >
                        <Button
                            v-if="canCreate"
                            variant="ghost"
                            as-child
                            class="rounded-full bg-muted hover:bg-muted/70"
                            ><Link href="/patients/create"
                                >Create patient</Link
                            ></Button
                        >
                    </div>
                    <form
                        class="grid gap-3 px-5 pt-3 pb-5 md:grid-cols-[1fr_auto] lg:grid-cols-[1fr_110px_auto]"
                        @submit.prevent="search(1)"
                    >
                        <div
                            id="patient-search-type"
                            role="radiogroup"
                            aria-label="Search type"
                            class="flex w-fit max-w-full [scrollbar-width:none] items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px] md:col-span-2 lg:col-span-4 [&>*]:shrink-0 [&>*]:whitespace-nowrap"
                        >
                            <button
                                v-for="option in searchTypeOptions"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    form.search_type === option.value
                                "
                                class="min-h-11 rounded-full px-3 text-[12.5px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-[28px]"
                                :class="
                                    form.search_type === option.value
                                        ? 'bg-card text-foreground shadow-card'
                                        : 'text-muted-foreground hover:text-foreground'
                                "
                                @click="form.search_type = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                        <label class="relative"
                            ><span class="sr-only">Search patients</span
                            ><Search
                                class="absolute top-3 left-3 size-4 text-muted-foreground" /><input
                                v-model="form.query"
                                class="h-10 w-full rounded-[10px] border border-input bg-field-fill pr-3 pl-9 text-sm text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                autocomplete="off"
                                placeholder="Enter at least 3 characters"
                        /></label>
                        <input
                            v-if="form.search_type === 'passport'"
                            v-model="form.issuing_country_code"
                            aria-label="Passport issuing country (2-letter code)"
                            maxlength="2"
                            class="h-10 rounded-[10px] border border-input bg-field-fill px-3 text-sm text-foreground uppercase focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            placeholder="Issuer"
                        />
                        <span v-else />
                        <div class="flex items-center gap-2">
                            <Button
                                type="submit"
                                variant="ghost"
                                class="rounded-full bg-muted hover:bg-muted/70"
                                :disabled="loading"
                                >{{ loading ? 'Searching…' : 'Search' }}</Button
                            >
                            <Button
                                type="button"
                                variant="ghost"
                                class="rounded-full bg-muted hover:bg-muted/70"
                                @click="clearSearch"
                                >Clear</Button
                            >
                        </div>
                        <InputError
                            v-if="error"
                            class="md:col-span-2 lg:col-span-3"
                            :message="error"
                        />
                    </form>
                </section>

                <section
                    v-if="searched"
                    class="overflow-hidden rounded-[14px] border bg-card shadow-card"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-3 border-b px-5 py-3 text-sm text-muted-foreground"
                    >
                        <span
                            >{{ total }} matching record{{
                                total === 1 ? '' : 's'
                            }}</span
                        >
                        <div
                            v-if="results.length > 1"
                            role="radiogroup"
                            aria-label="Sort this page by"
                            class="flex w-fit max-w-full [scrollbar-width:none] items-center gap-1 overflow-x-auto rounded-full bg-muted p-[3px] [&>*]:shrink-0 [&>*]:whitespace-nowrap"
                        >
                            <button
                                v-for="option in sortOptions"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="sortBy === option.value"
                                class="min-h-11 rounded-full px-3 text-[13px] font-medium text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                                :class="
                                    sortBy === option.value
                                        ? 'bg-card shadow-card'
                                        : 'hover:bg-card/60'
                                "
                                @click="sortBy = option.value"
                            >
                                {{ option.label }}
                            </button>
                        </div>
                    </div>
                    <div v-if="results.length" class="overflow-x-auto">
                        <table class="block w-full text-left text-sm md:table">
                            <thead
                                class="hidden border-b bg-card-quiet text-[13px] font-semibold text-muted-foreground md:table-header-group"
                            >
                                <tr>
                                    <th class="px-5 py-3">Patient</th>
                                    <th class="px-5 py-3">DOB / sex</th>
                                    <th class="px-5 py-3">Identifier</th>
                                    <th class="px-5 py-3">Phone</th>
                                </tr>
                            </thead>
                            <tbody class="block divide-y md:table-row-group">
                                <tr
                                    v-for="patient in sortedResults"
                                    :key="patient.patientNumber"
                                    class="grid grid-cols-[minmax(0,1fr)_auto] md:table-row"
                                >
                                    <td
                                        class="order-1 min-w-0 px-3 py-3 md:px-5 md:py-4"
                                    >
                                        <Link
                                            :href="
                                                patientHref(
                                                    patient.patientNumber,
                                                )
                                            "
                                            class="font-medium text-link hover:underline"
                                            >{{ patient.fullName }}</Link
                                        >
                                        <div
                                            class="font-mono text-xs text-muted-foreground"
                                        >
                                            {{ patient.patientNumber }}
                                        </div>
                                        <MergedFromNote
                                            :numbers="patient.mergedFrom ?? []"
                                        />
                                    </td>
                                    <td
                                        class="order-3 px-3 pb-3 md:px-5 md:py-4"
                                    >
                                        <span
                                            class="block text-xs text-muted-foreground md:hidden"
                                            >DOB / sex</span
                                        >
                                        {{
                                            patient.dateOfBirth ??
                                            'Not recorded'
                                        }}
                                        ·
                                        {{ patient.sex }}
                                    </td>
                                    <td
                                        class="order-4 px-3 pb-3 md:px-5 md:py-4"
                                    >
                                        <span
                                            class="block text-xs text-muted-foreground md:hidden"
                                            >Identifier</span
                                        >
                                        {{ identifierLabel(patient) }}
                                    </td>
                                    <td
                                        class="order-2 px-3 py-3 md:px-5 md:py-4"
                                    >
                                        <span class="flex items-center gap-1">
                                            {{
                                                patient.maskedPhone ??
                                                'Not recorded'
                                            }}<WhatsAppLink
                                                :can-whatsapp="
                                                    patient.canWhatsapp
                                                "
                                                :route-key="
                                                    patient.patientNumber
                                                "
                                            />
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div
                        v-else
                        class="p-10 text-center text-sm text-muted-foreground"
                    >
                        No matching Patient Master records.
                    </div>
                    <div
                        v-if="lastPage > 1"
                        class="flex justify-end gap-2 border-t p-4"
                    >
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="currentPage === 1"
                            @click="search(currentPage - 1)"
                            >Previous</Button
                        >
                        <Button
                            variant="outline"
                            size="sm"
                            :disabled="currentPage === lastPage"
                            @click="search(currentPage + 1)"
                            >Next</Button
                        >
                    </div>
                </section>
                <section
                    v-else
                    class="rounded-lg border border-dashed p-12 text-center text-sm text-muted-foreground"
                >
                    Start with a patient number, identity document, name, or
                    phone.
                </section>
            </div>
            <aside
                v-if="today"
                aria-label="Today"
                class="flex w-full min-w-0 flex-[1_1_280px] flex-col gap-3 lg:max-w-[320px]"
            >
                <section
                    v-if="today"
                    class="rounded-[14px] border bg-card shadow-card"
                    data-testid="patient-today"
                >
                    <div class="px-5 pt-4 pb-2">
                        <h2 class="text-[15px] font-semibold">
                            Today at {{ branchName }}
                        </h2>
                        <p class="text-sm text-muted-foreground">
                            Patients on today's boards. Open a record.
                        </p>
                    </div>
                    <p
                        v-if="!today.length"
                        class="p-5 text-sm text-muted-foreground"
                    >
                        No patients on today's boards yet.
                    </p>
                    <ul v-else class="divide-y">
                        <li
                            v-for="patient in today"
                            :key="patient.patientNumber"
                        >
                            <Link
                                :href="patientHref(patient.patientNumber)"
                                class="flex min-h-12 flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 py-2 text-sm hover:bg-accent"
                            >
                                <span class="min-w-0"
                                    ><span class="font-medium text-link">{{
                                        patient.patientName
                                    }}</span>
                                    <span
                                        class="ml-2 inline-block font-mono text-xs whitespace-nowrap text-muted-foreground"
                                        >{{ patient.patientNumber }}</span
                                    ></span
                                >
                                <span class="flex items-center gap-2"
                                    ><span
                                        class="text-muted-foreground tabular-nums"
                                        >{{ patient.queueNumber }}</span
                                    >
                                    <StatusBadge
                                        :status="patient.status"
                                        :label="
                                            todayStatusLabels[patient.status]
                                        "
                                        :tone="
                                            patient.status === 'waiting'
                                                ? 'accent'
                                                : patient.status === 'serving'
                                                  ? 'warning'
                                                  : 'neutral'
                                        "
                                /></span>
                            </Link>
                        </li>
                    </ul>
                </section>
            </aside>
        </div>
    </main>
</template>

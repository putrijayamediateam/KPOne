<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronRight, Search } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Patients', href: '/patients' }] },
});
const props = defineProps<{
    canCreate: boolean;
    canSeeMergeRequests?: boolean;
    /** CL3: at most 8 of today's patients at the active branch (null when the viewer may not open visits). */
    today?: Array<{
        patientNumber: string;
        patientName: string;
        queueNumber: string;
        status: 'waiting' | 'serving' | 'done';
    }> | null;
    /** Owner, 4 Dec 2026: the counts on the Today and Online Check-in Requests tabs, as on the Registration board. */
    frameCounts?: { today: number | null; onlineCheckIn: number | null };
    /** Drawn blurred behind the Create patient and Merge requests popups. */
    backdrop?: boolean;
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
// The Registration view tabs, as links (this page is the Patients tab). Each shows only to people the server lets open
// it, as on the Registration board (page review 17: a doctor saw Online Check-in Requests and landed on Today).
const frameTabs = computed(() => {
    const permissions =
        (usePage().props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [];

    return [
        {
            label: 'Today',
            href: '/registration',
            active: false,
            count: props.frameCounts?.today ?? null,
            show: permissions.includes('visits.view.branch'),
        },
        {
            label: 'Online Check-in Requests',
            href: '/registration?tab=qr-intake',
            active: false,
            count: props.frameCounts?.onlineCheckIn ?? null,
            show: permissions.includes('public_intakes.review.branch'),
        },
        {
            label: 'Patients',
            href: '/patients',
            active: true,
            count: null,
            show: true,
        },
    ].filter((tab) => tab.show);
});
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
// Page review (owner, 4 Dec 2026): KPJaya's own words and date style, not the raw stored values.
const identifierLabel = (result: Result) =>
    result.identifier
        ? `${({ nric: 'IC', passport: 'Passport' } as Record<string, string>)[result.identifier.type] ?? result.identifier.type} ${result.identifier.maskedValue}`
        : 'None recorded';
// Page review (owner, 4 Dec 2026): age and gender first, the birth date under it.
const ageLabel = (dateOfBirth: string | null) => {
    if (!dateOfBirth) {
        return 'Age unknown';
    }

    const [year, month, day] = dateOfBirth.split('-').map(Number);
    const today = new Date();
    const age =
        today.getFullYear() -
        year -
        (today.getMonth() + 1 < month ||
        (today.getMonth() + 1 === month && today.getDate() < day)
            ? 1
            : 0);

    return age < 1 ? 'Under 1 year' : `${age} years`;
};
const bornLabel = (dateOfBirth: string | null) => {
    if (!dateOfBirth) {
        return 'Date of birth not recorded';
    }

    const [year, month, day] = dateOfBirth.split('-').map(Number);

    return `Born ${new Date(year, month - 1, day).toLocaleDateString('en-GB', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
    })}`;
};
const genderLabel = (sex: string) =>
    (
        ({
            female: 'Female',
            male: 'Male',
            indeterminate: 'Indeterminate',
            unknown: 'Gender not recorded',
        }) as Record<string, string>
    )[sex] ?? 'Gender not recorded';
// The whole row opens the patient; the name stays a real link for keyboards and screen readers.
const openPatient = (number: string) => router.visit(patientHref(number));
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(
            (word) =>
                word &&
                ![
                    'bin',
                    'binti',
                    'bt',
                    'a/l',
                    'a/p',
                    's/o',
                    'd/o',
                    '@',
                ].includes(word.toLowerCase()),
        )
        .slice(0, 2)
        .map((word) => word[0].toUpperCase())
        .join('');
</script>

<template>
    <Head v-if="!backdrop" title="Patient directory" />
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
            </div>
            <nav
                aria-label="Registration"
                class="flex flex-wrap items-center gap-1.5"
            >
                <!-- The same group as on the Registration board, so the pill slides in from Today or Online. -->
                <SlidingPill remember="registration-views" />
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
                    >{{ tab.label
                    }}<span
                        v-if="tab.count !== null"
                        class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ tab.count }}</span
                    ></Link
                >
                <!-- Redesign round 2 (owner, 9 Dec 2026, layout B): the tab's dark island at the right end of the view tabs
                     row, as on Today and Online Check-in Requests. -->
                <div
                    v-if="canSeeMergeRequests || canCreate || canRegisterVisit"
                    data-testid="patients-island"
                    class="ml-auto flex max-w-full flex-wrap items-center gap-x-1.5 gap-y-1 rounded-[26px] bg-[#1c1c1e] p-1 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between sm:min-h-11 dark:bg-[#2c2c2e]"
                >
                    <Link
                        v-if="canSeeMergeRequests"
                        href="/patient-merges"
                        class="inline-flex min-h-11 items-center rounded-full px-3 font-medium text-white/80 hover:bg-white/10 hover:text-white lg:min-h-9"
                        >Merge requests</Link
                    >
                    <Button
                        v-if="canCreate"
                        as-child
                        variant="secondary"
                        class="min-h-11 rounded-full bg-white px-4 text-[#1c1c1e] hover:bg-white/90 lg:min-h-9"
                        ><Link href="/patients/create"
                            >+ Create patient</Link
                        ></Button
                    >
                    <Button
                        v-if="canRegisterVisit"
                        as-child
                        class="min-h-11 rounded-full px-4 lg:min-h-9"
                        ><Link href="/registration/create"
                            >Register visit</Link
                        ></Button
                    >
                </div>
            </nav>
        </header>

        <div class="flex min-w-0 flex-col gap-4">
            <section
                class="rounded-[18px] bg-card shadow-card dark:ring-1 dark:ring-white/10"
            >
                <h1 class="sr-only">Patient directory</h1>
                <form
                    class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-3 p-4 md:grid-cols-[minmax(0,1fr)_auto_auto] md:p-5"
                    @submit.prevent="search(1)"
                >
                    <label class="relative"
                        ><span class="sr-only">Search patients</span
                        ><Search
                            class="pointer-events-none absolute top-1/2 left-4 size-[18px] -translate-y-1/2 text-muted-foreground"
                        /><input
                            v-model="form.query"
                            class="h-12 w-full rounded-[14px] border border-transparent bg-background pr-28 pl-11 text-[15px] text-foreground transition-colors placeholder:text-muted-foreground/80 hover:border-border focus-visible:border-ring focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none"
                            autocomplete="off"
                            placeholder="Enter at least 3 characters"
                        /><Button
                            type="submit"
                            class="absolute top-1/2 right-1.5 min-h-9 -translate-y-1/2 rounded-full px-4 font-semibold"
                            :disabled="loading"
                            >{{ loading ? 'Searching…' : 'Search' }}</Button
                        ></label
                    >
                    <input
                        v-if="form.search_type === 'passport'"
                        v-model="form.issuing_country_code"
                        aria-label="Passport issuing country (2-letter code)"
                        maxlength="2"
                        class="h-12 rounded-[14px] border border-transparent bg-background px-3 text-[15px] text-foreground uppercase hover:border-border focus-visible:border-ring focus-visible:bg-card focus-visible:ring-3 focus-visible:ring-ring/30 focus-visible:outline-none"
                        placeholder="Issuer"
                    />
                    <span v-else class="hidden md:block" />
                    <Button
                        type="button"
                        variant="ghost"
                        class="min-h-11 rounded-full bg-muted px-4 hover:bg-muted/70"
                        @click="clearSearch"
                        >Clear</Button
                    >
                    <InputError
                        v-if="error"
                        class="col-span-full"
                        :message="error"
                    />
                    <!-- Owner rule: the pills sit below the search. -->
                    <div
                        class="col-span-full flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1"
                    >
                        <div
                            id="patient-search-type"
                            role="radiogroup"
                            aria-label="Search type"
                            class="flex w-fit max-w-full [scrollbar-width:none] items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px] [&>*]:shrink-0 [&>*]:whitespace-nowrap"
                        >
                            <SlidingPill />
                            <button
                                v-for="option in searchTypeOptions"
                                :key="option.value"
                                type="button"
                                role="radio"
                                :aria-checked="
                                    form.search_type === option.value
                                "
                                class="min-h-11 rounded-full px-4 text-[13px] font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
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
                        <p class="text-[13px] text-muted-foreground">
                            Every patient of the clinic, across all branches. IC
                            and phone numbers are partly hidden.
                        </p>
                    </div>
                </form>
            </section>

            <!-- Round 2 B: today's patients as a slim strip of chips, only when someone is on today's boards. -->
            <section
                v-if="today && today.length"
                aria-label="Today"
                class="flex flex-wrap items-center gap-2 rounded-[18px] bg-card px-4 py-3 shadow-card dark:ring-1 dark:ring-white/10"
                data-testid="patient-today"
            >
                <h2 class="mr-1 text-[13px] font-semibold">
                    Today at {{ branchName }}
                </h2>
                <Link
                    v-for="patient in today"
                    :key="patient.patientNumber"
                    :href="patientHref(patient.patientNumber)"
                    class="inline-flex min-h-11 max-w-full items-center gap-2 rounded-full bg-muted px-3 text-[13px] transition-colors hover:bg-muted/70 lg:min-h-8"
                    ><span class="truncate font-medium text-foreground">{{
                        patient.patientName
                    }}</span
                    ><span class="text-muted-foreground tabular-nums">{{
                        patient.queueNumber
                    }}</span
                    ><StatusBadge
                        :status="patient.status"
                        :label="todayStatusLabels[patient.status]"
                        :tone="
                            patient.status === 'waiting'
                                ? 'accent'
                                : patient.status === 'serving'
                                  ? 'warning'
                                  : 'neutral'
                        "
                /></Link>
            </section>
            <section
                v-if="searched"
                class="overflow-hidden rounded-[18px] bg-card shadow-card"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4 pb-3 text-sm text-muted-foreground"
                >
                    <span
                        ><span class="font-semibold text-foreground"
                            >{{ total }} matching record{{
                                total === 1 ? '' : 's'
                            }}</span
                        ><span v-if="lastPage > 1">
                            · Page {{ currentPage }} of {{ lastPage }}</span
                        ></span
                    >
                    <div
                        v-if="results.length > 1"
                        role="radiogroup"
                        aria-label="Sort this page by"
                        class="flex w-fit max-w-full [scrollbar-width:none] items-center gap-1 overflow-x-auto rounded-full bg-muted p-[3px] [&>*]:shrink-0 [&>*]:whitespace-nowrap"
                    >
                        <SlidingPill />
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
                <!-- Page review (owner, 4 Dec 2026): design A, a slim one-line list; the whole row opens the patient. -->
                <ul
                    v-if="results.length"
                    class="divide-y divide-border/50 border-t border-border/50"
                >
                    <li
                        v-for="patient in sortedResults"
                        :key="patient.patientNumber"
                        class="group flex cursor-pointer items-center gap-3.5 px-5 py-3 transition-colors hover:bg-muted/40"
                        @click="openPatient(patient.patientNumber)"
                    >
                        <span
                            aria-hidden="true"
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-[13px] font-semibold text-primary"
                            >{{ initials(patient.fullName) }}</span
                        >
                        <span class="min-w-0 flex-1">
                            <Link
                                :href="patientHref(patient.patientNumber)"
                                class="block truncate text-[15px] font-semibold text-foreground focus-visible:underline focus-visible:outline-none"
                                @click.stop
                                >{{ patient.fullName }}</Link
                            >
                            <span
                                class="mt-0.5 flex flex-wrap items-center gap-x-1.5 text-[13px] text-muted-foreground"
                                :title="bornLabel(patient.dateOfBirth)"
                                ><span class="font-mono text-[12px]">{{
                                    patient.patientNumber
                                }}</span
                                ><span aria-hidden="true">·</span
                                >{{ genderLabel(patient.sex)
                                }}<span aria-hidden="true">·</span
                                >{{ ageLabel(patient.dateOfBirth) }}</span
                            >
                            <MergedFromNote
                                :numbers="patient.mergedFrom ?? []"
                            />
                        </span>
                        <span
                            class="hidden shrink-0 rounded-full bg-muted px-2.5 py-1 text-[12.5px] text-foreground/80 md:inline"
                            >{{ identifierLabel(patient) }}</span
                        >
                        <span
                            class="flex shrink-0 items-center gap-1 text-[13px] text-foreground/80"
                            @click.stop
                            ><span class="hidden sm:inline">{{
                                patient.maskedPhone ?? 'No phone'
                            }}</span
                            ><WhatsAppLink
                                :can-whatsapp="patient.canWhatsapp"
                                :route-key="patient.patientNumber"
                        /></span>
                        <ChevronRight
                            aria-hidden="true"
                            class="size-4 shrink-0 text-muted-foreground/60 transition-transform group-hover:translate-x-0.5"
                        />
                    </li>
                </ul>
                <div
                    v-else
                    class="p-10 text-center text-sm text-muted-foreground"
                >
                    No matching Patient Master records.
                </div>
                <div
                    v-if="lastPage > 1"
                    class="flex items-center justify-end gap-2 border-t border-border/60 px-5 py-3"
                >
                    <span class="mr-auto text-[13px] text-muted-foreground"
                        >Page {{ currentPage }} of {{ lastPage }}</span
                    >
                    <Button
                        variant="outline"
                        class="min-h-11 rounded-full px-4 lg:min-h-9"
                        :disabled="currentPage === 1"
                        @click="search(currentPage - 1)"
                        >Previous</Button
                    >
                    <Button
                        variant="outline"
                        class="min-h-11 rounded-full px-4 lg:min-h-9"
                        :disabled="currentPage === lastPage"
                        @click="search(currentPage + 1)"
                        >Next</Button
                    >
                </div>
            </section>
            <section
                v-else
                class="flex flex-col items-center gap-2 rounded-[18px] bg-card/60 p-12 text-center text-sm text-muted-foreground"
            >
                <Search
                    aria-hidden="true"
                    class="size-6 text-muted-foreground/70"
                />
                Start with a patient number, identity document, name, or phone.
            </section>
        </div>
    </main>
</template>

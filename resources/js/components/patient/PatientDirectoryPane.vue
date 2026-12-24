<script setup lang="ts">
// Rebuild page 7 (owner, 22 Dec 2026): the prototype's left pane of Patients. A search box, "Search by" and "Sort"
// boxes, + Create patient, and the list. Before anything is typed it lists the patients last seen at this branch;
// a search (3 characters or more, the existing POST /patients/search) replaces the list. "Best match" picks the search
// type from what is typed: a KP number, a 12-digit IC, a phone number, else a name.
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import MergedFromNote from '@/components/patient/MergedFromNote.vue';
import { OperationalSelect } from '@/components/ui/select';

export type DirectoryPatient = {
    patientNumber: string;
    fullName: string;
    dateOfBirth: string | null;
    sex: string;
    lastVisitAt?: string | null;
    mergedFrom?: string[];
};

const props = defineProps<{
    recent?: DirectoryPatient[] | null;
    canCreate?: boolean;
    selected?: string | null;
}>();

const query = ref('');
const searchBy = ref('best');
const sortBy = ref('best');
const country = ref('');
const results = ref<DirectoryPatient[] | null>(null);
const error = ref('');
const loading = ref(false);

const guessType = (text: string) => {
    const compact = text.replace(/[\s-]/g, '');

    if (/^kp/i.test(compact)) {
        return 'patient_number';
    }

    if (/^\d{12}$/.test(compact)) {
        return 'nric';
    }

    if (/^\+?\d{9,}$/.test(compact)) {
        return 'phone';
    }

    return 'name';
};
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
let timer: ReturnType<typeof setTimeout> | undefined;
const search = async () => {
    const text = query.value.trim();

    if (text.length < 3) {
        results.value = null;
        error.value = '';

        return;
    }

    const type = searchBy.value === 'best' ? guessType(text) : searchBy.value;

    if (type === 'passport' && country.value.trim().length !== 2) {
        error.value = 'Type the 2-letter passport country, for example ID.';

        return;
    }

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
            body: JSON.stringify({
                query: text,
                search_type: type,
                issuing_country_code:
                    type === 'passport' ? country.value.toUpperCase() : '',
            }),
        });
        const payload = await response.json();

        if (!response.ok) {
            error.value = payload.message ?? 'Search could not be completed.';

            return;
        }

        results.value = payload.data;
    } catch {
        error.value = 'Search could not be completed.';
    } finally {
        loading.value = false;
    }
};
watch([query, searchBy, country], () => {
    clearTimeout(timer);
    timer = setTimeout(search, 350);
});

const ageOf = (dob: string | null) => {
    if (!dob) {
        return null;
    }

    const born = new Date(dob);
    const now = new Date();
    let years = now.getFullYear() - born.getFullYear();

    if (
        now.getMonth() < born.getMonth() ||
        (now.getMonth() === born.getMonth() && now.getDate() < born.getDate())
    ) {
        years -= 1;
    }

    return years;
};
const sexLetter = (sex: string) => ({ male: 'M', female: 'F' })[sex] ?? '';
const list = computed(() => {
    const rows = [...(results.value ?? props.recent ?? [])];

    if (sortBy.value === 'name') {
        rows.sort((a, b) => a.fullName.localeCompare(b.fullName));
    } else if (sortBy.value === 'last') {
        rows.sort((a, b) =>
            (b.lastVisitAt ?? '').localeCompare(a.lastVisitAt ?? ''),
        );
    }

    return rows;
});
const SELECT =
    '!h-[34px] w-full rounded-full border-0 bg-black/5 px-2.5 text-[13px] font-semibold text-[#1d1d1f] shadow-none hover:bg-black/[0.08] dark:bg-white/10 dark:text-foreground';
</script>

<template>
    <section
        class="w-full max-w-[340px] min-w-0 flex-[1_1_280px] self-start rounded-[18px] bg-white p-3.5 dark:bg-card dark:ring-1 dark:ring-white/10"
        data-testid="patient-directory-pane"
    >
        <label
            class="flex h-10 items-center gap-2 rounded-full border border-[#8e8e93] px-3.5 dark:border-white/25"
        >
            <svg
                width="16"
                height="16"
                viewBox="0 0 24 24"
                fill="none"
                stroke="#6e6e73"
                stroke-width="2"
                aria-hidden="true"
            >
                <circle cx="11" cy="11" r="7" />
                <path d="m20 20-3.5-3.5" />
            </svg>
            <span class="sr-only">Search patients</span>
            <input
                v-model="query"
                type="search"
                placeholder="Search name, IC or phone"
                class="min-w-0 flex-1 border-0 bg-transparent text-[14px] outline-none"
                @keydown.enter.prevent="search"
            />
        </label>
        <div class="mt-2 flex gap-1.5">
            <div class="min-w-0 flex-1">
                <OperationalSelect
                    id="patient-search-type"
                    v-model="searchBy"
                    label="Search type"
                    :trigger-class="SELECT"
                    :options="[
                        { value: 'best', label: 'Best match' },
                        { value: 'name', label: 'Name' },
                        { value: 'patient_number', label: 'Patient number' },
                        { value: 'nric', label: 'NRIC' },
                        { value: 'passport', label: 'Passport' },
                        { value: 'phone', label: 'Phone' },
                    ]"
                />
            </div>
            <div class="min-w-0 flex-1">
                <OperationalSelect
                    id="patient-sort"
                    v-model="sortBy"
                    label="Sort this page by"
                    :trigger-class="SELECT"
                    :options="[
                        { value: 'best', label: 'Sort: Best match' },
                        { value: 'name', label: 'Name' },
                        { value: 'last', label: 'Last visit' },
                    ]"
                />
            </div>
        </div>
        <input
            v-if="searchBy === 'passport'"
            v-model="country"
            maxlength="2"
            placeholder="Passport country, e.g. ID"
            aria-label="Passport issuing country (2-letter code)"
            class="mt-2 h-[34px] w-full rounded-full border border-[#8e8e93] px-3 text-[13px] uppercase dark:border-white/25"
        />
        <Link
            v-if="canCreate"
            href="/patients/create"
            class="mt-2 block w-full rounded-full bg-[#006ae0] p-[9px] text-center font-bold text-white"
            >+ Create patient</Link
        >
        <div class="mt-1.5 text-[12px] text-[#6e6e73] dark:text-zinc-400">
            IC and phone numbers are partly hidden.
        </div>
        <p
            v-if="error"
            role="alert"
            class="mt-2 text-[13px] font-semibold text-[#a3121c]"
        >
            {{ error }}
        </p>
        <div class="mt-2" aria-live="polite">
            <Link
                v-for="patient in list"
                :key="patient.patientNumber"
                :href="`/patients/${encodeURIComponent(patient.patientNumber)}`"
                preserve-scroll
                class="block w-full rounded-xl px-3 py-2.5 text-left hover:bg-black/[0.035] dark:hover:bg-white/5"
                :class="
                    selected === patient.patientNumber
                        ? 'bg-[rgba(0,122,255,0.1)] hover:bg-[rgba(0,122,255,0.1)]'
                        : ''
                "
                :aria-current="
                    selected === patient.patientNumber ? 'page' : undefined
                "
                data-testid="patient-directory-row"
            >
                <span class="block font-semibold">{{ patient.fullName }}</span>
                <span class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                    >{{ patient.patientNumber
                    }}<template v-if="ageOf(patient.dateOfBirth) !== null">
                        · {{ ageOf(patient.dateOfBirth) }}
                        {{ sexLetter(patient.sex) }}</template
                    ></span
                >
                <MergedFromNote :numbers="patient.mergedFrom ?? []" />
            </Link>
            <p
                v-if="!list.length && !loading"
                class="px-3 py-5 text-center text-[13px] text-[#6e6e73] dark:text-zinc-400"
            >
                {{
                    results
                        ? 'No patient found. Check the spelling or try another way.'
                        : 'Type a name, IC or phone to find a patient.'
                }}
            </p>
        </div>
    </section>
</template>

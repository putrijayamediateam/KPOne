<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { Search } from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import StatusBadge from '@/components/ui/status/StatusBadge.vue';
import {
    billingSearchable,
    buildEntries,
    patientSearchType,
    rankEntries,
} from '@/lib/quickSearch';
import type { QuickSearchArea } from '@/lib/quickSearch';

// Ctrl+K / ⌘K quick search (owner, 9 Dec 2026): type a few letters and open any page from the side menu, or (with
// patients.search.organisation) a patient. Patients come from the existing POST /patients/search, so the same
// permission, throttle, organisation scope and masking apply, and the typed text never goes into a URL.
// Billing page 11 (owner, 28 Dec 2026): bills and Panel claims of the active branch join the same box, from
// POST /billing-search, for people who may open them.
const props = defineProps<{
    areas: QuickSearchArea[];
    accountLinks?: Array<{ title: string; href: string }>;
    patientSearch?: boolean;
    billingSearch?: boolean;
}>();
const open = defineModel<boolean>('open', { default: false });

const query = ref('');
const chosen = ref(0);
const input = ref<HTMLInputElement | null>(null);
const list = ref<HTMLElement | null>(null);

type Section = 'Pages' | 'Patients' | 'Bills' | 'Claims';
type Item = {
    title: string;
    href: string;
    group: string;
    section: Section;
    detail?: string;
    status?: string;
};
type PatientRow = {
    patientNumber: string;
    fullName: string;
    identifier: { maskedValue: string } | null;
};
type BillingRows = {
    bills: Array<{
        patientName: string;
        invoiceNumber: string;
        visitNumber: string;
        coverage: string;
        status: string;
        href: string;
    }>;
    claims: Array<{
        patientName: string;
        claimNo: string;
        invoiceNumber: string;
        panelName: string;
        status: string;
        href: string;
    }>;
};

const entries = computed(() => buildEntries(props.areas, props.accountLinks));
const pages = computed<Item[]>(() =>
    rankEntries(entries.value, query.value).map((entry) => ({
        ...entry,
        section: 'Pages' as const,
    })),
);
const patients = ref<Item[]>([]);
const patientState = ref<'idle' | 'searching' | 'failed'>('idle');
const billing = ref<Item[]>([]);
const billingState = ref<'idle' | 'searching' | 'failed'>('idle');
const results = computed<Item[]>(() => [
    ...pages.value,
    ...patients.value,
    ...billing.value,
]);
const searching = computed(
    () =>
        patientState.value === 'searching' ||
        billingState.value === 'searching',
);
const failed = computed(() =>
    [
        patientState.value === 'failed' ? 'Patient search' : '',
        billingState.value === 'failed' ? 'Bill and claim search' : '',
    ].filter(Boolean),
);
const placeholder = computed(() => {
    if (props.billingSearch) {
        return 'Search pages, name, IC, invoice number or claim number';
    }

    return props.patientSearch
        ? 'Search pages, or a patient by name, KP number, IC or phone'
        : 'Search pages, for example stock or payroll';
});

const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
let patientTimer: ReturnType<typeof setTimeout> | undefined;
let patientRequest: AbortController | undefined;
let billingRequest: AbortController | undefined;

const searchPatients = async (text: string) => {
    const type = patientSearchType(text);
    patientRequest?.abort();

    if (!props.patientSearch || type === null) {
        patients.value = [];
        patientState.value = 'idle';

        return;
    }

    const controller = new AbortController();
    patientRequest = controller;
    patientState.value = 'searching';

    try {
        const response = await fetch('/patients/search', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            signal: controller.signal,
            body: JSON.stringify({ query: text.trim(), search_type: type }),
        });

        if (controller !== patientRequest) {
            return;
        }

        if (!response.ok) {
            patients.value = [];
            patientState.value = 'failed';

            return;
        }

        const payload = (await response.json()) as { data: PatientRow[] };
        patients.value = payload.data.slice(0, 8).map((row) => ({
            title: row.fullName,
            href: `/patients/${encodeURIComponent(row.patientNumber)}`,
            group: row.identifier
                ? `${row.patientNumber} · ${row.identifier.maskedValue}`
                : row.patientNumber,
            section: 'Patients' as const,
        }));
        patientState.value = 'idle';
    } catch (error) {
        if (!(error instanceof DOMException && error.name === 'AbortError')) {
            patients.value = [];
            patientState.value = 'failed';
        }
    }
};

const searchBilling = async (text: string) => {
    billingRequest?.abort();

    if (!props.billingSearch || !billingSearchable(text)) {
        billing.value = [];
        billingState.value = 'idle';

        return;
    }

    const controller = new AbortController();
    billingRequest = controller;
    billingState.value = 'searching';

    try {
        const response = await fetch('/billing-search', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            signal: controller.signal,
            body: JSON.stringify({ query: text.trim() }),
        });

        if (!response.ok) {
            throw new Error('billing search failed');
        }

        const rows = (await response.json()) as BillingRows;

        if (controller !== billingRequest) {
            return;
        }

        billing.value = [
            ...rows.bills.map((row) => ({
                title: row.patientName,
                href: row.href,
                group: row.coverage,
                section: 'Bills' as const,
                detail: `${row.invoiceNumber} · ${row.visitNumber}`,
                status: row.status,
            })),
            ...rows.claims.map((row) => ({
                title: row.patientName,
                href: row.href,
                group: row.panelName,
                section: 'Claims' as const,
                detail: `Claim ${row.claimNo} · ${row.invoiceNumber}`,
                status: row.status,
            })),
        ];
        billingState.value = 'idle';
    } catch {
        if (controller === billingRequest && !controller.signal.aborted) {
            billing.value = [];
            billingState.value = 'failed';
        }
    }
};

watch(query, (text) => {
    chosen.value = 0;
    clearTimeout(patientTimer);
    // one request after typing pauses (the endpoint allows 60 a minute)
    patientTimer = setTimeout(() => {
        searchPatients(text);
        searchBilling(text);
    }, 300);
});
watch(open, (isOpen) => {
    if (isOpen) {
        query.value = '';
        chosen.value = 0;
    } else {
        clearTimeout(patientTimer);
        patientRequest?.abort();
        patients.value = [];
        patientState.value = 'idle';
        billingRequest?.abort();
        billing.value = [];
        billingState.value = 'idle';
    }
});

const go = (href: string) => {
    open.value = false;
    router.visit(href, { viewTransition: true });
};

const move = (step: number) => {
    const count = results.value.length;

    if (count === 0) {
        return;
    }

    chosen.value = (chosen.value + step + count) % count;
    nextTick(() =>
        list.value
            ?.querySelector<HTMLElement>(`[data-index="${chosen.value}"]`)
            ?.scrollIntoView({ block: 'nearest' }),
    );
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        move(1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        move(-1);
    } else if (event.key === 'Enter') {
        const entry = results.value[chosen.value];

        if (entry) {
            event.preventDefault();
            go(entry.href);
        }
    }
};

const onShortcut = (event: KeyboardEvent) => {
    if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        open.value = !open.value;
    }
};
onMounted(() => window.addEventListener('keydown', onShortcut));
onBeforeUnmount(() => window.removeEventListener('keydown', onShortcut));

const onOpenAutoFocus = (event: Event) => {
    event.preventDefault();
    input.value?.focus();
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="top-[12%] max-w-[calc(100%-2rem)] translate-y-0 gap-0 overflow-hidden rounded-[22px] border-0 p-0 shadow-2xl sm:max-w-xl dark:ring-1 dark:ring-white/10"
            :show-close-button="false"
            data-test="quick-search"
            @open-auto-focus="onOpenAutoFocus"
        >
            <DialogTitle class="sr-only">Quick search</DialogTitle>
            <DialogDescription class="sr-only">
                Type to find a page, a patient, a bill or a claim, then press
                Enter to open it.
            </DialogDescription>
            <div class="p-3">
                <label class="relative block">
                    <span class="sr-only">{{
                        billingSearch
                            ? 'Search pages, bills and claims'
                            : patientSearch
                              ? 'Search pages and patients'
                              : 'Search pages'
                    }}</span>
                    <Search
                        class="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <input
                        ref="input"
                        v-model="query"
                        type="search"
                        autocomplete="off"
                        spellcheck="false"
                        :placeholder="placeholder"
                        class="h-12 w-full rounded-full border bg-background pr-4 pl-11 text-[15px] outline-none placeholder:text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring"
                        role="combobox"
                        aria-autocomplete="list"
                        aria-controls="quick-search-results"
                        :aria-expanded="results.length > 0"
                        :aria-activedescendant="
                            results.length
                                ? `quick-search-${chosen}`
                                : undefined
                        "
                        @keydown="onKeydown"
                    />
                </label>
            </div>
            <ul
                v-if="results.length"
                id="quick-search-results"
                ref="list"
                role="listbox"
                aria-label="Results"
                class="max-h-[min(60vh,420px)] overflow-y-auto px-2 pb-2"
            >
                <template v-for="(entry, index) in results" :key="entry.href">
                    <li
                        v-if="
                            results.length > pages.length &&
                            entry.section !== results[index - 1]?.section
                        "
                        role="presentation"
                        class="px-3 pt-2 pb-1 text-[13px] font-medium text-muted-foreground"
                    >
                        {{ entry.section }}
                    </li>
                    <li
                        :id="`quick-search-${index}`"
                        :data-index="index"
                        role="option"
                        :aria-selected="index === chosen"
                        class="flex min-h-11 cursor-pointer items-center gap-3 rounded-[10px] px-3 py-1 text-sm"
                        :class="
                            index === chosen
                                ? 'row-chosen font-semibold'
                                : 'hover:bg-muted/60'
                        "
                        @mousemove="chosen = index"
                        @click="go(entry.href)"
                    >
                        <span class="min-w-0 flex-1"
                            ><span class="block truncate">{{
                                entry.title
                            }}</span
                            ><span
                                v-if="entry.detail"
                                class="block truncate text-[13px] font-normal text-muted-foreground"
                                >{{ entry.detail }}</span
                            ><span
                                v-if="entry.detail"
                                class="block truncate text-[13px] font-normal text-muted-foreground sm:hidden"
                                >{{ entry.group }}</span
                            ></span
                        >
                        <span
                            class="max-w-[45%] shrink-0 truncate text-[13px] font-normal text-muted-foreground"
                            :class="entry.detail ? 'max-sm:hidden' : ''"
                            >{{ entry.group }}</span
                        >
                        <StatusBadge
                            v-if="entry.status"
                            :status="entry.status"
                        />
                    </li>
                </template>
            </ul>
            <p
                v-else-if="!searching && !failed.length"
                class="px-5 pt-1 pb-5 text-sm text-muted-foreground"
                role="status"
            >
                Nothing matches "{{ query.trim() }}". Try another word.
            </p>
            <p
                v-if="searching || failed.length"
                class="px-5 pb-3 text-[13px] text-muted-foreground"
                role="status"
            >
                {{
                    searching
                        ? 'Searching…'
                        : `${failed.join(' and ')} could not be completed. Try again.`
                }}
            </p>
            <p
                class="hidden border-t px-5 py-2.5 text-[12px] text-muted-foreground sm:block"
            >
                ↑ ↓ to move · Enter to open · Esc to close · Ctrl K or ⌘ K opens
                this from any page
            </p>
        </DialogContent>
    </Dialog>
</template>

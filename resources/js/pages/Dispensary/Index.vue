<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    ChevronDown,
    Eye,
    Info,
    Printer,
    Search,
    TriangleAlert,
} from '@lucide/vue';
import { computed, nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { ActionLink } from '@/components/ui/action-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import { waitingTone, waitingToneDescription } from '@/lib/waiting-time';
import type { WaitingTone } from '@/lib/waiting-time';

/**
 * DSP-27 (owner, 25 Nov 2026, Clean Look gap list B1 and B2): the branch's Dispensary list in three status tabs with
 * counts. Read only: each row opens its case, where the work happens. Done today offers the label reprint.
 */
type Tab = 'prepare' | 'check' | 'done';
type Row = {
    publicId: string;
    queueNumber: string | null;
    patientName: string;
    patientNumber: string;
    visitNumber: string;
    caseType: 'consultation' | 'otc';
    status: string;
    doctorName: string | null;
    medicineCount: number;
    receivedAt: string;
    waitingMinutes: number | null;
    completedAt: string | null;
    caseUrl: string;
    labelUrl: string | null;
    labelAction: 'reprint' | 'view' | null;
    // CL3: read-only row details (how the patient came, allergies, medicines given on the latest handoff).
    details?: {
        allergyStatus: string;
        allergies: string[];
        items: Array<{
            name: string;
            quantity: string | null;
            unit: string | null;
        }>;
    };
};

const props = defineProps<{
    list: {
        branchName: string;
        tab: Tab;
        search: string;
        type?: '' | 'consultation' | 'otc';
        doctor?: string;
        doctors?: Array<{ id: string; name: string }>;
        counts: Record<Tab, number>;
        canPrintLabels: boolean;
        rows: Row[];
        total: number;
        page: number;
        lastPage: number;
    };
}>();

const tabs = computed(() => [
    { value: 'prepare', label: 'To prepare', count: props.list.counts.prepare },
    {
        value: 'check',
        label: "Waiting for doctor's check",
        count: props.list.counts.check,
    },
    { value: 'done', label: 'Done today', count: props.list.counts.done },
]);
const search = ref(props.list.search);

const visit = (params: {
    tab?: Tab;
    page?: number;
    search?: string;
    type?: string;
    doctor?: string;
}) =>
    router.get(
        '/dispensary',
        {
            tab: params.tab ?? props.list.tab,
            page: params.page ?? 1,
            search: (params.search ?? props.list.search) || undefined,
            type: (params.type ?? props.list.type) || undefined,
            doctor: (params.doctor ?? props.list.doctor) || undefined,
        },
        { preserveScroll: params.page === undefined, preserveState: true },
    );
// CL3 (demo Pharmacy): Type and Doctor narrow the rows like the search; the tab counts stay whole.
const typeOptions = [
    { value: '', label: 'All types' },
    { value: 'consultation', label: 'Consultation (A)' },
    { value: 'otc', label: 'Medicine only (B)' },
];
const doctorOptions = computed(() => [
    { value: '', label: 'All doctors' },
    ...(props.list.doctors ?? []).map((d) => ({ value: d.id, label: d.name })),
]);
const selectType = (value: string | number) => visit({ type: String(value) });
const selectDoctor = (value: string | number) =>
    visit({ doctor: String(value) });
const filtered = computed(() => !!(props.list.type || props.list.doctor));
// CL3: one row's details open at a time; the state is only in the browser.
const openRow = ref<string | null>(null);
const toggleRow = (id: string) =>
    (openRow.value = openRow.value === id ? null : id);
const allergyText = (row: Row) => {
    const details = row.details;

    if (!details || details.allergyStatus === 'unknown') {
        return 'Not recorded';
    }

    if (details.allergyStatus === 'no_known_allergies') {
        return 'None known';
    }

    return details.allergies.length
        ? `Allergy: ${details.allergies.join(', ')}`
        : 'Has allergies';
};
// CL3 (Daniel): an allergy reads as a warning (icon and words), as on the case page.
const hasAllergy = (row: Row) => row.details?.allergyStatus === 'has_allergies';
const itemText = (item: {
    name: string;
    quantity: string | null;
    unit: string | null;
}) =>
    item.quantity
        ? `${item.name} × ${item.quantity}${item.unit ? ` ${item.unit}` : ''}`
        : item.name;
const selectTab = (value: string) => visit({ tab: value as Tab });
const submitSearch = () => visit({ search: search.value.trim() });

const medicines = (n: number) => (n === 1 ? '1 medicine' : `${n} medicines`);
const from = (row: Row) =>
    row.caseType === 'otc' ? 'Medicine only' : (row.doctorName ?? 'Doctor');
const waiting = (row: Row) => {
    const minutes = row.waitingMinutes;

    if (minutes === null) {
        return '';
    }

    if (minutes < 1) {
        return 'Just now';
    }

    if (minutes < 60) {
        return `Waiting ${minutes} min`;
    }

    if (minutes < 24 * 60) {
        return `Waiting ${Math.floor(minutes / 60)} h ${minutes % 60} min`;
    }

    const days = Math.floor(minutes / (24 * 60));

    return `Waiting ${days} ${days === 1 ? 'day' : 'days'}`;
};
// Q-1 (Daniel): the same limits and tones as the queue boards, with a dot and words, never colour alone.
const toneClass = (tone: WaitingTone) =>
    ({
        normal: 'text-muted-foreground',
        amber: 'font-medium text-warning-strong',
        red: 'font-semibold text-destructive',
    })[tone];
const tone = (row: Row) => waitingTone(row.waitingMinutes);
const emptyText = computed(
    () =>
        ({
            prepare: 'No case is waiting to be prepared.',
            check: "No case is waiting for the doctor's check.",
            done: 'No case has been completed today.',
        })[props.list.tab],
);

// The list refreshes itself every 15 seconds while the tab is visible, as the Registration board does.
let timer: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    // DD-30: a tab chosen from the address (for example Done today) is scrolled into view on a phone.
    void nextTick(() =>
        document
            .querySelector<HTMLElement>('[role="tab"][aria-selected="true"]')
            ?.scrollIntoView?.({ block: 'nearest', inline: 'nearest' }),
    );
    timer = setInterval(() => {
        if (document.visibilityState === 'visible') {
            router.reload({ only: ['list'] });
        }
    }, 15000);
});
onBeforeUnmount(() => timer && clearInterval(timer));
</script>

<template>
    <Head title="Dispensary" />
    <main
        class="mx-auto flex w-full max-w-7xl min-w-0 flex-col gap-4 px-4 py-6 md:px-6"
    >
        <PageHeader title="Dispensary" :description="list.branchName" />

        <OperationalTabs
            :model-value="list.tab"
            label="Dispensary cases by status"
            :tabs="tabs"
            @update:model-value="selectTab"
        />

        <div
            role="group"
            aria-label="Case counts"
            class="grid grid-cols-3 gap-3"
            data-testid="dispensary-tiles"
        >
            <button
                v-for="tile in tabs"
                :key="tile.value"
                type="button"
                class="flex min-h-11 flex-col items-start gap-1 rounded-xl border bg-card px-3 py-3 text-left shadow-card transition-colors outline-none hover:bg-muted/60 focus-visible:ring-2 focus-visible:ring-ring sm:px-5 sm:py-4"
                :class="
                    list.tab === tile.value &&
                    'border-primary ring-1 ring-primary'
                "
                :aria-pressed="list.tab === tile.value ? 'true' : 'false'"
                @click="selectTab(tile.value)"
            >
                <span
                    class="text-2xl font-semibold tabular-nums sm:text-[28px]"
                    >{{ tile.count }}</span
                >
                <span class="text-xs text-muted-foreground sm:text-[13px]">{{
                    tile.label
                }}</span>
            </button>
        </div>

        <Alert
            v-if="list.tab === 'check'"
            class="text-sm"
            data-testid="dispensary-check-note"
        >
            <Info aria-hidden="true" />
            <AlertDescription class="text-sm text-foreground">
                The doctor checks these on the consultation page. Do not hand
                over the medicine until the doctor has checked it.
            </AlertDescription>
        </Alert>

        <div
            class="rounded-xl border bg-card p-3 shadow-card"
            data-testid="dispensary-toolbar"
        >
            <form
                class="flex max-w-md gap-2"
                role="search"
                @submit.prevent="submitSearch"
            >
                <label for="dispensary-search" class="sr-only"
                    >Search patient name, KP number or visit number</label
                >
                <Input
                    id="dispensary-search"
                    v-model="search"
                    type="search"
                    placeholder="Name, KP or visit no."
                    class="max-lg:min-h-11"
                />
                <Button type="submit" variant="outline" class="max-lg:min-h-11">
                    <Search class="size-4" aria-hidden="true" />Search
                </Button>
            </form>
            <div
                class="mt-2 grid grid-cols-2 gap-2 sm:flex sm:max-w-xl"
                data-testid="dispensary-filters"
            >
                <OperationalSelect
                    :model-value="list.type ?? ''"
                    label="Type"
                    :options="typeOptions"
                    trigger-class="min-h-9 sm:w-52 max-lg:min-h-11"
                    @update:model-value="selectType"
                />
                <OperationalSelect
                    :model-value="list.doctor ?? ''"
                    label="Doctor"
                    :options="doctorOptions"
                    trigger-class="min-h-9 sm:w-52 max-lg:min-h-11"
                    @update:model-value="selectDoctor"
                />
            </div>
        </div>

        <EmptyState
            v-if="list.rows.length === 0"
            :title="list.search || filtered ? 'No match' : 'Nothing here'"
            :description="
                list.search
                    ? `No case matches “${list.search}” in this tab.`
                    : filtered
                      ? 'No case in this tab matches the filters.'
                      : emptyText
            "
        />

        <template v-else>
            <div class="hidden md:block">
                <OperationalTable
                    label="Dispensary cases"
                    :columns="6"
                    min-width="820px"
                >
                    <template #head>
                        <tr>
                            <th scope="col">No.</th>
                            <th scope="col">Patient</th>
                            <th scope="col">Items</th>
                            <th scope="col">From</th>
                            <th scope="col" class="text-right">
                                {{
                                    list.tab === 'done'
                                        ? 'Completed'
                                        : 'Received'
                                }}
                            </th>
                            <th scope="col" class="text-right">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <template v-for="row in list.rows" :key="row.publicId">
                            <tr data-testid="dispensary-list-row">
                                <td class="font-mono whitespace-nowrap">
                                    {{ row.queueNumber ?? '—' }}
                                </td>
                                <td>
                                    <span
                                        class="block font-medium text-foreground"
                                        >{{ row.patientName }}</span
                                    >
                                    <span
                                        class="block font-mono text-xs text-muted-foreground"
                                        >{{ row.patientNumber }} ·
                                        {{ row.visitNumber }}</span
                                    >
                                </td>
                                <td class="whitespace-nowrap">
                                    {{ medicines(row.medicineCount) }}
                                </td>
                                <td>{{ from(row) }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <span class="block tabular-nums">{{
                                        row.completedAt ?? row.receivedAt
                                    }}</span>
                                    <span
                                        v-if="row.waitingMinutes !== null"
                                        class="inline-flex items-center gap-1.5 text-xs"
                                        :class="toneClass(tone(row))"
                                        data-testid="dispensary-waiting"
                                        ><span
                                            v-if="tone(row) !== 'normal'"
                                            class="size-1.5 rounded-full bg-current"
                                            aria-hidden="true"
                                        ></span
                                        >{{ waiting(row)
                                        }}<span
                                            v-if="
                                                waitingToneDescription(
                                                    tone(row),
                                                )
                                            "
                                            class="sr-only"
                                        >
                                            ({{
                                                waitingToneDescription(
                                                    tone(row),
                                                )
                                            }})</span
                                        ></span
                                    >
                                </td>
                                <td class="text-right">
                                    <div class="flex justify-end gap-2">
                                        <Button
                                            v-if="row.labelUrl"
                                            as-child
                                            variant="outline"
                                            size="sm"
                                            class="max-lg:min-h-11"
                                            ><a
                                                :href="row.labelUrl"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                data-testid="dispensary-list-labels"
                                                :aria-label="`${row.labelAction === 'reprint' ? 'Reprint labels' : 'View labels'} for ${row.patientName}, ${row.visitNumber} (opens in a new tab)`"
                                            >
                                                <Printer
                                                    v-if="
                                                        row.labelAction ===
                                                        'reprint'
                                                    "
                                                    class="size-4"
                                                    aria-hidden="true"
                                                /><Eye
                                                    v-else
                                                    class="size-4"
                                                    aria-hidden="true"
                                                />{{
                                                    row.labelAction ===
                                                    'reprint'
                                                        ? 'Reprint labels'
                                                        : 'View labels'
                                                }}</a
                                            ></Button
                                        >
                                        <ActionLink
                                            :href="row.caseUrl"
                                            variant="outline"
                                            size="sm"
                                            class="max-lg:min-h-11"
                                            :aria-label="`Open case for ${row.patientName}, ${row.visitNumber}`"
                                            >Open case</ActionLink
                                        >
                                        <Button
                                            v-if="row.details"
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            class="max-lg:min-h-11 max-lg:min-w-11"
                                            :aria-expanded="
                                                openRow === row.publicId
                                            "
                                            :aria-controls="
                                                openRow === row.publicId
                                                    ? `details-${row.publicId}`
                                                    : undefined
                                            "
                                            :aria-label="`Details for ${row.patientName}, ${row.visitNumber}`"
                                            data-testid="dispensary-row-toggle"
                                            @click="toggleRow(row.publicId)"
                                            ><ChevronDown
                                                class="size-4 transition-transform"
                                                :class="
                                                    openRow === row.publicId &&
                                                    'rotate-180'
                                                "
                                                aria-hidden="true"
                                        /></Button>
                                    </div>
                                </td>
                            </tr>
                            <tr
                                v-if="row.details && openRow === row.publicId"
                                :id="`details-${row.publicId}`"
                                data-testid="dispensary-row-details"
                            >
                                <td colspan="6" class="bg-muted/40">
                                    <dl
                                        class="grid gap-x-6 gap-y-1 text-[13px] sm:grid-cols-[auto_minmax(0,1fr)]"
                                    >
                                        <dt class="text-muted-foreground">
                                            Visit
                                        </dt>
                                        <dd>
                                            {{
                                                row.caseType === 'otc'
                                                    ? 'Medicine only (OTC)'
                                                    : 'Consultation'
                                            }}
                                        </dd>
                                        <dt class="text-muted-foreground">
                                            Allergies
                                        </dt>
                                        <dd
                                            :class="
                                                hasAllergy(row) &&
                                                'inline-flex items-center gap-1.5 font-medium text-warning-strong'
                                            "
                                        >
                                            <TriangleAlert
                                                v-if="hasAllergy(row)"
                                                class="size-4 shrink-0"
                                                aria-hidden="true"
                                            />{{ allergyText(row) }}
                                        </dd>
                                        <dt class="text-muted-foreground">
                                            Items
                                        </dt>
                                        <dd>
                                            {{
                                                row.details.items
                                                    .map(itemText)
                                                    .join(' · ') || '—'
                                            }}
                                        </dd>
                                    </dl>
                                </td>
                            </tr>
                        </template>
                    </template>
                </OperationalTable>
            </div>

            <ul
                class="flex flex-col gap-3 md:hidden"
                aria-label="Dispensary cases"
            >
                <li
                    v-for="row in list.rows"
                    :key="row.publicId"
                    class="rounded-xl border bg-card p-4 text-sm"
                    data-testid="dispensary-list-card"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-medium text-foreground">
                                <span class="mr-2 font-mono">{{
                                    row.queueNumber ?? '—'
                                }}</span
                                >{{ row.patientName }}
                            </p>
                            <p class="font-mono text-xs text-muted-foreground">
                                {{ row.patientNumber }} · {{ row.visitNumber }}
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1.5 text-xs"
                            :class="
                                row.completedAt
                                    ? 'text-muted-foreground'
                                    : toneClass(tone(row))
                            "
                            ><span
                                v-if="
                                    !row.completedAt && tone(row) !== 'normal'
                                "
                                class="size-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            ></span
                            >{{ row.completedAt ?? waiting(row)
                            }}<span
                                v-if="
                                    !row.completedAt &&
                                    waitingToneDescription(tone(row))
                                "
                                class="sr-only"
                            >
                                ({{ waitingToneDescription(tone(row)) }})</span
                            ></span
                        >
                    </div>
                    <p class="mt-2 text-muted-foreground">
                        {{ medicines(row.medicineCount) }} · {{ from(row) }}
                    </p>
                    <details
                        v-if="row.details"
                        class="group mt-2"
                        data-testid="dispensary-card-details"
                    >
                        <summary
                            class="flex min-h-11 cursor-pointer list-none items-center gap-1 rounded-md font-medium text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                        >
                            Details<ChevronDown
                                class="size-4 transition-transform group-open:rotate-180"
                                aria-hidden="true"
                            />
                        </summary>
                        <dl
                            class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1 text-[13px]"
                        >
                            <dt class="text-muted-foreground">Visit</dt>
                            <dd>
                                {{
                                    row.caseType === 'otc'
                                        ? 'Medicine only (OTC)'
                                        : 'Consultation'
                                }}
                            </dd>
                            <dt class="text-muted-foreground">Allergies</dt>
                            <dd
                                :class="
                                    hasAllergy(row) &&
                                    'inline-flex items-center gap-1.5 font-medium text-warning-strong'
                                "
                            >
                                <TriangleAlert
                                    v-if="hasAllergy(row)"
                                    class="size-4 shrink-0"
                                    aria-hidden="true"
                                />{{ allergyText(row) }}
                            </dd>
                            <dt class="text-muted-foreground">Items</dt>
                            <dd>
                                {{
                                    row.details.items
                                        .map(itemText)
                                        .join(' · ') || '—'
                                }}
                            </dd>
                        </dl>
                    </details>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <ActionLink
                            :href="row.caseUrl"
                            variant="outline"
                            size="sm"
                            class="min-h-11"
                            :aria-label="`Open case for ${row.patientName}, ${row.visitNumber}`"
                            >Open case</ActionLink
                        >
                        <Button
                            v-if="row.labelUrl"
                            as-child
                            variant="outline"
                            size="sm"
                            class="min-h-11"
                            ><a
                                :href="row.labelUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                ><Printer
                                    v-if="row.labelAction === 'reprint'"
                                    class="size-4"
                                    aria-hidden="true"
                                /><Eye
                                    v-else
                                    class="size-4"
                                    aria-hidden="true"
                                />{{
                                    row.labelAction === 'reprint'
                                        ? 'Reprint labels'
                                        : 'View labels'
                                }}<span class="sr-only">
                                    (opens in a new tab)</span
                                ></a
                            ></Button
                        >
                    </div>
                </li>
            </ul>

            <CompactPagination
                :current-page="list.page"
                :last-page="list.lastPage"
                :total="list.total"
                @change="(page: number) => visit({ page })"
            />
        </template>
    </main>
</template>

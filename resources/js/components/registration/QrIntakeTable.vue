<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { ChevronDown, RefreshCw } from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { DisclosureText } from '@/components/ui/disclosure';
import { CompactPagination } from '@/components/ui/pagination';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import { openRow } from '@/composables/useRowLink';
import { formatDateTime, formatElapsedMinutes } from '@/lib/presentation';

type QrIntakeItem = {
    publicId: string;
    status: string;
    displayStatus:
        'pending' | 'reviewed' | 'rejected' | 'expired' | 'data_purged';
    submissionType: 'patient' | 'guardian';
    submittedAt: string;
    expiresAt: string;
    lockVersion: number;
    canVerify: boolean;
    visitUrl: string | null;
    summary: {
        name: string;
        age: number | null;
        purpose: string | null;
        complaint: string | null;
        duration: string | null;
    } | null;
};

function verifyLabel(item: QrIntakeItem): string {
    return `Verify ${item.summary?.name ?? 'intake'}`;
}

const props = defineProps<{
    branch: { id: number; code: string; name: string };
    items: QrIntakeItem[];
    history: { total: number; currentPage: number; lastPage: number };
    /** Redesign round 2 (owner, 9 Dec 2026, layout B): Register visit sits at the end of this tab's island. */
    canCreate?: boolean;
}>();

defineEmits<{
    'history-page-change': [page: number];
}>();

const purposeLabel: Record<string, string> = {
    doctor_illness: 'See a doctor / illness',
    pregnancy_check: 'Pregnancy check',
    scan: 'Scan',
    vaccination: 'Vaccination',
    medical_checkup: 'Medical check-up',
    procedure: 'Procedure',
    other: 'Other',
};
const statusLabel: Record<QrIntakeItem['displayStatus'], string> = {
    pending: 'Pending',
    reviewed: 'Reviewed',
    rejected: 'Rejected',
    expired: 'Expired',
    data_purged: 'Data Purged',
};
// A waiting form says where it stands: nobody has opened it, a colleague is checking it, or the patient was asked to fix it.
const waitingLabel: Record<string, string> = {
    pending: 'New',
    under_review: 'Being checked',
    correction_required: 'Asked to fix',
};
const statusClass: Record<QrIntakeItem['displayStatus'], string> = {
    pending: 'border-warning/25 bg-warning/10 text-warning-strong',
    reviewed: 'border-brand/25 bg-brand/10 text-brand-strong',
    rejected: 'border-destructive/25 bg-destructive/10 text-destructive',
    expired: 'border-border text-muted-foreground',
    data_purged: 'border-border text-muted-foreground',
};
const chipLabel = (item: QrIntakeItem) =>
    item.displayStatus === 'pending'
        ? (waitingLabel[item.status] ?? statusLabel.pending)
        : statusLabel[item.displayStatus];
const purpose = (item: QrIntakeItem) =>
    item.summary
        ? (purposeLabel[item.summary.purpose ?? ''] ?? 'Not stated')
        : null;
const reasonNote = (item: QrIntakeItem) =>
    [purpose(item), item.summary?.duration].filter(Boolean).join(' · ');
const who = (item: QrIntakeItem) =>
    item.summary
        ? `${item.summary.age ?? '—'} years · ${item.submissionType === 'guardian' ? 'Guardian' : 'Patient'}`
        : '';

// The clock moves every 30 seconds so the time waiting stays current while the tab is open.
const now = ref(Date.now());
const minutesWaiting = (item: QrIntakeItem) =>
    (now.value - new Date(item.submittedAt).getTime()) / 60000;
const waitLabel = (item: QrIntakeItem) => {
    const minutes = minutesWaiting(item);

    return minutes < 1 ? 'Now' : formatElapsedMinutes(minutes);
};
const longWait = (item: QrIntakeItem) => minutesWaiting(item) >= 30;
const klDay = (time: number) =>
    new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Kuala_Lumpur' }).format(
        time,
    );
// Today's forms show the clock time only; older ones keep the full date.
const timeLabel = (item: QrIntakeItem) => {
    const submitted = new Date(item.submittedAt).getTime();

    if (Number.isNaN(submitted) || klDay(submitted) !== klDay(now.value)) {
        return formatDateTime(item.submittedAt);
    }

    return new Intl.DateTimeFormat('en-MY', {
        hour: 'numeric',
        minute: '2-digit',
        hour12: true,
        timeZone: 'Asia/Kuala_Lumpur',
    })
        .format(submitted)
        .replace(/\b(am|pm)\b/gi, (period) => period.toUpperCase());
};

// The pending/under_review/correction_required queue is always shown in full,
// FIFO order — it is never paginated. Only the reviewed/rejected/expired
// history tier is (R1-05); `history` describes that tier's page only.
const pendingItems = computed(() =>
    props.items.filter((item) => item.displayStatus === 'pending'),
);
const historyItems = computed(() =>
    props.items.filter((item) => item.displayStatus !== 'pending'),
);
// History folds away under the waiting list; it starts open when nothing is waiting.
const showHistory = ref(pendingItems.value.length === 0);

// Filter chips replace the old tiles: each counts the waiting forms in that state and narrows the list to them.
const filter = ref<'all' | 'pending' | 'under_review' | 'correction_required'>(
    'all',
);
const filters = computed(() => [
    { value: 'all' as const, label: 'All', count: pendingItems.value.length },
    ...(['pending', 'under_review', 'correction_required'] as const).map(
        (value) => ({
            value,
            label: waitingLabel[value],
            count: pendingItems.value.filter((item) => item.status === value)
                .length,
        }),
    ),
]);
const shownItems = computed(() =>
    filter.value === 'all'
        ? pendingItems.value
        : pendingItems.value.filter((item) => item.status === filter.value),
);
const oldestToVerify = computed(() =>
    pendingItems.value.find((item) => item.canVerify),
);
// The waiting list is oldest first (FIFO), so its first form is the one waiting longest.
const oldestLabel = computed(() =>
    pendingItems.value[0]
        ? waitLabel(pendingItems.value[0]) === 'Now'
            ? 'Oldest sent just now'
            : `Oldest waiting ${waitLabel(pendingItems.value[0])}`
        : 'No forms waiting',
);

// The list refreshes itself every 15 seconds while the tab is visible, so a new online check-in shows without a reload.
const updatedAt = ref(Date.now());
const updatedLabel = computed(() => {
    const minutes = Math.floor((now.value - updatedAt.value) / 60000);

    return minutes < 1 ? 'Updated just now' : `Updated ${minutes} min ago`;
});
let refreshing = false;
const refresh = () => {
    if (refreshing || document.hidden) {
        return;
    }

    refreshing = true;
    router.reload({
        only: ['qrIntakes'],
        showProgress: false,
        onFinish: () => (refreshing = false),
    });
};
// A form that arrives after the tab was opened is marked "Just in" for two minutes.
const firstSeen = new Map<string, number>(
    props.items.map((item) => [item.publicId, 0]),
);
// Owner, 9 Dec 2026: the whole row opens what its button opens (Verify, else View Visit).
const rowHref = (item: QrIntakeItem) =>
    item.canVerify ? `/registration-review/${item.publicId}` : item.visitUrl;
const justIn = (item: QrIntakeItem) =>
    (firstSeen.get(item.publicId) ?? 0) > now.value - 120_000;
watch(
    () => props.items,
    (items) => {
        updatedAt.value = Date.now();
        now.value = updatedAt.value;

        for (const item of items) {
            if (!firstSeen.has(item.publicId)) {
                firstSeen.set(item.publicId, updatedAt.value);
            }
        }
    },
);

let clock: ReturnType<typeof setInterval> | undefined;
let poll: ReturnType<typeof setInterval> | undefined;
onMounted(() => {
    clock = setInterval(() => (now.value = Date.now()), 30_000);
    poll = setInterval(refresh, 15_000);
});
onBeforeUnmount(() => {
    clearInterval(clock);
    clearInterval(poll);
});
</script>

<template>
    <!-- Layout B (owner, 7 Dec 2026): filter chips, a self-refreshing table led by the time waiting, history folded away. -->
    <div class="flex min-w-0 flex-col gap-3">
        <p class="text-[13px] text-muted-foreground">
            Nothing is created until you accept · forms are deleted after 30
            days
        </p>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <!-- The same segmented pills as the board's status tabs (owner, 7 Dec 2026). -->
            <div
                class="min-w-0 max-sm:[mask-image:linear-gradient(to_right,#000_70%,transparent)]"
            >
                <OperationalTabs
                    class="min-w-0"
                    variant="segmented"
                    :model-value="filter"
                    label="Show waiting forms"
                    :tabs="filters"
                    @update:model-value="
                        (value) => (filter = value as typeof filter)
                    "
                />
            </div>
            <!-- Redesign round 2 (owner, 9 Dec 2026, layout B): the tab's dark island, carried up to the right end of the
                 view tabs row (every island sits there), with the oldest wait, Verify oldest and Register visit. -->
            <Teleport defer to="#registration-qr-island">
                <div
                    data-testid="qr-intake-island"
                    class="flex max-w-full flex-wrap items-center gap-x-2 gap-y-1 rounded-[26px] bg-[#1c1c1e] py-1 pr-1 pl-3.5 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 max-sm:w-full max-sm:justify-between sm:min-h-11 dark:bg-[#2c2c2e]"
                >
                    <span class="font-medium whitespace-nowrap">{{
                        oldestLabel
                    }}</span>
                    <span
                        class="inline-flex items-center gap-1.5 text-xs whitespace-nowrap text-white/60"
                        role="status"
                    >
                        <RefreshCw class="size-3.5" />{{ updatedLabel }}
                    </span>
                    <Button
                        v-if="oldestToVerify"
                        as-child
                        variant="secondary"
                        class="min-h-11 rounded-full bg-white px-4 text-[#1c1c1e] hover:bg-white/90 lg:min-h-9"
                    >
                        <Link
                            :href="`/registration-review/${oldestToVerify.publicId}`"
                            aria-label="Verify the oldest waiting form"
                            >Verify oldest</Link
                        >
                    </Button>
                    <Button
                        v-if="canCreate"
                        as-child
                        class="min-h-11 rounded-full lg:min-h-9"
                        ><Link href="/registration/create"
                            >Register visit</Link
                        ></Button
                    >
                </div>
            </Teleport>
        </div>
        <section
            class="min-w-0 overflow-hidden rounded-[14px] bg-card shadow-card"
        >
            <!-- Desktop: a table with headings, at most two lines per cell -->
            <div class="hidden md:block">
                <div
                    class="grid grid-cols-[112px_minmax(0,1fr)_minmax(0,1.4fr)_116px_92px] gap-4 border-b px-4 py-2 text-xs font-medium text-muted-foreground"
                >
                    <span>Waiting</span>
                    <span>Patient</span>
                    <span>Reason</span>
                    <span>Status</span>
                    <span class="sr-only">Action</span>
                </div>
                <div class="divide-y divide-border/60">
                    <div
                        v-for="item in shownItems"
                        :key="item.publicId"
                        class="grid min-h-[60px] grid-cols-[112px_minmax(0,1fr)_minmax(0,1.4fr)_116px_92px] items-center gap-4 px-4 py-2.5"
                        :class="[
                            justIn(item) ? 'bg-brand/5' : 'hover:bg-muted/40',
                            rowHref(item) ? 'cursor-pointer' : '',
                        ]"
                        @click="openRow($event, rowHref(item))"
                    >
                        <div class="min-w-0 tabular-nums">
                            <p
                                class="text-[15px] leading-5 font-semibold whitespace-nowrap"
                                :class="
                                    longWait(item) ? 'text-warning-strong' : ''
                                "
                            >
                                {{ waitLabel(item) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ timeLabel(item) }}
                            </p>
                        </div>
                        <div v-if="item.summary" class="min-w-0 text-[13px]">
                            <p class="flex min-w-0 items-center gap-1.5">
                                <span class="truncate font-medium">{{
                                    item.summary.name
                                }}</span>
                                <span
                                    v-if="justIn(item)"
                                    class="shrink-0 rounded-full bg-brand/10 px-1.5 text-[11px] font-medium text-brand-strong"
                                    >Just in</span
                                >
                            </p>
                            <p class="truncate text-xs text-muted-foreground">
                                {{ who(item) }}
                            </p>
                        </div>
                        <span v-else class="text-[13px] text-muted-foreground"
                            >Redacted after retention period</span
                        >
                        <div class="min-w-0 text-[13px]">
                            <DisclosureText :text="item.summary?.complaint" />
                            <p class="truncate text-xs text-muted-foreground">
                                {{ reasonNote(item) }}
                            </p>
                        </div>
                        <span>
                            <span
                                class="inline-flex rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                                :class="statusClass[item.displayStatus]"
                                >{{ chipLabel(item) }}</span
                            >
                        </span>
                        <div class="text-right">
                            <Button
                                v-if="item.canVerify"
                                as-child
                                size="sm"
                                class="h-[30px] w-full rounded-full"
                            >
                                <Link
                                    :href="`/registration-review/${item.publicId}`"
                                    :aria-label="verifyLabel(item)"
                                    >Verify</Link
                                >
                            </Button>
                            <Button
                                v-else-if="item.visitUrl"
                                as-child
                                size="sm"
                                variant="outline"
                                class="h-8"
                            >
                                <Link :href="item.visitUrl">View Visit</Link>
                            </Button>
                            <span v-else class="text-muted-foreground">—</span>
                        </div>
                    </div>
                </div>
                <p
                    v-if="items.length > 0 && shownItems.length === 0"
                    class="px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        pendingItems.length
                            ? 'No waiting forms in this filter.'
                            : 'No online check-ins are waiting.'
                    }}
                </p>
                <template v-if="history.total > 0">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 border-t bg-muted/10 px-4 py-2 text-left text-xs font-medium text-muted-foreground hover:bg-muted/20"
                        :aria-expanded="showHistory"
                        @click="showHistory = !showHistory"
                    >
                        <ChevronDown
                            class="size-4 transition-transform"
                            :class="showHistory ? 'rotate-180' : ''"
                        />
                        History · {{ history.total }} accepted, rejected or
                        expired
                    </button>
                    <div v-if="showHistory" class="divide-y divide-border/60">
                        <div
                            v-for="item in historyItems"
                            :key="item.publicId"
                            class="grid grid-cols-[112px_minmax(0,1fr)_minmax(0,1.4fr)_116px_92px] items-center gap-4 px-4 py-2.5 hover:bg-muted/40"
                            :class="rowHref(item) ? 'cursor-pointer' : ''"
                            @click="openRow($event, rowHref(item))"
                        >
                            <p
                                class="text-xs text-muted-foreground tabular-nums"
                            >
                                {{ timeLabel(item) }}
                            </p>
                            <div
                                v-if="item.summary"
                                class="min-w-0 text-[13px]"
                            >
                                <p class="truncate font-medium">
                                    {{ item.summary.name }}
                                </p>
                                <p
                                    class="truncate text-xs text-muted-foreground"
                                >
                                    {{ who(item) }}
                                </p>
                            </div>
                            <span
                                v-else
                                class="text-[13px] text-muted-foreground"
                                >Redacted after retention period</span
                            >
                            <div class="min-w-0 text-[13px]">
                                <DisclosureText
                                    :text="item.summary?.complaint"
                                />
                            </div>
                            <span>
                                <span
                                    class="inline-flex rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap"
                                    :class="statusClass[item.displayStatus]"
                                    >{{ chipLabel(item) }}</span
                                >
                            </span>
                            <div class="text-right">
                                <Button
                                    v-if="item.canVerify"
                                    as-child
                                    size="sm"
                                    class="h-8"
                                >
                                    <Link
                                        :href="`/registration-review/${item.publicId}`"
                                        :aria-label="verifyLabel(item)"
                                        >Verify</Link
                                    >
                                </Button>
                                <Button
                                    v-else-if="item.visitUrl"
                                    as-child
                                    size="sm"
                                    variant="outline"
                                    class="h-8"
                                >
                                    <Link :href="item.visitUrl"
                                        >View Visit</Link
                                    >
                                </Button>
                                <span v-else class="text-muted-foreground"
                                    >—</span
                                >
                            </div>
                        </div>
                    </div>
                </template>
                <p
                    v-if="items.length === 0"
                    class="px-4 py-12 text-center text-sm text-muted-foreground"
                >
                    No QR intake records are available for this branch.
                </p>
            </div>

            <!-- Mobile: stacked cards, no horizontal scroll -->
            <div class="divide-y md:hidden">
                <article
                    v-for="item in shownItems"
                    :key="item.publicId"
                    class="flex flex-col gap-2 px-3 py-3 text-sm"
                    :class="[
                        justIn(item) ? 'bg-brand/5' : '',
                        rowHref(item) ? 'cursor-pointer' : '',
                    ]"
                    @click="openRow($event, rowHref(item))"
                >
                    <div class="flex items-start gap-3">
                        <div
                            class="w-24 shrink-0 whitespace-nowrap tabular-nums"
                        >
                            <p
                                class="text-base leading-6 font-semibold"
                                :class="
                                    longWait(item) ? 'text-warning-strong' : ''
                                "
                            >
                                {{ waitLabel(item) }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ timeLabel(item) }}
                            </p>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p v-if="item.summary" class="truncate font-medium">
                                {{ item.summary.name }}
                            </p>
                            <p v-else class="text-muted-foreground">
                                Redacted after retention period
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ who(item) }}
                                <span
                                    v-if="justIn(item)"
                                    class="ml-1 rounded-full bg-brand/10 px-1.5 text-[11px] font-medium text-brand-strong"
                                    >Just in</span
                                >
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 rounded-md border px-2 py-0.5 text-xs font-medium"
                            :class="statusClass[item.displayStatus]"
                            >{{ chipLabel(item) }}</span
                        >
                    </div>
                    <DisclosureText
                        :text="item.summary?.complaint"
                        variant="clamp-2"
                    />
                    <p
                        v-if="reasonNote(item)"
                        class="text-xs text-muted-foreground"
                    >
                        {{ reasonNote(item) }}
                    </p>
                    <Button
                        v-if="item.canVerify"
                        as-child
                        size="sm"
                        class="h-9 w-full rounded-full"
                    >
                        <Link
                            :href="`/registration-review/${item.publicId}`"
                            :aria-label="verifyLabel(item)"
                            >Verify</Link
                        >
                    </Button>
                    <Button
                        v-else-if="item.visitUrl"
                        as-child
                        size="sm"
                        variant="outline"
                        class="h-9 w-full"
                    >
                        <Link :href="item.visitUrl">View Visit</Link>
                    </Button>
                </article>
                <p
                    v-if="items.length > 0 && shownItems.length === 0"
                    class="px-4 py-8 text-center text-sm text-muted-foreground"
                >
                    {{
                        pendingItems.length
                            ? 'No waiting forms in this filter.'
                            : 'No online check-ins are waiting.'
                    }}
                </p>
                <template v-if="history.total > 0">
                    <button
                        type="button"
                        class="flex w-full items-center gap-2 bg-muted/10 px-3 py-2 text-left text-xs font-medium text-muted-foreground"
                        :aria-expanded="showHistory"
                        @click="showHistory = !showHistory"
                    >
                        <ChevronDown
                            class="size-4 transition-transform"
                            :class="showHistory ? 'rotate-180' : ''"
                        />
                        History · {{ history.total }} accepted, rejected or
                        expired
                    </button>
                    <template v-if="showHistory">
                        <article
                            v-for="item in historyItems"
                            :key="item.publicId"
                            class="flex flex-col gap-1.5 px-3 py-3 text-sm"
                            :class="rowHref(item) ? 'cursor-pointer' : ''"
                            @click="openRow($event, rowHref(item))"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p
                                        v-if="item.summary"
                                        class="truncate font-medium"
                                    >
                                        {{ item.summary.name }}
                                    </p>
                                    <p v-else class="text-muted-foreground">
                                        Redacted after retention period
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{ timeLabel(item) }}
                                    </p>
                                </div>
                                <span
                                    class="inline-flex shrink-0 rounded-md border px-2 py-0.5 text-xs font-medium"
                                    :class="statusClass[item.displayStatus]"
                                    >{{ chipLabel(item) }}</span
                                >
                            </div>
                            <div
                                v-if="item.canVerify || item.visitUrl"
                                class="pt-1"
                            >
                                <Button
                                    v-if="item.canVerify"
                                    as-child
                                    size="sm"
                                    class="h-8 w-full"
                                >
                                    <Link
                                        :href="`/registration-review/${item.publicId}`"
                                        :aria-label="verifyLabel(item)"
                                        >Verify</Link
                                    >
                                </Button>
                                <Button
                                    v-else-if="item.visitUrl"
                                    as-child
                                    size="sm"
                                    variant="outline"
                                    class="h-8 w-full"
                                >
                                    <Link :href="item.visitUrl"
                                        >View Visit</Link
                                    >
                                </Button>
                            </div>
                        </article>
                    </template>
                </template>
                <p
                    v-if="items.length === 0"
                    class="px-4 py-12 text-center text-sm text-muted-foreground"
                >
                    No QR intake records are available for this branch.
                </p>
            </div>

            <div
                v-if="showHistory && history.lastPage > 1"
                class="border-t px-3 py-2"
            >
                <CompactPagination
                    :current-page="history.currentPage"
                    :last-page="history.lastPage"
                    :total="history.total"
                    @change="(page) => $emit('history-page-change', page)"
                />
            </div>
        </section>
    </div>
</template>

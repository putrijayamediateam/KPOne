<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { CompactPagination } from '@/components/ui/pagination';
import { openRow } from '@/composables/useRowLink';
import { formatDateTime } from '@/lib/presentation';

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
        coverage?: string;
    } | null;
};

function verifyLabel(item: QrIntakeItem): string {
    return `Verify ${item.summary?.name ?? 'intake'}`;
}

const props = defineProps<{
    branch: { id: number; code: string; name: string };
    items: QrIntakeItem[];
    history: { total: number; currentPage: number; lastPage: number };
}>();

defineEmits<{
    'history-page-change': [page: number];
}>();

const statusLabel: Record<QrIntakeItem['displayStatus'], string> = {
    pending: 'Waiting',
    reviewed: 'Accepted',
    rejected: 'Rejected',
    expired: 'Expired',
    data_purged: 'Data Purged',
};
// The prototype's words and chip colours (owner, 22 Dec 2026).
const waitingLabel: Record<string, string> = {
    pending: 'Waiting',
    under_review: 'Being checked',
    correction_required: 'Asked to correct',
};
const chipLabel = (item: QrIntakeItem) =>
    item.displayStatus === 'pending'
        ? (waitingLabel[item.status] ?? statusLabel.pending)
        : statusLabel[item.displayStatus];
const chipTone = (item: QrIntakeItem) =>
    item.status === 'pending'
        ? 'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-primary/20 dark:text-primary'
        : item.displayStatus === 'reviewed'
          ? 'bg-[#e3f4e8] text-[#1d6b34] dark:bg-success/20 dark:text-success'
          : item.displayStatus === 'rejected'
            ? 'bg-[#fde7e9] text-[#a3121c] dark:bg-destructive/20 dark:text-destructive'
            : item.displayStatus === 'pending'
              ? 'bg-[#fff4dc] text-[#7a4f00] dark:bg-warning/20 dark:text-warning-strong'
              : 'bg-[#ececf0] text-[#48484a] dark:bg-muted dark:text-muted-foreground';
// The clock moves every 30 seconds so the time waiting stays current while the tab is open.
const now = ref(Date.now());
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
// Rebuild page 5: one table, the waiting forms (oldest first) and then the history page.
const shownItems = computed(() => [
    ...pendingItems.value,
    ...historyItems.value,
]);
const oldestToVerify = computed(() =>
    pendingItems.value.find((item) => item.canVerify),
);
// The list refreshes itself every 15 seconds while the tab is visible, so a new online check-in shows without a reload.
const updatedAt = ref(Date.now());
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
    <!-- Rebuild page 5 (owner, 22 Dec 2026, "sama mcm prototype"): one white card, "Online Check-in Requests" with Verify
         oldest, and one table of every form (Name, Reason, Coverage, Sent at, Status, Review). It still refreshes itself. -->
    <section
        class="flex min-w-0 flex-col rounded-[18px] bg-card p-[14px] shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)]"
        data-testid="qr-intake-card"
    >
        <div class="flex flex-wrap items-start justify-between gap-2.5">
            <div>
                <h2 class="text-[15px] font-bold">Online Check-in Requests</h2>
                <p class="text-[12px] text-muted-foreground">
                    Nothing is created until you accept · forms are deleted
                    after 30 days
                </p>
            </div>
            <Link
                v-if="oldestToVerify"
                :href="`/registration-review/${oldestToVerify.publicId}`"
                aria-label="Verify the oldest waiting form"
                class="rounded-full border border-solid border-[#1d7a3a] bg-[#1d7a3a] px-3.5 py-2 text-[13px] font-bold text-white hover:bg-[#1d7a3a]/90"
                >Verify oldest</Link
            >
        </div>
        <div class="mt-2 overflow-x-auto">
            <div class="min-w-[640px]">
                <div
                    class="grid grid-cols-[1.6fr_1.3fr_0.9fr_0.8fr_1.2fr_0.7fr] gap-2 px-2.5 py-2 text-[12px] font-semibold text-muted-foreground"
                >
                    <span>Name</span>
                    <span>Reason</span>
                    <span>Coverage</span>
                    <span>Sent at</span>
                    <span>Status</span>
                    <span class="sr-only">Action</span>
                </div>
                <div
                    v-for="item in shownItems"
                    :key="item.publicId"
                    class="grid grid-cols-[1.6fr_1.3fr_0.9fr_0.8fr_1.2fr_0.7fr] items-center gap-2 border-t border-black/[0.07] p-2.5 text-[14px] dark:border-white/10"
                    :class="
                        rowHref(item) ? 'cursor-pointer hover:bg-muted/40' : ''
                    "
                    @click="openRow($event, rowHref(item))"
                >
                    <span class="min-w-0 truncate font-bold">{{
                        item.summary?.name ?? 'Redacted after retention period'
                    }}</span>
                    <span class="min-w-0">
                        <span
                            v-if="justIn(item)"
                            class="rounded-full bg-[#e8f0fe] px-[9px] py-0.5 text-[12px] font-bold text-[#1a4fa0] dark:bg-primary/20 dark:text-primary"
                            >Just in</span
                        >
                        <span
                            v-else
                            class="line-clamp-2"
                            :title="item.summary?.complaint ?? undefined"
                            >{{ item.summary?.complaint ?? '—' }}</span
                        >
                    </span>
                    <span class="min-w-0 truncate">{{
                        item.summary?.coverage ?? '—'
                    }}</span>
                    <span class="tabular-nums">{{ timeLabel(item) }}</span>
                    <span>
                        <span
                            class="rounded-full px-[9px] py-0.5 text-[12px] font-bold whitespace-nowrap"
                            :class="chipTone(item)"
                            >{{ chipLabel(item) }}</span
                        >
                    </span>
                    <span class="text-right">
                        <Link
                            v-if="item.canVerify"
                            :href="`/registration-review/${item.publicId}`"
                            :aria-label="verifyLabel(item)"
                            class="text-[13px] font-bold text-[#006ae0] dark:text-primary"
                            >Review</Link
                        >
                        <Link
                            v-else-if="item.visitUrl"
                            :href="item.visitUrl"
                            class="text-[13px] font-bold text-[#006ae0] dark:text-primary"
                            >View Visit</Link
                        >
                    </span>
                </div>
                <p
                    v-if="shownItems.length === 0"
                    class="border-t border-black/[0.07] p-5 text-center text-muted-foreground dark:border-white/10"
                >
                    No QR intake records are available for this branch.
                </p>
            </div>
        </div>
        <div v-if="history.lastPage > 1" class="mt-2 border-t pt-2">
            <CompactPagination
                :current-page="history.currentPage"
                :last-page="history.lastPage"
                :total="history.total"
                @change="(page) => $emit('history-page-change', page)"
            />
        </div>
    </section>
</template>

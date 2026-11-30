<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { DisclosureText } from '@/components/ui/disclosure';
import { CompactPagination } from '@/components/ui/pagination';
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
const statusClass: Record<QrIntakeItem['displayStatus'], string> = {
    pending: 'border-warning/25 bg-warning/10 text-warning-strong',
    reviewed: 'border-brand/25 bg-brand/10 text-brand-strong',
    rejected: 'border-destructive/25 bg-destructive/10 text-destructive',
    expired: 'border-border text-muted-foreground',
    data_purged: 'border-border text-muted-foreground',
};
const purpose = (item: QrIntakeItem) =>
    item.summary
        ? (purposeLabel[item.summary.purpose ?? ''] ?? 'Not stated')
        : null;

// The pending/under_review/correction_required queue is always shown in full,
// FIFO order — it is never paginated. Only the reviewed/rejected/expired
// history tier is (R1-05); `history` describes that tier's page only.
const pendingItems = computed(() =>
    props.items.filter((item) => item.displayStatus === 'pending'),
);
const historyItems = computed(() =>
    props.items.filter((item) => item.displayStatus !== 'pending'),
);
// Demo tiles: only what this page already holds is counted; the rest render as "—".
const oldestLabel = computed(() => {
    const times = pendingItems.value
        .map((item) => new Date(item.submittedAt).getTime())
        .filter((time) => !Number.isNaN(time));

    if (times.length === 0) {
        return '—';
    }

    const minutes = Math.max(
        0,
        Math.round((Date.now() - Math.min(...times)) / 60000),
    );

    return minutes < 60 ? `${minutes} min` : `${Math.floor(minutes / 60)} h`;
});
const tiles = computed(() => [
    { value: String(pendingItems.value.length), note: 'waiting for review' },
    { value: oldestLabel.value, note: 'oldest' },
    { value: '—', note: 'new patients' },
    {
        value: String(
            historyItems.value.filter(
                (item) => item.displayStatus === 'reviewed',
            ).length,
        ),
        note: 'accepted',
    },
]);
</script>

<template>
    <!-- Clean Look port (demo QrCheckins): a note, four tiles, the section title, then the list in a white card. -->
    <div class="flex min-w-0 flex-col gap-4">
        <p class="text-[13px] text-muted-foreground">
            Nothing is created until you accept · forms are deleted after 30
            days
        </p>
        <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
            <div
                v-for="tile in tiles"
                :key="tile.note"
                class="flex min-w-0 flex-wrap items-baseline gap-x-2 rounded-[14px] border bg-card px-4 py-3 shadow-card"
            >
                <span
                    class="text-[20px] font-semibold whitespace-nowrap tabular-nums"
                    >{{ tile.value }}</span
                >
                <span class="text-[13px] text-muted-foreground">{{
                    tile.note
                }}</span>
            </div>
        </div>
        <h2 class="text-[17px] font-semibold">Waiting for review</h2>
        <section
            class="min-w-0 overflow-hidden rounded-[14px] bg-card shadow-card"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs text-muted-foreground"
            >
                <span>{{ items.length }} QR intake records</span>
                <span
                    >{{ branch.name }} · Pending first, earliest arrival
                    first</span
                >
            </div>

            <!-- Desktop: table -->
            <div class="hidden md:block">
                <table
                    class="w-full table-fixed text-left text-[13px] leading-5"
                >
                    <thead
                        class="border-b text-[12px] font-medium text-muted-foreground"
                    >
                        <tr>
                            <th class="w-[22%] px-3 py-2">Patient</th>
                            <th class="w-[16%] px-3 py-2">Submitted</th>
                            <th class="w-[20%] px-3 py-2">
                                Purpose · Duration
                            </th>
                            <th class="w-[20%] px-3 py-2">Visit Reason</th>
                            <th class="w-[9%] px-3 py-2">Status</th>
                            <th class="w-[13%] px-3 py-2 text-right">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <template
                            v-for="item in pendingItems"
                            :key="item.publicId"
                        >
                            <tr
                                class="border-b border-border/60 hover:bg-muted/20"
                            >
                                <td class="px-3 py-2.5 align-middle">
                                    <div v-if="item.summary" class="min-w-0">
                                        <div class="truncate font-medium">
                                            {{ item.summary.name }}
                                        </div>
                                        <div
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ item.summary.age ?? '—' }} years
                                            ·
                                            {{
                                                item.submissionType ===
                                                'guardian'
                                                    ? 'Guardian'
                                                    : 'Patient'
                                            }}
                                        </div>
                                    </div>
                                    <span v-else class="text-muted-foreground"
                                        >Redacted after retention period</span
                                    >
                                </td>
                                <td
                                    class="px-3 py-2.5 align-middle tabular-nums"
                                >
                                    {{ formatDateTime(item.submittedAt) }}
                                </td>
                                <td class="px-3 py-2.5 align-middle">
                                    <span class="block">{{
                                        purpose(item) ?? '—'
                                    }}</span>
                                    <span
                                        class="block text-xs text-muted-foreground"
                                        >{{
                                            item.summary?.duration ?? '—'
                                        }}</span
                                    >
                                </td>
                                <td class="px-3 py-2.5 align-middle">
                                    <DisclosureText
                                        :text="item.summary?.complaint"
                                    />
                                </td>
                                <td class="px-3 py-2.5 align-middle">
                                    <span
                                        class="inline-flex rounded-md border px-2 py-0.5 text-xs font-medium"
                                        :class="statusClass[item.displayStatus]"
                                        >{{
                                            statusLabel[item.displayStatus]
                                        }}</span
                                    >
                                </td>
                                <td class="px-3 py-2.5 text-right align-middle">
                                    <Button
                                        v-if="item.canVerify"
                                        as-child
                                        size="sm"
                                        class="h-[30px] min-w-[84px] rounded-full"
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
                                </td>
                            </tr>
                        </template>
                        <tr
                            v-if="historyItems.length"
                            class="border-b bg-muted/10"
                        >
                            <td
                                colspan="6"
                                class="px-3 py-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                            >
                                History · reviewed, rejected and expired
                            </td>
                        </tr>
                        <tr
                            v-for="item in historyItems"
                            :key="item.publicId"
                            class="border-b border-border/60 last:border-0 hover:bg-muted/20"
                        >
                            <td class="px-3 py-2.5 align-middle">
                                <div v-if="item.summary" class="min-w-0">
                                    <div class="truncate font-medium">
                                        {{ item.summary.name }}
                                    </div>
                                    <div class="text-xs text-muted-foreground">
                                        {{ item.summary.age ?? '—' }} years ·
                                        {{
                                            item.submissionType === 'guardian'
                                                ? 'Guardian'
                                                : 'Patient'
                                        }}
                                    </div>
                                </div>
                                <span v-else class="text-muted-foreground"
                                    >Redacted after retention period</span
                                >
                            </td>
                            <td class="px-3 py-2.5 align-middle tabular-nums">
                                {{ formatDateTime(item.submittedAt) }}
                            </td>
                            <td class="px-3 py-2.5 align-middle">
                                <span class="block">{{
                                    purpose(item) ?? '—'
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ item.summary?.duration ?? '—' }}</span
                                >
                            </td>
                            <td class="px-3 py-2.5 align-middle">
                                <DisclosureText
                                    :text="item.summary?.complaint"
                                />
                            </td>
                            <td class="px-3 py-2.5 align-middle">
                                <span
                                    class="inline-flex rounded-md border px-2 py-0.5 text-xs font-medium"
                                    :class="statusClass[item.displayStatus]"
                                    >{{ statusLabel[item.displayStatus] }}</span
                                >
                            </td>
                            <td class="px-3 py-2.5 text-right align-middle">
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
                            </td>
                        </tr>
                        <tr v-if="items.length === 0">
                            <td
                                colspan="6"
                                class="px-4 py-12 text-center text-sm text-muted-foreground"
                            >
                                No QR intake records are available for this
                                branch.
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Mobile: stacked cards, no horizontal scroll -->
            <div class="divide-y md:hidden">
                <article
                    v-for="item in pendingItems"
                    :key="item.publicId"
                    class="flex flex-col gap-1.5 px-3 py-3 text-sm"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p v-if="item.summary" class="truncate font-medium">
                                {{ item.summary.name }}
                            </p>
                            <p v-else class="text-muted-foreground">
                                Redacted after retention period
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatDateTime(item.submittedAt) }}
                                <template v-if="item.summary">
                                    · {{ item.summary.age ?? '—' }} years ·
                                    {{
                                        item.submissionType === 'guardian'
                                            ? 'Guardian'
                                            : 'Patient'
                                    }}
                                </template>
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 rounded-md border px-2 py-0.5 text-xs font-medium"
                            :class="statusClass[item.displayStatus]"
                            >{{ statusLabel[item.displayStatus] }}</span
                        >
                    </div>
                    <p
                        v-if="purpose(item)"
                        class="text-xs text-muted-foreground"
                    >
                        {{ purpose(item) }}
                        <template v-if="item.summary?.duration">
                            · {{ item.summary.duration }}</template
                        >
                    </p>
                    <DisclosureText
                        :text="item.summary?.complaint"
                        variant="clamp-2"
                    />
                    <div class="pt-1">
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
                            <Link :href="item.visitUrl">View Visit</Link>
                        </Button>
                    </div>
                </article>
                <p
                    v-if="historyItems.length"
                    class="border-t bg-muted/10 px-3 py-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                >
                    History · reviewed, rejected and expired
                </p>
                <article
                    v-for="item in historyItems"
                    :key="item.publicId"
                    class="flex flex-col gap-1.5 px-3 py-3 text-sm"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <p v-if="item.summary" class="truncate font-medium">
                                {{ item.summary.name }}
                            </p>
                            <p v-else class="text-muted-foreground">
                                Redacted after retention period
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ formatDateTime(item.submittedAt) }}
                                <template v-if="item.summary">
                                    · {{ item.summary.age ?? '—' }} years ·
                                    {{
                                        item.submissionType === 'guardian'
                                            ? 'Guardian'
                                            : 'Patient'
                                    }}
                                </template>
                            </p>
                        </div>
                        <span
                            class="inline-flex shrink-0 rounded-md border px-2 py-0.5 text-xs font-medium"
                            :class="statusClass[item.displayStatus]"
                            >{{ statusLabel[item.displayStatus] }}</span
                        >
                    </div>
                    <p
                        v-if="purpose(item)"
                        class="text-xs text-muted-foreground"
                    >
                        {{ purpose(item) }}
                        <template v-if="item.summary?.duration">
                            · {{ item.summary.duration }}</template
                        >
                    </p>
                    <DisclosureText
                        :text="item.summary?.complaint"
                        variant="clamp-2"
                    />
                    <div v-if="item.canVerify || item.visitUrl" class="pt-1">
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
                            <Link :href="item.visitUrl">View Visit</Link>
                        </Button>
                    </div>
                </article>
                <p
                    v-if="items.length === 0"
                    class="px-4 py-12 text-center text-sm text-muted-foreground"
                >
                    No QR intake records are available for this branch.
                </p>
            </div>

            <div v-if="history.lastPage > 1" class="border-t px-3 py-2">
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

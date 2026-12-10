<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';
import { openRow } from '@/composables/useRowLink';

/**
 * DSP-23 (owner answer 13 = B): the branch list of cases waiting for the doctor's check, oldest first, for a CA
 * Supervisor who may check instead when the doctor is unavailable. Read only: each row opens its case, where the
 * check happens with a recorded reason. A case the supervisor prepared says someone else must check it.
 * Page review 30 (owner, 9 Dec 2026, layout B): a blue summary card, one soft list whose rows open the case, and the
 * "How it works" text folded into Helpful info.
 */
type Row = {
    publicId: string;
    url: string;
    patient: string | null;
    patientNumber: string | null;
    visitNumber: string;
    doctor: string | null;
    sentBy: string | null;
    sentAt: string | null;
    sentAtIso: string | null;
    preparedByYou: boolean;
    queueNumber: string | null;
    medicineCount: number;
    controlledCount: number;
    waitingMinutes: number | null;
};

const props = defineProps<{
    waiting: { rows: Row[]; total: number; longestWaitMinutes: number | null };
    branch: { id: number; name: string };
    canManageSettings?: boolean;
}>();

const ownNote = 'You prepared this case, so someone else must check it.';
// CL3: a round initials badge beside each patient, as on the Dispensary case page (name particles are skipped).
const NAME_PARTICLES = new Set([
    'bin',
    'binti',
    'bt',
    'bte',
    'a/l',
    'a/p',
    's/o',
    'd/o',
    '@',
]);
const initials = (name: string | null) =>
    (name ?? '')
        .split(/\s+/)
        .filter((word) => word && !NAME_PARTICLES.has(word.toLowerCase()))
        .slice(0, 2)
        .map((word) => (word.match(/\p{L}/u)?.[0] ?? '').toUpperCase())
        .join('');
// CL3: "12 min", "1 h 5 min"; figures come from the server.
const duration = (minutes: number) =>
    minutes < 60
        ? `${minutes} min`
        : `${Math.floor(minutes / 60)} h${minutes % 60 ? ` ${minutes % 60} min` : ''}`;
const items = (row: Row) => {
    const parts = [
        `${row.medicineCount} ${row.medicineCount === 1 ? 'medicine' : 'medicines'}`,
    ];

    if (row.controlledCount > 0) {
        parts.push(`${row.controlledCount} controlled`);
    }

    return parts.join(' · ');
};
const caseName = (row: Row) =>
    [row.queueNumber, row.patient ?? row.visitNumber]
        .filter(Boolean)
        .join(' · ');
const help = `${props.branch.name} · Cases waiting for the doctor's check, oldest first`;
const oldest = computed(() => props.waiting.rows[0] ?? null);
const helpfulTips = [
    'When Dispensary settings has "Doctor checks prepared medicine" on, the CA prepares the medicines and sends the case here.',
    'The doctor opens the case, checks each line against the order and marks it checked. Only then can the CA complete it and hand the medicine over.',
    'This list covers all doctors at this branch.',
];

const card = 'rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5';
const tile = 'flex min-w-0 flex-col rounded-2xl bg-card/70 px-4 py-2.5';
const pill =
    'inline-flex shrink-0 items-center rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap';
</script>

<template>
    <Head title="Waiting for doctor's check" />
    <main class="flex w-full min-w-0 flex-col gap-4 px-4 py-6 md:px-6">
        <PageHeader title="Waiting for doctor's check" :description="help">
            <template #back>
                <BackLink
                    href="/dispensary"
                    label="Dispensary"
                    data-testid="doctor-checks-back"
                />
            </template>
        </PageHeader>

        <!-- Blue summary: the rule, then server figures for the whole branch. -->
        <section
            class="flex flex-col gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 sm:p-5 lg:flex-row lg:items-center dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.28),rgba(10,132,255,0.08))]"
            aria-label="Cases waiting at a glance"
            data-testid="doctor-checks-summary"
        >
            <div class="min-w-0 flex-1">
                <p class="text-[13px] text-muted-foreground">
                    Check a case only when the doctor can't. Open the case to
                    verify or send it back; you give a reason and it is
                    recorded.
                </p>
                <p
                    class="mt-1 text-lg font-semibold tracking-[-0.01em] tabular-nums"
                >
                    <template v-if="waiting.total > 0"
                        >{{ waiting.total }}
                        {{ waiting.total === 1 ? 'case' : 'cases' }} waiting at
                        {{ branch.name }}</template
                    >
                    <template v-else
                        >No cases waiting at {{ branch.name }}</template
                    >
                </p>
            </div>
            <div
                v-if="waiting.total > 0"
                class="grid grid-cols-2 gap-2.5 lg:flex lg:shrink-0"
            >
                <div v-if="waiting.longestWaitMinutes !== null" :class="tile">
                    <span class="text-xs text-muted-foreground"
                        >Longest wait</span
                    >
                    <span class="font-semibold tabular-nums">{{
                        duration(waiting.longestWaitMinutes)
                    }}</span>
                </div>
                <div v-if="oldest" :class="[tile, 'lg:max-w-56']">
                    <span class="text-xs text-muted-foreground">Oldest</span>
                    <span
                        class="truncate font-semibold"
                        :title="caseName(oldest)"
                        >{{ caseName(oldest) }}</span
                    >
                </div>
            </div>
        </section>

        <div
            class="grid min-w-0 gap-4 lg:grid-cols-[minmax(0,1fr)_300px] lg:items-start"
        >
            <section
                :class="[card, 'flex min-w-0 flex-col gap-1 p-3 sm:p-4']"
                aria-labelledby="doctor-checks-cases"
            >
                <div class="flex items-center gap-2 px-2 pb-1">
                    <h2
                        id="doctor-checks-cases"
                        class="text-base font-semibold"
                    >
                        Cases
                    </h2>
                    <span
                        class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ waiting.total }}</span
                    >
                </div>
                <EmptyState
                    v-if="waiting.rows.length === 0"
                    title="No cases waiting"
                    :description="`No case in ${branch.name} is waiting for the doctor's check.`"
                />
                <template v-else>
                    <p
                        v-if="waiting.total > waiting.rows.length"
                        class="px-2 text-xs text-muted-foreground"
                        data-testid="doctor-checks-more"
                    >
                        Showing the oldest {{ waiting.rows.length }} of
                        {{ waiting.total }}.
                    </p>
                    <ul
                        class="flex flex-col gap-0.5"
                        aria-label="Waiting for doctor's check"
                    >
                        <li
                            v-for="row in waiting.rows"
                            :key="row.publicId"
                            class="flex min-h-14 cursor-pointer flex-wrap items-center gap-x-3 gap-y-2 rounded-xl px-2 py-2.5 transition-colors hover:bg-muted/60"
                            data-testid="doctor-check-row"
                            @click="openRow($event, row.url)"
                        >
                            <span
                                v-if="initials(row.patient)"
                                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-primary text-xs font-semibold text-primary-foreground"
                                aria-hidden="true"
                                >{{ initials(row.patient) }}</span
                            >
                            <div class="min-w-0 flex-1 basis-56">
                                <Link
                                    :href="row.url"
                                    class="block font-medium [overflow-wrap:anywhere] text-foreground underline-offset-4 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:truncate"
                                    :aria-label="`Open case for ${row.visitNumber}`"
                                    >{{ caseName(row) }}</Link
                                >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    ><span class="font-mono">{{
                                        row.visitNumber
                                    }}</span>
                                    · {{ row.doctor ?? 'No doctor' }} · sent by
                                    {{ row.preparedByYou ? 'you' : row.sentBy
                                    }}<template v-if="row.sentAt">
                                        ·
                                        <time
                                            :datetime="
                                                row.sentAtIso ?? undefined
                                            "
                                            >{{ row.sentAt }}</time
                                        ></template
                                    ></span
                                >
                                <span
                                    v-if="row.preparedByYou"
                                    class="block text-xs text-muted-foreground"
                                    >{{ ownNote }}</span
                                >
                            </div>
                            <div
                                class="flex flex-wrap items-center gap-1.5 max-sm:pl-12"
                            >
                                <span
                                    :class="[
                                        pill,
                                        'bg-[rgba(0,122,255,0.10)] text-primary dark:bg-[rgba(10,132,255,0.18)]',
                                    ]"
                                    >{{ items(row) }}</span
                                >
                                <span
                                    v-if="row.waitingMinutes !== null"
                                    :class="[
                                        pill,
                                        'bg-muted text-muted-foreground tabular-nums',
                                    ]"
                                    ><span class="sr-only">Waiting </span
                                    >{{ duration(row.waitingMinutes) }}</span
                                >
                                <span
                                    class="text-muted-foreground max-sm:hidden"
                                    aria-hidden="true"
                                    >›</span
                                >
                            </div>
                        </li>
                    </ul>
                </template>
            </section>
            <aside class="flex flex-col gap-3" data-testid="doctor-checks-how">
                <HelpfulInfo
                    about="How doctor checks work at this branch."
                    :tips="helpfulTips"
                />
                <ActionLink
                    v-if="canManageSettings"
                    href="/dispensary-settings"
                    variant="outline"
                    size="sm"
                    class="self-start max-lg:min-h-11"
                >
                    Dispensary settings
                </ActionLink>
            </aside>
        </div>
    </main>
</template>

<script setup lang="ts">
// Clinic operation (owner, 21 Dec 2026, "buatkan idea follow up sekali"): Follow-ups due. Patients the doctor asked to
// come back, in four tabs: To contact, Contacted, Came (a later visit was registered) and Didn't come. KPJaya sends
// nothing: staff call or chat (WhatsApp click-to-chat, WA-01) and record what happened.
// Rebuilt 22 Dec 2026 (owner: "same as the prototype, from font to button"): the prototype's header, underline tabs,
// one white card with its grid table, chips and pill buttons, and its follow-up pop-up.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { OperationalSelect } from '@/components/ui/select';
import { requestJson } from '@/lib/json-client';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Follow-ups due', href: '/follow-ups' }],
    },
});

type Tab = 'todo' | 'wait' | 'came' | 'no';
type Row = {
    id: number;
    tab: Tab;
    status: string;
    lockVersion: number;
    patientName: string;
    patientNumber: string;
    ageYears: number | null;
    sex: string;
    dueOn: string;
    dueLabel: string;
    dueTone: 'red' | 'amber' | 'grey';
    reason: string | null;
    days: number;
    fromVisit: string;
    fromVisitOn: string;
    setBy: string;
    changedBy: string | null;
    changedAt: string | null;
    cameVisit: string | null;
    canWhatsapp: boolean;
};
type Detail = {
    patientNumber: string;
    ageYears: number | null;
    sex: string;
    phone: string | null;
    allergies: string[];
    today: { visit: string; number: string; label: string } | null;
    previousVisits: Array<{ on: string; line: string }>;
};
const props = defineProps<{
    followUps: { rows: Row[]; counts: Record<Tab, number> };
    frameCounts?: {
        today: number | null;
        onlineCheckIn: number | null;
        followUps?: number | null;
    };
    canRegister: boolean;
}>();

const page = usePage();
const permissions = computed(
    () =>
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [],
);
const branch = computed(
    () =>
        (
            page.props.branchContext as
                { active?: { id?: number; name?: string } } | undefined
        )?.active ?? {},
);
const frameTabs = computed(() =>
    [
        {
            label: 'Registration board',
            href: '/registration',
            active: false,
            count: props.frameCounts?.today ?? null,
            show: permissions.value.includes('visits.view.branch'),
        },
        {
            label: 'Check-in requests',
            href: '/registration?tab=qr-intake',
            active: false,
            count: props.frameCounts?.onlineCheckIn ?? null,
            show: permissions.value.includes('public_intakes.review.branch'),
        },
        {
            label: 'Follow-ups due',
            href: '/follow-ups',
            active: true,
            count: props.followUps.counts.todo || null,
            show: true,
        },
        {
            label: 'Patients',
            href: '/patients',
            active: false,
            count: null,
            show: permissions.value.includes('patients.search.organisation'),
        },
        {
            label: 'Fridge log',
            href: '/fridge-log',
            active: false,
            count: page.props.fridgeLog?.due ?? null,
            show: !!page.props.fridgeLog,
        },
    ].filter((tab) => tab.show),
);

const tabs: Array<{ value: Tab; label: string; help: string }> = [
    {
        value: 'todo',
        label: 'To contact',
        help: 'Call or chat them, then tap ✓ Contacted. KPJaya sends nothing.',
    },
    {
        value: 'wait',
        label: 'Contacted',
        help: 'We told them. They move to Came by themselves once their visit is registered.',
    },
    {
        value: 'came',
        label: 'Came',
        help: 'Their visit was registered. Tap a row to open it.',
    },
    {
        value: 'no',
        label: "Didn't come",
        help: 'Contacted but did not come. Contact again or leave it.',
    },
];
const tab = ref<Tab>('todo');
const rows = computed(() =>
    props.followUps.rows.filter((row) => row.tab === tab.value),
);
const help = computed(() => tabs.find((t) => t.value === tab.value)!.help);
const COLS = 'grid-cols-[1.3fr_0.7fr_1.8fr_1.1fr_1.2fr]';

const busy = ref<number | null>(null);
const act = (row: Row, action: 'contacted' | 'no_show' | 'reopen') => {
    busy.value = row.id;
    router.post(
        `/follow-ups/${row.id}/status`,
        {
            action,
            lock_version: row.lockVersion,
            expected_branch_id: branch.value.id ?? 0,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (busy.value = null),
        },
    );
};
// The prototype's chip tones (tones()): 12px bold, 2px 9px, fully rounded.
const TONE = {
    red: 'bg-[#fde7e9] text-[#a3121c] dark:bg-red-500/20 dark:text-red-200',
    amber: 'bg-[#fff4dc] text-[#7a4f00] dark:bg-amber-500/20 dark:text-amber-200',
    grey: 'bg-[#ececf0] text-[#48484a] dark:bg-white/10 dark:text-zinc-300',
    blue: 'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-blue-500/20 dark:text-blue-200',
    green: 'bg-[#e3f4e8] text-[#1d6b34] dark:bg-green-500/20 dark:text-green-200',
} as const;
const statusChip = (row: Row) =>
    row.tab === 'came'
        ? { text: `Came · ${row.cameVisit}`, cls: TONE.green }
        : row.tab === 'wait'
          ? {
                text: `Contacted ${row.changedAt ?? ''}`.trim(),
                cls: TONE.blue,
            }
          : row.tab === 'no'
            ? { text: "Didn't come", cls: TONE.grey }
            : { text: 'Not contacted', cls: TONE.amber };
const PILL =
    'inline-flex items-center gap-[5px] rounded-full border border-black/15 bg-white px-3 py-[5px] text-[13px] font-bold text-[#1d1d1f] disabled:opacity-50 dark:border-white/15 dark:bg-card dark:text-foreground';
const sexLabel = (sex: string) =>
    ({ male: 'Male', female: 'Female' })[sex] ?? 'Sex not recorded';

// The prototype's follow-up pop-up (fuCard): read only, loaded when a row is opened.
const open = ref<Row | null>(null);
const detail = ref<Detail | null>(null);
const failed = ref(false);
const openRow = async (row: Row) => {
    open.value = row;
    detail.value = null;
    failed.value = false;

    try {
        detail.value = await requestJson<Detail>(
            `/follow-ups/${row.id}/details`,
        );
    } catch {
        failed.value = true;
    }
};
const facts = computed(() => {
    const d = detail.value;

    if (!d) {
        return [];
    }

    return [
        ['Patient No.', d.patientNumber],
        [
            'Age, sex',
            `${d.ageYears === null ? 'Age unknown' : d.ageYears} · ${sexLabel(d.sex)}`,
        ],
        ['Phone', d.phone ?? 'No phone saved'],
        [
            'Watch for',
            d.allergies.length
                ? `Allergy: ${d.allergies.join(', ')}`
                : 'No known allergy',
        ],
        ['Today', d.today ? d.today.label : 'No visit today'],
    ];
});
const BTN =
    'inline-flex items-center rounded-full border px-[15px] py-[9px] text-[14px] font-bold';
</script>

<template>
    <Head title="Follow-ups due" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-[22px] pb-10 text-[14px] leading-[1.45] text-[#1d1d1f] sm:px-[26px] dark:text-foreground"
    >
        <header class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1
                    class="m-0 text-[26px] leading-[1.15] font-bold text-foreground"
                >
                    Follow-ups due
                </h1>
                <div
                    class="mt-0.5 text-[13px] text-[#6e6e73] dark:text-zinc-400"
                >
                    Patients the doctor asked to come back
                </div>
            </div>
            <div v-if="branch.name" class="w-40">
                <OperationalSelect
                    label="Branch"
                    trigger-class="border-0 !h-[38px] !rounded-[10px] !border-[1px] border-solid !border-[#007aff] !bg-white font-bold shadow-[0_1px_4px_rgba(0,0,0,0.08)] dark:!bg-card"
                    model-value="mine"
                    :options="[{ value: 'mine', label: branch.name }]"
                />
            </div>
        </header>

        <nav
            aria-label="Registration"
            class="flex flex-wrap gap-0.5 self-start rounded-full bg-black/[0.06] p-1 max-sm:rounded-3xl dark:bg-white/10"
        >
            <Link
                v-for="item in frameTabs"
                :key="item.label"
                :href="item.href"
                class="flex items-center gap-2 rounded-full px-[18px] py-[9px] text-[14px] font-bold max-sm:px-[11px] max-sm:text-[13px]"
                :class="
                    item.active
                        ? 'bg-white text-[#1d1d1f] shadow-[0_1px_3px_rgba(0,0,0,0.12)] dark:bg-card dark:text-foreground'
                        : 'text-[#6e6e73] hover:text-[#1d1d1f] dark:text-zinc-400 dark:hover:text-foreground'
                "
                :aria-current="item.active ? 'page' : undefined"
                >{{ item.label
                }}<span
                    v-if="item.count"
                    class="rounded-full bg-[#006ae0] px-2 py-px text-xs text-white tabular-nums"
                    >{{ item.count }}</span
                ></Link
            >
        </nav>

        <nav
            aria-label="Follow-up status"
            class="flex flex-wrap gap-[18px] border-b border-black/10 dark:border-white/10"
        >
            <button
                v-for="item in tabs"
                :key="item.value"
                type="button"
                class="-mb-px border-b-2 px-0.5 pt-1.5 pb-[9px] text-[13px] font-semibold"
                :class="
                    tab === item.value
                        ? 'border-[#006ae0] text-[#1d1d1f] dark:text-foreground'
                        : 'border-transparent text-[#6e6e73] dark:text-zinc-400'
                "
                :aria-pressed="tab === item.value"
                @click="tab = item.value"
            >
                {{ item.label
                }}<template v-if="followUps.counts[item.value]">
                    ({{ followUps.counts[item.value] }})</template
                >
            </button>
        </nav>

        <section
            class="rounded-[18px] bg-white p-3.5 shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)] dark:bg-card dark:ring-1 dark:ring-white/10"
            data-testid="follow-ups-card"
        >
            <div class="text-[15px] font-bold">Follow-ups due</div>
            <div class="text-[12px] text-[#6e6e73] dark:text-zinc-400">
                {{ help }}
            </div>
            <div class="mt-2 overflow-x-auto">
                <div class="min-w-[760px]">
                    <div
                        class="grid gap-2 px-2.5 py-2 text-[12px] font-semibold text-[#6e6e73] dark:text-zinc-400"
                        :class="COLS"
                    >
                        <span>Patient</span><span>Due</span><span>Reason</span
                        ><span>Status</span><span></span>
                    </div>
                    <div
                        v-for="row in rows"
                        :key="row.id"
                        class="grid cursor-pointer items-center gap-2 border-t border-black/[0.07] p-2.5 dark:border-white/10"
                        :class="COLS"
                        data-testid="follow-up-row"
                        @click="openRow(row)"
                    >
                        <span class="truncate font-bold">{{
                            row.patientName
                        }}</span>
                        <span
                            ><span
                                class="rounded-full px-[9px] py-0.5 text-[12px] font-bold"
                                :class="TONE[row.dueTone]"
                                >{{ row.dueLabel }}</span
                            ></span
                        >
                        <span class="truncate" :title="row.reason ?? ''">{{
                            row.reason ?? '—'
                        }}</span>
                        <span
                            ><span
                                class="rounded-full px-[9px] py-0.5 text-[12px] font-bold"
                                :class="statusChip(row).cls"
                                >{{ statusChip(row).text }}</span
                            ></span
                        >
                        <span
                            class="flex flex-wrap items-center justify-end gap-1.5"
                            @click.stop
                        >
                            <WhatsAppLink
                                v-if="row.tab !== 'came'"
                                :can-whatsapp="row.canWhatsapp"
                                :route-key="row.fromVisit"
                                context="visit"
                                compact
                                class="follow-up-wa"
                            />
                            <button
                                v-if="row.tab === 'todo'"
                                type="button"
                                :class="PILL"
                                :disabled="busy === row.id"
                                @click="act(row, 'contacted')"
                            >
                                ✓ Contacted
                            </button>
                            <button
                                v-else-if="row.tab === 'wait'"
                                type="button"
                                :class="PILL"
                                :disabled="busy === row.id"
                                @click="act(row, 'no_show')"
                            >
                                ✗ Didn't come
                            </button>
                            <button
                                v-else-if="row.tab === 'no'"
                                type="button"
                                :class="PILL"
                                :disabled="busy === row.id"
                                @click="act(row, 'reopen')"
                            >
                                ↺ Contact again
                            </button>
                        </span>
                    </div>
                    <div
                        v-if="!rows.length"
                        class="p-5 text-center text-[#6e6e73] dark:text-zinc-400"
                    >
                        Nothing here.
                    </div>
                </div>
            </div>
        </section>

        <Dialog :open="open !== null" @update:open="!$event && (open = null)">
            <DialogContent
                v-if="open"
                :show-close-button="false"
                class="flex max-h-[calc(100vh-40px)] w-[min(640px,calc(100vw-24px))] max-w-none flex-col gap-0 overflow-hidden rounded-[22px] border-0 p-0 text-[14px] leading-[1.45] shadow-[0_18px_50px_rgba(0,0,0,0.18),0_1px_2px_rgba(0,0,0,0.06)] sm:max-w-none"
                data-testid="follow-up-dialog"
                @open-auto-focus.prevent
            >
                <DialogHeader
                    class="flex-row items-start justify-between gap-2.5 px-5 pt-[18px] pb-2.5 text-left"
                >
                    <div class="min-w-0">
                        <DialogTitle class="text-[19px] font-bold">{{
                            open.patientName
                        }}</DialogTitle>
                        <DialogDescription
                            class="text-[13px] text-[#6e6e73] dark:text-muted-foreground"
                        >
                            Follow-up {{ open.dueLabel.toLowerCase()
                            }}<template v-if="open.reason">
                                · {{ open.reason }}</template
                            >
                        </DialogDescription>
                    </div>
                    <button
                        type="button"
                        aria-label="Close"
                        class="grid size-[34px] shrink-0 place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10"
                        @click="open = null"
                    >
                        ×
                    </button>
                </DialogHeader>
                <div
                    class="flex flex-col gap-3 overflow-y-auto px-5 pt-1.5 pb-4"
                >
                    <p
                        v-if="failed"
                        class="text-[13px] font-semibold text-[#a3121c]"
                    >
                        Could not load this follow-up. Close and try again.
                    </p>
                    <p
                        v-else-if="!detail"
                        class="text-[13px] text-[#6e6e73] dark:text-zinc-400"
                    >
                        Loading…
                    </p>
                    <template v-else>
                        <div
                            class="grid grid-cols-[repeat(auto-fit,minmax(170px,1fr))] gap-2"
                        >
                            <div
                                v-for="[k, v] in facts"
                                :key="k"
                                class="rounded-[10px] bg-[#f5f5f7] px-2.5 py-2 dark:bg-white/5"
                            >
                                <div
                                    class="text-[12px] text-[#6e6e73] dark:text-zinc-400"
                                >
                                    {{ k }}
                                </div>
                                <div class="font-semibold">{{ v }}</div>
                            </div>
                        </div>
                        <div>
                            <span class="text-[13px] font-semibold"
                                >Previous visits</span
                            >
                            <div
                                v-for="(p, i) in detail.previousVisits"
                                :key="i"
                                class="flex justify-between gap-3 border-t border-black/[0.07] py-1.5 text-[13px] dark:border-white/10"
                            >
                                <span class="shrink-0">{{ p.on }}</span
                                ><span class="text-right font-semibold">{{
                                    p.line
                                }}</span>
                            </div>
                            <div
                                v-if="!detail.previousVisits.length"
                                class="border-t border-black/[0.07] py-1.5 text-[13px] text-[#6e6e73] dark:border-white/10 dark:text-zinc-400"
                            >
                                No earlier visit.
                            </div>
                        </div>
                    </template>
                    <div
                        class="flex flex-wrap justify-end gap-2 border-t border-black/[0.08] pt-3 dark:border-white/10"
                    >
                        <Link
                            v-if="detail?.today"
                            :href="`/visits/${encodeURIComponent(detail.today.visit)}`"
                            :class="[
                                BTN,
                                'border-[#006ae0] bg-[#006ae0] text-white',
                            ]"
                            >Open today's visit {{ detail.today.number }}</Link
                        >
                        <Link
                            v-else-if="detail && open.cameVisit"
                            :href="`/visits/${encodeURIComponent(open.cameVisit)}`"
                            :class="[
                                BTN,
                                'border-[#006ae0] bg-[#006ae0] text-white',
                            ]"
                            >Open visit {{ open.cameVisit }}</Link
                        >
                        <Link
                            v-else-if="detail && canRegister"
                            :href="`/registration/create?patient=${encodeURIComponent(open.patientNumber)}`"
                            :class="[
                                BTN,
                                'border-[#006ae0] bg-[#006ae0] text-white',
                            ]"
                            >Register visit</Link
                        >
                        <button
                            type="button"
                            :class="[
                                BTN,
                                'border-black/15 bg-white text-[#1d1d1f] dark:border-white/15 dark:bg-card dark:text-foreground',
                            ]"
                            @click="open = null"
                        >
                            Close
                        </button>
                    </div>
                </div>
            </DialogContent>
        </Dialog>
    </main>
</template>

<style scoped>
/* The prototype's WhatsApp button: a filled green circle, 28px. */
.follow-up-wa :deep(svg) {
    width: 28px;
    height: 28px;
    opacity: 1;
}
</style>

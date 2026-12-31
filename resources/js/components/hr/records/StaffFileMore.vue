<script setup lang="ts">
// The person's leave, credentials, training, pay, letters or locum pay, read from their own pages (owner, HR prototype idea 21).
// Nothing is changed here; each card links to the page that does.
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { dateLabel } from '@/components/hr/records/types';
import type { StaffFileMore } from '@/components/hr/records/types';
import { ATTENDANCE, hoursWords } from '@/components/hr/training/training';
import { Button } from '@/components/ui/button';
import { dots, HR_CARD, HR_CHIP, HR_H2, HR_LINK } from '@/lib/hr-ui';
import type { HrTone } from '@/lib/hr-ui';

const props = defineProps<{
    tab: string;
    more: StaffFileMore;
    workerId: string;
}>();

type Row = {
    key: string;
    title: string;
    sub: string;
    chip: string;
    tone: HrTone;
    href?: string;
    open?: string;
    /** A stored document: a plain link, as it is not a page. */
    file?: string;
};
const LEAVE: Record<string, HrTone> = {
    pending: 'amber',
    approved: 'green',
    rejected: 'red',
};
const CREDENTIAL: Record<string, HrTone> = {
    expired: 'red',
    not_recorded: 'red',
    not_done: 'red',
    expiring: 'amber',
};
const CLAIM: Record<string, HrTone> = {
    waiting: 'amber',
    approved: 'blue',
    paid: 'green',
    rejected: 'red',
};
const word = (value: string) => value.charAt(0).toUpperCase() + value.slice(1);

const cards = computed<
    {
        title: string;
        rows: Row[];
        none: string;
        links?: { href: string; label: string }[];
    }[]
>(() => {
    const m = props.more;

    switch (props.tab) {
        case 'leave':
            return [
                {
                    title: 'Leave',
                    none: 'No leave requests yet.',
                    links: [{ href: '/hr/leave', label: 'Open Leave' }],
                    rows: (m.rows ?? []).map((r) => ({
                        key: r.id ?? '',
                        title: r.dates ?? '',
                        sub: dots(
                            r.type,
                            `${r.days} ${r.days === '1' ? 'day' : 'days'}`,
                        ),
                        chip: r.statusLabel ?? '',
                        tone: LEAVE[r.status ?? ''] ?? 'grey',
                    })),
                },
            ];
        case 'credentials':
            return [
                {
                    title: 'Credentials',
                    none: 'None needed for this role.',
                    links: [
                        {
                            href: '/hr/credentials?tab=register',
                            label: 'Open Credentials',
                        },
                    ],
                    rows: (m.rows ?? []).map((r) => ({
                        key: r.name ?? '',
                        title: r.name ?? '',
                        sub: dots(
                            r.issuedOn && `Issued ${dateLabel(r.issuedOn)}`,
                            r.expiresOn && `ends ${dateLabel(r.expiresOn)}`,
                        ),
                        chip: r.words ?? '',
                        tone: CREDENTIAL[r.code ?? ''] ?? 'green',
                    })),
                },
            ];
        case 'training':
            return [
                {
                    title: 'Training',
                    none: 'No training yet.',
                    links: [{ href: '/hr/training', label: 'Open Training' }],
                    rows: (m.rows ?? []).map((r) => ({
                        key: r.id ?? '',
                        title: r.title ?? '',
                        sub: dots(
                            r.heldOn && dateLabel(r.heldOn),
                            hoursWords(r.hours ?? 0),
                            r.provider,
                        ),
                        chip: word(r.status ?? ''),
                        tone:
                            ATTENDANCE[r.status as keyof typeof ATTENDANCE]
                                ?.tone ?? 'grey',
                        file: r.documentId
                            ? `/hr/records/${props.workerId}/documents/${r.documentId}`
                            : undefined,
                    })),
                },
            ];
        case 'letters':
            return [
                {
                    title: 'Letters',
                    none: 'No letters issued yet.',
                    links: [
                        {
                            href: `/hr/letters?worker=${props.workerId}`,
                            label: 'Write a letter',
                        },
                        {
                            href: `/hr/letters?worker=${props.workerId}&type=appointment`,
                            label: 'Appointment letter',
                        },
                    ],
                    rows: (m.rows ?? []).map((r) => ({
                        key: r.id ?? '',
                        title: r.title ?? '',
                        sub: dots(
                            r.reference,
                            r.issuedOn && `issued ${r.issuedOn}`,
                        ),
                        chip: word(r.status ?? ''),
                        tone: r.status === 'current' ? 'green' : 'grey',
                        href: `/hr/letters/${r.id}`,
                        open: `Open letter ${r.reference}`,
                    })),
                },
            ];
        case 'pay':
            return [
                {
                    title: 'Payslips',
                    none: "No payslips yet. One appears when a month's payroll is locked.",
                    rows: (m.payslips ?? []).map((p) => ({
                        key: p.id,
                        title:
                            p.kind === 'adjustment'
                                ? `${p.period} (adjustment)`
                                : p.period,
                        sub: `Issued ${p.issuedOn}`,
                        chip: '',
                        tone: 'grey',
                        href: `/hr/payslips/${p.id}`,
                        open: `Open payslip for ${p.period}`,
                    })),
                },
                {
                    title: 'Claims',
                    none: 'No claims yet.',
                    links: [{ href: '/hr/claims', label: 'Open Claims' }],
                    rows: (m.claims ?? []).map((c) => ({
                        key: c.id,
                        title: `${c.category} · ${c.amount}`,
                        sub: dots(c.number, c.spentOn),
                        chip: word(c.status),
                        tone: CLAIM[c.status] ?? 'grey',
                    })),
                },
            ];
        default:
            return [];
    }
});
const tiles = computed(() => [
    { label: 'Rate', value: props.more.rate ?? 'Not set' },
    {
        label: `Shifts in ${props.more.monthLabel}`,
        value: String(props.more.shifts ?? 0),
    },
    {
        label: props.more.paid ? 'Paid' : 'Total so far',
        value: props.more.total ?? 'Not set',
    },
]);
const PAD = 'flex min-w-0 flex-col gap-3 p-[18px]';
</script>

<template>
    <section
        v-if="tab === 'pay'"
        :class="[HR_CARD, PAD]"
        aria-label="Pay profile"
        data-test="more-pay-profile"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="min-w-0">
                <h2 :class="HR_H2">Pay profile</h2>
                <p class="mt-0.5 flex flex-wrap items-center gap-2 text-[13px]">
                    <span class="text-muted-foreground">{{
                        more.profile
                    }}</span>
                    <span v-if="more.changeWaiting" :class="HR_CHIP.amber"
                        >Change waiting</span
                    >
                </p>
            </div>
            <Button v-if="!more.outside" as-child variant="outline">
                <Link :href="`/hr/payroll?tab=profiles&person=${workerId}`"
                    >Open pay</Link
                >
            </Button>
        </div>
    </section>
    <section
        v-if="tab === 'locum_pay'"
        :class="[HR_CARD, PAD]"
        aria-label="Locum pay"
        data-test="more-locum-pay"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 :class="HR_H2">Locum pay</h2>
            <Button as-child variant="outline">
                <Link
                    :href="`/hr/locum-pay?tab=statements&month=${more.month}&locum=${workerId}`"
                    >Open statement</Link
                >
            </Button>
        </div>
        <dl class="grid gap-2 sm:grid-cols-3">
            <div
                v-for="t in tiles"
                :key="t.label"
                class="rounded-[14px] bg-muted/50 px-3.5 py-2.5"
            >
                <dt class="text-[12.5px] text-muted-foreground">
                    {{ t.label }}
                </dt>
                <dd class="font-semibold tabular-nums">{{ t.value }}</dd>
            </div>
        </dl>
    </section>
    <section
        v-for="card in cards"
        :key="card.title"
        :class="[HR_CARD, PAD]"
        :aria-label="card.title"
        :data-test="`more-${card.title.toLowerCase()}`"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 :class="HR_H2">{{ card.title }}</h2>
            <div v-if="card.links" class="flex flex-wrap gap-2">
                <Button
                    v-for="link in card.links"
                    :key="link.href"
                    as-child
                    variant="outline"
                >
                    <Link :href="link.href">{{ link.label }}</Link>
                </Button>
            </div>
        </div>
        <p v-if="!card.rows.length" class="text-[13px] text-muted-foreground">
            {{ card.none }}
        </p>
        <ul v-else class="divide-y divide-border/60">
            <li
                v-for="row in card.rows"
                :key="row.key"
                class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5 first:pt-0 last:pb-0"
            >
                <span class="min-w-0">
                    <span class="block font-semibold break-words">{{
                        row.title
                    }}</span>
                    <span
                        v-if="row.sub"
                        class="block text-[12.5px] text-muted-foreground"
                        >{{ row.sub }}</span
                    >
                </span>
                <span class="flex items-center gap-3">
                    <a
                        v-if="row.file"
                        :href="row.file"
                        :class="HR_LINK.blue"
                        title="Opening a document is recorded."
                        >View certificate</a
                    >
                    <span v-if="row.chip" :class="HR_CHIP[row.tone]">{{
                        row.chip
                    }}</span>
                    <Button
                        v-if="row.href"
                        as-child
                        variant="outline"
                        class="h-11 rounded-full px-4 text-[13px] font-semibold sm:h-8"
                    >
                        <Link :href="row.href" :aria-label="row.open"
                            >Open</Link
                        >
                    </Button>
                </span>
            </li>
        </ul>
    </section>
</template>

<script setup lang="ts">
// Clinic operation (owner, 21 Dec 2026, "buatkan idea follow up sekali"): Follow-ups due, as in the prototype. Patients
// the doctor asked to come back, in four tabs: To contact, Contacted, Came (a later visit was registered) and Didn't
// come. KPJaya sends nothing: staff call or chat (WhatsApp click-to-chat, WA-01) and record what happened.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import WhatsAppLink from '@/components/patient/WhatsAppLink.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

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
const branchId = computed(
    () =>
        (page.props.branchContext as { active?: { id?: number } } | undefined)
            ?.active?.id ?? 0,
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
            label: 'Online Check-in Requests',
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
        help: 'Their visit was registered. Tap a row to see it.',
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

const busy = ref<number | null>(null);
const act = (row: Row, action: 'contacted' | 'no_show' | 'reopen') => {
    busy.value = row.id;
    router.post(
        `/follow-ups/${row.id}/status`,
        {
            action,
            lock_version: row.lockVersion,
            expected_branch_id: branchId.value,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onFinish: () => (busy.value = null),
        },
    );
};
const dueClass = (tone: Row['dueTone']) =>
    ({
        red: 'bg-destructive/10 text-destructive',
        amber: 'bg-warning-wash text-warning-strong',
        grey: 'bg-muted text-muted-foreground',
    })[tone];
const statusChip = (row: Row) =>
    row.tab === 'came'
        ? {
              text: `Came · ${row.cameVisit}`,
              cls: 'bg-success-wash text-success',
          }
        : row.tab === 'wait'
          ? {
                text: `Contacted ${row.changedAt ?? ''}`.trim(),
                cls: 'bg-primary/10 text-primary',
            }
          : row.tab === 'no'
            ? { text: "Didn't come", cls: 'bg-muted text-muted-foreground' }
            : {
                  text: 'Not contacted',
                  cls: 'bg-warning-wash text-warning-strong',
              };
const sexLabel = (sex: string) =>
    ({ male: 'Male', female: 'Female' })[sex] ?? 'Sex not recorded';

const open = ref<Row | null>(null);
</script>

<template>
    <Head title="Follow-ups due" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header class="flex flex-col gap-3.5">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground"
            >
                Follow-ups due
            </h1>
            <nav
                aria-label="Registration"
                class="flex flex-wrap items-center gap-1.5"
            >
                <SlidingPill remember="registration-views" />
                <Link
                    v-for="item in frameTabs"
                    :key="item.label"
                    :href="item.href"
                    class="inline-flex min-h-11 items-center rounded-full px-3.5 text-[13.5px] font-medium lg:min-h-[34px]"
                    :class="
                        item.active
                            ? 'bg-card text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)]'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-current="item.active ? 'page' : undefined"
                    >{{ item.label
                    }}<span
                        v-if="item.count !== null"
                        class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ item.count }}</span
                    ></Link
                >
            </nav>
        </header>

        <section
            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/10"
            data-testid="follow-ups-card"
        >
            <nav
                aria-label="Follow-up status"
                class="relative inline-flex flex-wrap gap-1 rounded-full bg-muted/60 p-1"
            >
                <SlidingPill />
                <button
                    v-for="item in tabs"
                    :key="item.value"
                    type="button"
                    class="relative inline-flex min-h-11 items-center rounded-full px-3.5 text-[13px] font-medium lg:min-h-8"
                    :class="
                        tab === item.value
                            ? 'bg-card text-foreground shadow-sm'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    :aria-pressed="tab === item.value"
                    @click="tab = item.value"
                >
                    {{ item.label
                    }}<span
                        class="ml-1.5 rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ followUps.counts[item.value] }}</span
                    >
                </button>
            </nav>
            <p class="mt-2 text-[13px] text-muted-foreground">{{ help }}</p>

            <table class="mt-3 w-full table-fixed text-[13.5px]">
                <thead>
                    <tr
                        class="border-b text-left text-[12.5px] text-muted-foreground"
                    >
                        <th class="w-[26%] px-3 py-2 font-medium">Patient</th>
                        <th class="w-[13%] px-3 py-2 font-medium">Due</th>
                        <th class="px-3 py-2 font-medium">Reason</th>
                        <th class="w-[18%] px-3 py-2 font-medium">Status</th>
                        <th class="w-[22%] px-3 py-2">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in rows"
                        :key="row.id"
                        class="cursor-pointer border-b last:border-0 hover:bg-muted/40"
                        data-testid="follow-up-row"
                        @click="open = row"
                    >
                        <td class="px-3 py-2.5">
                            <p class="truncate font-semibold">
                                {{ row.patientName }}
                            </p>
                            <p
                                class="truncate text-[12px] text-muted-foreground"
                            >
                                {{ row.patientNumber }}
                            </p>
                        </td>
                        <td class="px-3 py-2.5">
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                                :class="dueClass(row.dueTone)"
                                >{{ row.dueLabel }}</span
                            >
                        </td>
                        <td
                            class="truncate px-3 py-2.5"
                            :title="row.reason ?? ''"
                        >
                            {{ row.reason ?? '—' }}
                        </td>
                        <td class="px-3 py-2.5">
                            <span
                                class="inline-flex rounded-full px-2 py-0.5 text-xs font-semibold"
                                :class="statusChip(row).cls"
                                >{{ statusChip(row).text }}</span
                            >
                        </td>
                        <td class="px-3 py-2.5" @click.stop>
                            <div class="flex items-center justify-end gap-2">
                                <WhatsAppLink
                                    v-if="row.tab !== 'came'"
                                    :can-whatsapp="row.canWhatsapp"
                                    :route-key="row.fromVisit"
                                    context="visit"
                                    compact
                                />
                                <Button
                                    v-if="row.tab === 'todo'"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    :disabled="busy === row.id"
                                    @click="act(row, 'contacted')"
                                    >✓ Contacted</Button
                                >
                                <Button
                                    v-else-if="row.tab === 'wait'"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    :disabled="busy === row.id"
                                    @click="act(row, 'no_show')"
                                    >✗ Didn't come</Button
                                >
                                <Button
                                    v-else-if="row.tab === 'no'"
                                    variant="outline"
                                    size="sm"
                                    class="rounded-full"
                                    :disabled="busy === row.id"
                                    @click="act(row, 'reopen')"
                                    >↺ Contact again</Button
                                >
                            </div>
                        </td>
                    </tr>
                    <tr v-if="!rows.length">
                        <td
                            colspan="5"
                            class="px-3 py-8 text-center text-muted-foreground"
                        >
                            No patients here.
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <Dialog :open="open !== null" @update:open="!$event && (open = null)">
            <DialogContent
                v-if="open"
                class="sm:max-w-[520px]"
                data-testid="follow-up-dialog"
            >
                <DialogTitle class="text-lg font-bold">{{
                    open.patientName
                }}</DialogTitle>
                <DialogDescription>
                    Follow-up {{ open.dueLabel.toLowerCase()
                    }}<template v-if="open.reason">
                        · {{ open.reason }}</template
                    >
                </DialogDescription>
                <dl
                    class="grid grid-cols-[130px_1fr] gap-x-3 gap-y-1.5 text-[13px]"
                >
                    <dt class="text-muted-foreground">Patient No.</dt>
                    <dd>{{ open.patientNumber }}</dd>
                    <dt class="text-muted-foreground">Age, sex</dt>
                    <dd>
                        {{
                            open.ageYears === null
                                ? 'Age unknown'
                                : `${open.ageYears}`
                        }}
                        · {{ sexLabel(open.sex) }}
                    </dd>
                    <dt class="text-muted-foreground">Status</dt>
                    <dd>{{ statusChip(open).text }}</dd>
                </dl>
                <div>
                    <h3 class="text-[13px] font-semibold">
                        Asked to come back
                    </h3>
                    <p class="mt-1 text-[13px]">
                        {{ open.fromVisitOn }} · {{ open.fromVisit }} ·
                        {{ open.setBy }} · in
                        {{
                            open.days === 30
                                ? '1 month'
                                : open.days === 7
                                  ? '1 week'
                                  : `${open.days} days`
                        }}
                    </p>
                </div>
                <div class="flex flex-wrap justify-end gap-2">
                    <WhatsAppLink
                        v-if="open.tab !== 'came'"
                        :can-whatsapp="open.canWhatsapp"
                        :route-key="open.fromVisit"
                        context="visit"
                    />
                    <Button v-if="open.cameVisit" as-child class="rounded-full"
                        ><Link :href="`/visits/${open.cameVisit}`"
                            >Open visit {{ open.cameVisit }}</Link
                        ></Button
                    >
                    <Button
                        v-else-if="canRegister"
                        as-child
                        class="rounded-full"
                        ><Link
                            :href="`/registration/create?patient=${encodeURIComponent(open.patientNumber)}`"
                            >Register visit</Link
                        ></Button
                    >
                </div>
            </DialogContent>
        </Dialog>
    </main>
</template>

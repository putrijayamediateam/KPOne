<script setup lang="ts">
// One month's payroll in five steps (owner pick B, 29 Dec 2026): the blue card says what to do next and moves on, the
// cards under it do the work. The Payroll page and the page of one run both use it. Every refusal is the server's own.
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { ErrorState } from '@/components/ui/state';
import { usePayrollRunPage } from '@/composables/hr/usePayrollRunPage';
import type { PayrollRunPageProps } from '@/composables/hr/usePayrollRunPage';
import { dots, HR_CARD, HR_NOTE } from '@/lib/hr-ui';
import { personState } from '@/lib/payroll-people';
import { myr } from '@/types/billing';
import CheckPeople from './CheckPeople.vue';
import ExportsTab from './ExportsTab.vue';
import { difference, on } from './types';
import type { CloseMonth } from './types';

const props = defineProps<{
    run: PayrollRunPageProps['run'] | null;
    monthLabel: string;
    /** What still waits before a month is prepared; only on the Payroll page. */
    waiting?: CloseMonth['waiting'];
    /** Why this month cannot be prepared now. */
    refusal?: string | null;
    preparing?: boolean;
    problem?: string;
    /** Sent with each step, to come back to the Payroll page. */
    back?: Record<string, unknown>;
}>();
const emit = defineEmits<{ prepare: [] }>();
// Everything that reads the run sits behind v-if="run".
const page = usePayrollRunPage(
    props as unknown as PayrollRunPageProps,
    () => props.back ?? {},
);
const { errors, failure, busy, post, asking, returnReason, confirm, dialog } =
    page;

const NAMES = [
    'Clear what is waiting',
    'Prepare',
    'Check people',
    'Approve and lock',
    'Pay',
];
const status = computed(() => props.run?.status ?? null);
const left = computed(() =>
    props.waiting && status.value !== 'locked'
        ? props.waiting.requests + props.waiting.profiles + props.waiting.tables
        : 0,
);
/** Where the month is; a finished step can be opened again. */
const reached = computed(() =>
    !props.run
        ? 2
        : { draft: 4, sent: 4, approved: 4, locked: 5 }[props.run.status],
);
const chosen = ref<number | null>(null);
const step = computed(
    () =>
        chosen.value ??
        (!props.run
            ? left.value
                ? 1
                : 2
            : { draft: 3, sent: 4, approved: 4, locked: 5 }[props.run.status]),
);
const canOpen = (n: number) => n <= reached.value && (n > 1 || !!props.waiting);
const peopleWord = (count: number) =>
    `${count} ${count === 1 ? 'person' : 'people'}`;
const states = computed(() => (props.run?.people ?? []).map(personState));
const look = computed(() => states.value.filter((s) => s.look).length);
const refused = computed(
    () => props.run && (props.run.draftRefusal ?? props.run.sendRefusal),
);
const canFinish = computed(
    () =>
        !!props.run &&
        !props.run.steps.approve.refusal &&
        (status.value === 'sent' ||
            (status.value === 'draft' && !props.run.sendRefusal)),
);
const month = computed(() => props.monthLabel.split(' ')[0]);
const card = computed((): { big: string; sub: string } => {
    const r = props.run;

    switch (step.value) {
        case 1:
            return left.value
                ? {
                      big: `${left.value} ${left.value === 1 ? 'thing' : 'things'} to finish first`,
                      sub: "Then everyone's pay is right the first time.",
                  }
                : {
                      big: 'Nothing is waiting',
                      sub:
                          status.value === 'locked'
                              ? 'What still waits goes into the next month.'
                              : 'You can go on.',
                  };
        case 2:
            return {
                big: r
                    ? `${month.value} is prepared`
                    : `Prepare ${month.value}`,
                sub: r
                    ? status.value === 'draft'
                        ? 'Prepare it again after a change to pay, leave or overtime.'
                        : 'Nothing in it changes now.'
                    : "KPJaya works out everyone's pay from approved records.",
            };
        case 3: {
            const rest = states.value.length - look.value;

            return {
                big: look.value
                    ? `${peopleWord(look.value)} to look at`
                    : `${peopleWord(states.value.length)}, nothing to look at`,
                sub:
                    look.value && rest
                        ? r?.previous
                            ? `The other ${rest} are the same as ${r.previous.label}.`
                            : `The other ${rest} have nothing to check.`
                        : 'Click a person to see the pay.',
            };
        }
        case 4:
            return {
                big: myr(r?.total.net ?? 0),
                sub: dots(
                    `Net pay for ${peopleWord(r?.people.length ?? 0)}`,
                    r?.previous &&
                        difference(
                            (r?.total.net ?? 0) - r.previous.netSen,
                            r.previous.label,
                        ),
                ),
            };
        default:
            return {
                big: `${month.value} is locked`,
                sub: 'Staff can open their payslips now.',
            };
    }
});
/** What stops this step, in the server's words. */
const note = computed(() => {
    const r = props.run;

    if (step.value === 2 && !r) {
        return props.refusal;
    }

    if (!r) {
        return null;
    }

    if (status.value === 'draft') {
        // Step 3 already says so when nobody is in the run.
        return step.value >= (props.run?.people.length ? 2 : 4)
            ? refused.value
            : null;
    }

    return step.value !== 4
        ? null
        : status.value === 'sent'
          ? r.steps.approve.refusal
          : status.value === 'approved'
            ? r.steps.lock.refusal
            : null;
});
const jobs = computed(() => {
    const w = props.waiting;

    return w
        ? [
              {
                  count: w.requests,
                  title:
                      w.requests === 1
                          ? 'Request to decide'
                          : 'Requests to decide',
                  text: 'Leave, attendance, overtime and claims',
                  button: 'Decide',
                  href: '/approvals',
              },
              {
                  count: w.profiles,
                  title:
                      w.profiles === 1
                          ? 'Pay profile to finish'
                          : 'Pay profiles to finish',
                  text:
                      dots(
                          w.noProfile > 0 && `${w.noProfile} with no profile`,
                          w.profileNames.length === 1
                              ? `${w.profileNames[0]} waits for you`
                              : w.profileNames.length > 1 &&
                                    `${w.profileNames.length} wait for you`,
                      ) || 'New pay and pay changes',
                  button: 'Open',
                  href: '/hr/payroll?tab=profiles',
              },
              {
                  count: w.tables,
                  title:
                      w.tables === 1
                          ? 'Statutory table to check'
                          : 'Statutory tables to check',
                  text: 'Counts after you check it',
                  button: 'Check',
                  href: '/hr/payroll?tab=tables',
              },
          ]
        : [];
});
const sources = computed(() => [
    {
        label: 'Pay profiles',
        value: props.run
            ? peopleWord(props.run.people.length)
            : 'Confirmed ones',
    },
    { label: 'Overtime and unpaid leave', value: 'Added for you' },
    { label: 'Approved claims', value: 'Added for you' },
    { label: 'EPF, SOCSO, EIS and MTD', value: 'Worked out for you' },
]);
const lastLook = computed(() => [
    {
        label: 'Pay changed',
        value: props.run?.previous
            ? peopleWord(states.value.filter((s) => s.changed).length)
            : 'First month',
    },
    {
        label: 'Not in the bank file',
        value: peopleWord(
            (props.run?.people ?? []).filter((p) => p.bankMissing).length,
        ),
    },
    {
        label: 'Employer pays on top',
        value: myr(props.run?.total.employer ?? 0),
    },
]);
const sums = computed(() => {
    const r = props.run;

    return r
        ? [
              { label: 'Earnings', value: myr(r.total.earnings) },
              { label: 'Deductions', value: `− ${myr(r.total.deduction)}` },
              {
                  label: 'Employee EPF, SOCSO, EIS',
                  value: `− ${myr(r.total.employee)}`,
              },
              { label: 'MTD (PCB)', value: `− ${myr(r.total.mtd)}` },
              { label: 'Claim refunds', value: myr(r.total.refund) },
              { label: 'Net pay', value: myr(r.total.net), strong: true },
              ...r.employerPays.map((e) => ({
                  label: `Employer ${e.label}`,
                  value: myr(e.amountSen),
              })),
              {
                  label: 'Total cost (earnings and employer)',
                  value: myr(r.totalCostSen),
                  strong: true,
              },
          ]
        : [];
});
const again = () => post('again', {}, () => (chosen.value = null));
const ask = (what: 'send' | 'finish' | 'return' | 'lock') => {
    returnReason.value = '';
    asking.value = what;
};
// After a step the page opens where the month now is.
const go = () => {
    chosen.value = null;
    confirm();
};
const WHITE =
    'h-11 rounded-full border-white bg-white px-6 text-[15px] font-semibold text-[#0a4fb4] hover:bg-white/90 hover:text-[#0a4fb4]';
const CLEAR =
    'h-11 rounded-full border border-white/45 bg-white/10 px-5 text-[14px] font-semibold text-white hover:bg-white/20 hover:text-white';
const TILE = 'min-w-0 rounded-[18px] bg-card px-5 py-4 shadow-card';
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4" data-test="month-steps">
        <section
            aria-labelledby="month-step-title"
            class="rounded-[24px] bg-[linear-gradient(135deg,#072a66,#0b4fb8_60%,#1b72ec)] px-5 py-5 text-white sm:px-6"
            data-test="run-hero"
        >
            <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
                <div class="min-w-0 flex-1 basis-64">
                    <p class="text-[13px] text-white/80">
                        {{ monthLabel }}
                        {{
                            run?.kind === 'adjustment'
                                ? 'adjustment'
                                : 'payroll'
                        }}
                        · step {{ step }} of 5
                    </p>
                    <h2
                        id="month-step-title"
                        class="my-0.5 text-[25px] leading-tight font-bold tracking-tight tabular-nums sm:text-[29px]"
                    >
                        {{ card.big }}
                    </h2>
                    <p class="text-[13px] text-white/80">{{ card.sub }}</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <Button
                        v-if="step === 1 && reached < 5"
                        :class="WHITE"
                        data-test="month-next"
                        @click="chosen = 2"
                        >Next: prepare</Button
                    >
                    <template v-else-if="step === 2">
                        <Button
                            v-if="!run"
                            :class="WHITE"
                            :disabled="preparing || !!refusal"
                            data-test="close-prepare"
                            @click="emit('prepare')"
                            >{{
                                preparing ? 'Preparing…' : `Prepare ${month}`
                            }}</Button
                        >
                        <template v-else>
                            <Button
                                v-if="status === 'draft'"
                                :class="CLEAR"
                                :disabled="busy || !!run.draftRefusal"
                                data-test="run-again"
                                @click="again"
                                >{{
                                    busy ? 'Preparing…' : 'Prepare again'
                                }}</Button
                            >
                            <Button :class="WHITE" @click="chosen = 3"
                                >Next: check people</Button
                            >
                        </template>
                    </template>
                    <template v-else-if="step === 3 && run">
                        <Button
                            v-if="status === 'draft'"
                            :class="CLEAR"
                            :disabled="busy || !!run.draftRefusal"
                            data-test="run-again"
                            @click="again"
                            >{{ busy ? 'Preparing…' : 'Prepare again' }}</Button
                        >
                        <Button
                            :class="WHITE"
                            :disabled="!!run.sendRefusal"
                            data-test="month-next"
                            @click="chosen = 4"
                            >Next: approve</Button
                        >
                    </template>
                    <template v-else-if="step === 4 && run">
                        <Button
                            v-if="
                                status !== 'draft' &&
                                status !== 'locked' &&
                                !run.steps.return.refusal
                            "
                            :class="CLEAR"
                            :disabled="busy"
                            data-test="run-return"
                            @click="ask('return')"
                            >Return to draft</Button
                        >
                        <Button
                            v-if="status === 'draft'"
                            :class="canFinish ? CLEAR : WHITE"
                            :disabled="busy || !!refused"
                            data-test="run-send"
                            @click="ask('send')"
                            >{{
                                canFinish
                                    ? 'Send to the Director'
                                    : 'Send for approval'
                            }}</Button
                        >
                        <Button
                            v-if="canFinish"
                            :class="WHITE"
                            :disabled="busy"
                            data-test="run-finish"
                            @click="ask('finish')"
                            >Approve and lock</Button
                        >
                        <Button
                            v-else-if="
                                status === 'approved' && !run.steps.lock.refusal
                            "
                            :class="WHITE"
                            :disabled="busy"
                            data-test="run-lock"
                            @click="ask('lock')"
                            >Lock run</Button
                        >
                    </template>
                </div>
            </div>
            <ol
                class="mt-5 grid grid-cols-5 gap-2"
                aria-label="Steps"
                data-test="run-progress"
            >
                <li v-for="(name, i) in NAMES" :key="name" class="min-w-0">
                    <button
                        type="button"
                        class="block min-h-11 w-full rounded-md text-left text-[12.5px] leading-4 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none sm:min-h-0"
                        :class="[
                            step === i + 1
                                ? 'font-bold text-white'
                                : 'text-white/80',
                            canOpen(i + 1) && 'cursor-pointer hover:text-white',
                        ]"
                        :disabled="!canOpen(i + 1)"
                        :aria-current="step === i + 1 ? 'step' : undefined"
                        :aria-label="`Step ${i + 1}: ${name}`"
                        @click="chosen = i + 1"
                    >
                        <span
                            class="mb-1.5 block h-1.5 rounded-full"
                            :class="i < step ? 'bg-white' : 'bg-white/25'"
                        />
                        <span class="max-sm:sr-only"
                            ><template v-if="i + 1 < step && !(i === 0 && left)"
                                >✓ </template
                            >{{ name
                            }}<template v-if="i === 0 && left && step > 1">
                                · {{ left }}</template
                            ></span
                        >
                    </button>
                </li>
            </ol>
        </section>

        <ErrorState
            v-if="failure && !asking && !page.panel.person"
            :message="failure"
        />
        <p
            v-if="note"
            :class="HR_NOTE"
            role="status"
            data-test="run-draft-refusal"
        >
            {{ note }}
        </p>
        <p
            v-if="step === 2 && problem"
            class="text-[13px] text-destructive"
            role="alert"
        >
            {{ problem }}
        </p>

        <ul v-if="step === 1" class="grid gap-3.5 md:grid-cols-3">
            <li
                v-for="job in jobs"
                :key="job.title"
                :class="HR_CARD"
                class="flex flex-col p-5"
                data-test="month-waiting"
            >
                <span
                    class="text-[34px] leading-tight font-bold tabular-nums"
                    :class="!job.count && 'text-muted-foreground'"
                    >{{ job.count }}</span
                >
                <h3 class="font-semibold">{{ job.title }}</h3>
                <p class="mt-0.5 pb-3.5 text-[13px] text-muted-foreground">
                    {{ job.count ? job.text : 'Nothing waiting' }}
                </p>
                <Button
                    v-if="job.count"
                    variant="outline"
                    class="mt-auto w-full max-lg:min-h-11"
                    as-child
                    ><Link :href="job.href">{{ job.button }}</Link></Button
                >
            </li>
        </ul>

        <dl
            v-else-if="step === 2"
            class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-4"
        >
            <div v-for="tile in sources" :key="tile.label" :class="TILE">
                <dt class="text-[13px] text-muted-foreground">
                    {{ tile.label }}
                </dt>
                <dd class="font-semibold">{{ tile.value }}</dd>
            </div>
        </dl>

        <CheckPeople v-else-if="step === 3 && run" :run="run" :page="page" />

        <template v-else-if="step === 4 && run">
            <dl class="grid gap-3.5 sm:grid-cols-3" data-test="run-strip">
                <div v-for="tile in lastLook" :key="tile.label" :class="TILE">
                    <dt class="text-[13px] text-muted-foreground">
                        {{ tile.label }}
                    </dt>
                    <dd class="text-[17px] font-semibold tabular-nums">
                        {{ tile.value }}
                    </dd>
                </div>
            </dl>
            <details :class="HR_CARD" class="px-5 py-3" data-test="run-sums">
                <summary
                    class="min-h-8 cursor-pointer content-center text-[13.5px] font-semibold text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    How the total is made up
                </summary>
                <dl class="pt-1">
                    <div
                        v-for="row in sums"
                        :key="row.label"
                        class="flex items-baseline justify-between gap-3 border-t border-border/60 py-2 text-[13.5px]"
                        :class="row.strong && 'font-semibold'"
                    >
                        <dt>{{ row.label }}</dt>
                        <dd class="whitespace-nowrap tabular-nums">
                            {{ row.value }}
                        </dd>
                    </div>
                </dl>
            </details>
        </template>

        <div
            v-else-if="step === 5 && run?.files"
            id="files"
            class="scroll-mt-20"
        >
            <ExportsTab :runs="[run.files]" single />
        </div>
        <p v-else-if="step === 5 && run?.lockedAt" :class="HR_NOTE">
            Locked {{ on(run.lockedAt) }}.
        </p>

        <OperationalConfirmDialog
            v-if="run"
            :open="asking !== null"
            :title="dialog.title"
            :description="dialog.description"
            :hero="{
                label: 'Payroll run',
                value: run.month,
                detail: `${run.group} · net ${myr(run.total.net)}`,
            }"
            :confirm-label="dialog.label"
            processing-label="Saving…"
            :processing="busy"
            :error="failure"
            @update:open="(v: boolean) => !v && (asking = null)"
            @confirm="go"
        >
            <div v-if="asking === 'return'" class="grid gap-1.5">
                <Label for="run-return-reason"
                    ><span id="run-return-reason-label"
                        >Why it goes back *</span
                    ></Label
                >
                <OperationalSelect
                    id="run-return-reason"
                    v-model="returnReason"
                    labelledby="run-return-reason-label"
                    label="Why it goes back"
                    placeholder="Choose a reason"
                    trigger-class="max-lg:h-11"
                    :options="run.options.returnReasons"
                    :invalid="!!errors.reason"
                />
                <InputError :message="errors.reason" />
            </div>
        </OperationalConfirmDialog>
    </div>
</template>

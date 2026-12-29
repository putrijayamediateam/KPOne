<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import { ChevronDown, ChevronLeft, ChevronRight } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import CountNotes from '@/components/insights/CountNotes.vue';
import InsightsTabs from '@/components/insights/InsightsTabs.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { myr } from '@/types/billing';

// BIL-30: monthly sales targets per branch and per doctor (Director and Finance Officer). The server works out every
// figure; this page only shows them and sends a set, change or clear.

type Progress = {
    targetSen: number | null;
    achievedSen: number;
    balanceSen: number | null;
    overSen: number | null;
    neededPerDaySen: number | null;
    daysLeft: number | null;
    percent: number | null;
    reached: boolean;
    lockVersion: number;
};
type DoctorRow = Progress & { doctorId: number; name: string; canSet: boolean };
type BranchRow = Progress & {
    branchId: number;
    open: boolean;
    branch: string;
    code: string;
    doctors: DoctorRow[];
};

const props = defineProps<{
    salesTargets: {
        month: string;
        currentMonth: string;
        lastMonth: string;
        open: boolean;
        expectedBranchId: number;
        branches: BranchRow[];
    };
}>();

const view = computed(() => props.salesTargets);
const monthTitle = (month: string) =>
    new Date(`${month}-01T00:00:00`).toLocaleDateString('en-MY', {
        month: 'long',
        year: 'numeric',
    });
const shift = (month: string, by: number) => {
    const [y, m] = month.split('-').map(Number);
    const d = new Date(y, m - 1 + by, 1);

    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
};
const goTo = (month: string) =>
    router.get('/sales-targets', { month }, { preserveScroll: true });

const expanded = reactive<Record<number, boolean>>({});
const toggle = (branchId: number) => (expanded[branchId] = !expanded[branchId]);

const money = (sen: number | null) => (sen === null ? '—' : myr(sen));
const neededText = (row: Progress) => {
    if (row.targetSen === null || row.reached) {
        return '—';
    }

    if (row.daysLeft === null) {
        return 'Month ended';
    }

    return `${myr(row.neededPerDaySen ?? 0)} a day`;
};
const neededLabel = (row: Progress) =>
    row.targetSen !== null && !row.reached && row.daysLeft
        ? `Needed per day · ${row.daysLeft} ${row.daysLeft === 1 ? 'day' : 'days'} left`
        : 'Needed per day';
// Layout C (owner, 8 Dec 2026): branch and doctor lines share one grid so the columns line up.
const grid =
    'grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 gap-y-1.5 px-3 py-3 max-lg:[&>*:not(:first-child)]:col-span-2 lg:grid-cols-[minmax(0,1fr)_minmax(0,2.4fr)_minmax(0,1.3fr)_7rem_2rem] lg:items-center';
const barWidth = (row: Progress) =>
    `${Math.min(100, Math.max(0, row.percent ?? 0))}%`;

// The blue card: a sum of the branch lines the server sends; only branches with a target count towards the total.
const totals = computed(() => {
    const withTarget = view.value.branches.filter((b) => b.targetSen !== null);
    const targetSen = withTarget.reduce(
        (sum, b) => sum + (b.targetSen ?? 0),
        0,
    );
    const achievedSen = withTarget.reduce((sum, b) => sum + b.achievedSen, 0);

    return {
        targetSen,
        achievedSen,
        percent:
            targetSen > 0
                ? Math.floor((Math.max(0, achievedSen) * 100) / targetSen)
                : null,
        reached: withTarget.filter((b) => b.reached).length,
        behind: withTarget.filter((b) => !b.reached).length,
        noTarget: view.value.branches.length - withTarget.length,
    };
});
const daysLeft = computed(
    () =>
        view.value.branches.find((b) => b.daysLeft !== null)?.daysLeft ?? null,
);

// The set, change or clear dialog.
const open = ref(false);
const editing = ref<{
    title: string;
    branchId: number;
    doctorId: number | null;
    current: number | null;
} | null>(null);
const form = useForm({
    expected_branch_id: 0,
    branch_id: 0,
    month: '',
    doctor_user_id: null as number | null,
    amount: '',
    lock_version: 0,
    reason: '',
    idempotency_key: '',
});
const startEdit = (branch: BranchRow, doctor: DoctorRow | null) => {
    const row = doctor ?? branch;
    editing.value = {
        title: doctor ? `${doctor.name} at ${branch.branch}` : branch.branch,
        branchId: branch.branchId,
        doctorId: doctor?.doctorId ?? null,
        current: row.targetSen,
    };
    form.clearErrors();
    form.expected_branch_id = view.value.expectedBranchId;
    form.branch_id = branch.branchId;
    form.month = view.value.month;
    form.doctor_user_id = doctor?.doctorId ?? null;
    form.amount =
        row.targetSen === null ? '' : (row.targetSen / 100).toFixed(2);
    form.lock_version = row.lockVersion;
    form.reason = '';
    form.idempotency_key = crypto.randomUUID();
    open.value = true;
};
const changing = computed(() => editing.value?.current !== null);
const clearing = computed(() => changing.value && form.amount.trim() === '');
const missing = computed(() => {
    if (!changing.value && form.amount.trim() === '') {
        return 'Write the target in RM.';
    }

    if (changing.value && form.reason.trim() === '') {
        return clearing.value
            ? 'Write why the target is cleared to continue.'
            : 'Write why the target is changed to continue.';
    }

    return '';
});
const submit = () => {
    if (missing.value || form.processing) {
        return;
    }

    form.post('/sales-targets', {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
        onError: () => (form.idempotency_key = crypto.randomUUID()),
    });
};
</script>

<template>
    <Head title="Sales targets" />
    <main class="w-full space-y-4 px-4 py-6 md:px-6 lg:px-8">
        <PageHeader eyebrow="Insights" title="Sales targets" />

        <InsightsTabs />

        <!-- Layout C (owner, 8 Dec 2026): the month, the total for all branches and three counts in one blue card. -->
        <section
            class="space-y-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
            aria-labelledby="targets-month"
            data-testid="targets-hero"
        >
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                <nav aria-label="Month" class="flex items-center gap-1">
                    <button
                        type="button"
                        class="inline-flex size-11 items-center justify-center rounded-full bg-card/70 hover:bg-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-9"
                        data-testid="targets-previous"
                        @click="goTo(shift(view.month, -1))"
                    >
                        <ChevronLeft class="size-4" aria-hidden="true" />
                        <span class="sr-only">Previous month</span>
                    </button>
                    <h2
                        id="targets-month"
                        class="min-w-36 px-2 text-center text-lg font-semibold"
                        data-testid="targets-month"
                    >
                        {{ monthTitle(view.month) }}
                    </h2>
                    <button
                        type="button"
                        class="inline-flex size-11 items-center justify-center rounded-full bg-card/70 hover:bg-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-disabled:cursor-not-allowed aria-disabled:opacity-40 lg:size-9"
                        :aria-disabled="
                            view.month >= view.lastMonth ? 'true' : undefined
                        "
                        data-testid="targets-next"
                        @click="
                            view.month < view.lastMonth &&
                            goTo(shift(view.month, 1))
                        "
                    >
                        <ChevronRight class="size-4" aria-hidden="true" />
                        <span class="sr-only">Next month</span>
                    </button>
                </nav>
                <p
                    class="ms-auto text-sm text-muted-foreground"
                    data-testid="targets-days-left"
                >
                    <template v-if="!view.open"
                        >This month has ended. Its targets are shown read
                        only.</template
                    >
                    <template v-else-if="daysLeft !== null"
                        >{{ daysLeft }}
                        {{ daysLeft === 1 ? 'day' : 'days' }} left</template
                    >
                </p>
            </div>
            <dl
                class="grid gap-2 md:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))]"
            >
                <div class="rounded-xl bg-card/70 px-3 py-2">
                    <dt class="text-xs text-muted-foreground">
                        All branches with a target
                    </dt>
                    <dd data-testid="targets-total">
                        <template v-if="totals.targetSen > 0">
                            <span class="text-lg font-semibold tabular-nums">{{
                                myr(totals.achievedSen)
                            }}</span>
                            <span
                                class="text-sm text-muted-foreground tabular-nums"
                            >
                                of {{ myr(totals.targetSen) }} ·
                                {{ totals.percent }}%</span
                            >
                            <span
                                class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-card"
                                aria-hidden="true"
                                ><span
                                    class="block h-full rounded-full bg-primary"
                                    :style="{
                                        width: `${Math.min(100, totals.percent ?? 0)}%`,
                                    }"
                            /></span>
                        </template>
                        <span v-else class="text-sm text-muted-foreground"
                            >No branch target set yet.</span
                        >
                    </dd>
                </div>
                <div
                    v-for="tile in [
                        { label: 'Reached', value: totals.reached },
                        { label: 'Behind', value: totals.behind },
                        { label: 'No target', value: totals.noTarget },
                    ]"
                    :key="tile.label"
                    class="flex flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">
                        {{ tile.label }}
                    </dt>
                    <dd class="text-lg font-semibold tabular-nums">
                        {{ tile.value }}
                    </dd>
                </div>
            </dl>
        </section>

        <!-- One line per branch with a bar; ▾ shows its doctors underneath on the same grid. -->
        <ul
            class="rounded-2xl bg-card px-2 py-1 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Branches"
        >
            <li
                v-for="branch in view.branches"
                :key="branch.branchId"
                class="border-t first:border-t-0"
                :data-testid="`target-branch-${branch.code}`"
            >
                <div :class="grid">
                    <h3 class="min-w-0 font-semibold break-words">
                        {{ branch.branch }}
                    </h3>
                    <div class="min-w-0">
                        <p
                            v-if="branch.targetSen !== null"
                            class="tabular-nums"
                        >
                            <span class="font-semibold">{{
                                money(branch.achievedSen)
                            }}</span>
                            <span class="text-muted-foreground">
                                of {{ money(branch.targetSen) }} ·
                                {{ branch.percent }}%</span
                            >
                        </p>
                        <p v-else class="text-muted-foreground tabular-nums">
                            {{ money(branch.achievedSen) }} so far · no target
                        </p>
                        <span
                            v-if="branch.targetSen !== null"
                            class="mt-1.5 block h-1.5 overflow-hidden rounded-full bg-muted"
                            aria-hidden="true"
                            ><span
                                class="block h-full rounded-full"
                                :class="
                                    branch.reached ? 'bg-success' : 'bg-primary'
                                "
                                :style="{ width: barWidth(branch) }"
                        /></span>
                    </div>
                    <div class="min-w-0 text-sm">
                        <span
                            v-if="branch.reached"
                            class="inline-flex rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-medium whitespace-nowrap text-success"
                            >Reached · {{ money(branch.overSen) }} over</span
                        >
                        <template v-else-if="branch.targetSen !== null">
                            <p class="tabular-nums">
                                {{ money(branch.balanceSen) }} to go
                            </p>
                            <p class="text-xs text-muted-foreground">
                                <span
                                    :title="neededLabel(branch)"
                                    class="whitespace-nowrap tabular-nums"
                                    >{{ neededText(branch) }}</span
                                >
                            </p>
                        </template>
                    </div>
                    <div class="flex lg:justify-end">
                        <Button
                            v-if="branch.open"
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full lg:h-9"
                            :data-testid="`target-set-${branch.code}`"
                            @click="startEdit(branch, null)"
                            >{{
                                branch.targetSen === null
                                    ? 'Set target'
                                    : 'Change'
                            }}</Button
                        >
                    </div>
                    <button
                        v-if="branch.doctors.length"
                        type="button"
                        class="inline-flex size-11 items-center justify-center rounded-full text-muted-foreground hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:col-[2/3]! max-lg:row-start-1 lg:size-8"
                        :aria-expanded="
                            expanded[branch.branchId] ? 'true' : 'false'
                        "
                        :aria-label="`Doctors at ${branch.branch} (${branch.doctors.length})`"
                        @click="toggle(branch.branchId)"
                    >
                        <ChevronDown
                            class="size-4 transition-transform motion-reduce:transition-none"
                            :class="
                                expanded[branch.branchId] ? 'rotate-180' : ''
                            "
                            aria-hidden="true"
                        />
                    </button>
                </div>
                <ul
                    v-if="expanded[branch.branchId]"
                    class="mb-2 rounded-xl bg-muted/50"
                    :aria-label="`Doctors at ${branch.branch}`"
                >
                    <li
                        v-for="doctor in branch.doctors"
                        :key="doctor.doctorId"
                        :class="grid"
                        class="border-t border-background first:border-t-0"
                        :data-testid="`target-doctor-${doctor.doctorId}`"
                    >
                        <p class="min-w-0 pl-4 font-medium break-words">
                            {{ doctor.name }}
                        </p>
                        <div class="min-w-0">
                            <p
                                v-if="doctor.targetSen !== null"
                                class="tabular-nums"
                            >
                                {{ money(doctor.achievedSen) }}
                                <span class="text-muted-foreground">
                                    of {{ money(doctor.targetSen) }} ·
                                    {{ doctor.percent }}%</span
                                >
                            </p>
                            <p
                                v-else
                                class="text-muted-foreground tabular-nums"
                            >
                                {{ money(doctor.achievedSen) }} so far · no
                                target
                            </p>
                            <span
                                v-if="doctor.targetSen !== null"
                                class="mt-1.5 block h-1 overflow-hidden rounded-full bg-card"
                                aria-hidden="true"
                                ><span
                                    class="block h-full rounded-full"
                                    :class="
                                        doctor.reached
                                            ? 'bg-success'
                                            : 'bg-primary'
                                    "
                                    :style="{ width: barWidth(doctor) }"
                            /></span>
                        </div>
                        <div class="min-w-0 text-sm">
                            <span
                                v-if="doctor.reached"
                                class="inline-flex rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-medium whitespace-nowrap text-success"
                                >Reached ·
                                {{ money(doctor.overSen) }} over</span
                            >
                            <p
                                v-else-if="doctor.targetSen !== null"
                                class="text-xs text-muted-foreground"
                            >
                                <span
                                    :title="neededLabel(doctor)"
                                    class="whitespace-nowrap tabular-nums"
                                    >{{ neededText(doctor) }}</span
                                >
                            </p>
                        </div>
                        <div class="flex lg:justify-end">
                            <Button
                                v-if="
                                    branch.open &&
                                    (doctor.canSet || doctor.targetSen !== null)
                                "
                                type="button"
                                variant="outline"
                                class="h-11 rounded-full lg:h-9"
                                @click="startEdit(branch, doctor)"
                                >{{
                                    doctor.targetSen === null
                                        ? 'Set target'
                                        : 'Change'
                                }}</Button
                            >
                            <span
                                v-else-if="branch.open"
                                class="text-xs text-muted-foreground"
                                >Not at this branch this month</span
                            >
                        </div>
                        <span aria-hidden="true" class="max-lg:hidden"></span>
                    </li>
                </ul>
            </li>
        </ul>

        <CountNotes
            :lines="[
                {
                    label: 'Achieved',
                    text: 'net sales, the same figure as Insights.',
                },
                {
                    label: 'Doctors',
                    text: 'doctor lines can add up to less than the branch line: medicine-only (OTC) sales and doctors without a target are not in them. Doctor targets are separate goals.',
                },
            ]"
        />

        <Dialog v-model:open="open">
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                data-testid="target-dialog"
            >
                <DialogTitle>{{
                    changing ? 'Change target' : 'Set target'
                }}</DialogTitle>
                <ConfirmHero
                    :label="
                        editing?.current === null
                            ? 'Sales target'
                            : 'Target now'
                    "
                    :value="editing?.current ? myr(editing.current) : 'Not set'"
                    :detail="`${editing?.title} · ${monthTitle(view.month)}`"
                />
                <form @submit.prevent="submit">
                    <div class="form-panel">
                        <DialogDescription
                            >{{ editing?.title }}, {{ monthTitle(view.month) }}.
                            <template v-if="changing"
                                >Leave the amount empty to clear the
                                target.</template
                            ></DialogDescription
                        ><label class="grid gap-1 text-sm"
                            ><span>Target (RM)</span>
                            <Input
                                v-model="form.amount"
                                inputmode="decimal"
                                autocomplete="off"
                                class="h-11 lg:h-9"
                                data-testid="target-amount"
                            />
                        </label>
                        <InputError :message="form.errors.amount" />
                        <label v-if="changing" class="grid gap-1 text-sm"
                            ><span>{{
                                clearing
                                    ? 'Why is it cleared?'
                                    : 'Why is it changed?'
                            }}</span>
                            <textarea
                                v-model="form.reason"
                                maxlength="200"
                                rows="2"
                                class="rounded-md border border-input bg-background px-3 py-2 text-sm"
                                data-testid="target-reason"
                            />
                        </label>
                        <InputError :message="form.errors.reason" />
                        <InputError :message="form.errors.idempotency_key" />
                        <InputError :message="form.errors.expected_branch_id" />
                        <p
                            v-if="missing"
                            class="text-xs text-muted-foreground"
                            data-testid="target-missing"
                        >
                            {{ missing }}
                        </p>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="open = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="Boolean(missing) || form.processing"
                            data-testid="target-save"
                            >{{
                                clearing ? 'Clear target' : 'Save target'
                            }}</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </main>
</template>

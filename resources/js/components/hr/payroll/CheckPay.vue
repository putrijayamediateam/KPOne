<script setup lang="ts">
// One person's pay on a run (owner pick B, 29 Dec 2026): this month beside the last one, how it is worked out, MTD and
// manual lines on a draft, and Next person, so nobody goes back to the list in between.
import { Link } from '@inertiajs/vue3';
import { ChevronDown, Plus, X } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { ErrorState } from '@/components/ui/state';
import type {
    PayrollRunPage,
    PayrollRunPageProps,
} from '@/composables/hr/usePayrollRunPage';
import { dots, HR_CHIP } from '@/lib/hr-ui';
import { myr } from '@/types/billing';
import NetPayLine from './NetPayLine.vue';
import RmInput from './RmInput.vue';
import { difference, signed } from './types';

const props = defineProps<{
    run: PayrollRunPageProps['run'];
    page: PayrollRunPage;
    /** The people to walk through, in the order the list showed them. */
    order: string[];
}>();
const {
    errors,
    failure,
    busy,
    sections,
    shownLines,
    mtdNote,
    panel,
    openPerson,
    current: liveCurrent,
    saveMtd,
    manual,
    addManual,
    manualLines,
    removeManual,
} = props.page;

// The MTD change and the manual line form stay folded until asked for, and open by themselves when the server sends an
// error for one of their fields (owner picked B, 9 Dec).
const mtdOpen = ref(false);
const addOpen = ref(false);
watch(
    () => panel.person,
    () => {
        mtdOpen.value = false;
        addOpen.value = false;
    },
);
watch(errors, (e) => {
    if (e.mtd) {
        mtdOpen.value = true;
    }

    if (e.item_type_id || e.amount || e.reason_code || e.worker_id) {
        addOpen.value = true;
    }
});
const linePill = (active: boolean) =>
    active
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
// Owner, 9 Dec 2026: the name reads first and the working ("10.00% of RM 3,100.00") sits small underneath.
const lineParts = (text: string) => {
    const at = text.indexOf(' · ');

    return at < 0
        ? { name: text, detail: '' }
        : {
              name: text.slice(0, at),
              detail: text.slice(at + 3).replace(' (to the nearest sen)', ''),
          };
};
const SHEET_CARD = 'flex flex-col gap-1 rounded-[14px] bg-muted/50 px-4 py-3';
// The pop-up keeps showing the last person while it closes, so no empty band flashes.
const lastShown = ref<typeof liveCurrent.value>(null);
watch(liveCurrent, (v) => v && (lastShown.value = v), { immediate: true });
const current = computed(() => liveCurrent.value ?? lastShown.value);
// The pop-up itself takes the focus, so a folded section does not open with a ring around it.
const focusPopup = (event: Event) => {
    event.preventDefault();
    (event.currentTarget as HTMLElement | null)?.focus();
};
const at = computed(() => props.order.indexOf(current.value?.id ?? ''));
const go = (step: 1 | -1) => {
    const next = props.run.people.find(
        (p) => p.id === props.order[at.value + step],
    );

    if (next) {
        openPerson(next);
    }
};
const thisMonth = computed(() => props.run.month.split(' ')[0]);
const hero = computed(() => {
    const p = current.value;
    const last = props.run.previous?.label;

    return {
        label: dots(p?.name, p?.role),
        value: myr(p?.totals.net ?? 0),
        detail: !p?.compare
            ? `Net pay · ${props.run.month}`
            : p.compare.isNew
              ? 'First payroll in KPJaya'
              : difference(p.compare.differenceSen, last ?? 'last month'),
    };
});
</script>

<template>
    <HrFormDialog
        :open="panel.person !== null"
        :title="
            order.length > 1 && at >= 0
                ? `Check pay · ${at + 1} of ${order.length}`
                : 'Check pay'
        "
        :hero="hero"
        width="sm:max-w-[600px]"
        data-test="run-lines"
        class="outline-none"
        @open-auto-focus="focusPopup"
        @update:open="(v: boolean) => !v && (panel.person = null)"
    >
        <div v-if="current" class="flex flex-col gap-3">
            <ErrorState v-if="failure" :message="failure" />
            <div
                v-if="current.errors.length || current.warnings.length"
                class="flex flex-wrap items-center gap-1.5 text-sm"
                data-test="run-lines-checks"
            >
                <span class="font-semibold">To check</span>
                <span
                    v-for="e in current.errors"
                    :key="e"
                    :class="HR_CHIP.red"
                    class="!whitespace-normal"
                    >{{ e }}</span
                >
                <span
                    v-for="w in current.warnings"
                    :key="w"
                    :class="HR_CHIP.amber"
                    class="!whitespace-normal"
                    >{{ w }}</span
                >
            </div>
            <div
                v-if="current.profileWaiting || current.bankWaiting"
                class="flex flex-wrap items-center gap-x-4 text-[13px]"
            >
                <Link
                    v-if="current.profileWaiting"
                    :href="`/hr/payroll?tab=profiles&person=${current.id}`"
                    class="font-semibold text-primary hover:underline"
                    data-test="run-confirm-pay"
                    >Open the new pay</Link
                >
                <Link
                    v-if="current.bankWaiting && current.workerFile"
                    :href="current.workerFile"
                    class="font-semibold text-primary hover:underline"
                    >Open the bank details</Link
                >
                <span
                    v-if="run.status === 'draft'"
                    class="text-muted-foreground"
                    >Then press Prepare again.</span
                >
            </div>
            <table
                v-if="current.compare && !current.compare.isNew"
                class="w-full text-[13.5px] tabular-nums"
                data-test="run-compare"
            >
                <thead class="text-right text-[13px] text-muted-foreground">
                    <tr>
                        <th scope="col"><span class="sr-only">Part</span></th>
                        <th scope="col" class="px-2 py-1.5 font-semibold">
                            {{ run.previous?.label }}
                        </th>
                        <th scope="col" class="py-1.5 pl-2 font-semibold">
                            {{ thisMonth }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="row in current.compare.rows"
                        :key="row.label"
                        class="border-t border-border/60"
                    >
                        <th
                            scope="row"
                            class="py-2.5 pr-2 text-left font-normal"
                        >
                            {{ row.label }}
                        </th>
                        <td class="px-2 py-2.5 text-right whitespace-nowrap">
                            {{ signed(row.beforeSen) }}
                        </td>
                        <td
                            class="py-2.5 pl-2 text-right whitespace-nowrap"
                            :class="
                                row.beforeSen !== row.nowSen &&
                                'font-bold text-primary'
                            "
                        >
                            {{ signed(row.nowSen) }}
                        </td>
                    </tr>
                    <tr class="border-t border-border/60 font-semibold">
                        <th scope="row" class="py-2.5 pr-2 text-left">
                            Net pay
                        </th>
                        <td class="px-2 py-2.5 text-right whitespace-nowrap">
                            {{
                                myr(
                                    current.totals.net -
                                        current.compare.differenceSen,
                                )
                            }}
                        </td>
                        <td class="py-2.5 pl-2 text-right whitespace-nowrap">
                            {{ myr(current.totals.net) }}
                        </td>
                    </tr>
                </tbody>
            </table>
            <details
                class="group/sum text-sm"
                :open="!current.compare || current.compare.isNew"
                data-test="run-lines-sum"
            >
                <summary
                    class="flex min-h-9 cursor-pointer list-none items-center gap-1 font-medium text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden"
                >
                    How net pay is worked out
                    <ChevronDown
                        class="size-4 transition-transform group-open/sum:rotate-180"
                        aria-hidden="true"
                    />
                </summary>
                <div class="flex flex-col gap-3 pt-2">
                    <template v-for="s in sections" :key="s.key">
                        <component
                            :is="s.key === 'employer' ? 'details' : 'section'"
                            v-if="shownLines(current.lines, s.key).length"
                            :class="[SHEET_CARD, 'group']"
                        >
                            <component
                                :is="s.key === 'employer' ? 'summary' : 'div'"
                                class="flex items-center justify-between gap-3 text-sm font-semibold"
                                :class="
                                    s.key === 'employer' &&
                                    'min-h-8 cursor-pointer list-none text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none [&::-webkit-details-marker]:hidden'
                                "
                            >
                                <h4 class="flex items-center gap-1">
                                    {{ s.label }}
                                    <ChevronDown
                                        v-if="s.key === 'employer'"
                                        class="size-4 transition-transform group-open:rotate-180"
                                        aria-hidden="true"
                                    />
                                </h4>
                                <span class="whitespace-nowrap tabular-nums">{{
                                    myr(current.totals[s.key])
                                }}</span>
                            </component>
                            <ul class="flex flex-col text-sm">
                                <li
                                    v-for="(l, i) in shownLines(
                                        current.lines,
                                        s.key,
                                    )"
                                    :key="i"
                                    class="flex justify-between gap-3 py-1"
                                >
                                    <span class="min-w-0 break-words"
                                        >{{ lineParts(l.explanation).name
                                        }}<span
                                            v-if="
                                                lineParts(l.explanation).detail
                                            "
                                            class="block text-xs text-muted-foreground"
                                            >{{
                                                lineParts(l.explanation).detail
                                            }}</span
                                        ></span
                                    >
                                    <span
                                        class="shrink-0 whitespace-nowrap tabular-nums"
                                        >{{ myr(l.amountSen) }}</span
                                    >
                                </li>
                            </ul>
                            <p
                                v-if="s.key === 'mtd' && mtdNote(current.lines)"
                                class="text-xs text-muted-foreground"
                                data-test="run-mtd-note"
                            >
                                {{ mtdNote(current.lines) }}
                            </p>
                        </component>
                    </template>
                    <NetPayLine :totals="current.totals" />
                </div>
            </details>

            <!-- Owner picked B (9 Dec): the MTD change and manual lines open in place only when needed. -->
            <section v-if="run.canEdit && current.needsMtd" :class="SHEET_CARD">
                <button
                    type="button"
                    class="flex min-h-11 items-center justify-between gap-2 text-left text-sm font-medium text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :aria-expanded="mtdOpen"
                    aria-controls="run-mtd-form"
                    data-test="run-mtd-toggle"
                    @click="mtdOpen = !mtdOpen"
                >
                    Change MTD for this run
                    <ChevronDown
                        class="size-4 transition-transform"
                        :class="mtdOpen && 'rotate-180'"
                        aria-hidden="true"
                    />
                </button>
                <form
                    v-show="mtdOpen"
                    id="run-mtd-form"
                    class="flex flex-col gap-2 pb-1"
                    @submit.prevent="saveMtd"
                >
                    <Label for="run-mtd">MTD (PCB) for this run</Label>
                    <div class="flex flex-wrap items-center gap-2">
                        <RmInput
                            id="run-mtd"
                            v-model="panel.mtd"
                            describedby="run-mtd-help"
                            :invalid="!!errors.mtd"
                        />
                        <Button
                            type="submit"
                            variant="ghost"
                            class="text-primary max-lg:min-h-11"
                            :disabled="busy || !!run.draftRefusal"
                            data-test="run-mtd-save"
                            >Save MTD</Button
                        >
                    </div>
                    <!-- prettier-ignore -->
                    <p id="run-mtd-help" class="text-xs text-muted-foreground">
                            KPJaya works out MTD when the pay profile has MTD
                            details and the year's MTD schedule is checked. A
                            figure saved here replaces it for this run; leave it
                            empty to use the worked-out figure.
                        </p>
                    <InputError :message="errors.mtd" />
                </form>
            </section>
            <section v-if="run.canEdit" :class="SHEET_CARD">
                <h4 class="text-sm font-semibold">Manual lines</h4>
                <ul
                    v-if="manualLines.length"
                    class="flex flex-col gap-1 text-sm"
                >
                    <li
                        v-for="(l, i) in manualLines"
                        :key="i"
                        class="flex items-center justify-between gap-2 rounded-[12px] bg-muted px-3 py-1"
                    >
                        <span class="min-w-0 break-words"
                            >{{ l.explanation }} · {{ myr(l.amountSen) }}</span
                        >
                        <Button
                            variant="ghost"
                            size="icon"
                            class="size-11 shrink-0 rounded-full lg:size-8"
                            :aria-label="`Remove manual line ${i + 1}`"
                            :disabled="busy || !!run.draftRefusal"
                            @click="removeManual(i)"
                            ><X class="size-4" aria-hidden="true"
                        /></Button>
                    </li>
                </ul>
                <button
                    type="button"
                    class="flex min-h-11 items-center gap-1.5 self-start text-sm font-medium text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :aria-expanded="addOpen"
                    aria-controls="run-manual-form"
                    data-test="run-manual-toggle"
                    @click="addOpen = !addOpen"
                >
                    <Plus class="size-4" aria-hidden="true" />Add a manual line
                </button>
                <form
                    v-show="addOpen"
                    id="run-manual-form"
                    class="flex flex-col gap-3 pb-1"
                    @submit.prevent="addManual"
                >
                    <div class="grid gap-1.5">
                        <Label for="manual-type"
                            ><span id="manual-type-label"
                                >Pay item type *</span
                            ></Label
                        >
                        <div
                            v-if="run.options.itemTypes.length <= 5"
                            id="manual-type"
                            class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="manual-type-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="t in run.options.itemTypes"
                                :key="t.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                :class="
                                    linePill(manual.type === String(t.value))
                                "
                                :aria-pressed="manual.type === String(t.value)"
                                @click="manual.type = String(t.value)"
                                >{{ t.label }}</Button
                            >
                        </div>
                        <OperationalSelect
                            v-else
                            id="manual-type"
                            v-model="manual.type"
                            labelledby="manual-type-label"
                            label="Pay item type"
                            placeholder="Choose a type"
                            trigger-class="max-lg:h-11"
                            :options="run.options.itemTypes"
                            :invalid="!!errors.item_type_id"
                        />
                        <InputError :message="errors.item_type_id" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="manual-amount">Amount *</Label>
                        <RmInput
                            id="manual-amount"
                            v-model="manual.amount"
                            :invalid="!!errors.amount"
                        />
                        <InputError :message="errors.amount" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="manual-reason"
                            ><span id="manual-reason-label">Why *</span></Label
                        >
                        <div
                            id="manual-reason"
                            class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="manual-reason-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="r in run.options.manualReasons"
                                :key="r.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="
                                    linePill(manual.reason === String(r.value))
                                "
                                :aria-pressed="
                                    manual.reason === String(r.value)
                                "
                                @click="manual.reason = String(r.value)"
                                >{{ r.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.reason_code" />
                    </div>
                    <InputError :message="errors.worker_id" />
                    <Button
                        type="submit"
                        variant="ghost"
                        class="self-start text-primary max-lg:min-h-11"
                        :disabled="busy || !!run.draftRefusal"
                        data-test="run-manual-add"
                        ><Plus class="size-4" aria-hidden="true" />Add
                        line</Button
                    >
                </form>
            </section>
            <Link
                v-if="current.payslipId"
                :href="`/hr/payslips/${current.payslipId}`"
                class="w-fit text-[13px] font-semibold text-primary hover:underline"
                data-test="run-lines-payslip"
                >Open payslip</Link
            >
        </div>
        <template #foot>
            <template v-if="order.length > 1">
                <Button
                    type="button"
                    variant="outline"
                    :disabled="at <= 0"
                    data-test="run-previous-person"
                    @click="go(-1)"
                    >Previous</Button
                >
                <Button
                    v-if="at < order.length - 1"
                    type="button"
                    data-test="run-next-person"
                    @click="go(1)"
                    >Next person</Button
                >
                <Button v-else type="button" @click="panel.person = null"
                    >Done</Button
                >
            </template>
            <Button
                v-else
                type="button"
                variant="outline"
                @click="panel.person = null"
                >Close</Button
            >
        </template>
    </HrFormDialog>
</template>

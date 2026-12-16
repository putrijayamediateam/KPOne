<script setup lang="ts">
// HR-7b Runs tab (HR-PLAN 16.9): one card per run with a worded status, and Prepare a run for a pay group and month.
// Managers' own pay and locums stay outside KPJaya in v1.
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { useRunsTab } from '@/composables/hr/useRunsTab';
import type { RunsTabProps } from '@/composables/hr/useRunsTab';
import { openRow } from '@/composables/useRowLink';
import { myr } from '@/types/billing';
import { on, runWords } from './types';

const props = defineProps<RunsTabProps>();
const { errors, form, kinds, prepare } = useRunsTab(props);

// Page 81 layout C (owner, 9 Dec 2026): Prepare a run sits in the blue hero beside the last locked run.
const HERO =
    'relative flex flex-col gap-5 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-6 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const lastLocked = computed(
    () => props.runs.find((r) => r.status === 'locked') ?? null,
);
const kindWord = (kind: string) =>
    kinds.find((k) => k.value === kind)?.label ?? kind;
</script>

<template>
    <section
        aria-labelledby="runs-title"
        class="flex flex-col gap-4"
        data-test="payroll-runs"
    >
        <h2 id="runs-title" class="sr-only">Payroll runs</h2>
        <form
            :class="HERO"
            aria-labelledby="prepare-title"
            data-test="run-prepare"
            @submit.prevent="prepare"
        >
            <span
                aria-hidden="true"
                class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
            ></span>
            <div class="relative flex min-w-0 flex-1 flex-col gap-3">
                <h3 id="prepare-title" class="text-[17px] font-semibold">
                    Prepare a run
                </h3>
                <p v-if="!ready" class="text-[13px] opacity-90">
                    Add a pay group, pay profiles and checked tables first.
                </p>
                <p
                    v-if="prepareRefusal"
                    id="prepare-refusal"
                    class="text-[13px] opacity-90"
                >
                    {{ prepareRefusal }}
                </p>
                <div class="flex flex-wrap items-end gap-3 text-foreground">
                    <div class="grid min-w-48 gap-1.5">
                        <Label for="run-group" class="text-white"
                            ><span id="run-group-label"
                                >Pay group *</span
                            ></Label
                        >
                        <OperationalSelect
                            id="run-group"
                            v-model="form.group"
                            labelledby="run-group-label"
                            label="Pay group"
                            placeholder="Choose a pay group"
                            trigger-class="max-lg:!h-11"
                            :options="groups"
                            :invalid="!!errors.pay_group_id"
                        />
                        <InputError :message="errors.pay_group_id" />
                    </div>
                    <div class="grid min-w-40 gap-1.5">
                        <Label for="run-month" class="text-white"
                            ><span id="run-month-label">Month *</span></Label
                        >
                        <OperationalSelect
                            id="run-month"
                            v-model="form.month"
                            labelledby="run-month-label"
                            label="Month"
                            trigger-class="max-lg:!h-11"
                            :options="months"
                            :invalid="!!errors.month"
                        />
                        <InputError :message="errors.month" />
                    </div>
                    <div class="grid min-w-56 gap-1.5">
                        <Label for="run-kind" class="text-white"
                            ><span id="run-kind-label">Kind</span></Label
                        >
                        <OperationalSelect
                            id="run-kind"
                            v-model="form.kind"
                            labelledby="run-kind-label"
                            label="Kind"
                            trigger-class="max-lg:!h-11"
                            :options="kinds"
                        />
                    </div>
                </div>
                <Button
                    type="submit"
                    class="self-start bg-white text-[#0062cc] hover:bg-white/90 max-lg:min-h-11"
                    :disabled="
                        form.processing || !groups.length || !!prepareRefusal
                    "
                    :aria-describedby="
                        prepareRefusal ? 'prepare-refusal' : undefined
                    "
                    data-test="run-prepare-send"
                    >{{
                        form.processing ? 'Preparing…' : 'Prepare run'
                    }}</Button
                >
            </div>
            <div
                class="relative flex min-w-44 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3"
                data-test="last-locked-run"
            >
                <span class="text-[12px] opacity-85">Last locked run</span>
                <template v-if="lastLocked"
                    ><span class="text-[20px] font-bold">{{
                        lastLocked.month
                    }}</span
                    ><span class="text-[12.5px] tabular-nums opacity-90"
                        >net {{ myr(lastLocked.netSen) }}</span
                    ></template
                >
                <span v-else class="text-[17px] font-bold">None yet</span>
            </div>
        </form>
        <p class="text-[13px] text-muted-foreground">
            In this first version, the Director's and the HR Manager's own pay
            is kept outside KPJaya, and locums are paid outside it too.
        </p>

        <EmptyState
            v-if="!runs.length"
            title="No runs yet."
            description="Prepare a run for a pay group and month. Nothing is paid or filed by KPJaya."
        />
        <div
            v-if="runs.length"
            class="hidden rounded-[26px] bg-card p-2 shadow-card ring-1 ring-foreground/[0.04] lg:block"
        >
            <table class="w-full text-sm" aria-label="Payroll runs">
                <thead>
                    <tr
                        class="text-left text-[12px] font-semibold text-muted-foreground"
                    >
                        <th scope="col" class="px-3 py-2">Run</th>
                        <th scope="col" class="px-3 py-2">Kind</th>
                        <th scope="col" class="px-3 py-2 text-right">People</th>
                        <th scope="col" class="px-3 py-2 text-right">Net</th>
                        <th scope="col" class="px-3 py-2">Status</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="r in runs"
                        :key="r.id"
                        class="cursor-pointer border-t border-foreground/[0.06] hover:bg-muted/40"
                        @click="openRow($event, `/hr/payroll/runs/${r.id}`)"
                    >
                        <td class="px-3 py-2.5">
                            <Link
                                :href="`/hr/payroll/runs/${r.id}`"
                                class="font-semibold underline-offset-2 hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                >{{ r.group }} · {{ r.month }}</Link
                            >
                            <span
                                v-if="r.lockedAt || r.errors"
                                class="block text-xs text-muted-foreground"
                                ><template v-if="r.lockedAt"
                                    >locked {{ on(r.lockedAt) }}</template
                                ><template v-if="r.lockedAt && r.errors">
                                    · </template
                                ><template v-if="r.errors"
                                    >{{ r.errors }}
                                    {{
                                        r.errors === 1 ? 'error' : 'errors'
                                    }}</template
                                ></span
                            >
                        </td>
                        <td class="px-3 py-2.5">{{ kindWord(r.kind) }}</td>
                        <td class="px-3 py-2.5 text-right tabular-nums">
                            {{ r.people }}
                        </td>
                        <td
                            class="px-3 py-2.5 text-right font-semibold tabular-nums"
                        >
                            {{ myr(r.netSen) }}
                        </td>
                        <td class="px-3 py-2.5">
                            <StatusBadge
                                :status="r.status"
                                :label="runWords[r.status]"
                                :tone="
                                    r.status === 'approved' ||
                                    r.status === 'locked'
                                        ? 'success'
                                        : 'neutral'
                                "
                            />
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <ul v-if="runs.length" class="flex flex-col gap-3 lg:hidden">
            <li v-for="r in runs" :key="r.id">
                <Link
                    :href="`/hr/payroll/runs/${r.id}`"
                    class="flex flex-wrap items-start justify-between gap-2 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04] hover:bg-muted/40 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    data-test="payroll-run"
                >
                    <span class="min-w-0">
                        <span class="block font-semibold break-words"
                            >{{ r.group }} · {{ r.month
                            }}{{
                                r.kind === 'adjustment' ? ' · adjustment' : ''
                            }}</span
                        >
                        <span class="block text-sm text-muted-foreground"
                            >{{ r.people }}
                            {{ r.people === 1 ? 'person' : 'people' }} · net
                            {{ myr(r.netSen)
                            }}<template v-if="r.errors">
                                · {{ r.errors }}
                                {{
                                    r.errors === 1 ? 'error' : 'errors'
                                }}</template
                            ><template v-if="r.lockedAt">
                                · locked {{ on(r.lockedAt) }}</template
                            ></span
                        >
                    </span>
                    <StatusBadge
                        :status="r.status"
                        :label="runWords[r.status]"
                        :tone="
                            r.status === 'approved' || r.status === 'locked'
                                ? 'success'
                                : 'neutral'
                        "
                    />
                </Link>
            </li>
        </ul>
    </section>
</template>

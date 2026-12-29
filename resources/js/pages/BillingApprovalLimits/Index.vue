<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import InvoiceAdjustmentThreshold from '@/components/billing/InvoiceAdjustmentThreshold.vue';
import MoneySetupTabs from '@/components/billing/MoneySetupTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { myr, toSen } from '@/types/billing';

type Capability = 'panel' | 'deferment';
type ApproverRow = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    canPanelApprove: boolean;
    canDefermentApprove: boolean;
    panelLimitSen: number | null;
    defermentLimitSen: number | null;
};

const props = defineProps<{
    branch: { id: number; name: string };
    approvers: ApproverRow[];
    adjustmentThreshold: {
        configured: boolean;
        limitSen: number | null;
        lockVersion: number;
    };
}>();

const box =
    'h-11 w-full rounded-[10px] border-0 !border-[1px] border-[#d2d2d7] bg-card px-3 text-[15px] font-normal tabular-nums outline-none focus-visible:border-primary dark:border-white/15';
const capabilityLabel = (capability: Capability) =>
    capability === 'panel'
        ? 'Panel approval limit'
        : 'Pay later approval limit';
const canSet = (row: ApproverRow, capability: Capability) =>
    capability === 'panel' ? row.canPanelApprove : row.canDefermentApprove;
const currentLimit = (row: ApproverRow, capability: Capability) =>
    capability === 'panel' ? row.panelLimitSen : row.defermentLimitSen;
const limitText = (sen: number | null) =>
    typeof sen === 'number' && Number.isSafeInteger(sen) && sen >= 0
        ? `${myr(sen)} per invoice`
        : '—';
const inRinggit = (sen: number | null) =>
    sen === null ? '' : (sen / 100).toFixed(2);
// One limit call at a time (no double save). Limits are typed in ringgit and sent in sen.
const saving = ref(false);
const editing = ref<ApproverRow | null>(null);
const amounts = reactive<Record<Capability, string>>({
    panel: '',
    deferment: '',
});
const fieldErrors = reactive<Partial<Record<Capability, string>>>({});
const openEdit = (row: ApproverRow) => {
    amounts.panel = inRinggit(row.panelLimitSen);
    amounts.deferment = inRinggit(row.defermentLimitSen);
    fieldErrors.panel = fieldErrors.deferment = undefined;
    editing.value = row;
};
const changed = (capability: Capability) => {
    const row = editing.value;

    return (
        row !== null &&
        canSet(row, capability) &&
        amounts[capability].trim() !== inRinggit(currentLimit(row, capability))
    );
};
// An emptied box never removes a limit by accident: Clear limit does that, and asks first.
const hintFor = (capability: Capability) => {
    if (!changed(capability)) {
        return undefined;
    }

    if (amounts[capability].trim() === '') {
        return 'To remove this limit, use Clear limit.';
    }

    return toSen(amounts[capability]) === null
        ? 'Enter an amount in ringgit, with at most two decimal places.'
        : undefined;
};
const changes = computed(() =>
    (['panel', 'deferment'] as const).filter(changed),
);
const canSave = computed(
    () =>
        !saving.value &&
        changes.value.length > 0 &&
        changes.value.every((capability) => !hintFor(capability)),
);
// Each limit is its own audited call, so the second goes only after the first is saved.
const saveLimits = (queue: Capability[] = [...changes.value]) => {
    const row = editing.value;
    const [capability, ...rest] = queue;

    if (row === null) {
        return;
    }

    if (capability === undefined) {
        editing.value = null;

        return;
    }

    let saved = false;
    saving.value = true;
    fieldErrors[capability] = undefined;
    router.post(
        '/billing-approval-limits',
        {
            expected_branch_id: props.branch.id,
            user_id: row.id,
            capability,
            limit_sen: toSen(amounts[capability]),
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                fieldErrors[capability] =
                    errors.limit_sen ??
                    errors.user_id ??
                    errors.capability ??
                    errors.expected_branch_id;
                // What was saved before the error is now the starting point.
                editing.value =
                    props.approvers.find((item) => item.id === row.id) ?? null;
            },
            onSuccess: () => (saved = true),
            onFinish: () => {
                saving.value = false;

                if (saved) {
                    saveLimits(rest);
                }
            },
        },
    );
};

const clearing = ref<{ row: ApproverRow; capability: Capability } | null>(null);
const clearError = ref('');
const askClear = (row: ApproverRow, capability: Capability) => {
    clearError.value = '';
    editing.value = null;
    clearing.value = { row, capability };
};
const clearLimit = () => {
    if (!clearing.value || saving.value) {
        return;
    }

    const { row, capability } = clearing.value;
    saving.value = true;
    clearError.value = '';
    router.post(
        '/billing-approval-limits/clear',
        {
            expected_branch_id: props.branch.id,
            user_id: row.id,
            capability,
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                clearError.value =
                    errors.user_id ??
                    errors.capability ??
                    errors.expected_branch_id ??
                    'The limit was not cleared.';
            },
            onSuccess: () => (clearing.value = null),
            onFinish: () => (saving.value = false),
        },
    );
};
</script>

<template>
    <Head title="Approval limits" />
    <main class="flex w-full flex-1 flex-col gap-4 px-4 py-6 md:px-6 lg:px-8">
        <PageHeader title="Money setup" :description="branch.name" />
        <MoneySetupTabs current="limits" />

        <!-- Billing and Panel page 10 (owner, 28 Dec 2026): one table like the prototype; limits are typed in ringgit in a pop-up. -->
        <section
            class="min-w-0 space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
        >
            <div>
                <h2 class="text-[16px] font-semibold">Approver limits</h2>
                <p class="text-[13px] text-muted-foreground">
                    A blank limit means none is set for this approver.
                </p>
            </div>
            <p
                v-if="approvers.length === 0"
                class="rounded-[14px] bg-[#f5f6f8] p-6 text-center text-[13px] text-muted-foreground dark:bg-white/5"
            >
                No branch-assigned approvers were found for this branch.
            </p>
            <table v-else class="w-full text-left text-[13.5px] max-md:block">
                <thead class="max-md:hidden">
                    <tr
                        class="border-b text-[12.5px] text-muted-foreground [&_th]:py-2.5 [&_th]:pr-3 [&_th]:font-medium"
                    >
                        <th class="pl-2">Approver</th>
                        <th>Panel limit</th>
                        <th>Pay later limit</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y max-md:block">
                    <tr
                        v-for="row in approvers"
                        :key="row.id"
                        data-testid="approver-limit-row"
                        class="align-middle max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2 max-md:py-3 [&_td]:py-3 [&_td]:pr-3 max-md:[&_td]:px-0 max-md:[&_td]:py-0"
                    >
                        <td class="pl-2 max-md:col-span-2">
                            <div class="font-semibold">{{ row.name }}</div>
                            <div
                                class="text-[12.5px] break-all text-muted-foreground"
                            >
                                {{
                                    [row.role, row.email]
                                        .filter(Boolean)
                                        .join(' · ')
                                }}
                            </div>
                        </td>
                        <td class="tabular-nums">
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Panel limit
                            </div>
                            <span
                                v-if="!row.canPanelApprove"
                                class="text-muted-foreground"
                                >No permission</span
                            >
                            <span
                                v-else-if="row.panelLimitSen === null"
                                class="text-muted-foreground"
                                >No limit set</span
                            >
                            <template v-else>{{
                                limitText(row.panelLimitSen)
                            }}</template>
                        </td>
                        <td class="tabular-nums">
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Pay later limit
                            </div>
                            <span
                                v-if="!row.canDefermentApprove"
                                class="text-muted-foreground"
                                >No permission</span
                            >
                            <span
                                v-else-if="row.defermentLimitSen === null"
                                class="text-muted-foreground"
                                >No limit set</span
                            >
                            <template v-else>{{
                                limitText(row.defermentLimitSen)
                            }}</template>
                        </td>
                        <td class="max-md:col-span-2">
                            <div class="flex gap-2 md:justify-end">
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-9 rounded-full px-5 font-semibold max-lg:h-11"
                                    :aria-label="`Change the limits of ${row.name}`"
                                    @click="openEdit(row)"
                                    >Change</Button
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
        <InvoiceAdjustmentThreshold
            :branch-id="branch.id"
            :branch-name="branch.name"
            :threshold="adjustmentThreshold"
        />

        <Dialog
            :open="editing !== null"
            @update:open="!$event && !saving && (editing = null)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                v-if="editing"
            >
                <DialogTitle>{{ editing.name }}</DialogTitle>
                <ConfirmHero
                    label="Approval limit"
                    :value="editing.name"
                    :detail="
                        [editing.role, branch.name].filter(Boolean).join(' · ')
                    "
                />
                <form @submit.prevent="canSave && saveLimits()">
                    <div class="form-panel">
                        <DialogDescription class="sr-only">{{
                            [editing.role, branch.name]
                                .filter(Boolean)
                                .join(' · ')
                        }}</DialogDescription>
                        <div
                            v-if="editing.canPanelApprove"
                            class="grid gap-1 text-[13px] font-medium"
                        >
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <label for="limit-panel"
                                    >Panel approval limit (RM)</label
                                >
                                <button
                                    v-if="
                                        currentLimit(editing, 'panel') !== null
                                    "
                                    type="button"
                                    class="font-semibold text-destructive hover:underline max-lg:min-h-11"
                                    @click="askClear(editing, 'panel')"
                                >
                                    Clear limit
                                </button>
                            </div>
                            <input
                                id="limit-panel"
                                v-model="amounts.panel"
                                :class="box"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0.00"
                                :aria-label="`Panel approval limit (RM) for ${editing.name}`"
                            />
                            <InputError
                                :message="fieldErrors.panel ?? hintFor('panel')"
                            />
                        </div>
                        <p
                            v-else
                            class="rounded-[14px] bg-[#f5f6f8] px-3 py-2.5 text-[13px] text-muted-foreground dark:bg-white/5"
                        >
                            No Panel approval permission.
                        </p>
                        <div
                            v-if="editing.canDefermentApprove"
                            class="grid gap-1 text-[13px] font-medium"
                        >
                            <div
                                class="flex items-center justify-between gap-3"
                            >
                                <label for="limit-deferment"
                                    >Pay later approval limit (RM)</label
                                >
                                <button
                                    v-if="
                                        currentLimit(editing, 'deferment') !==
                                        null
                                    "
                                    type="button"
                                    class="font-semibold text-destructive hover:underline max-lg:min-h-11"
                                    @click="askClear(editing, 'deferment')"
                                >
                                    Clear limit
                                </button>
                            </div>
                            <input
                                id="limit-deferment"
                                v-model="amounts.deferment"
                                :class="box"
                                inputmode="decimal"
                                autocomplete="off"
                                placeholder="0.00"
                                :aria-label="`Pay later approval limit (RM) for ${editing.name}`"
                            />
                            <InputError
                                :message="
                                    fieldErrors.deferment ??
                                    hintFor('deferment')
                                "
                            />
                        </div>
                        <p
                            v-else
                            class="rounded-[14px] bg-[#f5f6f8] px-3 py-2.5 text-[13px] text-muted-foreground dark:bg-white/5"
                        >
                            No Pay later approval permission.
                        </p>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="editing = null"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="!canSave"
                            >Save limit</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
        <OperationalConfirmDialog
            :open="clearing !== null"
            title="Clear this limit?"
            description="The limit is removed for this approver at this branch. You can set a new one at any time."
            :hero="{
                label: clearing ? capabilityLabel(clearing.capability) : '',
                value: clearing
                    ? myr(currentLimit(clearing.row, clearing.capability) ?? 0)
                    : '',
                detail: `${clearing?.row.name ?? ''} · ${branch.name}`,
            }"
            confirm-label="Clear limit"
            processing-label="Clearing…"
            :processing="saving"
            :error="clearError"
            destructive
            @update:open="(open) => !open && (clearing = null)"
            @confirm="clearLimit"
        />
    </main>
</template>

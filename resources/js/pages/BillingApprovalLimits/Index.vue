<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, nextTick, reactive, ref } from 'vue';
import InvoiceAdjustmentThreshold from '@/components/billing/InvoiceAdjustmentThreshold.vue';
import MoneySetupTabs from '@/components/billing/MoneySetupTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { openRow } from '@/composables/useRowLink';
import { myr } from '@/types/billing';

type ApproverRow = {
    id: number;
    name: string;
    email: string;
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

// Demo layout: pick an approver in the list; their two limits are edited in the side panel.
const selectedId = ref<number | null>(props.approvers[0]?.id ?? null);
const selected = computed(
    () =>
        props.approvers.find((row) => row.id === selectedId.value) ??
        props.approvers[0] ??
        null,
);
const summary = (value: number | null) =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0
        ? myr(value)
        : '—';
// Below 1024 px the blue card sits under the list, so bring it into view when an approver is chosen.
const chooseApprover = async (id: number) => {
    selectedId.value = id;

    if (window.matchMedia('(max-width: 1023px)').matches) {
        await nextTick();
        document
            .getElementById('approver-panel')
            ?.scrollIntoView({ block: 'start' });
    }
};
const fieldErrors = reactive<Record<string, string | undefined>>({});
const formValues = reactive<Record<string, string>>({});

const keyOf = (userId: number, capability: 'panel' | 'deferment') =>
    `${userId}:${capability}`;

const currentLimit = (row: ApproverRow, capability: 'panel' | 'deferment') =>
    capability === 'panel' ? row.panelLimitSen : row.defermentLimitSen;

for (const row of props.approvers) {
    const panelKey = keyOf(row.id, 'panel');

    if (!(panelKey in formValues)) {
        formValues[panelKey] =
            row.panelLimitSen === null ? '' : String(row.panelLimitSen);
    }

    const defermentKey = keyOf(row.id, 'deferment');

    if (!(defermentKey in formValues)) {
        formValues[defermentKey] =
            row.defermentLimitSen === null ? '' : String(row.defermentLimitSen);
    }
}

const limitEcho = (value: string | number | undefined): string => {
    const text = String(value ?? '');

    if (!/^[0-9]+$/.test(text)) {
        return '';
    }

    const sen = Number(text);

    return Number.isSafeInteger(sen) && sen <= 999999999999
        ? `= ${myr(sen)}`
        : '';
};

// DD-104: Save stays off until a limit is typed (Clear removes a limit).
const isBlank = (row: ApproverRow, capability: 'panel' | 'deferment') =>
    String(formValues[keyOf(row.id, capability)] ?? '').trim() === '';

// UI-P0-1: one limit change at a time (no double save), and Clear is confirmed with the person and amount named.
const saving = ref(false);
const clearing = ref<{
    row: ApproverRow;
    capability: 'panel' | 'deferment';
} | null>(null);
const saveLimit = (row: ApproverRow, capability: 'panel' | 'deferment') => {
    const key = keyOf(row.id, capability);

    if (isBlank(row, capability)) {
        return;
    }

    if (saving.value) {
        return;
    }

    saving.value = true;
    fieldErrors[key] = undefined;
    router.post(
        '/billing-approval-limits',
        {
            expected_branch_id: props.branch.id,
            user_id: row.id,
            capability,
            limit_sen: formValues[key],
        },
        {
            preserveScroll: true,
            onError: (errors) => {
                fieldErrors[key] =
                    errors.limit_sen ??
                    errors.user_id ??
                    errors.capability ??
                    errors.expected_branch_id;
            },
            onFinish: () => (saving.value = false),
        },
    );
};

const clearLimit = () => {
    if (!clearing.value || saving.value) {
        return;
    }

    const { row, capability } = clearing.value;
    const key = keyOf(row.id, capability);
    saving.value = true;
    fieldErrors[key] = undefined;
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
                fieldErrors[key] =
                    errors.user_id ??
                    errors.capability ??
                    errors.expected_branch_id;
            },
            onFinish: () => {
                saving.value = false;
                clearing.value = null;
            },
        },
    );
};
</script>

<template>
    <Head title="Approval limits" />
    <main class="flex w-full flex-1 flex-col gap-4 px-4 py-6 md:px-6 lg:px-8">
        <PageHeader title="Money setup" :description="branch.name" />
        <MoneySetupTabs current="limits" />

        <!-- Page 120 layout C (owner, 8 Dec 2026): threshold and approvers on the left, the chosen approver's limits in
             the blue card on the right. Limits stay typed in sen with the ringgit beside them. -->
        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)] lg:grid-rows-[auto_1fr]"
        >
            <InvoiceAdjustmentThreshold
                :branch-id="branch.id"
                :threshold="adjustmentThreshold"
            />
            <section
                class="min-w-0 rounded-2xl bg-card p-4 shadow-card md:p-5 dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-[15px] font-semibold">Approver limits</h2>
                <div
                    v-if="approvers.length === 0"
                    class="mt-3 rounded-xl bg-muted/50 p-5 text-sm text-muted-foreground"
                >
                    No branch-assigned approvers were found for this branch.
                </div>
                <div v-else class="mt-3">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b text-[13px] text-muted-foreground"
                            >
                                <th class="py-2 pr-3 pl-3 font-medium">
                                    Approver
                                </th>
                                <th class="py-2 pr-3 text-right font-medium">
                                    Panel limit
                                </th>
                                <th class="py-2 pr-3 text-right font-medium">
                                    Pay later limit
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="row in approvers"
                                :key="row.id"
                                :class="
                                    selected?.id === row.id ? 'row-chosen' : ''
                                "
                                class="cursor-pointer border-b last:border-0 hover:bg-muted/40"
                                data-testid="approver-limit-row"
                                @click="
                                    openRow($event, () =>
                                        chooseApprover(row.id),
                                    )
                                "
                            >
                                <td
                                    class="py-3 pr-3 pl-3 max-sm:pr-2 max-sm:pl-2"
                                >
                                    <button
                                        type="button"
                                        class="min-h-11 text-left lg:min-h-0"
                                        :aria-pressed="selected?.id === row.id"
                                        @click="chooseApprover(row.id)"
                                    >
                                        <span
                                            class="block"
                                            :class="
                                                selected?.id === row.id
                                                    ? 'font-semibold'
                                                    : 'font-medium'
                                            "
                                            >{{ row.name }}</span
                                        >
                                        <span
                                            class="block text-xs break-all text-muted-foreground max-sm:hidden"
                                            >{{ row.email }}</span
                                        >
                                    </button>
                                </td>
                                <td
                                    class="py-3 pr-3 text-right whitespace-nowrap tabular-nums max-sm:pr-2"
                                >
                                    <template v-if="!row.canPanelApprove"
                                        ><span class="max-xl:hidden"
                                            >No approval permission</span
                                        ><span class="xl:hidden"
                                            >No permission</span
                                        ></template
                                    ><template v-else
                                        ><template
                                            v-if="row.panelLimitSen !== null"
                                            ><span class="block font-semibold"
                                                >{{
                                                    row.panelLimitSen.toLocaleString(
                                                        'en-MY',
                                                    )
                                                }}
                                                sen</span
                                            ><span
                                                v-if="
                                                    summary(
                                                        row.panelLimitSen,
                                                    ) !== '—'
                                                "
                                                class="block text-[12.5px] text-muted-foreground"
                                                >=
                                                {{
                                                    summary(row.panelLimitSen)
                                                }}</span
                                            ></template
                                        ><span
                                            v-else
                                            class="text-muted-foreground"
                                            >No limit set</span
                                        ></template
                                    >
                                </td>
                                <td
                                    class="py-3 pr-3 text-right whitespace-nowrap tabular-nums max-sm:pr-2"
                                >
                                    <template v-if="!row.canDefermentApprove"
                                        ><span class="max-xl:hidden"
                                            >No approval permission</span
                                        ><span class="xl:hidden"
                                            >No permission</span
                                        ></template
                                    ><template v-else
                                        ><template
                                            v-if="
                                                row.defermentLimitSen !== null
                                            "
                                            ><span class="block font-semibold"
                                                >{{
                                                    row.defermentLimitSen.toLocaleString(
                                                        'en-MY',
                                                    )
                                                }}
                                                sen</span
                                            ><span
                                                v-if="
                                                    summary(
                                                        row.defermentLimitSen,
                                                    ) !== '—'
                                                "
                                                class="block text-[12.5px] text-muted-foreground"
                                                >=
                                                {{
                                                    summary(
                                                        row.defermentLimitSen,
                                                    )
                                                }}</span
                                            ></template
                                        ><span
                                            v-else
                                            class="text-muted-foreground"
                                            >No limit set</span
                                        ></template
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <aside
                v-if="selected"
                id="approver-panel"
                class="scroll-mt-20 space-y-5 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card lg:col-start-2 lg:row-span-2 lg:row-start-1 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
                aria-labelledby="approver-panel-title"
                data-testid="approver-panel"
            >
                <template v-for="row in [selected]" :key="row.id">
                    <div>
                        <h2
                            id="approver-panel-title"
                            class="text-[19px] font-semibold"
                        >
                            {{ row.name }}
                        </h2>
                        <p class="text-xs text-muted-foreground">
                            {{ row.email }} · {{ branch.name }}
                        </p>
                    </div>
                    <dl
                        class="grid grid-cols-2 gap-2"
                        data-testid="approver-limit-tiles"
                    >
                        <div
                            v-for="tile in [
                                {
                                    label: 'Panel limit',
                                    can: row.canPanelApprove,
                                    sen: row.panelLimitSen,
                                },
                                {
                                    label: 'Pay later limit',
                                    can: row.canDefermentApprove,
                                    sen: row.defermentLimitSen,
                                },
                            ]"
                            :key="tile.label"
                            class="rounded-xl bg-card/70 px-3 py-2"
                        >
                            <dd class="text-[15px] font-semibold tabular-nums">
                                {{
                                    !tile.can
                                        ? 'No permission'
                                        : tile.sen === null
                                          ? 'No limit'
                                          : summary(tile.sen)
                                }}
                            </dd>
                            <dt class="text-[12.5px] text-muted-foreground">
                                {{ tile.label }}
                            </dt>
                        </div>
                    </dl>
                    <div class="grid gap-1">
                        <p class="text-sm font-medium">
                            Panel approval limit (sen)
                        </p>
                        <template v-if="row.canPanelApprove">
                            <div
                                class="flex flex-wrap items-center gap-2 max-lg:[&>input]:h-11 max-lg:[&>input]:basis-full"
                            >
                                <Input
                                    v-model="formValues[keyOf(row.id, 'panel')]"
                                    :aria-describedby="
                                        limitEcho(
                                            formValues[keyOf(row.id, 'panel')],
                                        )
                                            ? `limit-echo-${row.id}-panel`
                                            : undefined
                                    "
                                    :aria-label="`Panel approval limit (sen) for ${row.name}`"
                                    type="number"
                                    min="0"
                                    max="999999999999"
                                    class="w-44 tabular-nums"
                                />
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="isBlank(row, 'panel')"
                                    @click="saveLimit(row, 'panel')"
                                >
                                    Save limit
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="
                                        saving ||
                                        currentLimit(row, 'panel') === null
                                    "
                                    @click="
                                        clearing = { row, capability: 'panel' }
                                    "
                                >
                                    Clear limit
                                </Button>
                            </div>
                            <p
                                v-if="
                                    limitEcho(
                                        formValues[keyOf(row.id, 'panel')],
                                    )
                                "
                                :id="`limit-echo-${row.id}-panel`"
                                class="mt-1 text-xs text-muted-foreground tabular-nums"
                            >
                                {{
                                    limitEcho(
                                        formValues[keyOf(row.id, 'panel')],
                                    )
                                }}
                            </p>
                            <p
                                v-if="isBlank(row, 'panel')"
                                class="mt-1 text-xs text-muted-foreground"
                                data-testid="limit-blank-hint"
                            >
                                Enter a limit to continue.
                            </p>
                            <InputError
                                :message="fieldErrors[keyOf(row.id, 'panel')]"
                            />
                        </template>
                        <p v-else class="text-xs text-muted-foreground">
                            No Panel approval permission.
                        </p>
                    </div>
                    <div class="grid gap-1 border-t border-primary/15 pt-4">
                        <p class="text-sm font-medium">
                            Pay later approval limit (sen)
                        </p>
                        <template v-if="row.canDefermentApprove">
                            <div
                                class="flex flex-wrap items-center gap-2 max-lg:[&>input]:h-11 max-lg:[&>input]:basis-full"
                            >
                                <Input
                                    v-model="
                                        formValues[keyOf(row.id, 'deferment')]
                                    "
                                    :aria-describedby="
                                        limitEcho(
                                            formValues[
                                                keyOf(row.id, 'deferment')
                                            ],
                                        )
                                            ? `limit-echo-${row.id}-deferment`
                                            : undefined
                                    "
                                    :aria-label="`Pay later approval limit (sen) for ${row.name}`"
                                    type="number"
                                    min="0"
                                    max="999999999999"
                                    class="w-44 tabular-nums"
                                />
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="isBlank(row, 'deferment')"
                                    @click="saveLimit(row, 'deferment')"
                                >
                                    Save limit
                                </Button>
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="max-lg:min-h-11"
                                    :disabled="
                                        saving ||
                                        currentLimit(row, 'deferment') === null
                                    "
                                    @click="
                                        clearing = {
                                            row,
                                            capability: 'deferment',
                                        }
                                    "
                                >
                                    Clear limit
                                </Button>
                            </div>
                            <p
                                v-if="
                                    limitEcho(
                                        formValues[keyOf(row.id, 'deferment')],
                                    )
                                "
                                :id="`limit-echo-${row.id}-deferment`"
                                class="mt-1 text-xs text-muted-foreground tabular-nums"
                            >
                                {{
                                    limitEcho(
                                        formValues[keyOf(row.id, 'deferment')],
                                    )
                                }}
                            </p>
                            <p
                                v-if="isBlank(row, 'deferment')"
                                class="mt-1 text-xs text-muted-foreground"
                                data-testid="limit-blank-hint"
                            >
                                Enter a limit to continue.
                            </p>
                            <InputError
                                :message="
                                    fieldErrors[keyOf(row.id, 'deferment')]
                                "
                            />
                        </template>
                        <p v-else class="text-xs text-muted-foreground">
                            No Pay later approval permission.
                        </p>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        A blank limit means none is set for this approver.
                    </p>
                </template>
            </aside>
        </div>
        <OperationalConfirmDialog
            :open="clearing !== null"
            title="Clear this limit?"
            description="The limit is removed for this approver at this branch. You can set a new one at any time."
            :hero="{
                label:
                    clearing?.capability === 'panel'
                        ? 'Panel approval limit'
                        : 'Pay later approval limit',
                value: myr(
                    clearing
                        ? (currentLimit(clearing.row, clearing.capability) ?? 0)
                        : 0,
                ),
                detail: `${clearing?.row.name ?? ''} · ${branch.name}`,
            }"
            confirm-label="Clear limit"
            processing-label="Clearing…"
            :processing="saving"
            destructive
            @update:open="(open) => !open && (clearing = null)"
            @confirm="clearLimit"
        />
    </main>
</template>

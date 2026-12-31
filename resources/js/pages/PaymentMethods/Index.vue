<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, ref } from 'vue';
import MoneySetupTabs from '@/components/billing/MoneySetupTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { Switch } from '@/components/ui/switch';
import type { ApprovalLimitsPage } from '@/types/approval-limits';

type PaymentMethodRow = {
    id: number;
    code: string;
    name: string;
    description: string | null;
    requiresReference: boolean;
    sortOrder: number;
    isActive: boolean;
    classification: 'cash' | 'non_cash' | null;
    lockVersion: number;
};

// Settings > Payments is one page (owner, 31 Dec 2026): the approval limits follow the payment methods.
const ApprovalLimits = defineAsyncComponent(
    () => import('@/pages/BillingApprovalLimits/Index.vue'),
);

const props = defineProps<{
    methods: PaymentMethodRow[];
    approvalLimits?: ApprovalLimitsPage | null;
}>();

const box =
    'h-11 w-full rounded-[10px] border-0 !border-[1px] border-[#d2d2d7] bg-card px-3 text-[15px] font-normal outline-none focus-visible:border-primary dark:border-white/15';
const showAdd = ref(false);
const summaryLine = computed(() => {
    const count = (value: PaymentMethodRow['classification']) =>
        props.methods.filter((method) => method.classification === value)
            .length;
    const active = props.methods.filter((method) => method.isActive).length;
    const parts = [
        `${props.methods.length} ${props.methods.length === 1 ? 'method' : 'methods'}`,
        active === props.methods.length ? 'all active' : `${active} active`,
        `${count('cash')} cash, ${count('non_cash')} non-cash`,
    ];

    if (count(null) > 0) {
        parts.push(`${count(null)} not classified`);
    }

    return parts.join(' · ');
});
const classificationHelp =
    'Changes apply to reports from now on, including historical periods. Stored payments and receipts never change. Not classified counts as Non-cash.';
const classificationLabel = (value: PaymentMethodRow['classification']) =>
    value === 'cash'
        ? 'Cash'
        : value === 'non_cash'
          ? 'Non-cash'
          : 'Not classified';
const branchName = computed(
    () =>
        (
            usePage().props.branchContext as {
                active?: { name: string } | null;
            } | null
        )?.active?.name ?? '',
);
const createForm = useForm({
    code: '',
    name: '',
    description: '',
    requires_reference: false,
    sort_order: 100,
});
const create = () => {
    createForm
        .transform((data) => ({
            ...data,
            description: data.description.trim() || null,
        }))
        .post('/payment-methods', {
            preserveScroll: true,
            onSuccess: () => {
                createForm.reset();
                showAdd.value = false;
            },
        });
};

const classificationForm = useForm({
    classification: null as 'cash' | 'non_cash' | null,
    lock_version: 0,
});
const editingId = ref<number | null>(null);
const editing = computed(
    () => props.methods.find((method) => method.id === editingId.value) ?? null,
);
const editForm = useForm({
    name: '',
    description: '',
    requires_reference: false,
    sort_order: 100,
});
const beginEdit = (method: PaymentMethodRow) => {
    editingId.value = method.id;
    editForm.name = method.name;
    editForm.description = method.description ?? '';
    editForm.requires_reference = method.requiresReference;
    editForm.sort_order = method.sortOrder;
    editForm.clearErrors();
    classificationForm.clearErrors();
    classificationForm.classification = method.classification;
    classificationForm.lock_version = method.lockVersion;
};
const cancelEdit = () => {
    editingId.value = null;
    editForm.reset();
};
const saveDetails = () =>
    editForm
        .transform((data) => ({
            ...data,
            description: data.description.trim() || null,
        }))
        .patch(`/payment-methods/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: cancelEdit,
        });
// One pop-up, two server calls: the classification goes first (only when it changed), then the rest.
const saveEdit = () => {
    if (editing.value === null) {
        return;
    }

    if (classificationForm.classification === editing.value.classification) {
        saveDetails();

        return;
    }

    classificationForm.patch(
        `/payment-methods/${editingId.value}/classification`,
        { preserveScroll: true, onSuccess: saveDetails },
    );
};
const changeStatus = (method: PaymentMethodRow) => {
    router.post(
        `/payment-methods/${method.id}/${method.isActive ? 'deactivate' : 'publish'}`,
        {},
        { preserveScroll: true },
    );
};
// Deactivating takes a method off the till, so the switch asks first; publishing does not.
const deactivating = ref<PaymentMethodRow | null>(null);
const deactivateBusy = ref(false);
const switchStatus = (method: PaymentMethodRow) => {
    if (method.isActive) {
        deactivating.value = method;

        return;
    }

    changeStatus(method);
};
const confirmDeactivate = () => {
    const method = deactivating.value;

    if (!method) {
        return;
    }

    deactivateBusy.value = true;
    router.post(
        `/payment-methods/${method.id}/deactivate`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                deactivateBusy.value = false;
                deactivating.value = null;
            },
        },
    );
};
</script>

<template>
    <Head title="Payment methods" />
    <PageFrame>
        <PageHeader title="Money setup" :description="branchName" />
        <MoneySetupTabs current="methods" />

        <!-- Billing and Panel page 10 (owner, 28 Dec 2026): one table like the prototype, every form in a pop-up. -->
        <section
            class="space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
            aria-labelledby="payment-methods-title"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2
                        id="payment-methods-title"
                        class="text-[16px] font-semibold"
                    >
                        Payment methods
                    </h2>
                    <p
                        v-if="methods.length > 0"
                        class="text-[13px] text-muted-foreground"
                        data-testid="payment-method-summary"
                    >
                        {{ summaryLine }}
                    </p>
                </div>
                <Button
                    type="button"
                    class="h-10 rounded-full px-5 font-semibold"
                    @click="showAdd = true"
                    >+ Add payment method</Button
                >
            </div>
            <p
                v-if="methods.length === 0"
                class="rounded-[14px] bg-[#f5f6f8] p-6 text-center text-[13px] text-muted-foreground dark:bg-white/5"
            >
                No Payment methods are configured. Add and publish one before
                recording payments.
            </p>
            <table
                v-else
                class="w-full text-[13.5px] max-md:block"
                data-testid="payment-method-list"
            >
                <thead class="max-md:hidden">
                    <tr
                        class="border-b text-left text-[12.5px] text-muted-foreground [&_th]:py-2.5 [&_th]:pr-3 [&_th]:font-medium"
                    >
                        <th class="pl-2">Name</th>
                        <th>Counts in reports as</th>
                        <th>Ask for a reference</th>
                        <th>Display order</th>
                        <th>Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y max-md:block">
                    <tr
                        v-for="method in methods"
                        :key="method.id"
                        class="align-middle max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2 max-md:py-3 [&_td]:py-3 [&_td]:pr-3 max-md:[&_td]:px-0 max-md:[&_td]:py-0"
                    >
                        <td class="pl-2">
                            <div class="font-semibold break-words">
                                {{ method.name }}
                            </div>
                            <div class="text-[12.5px] text-muted-foreground">
                                {{ method.code
                                }}<template v-if="method.description">
                                    · {{ method.description }}</template
                                >
                            </div>
                        </td>
                        <td>
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Counts in reports as
                            </div>
                            <span
                                :class="
                                    method.classification === null &&
                                    'font-semibold text-warning-strong'
                                "
                                >{{
                                    classificationLabel(method.classification)
                                }}</span
                            >
                        </td>
                        <td>
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Ask for a reference
                            </div>
                            {{ method.requiresReference ? 'Yes' : 'No' }}
                        </td>
                        <td class="tabular-nums">
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Display order
                            </div>
                            {{ method.sortOrder }}
                        </td>
                        <td>
                            <Switch
                                :model-value="method.isActive"
                                :label="`${method.name} active`"
                                on-word="Active"
                                off-word="Inactive"
                                @update:model-value="switchStatus(method)"
                            />
                        </td>
                        <td class="max-md:text-right md:text-right">
                            <Button
                                type="button"
                                variant="outline"
                                class="h-9 rounded-full px-5 font-semibold max-lg:h-11"
                                :aria-label="`Edit ${method.name}`"
                                @click="beginEdit(method)"
                                >Edit</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
        <ApprovalLimits
            v-if="approvalLimits"
            v-bind="approvalLimits"
            embedded
        />

        <Dialog :open="showAdd" @update:open="!$event && (showAdd = false)">
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>Add payment method</DialogTitle>
                <ConfirmHero
                    label="Payment method"
                    value="New method"
                    detail="Inactive until published · the code cannot change later"
                />
                <form @submit.prevent="create">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >New methods are inactive until published. Codes
                            cannot be changed after creation.</DialogDescription
                        >
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Code *</span>
                            <input
                                v-model="createForm.code"
                                required
                                autocomplete="off"
                                maxlength="40"
                                placeholder="e.g. CASH or BANK_TRANSFER"
                                :class="box"
                            />
                            <InputError :message="createForm.errors.code" />
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Name *</span>
                            <input
                                v-model="createForm.name"
                                required
                                autocomplete="off"
                                maxlength="100"
                                :class="box"
                            />
                            <InputError :message="createForm.errors.name" />
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Description (optional)</span>
                            <input
                                v-model="createForm.description"
                                autocomplete="off"
                                maxlength="500"
                                :class="box"
                            />
                            <InputError
                                :message="createForm.errors.description"
                            />
                        </label>
                        <label
                            class="flex min-h-11 items-center gap-2 text-[14px]"
                        >
                            <Checkbox
                                :model-value="createForm.requires_reference"
                                @update:model-value="
                                    createForm.requires_reference =
                                        $event === true
                                "
                            />
                            Requires a transaction reference
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Display order</span>
                            <input
                                v-model.number="createForm.sort_order"
                                type="number"
                                min="0"
                                max="32767"
                                :class="box"
                            />
                            <InputError
                                :message="createForm.errors.sort_order"
                            />
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="showAdd = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="createForm.processing"
                            >Add payment method</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <Dialog
            :open="editingId !== null"
            @update:open="!$event && cancelEdit()"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>Edit payment method</DialogTitle>
                <ConfirmHero
                    label="Payment method"
                    :value="editing?.name"
                    :detail="`Code ${editing?.code}`"
                />
                <form @submit.prevent="saveEdit">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >Code is retained as the immutable transaction
                            identifier. {{ editing?.code }}</DialogDescription
                        >
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Name *</span>
                            <input
                                v-model="editForm.name"
                                required
                                autocomplete="off"
                                maxlength="100"
                                :class="box"
                            />
                            <InputError :message="editForm.errors.name" />
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Counts in reports as</span>
                            <select
                                v-model="classificationForm.classification"
                                :class="box"
                            >
                                <option value="cash">Cash</option>
                                <option value="non_cash">Non-cash</option>
                                <option :value="null">Not classified</option>
                            </select>
                            <span
                                class="text-[12.5px] font-normal text-muted-foreground"
                                >{{ classificationHelp }}</span
                            >
                            <InputError
                                :message="
                                    classificationForm.errors.classification
                                "
                            />
                            <InputError
                                :message="
                                    classificationForm.errors.lock_version
                                "
                            />
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Description (optional)</span>
                            <input
                                v-model="editForm.description"
                                autocomplete="off"
                                maxlength="500"
                                :class="box"
                            />
                            <InputError
                                :message="editForm.errors.description"
                            />
                        </label>
                        <label
                            class="flex min-h-11 items-center gap-2 text-[14px]"
                        >
                            <Checkbox
                                :model-value="editForm.requires_reference"
                                @update:model-value="
                                    editForm.requires_reference =
                                        $event === true
                                "
                            />
                            Requires a transaction reference
                        </label>
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Display order</span>
                            <input
                                v-model.number="editForm.sort_order"
                                type="number"
                                min="0"
                                max="32767"
                                :class="box"
                            />
                            <InputError :message="editForm.errors.sort_order" />
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="cancelEdit()"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="
                                editForm.processing ||
                                classificationForm.processing
                            "
                            >Save changes</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
        <OperationalConfirmDialog
            :open="deactivating !== null"
            title="Deactivate this payment method?"
            description="It will no longer be offered at checkout. Stored payments and receipts do not change."
            :hero="{
                label: 'Payment method',
                value: deactivating?.name,
                detail: 'Now at checkout',
            }"
            confirm-label="Deactivate"
            processing-label="Deactivating…"
            :processing="deactivateBusy"
            destructive
            @update:open="
                (value) => {
                    if (!value) deactivating = null;
                }
            "
            @confirm="confirmDeactivate"
        />
    </PageFrame>
</template>

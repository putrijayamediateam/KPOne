<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import MoneySetupTabs from '@/components/billing/MoneySetupTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';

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

const props = defineProps<{ methods: PaymentMethodRow[] }>();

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

const classifying = ref<PaymentMethodRow | null>(null);
const askReference = ref(false);
const referenceBusy = ref(false);
const classificationForm = useForm({
    classification: null as 'cash' | 'non_cash' | null,
    lock_version: 0,
});
const beginClassify = (method: PaymentMethodRow) => {
    classificationForm.clearErrors();
    classificationForm.classification = method.classification;
    classificationForm.lock_version = method.lockVersion;
    askReference.value = method.requiresReference;
    classifying.value = method;
};
// The classification and the reference question are two server calls, so only what changed is sent, one after the other.
const saveReference = () => {
    const method = classifying.value;

    if (!method || method.requiresReference === askReference.value) {
        classifying.value = null;

        return;
    }

    referenceBusy.value = true;
    router.patch(
        `/payment-methods/${method.id}`,
        {
            name: method.name,
            description: method.description,
            requires_reference: askReference.value,
            sort_order: method.sortOrder,
        },
        {
            preserveScroll: true,
            onSuccess: () => (classifying.value = null),
            onFinish: () => (referenceBusy.value = false),
        },
    );
};
const saveClassification = () => {
    if (!classifying.value) {
        return;
    }

    if (
        classificationForm.classification === classifying.value.classification
    ) {
        saveReference();

        return;
    }

    classificationForm.patch(
        `/payment-methods/${classifying.value.id}/classification`,
        { preserveScroll: true, onSuccess: saveReference },
    );
};
const editingId = ref<number | null>(null);
const editingCode = computed(
    () =>
        props.methods.find((method) => method.id === editingId.value)?.code ??
        '',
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
};
const cancelEdit = () => {
    editingId.value = null;
    editForm.reset();
};
const saveEdit = () => {
    if (editingId.value === null) {
        return;
    }

    editForm
        .transform((data) => ({
            ...data,
            description: data.description.trim() || null,
        }))
        .patch(`/payment-methods/${editingId.value}`, {
            preserveScroll: true,
            onSuccess: cancelEdit,
        });
};
const changeStatus = (method: PaymentMethodRow) => {
    router.post(
        `/payment-methods/${method.id}/${method.isActive ? 'deactivate' : 'publish'}`,
        {},
        { preserveScroll: true },
    );
};
// Deactivating takes a method off the till, so Deactivate asks first; publishing does not.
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
                            <span
                                class="rounded-full px-2.5 py-1 text-[12px] font-semibold"
                                :class="
                                    method.isActive
                                        ? 'bg-success-wash text-success'
                                        : 'bg-muted text-muted-foreground'
                                "
                                >{{
                                    method.isActive ? 'Active' : 'Inactive'
                                }}</span
                            >
                        </td>
                        <td class="max-md:col-span-2">
                            <div
                                class="flex flex-wrap gap-2 md:justify-end lg:flex-nowrap"
                            >
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-9 rounded-full px-4 font-semibold max-lg:h-11"
                                    :aria-label="`Classification of ${method.name}`"
                                    @click="beginClassify(method)"
                                    >Classification</Button
                                >
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-9 rounded-full px-4 font-semibold max-lg:h-11"
                                    :aria-label="`Edit name and order of ${method.name}`"
                                    @click="beginEdit(method)"
                                    >Edit name and order</Button
                                >
                                <Button
                                    type="button"
                                    :variant="
                                        method.isActive ? 'outline' : 'default'
                                    "
                                    class="h-9 rounded-full px-4 font-semibold max-lg:h-11"
                                    :class="
                                        method.isActive &&
                                        'text-destructive hover:text-destructive'
                                    "
                                    :aria-label="`${method.isActive ? 'Deactivate' : 'Publish'} ${method.name}`"
                                    @click="switchStatus(method)"
                                    >{{
                                        method.isActive
                                            ? 'Deactivate'
                                            : 'Publish'
                                    }}</Button
                                >
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

        <Dialog :open="showAdd" @update:open="!$event && (showAdd = false)">
            <DialogContent class="rounded-[22px] p-6 sm:max-w-[520px]">
                <form class="space-y-4" @submit.prevent="create">
                    <div>
                        <DialogTitle class="text-[20px] font-bold"
                            >Add payment method</DialogTitle
                        >
                        <DialogDescription class="text-[14px]"
                            >New methods are inactive until published. Codes
                            cannot be changed after creation.</DialogDescription
                        >
                    </div>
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
                        <InputError :message="createForm.errors.description" />
                    </label>
                    <label class="flex min-h-11 items-center gap-2 text-[14px]">
                        <Checkbox
                            :model-value="createForm.requires_reference"
                            @update:model-value="
                                createForm.requires_reference = $event === true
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
                        <InputError :message="createForm.errors.sort_order" />
                    </label>
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full px-5 font-semibold"
                            @click="showAdd = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-11 rounded-full px-5 font-semibold"
                            :disabled="createForm.processing"
                            >Add payment method</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="classifying !== null"
            @update:open="!$event && (classifying = null)"
        >
            <DialogContent class="rounded-[22px] p-6 sm:max-w-[520px]">
                <form class="space-y-4" @submit.prevent="saveClassification">
                    <div>
                        <DialogTitle class="text-[20px] font-bold"
                            >Classification</DialogTitle
                        >
                        <DialogDescription class="text-[14px]">{{
                            classifying?.name
                        }}</DialogDescription>
                    </div>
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
                            :message="classificationForm.errors.classification"
                        />
                        <InputError
                            :message="classificationForm.errors.lock_version"
                        />
                    </label>
                    <label class="flex min-h-11 items-center gap-2 text-[14px]">
                        <Checkbox
                            :model-value="askReference"
                            @update:model-value="askReference = $event === true"
                        />
                        Ask for a reference
                    </label>
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full px-5 font-semibold"
                            @click="classifying = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-11 rounded-full px-5 font-semibold"
                            :disabled="
                                classificationForm.processing || referenceBusy
                            "
                            >Save classification</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="editingId !== null"
            @update:open="!$event && cancelEdit()"
        >
            <DialogContent class="rounded-[22px] p-6 sm:max-w-[520px]">
                <form class="space-y-4" @submit.prevent="saveEdit">
                    <div>
                        <DialogTitle class="text-[20px] font-bold"
                            >Edit payment method</DialogTitle
                        >
                        <DialogDescription class="text-[14px]"
                            >Code is retained as the immutable transaction
                            identifier. {{ editingCode }}</DialogDescription
                        >
                    </div>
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
                        <span>Description (optional)</span>
                        <input
                            v-model="editForm.description"
                            autocomplete="off"
                            maxlength="500"
                            :class="box"
                        />
                        <InputError :message="editForm.errors.description" />
                    </label>
                    <label class="flex min-h-11 items-center gap-2 text-[14px]">
                        <Checkbox
                            :model-value="editForm.requires_reference"
                            @update:model-value="
                                editForm.requires_reference = $event === true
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
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full px-5 font-semibold"
                            @click="cancelEdit()"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-11 rounded-full px-5 font-semibold"
                            :disabled="editForm.processing"
                            >Save changes</Button
                        >
                    </div>
                </form>
            </DialogContent>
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

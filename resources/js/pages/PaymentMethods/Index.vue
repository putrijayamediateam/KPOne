<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { Switch } from '@/components/ui/switch';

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

// The demo's "+ Add payment method" button opens the same form. It starts open when nothing is configured yet.
const showAdd = ref(props.methods.length === 0);
// The demo selects a row and edits it in the side panel; the first method is selected by default.
const selectedId = ref<number | null>(props.methods[0]?.id ?? null);
const selected = computed(
    () =>
        props.methods.find((method) => method.id === selectedId.value) ??
        props.methods[0] ??
        null,
);
// Below 1280 px the Edit method panel only appears once a row has been chosen, then scrolls into view.
const chosen = ref(false);
const select = async (method: PaymentMethodRow) => {
    selectedId.value = method.id;
    showAdd.value = false;
    chosen.value = true;

    if (window.matchMedia('(max-width: 1279px)').matches) {
        await nextTick();
        document
            .getElementById('selected-method-title')
            ?.scrollIntoView({ block: 'nearest' });
    }
};
const openAdd = async () => {
    showAdd.value = true;
    await nextTick();
    document.getElementById('payment-method-code')?.focus();
};
const strip = computed(() => [
    { key: 'all', value: props.methods.length, label: 'Methods' },
    {
        key: 'active',
        value: props.methods.filter((method) => method.isActive).length,
        label: 'Active',
    },
    {
        key: 'cash',
        value: props.methods.filter(
            (method) => method.classification === 'cash',
        ).length,
        label: 'Cash',
    },
    {
        key: 'non_cash',
        value: props.methods.filter(
            (method) => method.classification === 'non_cash',
        ).length,
        label: 'Non-cash',
    },
    {
        key: 'none',
        value: props.methods.filter((method) => method.classification === null)
            .length,
        label: 'Not classified',
    },
]);
// The side panel's choice for "Counts in reports as"; it saves through the same classification route as the dialog.
const panelChoice = ref<'cash' | 'non_cash' | null>(null);
const panelChoiceFor = ref<number | null>(null);
const choice = computed(() => {
    const method = selected.value;

    if (method === null) {
        return null;
    }

    return panelChoiceFor.value === method.id
        ? panelChoice.value
        : method.classification;
});
const pickChoice = (value: 'cash' | 'non_cash' | null) => {
    if (selected.value) {
        panelChoiceFor.value = selected.value.id;
        panelChoice.value = value;
    }
};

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
            onSuccess: () => createForm.reset(),
        });
};

const classifying = ref<PaymentMethodRow | null>(null);
const classificationForm = useForm({
    classification: null as 'cash' | 'non_cash' | null,
    lock_version: 0,
});
const beginClassification = (method: PaymentMethodRow) => {
    classifying.value = method;
    classificationForm.classification = method.classification;
    classificationForm.lock_version = method.lockVersion;
    classificationForm.clearErrors();
};
const saveClassification = () => {
    if (!classifying.value) {
        return;
    }

    classificationForm.patch(
        `/payment-methods/${classifying.value.id}/classification`,
        {
            preserveScroll: true,
            onSuccess: () => {
                classifying.value = null;
                classificationForm.reset();
            },
        },
    );
};
const savePanelClassification = () => {
    const method = selected.value;

    if (!method) {
        return;
    }

    classificationForm.classification = choice.value;
    classificationForm.lock_version = method.lockVersion;
    classifying.value = method;
    saveClassification();
    panelChoiceFor.value = null;
};
const toggleReference = (method: PaymentMethodRow) => {
    router.patch(
        `/payment-methods/${method.id}`,
        {
            name: method.name,
            description: method.description,
            requires_reference: !method.requiresReference,
            sort_order: method.sortOrder,
        },
        { preserveScroll: true },
    );
};
const editingId = ref<number | null>(null);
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
// Deactivating takes a method off the till, so the Active switch asks first; publishing does not.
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
    <PageFrame>
        <PageHeader
            title="Payment Methods"
            description="Configure the organisation payment methods available at checkout."
        />

        <p class="text-sm text-muted-foreground">
            Classification changes apply to reports generated from now on,
            including historical periods. Stored payments and receipts never
            change. Not classified is counted as Non-cash in reports.
        </p>
        <ul
            class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5"
            aria-label="Payment method counts"
        >
            <li
                v-for="item in strip"
                :key="item.key"
                class="flex items-baseline gap-2 rounded-[14px] border bg-card px-4 py-3"
            >
                <span class="text-xl font-semibold tabular-nums">{{
                    item.value
                }}</span>
                <span class="text-[13px] text-muted-foreground">{{
                    item.label
                }}</span>
            </li>
        </ul>
        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
            <section
                class="min-w-0 rounded-[14px] border bg-card p-4 md:p-5 xl:col-start-1 xl:row-start-1"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 class="text-[17px] font-semibold">
                        Organisation Payment Methods
                    </h2>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        aria-controls="add-payment-method"
                        :aria-expanded="showAdd"
                        @click="openAdd"
                        >+ Add payment method</Button
                    >
                </div>
                <div
                    v-if="methods.length === 0"
                    class="mt-3 rounded-lg border border-dashed p-5 text-sm text-muted-foreground"
                >
                    No Payment Methods are configured. Add and publish one
                    before recording payments.
                </div>
                <template v-else>
                    <ul
                        class="mt-3 grid gap-3 md:hidden"
                        aria-label="Organisation Payment Methods"
                        data-testid="payment-method-cards"
                    >
                        <li
                            v-for="method in methods"
                            :key="method.id"
                            :class="
                                selected?.id === method.id
                                    ? 'ring-2 ring-ring'
                                    : ''
                            "
                            class="rounded-[12px] border bg-card-quiet p-3"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <button
                                        type="button"
                                        class="min-h-11 text-left font-medium break-words"
                                        :aria-pressed="
                                            selected?.id === method.id
                                        "
                                        @click="select(method)"
                                    >
                                        {{ method.name }}
                                    </button>
                                    <p
                                        class="font-mono text-xs text-muted-foreground"
                                    >
                                        {{ method.code }}
                                    </p>
                                    <p
                                        v-if="method.description"
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ method.description }}
                                    </p>
                                </div>
                                <Switch
                                    :model-value="method.isActive"
                                    :label="`${method.name} active`"
                                    on-word="Active"
                                    off-word="Inactive"
                                    @update:model-value="switchStatus(method)"
                                />
                            </div>
                            <dl class="mt-3 grid grid-cols-2 gap-2 text-sm">
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Classification
                                    </dt>
                                    <dd>
                                        {{
                                            method.classification === 'cash'
                                                ? 'Cash'
                                                : method.classification ===
                                                    'non_cash'
                                                  ? 'Non-cash'
                                                  : 'Not classified'
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Reference
                                    </dt>
                                    <dd>
                                        {{
                                            method.requiresReference
                                                ? 'Required'
                                                : 'No'
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-xs text-muted-foreground">
                                        Order
                                    </dt>
                                    <dd>{{ method.sortOrder }}</dd>
                                </div>
                            </dl>
                            <div class="mt-3 flex flex-wrap gap-2">
                                <Button
                                    variant="outline"
                                    class="min-h-11 flex-1"
                                    @click="beginClassification(method)"
                                    >Change classification</Button
                                >
                                <Button
                                    variant="outline"
                                    class="min-h-11 flex-1"
                                    @click="beginEdit(method)"
                                    >Edit</Button
                                >
                            </div>
                        </li>
                    </ul>
                    <div class="mt-3 hidden overflow-x-auto md:block">
                        <table class="w-full min-w-[560px] text-left text-sm">
                            <thead>
                                <tr
                                    class="border-b text-xs text-muted-foreground"
                                >
                                    <th class="py-2 pr-3 font-medium">Code</th>
                                    <th class="py-2 pr-3 font-medium">Name</th>
                                    <th class="py-2 pr-3 font-medium">
                                        Classification
                                    </th>
                                    <th class="py-2 pr-3 font-medium">
                                        Reference
                                    </th>
                                    <th class="py-2 pr-3 font-medium">Order</th>
                                    <th class="py-2 pr-3 font-medium">
                                        Status
                                    </th>
                                    <th class="py-2 font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="method in methods"
                                    :key="method.id"
                                    class="border-b last:border-0"
                                >
                                    <td class="py-3 pr-3 font-mono text-xs">
                                        {{ method.code }}
                                    </td>
                                    <td class="py-3 pr-3">
                                        <button
                                            type="button"
                                            class="min-h-11 text-left font-medium underline-offset-2 hover:underline lg:min-h-0"
                                            :aria-pressed="
                                                selected?.id === method.id
                                            "
                                            @click="select(method)"
                                        >
                                            {{ method.name }}
                                        </button>
                                        <div
                                            v-if="method.description"
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ method.description }}
                                        </div>
                                    </td>
                                    <td class="py-3 pr-3">
                                        <p>
                                            {{
                                                method.classification === 'cash'
                                                    ? 'Cash'
                                                    : method.classification ===
                                                        'non_cash'
                                                      ? 'Non-cash'
                                                      : 'Not classified'
                                            }}
                                        </p>
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            @click="beginClassification(method)"
                                            >Change classification</Button
                                        >
                                    </td>
                                    <td class="py-3 pr-3">
                                        {{
                                            method.requiresReference
                                                ? 'Required'
                                                : 'No'
                                        }}
                                    </td>
                                    <td class="py-3 pr-3">
                                        {{ method.sortOrder }}
                                    </td>
                                    <td class="py-3 pr-3">
                                        <Switch
                                            :model-value="method.isActive"
                                            :label="`${method.name} active`"
                                            on-word="Active"
                                            off-word="Inactive"
                                            @update:model-value="
                                                switchStatus(method)
                                            "
                                        />
                                    </td>
                                    <td class="py-3">
                                        <div class="flex flex-wrap gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                @click="beginEdit(method)"
                                            >
                                                Edit
                                            </Button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </template>
            </section>
            <section
                v-if="showAdd"
                id="add-payment-method"
                class="rounded-[14px] border bg-card p-4 md:p-5 xl:col-start-2 xl:row-start-1"
            >
                <h2 class="text-[15px] font-semibold">Add Payment Method</h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    New methods are inactive until published. Codes cannot be
                    changed after creation.
                </p>
                <form
                    class="mt-4 grid gap-3 md:grid-cols-2"
                    @submit.prevent="create"
                >
                    <label class="grid gap-1 text-xs">
                        Code
                        <Input
                            id="payment-method-code"
                            v-model="createForm.code"
                            autocomplete="off"
                            maxlength="40"
                            placeholder="e.g. CASH or BANK_TRANSFER"
                        />
                        <InputError :message="createForm.errors.code" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        Name
                        <Input
                            v-model="createForm.name"
                            autocomplete="off"
                            maxlength="100"
                        />
                        <InputError :message="createForm.errors.name" />
                    </label>
                    <label class="grid gap-1 text-xs md:col-span-2">
                        Description (optional)
                        <Input
                            v-model="createForm.description"
                            autocomplete="off"
                            maxlength="500"
                        />
                        <InputError :message="createForm.errors.description" />
                    </label>
                    <label class="flex items-center gap-2 text-xs">
                        <Checkbox
                            :model-value="createForm.requires_reference"
                            @update:model-value="
                                createForm.requires_reference = $event === true
                            "
                        />
                        Requires a transaction reference
                    </label>
                    <label class="grid gap-1 text-xs">
                        Display order
                        <Input
                            v-model.number="createForm.sort_order"
                            type="number"
                            min="0"
                            max="32767"
                        />
                        <InputError :message="createForm.errors.sort_order" />
                    </label>
                    <div class="md:col-span-2">
                        <Button type="submit" :disabled="createForm.processing">
                            Add Payment Method
                        </Button>
                    </div>
                </form>
            </section>
            <section
                v-else-if="selected"
                :class="chosen ? '' : 'hidden xl:block'"
                aria-labelledby="selected-method-title"
                class="space-y-4 rounded-[14px] border bg-card p-4 md:p-5 xl:col-start-2 xl:row-start-1"
            >
                <div>
                    <p class="text-[12.5px] text-muted-foreground">
                        Edit method
                    </p>
                    <h2
                        id="selected-method-title"
                        class="text-[17px] font-semibold"
                    >
                        {{ selected.name }}
                    </h2>
                </div>
                <dl class="grid gap-3 text-sm">
                    <div class="rounded-[10px] bg-card-quiet px-3 py-2">
                        <dt class="text-xs text-muted-foreground">Name</dt>
                        <dd>{{ selected.name }}</dd>
                    </div>
                    <div class="rounded-[10px] bg-card-quiet px-3 py-2">
                        <dt class="text-xs text-muted-foreground">
                            Code · fixed once created
                        </dt>
                        <dd class="font-mono">{{ selected.code }}</dd>
                    </div>
                </dl>
                <div class="grid gap-2">
                    <span class="text-sm font-medium"
                        >Counts in reports as</span
                    >
                    <div
                        role="radiogroup"
                        aria-label="Classification"
                        class="inline-flex flex-wrap gap-0.5 rounded-full bg-muted p-[3px]"
                    >
                        <button
                            v-for="option in [
                                { value: 'cash', label: 'Cash' },
                                { value: 'non_cash', label: 'Non-cash' },
                                { value: null, label: 'Not classified' },
                            ]"
                            :key="option.label"
                            type="button"
                            role="radio"
                            :aria-checked="choice === option.value"
                            :class="[
                                'min-h-11 rounded-full px-4 text-[13px] lg:min-h-8',
                                choice === option.value
                                    ? 'bg-card font-semibold text-foreground shadow-card'
                                    : 'font-medium text-muted-foreground',
                            ]"
                            @click="
                                pickChoice(
                                    option.value as 'cash' | 'non_cash' | null,
                                )
                            "
                        >
                            {{ option.label }}
                        </button>
                    </div>
                    <p class="text-xs text-muted-foreground">
                        Not classified counts as Non-cash. Reports use the
                        current classification; stored receipts are unchanged.
                    </p>
                    <InputError
                        :message="classificationForm.errors.classification"
                    />
                    <InputError
                        :message="classificationForm.errors.lock_version"
                    />
                </div>
                <div class="flex items-center justify-between gap-3">
                    <span class="text-sm">Ask for a reference</span>
                    <Switch
                        :model-value="selected.requiresReference"
                        label="Ask for a reference"
                        on-word="Required"
                        off-word="No"
                        @update:model-value="toggleReference(selected)"
                    />
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        class="min-h-11 lg:min-h-9"
                        :disabled="
                            classificationForm.processing ||
                            choice === selected.classification
                        "
                        @click="savePanelClassification"
                        >Save classification</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 lg:min-h-9"
                        @click="beginEdit(selected)"
                        >Edit details</Button
                    >
                </div>
            </section>
        </div>

        <div
            v-if="classifying"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            @keydown.esc="classifying = null"
        >
            <section
                role="dialog"
                aria-modal="true"
                aria-labelledby="classification-title"
                class="w-full max-w-lg rounded-xl border bg-card p-5 shadow-xl"
            >
                <h2 id="classification-title" class="font-semibold">
                    Change classification
                </h2>
                <p class="mt-2 text-sm">{{ classifying.name }}</p>
                <form
                    class="mt-4 grid gap-3"
                    @submit.prevent="saveClassification"
                >
                    <label class="grid gap-1 text-sm"
                        >Classification
                        <select
                            v-model="classificationForm.classification"
                            class="rounded-md border bg-background p-2 text-foreground"
                        >
                            <option :value="null">Not classified</option>
                            <option value="cash">Cash</option>
                            <option value="non_cash">Non-cash</option>
                        </select>
                    </label>
                    <InputError
                        :message="classificationForm.errors.classification"
                    />
                    <InputError
                        :message="classificationForm.errors.lock_version"
                    />
                    <p class="text-xs text-muted-foreground">
                        Not classified counts as Non-cash. Reports use the
                        current classification; stored receipts are unchanged.
                    </p>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="classifying = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            :disabled="classificationForm.processing"
                            >Save classification</Button
                        >
                    </div>
                </form>
            </section>
        </div>
        <div
            v-if="editingId !== null"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4"
            role="presentation"
            @keydown.esc="cancelEdit"
        >
            <section
                class="w-full max-w-lg rounded-xl border bg-card p-5 shadow-xl"
                role="dialog"
                aria-modal="true"
                aria-labelledby="payment-method-edit-title"
            >
                <h2
                    id="payment-method-edit-title"
                    class="text-sm font-semibold"
                >
                    Edit Payment Method
                </h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    Code is retained as the immutable transaction identifier.
                </p>
                <form class="mt-4 grid gap-3" @submit.prevent="saveEdit">
                    <label class="grid gap-1 text-xs">
                        Name
                        <Input v-model="editForm.name" maxlength="100" />
                        <InputError :message="editForm.errors.name" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        Description (optional)
                        <Input v-model="editForm.description" maxlength="500" />
                        <InputError :message="editForm.errors.description" />
                    </label>
                    <label class="flex items-center gap-2 text-xs">
                        <Checkbox
                            :model-value="editForm.requires_reference"
                            @update:model-value="
                                editForm.requires_reference = $event === true
                            "
                        />
                        Requires a transaction reference
                    </label>
                    <label class="grid gap-1 text-xs">
                        Display order
                        <Input
                            v-model.number="editForm.sort_order"
                            type="number"
                            min="0"
                            max="32767"
                        />
                        <InputError :message="editForm.errors.sort_order" />
                    </label>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            @click="cancelEdit"
                        >
                            Cancel
                        </Button>
                        <Button type="submit" :disabled="editForm.processing">
                            Save changes
                        </Button>
                    </div>
                </form>
            </section>
        </div>
        <OperationalConfirmDialog
            :open="deactivating !== null"
            title="Deactivate this payment method?"
            :description="`${deactivating?.name ?? ''} will no longer be offered at checkout. Stored payments and receipts do not change.`"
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

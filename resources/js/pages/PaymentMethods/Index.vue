<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import MoneySetupTabs from '@/components/billing/MoneySetupTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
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
// Below 1024 px the Edit method panel only appears once a row has been chosen, then scrolls into view.
const chosen = ref(false);
const select = async (method: PaymentMethodRow) => {
    selectedId.value = method.id;
    showAdd.value = false;
    chosen.value = true;

    if (window.matchMedia('(max-width: 1023px)').matches) {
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
// Page 119 layout C (owner, 8 Dec 2026): one summary line instead of the five count tiles.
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
    <Head title="Payment methods" />
    <PageFrame>
        <PageHeader title="Money setup" :description="branchName" />
        <MoneySetupTabs current="methods" />

        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]"
        >
            <section
                class="min-w-0 rounded-2xl bg-card px-4 pt-3 pb-2 shadow-card lg:col-start-1 lg:row-start-1 dark:ring-1 dark:ring-white/5"
                aria-labelledby="payment-methods-title"
            >
                <div
                    class="flex flex-wrap items-center justify-between gap-3 px-1"
                >
                    <div class="min-w-0">
                        <h2
                            id="payment-methods-title"
                            class="text-[15px] font-semibold"
                        >
                            Payment methods
                        </h2>
                        <p
                            v-if="methods.length > 0"
                            class="text-[12.5px] text-muted-foreground"
                            data-testid="payment-method-summary"
                        >
                            {{ summaryLine }}
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="rounded-full"
                        aria-controls="add-payment-method"
                        :aria-expanded="showAdd"
                        @click="openAdd"
                        >+ Add payment method</Button
                    >
                </div>
                <div
                    v-if="methods.length === 0"
                    class="my-3 rounded-xl bg-muted/50 p-5 text-sm text-muted-foreground"
                >
                    No Payment methods are configured. Add and publish one
                    before recording payments.
                </div>
                <ul
                    v-else
                    class="mt-2"
                    aria-label="Payment methods"
                    data-testid="payment-method-list"
                >
                    <li
                        v-for="method in methods"
                        :key="method.id"
                        class="flex items-center gap-3 border-t border-border/60 py-1 first:border-t-0"
                    >
                        <button
                            type="button"
                            class="flex min-h-12 min-w-0 flex-1 items-center gap-3 rounded-xl px-2 text-left hover:bg-muted/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :class="
                                selected?.id === method.id && !showAdd
                                    ? chosen
                                        ? 'row-chosen'
                                        : 'lg:row-chosen'
                                    : ''
                            "
                            :aria-pressed="selected?.id === method.id"
                            @click="select(method)"
                        >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block break-words"
                                    :class="
                                        selected?.id === method.id && !showAdd
                                            ? chosen
                                                ? 'font-semibold'
                                                : 'font-medium lg:font-semibold'
                                            : 'font-medium'
                                    "
                                    >{{ method.name }}</span
                                >
                                <span
                                    class="block font-mono text-xs text-muted-foreground"
                                    >{{ method.code
                                    }}<template v-if="method.description">
                                        ·
                                        <span class="font-sans">{{
                                            method.description
                                        }}</span></template
                                    ></span
                                >
                            </span>
                            <span
                                class="inline-flex flex-none rounded-full px-2.5 py-0.5 text-[12.5px] font-semibold"
                                :class="
                                    method.classification === 'cash'
                                        ? 'bg-success-wash text-success'
                                        : method.classification === 'non_cash'
                                          ? 'bg-info-wash text-info'
                                          : 'bg-warning-wash text-warning'
                                "
                                >{{
                                    classificationLabel(method.classification)
                                }}</span
                            >
                        </button>
                        <Switch
                            :model-value="method.isActive"
                            :label="`${method.name} active`"
                            on-word="Active"
                            off-word="Inactive"
                            @update:model-value="switchStatus(method)"
                        />
                    </li>
                </ul>
            </section>
            <section
                v-if="showAdd"
                id="add-payment-method"
                class="rounded-2xl bg-card p-4 shadow-card md:p-5 lg:col-start-2 lg:row-start-1 dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-[15px] font-semibold">Add payment method</h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    New methods are inactive until published. Codes cannot be
                    changed after creation.
                </p>
                <form
                    class="mt-4 grid gap-3 md:grid-cols-2"
                    @submit.prevent="create"
                >
                    <label class="grid gap-1 text-xs">
                        <span>Code</span>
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
                        <span>Name</span>
                        <Input
                            v-model="createForm.name"
                            autocomplete="off"
                            maxlength="100"
                        />
                        <InputError :message="createForm.errors.name" />
                    </label>
                    <label class="grid gap-1 text-xs md:col-span-2">
                        <span>Description (optional)</span>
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
                        <span>Display order</span>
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
                            Add payment method
                        </Button>
                    </div>
                </form>
            </section>
            <section
                v-else-if="selected"
                id="selected-method"
                :class="chosen ? '' : 'hidden lg:flex'"
                aria-labelledby="selected-method-title"
                class="flex scroll-mt-4 flex-col gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card lg:col-start-2 lg:row-start-1 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
                data-testid="selected-method"
            >
                <div>
                    <p class="font-mono text-[12.5px] text-muted-foreground">
                        {{ selected.code }}
                        <span class="font-sans"
                            >· display order {{ selected.sortOrder }}</span
                        >
                    </p>
                    <h2
                        id="selected-method-title"
                        class="text-[19px] font-semibold"
                    >
                        {{ selected.name }}
                    </h2>
                </div>
                <div class="grid gap-2">
                    <span class="text-sm font-medium"
                        >Counts in reports as</span
                    >
                    <div
                        role="radiogroup"
                        aria-label="Classification"
                        class="inline-flex w-fit flex-wrap gap-0.5 rounded-full bg-card/70 p-[3px]"
                    >
                        <SlidingPill />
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
                                'min-h-11 rounded-full px-4 text-[13px] font-medium lg:min-h-8',
                                choice === option.value
                                    ? 'bg-card text-foreground shadow-card'
                                    : 'text-muted-foreground hover:text-foreground',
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
                        {{ classificationHelp }}
                    </p>
                    <InputError
                        :message="classificationForm.errors.classification"
                    />
                    <InputError
                        :message="classificationForm.errors.lock_version"
                    />
                </div>
                <div
                    class="flex items-center justify-between gap-3 rounded-xl bg-card/70 px-3 py-2"
                >
                    <span class="text-sm">Ask for a reference</span>
                    <Switch
                        :model-value="selected.requiresReference"
                        label="Ask for a reference"
                        on-word="Required"
                        off-word="No"
                        @update:model-value="toggleReference(selected)"
                    />
                </div>
                <div class="grid gap-2">
                    <Button
                        type="button"
                        size="lg"
                        class="w-full rounded-full"
                        :disabled="
                            classificationForm.processing ||
                            choice === selected.classification
                        "
                        @click="savePanelClassification"
                        >Save classification</Button
                    >
                    <Button
                        type="button"
                        variant="ghost"
                        class="min-h-11 rounded-full lg:min-h-9"
                        @click="beginEdit(selected)"
                        >Edit name and order</Button
                    >
                </div>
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
                    Edit payment method
                </h2>
                <p class="mt-1 text-xs text-muted-foreground">
                    Code is retained as the immutable transaction identifier.
                </p>
                <form class="mt-4 grid gap-3" @submit.prevent="saveEdit">
                    <label class="grid gap-1 text-xs">
                        <span>Name</span>
                        <Input v-model="editForm.name" maxlength="100" />
                        <InputError :message="editForm.errors.name" />
                    </label>
                    <label class="grid gap-1 text-xs">
                        <span>Description (optional)</span>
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
                        <span>Display order</span>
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

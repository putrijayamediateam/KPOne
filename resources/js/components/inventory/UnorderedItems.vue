<script setup lang="ts">
/**
 * STK-73 (owner, 16 Dec 2026, "Hold for review"): the supplier delivered an item that is not on the order. The receiver
 * records it with "Item not on this list"; the stock goes in on hold. A Finance Officer or Director, never the receiver,
 * then adds it to the order or returns it to the supplier. The server checks every rule.
 */
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventorySearchSelect from '@/components/inventory/InventorySearchSelect.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';

export type UnorderedOrder = {
    publicId: string;
    number: string;
    supplier: string;
    lockVersion: number;
};
export type UnorderedItem = {
    publicId: string;
    status: 'waiting' | 'added' | 'returned';
    orderNumber: string;
    sku: string;
    name: string;
    quantity: string;
    unit: string;
    batch: string;
    expiry: string;
    deliveryReference: string;
    lockVersion: number;
    recordedBy: string | null;
    recordedAt: string | null;
    decidedBy: string | null;
    decidedAt: string | null;
    reason: string | null;
    creditNote: string | null;
    canDecide: boolean;
};
export type UnorderedItemsData = {
    canRecord: boolean;
    canDecide: boolean;
    expectedBranchId: number;
    orders: UnorderedOrder[];
    items: UnorderedItem[];
};

const stockUnit = ref('');
const props = defineProps<{
    data: UnorderedItemsData;
    // Owner, 21 Dec 2026 (prototype): on Purchase orders the list is the "Receiving reviews" table.
    variant?: 'po';
}>();

const reasonLabels: Record<string, string> = {
    needed: 'We need it',
    agreed_with_supplier: 'Agreed with the supplier',
    not_needed: 'Not needed',
    wrong_item: 'Wrong item',
    damaged: 'Damaged',
    short_expiry: 'Expiry too short',
};
const addReasons = ['needed', 'agreed_with_supplier'].map((value) => ({
    value,
    label: reasonLabels[value],
}));
const returnReasons = [
    'not_needed',
    'wrong_item',
    'damaged',
    'short_expiry',
].map((value) => ({ value, label: reasonLabels[value] }));
const statusWords = {
    waiting: 'On hold, waiting for a decision',
    added: 'Added to the order',
    returned: 'Returned to the supplier',
};

const recording = ref<UnorderedOrder | null>(null);
const form = useForm({
    expected_branch_id: props.data.expectedBranchId,
    lock_version: 0,
    idempotency_key: '',
    sku_public_id: '' as string | number,
    quantity: '',
    batch_number: '',
    expiry_date: '',
    delivery_reference: '',
    from: 'receiving',
});
const openRecord = (order: UnorderedOrder) => {
    recording.value = order;
    form.reset();
    form.clearErrors();
    form.lock_version = order.lockVersion;
    form.idempotency_key = crypto.randomUUID();
};
const saveRecord = () =>
    form.post(
        `/inventory/purchase-orders/${encodeURIComponent(recording.value?.publicId ?? '')}/unordered-items`,
        { preserveScroll: true, onSuccess: () => (recording.value = null) },
    );

const deciding = ref<{
    item: UnorderedItem;
    decision: 'add' | 'return';
} | null>(null);
const decision = useForm({
    expected_branch_id: props.data.expectedBranchId,
    lock_version: 0,
    idempotency_key: '',
    decision: 'add' as 'add' | 'return',
    reason: '' as string | number,
    credit_note_reference: '',
    from: 'receiving',
});
const openDecision = (item: UnorderedItem, choice: 'add' | 'return') => {
    deciding.value = { item, decision: choice };
    decision.reset();
    decision.clearErrors();
    decision.decision = choice;
    decision.lock_version = item.lockVersion;
    decision.idempotency_key = crypto.randomUUID();
};
const saveDecision = () =>
    decision.post(
        `/inventory/unordered-items/${encodeURIComponent(deciding.value?.item.publicId ?? '')}/decision`,
        { preserveScroll: true, onSuccess: () => (deciding.value = null) },
    );
const errors = (f: { errors: object }) =>
    f.errors as Record<string, string | undefined>;
</script>

<template>
    <section
        v-if="variant === 'po'"
        class="flex min-w-0 flex-col gap-2.5 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
        aria-labelledby="receiving-reviews-title"
        data-testid="po-receiving-reviews"
    >
        <div>
            <h2 id="receiving-reviews-title" class="text-base font-bold">
                Receiving reviews
            </h2>
            <p class="text-xs text-muted-foreground">
                Items that came but were not on the PO wait here. Director, CA
                Supervisor or Finance decides.
            </p>
        </div>
        <p
            v-if="data.items.length === 0"
            class="py-2 text-[13px] text-muted-foreground"
        >
            Nothing waiting.
        </p>
        <div v-else class="overflow-x-auto">
            <table class="w-full min-w-[680px] border-collapse text-[13px]">
                <thead>
                    <tr class="text-left text-xs text-muted-foreground">
                        <th class="px-2 py-2 font-medium">PO</th>
                        <th class="px-2 py-2 font-medium">Items received</th>
                        <th class="px-2 py-2 font-medium">Status</th>
                        <th class="px-2 py-2 font-medium">
                            <span class="sr-only">Actions</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in data.items"
                        :key="item.publicId"
                        class="border-t border-border align-top"
                        data-testid="unordered-row"
                    >
                        <td class="px-2 py-2.5 font-semibold">
                            {{ item.orderNumber }}
                        </td>
                        <td class="px-2 py-2.5 wrap-anywhere">
                            {{ item.name }} × {{ item.quantity }}
                            {{ item.unit }}, not on the PO
                            <span class="block text-xs text-muted-foreground"
                                >Batch {{ item.batch }}, expires
                                {{ item.expiry }} · {{ item.recordedBy }},
                                {{ item.recordedAt }}</span
                            >
                        </td>
                        <td class="px-2 py-2.5">
                            <span
                                class="rounded-full px-2 py-0.5 text-xs font-semibold"
                                :class="
                                    item.status === 'waiting'
                                        ? 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300'
                                        : 'bg-muted text-muted-foreground'
                                "
                                >{{
                                    item.status === 'waiting'
                                        ? 'Waiting'
                                        : statusWords[item.status]
                                }}</span
                            >
                        </td>
                        <td class="px-2 py-2.5">
                            <div
                                v-if="item.canDecide"
                                class="flex flex-wrap justify-end gap-1.5"
                            >
                                <button
                                    type="button"
                                    class="inline-flex min-h-9 items-center rounded-full bg-primary px-3 text-xs font-semibold text-primary-foreground hover:bg-primary/90"
                                    :data-testid="`add-${item.publicId}`"
                                    @click="openDecision(item, 'add')"
                                >
                                    Keep in stock
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex min-h-9 items-center rounded-full border border-primary/35 px-3 text-xs font-semibold text-primary hover:bg-primary/10"
                                    :data-testid="`return-${item.publicId}`"
                                    @click="openDecision(item, 'return')"
                                >
                                    Send back
                                </button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
    <section
        v-else-if="data.orders.length > 0 || data.items.length > 0"
        class="min-w-0 space-y-2 rounded-2xl bg-card p-4 shadow-card"
        aria-labelledby="unordered-title"
        data-testid="unordered-items"
    >
        <h2 id="unordered-title" class="text-[15px] font-semibold">
            Items not on the order
        </h2>
        <p class="text-[13px] text-muted-foreground">
            If the supplier sent something that is not on the order, record it
            here. It goes into stock on hold until a Finance Officer or Director
            adds it to the order or returns it.
        </p>
        <ul
            v-if="data.canRecord && data.orders.length > 0"
            class="divide-y divide-border/60"
        >
            <li
                v-for="order in data.orders"
                :key="order.publicId"
                class="flex flex-wrap items-center justify-between gap-2 py-2.5"
            >
                <p class="min-w-0 text-[14px] font-medium wrap-anywhere">
                    {{ order.number }} · {{ order.supplier }}
                </p>
                <Button
                    type="button"
                    variant="outline"
                    class="min-h-11 rounded-full border border-input px-4 lg:min-h-10"
                    :data-testid="`not-on-list-${order.number}`"
                    @click="openRecord(order)"
                    >Item not on this list</Button
                >
            </li>
        </ul>
        <ul v-if="data.items.length > 0" class="divide-y divide-border/60">
            <li
                v-for="item in data.items"
                :key="item.publicId"
                class="flex flex-wrap items-center justify-between gap-2 py-2.5"
                data-testid="unordered-row"
            >
                <div class="min-w-0">
                    <p class="text-[14px] font-medium wrap-anywhere">
                        {{ item.sku }} · {{ item.name }} · {{ item.quantity }}
                        {{ item.unit }}
                    </p>
                    <p class="text-[13px] wrap-anywhere text-muted-foreground">
                        {{ item.orderNumber }} · Batch {{ item.batch }}, expires
                        {{ item.expiry }} · Delivery order
                        {{ item.deliveryReference }} · {{ item.recordedBy }},
                        {{ item.recordedAt }}
                    </p>
                    <p
                        class="text-[13px] font-medium"
                        :class="
                            item.status === 'waiting'
                                ? 'text-warning-strong'
                                : 'text-primary'
                        "
                    >
                        {{ statusWords[item.status] }}
                        <template v-if="item.status !== 'waiting'">
                            · {{ reasonLabels[item.reason ?? ''] }} ·
                            {{ item.decidedBy }}, {{ item.decidedAt }}
                            <template v-if="item.creditNote">
                                · Credit note {{ item.creditNote }}</template
                            >
                        </template>
                    </p>
                </div>
                <div v-if="item.canDecide" class="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full border border-input px-4 lg:min-h-10"
                        :data-testid="`add-${item.publicId}`"
                        @click="openDecision(item, 'add')"
                        >Add to the order</Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 rounded-full border border-input px-4 lg:min-h-10"
                        :data-testid="`return-${item.publicId}`"
                        @click="openDecision(item, 'return')"
                        >Return to the supplier</Button
                    >
                </div>
            </li>
        </ul>
    </section>

    <Dialog
        :open="recording !== null"
        @update:open="(value) => !value && (recording = null)"
    >
        <DialogContent class="confirm-card form-card sm:max-w-[480px]">
            <DialogTitle>Item not on this list</DialogTitle>
            <ConfirmHero
                label="Delivery"
                :value="recording?.number"
                :detail="`${recording?.supplier} · goes into stock on hold`"
            />
            <form @submit.prevent="saveRecord">
                <div class="form-panel">
                    <DialogDescription
                        >{{ recording?.number }} · {{ recording?.supplier }}.
                        The item goes into stock on hold. It cannot be used
                        until a Finance Officer or Director
                        decides.</DialogDescription
                    ><InventorySearchSelect
                        v-model="form.sku_public_id"
                        label="Item that came"
                        :options="[]"
                        kind="skus"
                        context="operations"
                        :expected-branch-id="data.expectedBranchId"
                        @picked="stockUnit = $event.stockUnit ?? ''"
                    />
                    <InputError :message="errors(form).sku_public_id" />
                    <label class="grid gap-1.5 text-[13px] font-medium"
                        ><span
                            >Quantity{{
                                stockUnit ? ` (${stockUnit})` : ''
                            }}</span
                        >
                        <Input
                            v-model="form.quantity"
                            inputmode="decimal"
                            required
                        />
                    </label>
                    <InputError :message="errors(form).quantity" />
                    <label class="grid gap-1.5 text-[13px] font-medium"
                        ><span>Batch number</span>
                        <Input
                            v-model="form.batch_number"
                            maxlength="100"
                            required
                        />
                    </label>
                    <label class="grid gap-1.5 text-[13px] font-medium"
                        ><span>Expiry date</span>
                        <DateField v-model="form.expiry_date" required />
                    </label>
                    <InputError
                        :message="
                            errors(form).batch_number ??
                            errors(form).expiry_date ??
                            errors(form).lines
                        "
                    />
                    <label class="grid gap-1.5 text-[13px] font-medium"
                        ><span>Delivery order number</span>
                        <Input
                            v-model="form.delivery_reference"
                            maxlength="120"
                            required
                        />
                    </label>
                    <InputError
                        :message="
                            errors(form).delivery_reference ??
                            errors(form).purchase_order ??
                            errors(form).lock_version ??
                            errors(form).expected_branch_id ??
                            errors(form).idempotency_key
                        "
                    />
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        @click="recording = null"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="form.processing"
                        >Record on hold</Button
                    >
                </div>
            </form></DialogContent
        >
    </Dialog>

    <Dialog
        :open="deciding !== null"
        @update:open="(value) => !value && (deciding = null)"
    >
        <DialogContent class="confirm-card form-card sm:max-w-[480px]">
            <DialogTitle>{{
                deciding?.decision === 'add'
                    ? 'Add to the order'
                    : 'Return to the supplier'
            }}</DialogTitle>
            <ConfirmHero
                :label="
                    deciding?.decision === 'add'
                        ? 'Item to add'
                        : 'Item to return'
                "
                :value="deciding?.item.sku"
                :detail="`${deciding?.item.quantity} ${deciding?.item.unit} · ${deciding?.item.orderNumber}`"
            />
            <form @submit.prevent="saveDecision">
                <div class="form-panel">
                    <DialogDescription
                        >{{ deciding?.item.sku }} ·
                        {{ deciding?.item.quantity }}
                        {{ deciding?.item.unit }} on
                        {{ deciding?.item.orderNumber }}.
                        {{
                            deciding?.decision === 'add'
                                ? 'The order gets a new line and the stock can be used.'
                                : 'The stock leaves the branch. Nothing is paid in KPJaya.'
                        }}</DialogDescription
                    >
                    <div class="grid gap-1.5">
                        <span class="text-[13px] font-semibold">Reason</span
                        ><OperationalSelect
                            v-model="decision.reason"
                            label="Reason"
                            placeholder="Pick a reason"
                            :options="
                                deciding?.decision === 'add'
                                    ? addReasons
                                    : returnReasons
                            "
                        />
                    </div>
                    <InputError :message="errors(decision).reason" />
                    <label
                        v-if="deciding?.decision === 'return'"
                        class="grid gap-1.5 text-[13px] font-medium"
                        ><span>Credit note number (optional)</span>
                        <Input
                            v-model="decision.credit_note_reference"
                            maxlength="120"
                        />
                    </label>
                    <InputError
                        :message="
                            errors(decision).credit_note_reference ??
                            errors(decision).purchase_order ??
                            errors(decision).quantity ??
                            errors(decision).lock_version ??
                            errors(decision).expected_branch_id ??
                            errors(decision).idempotency_key
                        "
                    />
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        @click="deciding = null"
                        >Cancel</Button
                    >
                    <Button type="submit" :disabled="decision.processing">{{
                        deciding?.decision === 'add'
                            ? 'Add to the order'
                            : 'Return to the supplier'
                    }}</Button>
                </div>
            </form></DialogContent
        >
    </Dialog>
</template>

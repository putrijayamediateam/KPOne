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
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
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
const props = defineProps<{ data: UnorderedItemsData }>();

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
        v-if="data.orders.length > 0 || data.items.length > 0"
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

        <Dialog
            :open="recording !== null"
            @update:open="(value) => !value && (recording = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Item not on this list</DialogTitle>
                    <DialogDescription
                        >{{ recording?.number }} · {{ recording?.supplier }}.
                        The item goes into stock on hold. It cannot be used
                        until a Finance Officer or Director
                        decides.</DialogDescription
                    >
                </DialogHeader>
                <form class="grid gap-3" @submit.prevent="saveRecord">
                    <InventorySearchSelect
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
                        >Quantity{{ stockUnit ? ` (${stockUnit})` : '' }}
                        <Input
                            v-model="form.quantity"
                            inputmode="decimal"
                            required
                        />
                    </label>
                    <InputError :message="errors(form).quantity" />
                    <label class="grid gap-1.5 text-[13px] font-medium"
                        >Batch number
                        <Input
                            v-model="form.batch_number"
                            maxlength="100"
                            required
                        />
                    </label>
                    <label class="grid gap-1.5 text-[13px] font-medium"
                        >Expiry date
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
                        >Delivery order number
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
                    <Button
                        type="submit"
                        class="min-h-11 rounded-full"
                        :disabled="form.processing"
                        >Record on hold</Button
                    >
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="deciding !== null"
            @update:open="(value) => !value && (deciding = null)"
        >
            <DialogContent class="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{{
                        deciding?.decision === 'add'
                            ? 'Add to the order'
                            : 'Return to the supplier'
                    }}</DialogTitle>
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
                </DialogHeader>
                <form class="grid gap-3" @submit.prevent="saveDecision">
                    <OperationalSelect
                        v-model="decision.reason"
                        label="Reason"
                        placeholder="Pick a reason"
                        :options="
                            deciding?.decision === 'add'
                                ? addReasons
                                : returnReasons
                        "
                    />
                    <InputError :message="errors(decision).reason" />
                    <label
                        v-if="deciding?.decision === 'return'"
                        class="grid gap-1.5 text-[13px] font-medium"
                        >Credit note number (optional)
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
                    <Button
                        type="submit"
                        class="min-h-11 rounded-full"
                        :disabled="decision.processing"
                        >{{
                            deciding?.decision === 'add'
                                ? 'Add to the order'
                                : 'Return to the supplier'
                        }}</Button
                    >
                </form>
            </DialogContent>
        </Dialog>
    </section>
</template>

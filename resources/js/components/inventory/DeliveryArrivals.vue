<script setup lang="ts">
/**
 * Inventory rebuild, Menu 4 (owner pick C, 15 Dec 2026): the staff delivery check. Each order still to receive shows
 * whether its delivery has arrived. A CA, Medical Assistant, CA Supervisor or Store Admin notes "Delivery arrived"
 * (boxes and an optional note) so the receiver knows; it never moves stock. The server checks every rule.
 */
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';

export type ArrivalOrder = {
    publicId: string;
    number: string;
    supplier: string;
    lockVersion: number;
    partReceived: boolean;
    arrival: {
        boxes: number;
        note: string | null;
        by: string;
        at: string;
    } | null;
};
export type ArrivalsData = {
    canRecord: boolean;
    expectedBranchId: number;
    orders: ArrivalOrder[];
};

const props = defineProps<{ arrivals: ArrivalsData }>();

const noting = ref<ArrivalOrder | null>(null);
const form = useForm({
    expected_branch_id: props.arrivals.expectedBranchId,
    lock_version: 0,
    idempotency_key: '',
    boxes: 1 as number | string,
    note: '',
    from: 'receiving',
});
const open = (order: ArrivalOrder) => {
    noting.value = order;
    form.reset('boxes', 'note');
    form.clearErrors();
    form.lock_version = order.lockVersion;
    form.idempotency_key = crypto.randomUUID();
};
const save = () =>
    form.post(
        `/inventory/purchase-orders/${encodeURIComponent(noting.value?.publicId ?? '')}/arrivals`,
        { preserveScroll: true, onSuccess: () => (noting.value = null) },
    );
const errors = () => form.errors as Record<string, string | undefined>;
</script>

<template>
    <section
        v-if="arrivals.orders.length > 0"
        class="min-w-0 space-y-2 rounded-2xl bg-card p-4 shadow-card"
        aria-labelledby="arrivals-title"
        data-testid="delivery-arrivals"
    >
        <h2 id="arrivals-title" class="text-[15px] font-semibold">
            Deliveries expected
        </h2>
        <p class="text-[13px] text-muted-foreground">
            When a box comes in, note it here so the person who receives stock
            knows it is waiting. Noting a delivery does not add stock.
        </p>
        <ul class="divide-y divide-border/60">
            <li
                v-for="order in arrivals.orders"
                :key="order.publicId"
                class="flex flex-wrap items-center justify-between gap-2 py-2.5"
                data-testid="arrival-row"
            >
                <div class="min-w-0">
                    <p class="text-[14px] font-medium wrap-anywhere">
                        {{ order.number }} · {{ order.supplier }}
                        <span
                            v-if="order.partReceived"
                            class="text-[12px] font-normal text-muted-foreground"
                            >(part received)</span
                        >
                    </p>
                    <p
                        v-if="order.arrival"
                        class="text-[13px] font-medium text-primary"
                    >
                        Arrived, waiting to receive · {{ order.arrival.boxes }}
                        {{ order.arrival.boxes === 1 ? 'box' : 'boxes' }} ·
                        {{ order.arrival.by }}, {{ order.arrival.at }}
                        <span
                            v-if="order.arrival.note"
                            class="block font-normal wrap-anywhere text-muted-foreground"
                            >{{ order.arrival.note }}</span
                        >
                    </p>
                    <p v-else class="text-[13px] text-muted-foreground">
                        Not arrived yet
                    </p>
                </div>
                <Button
                    v-if="arrivals.canRecord && !order.arrival"
                    type="button"
                    variant="secondary"
                    class="min-h-11 rounded-full px-4 lg:min-h-10"
                    :data-testid="`arrived-${order.number}`"
                    @click="open(order)"
                    >Delivery arrived</Button
                >
            </li>
        </ul>

        <Dialog
            :open="noting !== null"
            @update:open="(value) => !value && (noting = null)"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>Delivery arrived</DialogTitle>
                <ConfirmHero
                    label="Delivery"
                    :value="noting?.number"
                    :detail="`${noting?.supplier} · this does not add stock`"
                />
                <form @submit.prevent="save">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >{{ noting?.number }} · {{ noting?.supplier }}. This
                            tells the receiver it is here; it does not add
                            stock.</DialogDescription
                        ><label class="grid gap-1.5 text-[13px] font-medium"
                            ><span>Number of boxes or parcels</span>
                            <Input
                                v-model="form.boxes"
                                type="number"
                                min="1"
                                max="999"
                                inputmode="numeric"
                                required
                            />
                        </label>
                        <InputError :message="errors().boxes" />
                        <label class="grid gap-1.5 text-[13px] font-medium"
                            ><span>Note (optional)</span>
                            <Input
                                v-model="form.note"
                                maxlength="200"
                                placeholder="For example: one box is wet"
                            />
                        </label>
                        <InputError
                            :message="
                                errors().note ??
                                errors().purchase_order ??
                                errors().lock_version ??
                                errors().expected_branch_id ??
                                errors().idempotency_key
                            "
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="noting = null"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="form.processing"
                            >Save</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>
    </section>
</template>

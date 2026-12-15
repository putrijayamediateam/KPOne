<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ArrowRight } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

// STK-65b: names printed on supplier invoices that are not saved for that supplier yet.
export type NameCheck = {
    publicId: string;
    name: string;
    lockVersion: number;
    supplier: string;
    invoiceNumber: string;
    recordedAt: string;
    suggested: { item: string; sku: string };
    rows: {
        publicId: string;
        item: string;
        sku: string;
        currentName: string | null;
        suggested: boolean;
    }[];
};

const props = defineProps<{
    checks: NameCheck[];
    expectedBranchId: number;
}>();

const choice = ref<Record<string, string>>({});
watch(
    () => props.checks,
    (checks) => {
        choice.value = Object.fromEntries(
            checks.map((check) => [
                check.publicId,
                (check.rows.find((row) => row.suggested) ?? check.rows[0])
                    ?.publicId ?? '',
            ]),
        );
    },
    { immediate: true },
);
const busy = ref<string | null>(null);
const error = ref('');

const send = (check: NameCheck, decision: 'saved' | 'dismissed') => {
    error.value = '';
    router.post(
        `/inventory/invoice-name-checks/${check.publicId}/${decision}`,
        {
            expected_branch_id: props.expectedBranchId,
            lock_version: check.lockVersion,
            idempotency_key: crypto.randomUUID(),
            ...(decision === 'saved'
                ? { term_public_id: choice.value[check.publicId] }
                : {}),
        },
        {
            preserveScroll: true,
            onStart: () => (busy.value = check.publicId),
            onFinish: () => (busy.value = null),
            onError: (errors) =>
                (error.value = Object.values(errors).join(' ')),
        },
    );
};
const rowFor = (check: NameCheck) =>
    check.rows.find((row) => row.publicId === choice.value[check.publicId]);

// A dark island with the count opens the side panel, one name at a time (owner pick C, 16 Dec 2026).
const open = ref(false);
const current = computed(() => props.checks[0] ?? null);
watch(
    () => props.checks.length,
    (count) => {
        if (count === 0) {
            open.value = false;
        }
    },
);
</script>

<template>
    <template v-if="checks.length > 0">
        <button
            type="button"
            class="inline-flex h-11 items-center gap-2 rounded-[26px] bg-[#1c1c1e] px-4 text-[13px] font-semibold text-white focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            data-testid="name-checks-island"
            @click="open = true"
        >
            <span class="rounded-full bg-[#0a84ff] px-2 py-px tabular-nums">{{
                checks.length
            }}</span>
            invoice {{ checks.length === 1 ? 'name' : 'names' }} to check
            <ArrowRight class="size-4" aria-hidden="true" />
        </button>
        <Sheet :open="open" @update:open="(value) => (open = value)">
            <SheetContent
                class="w-full! gap-0 overflow-y-auto sm:max-w-lg! [&>button]:size-11"
                data-testid="name-checks-sheet"
            >
                <SheetHeader class="px-4 pt-5 pr-12 pb-3"
                    ><SheetTitle>Invoice names to check</SheetTitle
                    ><SheetDescription
                        >1 of {{ checks.length }}. Save the name on the right
                        price list row, so the next invoice shows
                        it.</SheetDescription
                    ></SheetHeader
                >
                <div
                    v-if="current"
                    class="flex flex-1 flex-col gap-3 px-4 pb-4"
                >
                    <p
                        v-if="error"
                        role="alert"
                        class="rounded-xl bg-destructive/10 p-3 text-sm text-destructive"
                    >
                        {{ error }}
                    </p>
                    <div
                        class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                        aria-live="polite"
                        data-testid="name-check-preview"
                    >
                        <p class="text-base font-semibold">
                            “{{ current.name }}”
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            On {{ current.supplier }} invoices this will mean
                            {{ rowFor(current)?.item ?? '…' }} ·
                            {{ rowFor(current)?.sku ?? '' }}
                        </p>
                        <p
                            v-if="rowFor(current)?.currentName"
                            class="mt-1 text-[11.5px] text-white/85"
                        >
                            Replaces “{{ rowFor(current)?.currentName }}”
                        </p>
                    </div>
                    <p class="text-[12.5px] text-muted-foreground">
                        From invoice {{ current.invoiceNumber }}, recorded
                        against {{ current.suggested.item }}.
                    </p>
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-[13px] font-medium">
                            Which item is it?
                        </legend>
                        <label
                            v-for="row in current.rows"
                            :key="row.publicId"
                            class="flex min-h-11 cursor-pointer items-center gap-3 rounded-xl bg-card-quiet px-3 py-2 has-[:checked]:ring-2 has-[:checked]:ring-primary"
                        >
                            <input
                                v-model="choice[current.publicId]"
                                type="radio"
                                :value="row.publicId"
                                class="size-4"
                            />
                            <span class="min-w-0 flex-1">
                                <span class="block truncate font-medium">{{
                                    row.item
                                }}</span>
                                <span
                                    class="block text-[12px] text-muted-foreground"
                                    >{{ row.sku
                                    }}{{
                                        row.currentName
                                            ? ` · saved as “${row.currentName}”`
                                            : ''
                                    }}</span
                                >
                            </span>
                            <span
                                v-if="row.suggested"
                                class="rounded-full bg-primary/10 px-2 py-px text-[11.5px] font-medium text-primary"
                                >On the order</span
                            >
                        </label>
                    </fieldset>
                    <p class="text-[12.5px] text-muted-foreground">
                        Not in the list? Add the medicine in Setup, then its
                        price list row, then come back.
                    </p>
                </div>
                <div
                    v-if="current"
                    class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                >
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        :disabled="busy !== null"
                        @click="send(current, 'dismissed')"
                        >Not needed</Button
                    ><Button
                        type="button"
                        class="min-h-11 flex-[2]"
                        :disabled="busy !== null || !choice[current.publicId]"
                        @click="send(current, 'saved')"
                        >{{ busy ? 'Saving…' : 'Save name' }}</Button
                    >
                </div>
            </SheetContent>
        </Sheet>
    </template>
</template>

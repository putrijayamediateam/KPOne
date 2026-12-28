<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';

/**
 * BIL-5: Print records the print on the server (ORIGINAL, REVISED or COPY) and then opens the frozen copy in this tab.
 */
const props = withDefaults(
    defineProps<{
        url: string;
        label: string;
        returnTo?: 'billing' | 'payments' | 'invoice' | 'history' | 'bills';
        variant?: 'secondary' | 'ghost' | 'outline';
        size?: 'sm' | 'default';
        /** A small square icon button; the label becomes its tooltip and screen-reader name. */
        icon?: boolean;
        /** A white soft button without a border, for the bill pop-up's header. */
        soft?: boolean;
    }>(),
    { returnTo: 'billing', variant: 'secondary', size: 'sm' },
);

const page = usePage();
const busy = ref(false);
const sent = ref(false);
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const error = computed(() =>
    sent.value
        ? (errors.value.document ??
          errors.value.expected_branch_id ??
          errors.value.idempotency_key)
        : undefined,
);

const issue = () => {
    busy.value = true;
    sent.value = true;
    router.post(
        props.url,
        {
            expected_branch_id: page.props.branchContext?.active?.id ?? 0,
            idempotency_key: crypto.randomUUID(),
            return_to: props.returnTo,
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                sent.value = false;
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};
</script>

<template>
    <div class="grid gap-1">
        <Button
            :variant="variant"
            :size="icon ? 'icon' : size"
            class="justify-self-start max-sm:min-h-11"
            :class="[
                icon &&
                    'size-8 rounded-[10px] border-[#e5e7eb] bg-white text-foreground/80 shadow-none hover:bg-muted max-sm:min-w-11 dark:border-border dark:bg-card',
                soft &&
                    'h-10 rounded-[12px] border-0 bg-white px-3.5 text-[14px] font-semibold shadow-[0_1px_2px_rgba(0,0,0,0.06)] hover:bg-white/80 dark:bg-card',
            ]"
            :title="icon ? label : undefined"
            data-touch-target
            :disabled="busy"
            data-testid="issue-print"
            @click="issue"
        >
            <Printer class="size-4" aria-hidden="true" />
            <span aria-live="polite" :class="icon && 'sr-only'">{{
                busy ? 'Issuing…' : label
            }}</span>
        </Button>
        <InputError
            v-if="error"
            :message="`Could not issue the copy. Nothing was printed or recorded. ${error}`"
        />
    </div>
</template>

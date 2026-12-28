<script setup lang="ts">
import { LoaderCircle } from '@lucide/vue';
import { useId, useTemplateRef } from 'vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import type { ConfirmHeroFacts } from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        description: string;
        /** The big card: the record or amount this question is about. */
        hero?: ConfirmHeroFacts;
        confirmLabel: string;
        processingLabel?: string;
        cancelLabel?: string;
        processing?: boolean;
        destructive?: boolean;
        error?: string;
        /** Switches the confirm button off and says why in `confirmDisabledReason`; both optional, so existing dialogs are unchanged. */
        confirmDisabled?: boolean;
        confirmDisabledReason?: string;
        /** Optional third choice, rendered between Cancel and Confirm. Omit for the classic two-choice dialog. */
        secondaryLabel?: string;
        secondaryProcessingLabel?: string;
        secondaryVariant?: 'outline' | 'ghost' | 'destructive';
        /** Which button is currently in flight, so only that one shows its spinner/processing label. */
        processingAction?: 'confirm' | 'secondary';
    }>(),
    {
        hero: undefined,
        cancelLabel: 'Cancel',
        processingLabel: 'Working…',
        processing: false,
        destructive: false,
        error: '',
        confirmDisabled: false,
        confirmDisabledReason: '',
        secondaryLabel: undefined,
        secondaryProcessingLabel: 'Working…',
        secondaryVariant: 'outline',
        processingAction: 'confirm',
    },
);

const reasonId = useId();

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
    secondary: [];
}>();

const updateOpen = (open: boolean) => {
    if (!props.processing) {
        emit('update:open', open);
    }
};

const confirm = () => {
    if (!props.processing) {
        emit('confirm');
    }
};

const secondaryAction = () => {
    if (!props.processing) {
        emit('secondary');
    }
};

// OH-06d: the primary action (Confirm - e.g. "Save and hold") must receive
// focus by default, not whatever Reka UI's own focus trap would pick first
// (the first DOM-order focusable element, which is Cancel here). Reka UI's
// Dialog content emits `openAutoFocus` right before applying its own
// default; preventing it and focusing explicitly overrides that default
// without disabling the focus trap itself.
const confirmButtonRef = useTemplateRef<InstanceType<typeof Button>>(
    'confirmButton',
);
const cancelButtonRef = useTemplateRef<InstanceType<typeof Button>>(
    'cancelButton',
);
const firstField =
    'input:not([disabled]):not([type="hidden"]), textarea:not([disabled]), select:not([disabled]), [role="combobox"]:not([disabled])';
const onOpenAutoFocus = (event: Event) => {
    event.preventDefault();

    // A disabled Confirm cannot take focus (Suresh, #916): focus the first field of the form instead, so keyboard
    // focus is not lost. Every dialog whose Confirm is enabled behaves exactly as before.
    if (props.confirmDisabled) {
        const content = event.target as HTMLElement | null;
        const field = content?.querySelector<HTMLElement>(firstField);

        (field ?? content)?.focus();

        return;
    }

    // UI-P0-1: in a destructive dialog Enter must not destroy anything, so Cancel takes focus.
    if (props.destructive) {
        (cancelButtonRef.value?.$el as HTMLElement | undefined)?.focus();

        return;
    }

    (confirmButtonRef.value?.$el as HTMLElement | undefined)?.focus();
};
</script>

<template>
    <Dialog :open="open" @update:open="updateOpen">
        <DialogContent
            class="confirm-card sm:max-w-md"
            :show-close-button="!processing"
            @open-auto-focus="onOpenAutoFocus"
        >
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
            </DialogHeader>

            <ConfirmHero v-if="hero" v-bind="hero" :destructive="destructive" />

            <div class="confirm-panel">
                <DialogDescription>{{ description }}</DialogDescription>

                <div v-if="$slots.default" class="grid min-w-0 gap-3 empty:hidden">
                    <slot />
                </div>

                <p
                    v-if="confirmDisabled && confirmDisabledReason"
                    :id="reasonId"
                    class="text-sm text-muted-foreground"
                    data-testid="confirm-disabled-reason"
                >
                    {{ confirmDisabledReason }}
                </p>

                <p
                    v-if="error"
                    role="alert"
                    class="rounded-lg border border-destructive/20 bg-destructive/5 px-3 py-2 text-sm text-destructive"
                >
                    {{ error }}
                </p>
            </div>

            <DialogFooter class="confirm-actions">
                <Button
                    ref="cancelButton"
                    type="button"
                    variant="outline"
                    :disabled="processing"
                    @click="updateOpen(false)"
                >
                    {{ cancelLabel }}
                </Button>
                <Button
                    v-if="secondaryLabel"
                    type="button"
                    :variant="secondaryVariant"
                    :disabled="processing"
                    @click="secondaryAction"
                >
                    <LoaderCircle
                        v-if="processing && processingAction === 'secondary'"
                        class="size-4 animate-spin"
                    />
                    {{
                        processing && processingAction === 'secondary'
                            ? secondaryProcessingLabel
                            : secondaryLabel
                    }}
                </Button>
                <Button
                    ref="confirmButton"
                    type="button"
                    :variant="destructive ? 'destructive' : 'default'"
                    :disabled="processing || confirmDisabled"
                    :aria-describedby="
                        confirmDisabled && confirmDisabledReason
                            ? reasonId
                            : undefined
                    "
                    @click="confirm"
                >
                    <LoaderCircle
                        v-if="processing && processingAction === 'confirm'"
                        class="size-4 animate-spin"
                    />
                    {{
                        processing && processingAction === 'confirm'
                            ? processingLabel
                            : confirmLabel
                    }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>

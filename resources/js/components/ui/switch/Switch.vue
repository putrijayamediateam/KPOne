<script setup lang="ts">
import type { HTMLAttributes } from 'vue';
import { cn } from '@/lib/utils';

/**
 * Clean Look switch (spec section 4): a 44 x 26 track with a 22 px knob, the success colour when on, and the word
 * beside it so colour is never the only signal. It is a native button with role="switch", so Space and Enter
 * toggle it and it takes the focus ring. It keeps the contract of the older hand-made switches: aria-checked,
 * aria-label, disabled and one click event. The parent owns the value; this component only asks for a change.
 */
const props = withDefaults(
    defineProps<{
        modelValue: boolean;
        /** Accessible name when no visible label is bound to the switch. */
        label?: string;
        onWord?: string;
        offWord?: string;
        /** Hide the word beside the switch when the row already says On or Off in its own wording. */
        hideWord?: boolean;
        disabled?: boolean;
        class?: HTMLAttributes['class'];
    }>(),
    { onWord: 'On', offWord: 'Off', hideWord: false, disabled: false },
);

const emit = defineEmits<{ 'update:modelValue': [value: boolean] }>();

const toggle = () => {
    if (!props.disabled) {
        emit('update:modelValue', !props.modelValue);
    }
};
</script>

<template>
    <button
        type="button"
        role="switch"
        data-slot="switch"
        :aria-checked="modelValue"
        :aria-label="label"
        :disabled="disabled"
        :class="
            cn(
                'inline-flex min-h-11 shrink-0 cursor-pointer items-center gap-2 rounded-full text-[13px] font-medium text-foreground transition-colors duration-[180ms] outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 motion-reduce:transition-none',
                props.class,
            )
        "
        @click="toggle"
    >
        <span
            data-slot="switch-track"
            :class="[
                'box-border flex h-[26px] w-11 shrink-0 items-center rounded-full border p-px transition-colors duration-[180ms] motion-reduce:transition-none',
                modelValue
                    ? 'justify-end border-transparent bg-success'
                    : 'justify-start border-input bg-muted',
            ]"
        >
            <span
                data-slot="switch-knob"
                class="size-[22px] rounded-full bg-white shadow-sm"
            />
        </span>
        <span v-if="!hideWord" data-slot="switch-word">{{
            modelValue ? onWord : offWord
        }}</span>
    </button>
</template>

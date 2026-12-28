<script setup lang="ts">
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

/** The centred pop-up of the rebuilt HR forms (owner, 28 Dec 2026): title and one line on top, buttons fixed below. */
withDefaults(
    defineProps<{ title: string; description: string; width?: string }>(),
    { width: 'sm:max-w-[660px]' },
);
defineOptions({ inheritAttrs: false });
const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            v-bind="$attrs"
            class="flex max-h-[90vh] flex-col gap-0 overflow-hidden rounded-[22px] p-0"
            :class="width"
        >
            <div class="px-6 pt-5 pr-14 pb-3">
                <DialogTitle
                    class="text-[19px] font-semibold tracking-[-0.01em]"
                    >{{ title }}</DialogTitle
                >
                <DialogDescription class="text-[13px]">{{
                    description
                }}</DialogDescription>
            </div>
            <div
                class="flex min-h-0 flex-1 flex-col gap-3.5 overflow-y-auto px-6 pt-0.5 pb-4"
            >
                <slot />
            </div>
            <div class="flex flex-wrap justify-end gap-2 border-t px-6 py-4">
                <slot name="foot" />
            </div>
        </DialogContent>
    </Dialog>
</template>

<script setup lang="ts">
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import type { ConfirmHeroFacts } from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

/** The HR form pop-up in the owner's design E (28 Dec 2026): title, the big blue card, the form on white, wide buttons. */
withDefaults(
    defineProps<{
        title: string;
        description?: string;
        hero: ConfirmHeroFacts;
        width?: string;
    }>(),
    { description: undefined, width: 'sm:max-w-[640px]' },
);
defineOptions({ inheritAttrs: false });
const open = defineModel<boolean>('open', { required: true });
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            v-bind="$attrs"
            class="confirm-card flex flex-col"
            :class="width"
        >
            <DialogTitle>{{ title }}</DialogTitle>
            <ConfirmHero v-bind="hero" class="shrink-0" />
            <div
                class="flex min-h-0 flex-1 flex-col gap-3.5 overflow-y-auto rounded-[16px] bg-card px-4 py-3.5"
            >
                <DialogDescription
                    :class="description ? 'text-[13px]' : 'sr-only'"
                    >{{
                        description ?? hero.detail ?? title
                    }}</DialogDescription
                >
                <slot />
                <!-- Rare actions on the same record (owner, 28 Dec 2026: one button per table row). -->
                <div
                    v-if="$slots.more"
                    class="flex flex-wrap items-center justify-between gap-x-5 border-t border-border/60 pt-2"
                >
                    <slot name="more" />
                </div>
            </div>
            <div class="confirm-actions shrink-0">
                <slot name="foot" />
            </div>
        </DialogContent>
    </Dialog>
</template>

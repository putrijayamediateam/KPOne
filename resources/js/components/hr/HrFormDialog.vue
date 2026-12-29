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
            class="confirm-card form-card"
            :class="width"
        >
            <DialogTitle>{{ title }}</DialogTitle>
            <ConfirmHero v-bind="hero"><slot name="hero" /></ConfirmHero>
            <slot name="top" />
            <div class="form-panel">
                <DialogDescription
                    :class="description ? 'text-[13px]' : 'sr-only'"
                    >{{
                        description ?? hero.detail ?? title
                    }}</DialogDescription
                >
                <slot />
                <!-- Rare actions on the same record (owner, 28 Dec 2026: one button per table row). -->
                <div v-if="$slots.more" class="form-more">
                    <slot name="more" />
                </div>
            </div>
            <div class="confirm-actions">
                <slot name="foot" />
            </div>
        </DialogContent>
    </Dialog>
</template>

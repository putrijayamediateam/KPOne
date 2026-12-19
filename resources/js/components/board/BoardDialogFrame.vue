<script setup lang="ts">
// Clinic operation build (owner, 20 Dec 2026, "Semua jadi pop-up"): a work page (visit, dispensing, payment, consultation,
// check-in review) opens as a pop-up over the board it came from, as in the prototype. The page and its functions stay
// as they were; only the frame changes. The board behind is drawn blurred and inert (deferred, like Register visit).
import { router } from '@inertiajs/vue3';
import { defineAsyncComponent, onBeforeUnmount, onMounted } from 'vue';
import type QueueBoardPage from '@/pages/Queue/Index.vue';
import type RegistrationBoardPage from '@/pages/Registration/Index.vue';

// Lazy: a page imported statically by another page loses its own Vite manifest entry, so a full load of it fails.
const RegistrationBoard = defineAsyncComponent(
    () => import('@/pages/Registration/Index.vue'),
);
const QueueBoard = defineAsyncComponent(
    () => import('@/pages/Queue/Index.vue'),
);

const props = withDefaults(
    defineProps<{
        board?: InstanceType<typeof RegistrationBoardPage>['$props'] | null;
        queueBoard?: InstanceType<typeof QueueBoardPage>['$props'] | null;
        /** Where Escape goes: the board this pop-up opened from (the page's own back arrow goes there too). */
        closeHref: string;
        labelledby?: string;
        width?: string;
        /** The page is itself drawn as a backdrop (behind another pop-up): no frame, only the page. */
        bare?: boolean;
    }>(),
    { labelledby: undefined, width: '1080px' },
);

const close = () => router.visit(props.closeHref);
const onKey = (event: KeyboardEvent) => {
    // A pop-up opened inside this one (a reka dialog) handles its own Escape first.
    if (
        event.key === 'Escape' &&
        !event.defaultPrevented &&
        !document.querySelector('[role="dialog"][data-state="open"]')
    ) {
        close();
    }
};
onMounted(() => {
    if (!props.bare) {
        document.addEventListener('keydown', onKey);
    }
});
onBeforeUnmount(() => document.removeEventListener('keydown', onKey));
</script>

<template>
    <slot v-if="bare" />
    <div v-else class="relative min-h-svh" data-testid="board-dialog-frame">
        <div
            v-if="board || queueBoard"
            aria-hidden="true"
            inert
            class="pointer-events-none absolute inset-0 overflow-hidden blur-[2px] select-none"
        >
            <RegistrationBoard v-if="board" v-bind="board" backdrop />
            <QueueBoard v-else-if="queueBoard" v-bind="queueBoard" backdrop />
        </div>
        <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
        <div
            role="dialog"
            aria-modal="true"
            :aria-labelledby="labelledby"
            :style="{ width: `min(${width}, calc(100% - 32px))` }"
            class="relative z-30 mx-auto my-6 overflow-hidden rounded-[22px] border border-white/65 bg-background shadow-[0_24px_64px_rgba(0,0,0,0.18),0_2px_8px_rgba(0,0,0,0.06)] max-sm:my-0 max-sm:rounded-b-none"
        >
            <slot />
        </div>
    </div>
</template>

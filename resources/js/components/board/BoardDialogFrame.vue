<script setup lang="ts">
// Clinic operation build (owner, 20 Dec 2026, "Semua jadi pop-up"): a work page (visit, dispensing, payment, consultation,
// check-in review) opens as a pop-up over the board it came from, as in the prototype. The page and its functions stay
// as they were: this component sits beside the page's own <main>, draws the board behind it (deferred, blurred and
// inert, like Register visit) and a dim layer, and turns that <main> into the dialog (app.css, [data-board-dialog]).
// Escape goes back to the board; the page's own back arrow goes there too.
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
        /** Where Escape goes: the board this pop-up opened from. */
        closeHref: string;
        width?: string;
    }>(),
    { width: '1080px' },
);

const container = () => document.getElementById('main-content');

const onKey = (event: KeyboardEvent) => {
    // A pop-up opened inside this one (a reka dialog) handles its own Escape first.
    if (
        event.key === 'Escape' &&
        !event.defaultPrevented &&
        !document.querySelector('[role="dialog"][data-state="open"]')
    ) {
        router.visit(props.closeHref);
    }
};

onMounted(() => {
    const root = container();
    root?.setAttribute('data-board-dialog', '');
    root?.style.setProperty('--board-dialog-width', props.width);
    const main = root?.querySelector<HTMLElement>(':scope > main');
    main?.setAttribute('role', 'dialog');
    main?.setAttribute('aria-modal', 'true');
    document.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    const root = container();
    root?.removeAttribute('data-board-dialog');
    root?.style.removeProperty('--board-dialog-width');
    document.removeEventListener('keydown', onKey);
});
</script>

<template>
    <div
        v-if="board || queueBoard"
        aria-hidden="true"
        inert
        class="pointer-events-none absolute inset-y-0 right-0 left-0 overflow-hidden blur-[2px] select-none lg:left-[var(--shell-offset,72px)]"
        data-testid="board-dialog-backdrop"
    >
        <RegistrationBoard v-if="board" v-bind="board" backdrop />
        <QueueBoard v-else-if="queueBoard" v-bind="queueBoard" backdrop />
    </div>
    <div aria-hidden="true" class="fixed inset-0 z-20 bg-black/30"></div>
</template>

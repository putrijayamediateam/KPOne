import type { PendingVisit } from '@inertiajs/core';
import { router } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

/**
 * Holds a visit back while the page's own pop-up asks. `leave` sends the same visit again, this time without asking.
 * Closing the tab or reloading can only be asked by the browser itself.
 */
export function useHeldVisit(shouldAsk: (visit: PendingVisit) => boolean) {
    const asking = ref(false);
    let held: PendingVisit | null = null;
    let agreed = false;
    const stop = router.on('before', (event) => {
        if (agreed || !shouldAsk(event.detail.visit)) {
            return;
        }

        event.preventDefault();
        held = event.detail.visit;
        asking.value = true;
    });
    const leave = () => {
        const visit = held;
        asking.value = false;
        held = null;

        if (visit) {
            agreed = true;
            router.visit(visit.url, visit);
            agreed = false;
        }
    };

    return { asking, leave, stop };
}

/**
 * UI-P1-5 (audit N-01): asks before a person leaves a form with typing that is not saved, by a link, Escape, the
 * back button, closing the tab or a reload. The form counts as changed against what it held once the page had
 * mounted, so values the page fills in itself never trigger it. Saving (a POST) and staying on the same page
 * (a search or a filter) are never stopped.
 */
export function useLeaveGuard(form: { data(): object; processing: boolean }) {
    let start: string | null = null;
    const changed = () =>
        start !== null &&
        !form.processing &&
        JSON.stringify(form.data()) !== start;
    const unload = (event: BeforeUnloadEvent) => {
        if (changed()) {
            event.preventDefault();
        }
    };
    const { asking, leave, stop } = useHeldVisit(
        (visit) =>
            visit.method === 'get' &&
            visit.url.pathname !== window.location.pathname &&
            changed(),
    );

    onMounted(async () => {
        await nextTick();
        start = JSON.stringify(form.data());
        window.addEventListener('beforeunload', unload);
    });
    onBeforeUnmount(() => {
        stop();
        window.removeEventListener('beforeunload', unload);
    });

    return { asking, leave };
}

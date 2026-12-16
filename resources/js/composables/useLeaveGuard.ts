import { router } from '@inertiajs/vue3';
import { nextTick, onBeforeUnmount, onMounted } from 'vue';

export const LEAVE_MESSAGE = 'Leave this page? What you typed is not saved.';

/**
 * UI-P1-5 (audit N-01): asks before a person leaves a form with typing that is not saved, by a link, Escape, the
 * back button, closing the tab or a reload. The form counts as changed against what it held once the page had
 * mounted, so values the page fills in itself never trigger it. Saving (a POST) and staying on the same page
 * (a search or a filter) are never stopped.
 */
export function useLeaveGuard(form: { data(): object; processing: boolean }) {
    let start = '';
    let stop = () => {};
    const changed = () =>
        !form.processing && JSON.stringify(form.data()) !== start;
    const unload = (event: BeforeUnloadEvent) => {
        if (changed()) {
            event.preventDefault();
        }
    };

    onMounted(async () => {
        await nextTick();
        start = JSON.stringify(form.data());
        window.addEventListener('beforeunload', unload);
        stop = router.on('before', (event) => {
            const visit = event.detail.visit;

            if (
                visit.method !== 'get' ||
                visit.url.pathname === window.location.pathname
            ) {
                return;
            }

            if (changed() && !window.confirm(LEAVE_MESSAGE)) {
                event.preventDefault();
            }
        });
    });
    onBeforeUnmount(() => {
        stop();
        window.removeEventListener('beforeunload', unload);
    });
}

import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { refreshBlocked } from '@/lib/liveRefreshGuard';

// My day's live refresh (CL3, owner 29 Nov 2026): the open page reloads only the named props about every 10 seconds, the way the
// Registration board does, instead of a manual Refresh. It never reloads while the person is typing or a menu or dialog is open,
// pauses while the tab is hidden, backs off after a failure (10, 20, 40 then at most 60 seconds) and stops after three failures in a
// row with a notice, keeping the last good figures on screen.
const PERIOD = 10_000;
const MAX_FAILURES = 3;

export function useLiveRefresh(only: string[]) {
    const notice = ref<string | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;
    let failures = 0;
    let stopped = false;
    let disposed = false;

    const clear = () => {
        if (timer !== undefined) {
            clearTimeout(timer);
            timer = undefined;
        }
    };

    const schedule = () => {
        clear();

        if (disposed || stopped || document.hidden) {
            return;
        }

        timer = setTimeout(
            run,
            failures ? Math.min(60_000, PERIOD * 2 ** failures) : PERIOD,
        );
    };

    function run() {
        timer = undefined;

        if (disposed || document.hidden) {
            return;
        }

        if (refreshBlocked(document)) {
            schedule();

            return;
        }

        let succeeded = false;
        let cancelled = false;
        router.reload({
            only,
            // router.reload always keeps the scroll position and every component's state (a half-typed routine entry, an open card),
            // and `only` leaves the routine out, so the refresh cannot touch what the person is typing.
            onSuccess: () => {
                succeeded = true;
            },
            // The person clicked or navigated while this refresh was in flight: Inertia cancels it. That is not a failure.
            onCancel: () => {
                cancelled = true;
            },
            onFinish: () => {
                if (cancelled) {
                    // Not counted as a failure and nothing is said; just try again at the normal pace.
                } else if (succeeded) {
                    failures = 0;
                    notice.value = null;
                } else {
                    stopped = ++failures >= MAX_FAILURES;
                    notice.value = `Live refresh paused. Showing the last figures.${stopped ? ' Reload the page to try again.' : ''}`;
                }

                schedule();
            },
        });
    }

    const onVisibility = () => {
        if (document.hidden) {
            clear();
        } else if (!stopped) {
            run();
        }
    };

    onMounted(() => {
        document.addEventListener('visibilitychange', onVisibility);
        schedule();
    });
    onBeforeUnmount(() => {
        disposed = true;
        clear();
        document.removeEventListener('visibilitychange', onVisibility);
    });

    return { notice };
}

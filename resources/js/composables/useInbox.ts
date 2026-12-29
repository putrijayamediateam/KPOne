import { onBeforeUnmount, onMounted, reactive, watch } from 'vue';
import { clockPhotoState } from '@/composables/useClockPhoto';
import { requestJson } from '@/lib/json-client';

export type InboxLine = {
    key: string;
    icon: string;
    title: string;
    detail: string;
    at: string | null;
    action: {
        kind: 'clock' | 'link' | 'memo' | 'sop';
        label: string | null;
        href?: string;
        id?: string;
        hasPdf?: boolean;
    } | null;
};
type Inbox = {
    needs: InboxLine[];
    earlier: InboxLine[];
    shift: { id: string; title: string; detail: string } | null;
};

// Inbox (owner, 29 Dec 2026): one shared state for the side panel row, the phone icon, the list and the shift reminder.
// The server works the list out each time (InboxFeed); read again every 60 s while the tab is visible.
const state = reactive<Inbox & { loaded: boolean; failed: boolean }>({
    loaded: false,
    failed: false,
    needs: [],
    earlier: [],
    shift: null,
});

const load = async () => {
    try {
        Object.assign(state, await requestJson<Inbox>('/inbox'), {
            loaded: true,
            failed: false,
        });
    } catch {
        // A failed read keeps the last list and number.
        state.failed = true;
    }
};

/** Used once, by the side panel (WorkspaceRail). */
export function useInbox() {
    let timer = 0;
    const onTick = () => {
        if (document.visibilityState === 'visible') {
            void load();
        }
    };

    onMounted(() => {
        void load();
        timer = window.setInterval(onTick, 60000);
        document.addEventListener('visibilitychange', onTick);
    });
    onBeforeUnmount(() => {
        window.clearInterval(timer);
        document.removeEventListener('visibilitychange', onTick);
    });
    // A clock-in or clock-out just finished: its reminder goes at once.
    watch(
        () => clockPhotoState.step,
        (step) => {
            if (step === 'idle') {
                void load();
            }
        },
    );

    return { inbox: state, load };
}

import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';

/**
 * HR-10c /hr/discipline page state: the list of restricted cases and opening one. Every request and idempotency key of
 * `pages/HR/Discipline.vue` lives here. The list carries no allegation or note; those are shown only on the case page,
 * after the view is recorded.
 */
export type Tab = 'open' | 'closed';
export type CaseRow = {
    id: string;
    person: string;
    incidentOn: string;
    openedOn: string | null;
    status: Tab;
    outcome: string | null;
    closedOn: string | null;
    entries: number;
};

/** The open case beside the list: the case page's own read (the timeline text is shown; files and letters stay on the case page). */
export type OpenCase = {
    id: string;
    person: string;
    status: Tab;
    allegation: string | null;
    incidentOn: string;
    openedBy: string;
    openedOn: string | null;
    outcome: {
        code: string;
        label: string;
        note: string | null;
        by: string;
        on: string | null;
    } | null;
    timeline: {
        kind: string;
        label: string;
        body: string | null;
        occurredOn: string | null;
        by: string;
        on: string | null;
    }[];
};

export type DisciplinePageProps = {
    discipline: {
        open: OpenCase | null;
        tab: Tab;
        counts: Record<Tab, number>;
        cases: CaseRow[];
        workers: { id: string; name: string }[];
        maxAllegation: number;
        today: string;
    };
};

export function useDisciplinePage(props: DisciplinePageProps) {
    const page = usePage();
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const failure = computed(() => errors.value.case ?? errors.value.records);
    const tabs = computed(() => [
        { value: 'open', label: 'Open', count: props.discipline.counts.open },
        {
            value: 'closed',
            label: 'Closed',
            count: props.discipline.counts.closed,
        },
    ]);
    const selectTab = (value: string | number) =>
        router.get('/hr/discipline', { tab: value }, { preserveScroll: true });
    // Choosing a row opens that case beside the list. The server records the view, so nothing opens by itself.
    const openCase = (id: string) =>
        router.get(
            '/hr/discipline',
            { tab: props.discipline.tab, open: id },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['discipline'],
            },
        );

    const form = reactive({
        open: false,
        worker: '',
        incidentOn: '',
        allegation: '',
        key: crypto.randomUUID(),
        processing: false,
    });
    // The one line that says what Open case still needs, built from what is actually missing ('' when nothing is).
    const reasonLine = computed(() => {
        const choose = [
            ...(form.worker ? [] : ['a staff file']),
            ...(form.incidentOn ? [] : ['a date']),
        ];
        const write = form.allegation.trim().length < 10;

        if (!choose.length && !write) {
            return '';
        }

        if (!write) {
            return `Open case: choose ${choose.join(' and ')} first.`;
        }

        if (!choose.length) {
            return 'Open case: write the allegation first.';
        }

        return choose.length === 1
            ? `Open case: choose ${choose[0]} and write the allegation first.`
            : `Open case: choose ${choose.join(', ')}, and write the allegation first.`;
    });
    const startCase = () => {
        form.worker = '';
        // The date of an allegation is a fact the person states, so it starts empty (owner decision, 2026-11-16).
        form.incidentOn = '';
        form.allegation = '';
        form.key = crypto.randomUUID();
        form.open = true;
    };
    const submit = () => {
        form.processing = true;
        router.post(
            '/hr/discipline',
            {
                worker_id: form.worker,
                incident_on: form.incidentOn,
                allegation: form.allegation,
                idempotency_key: form.key,
            },
            {
                preserveScroll: true,
                onSuccess: () => (form.open = false),
                onFinish: () => (form.processing = false),
            },
        );
    };
    const textareaClass =
        'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive';

    return {
        errors,
        failure,
        tabs,
        selectTab,
        openCase,
        form,
        startCase,
        submit,
        textareaClass,
        reasonLine,
    };
}

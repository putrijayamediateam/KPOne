import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import type { IncidentPageProps } from '@/composables/hr/useIncidentPage';

/**
 * HR-10d /hr/incidents page state: report an incident, and the lists of reports. Every request and idempotency key of
 * `pages/HR/Incidents.vue` lives here. The lists carry no description or note text; a report's text is only on the
 * report page.
 */
export type Tab = 'mine' | 'open' | 'clinical' | 'closed';
export type Row = {
    id: string;
    category: string;
    categoryLabel: string;
    branch: string;
    occurredAt: string | null;
    status: 'reported' | 'acknowledged' | 'closed';
    statusLabel: string;
    needsClinicalReview: boolean;
    directorOnly: boolean;
    reporter: string | null;
    own: boolean;
};

export type IncidentType = {
    code: string;
    name: string;
    active: boolean;
    standard: boolean;
    alwaysOn: boolean;
    lockVersion: number;
};

export type IncidentsPageProps = {
    incidents: {
        /** The report in the pop-up: the report page's own read (a reporter's has no manager fields). */
        open: IncidentPageProps['incident'] | null;
        tab: Tab | 'types';
        tabs: Tab[];
        canManage: boolean;
        canReport: boolean;
        counts: Record<Tab, number>;
        mine: Row[];
        reports: Row[];
        branches: { id: string; name: string }[];
        categories: { value: string; label: string }[];
        /** Every incident type, on HR Policies only. */
        types: IncidentType[] | null;
        maxText: number;
        maxPhotos: number;
        today: string;
    };
};

export function useIncidentsPage(props: IncidentsPageProps) {
    const page = usePage();
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const failure = computed(
        () => errors.value.incident ?? errors.value.records,
    );
    const tabLabels: Record<Tab, string> = {
        mine: 'My reports',
        open: 'Open',
        clinical: 'Clinical review',
        closed: 'Closed',
    };
    const tabs = computed(() =>
        props.incidents.tabs.map((value) => ({
            value,
            label: tabLabels[value],
            count: props.incidents.counts[value],
            due:
                value !== 'closed' &&
                value !== 'mine' &&
                props.incidents.counts[value] > 0,
        })),
    );
    const selectTab = (value: string | number) =>
        router.get('/hr/incidents', { tab: value }, { preserveScroll: true });
    // Choosing a row opens that report in the pop-up. The server records a manager's open, so nothing opens by itself.
    const openReport = (id: string) =>
        router.get(
            '/hr/incidents',
            { tab: props.incidents.tab, open: id },
            {
                preserveScroll: true,
                preserveState: true,
                only: ['incidents'],
            },
        );
    const rows = computed(() =>
        props.incidents.tab === 'mine'
            ? props.incidents.mine
            : props.incidents.reports,
    );
    const tone = (status: Row['status']) =>
        ({
            reported: 'warning',
            acknowledged: 'accent',
            closed: 'neutral',
        })[status] as 'warning' | 'accent' | 'neutral';

    // ---- Report ----
    const chooser = ref<{ clear: () => void } | null>(null);
    const form = reactive({
        open: false,
        branch: '',
        occurredAt: '',
        category: '',
        directorOnly: false,
        description: '',
        photos: [] as File[],
        key: crypto.randomUUID(),
        processing: false,
    });
    const startReport = () => {
        Object.assign(form, {
            open: true,
            branch: props.incidents.branches[0]?.id ?? '',
            occurredAt: '',
            category: '',
            directorOnly: false,
            description: '',
            photos: [],
            key: crypto.randomUUID(),
        });
    };
    const addPhoto = (event: Event) => {
        const file = (event.target as HTMLInputElement).files?.[0];

        if (file && form.photos.length < props.incidents.maxPhotos) {
            form.photos.push(file);
        }

        chooser.value?.clear();
    };
    const missing = computed(() =>
        !form.category
            ? 'Select the incident type.'
            : !form.occurredAt
              ? 'Select the date and time.'
              : form.description.trim().length < 10
                ? 'Write the description.'
                : null,
    );
    const submit = () => {
        form.processing = true;
        router.post(
            '/hr/incidents',
            {
                branch_id: form.branch,
                occurred_on: form.occurredAt.slice(0, 10),
                occurred_time: form.occurredAt.slice(11, 16),
                category: form.category,
                director_only:
                    form.category === 'staff_conduct' && form.directorOnly
                        ? 1
                        : 0,
                description: form.description,
                photos: form.photos,
                idempotency_key: form.key,
            },
            {
                forceFormData: true,
                preserveScroll: true,
                onSuccess: () => (form.open = false),
                onFinish: () => (form.processing = false),
            },
        );
    };
    // ---- Incident types (HR Policies) ----
    const typeForm = reactive({
        open: false,
        name: '',
        key: '',
        processing: false,
    });
    const startType = () =>
        Object.assign(typeForm, {
            open: true,
            name: '',
            key: crypto.randomUUID(),
        });
    const saveType = () => {
        typeForm.processing = true;
        router.post(
            '/hr/incidents/types',
            { name: typeForm.name, idempotency_key: typeForm.key },
            {
                preserveScroll: true,
                onSuccess: () => (typeForm.open = false),
                onFinish: () => (typeForm.processing = false),
            },
        );
    };
    const switching = ref(false);
    const switchType = (type: IncidentType, active: boolean) => {
        switching.value = true;
        router.post(
            `/hr/incidents/types/${type.code}`,
            {
                active: active ? 1 : 0,
                expected_lock_version: type.lockVersion,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onFinish: () => (switching.value = false),
            },
        );
    };
    const textareaClass =
        'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive';

    return {
        errors,
        failure,
        tabs,
        tabLabels,
        selectTab,
        openReport,
        rows,
        tone,
        chooser,
        form,
        startReport,
        addPhoto,
        missing,
        submit,
        typeForm,
        startType,
        saveType,
        switching,
        switchType,
        textareaClass,
    };
}

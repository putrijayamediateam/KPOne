import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { csrf } from '@/components/hr/records/types';

/**
 * HR-10a /hr/letters page state: your letters, issued letters and templates. Every request, lock version and
 * idempotency key of `pages/HR/Letters.vue` lives here. The letter text of an issued letter is never in the props: only
 * the server's preview of a letter about to be issued is fetched, on request, and any change clears it. Letters are
 * printed and signed by hand; nothing is sent.
 */
export type Tab = 'mine' | 'issued' | 'templates';
export type Status = 'current' | 'replaced' | 'void';
export type LetterRow = {
    id: string;
    reference: string;
    title: string;
    type: string;
    typeLabel: string;
    language: string;
    issuedOn: string;
    givenOn: string | null;
    status: Status;
    voidReason: string | null;
    replacedBy: string | null;
};
export type IssuedRow = LetterRow & {
    recipient: string;
    workerId: string | null;
    issuedBy: string;
    lockVersion: number;
    refusal: string | null;
};
export type Template = {
    id: string;
    type: string;
    typeLabel: string;
    title: string;
    titleBm: string;
    version: number;
    retired: boolean;
    lockVersion: number;
    bodyEn: string;
    bodyBm: string;
    hasDetails: boolean;
};
export type WorkerOption = {
    id: string;
    name: string;
    kind: string;
    refusal: string | null;
    position: string | null;
    branchId: string | null;
    startsOn: string | null;
    /** The next employment period, already entered: what a new appointment letter is for. */
    nextStartsOn: string | null;
};

export type LettersPageProps = {
    letters: {
        tab: Tab;
        tabs: Tab[];
        canIssue: boolean;
        mine: LetterRow[];
        issued: IssuedRow[];
        templates: Template[];
        workers: WorkerOption[];
        branches: { value: string; label: string }[];
        /** The wording of an appointment letter: the clinic's template, or the sample until there is one. */
        appointment: {
            title: string;
            titleBm: string;
            bodyEn: string;
            bodyBm: string;
            sample: boolean;
        } | null;
        types: Record<string, string>;
        voidReasons: Record<string, string>;
        placeholders: string[];
        offerPlaceholders: string[];
        detailsTypes: string[];
        today: string;
    };
};

export function useLettersPage(props: LettersPageProps) {
    const page = usePage();
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const failure = computed(
        () =>
            errors.value.letter ??
            errors.value.records ??
            errors.value.template,
    );
    const issuedLetter = computed(
        () =>
            (page as unknown as { flash?: { issuedLetter?: string } }).flash
                ?.issuedLetter ?? null,
    );
    const statusLabel: Record<Status, string> = {
        current: 'Current',
        replaced: 'Replaced',
        void: 'Void',
    };
    const tabLabels: Record<Tab, string> = {
        mine: 'My letters',
        issued: 'Issued',
        templates: 'Templates',
    };
    const tabs = computed(() =>
        // templates opens from HR Policies (owner, 28 Dec 2026).
        props.letters.tabs
            .filter((value) => value !== 'templates')
            .map((value) => ({ value, label: tabLabels[value] })),
    );
    // The pill moves on the click; the page keeps its state while the server answers, so the slide stays smooth.
    const shownTab = ref<string>(props.letters.tab);
    watch(
        () => props.letters.tab,
        (t) => (shownTab.value = t),
    );
    const selectTab = (value: string | number) => {
        shownTab.value = String(value);
        router.get(
            '/hr/letters',
            { tab: value },
            { preserveScroll: true, preserveState: true },
        );
    };
    const letterUrl = (id: string) => `/hr/letters/${id}`;
    const option = (record: Record<string, string>) =>
        Object.entries(record).map(([value, label]) => ({ value, label }));
    // An offer or appointment letter is filled from the terms HR types.
    const withTerms = computed(() =>
        ['offer', 'appointment'].includes(tpl.type),
    );
    const fields = computed(() =>
        [
            ...props.letters.placeholders.filter(
                (p) => !withTerms.value || p !== 'details',
            ),
            ...(withTerms.value
                ? props.letters.offerPlaceholders.filter(
                      (p) => p !== 'reply_by' || tpl.type === 'offer',
                  )
                : []),
        ]
            .map((p) => `{${p}}`)
            .join(', '),
    );

    // ---- Issue ----
    const activeTemplates = computed(() =>
        props.letters.templates.filter(
            (t) => !t.retired && !['offer', 'appointment'].includes(t.type),
        ),
    );
    const workerOptions = computed(() =>
        props.letters.workers
            .filter((w) => w.refusal === null)
            .map((w) => ({
                value: w.id,
                label: w.kind === 'locum' ? `${w.name} (locum)` : w.name,
            })),
    );
    const blankTerms = {
        job_title: '',
        branch_id: '',
        start_date: '',
        pay: '',
        pay_unit: 'month',
        probation: '3',
    };
    const issue = reactive({
        open: false,
        appointment: false,
        ...blankTerms,
        worker: '',
        template: '',
        language: 'en',
        details: '',
        replaces: '',
        replacesReference: '',
        key: '',
        processing: false,
    });
    const chosenTemplate = computed(() =>
        props.letters.templates.find((t) => t.id === issue.template),
    );
    // A replacement is the same kind of letter as the one it replaces.
    const templateOptions = computed(() => {
        const replaced = props.letters.issued.find(
            (l) => l.id === issue.replaces,
        );

        return activeTemplates.value
            .filter((t) => !replaced || t.type === replaced.type)
            .map((t) => ({ value: t.id, label: t.title }));
    });
    const chosenWorker = computed(() =>
        props.letters.workers.find((w) => w.id === issue.worker),
    );
    // The staff file fills the position, branch and start date; HR may change them for this letter.
    const fillTerms = () => {
        const w = chosenWorker.value;

        if (issue.appointment && w) {
            issue.job_title = w.position ?? '';
            issue.branch_id = w.branchId ?? '';
            issue.start_date = w.nextStartsOn ?? w.startsOn ?? '';
            issue.pay_unit = w.kind === 'locum' ? 'hour' : 'month';
            // A renewal is not a new hire, so it starts without probation.
            issue.probation =
                w.kind === 'locum' || (w.startsOn && w.nextStartsOn)
                    ? 'none'
                    : '3';
        }
    };
    watch(() => issue.worker, fillTerms);
    const startIssue = (
        replacing: IssuedRow | null = null,
        appointment = replacing?.type === 'appointment',
    ) => {
        Object.assign(issue, blankTerms, {
            open: true,
            appointment,
            worker: replacing?.workerId ?? '',
            template: '',
            language: replacing?.language === 'Malay' ? 'bm' : 'en',
            details: '',
            replaces: replacing?.id ?? '',
            replacesReference: replacing?.reference ?? '',
            key: crypto.randomUUID(),
        });
        issue.template = templateOptions.value[0]?.value ?? '';
        preview.text = null;
        preview.errors = {};
        fillTerms();
    };
    const letterInput = () => ({
        worker_id: issue.worker,
        language: issue.language,
        ...(issue.appointment
            ? {
                  type: 'appointment',
                  job_title: issue.job_title,
                  branch_id: issue.branch_id,
                  start_date: issue.start_date,
                  pay: issue.pay,
                  pay_unit: issue.pay_unit,
                  probation: issue.probation,
              }
            : { template_id: issue.template, details: issue.details }),
    });

    // The preview comes from the server, so it is exactly what will be stored. Going back to the form clears it.
    const preview = reactive({
        text: null as string | null,
        title: '',
        version: 0,
        errors: {} as Record<string, string | undefined>,
        busy: false,
    });
    const loadPreview = async () => {
        preview.busy = true;
        preview.errors = {};

        try {
            const response = await fetch('/hr/letters/preview', {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-XSRF-TOKEN': csrf(),
                },
                body: JSON.stringify(letterInput()),
            });
            const data = (await response.json().catch(() => ({}))) as {
                body?: string;
                title?: string;
                templateVersion?: number;
                errors?: Record<string, string>;
            };

            if (!response.ok || typeof data.body !== 'string') {
                preview.errors = data.errors ?? {
                    letter: 'The preview could not be made. Reload the page.',
                };

                return;
            }

            preview.text = data.body;
            preview.title = data.title ?? '';
            preview.version = data.templateVersion ?? 0;
        } catch {
            preview.errors = {
                letter: 'The preview could not be made. Check your connection.',
            };
        } finally {
            preview.busy = false;
        }
    };
    // ?worker= starts a letter for that person, from their staff file; &type=appointment starts an appointment letter.
    const query = new URLSearchParams(page.url.split('?')[1]);
    const asked = query.get('worker');

    if (asked && workerOptions.value.some((w) => w.value === asked)) {
        startIssue(null, query.get('type') === 'appointment');
        issue.worker = asked;
    }

    const sendIssue = () => {
        issue.processing = true;
        router.post(
            '/hr/letters',
            {
                ...letterInput(),
                ...(issue.replaces ? { replaces: issue.replaces } : {}),
                expected_template_version: preview.version,
                idempotency_key: issue.key,
            },
            {
                preserveScroll: true,
                onSuccess: () => (issue.open = false),
                // Back to the form with what was refused; the next try is a new request.
                onError: (refused) => {
                    preview.errors = refused;
                    preview.text = null;
                    issue.key = crypto.randomUUID();
                },
                onFinish: () => (issue.processing = false),
            },
        );
    };

    // ---- Void and given ----
    const voiding = ref<IssuedRow | null>(null);
    const voidReason = ref('');
    const voidKey = ref('');
    const voidBusy = ref(false);
    const askVoid = (letter: IssuedRow) => {
        voiding.value = letter;
        voidReason.value = '';
        voidKey.value = crypto.randomUUID();
    };
    const sendVoid = () => {
        const letter = voiding.value;

        if (!letter) {
            return;
        }

        voidBusy.value = true;
        router.post(
            `/hr/letters/${letter.id}/void`,
            {
                reason: voidReason.value,
                expected_lock_version: letter.lockVersion,
                idempotency_key: voidKey.value,
            },
            {
                preserveScroll: true,
                onSuccess: () => (voiding.value = null),
                onFinish: () => (voidBusy.value = false),
            },
        );
    };
    const giving = ref<IssuedRow | null>(null);
    const givenOn = ref('');
    const givenKey = ref('');
    const givenBusy = ref(false);
    const askGiven = (letter: IssuedRow) => {
        giving.value = letter;
        givenOn.value = props.letters.today;
        givenKey.value = crypto.randomUUID();
    };
    const sendGiven = () => {
        const letter = giving.value;

        if (!letter) {
            return;
        }

        givenBusy.value = true;
        router.post(
            `/hr/letters/${letter.id}/given`,
            {
                given_on: givenOn.value,
                expected_lock_version: letter.lockVersion,
                idempotency_key: givenKey.value,
            },
            {
                preserveScroll: true,
                onSuccess: () => (giving.value = null),
                onFinish: () => (givenBusy.value = false),
            },
        );
    };

    // ---- Templates ----
    const tpl = reactive({
        open: false,
        id: '',
        type: '',
        title: '',
        titleBm: '',
        bodyEn: '',
        bodyBm: '',
        lockVersion: 0,
        key: '',
        processing: false,
    });
    const startTemplate = (template: Template | null = null) => {
        Object.assign(tpl, {
            open: true,
            id: template?.id ?? '',
            type: template?.type ?? '',
            title: template?.title ?? '',
            titleBm: template?.titleBm ?? '',
            bodyEn: template?.bodyEn ?? '',
            bodyBm: template?.bodyBm ?? '',
            lockVersion: template?.lockVersion ?? 0,
            key: crypto.randomUUID(),
        });
    };
    const detailsAllowed = computed(() =>
        props.letters.detailsTypes.includes(tpl.type),
    );
    const saveTemplate = () => {
        tpl.processing = true;
        const data = {
            title: tpl.title,
            title_bm: tpl.titleBm,
            body_en: tpl.bodyEn,
            body_bm: tpl.bodyBm,
            idempotency_key: tpl.key,
        };
        router.post(
            tpl.id
                ? `/hr/letters/templates/${tpl.id}/revise`
                : '/hr/letters/templates',
            tpl.id
                ? { ...data, expected_lock_version: tpl.lockVersion }
                : { ...data, type: tpl.type },
            {
                preserveScroll: true,
                onSuccess: () => (tpl.open = false),
                onFinish: () => (tpl.processing = false),
            },
        );
    };
    const retiring = ref<Template | null>(null);
    const retireKey = ref('');
    const retireBusy = ref(false);
    const askRetire = (template: Template) => {
        retiring.value = template;
        retireKey.value = crypto.randomUUID();
    };
    const sendRetire = () => {
        const template = retiring.value;

        if (!template) {
            return;
        }

        retireBusy.value = true;
        router.post(
            `/hr/letters/templates/${template.id}/retire`,
            {
                expected_lock_version: template.lockVersion,
                idempotency_key: retireKey.value,
            },
            {
                preserveScroll: true,
                onSuccess: () => (retiring.value = null),
                onFinish: () => (retireBusy.value = false),
            },
        );
    };
    const textareaClass =
        'w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 focus-visible:outline-none aria-[invalid=true]:border-destructive';

    return {
        errors,
        failure,
        issuedLetter,
        statusLabel,
        tabs,
        selectTab,
        shownTab,
        letterUrl,
        option,
        fields,
        activeTemplates,
        workerOptions,
        issue,
        chosenTemplate,
        templateOptions,
        startIssue,
        preview,
        loadPreview,
        chosenWorker,
        sendIssue,
        voiding,
        voidReason,
        voidBusy,
        askVoid,
        sendVoid,
        giving,
        givenOn,
        givenBusy,
        askGiven,
        sendGiven,
        tpl,
        startTemplate,
        detailsAllowed,
        saveTemplate,
        retiring,
        retireBusy,
        askRetire,
        sendRetire,
        textareaClass,
    };
}

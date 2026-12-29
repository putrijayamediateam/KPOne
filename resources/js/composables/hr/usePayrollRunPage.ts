import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import type {
    ExportRun,
    Option,
    RunStatus,
} from '@/components/hr/payroll/types';
import { rmText } from '@/components/hr/payroll/types';

export type Totals = {
    earnings: number;
    deduction: number;
    refund: number;
    employee: number;
    employer: number;
    mtd: number;
    net: number;
};
export type Line = {
    kind: string;
    section:
        'earnings' | 'deduction' | 'refund' | 'employee' | 'employer' | 'mtd';
    amountSen: number;
    explanation: string;
};
export type RunPerson = {
    id: string;
    name: string;
    role: string;
    branch: string;
    /** The staff file, where bank details are confirmed. */
    workerFile: string | null;
    totals: Totals;
    mtdSen: number | null;
    payslipId: string | null;
    needsMtd: boolean;
    errors: string[];
    warnings: string[];
    profileWaiting: boolean;
    bankWaiting: boolean;
    bankMissing: boolean;
    /** This month beside the last locked one; null when there is nothing to compare with. */
    compare: {
        differenceSen: number;
        isNew: boolean;
        why: string;
        rows: { label: string; beforeSen: number; nowSen: number }[];
    } | null;
    lines: Line[];
    manual: { id: string }[];
};
export type Step = 'approve' | 'return' | 'lock';
/** `finish` approves and locks in one press (owner, 29 Dec 2026). */
export type Asked = 'send' | 'finish' | 'return' | 'lock';
// G2a and G2b: overtime, unpaid leave and worked hours changed after the regular run was locked (never paid or
// taken automatically). No money: `change` says which way and by how much, in days or hours.
type LateKind = 'overtime' | 'leave_cancelled' | 'leave_approved' | 'hours';
export type { LateKind };
export type LateItem = {
    kind: LateKind;
    kindLabel: string;
    change: string;
    id: string;
    name: string;
    date: string;
    duration: string;
    approvedAt: string;
    state: 'waiting' | 'here' | 'elsewhere';
    itemId: string | null;
};

/**
 * HR-7b one payroll run page state and requests (send, approve, return, lock, MTD, manual lines, late items, start an
 * adjustment) for `pages/HR/PayrollRun.vue`.
 */
export type PayrollRunPageProps = {
    run: {
        id: string;
        kind: 'regular' | 'adjustment';
        status: RunStatus;
        month: string;
        group: string;
        payDay: number | null;
        lockVersion: number;
        preparedBy: string;
        sentBy: string | null;
        approvedBy: string | null;
        lockedAt: string | null;
        people: RunPerson[];
        previous: { label: string; netSen: number } | null;
        total: Totals;
        employerPays: { scheme: string; label: string; amountSen: number }[];
        totalCostSen: number;
        errorCount: number;
        late: LateItem[];
        // Suresh m1: hourly people whose paid hours this locked run did not record (prepared before G2b).
        lateHoursUnknown: number;
        lateAdjustment: {
            id: string | null;
            draft: boolean;
            payGroupId: string;
            month: string;
        } | null;
        // The files and portal totals of a locked run, for the people who may take them out.
        files: ExportRun | null;
        canEdit: boolean;
        sendRefusal: string | null;
        draftRefusal: string | null;
        steps: Record<Step, { refusal: string | null }>;
        options: {
            itemTypes: Option[];
            manualReasons: Option[];
            returnReasons: Option[];
        };
    };
};

/** `back` is sent with every step, so a step taken on the Payroll page comes back to it. */
export function usePayrollRunPage(
    props: PayrollRunPageProps,
    back: () => Record<string, unknown> = () => ({}),
) {
    const page = usePage();
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const failure = computed(
        () => errors.value.payroll ?? errors.value.records,
    );
    const busy = ref(false);
    const post = (
        step: string,
        data: Record<string, unknown>,
        done?: () => void,
    ) => {
        busy.value = true;
        router.post(
            `/hr/payroll/runs/${props.run.id}/${step}`,
            {
                ...back(),
                ...data,
                expected_lock_version: props.run.lockVersion,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onSuccess: () => done?.(),
                onFinish: () => (busy.value = false),
            },
        );
    };
    const sections: { key: Line['section']; label: string }[] = [
        { key: 'earnings', label: 'Earnings' },
        { key: 'deduction', label: 'Deductions' },
        { key: 'refund', label: 'Refunds' },
        { key: 'employee', label: 'Employee contributions' },
        { key: 'mtd', label: 'MTD (PCB)' },
        { key: 'employer', label: 'Employer contributions (information)' },
    ];

    // HR-7d: an employer-only scheme (the HRD Corp levy) has no employee part, so its zero employee line is not shown (Daniel).
    const shownLines = (lines: Line[], section: Line['section']) =>
        lines.filter(
            (l) =>
                l.section === section &&
                !(
                    l.amountSen === 0 &&
                    l.explanation.startsWith('HRD Corp levy employee')
                ),
        );
    // HR-7d: which MTD figure counts, said next to the figure (Daniel).
    const mtdNote = (lines: Line[]): string | null => {
        const line = lines.find((l) => l.section === 'mtd');

        if (!line) {
            return null;
        }

        if (line.explanation.includes('(worked out:')) {
            return "The typed figure counts for this run. KPJaya's worked-out figure is in brackets for comparison. Check both against LHDN's published schedule.";
        }

        return line.explanation.startsWith('MTD (PCB) · worked out')
            ? "Worked out by KPJaya. Check it against LHDN's published schedule before real use."
            : null;
    };

    // ---- one person's lines ----
    const panel = reactive({ person: null as RunPerson | null, mtd: '' });
    const openPerson = (p: RunPerson) =>
        Object.assign(panel, { person: p, mtd: rmText(p.mtdSen) });
    const current = computed(
        () =>
            props.run.people.find((p) => p.id === panel.person?.id) ??
            panel.person,
    );
    const saveMtd = () =>
        current.value &&
        post('mtd', { worker_id: current.value.id, mtd: panel.mtd });
    const manual = reactive({ type: '', amount: '', reason: '' });
    const addManual = () =>
        current.value &&
        post(
            'manual',
            {
                worker_id: current.value.id,
                item_type_id: manual.type,
                amount: manual.amount,
                reason_code: manual.reason,
            },
            () => Object.assign(manual, { type: '', amount: '', reason: '' }),
        );
    const manualLines = computed(() =>
        (current.value?.lines ?? []).filter((l) => l.kind === 'manual'),
    );
    const removeManual = (index: number) => {
        const line = current.value?.manual[index];

        if (!line) {
            return;
        }

        busy.value = true;
        router.post(
            `/hr/payroll/runs/${props.run.id}/manual/${line.id}/remove`,
            {
                ...back(),
                expected_lock_version: props.run.lockVersion,
                idempotency_key: crypto.randomUUID(),
            },
            { preserveScroll: true, onFinish: () => (busy.value = false) },
        );
    };

    // ---- steps ----
    const asking = ref<Asked | null>(null);
    const returnReason = ref('');
    const addLate = (item: LateItem) =>
        item.kind === 'overtime'
            ? post(`late/${item.id}`, {})
            : post(`late/${item.id}`, { kind: item.kind });
    const removeLate = (item: LateItem) =>
        item.itemId &&
        (item.kind === 'overtime'
            ? post(`late/${item.itemId}/remove`, {})
            : post(`late/${item.itemId}/remove`, { kind: item.kind }));
    // G2b: the card keeps its overtime words while it holds only overtime.
    const lateOnlyOvertime = computed(() =>
        props.run.late.every((item) => item.kind === 'overtime'),
    );
    // A locked regular run with late overtime and no open adjustment run: start one from here (Daniel, point 4).
    const startAdjustment = () => {
        const target = props.run.lateAdjustment;

        if (!target) {
            return;
        }

        busy.value = true;
        router.post(
            '/hr/payroll/runs',
            {
                pay_group_id: target.payGroupId,
                month: target.month,
                kind: 'adjustment',
                idempotency_key: crypto.randomUUID(),
            },
            { onFinish: () => (busy.value = false) },
        );
    };

    const confirm = () => {
        const step = asking.value;

        if (!step) {
            return;
        }

        post(
            step,
            step === 'return' ? { reason: returnReason.value } : {},
            () => (asking.value = null),
        );
    };
    const dialog = computed(() => {
        switch (asking.value) {
            case 'send':
                return {
                    title: 'Send this payroll for approval?',
                    description:
                        'Nothing in it changes after this unless it is returned.',
                    label: 'Send for approval',
                };
            case 'finish':
                return {
                    title: 'Approve and lock this payroll?',
                    description:
                        'After this nothing in it changes; a correction is an adjustment run. Payslips open for staff, and staff claims in it are recorded as paid through payroll.',
                    label: 'Approve and lock',
                };
            case 'return':
                return {
                    title: 'Return this run to draft?',
                    description:
                        'The preparer can change it and send it again. The reason is kept.',
                    label: 'Return to draft',
                };
            case 'lock':
                return {
                    title: 'Lock this run?',
                    description:
                        'A locked run never changes; a correction is an adjustment run. Staff claims in this run are recorded as paid through payroll.',
                    label: 'Lock run',
                };
            default:
                return { title: '', description: '', label: '' };
        }
    });

    return {
        page,
        errors,
        failure,
        busy,
        post,
        sections,
        shownLines,
        mtdNote,
        panel,
        openPerson,
        current,
        saveMtd,
        manual,
        addManual,
        manualLines,
        removeManual,
        asking,
        returnReason,
        addLate,
        removeLate,
        lateOnlyOvertime,
        startAdjustment,
        confirm,
        dialog,
    };
}

export type PayrollRunPage = ReturnType<typeof usePayrollRunPage>;

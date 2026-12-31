import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import type { CloseMonth, Option, RunRow } from '@/components/hr/payroll/types';

/**
 * HR-7b Runs tab state: which month is shown, preparing it, and Prepare a run for any pay group, month and kind. The
 * steps of a prepared run are in `usePayrollRunPage`.
 */
export type RunsTabProps = {
    runs: RunRow[];
    months: Option[];
    groups: Option[];
    ready: boolean;
    prepareRefusal: string | null;
    close: CloseMonth;
};

export function useRunsTab(props: RunsTabProps) {
    const page = usePage();
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const form = reactive({
        group: props.groups.length === 1 ? props.groups[0].value : '',
        month: props.months[2]?.value ?? '',
        kind: 'regular',
        key: crypto.randomUUID(),
        processing: false,
    });
    const kinds: Option[] = [
        { value: 'regular', label: 'Monthly run' },
        { value: 'adjustment', label: 'Adjustment to a locked run' },
    ];
    const open = ref(false);
    const ask = () => {
        form.key = crypto.randomUUID();
        open.value = true;
    };
    const prepare = () => {
        form.processing = true;
        router.post(
            '/hr/payroll/runs',
            {
                pay_group_id: form.group,
                month: form.month,
                kind: form.kind,
                idempotency_key: form.key,
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    form.processing = false;
                    form.key = crypto.randomUUID();
                },
            },
        );
    };

    // ---- Close <month> ----
    const show = (month: string, group = props.close.group) =>
        router.get(
            '/hr/payroll',
            { tab: 'runs', month, group },
            { preserveScroll: true },
        );
    const busy = ref(false);
    const back = () => ({
        return_to: 'payroll',
        month: props.close.month,
        group: props.close.group,
    });
    const prepareMonth = () => {
        busy.value = true;
        router.post(
            '/hr/payroll/runs',
            {
                ...back(),
                pay_group_id: props.close.group,
                kind: 'regular',
                idempotency_key: crypto.randomUUID(),
            },
            { preserveScroll: true, onFinish: () => (busy.value = false) },
        );
    };

    return {
        open,
        ask,
        show,
        busy,
        prepareMonth,
        back,
        errors,
        form,
        kinds,
        prepare,
    };
}

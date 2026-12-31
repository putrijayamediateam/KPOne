import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import type {
    Card,
    CredentialStatus,
    CredentialTypeHead,
    Option,
    RecordView,
    WorkPermitDue,
} from '@/components/hr/credentials/types';

/**
 * The Credentials page's state and actions (HR-5a) for `pages/HR/Credentials.vue`: every request, lock version and
 * idempotency key. A credential reference stays masked: it is shown only through the audited Show component, and nothing
 * is prefetched, cached or put in props.
 */
export type Tab = 'my' | 'register' | 'settings';
export type Cell = {
    status: CredentialStatus;
    waiting: boolean;
    required: boolean;
    expiresOn: string | null;
    doneOn: string | null;
} | null;
export type Row = {
    id: string;
    name: string;
    role: string;
    branchId: number | null;
    branch: string | null;
    /** The current contract's last day; null when it has none, or the person is leaving for another reason. */
    contractEndsOn: string | null;
    mmc: 'verified' | 'not_verified' | 'none' | null;
    canEnter: boolean;
    cells: Record<string, Cell>;
};
export type Waiting = CredentialTypeHead & {
    person: string;
    workerId: string;
    recorded: RecordView | null;
    new: RecordView;
    enteredBy: string;
    enteredAt: string;
    decideRefusal: string | null;
};
export type TypeSetting = CredentialTypeHead & {
    isActive: boolean;
    lockVersion: number;
    versions: {
        version: number;
        name: string;
        warnFromDays: number;
        roles: string[];
        by: string;
        at: string;
    }[];
};

export type CredentialsPageProps = {
    credentials: {
        tab: Tab;
        tabs: Tab[];
        today: string;
        canManage: boolean;
        setUp: boolean;
        options: {
            roles: Option[];
            rejectReasons: Option[];
            suggestedWarnDays: number;
        };
        my: {
            hasFile: boolean;
            mmc: { number: string | null; verified: boolean } | null;
            workerId?: string;
            canOpenDocuments?: boolean;
            cards?: Card[];
        } | null;
        register: {
            filters: {
                branch: number | null;
                role: string | null;
                type: string | null;
                status: string | null;
            };
            types: CredentialTypeHead[];
            rows: Row[];
            total: number;
            permits: WorkPermitDue[];
            people: { id: string; name: string; role: string }[];
            summary: {
                expiring: number;
                expired: number;
                not_recorded: number;
                waiting: number;
            };
            waiting: Waiting[];
            branches: { id: number; name: string }[];
        } | null;
        settings: { types: TypeSetting[] } | null;
    };
};

export function useCredentialsPage(props: CredentialsPageProps) {
    const page = usePage();
    const errors = computed(
        () => (page.props.errors ?? {}) as Record<string, string | undefined>,
    );
    const roleLabel = (role: string) =>
        props.credentials.options.roles.find((r) => r.value === role)?.label ??
        role;
    const roleList = (roles: string[]) =>
        roles.length ? roles.map(roleLabel).join(', ') : 'No role needs it';

    // ---- Add or renew (own, or for someone from the register) ----
    const sheet = reactive({
        open: false,
        type: null as CredentialTypeHead | null,
        url: '',
        renewing: false,
        person: null as string | null,
    });
    const openOwn = (card: Card) =>
        Object.assign(sheet, {
            open: true,
            type: card,
            url: '/hr/credentials/my',
            renewing: card.inForce !== null,
            person: null,
        });

    // ---- Register ----
    const register = computed(() => props.credentials.register);
    const filters = reactive({ branch: '', role: '', type: '' });
    watch(
        () => props.credentials.register?.filters,
        (f) => {
            filters.branch = f?.branch ? String(f.branch) : '';
            filters.role = f?.role ?? '';
            filters.type = f?.type ?? '';
        },
        { immediate: true },
    );
    const applyFilters = () =>
        router.get(
            '/hr/credentials',
            {
                tab: 'register',
                branch: filters.branch || undefined,
                role: filters.role || undefined,
                type: filters.type || undefined,
            },
            { preserveScroll: true, preserveState: true },
        );
    const clearFilters = () => {
        Object.assign(filters, { branch: '', role: '', type: '' });
        applyFilters();
    };
    const filtered = computed(() =>
        ['branch', 'role', 'type'].some(
            (k) => register.value?.filters[k as 'branch'],
        ),
    );
    const branchOptions = computed(() => [
        { value: '', label: 'All branches' },
        ...(register.value?.branches ?? []).map((b) => ({
            value: String(b.id),
            label: b.name,
        })),
    ]);
    const roleOptions = computed(() => [
        { value: '', label: 'All roles' },
        ...props.credentials.options.roles,
    ]);
    const typeOptions = computed(() => [
        { value: '', label: 'All credentials' },
        ...(register.value?.types ?? []).map((t) => ({
            value: t.typeId,
            label: t.name,
        })),
    ]);
    // ---- For someone from the register: "Add a record" picks the person and the credential in the same pop-up. ----
    const enter = reactive({ picking: false, workerId: '', typeId: '' });
    const openFor = (row: Row, typeId: string, renewing: boolean) => {
        enter.picking = false;
        Object.assign(sheet, {
            open: true,
            type: register.value?.types.find((t) => t.typeId === typeId),
            url: `/hr/credentials/workers/${row.id}`,
            renewing,
            person: row.name,
        });
    };
    const startEnter = () => {
        Object.assign(enter, { picking: true, workerId: '', typeId: '' });
        Object.assign(sheet, {
            open: true,
            type: null,
            url: '',
            renewing: false,
            person: 'Staff',
        });
    };
    watch(
        () => [enter.workerId, enter.typeId],
        () => {
            if (!enter.picking) {
                return;
            }

            const person = register.value?.people.find(
                (p) => p.id === enter.workerId,
            );

            sheet.person = person?.name ?? 'Staff';
            sheet.url = person ? `/hr/credentials/workers/${person.id}` : '';
            sheet.type =
                register.value?.types.find((t) => t.typeId === enter.typeId) ??
                null;
        },
    );
    const peopleOptions = computed(() =>
        (register.value?.people ?? []).map((p) => ({
            value: p.id,
            label: p.role ? `${p.name} · ${p.role}` : p.name,
        })),
    );
    const enterTypeOptions = computed(() =>
        (register.value?.types ?? []).map((t) => ({
            value: t.typeId,
            label: t.name,
        })),
    );

    const decision = reactive({
        item: null as Waiting | null,
        kind: 'accept' as 'accept' | 'reject',
        reason: '',
        key: '',
        processing: false,
    });
    const askDecision = (item: Waiting, kind: 'accept' | 'reject') =>
        Object.assign(decision, {
            item,
            kind,
            reason: '',
            key: crypto.randomUUID(),
        });
    const sendDecision = () => {
        const item = decision.item;

        if (!item) {
            return;
        }

        decision.processing = true;
        router.post(
            `/hr/credentials/records/${item.new.id}/${decision.kind}`,
            {
                reason: decision.kind === 'reject' ? decision.reason : null,
                expected_lock_version: item.new.lockVersion,
                idempotency_key: decision.key,
            },
            {
                preserveScroll: true,
                onSuccess: () => (decision.item = null),
                onFinish: () => (decision.processing = false),
            },
        );
    };
    // ---- Credential types ----
    const newType = reactive({
        code: '',
        name: '',
        expires: 'yes',
        health: 'no',
        permit: '',
        warn: '',
        roles: [] as string[],
        processing: false,
    });
    watch(
        () => props.credentials.options.suggestedWarnDays,
        (d) => (newType.warn = String(d)),
        { immediate: true },
    );
    const yesNo = [
        { value: 'yes', label: 'Yes' },
        { value: 'no', label: 'No' },
    ];
    // HR-21: marking a type as a work permit is permanent, so it is asked once more before saving.
    const permitConfirm = ref(false);
    const isPermit = () =>
        newType.health !== 'yes' &&
        newType.expires === 'yes' &&
        newType.permit === 'yes';
    // Daniel (HR-21): the permanent Work permit answer starts unpicked, so it is always a choice.
    const permitMissing = computed(() =>
        newType.health !== 'yes' &&
        newType.expires === 'yes' &&
        newType.permit === ''
            ? 'Pick Yes or No for Work permit to continue.'
            : '',
    );
    const addType = (onSaved?: () => void) => {
        if (permitMissing.value !== '') {
            return;
        }

        if (isPermit() && !permitConfirm.value) {
            permitConfirm.value = true;

            return;
        }

        newType.processing = true;
        router.post(
            '/hr/credentials/types',
            {
                code: newType.code,
                name: newType.name,
                expires:
                    newType.health === 'yes'
                        ? false
                        : newType.expires === 'yes',
                health_item: newType.health === 'yes',
                work_permit: isPermit(),
                warn_from_days: newType.warn,
                roles: newType.roles,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    Object.assign(newType, {
                        code: '',
                        name: '',
                        roles: [],
                        expires: 'yes',
                        health: 'no',
                        permit: '',
                        warn: String(
                            props.credentials.options.suggestedWarnDays,
                        ),
                    });
                    onSaved?.();
                },
                onFinish: () => {
                    newType.processing = false;
                    permitConfirm.value = false;
                },
            },
        );
    };
    const edit = reactive({
        open: false,
        type: null as TypeSetting | null,
        name: '',
        warn: '',
        roles: [] as string[],
        key: '',
        processing: false,
    });
    const startEdit = (t: TypeSetting) =>
        Object.assign(edit, {
            open: true,
            type: t,
            name: t.name,
            warn: String(t.warnFromDays),
            roles: [...t.roles],
            key: crypto.randomUUID(),
        });
    const saveEdit = () => {
        const t = edit.type;

        if (!t) {
            return;
        }

        edit.processing = true;
        router.post(
            '/hr/credentials/types',
            {
                type_id: t.typeId,
                name: edit.name,
                warn_from_days: edit.warn,
                roles: edit.roles,
                expected_lock_version: t.lockVersion,
                idempotency_key: edit.key,
            },
            {
                preserveScroll: true,
                onSuccess: () => (edit.open = false),
                onFinish: () => (edit.processing = false),
            },
        );
    };
    const archiving = ref<TypeSetting | null>(null);
    const archiveBusy = ref(false);
    const archiveType = () => {
        const t = archiving.value;

        if (!t) {
            return;
        }

        archiveBusy.value = true;
        router.post(
            `/hr/credentials/types/${t.typeId}/archive`,
            {
                expected_lock_version: t.lockVersion,
                idempotency_key: crypto.randomUUID(),
            },
            {
                preserveScroll: true,
                onSuccess: () => (archiving.value = null),
                onFinish: () => (archiveBusy.value = false),
            },
        );
    };

    return {
        errors,
        roleList,
        sheet,
        openOwn,
        register,
        filters,
        applyFilters,
        clearFilters,
        filtered,
        branchOptions,
        roleOptions,
        typeOptions,
        enter,
        openFor,
        startEnter,
        peopleOptions,
        enterTypeOptions,
        decision,
        askDecision,
        sendDecision,
        newType,
        yesNo,
        addType,
        permitConfirm,
        permitMissing,
        edit,
        startEdit,
        saveEdit,
        archiving,
        archiveBusy,
        archiveType,
    };
}

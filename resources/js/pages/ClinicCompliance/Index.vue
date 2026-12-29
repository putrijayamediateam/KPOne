<script setup lang="ts">
// Clinic compliance: licences (HR-11a), fridge log (HR-11b), audits and tasks (HR-11c), and Settings. Statuses come from the server, worked out
// when the page opens; this page only shows them. Warnings only: nothing here blocks clinical work.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronDown, TriangleAlert } from '@lucide/vue';
import { computed, nextTick, reactive, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import AuditSettings from '@/components/compliance/AuditSettings.vue';
import AuditsTab from '@/components/compliance/AuditsTab.vue';
import type {
    AuditSettings as AuditSettingsData,
    AuditsTabData,
} from '@/components/compliance/auditTypes';
import FridgeSettings from '@/components/compliance/FridgeSettings.vue';
import FridgeTab from '@/components/compliance/FridgeTab.vue';
import type {
    FridgeSetting,
    FridgeTabData,
} from '@/components/compliance/fridgeTypes';
import {
    panelBand,
    panelContent,
    panelFoot,
    panelForm,
    panelGroup,
    panelLabel,
} from '@/components/compliance/panel';
import PanelPills from '@/components/compliance/PanelPills.vue';
import { dateLabel } from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { openRow } from '@/composables/useRowLink';

type Status = { code: string; words: string; short: string };
type FileView = { id: string; label: string; kind: string; bytes: number };
type Version = {
    id: string;
    version: number;
    inForce: boolean;
    reference: string | null;
    issuedOn: string | null;
    expiresOn: string | null;
    note: string | null;
    enteredBy: string;
    enteredAt: string;
    errorReason: string | null;
    files: FileView[];
};
type Row = {
    id: string;
    lockVersion: number;
    typeId: string;
    typeName: string;
    expires: boolean;
    typeActive: boolean;
    branchId: number | null;
    branchName: string;
    status: Status;
    expiresOn: string | null;
    history: Version[];
};
type LicenceType = {
    id: string;
    name: string;
    expires: boolean;
    warnFromDays: number | null;
    isActive: boolean;
    lockVersion: number;
};
type Compliance = {
    tab: string;
    tabs: string[];
    today: string;
    canManageLicences: boolean;
    setUp: boolean;
    options: {
        branches: { id: number; name: string }[];
        correctionReasons: { value: string; label: string }[];
        suggestedWarnDays: number;
        suggestedTypes: string[];
    };
    overview: {
        counts: Record<string, number>;
        attention: {
            id: string;
            typeName: string;
            branchName: string;
            status: Status;
            expiresOn: string | null;
        }[];
        typesWithoutRecord: string[];
    } | null;
    licences: { rows: Row[]; types: LicenceType[] } | null;
    settings: {
        types: LicenceType[] | null;
        fridges: FridgeSetting[] | null;
        audit: AuditSettingsData | null;
    } | null;
    audits: AuditsTabData | null;
    canManageChecklists: boolean;
    fridge: FridgeTabData | null;
    canManageFridges: boolean;
    navCounts: { overview: number; licences: number } | null;
};

const props = defineProps<{ compliance: Compliance }>();
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const base = '/clinic-compliance';
const labels: Record<string, string> = {
    overview: 'Overview',
    licences: 'Licences',
    fridge: 'Fridge log',
    audits: 'Audits',
    settings: 'Settings',
};
const tabs = computed(() =>
    props.compliance.tabs.map((value) => ({
        value,
        label: labels[value],
        // Counts come from the licence rows the server already read: licences held, and those needing attention.
        count:
            value === 'overview' || value === 'licences'
                ? props.compliance.navCounts?.[value]
                : undefined,
    })),
);
// The KPI strip above the licence list counts the rows on the page by status.
const licenceStrip = computed(() => {
    // Same rule as Needs attention: licences of active types only, so the tiles and the list agree.
    const rows = (props.compliance.licences?.rows ?? []).filter(
        (row) => row.typeActive,
    );
    const count = (code: string) =>
        rows.filter((row) => row.status.code === code).length;

    return [
        { code: 'valid', label: 'Valid', value: count('valid') },
        { code: 'expiring', label: 'Expiring soon', value: count('expiring') },
        { code: 'expired', label: 'Expired', value: count('expired') },
    ];
});
const inForceReference = (row: Row) =>
    row.history.find((version) => version.inForce)?.reference ?? null;
const selectTab = (tab: string) =>
    router.get(base, { tab }, { preserveScroll: true });
const isExpired = (status: Status) => status.code === 'expired';
const tone = (code: string) =>
    code === 'valid'
        ? 'success'
        : code === 'expired' || code === 'expiring'
          ? 'warning'
          : 'neutral';
const when = (iso: string) =>
    new Intl.DateTimeFormat('en-GB', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(iso));
const size = (bytes: number) =>
    bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;

// Every licence's history starts open in the detail panel; the chevron folds it.
const openRows = ref(
    new Set<string>(
        (props.compliance.licences?.rows ?? []).map((row) => row.id),
    ),
);
const toggleHistory = (id: string) => {
    const next = new Set(openRows.value);

    if (!next.delete(id)) {
        next.add(id);
    }

    openRows.value = next;
};

// ---- Layout C (owner pick, 9 Dec 2026): list in the middle, the chosen licence on the right ----
const licenceRows = computed(() => props.compliance.licences?.rows ?? []);
// The Overview links here with ?licence=<id>; the server ignores the extra query and the page picks the row.
const selectedId = ref<string | null>(
    typeof window === 'undefined'
        ? null
        : new URLSearchParams(window.location.search).get('licence'),
);
const selected = computed(
    () =>
        licenceRows.value.find((row) => row.id === selectedId.value) ??
        licenceRows.value[0] ??
        null,
);
// One-item list so the detail panel can name the chosen licence `row`, like the list does.
const selectedRows = computed(() => (selected.value ? [selected.value] : []));
const aside = ref<HTMLElement | null>(null);
const selectLicence = async (row: Row) => {
    selectedId.value = row.id;

    // Below 1280 px the panel sits under the list, so bring it into view.
    if (!window.matchMedia('(min-width: 1280px)').matches) {
        await nextTick();
        aside.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};
// Owner, 9 Dec 2026: a row opens from anywhere in it. It opens the panel beside the list, not another page.
const onLicenceRow = (event: MouseEvent, row: Row) => {
    if (
        (event.target as HTMLElement | null)?.closest('a, button') ||
        window.getSelection?.()?.toString()
    ) {
        return;
    }

    void selectLicence(row);
};
const licenceHref = (id: string) =>
    `${base}?tab=licences&licence=${encodeURIComponent(id)}`;
const hasAside = computed(
    () =>
        (props.compliance.tab === 'overview' &&
            !!props.compliance.overview &&
            props.compliance.setUp) ||
        (props.compliance.tab === 'licences' && selectedRows.value.length > 0),
);
const settingsAnchors = computed(() =>
    [
        {
            href: '#licence-types',
            label: 'Licence types',
            show: !!props.compliance.settings?.types,
        },
        {
            href: '#audit-checklist',
            label: 'Audit checklist',
            show: !!props.compliance.settings?.audit,
        },
        {
            href: '#audit-settings',
            label: 'Audit settings',
            show: !!props.compliance.settings?.audit,
        },
        {
            href: '#vaccine-fridges',
            label: 'Vaccine fridges',
            show: !!props.compliance.settings?.fridges,
        },
    ].filter((anchor) => anchor.show),
);
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const topCard =
    'rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]';

// ---- Add or renew a licence ----
const sheet = reactive({
    open: false,
    row: null as Row | null,
    typeId: '',
    branch: 'clinic',
    reference: '',
    issuedOn: '',
    expiresOn: '',
    note: '',
    files: [] as File[],
    key: '',
    processing: false,
});
const chooser = ref<InstanceType<typeof FileChooseButton> | null>(null);
const typeOptions = computed(() =>
    (props.compliance.licences?.types ?? []).map((t) => ({
        value: t.id,
        label: t.name,
    })),
);
const branchOptions = computed(() => [
    { value: 'clinic', label: 'Whole clinic' },
    ...props.compliance.options.branches.map((b) => ({
        value: String(b.id),
        label: b.name,
    })),
]);
const sheetType = computed(() =>
    (props.compliance.licences?.types ?? []).find((t) => t.id === sheet.typeId),
);
// The blue band in the panel: the licence as it will be saved, from what is typed so far.
const licencePreview = computed(() => {
    const type = sheetType.value;
    const branch =
        branchOptions.value.find((b) => b.value === sheet.branch)?.label ?? '';
    const expiry = !type
        ? null
        : !type.expires
          ? 'Does not expire'
          : sheet.expiresOn
            ? `Valid until ${dateLabel(sheet.expiresOn)}`
            : 'Expiry date not typed yet';

    return {
        title: type?.name ?? sheet.row?.typeName ?? 'Choose a licence type',
        line: [branch, expiry].filter(Boolean).join(' · '),
        chips: [
            sheet.reference.trim() ? `Ref ${sheet.reference.trim()}` : '',
            sheet.issuedOn ? `Issued ${dateLabel(sheet.issuedOn)}` : '',
            sheet.files.length
                ? `${sheet.files.length} file${sheet.files.length === 1 ? '' : 's'}`
                : '',
        ].filter(Boolean),
    };
});
const openSheet = (row: Row | null) => {
    Object.assign(sheet, {
        open: true,
        row,
        typeId: row?.typeId ?? '',
        branch: row
            ? row.branchId === null
                ? 'clinic'
                : String(row.branchId)
            : 'clinic',
        reference: '',
        issuedOn: '',
        expiresOn: '',
        note: '',
        files: [],
        key: crypto.randomUUID(),
        processing: false,
    });
};
const addFile = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];

    if (file && sheet.files.length < 3) {
        sheet.files.push(file);
    }

    chooser.value?.clear();
};
const sendLicence = () => {
    sheet.processing = true;
    router.post(
        `${base}/licences`,
        {
            type_id: sheet.typeId,
            branch_id: sheet.branch,
            ...(sheet.row
                ? {
                      licence_id: sheet.row.id,
                      expected_lock_version: sheet.row.lockVersion,
                  }
                : {}),
            reference: sheet.reference,
            issued_on: sheet.issuedOn,
            expires_on: sheetType.value?.expires ? sheet.expiresOn : '',
            note: sheet.note,
            ...(sheet.files.length ? { files: sheet.files } : {}),
            idempotency_key: sheet.key,
        },
        {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => (sheet.open = false),
            onFinish: () => (sheet.processing = false),
        },
    );
};

// ---- Mark a version as entered in error ----
const mistake = reactive({
    open: false,
    row: null as Row | null,
    version: null as Version | null,
    reason: '',
    key: '',
    processing: false,
});
const versionLine = (row: Row, version: Version) =>
    [
        row.branchName,
        version.reference ? `Ref ${version.reference}` : null,
        version.issuedOn ? `Issued ${dateLabel(version.issuedOn)}` : null,
        version.expiresOn ? `Expires ${dateLabel(version.expiresOn)}` : null,
    ]
        .filter(Boolean)
        .join(' · ');
const openMistake = (row: Row, version: Version) =>
    Object.assign(mistake, {
        open: true,
        row,
        version,
        reason: '',
        key: crypto.randomUUID(),
        processing: false,
    });
const sendMistake = () => {
    if (!mistake.version || !mistake.row) {
        return;
    }

    mistake.processing = true;
    router.post(
        `${base}/versions/${mistake.version.id}/error`,
        {
            reason: mistake.reason,
            expected_lock_version: mistake.row.lockVersion,
            idempotency_key: mistake.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (mistake.open = false),
            onFinish: () => (mistake.processing = false),
        },
    );
};

// ---- Licence types ----
const typeSheet = reactive({
    open: false,
    type: null as LicenceType | null,
    name: '',
    expires: 'yes',
    warn: '',
    key: '',
    processing: false,
});
const yesNo = [
    { value: 'yes', label: 'Yes, it expires' },
    { value: 'no', label: 'No, it does not expire' },
];
const openType = (type: LicenceType | null, name = '') =>
    Object.assign(typeSheet, {
        open: true,
        type,
        name: type?.name ?? name,
        expires: type ? (type.expires ? 'yes' : 'no') : 'yes',
        warn: type?.warnFromDays ? String(type.warnFromDays) : '',
        key: crypto.randomUUID(),
        processing: false,
    });
const sendType = () => {
    typeSheet.processing = true;
    router.post(
        `${base}/types`,
        {
            ...(typeSheet.type
                ? {
                      type_id: typeSheet.type.id,
                      expected_lock_version: typeSheet.type.lockVersion,
                  }
                : {}),
            name: typeSheet.name,
            expires: typeSheet.expires === 'yes' ? '1' : '0',
            warn_from_days: typeSheet.expires === 'yes' ? typeSheet.warn : '',
            idempotency_key: typeSheet.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (typeSheet.open = false),
            onFinish: () => (typeSheet.processing = false),
        },
    );
};
const archiveType = (type: LicenceType) =>
    router.post(
        `${base}/types/${type.id}/archive`,
        {
            expected_lock_version: type.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        { preserveScroll: true },
    );
const unusedSuggestions = computed(() => {
    const have = new Set(
        (props.compliance.settings?.types ?? []).map((t) =>
            t.name.toLowerCase(),
        ),
    );

    return props.compliance.options.suggestedTypes.filter(
        (n) => !have.has(n.toLowerCase()),
    );
});
</script>

<template>
    <Head title="Compliance & Quality" />
    <PageFrame>
        <PageHeader
            title="Compliance & Quality"
            description="Licences, the vaccine fridge log and monthly audits. Warnings only: nothing here stops clinical work."
        >
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
        </PageHeader>

        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]"
        >
            <nav
                v-if="tabs.length > 1"
                aria-label="Clinic compliance sections"
                class="flex min-w-0 gap-1 overflow-x-auto rounded-2xl bg-card p-2 shadow-card lg:col-start-1 lg:row-span-2 lg:row-start-1 lg:flex-col lg:overflow-visible lg:p-3 dark:ring-1 dark:ring-white/5"
                data-test="compliance-nav"
            >
                <button
                    v-for="item in tabs"
                    :key="item.value"
                    type="button"
                    :aria-current="
                        compliance.tab === item.value ? 'page' : undefined
                    "
                    :class="[
                        'flex min-h-11 shrink-0 items-center justify-between gap-3 rounded-[10px] px-3 text-left text-sm transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10',
                        compliance.tab === item.value
                            ? 'bg-primary/10 font-semibold text-link'
                            : 'text-foreground hover:bg-muted',
                    ]"
                    @click="selectTab(item.value)"
                >
                    <span>{{ item.label }}</span>
                    <span
                        v-if="item.count !== undefined"
                        class="min-w-6 rounded-full bg-primary px-2 text-center text-[12.5px] font-semibold text-primary-foreground tabular-nums"
                        >{{ item.count }}</span
                    >
                </button>
            </nav>

            <div
                :class="[
                    'flex min-w-0 flex-col gap-4 lg:col-start-2 lg:row-start-1',
                    hasAside ? '' : 'xl:col-end-4',
                ]"
            >
                <ErrorState
                    v-if="
                        errors.compliance &&
                        !sheet.open &&
                        !mistake.open &&
                        !typeSheet.open
                    "
                    :message="errors.compliance"
                />

                <EmptyState
                    v-if="compliance.tabs.length === 0"
                    title="You cannot open this page."
                    description="Ask the Director if you need access."
                />

                <!-- Overview -->
                <section
                    v-else-if="
                        compliance.tab === 'overview' && compliance.overview
                    "
                    class="flex flex-col gap-4"
                    aria-label="Overview"
                >
                    <EmptyState
                        v-if="!compliance.setUp"
                        title="No licence types yet."
                        description="Add the licences your clinic holds under Settings, then record each one."
                    />
                    <template v-else>
                        <section
                            :class="topCard"
                            aria-labelledby="overview-licences-heading"
                            data-test="overview-licences"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-3"
                            >
                                <div class="min-w-0">
                                    <h2
                                        id="overview-licences-heading"
                                        class="text-[17px] font-semibold"
                                    >
                                        {{
                                            compliance.navCounts?.licences ?? 0
                                        }}
                                        {{
                                            (compliance.navCounts?.licences ??
                                                0) === 1
                                                ? 'licence'
                                                : 'licences'
                                        }}
                                        held
                                    </h2>
                                    <p class="text-sm text-muted-foreground">
                                        Soonest expiry first. Click a licence to
                                        see its record and files.
                                    </p>
                                </div>
                                <Button
                                    v-if="
                                        tabs.some((t) => t.value === 'licences')
                                    "
                                    type="button"
                                    variant="outline"
                                    class="min-h-11 bg-card lg:min-h-9"
                                    @click="selectTab('licences')"
                                    >Open Licences</Button
                                >
                            </div>
                            <ul
                                class="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5"
                            >
                                <li
                                    class="rounded-xl bg-primary p-3 text-primary-foreground"
                                    data-test="count-attention"
                                >
                                    <p
                                        class="text-xl font-semibold tabular-nums"
                                    >
                                        {{
                                            compliance.overview.attention.length
                                        }}
                                    </p>
                                    <p class="text-[13px] opacity-90">
                                        Need attention
                                    </p>
                                </li>
                                <li
                                    v-for="[code, label] in [
                                        ['expired', 'Expired'],
                                        ['expiring', 'Expiring soon'],
                                        ['valid', 'Valid'],
                                        ['no_expiry', 'No expiry'],
                                    ]"
                                    :key="code"
                                    :class="[
                                        'rounded-xl p-3',
                                        code === 'expired' &&
                                        (compliance.overview.counts.expired ??
                                            0) > 0
                                            ? 'bg-warning/10 ring-1 ring-warning'
                                            : 'bg-card/70',
                                    ]"
                                    :data-test="`count-${code}`"
                                >
                                    <p
                                        :class="[
                                            'flex items-center gap-1.5 text-xl font-semibold tabular-nums',
                                            code === 'expired' &&
                                            (compliance.overview.counts
                                                .expired ?? 0) > 0
                                                ? 'text-warning-strong'
                                                : '',
                                        ]"
                                    >
                                        <TriangleAlert
                                            v-if="
                                                code === 'expired' &&
                                                (compliance.overview.counts
                                                    .expired ?? 0) > 0
                                            "
                                            class="size-5 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {{
                                            compliance.overview.counts[code] ??
                                            0
                                        }}
                                    </p>
                                    <p
                                        class="text-[13px] text-muted-foreground"
                                    >
                                        {{ label }}
                                    </p>
                                </li>
                            </ul>
                        </section>
                        <section
                            :class="cardClass"
                            aria-labelledby="needs-attention-heading"
                        >
                            <h2
                                id="needs-attention-heading"
                                class="text-[17px] font-semibold"
                            >
                                Needs attention
                            </h2>
                            <p
                                v-if="!compliance.overview.attention.length"
                                class="mt-2 text-sm text-muted-foreground"
                            >
                                Nothing is expired or close to expiring.
                            </p>
                            <ul v-else class="-mx-2 mt-2 divide-y">
                                <li
                                    v-for="item in compliance.overview
                                        .attention"
                                    :key="item.id"
                                    class="flex cursor-pointer flex-wrap items-center justify-between gap-2 rounded-lg px-2 py-2.5 hover:bg-muted/40"
                                    @click="
                                        openRow($event, licenceHref(item.id))
                                    "
                                >
                                    <span class="min-w-0 text-sm">
                                        <Link
                                            :href="licenceHref(item.id)"
                                            class="font-medium hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                            >{{ item.typeName }}</Link
                                        >
                                        <span class="text-muted-foreground"
                                            >· {{ item.branchName }}</span
                                        >
                                    </span>
                                    <span class="flex items-center gap-2">
                                        <span
                                            class="inline-flex items-center gap-1"
                                        >
                                            <TriangleAlert
                                                v-if="isExpired(item.status)"
                                                class="size-3.5 shrink-0 text-warning-strong"
                                                aria-hidden="true"
                                            />
                                            <StatusBadge
                                                :status="item.status.code"
                                                :label="item.status.words"
                                                :tone="tone(item.status.code)"
                                                :dot="!isExpired(item.status)"
                                                :class="
                                                    isExpired(item.status)
                                                        ? 'font-semibold'
                                                        : undefined
                                                "
                                            />
                                        </span>
                                        <span
                                            class="text-xs text-muted-foreground"
                                            >{{
                                                dateLabel(item.expiresOn)
                                            }}</span
                                        >
                                    </span>
                                </li>
                            </ul>
                        </section>
                    </template>
                </section>

                <!-- Licences -->
                <section
                    v-else-if="
                        compliance.tab === 'licences' && compliance.licences
                    "
                    class="flex flex-col gap-4"
                    aria-label="Licences"
                >
                    <section
                        :class="topCard"
                        aria-labelledby="licences-heading"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-3"
                        >
                            <h2
                                id="licences-heading"
                                class="text-[17px] font-semibold"
                            >
                                {{ licenceRows.length }}
                                {{
                                    licenceRows.length === 1
                                        ? 'licence'
                                        : 'licences'
                                }}
                                held
                            </h2>
                            <Button
                                type="button"
                                class="min-h-11 lg:min-h-9"
                                :disabled="!compliance.licences.types.length"
                                data-test="add-licence"
                                @click="openSheet(null)"
                                >Add a licence</Button
                            >
                        </div>
                        <ul
                            class="mt-4 grid grid-cols-3 gap-2.5"
                            data-test="licence-strip"
                        >
                            <li
                                v-for="item in licenceStrip"
                                :key="item.code"
                                class="rounded-xl bg-card/70 p-3"
                            >
                                <p class="text-xl font-semibold tabular-nums">
                                    {{ item.value }}
                                </p>
                                <p class="text-[13px] text-muted-foreground">
                                    {{ item.label }}
                                </p>
                            </li>
                        </ul>
                    </section>
                    <EmptyState
                        v-if="!compliance.licences.types.length"
                        title="No licence types yet."
                        description="Add the types under Settings first."
                    />
                    <EmptyState
                        v-else-if="!licenceRows.length"
                        title="No licences recorded yet."
                        description="Press Add a licence and enter its dates and reference."
                    />
                    <div
                        v-else
                        class="overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                    >
                        <div
                            class="hidden gap-3 border-b bg-card-quiet px-4 py-2.5 text-[12.5px] font-semibold text-muted-foreground lg:grid lg:grid-cols-[minmax(0,1fr)_110px_110px_150px]"
                            aria-hidden="true"
                        >
                            <span>Licence</span>
                            <span>Applies to</span>
                            <span>Expires</span>
                            <span class="text-right">Status</span>
                        </div>
                        <ul class="divide-y">
                            <li
                                v-for="row in licenceRows"
                                :key="row.id"
                                :class="[
                                    'cursor-pointer px-4 py-3',
                                    selected?.id === row.id
                                        ? 'row-chosen'
                                        : 'hover:bg-muted/40',
                                ]"
                                data-test="licence-row"
                                @click="onLicenceRow($event, row)"
                            >
                                <div
                                    class="grid items-center gap-x-3 gap-y-1.5 lg:grid-cols-[minmax(0,1fr)_110px_110px_150px]"
                                >
                                    <div class="min-w-0">
                                        <h2
                                            class="text-sm font-semibold break-words"
                                        >
                                            <button
                                                type="button"
                                                class="text-left hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                                :aria-current="
                                                    selected?.id === row.id
                                                        ? 'true'
                                                        : undefined
                                                "
                                                @click="selectLicence(row)"
                                            >
                                                {{ row.typeName }}
                                            </button>
                                        </h2>
                                        <p
                                            v-if="inForceReference(row)"
                                            class="text-[12.5px] break-words text-muted-foreground"
                                        >
                                            {{ inForceReference(row) }}
                                        </p>
                                        <p
                                            class="text-[12.5px] text-muted-foreground lg:hidden"
                                        >
                                            {{ row.branchName }}
                                            <template v-if="row.expiresOn">
                                                · Expires
                                                {{
                                                    dateLabel(row.expiresOn)
                                                }}</template
                                            >
                                        </p>
                                    </div>
                                    <span class="hidden text-sm lg:block">{{
                                        row.branchName
                                    }}</span>
                                    <span
                                        class="hidden text-sm tabular-nums lg:block"
                                        >{{
                                            row.expiresOn
                                                ? dateLabel(row.expiresOn)
                                                : ''
                                        }}</span
                                    >
                                    <span
                                        class="inline-flex items-center gap-1 lg:justify-end"
                                    >
                                        <TriangleAlert
                                            v-if="isExpired(row.status)"
                                            class="size-3.5 shrink-0 text-warning-strong"
                                            aria-hidden="true"
                                        />
                                        <StatusBadge
                                            :status="row.status.code"
                                            :label="row.status.words"
                                            :tone="tone(row.status.code)"
                                            :dot="!isExpired(row.status)"
                                            :class="
                                                isExpired(row.status)
                                                    ? 'font-semibold'
                                                    : undefined
                                            "
                                        />
                                    </span>
                                </div>
                            </li>
                        </ul>
                    </div>
                </section>

                <!-- Fridge log -->
                <FridgeTab
                    v-else-if="compliance.tab === 'fridge' && compliance.fridge"
                    :fridge="compliance.fridge"
                    :set-up-hint="compliance.canManageFridges"
                />

                <!-- Audits -->
                <AuditsTab
                    v-else-if="compliance.tab === 'audits' && compliance.audits"
                    :audits="compliance.audits"
                />

                <!-- Settings -->
                <div
                    v-else-if="
                        compliance.tab === 'settings' && compliance.settings
                    "
                    class="flex flex-col gap-8"
                >
                    <nav
                        class="flex flex-wrap gap-2 text-[13px]"
                        aria-label="On this page"
                        data-test="settings-anchors"
                    >
                        <a
                            v-for="anchor in settingsAnchors"
                            :key="anchor.href"
                            :href="anchor.href"
                            class="inline-flex min-h-11 items-center rounded-full bg-card px-4 font-medium text-foreground shadow-card hover:text-link focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                            >{{ anchor.label }}</a
                        >
                    </nav>
                    <section
                        v-if="compliance.settings.types"
                        id="licence-types"
                        class="flex scroll-mt-20 flex-col gap-3"
                        aria-labelledby="licence-types-heading"
                    >
                        <div
                            class="flex flex-wrap items-center justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <h2
                                    id="licence-types-heading"
                                    class="text-[17px] font-semibold"
                                >
                                    Licence types
                                </h2>
                                <p class="text-sm text-muted-foreground">
                                    KPJaya ships no licence list. Add the ones
                                    your clinic holds.
                                </p>
                            </div>
                            <Button
                                type="button"
                                class="min-h-11 lg:min-h-9"
                                data-test="add-type"
                                @click="openType(null)"
                                >Add a licence type</Button
                            >
                        </div>
                        <div
                            v-if="unusedSuggestions.length"
                            class="flex flex-wrap items-center gap-2 text-sm"
                        >
                            <span class="text-muted-foreground"
                                >Suggested names:</span
                            >
                            <Button
                                v-for="s in unusedSuggestions"
                                :key="s"
                                type="button"
                                variant="outline"
                                class="min-h-11 lg:min-h-9"
                                @click="openType(null, s)"
                                >{{ s }}</Button
                            >
                        </div>
                        <EmptyState
                            v-if="!(compliance.settings.types ?? []).length"
                            title="No licence types yet."
                            description="Add the first one above."
                        />
                        <ul
                            v-else
                            class="divide-y overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                        >
                            <li
                                v-for="t in compliance.settings.types ?? []"
                                :key="t.id"
                                class="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                            >
                                <div class="min-w-0">
                                    <p
                                        class="text-sm font-semibold break-words"
                                    >
                                        {{ t.name }}
                                        <span
                                            v-if="!t.isActive"
                                            class="text-xs font-normal text-muted-foreground"
                                            >· archived</span
                                        >
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            t.expires
                                                ? `Expires. Warn from ${t.warnFromDays ?? 0} days before.`
                                                : 'Does not expire.'
                                        }}
                                    </p>
                                </div>
                                <div v-if="t.isActive" class="flex gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="min-h-11 lg:min-h-9"
                                        @click="openType(t)"
                                        >Edit<span class="sr-only">
                                            {{ t.name }}</span
                                        ></Button
                                    >
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="min-h-11 lg:min-h-9"
                                        @click="archiveType(t)"
                                        >Archive<span class="sr-only">
                                            {{ t.name }}</span
                                        ></Button
                                    >
                                </div>
                            </li>
                        </ul>
                    </section>
                    <AuditSettings
                        v-if="compliance.settings.audit"
                        :audit="compliance.settings.audit"
                    />
                    <FridgeSettings
                        v-if="compliance.settings.fridges"
                        :fridges="compliance.settings.fridges"
                        :branches="compliance.options.branches"
                    />
                </div>
            </div>

            <aside
                v-if="hasAside"
                ref="aside"
                class="min-w-0 scroll-mt-20 space-y-4 lg:col-start-2 xl:col-start-3 xl:row-start-1"
                :aria-label="
                    compliance.tab === 'licences'
                        ? 'Chosen licence'
                        : 'More on compliance'
                "
            >
                <!-- Overview: what is missing, and where to go next -->
                <template v-if="compliance.tab === 'overview'">
                    <section
                        v-if="compliance.overview?.typesWithoutRecord.length"
                        :class="cardClass"
                        aria-labelledby="not-recorded-heading"
                    >
                        <h2
                            id="not-recorded-heading"
                            class="text-sm font-semibold"
                        >
                            Not recorded yet
                        </h2>
                        <ul class="mt-2 flex flex-wrap gap-1.5">
                            <li
                                v-for="name in compliance.overview
                                    .typesWithoutRecord"
                                :key="name"
                                class="rounded-full bg-muted px-2.5 py-1 text-[12.5px]"
                            >
                                {{ name }}
                            </li>
                        </ul>
                    </section>
                    <section
                        :class="cardClass"
                        aria-labelledby="go-to-heading"
                        data-test="overview-add-reading"
                    >
                        <h2 id="go-to-heading" class="text-sm font-semibold">
                            Go to
                        </h2>
                        <div class="mt-3 grid gap-2">
                            <Button
                                v-if="tabs.some((t) => t.value === 'fridge')"
                                type="button"
                                class="min-h-11 justify-start lg:min-h-9"
                                @click="selectTab('fridge')"
                                >Add a fridge reading</Button
                            >
                            <Button
                                v-if="tabs.some((t) => t.value === 'audits')"
                                type="button"
                                variant="outline"
                                class="min-h-11 justify-start lg:min-h-9"
                                @click="selectTab('audits')"
                                >Monthly audits</Button
                            >
                            <Button
                                v-if="tabs.some((t) => t.value === 'settings')"
                                type="button"
                                variant="outline"
                                class="min-h-11 justify-start lg:min-h-9"
                                @click="selectTab('settings')"
                                >Licence types and checklists</Button
                            >
                        </div>
                    </section>
                </template>

                <!-- Licences: the chosen licence -->
                <template v-else>
                    <section
                        v-for="row in selectedRows"
                        :key="row.id"
                        :class="cardClass"
                        :aria-labelledby="`licence-detail-${row.id}`"
                        data-test="licence-detail"
                    >
                        <h2
                            :id="`licence-detail-${row.id}`"
                            class="text-[17px] font-semibold break-words"
                        >
                            {{ row.typeName }}
                        </h2>
                        <p
                            class="text-[13px] break-words text-muted-foreground"
                        >
                            {{ row.branchName }}
                            <template v-if="inForceReference(row)">
                                · {{ inForceReference(row) }}</template
                            >
                        </p>
                        <div class="mt-3 flex flex-wrap items-center gap-2">
                            <span class="inline-flex items-center gap-1">
                                <TriangleAlert
                                    v-if="isExpired(row.status)"
                                    class="size-3.5 shrink-0 text-warning-strong"
                                    aria-hidden="true"
                                />
                                <StatusBadge
                                    :status="row.status.code"
                                    :label="row.status.words"
                                    :tone="tone(row.status.code)"
                                    :dot="!isExpired(row.status)"
                                />
                            </span>
                            <span
                                v-if="row.expiresOn"
                                class="text-[13px] text-muted-foreground"
                                >Expires {{ dateLabel(row.expiresOn) }}</span
                            >
                            <Button
                                v-if="row.typeActive"
                                type="button"
                                variant="outline"
                                class="ml-auto min-h-11 lg:min-h-9"
                                @click="openSheet(row)"
                                >Renew<span class="sr-only">
                                    {{ row.typeName }},
                                    {{ row.branchName }}</span
                                ></Button
                            >
                        </div>
                        <div class="mt-4">
                            <button
                                type="button"
                                class="inline-flex min-h-11 items-center gap-1.5 rounded-md text-sm font-semibold hover:text-link focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                :aria-expanded="openRows.has(row.id)"
                                :aria-controls="`history-${row.id}`"
                                @click="toggleHistory(row.id)"
                            >
                                History ({{ row.history.length }})
                                <ChevronDown
                                    :class="[
                                        'size-4 transition-transform',
                                        openRows.has(row.id)
                                            ? 'rotate-180'
                                            : '',
                                    ]"
                                    aria-hidden="true"
                                />
                            </button>
                            <ol
                                v-if="openRows.has(row.id)"
                                :id="`history-${row.id}`"
                                class="mt-2 space-y-4 border-l-2 border-primary/60 pl-3"
                            >
                                <li
                                    v-for="v in row.history"
                                    :key="v.id"
                                    class="flex flex-col gap-1 text-sm"
                                >
                                    <p class="font-medium">
                                        Version {{ v.version }}
                                        <span
                                            v-if="v.inForce"
                                            class="text-xs font-normal text-muted-foreground"
                                            >· in force</span
                                        >
                                        <span
                                            v-if="v.errorReason"
                                            class="text-xs font-normal text-muted-foreground"
                                            >· entered in error ({{
                                                v.errorReason
                                            }})</span
                                        >
                                    </p>
                                    <p v-if="v.reference" class="break-words">
                                        Reference: {{ v.reference }}
                                    </p>
                                    <p
                                        v-if="v.issuedOn || v.expiresOn"
                                        class="text-muted-foreground"
                                    >
                                        {{
                                            [
                                                v.issuedOn
                                                    ? `Issued ${dateLabel(v.issuedOn)}`
                                                    : null,
                                                v.expiresOn
                                                    ? `Expires ${dateLabel(v.expiresOn)}`
                                                    : null,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')
                                        }}
                                    </p>
                                    <p v-if="v.note" class="break-words">
                                        {{ v.note }}
                                    </p>
                                    <p class="text-xs text-muted-foreground">
                                        Entered by {{ v.enteredBy }},
                                        {{ when(v.enteredAt) }}
                                    </p>
                                    <ul
                                        v-if="v.files.length"
                                        class="flex flex-wrap gap-2"
                                    >
                                        <li v-for="f in v.files" :key="f.id">
                                            <a
                                                :href="`${base}/files/${f.id}`"
                                                target="_blank"
                                                rel="noopener"
                                                class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-3 text-sm font-medium text-link hover:bg-muted/50 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                                >{{ f.label }} ({{
                                                    size(f.bytes)
                                                }})</a
                                            >
                                        </li>
                                    </ul>
                                    <div v-if="!v.errorReason">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            class="min-h-11 px-2 text-muted-foreground sm:min-h-9"
                                            @click="openMistake(row, v)"
                                            >Mark entered in error<span
                                                class="sr-only"
                                            >
                                                , version
                                                {{ v.version }}</span
                                            ></Button
                                        >
                                    </div>
                                </li>
                            </ol>
                        </div>
                    </section>
                </template>
            </aside>
        </div>

        <!-- Add or renew -->
        <Dialog
            :open="sheet.open"
            @update:open="(v: boolean) => (sheet.open = v)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[640px]"
                :class="panelContent"
                data-test="licence-sheet"
            >
                <DialogTitle>{{
                    sheet.row ? `Renew ${sheet.row.typeName}` : 'Add a licence'
                }}</DialogTitle>
                <ConfirmHero
                    label="Licence"
                    :value="licencePreview.title"
                    :detail="
                        [licencePreview.line, ...licencePreview.chips]
                            .filter(Boolean)
                            .join(' · ')
                    "
                />
                <div class="form-panel">
                    <DialogDescription
                        >Type the dates from the licence. Add up to 3 scans or
                        photos (PDF, JPG or PNG).</DialogDescription
                    >
                    <form
                        id="licence-form"
                        class="grid gap-4"
                        @submit.prevent="sendLicence"
                    >
                        <ErrorState
                            v-if="errors.compliance"
                            :message="errors.compliance"
                        />

                        <section :class="panelGroup">
                            <h3 class="text-sm font-semibold">Licence</h3>
                            <div class="grid gap-1.5">
                                <Label for="lic-type"
                                    ><span id="lic-type-label"
                                        >Licence type *</span
                                    ></Label
                                >
                                <OperationalSelect
                                    id="lic-type"
                                    v-model="sheet.typeId"
                                    labelledby="lic-type-label"
                                    trigger-class="max-lg:h-11"
                                    label="Licence type"
                                    placeholder="Choose"
                                    :options="typeOptions"
                                    :disabled="!!sheet.row"
                                    :invalid="!!errors.type_id"
                                />
                                <InputError :message="errors.type_id" />
                            </div>
                            <div class="grid gap-1.5">
                                <p id="lic-branch-label" :class="panelLabel">
                                    Applies to *
                                </p>
                                <PanelPills
                                    v-if="branchOptions.length <= 4"
                                    v-model="sheet.branch"
                                    :options="branchOptions"
                                    labelledby="lic-branch-label"
                                    :disabled="!!sheet.row"
                                />
                                <OperationalSelect
                                    v-else
                                    id="lic-branch"
                                    v-model="sheet.branch"
                                    labelledby="lic-branch-label"
                                    trigger-class="max-lg:h-11"
                                    label="Applies to"
                                    :options="branchOptions"
                                    :disabled="!!sheet.row"
                                    :invalid="!!errors.branch_id"
                                />
                                <InputError :message="errors.branch_id" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="lic-ref"
                                    >Licence number or reference</Label
                                >
                                <Input
                                    id="lic-ref"
                                    v-model="sheet.reference"
                                    class="max-lg:h-11"
                                    maxlength="120"
                                    :aria-invalid="!!errors.reference"
                                />
                                <InputError :message="errors.reference" />
                            </div>
                        </section>
                        <section :class="panelGroup">
                            <h3 class="text-sm font-semibold">Dates</h3>
                            <div
                                class="grid gap-3"
                                :class="sheetType?.expires && 'sm:grid-cols-2'"
                            >
                                <div class="grid gap-1.5">
                                    <Label for="lic-issued">Issue date</Label>
                                    <DateField
                                        id="lic-issued"
                                        v-model="sheet.issuedOn"
                                        :aria-invalid="
                                            errors.issued_on
                                                ? 'true'
                                                : undefined
                                        "
                                    />
                                    <InputError :message="errors.issued_on" />
                                </div>
                                <div
                                    v-if="sheetType?.expires"
                                    class="grid gap-1.5"
                                >
                                    <Label for="lic-expires"
                                        >Expiry date *</Label
                                    >
                                    <DateField
                                        id="lic-expires"
                                        v-model="sheet.expiresOn"
                                        :aria-invalid="
                                            errors.expires_on
                                                ? 'true'
                                                : undefined
                                        "
                                    />
                                    <InputError :message="errors.expires_on" />
                                </div>
                            </div>
                        </section>
                        <section :class="panelGroup">
                            <h3 class="text-sm font-semibold">
                                Note and files
                            </h3>
                            <div class="grid gap-1.5">
                                <Label for="lic-note">Note (optional)</Label>
                                <Input
                                    id="lic-note"
                                    v-model="sheet.note"
                                    class="max-lg:h-11"
                                    maxlength="300"
                                    :aria-invalid="!!errors.note"
                                />
                                <InputError :message="errors.note" />
                            </div>
                            <div class="grid gap-1.5">
                                <FileChooseButton
                                    id="lic-file"
                                    ref="chooser"
                                    accept="application/pdf,image/jpeg,image/png"
                                    label="Add a scan or photo"
                                    :status="
                                        sheet.files.length
                                            ? sheet.files
                                                  .map((f) => f.name)
                                                  .join(', ')
                                            : 'No file chosen'
                                    "
                                    status-id="lic-file-state"
                                    :disabled="sheet.files.length >= 3"
                                    @change="addFile"
                                />
                                <InputError :message="errors.files" />
                            </div>
                        </section>
                    </form>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="sheet.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="licence-form"
                        :disabled="sheet.processing"
                        >Save licence</Button
                    >
                </div></DialogContent
            >
        </Dialog>

        <!-- Entered in error -->
        <Sheet
            :open="mistake.open"
            @update:open="(v: boolean) => (mistake.open = v)"
        >
            <SheetContent :class="panelContent" data-test="mistake-sheet">
                <SheetHeader class="px-4 pt-5 pb-3">
                    <SheetTitle>Mark entered in error</SheetTitle>
                    <SheetDescription
                        >The entry stays in the history. The one before it
                        counts again.</SheetDescription
                    >
                </SheetHeader>
                <form
                    id="licence-mistake-form"
                    :class="panelForm"
                    @submit.prevent="sendMistake"
                >
                    <ErrorState
                        v-if="errors.compliance"
                        :message="errors.compliance"
                    />
                    <div
                        v-if="mistake.row && mistake.version"
                        :class="panelBand"
                        data-test="mistake-preview"
                    >
                        <p class="text-base font-semibold">
                            {{ mistake.row.typeName }} · version
                            {{ mistake.version.version }}
                        </p>
                        <p class="text-[12.5px] text-white/85">
                            {{ versionLine(mistake.row, mistake.version) }}
                        </p>
                    </div>
                    <section :class="panelGroup">
                        <div class="grid gap-1.5">
                            <p id="mistake-reason-label" :class="panelLabel">
                                Reason *
                            </p>
                            <PanelPills
                                v-model="mistake.reason"
                                :options="compliance.options.correctionReasons"
                                labelledby="mistake-reason-label"
                            />
                            <InputError :message="errors.reason" />
                        </div>
                    </section>
                </form>
                <div :class="panelFoot">
                    <Button
                        type="button"
                        variant="secondary"
                        class="min-h-11 flex-1"
                        @click="mistake.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="licence-mistake-form"
                        class="min-h-11 flex-[2]"
                        :disabled="mistake.processing || !mistake.reason"
                        >Mark entered in error</Button
                    >
                </div>
            </SheetContent>
        </Sheet>

        <!-- Licence type -->
        <Dialog
            :open="typeSheet.open"
            @update:open="(v: boolean) => (typeSheet.open = v)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[480px]"
                :class="panelContent"
                data-test="type-sheet"
            >
                <DialogTitle>{{
                    typeSheet.type ? 'Edit licence type' : 'Add a licence type'
                }}</DialogTitle>
                <ConfirmHero
                    label="Licence type"
                    :value="typeSheet.name.trim() || 'New licence type'"
                    :detail="
                        typeSheet.expires === 'yes'
                            ? typeSheet.warn.trim()
                                ? `Expires · reminder ${typeSheet.warn.trim()} days before`
                                : 'Expires · reminder days not typed yet'
                            : 'Does not expire'
                    "
                />
                <div class="form-panel">
                    <DialogDescription
                        >Warning days are a reminder inside KPJaya only.
                        Suggestion:
                        {{ compliance.options.suggestedWarnDays }}
                        days.</DialogDescription
                    >
                    <form
                        id="licence-type-form"
                        class="grid gap-4"
                        @submit.prevent="sendType"
                    >
                        <ErrorState
                            v-if="errors.compliance"
                            :message="errors.compliance"
                        />

                        <section :class="panelGroup">
                            <div class="grid gap-1.5">
                                <Label for="type-name">Name *</Label>
                                <Input
                                    id="type-name"
                                    v-model="typeSheet.name"
                                    class="max-lg:h-11"
                                    maxlength="120"
                                    :aria-invalid="!!errors.name"
                                />
                                <InputError :message="errors.name" />
                            </div>
                            <div class="grid gap-1.5">
                                <p id="type-expires-label" :class="panelLabel">
                                    Does it expire? *
                                </p>
                                <PanelPills
                                    v-model="typeSheet.expires"
                                    :options="yesNo"
                                    labelledby="type-expires-label"
                                />
                                <InputError :message="errors.expires" />
                            </div>
                            <div
                                v-if="typeSheet.expires === 'yes'"
                                class="grid gap-1.5"
                            >
                                <Label for="type-warn"
                                    >Warn this many days before *</Label
                                >
                                <Input
                                    id="type-warn"
                                    v-model="typeSheet.warn"
                                    inputmode="numeric"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.warn_from_days"
                                />
                                <InputError :message="errors.warn_from_days" />
                            </div>
                        </section>
                    </form>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="typeSheet.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="licence-type-form"
                        :disabled="typeSheet.processing"
                        >Save licence type</Button
                    >
                </div></DialogContent
            >
        </Dialog>
    </PageFrame>
</template>

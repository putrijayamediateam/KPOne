<script setup lang="ts">
// Clinic compliance: licences (HR-11a), fridge log (HR-11b), audits and tasks (HR-11c), and Settings. Statuses come from the server, worked out
// when the page opens; this page only shows them. Warnings only: nothing here blocks clinical work.
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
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
    panelContent,
    panelGroup,
    panelLabel,
} from '@/components/compliance/panel';
import PanelPills from '@/components/compliance/PanelPills.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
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
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';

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
// The old Overview is part of Licences (owner, 29 Dec 2026); its address opens there.
const openTab = computed(() =>
    props.compliance.tab === 'overview' ? 'licences' : props.compliance.tab,
);
const selectTab = (tab: string) =>
    router.get(base, { tab }, { preserveScroll: true });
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

// ---- Settings redesign (29 Dec 2026): one row of small tabs, one list, View opens the pop-up ----
const sections = computed(() =>
    props.compliance.tabs
        .filter((t) => t !== 'overview')
        .map((value) => ({
            value,
            label: labels[value],
            count:
                value === 'licences'
                    ? licenceStrip.value[1].value +
                          licenceStrip.value[2].value || undefined
                    : undefined,
        })),
);
const filter = ref('all');
const missing = computed(
    () => props.compliance.overview?.typesWithoutRecord ?? [],
);
const daysTo = (d: string | null) =>
    d
        ? Math.round(
              (Date.parse(d) - Date.parse(props.compliance.today)) / 86_400_000,
          )
        : null;
const sorted = computed(() =>
    [...licenceRows.value].sort((a, b) =>
        (a.expiresOn ?? '9999').localeCompare(b.expiresOn ?? '9999'),
    ),
);
const statusOf = (r: Row) =>
    ({
        valid: 'Valid',
        expiring: 'Expiring soon',
        expired: 'Expired',
        no_expiry: 'No expiry',
    })[r.status.code] ?? r.status.words;
const shown = computed(() =>
    sorted.value.filter(
        (r) => filter.value === 'all' || r.status.code === filter.value,
    ),
);
const filters = computed(() => [
    { value: 'all', label: 'All', count: licenceRows.value.length },
    ...[
        ['expiring', 'Expiring soon'],
        ['expired', 'Expired'],
        ['valid', 'Valid'],
        ['no_expiry', 'No expiry'],
    ].map(([value, label]) => ({
        value,
        label,
        count: licenceRows.value.filter((r) => r.status.code === value).length,
    })),
    ...(missing.value.length
        ? [
              {
                  value: 'missing',
                  label: 'Not recorded',
                  count: missing.value.length,
              },
          ]
        : []),
]);
const viewing = ref(false),
    detailTab = ref('details');
const viewLicence = (r: Row) => {
    selectedId.value = r.id;
    detailTab.value = 'details';
    viewing.value = true;
};
const current = computed(
    () => selected.value?.history.find((v) => v.inForce) ?? null,
);
const licenceFacts = computed(() => {
    const v = current.value,
        r = selected.value;

    return !r
        ? []
        : [
              ['Licence number', v?.reference],
              ['Location', r.branchName],
              ['Issue date', v?.issuedOn && dateLabel(v.issuedOn)],
              [
                  'Expiry date',
                  r.expiresOn ? dateLabel(r.expiresOn) : 'No expiry',
              ],
              ...(r.expiresOn
                  ? [
                        [
                            'Days remaining',
                            String(Math.max(0, daysTo(r.expiresOn)!)),
                        ],
                    ]
                  : []),
              ['Remarks', v?.note],
              ['Recorded by', v && `${v.enteredBy}, ${when(v.enteredAt)}`],
          ].filter(([, x]) => x);
});
const setting = ref('types');
const settingTabs = computed(() =>
    settingsAnchors.value.map((a) => ({
        value: {
            '#licence-types': 'types',
            '#audit-checklist': 'checklist',
            '#audit-settings': 'audit',
            '#vaccine-fridges': 'fridges',
        }[a.href]!,
        label: a.label,
    })),
);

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
    { value: 'yes', label: 'Has an expiry date' },
    { value: 'no', label: 'No expiry date' },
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
        <OperationalTabs
            v-if="sections.length > 1"
            :model-value="openTab"
            :tabs="sections"
            label="Compliance"
            variant="underline"
            @update:model-value="selectTab"
        />
        <ErrorState
            v-if="
                errors.compliance &&
                !sheet.open &&
                !mistake.open &&
                !typeSheet.open
            "
            :message="errors.compliance"
        />

        <template v-if="openTab === 'licences' && compliance.licences">
            <Teleport defer to="#settings-actions"
                ><Button
                    v-if="compliance.canManageLicences"
                    :disabled="!compliance.licences.types.length"
                    data-test="add-licence"
                    @click="openSheet(null)"
                    >Add licence</Button
                ></Teleport
            >
            <EmptyState
                v-if="!compliance.licences.types.length"
                title="No licence types yet."
                description="Add the licence types under Settings."
            />
            <template v-else>
                <OperationalTabs
                    v-model="filter"
                    :tabs="filters"
                    label="Status"
                    variant="pill"
                    class="max-w-full self-start"
                />
                <section
                    class="rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
                >
                    <p
                        v-if="!shown.length && filter !== 'missing'"
                        class="py-8 text-center text-[14px] text-muted-foreground"
                    >
                        No licences found.
                    </p>
                    <table v-else class="w-full text-left text-[14px]">
                        <thead>
                            <tr
                                class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                            >
                                <th>Licence</th>
                                <th class="max-md:hidden">Location</th>
                                <th class="max-md:hidden">Expiry date</th>
                                <th class="max-lg:hidden">Days remaining</th>
                                <th>Status</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="r in shown"
                                :key="r.id"
                                class="cursor-pointer border-b last:border-b-0 hover:bg-muted/60 [&_td]:px-2 [&_td]:py-3"
                                data-test="licence-row"
                                @click="viewLicence(r)"
                            >
                                <td>
                                    <span class="font-semibold">{{
                                        r.typeName
                                    }}</span
                                    ><span
                                        class="block text-[13px] text-muted-foreground md:hidden"
                                        >{{ r.branchName
                                        }}<template v-if="r.expiresOn">
                                            ·
                                            {{
                                                dateLabel(r.expiresOn)
                                            }}</template
                                        ></span
                                    >
                                </td>
                                <td class="max-md:hidden">
                                    {{ r.branchName }}
                                </td>
                                <td class="tabular-nums max-md:hidden">
                                    {{
                                        r.expiresOn
                                            ? dateLabel(r.expiresOn)
                                            : '—'
                                    }}
                                </td>
                                <td class="tabular-nums max-lg:hidden">
                                    {{
                                        r.expiresOn
                                            ? Math.max(0, daysTo(r.expiresOn)!)
                                            : '—'
                                    }}
                                </td>
                                <td>
                                    <StatusBadge
                                        :status="r.status.code"
                                        :label="statusOf(r)"
                                        :tone="
                                            r.status.code === 'expired'
                                                ? 'danger'
                                                : tone(r.status.code)
                                        "
                                    />
                                </td>
                                <td class="text-right">
                                    <Button
                                        variant="outline"
                                        size="sm"
                                        class="rounded-full"
                                        @click.stop="viewLicence(r)"
                                        >View<span class="sr-only">
                                            {{ r.typeName }},
                                            {{ r.branchName }}</span
                                        ></Button
                                    >
                                </td>
                            </tr>
                            <template
                                v-if="filter === 'all' || filter === 'missing'"
                                ><tr
                                    v-for="n in missing"
                                    :key="n"
                                    class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                                >
                                    <td class="font-semibold">{{ n }}</td>
                                    <td class="max-md:hidden">—</td>
                                    <td class="max-md:hidden">—</td>
                                    <td class="max-lg:hidden">—</td>
                                    <td>
                                        <StatusBadge
                                            status="missing"
                                            label="Not recorded"
                                            tone="neutral"
                                        />
                                    </td>
                                    <td /></tr
                            ></template>
                        </tbody>
                    </table>
                </section>
            </template>
        </template>
        <FridgeTab
            v-else-if="openTab === 'fridge' && compliance.fridge"
            :fridge="compliance.fridge"
            :set-up-hint="compliance.canManageFridges"
        />
        <AuditsTab
            v-else-if="openTab === 'audits' && compliance.audits"
            :audits="compliance.audits"
        />
        <template v-else-if="openTab === 'settings' && compliance.settings">
            <OperationalTabs
                v-if="settingTabs.length > 1"
                v-model="setting"
                :tabs="settingTabs"
                label="Compliance settings"
                variant="pill"
                class="max-w-full self-start"
            />
            <template v-if="setting === 'types' && compliance.settings.types">
                <Teleport defer to="#settings-actions"
                    ><Button data-test="add-type" @click="openType(null)"
                        >Add licence type</Button
                    ></Teleport
                >
                <section
                    class="rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
                >
                    <table class="w-full text-left text-[14px]">
                        <thead>
                            <tr
                                class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                            >
                                <th>Licence type</th>
                                <th>Reminder</th>
                                <th class="max-sm:hidden">Status</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="t in compliance.settings.types"
                                :key="t.id"
                                class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                            >
                                <td class="font-semibold">{{ t.name }}</td>
                                <td>
                                    {{
                                        t.expires
                                            ? `${t.warnFromDays ?? 0} days before expiry`
                                            : 'No expiry'
                                    }}
                                </td>
                                <td class="max-sm:hidden">
                                    <StatusBadge
                                        :status="
                                            t.isActive ? 'active' : 'archived'
                                        "
                                        :label="
                                            t.isActive ? 'Active' : 'Archived'
                                        "
                                        :tone="
                                            t.isActive ? 'success' : 'neutral'
                                        "
                                    />
                                </td>
                                <td class="text-right">
                                    <Button
                                        v-if="t.isActive"
                                        variant="outline"
                                        size="sm"
                                        class="rounded-full"
                                        @click="openType(t)"
                                        >Edit<span class="sr-only">
                                            {{ t.name }}</span
                                        ></Button
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>
            </template>
            <AuditSettings
                v-else-if="
                    (setting === 'checklist' || setting === 'audit') &&
                    compliance.settings.audit
                "
                :key="setting"
                :audit="compliance.settings.audit"
                :part="setting"
            />
            <FridgeSettings
                v-else-if="setting === 'fridges' && compliance.settings.fridges"
                :fridges="compliance.settings.fridges"
                :branches="compliance.options.branches"
            />
        </template>
        <EmptyState
            v-else-if="!compliance.tabs.length"
            title="You cannot open this page."
            description="Ask the Director if you need access."
        />

        <HrFormDialog
            v-if="selected"
            v-model:open="viewing"
            title="Licence details"
            :hero="{
                label: 'Licence',
                value: selected.typeName,
                detail: `${selected.branchName} · ${statusOf(selected)}`,
            }"
            width="sm:max-w-[560px]"
        >
            <OperationalTabs
                v-model="detailTab"
                :tabs="[
                    { value: 'details', label: 'Details' },
                    {
                        value: 'files',
                        label: 'Documents',
                        count: current?.files.length ?? 0,
                    },
                    {
                        value: 'history',
                        label: 'History',
                        count: selected.history.length,
                    },
                ]"
                label="Licence details"
                variant="pill"
                class="max-w-full self-start"
            />
            <div class="min-h-[210px]">
                <dl v-if="detailTab === 'details'">
                    <div
                        v-for="[k, v] in licenceFacts"
                        :key="String(k)"
                        class="grid min-h-10 grid-cols-[130px_1fr] items-center gap-3 border-b py-1.5 text-[14px] last:border-b-0"
                    >
                        <dt class="text-muted-foreground">{{ k }}</dt>
                        <dd class="font-medium [overflow-wrap:anywhere]">
                            {{ v }}
                        </dd>
                    </div>
                </dl>
                <template v-else-if="detailTab === 'files'"
                    ><p
                        v-if="!current?.files.length"
                        class="py-3 text-[14px] text-muted-foreground"
                    >
                        No documents.
                    </p>
                    <div
                        v-for="f in current?.files ?? []"
                        :key="f.id"
                        class="flex min-h-11 items-center justify-between gap-3 border-b text-[14px] last:border-b-0"
                    >
                        <span
                            >{{ f.label }}
                            <span class="text-muted-foreground"
                                >({{ size(f.bytes) }})</span
                            ></span
                        ><a
                            :href="`${base}/files/${f.id}`"
                            target="_blank"
                            rel="noopener"
                            class="text-[13px] font-semibold text-link hover:underline"
                            >Open</a
                        >
                    </div></template
                >
                <div
                    v-for="v in detailTab === 'history' ? selected.history : []"
                    :key="v.id"
                    class="border-b py-2.5 text-[14px] last:border-b-0"
                >
                    <div class="flex items-center justify-between gap-3">
                        <p class="font-medium">
                            {{ v.reference || `Version ${v.version}` }}
                        </p>
                        <StatusBadge
                            :status="v.inForce ? 'current' : 'previous'"
                            :label="
                                v.inForce
                                    ? 'Current'
                                    : v.errorReason
                                      ? 'Entered in error'
                                      : 'Previous'
                            "
                            :tone="v.inForce ? 'success' : 'neutral'"
                        />
                    </div>
                    <p class="text-[13px] text-muted-foreground">
                        <template v-if="v.issuedOn">{{
                            dateLabel(v.issuedOn)
                        }}</template
                        ><template v-if="v.expiresOn">
                            – {{ dateLabel(v.expiresOn) }}</template
                        >
                    </p>
                    <p class="text-[13px] text-muted-foreground">
                        {{ v.enteredBy }}, {{ when(v.enteredAt)
                        }}<template v-if="v.errorReason">
                            · {{ v.errorReason }}</template
                        >
                    </p>
                    <p v-if="v.note" class="text-[13px]">{{ v.note }}</p>
                    <div class="flex gap-4">
                        <a
                            v-for="f in v.inForce ? [] : v.files"
                            :key="f.id"
                            :href="`${base}/files/${f.id}`"
                            target="_blank"
                            rel="noopener"
                            class="text-[13px] font-semibold text-link hover:underline"
                            >{{ f.label }}</a
                        >
                    </div>
                    <button
                        v-if="!v.errorReason && compliance.canManageLicences"
                        type="button"
                        class="mt-1 text-[13px] font-semibold text-destructive hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                        @click="
                            viewing = false;
                            openMistake(selected, v);
                        "
                    >
                        Mark as entered in error
                    </button>
                </div>
            </div>
            <template #foot
                ><Button variant="outline" @click="viewing = false"
                    >Close</Button
                ><Button
                    v-if="compliance.canManageLicences && selected.typeActive"
                    @click="
                        viewing = false;
                        openSheet(selected);
                    "
                    >Renew</Button
                ></template
            >
        </HrFormDialog>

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
        <HrFormDialog
            v-model:open="mistake.open"
            title="Mark as entered in error"
            :hero="{
                label: 'Licence',
                value: mistake.row?.typeName,
                detail:
                    mistake.row && mistake.version
                        ? versionLine(mistake.row, mistake.version)
                        : '',
            }"
            width="sm:max-w-[480px]"
        >
            <form
                id="licence-mistake-form"
                class="grid gap-3"
                @submit.prevent="sendMistake"
            >
                <ErrorState
                    v-if="errors.compliance"
                    :message="errors.compliance"
                />
                <div class="grid gap-1.5">
                    <p id="mistake-reason-label" :class="panelLabel">
                        Reason *
                    </p>
                    <PanelPills
                        v-model="mistake.reason"
                        :options="compliance.options.correctionReasons"
                        labelledby="mistake-reason-label"
                    /><InputError :message="errors.reason" />
                </div>
            </form>
            <template #foot
                ><Button variant="outline" @click="mistake.open = false"
                    >Cancel</Button
                ><Button
                    type="submit"
                    form="licence-mistake-form"
                    variant="destructive"
                    :disabled="mistake.processing || !mistake.reason"
                    >Confirm</Button
                ></template
            >
        </HrFormDialog>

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
                                    Expiry date *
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
                                    >Reminder (days before expiry) *</Label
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
                    <div
                        v-if="!typeSheet.type && unusedSuggestions.length"
                        class="form-more !justify-start"
                    >
                        <span
                            class="self-center text-[13px] text-muted-foreground"
                            >Suggested:</span
                        ><button
                            v-for="n in unusedSuggestions"
                            :key="n"
                            type="button"
                            @click="typeSheet.name = n"
                        >
                            {{ n }}
                        </button>
                    </div>
                    <div v-if="typeSheet.type" class="form-more !justify-start">
                        <button
                            type="button"
                            class="text-destructive"
                            @click="
                                archiveType(typeSheet.type);
                                typeSheet.open = false;
                            "
                        >
                            Archive licence type
                        </button>
                    </div>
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

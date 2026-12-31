<script setup lang="ts">
// HR-5a /hr/credentials: My credentials (everyone), the register and credential types (Director, HR Manager).
// HR-PLAN 12.2 and 12.6, with Daniel's early look folded in.
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import CredentialDialog from '@/components/hr/credentials/CredentialDialog.vue';
import type { CredentialItem } from '@/components/hr/credentials/CredentialDialog.vue';
import {
    credentialLines,
    daysLeftWords,
    endTone,
    sortLines,
} from '@/components/hr/credentials/list';
import type { Group, Line } from '@/components/hr/credentials/list';
import RecordSheet from '@/components/hr/credentials/RecordSheet.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import HrPolicies from '@/components/hr/HrPolicies.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyTable from '@/components/hr/policies/PolicyTable.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import type { VersionsView } from '@/components/hr/policies/PolicyVersionsDialog.vue';
import PolicyVersionsDialog from '@/components/hr/policies/PolicyVersionsDialog.vue';
import { dateLabel } from '@/components/hr/records/types';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';

import { useCredentialsPage } from '@/composables/hr/useCredentialsPage';
import type {
    CredentialsPageProps,
    Row,
} from '@/composables/hr/useCredentialsPage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_LINK,
    HR_ROW,
    HR_TABLE,
    hrDate,
} from '@/lib/hr-ui';

const props = defineProps<CredentialsPageProps>();

const {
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
} = useCredentialsPage(props);

const addOpen = ref(false);

// ---- One list (owner, 28 Dec 2026, prototype Idea 24): the register, or your own in My Employment ----
const own = computed(() => props.credentials.tab === 'my');
const cards = computed(() => props.credentials.my?.cards ?? []);
const lines = computed<Line<Row>[]>(() =>
    own.value
        ? credentialLines(
              [
                  {
                      id: 'my',
                      name: '',
                      contractEndsOn: null,
                      cells: Object.fromEntries(
                          cards.value.map((c) => [
                              c.typeId,
                              {
                                  status: c.status,
                                  waiting: c.waiting !== null,
                                  expiresOn: c.inForce?.expiresOn ?? null,
                              },
                          ]),
                      ),
                  } as Row,
              ],
              cards.value,
              props.credentials.today,
          )
        : credentialLines(
              register.value?.rows ?? [],
              register.value?.types ?? [],
              props.credentials.today,
              register.value?.filters.type,
          ),
);
const INK = {
    grey: '',
    red: 'text-destructive',
    amber: 'text-warning',
    green: 'text-success',
};
const sortBy = ref<'soonest' | 'name'>('soonest');
const GROUPS: [Group, string, 'red' | 'amber'][] = [
    ['expired', 'Expired', 'red'],
    ['soon', 'Expiring soon', 'amber'],
    ['missing', 'Missing', 'red'],
    ['waiting', 'Pending review', 'amber'],
];
const inGroup = (group: string) =>
    lines.value.filter((l) => l.groups.includes(group as Group));
// An older link may still name one status.
const pill = ref<string>(
    { expiring: 'soon', expired: 'expired', not_recorded: 'missing' }[
        props.credentials.register?.filters.status ?? ''
    ] ??
        props.credentials.register?.filters.status ??
        'all',
);
const pills = computed(() => [
    { value: 'all', label: 'All', count: lines.value.length },
    ...GROUPS.map(([value, label]) => ({
        value: value as string,
        label,
        count: inGroup(value).length,
        due: value === 'waiting' && inGroup(value).length > 0,
    })),
]);
const tiles = computed(() => [
    {
        label: 'Staff',
        value: new Set(lines.value.map((l) => l.row.id)).size,
        tone: 'grey' as const,
    },
    ...GROUPS.map(([value, label, tone]) => ({
        label,
        value: inGroup(value).length,
        tone,
    })),
]);
const shown = computed(() =>
    sortLines(
        own.value || pill.value === 'all' ? lines.value : inGroup(pill.value),
        sortBy.value,
    ),
);
const under = (row: Row) =>
    dots(
        row.role,
        row.branch,
        row.mmc === 'not_verified' && 'MMC not verified',
        row.mmc === 'none' && 'MMC not entered',
    );
const cardOf = (l: Line) => cards.value.find((c) => c.typeId === l.typeId);
const note = (l: Line) => {
    const card = cardOf(l);

    return dots(
        !card?.required && 'Not required for your role',
        card?.rejected &&
            !card.waiting &&
            `Not accepted: ${card.rejected.reason}`,
    );
};
const waitingOf = (l: Line) =>
    register.value?.waiting.find(
        (w) => w.workerId === l.row.id && w.typeId === l.typeId,
    );
const action = (l: Line<Row>) => {
    if (l.groups.includes('waiting')) {
        return own.value || waitingOf(l)?.decideRefusal ? 'Open' : 'Review';
    }

    if (own.value) {
        const card = cardOf(l);

        return card?.inForce === null
            ? 'Add'
            : card?.healthItem
              ? 'Update'
              : 'Renew';
    }

    return l.groups.length && l.row.canEnter
        ? l.groups.includes('missing')
            ? 'Add'
            : 'Renew'
        : null;
};

const opened = ref(false);
const item = ref<CredentialItem | null>(null);
const openLine = (l: Line<Row>) => {
    const card = own.value ? cardOf(l) : null;
    const waiting = waitingOf(l);

    if (card) {
        item.value = {
            ...card,
            person: null,
            workerId: props.credentials.my?.canOpenDocuments
                ? (props.credentials.my.workerId ?? '')
                : '',
        };
    } else if (waiting) {
        item.value = {
            ...waiting,
            inForce: waiting.recorded,
            waiting: {
                ...waiting.new,
                enteredBy: waiting.enteredBy,
                enteredAt: waiting.enteredAt,
            },
        };
    } else {
        router.visit(
            `/hr/records/${l.row.id}?tab=${l.typeId ? 'credentials' : 'employment'}`,
        );

        return;
    }

    opened.value = true;
};
const act = (l: Line<Row>) => {
    const card = own.value ? cardOf(l) : null;

    if (l.groups.includes('waiting') || l.typeId === null) {
        openLine(l);
    } else if (card) {
        openOwn(card);
    } else {
        openFor(l.row, l.typeId, !l.groups.includes('missing'));
    }
};
// One pop-up at a time: the record closes before the next question opens.
const decide = (kind: 'accept' | 'reject') => {
    const waiting = register.value?.waiting.find(
        (w) => w.new.id === item.value?.waiting?.id,
    );
    opened.value = false;

    if (waiting) {
        askDecision(waiting, kind);
    }
};
const renewOwn = () => {
    const card = cards.value.find((c) => c.typeId === item.value?.typeId);
    opened.value = false;

    if (card) {
        openOwn(card);
    }
};
const filtersOpen = ref(false);
const showFiltered = () => {
    applyFilters();
    filtersOpen.value = false;
};
const filterWords = computed(() =>
    dots(
        ...(
            [
                [filters.branch, branchOptions.value],
                [filters.role, roleOptions.value],
                [filters.type, typeOptions.value],
            ] as const
        ).map(
            ([value, options]) =>
                value && options.find((o) => o.value === value)?.label,
        ),
    ),
);

const policies = computed(() =>
    props.credentials.tab === 'settings' ? props.credentials.settings : null,
);
const versions = ref<VersionsView | null>(null);
const showVersions = (
    t: NonNullable<typeof props.credentials.settings>['types'][number],
) => {
    versions.value = {
        label: 'Credential type',
        name: t.name,
        rows: t.versions.map((v) => ({
            id: v.version,
            text: `Version ${v.version}: ${v.name} · warn from ${v.warnFromDays} days · ${roleList(v.roles)} · ${v.by}, ${dateLabel(v.at)}`,
        })),
    };
};
</script>

<template>
    <Head
        :title="
            policies ? 'HR Policies' : own ? 'My credentials' : 'Credentials'
        "
    />
    <!-- Credential types, a page of HR Policies -->
    <template v-if="policies">
        <HrPolicies section="credentials" />
        <div
            class="flex min-w-0 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5"
        >
            <ErrorState
                v-if="errors.credentials && !edit.open && !addOpen"
                :message="errors.credentials"
            />
            <PolicyCard title="Credential types" data-test="credential-types">
                <template #actions
                    ><Button
                        class="min-h-11 sm:min-h-9"
                        data-test="add-type-open"
                        @click="addOpen = true"
                        >Add a credential type</Button
                    ></template
                >
                <EmptyState
                    v-if="!policies.types.length"
                    title="No credential types yet."
                    description="Add the first one. Until then the register is empty and nobody sees warnings."
                />
                <PolicyTable
                    v-else
                    caption="Credential types"
                    stack
                    :heads="['Type', 'Rule', 'Who needs it', '']"
                    :widths="['w-[32%]', '', '', 'w-36']"
                >
                    <tr
                        v-for="t in policies.types"
                        :key="t.typeId"
                        data-test="type-card"
                    >
                        <th scope="row">
                            {{ t.name
                            }}<span
                                class="block text-[12px] font-normal text-muted-foreground"
                                >{{
                                    dots(t.code, !t.isActive && 'Archived')
                                }}</span
                            >
                        </th>
                        <td>
                            {{
                                t.healthItem
                                    ? 'Health item · Done or Not done'
                                    : t.workPermit
                                      ? `Work permit · warn from ${t.warnFromDays} days`
                                      : t.expires
                                        ? `Expires · warn from ${t.warnFromDays} days`
                                        : 'Does not expire'
                            }}
                        </td>
                        <td>{{ roleList(t.roles) }}</td>
                        <td>
                            <Button
                                v-if="t.isActive"
                                type="button"
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Change ${t.name}`"
                                @click="startEdit(t)"
                            >
                                Change
                            </Button>
                            <Button
                                v-else
                                type="button"
                                variant="outline"
                                :class="HR_ROW"
                                :aria-label="`Saved versions of ${t.name}`"
                                @click="showVersions(t)"
                            >
                                Versions ({{ t.versions.length }})
                            </Button>
                        </td>
                    </tr>
                </PolicyTable>
            </PolicyCard>
        </div>
        <PolicyVersionsDialog v-model="versions" />
        <HrFormDialog
            v-model:open="addOpen"
            title="Add a credential type"
            description="For example APC, BLS, ACLS or Hepatitis B vaccination. Nothing counts until you save it."
            :hero="{
                label: 'Credential type',
                value: newType.name.trim() || 'New type',
                detail: newType.code.toUpperCase() || undefined,
            }"
            data-test="add-type-sheet"
        >
            <form
                id="add-type-form"
                class="grid gap-4 sm:grid-cols-2"
                data-test="add-type"
                @submit.prevent="addType(() => (addOpen = false))"
            >
                <ErrorState
                    class="sm:col-span-2"
                    v-if="errors.credentials"
                    :message="errors.credentials"
                />
                <div class="grid content-start gap-1.5">
                    <Label for="type-name">Name *</Label>
                    <Input
                        id="type-name"
                        v-model="newType.name"
                        maxlength="120"
                        class="max-lg:h-11"
                    />
                    <InputError :message="errors.name" />
                </div>
                <div class="grid content-start gap-1.5">
                    <Label for="type-code">Short code *</Label>
                    <Input
                        id="type-code"
                        v-model="newType.code"
                        maxlength="16"
                        class="uppercase max-lg:h-11"
                        autocomplete="off"
                    />
                    <p class="text-xs text-muted-foreground">
                        For example APC. It cannot change later.
                    </p>
                    <InputError :message="errors.code" />
                </div>
                <div class="grid content-start gap-1.5">
                    <Label for="type-health"
                        ><span id="type-health-label"
                            >Health item *</span
                        ></Label
                    >
                    <OperationalSelect
                        id="type-health"
                        labelledby="type-health-label"
                        v-model="newType.health"
                        trigger-class="max-lg:!h-11"
                        label="Health item"
                        :options="yesNo"
                    />
                    <p class="text-xs text-muted-foreground">
                        A health item records only Done or Not done and a date,
                        and is seen only by the person and by managers. It does
                        not expire.
                    </p>
                    <InputError :message="errors.health_item" />
                </div>
                <div
                    v-if="newType.health !== 'yes'"
                    class="grid content-start gap-1.5"
                >
                    <Label for="type-expires"
                        ><span id="type-expires-label">Expires *</span></Label
                    >
                    <OperationalSelect
                        id="type-expires"
                        labelledby="type-expires-label"
                        v-model="newType.expires"
                        trigger-class="max-lg:!h-11"
                        label="Expires"
                        :options="yesNo"
                    />
                    <InputError :message="errors.expires" />
                </div>
                <div
                    v-if="newType.health !== 'yes' && newType.expires === 'yes'"
                    class="grid content-start gap-1.5"
                >
                    <Label for="type-permit"
                        ><span id="type-permit-label"
                            >Work permit *</span
                        ></Label
                    >
                    <OperationalSelect
                        id="type-permit"
                        labelledby="type-permit-label"
                        v-model="newType.permit"
                        trigger-class="max-lg:!h-11"
                        label="Work permit"
                        placeholder="Choose"
                        :options="yesNo"
                    />
                    <p class="text-xs text-muted-foreground">
                        For a foreign worker's permit. Its expiry shows as a
                        warning on the staff file and here. It cannot change
                        later.
                    </p>
                    <InputError :message="errors.work_permit" />
                </div>
                <div
                    v-if="newType.health !== 'yes'"
                    class="grid content-start gap-1.5"
                >
                    <Label for="type-warn"
                        >Warn from (days before expiry) *</Label
                    >
                    <Input
                        id="type-warn"
                        v-model="newType.warn"
                        type="number"
                        min="1"
                        max="365"
                        inputmode="numeric"
                        class="max-lg:h-11"
                    />
                    <InputError :message="errors.warn_from_days" />
                </div>
                <fieldset class="grid gap-x-4 sm:col-span-2 sm:grid-cols-2">
                    <legend class="mb-1 text-sm font-medium">
                        Roles that need it
                    </legend>
                    <label
                        v-for="r in credentials.options.roles"
                        :key="r.value"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-8"
                    >
                        <input
                            v-model="newType.roles"
                            type="checkbox"
                            :value="r.value"
                            class="size-4"
                        />
                        {{ r.label }}
                    </label>
                    <InputError :message="errors.roles" />
                </fieldset>
            </form>
            <p
                v-if="permitMissing"
                id="type-save-missing"
                class="text-xs text-muted-foreground"
            >
                {{ permitMissing }}
            </p>
            <template #foot>
                <Button type="button" variant="outline" @click="addOpen = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="add-type-form"
                    :disabled="newType.processing || permitMissing !== ''"
                    :aria-describedby="
                        permitMissing ? 'type-save-missing' : undefined
                    "
                    data-test="type-save"
                    >{{ newType.processing ? 'Saving…' : 'Save type' }}</Button
                >
            </template>
        </HrFormDialog>
        <HrFormDialog
            v-model:open="edit.open"
            :title="`Change ${edit.type?.name}`"
            description="Saves a new version; earlier versions stay listed. Whether it expires or is a health item cannot change."
            :hero="{
                label: 'Credential type',
                value: edit.name || edit.type?.name,
                detail: edit.type?.code,
            }"
            data-test="type-sheet"
        >
            <form
                id="edit-type-form"
                class="grid gap-4 sm:grid-cols-2"
                @submit.prevent="saveEdit"
            >
                <ErrorState
                    class="sm:col-span-2"
                    v-if="errors.credentials"
                    :message="errors.credentials"
                />
                <div class="grid content-start gap-1.5">
                    <Label for="edit-name">Name *</Label>
                    <Input
                        id="edit-name"
                        v-model="edit.name"
                        maxlength="120"
                        class="max-lg:h-11"
                    />
                    <InputError :message="errors.name" />
                </div>
                <div
                    v-if="!edit.type?.healthItem"
                    class="grid content-start gap-1.5"
                >
                    <Label for="edit-warn"
                        >Warn from (days before expiry) *</Label
                    >
                    <Input
                        id="edit-warn"
                        v-model="edit.warn"
                        type="number"
                        min="1"
                        max="365"
                        inputmode="numeric"
                        class="max-lg:h-11"
                    />
                    <InputError :message="errors.warn_from_days" />
                </div>
                <fieldset class="grid gap-x-4 sm:col-span-2 sm:grid-cols-2">
                    <legend class="mb-1 text-sm font-medium">
                        Roles that need it
                    </legend>
                    <label
                        v-for="r in credentials.options.roles"
                        :key="r.value"
                        class="flex min-h-11 items-center gap-2 text-sm lg:min-h-8"
                    >
                        <input
                            v-model="edit.roles"
                            type="checkbox"
                            :value="r.value"
                            class="size-4"
                        />
                        {{ r.label }}
                    </label>
                </fieldset>
            </form>
            <template v-if="edit.type" #more>
                <button
                    type="button"
                    :class="HR_LINK.blue"
                    @click="
                        showVersions(edit.type);
                        edit.open = false;
                    "
                >
                    Saved versions ({{ edit.type.versions.length }})
                </button>
                <button
                    type="button"
                    :class="HR_LINK.red"
                    @click="
                        archiving = edit.type;
                        edit.open = false;
                    "
                >
                    Archive this type
                </button>
            </template>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="edit.open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="edit-type-form"
                    :disabled="edit.processing"
                    >{{
                        edit.processing ? 'Saving…' : 'Save new version'
                    }}</Button
                >
            </template>
        </HrFormDialog>
        <OperationalConfirmDialog
            :open="permitConfirm"
            title="Save this type as a work permit?"
            description="Its expiry will show as a warning on the staff file, the register and the HR dashboard. Whether it is a work permit cannot change later."
            :hero="{
                label: 'Credential type',
                value: newType.name.trim(),
                detail: 'New type',
            }"
            confirm-label="Save as a work permit"
            processing-label="Saving…"
            :processing="newType.processing"
            :error="errors.work_permit"
            @update:open="(v: boolean) => !v && (permitConfirm = false)"
            @confirm="addType"
        />

        <OperationalConfirmDialog
            :open="archiving !== null"
            title="Archive this credential type?"
            description="It leaves the register and takes no new records. Records already kept stay. It cannot come back; add a new type instead."
            :hero="{
                label: 'Credential type',
                value: archiving?.name,
                detail: 'In the register',
            }"
            destructive
            confirm-label="Archive"
            processing-label="Archiving…"
            :processing="archiveBusy"
            :error="errors.credentials"
            @update:open="(v: boolean) => !v && (archiving = null)"
            @confirm="archiveType"
        />
    </template>
    <template v-else>
        <header
            class="flex flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7"
            data-test="hr-credentials"
        >
            <div class="flex flex-wrap items-start gap-3">
                <div class="mr-auto min-w-0">
                    <h1 class="text-[26px] font-semibold tracking-[-0.02em]">
                        {{ own ? 'My credentials' : 'Credentials' }}
                    </h1>
                    <p class="text-[13px] text-muted-foreground">
                        {{
                            own
                                ? 'Your certificates and permits. Each one is reviewed before it takes effect.'
                                : 'Certificates, work permits and contracts by expiry date. Reminders only; clinical work is not affected.'
                        }}
                    </p>
                </div>
                <Button
                    v-if="!own && credentials.setUp && register?.people.length"
                    class="min-h-11 lg:min-h-9"
                    data-test="enter-record"
                    @click="startEnter"
                    >Add a credential</Button
                >
            </div>
            <HrHubTabs
                hub="people"
                current="credentials"
                :own="own"
                :waiting="register?.summary.waiting"
            />
        </header>
        <div class="flex w-full flex-col gap-4 px-4 py-4 md:px-5 lg:px-7">
            <ErrorState
                v-if="
                    errors.credentials &&
                    !sheet.open &&
                    !opened &&
                    !decision.item
                "
                :message="errors.credentials"
            />
            <p
                v-if="own && credentials.my?.mmc"
                :class="HR_CARD"
                class="flex flex-wrap items-center gap-x-3 gap-y-1 px-[18px] py-3.5 text-[13.5px]"
                data-test="mmc"
            >
                <span class="font-semibold"
                    >MMC{{
                        credentials.my.mmc.number
                            ? ` ${credentials.my.mmc.number}`
                            : ''
                    }}</span
                >
                <span
                    :class="
                        HR_CHIP[
                            credentials.my.mmc.verified
                                ? 'green'
                                : credentials.my.mmc.number
                                  ? 'amber'
                                  : 'grey'
                        ]
                    "
                    >{{
                        credentials.my.mmc.verified
                            ? 'Verified'
                            : credentials.my.mmc.number
                              ? 'Not verified yet'
                              : 'Not entered yet'
                    }}</span
                >
                <span class="text-[12.5px] text-muted-foreground"
                    >The Director updates this.</span
                >
            </p>
            <div
                v-if="!own && lines.length"
                class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5"
                data-test="credential-tiles"
            >
                <div
                    v-for="t in tiles"
                    :key="t.label"
                    :class="HR_CARD"
                    class="px-4 py-3.5"
                >
                    <p class="text-xs text-muted-foreground">{{ t.label }}</p>
                    <p
                        class="text-2xl font-bold tabular-nums"
                        :class="t.value ? INK[t.tone] : ''"
                    >
                        {{ t.value }}
                    </p>
                </div>
            </div>
            <section
                :class="HR_CARD"
                class="flex flex-col gap-3 p-[18px]"
                aria-labelledby="credentials-title"
                :data-test="own ? 'my-credentials' : 'credentials-register'"
            >
                <div class="flex flex-wrap items-start gap-x-3 gap-y-2">
                    <div class="mr-auto min-w-0">
                        <h2 id="credentials-title" :class="HR_H2">
                            {{
                                own
                                    ? 'Certificates and permits'
                                    : 'Certificates, permits and contracts'
                            }}
                        </h2>
                        <p
                            v-if="lines.length"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            {{
                                own
                                    ? 'Select a row to view the details.'
                                    : 'Select a row to view the staff file.'
                            }}
                        </p>
                    </div>
                    <template v-if="!own && credentials.setUp">
                        <Button
                            variant="outline"
                            class="min-h-11 lg:min-h-9"
                            data-test="credential-sort"
                            @click="
                                sortBy = sortBy === 'name' ? 'soonest' : 'name'
                            "
                            >Sort:
                            {{
                                sortBy === 'name' ? 'Name' : 'Expiry date'
                            }}</Button
                        >
                        <Button
                            variant="outline"
                            class="min-h-11 lg:min-h-9"
                            aria-haspopup="dialog"
                            data-test="register-filters-toggle"
                            @click="filtersOpen = true"
                            >More filters<span v-if="filtered" class="sr-only">
                                (on)</span
                            ></Button
                        >
                        <button
                            v-if="filtered"
                            type="button"
                            :class="HR_LINK.blue"
                            class="lg:min-h-9"
                            @click="clearFilters"
                        >
                            Clear
                        </button>
                    </template>
                </div>
                <EmptyState
                    v-if="own && !credentials.my?.hasFile"
                    title="HR has not opened your staff file yet."
                    description="When they do, your certificates appear here."
                />
                <EmptyState
                    v-else-if="!credentials.setUp"
                    title="Credentials are not set up yet."
                    description="HR adds the credential types first, in HR Policies."
                />
                <EmptyState
                    v-else-if="own && !lines.length"
                    title="Your role needs no credentials."
                    description="If HR adds one your role needs, it appears here."
                />
                <template v-else>
                    <PolicyTabs
                        v-if="!own"
                        v-model="pill"
                        :options="pills"
                        label="Credentials by status"
                        remember="hr-credentials"
                        data-test="register-pills"
                    />
                    <EmptyState
                        v-if="!shown.length"
                        :title="
                            register?.total === 0
                                ? 'No staff files yet.'
                                : 'Nothing here.'
                        "
                        :description="
                            filtered ? 'Try another filter, or clear them.' : ''
                        "
                    />
                    <OperationalTable
                        v-else
                        label="Credentials"
                        :columns="own ? 5 : 6"
                        fit
                        min-width="820px"
                        :class="HR_TABLE"
                    >
                        <template #head>
                            <tr>
                                <th v-if="!own" scope="col">Staff</th>
                                <th scope="col">Document</th>
                                <th scope="col">Expiry date</th>
                                <th scope="col">Days remaining</th>
                                <th scope="col">Status</th>
                                <th scope="col">
                                    <span class="sr-only">Action</span>
                                </th>
                            </tr>
                        </template>
                        <template #body>
                            <tr
                                v-for="l in shown"
                                :key="l.key"
                                class="cursor-pointer"
                                data-test="register-row"
                                @click="openLine(l)"
                            >
                                <td v-if="!own">
                                    <button
                                        type="button"
                                        class="cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        @click.stop="openLine(l)"
                                    >
                                        {{ l.row.name }}
                                    </button>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ under(l.row) }}</span
                                    >
                                </td>
                                <td>
                                    <button
                                        v-if="own"
                                        type="button"
                                        class="cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                        @click.stop="openLine(l)"
                                    >
                                        {{ l.what }}
                                    </button>
                                    <template v-else>{{ l.what }}</template>
                                    <span
                                        v-if="own && note(l)"
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ note(l) }}</span
                                    >
                                </td>
                                <td>
                                    <span
                                        v-if="l.endsOn"
                                        :class="HR_CHIP[endTone(l)]"
                                        >{{ hrDate(l.endsOn) }}</span
                                    ><template v-else>–</template>
                                </td>
                                <td>
                                    <span
                                        v-if="l.daysLeft !== null"
                                        class="flex items-center gap-2.5"
                                        ><span
                                            aria-hidden="true"
                                            class="hidden h-1.5 w-16 shrink-0 overflow-hidden rounded-full bg-muted xl:block"
                                            ><span
                                                class="block h-full rounded-full bg-current"
                                                :class="INK[endTone(l)]"
                                                :style="{
                                                    width: `${Math.max(4, Math.min(100, Math.round((l.daysLeft / 365) * 100)))}%`,
                                                }" /></span
                                        ><span
                                            class="font-bold tabular-nums xl:whitespace-nowrap"
                                            :class="INK[endTone(l)]"
                                            >{{
                                                daysLeftWords(l.daysLeft)
                                            }}</span
                                        ></span
                                    ><template v-else>{{
                                        l.groups.length ? '–' : 'No expiry date'
                                    }}</template>
                                </td>
                                <td>
                                    <span :class="HR_CHIP[l.status.tone]">{{
                                        l.status.text
                                    }}</span>
                                </td>
                                <td class="text-right">
                                    <Button
                                        v-if="action(l)"
                                        :variant="
                                            action(l) === 'Review'
                                                ? 'default'
                                                : 'outline'
                                        "
                                        :class="HR_ROW"
                                        @click.stop="act(l)"
                                        >{{ action(l)
                                        }}<span class="sr-only">
                                            {{ l.what }}
                                            {{
                                                own ? '' : `for ${l.row.name}`
                                            }}</span
                                        ></Button
                                    >
                                </td>
                            </tr>
                        </template>
                    </OperationalTable>
                </template>
            </section>
        </div>

        <CredentialDialog
            v-if="item"
            v-model:open="opened"
            :item="item"
            @accept="decide('accept')"
            @reject="decide('reject')"
            @renew="renewOwn"
        />
        <RecordSheet
            v-model:open="sheet.open"
            :type="sheet.type"
            :url="sheet.url"
            :renewing="sheet.renewing"
            :person="sheet.person"
        >
            <template v-if="enter.picking && !own" #pick>
                <div class="grid items-start gap-3 sm:grid-cols-2">
                    <div class="grid gap-1.5">
                        <Label for="enter-person"
                            ><span id="enter-person-label">Staff *</span></Label
                        >
                        <OperationalSelect
                            id="enter-person"
                            labelledby="enter-person-label"
                            v-model="enter.workerId"
                            trigger-class="max-lg:!h-11"
                            label="Staff"
                            placeholder="Choose the person"
                            :options="peopleOptions"
                        />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="enter-type"
                            ><span id="enter-type-label"
                                >Credential *</span
                            ></Label
                        >
                        <OperationalSelect
                            id="enter-type"
                            labelledby="enter-type-label"
                            v-model="enter.typeId"
                            trigger-class="max-lg:!h-11"
                            label="Credential"
                            placeholder="Choose the credential"
                            :options="enterTypeOptions"
                        />
                    </div>
                </div>
            </template>
        </RecordSheet>

        <HrFormDialog
            v-if="register"
            v-model:open="filtersOpen"
            title="More filters"
            :hero="{
                label: 'Credentials',
                value: filterWords || 'Everyone',
                detail: 'Shown in the list',
            }"
            width="sm:max-w-[480px]"
            data-test="register-filters"
        >
            <form
                id="register-filters"
                class="grid gap-4"
                @submit.prevent="showFiltered"
            >
                <div class="grid gap-1.5">
                    <Label for="register-branch"
                        ><span id="register-branch-label">Branch</span></Label
                    >
                    <OperationalSelect
                        id="register-branch"
                        labelledby="register-branch-label"
                        v-model="filters.branch"
                        trigger-class="max-lg:!h-11"
                        label="Branch"
                        :options="branchOptions"
                    />
                </div>
                <div class="grid gap-1.5">
                    <Label for="register-role"
                        ><span id="register-role-label">Role</span></Label
                    >
                    <OperationalSelect
                        id="register-role"
                        labelledby="register-role-label"
                        v-model="filters.role"
                        trigger-class="max-lg:!h-11"
                        label="Role"
                        :options="roleOptions"
                    />
                </div>
                <div class="grid gap-1.5">
                    <Label for="register-type"
                        ><span id="register-type-label">Credential</span></Label
                    >
                    <OperationalSelect
                        id="register-type"
                        labelledby="register-type-label"
                        v-model="filters.type"
                        trigger-class="max-lg:!h-11"
                        label="Credential"
                        :options="typeOptions"
                    />
                </div>
            </form>
            <template #foot>
                <Button
                    type="button"
                    variant="outline"
                    @click="filtersOpen = false"
                    >Cancel</Button
                >
                <Button type="submit" form="register-filters">Show</Button>
            </template>
        </HrFormDialog>

        <OperationalConfirmDialog
            :open="decision.item !== null"
            :title="
                decision.kind === 'accept'
                    ? 'Accept this record?'
                    : 'Reject this record?'
            "
            :description="
                decision.kind === 'accept'
                    ? decision.item?.recorded
                        ? 'It replaces the current record.'
                        : 'It takes effect now.'
                    : 'The rejection is kept with its reason.'
            "
            :hero="{
                label: 'Credential',
                value: decision.item?.name,
                detail: decision.item?.person,
            }"
            :destructive="decision.kind === 'reject'"
            :confirm-label="decision.kind === 'accept' ? 'Accept' : 'Reject'"
            :processing-label="
                decision.kind === 'accept' ? 'Accepting…' : 'Rejecting…'
            "
            :processing="decision.processing"
            :error="errors.reason ?? errors.credentials"
            @update:open="(v: boolean) => !v && (decision.item = null)"
            @confirm="sendDecision"
        >
            <div v-if="decision.kind === 'reject'" class="grid gap-1.5">
                <Label for="reject-reason"
                    ><span id="reject-reason-label"
                        >Why it is rejected *</span
                    ></Label
                >
                <OperationalSelect
                    id="reject-reason"
                    labelledby="reject-reason-label"
                    v-model="decision.reason"
                    trigger-class="max-lg:!h-11"
                    label="Why it is rejected"
                    placeholder="Choose a reason"
                    :options="credentials.options.rejectReasons"
                    :invalid="!!errors.reason"
                />
            </div>
        </OperationalConfirmDialog>
    </template>
</template>

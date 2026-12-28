<script setup lang="ts">
// HR-5c /hr/sops: SOPs to read (everyone) and the SOP list with who has not acknowledged (Director, HR Manager).
// HR-PLAN 12.2 and 12.6, with Daniel's early look folded in.
import { Head } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import InfoDisclosure from '@/components/hr/InfoDisclosure.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTabs } from '@/components/ui/tabs';
import { useSopsPage } from '@/composables/hr/useSopsPage';
import type { ManagedSop, SopsPageProps } from '@/composables/hr/useSopsPage';
import { openRow } from '@/composables/useRowLink';

const props = defineProps<SopsPageProps>();

const {
    errors,
    failure,
    tabs,
    selectTab,
    shownTab,
    openUrl,
    markOpened,
    isOpened,
    ack,
    acknowledge,
    form,
    startPublish,
    startVersion,
    onFile,
    sendForm,
    withdrawing,
    withdrawBusy,
    askWithdraw,
    withdraw,
    active,
    withdrawn,
} = useSopsPage(props);

// Clean Look: SOPs are a list with one SOP open beside it. Selection is browser-only; Open, acknowledge, new version and
// withdraw use the same routes and dialogs. When the chosen SOP is gone, the first one opens.
const selectedMyId = ref<string | number | null>(null);
const selectedMyList = computed(() => {
    const rows = props.sops.my ?? [];
    const chosen =
        rows.find((m) => m.versionId === selectedMyId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});
const selectedActiveId = ref<string | number | null>(null);
const selectedActiveList = computed(() => {
    const rows = active.value;
    const chosen = rows.find((m) => m.id === selectedActiveId.value) ?? rows[0];

    return chosen ? [chosen] : [];
});

// Page review 94 (owner, 9 Dec 2026, layout C): the publish form lives in a side sheet opened by "+ Publish an SOP" or
// "New version"; it closes after a successful publish (the composable then readies a new SOP).
const sheetOpen = ref(false);
const openPublish = () => {
    startPublish();
    sheetOpen.value = true;
};
const openVersion = (sop: ManagedSop) => {
    startVersion(sop);
    sheetOpen.value = true;
};
watch(
    () => form.processing,
    (now, was) => {
        const refused =
            failure.value ||
            errors.value.title ||
            errors.value.file ||
            errors.value.roles;

        if (was && !now && !refused) {
            sheetOpen.value = false;
        }
    },
);
const fileInput = ref<InstanceType<typeof FileChooseButton> | null>(null);
const fileStatus = computed(() => form.file?.name ?? 'No file chosen');
watch(
    () => form.file,
    (file) => {
        if (!file) {
            fileInput.value?.clear();
        }
    },
);
// The section tabs keep the page mounted (smooth pill), so the publish form is readied whenever Manage opens.
watch(
    () => props.sops.tab,
    (tab) => {
        if (tab === 'manage' && props.sops.canManage) {
            startPublish();
        }
    },
    { immediate: true },
);
const toggleRole = (value: string) => {
    const at = form.roles.indexOf(value);

    if (at === -1) {
        form.roles.push(value);
    } else {
        form.roles.splice(at, 1);
    }
};

// Who hasn't acknowledged, filtered by branch with pill tabs (layout C). Resets when another SOP is chosen.
const branchFilter = ref('all');
watch(
    () => selectedActiveList.value[0]?.id,
    () => (branchFilter.value = 'all'),
);
const branchOf = (person: ManagedSop['notYet'][number]) =>
    person.branch ?? 'No branch';
const branchTabs = (sop: ManagedSop) => {
    const counts = new Map<string, number>();

    for (const person of sop.notYet) {
        counts.set(branchOf(person), (counts.get(branchOf(person)) ?? 0) + 1);
    }

    return [
        { value: 'all', label: 'All', count: sop.notYet.length },
        ...[...counts.entries()]
            .sort(([a], [b]) => a.localeCompare(b))
            .map(([branch, count]) => ({
                value: branch,
                label: branch,
                count,
            })),
    ];
};
const notYetShown = (sop: ManagedSop) =>
    branchFilter.value === 'all'
        ? sop.notYet
        : sop.notYet.filter((p) => branchOf(p) === branchFilter.value);
// A withdrawn SOP opens its PDF from anywhere in the row, the same recorded route as its Open link.
const openPdf = (versionId: string) => () =>
    window.location.assign(openUrl(versionId));

const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
const TONE = {
    ok: 'bg-success-wash text-success',
    todo: 'bg-[rgba(0,122,255,0.12)] text-primary dark:bg-[rgba(10,132,255,0.22)]',
} as const;
const rowClass = (on: boolean) =>
    `flex min-h-[52px] w-full items-center gap-2.5 rounded-xl py-1.5 pr-2.5 pl-4 text-left transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'row-chosen' : 'hover:bg-muted/60'}`;
const card = 'rounded-[26px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const blueCard =
    'rounded-[26px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]';
const count =
    'rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums';
const pill =
    'inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8';
const ghost =
    'inline-flex min-h-[38px] cursor-pointer items-center justify-center rounded-full bg-card px-3.5 text-[13px] font-semibold text-foreground ring-1 ring-foreground/[0.14] hover:bg-accent disabled:opacity-50 max-lg:min-h-11';
const percent = (done: number, all: number) =>
    all > 0 ? Math.round((done / all) * 100) : 0;
const helpfulTips = [
    'Opening an SOP is recorded. "I have read and understood" works only after the person has opened it.',
    'A new file is a new version: everyone it is for reads it again.',
    'Withdrawing keeps every version and acknowledgement.',
];
</script>

<template>
    <Head title="Standard Operating Procedures" />
    <div
        class="flex min-w-0 flex-1 flex-col pt-4 text-[14px] leading-[1.45]"
        data-test="hr-sops"
    >
        <!-- Notices hub (owner, 9 Dec 2026): the same page header as Letters and Messages, so the hub tabs stay put. -->
        <PageHeader eyebrow="Human Capital" title="SOPs" class="mx-5">
            <template v-if="tabs.length > 1" #actions>
                <nav
                    aria-label="SOP sections"
                    class="relative inline-flex max-w-full items-center gap-0.5 overflow-x-auto rounded-full bg-muted p-1 lg:flex-wrap"
                >
                    <SlidingPill remember="hr-sops-tabs" />
                    <button
                        v-for="t in tabs"
                        :key="t.value"
                        type="button"
                        :aria-pressed="shownTab === t.value"
                        :class="[
                            pill,
                            'shrink-0',
                            shownTab === t.value
                                ? 'font-semibold text-foreground'
                                : '',
                        ]"
                        @click="selectTab(t.value)"
                    >
                        {{ t.label }}
                    </button>
                </nav>
            </template>
        </PageHeader>
        <!-- Owner, 9 Dec 2026: the branch line sits right under the title; the hub tabs follow, as on Collect and close. -->
        <div class="mx-5 mt-3">
            <HrHubTabs hub="notices" current="sops" />
        </div>
        <div class="mx-5 mt-2 flex flex-wrap items-center gap-x-3 gap-y-2">
            <p class="text-[13px] text-muted-foreground">
                A new file is a new version, read again by everyone it is for.
            </p>
            <SyntheticNote />
            <button
                v-if="sops.tab === 'manage' && sops.manage"
                type="button"
                class="ml-auto inline-flex min-h-[38px] cursor-pointer items-center justify-center rounded-full bg-primary px-4 text-[13px] font-semibold text-primary-foreground hover:bg-primary/90 max-lg:min-h-11"
                data-test="sop-publish-open"
                @click="openPublish"
            >
                + Publish an SOP
            </button>
        </div>

        <ErrorState
            v-if="failure && !sheetOpen && !withdrawing"
            class="mx-5 mt-3"
            :message="failure"
        />

        <!-- SOPs to read -->
        <div
            v-if="sops.tab === 'my' && sops.my"
            class="grid items-start gap-4 px-5 pt-4 pb-5 lg:grid-cols-[20rem_minmax(0,1fr)]"
            data-test="my-sops"
        >
            <aside class="flex min-w-0 flex-col gap-3">
                <section
                    aria-labelledby="h-list"
                    :class="[card, 'flex flex-col gap-0.5 p-3']"
                >
                    <div class="flex items-center justify-between px-2 pb-2">
                        <h2
                            id="h-list"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            SOPs to read
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >for your role</span
                        >
                    </div>
                    <EmptyState
                        v-if="!sops.my.length"
                        title="No SOPs for your role yet."
                        description="When HR publishes one for your role, it appears here."
                    />
                    <ul
                        v-else
                        class="flex flex-col gap-0.5"
                        data-test="my-sop-list"
                        aria-label="SOPs to read"
                    >
                        <li v-for="m in sops.my" :key="m.versionId">
                            <button
                                type="button"
                                :class="
                                    rowClass(
                                        selectedMyList[0]?.versionId ===
                                            m.versionId,
                                    )
                                "
                                :aria-pressed="
                                    selectedMyList[0]?.versionId === m.versionId
                                "
                                @click="selectedMyId = m.versionId"
                            >
                                <span class="min-w-0 flex-1 text-left"
                                    ><span
                                        class="block"
                                        :class="
                                            selectedMyList[0]?.versionId ===
                                            m.versionId
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ m.title }}</span
                                    ><span class="text-xs text-muted-foreground"
                                        >Version {{ m.version
                                        }}<template v-if="m.publishedOn">
                                            · {{ m.publishedOn }}</template
                                        ></span
                                    ></span
                                >
                                <span
                                    :class="[
                                        chip,
                                        m.acknowledgedOn ? TONE.ok : TONE.todo,
                                    ]"
                                    >{{
                                        m.acknowledgedOn ? 'Read' : 'To read'
                                    }}</span
                                >
                            </button>
                        </li>
                    </ul>
                </section>
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <template v-for="sop in selectedMyList" :key="sop.versionId">
                    <section
                        :class="[blueCard, 'flex flex-col gap-2.5 p-5']"
                        :aria-labelledby="`sop-${sop.versionId}`"
                        data-test="sop-card"
                    >
                        <div class="flex flex-wrap items-start gap-3">
                            <span class="min-w-[220px] flex-1"
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    >Version {{ sop.version }} · published
                                    {{ sop.publishedOn }}</span
                                >
                                <h2
                                    :id="`sop-${sop.versionId}`"
                                    class="text-[20px] font-semibold tracking-[-0.02em] break-words"
                                >
                                    {{ sop.title }}
                                </h2></span
                            >
                            <a
                                :href="openUrl(sop.versionId)"
                                :class="ghost"
                                :aria-label="`Open ${sop.title}, version ${sop.version} (PDF)`"
                                data-test="sop-open"
                                @click="markOpened(sop.versionId)"
                                >Open</a
                            >
                        </div>
                        <p
                            v-if="!sop.acknowledgedOn && sop.earlier"
                            class="text-sm"
                            data-test="sop-new-version"
                        >
                            Version {{ sop.version }} is new. Please read it
                            again.
                            <span class="text-muted-foreground"
                                >You acknowledged version
                                {{ sop.earlier.version }} on
                                {{ sop.earlier.on }}.</span
                            >
                        </p>
                    </section>
                    <section :class="[card, 'flex flex-col gap-2.5 p-5']">
                        <InfoDisclosure
                            title="Your acknowledgement"
                            data-test="sop-your-acknowledgement"
                        >
                            <ul class="list-disc space-y-1 pl-5">
                                <li>
                                    Open an SOP to read it. Opening is recorded.
                                    Then press I have read and understood.
                                </li>
                                <li>You acknowledge once for each version.</li>
                                <li>
                                    A new file is a new version, read again by
                                    everyone it is for.
                                </li>
                                <li>
                                    Withdrawing an SOP keeps every version and
                                    acknowledgement.
                                </li>
                            </ul>
                        </InfoDisclosure>
                        <p
                            v-if="sop.acknowledgedOn"
                            class="text-sm text-muted-foreground"
                        >
                            Acknowledged on {{ sop.acknowledgedOn }}.
                        </p>
                        <template v-else>
                            <button
                                type="button"
                                role="checkbox"
                                aria-checked="false"
                                class="flex min-h-12 cursor-pointer items-center justify-center gap-2.5 rounded-full bg-primary px-5 text-[15px] font-semibold text-primary-foreground disabled:opacity-50"
                                :disabled="
                                    !isOpened(sop) ||
                                    (ack.processing &&
                                        ack.versionId === sop.versionId)
                                "
                                :aria-describedby="
                                    isOpened(sop)
                                        ? undefined
                                        : `hint-${sop.versionId}`
                                "
                                data-test="sop-acknowledge"
                                @click="acknowledge(sop)"
                            >
                                {{
                                    ack.processing &&
                                    ack.versionId === sop.versionId
                                        ? 'Saving…'
                                        : 'I have read and understood'
                                }}
                            </button>
                            <span
                                v-if="!isOpened(sop)"
                                :id="`hint-${sop.versionId}`"
                                class="text-sm text-muted-foreground"
                                >Open the SOP first.</span
                            >
                        </template>
                    </section>
                </template>
            </main>
        </div>

        <!-- All SOPs (Director, HR Manager) -->
        <div
            v-if="sops.tab === 'manage' && sops.manage"
            class="grid items-start gap-4 px-5 pt-4 pb-5 lg:grid-cols-[20rem_minmax(0,1fr)]"
            data-test="manage-sops"
        >
            <aside class="flex min-w-0 flex-col gap-3">
                <section
                    aria-labelledby="h-list"
                    :class="[card, 'flex flex-col gap-0.5 p-3']"
                >
                    <div class="flex items-center justify-between px-2 pb-2">
                        <h2
                            id="h-list"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Published SOPs
                        </h2>
                        <span :class="count">{{ active.length }}</span>
                    </div>
                    <EmptyState
                        v-if="!active.length"
                        title="No SOPs published yet."
                        description="Publish an SOP as a PDF and choose the roles that must read it."
                    />
                    <ul
                        v-else
                        class="flex flex-col gap-0.5"
                        data-test="managed-sop-list"
                        aria-label="Published SOPs"
                    >
                        <li v-for="m in active" :key="m.id">
                            <button
                                type="button"
                                :class="
                                    rowClass(selectedActiveList[0]?.id === m.id)
                                "
                                :aria-pressed="
                                    selectedActiveList[0]?.id === m.id
                                "
                                @click="selectedActiveId = m.id"
                            >
                                <span class="min-w-0 flex-1 text-left"
                                    ><span
                                        class="block"
                                        :class="
                                            selectedActiveList[0]?.id === m.id
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ m.title }}</span
                                    ><span class="text-xs text-muted-foreground"
                                        >Version {{ m.version
                                        }}<template v-if="m.publishedOn">
                                            · {{ m.publishedOn }}</template
                                        ></span
                                    ><span class="mt-1 flex items-center gap-2"
                                        ><span
                                            class="h-[5px] flex-1 overflow-hidden rounded-full bg-muted"
                                            ><span
                                                class="block h-full rounded-full bg-primary"
                                                :style="{
                                                    width: `${percent(m.acknowledged, m.audience)}%`,
                                                }"
                                            ></span></span
                                        ><span
                                            class="text-xs whitespace-nowrap text-muted-foreground tabular-nums"
                                            >{{ m.acknowledged }}/{{
                                                m.audience
                                            }}</span
                                        ></span
                                    ></span
                                >
                            </button>
                        </li>
                    </ul>
                </section>
                <HelpfulInfo
                    class="max-lg:hidden"
                    about="SOPs staff must read and acknowledge, by role."
                    :tips="helpfulTips"
                />
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <template v-for="sop in selectedActiveList" :key="sop.id">
                    <section
                        :class="[blueCard, 'flex flex-col gap-3 p-5']"
                        :aria-labelledby="`manage-${sop.id}`"
                        data-test="managed-sop"
                    >
                        <div class="flex flex-wrap items-start gap-4">
                            <span class="min-w-[220px] flex-1"
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    >For {{ sop.roles.join(', ') }}</span
                                >
                                <h2
                                    :id="`manage-${sop.id}`"
                                    class="text-[20px] font-semibold tracking-[-0.02em] break-words"
                                >
                                    {{ sop.title }}
                                </h2></span
                            >
                            <span class="sm:text-right" data-test="sop-percent"
                                ><span
                                    class="block text-[26px] leading-none font-semibold tracking-[-0.02em] tabular-nums"
                                    >{{
                                        percent(sop.acknowledged, sop.audience)
                                    }}%</span
                                ><span
                                    class="mt-1 block text-[12.5px] text-muted-foreground tabular-nums"
                                    data-test="sop-count"
                                    >{{ sop.acknowledged }} of
                                    {{ sop.audience }} acknowledged</span
                                ></span
                            >
                        </div>
                        <span
                            class="block h-[6px] overflow-hidden rounded-full bg-card/70"
                            aria-hidden="true"
                            ><span
                                class="block h-full rounded-full bg-primary"
                                :style="{
                                    width: `${percent(sop.acknowledged, sop.audience)}%`,
                                }"
                            ></span
                        ></span>
                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-2"
                        >
                            <span class="text-[12.5px] text-muted-foreground"
                                >Versions</span
                            >
                            <ol
                                class="flex min-w-0 flex-1 flex-wrap items-center gap-x-3 gap-y-1"
                                data-test="sop-versions"
                            >
                                <li
                                    v-for="v in sop.versions"
                                    :key="v.versionId"
                                    class="flex items-center gap-1.5"
                                >
                                    <span
                                        class="size-2 rounded-full"
                                        :class="
                                            v.version === sop.version
                                                ? 'bg-primary'
                                                : 'bg-muted-foreground/40'
                                        "
                                        aria-hidden="true"
                                    /><a
                                        :href="openUrl(v.versionId)"
                                        class="inline-flex min-h-11 items-center text-[13px] underline-offset-4 hover:underline lg:min-h-0"
                                        :aria-label="`Open version ${v.version} (PDF)`"
                                        >Version {{ v.version }} ·
                                        {{ v.publishedOn }}</a
                                    >
                                </li>
                            </ol>
                            <div class="flex flex-wrap gap-2">
                                <a
                                    v-if="sop.versionId"
                                    :href="openUrl(sop.versionId)"
                                    :class="ghost"
                                    :aria-label="`Open ${sop.title}, version ${sop.version} (PDF)`"
                                    >Open PDF</a
                                >
                                <button
                                    type="button"
                                    :class="ghost"
                                    data-test="sop-new-version-button"
                                    @click="openVersion(sop)"
                                >
                                    New version
                                </button>
                                <button
                                    type="button"
                                    :class="ghost"
                                    @click="askWithdraw(sop)"
                                >
                                    Withdraw
                                </button>
                            </div>
                        </div>
                    </section>
                    <section
                        :class="[card, 'flex flex-col gap-3 p-5']"
                        :aria-labelledby="`notyet-${sop.id}`"
                    >
                        <div class="flex flex-wrap items-baseline gap-2.5">
                            <h3
                                :id="`notyet-${sop.id}`"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Who hasn't acknowledged version
                                {{ sop.version }} · {{ sop.notYet.length }}
                            </h3>
                            <span class="text-[12.5px] text-muted-foreground"
                                >Plain list, no ranking. They see it under SOPs
                                to read.</span
                            >
                        </div>
                        <p
                            v-if="!sop.notYet.length"
                            class="py-2 text-sm text-muted-foreground"
                        >
                            Everyone it is for has acknowledged it.
                        </p>
                        <template v-else>
                            <OperationalTabs
                                v-model="branchFilter"
                                :tabs="branchTabs(sop)"
                                label="Who hasn't acknowledged, by branch"
                                variant="pill"
                                wrap
                            />
                            <ul
                                class="grid gap-x-6 sm:grid-cols-2"
                                data-test="sop-not-yet"
                            >
                                <li
                                    v-for="p in notYetShown(sop)"
                                    :key="p.name + p.role"
                                    class="flex min-h-11 flex-col justify-center border-b border-border/60 py-2"
                                >
                                    <span class="font-medium">{{ p.name }}</span
                                    ><span class="text-xs text-muted-foreground"
                                        >{{ p.role
                                        }}<template v-if="p.branch">
                                            · {{ p.branch }}</template
                                        ></span
                                    >
                                </li>
                            </ul>
                        </template>
                    </section>
                </template>
                <section
                    v-if="withdrawn.length"
                    aria-labelledby="withdrawn-title"
                    :class="[card, 'flex flex-col gap-2 p-5']"
                >
                    <h2 id="withdrawn-title" class="text-[15px] font-semibold">
                        Withdrawn
                    </h2>
                    <ul class="flex flex-col gap-0.5 text-sm">
                        <li
                            v-for="sop in withdrawn"
                            :key="sop.id"
                            class="flex flex-wrap items-center justify-between gap-2 rounded-xl px-2.5 py-2.5"
                            :class="
                                sop.versionId &&
                                'cursor-pointer transition-colors hover:bg-muted/60'
                            "
                            @click="
                                openRow(
                                    $event,
                                    sop.versionId
                                        ? openPdf(sop.versionId)
                                        : null,
                                )
                            "
                        >
                            <span class="min-w-0"
                                >{{ sop.title }} · version {{ sop.version }} ·
                                withdrawn {{ sop.withdrawnOn }} by
                                {{ sop.withdrawnBy }}. Its acknowledgements are
                                kept.</span
                            >
                            <a
                                v-if="sop.versionId"
                                :href="openUrl(sop.versionId)"
                                class="inline-flex min-h-11 items-center underline underline-offset-4 lg:min-h-0"
                                :aria-label="`Open ${sop.title}, version ${sop.version} (PDF)`"
                                >Open</a
                            >
                        </li>
                    </ul>
                </section>
                <HelpfulInfo
                    class="lg:hidden"
                    about="SOPs staff must read and acknowledge, by role."
                    :tips="helpfulTips"
                />
            </main>
        </div>

        <!-- Publish an SOP or a new version: one side sheet. -->
        <Sheet v-model:open="sheetOpen">
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-xl"
                data-test="sop-publish-sheet"
            >
                <SheetHeader>
                    <SheetTitle id="h-pub">{{
                        form.sop
                            ? `New version of ${form.sop.title}`
                            : 'Publish an SOP'
                    }}</SheetTitle>
                    <SheetDescription>{{
                        form.sop
                            ? `Version ${form.sop.version + 1}. Earlier versions and acknowledgements stay. Everyone it is for reads it again.`
                            : 'Everyone in the roles you choose sees it under SOPs to read.'
                    }}</SheetDescription>
                </SheetHeader>
                <form
                    id="sop-form"
                    class="flex flex-col gap-4 px-4 pb-6"
                    data-test="sop-sheet"
                    @submit.prevent="sendForm"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div class="grid gap-1.5">
                        <Label for="sop-title">Title *</Label>
                        <Input
                            id="sop-title"
                            v-model="form.title"
                            maxlength="120"
                            class="min-h-11"
                            :aria-invalid="!!errors.title"
                        />
                        <InputError :message="errors.title" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="sop-file"
                            >PDF file *
                            <span class="font-normal text-muted-foreground"
                                >· up to {{ sops.options.maxMb }} MB</span
                            ></Label
                        >
                        <FileChooseButton
                            id="sop-file"
                            ref="fileInput"
                            accept="application/pdf"
                            label="Choose PDF"
                            :status="fileStatus"
                            status-id="sop-file-name"
                            aria-describedby="sop-file-help"
                            @change="onFile"
                        />
                        <p
                            id="sop-file-help"
                            class="text-xs text-muted-foreground"
                        >
                            PDF only, up to {{ sops.options.maxMb }} MB.
                        </p>
                        <InputError :message="errors.file" />
                    </div>
                    <fieldset class="flex flex-col gap-1.5">
                        <legend class="pb-1.5 text-[13px] font-medium">
                            Roles that must read it *
                        </legend>
                        <div class="flex flex-wrap gap-2">
                            <button
                                v-for="r in sops.options.roles"
                                :key="r.value"
                                type="button"
                                role="checkbox"
                                :aria-checked="form.roles.includes(r.value)"
                                class="inline-flex min-h-10 cursor-pointer items-center gap-1.5 rounded-full px-3.5 text-sm font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
                                :class="
                                    form.roles.includes(r.value)
                                        ? 'bg-[rgba(0,122,255,0.14)] text-primary dark:bg-[rgba(10,132,255,0.24)]'
                                        : 'bg-muted/60 hover:bg-muted'
                                "
                                @click="toggleRole(r.value)"
                            >
                                <span
                                    v-if="form.roles.includes(r.value)"
                                    aria-hidden="true"
                                    >✓</span
                                >{{ r.label }}
                            </button>
                        </div>
                        <InputError :message="errors.roles" />
                    </fieldset>
                    <p class="text-xs text-muted-foreground">
                        "I have read and understood" becomes possible only after
                        the person has opened the SOP. Opens and
                        acknowledgements are kept for good.
                    </p>
                    <button
                        type="submit"
                        class="min-h-12 cursor-pointer rounded-full bg-primary text-[15px] font-semibold text-primary-foreground disabled:opacity-50"
                        :disabled="form.processing"
                        data-test="sop-save"
                    >
                        {{
                            form.processing
                                ? 'Publishing…'
                                : form.sop
                                  ? 'Publish new version'
                                  : 'Publish SOP'
                        }}
                    </button>
                </form>
            </SheetContent>
        </Sheet>

        <OperationalConfirmDialog
            :open="withdrawing !== null"
            title="Withdraw this SOP?"
            description="It leaves everyone's SOPs to read. Its versions and acknowledgements are kept. It cannot come back; publish a new SOP instead."
            :hero="{
                label: 'SOP',
                value: withdrawing?.title,
                detail: 'Published',
            }"
            destructive
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            :processing="withdrawBusy"
            :error="failure"
            @update:open="(v: boolean) => !v && (withdrawing = null)"
            @confirm="withdraw"
        />
    </div>
</template>

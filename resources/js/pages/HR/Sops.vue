<script setup lang="ts">
// HR-5c /hr/sops: SOPs to read (everyone) and the SOP list with who has not acknowledged (Director, HR Manager).
// HR-PLAN 12.2 and 12.6, with Daniel's early look folded in.
import { Head } from '@inertiajs/vue3';
import { computed, onMounted, ref, watch } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import InfoDisclosure from '@/components/hr/InfoDisclosure.vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { useSopsPage } from '@/composables/hr/useSopsPage';
import type { SopsPageProps } from '@/composables/hr/useSopsPage';

const props = defineProps<SopsPageProps>();

const {
    errors,
    failure,
    tabs,
    selectTab,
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

// Demo port: the publish form is a card in the right column, ready on the All SOPs tab; it goes back to a new SOP after a
// publish. Choosing "New version" fills it from the SOP, as the old sheet did.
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
onMounted(() => {
    if (props.sops.tab === 'manage' && props.sops.canManage) {
        startPublish();
    }
});
const toggleRole = (value: string) => {
    const at = form.roles.indexOf(value);

    if (at === -1) {
        form.roles.push(value);
    } else {
        form.roles.splice(at, 1);
    }
};

const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-[11.5px] font-semibold';
const TONE = {
    ok: 'bg-success-wash text-success',
    mute: 'bg-background text-muted-foreground',
    bad: 'bg-background text-[#d70015]',
} as const;
const rowClass = (on: boolean) =>
    `flex min-h-[52px] w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none ${on ? 'bg-background shadow-[inset_3px_0_0_#007aff,inset_0_0_0_1px_rgba(0,0,0,0.12)]' : 'hover:bg-accent'}`;
const card = 'rounded-[14px] bg-card shadow-card ring-1 ring-foreground/[0.04]';
const pill =
    'inline-flex min-h-8 items-center gap-1.5 rounded-full px-3 text-[12.5px] max-lg:min-h-11';
const ghost =
    'inline-flex min-h-[38px] cursor-pointer items-center justify-center rounded-full bg-card px-3.5 text-[13px] font-semibold text-foreground ring-1 ring-foreground/[0.14] hover:bg-accent disabled:opacity-50 max-lg:min-h-11';
const percent = (done: number, all: number) =>
    all > 0 ? Math.round((done / all) * 100) : 0;
</script>

<template>
    <Head title="Standard Operating Procedures" />
    <div
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="hr-sops"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Human Capital</div>
            <span aria-hidden="true" class="text-[#c7c7cc]">/</span>
            <h1 class="text-[13px] font-semibold">SOPs</h1>
            <nav
                v-if="tabs.length > 1"
                aria-label="SOP sections"
                class="ml-3 flex gap-0.5 rounded-full bg-[#e9e9ee] p-[3px] dark:bg-muted"
            >
                <button
                    v-for="t in tabs"
                    :key="t.value"
                    type="button"
                    :aria-pressed="sops.tab === t.value"
                    :class="[
                        pill,
                        sops.tab === t.value
                            ? 'bg-card font-semibold text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.1)]'
                            : 'font-medium text-muted-foreground',
                    ]"
                    @click="selectTab(t.value)"
                >
                    {{ t.label }}
                </button>
            </nav>
            <span class="ml-auto text-[12.5px] text-[#86868b]"
                >A new file is a new version, read again by everyone it is
                for.</span
            >
        </header>

        <div class="flex flex-col gap-1 px-5 pt-3">
            <SyntheticNote />
        </div>

        <ErrorState
            v-if="failure && !form.open && !withdrawing"
            class="mx-5 mt-3"
            :message="failure"
        />

        <!-- SOPs to read -->
        <div
            v-if="sops.tab === 'my' && sops.my"
            class="grid items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[300px_minmax(0,1fr)]"
            data-test="my-sops"
        >
            <aside
                aria-labelledby="h-list"
                :class="[card, 'flex flex-col gap-0.5 px-3 py-4']"
            >
                <div class="flex items-center justify-between px-2 pb-2">
                    <h2
                        id="h-list"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        SOPs to read
                    </h2>
                    <span class="text-[12.5px] text-[#86868b]"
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
                                ><span class="block font-medium">{{
                                    m.title
                                }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >Version {{ m.version
                                    }}<template v-if="m.publishedOn">
                                        · {{ m.publishedOn }}</template
                                    ></span
                                ></span
                            >
                            <span
                                :class="[
                                    chip,
                                    m.acknowledgedOn ? TONE.ok : TONE.bad,
                                ]"
                                >{{
                                    m.acknowledgedOn ? 'Read' : 'To read'
                                }}</span
                            >
                        </button>
                    </li>
                </ul>
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <template v-for="sop in selectedMyList" :key="sop.versionId">
                    <section
                        :class="[card, 'flex flex-col gap-2.5 px-5 py-[18px]']"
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
                    <section
                        :class="[card, 'flex flex-col gap-2.5 px-5 py-[18px]']"
                    >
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
            class="grid items-start gap-4 px-5 pt-4 pb-5 xl:grid-cols-[300px_minmax(0,1fr)_330px]"
            data-test="manage-sops"
        >
            <aside
                aria-labelledby="h-list"
                :class="[card, 'flex flex-col gap-0.5 px-3 py-4']"
            >
                <div class="flex items-center justify-between px-2 pb-2">
                    <h2
                        id="h-list"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Published SOPs
                    </h2>
                    <span class="text-[12.5px] text-[#86868b]">by title</span>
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
                            :aria-pressed="selectedActiveList[0]?.id === m.id"
                            @click="selectedActiveId = m.id"
                        >
                            <span class="min-w-0 flex-1 text-left"
                                ><span class="block font-medium">{{
                                    m.title
                                }}</span
                                ><span class="text-xs text-[#86868b]"
                                    >Version {{ m.version
                                    }}<template v-if="m.publishedOn">
                                        · {{ m.publishedOn }}</template
                                    ></span
                                ><span class="mt-1 flex items-center gap-2"
                                    ><span
                                        class="h-[5px] flex-1 overflow-hidden rounded-full bg-[#f2f2f5] dark:bg-muted"
                                        ><span
                                            class="block h-full rounded-full bg-primary"
                                            :style="{
                                                width: `${percent(m.acknowledged, m.audience)}%`,
                                            }"
                                        ></span></span
                                    ><span
                                        class="text-[11.5px] whitespace-nowrap text-muted-foreground"
                                        >{{ m.acknowledged }}/{{
                                            m.audience
                                        }}</span
                                    ></span
                                ></span
                            >
                            <span :class="[chip, TONE.ok]">Published</span>
                        </button>
                    </li>
                </ul>
            </aside>

            <main class="flex min-w-0 flex-col gap-3.5">
                <template v-for="sop in selectedActiveList" :key="sop.id">
                    <section
                        :class="[card, 'flex flex-col gap-2.5 px-5 py-[18px]']"
                        :aria-labelledby="`manage-${sop.id}`"
                        data-test="managed-sop"
                    >
                        <div class="flex flex-wrap items-start gap-3">
                            <span class="min-w-[220px] flex-1"
                                ><span
                                    class="block text-xs text-muted-foreground"
                                    >Version {{ sop.version }} · published
                                    {{ sop.publishedOn }} · for
                                    {{ sop.roles.join(', ') }}</span
                                >
                                <h2
                                    :id="`manage-${sop.id}`"
                                    class="text-[20px] font-semibold tracking-[-0.02em] break-words"
                                >
                                    {{ sop.title }}
                                </h2></span
                            >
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
                                @click="startVersion(sop)"
                            >
                                New version
                            </button>
                            <button
                                type="button"
                                class="min-h-[38px] cursor-pointer rounded-full px-3 text-[13px] font-semibold text-muted-foreground max-lg:min-h-11"
                                @click="askWithdraw(sop)"
                            >
                                Withdraw
                            </button>
                        </div>
                        <div class="flex flex-wrap gap-2.5">
                            <div
                                class="flex-[1_1_140px] rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60"
                            >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Roles</span
                                ><span class="font-semibold">{{
                                    sop.roles.join(', ')
                                }}</span>
                            </div>
                            <div
                                class="flex-[1_1_140px] rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60"
                            >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Acknowledged</span
                                ><span
                                    class="font-semibold tabular-nums"
                                    data-test="sop-count"
                                    >{{ sop.acknowledged }} of
                                    {{ sop.audience }} acknowledged</span
                                >
                            </div>
                            <div
                                class="flex-[1_1_140px] rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60"
                            >
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >Published</span
                                ><span class="font-semibold">{{
                                    sop.publishedOn
                                }}</span>
                            </div>
                        </div>
                        <span class="text-[12.5px] text-muted-foreground"
                            >Versions:
                            <span class="text-foreground"
                                ><template
                                    v-for="(v, i) in sop.versions"
                                    :key="v.versionId"
                                    >{{ i > 0 ? ', ' : ''
                                    }}<a
                                        :href="openUrl(v.versionId)"
                                        class="inline-flex min-h-11 items-center underline underline-offset-4 lg:min-h-0"
                                        :aria-label="`Open version ${v.version} (PDF)`"
                                        >Version {{ v.version }} ·
                                        {{ v.publishedOn }}</a
                                    ></template
                                ></span
                            >
                            · Withdraw keeps every version and
                            acknowledgement.</span
                        >
                    </section>
                    <section
                        :class="[
                            card,
                            'flex flex-col gap-0.5 px-3.5 pt-4 pb-2.5',
                        ]"
                        :aria-labelledby="`notyet-${sop.id}`"
                    >
                        <div
                            class="mx-1.5 mb-2 flex flex-wrap items-baseline gap-2.5"
                        >
                            <h3
                                :id="`notyet-${sop.id}`"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Who hasn't acknowledged version
                                {{ sop.version }} · {{ sop.notYet.length }}
                            </h3>
                            <span class="text-[12.5px] text-[#86868b]"
                                >plain list, no ranking · they see it under SOPs
                                to read</span
                            >
                        </div>
                        <p
                            v-if="!sop.notYet.length"
                            class="px-2.5 py-3 text-sm text-muted-foreground"
                        >
                            Everyone it is for has acknowledged it.
                        </p>
                        <ul
                            v-else
                            class="flex flex-col"
                            data-test="sop-not-yet"
                        >
                            <li
                                v-for="p in sop.notYet"
                                :key="p.name + p.role"
                                class="flex min-h-11 items-center gap-3 border-b border-background px-2.5 py-1"
                            >
                                <span class="min-w-0 flex-1"
                                    ><span class="block font-medium">{{
                                        p.name
                                    }}</span
                                    ><span class="text-xs text-[#86868b]"
                                        >{{ p.role
                                        }}<template v-if="p.branch">
                                            · {{ p.branch }}</template
                                        ></span
                                    ></span
                                >
                                <span
                                    class="text-[12.5px] text-muted-foreground"
                                    >Published {{ p.publishedOn }}</span
                                >
                            </li>
                        </ul>
                    </section>
                </template>
                <section
                    v-if="withdrawn.length"
                    aria-labelledby="withdrawn-title"
                    :class="[card, 'flex flex-col gap-2 px-5 py-4']"
                >
                    <h2 id="withdrawn-title" class="text-[15px] font-semibold">
                        Withdrawn
                    </h2>
                    <ul class="flex flex-col divide-y text-sm">
                        <li
                            v-for="sop in withdrawn"
                            :key="sop.id"
                            class="flex flex-wrap items-center justify-between gap-2 py-3"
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
            </main>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <form
                    id="sop-form"
                    class="flex flex-col gap-3.5"
                    data-test="sop-sheet"
                    @submit.prevent="sendForm"
                >
                    <section
                        aria-labelledby="h-pub"
                        :class="[card, 'flex flex-col gap-3 p-[18px]']"
                    >
                        <h2
                            id="h-pub"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            {{
                                form.sop
                                    ? `New version of ${form.sop.title}`
                                    : 'Publish an SOP'
                            }}
                        </h2>
                        <p v-if="form.sop" class="text-xs text-[#86868b]">
                            Version {{ form.sop.version + 1 }}. Earlier versions
                            and acknowledgements stay. Everyone it is for reads
                            it again.
                            <button
                                type="button"
                                class="min-h-11 cursor-pointer font-semibold underline underline-offset-4 lg:min-h-0"
                                @click="startPublish"
                            >
                                Cancel
                            </button>
                        </p>
                        <p v-else class="text-xs text-[#86868b]">
                            Everyone in the roles you choose sees it under SOPs
                            to read.
                        </p>
                        <ErrorState v-if="failure" :message="failure" />
                        <div class="grid gap-1.5">
                            <Label for="sop-title">Title *</Label>
                            <Input
                                id="sop-title"
                                v-model="form.title"
                                maxlength="120"
                                class="min-h-11 rounded-[14px] border-0 bg-background"
                                :aria-invalid="!!errors.title"
                            />
                            <InputError :message="errors.title" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="sop-file"
                                >PDF file *
                                <span class="font-normal text-[#86868b]"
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
                                class="text-xs text-[#86868b]"
                            >
                                PDF only, up to {{ sops.options.maxMb }} MB.
                            </p>
                            <InputError :message="errors.file" />
                        </div>
                        <fieldset class="flex flex-col gap-1">
                            <legend class="pb-1.5 text-[13px] font-medium">
                                Roles that must read it *
                            </legend>
                            <button
                                v-for="r in sops.options.roles"
                                :key="r.value"
                                type="button"
                                role="checkbox"
                                :aria-checked="form.roles.includes(r.value)"
                                class="flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl px-2 text-left hover:bg-accent"
                                @click="toggleRole(r.value)"
                            >
                                <span
                                    class="flex size-5 flex-none items-center justify-center rounded-md text-[13px] font-bold"
                                    :class="
                                        form.roles.includes(r.value)
                                            ? 'bg-primary text-primary-foreground'
                                            : 'text-transparent ring-[1.5px] ring-[#c7c7cc]'
                                    "
                                    >✓</span
                                ><span class="flex-1">{{ r.label }}</span>
                            </button>
                            <InputError :message="errors.roles" />
                        </fieldset>
                        <div
                            class="rounded-[14px] bg-[#f8f8fa] px-3 py-2.5 text-[13px] dark:bg-muted/60"
                        >
                            Who will see this:
                            <span class="font-semibold">—</span>
                        </div>
                        <span class="text-xs text-[#86868b]"
                            >"I have read and understood" becomes possible only
                            after the person has opened the SOP. Opens and
                            acknowledgements are kept for good.</span
                        >
                    </section>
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
            </aside>
        </div>

        <OperationalConfirmDialog
            :open="withdrawing !== null"
            title="Withdraw this SOP?"
            :description="
                withdrawing
                    ? `${withdrawing.title}. It leaves everyone's SOPs to read. Its versions and acknowledgements are kept. It cannot come back; publish a new SOP instead.`
                    : ''
            "
            confirm-label="Withdraw"
            processing-label="Withdrawing…"
            :processing="withdrawBusy"
            :error="failure"
            @update:open="(v: boolean) => !v && (withdrawing = null)"
            @confirm="withdraw"
        />
    </div>
</template>

<script setup lang="ts">
// HR-5c /hr/sops: SOPs to read (everyone) and the SOP list with who has not acknowledged (Director, HR Manager).
// HR-PLAN 12.2 and 12.6, with Daniel's early look folded in.
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SyntheticNote from '@/components/hr/records/SyntheticNote.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
import { EmptyState, ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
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
    expanded,
    toggle,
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
</script>

<template>
    <Head title="SOPs" />
    <div class="mx-auto flex w-full max-w-7xl flex-col gap-4 px-4 py-4 md:px-5">
        <div class="flex flex-col gap-1">
            <PageHeader
                eyebrow="KPOne HR"
                title="SOPs"
                :description="
                    sops.canManage
                        ? 'Publish SOPs to the roles that must read them, and see who has not acknowledged yet. A new file is a new version, read again by everyone it is for.'
                        : 'SOPs for your role. Open each one, then press I have read and understood.'
                "
            />
            <SyntheticNote />
        </div>

        <OperationalTabs
            v-if="tabs.length > 1"
            :model-value="sops.tab"
            :tabs="tabs"
            label="SOP sections"
            class="min-w-0 max-lg:[&>button]:h-11 max-sm:[&>button]:px-2.5"
            @update:model-value="selectTab"
        />

        <ErrorState
            v-if="failure && !form.open && !withdrawing"
            :message="failure"
        />

        <!-- SOPs to read -->
        <section
            v-if="sops.tab === 'my' && sops.my"
            aria-labelledby="my-sops-title"
            class="flex flex-col gap-3"
            data-test="my-sops"
        >
            <h2 id="my-sops-title" class="sr-only">SOPs to read</h2>
            <section
                class="flex flex-col gap-1.5 rounded-xl border bg-card p-4 text-sm"
                aria-labelledby="sop-ack-title"
                data-test="sop-your-acknowledgement"
            >
                <h3 id="sop-ack-title" class="font-semibold">
                    Your acknowledgement
                </h3>
                <ul class="list-disc space-y-1 pl-5 text-muted-foreground">
                    <li>
                        Open an SOP to read it. Opening is recorded. Then press
                        I have read and understood.
                    </li>
                    <li>You acknowledge once for each version.</li>
                    <li>
                        A new file is a new version, read again by everyone it
                        is for.
                    </li>
                    <li>
                        Withdrawing an SOP keeps every version and
                        acknowledgement.
                    </li>
                </ul>
            </section>
            <EmptyState
                v-if="!sops.my.length"
                title="No SOPs for your role yet."
                description="When HR publishes one for your role, it appears here."
            />
            <div
                v-if="sops.my.length"
                class="grid gap-4 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start"
            >
                <ul
                    class="flex flex-col gap-1 rounded-xl border bg-card p-2"
                    data-test="my-sop-list"
                    aria-label="SOPs to read"
                >
                    <li v-for="m in sops.my" :key="m.versionId">
                        <button
                            type="button"
                            class="flex min-h-14 w-full items-center gap-3 rounded-[10px] px-3 py-1.5 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedMyList[0]?.versionId === m.versionId
                                    ? 'bg-primary/10'
                                    : ''
                            "
                            :aria-pressed="
                                selectedMyList[0]?.versionId === m.versionId
                            "
                            @click="selectedMyId = m.versionId"
                        >
                            <span class="flex min-w-0 flex-col">
                                <span class="truncate text-sm font-medium">{{
                                    m.title
                                }}</span>
                                <span
                                    class="truncate text-[12.5px] text-muted-foreground"
                                    >Version {{ m.version
                                    }}<template v-if="m.publishedOn">
                                        · {{ m.publishedOn }}</template
                                    ></span
                                >
                            </span>
                        </button>
                    </li>
                </ul>
                <div class="flex min-w-0 flex-col gap-3">
                    <article
                        v-for="sop in selectedMyList"
                        :key="sop.versionId"
                        class="flex flex-col gap-3 rounded-xl border bg-card p-4"
                        :aria-labelledby="`sop-${sop.versionId}`"
                        data-test="sop-card"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <h3
                                    :id="`sop-${sop.versionId}`"
                                    class="text-base font-semibold break-words"
                                >
                                    {{ sop.title }}
                                </h3>
                                <p class="text-sm text-muted-foreground">
                                    Version {{ sop.version }} · published
                                    {{ sop.publishedOn }}
                                </p>
                            </div>
                            <StatusBadge
                                v-if="sop.acknowledgedOn"
                                status="acknowledged"
                                label="Acknowledged"
                                tone="success"
                            />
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

                        <p
                            v-if="sop.acknowledgedOn"
                            class="text-sm text-muted-foreground"
                        >
                            Acknowledged on {{ sop.acknowledgedOn }}.
                        </p>

                        <div class="flex flex-wrap items-center gap-2">
                            <Button
                                as-child
                                variant="outline"
                                class="max-lg:min-h-11"
                            >
                                <a
                                    :href="openUrl(sop.versionId)"
                                    :aria-label="`Open ${sop.title}, version ${sop.version} (PDF)`"
                                    data-test="sop-open"
                                    @click="markOpened(sop.versionId)"
                                    >Open</a
                                >
                            </Button>
                            <template v-if="!sop.acknowledgedOn">
                                <Button
                                    class="max-lg:min-h-11"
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
                                </Button>
                                <span
                                    v-if="!isOpened(sop)"
                                    :id="`hint-${sop.versionId}`"
                                    class="text-sm text-muted-foreground"
                                    >Open the SOP first.</span
                                >
                            </template>
                        </div>
                    </article>
                </div>
            </div>
        </section>

        <!-- All SOPs (Director, HR Manager) -->
        <section
            v-if="sops.tab === 'manage' && sops.manage"
            aria-labelledby="manage-sops-title"
            class="flex flex-col gap-3"
            data-test="manage-sops"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 id="manage-sops-title" class="text-base font-semibold">
                    Published SOPs
                </h2>
                <Button
                    class="max-lg:min-h-11"
                    data-test="sop-publish"
                    @click="startPublish"
                    >Publish an SOP</Button
                >
            </div>
            <EmptyState
                v-if="!active.length"
                title="No SOPs published yet."
                description="Publish an SOP as a PDF and choose the roles that must read it."
            />
            <div
                v-if="active.length"
                class="grid gap-4 lg:grid-cols-[320px_minmax(0,1fr)] lg:items-start"
            >
                <ul
                    class="flex flex-col gap-1 rounded-xl border bg-card p-2"
                    data-test="managed-sop-list"
                    aria-label="Published SOPs"
                >
                    <li v-for="m in active" :key="m.id">
                        <button
                            type="button"
                            class="flex min-h-14 w-full items-center gap-3 rounded-[10px] px-3 py-1.5 text-left hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="
                                selectedActiveList[0]?.id === m.id
                                    ? 'bg-primary/10'
                                    : ''
                            "
                            :aria-pressed="selectedActiveList[0]?.id === m.id"
                            @click="selectedActiveId = m.id"
                        >
                            <span class="flex min-w-0 flex-col">
                                <span class="truncate text-sm font-medium">{{
                                    m.title
                                }}</span>
                                <span
                                    class="truncate text-[12.5px] text-muted-foreground"
                                    >Version {{ m.version
                                    }}<template v-if="m.publishedOn">
                                        · {{ m.publishedOn }}</template
                                    ></span
                                >
                            </span>
                        </button>
                    </li>
                </ul>
                <div class="flex min-w-0 flex-col gap-3">
                    <article
                        v-for="sop in selectedActiveList"
                        :key="sop.id"
                        class="flex flex-col gap-3 rounded-xl border bg-card p-4"
                        :aria-labelledby="`manage-${sop.id}`"
                        data-test="managed-sop"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <h3
                                    :id="`manage-${sop.id}`"
                                    class="text-base font-semibold break-words"
                                >
                                    {{ sop.title }}
                                </h3>
                                <p class="text-sm text-muted-foreground">
                                    Version {{ sop.version }} · published
                                    {{ sop.publishedOn }} · for
                                    {{ sop.roles.join(', ') }}
                                </p>
                            </div>
                            <p
                                class="text-sm font-medium tabular-nums"
                                data-test="sop-count"
                            >
                                {{ sop.acknowledged }} of {{ sop.audience }}
                                acknowledged
                            </p>
                        </div>
                        <div
                            class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap max-sm:[&>*]:h-auto max-sm:[&>*]:min-h-11 max-sm:[&>*]:px-3 max-sm:[&>*]:py-2 max-sm:[&>*]:whitespace-normal"
                        >
                            <Button
                                v-if="sop.versionId"
                                as-child
                                variant="outline"
                                class="max-lg:min-h-11"
                            >
                                <a
                                    :href="openUrl(sop.versionId)"
                                    :aria-label="`Open ${sop.title}, version ${sop.version} (PDF)`"
                                    >Open</a
                                >
                            </Button>
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                :aria-expanded="expanded === sop.id"
                                :aria-controls="`details-${sop.id}`"
                                @click="toggle(sop.id)"
                                >{{
                                    expanded === sop.id
                                        ? 'Hide details'
                                        : sop.notYet.length
                                          ? `Who hasn't acknowledged (${sop.notYet.length})`
                                          : 'Show versions'
                                }}</Button
                            >
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                data-test="sop-new-version-button"
                                @click="startVersion(sop)"
                                >New version</Button
                            >
                            <Button
                                variant="outline"
                                class="max-lg:min-h-11"
                                @click="askWithdraw(sop)"
                                >Withdraw</Button
                            >
                        </div>
                        <div
                            v-if="expanded === sop.id"
                            :id="`details-${sop.id}`"
                            class="grid gap-4 lg:grid-cols-2"
                        >
                            <section
                                v-if="sop.notYet.length"
                                :aria-labelledby="`notyet-${sop.id}`"
                            >
                                <h4
                                    :id="`notyet-${sop.id}`"
                                    class="mb-2 text-sm font-semibold"
                                >
                                    Who hasn't acknowledged version
                                    {{ sop.version }}
                                </h4>
                                <ul
                                    class="flex flex-col divide-y text-sm"
                                    data-test="sop-not-yet"
                                >
                                    <li
                                        v-for="p in sop.notYet"
                                        :key="p.name + p.role"
                                        class="py-2"
                                    >
                                        <span class="font-medium">{{
                                            p.name
                                        }}</span>
                                        · {{ p.role
                                        }}<template v-if="p.branch">
                                            · {{ p.branch }}</template
                                        >
                                        · published {{ p.publishedOn }}
                                    </li>
                                </ul>
                            </section>
                            <section :aria-labelledby="`versions-${sop.id}`">
                                <h4
                                    :id="`versions-${sop.id}`"
                                    class="mb-2 text-sm font-semibold"
                                >
                                    Versions
                                </h4>
                                <ul class="flex flex-col divide-y text-sm">
                                    <li
                                        v-for="v in sop.versions"
                                        :key="v.versionId"
                                        class="flex flex-wrap items-center justify-between gap-2 py-2"
                                    >
                                        <span class="min-w-0"
                                            >Version {{ v.version }} ·
                                            {{ v.title }} ·
                                            {{ v.publishedOn }} by
                                            {{ v.publishedBy }} · for
                                            {{ v.roles.join(', ') }}</span
                                        >
                                        <a
                                            :href="openUrl(v.versionId)"
                                            class="inline-flex min-h-11 items-center underline underline-offset-4 lg:min-h-0"
                                            :aria-label="`Open version ${v.version} (PDF)`"
                                            >Open</a
                                        >
                                    </li>
                                </ul>
                            </section>
                        </div>
                    </article>
                </div>
            </div>

            <section
                v-if="withdrawn.length"
                aria-labelledby="withdrawn-title"
                class="flex flex-col gap-2"
            >
                <h2 id="withdrawn-title" class="text-sm font-semibold">
                    Withdrawn
                </h2>
                <ul
                    class="flex flex-col divide-y rounded-xl border bg-card text-sm"
                >
                    <li
                        v-for="sop in withdrawn"
                        :key="sop.id"
                        class="flex flex-wrap items-center justify-between gap-2 px-4 py-3"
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
        </section>

        <Sheet v-model:open="form.open">
            <SheetContent
                class="w-full overflow-y-auto sm:max-w-md"
                data-test="sop-sheet"
            >
                <SheetHeader>
                    <SheetTitle>{{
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
                    class="flex flex-col gap-4 px-4 pb-6"
                    @submit.prevent="sendForm"
                >
                    <ErrorState v-if="failure" :message="failure" />
                    <div class="grid gap-1.5">
                        <Label for="sop-title">Title *</Label>
                        <Input
                            id="sop-title"
                            v-model="form.title"
                            maxlength="120"
                            class="max-lg:h-11"
                            :aria-invalid="!!errors.title"
                        />
                        <InputError :message="errors.title" />
                    </div>
                    <fieldset class="flex flex-col gap-1">
                        <legend class="mb-1 text-sm font-medium">
                            Roles that must read it *
                        </legend>
                        <label
                            v-for="r in sops.options.roles"
                            :key="r.value"
                            class="flex min-h-11 items-center gap-2 text-sm lg:min-h-0"
                        >
                            <input
                                v-model="form.roles"
                                type="checkbox"
                                :value="r.value"
                                class="size-4"
                            />
                            {{ r.label }}
                        </label>
                        <InputError :message="errors.roles" />
                    </fieldset>
                    <div class="grid gap-1.5">
                        <Label for="sop-file">PDF file *</Label>
                        <input
                            id="sop-file"
                            type="file"
                            accept="application/pdf"
                            class="min-h-11 text-sm file:mr-3 file:rounded-md file:border file:bg-card file:px-3 file:py-2"
                            :aria-invalid="!!errors.file"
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
                    <Button
                        type="submit"
                        class="max-lg:min-h-11"
                        :disabled="form.processing"
                        data-test="sop-save"
                    >
                        {{
                            form.processing
                                ? 'Publishing…'
                                : form.sop
                                  ? 'Publish new version'
                                  : 'Publish'
                        }}
                    </Button>
                </form>
            </SheetContent>
        </Sheet>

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

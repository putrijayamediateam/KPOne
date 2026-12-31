<script setup lang="ts">
// HR-5c /hr/sops (look of the HR prototype, 31 Dec 2026): SOPs to read (everyone) and every SOP with who has not
// acknowledged it (Director, HR Manager). HR-PLAN 12.2 and 12.6.
import { Head } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import FileChooseButton from '@/components/catalogue/FileChooseButton.vue';
import ConductHead from '@/components/hr/conduct/ConductHead.vue';
import ConductHero from '@/components/hr/conduct/ConductHero.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import NotYetList from '@/components/hr/notices/NotYetList.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import StaffPicker from '@/components/hr/StaffPicker.vue';
import StepLine from '@/components/hr/StepLine.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { useSopsPage } from '@/composables/hr/useSopsPage';
import type {
    ManagedSop,
    MySop,
    SopsPageProps,
} from '@/composables/hr/useSopsPage';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_H2,
    HR_LINK,
    HR_NOTE,
    HR_ROW,
    HR_TABLE,
    roleRows,
} from '@/lib/hr-ui';

const props = defineProps<SopsPageProps>();
const {
    errors,
    failure,
    tabs,
    selectTab,
    shownTab,
    toRead,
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

const mine = computed(() => props.sops.tab === 'my');
const count = (n: number, one: string) => `${n} ${one}${n === 1 ? '' : 's'}`;
const summary = computed(() =>
    mine.value
        ? {
              label: 'Your SOPs',
              headline: toRead.value
                  ? `${count(toRead.value, 'SOP')} to read`
                  : 'All SOPs read',
              tiles: [],
          }
        : {
              label: 'SOPs for staff',
              headline: count(active.value.length, 'published SOP'),
              tiles: [
                  {
                      label: 'Acknowledgements pending',
                      value: active.value.reduce(
                          (sum, s) => sum + s.notYet.length,
                          0,
                      ),
                  },
              ],
          },
);
const filter = ref('active');
const filters = computed(() => [
    { value: 'active', label: 'Published', count: active.value.length },
    { value: 'withdrawn', label: 'Withdrawn', count: withdrawn.value.length },
]);
const shown = computed(() =>
    filter.value === 'active' ? active.value : withdrawn.value,
);
const percent = (s: ManagedSop) =>
    s.audience > 0 ? Math.round((s.acknowledged / s.audience) * 100) : 0;

// One SOP at a time, in a pop-up; it steps aside for the form or the question it opens.
const chosen = ref('');
const mySop = computed(() =>
    mine.value
        ? props.sops.my?.find((s) => s.versionId === chosen.value)
        : undefined,
);
const managed = computed(() =>
    mine.value
        ? undefined
        : props.sops.manage?.sops.find((s) => s.id === chosen.value),
);
const part = ref('people');
const view = (s: MySop | ManagedSop) => {
    chosen.value = 'id' in s ? s.id : (s.versionId ?? '');
    part.value = 'id' in s && !s.isActive ? 'versions' : 'people';
};
const steps = (s: MySop) => [
    { name: 'SOP opened' },
    { name: 'I have read and understood', when: s.acknowledgedOn },
];
const at = (s: MySop) => (s.acknowledgedOn ? 2 : isOpened(s) ? 1 : 0);

// The form closes after a successful publish (the composable then readies a new SOP).
const formOpen = ref(false);
const openPublish = () => {
    startPublish();
    formOpen.value = true;
};
const openVersion = (sop: ManagedSop) => {
    startVersion(sop);
    formOpen.value = true;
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
            formOpen.value = false;
        }
    },
);
const allRoles = computed(
    () => form.roles.length === props.sops.options.roles.length,
);
const aside = computed(() => formOpen.value || withdrawing.value !== null);
const close = (open: boolean) => {
    if (!open && !aside.value) {
        chosen.value = '';
    }
};
const ON_BLUE =
    'mt-2 inline-flex w-fit rounded-full bg-white/20 px-2.5 py-0.5 text-[12.5px] font-semibold';
</script>

<template>
    <Head title="Standard Operating Procedures" />
    <ConductHead title="SOPs" hub="notices" current="sops">
        A new file is a new version, read again by everyone it is for.
        <template #actions>
            <Button
                v-if="sops.canManage"
                class="min-h-11 rounded-full sm:min-h-9"
                data-test="sop-publish-open"
                @click="openPublish"
                >Publish an SOP</Button
            >
        </template>
    </ConductHead>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-sops"
    >
        <ErrorState v-if="failure && !aside && !chosen" :message="failure" />
        <ConductHero v-bind="summary" />
        <section
            :class="[HR_CARD, 'flex min-w-0 flex-col gap-3 p-[18px]']"
            aria-labelledby="sops-title"
        >
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 id="sops-title" :class="HR_H2">
                        {{ mine ? 'SOPs to read' : 'All SOPs' }}
                    </h2>
                    <p class="text-[13px] text-muted-foreground">
                        Select a row to view the SOP.
                    </p>
                </div>
                <PolicyTabs
                    v-if="tabs.length > 1"
                    :model-value="shownTab"
                    :options="tabs"
                    label="SOP sections"
                    remember="hr-sops-tabs"
                    data-test="sop-tabs"
                    @update:model-value="selectTab"
                />
            </div>

            <!-- SOPs to read -->
            <template v-if="mine">
                <EmptyState
                    v-if="!sops.my?.length"
                    title="No SOPs for your role yet."
                    description="When HR publishes one for your role, it appears here."
                />
                <OperationalTable
                    v-else
                    label="SOPs to read"
                    :columns="4"
                    fit
                    min-width="560px"
                    :class="HR_TABLE"
                    data-test="my-sop-list"
                >
                    <template #head>
                        <tr>
                            <th scope="col">SOP</th>
                            <th scope="col">Version</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="s in sops.my"
                            :key="s.versionId"
                            class="cursor-pointer"
                            :class="s.versionId === chosen && 'row-chosen'"
                            @click="view(s)"
                        >
                            <td class="font-semibold break-words">
                                {{ s.title }}
                            </td>
                            <td>
                                Version {{ s.version }}
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ s.publishedOn }}</span
                                >
                            </td>
                            <td>
                                <span
                                    :class="
                                        s.acknowledgedOn
                                            ? HR_CHIP.green
                                            : HR_CHIP.amber
                                    "
                                    >{{
                                        s.acknowledgedOn ? 'Read' : 'To read'
                                    }}</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`${s.acknowledgedOn ? 'View' : 'Read'} ${s.title}`"
                                    @click.stop="view(s)"
                                    >{{
                                        s.acknowledgedOn ? 'View' : 'Read'
                                    }}</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </template>

            <!-- All SOPs (Director, HR Manager) -->
            <template v-else>
                <PolicyTabs
                    v-if="sops.manage?.sops.length"
                    v-model="filter"
                    :options="filters"
                    label="SOP status"
                    remember="hr-sops-status"
                    data-test="sop-filter"
                />
                <EmptyState
                    v-if="!sops.manage?.sops.length"
                    title="No SOPs published yet."
                    description="Publish an SOP as a PDF and choose the roles that must read it."
                />
                <p
                    v-else-if="!shown.length"
                    class="py-3 text-[13px] text-muted-foreground"
                >
                    No SOPs with this status.
                </p>
                <OperationalTable
                    v-else
                    label="All SOPs"
                    :columns="4"
                    fit
                    min-width="680px"
                    :class="HR_TABLE"
                    data-test="managed-sop-list"
                >
                    <template #head>
                        <tr>
                            <th scope="col">SOP</th>
                            <th scope="col">For</th>
                            <th scope="col">
                                {{
                                    filter === 'active'
                                        ? 'Acknowledged'
                                        : 'Withdrawn'
                                }}
                            </th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="sop in shown"
                            :key="sop.id"
                            class="cursor-pointer"
                            :class="sop.id === chosen && 'row-chosen'"
                            @click="view(sop)"
                        >
                            <td>
                                <span class="font-semibold break-words">{{
                                    sop.title
                                }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{
                                        dots(
                                            `Version ${sop.version}`,
                                            sop.publishedOn,
                                        )
                                    }}</span
                                >
                            </td>
                            <td>{{ sop.roles.join(', ') }}</td>
                            <td v-if="sop.isActive" class="tabular-nums">
                                {{ sop.acknowledged }} of {{ sop.audience }}
                            </td>
                            <td v-else>
                                {{ sop.withdrawnOn }}
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >by {{ sop.withdrawnBy }}</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`View ${sop.title}`"
                                    @click.stop="view(sop)"
                                    >View</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </template>
        </section>
    </div>

    <!-- An SOP to read -->
    <template v-for="sop in mySop ? [mySop] : []" :key="sop.versionId">
        <HrFormDialog
            :open="!aside"
            title="SOP"
            :hero="{
                label: `Version ${sop.version} · published ${sop.publishedOn}`,
                value: sop.title,
            }"
            data-test="sop-card"
            @update:open="close"
        >
            <template #hero
                ><span :class="ON_BLUE">{{
                    sop.acknowledgedOn ? 'Read' : 'To read'
                }}</span></template
            >
            <template #top>
                <ErrorState v-if="failure" :message="failure" />
                <StepLine :steps="steps(sop)" :at="at(sop)" />
            </template>
            <p v-if="sop.acknowledgedOn" class="text-[14px]">
                Acknowledged on {{ sop.acknowledgedOn }}.
            </p>
            <template v-else>
                <p
                    v-if="sop.earlier"
                    :class="HR_NOTE"
                    data-test="sop-new-version"
                >
                    Version {{ sop.version }} is new. Please read it again. You
                    acknowledged version {{ sop.earlier.version }} on
                    {{ sop.earlier.on }}.
                </p>
                <span
                    v-if="!isOpened(sop)"
                    :id="`hint-${sop.versionId}`"
                    class="text-[14px]"
                    >Open the SOP first.</span
                >
                <p v-else class="text-[14px]">
                    Confirm once you have read this version.
                </p>
            </template>
            <template #foot>
                <Button variant="outline" @click="close(false)">Close</Button>
                <Button as-child variant="outline">
                    <a
                        :href="openUrl(sop.versionId)"
                        target="_blank"
                        rel="noopener"
                        :aria-label="`Open ${sop.title}, version ${sop.version} (PDF)`"
                        data-test="sop-open"
                        @click="markOpened(sop.versionId)"
                        >Open the SOP</a
                    >
                </Button>
                <Button
                    v-if="!sop.acknowledgedOn"
                    :disabled="!isOpened(sop) || ack.processing"
                    :aria-describedby="
                        isOpened(sop) ? undefined : `hint-${sop.versionId}`
                    "
                    data-test="sop-acknowledge"
                    @click="acknowledge(sop)"
                    >{{
                        ack.processing
                            ? 'Saving…'
                            : 'I have read and understood'
                    }}</Button
                >
            </template>
        </HrFormDialog>
    </template>

    <!-- An SOP, its versions and who has not acknowledged it (Director, HR Manager) -->
    <template v-for="sop in managed ? [managed] : []" :key="sop.id">
        <HrFormDialog
            :open="!aside"
            title="SOP"
            :hero="{
                label: `For ${sop.roles.join(', ')}`,
                value: sop.title,
                detail: dots(`Version ${sop.version}`, sop.publishedOn),
            }"
            width="sm:max-w-[680px]"
            data-test="managed-sop"
            @update:open="close"
        >
            <template #hero
                ><span :class="ON_BLUE" data-test="sop-count"
                    >{{ sop.isActive ? `${percent(sop)}%` : 'Withdrawn' }} ·
                    {{ sop.acknowledged }} of
                    {{ sop.audience }} acknowledged</span
                ></template
            >
            <template #top>
                <ErrorState v-if="failure" :message="failure" />
                <PolicyTabs
                    v-if="sop.isActive"
                    v-model="part"
                    :options="[
                        {
                            value: 'people',
                            label: 'Not acknowledged yet',
                            count: sop.notYet.length,
                        },
                        {
                            value: 'versions',
                            label: 'Versions',
                            count: sop.versions.length,
                        },
                    ]"
                    label="SOP"
                    remember="hr-sop-part"
                    class="!w-full [&>button]:flex-1 [&>button]:justify-center"
                />
            </template>
            <p v-if="!sop.isActive" :class="HR_NOTE">
                Withdrawn {{ sop.withdrawnOn }} by {{ sop.withdrawnBy }}. Its
                acknowledgements are kept.
            </p>
            <NotYetList
                v-if="sop.isActive && part === 'people'"
                :people="sop.notYet"
                :label="`Staff who have not acknowledged version ${sop.version}`"
                empty="Everyone it is for has acknowledged it."
                data-test="sop-not-yet"
            />
            <ol v-else data-test="sop-versions">
                <li
                    v-for="v in sop.versions"
                    :key="v.versionId"
                    class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b border-border/60 py-2"
                >
                    <div>
                        <p class="text-[14px] font-semibold">
                            Version {{ v.version }}
                        </p>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ dots(v.publishedOn, `by ${v.publishedBy}`) }}
                        </p>
                    </div>
                    <a
                        :href="openUrl(v.versionId)"
                        target="_blank"
                        rel="noopener"
                        :class="HR_LINK.blue"
                        :aria-label="`Open version ${v.version} (PDF)`"
                        >Open PDF</a
                    >
                </li>
            </ol>
            <template v-if="sop.isActive" #more>
                <button
                    type="button"
                    :class="HR_LINK.red"
                    @click="askWithdraw(sop)"
                >
                    Withdraw
                </button>
            </template>
            <template #foot>
                <Button variant="outline" @click="close(false)">Close</Button>
                <Button v-if="sop.versionId" as-child variant="outline">
                    <a
                        :href="openUrl(sop.versionId)"
                        target="_blank"
                        rel="noopener"
                        :aria-label="`Open ${sop.title}, version ${sop.version} (PDF)`"
                        >Open PDF</a
                    >
                </Button>
                <Button
                    v-if="sop.isActive"
                    data-test="sop-new-version-button"
                    @click="openVersion(sop)"
                    >New version</Button
                >
            </template>
        </HrFormDialog>
    </template>

    <!-- Publish an SOP or a new version -->
    <HrFormDialog
        v-model:open="formOpen"
        :title="form.sop ? 'New version' : 'Publish an SOP'"
        :hero="{
            label: form.sop ? `Version ${form.sop.version + 1}` : 'SOP',
            value: form.title.trim() || 'Untitled SOP',
            detail: form.sop
                ? 'Everyone it is for reads it again'
                : 'Shown to everyone in the selected roles',
        }"
        data-test="sop-publish"
    >
        <form
            id="sop-form"
            class="flex flex-col gap-4"
            @submit.prevent="sendForm"
        >
            <ErrorState v-if="failure" :message="failure" />
            <div class="grid gap-1.5">
                <Label for="sop-title">Title *</Label>
                <Input
                    id="sop-title"
                    v-model="form.title"
                    maxlength="120"
                    :aria-invalid="!!errors.title"
                />
                <InputError :message="errors.title" />
            </div>
            <div class="grid gap-1.5">
                <Label for="sop-file">PDF file *</Label>
                <FileChooseButton
                    id="sop-file"
                    accept="application/pdf"
                    label="Choose PDF"
                    :status="form.file?.name ?? 'No file chosen'"
                    status-id="sop-file-name"
                    aria-describedby="sop-file-help"
                    @change="onFile"
                />
                <p id="sop-file-help" class="text-xs text-muted-foreground">
                    PDF only, up to {{ sops.options.maxMb }} MB.
                </p>
                <InputError :message="errors.file" />
            </div>
            <div class="grid gap-1.5">
                <div class="flex flex-wrap items-center gap-x-3">
                    <Label id="sop-roles-label"
                        >Roles that must read it *</Label
                    >
                    <p
                        class="ml-auto flex items-center gap-3 text-[13px] whitespace-nowrap text-muted-foreground"
                    >
                        {{ form.roles.length }} selected
                        <button
                            type="button"
                            :class="HR_LINK.blue"
                            @click="
                                form.roles = allRoles
                                    ? []
                                    : sops.options.roles.map((r) => r.value)
                            "
                        >
                            {{ allRoles ? 'Clear' : 'Select all' }}
                        </button>
                    </p>
                </div>
                <StaffPicker
                    v-model="form.roles"
                    :staff="roleRows(sops.options.roles)"
                    noun="roles"
                    labelledby="sop-roles-label"
                />
                <InputError :message="errors.roles" />
            </div>
            <p class="text-xs text-muted-foreground">
                Staff can acknowledge the SOP only after they open it. Opens and
                acknowledgements are kept for good.
            </p>
        </form>
        <template #foot>
            <Button type="button" variant="outline" @click="formOpen = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="sop-form"
                :disabled="
                    form.processing ||
                    !form.title.trim() ||
                    !form.file ||
                    !form.roles.length
                "
                data-test="sop-save"
                >{{
                    form.processing
                        ? 'Publishing…'
                        : form.sop
                          ? 'Publish new version'
                          : 'Publish SOP'
                }}</Button
            >
        </template>
    </HrFormDialog>

    <OperationalConfirmDialog
        :open="withdrawing !== null"
        title="Withdraw this SOP?"
        description="It leaves everyone's SOPs to read. Its versions and acknowledgements are kept. It cannot come back; publish a new SOP instead."
        :hero="{
            label: 'SOP',
            value: withdrawing?.title,
            detail: `Version ${withdrawing?.version ?? ''}`,
        }"
        destructive
        confirm-label="Withdraw"
        processing-label="Withdrawing…"
        :processing="withdrawBusy"
        :error="failure"
        @update:open="(v: boolean) => !v && (withdrawing = null)"
        @confirm="withdraw"
    />
</template>

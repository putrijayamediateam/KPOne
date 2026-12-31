<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { HR_CARD, HR_CHIP, HR_H2, HR_NOTE, HR_TABLE } from '@/lib/hr-ui';
import { formatDateTime } from '@/lib/presentation';

type Clinician = {
    userId: number;
    accountName: string;
    active: boolean;
    professionalName: string;
    mmcNumber: string;
    verified: boolean;
    lockVersion: number;
    history: {
        at: string | null;
        by: string;
        fields: string[];
        version: number;
    }[];
};
const props = defineProps<{
    branchId: number;
    canManage: boolean;
    counts: {
        clinicians: number;
        verified: number;
        notVerified: number;
    } | null;
    clinicians: Clinician[];
    pagination: { currentPage: number; lastPage: number };
}>();
const page = usePage();
const branchChanged = computed(
    () => props.branchId !== page.props.branchContext?.active?.id,
);
// Owner, 28 Dec 2026 (HR prototype idea 11): one table under Credentials; a row opens the clinician, where a Director
// reviews them. `subject` is set only while a reviewable clinician is loaded into the form.
const open = ref(false);
const subject = ref<Clinician | null>(null);
const selectedId = ref<number | null>(null);
const selected = computed(
    () => props.clinicians.find((c) => c.userId === selectedId.value) ?? null,
);
const isSelf = computed(
    () => selected.value?.userId === page.props.auth.user?.id,
);
const statusOf = (c: Clinician) =>
    !c.active
        ? { label: 'Inactive account', tone: 'grey' as const }
        : c.verified
          ? { label: 'Verified', tone: 'green' as const }
          : c.mmcNumber
            ? { label: 'Not verified', tone: 'amber' as const }
            : { label: 'Not configured', tone: 'grey' as const };
const fieldLabels: Record<string, string> = {
    professional_name: 'Professional name',
    mmc_number: 'MMC registration number',
    verified: 'Verification',
};
const listFilter = ref('all');
const listPills = computed(() =>
    props.counts
        ? [
              { value: 'all', label: 'All', count: props.counts.clinicians },
              {
                  value: 'not',
                  label: 'Not verified',
                  count: props.counts.notVerified,
                  due: props.counts.notVerified > 0,
              },
              {
                  value: 'verified',
                  label: 'Verified',
                  count: props.counts.verified,
              },
          ]
        : [],
);
const shownClinicians = computed(() =>
    props.clinicians.filter(
        (c) =>
            listFilter.value === 'all' ||
            c.verified === (listFilter.value === 'verified'),
    ),
);

const form = useForm({
    expected_branch_id: props.branchId,
    lock_version: 0,
    idempotency_key: crypto.randomUUID(),
    professional_name: '',
    mmc_number: '',
    verified: false,
});
const clear = () => {
    form.cancel();
    form.reset();
    form.clearErrors();
    subject.value = null;
};
const edit = (clinician: Clinician) => {
    clear();
    subject.value = clinician;
    form.expected_branch_id = props.branchId;
    form.lock_version = clinician.lockVersion;
    form.professional_name = clinician.professionalName;
    form.mmc_number = clinician.mmcNumber;
    form.verified = clinician.verified;
    form.idempotency_key = crypto.randomUUID();
};
const choose = (clinician: Clinician) => {
    selectedId.value = clinician.userId;

    if (
        props.canManage &&
        clinician.active &&
        clinician.userId !== page.props.auth.user?.id
    ) {
        edit(clinician);
    } else {
        clear();
    }

    open.value = true;
};

watch(
    () => [form.professional_name, form.mmc_number, form.verified],
    () => {
        if (!form.processing) {
            form.idempotency_key = crypto.randomUUID();
        }
    },
);
watch(open, (value) => {
    if (!value) {
        clear();
    }
});
watch(
    [() => props.branchId, () => page.props.branchContext?.active?.id],
    () => {
        open.value = false;
        clear();
    },
);
onBeforeUnmount(clear);
const save = () => {
    if (!subject.value || branchChanged.value) {
        return;
    }

    form.post(`/clinician-credentials/${subject.value.userId}`, {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
            toast.success('Credentials saved.');
        },
    });
};
</script>

<template>
    <Head title="Clinician credentials" />
    <header class="flex flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <h1 class="text-[26px] font-semibold tracking-[-0.02em]">
            {{ canManage ? 'Credentials' : 'My clinician credentials' }}
        </h1>
        <p class="-mt-2 text-[13px] text-muted-foreground">
            {{ canManage ? 'Manual verification' : 'Read only' }}. Not an
            automated MMC or APC check.
        </p>
        <HrHubTabs hub="people" current="clinician-credentials" />
    </header>
    <div
        class="flex w-full flex-col gap-4 px-4 py-4 md:px-5 lg:px-7"
        data-test="clinician-credentials"
    >
        <p v-if="branchChanged" role="status">
            Branch changed. Reload to review credentials.
        </p>
        <section
            v-else
            :class="HR_CARD"
            class="flex flex-col gap-3 p-[18px]"
            aria-labelledby="clinicians-title"
        >
            <div>
                <h2 id="clinicians-title" :class="HR_H2">
                    {{ canManage ? 'Clinicians' : 'You' }}
                </h2>
                <p
                    v-if="canManage && clinicians.length"
                    class="text-[12.5px] text-muted-foreground"
                >
                    Select a row to review it.
                </p>
            </div>
            <PolicyTabs
                v-if="listPills.length"
                v-model="listFilter"
                :options="listPills"
                label="Show clinicians"
                remember="clinician-credentials"
                data-testid="credential-strip"
            />
            <EmptyState
                v-if="!shownClinicians.length"
                :title="
                    clinicians.length
                        ? 'No one here.'
                        : 'No eligible clinicians in this organisation.'
                "
            />
            <OperationalTable
                v-else
                label="Clinicians"
                :columns="4"
                fit
                min-width="760px"
                :class="HR_TABLE"
            >
                <template #head>
                    <tr>
                        <th scope="col">Clinician</th>
                        <th scope="col">Registered professional name</th>
                        <th scope="col">MMC registration number</th>
                        <th scope="col">Status</th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="clinician in shownClinicians"
                        :key="clinician.userId"
                        class="cursor-pointer"
                        data-testid="clinician-row"
                        @click="choose(clinician)"
                    >
                        <td>
                            <button
                                type="button"
                                class="cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                @click.stop="choose(clinician)"
                            >
                                {{ clinician.accountName }}
                            </button>
                        </td>
                        <td>
                            {{ clinician.professionalName || 'Not configured' }}
                        </td>
                        <td class="tabular-nums">
                            {{ clinician.mmcNumber || 'Not configured' }}
                        </td>
                        <td>
                            <span :class="HR_CHIP[statusOf(clinician).tone]">{{
                                statusOf(clinician).label
                            }}</span>
                        </td>
                    </tr>
                </template>
            </OperationalTable>
            <nav
                v-if="canManage && pagination.lastPage > 1"
                aria-label="Clinician pages"
                class="flex items-center gap-3 text-[13px]"
            >
                <Button
                    :disabled="pagination.currentPage <= 1"
                    variant="outline"
                    @click="
                        router.get('/clinician-credentials', {
                            page: pagination.currentPage - 1,
                        })
                    "
                    >Previous</Button
                ><span
                    >{{ pagination.currentPage }} /
                    {{ pagination.lastPage }}</span
                ><Button
                    :disabled="pagination.currentPage >= pagination.lastPage"
                    variant="outline"
                    @click="
                        router.get('/clinician-credentials', {
                            page: pagination.currentPage + 1,
                        })
                    "
                    >Next</Button
                >
            </nav>
        </section>
    </div>

    <HrFormDialog
        v-if="selected"
        v-model:open="open"
        :title="subject ? 'Review credentials' : 'Credentials'"
        :hero="{
            label: 'Clinician',
            value: selected.accountName,
            detail: statusOf(selected).label,
        }"
        data-test="clinician-dialog"
    >
        <form
            v-if="subject"
            id="credential-form"
            class="grid gap-4 sm:grid-cols-2"
            aria-label="Review clinician credentials"
            @submit.prevent="save"
        >
            <div class="grid content-start gap-1.5">
                <Label for="professional-name"
                    >Registered professional name</Label
                >
                <Input
                    id="professional-name"
                    v-model="form.professional_name"
                    maxlength="200"
                    required
                    :aria-invalid="!!form.errors.professional_name"
                    aria-describedby="professional-name-error"
                />
                <span class="text-xs text-muted-foreground"
                    >Printed on MCs, referral letters and attendance
                    confirmations.</span
                >
                <InputError
                    id="professional-name-error"
                    :message="form.errors.professional_name"
                />
            </div>
            <div class="grid content-start gap-1.5">
                <Label for="mmc-number">MMC registration number</Label>
                <Input
                    id="mmc-number"
                    v-model="form.mmc_number"
                    maxlength="30"
                    inputmode="numeric"
                    pattern="[0-9]{1,30}"
                    required
                    :aria-invalid="!!form.errors.mmc_number"
                    aria-describedby="mmc-number-error"
                />
                <InputError
                    id="mmc-number-error"
                    :message="form.errors.mmc_number"
                />
            </div>
            <label
                class="flex cursor-pointer items-start gap-3 rounded-[14px] bg-muted/60 p-3 sm:col-span-2"
                ><input
                    v-model="form.verified"
                    type="checkbox"
                    class="mt-1 size-4"
                /><span class="text-sm font-normal"
                    >I have checked the professional name and MMC registration
                    number. Uncheck to mark these credentials unverified.</span
                ></label
            >
            <div class="grid gap-2 empty:hidden sm:col-span-2">
                <InputError
                    :message="
                        form.errors.verified ||
                        form.errors.idempotency_key ||
                        form.errors.expected_branch_id
                    "
                /><InputError :message="form.errors.lock_version" />
                <Button
                    v-if="form.errors.lock_version"
                    type="button"
                    variant="outline"
                    class="justify-self-start"
                    @click="router.reload()"
                    >Reload latest credentials</Button
                >
            </div>
        </form>
        <template v-else>
            <dl class="grid gap-2 sm:grid-cols-2">
                <div
                    v-for="[label, value] in [
                        [
                            'Registered professional name',
                            selected.professionalName,
                        ],
                        ['MMC registration number', selected.mmcNumber],
                    ]"
                    :key="label"
                    class="min-w-0 rounded-[14px] bg-muted/60 px-3 py-2.5"
                >
                    <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                    <dd
                        class="text-[14px] font-semibold [overflow-wrap:anywhere]"
                    >
                        {{ value || 'Not configured' }}
                    </dd>
                </div>
            </dl>
            <p v-if="canManage" :class="HR_NOTE">
                {{
                    isSelf
                        ? 'These are your own credentials. Another Director must verify them.'
                        : 'Inactive account. Credentials cannot be reviewed.'
                }}
            </p>
        </template>
        <section v-if="canManage" aria-labelledby="history-title">
            <h3 id="history-title" class="text-[14.5px] font-semibold">
                Change history
            </h3>
            <p
                v-if="!selected.history.length"
                class="mt-1 text-[13px] text-muted-foreground"
            >
                No changes saved yet.
            </p>
            <ol v-else class="mt-1">
                <li
                    v-for="entry in selected.history"
                    :key="entry.version"
                    class="border-t border-border/60 py-2 text-[13.5px]"
                    data-testid="history-entry"
                >
                    <span class="font-semibold">{{
                        entry.fields
                            .map((f) => fieldLabels[f] ?? f)
                            .join(', ') || 'Saved'
                    }}</span>
                    <span class="block text-[12.5px] text-muted-foreground"
                        >{{ entry.by }} · {{ formatDateTime(entry.at) }} ·
                        version {{ entry.version }}</span
                    >
                </li>
            </ol>
        </section>
        <template #foot>
            <Button type="button" variant="outline" @click="open = false">{{
                subject ? 'Cancel' : 'Close'
            }}</Button>
            <Button
                v-if="subject"
                type="submit"
                form="credential-form"
                :disabled="form.processing || branchChanged"
                >{{ form.processing ? 'Saving…' : 'Save credentials' }}</Button
            >
        </template>
    </HrFormDialog>
</template>

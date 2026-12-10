<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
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
// Clean Look: the review is an inline panel beside the list (no dialog). `open` is true while a reviewable
// clinician is loaded into the form.
const open = ref(false);
const subject = ref<Clinician | null>(null);
const selectedId = ref<number | null>(props.clinicians[0]?.userId ?? null);
const selected = computed(
    () =>
        props.clinicians.find((c) => c.userId === selectedId.value) ??
        props.clinicians[0] ??
        null,
);
const isSelf = computed(
    () => selected.value?.userId === page.props.auth.user?.id,
);
const reviewable = computed(
    () =>
        props.canManage &&
        !!selected.value?.active &&
        !isSelf.value &&
        !branchChanged.value,
);
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word[0]?.toUpperCase())
        .join('');
const statusOf = (c: Clinician) =>
    !c.active
        ? { label: 'Inactive', tone: 'neutral' as const }
        : c.verified
          ? { label: 'Manually verified', tone: 'success' as const }
          : { label: 'Not verified', tone: 'warning' as const };
const fieldLabels: Record<string, string> = {
    professional_name: 'Professional name',
    mmc_number: 'MMC registration number',
    verified: 'Verification',
};
const panel = ref<HTMLElement | null>(null);
// Layout B (owner, 9 Dec 2026): the summary counts become filter pills over the list (this page of it); the long
// notes move into Helpful info.
const listFilter = ref<'' | 'verified' | 'not'>('');
const listPills = computed(() =>
    props.counts
        ? [
              {
                  value: '' as const,
                  label: 'All',
                  count: props.counts.clinicians,
              },
              {
                  value: 'verified' as const,
                  label: 'Verified',
                  count: props.counts.verified,
              },
              {
                  value: 'not' as const,
                  label: 'Not verified',
                  count: props.counts.notVerified,
              },
          ]
        : [],
);
const shownClinicians = computed(() =>
    props.clinicians.filter((c) =>
        listFilter.value === 'verified'
            ? c.active && c.verified
            : listFilter.value === 'not'
              ? c.active && !c.verified
              : true,
    ),
);
const pillBadge =
    'rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold tabular-nums text-primary-foreground';
const helpAbout =
    'Professional identity for future Medical Certificates. Issuing certificates is not available. Verification is a manual check, not an automated MMC or current APC validation.';
const helpTips = [
    'This does not grant clinical permissions or authorise MC issuance.',
    'Issued documents keep the credential version they were issued with.',
    'Your own credentials are verified by another Director.',
];

const saved = ref(false);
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
    saved.value = false;
    subject.value = clinician;
    selectedId.value = clinician.userId;
    form.expected_branch_id = props.branchId;
    form.lock_version = clinician.lockVersion;
    form.professional_name = clinician.professionalName;
    form.mmc_number = clinician.mmcNumber;
    form.verified = clinician.verified;
    form.idempotency_key = crypto.randomUUID();
    open.value = true;
};
// Choosing a row shows it in the panel; below 1024 px the panel sits under the list, so bring it into view.
const choose = (clinician: Clinician, scroll = true) => {
    selectedId.value = clinician.userId;
    saved.value = false;

    if (
        props.canManage &&
        clinician.active &&
        clinician.userId !== page.props.auth.user?.id
    ) {
        edit(clinician);
    } else {
        clear();
        open.value = false;
        selectedId.value = clinician.userId;
    }

    if (scroll && window.matchMedia('(max-width: 1023px)').matches) {
        void nextTick(() =>
            panel.value?.scrollIntoView({ block: 'start', behavior: 'smooth' }),
        );
    }
};

if (selected.value) {
    choose(selected.value, false);
}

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
        saved.value = false;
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
            // Reload the form from the saved row so the next save carries the new lock version and a fresh retry key.
            const id = selectedId.value;
            const fresh = props.clinicians.find((c) => c.userId === id);

            if (fresh) {
                edit(fresh);
            }

            saved.value = true;
        },
    });
};
</script>

<template>
    <Head title="Clinician credentials" />
    <div
        class="flex min-w-0 flex-1 flex-col gap-4 pt-4 pb-5 text-[14px] leading-[1.45]"
        data-test="clinician-credentials"
    >
        <!-- People hub (owner, 9 Dec 2026): the same page header as Staff files, Credentials and Job applications. -->
        <PageHeader
            eyebrow="Human Capital"
            :title="
                canManage ? 'Clinician credentials' : 'My clinician credentials'
            "
            class="mx-5"
        >
            <template #title-extra>
                <HrHubTabs hub="people" current="clinician-credentials" />
            </template>
        </PageHeader>
        <p
            class="mx-5 -mt-2 flex flex-wrap items-center gap-x-2 gap-y-1 text-[13px] text-muted-foreground"
        >
            <span
                class="rounded-full bg-warning-wash px-2.5 py-1 text-xs font-semibold text-warning"
                >{{ canManage ? 'Manual verification' : 'Read only' }}</span
            >
            Not an automated MMC or APC check.
        </p>
        <div class="mx-5 flex min-w-0 flex-col gap-4">
            <p
                v-if="saved"
                role="status"
                class="rounded-[12px] bg-success-wash p-3 text-sm text-success"
            >
                Credentials saved.
            </p>
            <p v-if="branchChanged" role="status">
                Branch changed. Reload to review credentials.
            </p>
            <template v-else>
                <div
                    v-if="listPills.length"
                    class="relative inline-flex max-w-full items-center gap-0.5 self-start rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Show clinicians"
                    data-testid="credential-strip"
                >
                    <SlidingPill />
                    <button
                        v-for="pill in listPills"
                        :key="pill.value"
                        type="button"
                        class="inline-flex min-h-11 shrink-0 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            listFilter === pill.value
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="listFilter === pill.value"
                        @click="listFilter = pill.value"
                    >
                        {{ pill.label }}
                        <span :class="pillBadge">{{ pill.count }}</span>
                    </button>
                </div>
                <div
                    class="grid min-w-0 items-start gap-4 lg:grid-cols-[18rem_minmax(0,1fr)]"
                >
                    <div class="flex min-w-0 flex-col gap-4">
                        <section
                            class="grid min-w-0 gap-2 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04]"
                            aria-label="Clinicians"
                        >
                            <h2 class="px-2 text-base font-semibold">
                                {{ canManage ? 'Clinicians' : 'You' }}
                            </h2>
                            <div class="grid gap-0.5">
                                <button
                                    v-for="clinician in shownClinicians"
                                    :key="clinician.userId"
                                    type="button"
                                    :aria-pressed="
                                        selected?.userId === clinician.userId
                                    "
                                    :class="[
                                        'flex min-h-11 w-full min-w-0 cursor-pointer flex-col items-start gap-1 rounded-xl px-3 py-2 text-left text-sm transition-colors',
                                        selected?.userId === clinician.userId
                                            ? 'row-chosen'
                                            : 'hover:bg-muted/60',
                                    ]"
                                    data-testid="clinician-row"
                                    @click="choose(clinician)"
                                >
                                    <span
                                        class="min-w-0 break-words"
                                        :class="
                                            selected?.userId ===
                                            clinician.userId
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        >{{ clinician.accountName }}</span
                                    >
                                    <StatusBadge
                                        status="clinician_credential"
                                        :label="statusOf(clinician).label"
                                        :tone="statusOf(clinician).tone"
                                    />
                                </button>
                            </div>
                            <p
                                v-if="clinicians.length === 0"
                                class="px-2 text-sm"
                            >
                                No eligible clinicians in this organisation.
                            </p>
                            <p
                                v-else-if="shownClinicians.length === 0"
                                class="px-2 text-sm text-muted-foreground"
                            >
                                No one here.
                            </p>
                            <nav
                                v-if="canManage && pagination.lastPage > 1"
                                aria-label="Clinician pages"
                                class="mt-2 flex items-center gap-3 px-2"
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
                                    :disabled="
                                        pagination.currentPage >=
                                        pagination.lastPage
                                    "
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
                        <HelpfulInfo
                            class="max-lg:hidden"
                            :about="helpAbout"
                            :tips="helpTips"
                        />
                    </div>

                    <div class="flex min-w-0 flex-col gap-4">
                        <section
                            v-if="selected"
                            id="credential-panel"
                            ref="panel"
                            class="grid min-w-0 scroll-mt-20 gap-4 rounded-[26px] bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 md:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                            aria-label="Review clinician credentials"
                        >
                            <div
                                class="flex flex-wrap items-center gap-x-3 gap-y-2"
                            >
                                <span
                                    aria-hidden="true"
                                    class="flex size-11 items-center justify-center rounded-full bg-background/70 text-sm font-semibold"
                                    >{{ initials(selected.accountName) }}</span
                                >
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs text-muted-foreground">
                                        {{
                                            reviewable
                                                ? 'Review credentials'
                                                : 'Credentials'
                                        }}
                                    </p>
                                    <h2
                                        class="text-lg font-semibold break-words"
                                    >
                                        {{ selected.accountName }}
                                    </h2>
                                </div>
                                <StatusBadge
                                    status="clinician_credential"
                                    :label="statusOf(selected).label"
                                    :tone="statusOf(selected).tone"
                                />
                            </div>
                            <form
                                v-if="reviewable && subject"
                                id="credential-form"
                                class="grid gap-4 sm:grid-cols-2"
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
                                        :aria-invalid="
                                            !!form.errors.professional_name
                                        "
                                        aria-describedby="professional-name-error"
                                    />
                                    <span class="text-xs text-muted-foreground"
                                        >Printed on MCs, referral letters and
                                        attendance confirmations.</span
                                    >
                                    <InputError
                                        id="professional-name-error"
                                        :message="form.errors.professional_name"
                                    />
                                </div>
                                <div class="grid content-start gap-1.5">
                                    <Label for="mmc-number"
                                        >MMC registration number</Label
                                    >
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
                                    class="flex cursor-pointer items-start gap-3 rounded-2xl bg-background/60 p-3 sm:col-span-2"
                                    ><input
                                        v-model="form.verified"
                                        type="checkbox"
                                        class="mt-1 size-4"
                                    /><span class="text-sm"
                                        >I have checked the professional name
                                        and MMC registration number. Uncheck to
                                        mark these credentials unverified.</span
                                    ></label
                                >
                                <div class="grid gap-2 sm:col-span-2">
                                    <InputError
                                        :message="
                                            form.errors.verified ||
                                            form.errors.idempotency_key ||
                                            form.errors.expected_branch_id
                                        "
                                    /><InputError
                                        :message="form.errors.lock_version"
                                    />
                                    <Button
                                        v-if="form.errors.lock_version"
                                        type="button"
                                        variant="outline"
                                        class="justify-self-start"
                                        @click="router.reload()"
                                        >Reload latest credentials</Button
                                    >
                                    <Button
                                        type="submit"
                                        class="w-full sm:w-auto sm:justify-self-start"
                                        :disabled="
                                            form.processing || branchChanged
                                        "
                                        >{{
                                            form.processing
                                                ? 'Saving…'
                                                : 'Save credentials'
                                        }}</Button
                                    >
                                </div>
                            </form>
                            <dl
                                v-else
                                class="grid gap-3 text-sm sm:grid-cols-2"
                            >
                                <div>
                                    <dt class="text-muted-foreground">
                                        Registered professional name
                                    </dt>
                                    <dd class="break-words">
                                        {{
                                            selected.professionalName ||
                                            'Not configured'
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt class="text-muted-foreground">
                                        MMC registration number
                                    </dt>
                                    <dd>
                                        {{
                                            selected.mmcNumber ||
                                            'Not configured'
                                        }}
                                    </dd>
                                </div>
                                <p
                                    v-if="canManage && isSelf"
                                    class="rounded-xl bg-background/60 p-3 font-medium sm:col-span-2"
                                >
                                    These are your own credentials. Another
                                    Director must verify them.
                                </p>
                                <p
                                    v-else-if="canManage && !selected.active"
                                    class="rounded-xl bg-background/60 p-3 sm:col-span-2"
                                >
                                    Inactive account. Credentials cannot be
                                    reviewed.
                                </p>
                            </dl>
                        </section>

                        <section
                            v-if="selected && canManage"
                            class="grid gap-2 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
                            aria-label="Change history"
                        >
                            <h2 class="text-base font-semibold">
                                Change history
                            </h2>
                            <p
                                v-if="selected.history.length === 0"
                                class="text-sm text-muted-foreground"
                            >
                                No changes saved yet.
                            </p>
                            <div
                                v-for="entry in selected.history"
                                :key="entry.version"
                                class="grid gap-0.5 rounded-xl bg-card-quiet p-3"
                                data-testid="history-entry"
                            >
                                <span class="text-sm font-medium"
                                    >{{
                                        entry.fields
                                            .map((f) => fieldLabels[f] ?? f)
                                            .join(', ') || 'Saved'
                                    }}
                                    · version {{ entry.version }}</span
                                >
                                <span class="text-xs text-muted-foreground"
                                    >{{ entry.by }} ·
                                    {{ formatDateTime(entry.at) }}</span
                                >
                            </div>
                            <p class="text-xs text-muted-foreground">
                                The audit records which fields changed, never
                                the values.
                            </p>
                        </section>
                        <HelpfulInfo
                            class="lg:hidden"
                            :about="helpAbout"
                            :tips="helpTips"
                        />
                    </div>
                </div>
            </template>
        </div>
    </div>
</template>

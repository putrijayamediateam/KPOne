<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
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
// Choosing a row shows it in the panel; below 1280 px the panel sits under the list, so bring it into view.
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

    if (scroll && window.matchMedia('(max-width: 1279px)').matches) {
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
        class="flex min-w-0 flex-1 flex-col text-[14px] leading-[1.45]"
        data-test="clinician-credentials"
    >
        <header
            class="flex flex-wrap items-center gap-3 border-b border-foreground/5 bg-background/80 px-7 py-3.5 backdrop-blur max-sm:px-4"
        >
            <div class="text-[13px] text-muted-foreground">Settings</div>
            <span aria-hidden="true" class="text-[#c4c4cc]">/</span>
            <h1 class="text-[13px] font-semibold">
                {{
                    canManage
                        ? 'Clinician credentials'
                        : 'My clinician credentials'
                }}
            </h1>
            <span
                class="rounded-full bg-warning-wash px-2.5 py-1 text-xs font-semibold text-warning"
                >{{ canManage ? 'Manual verification' : 'Read only' }}</span
            >
        </header>
        <div class="flex flex-col gap-3 px-5 pt-3 pb-5">
            <p class="text-[12.5px] text-muted-foreground">
                Professional identity for future Medical Certificates. Issuing
                certificates is not available. Verification is a manual check,
                not an automated MMC or current APC validation.
            </p>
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
            <div v-else class="grid min-w-0 gap-4">
                <section
                    v-if="counts"
                    class="flex flex-wrap gap-2"
                    aria-label="Summary"
                    data-testid="credential-strip"
                >
                    <span
                        class="inline-flex items-baseline gap-2 rounded-[18px] bg-gradient-to-r from-[#007aff] to-[#0a84ff] px-4 py-3 text-sm text-white"
                        ><span class="text-lg font-semibold tabular-nums">{{
                            counts.clinicians
                        }}</span
                        >{{
                            counts.clinicians === 1 ? 'clinician' : 'clinicians'
                        }}</span
                    >
                    <span
                        class="inline-flex items-baseline gap-2 rounded-[18px] bg-card px-4 py-3 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                        ><span class="text-lg font-semibold tabular-nums">{{
                            counts.verified
                        }}</span
                        >verified</span
                    >
                    <span
                        class="inline-flex items-baseline gap-2 rounded-[18px] bg-card px-4 py-3 text-sm shadow-card ring-1 ring-foreground/[0.04]"
                        ><span class="text-lg font-semibold tabular-nums">{{
                            counts.notVerified
                        }}</span
                        >not verified</span
                    >
                </section>
                <div
                    class="grid min-w-0 gap-4 xl:grid-cols-[280px_minmax(0,1fr)_320px] xl:items-start"
                >
                    <section
                        class="grid min-w-0 gap-1 rounded-[26px] bg-card p-3 shadow-card ring-1 ring-foreground/[0.04]"
                        aria-label="Clinicians"
                    >
                        <h2 class="px-2 pb-1 text-base font-semibold">
                            {{ canManage ? 'Clinicians' : 'You' }}
                        </h2>
                        <button
                            v-for="clinician in clinicians"
                            :key="clinician.userId"
                            type="button"
                            :aria-pressed="
                                selected?.userId === clinician.userId
                            "
                            :class="[
                                'flex min-h-11 w-full min-w-0 flex-col items-start gap-1 rounded-lg px-3 py-2 text-left text-sm',
                                selected?.userId === clinician.userId
                                    ? 'bg-accent shadow-[inset_3px_0_0_0_var(--accent-blue)]'
                                    : 'hover:bg-muted/50',
                            ]"
                            data-testid="clinician-row"
                            @click="choose(clinician)"
                        >
                            <span class="min-w-0 font-medium break-words">{{
                                clinician.accountName
                            }}</span>
                            <StatusBadge
                                status="clinician_credential"
                                :label="statusOf(clinician).label"
                                :tone="statusOf(clinician).tone"
                            />
                        </button>
                        <p v-if="clinicians.length === 0" class="px-2 text-sm">
                            No eligible clinicians in this organisation.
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

                    <section
                        v-if="selected"
                        id="credential-panel"
                        ref="panel"
                        class="grid min-w-0 scroll-mt-20 gap-4 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04] md:p-5"
                        aria-label="Review clinician credentials"
                    >
                        <div
                            class="flex flex-wrap items-center gap-x-3 gap-y-2"
                        >
                            <span
                                aria-hidden="true"
                                class="flex size-10 items-center justify-center rounded-full bg-muted text-sm font-semibold"
                                >{{ initials(selected.accountName) }}</span
                            >
                            <h2
                                class="min-w-0 flex-1 text-base font-semibold max-sm:basis-[calc(100%-3.25rem)]"
                            >
                                {{
                                    reviewable
                                        ? 'Review credentials'
                                        : 'Credentials'
                                }}
                                · {{ selected.accountName }}
                            </h2>
                            <StatusBadge
                                class="max-sm:ml-[3.25rem]"
                                status="clinician_credential"
                                :label="statusOf(selected).label"
                                :tone="statusOf(selected).tone"
                            />
                        </div>
                        <p
                            v-if="reviewable"
                            class="text-sm text-muted-foreground"
                        >
                            Confirm the registered professional identity for
                            {{ selected.accountName }}. This does not grant
                            clinical permissions or authorise MC issuance.
                        </p>
                        <form
                            v-if="reviewable && subject"
                            id="credential-form"
                            class="space-y-4"
                            @submit.prevent="save"
                        >
                            <label class="grid gap-1" for="professional-name"
                                >Registered professional name<input
                                    id="professional-name"
                                    v-model="form.professional_name"
                                    maxlength="200"
                                    required
                                    class="min-h-11 min-w-0 rounded border bg-background px-3"
                                    :aria-invalid="
                                        !!form.errors.professional_name
                                    "
                                    aria-describedby="professional-name-error" /><span
                                    class="text-xs text-muted-foreground"
                                    >Printed on MCs, referral letters and
                                    attendance confirmations.</span
                                ><InputError
                                    id="professional-name-error"
                                    :message="form.errors.professional_name"
                            /></label>
                            <label class="grid gap-1" for="mmc-number"
                                >MMC registration number<input
                                    id="mmc-number"
                                    v-model="form.mmc_number"
                                    maxlength="30"
                                    inputmode="numeric"
                                    pattern="[0-9]{1,30}"
                                    required
                                    class="min-h-11 min-w-0 rounded border bg-background px-3"
                                    :aria-invalid="!!form.errors.mmc_number"
                                    aria-describedby="mmc-number-error" /><InputError
                                    id="mmc-number-error"
                                    :message="form.errors.mmc_number"
                            /></label>
                            <label
                                class="flex items-start gap-3 rounded-xl border p-3"
                                ><input
                                    v-model="form.verified"
                                    type="checkbox"
                                    class="mt-1 size-4"
                                /><span class="text-sm"
                                    >I have checked the professional name and
                                    MMC registration number. Uncheck to mark
                                    these credentials unverified.</span
                                ></label
                            >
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
                                @click="router.reload()"
                                >Reload latest credentials</Button
                            >
                            <Button
                                type="submit"
                                class="w-full sm:w-auto sm:justify-self-end"
                                :disabled="form.processing || branchChanged"
                                >{{
                                    form.processing
                                        ? 'Saving…'
                                        : 'Save credentials'
                                }}</Button
                            >
                        </form>
                        <dl v-else class="grid gap-3 text-sm sm:grid-cols-2">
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
                                    {{ selected.mmcNumber || 'Not configured' }}
                                </dd>
                            </div>
                            <p
                                v-if="canManage && isSelf"
                                class="rounded-xl bg-muted p-3 font-medium sm:col-span-2"
                            >
                                These are your own credentials. Another Director
                                must verify them.
                            </p>
                            <p
                                v-else-if="canManage && !selected.active"
                                class="rounded-xl bg-muted p-3 sm:col-span-2"
                            >
                                Inactive account. Credentials cannot be
                                reviewed.
                            </p>
                        </dl>
                    </section>

                    <aside
                        v-if="selected"
                        class="grid min-w-0 gap-4"
                        aria-label="History and save"
                    >
                        <section
                            v-if="canManage"
                            class="grid gap-2 rounded-[26px] bg-card p-4 shadow-card ring-1 ring-foreground/[0.04]"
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
                        <p
                            class="rounded-[22px] bg-card-quiet p-3 text-[13px] text-muted-foreground"
                        >
                            Issued documents keep the credential version they
                            were issued with.
                        </p>
                    </aside>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
// /hr/training (owner, 28 Dec 2026, prototype idea 18): the training records and the hours by staff for HR, and a
// person's own training.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Search } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import {
    ATTENDANCE,
    hoursWords,
    peopleWords,
    TRAINING_STATUS,
    trainingStatus,
} from '@/components/hr/training/training';
import type {
    OwnTraining,
    Person,
    Training,
} from '@/components/hr/training/training';
import TrainingDetail from '@/components/hr/training/TrainingDetail.vue';
import TrainingForm from '@/components/hr/training/TrainingForm.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import {
    dots,
    HR_CARD,
    HR_CHIP,
    HR_LINK,
    HR_ROW,
    HR_TABLE,
    hrDate,
} from '@/lib/hr-ui';

const props = defineProps<{
    training: {
        tab: 'records' | 'hours' | 'my';
        today: string;
        trainings?: Training[];
        people?: Person[];
        types?: Record<string, string>;
        hours?: {
            year: number;
            years: number[];
            rows: (Person & { courses: number; hours: number })[];
        };
        my?: { workerId: string | null; rows: OwnTraining[] };
    };
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const own = computed(() => props.training.tab === 'my');
const search = ref('');
const has = (...words: (string | null)[]) => {
    const text = search.value.trim().toLowerCase();

    return !text || words.some((w) => w?.toLowerCase().includes(text));
};

// ---- the records ----
const rows = computed(() =>
    (props.training.trainings ?? []).map((t) => ({
        t,
        status: trainingStatus(t, props.training.today),
    })),
);
const show = ref('all');
const pills = computed(() => {
    const count = (s: string) =>
        rows.value.filter((r) => r.status === s).length;

    return [
        { value: 'all', label: 'All', count: rows.value.length },
        { value: 'planned', label: 'Planned', count: count('planned') },
        {
            value: 'pending',
            label: 'Attendance pending',
            count: count('pending'),
            due: count('pending') > 0,
        },
        { value: 'completed', label: 'Completed', count: count('completed') },
        ...(count('cancelled')
            ? [
                  {
                      value: 'cancelled',
                      label: 'Cancelled',
                      count: count('cancelled'),
                  },
              ]
            : []),
    ];
});
const shown = computed(() =>
    rows.value.filter(
        (r) =>
            (show.value === 'all' || r.status === show.value) &&
            has(
                r.t.title,
                r.t.provider,
                ...r.t.participants.map((p) => p.name),
            ),
    ),
);

// ---- the pop-ups: one at a time ----
const dialog = reactive({
    kind: null as null | 'detail' | 'add' | 'edit' | 'people' | 'cancel',
    id: '',
});
const chosen = computed(
    () => props.training.trainings?.find((t) => t.id === dialog.id) ?? null,
);
const view = (id: string) => Object.assign(dialog, { kind: 'detail', id });
const back = () => (dialog.kind = dialog.kind === 'add' ? null : 'detail');
const close = (on: boolean) => {
    if (!on) {
        dialog.kind = null;
    }
};
const cancelling = ref(false);
const cancel = () => {
    if (!chosen.value) {
        return;
    }

    cancelling.value = true;
    router.post(
        `/hr/training/${chosen.value.id}/cancel`,
        {
            expected_lock_version: chosen.value.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (dialog.kind = null),
            onFinish: () => (cancelling.value = false),
        },
    );
};

// ---- hours by staff ----
const staff = computed(() =>
    (props.training.hours?.rows ?? []).filter((r) =>
        has(r.name, r.role, r.branch),
    ),
);
const file = (id: string) => `/hr/records/${id}?tab=training`;
const year = (step: number) => {
    const h = props.training.hours;

    return h?.years.find((y) => y === h.year + step);
};
const go = (y?: number) =>
    y && router.get('/hr/training', { tab: 'hours', year: y });
const ARROW =
    'inline-flex min-h-11 cursor-pointer items-center px-3 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-35 lg:min-h-9';
const CARD = 'flex min-w-0 flex-col gap-3 p-[18px]';
</script>

<template>
    <Head :title="own ? 'My training' : 'Training'" />
    <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h1
                    class="text-[26px] leading-tight font-bold tracking-[-0.02em]"
                >
                    {{ own ? 'My training' : 'Training' }}
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{
                        own
                            ? 'Your courses, attendance and certificates.'
                            : 'Courses, attendance and certificates of the staff.'
                    }}
                </p>
            </div>
            <Button
                v-if="training.tab === 'records'"
                class="min-h-11 sm:min-h-9"
                data-test="training-add"
                @click="dialog.kind = 'add'"
                >Add training</Button
            >
        </div>
        <HrHubTabs
            hub="people"
            current="training"
            :own="own"
            :section="training.tab"
        />
    </header>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-training"
    >
        <ErrorState
            v-if="errors.training && !dialog.kind"
            :message="errors.training"
        />

        <section
            v-if="training.tab === 'records'"
            :class="[HR_CARD, CARD]"
            aria-label="Training records"
        >
            <EmptyState
                v-if="!rows.length"
                title="No training recorded yet."
                description="Add the first one to start the records."
            />
            <template v-else>
                <div class="flex flex-wrap items-center gap-3">
                    <PolicyTabs
                        v-model="show"
                        :options="pills"
                        label="Training by status"
                        remember="hr-training"
                    />
                    <div class="relative ml-auto max-sm:w-full sm:w-64">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search training or staff"
                            aria-label="Search training or staff"
                            class="pl-10"
                        />
                    </div>
                </div>
                <OperationalTable
                    v-if="shown.length"
                    label="Training records"
                    :columns="6"
                    fit
                    min-width="820px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Training</th>
                            <th scope="col">Date</th>
                            <th scope="col" class="text-right">Hours</th>
                            <th scope="col">Participants</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="{ t, status } in shown"
                            :key="t.id"
                            class="cursor-pointer"
                            data-test="training-row"
                            @click="view(t.id)"
                        >
                            <td>
                                <span class="font-semibold">{{ t.title }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{
                                        dots(
                                            training.types?.[t.type],
                                            t.provider,
                                        )
                                    }}</span
                                >
                            </td>
                            <td class="whitespace-nowrap tabular-nums">
                                {{ hrDate(t.heldOn) }}
                            </td>
                            <td class="text-right tabular-nums">
                                {{ t.hours }}
                            </td>
                            <td class="xl:whitespace-nowrap">
                                {{ peopleWords(t, status) }}
                            </td>
                            <td>
                                <span
                                    :class="
                                        HR_CHIP[TRAINING_STATUS[status].tone]
                                    "
                                    >{{ TRAINING_STATUS[status].label }}</span
                                >
                            </td>
                            <td class="text-right">
                                <Button
                                    :variant="
                                        status === 'pending'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    :class="HR_ROW"
                                    data-test="training-open"
                                    @click.stop="view(t.id)"
                                    >{{
                                        status === 'pending'
                                            ? 'Record'
                                            : 'View'
                                    }}<span class="sr-only">
                                        {{
                                            status === 'pending'
                                                ? 'attendance of'
                                                : ''
                                        }}
                                        {{ t.title }}</span
                                    ></Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
                <EmptyState
                    v-else
                    title="No training found."
                    description="Choose another status or search."
                />
            </template>
        </section>

        <section
            v-else-if="training.hours"
            :class="[HR_CARD, CARD]"
            aria-label="Hours by staff"
            data-test="training-hours"
        >
            <div class="flex flex-wrap items-center gap-3">
                <div
                    class="flex w-fit overflow-hidden rounded-full border border-border bg-card"
                >
                    <button
                        type="button"
                        :class="ARROW"
                        :disabled="!year(-1)"
                        aria-label="Earlier year"
                        @click="go(year(-1))"
                    >
                        <ChevronLeft class="size-4" aria-hidden="true" />
                    </button>
                    <span
                        class="inline-flex items-center px-1 text-[13.5px] font-semibold tabular-nums"
                        >Year {{ training.hours.year }}</span
                    >
                    <button
                        type="button"
                        :class="ARROW"
                        :disabled="!year(1)"
                        aria-label="Later year"
                        @click="go(year(1))"
                    >
                        <ChevronRight class="size-4" aria-hidden="true" />
                    </button>
                </div>
                <div class="relative ml-auto max-sm:w-full sm:w-64">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Search staff"
                        aria-label="Search staff"
                        class="pl-10"
                    />
                </div>
            </div>
            <OperationalTable
                v-if="staff.length"
                label="Hours by staff"
                :columns="5"
                fit
                min-width="700px"
                :class="HR_TABLE"
            >
                <template #head>
                    <tr>
                        <th scope="col">Staff</th>
                        <th scope="col">Branch</th>
                        <th scope="col" class="text-right">Courses attended</th>
                        <th scope="col" class="text-right">Total hours</th>
                        <th scope="col"><span class="sr-only">Action</span></th>
                    </tr>
                </template>
                <template #body>
                    <tr
                        v-for="r in staff"
                        :key="r.id"
                        class="cursor-pointer"
                        @click="router.get(file(r.id))"
                    >
                        <td>
                            <span class="font-semibold">{{ r.name }}</span>
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ r.role }}</span
                            >
                        </td>
                        <td>{{ r.branch ?? '–' }}</td>
                        <td class="text-right tabular-nums">
                            {{ r.courses || '–' }}
                        </td>
                        <td class="text-right font-semibold tabular-nums">
                            {{ r.hours || '–' }}
                        </td>
                        <td class="text-right">
                            <Button
                                as-child
                                variant="outline"
                                :class="HR_ROW"
                                @click.stop
                            >
                                <Link :href="file(r.id)"
                                    >View<span class="sr-only">
                                        {{ r.name }}</span
                                    ></Link
                                >
                            </Button>
                        </td>
                    </tr>
                </template>
            </OperationalTable>
            <EmptyState
                v-else
                title="No staff found."
                description="Try another name."
            />
        </section>

        <section
            v-else-if="training.my"
            :class="[HR_CARD, CARD]"
            aria-label="My training"
            data-test="my-training"
        >
            <EmptyState
                v-if="!training.my.rows.length"
                title="No training yet."
                description="Your courses appear here once HR registers you."
            />
            <OperationalTable
                v-else
                label="My training"
                :columns="5"
                fit
                min-width="640px"
                :class="HR_TABLE"
            >
                <template #head>
                    <tr>
                        <th scope="col">Training</th>
                        <th scope="col">Date</th>
                        <th scope="col">Duration</th>
                        <th scope="col">Status</th>
                        <th scope="col">Certificate</th>
                    </tr>
                </template>
                <template #body>
                    <tr v-for="r in training.my.rows" :key="r.id">
                        <td>
                            <span class="font-semibold">{{ r.title }}</span>
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ r.provider }}</span
                            >
                        </td>
                        <td class="tabular-nums xl:whitespace-nowrap">
                            {{ hrDate(r.heldOn) }}
                        </td>
                        <td>{{ hoursWords(r.hours) }}</td>
                        <td>
                            <span :class="HR_CHIP[ATTENDANCE[r.status].tone]">{{
                                ATTENDANCE[r.status].label
                            }}</span>
                        </td>
                        <td>
                            <a
                                v-if="r.documentId"
                                :href="`/hr/records/${training.my.workerId}/documents/${r.documentId}`"
                                :class="HR_LINK.blue"
                                title="Opening a document is recorded."
                                >View<span class="sr-only">
                                    certificate of {{ r.title }}</span
                                ></a
                            >
                            <template v-else>–</template>
                        </td>
                    </tr>
                </template>
            </OperationalTable>
        </section>
    </div>

    <TrainingDetail
        v-if="chosen && dialog.kind === 'detail'"
        :key="chosen.id"
        :open="true"
        :training="chosen"
        :today="training.today"
        :types="training.types ?? {}"
        :errors="errors"
        @update:open="close"
        @edit="dialog.kind = 'edit'"
        @people="dialog.kind = 'people'"
        @cancel="dialog.kind = 'cancel'"
    />
    <TrainingForm
        v-if="
            dialog.kind === 'add' ||
            (chosen && (dialog.kind === 'edit' || dialog.kind === 'people'))
        "
        :open="true"
        :mode="dialog.kind"
        :training="dialog.kind === 'add' ? null : chosen"
        :people="training.people ?? []"
        :types="training.types ?? {}"
        :errors="errors"
        @update:open="(v: boolean) => !v && back()"
        @saved="back"
    />
    <OperationalConfirmDialog
        :open="dialog.kind === 'cancel'"
        title="Cancel this training?"
        description="It stays in the records as cancelled. This cannot be undone."
        :hero="{
            label: 'Training',
            value: chosen?.title,
            detail: chosen
                ? dots(
                      hrDate(chosen.heldOn),
                      `${chosen.participants.length} registered`,
                  )
                : undefined,
        }"
        destructive
        confirm-label="Cancel training"
        cancel-label="Keep it"
        processing-label="Cancelling…"
        :processing="cancelling"
        :error="errors.training"
        @update:open="(v: boolean) => !v && back()"
        @confirm="cancel"
    />
</template>

<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronRight } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import {
    areaOf,
    isBad,
    plainEvent,
    subArea,
    subLabel,
} from '@/lib/audit-words';
import { formatRoleLabel } from '@/lib/displayLabels';

// Settings > Audit logs (owner pick A, 29 Dec 2026): one list by day; a row opens its details. Secrets and credentials are
// never recorded or shown.
type Log = {
    id: number;
    event: string;
    actor: string;
    branch: string | null;
    subjectType: string | null;
    subjectId: number | null;
    occurredAt: string;
    roleNames: string[];
    /** Q-4c: a short structural note, for example "Via Call next, from the Queue board". */
    detail?: string | null;
};
const props = defineProps<{
    logs: {
        data: Log[];
        total: number;
        prev_page_url: string | null;
        next_page_url: string | null;
    };
    filters: {
        from: string | null;
        to: string | null;
        event: string | null;
        actor: number | null;
        branch: number | null;
    };
    branchOptions: Array<{ id: number; code: string; name: string }>;
    staffOptions: Array<{ id: number; name: string }>;
    /** Every event code recorded so far. */
    eventCodes: string[];
}>();
const form = reactive({
    actor: String(props.filters.actor ?? ''),
    event: props.filters.event ?? '',
    branch: String(props.filters.branch ?? ''),
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
});
const on = computed(() => Object.values(form).some(Boolean));
watch(form, () =>
    router.get(
        '/audit-logs',
        Object.fromEntries(Object.entries(form).filter(([, value]) => value)),
        { preserveScroll: true, preserveState: true, replace: true },
    ),
);
const clear = () =>
    Object.assign(form, { actor: '', event: '', branch: '', from: '', to: '' });
const persons = computed(() => [
    { value: '', label: 'All staff' },
    ...props.staffOptions.map(({ id, name }) => ({
        value: String(id),
        label: name,
    })),
]);
const activities = computed(() => {
    const areas = props.eventCodes.map((e) => `${e.split('.')[0]}.`);
    const parts = props.eventCodes.map(subArea).filter((e) => e !== null);
    const list = [
        ...[...new Set(areas)].map((value) => ({
            value,
            label: areaOf(value),
        })),
        ...[...new Set(parts)].map((value) => ({
            value,
            label: subLabel(value),
        })),
    ].sort((a, b) => a.label.localeCompare(b.label));
    // A link may carry a filter that is not one of the choices: keep it visible.
    const other =
        form.event && !list.some(({ value }) => value === form.event)
            ? [{ value: form.event, label: plainEvent(form.event) }]
            : [];

    return [{ value: '', label: 'All activities' }, ...other, ...list];
});
const branches = computed(() => [
    { value: '', label: 'All branches' },
    ...props.branchOptions.map((b) => ({ value: String(b.id), label: b.name })),
]);

const KL = 'Asia/Kuala_Lumpur';
const part = (v: string, o: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat('en-MY', { ...o, timeZone: KL }).format(
        new Date(v),
    );
const time = (v: string) => part(v, { timeStyle: 'short' }),
    day = (v: string) =>
        part(v, { day: 'numeric', month: 'short', year: 'numeric' });
const dayTitle = (v: string) =>
    day(v) === day(new Date().toISOString())
        ? 'Today'
        : day(v) === day(new Date(Date.now() - 86_400_000).toISOString())
          ? 'Yesterday'
          : part(v, {
                weekday: 'short',
                day: 'numeric',
                month: 'short',
                year: 'numeric',
            });
const days = computed(() => {
    const m = new Map<string, Log[]>();

    for (const l of props.logs.data) {
        m.set(dayTitle(l.occurredAt), [
            ...(m.get(dayTitle(l.occurredAt)) ?? []),
            l,
        ]);
    }

    return [...m];
});
const branchName = (code: string | null) =>
    props.branchOptions.find((b) => b.code === code)?.name ??
    code ??
    'All branches';
const text = (l: Log) =>
    [plainEvent(l.event), ...l.roleNames.map(formatRoleLabel)].join(' · ');
const initials = (n: string) =>
    n
        .replace(/^(Dr|Puan|Encik|Cik) /, '')
        .split(' ')
        .map((w) => w[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
const show = ref(false),
    log = ref<Log | null>(null);
const open = (l: Log) => {
    log.value = l;
    show.value = true;
};
const facts = computed<string[][]>(() =>
    !log.value
        ? []
        : [
              [
                  'Date and time',
                  `${day(log.value.occurredAt)}, ${time(log.value.occurredAt)}`,
              ],
              ['Staff', log.value.actor],
              ['Module', areaOf(log.value.event)],
              ['Branch', branchName(log.value.branch)],
              ...(log.value.roleNames.length
                  ? [
                        [
                            'Role',
                            log.value.roleNames.map(formatRoleLabel).join(', '),
                        ],
                    ]
                  : []),
              ...(log.value.subjectType
                  ? [
                        [
                            'Record',
                            `${log.value.subjectType}${log.value.subjectId ? ` #${log.value.subjectId}` : ''}`,
                        ],
                    ]
                  : []),
              ...(log.value.detail ? [['Remarks', log.value.detail]] : []),
              ['Event code', log.value.event],
          ],
);
const card = 'rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5';
const line =
    'focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>
<template>
    <Head title="Audit logs" />
    <PageFrame>
        <PageHeader title="Audit logs" />
        <div
            class="grid grid-cols-2 items-center gap-2 sm:grid-cols-3"
            :class="
                on
                    ? 'lg:grid-cols-[repeat(5,minmax(0,1fr))_auto]'
                    : 'lg:grid-cols-5'
            "
            role="group"
            aria-label="Filters"
        >
            <OperationalSelect
                v-model="form.actor"
                label="Staff"
                :options="persons"
            />
            <OperationalSelect
                v-model="form.event"
                label="Activity"
                :options="activities"
            />
            <OperationalSelect
                v-model="form.branch"
                label="Branch"
                :options="branches"
            />
            <label class="min-w-0"
                ><span class="sr-only">From date</span
                ><DateField v-model="form.from"
            /></label>
            <label class="min-w-0"
                ><span class="sr-only">To date</span
                ><DateField v-model="form.to"
            /></label>
            <button
                v-if="on"
                type="button"
                class="min-h-9 px-1 text-left text-[13px] font-medium text-link hover:underline"
                @click="clear"
            >
                Clear
            </button>
        </div>
        <section :class="card" class="p-3 sm:p-4" data-test="audit-list">
            <p
                v-if="!logs.data.length"
                class="py-8 text-center text-[14px] text-muted-foreground"
            >
                No activity found.
            </p>
            <template v-else>
                <div v-for="[title, rows] in days" :key="title">
                    <h2 class="px-2 pt-3 pb-1.5 text-[15px] font-semibold">
                        {{ title }}
                    </h2>
                    <button
                        v-for="l in rows"
                        :key="l.id"
                        type="button"
                        class="flex min-h-14 w-full items-center gap-3 rounded-[12px] px-2 text-left hover:bg-muted"
                        :class="line"
                        @click="open(l)"
                    >
                        <span
                            class="flex size-9 flex-none items-center justify-center rounded-full bg-muted text-[12px] font-semibold text-muted-foreground"
                            aria-hidden="true"
                            >{{ initials(l.actor) }}</span
                        >
                        <span class="min-w-0 flex-1"
                            ><span class="block text-[14px] font-semibold">{{
                                l.actor
                            }}</span
                            ><span
                                class="block text-[13px]"
                                :class="
                                    isBad(l.event)
                                        ? 'text-destructive'
                                        : 'text-muted-foreground'
                                "
                                >{{ text(l) }}</span
                            ></span
                        >
                        <span
                            class="hidden w-32 text-[13px] text-muted-foreground sm:block"
                            >{{ branchName(l.branch) }}</span
                        >
                        <span
                            class="flex-none text-right text-[13px] text-muted-foreground tabular-nums sm:w-20"
                            >{{ time(l.occurredAt) }}</span
                        ><ChevronRight
                            class="size-4 flex-none text-muted-foreground"
                            aria-hidden="true"
                        />
                    </button>
                </div>
            </template>
            <div class="mt-3 flex items-center justify-between gap-2 px-2">
                <span class="text-[13px] text-muted-foreground tabular-nums"
                    >{{ logs.total }} records</span
                ><span class="flex gap-2"
                    ><Button
                        v-if="logs.prev_page_url"
                        variant="outline"
                        @click="router.visit(logs.prev_page_url)"
                        >Previous</Button
                    ><Button
                        v-if="logs.next_page_url"
                        variant="outline"
                        @click="router.visit(logs.next_page_url)"
                        >Next</Button
                    ></span
                >
            </div>
        </section>
        <HrFormDialog
            v-if="log"
            v-model:open="show"
            title="Activity details"
            :hero="{
                label: 'Activity',
                value: plainEvent(log.event),
                detail: log.actor,
            }"
            width="sm:max-w-[520px]"
        >
            <dl>
                <div
                    v-for="[k, v] in facts"
                    :key="k"
                    class="grid min-h-10 grid-cols-[120px_1fr] items-center gap-3 border-b py-1.5 text-[14px] last:border-b-0"
                >
                    <dt class="text-muted-foreground">{{ k }}</dt>
                    <dd
                        class="font-medium [overflow-wrap:anywhere]"
                        :class="k === 'Event code' && 'font-mono text-[13px]'"
                    >
                        {{ v }}
                    </dd>
                </div>
            </dl>
            <template #foot
                ><Button variant="outline" @click="show = false"
                    >Close</Button
                ></template
            >
        </HrFormDialog>
    </PageFrame>
</template>

<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, reactive, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { PageFrame } from '@/components/ui/page-frame';
import { OperationalSelect } from '@/components/ui/select';
import { formatAuditEventLabel, formatRoleLabel } from '@/lib/displayLabels';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Audit logs', href: '/audit-logs' }] },
});

const props = defineProps<{
    logs: {
        data: Array<{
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
        }>;
        prev_page_url: string | null;
        next_page_url: string | null;
        total: number;
    };
    /** CL3: the filters the server applied (all optional). */
    filters: {
        from: string | null;
        to: string | null;
        event: string | null;
        actor: number | null;
        branch: number | null;
    };
    /** CL3: the branches this person may filter by. */
    branchOptions: Array<{ id: number; code: string; name: string }>;
}>();

const form = reactive({
    from: props.filters.from ?? '',
    to: props.filters.to ?? '',
    event: props.filters.event ?? '',
    actor: props.filters.actor === null ? '' : String(props.filters.actor),
    branch: props.filters.branch === null ? '' : String(props.filters.branch),
});
const branchSelectOptions = computed(() => [
    { value: '', label: 'All branches' },
    ...props.branchOptions.map((branch) => ({
        value: String(branch.id),
        label: branch.name,
    })),
]);
const hasFilters = computed(() => Object.values(form).some((v) => v !== ''));
const applyFilters = () =>
    router.get(
        '/audit-logs',
        Object.fromEntries(
            Object.entries(form).filter(([, value]) => value !== ''),
        ),
        { preserveScroll: true, replace: true },
    );
const clearFilters = () => {
    Object.assign(form, {
        from: '',
        to: '',
        event: '',
        actor: '',
        branch: '',
    });
    applyFilters();
};

// The last word of the event and its role summary (after " · ") stay together, so the role never wraps alone.
const eventParts = (event: string, roleNames: string[]) => {
    const label = formatAuditEventLabel(event, roleNames);
    const cut = label.lastIndexOf(' · ');
    const head = cut < 0 ? label : label.slice(0, cut);
    const tail = cut < 0 ? '' : label.slice(cut + 3);
    const space = head.lastIndexOf(' ');

    return {
        lead: space < 0 ? '' : head.slice(0, space + 1),
        last: space < 0 ? head : head.slice(space + 1),
        tail,
    };
};

// Stage 3: choosing a row shows its detail at the right. Rows stay read-only.
const selectedId = ref<number | null>(props.logs.data[0]?.id ?? null);
const selected = computed(
    () =>
        props.logs.data.find((log) => log.id === selectedId.value) ??
        props.logs.data[0] ??
        null,
);

// The dot is grey unless the event name means something defined (a failure or refusal is red); the word beside it carries the meaning.
const dotClass = (event: string) => {
    // Grey unless the event means something defined: a refusal or failure is red.
    if (/(failed|denied|rejected|refused|void|revoked|locked)/.test(event)) {
        return 'bg-destructive';
    }

    return 'bg-muted-foreground';
};
const branchName = computed(
    () => usePage().props.branchContext?.active?.name ?? null,
);

const formatTime = (value: string) =>
    new Intl.DateTimeFormat('en-MY', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(value));
</script>

<template>
    <Head title="Audit logs" />
    <PageFrame>
        <header class="min-w-0 space-y-1">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
            >
                Audit logs
            </h1>
            <p class="text-[13px] text-muted-foreground">
                Append-oriented security and administration history.
            </p>
            <p
                v-if="branchName"
                class="text-[12.5px] text-muted-foreground"
                data-test="page-branch"
            >
                {{ branchName }}
            </p>
        </header>
        <div
            class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_320px]"
            data-test="audit-workspace"
        >
            <div class="flex min-w-0 flex-col gap-3.5">
                <form
                    class="flex flex-wrap items-end gap-3 rounded-[14px] border bg-card p-3.5 shadow-card"
                    aria-label="Filter audit log"
                    data-test="audit-filters"
                    @submit.prevent="applyFilters"
                >
                    <label
                        class="grid min-w-0 gap-1.5 text-[13px] font-medium text-muted-foreground max-sm:w-full"
                        >From<DateField v-model="form.from" :echo="false"
                    /></label>
                    <label
                        class="grid min-w-0 gap-1.5 text-[13px] font-medium text-muted-foreground max-sm:w-full"
                        >To<DateField v-model="form.to" :echo="false"
                    /></label>
                    <label
                        class="grid min-w-0 flex-[1_1_200px] gap-1.5 text-[13px] font-medium text-muted-foreground max-sm:w-full"
                        >Event starts with
                        <Input
                            v-model="form.event"
                            placeholder="billing."
                            maxlength="80"
                            autocomplete="off"
                    /></label>
                    <label
                        class="grid min-w-0 gap-1.5 text-[13px] font-medium text-muted-foreground max-sm:w-full sm:w-28"
                        >Actor #
                        <Input
                            v-model="form.actor"
                            inputmode="numeric"
                            pattern="[0-9]*"
                            autocomplete="off"
                    /></label>
                    <div class="min-w-0 max-sm:w-full sm:w-48">
                        <OperationalSelect
                            id="audit-filter-branch"
                            v-model="form.branch"
                            label="Branch"
                            :options="branchSelectOptions"
                        />
                    </div>
                    <div class="flex gap-2 max-sm:w-full">
                        <Button type="submit">Apply filters</Button>
                        <Button
                            v-if="hasFilters"
                            type="button"
                            variant="outline"
                            @click="clearFilters"
                            >Clear</Button
                        >
                    </div>
                </form>
                <section
                    class="min-w-0 rounded-[14px] border bg-card p-3 shadow-card sm:p-3.5"
                >
                    <div class="px-2.5 pt-1 pb-3">
                        <h2 class="text-[15px] font-semibold tabular-nums">
                            {{ logs.total }} recorded event{{
                                logs.total === 1 ? '' : 's'
                            }}
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            Sensitive credentials and token values are never
                            recorded.
                        </p>
                    </div>
                    <div
                        class="hidden gap-3.5 px-2.5 pb-1.5 text-[12.5px] font-semibold text-muted-foreground md:flex"
                        aria-hidden="true"
                    >
                        <span class="w-40 flex-none">Time</span>
                        <span class="min-w-0 flex-[1_1_240px]">Event</span>
                        <span class="w-28 flex-none">Actor</span>
                        <span class="w-24 flex-none">Context</span>
                    </div>
                    <p
                        v-if="logs.data.length === 0"
                        class="px-2.5 py-6 text-center text-[13px] text-muted-foreground"
                        data-test="audit-empty"
                    >
                        No audit events match these filters.
                    </p>
                    <ul class="flex flex-col gap-0.5" aria-label="Audit log">
                        <li v-for="log in logs.data" :key="log.id">
                            <button
                                type="button"
                                :aria-pressed="selected?.id === log.id"
                                class="grid min-h-12 w-full grid-cols-[10rem_minmax(0,1fr)] gap-x-3 gap-y-1 rounded-[12px] px-2.5 py-2 text-left transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-pressed:bg-muted md:flex md:items-start md:gap-3.5"
                                @click="selectedId = log.id"
                            >
                                <span
                                    class="text-[13px] text-muted-foreground tabular-nums md:w-40 md:flex-none"
                                    >{{ formatTime(log.occurredAt) }}</span
                                >
                                <span class="min-w-0 md:flex-[1_1_240px]">
                                    <span class="flex items-start gap-2">
                                        <span
                                            class="mt-1.5 size-2 flex-none rounded-full"
                                            :class="dotClass(log.event)"
                                            aria-hidden="true"
                                        ></span>
                                        <span class="text-sm font-medium"
                                            >{{
                                                eventParts(
                                                    log.event,
                                                    log.roleNames,
                                                ).lead
                                            }}<span class="whitespace-nowrap"
                                                >{{
                                                    eventParts(
                                                        log.event,
                                                        log.roleNames,
                                                    ).last
                                                }}<template
                                                    v-if="
                                                        eventParts(
                                                            log.event,
                                                            log.roleNames,
                                                        ).tail
                                                    "
                                                    >{{
                                                        ' · ' +
                                                        eventParts(
                                                            log.event,
                                                            log.roleNames,
                                                        ).tail
                                                    }}</template
                                                ></span
                                            ></span
                                        >
                                    </span>
                                    <span v-if="log.detail" class="block pl-4"
                                        ><span
                                            v-if="log.detail"
                                            class="text-xs text-muted-foreground"
                                            data-testid="audit-detail"
                                            >{{ log.detail }}</span
                                        ></span
                                    >
                                    <span
                                        v-if="log.subjectType"
                                        class="block pl-4 text-[12.5px] text-muted-foreground tabular-nums"
                                    >
                                        {{ log.subjectType
                                        }}<template v-if="log.subjectId">
                                            #{{ log.subjectId }}</template
                                        >
                                    </span>
                                </span>
                                <span
                                    class="text-[13px] md:w-28 md:flex-none"
                                    >{{ log.actor }}</span
                                >
                                <span
                                    class="min-w-0 text-[13px] text-muted-foreground md:w-24 md:flex-none"
                                    >{{ log.branch ?? 'Organisation' }}</span
                                >
                            </button>
                        </li>
                    </ul>
                    <div
                        v-if="logs.prev_page_url || logs.next_page_url"
                        class="mt-3 flex justify-end gap-2 px-1.5"
                    >
                        <Button
                            v-if="logs.prev_page_url"
                            variant="outline"
                            as-child
                            ><Link :href="logs.prev_page_url"
                                >Previous</Link
                            ></Button
                        ><Button
                            v-if="logs.next_page_url"
                            variant="outline"
                            as-child
                            ><Link :href="logs.next_page_url"
                                >Next</Link
                            ></Button
                        >
                    </div>
                </section>
            </div>

            <aside class="flex min-w-0 flex-col gap-3.5">
                <section
                    v-if="selected"
                    class="flex flex-col gap-2.5 rounded-[14px] border bg-card p-4 shadow-card"
                    aria-label="Selected event"
                    data-test="audit-detail-panel"
                >
                    <span class="text-[12.5px] text-muted-foreground"
                        >Event</span
                    >
                    <h2
                        class="font-mono text-base font-semibold [overflow-wrap:anywhere]"
                    >
                        {{ selected.event }}
                    </h2>
                    <dl class="flex flex-col text-[13px]">
                        <div
                            class="flex min-h-8 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Time</dt>
                            <dd class="text-right font-medium tabular-nums">
                                {{ formatTime(selected.occurredAt) }}
                            </dd>
                        </div>
                        <div
                            class="flex min-h-8 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Actor</dt>
                            <dd class="text-right font-medium">
                                {{ selected.actor }}
                            </dd>
                        </div>
                        <div
                            v-if="selected.roleNames.length"
                            class="flex min-h-8 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Roles</dt>
                            <dd class="text-right font-medium">
                                {{
                                    selected.roleNames
                                        .map(formatRoleLabel)
                                        .join(', ')
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="selected.subjectType"
                            class="flex min-h-8 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Subject</dt>
                            <dd class="text-right font-medium tabular-nums">
                                {{ selected.subjectType
                                }}<template v-if="selected.subjectId">
                                    #{{ selected.subjectId }}</template
                                >
                            </dd>
                        </div>
                        <div
                            class="flex min-h-8 items-center justify-between gap-3 py-1"
                        >
                            <dt class="text-muted-foreground">Branch</dt>
                            <dd class="text-right font-medium">
                                {{ selected.branch ?? 'Organisation' }}
                            </dd>
                        </div>
                    </dl>
                    <div
                        v-if="selected.detail"
                        class="rounded-[12px] bg-card-quiet p-3 text-[13px]"
                    >
                        {{ selected.detail }}
                    </div>
                </section>
                <section
                    class="flex flex-col gap-2 rounded-[14px] bg-card p-4 shadow-card"
                    aria-labelledby="audit-how"
                    data-test="audit-how"
                >
                    <h2 id="audit-how" class="text-[15px] font-semibold">
                        How the log works
                    </h2>
                    <p class="text-[13px]">
                        Rows are only ever added, never edited or deleted. If an
                        audit row cannot be written, the action it describes
                        does not happen.
                    </p>
                    <p class="text-[12.5px] text-muted-foreground">
                        Visible to roles that hold audit.view.organisation. Ids
                        and codes only: never credentials, tokens, note text or
                        patient values.
                    </p>
                </section>
            </aside>
        </div>
    </PageFrame>
</template>

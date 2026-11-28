<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { formatAuditEventLabel, formatRoleLabel } from '@/lib/displayLabels';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Audit Logs', href: '/audit-logs' }] },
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
}>();

// Stage 3: choosing a row shows its detail at the right. Rows stay read-only.
const selectedId = ref<number | null>(props.logs.data[0]?.id ?? null);
const selected = computed(
    () =>
        props.logs.data.find((log) => log.id === selectedId.value) ??
        props.logs.data[0] ??
        null,
);

// The dot only repeats what the event name already says (word beside it): failures red, access and status changes amber.
const dotClass = (event: string) => {
    if (/(failed|denied|rejected|refused|void|revoked|locked)/.test(event)) {
        return 'bg-destructive';
    }

    if (/(role|access|attached|detached|status|branch|password)/.test(event)) {
        return 'bg-warning';
    }

    if (/(created|approved|accepted|finalised|issued|called)/.test(event)) {
        return 'bg-success';
    }

    return 'bg-muted-foreground';
};

const formatTime = (value: string) =>
    new Intl.DateTimeFormat('en-MY', {
        dateStyle: 'medium',
        timeStyle: 'short',
        timeZone: 'Asia/Kuala_Lumpur',
    }).format(new Date(value));
</script>

<template>
    <Head title="Audit Logs" />
    <PageFrame>
        <header class="min-w-0 space-y-1">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
            >
                Audit Logs
            </h1>
            <p class="text-[13px] text-muted-foreground">
                Append-oriented security and administration history.
            </p>
        </header>
        <div
            class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_320px]"
            data-test="audit-workspace"
        >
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
                <ul class="flex flex-col gap-0.5" aria-label="Audit log">
                    <li v-for="log in logs.data" :key="log.id">
                        <button
                            type="button"
                            :aria-pressed="selected?.id === log.id"
                            class="flex min-h-12 w-full flex-col gap-1 rounded-[12px] px-2.5 py-2 text-left transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-pressed:bg-muted md:flex-row md:items-start md:gap-3.5"
                            @click="selectedId = log.id"
                        >
                            <span
                                class="w-40 flex-none text-[13px] text-muted-foreground tabular-nums"
                                >{{ formatTime(log.occurredAt) }}</span
                            >
                            <span class="min-w-0 flex-[1_1_240px]">
                                <span class="flex items-start gap-2">
                                    <span
                                        class="mt-1.5 size-2 flex-none rounded-full"
                                        :class="dotClass(log.event)"
                                        aria-hidden="true"
                                    ></span>
                                    <span class="text-sm font-medium">{{
                                        formatAuditEventLabel(
                                            log.event,
                                            log.roleNames,
                                        )
                                    }}</span>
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
                            <span class="w-28 flex-none text-[13px]">{{
                                log.actor
                            }}</span>
                            <span
                                class="w-24 flex-none text-[13px] text-muted-foreground"
                                >{{ log.branch ?? 'Organisation' }}</span
                            >
                        </button>
                    </li>
                </ul>
                <div
                    v-if="logs.prev_page_url || logs.next_page_url"
                    class="mt-3 flex justify-end gap-2 px-1.5"
                >
                    <Button v-if="logs.prev_page_url" variant="outline" as-child
                        ><Link :href="logs.prev_page_url"
                            >Previous</Link
                        ></Button
                    ><Button
                        v-if="logs.next_page_url"
                        variant="outline"
                        as-child
                        ><Link :href="logs.next_page_url">Next</Link></Button
                    >
                </div>
            </section>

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
                    class="flex flex-col gap-1.5 rounded-[14px] border bg-card p-4 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">How the log works</h2>
                    <p class="text-[13px]">
                        Rows are only ever added, never edited or deleted. If an
                        audit row cannot be written, the action it describes
                        does not happen.
                    </p>
                </section>
            </aside>
        </div>
    </PageFrame>
</template>

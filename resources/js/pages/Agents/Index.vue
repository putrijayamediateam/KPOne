<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AgentHub from '@/components/agents/AgentHub.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { StatusBadge } from '@/components/ui/status';
import { formatDateTime } from '@/lib/presentation';

type Light = 'green' | 'yellow' | 'red' | 'grey';

type AgentRow = {
    id: number;
    code: string;
    displayName: string;
    jobTitle: string;
    department: string | null;
    kind: 'build' | 'runtime';
    isEnabled: boolean;
    lockVersion: number;
    tools: string[];
    light: Light;
    currentTask: string | null;
    lastStep: string | null;
    lastStepAt: string | null;
};

type ActivityRow = {
    id: number;
    agent: string | null;
    taskType: string;
    branch: string | null;
    status: string;
    scheduled: boolean;
    startedAt: string | null;
    finishedAt: string | null;
    lastStep: string | null;
    errorCode: string | null;
};

const props = defineProps<{
    canManage: boolean;
    canConnect: boolean;
    agents: AgentRow[];
    activity: ActivityRow[];
}>();

// Page review option C: agent cards and one detail panel. Everything here is computed from the props already sent.
const selectedId = ref<number | null>(null);
const current = computed(
    () =>
        props.agents.find((agent) => agent.id === selectedId.value) ??
        props.agents[0] ??
        null,
);
const enabledCount = computed(
    () => props.agents.filter((agent) => agent.isEnabled).length,
);
// Page review (owner, 8 Dec 2026), option C: one "today" line from the runs already sent (the latest 25).
const malaysiaDay = (value: string | Date) =>
    new Date(value).toLocaleDateString('en-CA', {
        timeZone: 'Asia/Kuala_Lumpur',
    });
const todayLine = computed(() => {
    const today = malaysiaDay(new Date());
    const runs = props.activity.filter(
        (run) => run.startedAt && malaysiaDay(run.startedAt) === today,
    ).length;
    const waiting = props.activity.filter(
        (run) => run.status === 'awaiting_approval',
    ).length;

    return `Today: ${runs} ${runs === 1 ? 'run' : 'runs'} · ${
        waiting === 0 ? 'nothing waiting for you' : `${waiting} waiting for you`
    }`;
});
const page = usePage();
const permissions = computed<string[]>(
    () => (page.props.auth as { permissions?: string[] })?.permissions ?? [],
);
const canSummary = computed(() =>
    permissions.value.includes('ai_daily_summary.view.branch'),
);
const canInbox = computed(
    () =>
        permissions.value.includes('ai_proposals.view.branch') &&
        Boolean(page.props.branchContext?.active),
);
// The card already says AI agent; the title drops its "(AI agent)" ending.
const role = (title: string) => title.replace(/\s*\(AI agent\)$/, '');
// Data source codes read as words: "inventory.stock_review" becomes "Stock review".
const sourceName = (code: string) => {
    const words = code
        .replace(/^(insights|inventory)\./, '')
        .replace(/[._]/g, ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
};
const sourcesText = (count: number) =>
    count === 0
        ? 'reads no clinic data'
        : `reads ${count} ${count === 1 ? 'source' : 'sources'}`;
const currentRuns = computed(() =>
    current.value
        ? props.activity.filter(
              (run) => run.agent === current.value?.displayName,
          )
        : [],
);
const initials = (name: string) =>
    name
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');

const lightLabels: Record<Light, string> = {
    green: 'Working',
    yellow: 'Waiting for approval',
    red: 'Last run failed',
    grey: 'Idle',
};
// The agent cards show a short state word; the detail panel keeps the full wording.
const lightShort: Record<Light, string> = {
    green: 'Working',
    yellow: 'Waiting',
    red: 'Failed',
    grey: 'Idle',
};
const lightClasses: Record<Light, string> = {
    green: 'bg-success',
    yellow: 'bg-warning',
    red: 'bg-destructive',
    grey: 'bg-muted-foreground/40',
};
type Tone = 'neutral' | 'accent' | 'success' | 'warning' | 'danger';
const runTones: Record<string, Tone> = {
    working: 'accent',
    awaiting_approval: 'warning',
    completed: 'success',
    failed: 'danger',
};
const runTone = (status: string): Tone => runTones[status] ?? 'neutral';
const taskLabel = (taskType: string): string => {
    const words = taskType.replaceAll('_', ' ');

    return words.charAt(0).toUpperCase() + words.slice(1);
};

const confirming = ref<AgentRow | null>(null);
const processing = ref(false);
const error = ref('');
const askToggle = (agent: AgentRow) => {
    error.value = '';
    confirming.value = agent;
};
const closeDialog = (open: boolean) => {
    if (!open) {
        confirming.value = null;
    }
};
const toggle = () => {
    const agent = confirming.value;

    if (!agent) {
        return;
    }

    processing.value = true;
    router.post(
        `/agents/${agent.id}/enabled`,
        { is_enabled: !agent.isEnabled, lock_version: agent.lockVersion },
        {
            preserveScroll: true,
            onSuccess: () => {
                confirming.value = null;
            },
            onError: (errors) => {
                error.value =
                    errors.lock_version ??
                    errors.is_enabled ??
                    'This change was not saved.';
            },
            onFinish: () => {
                processing.value = false;
            },
        },
    );
};
</script>

<template>
    <Head title="AI agents" />
    <PageFrame width="wide">
        <AgentHub current="agents" />

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_380px]">
            <div class="flex min-w-0 flex-col gap-4">
                <section
                    class="flex flex-wrap items-center gap-x-4 gap-y-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
                    data-test="agents-today"
                >
                    <div class="min-w-0 flex-1 basis-72">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            {{ todayLine }}
                        </h2>
                        <p
                            class="mt-1 text-[13px] text-muted-foreground"
                            data-test="agents-notice"
                        >
                            These are AI agents, not staff. They propose work
                            for people to approve and change no clinic data.
                            KPJaya sends nothing to any AI service.
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-if="canSummary"
                            variant="outline"
                            class="max-lg:min-h-11"
                            as-child
                        >
                            <Link href="/agents/daily-summary">
                                Daily summary
                            </Link>
                        </Button>
                        <Button
                            v-if="canInbox"
                            class="max-lg:min-h-11"
                            as-child
                        >
                            <Link href="/agents/inbox">Approval inbox</Link>
                        </Button>
                    </div>
                </section>

                <section aria-labelledby="agents" class="flex flex-col gap-2.5">
                    <div class="flex items-baseline justify-between px-1">
                        <h2
                            id="agents"
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Agents
                        </h2>
                        <span class="text-[13px] text-muted-foreground"
                            >{{ enabledCount }} switched on</span
                        >
                    </div>
                    <div
                        v-if="agents.length === 0"
                        class="rounded-2xl bg-card p-5 text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
                    >
                        No AI agents are registered yet.
                    </div>
                    <ul v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <li
                            v-for="agent in agents"
                            :key="agent.id"
                            class="relative flex min-w-0 flex-col gap-2.5 rounded-2xl bg-card p-4 shadow-card transition-shadow dark:ring-1 dark:ring-white/5"
                            :class="
                                current?.id === agent.id &&
                                'ring-2 ring-primary dark:ring-2 dark:ring-primary'
                            "
                            :data-test="`agent-${agent.code}`"
                        >
                            <div class="flex min-w-0 items-center gap-2.5">
                                <span
                                    class="flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-[13px] font-semibold"
                                    aria-hidden="true"
                                    >{{ initials(agent.displayName) }}</span
                                >
                                <button
                                    type="button"
                                    class="min-w-0 flex-1 text-left after:absolute after:inset-0 after:rounded-2xl focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ring"
                                    :aria-pressed="current?.id === agent.id"
                                    @click="selectedId = agent.id"
                                >
                                    <span
                                        class="block truncate font-semibold"
                                        >{{ agent.displayName }}</span
                                    >
                                    <span
                                        class="block truncate text-[13px] text-muted-foreground"
                                        :title="role(agent.jobTitle)"
                                        >{{ role(agent.jobTitle) }}</span
                                    >
                                </button>
                                <button
                                    v-if="canManage"
                                    type="button"
                                    role="switch"
                                    class="relative z-10 inline-flex h-[26px] w-11 shrink-0 items-center rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring max-lg:my-2.5"
                                    :class="
                                        agent.isEnabled
                                            ? 'bg-success'
                                            : 'bg-muted-foreground/40'
                                    "
                                    :aria-checked="agent.isEnabled"
                                    :aria-label="
                                        agent.isEnabled
                                            ? `Disable ${agent.displayName}`
                                            : `Enable ${agent.displayName}`
                                    "
                                    :data-test="`toggle-${agent.code}`"
                                    @click="askToggle(agent)"
                                >
                                    <span
                                        class="inline-block size-[22px] rounded-full bg-white shadow transition-transform"
                                        :class="
                                            agent.isEnabled
                                                ? 'translate-x-[20px]'
                                                : 'translate-x-[2px]'
                                        "
                                    />
                                </button>
                                <StatusBadge
                                    v-else
                                    :status="
                                        agent.isEnabled ? 'enabled' : 'disabled'
                                    "
                                    :label="agent.isEnabled ? 'On' : 'Off'"
                                    :tone="
                                        agent.isEnabled ? 'success' : 'neutral'
                                    "
                                />
                            </div>
                            <p
                                class="flex items-center gap-1.5 text-[13px] text-muted-foreground"
                            >
                                <span
                                    class="size-2 shrink-0 rounded-full"
                                    :class="lightClasses[agent.light]"
                                    aria-hidden="true"
                                />
                                {{ lightShort[agent.light] }} ·
                                {{ sourcesText(agent.tools.length) }}
                            </p>
                        </li>
                    </ul>
                </section>
            </div>

            <aside
                v-if="current"
                class="flex min-w-0 flex-col gap-3.5 rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-test="agent-detail"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-12 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-semibold"
                        aria-hidden="true"
                        >{{ initials(current.displayName) }}</span
                    >
                    <div class="min-w-0">
                        <h2
                            class="truncate text-[18px] font-semibold tracking-[-0.01em]"
                        >
                            {{ current.displayName }}
                        </h2>
                        <p class="truncate text-[13px] text-muted-foreground">
                            {{ role(current.jobTitle) }}
                            <template v-if="current.department">
                                · {{ current.department }}
                            </template>
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <StatusBadge
                        status="ai_agent"
                        label="AI agent"
                        tone="accent"
                    />
                    <StatusBadge
                        :status="current.isEnabled ? 'enabled' : 'disabled'"
                        :label="
                            current.isEnabled ? 'Switched on' : 'Switched off'
                        "
                        :tone="current.isEnabled ? 'success' : 'neutral'"
                    />
                </div>
                <dl class="flex flex-col text-[13px]">
                    <div
                        class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                    >
                        <dt class="text-muted-foreground">Status</dt>
                        <dd class="text-right font-medium">
                            {{ lightLabels[current.light] }}
                        </dd>
                    </div>
                    <div
                        class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                    >
                        <dt class="text-muted-foreground">Last run</dt>
                        <dd class="text-right font-medium">
                            {{
                                currentRuns[0]
                                    ? formatDateTime(currentRuns[0].startedAt)
                                    : 'Not yet'
                            }}
                        </dd>
                    </div>
                    <div
                        v-if="current.currentTask"
                        class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                    >
                        <dt class="text-muted-foreground">Now</dt>
                        <dd class="text-right font-medium">
                            {{ current.currentTask }}
                        </dd>
                    </div>
                    <div
                        v-if="current.kind === 'build'"
                        class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                    >
                        <dt class="text-muted-foreground">Works</dt>
                        <dd class="text-right font-medium">
                            In the office only
                        </dd>
                    </div>
                </dl>
                <div>
                    <h3 class="text-[13px] font-semibold">Reads</h3>
                    <div
                        v-if="current.tools.length"
                        class="mt-2 flex flex-wrap gap-1.5"
                    >
                        <span
                            v-for="tool in current.tools"
                            :key="tool"
                            class="rounded-full bg-muted px-2.5 py-1 text-[12.5px]"
                            >{{ sourceName(tool) }}</span
                        >
                    </div>
                    <p v-else class="mt-1 text-[13px] text-muted-foreground">
                        No clinic data
                    </p>
                </div>
                <div>
                    <h3 id="activity" class="text-[13px] font-semibold">
                        Recent activity
                    </h3>
                    <p
                        v-if="activity.length === 0"
                        class="mt-2 border-l-2 border-border pl-3 text-[13px] text-muted-foreground"
                    >
                        No agent has run yet.
                    </p>
                    <p
                        v-else-if="currentRuns.length === 0"
                        class="mt-2 border-l-2 border-border pl-3 text-[13px] text-muted-foreground"
                    >
                        No runs yet.
                    </p>
                    <ol
                        v-else
                        class="mt-2 flex flex-col gap-3 border-l-2 border-border pl-3"
                        aria-labelledby="activity"
                    >
                        <li
                            v-for="run in currentRuns"
                            :key="run.id"
                            class="relative min-w-0 text-[13px]"
                        >
                            <span
                                class="absolute top-1.5 -left-[17px] size-2 rounded-full bg-border"
                                aria-hidden="true"
                            />
                            <div
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <span class="font-medium">{{
                                    taskLabel(run.taskType)
                                }}</span>
                                <StatusBadge
                                    :status="run.status"
                                    :tone="runTone(run.status)"
                                />
                            </div>
                            <p class="text-muted-foreground tabular-nums">
                                {{ formatDateTime(run.startedAt) }} ·
                                {{
                                    run.scheduled
                                        ? 'Scheduled'
                                        : 'Asked by staff'
                                }}
                                · {{ run.branch ?? 'All branches' }}
                            </p>
                            <p
                                v-if="run.lastStep"
                                class="break-words text-muted-foreground"
                            >
                                {{ run.lastStep }}
                            </p>
                            <p
                                v-if="run.errorCode"
                                class="text-muted-foreground"
                            >
                                Error {{ run.errorCode }}
                            </p>
                        </li>
                    </ol>
                </div>
            </aside>
        </div>

        <OperationalConfirmDialog
            :open="confirming !== null"
            :title="
                confirming?.isEnabled
                    ? 'Disable this agent?'
                    : 'Enable this agent?'
            "
            :description="
                confirming?.isEnabled
                    ? 'A disabled agent starts no new tasks. Its history is kept.'
                    : 'The agent may start tasks again under its fixed rules.'
            "
            :hero="{
                label: 'Agent',
                value: confirming?.displayName,
                detail: confirming?.isEnabled ? 'Now enabled' : 'Now disabled',
            }"
            :confirm-label="confirming?.isEnabled ? 'Disable' : 'Enable'"
            :processing="processing"
            :destructive="confirming?.isEnabled ?? false"
            :error="error"
            @update:open="closeDialog"
            @confirm="toggle"
        />
    </PageFrame>
</template>

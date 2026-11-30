<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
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

// Stage 3: three panes like the demo. Everything here is computed from the props already sent.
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
const countLight = (light: Light) =>
    props.agents.filter((agent) => agent.light === light).length;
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
// The narrow list shows a short state word; the detail card and the strip keep the full wording.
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
        <PageHeader
            title="AI agents"
            description="The AI agents registered in KPOne and what they did recently."
        >
            <template #actions>
                <Button class="max-lg:min-h-11" as-child>
                    <Link href="/agents/office" data-test="agent-office-link">
                        Open agent office
                    </Link>
                </Button>
                <Button
                    v-if="canConnect"
                    variant="outline"
                    class="max-lg:min-h-11"
                    as-child
                >
                    <Link
                        href="/agents/connected-apps"
                        data-test="connected-apps-link"
                    >
                        Connected apps
                    </Link>
                </Button>
            </template>
        </PageHeader>
        <p class="text-sm text-muted-foreground" data-test="agents-notice">
            These are AI agents, not staff. They follow fixed rules over KPOne
            data, propose work for people to approve and change no clinic data.
            KPOne sends nothing to any AI service.
        </p>

        <div
            class="grid items-start gap-4 lg:grid-cols-[300px_minmax(0,1fr)] xl:grid-cols-[300px_minmax(0,1fr)_320px]"
        >
            <section
                class="min-w-0 rounded-[14px] bg-card p-3 shadow-card"
                aria-labelledby="agents"
            >
                <div class="flex items-center justify-between px-2 pb-2">
                    <h2
                        id="agents"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Registered agents
                    </h2>
                    <span class="text-[12.5px] text-muted-foreground"
                        >{{ enabledCount }} on</span
                    >
                </div>
                <div
                    v-if="agents.length === 0"
                    class="rounded-lg border border-dashed p-5 text-sm text-muted-foreground"
                >
                    No AI agents are registered yet.
                </div>
                <ul v-else class="flex flex-col gap-1">
                    <li
                        v-for="agent in agents"
                        :key="agent.id"
                        class="flex min-w-0 items-center gap-2 rounded-[12px] px-2 py-1.5 transition-colors"
                        :class="
                            current?.id === agent.id
                                ? 'bg-muted shadow-[inset_3px_0_0_var(--accent-blue)]'
                                : 'hover:bg-muted/60'
                        "
                        :data-test="`agent-${agent.code}`"
                    >
                        <button
                            type="button"
                            class="flex min-h-11 min-w-0 flex-1 items-center gap-2.5 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :aria-pressed="current?.id === agent.id"
                            @click="selectedId = agent.id"
                        >
                            <span
                                class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-[12.5px] font-semibold"
                                aria-hidden="true"
                                >{{ initials(agent.displayName) }}</span
                            >
                            <span class="min-w-0 flex-1">
                                <span class="flex items-center gap-1.5">
                                    <span
                                        class="size-2 shrink-0 rounded-full"
                                        :class="lightClasses[agent.light]"
                                        :title="lightLabels[agent.light]"
                                        aria-hidden="true"
                                    />
                                    <span class="truncate font-medium">{{
                                        agent.displayName
                                    }}</span>
                                </span>
                                <span
                                    class="block truncate text-[12.5px] text-muted-foreground"
                                    >{{ agent.jobTitle }} ·
                                    {{ lightShort[agent.light] }}</span
                                >
                            </span>
                        </button>
                        <button
                            v-if="canManage"
                            type="button"
                            role="switch"
                            class="relative inline-flex h-[26px] w-11 shrink-0 items-center rounded-full transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring max-lg:my-2.5"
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
                            :status="agent.isEnabled ? 'enabled' : 'disabled'"
                            :label="agent.isEnabled ? 'Enabled' : 'Disabled'"
                            :tone="agent.isEnabled ? 'success' : 'neutral'"
                        />
                    </li>
                </ul>
            </section>

            <div class="flex min-w-0 flex-col gap-4">
                <div
                    class="grid grid-cols-2 gap-2.5 2xl:grid-cols-4"
                    data-test="agents-strip"
                >
                    <div
                        v-for="item in [
                            { v: agents.length, k: 'Registered' },
                            { v: countLight('green'), k: lightLabels.green },
                            {
                                v: countLight('yellow'),
                                k: lightLabels.yellow,
                            },
                            { v: countLight('red'), k: lightLabels.red },
                        ]"
                        :key="item.k"
                        class="flex min-w-0 items-baseline gap-2 rounded-[14px] px-4 py-2.5"
                        :class="
                            item.k === 'Registered'
                                ? 'bg-gradient-to-r from-[#007aff] to-[#0a84ff] text-white'
                                : 'bg-card shadow-card'
                        "
                    >
                        <span
                            class="text-lg font-semibold tracking-[-0.02em] tabular-nums"
                            >{{ item.v }}</span
                        >
                        <span
                            class="text-[12.5px]"
                            :class="
                                item.k === 'Registered'
                                    ? 'text-white/90'
                                    : 'text-muted-foreground'
                            "
                            >{{ item.k }}</span
                        >
                    </div>
                </div>

                <section
                    class="min-w-0 rounded-[14px] bg-card p-4 shadow-card"
                    aria-labelledby="activity"
                >
                    <h2 id="activity" class="text-[17px] font-semibold">
                        Recent activity
                        <template v-if="current">
                            · {{ current.displayName }}
                        </template>
                    </h2>
                    <p class="mt-1 text-[12.5px] text-muted-foreground">
                        The latest 25 agent tasks. Times are shown in Malaysia
                        time.
                    </p>
                    <div
                        v-if="activity.length === 0"
                        class="mt-3 rounded-lg border border-dashed p-5 text-sm text-muted-foreground"
                    >
                        No agent has run yet.
                    </div>
                    <div
                        v-else-if="currentRuns.length === 0"
                        class="mt-3 rounded-lg border border-dashed p-5 text-sm text-muted-foreground"
                    >
                        No runs yet.
                    </div>
                    <ul v-else class="mt-3 flex flex-col">
                        <li
                            v-for="run in currentRuns"
                            :key="run.id"
                            class="grid gap-x-3 gap-y-1 border-b py-2.5 text-sm last:border-0 md:grid-cols-[150px_minmax(0,1fr)_auto] md:items-start"
                        >
                            <span
                                class="text-[13px] text-muted-foreground tabular-nums"
                                >{{ formatDateTime(run.startedAt) }}</span
                            >
                            <span class="min-w-0 font-medium">
                                {{ taskLabel(run.taskType) }}
                                <span
                                    class="block text-[12.5px] font-normal text-muted-foreground"
                                    >{{
                                        run.scheduled
                                            ? 'Scheduled'
                                            : 'Asked by staff'
                                    }}
                                    · {{ run.branch ?? 'All' }}</span
                                >
                                <span
                                    class="block text-[12.5px] font-normal break-words text-muted-foreground"
                                    >{{ run.lastStep ?? '—' }}</span
                                >
                            </span>
                            <span class="md:justify-self-end">
                                <StatusBadge
                                    :status="run.status"
                                    :tone="runTone(run.status)"
                                />
                                <span
                                    v-if="run.errorCode"
                                    class="block font-mono text-[12.5px] text-muted-foreground"
                                    >{{ run.errorCode }}</span
                                >
                            </span>
                        </li>
                    </ul>
                </section>
            </div>

            <aside
                v-if="current"
                class="flex min-w-0 flex-col gap-3.5 lg:col-span-2 xl:col-span-1"
                data-test="agent-detail"
            >
                <section
                    class="flex flex-col gap-2.5 rounded-[14px] bg-card p-4 shadow-card"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-11 shrink-0 items-center justify-center rounded-full bg-muted text-sm font-semibold"
                            aria-hidden="true"
                            >{{ initials(current.displayName) }}</span
                        >
                        <div class="min-w-0">
                            <span
                                class="block font-mono text-[12.5px] text-muted-foreground"
                                >{{ current.code }}</span
                            >
                            <h2
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                {{ current.displayName }}
                            </h2>
                        </div>
                    </div>
                    <p class="text-sm text-muted-foreground">
                        {{ current.jobTitle }}
                        <template v-if="current.department">
                            · {{ current.department }}
                        </template>
                    </p>
                    <div class="flex flex-wrap items-center gap-2">
                        <StatusBadge
                            status="ai_agent"
                            label="AI agent"
                            tone="accent"
                        />
                        <StatusBadge
                            :status="current.isEnabled ? 'enabled' : 'disabled'"
                            :label="current.isEnabled ? 'Enabled' : 'Disabled'"
                            :tone="current.isEnabled ? 'success' : 'neutral'"
                        />
                    </div>
                    <dl class="flex flex-col text-[13px]">
                        <div
                            class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Office light</dt>
                            <dd class="text-right font-medium">
                                {{ lightLabels[current.light] }}
                            </dd>
                        </div>
                        <div
                            class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Kind</dt>
                            <dd class="text-right font-medium">
                                {{
                                    current.kind === 'build'
                                        ? 'Build agent (shown in the office only)'
                                        : 'Runtime agent'
                                }}
                            </dd>
                        </div>
                        <div
                            v-if="current.currentTask"
                            class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Now:</dt>
                            <dd class="text-right font-medium">
                                {{ current.currentTask }}
                            </dd>
                        </div>
                        <div
                            v-if="current.lastStep"
                            class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                        >
                            <dt class="text-muted-foreground">Last step:</dt>
                            <dd
                                class="min-w-0 text-right font-medium break-words"
                            >
                                {{ current.lastStep }}
                                <span
                                    class="block text-[12.5px] font-normal text-muted-foreground"
                                    >({{
                                        formatDateTime(current.lastStepAt)
                                    }})</span
                                >
                            </dd>
                        </div>
                    </dl>
                    <span class="pt-1 text-[13px] font-medium"
                        >Data sources:</span
                    >
                    <div
                        v-if="current.tools.length"
                        class="flex flex-wrap gap-1.5"
                    >
                        <span
                            v-for="tool in current.tools"
                            :key="tool"
                            class="rounded-[8px] bg-card-quiet px-2 py-0.5 font-mono text-[12.5px]"
                            >{{ tool }}</span
                        >
                    </div>
                    <span v-else class="text-[13px] text-muted-foreground"
                        >None</span
                    >
                </section>
            </aside>
        </div>

        <OperationalConfirmDialog
            :open="confirming !== null"
            :title="
                confirming?.isEnabled
                    ? `Disable ${confirming?.displayName}?`
                    : `Enable ${confirming?.displayName}?`
            "
            :description="
                confirming?.isEnabled
                    ? 'A disabled agent starts no new tasks. Its history is kept.'
                    : 'The agent may start tasks again under its fixed rules.'
            "
            :confirm-label="confirming?.isEnabled ? 'Disable' : 'Enable'"
            :processing="processing"
            :destructive="confirming?.isEnabled ?? false"
            :error="error"
            @update:open="closeDialog"
            @confirm="toggle"
        />
    </PageFrame>
</template>

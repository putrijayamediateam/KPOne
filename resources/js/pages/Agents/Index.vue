<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import AgentHub from '@/components/agents/AgentHub.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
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
const viewing = ref(false);
const selectedId = ref<number | null>(null);
const current = computed(
    () =>
        props.agents.find((agent) => agent.id === selectedId.value) ??
        props.agents[0] ??
        null,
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
const currentRuns = computed(() =>
    current.value
        ? props.activity.filter(
              (run) => run.agent === current.value?.displayName,
          )
        : [],
);

const lightLabels: Record<Light, string> = {
    green: 'Working',
    yellow: 'Waiting for approval',
    red: 'Last run failed',
    grey: 'Idle',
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

        <section
            class="min-w-0 rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
            aria-label="Agents"
        >
            <p
                v-if="agents.length === 0"
                class="py-8 text-center text-sm text-muted-foreground"
            >
                No agents found
            </p>
            <table v-else class="w-full text-left text-[13.5px]">
                <thead>
                    <tr
                        class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                    >
                        <th>Agent</th>
                        <th class="hidden md:table-cell">Role</th>
                        <th class="hidden sm:table-cell">Status</th>
                        <th class="hidden lg:table-cell">Data sources</th>
                        <th class="w-28">Active</th>
                        <th class="w-20">
                            <span class="sr-only">Action</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="agent in agents"
                        :key="agent.id"
                        class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                        :data-test="`agent-${agent.code}`"
                    >
                        <td class="font-semibold">
                            {{ agent.displayName
                            }}<span
                                class="block text-[12.5px] font-normal text-muted-foreground md:hidden"
                                >{{ role(agent.jobTitle) }}</span
                            >
                        </td>
                        <td class="hidden md:table-cell">
                            {{ role(agent.jobTitle) }}
                        </td>
                        <td class="hidden sm:table-cell">
                            <StatusBadge
                                :status="agent.light"
                                :label="lightLabels[agent.light]"
                                :tone="
                                    (
                                        {
                                            green: 'success',
                                            yellow: 'warning',
                                            red: 'danger',
                                            grey: 'neutral',
                                        } as const
                                    )[agent.light]
                                "
                            />
                        </td>
                        <td class="hidden tabular-nums lg:table-cell">
                            {{ agent.tools.length || '—' }}
                        </td>
                        <td>
                            <Switch
                                v-if="canManage"
                                :model-value="agent.isEnabled"
                                :label="`${agent.displayName} active`"
                                on-word="On"
                                off-word="Off"
                                @update:model-value="askToggle(agent)"
                            /><StatusBadge
                                v-else
                                :status="
                                    agent.isEnabled ? 'enabled' : 'disabled'
                                "
                                :label="agent.isEnabled ? 'On' : 'Off'"
                                :tone="agent.isEnabled ? 'success' : 'neutral'"
                            />
                        </td>
                        <td class="text-right">
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="rounded-full"
                                :aria-label="`View ${agent.displayName}`"
                                @click="
                                    selectedId = agent.id;
                                    viewing = true;
                                "
                                >View</Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>
        <HrFormDialog
            v-if="current"
            v-model:open="viewing"
            title="Agent details"
            :hero="{
                label: 'AI agent',
                value: current.displayName,
                detail: [role(current.jobTitle), current.department]
                    .filter(Boolean)
                    .join(' · '),
            }"
        >
            <div class="flex flex-col gap-4">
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
            </div>
            <template #foot
                ><Button
                    type="button"
                    variant="outline"
                    class="rounded-full"
                    @click="viewing = false"
                    >Close</Button
                ></template
            >
        </HrFormDialog>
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

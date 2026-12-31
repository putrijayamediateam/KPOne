<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AgentHub from '@/components/agents/AgentHub.vue';
import AgentOfficeDetail from '@/components/agents/office/AgentOfficeDetail.vue';
import type {
    Light,
    OfficeFeed,
} from '@/components/agents/office/office-layout';
import {
    LIGHT_COLOURS,
    LIGHT_LABELS,
} from '@/components/agents/office/office-layout';
import OfficeScene from '@/components/agents/office/OfficeScene.vue';
import { useAgentOffice } from '@/components/agents/office/useAgentOffice';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';

/**
 * The agent office. The live behaviour (poll, selection, detail, Pause motion) is `useAgentOffice` (AG-23); the page
 * keeps its sheet.
 */
const props = defineProps<{
    feed: OfficeFeed;
    canOpenInbox: boolean;
}>();

const {
    feed,
    paused,
    osReducedMotion,
    motionOff,
    toggleMotion,
    clock,
    selected,
    detail,
    detailError,
    selectedAgent,
    select,
    closePanel,
    openInbox,
    lightFor,
    statusFor,
    latestMessage,
    counts,
} = useAgentOffice(props);

const panelOpen = computed({
    get: () => selected.value !== null,
    set: (value: boolean) => {
        if (!value) {
            closePanel();
        }
    },
});

const initials = (name: string) =>
    name
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');
const legend: Light[] = ['green', 'yellow', 'red', 'grey'];
// Layout B (owner, 9 Dec 2026): the avatar's ring takes the agent's light colour and breathes while it works.
const ringStyle = (light: Light) => ({ '--ring': LIGHT_COLOURS[light] });
const counterClass =
    'inline-flex min-h-11 items-baseline gap-2 rounded-[14px] bg-card/85 px-4 py-2 shadow-[0_6px_18px_-10px_rgba(30,60,140,0.45)] backdrop-blur dark:shadow-none dark:ring-1 dark:ring-white/10';
</script>

<template>
    <Head title="AI Agent Office" />
    <main class="flex w-full flex-1 flex-col gap-6 px-4 py-6 lg:px-8">
        <AgentHub current="office" />

        <!-- Layout C (owner, 9 Dec 2026): an aurora band with the notice, the live counters and Pause motion. -->
        <section class="relative overflow-hidden" aria-label="Office status">
            <div class="relative flex flex-col gap-3">
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span :class="counterClass">
                        <span class="text-lg font-semibold tabular-nums">{{
                            counts.working
                        }}</span>
                        <span class="inline-flex items-center gap-2">
                            <span
                                class="size-2.5 rounded-full"
                                :style="{ background: LIGHT_COLOURS.green }"
                            />working
                        </span>
                    </span>
                    <component
                        :is="canOpenInbox ? Link : 'span'"
                        :href="canOpenInbox ? '/agents/inbox' : undefined"
                        :class="[
                            counterClass,
                            canOpenInbox &&
                                'transition hover:-translate-y-px focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:hover:translate-y-0',
                        ]"
                        data-test="office-pending"
                    >
                        <span class="text-lg font-semibold tabular-nums">{{
                            counts.waiting
                        }}</span>
                        <span class="inline-flex items-center gap-2">
                            <span
                                class="size-2.5 rounded-full"
                                :style="{ background: LIGHT_COLOURS.yellow }"
                            />waiting for a decision
                        </span>
                        <span
                            v-if="canOpenInbox"
                            class="text-link"
                            aria-hidden="true"
                            >›</span
                        >
                    </component>
                    <span :class="counterClass">
                        <span class="text-lg font-semibold tabular-nums">{{
                            counts.failed
                        }}</span>
                        <span class="inline-flex items-center gap-2">
                            <span
                                class="size-2.5 rounded-full"
                                :style="{ background: LIGHT_COLOURS.red }"
                            />{{ LIGHT_LABELS.red.toLowerCase() }}
                        </span>
                    </span>
                    <button
                        v-if="!osReducedMotion"
                        type="button"
                        class="inline-flex min-h-11 items-center rounded-full bg-muted px-4 text-[13px] font-medium text-foreground/80 outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring aria-pressed:bg-primary/10 aria-pressed:font-semibold aria-pressed:text-foreground lg:min-h-9"
                        :aria-pressed="motionOff"
                        data-test="office-motion"
                        @click="toggleMotion"
                    >
                        <span v-if="motionOff" aria-hidden="true" class="mr-1"
                            >✓</span
                        >Pause motion
                    </button>
                    <span
                        v-if="paused"
                        class="rounded-full bg-warning-wash px-3 py-1.5 text-[13px] text-warning"
                        data-test="office-paused"
                        role="status"
                    >
                        Live updates paused. Showing the last view.
                    </span>
                    <span
                        v-else
                        class="ml-auto inline-flex items-center gap-1.5 text-xs text-foreground/75"
                    >
                        <span
                            class="size-2 rounded-full bg-[#22c55e] shadow-[0_0_6px_#22c55e]"
                            aria-hidden="true"
                        />
                        Live · refreshes every 10 s
                    </span>
                </div>
            </div>
        </section>

        <div class="min-w-0">
            <div class="flex min-w-0 flex-col gap-4">
                <div
                    class="relative overflow-hidden rounded-[22px] bg-card p-1 shadow-card sm:p-3"
                >
                    <OfficeScene
                        :feed="feed"
                        :selected="selected"
                        :clock="clock"
                        :can-open-inbox="canOpenInbox"
                        :motion-off="motionOff"
                        @select="select"
                        @open-inbox="openInbox"
                    />
                    <ul
                        class="flex flex-wrap gap-x-4 gap-y-1 px-3 pt-2 pb-1 text-[12.5px] text-foreground/75 sm:absolute sm:bottom-4 sm:left-4 sm:rounded-xl sm:bg-card/85 sm:px-3 sm:py-1.5 sm:shadow-card sm:backdrop-blur"
                        data-test="office-legend"
                    >
                        <li
                            v-for="light in legend"
                            :key="light"
                            class="flex items-center gap-1.5"
                        >
                            <span
                                class="size-2.5 rounded-full"
                                :style="{ background: LIGHT_COLOURS[light] }"
                                aria-hidden="true"
                            />{{ LIGHT_LABELS[light] }}
                        </li>
                    </ul>
                </div>

                <section
                    aria-labelledby="office-agents-heading"
                    class="grid gap-3"
                >
                    <h2
                        id="office-agents-heading"
                        class="text-base font-semibold"
                    >
                        Agents
                    </h2>
                    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <li
                            v-for="agent in feed.agents"
                            :key="agent.code"
                            class="min-w-0"
                        >
                            <button
                                type="button"
                                class="flex min-h-11 w-full min-w-0 items-start gap-3 rounded-[18px] p-3 text-left shadow-card transition focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :class="[
                                    selected === agent.code
                                        ? 'row-chosen'
                                        : 'bg-card hover:bg-muted',
                                    { 'opacity-60': !agent.isEnabled },
                                ]"
                                :aria-pressed="selected === agent.code"
                                :data-test="`office-card-${agent.code}`"
                                @click="select(agent.code)"
                            >
                                <span
                                    class="agent-ring mt-0.5 flex size-9 flex-none items-center justify-center rounded-full bg-gradient-to-br from-[#006ae0] to-[#0891b2] text-[13px] font-bold text-white"
                                    :class="{
                                        'agent-ring-live':
                                            lightFor(agent) === 'green',
                                    }"
                                    :style="ringStyle(lightFor(agent))"
                                    aria-hidden="true"
                                    >{{ initials(agent.displayName) }}</span
                                >
                                <span
                                    class="flex min-w-0 flex-1 flex-col gap-1"
                                >
                                    <span
                                        class="flex min-w-0 flex-wrap items-center gap-2"
                                    >
                                        <span
                                            :class="
                                                selected === agent.code
                                                    ? 'font-semibold'
                                                    : 'font-medium'
                                            "
                                            >{{ agent.displayName }}</span
                                        >
                                        <StatusBadge
                                            status="ai_agent"
                                            label="AI agent"
                                            tone="accent"
                                        />
                                    </span>
                                    <span
                                        class="text-[12.5px] text-foreground/75"
                                    >
                                        {{ agent.jobTitle }} ·
                                        {{ statusFor(agent) }}
                                    </span>
                                    <span class="truncate text-sm">
                                        {{
                                            agent.currentTask ??
                                            agent.lastStep ??
                                            'Nothing to do right now.'
                                        }}
                                    </span>
                                    <span
                                        v-if="latestMessage.get(agent.code)"
                                        class="truncate text-[12.5px] text-foreground/75"
                                    >
                                        “{{
                                            latestMessage.get(agent.code)
                                                ?.summary
                                        }}”
                                    </span>
                                </span>
                            </button>
                        </li>
                    </ul>
                </section>
            </div>
        </div>

        <HrFormDialog
            v-if="selectedAgent"
            v-model:open="panelOpen"
            title="Agent details"
            :hero="{
                label: 'AI agent',
                value: selectedAgent.displayName,
                detail: [
                    selectedAgent.jobTitle.replace(/\s*\(AI agent\)$/, ''),
                    selectedAgent.department,
                ]
                    .filter(Boolean)
                    .join(' · '),
            }"
        >
            <AgentOfficeDetail
                :agent="selectedAgent"
                :light="lightFor(selectedAgent)"
                :status="statusFor(selectedAgent)"
                :detail="detail"
                :detail-error="detailError"
            />
            <template #foot
                ><Button
                    type="button"
                    variant="outline"
                    class="rounded-full"
                    @click="closePanel()"
                    >Close</Button
                ></template
            >
        </HrFormDialog>
    </main>
</template>

<style scoped>
/* The avatar ring in the agent's light colour; it breathes while the agent works and stays still for less motion. */
.agent-ring {
    box-shadow:
        0 0 0 3px color-mix(in srgb, var(--ring) 35%, transparent),
        0 0 14px color-mix(in srgb, var(--ring) 45%, transparent);
}
.agent-ring-live {
    animation: agent-ring-breathe 2.6s ease-in-out infinite;
}
@keyframes agent-ring-breathe {
    50% {
        box-shadow:
            0 0 0 5px color-mix(in srgb, var(--ring) 20%, transparent),
            0 0 22px color-mix(in srgb, var(--ring) 55%, transparent);
    }
}
@media (prefers-reduced-motion: reduce) {
    .agent-ring-live {
        animation: none;
    }
}
</style>

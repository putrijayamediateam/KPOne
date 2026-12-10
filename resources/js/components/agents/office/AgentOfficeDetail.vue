<script setup lang="ts">
import type {
    FeedAgent,
    Light,
} from '@/components/agents/office/office-layout';
import { LIGHT_COLOURS } from '@/components/agents/office/office-layout';
import type { AgentDetail } from '@/components/agents/office/useAgentOffice';
import { formatDateTime } from '@/lib/presentation';

/**
 * The selected agent's detail (status, what it is doing, its last steps, what waits for a decision). One body for two
 * places: the persistent column beside the office floor from 1280 px, and the bottom or side sheet below that. The inbox
 * button sits in the page (column foot or sheet footer), not here.
 */
defineProps<{
    agent: FeedAgent;
    light: Light;
    status: string;
    detail: AgentDetail | null;
    detailError: string;
}>();
</script>

<template>
    <div class="grid gap-3 text-sm">
        <dl
            class="grid gap-2 rounded-[18px] bg-card px-4 py-3 shadow-[0_6px_18px_-10px_rgba(30,60,140,0.45)] dark:shadow-none dark:ring-1 dark:ring-white/10"
        >
            <div class="grid gap-0.5">
                <dt class="text-xs text-foreground/75">Status</dt>
                <dd class="flex items-center gap-2 font-medium">
                    <span
                        class="size-2.5 rounded-full"
                        :style="{ background: LIGHT_COLOURS[light] }"
                        aria-hidden="true"
                    />
                    {{ status }}
                </dd>
            </div>
            <div class="grid gap-0.5">
                <dt class="text-xs text-foreground/75">Doing now</dt>
                <dd class="break-words">
                    {{ agent.currentTask ?? 'Nothing right now' }}
                </dd>
            </div>
        </dl>

        <p
            v-if="detailError"
            class="rounded-[14px] bg-muted/60 px-3 py-2 text-foreground/75"
            role="alert"
        >
            {{ detailError }} Try again in a few seconds.
        </p>

        <section class="grid gap-2 rounded-[18px] bg-muted/50 px-4 py-3">
            <h3 class="font-semibold">Last steps</h3>
            <p
                v-if="detail && detail.steps.length === 0"
                class="text-foreground/75"
            >
                No steps recorded yet.
            </p>
            <!-- A glowing timeline: a blue to cyan line with a dot per step. -->
            <ol
                v-else-if="detail"
                class="relative grid gap-2.5 pl-5 before:absolute before:top-1.5 before:bottom-1.5 before:left-[5px] before:w-0.5 before:rounded-full before:bg-gradient-to-b before:from-[#3b82f6] before:via-[#22d3ee] before:to-transparent"
                data-test="office-steps"
            >
                <li
                    v-for="(step, index) in detail.steps"
                    :key="index"
                    class="relative flex items-start gap-3"
                >
                    <span
                        class="absolute top-1.5 -left-5 size-3 rounded-full border-2 border-background bg-[#3b82f6] shadow-[0_0_8px_#3b82f6]"
                        aria-hidden="true"
                    />
                    <span
                        class="w-16 flex-none pt-0.5 text-[12.5px] text-foreground/75 tabular-nums"
                        >{{ formatDateTime(step.at) }}</span
                    >
                    <p class="min-w-0 break-words">{{ step.summary }}</p>
                </li>
            </ol>
            <p v-else-if="!detailError" class="text-foreground/75">Loading…</p>
        </section>

        <section
            v-if="detail"
            class="grid gap-2 rounded-[18px] bg-muted/50 px-4 py-3"
        >
            <h3 class="font-semibold">
                Waiting for a decision ({{ detail.pendingTotal }})
            </h3>
            <p v-if="detail.pendingTotal === 0" class="text-foreground/75">
                Nothing waiting.
            </p>
            <p
                v-else-if="detail.pendingBranch === null"
                class="text-foreground/75"
            >
                The details are in the approval inbox, for the people who decide
                them.
            </p>
            <p
                v-else-if="detail.pending.length === 0"
                class="text-foreground/75"
            >
                None at {{ detail.pendingBranch }}; they are at other branches.
            </p>
            <ul v-else class="grid gap-2" data-test="office-pending-list">
                <li
                    v-for="proposal in detail.pending"
                    :key="proposal.id"
                    class="rounded-[12px] bg-card px-3 py-2"
                >
                    <p class="font-medium">{{ proposal.typeLabel }}</p>
                    <p class="text-[12.5px] text-foreground/75">
                        {{ detail.pendingBranch }} ·
                        {{ formatDateTime(proposal.createdAt) }}
                    </p>
                </li>
            </ul>
        </section>
    </div>
</template>

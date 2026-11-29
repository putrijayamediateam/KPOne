<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type {
    FeedAgent,
    Light,
} from '@/components/agents/office/office-layout';
import { LIGHT_COLOURS } from '@/components/agents/office/office-layout';
import type { AgentDetail } from '@/components/agents/office/useAgentOffice';
import { formatDateTime } from '@/lib/presentation';

/**
 * The selected agent's detail (status, what it is doing, its last steps, what waits for a decision). One body for two
 * places: the persistent column beside the office floor from 1280 px, and the bottom or side sheet below that.
 */
defineProps<{
    agent: FeedAgent;
    light: Light;
    status: string;
    detail: AgentDetail | null;
    detailError: string;
    canOpenInbox: boolean;
}>();
</script>

<template>
    <div class="grid gap-5 text-sm">
        <dl class="grid gap-2">
            <div class="flex flex-wrap gap-2">
                <dt class="text-muted-foreground">Status:</dt>
                <dd class="flex items-center gap-2">
                    <span
                        class="size-2.5 rounded-full"
                        :style="{ background: LIGHT_COLOURS[light] }"
                        aria-hidden="true"
                    />
                    {{ status }}
                </dd>
            </div>
            <div class="flex flex-wrap gap-2">
                <dt class="text-muted-foreground">Doing now:</dt>
                <dd>
                    {{ agent.currentTask ?? 'Nothing right now' }}
                </dd>
            </div>
        </dl>

        <p v-if="detailError" class="text-muted-foreground" role="alert">
            {{ detailError }} Try again in a few seconds.
        </p>

        <section class="grid gap-2">
            <h3 class="font-semibold">Last steps</h3>
            <p
                v-if="detail && detail.steps.length === 0"
                class="text-muted-foreground"
            >
                No steps recorded yet.
            </p>
            <ol v-else-if="detail" class="grid gap-2" data-test="office-steps">
                <li
                    v-for="(step, index) in detail.steps"
                    :key="index"
                    class="flex items-start gap-3 border-b pb-2 last:border-b-0"
                >
                    <span
                        class="w-16 flex-none pt-0.5 text-[12.5px] text-muted-foreground tabular-nums"
                        >{{ formatDateTime(step.at) }}</span
                    >
                    <p class="min-w-0 break-words">{{ step.summary }}</p>
                </li>
            </ol>
            <p v-else-if="!detailError" class="text-muted-foreground">
                Loading…
            </p>
        </section>

        <section v-if="detail" class="grid gap-2">
            <h3 class="font-semibold">
                Waiting for a decision ({{ detail.pendingTotal }})
            </h3>
            <p v-if="detail.pendingTotal === 0" class="text-muted-foreground">
                Nothing waiting.
            </p>
            <p
                v-else-if="detail.pendingBranch === null"
                class="text-muted-foreground"
            >
                The details are in the approval inbox, for the people who decide
                them.
            </p>
            <p
                v-else-if="detail.pending.length === 0"
                class="text-muted-foreground"
            >
                None at {{ detail.pendingBranch }}; they are at other branches.
            </p>
            <ul v-else class="grid gap-2" data-test="office-pending-list">
                <li
                    v-for="proposal in detail.pending"
                    :key="proposal.id"
                    class="rounded-lg border p-2"
                >
                    <p class="font-medium">{{ proposal.typeLabel }}</p>
                    <p class="text-[12.5px] text-muted-foreground">
                        {{ detail.pendingBranch }} ·
                        {{ formatDateTime(proposal.createdAt) }}
                    </p>
                </li>
            </ul>
            <Link
                v-if="canOpenInbox && detail.pendingTotal > 0"
                href="/agents/inbox"
                class="inline-flex min-h-11 items-center font-medium text-link underline"
            >
                Open the approval inbox
            </Link>
        </section>
    </div>
</template>

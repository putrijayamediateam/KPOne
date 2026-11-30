<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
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
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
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

// From 1280 px the selected agent's detail is a column beside the floor (like the demo); below that it opens in the sheet.
const isDesktop = ref(true);
const panelOpen = computed({
    get: () => !isDesktop.value && selected.value !== null,
    set: (value: boolean) => {
        if (!value) {
            closePanel();
        }
    },
});
let desktopQuery: MediaQueryList | undefined;
const desktopChanged = () => {
    isDesktop.value = desktopQuery?.matches ?? true;

    if (isDesktop.value && selected.value === null && feed.value.agents[0]) {
        select(feed.value.agents[0].code);
    } else if (!isDesktop.value && selected.value !== null) {
        closePanel();
    }
};
onMounted(() => {
    desktopQuery = window.matchMedia('(min-width: 1280px)');
    desktopChanged();
    desktopQuery.addEventListener('change', desktopChanged);
});
onBeforeUnmount(() => {
    desktopQuery?.removeEventListener('change', desktopChanged);
});

const initials = (name: string) =>
    name
        .split(/\s+/)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');
const legend: Light[] = ['green', 'yellow', 'red', 'grey'];
</script>

<template>
    <Head title="AI Agent Office" />
    <main
        class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-6 px-4 py-6 lg:px-8"
    >
        <div class="flex flex-col gap-1">
            <Link
                href="/agents"
                class="inline-flex min-h-11 w-fit items-center text-[13px] font-medium text-link lg:min-h-7"
                data-test="office-back"
            >
                ‹ AI agents
            </Link>
            <PageHeader
                title="AI Agent Office"
                description="Where the AI agents work. Click an agent to see what it is doing."
            >
                <template #title-extra>
                    <span
                        class="inline-flex items-center rounded-full border bg-card px-2.5 py-1 text-[12.5px] font-semibold text-muted-foreground"
                        data-test="office-readonly"
                    >
                        Read only · refreshes every 10 s
                    </span>
                </template>
            </PageHeader>
        </div>
        <p class="text-sm text-muted-foreground" data-test="office-notice">
            Everyone in this office is an AI agent, not a member of staff.
            Agents only suggest; people decide in the approval inbox.
        </p>

        <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_360px]">
            <div class="flex min-w-0 flex-col gap-4">
                <div class="flex flex-wrap items-center gap-2.5 text-sm">
                    <span
                        class="inline-flex min-h-11 flex-1 basis-36 items-baseline gap-2 rounded-[14px] border bg-card px-4 py-2.5 shadow-card"
                    >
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
                        class="inline-flex min-h-11 flex-1 basis-36 items-baseline gap-2 rounded-[14px] border bg-card px-4 py-2.5 shadow-card"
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
                    </component>
                    <span
                        class="inline-flex min-h-11 flex-1 basis-36 items-baseline gap-2 rounded-[14px] border bg-card px-4 py-2.5 shadow-card"
                    >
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
                        class="inline-flex min-h-11 items-center rounded-full border px-3 py-1 outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring aria-pressed:border-brand aria-pressed:bg-brand/10 aria-pressed:font-semibold lg:min-h-9"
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
                        class="rounded-full border border-warning px-3 py-1 text-warning"
                        data-test="office-paused"
                        role="status"
                    >
                        Live updates paused. Showing the last view.
                    </span>
                </div>

                <div
                    class="overflow-hidden rounded-[14px] border bg-card p-1 shadow-card sm:p-3"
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
                        class="flex flex-wrap gap-x-4 gap-y-1 px-3 pt-2 pb-1 text-[12.5px] text-muted-foreground"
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
                                class="flex min-h-11 w-full min-w-0 flex-col gap-1 rounded-[14px] border bg-card p-3 text-left hover:border-brand"
                                :class="{
                                    'opacity-60': !agent.isEnabled,
                                    'ring-2 ring-ring': selected === agent.code,
                                }"
                                :aria-pressed="selected === agent.code"
                                :data-test="`office-card-${agent.code}`"
                                @click="select(agent.code)"
                            >
                                <span
                                    class="flex min-w-0 flex-wrap items-center gap-2"
                                >
                                    <span
                                        class="size-2.5 shrink-0 rounded-full"
                                        :style="{
                                            background:
                                                LIGHT_COLOURS[lightFor(agent)],
                                        }"
                                        aria-hidden="true"
                                    />
                                    <span class="font-medium">{{
                                        agent.displayName
                                    }}</span>
                                    <StatusBadge
                                        status="ai_agent"
                                        label="AI agent"
                                        tone="accent"
                                    />
                                </span>
                                <span
                                    class="text-[12.5px] text-muted-foreground"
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
                                    class="truncate text-[12.5px] text-muted-foreground"
                                >
                                    “{{
                                        latestMessage.get(agent.code)?.summary
                                    }}”
                                </span>
                            </button>
                        </li>
                    </ul>
                </section>
            </div>

            <aside
                v-if="isDesktop"
                class="flex min-w-0 flex-col gap-4"
                data-test="office-aside"
            >
                <section
                    v-if="selectedAgent"
                    class="flex flex-col gap-4 rounded-[14px] border bg-card p-5 shadow-card"
                    data-test="office-detail"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-12 flex-none items-center justify-center rounded-full bg-primary text-[17px] font-bold text-primary-foreground"
                            aria-hidden="true"
                            >{{ initials(selectedAgent.displayName) }}</span
                        >
                        <div class="min-w-0">
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ selectedAgent.jobTitle }}
                                <template v-if="selectedAgent.department">
                                    · {{ selectedAgent.department }}
                                </template>
                            </p>
                            <h2
                                class="flex flex-wrap items-center gap-2 text-[19px] font-semibold"
                            >
                                {{ selectedAgent.displayName }}
                                <StatusBadge
                                    status="ai_agent"
                                    label="AI agent"
                                    tone="accent"
                                />
                            </h2>
                        </div>
                    </div>
                    <AgentOfficeDetail
                        :agent="selectedAgent"
                        :light="lightFor(selectedAgent)"
                        :status="statusFor(selectedAgent)"
                        :detail="detail"
                        :detail-error="detailError"
                        :can-open-inbox="canOpenInbox"
                    />
                </section>
                <section
                    class="flex flex-col gap-3 rounded-[14px] border bg-card p-5 shadow-card"
                >
                    <h2 class="text-[15px] font-semibold">
                        Waiting for a decision ({{ counts.waiting }})
                    </h2>
                    <Button v-if="canOpenInbox" as-child>
                        <Link href="/agents/inbox"
                            >Open the approval inbox</Link
                        >
                    </Button>
                </section>
            </aside>
        </div>

        <Sheet v-model:open="panelOpen">
            <SheetContent
                :side="isDesktop ? 'right' : 'bottom'"
                class="max-h-[85vh] overflow-y-auto"
                data-test="office-panel"
            >
                <SheetHeader v-if="selectedAgent">
                    <SheetTitle class="flex flex-wrap items-center gap-2">
                        {{ selectedAgent.displayName }}
                        <StatusBadge
                            status="ai_agent"
                            label="AI agent"
                            tone="accent"
                        />
                    </SheetTitle>
                    <SheetDescription>
                        {{ selectedAgent.jobTitle }}
                        <template v-if="selectedAgent.department">
                            · {{ selectedAgent.department }}
                        </template>
                    </SheetDescription>
                </SheetHeader>

                <div v-if="selectedAgent" class="px-4 pb-6">
                    <AgentOfficeDetail
                        :agent="selectedAgent"
                        :light="lightFor(selectedAgent)"
                        :status="statusFor(selectedAgent)"
                        :detail="detail"
                        :detail-error="detailError"
                        :can-open-inbox="canOpenInbox"
                    />
                </div>
            </SheetContent>
        </Sheet>
    </main>
</template>

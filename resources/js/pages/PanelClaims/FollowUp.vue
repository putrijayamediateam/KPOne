<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { openRow } from '@/composables/useRowLink';
import { myr } from '@/types/billing';

type FollowUpClaim = {
    publicId: string;
    claimNo: string;
    supplementaryTo?: string | null;
    patientName: string;
    invoiceNumber: string;
    panelName: string;
    status: string;
    amountLabel: string;
    amountSen: number;
    lastAction: string;
    lastActionDate: string;
    lastActionBy: string;
    daysSinceAction: number;
    followUpDays: number;
    showUrl: string;
};

const props = defineProps<{
    branch: { id: number; name: string };
    filters: { panel: string };
    panels: { code: string; name: string; followUpDays: number }[];
    claims: {
        data: FollowUpClaim[];
        total: number;
        currentPage: number;
        lastPage: number;
    };
}>();

// Owner picked C (page review, 8 Dec 2026). The list comes longest wait first, so the first row of page 1 is the
// longest wait of all; other pages do not show that tile.
const longestWait = computed(() =>
    props.claims.currentPage === 1 ? props.claims.data[0] : undefined,
);
const followUpRange = computed(() => {
    const panels = props.filters.panel
        ? props.panels.filter((panel) => panel.code === props.filters.panel)
        : props.panels;
    const days = panels.map((panel) => panel.followUpDays);

    if (days.length === 0) {
        return '';
    }

    const low = Math.min(...days);
    const high = Math.max(...days);

    return low === high ? `${low}` : `${low} to ${high}`;
});
const dayWord = (count: number) => (count === 1 ? 'day' : 'days');
// The bar is the whole wait: the Panel's follow-up days in grey, the time past them in red.
const limitShare = (claim: FollowUpClaim) =>
    Math.min(
        100,
        Math.round(
            (claim.followUpDays / Math.max(claim.daysSinceAction, 1)) * 100,
        ),
    );
// The pill moves on the click, before the list comes back; the page keeps its state so the pill slides.
const chosenPanel = ref(props.filters.panel);
watch(
    () => props.filters.panel,
    (value) => (chosenPanel.value = value),
);
const go = (panel: string, page = 1) => {
    chosenPanel.value = panel;
    router.get(
        '/panel-claims/follow-up',
        {
            ...(panel ? { panel } : {}),
            ...(page > 1 ? { page } : {}),
        },
        { preserveState: true, preserveScroll: true, replace: true },
    );
};
</script>

<template>
    <Head title="Follow-up list" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Same header as the other Panel claims hub pages, so the tab bar stays in one place. -->
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel claims
            </h1>
            <p class="mt-0.5 text-[13px] text-muted-foreground">
                {{ branch.name }}
            </p>
        </header>
        <PanelHubTabs hub="claims" current="follow-up" />

        <section
            aria-label="Follow-up figures"
            class="flex flex-col gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 lg:flex-row lg:items-center dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
            data-testid="follow-up-hero"
        >
            <dl class="contents">
                <div class="min-w-52">
                    <dt class="text-[13px] font-medium text-primary">
                        Claims to follow up
                    </dt>
                    <dd
                        class="text-[26px] font-semibold tracking-[-0.02em] tabular-nums"
                    >
                        {{ claims.total }}
                    </dd>
                </div>
                <div
                    class="grid flex-1 grid-cols-2 gap-2 lg:max-w-md"
                    data-testid="follow-up-strip"
                >
                    <div
                        v-if="longestWait"
                        class="flex flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2.5"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            Longest wait
                        </dt>
                        <dd
                            class="text-[17px] font-semibold text-destructive tabular-nums"
                        >
                            {{ longestWait.daysSinceAction }}
                            {{ dayWord(longestWait.daysSinceAction) }}
                        </dd>
                    </div>
                    <div
                        v-if="followUpRange"
                        class="flex flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2.5"
                    >
                        <dt class="text-[12.5px] text-muted-foreground">
                            Follow up after
                        </dt>
                        <dd class="text-[17px] font-semibold tabular-nums">
                            {{ followUpRange }} days
                        </dd>
                    </div>
                </div>
            </dl>
            <p
                class="text-[12.5px] text-muted-foreground lg:ml-auto lg:max-w-64"
            >
                Follow them up on each Panel's portal, then note it on the
                claim.
            </p>
        </section>

        <div class="flex flex-wrap items-center gap-3">
            <div
                role="group"
                aria-label="Panel"
                class="flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
            >
                <SlidingPill />
                <button
                    v-for="option in [
                        { value: '', label: 'All Panels' },
                        ...panels.map((panel) => ({
                            value: panel.code,
                            label: `${panel.name} · ${panel.followUpDays} ${dayWord(panel.followUpDays)}`,
                        })),
                    ]"
                    :key="option.value"
                    type="button"
                    :aria-pressed="chosenPanel === option.value"
                    class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                    :class="
                        chosenPanel === option.value
                            ? 'bg-card text-foreground shadow-card'
                            : 'text-muted-foreground hover:text-foreground'
                    "
                    @click="go(option.value)"
                >
                    {{ option.label }}
                </button>
            </div>
            <details
                class="group text-[12.5px] text-muted-foreground lg:ml-auto"
            >
                <summary
                    class="flex min-h-11 cursor-pointer list-none items-center gap-1 lg:min-h-9"
                >
                    <ChevronDown
                        aria-hidden="true"
                        class="size-4 -rotate-90 transition-transform group-open:rotate-0"
                    />
                    What counts as an action
                </summary>
                <ul class="max-w-md list-disc space-y-0.5 pb-2 pl-5">
                    <li>
                        An action is a submission, query, decision, amount
                        change, note, payment or photo.
                    </li>
                    <li>Paid and rejected claims are not listed.</li>
                    <li>Claims not yet submitted are on the Overdue tab.</li>
                    <li>Change a Panel's follow-up days in Panel Setup.</li>
                </ul>
            </details>
        </div>

        <p
            v-if="claims.data.length === 0"
            class="rounded-2xl bg-card p-10 text-center text-sm text-muted-foreground shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="follow-up-empty"
        >
            No claim needs a follow-up right now.
        </p>
        <section
            v-else
            class="rounded-2xl bg-card px-4 py-1.5 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <h2 class="sr-only">Claims to follow up, longest wait first</h2>
            <ul
                class="divide-y divide-border/60"
                aria-label="Claims to follow up"
            >
                <li
                    v-for="claim in claims.data"
                    :key="claim.publicId"
                    class="grid cursor-pointer gap-3 py-3 text-sm hover:bg-muted/40 md:grid-cols-[minmax(0,2fr)_minmax(0,1.6fr)_12rem_auto] md:items-center"
                    data-testid="follow-up-row"
                    @click="openRow($event, claim.showUrl)"
                >
                    <div class="min-w-0">
                        <p class="font-medium wrap-anywhere">
                            {{ claim.patientName }}
                        </p>
                        <p
                            class="text-[12.5px] wrap-anywhere text-muted-foreground"
                        >
                            Claim {{ claim.claimNo
                            }}<template v-if="claim.supplementaryTo">
                                · Supplementary to
                                {{ claim.supplementaryTo }}</template
                            >
                            · {{ claim.invoiceNumber }} ·
                            {{ claim.panelName }} · {{ claim.amountLabel }}
                            {{ myr(claim.amountSen) }}
                        </p>
                    </div>
                    <div
                        class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-1"
                    >
                        <StatusBadge :status="claim.status" />
                        <span
                            class="text-[12.5px] wrap-anywhere text-muted-foreground"
                            >{{ claim.lastAction }} · {{ claim.lastActionDate
                            }}<template v-if="claim.lastActionBy">
                                · {{ claim.lastActionBy }}</template
                            ></span
                        >
                    </div>
                    <div>
                        <p
                            class="flex items-baseline justify-between gap-2 tabular-nums"
                        >
                            <span class="font-medium text-destructive"
                                >{{ claim.daysSinceAction }}
                                {{ dayWord(claim.daysSinceAction) }}, no
                                action</span
                            >
                            <span class="text-[12px] text-muted-foreground"
                                >limit {{ claim.followUpDays }}</span
                            >
                        </p>
                        <div
                            aria-hidden="true"
                            class="mt-1.5 flex h-1.5 overflow-hidden rounded-full bg-destructive"
                        >
                            <span
                                class="h-full bg-muted"
                                :style="{ width: `${limitShare(claim)}%` }"
                            />
                        </div>
                        <span class="sr-only"
                            >Follow up after {{ claim.followUpDays }}
                            {{ dayWord(claim.followUpDays) }}</span
                        >
                    </div>
                    <Button
                        as-child
                        variant="outline"
                        class="min-h-11 rounded-full px-4 lg:min-h-9"
                    >
                        <Link
                            :href="claim.showUrl"
                            :aria-label="`Open claim ${claim.claimNo}`"
                            >Open claim</Link
                        >
                    </Button>
                </li>
            </ul>
        </section>
        <CompactPagination
            v-if="claims.total > 0"
            :current-page="claims.currentPage"
            :last-page="claims.lastPage"
            :total="claims.total"
            @change="(value) => go(props.filters.panel, value)"
        />
    </main>
</template>

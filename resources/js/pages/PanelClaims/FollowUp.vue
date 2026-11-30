<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import { OperationalSelect } from '@/components/ui/select';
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

const panelOptions = computed(() => [
    { value: '', label: 'All Panels' },
    ...props.panels.map((panel) => ({
        value: panel.code,
        label: `${panel.name} (after ${panel.followUpDays} ${panel.followUpDays === 1 ? 'day' : 'days'})`,
    })),
]);
const go = (panel: string, page = 1) =>
    router.get(
        '/panel-claims/follow-up',
        {
            ...(panel ? { panel } : {}),
            ...(page > 1 ? { page } : {}),
        },
        { preserveScroll: true, replace: true },
    );
</script>

<template>
    <Head title="Follow-up list" />
    <main
        class="mx-auto flex w-full max-w-7xl flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader
            title="Follow-up list"
            :description="`${branch.name} · Open Panel claims with no new action for longer than their Panel's follow-up days. Follow them up on the Panel's portal.`"
        />
        <div class="flex flex-wrap items-end gap-3">
            <Button as-child variant="outline" size="sm">
                <Link href="/panel-claims">Back to Panel Claims</Link>
            </Button>
            <div class="grid min-w-0 gap-1 text-xs">
                <span id="followup-panel-label">Panel</span>
                <OperationalSelect
                    :model-value="filters.panel"
                    :options="panelOptions"
                    label="Panel"
                    labelledby="followup-panel-label"
                    trigger-class="min-w-56"
                    @update:model-value="(value) => go(String(value))"
                />
            </div>
        </div>
        <div class="flex flex-wrap gap-2.5">
            <div
                class="flex min-h-11 flex-[0_1_220px] items-baseline gap-2 rounded-[18px] bg-[linear-gradient(120deg,#e0457f,#c2185b_45%,#7a2bd1)] px-4 py-2.5 text-white"
            >
                <span class="text-lg font-semibold tracking-[-0.02em]">{{
                    claims.total
                }}</span>
                <span class="text-[12.5px] opacity-85"
                    >{{ claims.total === 1 ? 'claim' : 'claims' }} to follow
                    up</span
                >
            </div>
        </div>
        <p class="text-sm text-muted-foreground">
            An action is a submission, query, decision, amount change, note,
            payment or photo. Paid and rejected claims are not listed. Change a
            Panel's follow-up days in Checkout settings.
        </p>
        <p class="text-sm text-muted-foreground">
            Claims not yet submitted are on the Overdue tab.
        </p>

        <p
            v-if="claims.data.length === 0"
            class="rounded-[26px] border border-dashed p-10 text-center text-sm text-muted-foreground"
            data-testid="follow-up-empty"
        >
            No claim needs a follow-up right now.
        </p>
        <section
            v-else
            class="rounded-[26px] bg-card p-3 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
        >
            <div class="mx-2 mb-2 flex flex-wrap items-baseline gap-2.5 pt-1">
                <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                    {{ filters.panel === '' ? 'All Panels' : filters.panel }} ·
                    {{ claims.total }} to follow up
                </h2>
                <span class="text-[12.5px] text-muted-foreground"
                    >longest without action first · read only</span
                >
            </div>
            <ul class="flex flex-col" aria-label="Claims to follow up">
                <li
                    v-for="claim in claims.data"
                    :key="claim.publicId"
                    class="grid gap-2 rounded-[14px] px-3 py-2.5 text-sm hover:bg-muted/50 md:min-h-14 md:grid-cols-[minmax(0,2fr)_minmax(0,2fr)_auto_auto] md:items-center"
                >
                    <div class="min-w-0">
                        <Link
                            :href="claim.showUrl"
                            class="font-medium underline-offset-2 hover:underline"
                        >
                            Claim {{ claim.claimNo
                            }}<template v-if="claim.supplementaryTo">
                                · Supplementary to
                                {{ claim.supplementaryTo }}</template
                            >
                        </Link>
                        <span class="font-mono text-xs text-muted-foreground">
                            · {{ claim.invoiceNumber }}</span
                        >
                        <p class="wrap-anywhere">
                            {{ claim.patientName }} · {{ claim.panelName }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ claim.status }} · {{ claim.amountLabel }}
                            {{ myr(claim.amountSen) }}
                        </p>
                    </div>
                    <div class="min-w-0">
                        <p class="font-medium">{{ claim.lastAction }}</p>
                        <p class="text-xs wrap-anywhere text-muted-foreground">
                            {{ claim.lastActionDate }}
                            <template v-if="claim.lastActionBy">
                                · by {{ claim.lastActionBy }}</template
                            >
                        </p>
                    </div>
                    <p
                        class="font-medium text-destructive tabular-nums md:text-right"
                    >
                        {{ claim.daysSinceAction }}
                        {{ claim.daysSinceAction === 1 ? 'day' : 'days' }}, no
                        action
                        <span
                            class="block text-xs font-normal text-muted-foreground"
                        >
                            Follow up after {{ claim.followUpDays }}
                            {{ claim.followUpDays === 1 ? 'day' : 'days' }}
                        </span>
                    </p>
                    <Button
                        as-child
                        variant="secondary"
                        class="min-h-11 rounded-full px-4"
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

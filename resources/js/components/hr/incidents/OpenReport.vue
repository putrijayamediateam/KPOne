<script setup lang="ts">
// The open report beside the list on /hr/incidents (Clean Look). Read only: it shows exactly what the report page shows
// for the same person (the server sends the SAME read), and every action (acknowledge, note, action, link, close) stays
// on the report page, one press away.
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
import type { OpenReport } from '@/composables/hr/useIncidentsPage';

defineProps<{
    report: OpenReport;
    tone: 'neutral' | 'success' | 'warning' | 'accent' | 'danger';
}>();
</script>

<template>
    <article
        class="flex min-w-0 flex-col gap-3 rounded-xl border bg-card p-4"
        :aria-labelledby="`open-${report.id}`"
        data-test="incident-open"
    >
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <h2
                    :id="`open-${report.id}`"
                    class="flex flex-wrap items-center gap-2 text-base font-semibold"
                >
                    <span>{{ report.categoryLabel }}</span>
                    <StatusBadge
                        :status="report.status"
                        :label="report.statusLabel"
                        :tone="tone"
                    />
                    <StatusBadge
                        v-if="report.needsClinicalReview"
                        status="clinical"
                        label="Needs clinical review"
                        tone="danger"
                    />
                    <StatusBadge
                        v-if="report.directorOnly"
                        status="director-only"
                        label="Director only"
                        tone="neutral"
                    />
                </h2>
                <p class="text-sm text-muted-foreground">
                    {{ report.branch }} · happened {{ report.occurredAt }} ·
                    reported {{ report.reportedOn
                    }}<template v-if="report.manager && report.reporter">
                        by {{ report.reporter }}</template
                    >.
                </p>
            </div>
            <Button as-child variant="outline" class="max-lg:min-h-11">
                <Link :href="`/hr/incidents/${report.id}`"
                    >Open the full report</Link
                >
            </Button>
        </div>

        <p
            v-if="report.ownRefusal"
            class="rounded-lg border bg-muted/40 p-3 text-sm"
        >
            {{ report.ownRefusal }}
        </p>

        <section class="flex flex-col gap-1">
            <h3 class="text-sm font-semibold">What happened</h3>
            <p class="text-sm break-words whitespace-pre-wrap">
                {{ report.description ?? 'This text cannot be read.' }}
            </p>
            <ul
                v-if="report.photos.length"
                class="flex flex-wrap gap-3 text-sm"
            >
                <li v-for="(p, i) in report.photos" :key="p.id">
                    <a
                        :href="`/hr/incidents/${report.id}/photos/${p.id}`"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex min-h-11 items-center underline underline-offset-4 lg:min-h-0"
                        >Photo {{ i + 1 }}</a
                    >
                </li>
            </ul>
        </section>

        <section v-if="!report.manager" class="flex flex-col gap-1">
            <h3 class="text-sm font-semibold">Status</h3>
            <p class="text-sm">
                <template v-if="report.status === 'reported'"
                    >HR has your report and will look at it.</template
                >
                <template v-else-if="report.status === 'acknowledged'"
                    >HR acknowledged your report on
                    {{ report.acknowledgedOn }}.</template
                >
                <template v-else
                    >HR closed your report on {{ report.closedOn }}.</template
                >
            </p>
        </section>

        <template v-else>
            <section v-if="report.outcome" class="flex flex-col gap-1">
                <h3 class="text-sm font-semibold">Outcome</h3>
                <p class="text-sm break-words whitespace-pre-wrap">
                    {{ report.outcome }}
                </p>
            </section>
            <section class="flex flex-col gap-1">
                <h3 class="text-sm font-semibold">Actions</h3>
                <ul v-if="report.actions?.length" class="divide-y text-sm">
                    <li
                        v-for="a in report.actions"
                        :key="a.id"
                        class="flex flex-wrap items-center justify-between gap-2 py-2"
                    >
                        <div class="min-w-0">
                            <p class="break-words">{{ a.description }}</p>
                            <p class="text-xs text-muted-foreground">
                                {{ a.owner }} · due {{ a.dueOn
                                }}<template v-if="a.done">
                                    · done {{ a.doneOn }} by
                                    {{ a.doneBy }}</template
                                >
                            </p>
                        </div>
                        <StatusBadge
                            v-if="a.done"
                            status="done"
                            label="Done"
                            tone="success"
                        />
                        <StatusBadge
                            v-else-if="a.overdue"
                            status="overdue"
                            label="Overdue"
                            tone="warning"
                        />
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    No actions yet.
                </p>
            </section>
            <section class="flex flex-col gap-1">
                <h3 class="text-sm font-semibold">Notes</h3>
                <ul v-if="report.notes?.length" class="divide-y text-sm">
                    <li v-for="(n, i) in report.notes" :key="i" class="py-2">
                        <p class="break-words whitespace-pre-wrap">
                            {{ n.body }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ n.by }} · {{ n.on }}
                        </p>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    No notes yet.
                </p>
            </section>
        </template>
    </article>
</template>

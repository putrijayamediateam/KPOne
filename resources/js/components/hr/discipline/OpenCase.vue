<script setup lang="ts">
// The open case beside the list on /hr/discipline (Clean Look). Read only: it shows what the case page shows for the same
// person (the server sends the SAME read, recorded before the allegation or any note is read). Every action (notes, the
// reply, show-cause letters, files, the one outcome) stays on the case page, one press away.
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
import type { OpenCase } from '@/composables/hr/useDisciplinePage';

defineProps<{ report: OpenCase }>();
</script>

<template>
    <article
        class="flex min-w-0 flex-col gap-3 rounded-xl border bg-card p-4"
        :aria-labelledby="`open-${report.id}`"
        data-test="case-open"
    >
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div class="min-w-0">
                <h2
                    :id="`open-${report.id}`"
                    class="flex flex-wrap items-center gap-2 text-base font-semibold"
                >
                    <span class="break-words">{{ report.person }}</span>
                    <StatusBadge
                        :status="report.status"
                        :label="report.status === 'open' ? 'Open' : 'Closed'"
                        :tone="report.status === 'open' ? 'warning' : 'neutral'"
                    />
                </h2>
                <p class="text-sm text-muted-foreground">
                    Happened {{ report.incidentOn }} · opened
                    {{ report.openedOn }} by {{ report.openedBy }}
                </p>
            </div>
            <Button as-child variant="outline" class="max-lg:min-h-11">
                <Link :href="`/hr/discipline/${report.id}`"
                    >Open the full case</Link
                >
            </Button>
        </div>

        <section class="flex flex-col gap-1">
            <h3 class="text-sm font-semibold">Allegation</h3>
            <p class="text-sm break-words whitespace-pre-wrap">
                {{ report.allegation ?? 'This text cannot be read.' }}
            </p>
        </section>

        <section v-if="report.outcome" class="flex flex-col gap-1">
            <h3 class="text-sm font-semibold">Outcome</h3>
            <p class="text-sm font-medium">{{ report.outcome.label }}</p>
            <p
                v-if="report.outcome.note"
                class="text-sm break-words whitespace-pre-wrap"
            >
                {{ report.outcome.note }}
            </p>
            <p class="text-xs text-muted-foreground">
                By {{ report.outcome.by }} on {{ report.outcome.on }}.
            </p>
        </section>

        <section class="flex flex-col gap-1">
            <h3 class="text-sm font-semibold">Timeline</h3>
            <ol class="divide-y text-sm">
                <li
                    v-for="(e, i) in report.timeline"
                    :key="i"
                    class="flex flex-col gap-0.5 py-2"
                >
                    <p class="font-medium">
                        {{ e.label
                        }}<template v-if="e.occurredOn">
                            · received {{ e.occurredOn }}</template
                        >
                    </p>
                    <p v-if="e.body" class="break-words whitespace-pre-wrap">
                        {{ e.body }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ e.by }}, {{ e.on }}
                    </p>
                </li>
            </ol>
        </section>
    </article>
</template>

<script setup lang="ts">
// The open report beside the list on /hr/incidents (Clean Look). Read only: it shows exactly what the report page shows
// for the same person (the server sends the SAME read), and every action (acknowledge, note, action, link, close) stays
// on the report page, one press away.
import type { OpenReport } from '@/composables/hr/useIncidentsPage';

defineProps<{
    report: OpenReport;
}>();

const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
const statusTone = (status: string) =>
    status === 'reported'
        ? 'bg-warning-wash text-warning'
        : status === 'acknowledged'
          ? 'bg-info-wash text-info'
          : 'bg-background text-muted-foreground';
</script>

<template>
    <article
        class="flex min-w-0 flex-col gap-4 rounded-[14px] bg-card px-[22px] py-5 shadow-card ring-1 ring-foreground/[0.04]"
        :aria-labelledby="`open-${report.id}`"
        data-test="incident-open"
    >
        <div class="flex flex-wrap items-center gap-2.5">
            <h2
                :id="`open-${report.id}`"
                class="text-[22px] font-semibold tracking-[-0.02em]"
            >
                {{ report.categoryLabel }} report
            </h2>
            <span :class="[chip, statusTone(report.status)]">{{
                report.statusLabel
            }}</span>
            <span
                v-if="report.needsClinicalReview"
                :class="[chip, 'bg-[#fde7ef] text-brand dark:bg-brand/20']"
                >Needs clinical review</span
            >
            <span
                v-if="report.directorOnly"
                :class="[chip, 'bg-background text-muted-foreground']"
                >Director only</span
            >
        </div>
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
            <div class="rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60">
                <span class="block text-xs text-muted-foreground">Branch</span
                ><span class="font-medium">{{ report.branch }}</span>
            </div>
            <div class="rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60">
                <span class="block text-xs text-muted-foreground">Happened</span
                ><span class="font-medium">{{ report.occurredAt ?? '—' }}</span>
            </div>
            <div class="rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60">
                <span class="block text-xs text-muted-foreground">Reported</span
                ><span class="font-medium">{{ report.reportedOn ?? '—' }}</span>
            </div>
            <div
                v-if="report.manager && report.reporter"
                class="rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60"
            >
                <span class="block text-xs text-muted-foreground"
                    >Reported by</span
                ><span class="font-medium">{{ report.reporter }}</span>
            </div>
        </div>

        <p
            v-if="report.ownRefusal"
            class="rounded-xl bg-[#f8f8fa] p-3 text-sm dark:bg-muted/60"
        >
            {{ report.ownRefusal }}
        </p>

        <section class="flex flex-col gap-1.5">
            <h3 class="text-[13px] font-semibold">What happened</h3>
            <p
                class="max-w-[70ch] break-words whitespace-pre-wrap text-[#3a3a3c] dark:text-foreground"
            >
                {{ report.description ?? 'This text cannot be read.' }}
            </p>
            <ul
                v-if="report.photos.length"
                class="mt-1 flex flex-wrap gap-2.5 text-sm"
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

        <section v-if="!report.manager" class="flex flex-col gap-1.5">
            <h3 class="text-[13px] font-semibold">Status</h3>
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
            <section v-if="report.outcome" class="flex flex-col gap-1.5">
                <h3 class="text-[13px] font-semibold">Outcome</h3>
                <p class="text-sm break-words whitespace-pre-wrap">
                    {{ report.outcome }}
                </p>
            </section>
            <section class="flex flex-col gap-0.5">
                <div class="flex items-center justify-between pb-1.5">
                    <h3 class="text-[13px] font-semibold">Actions</h3>
                    <span class="text-xs text-muted-foreground"
                        >Each action has a person and a due date</span
                    >
                </div>
                <ul v-if="report.actions?.length" class="text-sm">
                    <li
                        v-for="a in report.actions"
                        :key="a.id"
                        class="flex min-h-11 flex-wrap items-center justify-between gap-2 border-b border-background px-1.5 py-1"
                    >
                        <div class="min-w-0">
                            <p class="font-medium break-words">
                                {{ a.description }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ a.owner }} · due {{ a.dueOn
                                }}<template v-if="a.done">
                                    · done {{ a.doneOn }} by
                                    {{ a.doneBy }}</template
                                >
                            </p>
                        </div>
                        <span
                            v-if="a.done"
                            :class="[chip, 'bg-success-wash text-success']"
                            >Done</span
                        >
                        <span
                            v-else-if="a.overdue"
                            :class="[chip, 'bg-warning-wash text-warning']"
                            >Overdue</span
                        >
                    </li>
                </ul>
                <p v-else class="px-1.5 text-sm text-muted-foreground">
                    No actions yet.
                </p>
            </section>
            <section class="flex flex-col gap-1.5">
                <h3 class="text-[13px] font-semibold">
                    HR notes
                    <span class="font-normal text-muted-foreground"
                        >(the reporter never sees these)</span
                    >
                </h3>
                <ul
                    v-if="report.notes?.length"
                    class="flex flex-col gap-1.5 text-sm"
                >
                    <li
                        v-for="(n, i) in report.notes"
                        :key="i"
                        class="rounded-xl bg-[#f8f8fa] px-3.5 py-2.5 dark:bg-muted/60"
                    >
                        <span class="block text-xs text-muted-foreground"
                            >{{ n.by }} · {{ n.on }}</span
                        ><span class="break-words whitespace-pre-wrap">{{
                            n.body
                        }}</span>
                    </li>
                </ul>
                <p v-else class="text-sm text-muted-foreground">
                    No notes yet.
                </p>
            </section>
        </template>
    </article>
</template>

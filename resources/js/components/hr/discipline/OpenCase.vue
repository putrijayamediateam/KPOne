<script setup lang="ts">
// The open case beside the list on /hr/discipline (Clean Look). Read only: it shows what the case page shows for the same
// person (the server sends the SAME read, recorded before the allegation or any note is read). Every action (notes, the
// reply, show-cause letters, files, the one outcome) stays on the case page, one press away.
import type { OpenCase } from '@/composables/hr/useDisciplinePage';

defineProps<{ report: OpenCase }>();

const chip =
    'flex-none whitespace-nowrap rounded-full px-[9px] py-0.5 text-xs font-semibold';
</script>

<template>
    <article
        class="flex min-w-0 flex-col gap-4 rounded-[14px] bg-card px-[22px] py-5 shadow-card ring-1 ring-foreground/[0.04]"
        :aria-labelledby="`open-${report.id}`"
        data-test="case-open"
    >
        <div class="flex flex-wrap items-center gap-2.5">
            <h2
                :id="`open-${report.id}`"
                class="text-[22px] font-semibold tracking-[-0.02em] break-words"
            >
                {{ report.person }}
            </h2>
            <span
                :class="[
                    chip,
                    report.status === 'open'
                        ? 'bg-warning-wash text-warning'
                        : 'bg-background text-muted-foreground',
                ]"
                >{{ report.status === 'open' ? 'Open' : 'Closed' }}</span
            >
            <span class="text-xs text-muted-foreground sm:ml-auto"
                >Opened {{ report.openedOn }} by {{ report.openedBy }}</span
            >
        </div>

        <div
            class="flex flex-col gap-1 rounded-[14px] bg-[#f8f8fa] px-4 py-3.5 dark:bg-muted/60"
        >
            <span class="text-xs text-muted-foreground"
                >Allegation · date it happened {{ report.incidentOn }}</span
            >
            <p class="break-words whitespace-pre-wrap">
                {{ report.allegation ?? 'This text cannot be read.' }}
            </p>
        </div>

        <section v-if="report.outcome" class="flex flex-col gap-1">
            <h3 class="text-[13px] font-semibold">Outcome</h3>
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

        <section class="flex flex-col">
            <h3 class="pb-2 text-[13px] font-semibold">Timeline</h3>
            <ol>
                <li
                    v-for="(e, i) in report.timeline"
                    :key="i"
                    class="flex min-h-[52px] gap-3"
                >
                    <span
                        aria-hidden="true"
                        class="flex w-3.5 flex-none flex-col items-center"
                        ><span
                            class="mt-1.5 size-2.5 rounded-full bg-primary"
                        ></span
                        ><span
                            class="w-0.5 flex-1 bg-[#f0f0f3] dark:bg-muted"
                        ></span
                    ></span>
                    <span class="min-w-0 flex-1 pb-3"
                        ><span class="block font-medium"
                            >{{ e.label
                            }}<template v-if="e.occurredOn">
                                · received {{ e.occurredOn }}</template
                            ></span
                        ><span
                            v-if="e.body"
                            class="block text-[12.5px] break-words whitespace-pre-wrap text-muted-foreground"
                            >{{ e.body }}</span
                        ><span class="text-xs text-muted-foreground"
                            >{{ e.by }}, {{ e.on }}</span
                        ></span
                    >
                </li>
            </ol>
        </section>
    </article>
</template>

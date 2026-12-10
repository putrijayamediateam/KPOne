<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { CircleCheck, Clock3, CreditCard, UserRound } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InvoiceNotes from '@/components/billing/InvoiceNotes.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { requestJson } from '@/lib/json-client';
import { myr } from '@/types/billing';
import type {
    InvoiceActivityEntry,
    InvoiceActivityLink,
    InvoiceActivityPage,
} from '@/types/invoiceActivity';
import type { InvoiceNotesContext } from '@/types/invoiceNotes';

const props = defineProps<{
    context: InvoiceActivityLink | null | undefined;
    notesContext?: InvoiceNotesContext | null;
}>();
const page = usePage();
const open = ref(false);
const entries = ref<InvoiceActivityEntry[]>([]);
const nextCursor = ref<string | null>(null);
const loaded = ref(false);
const loading = ref(false);
const error = ref('');
const contextBlocked = ref(false);
const blocked = computed(
    () =>
        contextBlocked.value ||
        props.context?.branchId !== page.props.branchContext?.active?.id,
);
let controller: AbortController | null = null;
let generation = 0;
const cancel = () => {
    generation++;
    controller?.abort();
    loading.value = false;
};
const clear = () => {
    cancel();
    entries.value = [];
    nextCursor.value = null;
    loaded.value = false;
    error.value = '';
};
const load = async (more = false) => {
    if (
        !open.value ||
        blocked.value ||
        !props.context ||
        loading.value ||
        (more && !nextCursor.value)
    ) {
        return;
    }

    const cursor = more ? nextCursor.value : null;

    if (!more) {
        clear();
    }

    const current = generation;
    controller = new AbortController();
    loading.value = true;
    error.value = '';
    const query = new URLSearchParams({
        expected_branch_id: String(props.context.branchId),
    });

    if (cursor) {
        query.set('cursor', cursor);
    }

    try {
        const result = await requestJson<InvoiceActivityPage>(
            `${props.context.url}?${query}`,
            { signal: controller.signal },
        );

        if (current !== generation || !open.value || blocked.value) {
            return;
        }

        entries.value = more
            ? [
                  ...entries.value,
                  ...result.data.filter(
                      (row) =>
                          !entries.value.some(
                              (existing) => existing.id === row.id,
                          ),
                  ),
              ]
            : result.data;
        nextCursor.value = result.nextCursor;
        loaded.value = true;
    } catch {
        if (current === generation) {
            clear();
            error.value =
                'The activity log could not be loaded. Refresh the log to try again.';
        }
    } finally {
        if (current === generation) {
            loading.value = false;
        }
    }
};
watch(open, (value) => {
    if (value) {
        void load();
    } else {
        clear();
    }
});
watch(
    () => [props.context, page.props.branchContext?.active?.id],
    () => {
        open.value = false;
        clear();
        contextBlocked.value = false;
    },
);
const stopStart = router.on('start', () => {
    contextBlocked.value = true;
    open.value = false;
    clear();
});
onBeforeUnmount(() => {
    clear();
    stopStart();
});
// Panel 5, layout A (owner, 10 Dec 2026): a summary band and the entries grouped under their day. Screen only.
const moneyEntries = computed(() =>
    entries.value.filter((entry) => entry.amountSen !== null),
);
const splitTime = (entry: InvoiceActivityEntry) => {
    const at = entry.occurredAt.lastIndexOf(', ');

    return at === -1
        ? { day: entry.occurredAt, time: '' }
        : {
              day: entry.occurredAt.slice(0, at),
              time: entry.occurredAt.slice(at + 2),
          };
};
const days = computed(() =>
    entries.value.reduce<Array<{ day: string; items: InvoiceActivityEntry[] }>>(
        (groups, entry) => {
            const { day } = splitTime(entry);
            const last = groups[groups.length - 1];

            if (last?.day === day) {
                last.items.push(entry);
            } else {
                groups.push({ day, items: [entry] });
            }

            return groups;
        },
        [],
    ),
);
const icon = (entry: InvoiceActivityEntry) =>
    entry.amountSen !== null
        ? CreditCard
        : entry.message.endsWith('completed')
          ? CircleCheck
          : Clock3;
</script>

<template>
    <Sheet v-if="context && !blocked" v-model:open="open">
        <SheetTrigger as-child
            ><Button
                type="button"
                variant="outline"
                class="h-[30px] px-2 text-xs"
                >View activity log</Button
            ></SheetTrigger
        >
        <SheetContent
            side="right"
            class="w-full gap-0 sm:max-w-[480px]"
            data-testid="invoice-activity-drawer"
        >
            <SheetHeader class="shrink-0 gap-1 px-5 pt-5 pr-12 pb-3">
                <SheetTitle class="text-[17px]">Logs</SheetTitle>
                <SheetDescription class="text-xs"
                    >Read only. Visit steps are shared; money entries belong to
                    this invoice. Exact item and price history is not
                    kept.</SheetDescription
                >
            </SheetHeader>
            <div
                class="min-h-0 flex-1 overflow-y-auto px-4 pb-4 text-[13px]"
                :aria-busy="loading"
                data-testid="invoice-activity-scroll"
            >
                <section
                    v-if="loaded && entries.length"
                    class="mb-3 rounded-[14px] bg-gradient-to-br from-[#1f6fe0] to-[#0a56c2] px-4 py-3 text-white shadow-card"
                    aria-label="Activity summary"
                    data-testid="invoice-activity-summary"
                >
                    <p class="text-[15px] font-semibold">
                        {{ entries.length }}
                        {{ entries.length === 1 ? 'entry' : 'entries'
                        }}<template v-if="nextCursor"> so far</template> · last
                        {{ entries[0].occurredAt }}
                    </p>
                    <p class="mt-1.5 flex flex-wrap gap-1.5 text-xs">
                        <span class="rounded-full bg-white/20 px-2 py-0.5"
                            >{{ moneyEntries.length }} money
                            {{
                                moneyEntries.length === 1 ? 'entry' : 'entries'
                            }}</span
                        >
                        <span
                            v-if="moneyEntries[0]"
                            class="rounded-full bg-white/20 px-2 py-0.5 tabular-nums"
                            >{{ moneyEntries[0].message }}
                            {{ myr(moneyEntries[0].amountSen!) }}</span
                        >
                    </p>
                </section>
                <p
                    v-if="loading && !loaded"
                    role="status"
                    class="text-muted-foreground"
                >
                    Loading activity…
                </p>
                <p
                    v-if="error"
                    role="alert"
                    class="mb-3 rounded-[14px] bg-destructive/10 p-3 text-destructive"
                >
                    {{ error }}
                </p>
                <p
                    v-if="loaded && !entries.length"
                    role="status"
                    class="rounded-[14px] bg-card p-5 text-center text-muted-foreground shadow-card"
                >
                    No activity is available for this invoice.
                </p>
                <ol
                    class="grid gap-3"
                    aria-label="Invoice activity"
                    data-testid="invoice-activity-entries"
                >
                    <li v-for="group in days" :key="group.day">
                        <h3
                            class="mb-1.5 px-1 text-xs font-semibold tracking-[0.04em] text-muted-foreground uppercase"
                        >
                            {{ group.day }}
                        </h3>
                        <ol
                            class="rounded-[14px] bg-card px-3 shadow-card dark:ring-1 dark:ring-white/10"
                        >
                            <li
                                v-for="entry in group.items"
                                :key="entry.id"
                                class="flex gap-3 border-b border-border/60 py-2.5 last:border-b-0"
                            >
                                <span
                                    class="mt-0.5 flex size-6 shrink-0 items-center justify-center rounded-full"
                                    :class="
                                        entry.scope === 'Invoice'
                                            ? 'bg-primary/10 text-primary'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                    aria-hidden="true"
                                    ><component
                                        :is="icon(entry)"
                                        class="size-3.5"
                                /></span>
                                <div class="min-w-0 flex-1">
                                    <p class="break-words">
                                        {{ entry.message }}
                                        <span
                                            class="ml-1 inline-flex rounded-full px-1.5 py-px align-middle text-xs"
                                            :class="
                                                entry.scope === 'Invoice'
                                                    ? 'bg-primary/10 text-primary'
                                                    : 'bg-muted text-muted-foreground'
                                            "
                                            >{{ entry.scope }}</span
                                        >
                                    </p>
                                    <p
                                        v-if="entry.method"
                                        class="mt-0.5 text-xs break-words text-muted-foreground"
                                    >
                                        {{ entry.method }}
                                    </p>
                                    <p
                                        class="mt-0.5 flex items-start gap-1 text-xs text-muted-foreground"
                                    >
                                        <UserRound
                                            class="mt-0.5 size-3 shrink-0"
                                            aria-hidden="true"
                                        /><span class="break-words"
                                            >{{ entry.actor }} ·
                                            {{
                                                splitTime(entry).time ||
                                                entry.occurredAt
                                            }}</span
                                        >
                                    </p>
                                </div>
                                <span
                                    v-if="entry.amountSen !== null"
                                    class="shrink-0 font-semibold tabular-nums"
                                    >{{ myr(entry.amountSen) }}</span
                                >
                            </li>
                        </ol>
                    </li>
                </ol>
                <p
                    v-if="loading && loaded"
                    role="status"
                    class="mt-3 text-muted-foreground"
                >
                    Loading more activity…
                </p>
                <Button
                    v-if="nextCursor"
                    type="button"
                    variant="secondary"
                    class="mt-3 h-11 w-full rounded-full"
                    :disabled="loading || !!error"
                    @click="load(true)"
                    >Load more</Button
                >
                <p
                    v-else-if="loaded && entries.length"
                    class="mt-3 text-center text-xs text-muted-foreground"
                    role="status"
                >
                    All available activity loaded
                </p>
            </div>
            <div
                class="sticky bottom-0 z-10 mt-auto flex shrink-0 flex-wrap items-center gap-2 bg-card px-4 py-3 shadow-[0_-4px_16px_rgb(0_0_0/0.06)]"
                data-testid="invoice-activity-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="h-11 flex-1 rounded-full"
                    :disabled="loading"
                    @click="load()"
                    >Refresh</Button
                >
                <InvoiceNotes
                    v-if="notesContext"
                    :context="notesContext"
                    drawer
                    @saved="load()"
                />
            </div>
        </SheetContent>
    </Sheet>
</template>

<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, nextTick, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';

type Item = { reference: string; age: string; href: string };
type SourceRow = {
    key: string;
    label: string;
    count: number;
    oldest: string | null;
    href: string;
    items: Item[];
};
type Area = { area: string; sources: SourceRow[] };
type Section = { kind: 'approval' | 'task'; areas: Area[] };

const props = defineProps<{
    branch: { id: number; name: string } | null;
    sections: Section[];
    otherBranches: Array<{
        area: string;
        branches: Array<{ name: string; count: number }>;
    }>;
}>();

// Page 118 layout C (owner, 8 Dec 2026): every waiting item in one list, grouped by area with a count badge; the chosen
// item in a blue card with one Open button; the other branches beneath it. Built only from what the server already
// filtered for this person.
type Entry = {
    id: string;
    kind: Section['kind'];
    area: string;
    source: SourceRow;
    item: Item | null;
};

const heading = (kind: Section['kind']) =>
    kind === 'approval' ? 'Approvals' : 'Tasks';
const sum = (rows: SourceRow[]) => rows.reduce((n, row) => n + row.count, 0);
// A source with no listed items is one row of its own.
const entriesOf = (kind: Section['kind'], area: Area): Entry[] =>
    area.sources.flatMap((source): Entry[] =>
        source.items.length
            ? source.items.map((item) => ({
                  id: `${source.key}:${item.reference}`,
                  kind,
                  area: area.area,
                  source,
                  item,
              }))
            : [{ id: source.key, kind, area: area.area, source, item: null }],
    );
const groups = computed(() =>
    props.sections.map((section) => ({
        kind: section.kind,
        areas: section.areas.map((area) => ({
            id: `${section.kind}:${area.area}`,
            area: area.area,
            count: sum(area.sources),
            entries: entriesOf(section.kind, area),
        })),
    })),
);
const allEntries = computed(() =>
    groups.value.flatMap((group) => group.areas.flatMap((a) => a.entries)),
);
const total = computed(() =>
    props.sections.reduce(
        (n, section) =>
            n + section.areas.reduce((m, area) => m + sum(area.sources), 0),
        0,
    ),
);
// Section headings only when both approvals and tasks wait.
const showKinds = computed(() => groups.value.length > 1);

const entryId = ref<string | null>(null);
const current = computed<Entry | null>(
    () =>
        allEntries.value.find((e) => e.id === entryId.value) ??
        allEntries.value[0] ??
        null,
);
const pick = (entry: Entry) => {
    entryId.value = entry.id;

    // Below 1024 px the chosen item's card sits above the list.
    if (window.matchMedia?.('(max-width: 1023.98px)').matches) {
        nextTick(() =>
            document
                .getElementById('approval-chosen')
                ?.scrollIntoView?.({ block: 'start', behavior: 'smooth' }),
        );
    }
};
const initials = (text: string) =>
    text
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');
const titleOf = (entry: Entry) =>
    entry.item ? entry.item.reference : entry.source.label;
const openHref = (entry: Entry) => entry.item?.href ?? entry.source.href;
const waitingSince = (entry: Entry) =>
    entry.item ? entry.item.age : (entry.source.oldest ?? '');
const capitalised = (text: string) =>
    text.charAt(0).toUpperCase() + text.slice(1);
const badge =
    'rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold tabular-nums text-primary-foreground';
</script>

<template>
    <Head title="Approvals & tasks" />
    <PageFrame>
        <PageHeader
            title="Approvals & tasks"
            :description="branch?.name ?? ''"
        />

        <EmptyState
            v-if="sections.length === 0"
            title="Nothing is waiting for you."
            description="New approvals appear here as they are sent."
        />

        <div
            v-else
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.4fr)_minmax(0,1fr)]"
        >
            <section
                aria-label="Waiting items"
                class="min-w-0 rounded-2xl bg-card px-4 pt-1 pb-3 shadow-card max-lg:order-2 dark:ring-1 dark:ring-white/5"
                data-test="approvals-list"
            >
                <template v-for="group in groups" :key="group.kind">
                    <h2
                        v-if="showKinds"
                        class="pt-3 text-[13px] text-muted-foreground"
                    >
                        {{ heading(group.kind) }}
                    </h2>
                    <div
                        v-for="area in group.areas"
                        :key="area.id"
                        :aria-labelledby="`appr-${area.id}`"
                        role="group"
                    >
                        <h3
                            :id="`appr-${area.id}`"
                            class="flex items-center justify-between gap-3 px-2 pt-3 pb-1 text-sm font-semibold"
                        >
                            {{ area.area }}
                            <span :class="badge">{{ area.count }}</span>
                        </h3>
                        <ul>
                            <li
                                v-for="entry in area.entries"
                                :key="entry.id"
                                class="border-t border-border/60 first:border-t-0"
                            >
                                <button
                                    type="button"
                                    :aria-pressed="current?.id === entry.id"
                                    class="my-0.5 flex min-h-12 w-full min-w-0 items-center gap-3 rounded-xl px-2 text-left hover:bg-muted/60 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                    :class="
                                        current?.id === entry.id
                                            ? 'row-chosen'
                                            : ''
                                    "
                                    @click="pick(entry)"
                                >
                                    <span
                                        class="flex size-8 flex-none items-center justify-center rounded-full bg-muted text-[11.5px] font-semibold"
                                        aria-hidden="true"
                                        >{{
                                            initials(entry.source.label)
                                        }}</span
                                    >
                                    <span
                                        class="min-w-0 flex-1 truncate text-sm"
                                    >
                                        <template v-if="entry.item"
                                            >{{ entry.source.label }} ·
                                            <span
                                                :class="
                                                    current?.id === entry.id
                                                        ? 'font-semibold'
                                                        : 'font-medium'
                                                "
                                                >{{
                                                    entry.item.reference
                                                }}</span
                                            ></template
                                        ><template v-else
                                            ><span
                                                :class="
                                                    current?.id === entry.id
                                                        ? 'font-semibold'
                                                        : 'font-medium'
                                                "
                                                >{{ entry.source.label }}</span
                                            >
                                            <span
                                                class="text-muted-foreground tabular-nums"
                                            >
                                                ·
                                                {{ entry.source.count }}
                                                waiting</span
                                            ></template
                                        >
                                    </span>
                                    <span
                                        class="flex-none text-[12.5px] whitespace-nowrap text-muted-foreground"
                                        >{{ waitingSince(entry) }}</span
                                    >
                                </button>
                            </li>
                        </ul>
                    </div>
                </template>
            </section>

            <div
                class="flex min-w-0 flex-col gap-4 max-lg:contents lg:sticky lg:top-4"
            >
                <aside
                    v-if="current"
                    id="approval-chosen"
                    aria-labelledby="appr-detail"
                    class="flex min-w-0 scroll-mt-4 flex-col gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card max-lg:order-1 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] dark:ring-1 dark:ring-white/5"
                    data-test="approvals-detail"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-11 flex-none items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                            aria-hidden="true"
                            >{{ initials(current.source.label) }}</span
                        >
                        <div class="min-w-0">
                            <p class="text-[12.5px] text-muted-foreground">
                                {{
                                    current.item
                                        ? current.source.label
                                        : heading(current.kind)
                                }}
                                · {{ current.area }}
                            </p>
                            <h2
                                id="appr-detail"
                                class="text-[19px] font-semibold [overflow-wrap:anywhere]"
                            >
                                {{ titleOf(current) }}
                            </h2>
                        </div>
                    </div>
                    <dl class="grid grid-cols-2 gap-2">
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd class="font-semibold">
                                {{ capitalised(waitingSince(current)) || '—' }}
                            </dd>
                            <dt class="text-[12.5px] text-muted-foreground">
                                Time waiting
                            </dt>
                        </div>
                        <div class="rounded-xl bg-card/70 px-3 py-2">
                            <dd class="font-semibold tabular-nums">
                                {{ total }}
                            </dd>
                            <dt class="text-[12.5px] text-muted-foreground">
                                Waiting in all
                            </dt>
                        </div>
                    </dl>
                    <Button as-child size="lg" class="w-full rounded-full"
                        ><Link
                            :href="openHref(current)"
                            :aria-label="`Open ${titleOf(current)} to decide`"
                            >Open to decide</Link
                        ></Button
                    >
                </aside>

                <section
                    v-if="otherBranches.length"
                    aria-labelledby="appr-other"
                    class="rounded-2xl bg-card p-4 shadow-card max-lg:order-3 dark:ring-1 dark:ring-white/5"
                >
                    <h2
                        id="appr-other"
                        class="text-[13px] text-muted-foreground"
                    >
                        Also waiting at your other branches
                    </h2>
                    <div v-for="line in otherBranches" :key="line.area">
                        <p
                            v-if="otherBranches.length > 1"
                            class="pt-2 text-[13px] font-medium"
                        >
                            {{ line.area }}
                        </p>
                        <ul>
                            <li
                                v-for="b in line.branches"
                                :key="b.name"
                                class="flex min-h-10 items-center justify-between gap-3 border-t border-border/60 text-sm first:border-t-0"
                            >
                                <span>{{ b.name }}</span>
                                <span :class="badge">{{ b.count }}</span>
                            </li>
                        </ul>
                    </div>
                </section>
            </div>
        </div>

        <section
            v-if="sections.length === 0 && otherBranches.length"
            aria-labelledby="appr-other-empty"
            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
        >
            <h2 id="appr-other-empty" class="text-[13px] text-muted-foreground">
                Waiting at your other branches
            </h2>
            <ul v-for="line in otherBranches" :key="line.area">
                <li
                    v-for="b in line.branches"
                    :key="b.name"
                    class="flex min-h-10 items-center justify-between gap-3 border-t border-border/60 text-sm first:border-t-0"
                >
                    <span>{{ line.area }} · {{ b.name }}</span>
                    <span :class="badge">{{ b.count }}</span>
                </li>
            </ul>
        </section>
        <p v-if="total > 0" class="sr-only" role="status">
            {{ total }} items waiting.
        </p>
    </PageFrame>
</template>

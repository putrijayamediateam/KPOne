<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';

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

// Stage 3: the demo's three-pane inbox, built only from the sections the server already filtered for this person.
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

// The left navigation: one entry per area inside each section, with the number waiting.
const navGroups = computed(() =>
    props.sections.map((section) => ({
        kind: section.kind,
        entries: section.areas.map((area) => ({
            id: `${section.kind}:${area.area}`,
            area: area.area,
            count: sum(area.sources),
        })),
    })),
);
const navEntries = computed(() => navGroups.value.flatMap((g) => g.entries));
const total = computed(() =>
    props.sections.reduce(
        (n, section) =>
            n + section.areas.reduce((m, area) => m + sum(area.sources), 0),
        0,
    ),
);
const kindTotal = (kind: Section['kind']) =>
    props.sections
        .filter((section) => section.kind === kind)
        .reduce(
            (n, section) =>
                n + section.areas.reduce((m, area) => m + sum(area.sources), 0),
            0,
        );
const strip = computed(() => [
    { k: 'Waiting for you', v: total.value },
    { k: heading('approval'), v: kindTotal('approval') },
    { k: heading('task'), v: kindTotal('task') },
]);

const navId = ref<string | null>(null);
const entryId = ref<string | null>(null);
const currentNavId = computed(
    () =>
        navEntries.value.find((e) => e.id === navId.value)?.id ??
        navEntries.value[0]?.id ??
        null,
);

// The middle list: every waiting item of the chosen area; a source with no listed items is one row of its own.
const entries = computed<Entry[]>(() => {
    const [kind, ...rest] = (currentNavId.value ?? '').split(':');
    const areaName = rest.join(':');
    const section = props.sections.find((s) => s.kind === kind);
    const area = section?.areas.find((a) => a.area === areaName);

    if (!section || !area) {
        return [];
    }

    return area.sources.flatMap((source): Entry[] =>
        source.items.length
            ? source.items.map((item) => ({
                  id: `${source.key}:${item.reference}`,
                  kind: section.kind,
                  area: area.area,
                  source,
                  item,
              }))
            : [
                  {
                      id: source.key,
                      kind: section.kind,
                      area: area.area,
                      source,
                      item: null,
                  },
              ],
    );
});
const current = computed<Entry | null>(
    () =>
        entries.value.find((e) => e.id === entryId.value) ??
        entries.value[0] ??
        null,
);
const pickNav = (id: string) => {
    navId.value = id;
    entryId.value = null;
};
const initials = (text: string) =>
    text
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map((word) => word.charAt(0).toUpperCase())
        .join('');
const openHref = (entry: Entry) => entry.item?.href ?? entry.source.href;
// One line: an item says how long it has waited; a group says how many wait and how long the oldest has.
const waitingText = (entry: Entry) =>
    entry.item
        ? entry.item.age
        : `${entry.source.count} waiting${entry.source.oldest ? `, oldest ${entry.source.oldest}` : ''}`;
</script>

<template>
    <Head title="Approvals & tasks" />
    <PageFrame>
        <PageHeader
            title="Approvals & tasks"
            :description="`Waiting for you${branch ? ` at ${branch.name}` : ''}. Open an item to decide it on its own page.`"
        />

        <EmptyState
            v-if="sections.length === 0"
            title="Nothing is waiting for you."
            description="New approvals appear here as they are sent."
        />

        <div
            v-else
            class="grid items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_340px]"
        >
            <nav
                aria-label="Approval types"
                class="min-w-0 rounded-[14px] border bg-card p-3 shadow-card lg:p-4"
                data-test="approvals-nav"
            >
                <div
                    class="flex gap-4 overflow-x-auto pb-1 lg:flex-col lg:gap-1 lg:overflow-visible lg:pb-0"
                >
                    <section
                        v-for="group in navGroups"
                        :key="group.kind"
                        :aria-labelledby="`appr-${group.kind}`"
                        class="flex flex-none items-center gap-1 lg:flex-col lg:items-stretch"
                    >
                        <h2
                            :id="`appr-${group.kind}`"
                            class="px-2 py-1 text-[12.5px] font-semibold text-muted-foreground lg:pt-2"
                        >
                            {{ heading(group.kind) }}
                        </h2>
                        <button
                            v-for="entry in group.entries"
                            :key="entry.id"
                            type="button"
                            :aria-pressed="currentNavId === entry.id"
                            class="flex min-h-11 flex-none items-center justify-between gap-3 rounded-[12px] px-3 text-left text-sm transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :class="
                                currentNavId === entry.id
                                    ? 'bg-muted font-semibold text-foreground'
                                    : 'text-foreground'
                            "
                            @click="pickNav(entry.id)"
                        >
                            <span>{{ entry.area }}</span>
                            <span
                                class="rounded-full bg-info-wash px-2 py-0.5 text-[12.5px] font-semibold text-info tabular-nums"
                                >{{ entry.count }}</span
                            >
                        </button>
                    </section>
                </div>
            </nav>

            <main class="flex min-w-0 flex-col gap-4">
                <dl
                    class="grid grid-cols-3 gap-2.5 sm:flex sm:flex-wrap"
                    data-test="approvals-strip"
                >
                    <div
                        v-for="stat in strip"
                        :key="stat.k"
                        class="flex flex-col gap-0.5 rounded-[14px] border bg-card px-3 py-2.5 shadow-card sm:flex-row sm:items-baseline sm:gap-2 sm:px-4"
                    >
                        <dd
                            class="order-first text-lg font-semibold tabular-nums"
                        >
                            {{ stat.v }}
                        </dd>
                        <dt class="text-[12.5px] text-muted-foreground">
                            {{ stat.k }}
                        </dt>
                    </div>
                </dl>

                <section
                    class="flex flex-col gap-1 rounded-[14px] border bg-card p-3 shadow-card sm:p-4"
                    aria-label="Waiting items"
                >
                    <ul class="flex flex-col gap-0.5">
                        <li
                            v-for="entry in entries"
                            :key="entry.id"
                            class="flex items-center rounded-[12px] px-1 py-1"
                            :class="current?.id === entry.id ? 'bg-muted' : ''"
                        >
                            <button
                                type="button"
                                :aria-pressed="current?.id === entry.id"
                                class="flex min-h-12 min-w-0 flex-1 items-center gap-3 rounded-[12px] px-2 text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                @click="entryId = entry.id"
                            >
                                <span
                                    class="flex size-9 flex-none items-center justify-center rounded-full bg-muted text-[12.5px] font-semibold"
                                    aria-hidden="true"
                                    >{{ initials(entry.source.label) }}</span
                                >
                                <span class="min-w-0 flex-1">
                                    <span
                                        class="block truncate text-sm font-medium"
                                        >{{
                                            entry.item
                                                ? entry.item.reference
                                                : entry.source.label
                                        }}</span
                                    >
                                    <span
                                        class="block truncate text-[12.5px] text-muted-foreground"
                                        >{{ entry.source.label
                                        }}<template v-if="branch">
                                            · {{ branch.name }}</template
                                        ><template v-if="!entry.item">
                                            ·
                                            <span class="tabular-nums">{{
                                                entry.source.count
                                            }}</span>
                                            waiting</template
                                        ></span
                                    >
                                </span>
                                <span
                                    class="flex-none text-[12.5px] whitespace-nowrap text-muted-foreground"
                                    >{{
                                        entry.item
                                            ? entry.item.age
                                            : entry.source.oldest
                                    }}</span
                                >
                            </button>
                        </li>
                        <li
                            v-if="entries.length === 0"
                            class="px-3 py-8 text-center text-[13px] text-muted-foreground"
                        >
                            Nothing is waiting for you.
                        </li>
                    </ul>
                </section>
            </main>

            <aside
                v-if="current"
                aria-labelledby="appr-detail"
                class="flex min-w-0 flex-col gap-3 rounded-[14px] border bg-card p-5 shadow-card lg:col-span-2 xl:col-span-1"
                data-test="approvals-detail"
            >
                <div class="flex items-center gap-3">
                    <span
                        class="flex size-11 flex-none items-center justify-center rounded-full bg-primary text-sm font-semibold text-primary-foreground"
                        aria-hidden="true"
                        >{{ initials(current.source.label) }}</span
                    >
                    <div class="min-w-0">
                        <StatusBadge
                            :status="current.kind"
                            :label="heading(current.kind)"
                            :tone="
                                current.kind === 'approval'
                                    ? 'accent'
                                    : 'neutral'
                            "
                        />
                        <h2
                            id="appr-detail"
                            class="mt-1 text-[17px] font-semibold [overflow-wrap:anywhere]"
                        >
                            {{
                                current.item
                                    ? current.item.reference
                                    : current.source.label
                            }}
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            {{ current.source.label
                            }}<template v-if="branch">
                                · {{ branch.name }}</template
                            >
                        </p>
                    </div>
                </div>
                <dl class="flex flex-col text-[13px]">
                    <div
                        class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                    >
                        <dt class="text-muted-foreground">Type</dt>
                        <dd class="text-right font-medium">
                            {{ current.source.label }}
                        </dd>
                    </div>
                    <div
                        class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                    >
                        <dt class="text-muted-foreground">Area</dt>
                        <dd class="text-right font-medium">
                            {{ current.area }}
                        </dd>
                    </div>
                    <div
                        class="flex min-h-10 items-center justify-between gap-3 border-b py-1"
                    >
                        <dt class="text-muted-foreground">Waiting</dt>
                        <dd class="text-right font-medium tabular-nums">
                            {{ waitingText(current) }}
                        </dd>
                    </div>
                </dl>
                <Button as-child class="self-start"
                    ><Link
                        :href="openHref(current)"
                        :aria-label="`Open ${current.item ? current.item.reference : current.source.label} to decide`"
                        >Open</Link
                    ></Button
                >
            </aside>
        </div>

        <section
            v-if="otherBranches.length"
            aria-labelledby="appr-other"
            class="space-y-2"
        >
            <h2
                id="appr-other"
                class="text-[15px] font-semibold text-foreground"
            >
                Waiting at your other branches
            </h2>
            <ul class="space-y-3">
                <li v-for="line in otherBranches" :key="line.area">
                    <p class="text-[13px] font-medium text-foreground">
                        {{ line.area }}
                    </p>
                    <ul
                        class="mt-1 divide-y rounded-[14px] border bg-card shadow-card"
                    >
                        <li
                            v-for="b in line.branches"
                            :key="b.name"
                            class="flex min-h-11 items-center justify-between gap-3 px-4 text-sm"
                        >
                            <span>{{ b.name }}</span>
                            <span
                                class="rounded-full bg-info-wash px-2 py-0.5 text-[12.5px] font-semibold text-info tabular-nums"
                                >{{ b.count }}</span
                            >
                        </li>
                    </ul>
                </li>
            </ul>
        </section>
        <p v-if="total > 0" class="sr-only" role="status">
            {{ total }} items waiting.
        </p>
    </PageFrame>
</template>

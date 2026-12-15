<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import { OperationalTabs } from '@/components/ui/tabs';

/**
 * PNL-MED-2 (owner, 15 Dec 2026): match each Panel line once to one of our medicines, or mark it as not a medicine.
 * A match belongs to the Panel, so next month's list is already matched. Lines not matched give no warning (slice 3).
 */
type Tab = 'to_match' | 'matched' | 'not_medicine';
type Medicine = {
    id: string;
    code: string;
    name: string;
    strength: string | null;
};
type Line = {
    key: string;
    code: string | null;
    name: string;
    generic: string | null;
    strength: string | null;
    unit: string | null;
    sheets: string[];
    lockVersion: number;
    medicine: Medicine | null;
    matchedBy: string | null;
    suggestions: Medicine[];
};

const props = defineProps<{
    branch: { id: number };
    list: { id: string; panel: string; month: string; status: string };
    tab: Tab;
    search: string;
    counts: Record<Tab, number>;
    lines: Line[];
    pagination: { page: number; pages: number; total: number };
    can: { match: boolean };
}>();

const page = usePage();
const errors = computed(() => [
    ...new Set(
        Object.values(
            (page.props.errors ?? {}) as Record<string, string | undefined>,
        ).filter((message): message is string => Boolean(message)),
    ),
]);

const url = `/panel-medicine-lists/${props.list.id}`;
const visit = (query: Record<string, string | number | null>) =>
    router.get(
        `${url}/match`,
        Object.fromEntries(
            Object.entries({
                tab: props.tab,
                q: props.search,
                ...query,
            }).filter(([, v]) => v !== null && v !== ''),
        ),
        { preserveScroll: true, preserveState: true, replace: true },
    );
const search = ref(props.search);

const busy = ref<string | null>(null);
const save = (
    line: Line,
    kind: 'medicine' | 'not_medicine',
    medicine?: Medicine,
) => {
    busy.value = line.key;
    router.post(
        `${url}/matches`,
        {
            expected_branch_id: props.branch.id,
            key: line.key,
            kind,
            medicine: medicine?.id ?? null,
            lock_version: line.lockVersion,
        },
        {
            preserveScroll: true,
            onFinish: () => (busy.value = null),
        },
    );
};

// One search-as-you-type picker for the open line.
const term = ref('');
const results = ref<Medicine[]>([]);
const searching = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;
const find = () => {
    if (typeof window === 'undefined') {
        return;
    }

    clearTimeout(timer);
    searching.value = term.value.trim().length >= 2;
    timer = setTimeout(async () => {
        if (term.value.trim().length < 2) {
            results.value = [];

            return;
        }

        searching.value = true;

        const response = await fetch(
            `/panel-medicine-lists/medicines?q=${encodeURIComponent(term.value.trim())}`,
            {
                credentials: 'same-origin',
                headers: { Accept: 'application/json' },
            },
        );
        results.value = response.ok
            ? ((await response.json()) as { data: Medicine[] }).data
            : [];
        searching.value = false;
    }, 250);
};
// Our names usually hold the strength already ("Paracetamol 500 mg tablet"); add it only when they do not.
const label = (m: Medicine) =>
    m.strength && !m.name.includes(m.strength)
        ? `${m.name} ${m.strength}`
        : m.name;

// Two panes: one line is open on the right; after a save the next line opens by itself.
const selectedKey = ref<string | null>(props.lines[0]?.key ?? null);
const selected = computed(
    () => props.lines.find((line) => line.key === selectedKey.value) ?? null,
);
const select = (line: Line) => {
    selectedKey.value = line.key;
    term.value = line.generic ?? line.name.split(' ')[0] ?? '';
    results.value = [];
    find();
};
watch(
    () => props.lines,
    (lines) => {
        if (!lines.some((line) => line.key === selectedKey.value)) {
            selectedKey.value = lines[0]?.key ?? null;
        }

        if (selected.value) {
            select(selected.value);
        }
    },
    { immediate: true },
);
const total = computed(
    () =>
        props.counts.to_match +
        props.counts.matched +
        props.counts.not_medicine,
);
const done = computed(() => props.counts.matched + props.counts.not_medicine);
const status = (line: Line) =>
    line.medicine
        ? label(line.medicine)
        : props.tab === 'not_medicine'
          ? 'Not a medicine'
          : line.suggestions.length > 0
            ? `${line.suggestions.length} suggested`
            : 'No suggestion';
</script>

<template>
    <Head :title="`Match ${list.panel} lines`" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <header class="flex flex-wrap items-center gap-3">
            <BackLink :href="url" label="Medicine list" />
            <div class="min-w-0 flex-1">
                <h1
                    class="truncate text-[19px] font-semibold tracking-[-0.01em] text-foreground"
                >
                    Match {{ list.panel }} lines
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{ list.month }} list. A match is kept for every month, so
                    next month's list is already matched.
                </p>
            </div>
            <div
                class="flex w-full shrink-0 items-center gap-3 rounded-[26px] bg-[#1c1c1e] py-1 pr-4 pl-4 text-[13px] text-[#f5f5f7] shadow-[0_8px_24px_rgba(0,0,0,0.18)] ring-1 ring-white/10 sm:ml-auto sm:min-h-11 sm:w-auto dark:bg-[#2c2c2e]"
                data-testid="match-island"
            >
                <span class="text-white/60">Done</span>
                <span class="font-semibold text-[#64b5ff] tabular-nums"
                    >{{ done }} of {{ total }}</span
                >
                <span
                    class="h-1.5 w-24 overflow-hidden rounded-full bg-white/15"
                    aria-hidden="true"
                    ><span
                        class="block h-full rounded-full bg-[#64b5ff] transition-[width] duration-500"
                        :style="{
                            width: `${total ? Math.round((done / total) * 100) : 0}%`,
                        }"
                /></span>
                <span class="text-white/60">To match</span>
                <span class="font-semibold tabular-nums">{{
                    counts.to_match
                }}</span>
            </div>
        </header>
        <PanelHubTabs hub="setup" current="medicines" />

        <p
            v-for="message in errors"
            :key="message"
            class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
            role="alert"
        >
            {{ message }}
        </p>

        <!-- Owner's pick C (16 Dec 2026): the Panel's lines on the left, the open line's matching on the right. -->
        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]"
        >
            <section
                class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
            >
                <div class="grid gap-2 px-4 pt-3 pb-2">
                    <OperationalTabs
                        variant="pill"
                        class="w-fit max-w-full rounded-full bg-muted p-0.75"
                        :model-value="tab"
                        label="Lines"
                        :tabs="[
                            {
                                value: 'to_match',
                                label: 'To match',
                                count: counts.to_match,
                            },
                            {
                                value: 'matched',
                                label: 'Matched',
                                count: counts.matched,
                            },
                            {
                                value: 'not_medicine',
                                label: 'Not medicines',
                                count: counts.not_medicine,
                            },
                        ]"
                        @update:model-value="
                            (value) => visit({ tab: String(value), page: null })
                        "
                    />
                    <form
                        role="search"
                        @submit.prevent="visit({ q: search, page: null })"
                    >
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search name or code"
                            aria-label="Search lines"
                            class="h-9"
                        />
                    </form>
                </div>
                <EmptyState
                    v-if="lines.length === 0"
                    :title="
                        tab === 'to_match' ? 'Nothing to match' : 'Nothing here'
                    "
                    :description="
                        tab === 'to_match'
                            ? 'Every line of this list is matched or marked.'
                            : 'No lines in this group.'
                    "
                />
                <ul v-else class="divide-y divide-border/60 text-sm">
                    <li v-for="line in lines" :key="line.key">
                        <button
                            type="button"
                            class="grid w-full gap-0.5 px-4 py-2.5 text-left transition-colors hover:bg-muted/50 focus-visible:bg-muted/60 focus-visible:outline-none"
                            :class="
                                line.key === selectedKey
                                    ? 'bg-[#006ae0]/10 hover:bg-[#006ae0]/10'
                                    : ''
                            "
                            :aria-current="
                                line.key === selectedKey ? 'true' : undefined
                            "
                            data-testid="match-line"
                            @click="select(line)"
                        >
                            <span class="flex min-w-0 items-baseline gap-2">
                                <span
                                    class="truncate font-medium"
                                    :title="line.name"
                                    >{{ line.name }}</span
                                >
                                <span
                                    v-if="line.code"
                                    class="ml-auto shrink-0 font-mono text-xs text-muted-foreground"
                                    >{{ line.code }}</span
                                >
                            </span>
                            <span
                                class="truncate text-xs"
                                :class="
                                    line.medicine
                                        ? 'text-foreground'
                                        : 'text-muted-foreground'
                                "
                                >{{ status(line) }}</span
                            >
                        </button>
                    </li>
                </ul>
                <CompactPagination
                    v-if="pagination.pages > 1"
                    :current-page="pagination.page"
                    :last-page="pagination.pages"
                    :total="pagination.total"
                    @change="(p: number) => visit({ page: p })"
                />
            </section>

            <aside
                v-if="selected"
                class="grid min-w-0 gap-4 rounded-2xl bg-card p-4 shadow-card lg:sticky lg:top-4 dark:ring-1 dark:ring-white/5"
                data-testid="match-pane"
            >
                <div class="grid gap-1">
                    <h2 class="text-base font-semibold">
                        {{ selected.name }}
                        <span
                            v-if="selected.code"
                            class="ml-1 font-mono text-xs font-normal text-muted-foreground"
                            >{{ selected.code }}</span
                        >
                    </h2>
                    <div class="flex flex-wrap gap-1.5 text-xs">
                        <span
                            v-for="fact in [
                                selected.generic,
                                selected.strength,
                                selected.unit,
                                ...selected.sheets,
                            ].filter(Boolean)"
                            :key="String(fact)"
                            class="rounded-full bg-muted px-2.5 py-1 text-muted-foreground"
                            >{{ fact }}</span
                        >
                    </div>
                </div>

                <p
                    v-if="selected.medicine"
                    class="rounded-[18px] bg-[#006ae0]/10 px-3 py-2 text-[13px]"
                >
                    Matched to
                    <span class="font-semibold">{{
                        label(selected.medicine)
                    }}</span>
                    <span class="text-muted-foreground">
                        · {{ selected.medicine.code }} · by
                        {{ selected.matchedBy }}</span
                    >
                </p>
                <p
                    v-else-if="tab === 'not_medicine'"
                    class="rounded-[18px] bg-muted/60 px-3 py-2 text-[13px] text-muted-foreground"
                >
                    Not a medicine (marked by {{ selected.matchedBy }}). It
                    gives no warning.
                </p>

                <template v-if="can.match">
                    <div
                        v-if="selected.suggestions.length > 0"
                        class="grid gap-2"
                    >
                        <h3 class="text-[13px] font-semibold">Suggested</h3>
                        <button
                            v-for="s in selected.suggestions"
                            :key="s.id"
                            type="button"
                            class="flex items-center gap-3 rounded-[18px] bg-muted/50 px-3 py-2.5 text-left text-[13px] transition-colors hover:bg-[#006ae0]/10 disabled:opacity-60"
                            :disabled="busy === selected.key"
                            data-testid="suggestion"
                            @click="save(selected, 'medicine', s)"
                        >
                            <span class="grid min-w-0 flex-1">
                                <span class="truncate font-medium">{{
                                    label(s)
                                }}</span>
                                <span
                                    class="font-mono text-xs text-muted-foreground"
                                    >{{ s.code }}</span
                                >
                            </span>
                            <span
                                class="shrink-0 font-medium text-[#006ae0] dark:text-[#64b5ff]"
                                >Match</span
                            >
                        </button>
                    </div>

                    <div class="grid gap-2" data-testid="medicine-picker">
                        <h3 class="text-[13px] font-semibold">
                            {{
                                selected.medicine
                                    ? 'Change to'
                                    : 'Find our medicine'
                            }}
                        </h3>
                        <Input
                            v-model="term"
                            type="search"
                            placeholder="Type our medicine's name or code"
                            aria-label="Search our medicines"
                            class="h-9"
                            @input="find"
                        />
                        <p
                            v-if="results.length === 0"
                            class="text-xs text-muted-foreground"
                        >
                            {{
                                term.trim().length < 2
                                    ? 'Type at least 2 letters.'
                                    : searching
                                      ? 'Searching…'
                                      : 'No matches. Try another name or code.'
                            }}
                        </p>
                        <button
                            v-for="m in results"
                            :key="m.id"
                            type="button"
                            class="flex items-baseline gap-2 rounded-xl px-3 py-1.5 text-left text-[13px] hover:bg-muted focus-visible:bg-muted focus-visible:outline-none"
                            :disabled="busy === selected.key"
                            @click="save(selected, 'medicine', m)"
                        >
                            <span class="font-medium">{{ label(m) }}</span>
                            <span
                                class="font-mono text-xs text-muted-foreground"
                                >{{ m.code }}</span
                            >
                        </button>
                    </div>

                    <div
                        class="flex justify-end border-t border-border/60 pt-3"
                    >
                        <Button
                            v-if="tab !== 'not_medicine'"
                            variant="outline"
                            :disabled="busy === selected.key"
                            @click="save(selected, 'not_medicine')"
                            >Not a medicine</Button
                        >
                    </div>
                </template>
            </aside>
        </div>
    </main>
</template>

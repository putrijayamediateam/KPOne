<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, ref } from 'vue';
import BoardDialogFrame from '@/components/board/BoardDialogFrame.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { CompactPagination } from '@/components/ui/pagination';
import { EmptyState } from '@/components/ui/state';
import type ListsPage from '@/pages/PanelMedicineLists/Index.vue';

// Lazy: a page imported statically by another page loses its own Vite manifest entry, so a full load of it fails.
const MedicineLists = defineAsyncComponent(
    () => import('@/pages/PanelMedicineLists/Index.vue'),
);

/**
 * PNL-MED-2 (owner, 15 Dec 2026): match each Panel line once to one of our medicines, or mark it as not a medicine.
 * A match belongs to the Panel, so next month's list is already matched. Lines not matched give no warning (slice 3).
 * Billing and Panel page 9 (owner, 28 Dec 2026): the prototype's pop-up over the lists.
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
    /** The lists page this pop-up opens over (deferred). */
    behind?: InstanceType<typeof ListsPage>['$props'] | null;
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
            onSuccess: () => (picking.value = null),
            onFinish: () => (busy.value = null),
        },
    );
};

// One search-as-you-type picker, in a pop-up for the line being matched.
const picking = ref<Line | null>(null);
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

const pick = (line: Line) => {
    picking.value = line;
    term.value = line.generic ?? line.name.split(' ')[0] ?? '';
    results.value = [];
    find();
};
const facts = (line: Line) =>
    [line.code, line.generic, line.strength, line.unit, ...line.sheets].filter(
        Boolean,
    );
const total = computed(
    () =>
        props.counts.to_match +
        props.counts.matched +
        props.counts.not_medicine,
);
const done = computed(() => props.counts.matched + props.counts.not_medicine);
const tabs = computed(() => [
    { value: 'to_match', label: 'To match', count: props.counts.to_match },
    { value: 'matched', label: 'Matched', count: props.counts.matched },
    {
        value: 'not_medicine',
        label: 'Not medicines',
        count: props.counts.not_medicine,
    },
]);
const rowButton = 'h-9 rounded-full px-4 font-semibold max-lg:min-h-11';
const cell = 'px-2 py-3 max-md:p-0';
</script>

<template>
    <Head :title="`Match ${list.panel} lines`" />
    <BoardDialogFrame :close-href="url" width="900px">
        <template v-if="behind" #backdrop>
            <MedicineLists v-bind="behind" backdrop />
        </template>
    </BoardDialogFrame>
    <main class="p-0!" data-testid="match-lines">
        <header
            class="sticky top-0 z-10 flex items-start gap-3 bg-card px-6 pt-5 pb-3"
        >
            <div class="min-w-0 flex-1">
                <h1 class="text-[20px] font-bold tracking-[-0.01em]">
                    Match lines to our medicines
                </h1>
                <p class="text-[13.5px] text-muted-foreground">
                    Medicine list · {{ list.panel }} · {{ list.month }}
                </p>
                <p class="text-[13px] text-muted-foreground">
                    A match is kept for every month, so next month's list is
                    already matched.
                </p>
            </div>
            <Link
                :href="url"
                class="inline-flex size-10 shrink-0 items-center justify-center rounded-full bg-muted text-lg hover:bg-muted/70"
                aria-label="Close"
                >×</Link
            >
        </header>

        <div class="space-y-4 px-6 pt-1 pb-5">
            <template v-if="!picking">
                <p
                    v-for="message in errors"
                    :key="message"
                    class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    role="alert"
                >
                    {{ message }}
                </p>
            </template>
            <section
                class="min-w-0 space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_4px_rgba(16,24,40,0.1)] dark:ring-1 dark:ring-white/10"
            >
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-[16px] font-semibold">Lines</h2>
                        <p
                            class="flex items-center gap-2 text-[13px] text-muted-foreground"
                            data-testid="match-island"
                        >
                            Done
                            <span
                                class="font-semibold text-foreground tabular-nums"
                                >{{ done }} of {{ total }}</span
                            >
                            <span
                                class="h-1.5 w-24 overflow-hidden rounded-full bg-muted"
                                aria-hidden="true"
                                ><span
                                    class="block h-full rounded-full bg-primary transition-[width] duration-500"
                                    :style="{
                                        width: `${total ? Math.round((done / total) * 100) : 0}%`,
                                    }"
                            /></span>
                        </p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <Button
                            v-for="item in tabs"
                            :key="item.value"
                            type="button"
                            variant="outline"
                            class="h-10 rounded-full px-4 font-semibold"
                            :class="
                                tab === item.value &&
                                'border-foreground! bg-foreground! text-background! hover:bg-foreground/90!'
                            "
                            :aria-pressed="tab === item.value"
                            @click="visit({ tab: item.value, page: null })"
                        >
                            {{ item.label }}
                            <span
                                v-if="item.count"
                                class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[12px] font-semibold text-primary-foreground tabular-nums"
                                >{{ item.count }}</span
                            >
                        </Button>
                    </div>
                </div>
                <form
                    role="search"
                    @submit.prevent="visit({ q: search, page: null })"
                >
                    <Input
                        v-model="search"
                        type="search"
                        placeholder="Search name or code"
                        aria-label="Search lines"
                        class="h-10 w-full rounded-[10px] !border-[1px] border-0 border-[#d2d2d7] bg-card text-[15px] dark:border-white/15"
                    />
                </form>
                <EmptyState
                    v-if="lines.length === 0"
                    :title="
                        search
                            ? 'No matches'
                            : tab === 'to_match'
                              ? 'Nothing to match'
                              : 'Nothing here'
                    "
                    :description="
                        search
                            ? 'No matches. Try another name or code.'
                            : tab === 'to_match'
                              ? 'Every line of this list is matched or marked.'
                              : 'No lines in this group.'
                    "
                />
                <!-- Phones: one block per line, so nothing scrolls sideways. -->
                <table
                    v-else
                    class="w-full table-fixed text-[13.5px] max-md:block"
                >
                    <thead
                        class="text-left text-[12.5px] text-muted-foreground max-md:hidden"
                    >
                        <tr>
                            <th class="px-2 py-2 font-medium">Panel's line</th>
                            <th class="px-2 py-2 font-medium">
                                {{
                                    tab === 'to_match'
                                        ? 'Suggested'
                                        : tab === 'matched'
                                          ? 'Matched to'
                                          : 'Marked by'
                                }}
                            </th>
                            <th v-if="can.match" class="w-[20.5rem] px-2 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="max-md:block">
                        <tr
                            v-for="line in lines"
                            :key="line.key"
                            class="border-t border-border/60 max-md:grid max-md:gap-2 max-md:py-3"
                            data-testid="match-line"
                        >
                            <td :class="cell">
                                <span class="font-semibold wrap-anywhere">{{
                                    line.name
                                }}</span>
                                <span
                                    class="block text-[12.5px] wrap-anywhere text-muted-foreground"
                                    >{{ facts(line).join(' · ') }}</span
                                >
                            </td>
                            <td :class="cell">
                                <template v-if="line.medicine">
                                    <span class="wrap-anywhere">{{
                                        label(line.medicine)
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ line.medicine.code }} · by
                                        {{ line.matchedBy }}</span
                                    >
                                </template>
                                <template v-else-if="tab === 'not_medicine'">
                                    {{ line.matchedBy }}
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >It gives no warning.</span
                                    >
                                </template>
                                <template v-else>
                                    <span class="wrap-anywhere">{{
                                        line.suggestions[0]
                                            ? label(line.suggestions[0])
                                            : 'No suggestion'
                                    }}</span>
                                    <button
                                        v-if="
                                            can.match &&
                                            line.suggestions.length > 0
                                        "
                                        type="button"
                                        class="block py-0.5 text-left text-[12.5px] font-medium text-primary hover:underline max-lg:min-h-11"
                                        :aria-label="`Find our medicine for ${line.name}`"
                                        @click="pick(line)"
                                    >
                                        Find our medicine{{
                                            line.suggestions.length > 1
                                                ? ` · ${line.suggestions.length} suggested`
                                                : ''
                                        }}
                                    </button>
                                </template>
                            </td>
                            <td v-if="can.match" :class="cell">
                                <div
                                    class="flex flex-wrap gap-2 md:justify-end"
                                >
                                    <Button
                                        v-if="
                                            tab === 'to_match' &&
                                            line.suggestions[0]
                                        "
                                        type="button"
                                        :class="rowButton"
                                        :aria-label="`Match ${line.name}`"
                                        :disabled="busy !== null"
                                        @click="
                                            save(
                                                line,
                                                'medicine',
                                                line.suggestions[0],
                                            )
                                        "
                                        >Match</Button
                                    >
                                    <Button
                                        v-else
                                        type="button"
                                        variant="outline"
                                        :class="rowButton"
                                        :disabled="busy !== null"
                                        @click="pick(line)"
                                        >{{
                                            line.medicine
                                                ? 'Change to'
                                                : 'Find our medicine'
                                        }}</Button
                                    >
                                    <Button
                                        v-if="tab !== 'not_medicine'"
                                        type="button"
                                        variant="outline"
                                        :class="rowButton"
                                        :disabled="busy !== null"
                                        @click="save(line, 'not_medicine')"
                                        >Not a medicine</Button
                                    >
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <CompactPagination
                    v-if="pagination.pages > 1"
                    :current-page="pagination.page"
                    :last-page="pagination.pages"
                    :total="pagination.total"
                    @change="(p: number) => visit({ page: p })"
                />
            </section>
        </div>

        <footer
            class="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-card px-6 py-4"
        >
            <Button as-child class="h-11 rounded-full px-6 font-semibold"
                ><Link :href="url">Done</Link></Button
            >
        </footer>

        <Dialog
            :open="picking !== null"
            @update:open="!$event && busy === null && (picking = null)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[640px]"
                v-if="picking"
                data-testid="match-pane"
            >
                <DialogTitle>{{
                    picking.medicine ? 'Change to' : 'Find our medicine'
                }}</DialogTitle>
                <ConfirmHero
                    label="Panel line"
                    :value="picking.name"
                    :detail="
                        picking.medicine
                            ? `${list.panel} · matched by ${picking.matchedBy}`
                            : list.panel
                    "
                />
                <div class="form-panel">
                    <DialogDescription
                        >{{ picking.name }} ·
                        {{ facts(picking).join(' · ') }}</DialogDescription
                    >
                    <p
                        v-for="message in errors"
                        :key="message"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                        role="alert"
                    >
                        {{ message }}
                    </p>
                    <p
                        v-if="picking.medicine"
                        class="rounded-[14px] bg-muted/60 px-3 py-2 text-[13.5px]"
                    >
                        Matched to
                        <span class="font-semibold">{{
                            label(picking.medicine)
                        }}</span>
                        · {{ picking.medicine.code }} · by
                        {{ picking.matchedBy }}
                    </p>
                    <div
                        v-if="picking.suggestions.length > 0"
                        class="grid gap-2"
                    >
                        <h3 class="text-[13px] font-semibold">Suggested</h3>
                        <button
                            v-for="s in picking.suggestions"
                            :key="s.id"
                            type="button"
                            class="flex min-h-11 items-center gap-3 rounded-[14px] bg-muted/50 px-3 py-2 text-left text-[13.5px] hover:bg-primary/10 disabled:opacity-60"
                            :disabled="busy !== null"
                            data-testid="suggestion"
                            @click="save(picking, 'medicine', s)"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="font-medium wrap-anywhere">{{
                                    label(s)
                                }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ s.code }}</span
                                >
                            </span>
                            <span class="shrink-0 font-semibold text-primary"
                                >Match</span
                            >
                        </button>
                    </div>
                    <div class="grid gap-2" data-testid="medicine-picker">
                        <label class="grid gap-1 text-[13px] font-medium">
                            <span>Search our medicines</span>
                            <Input
                                v-model="term"
                                type="search"
                                placeholder="Type our medicine's name or code"
                                class="h-11 w-full rounded-[10px] !border-[1px] border-0 border-[#d2d2d7] bg-card px-3 text-[15px] font-normal dark:border-white/15"
                                @input="find"
                            />
                        </label>
                        <p
                            v-if="results.length === 0"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            {{
                                term.trim().length < 2
                                    ? 'Type at least 2 letters.'
                                    : searching
                                      ? 'Searching…'
                                      : 'No matches. Try another name or code.'
                            }}
                        </p>
                        <div v-else class="max-h-72 overflow-y-auto">
                            <button
                                v-for="m in results"
                                :key="m.id"
                                type="button"
                                class="flex min-h-11 w-full items-center gap-3 rounded-[14px] px-3 py-2 text-left text-[13.5px] hover:bg-muted focus-visible:bg-muted focus-visible:outline-none disabled:opacity-60"
                                :disabled="busy !== null"
                                @click="save(picking, 'medicine', m)"
                            >
                                <span class="min-w-0 flex-1">
                                    <span class="font-medium wrap-anywhere">{{
                                        label(m)
                                    }}</span>
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >{{ m.code }}</span
                                    >
                                </span>
                                <span
                                    class="shrink-0 font-semibold text-primary"
                                    >Match</span
                                >
                            </button>
                        </div>
                    </div>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="busy !== null"
                        @click="picking = null"
                        >Cancel</Button
                    >
                </div></DialogContent
            >
        </Dialog>
    </main>
</template>

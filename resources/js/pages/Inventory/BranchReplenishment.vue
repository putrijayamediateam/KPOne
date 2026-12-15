<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown, Info, Search } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';
import { CompactPagination } from '@/components/ui/pagination';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { trimQuantity } from '@/lib/supplier-terms';

type Row = {
    key: string;
    skuPublicId: string;
    skuCode: string;
    itemName: string;
    stockUnit: string;
    to: {
        branch: string;
        location: string;
        locationPublicId: string;
        // Null without the all-branches stock permission (own-branch rule, 15 Dec 2026).
        onHand: string | null;
        reorderLevel: string | null;
        maxLevel: string | null;
        onOrder: string | null;
        incoming: string | null;
        need: string;
    };
    from: {
        location: string;
        locationPublicId: string;
        usable: string;
        target: string;
        sending: string;
        alreadySuggested: string;
        spare: string;
    };
    suggestedQuantity: string;
};

const props = defineProps<{
    suggestions: {
        branchName: string;
        expectedBranchId: number;
        canRequest: boolean;
        filters: { q: string };
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();

const q = ref(props.suggestions.filters.q);
const visit = (page = 1) =>
    router.get(
        '/inventory/branch-replenishment',
        { q: q.value || undefined, page },
        { preserveScroll: true },
    );

// CL3 (Daniel): a whole word unit reads in the plural for any amount other than exactly one ("0 capsules",
// "200 capsules", "1 capsule"); short or mixed units such as "ml" are shown as stored.
const pluralUnit = (amount: string, unit: string) => {
    if (amount === '1' || !/^[a-z]{3,}$/i.test(unit) || /s$/i.test(unit)) {
        return unit;
    }

    return /(x|ch|sh)$/i.test(unit) ? `${unit}es` : `${unit}s`;
};
const quantity = (value: string | null, unit: string) => {
    const amount = trimQuantity(value ?? '0');

    return `${amount} ${pluralUnit(amount, unit)}`;
};

// Port to the demo: a branch filter row (browser state only) and a chevron that opens one suggestion's detail.
const branchFilter = ref<string | null>(null);
const branchNames = computed(() => [
    ...new Set(props.suggestions.rows.map((row) => row.to.branch)),
]);
const visibleRows = computed(() =>
    branchFilter.value === null
        ? props.suggestions.rows
        : props.suggestions.rows.filter(
              (row) => row.to.branch === branchFilter.value,
          ),
);
const methodOpen = ref(false);
const oneBranchHint = 'Tick suggestions for one branch at a time.';
// One string so Prettier keeps the method sentence whole.
const methodText =
    'Their need is what brings them up to their maximum (or reorder level). What we can spare is our usable stock above our own level, less what is already waiting to be sent. The suggestion is the smaller of the two, in whole units.';
const branchCount = (name: string | null) =>
    name === null
        ? props.suggestions.rows.length
        : props.suggestions.rows.filter((row) => row.to.branch === name).length;
const openKeys = ref<string[]>([]);
const toggleOpen = (key: string) => {
    openKeys.value = openKeys.value.includes(key)
        ? openKeys.value.filter((k) => k !== key)
        : [...openKeys.value, key];
};

// Tick suggestions that go from one of our locations to one of theirs, then check and send them as a stock request.
const ticked = ref<string[]>([]);
const tickedRows = computed(() =>
    props.suggestions.rows.filter((row) => ticked.value.includes(row.key)),
);
const oneDestination = computed(
    () =>
        new Set(tickedRows.value.map((row) => row.to.locationPublicId)).size <=
        1,
);
const onePair = computed(
    () =>
        new Set(
            tickedRows.value.map(
                (row) =>
                    `${row.from.locationPublicId}>${row.to.locationPublicId}`,
            ),
        ).size <= 1,
);

const sendOpen = ref(false);
const busy = ref(false);
const sendErrors = ref<Record<string, string>>({});
const draft = reactive<{
    from: string;
    fromName: string;
    to: string;
    toName: string;
    lines: {
        sku: string;
        label: string;
        unit: string;
        quantity: string;
        suggested: string;
        spare: string;
    }[];
}>({ from: '', fromName: '', to: '', toName: '', lines: [] });

// CL3: the side card's − / + set the quantity the request sheet starts with, in whole units between 1 and what this
// branch can spare. The sheet stays editable and the server still checks every quantity.
const sideQuantities = ref<Record<string, number>>({});
const wholeUnits = (value: string): number | null =>
    /^\d+(\.0+)?$/.test(value) ? Number(value.split('.')[0]) : null;
const sideQuantity = (row: Row): string =>
    sideQuantities.value[row.key] === undefined
        ? trimQuantity(row.suggestedQuantity)
        : String(sideQuantities.value[row.key]);
const stepLimits = (row: Row) => {
    const suggested = wholeUnits(row.suggestedQuantity);
    const spare = Math.floor(Number(row.from.spare));

    return suggested === null
        ? null
        : { start: suggested, max: Math.max(spare, 1) };
};
const step = (row: Row, by: 1 | -1) => {
    const limits = stepLimits(row);

    if (!limits) {
        return;
    }

    const current = sideQuantities.value[row.key] ?? limits.start;
    sideQuantities.value[row.key] = Math.min(
        limits.max,
        Math.max(1, current + by),
    );
};
const requestThese = () => {
    if (!tickedRows.value.length || !onePair.value) {
        return;
    }

    const first = tickedRows.value[0];
    draft.from = first.from.locationPublicId;
    draft.fromName = first.from.location;
    draft.to = first.to.locationPublicId;
    draft.toName = `${first.to.branch} · ${first.to.location}`;
    draft.lines = tickedRows.value.map((row) => ({
        sku: row.skuPublicId,
        label: `${row.skuCode} · ${row.itemName}`,
        unit: row.stockUnit,
        quantity: sideQuantity(row),
        suggested: trimQuantity(row.suggestedQuantity),
        spare: trimQuantity(row.from.spare),
    }));
    sendErrors.value = {};
    localErrors.value = {};
    // STK-39: a new key for each request sheet; a retry from the same sheet reuses it.
    sendKey.value = crypto.randomUUID();
    sendOpen.value = true;
};

// Checked here first so the person sees why at once; the server checks the same and decides.
const localErrors = ref<Record<string, string>>({});
const sendKey = ref(crypto.randomUUID());
const checkLines = (): boolean => {
    localErrors.value = {};
    draft.lines.forEach((line, index) => {
        const value = line.quantity.trim();

        if (!/^\d{1,12}(\.\d{1,3})?$/.test(value) || Number(value) <= 0) {
            localErrors.value[`lines.${index}.quantity`] =
                'Enter a quantity above 0.';
        } else if (Number(value) > Number(line.spare)) {
            localErrors.value[`lines.${index}.quantity`] =
                `This branch can spare ${line.spare}. Lower the quantity.`;
        }
    });

    return Object.keys(localErrors.value).length === 0;
};
const lineError = (index: number): string | undefined =>
    localErrors.value[`lines.${index}.quantity`] ??
    sendErrors.value[`lines.${index}.quantity`];

const sendRequest = () => {
    sendErrors.value = {};

    if (!checkLines()) {
        return;
    }

    router.post(
        '/inventory/stock-requests',
        {
            expected_branch_id: props.suggestions.expectedBranchId,
            source_location_public_id: draft.from,
            destination_location_public_id: draft.to,
            lines: draft.lines.map((line) => ({
                sku_public_id: line.sku,
                quantity: line.quantity.trim(),
            })),
            from: 'branch-replenishment',
            retry_key: sendKey.value,
        },
        {
            onStart: () => (busy.value = true),
            onFinish: () => (busy.value = false),
            onSuccess: () => {
                sendOpen.value = false;
                ticked.value = [];
            },
            onError: (bag) => {
                sendErrors.value = bag as Record<string, string>;
            },
        },
    );
};
// Any refusal that is not about one line's quantity shows once under the list.
const generalError = computed(
    () =>
        Object.entries(sendErrors.value).find(
            ([key]) => !/^lines\.\d+\.quantity$/.test(key),
        )?.[1],
);
</script>

<template>
    <Head title="Stock other branches need" />
    <main
        class="flex w-full min-w-0 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
        data-testid="replenishment-layout"
    >
        <!-- Page 49 (owner pick C, 8 Dec 2026); Menu 2 (15 Dec 2026): a second-row tab of Transfer stock. -->
        <PageHeader
            title="Stock movement"
            :description="suggestions.branchName"
        >
        </PageHeader>
        <InventoryHubTabs
            hub="movement"
            current="transfer"
            sub="replenishment"
        />

        <!-- Page 49 (owner pick B, 9 Dec 2026): one slim blue card holds the branch pills, search, method, the counts
             line and Request these; one line a medicine below, the whole row opens its details. -->
        <section
            class="flex flex-col gap-2 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-2.5 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
            aria-label="Summary"
            data-testid="replenishment-hero"
        >
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="visit()"
            >
                <div
                    v-if="branchNames.length"
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-[3px]"
                    role="group"
                    aria-label="Branch"
                    data-testid="replenishment-branches"
                >
                    <SlidingPill />
                    <button
                        v-for="name in [null, ...branchNames]"
                        :key="name ?? 'all'"
                        type="button"
                        :aria-pressed="branchFilter === name"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3 text-[12.5px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7"
                        :class="
                            branchFilter === name
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        @click="branchFilter = name"
                    >
                        {{ name ?? 'All branches' }}
                        <span
                            class="inline-flex min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[11px] font-semibold text-primary-foreground tabular-nums"
                            >{{ branchCount(name) }}</span
                        >
                    </button>
                </div>
                <div class="relative min-w-[14rem] flex-1">
                    <label class="sr-only" for="replenishment-search"
                        >Search medicine, branch or location</label
                    >
                    <Search
                        class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                        aria-hidden="true"
                    />
                    <Input
                        id="replenishment-search"
                        v-model="q"
                        type="search"
                        maxlength="100"
                        placeholder="Search medicine, branch or location"
                        class="h-11 rounded-full bg-background pl-10 lg:h-8"
                    />
                </div>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-full px-3 text-[12.5px] whitespace-nowrap text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    :aria-expanded="methodOpen"
                    aria-controls="replenishment-method-panel"
                    @click="methodOpen = !methodOpen"
                >
                    <Info class="size-4" aria-hidden="true" />
                    {{ methodOpen ? 'Hide' : "How it's worked out" }}
                </button>
                <Button type="submit" class="sr-only">Search</Button>
            </form>
            <section
                v-show="methodOpen"
                id="replenishment-method-panel"
                class="flex flex-col gap-2 rounded-xl bg-card/70 px-4 py-3 text-[12.5px]"
                aria-label="How it is worked out"
            >
                <p class="leading-relaxed" data-testid="replenishment-method">
                    {{ methodText }}
                </p>
                <p class="text-muted-foreground">
                    Other branches at or below their reorder level, and stock
                    {{ suggestions.branchName }} can spare.
                </p>
                <p class="text-muted-foreground">
                    Nothing is sent from this page.
                </p>
            </section>
            <div
                class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-1"
            >
                <p
                    class="text-[12.5px] text-muted-foreground tabular-nums"
                    data-testid="replenishment-strip"
                >
                    <span
                        :class="
                            suggestions.total > 0
                                ? 'font-medium text-foreground'
                                : ''
                        "
                        >{{ suggestions.total }}
                        {{
                            suggestions.total === 1
                                ? 'suggestion'
                                : 'suggestions'
                        }}</span
                    >
                    · {{ branchNames.length }}
                    {{
                        branchNames.length === 1
                            ? 'branch in need'
                            : 'branches in need'
                    }}<template v-if="suggestions.lastPage > 1">
                        on this page</template
                    >
                </p>
                <div
                    v-if="suggestions.canRequest && suggestions.rows.length"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1"
                    data-testid="replenishment-request-bar"
                >
                    <p class="text-xs text-muted-foreground">
                        <template v-if="!ticked.length"
                            >Tick suggestions to send them in a stock request;
                            it is approved and sent from this branch in
                            Transfers.</template
                        >
                        <template v-else-if="onePair"
                            >{{ ticked.length }} ticked · to
                            {{ tickedRows[0].to.branch }} ·
                            {{ tickedRows[0].to.location }}</template
                        >
                        <template v-else-if="!oneDestination">{{
                            oneBranchHint
                        }}</template>
                        <template v-else
                            >Tick suggestions sent from one of our locations at
                            a time.</template
                        >
                        <template v-if="ticked.length">
                            ·
                            <button
                                type="button"
                                class="ml-1 inline-flex min-h-11 items-center justify-center rounded-full border border-input px-3 text-sm font-medium whitespace-nowrap hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                                data-testid="replenishment-clear"
                                @click="
                                    ticked = [];
                                    sideQuantities = {};
                                "
                            >
                                Clear ticks
                            </button></template
                        >
                    </p>
                    <Button
                        type="button"
                        class="min-h-11 w-full rounded-full px-5 sm:w-auto lg:min-h-8"
                        :disabled="!ticked.length || !onePair"
                        data-testid="replenishment-request-these"
                        @click="requestThese"
                        >Request these<template v-if="ticked.length">
                            ({{ ticked.length }})</template
                        ></Button
                    >
                </div>
            </div>
        </section>

        <section
            class="flex min-w-0 flex-col gap-2 rounded-2xl bg-card px-3.5 pt-3 pb-2.5 shadow-card dark:ring-1 dark:ring-white/5"
            aria-label="Stock other branches need"
        >
            <p
                v-if="suggestions.rows.length === 0"
                class="mx-1 my-2 text-sm text-muted-foreground"
            >
                No other branch needs stock this branch can spare.
            </p>
            <ul
                v-if="suggestions.rows.length"
                class="text-sm"
                aria-label="Stock other branches need"
            >
                <li
                    v-for="row in visibleRows"
                    :key="row.key"
                    class="border-b border-border/60 last:border-b-0"
                >
                    <!-- The whole row opens the details; the tick box, the − / + and the chevron keep their own click. -->
                    <div
                        class="flex cursor-pointer flex-wrap items-center gap-x-2 gap-y-1 px-1 py-1.5 lg:min-h-12"
                        data-testid="replenishment-row"
                        @click="toggleOpen(row.key)"
                    >
                        <component
                            :is="suggestions.canRequest ? 'label' : 'div'"
                            v-if="suggestions.canRequest"
                            class="flex min-h-11 min-w-0 cursor-pointer items-center justify-center px-2.5 lg:min-h-0"
                            data-testid="replenishment-card-header"
                            @click.stop
                        >
                            <input
                                v-model="ticked"
                                type="checkbox"
                                class="size-6 shrink-0 lg:size-4"
                                :value="row.key"
                                :aria-label="`Send ${row.skuCode} to ${row.to.branch}, ${row.to.location}`"
                            />
                        </component>
                        <div class="min-w-0 flex-1">
                            <p
                                class="min-w-0 truncate max-lg:whitespace-normal"
                                :title="`${row.itemName} · ${row.skuCode}`"
                            >
                                <span class="font-medium">{{
                                    row.itemName
                                }}</span
                                ><span
                                    class="ml-1.5 text-xs text-muted-foreground"
                                    >{{ row.skuCode }}</span
                                >
                            </p>
                            <p
                                class="text-[13px] text-muted-foreground tabular-nums"
                                data-testid="replenishment-line"
                            >
                                {{ row.from.location }} →
                                <span class="font-medium text-foreground">{{
                                    row.to.branch
                                }}</span>
                                · {{ row.to.location }} · they need
                                {{ quantity(row.to.need, row.stockUnit) }} · we
                                can spare
                                {{ quantity(row.from.spare, row.stockUnit) }}
                            </p>
                        </div>
                        <!-- On a phone the amount takes its own line under the name. -->
                        <div
                            class="flex shrink-0 max-sm:order-last max-sm:w-full sm:justify-end"
                            :class="
                                suggestions.canRequest ? 'max-sm:pl-[52px]' : ''
                            "
                            @click.stop
                        >
                            <span
                                v-if="
                                    ticked.includes(row.key) && stepLimits(row)
                                "
                                class="flex shrink-0 items-center gap-1"
                                data-testid="replenishment-stepper"
                            >
                                <button
                                    type="button"
                                    class="inline-flex size-11 items-center justify-center rounded-full border border-input text-base font-semibold hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 lg:size-8"
                                    :aria-label="`One less ${row.skuCode}`"
                                    :disabled="sideQuantity(row) === '1'"
                                    @click="step(row, -1)"
                                >
                                    −
                                </button>
                                <span
                                    class="min-w-9 text-center font-semibold tabular-nums"
                                    aria-live="polite"
                                    :title="
                                        sideQuantity(row) !==
                                        trimQuantity(row.suggestedQuantity)
                                            ? `Changed from ${trimQuantity(row.suggestedQuantity)}`
                                            : undefined
                                    "
                                    :data-testid="
                                        sideQuantity(row) !==
                                        trimQuantity(row.suggestedQuantity)
                                            ? 'replenishment-changed'
                                            : undefined
                                    "
                                    >{{ sideQuantity(row) }}</span
                                >
                                <button
                                    type="button"
                                    class="inline-flex size-11 items-center justify-center rounded-full border border-input text-base font-semibold hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 lg:size-8"
                                    :aria-label="`One more ${row.skuCode}`"
                                    :disabled="
                                        Number(sideQuantity(row)) >=
                                        (stepLimits(row)?.max ?? 0)
                                    "
                                    @click="step(row, 1)"
                                >
                                    +
                                </button>
                            </span>
                            <span
                                v-else
                                class="font-semibold whitespace-nowrap tabular-nums"
                                >{{
                                    quantity(
                                        row.suggestedQuantity,
                                        row.stockUnit,
                                    )
                                }}</span
                            >
                        </div>
                        <button
                            type="button"
                            class="flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-8"
                            :aria-expanded="openKeys.includes(row.key)"
                            :aria-label="`Details for ${row.skuCode}`"
                            @click.stop="toggleOpen(row.key)"
                        >
                            <ChevronDown
                                class="size-4 transition-transform"
                                :class="{
                                    'rotate-180': openKeys.includes(row.key),
                                }"
                                aria-hidden="true"
                            />
                        </button>
                    </div>
                    <div
                        v-if="openKeys.includes(row.key)"
                        class="grid gap-3 px-1 pb-2.5 text-sm md:grid-cols-2"
                    >
                        <section
                            class="min-w-0 rounded-[10px] bg-card-quiet p-3"
                            :aria-label="`${row.to.branch} needs`"
                        >
                            <h3 class="font-medium">
                                {{ row.to.branch }} needs
                            </h3>
                            <dl
                                class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1 min-[480px]:grid-cols-3"
                            >
                                <!-- Own-branch rule (owner, 15 Dec 2026): another branch's figures only with the all-branches stock permission. -->
                                <template v-if="row.to.onHand !== null">
                                    <div>
                                        <dt
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            On hand
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{
                                                quantity(
                                                    row.to.onHand,
                                                    row.stockUnit,
                                                )
                                            }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            Reorder level
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{
                                                quantity(
                                                    row.to.reorderLevel,
                                                    row.stockUnit,
                                                )
                                            }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            Maximum
                                        </dt>
                                        <dd
                                            v-if="row.to.maxLevel !== null"
                                            class="tabular-nums"
                                        >
                                            {{
                                                quantity(
                                                    row.to.maxLevel,
                                                    row.stockUnit,
                                                )
                                            }}
                                        </dd>
                                        <dd
                                            v-else
                                            class="text-muted-foreground"
                                        >
                                            Not set
                                        </dd>
                                    </div>
                                    <div>
                                        <dt
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            On order
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{
                                                quantity(
                                                    row.to.onOrder,
                                                    row.stockUnit,
                                                )
                                            }}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt
                                            class="text-[12.5px] text-muted-foreground"
                                        >
                                            Incoming
                                        </dt>
                                        <dd class="tabular-nums">
                                            {{
                                                quantity(
                                                    row.to.incoming,
                                                    row.stockUnit,
                                                )
                                            }}
                                        </dd>
                                    </div>
                                </template>
                                <div>
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        Need
                                    </dt>
                                    <dd class="font-medium tabular-nums">
                                        {{
                                            quantity(row.to.need, row.stockUnit)
                                        }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                        <section
                            class="min-w-0 rounded-[10px] bg-card-quiet p-3"
                            :aria-label="`${row.from.location} can spare`"
                        >
                            <h3 class="font-medium">
                                {{ row.from.location }} can spare
                            </h3>
                            <dl
                                class="mt-1 grid grid-cols-2 gap-x-4 gap-y-1 min-[480px]:grid-cols-3"
                            >
                                <div>
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        Usable
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(
                                                row.from.usable,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        Our own level
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(
                                                row.from.target,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div>
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        Waiting to be sent
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(
                                                row.from.sending,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                </div>
                                <div
                                    v-if="row.from.alreadySuggested !== '0.000'"
                                >
                                    <dt
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        Already suggested
                                    </dt>
                                    <dd class="tabular-nums">
                                        {{
                                            quantity(
                                                row.from.alreadySuggested,
                                                row.stockUnit,
                                            )
                                        }}
                                    </dd>
                                </div>
                            </dl>
                        </section>
                    </div>
                </li>
            </ul>
            <CompactPagination
                v-if="suggestions.lastPage > 1"
                :current-page="suggestions.page"
                :last-page="suggestions.lastPage"
                :total="suggestions.total"
                @change="(page) => visit(page)"
            />
        </section>
        <Dialog v-model:open="sendOpen">
            <DialogContent
                class="max-h-[90vh] overflow-x-hidden overflow-y-auto sm:max-w-3xl"
            >
                <DialogHeader>
                    <DialogTitle class="flex flex-wrap items-center gap-2"
                        >New stock request<span
                            class="rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                            >Draft</span
                        ></DialogTitle
                    >
                    <DialogDescription
                        >From {{ draft.fromName }} to {{ draft.toName }}. It is
                        approved and sent from this branch in Transfers, and
                        received by
                        {{ draft.toName.split(' · ')[0] }}.</DialogDescription
                    >
                </DialogHeader>
                <form
                    class="min-w-0 space-y-3"
                    novalidate
                    @submit.prevent="sendRequest"
                >
                    <section
                        class="space-y-2 rounded-[14px] border bg-card p-4"
                        aria-labelledby="stock-request-where"
                    >
                        <h3
                            id="stock-request-where"
                            class="text-[15px] font-semibold"
                        >
                            Request
                        </h3>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="space-y-1">
                                <p class="text-[12.5px] font-medium">From</p>
                                <p
                                    class="flex min-h-11 items-center rounded-[14px] bg-muted px-3"
                                >
                                    {{ draft.fromName }}
                                </p>
                            </div>
                            <div class="space-y-1">
                                <p class="text-[12.5px] font-medium">Into</p>
                                <p
                                    class="flex min-h-11 items-center rounded-[14px] bg-muted px-3"
                                >
                                    {{ draft.toName }}
                                </p>
                            </div>
                        </div>
                    </section>
                    <section
                        class="space-y-2 rounded-[14px] border bg-card p-4"
                        aria-labelledby="stock-request-items"
                    >
                        <h3
                            id="stock-request-items"
                            class="text-[15px] font-semibold"
                        >
                            Items
                        </h3>
                        <ul class="space-y-2" aria-label="Lines">
                            <li
                                v-for="(line, index) in draft.lines"
                                :key="line.sku"
                                class="min-w-0"
                            >
                                <label
                                    class="grid gap-2 text-[13px] font-medium"
                                    >{{ line.label }} ({{ line.unit }})
                                    <Input
                                        v-model="line.quantity"
                                        inputmode="decimal"
                                        class="h-11 lg:h-9"
                                        :aria-describedby="`line-${index}-cap line-${index}-error`"
                                        :aria-invalid="
                                            lineError(index) ? true : undefined
                                        "
                                    />
                                </label>
                                <p
                                    :id="`line-${index}-cap`"
                                    class="mt-1 text-[12.5px] text-muted-foreground"
                                >
                                    Suggested {{ line.suggested }}
                                    {{ line.unit }}. This branch can spare
                                    {{ line.spare }}.
                                </p>
                                <InputError
                                    :id="`line-${index}-error`"
                                    :message="lineError(index)"
                                />
                            </li>
                        </ul>
                    </section>
                    <InputError :message="generalError" />
                    <div
                        class="sticky bottom-0 -mx-6 -mb-6 flex flex-col-reverse gap-2 border-t bg-popover px-6 py-3 sm:flex-row sm:justify-end [&>button]:min-h-11 max-sm:[&>button]:w-full"
                    >
                        <Button
                            type="button"
                            variant="secondary"
                            class="min-h-11 rounded-full border-0 bg-muted hover:bg-muted/70 lg:min-h-9"
                            @click="sendOpen = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="min-h-11 rounded-full lg:min-h-9"
                            :disabled="busy"
                            >Send request</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </main>
</template>

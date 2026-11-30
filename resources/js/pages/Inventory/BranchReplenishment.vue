<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import InputError from '@/components/InputError.vue';
import { ActionLink } from '@/components/ui/action-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { CompactPagination } from '@/components/ui/pagination';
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
        onHand: string;
        reorderLevel: string;
        maxLevel: string | null;
        onOrder: string;
        incoming: string;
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
const quantity = (value: string, unit: string) => {
    const amount = trimQuantity(value);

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
        class="grid w-full min-w-0 content-start items-start gap-x-4 gap-y-3.5 px-4 py-4 text-sm lg:grid-cols-[minmax(0,1fr)_320px] lg:px-5 [&>*]:min-w-0 [&>*]:lg:col-start-1"
        data-testid="replenishment-layout"
    >
        <header
            class="flex flex-wrap items-center gap-x-2 gap-y-2 border-b border-border pb-3 lg:col-span-2"
        >
            <BackLink href="/inventory" label="Inventory" />
            <span aria-hidden="true" class="text-muted-foreground">/</span>
            <span class="text-[13px] font-semibold"
                >Stock other branches need</span
            >
            <Button
                v-if="suggestions.canRequest && suggestions.rows.length"
                type="button"
                class="ms-auto min-h-11 max-lg:hidden lg:min-h-9"
                :disabled="!ticked.length || !onePair"
                data-testid="replenishment-request-these"
                @click="requestThese"
                >Request these</Button
            >
        </header>
        <aside
            v-if="suggestions.canRequest && suggestions.rows.length"
            class="flex flex-col gap-3 rounded-xl bg-card p-4 shadow-card lg:col-start-2! lg:row-span-2 lg:row-start-2"
            data-testid="replenishment-request-bar"
            aria-label="New stock request"
        >
            <h2 class="text-[17px] font-semibold tracking-tight">
                New stock request
            </h2>
            <p class="min-w-0 text-sm">
                <template v-if="!ticked.length"
                    >Tick suggestions to send them in a stock request.</template
                >
                <template v-else-if="onePair"
                    >{{ ticked.length }}
                    {{ ticked.length === 1 ? 'suggestion' : 'suggestions' }}
                    ticked.</template
                >
                <template v-else-if="!oneDestination"
                    >Tick suggestions for one branch at a time.</template
                >
                <template v-else
                    >Tick suggestions sent from one of our locations at a
                    time.</template
                >
            </p>
            <ul
                v-if="tickedRows.length"
                class="flex flex-col divide-y divide-border"
            >
                <li
                    v-for="row in tickedRows"
                    :key="`ticked-${row.key}`"
                    class="flex min-h-11 items-center justify-between gap-3 py-1.5"
                >
                    <span class="min-w-0 flex-1 break-words"
                        >{{ row.skuCode }} · {{ row.itemName }}</span
                    >
                    <span
                        v-if="stepLimits(row)"
                        class="flex shrink-0 items-center gap-1"
                        data-testid="replenishment-stepper"
                    >
                        <button
                            type="button"
                            class="inline-flex size-11 items-center justify-center rounded-full border border-input text-base font-semibold hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 lg:size-9"
                            :aria-label="`One less ${row.skuCode}`"
                            :disabled="sideQuantity(row) === '1'"
                            @click="step(row, -1)"
                        >
                            −
                        </button>
                        <span
                            class="flex min-w-10 flex-col items-center text-center"
                            aria-live="polite"
                            ><span class="font-semibold tabular-nums">{{
                                sideQuantity(row)
                            }}</span
                            ><span
                                v-if="
                                    sideQuantity(row) !==
                                    trimQuantity(row.suggestedQuantity)
                                "
                                class="text-[12px] whitespace-nowrap text-muted-foreground"
                                data-testid="replenishment-changed"
                                >{{
                                    `Changed from ${trimQuantity(row.suggestedQuantity)}`
                                }}</span
                            ></span
                        >
                        <button
                            type="button"
                            class="inline-flex size-11 items-center justify-center rounded-full border border-input text-base font-semibold hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 lg:size-9"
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
                            quantity(row.suggestedQuantity, row.stockUnit)
                        }}</span
                    >
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                Press <strong>Request these</strong> at the top. It is approved
                and sent from this branch in Transfers, and received by the
                other branch.
            </p>
            <Button
                type="button"
                variant="secondary"
                :disabled="!ticked.length"
                class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                data-testid="replenishment-clear"
                @click="
                    ticked = [];
                    sideQuantities = {};
                "
                >Clear ticks</Button
            >
            <nav
                class="flex flex-col gap-1 border-t border-border pt-3"
                aria-label="Related"
                data-testid="replenishment-related"
            >
                <h3 class="text-[13px] font-semibold text-muted-foreground">
                    Related
                </h3>
                <ActionLink
                    href="/inventory"
                    variant="secondary"
                    class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                    >Inventory operations</ActionLink
                >
                <ActionLink
                    href="/inventory/reorder-suggestions"
                    variant="secondary"
                    class="min-h-11 rounded-full border-0 bg-muted hover:bg-accent lg:min-h-10"
                    >Reorder suggestions</ActionLink
                >
            </nav>
        </aside>

        <section
            class="flex flex-col gap-3 rounded-xl bg-card px-5 py-4 shadow-card"
            aria-labelledby="replenishment-title"
        >
            <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <h1
                    id="replenishment-title"
                    class="text-[17px] font-semibold tracking-tight"
                >
                    Stock other branches need
                </h1>
                <span class="text-[12.5px] text-muted-foreground">{{
                    `What ${suggestions.branchName} can spare${branchNames.length ? ` for ${branchNames.join(' and ')}` : ''}`
                }}</span>
            </div>
            <p class="sr-only">
                {{
                    `${suggestions.branchName} · Other branches at or below their reorder level, and stock this branch can spare. Nothing is sent from this page.`
                }}
            </p>
            <p
                class="text-[12.5px] text-muted-foreground"
                data-testid="replenishment-method"
            >
                Their need is what brings them up to their maximum (or reorder
                level). What we can spare is our usable stock above our own
                level, less what is already waiting to be sent. The suggestion
                is the smaller of the two, in whole units.
            </p>
            <form
                class="flex flex-wrap items-center gap-2"
                role="search"
                @submit.prevent="visit()"
            >
                <label class="min-w-0 basis-full sm:flex-1 sm:basis-auto"
                    ><span class="sr-only"
                        >Search SKU, item, branch or location</span
                    >
                    <Input
                        v-model="q"
                        maxlength="100"
                        placeholder="Search SKU, item, branch or location"
                        class="h-11 border-0 bg-muted lg:h-10"
                    />
                </label>
                <div
                    class="flex flex-wrap items-center gap-1.5"
                    role="group"
                    aria-label="Branch"
                    data-testid="replenishment-branches"
                >
                    <button
                        v-for="name in [null, ...branchNames]"
                        :key="name ?? 'all'"
                        type="button"
                        :aria-pressed="branchFilter === name"
                        class="min-h-11 rounded-full px-3.5 text-[13px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-10"
                        :class="
                            branchFilter === name
                                ? 'bg-card font-semibold text-foreground shadow-[inset_0_0_0_1.5px_currentColor]'
                                : 'bg-muted text-foreground/80 hover:bg-accent'
                        "
                        @click="branchFilter = name"
                    >
                        {{ name ?? 'All branches' }}
                    </button>
                </div>
                <Button type="submit" variant="outline" class="sr-only"
                    >Search</Button
                >
            </form>
            <p
                v-if="suggestions.rows.length === 0"
                class="rounded-xl bg-card p-6 text-center text-sm text-muted-foreground shadow-card"
            >
                No other branch needs stock this branch can spare.
            </p>
            <ul
                v-else
                class="divide-y divide-border"
                aria-label="Stock other branches need"
            >
                <li
                    v-for="row in visibleRows"
                    :key="row.key"
                    class="space-y-3 px-2 py-2.5"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-2"
                    >
                        <component
                            :is="suggestions.canRequest ? 'label' : 'div'"
                            class="flex min-h-11 min-w-0 cursor-pointer items-start gap-3 lg:min-h-0"
                            data-testid="replenishment-card-header"
                        >
                            <input
                                v-if="suggestions.canRequest"
                                v-model="ticked"
                                type="checkbox"
                                class="mt-0.5 size-6 shrink-0 lg:size-4"
                                :value="row.key"
                                :aria-label="`Send ${row.skuCode} to ${row.to.branch}, ${row.to.location}`"
                            />
                            <span class="min-w-0">
                                <span class="block font-medium break-words">
                                    {{ row.skuCode }} · {{ row.itemName }}
                                </span>
                                <span
                                    class="block text-sm text-muted-foreground"
                                >
                                    From {{ row.from.location }} to
                                    {{ row.to.branch }} · {{ row.to.location }}
                                </span>
                            </span>
                        </component>
                        <div class="flex items-center gap-4 sm:text-right">
                            <span
                                class="rounded-full bg-info-wash px-2.5 py-0.5 text-xs font-semibold text-info"
                                >{{ row.to.branch }}</span
                            >
                            <div>
                                <p
                                    class="text-[15px] font-semibold tabular-nums"
                                >
                                    {{
                                        quantity(
                                            row.suggestedQuantity,
                                            row.stockUnit,
                                        )
                                    }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Suggested to send
                                </p>
                            </div>
                            <button
                                type="button"
                                class="inline-flex size-11 items-center justify-center rounded-full text-muted-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:size-8"
                                :aria-expanded="openKeys.includes(row.key)"
                                :aria-label="`Details for ${row.skuCode}`"
                                @click="toggleOpen(row.key)"
                            >
                                <ChevronDown
                                    class="size-4 transition-transform"
                                    :class="{
                                        'rotate-180': openKeys.includes(
                                            row.key,
                                        ),
                                    }"
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                    </div>
                    <div
                        v-if="openKeys.includes(row.key)"
                        class="grid gap-3 text-sm md:grid-cols-2"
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
                                    <dd v-else class="text-muted-foreground">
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
        </section>
        <CompactPagination
            v-if="suggestions.total > 0"
            :current-page="suggestions.page"
            :last-page="suggestions.lastPage"
            :total="suggestions.total"
            @change="(page) => visit(page)"
        />

        <div
            v-if="suggestions.canRequest && suggestions.rows.length"
            class="sticky bottom-0 -mx-4 border-t border-border bg-background/95 px-4 py-3 backdrop-blur lg:hidden"
        >
            <Button
                type="button"
                class="min-h-11 w-full"
                :disabled="!ticked.length || !onePair"
                data-testid="replenishment-request-these-mobile"
                @click="requestThese"
                >Request these</Button
            >
        </div>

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
                        approved and sent from this branch in Inventory
                        operations, and received by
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

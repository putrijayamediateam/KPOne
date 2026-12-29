<script setup lang="ts">
// Owner, 28 Dec 2026: every price of one medicine, service or the consultation sits here: Self-pay, one for
// every Panel, and the cost price. One price for all branches, no price books. One Edit prices pop-up changes them all.
import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { rmToSen } from '@/lib/money';

export type PriceRow = {
    key: string;
    label: string;
    note?: string | null;
    sen: number | null;
    /** The newest version, sent back on save so nobody overwrites a price they have not seen. */
    version: number;
    later: { sen: number; label: string } | null;
};
export type ItemPriceBook = {
    id: string;
    name: string;
    unit: string;
    billable: boolean;
    checks: string[];
    clinic: PriceRow[];
    margin: number | null;
    panels: PriceRow[];
    history: {
        id: number;
        who: string;
        sen: number;
        starts: string;
        by: string;
        status: 'scheduled' | 'in_use' | 'replaced' | 'not_in_use';
    }[];
    branchId: number;
    today: string;
};

const props = defineProps<{ prices: ItemPriceBook }>();

const rm = (sen: number) => `RM ${(sen / 100).toFixed(2)}`;
const groups = computed(() => [
    {
        key: 'clinic' as const,
        title:
            props.prices.clinic.length > 1 ? 'Self-pay and cost' : 'Self-pay',
        rows: props.prices.clinic,
    },
    {
        key: 'panel' as const,
        title: 'Panel',
        rows: props.prices.panels,
    },
]);
// Every Panel has its own price (owner, 28 Dec 2026).
const missing = computed(() =>
    props.prices.panels
        .filter((row) => row.sen === null)
        .map((row) => row.label),
);
const words = (name: string) =>
    name !== 'no_panel'
        ? WORDS[name]
        : missing.value.length === props.prices.panels.length
          ? 'No Panel price.'
          : `No price for ${missing.value.join(', ')}.`;
const WORDS: Record<string, string> = {
    no_charge: 'No price yet, so it cannot be billed.',
    charge_inactive: 'Switched off for billing.',
    no_self_pay: 'No Self-pay price.',
    below_cost: 'The Self-pay price is lower than the cost price.',
    unit_differs: 'The price is for a different unit from the item.',
    zero_price: 'A price is RM 0.00 (free).',
};

// ---------- edit ----------
const editing = ref(false);
const confirming = ref(false);
const saving = ref(false);
const errors = ref<Record<string, string>>({});
const form = reactive({
    amounts: {} as Record<string, string>,
    every: '',
    date: '',
    billable: true,
});
const fixed = (sen: number | null) =>
    sen === null ? '' : (sen / 100).toFixed(2);
const openEdit = () => {
    errors.value = {};
    form.amounts = Object.fromEntries(
        [...props.prices.clinic, ...props.prices.panels].map((row) => [
            row.key,
            fixed(row.sen),
        ]),
    );
    form.every = '';
    form.date = props.prices.today;
    form.billable = props.prices.billable;
    editing.value = true;
};
watch(
    () => props.prices.id,
    () => (editing.value = false),
);
watch(
    () => form.every,
    (typed) => {
        if (String(typed).trim()) {
            props.prices.panels.forEach(
                (row) => (form.amounts[row.key] = typed),
            );
        }
    },
);
const changed = (rows: PriceRow[]) =>
    rows.filter(
        (row) =>
            String(form.amounts[row.key] ?? '').trim() !== fixed(row.sen) &&
            rmToSen(form.amounts[row.key] ?? '') !== row.sen,
    );
const clinicChanges = computed(() => changed(props.prices.clinic));
const panelChanges = computed(() => changed(props.prices.panels));
const changes = computed(() => [...clinicChanges.value, ...panelChanges.value]);
const switched = computed(
    () =>
        form.billable !== props.prices.billable &&
        !!props.prices.history.length,
);
const later = computed(() => form.date > props.prices.today);
watch(form, () => (errors.value = {}));
const check = () => {
    const found: Record<string, string> = {};

    for (const row of changes.value) {
        const typed = String(form.amounts[row.key] ?? '').trim();

        if (typed === '') {
            found[row.key] = 'Enter an amount. Type 0.00 if this is free.';
        } else if (!/^\d{1,7}(\.\d{1,2})?$/.test(typed)) {
            found[row.key] = 'Enter ringgit and sen, for example 12.50.';
        }
    }

    if (changes.value.length) {
        for (const row of props.prices.panels) {
            if (String(form.amounts[row.key] ?? '').trim() === '') {
                found[row.key] = 'Enter a price for this Panel.';
            }
        }
    }

    if (!form.date || form.date < props.prices.today) {
        found.date = 'Choose today or a later date.';
    }

    errors.value = found;

    if (!Object.keys(found).length) {
        confirming.value = true;
    }
};
const hero = computed(() => {
    const rows = changes.value;
    const one = rows[0];

    if (!one) {
        return {
            label: props.prices.name,
            value: form.billable ? 'Billing on' : 'Billing off',
        };
    }

    return rows.length === 1
        ? {
              label: `${props.prices.name} · ${one.label}`,
              value: rm(rmToSen(form.amounts[one.key]) ?? 0),
              detail:
                  one.sen === null ? 'No price before' : `Now ${rm(one.sen)}`,
          }
        : {
              label: props.prices.name,
              value: `${rows.length} prices`,
              detail:
                  panelChanges.value.length === props.prices.panels.length
                      ? [
                            ...clinicChanges.value.map((row) => row.label),
                            'Every Panel',
                        ].join(' · ')
                      : rows.map((row) => row.label).join(' · '),
          };
});
const confirmText = computed(() =>
    [
        changes.value.length
            ? `${later.value ? 'Starts on the chosen date' : 'Starts now'} at all branches. Bills already built keep their price.`
            : '',
        switched.value
            ? form.billable
                ? 'This item can be billed again.'
                : 'This item can no longer be added to a bill.'
            : '',
    ]
        .filter(Boolean)
        .join(' '),
);
const save = () => {
    saving.value = true;
    router.post(
        `/item-prices/${props.prices.id}`,
        {
            expected_branch_id: props.prices.branchId,
            date: form.date,
            billable: form.billable,
            amounts: changes.value.map((row) => ({
                key: row.key,
                version: row.version,
                sen: rmToSen(form.amounts[row.key]),
            })),
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => (editing.value = false),
            onError: (found: Record<string, string>) => (errors.value = found),
            onFinish: () => {
                saving.value = false;
                confirming.value = false;
            },
        },
    );
};

// ---------- history ----------
const history = ref(false);
const which = ref('');
const people = computed(() => [
    ...new Set(props.prices.history.map((line) => line.who)),
]);
const lines = computed(() =>
    props.prices.history.filter(
        (line) => !which.value || line.who === which.value,
    ),
);
const openHistory = () => {
    which.value = '';
    history.value = true;
};
const STATUS = {
    scheduled: [
        'Starts later',
        'bg-[#e8f0fe] text-[#1a4fa0] dark:bg-[#1a4fa0]/30 dark:text-[#9fc2ff]',
    ],
    in_use: [
        'In use',
        'bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300',
    ],
    replaced: ['Replaced', 'bg-muted text-muted-foreground'],
    not_in_use: ['Not in use', 'bg-muted text-muted-foreground'],
} as const;
const box =
    'h-10 w-full rounded-[10px] border border-[#d2d2d7] bg-card px-3 text-[14px] dark:border-white/15';
</script>

<template>
    <section
        class="@container grid min-w-0 content-start gap-3 rounded-[18px] bg-card p-3.5 shadow-card ring-1 ring-foreground/[0.04]"
        aria-label="Prices"
        data-testid="item-prices"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-base font-bold">
                Prices
                <span class="text-xs font-normal text-muted-foreground"
                    >per {{ prices.unit }}</span
                >
            </h2>
            <div class="flex gap-1.5">
                <Button
                    v-if="prices.history.length"
                    type="button"
                    variant="outline"
                    size="sm"
                    data-action="price-history"
                    @click="openHistory"
                    >Price history</Button
                >
                <Button
                    type="button"
                    size="sm"
                    data-action="edit-prices"
                    @click="openEdit"
                    >Edit prices</Button
                >
            </div>
        </div>
        <ul
            v-if="prices.checks.length"
            class="grid gap-0.5 rounded-[12px] bg-warning-wash px-3 py-2 text-[13px] text-warning-strong"
            data-testid="price-checks"
        >
            <li v-for="name in prices.checks" :key="name">{{ words(name) }}</li>
        </ul>
        <div
            class="grid items-start gap-x-8 gap-y-4 @xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]"
        >
            <div v-for="group in groups" :key="group.key" class="min-w-0">
                <h3
                    class="pb-1 text-[13px] font-semibold text-muted-foreground"
                >
                    {{ group.title }}
                </h3>
                <ul
                    :aria-label="`${group.title} prices`"
                    :class="
                        group.key === 'panel' ? 'gap-x-8 @md:columns-2' : ''
                    "
                >
                    <li
                        v-for="row in group.rows"
                        :key="row.key"
                        class="grid break-inside-avoid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-3 border-t border-black/[0.07] py-2 text-[13.5px] dark:border-white/10"
                    >
                        <span class="min-w-0">
                            <span class="block break-words">{{
                                row.label
                            }}</span>
                            <span
                                v-if="row.note"
                                class="block text-xs text-muted-foreground tabular-nums"
                                >{{ row.note }}</span
                            >
                            <span
                                v-if="row.later"
                                class="block text-xs text-muted-foreground tabular-nums"
                                >{{ rm(row.later.sen) }} from
                                {{ row.later.label }}</span
                            >
                        </span>
                        <span
                            v-if="row.sen !== null"
                            class="text-right text-[15px] font-bold tabular-nums"
                            >{{ rm(row.sen) }}</span
                        >
                        <span
                            v-else
                            class="text-right text-xs font-semibold text-warning-strong"
                            >No price yet</span
                        >
                    </li>
                    <li
                        v-if="group.key === 'clinic' && prices.margin !== null"
                        class="flex items-center justify-between gap-3 border-t border-black/[0.07] py-2 text-[13.5px] dark:border-white/10"
                    >
                        <span>Margin on Self-pay</span
                        ><span
                            class="text-[15px] font-bold tabular-nums"
                            :class="prices.margin < 0 ? 'text-destructive' : ''"
                            >{{ prices.margin }}%</span
                        >
                    </li>
                </ul>
            </div>
        </div>

        <Dialog :open="editing" @update:open="!saving && (editing = $event)">
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto rounded-[22px] p-6 sm:max-w-[760px]"
                data-testid="edit-prices"
            >
                <form class="grid gap-4" @submit.prevent="check">
                    <div>
                        <DialogTitle class="text-[20px] font-bold"
                            >Edit prices</DialogTitle
                        >
                        <DialogDescription class="text-[14px]"
                            >{{ prices.name }} · RM per
                            {{ prices.unit }}</DialogDescription
                        >
                    </div>
                    <p
                        v-if="errors.price"
                        class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                        role="alert"
                    >
                        {{ errors.price }}
                    </p>
                    <div
                        class="grid items-start gap-x-6 gap-y-4 sm:grid-cols-2"
                    >
                        <fieldset
                            v-for="group in groups"
                            :key="group.key"
                            class="grid min-w-0 gap-2"
                        >
                            <legend class="pb-2 text-[14px] font-bold">
                                {{ group.title }}
                            </legend>
                            <div
                                v-if="group.key === 'panel'"
                                class="grid grid-cols-[minmax(0,1fr)_128px] items-center gap-x-3 rounded-[12px] bg-muted/60 py-1.5 pl-3 text-[13.5px]"
                            >
                                <div class="min-w-0">
                                    Same price for every Panel<span
                                        class="block text-xs text-muted-foreground"
                                        >Fills the boxes below</span
                                    >
                                </div>
                                <Input
                                    v-model="form.every"
                                    inputmode="decimal"
                                    autocomplete="off"
                                    placeholder="0.00"
                                    class="text-right tabular-nums"
                                    aria-label="Same price for every Panel in RM"
                                />
                            </div>
                            <div
                                v-for="row in group.rows"
                                :key="row.key"
                                class="grid grid-cols-[minmax(0,1fr)_128px] items-center gap-x-3 text-[13.5px]"
                            >
                                <div class="min-w-0 break-words">
                                    {{ row.label
                                    }}<span
                                        v-if="row.note"
                                        class="block text-xs text-muted-foreground tabular-nums"
                                        >{{ row.note }}</span
                                    >
                                </div>
                                <Input
                                    v-model="form.amounts[row.key]"
                                    inputmode="decimal"
                                    autocomplete="off"
                                    placeholder="0.00"
                                    class="text-right tabular-nums"
                                    :aria-label="`${row.label} in RM`"
                                    :aria-invalid="
                                        errors[row.key] ? 'true' : undefined
                                    "
                                />
                                <span
                                    v-if="errors[row.key]"
                                    class="col-span-2 text-xs text-destructive"
                                    role="alert"
                                    >{{ errors[row.key] }}</span
                                >
                            </div>
                        </fieldset>
                    </div>
                    <div
                        class="grid items-start gap-3 border-t pt-4 sm:grid-cols-2"
                    >
                        <div class="grid min-w-0 gap-1 text-[13px] font-medium">
                            <label for="item-price-date">Starts on *</label>
                            <DateField
                                id="item-price-date"
                                v-model="form.date"
                            />
                            <span
                                v-if="errors.date"
                                class="text-xs font-normal text-destructive"
                                role="alert"
                                >{{ errors.date }}</span
                            >
                        </div>
                    </div>
                    <label
                        v-if="prices.history.length"
                        class="flex min-h-10 items-center gap-2 text-[14px]"
                    >
                        <input
                            v-model="form.billable"
                            type="checkbox"
                            class="size-4 accent-[#006ae0]"
                        />
                        Can be added to a bill
                    </label>
                    <div class="flex justify-end gap-2 border-t pt-4">
                        <Button
                            type="button"
                            variant="outline"
                            class="h-11 rounded-full px-5 font-semibold"
                            @click="editing = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="h-11 rounded-full px-6 font-semibold"
                            :disabled="!changes.length && !switched"
                            >Save prices</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
        <OperationalConfirmDialog
            :open="confirming"
            title="Save these prices?"
            :description="confirmText"
            :hero="hero"
            confirm-label="Save prices"
            processing-label="Saving…"
            :processing="saving"
            @update:open="confirming = $event"
            @confirm="save"
        />

        <Dialog v-model:open="history">
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto rounded-[22px] p-6 sm:max-w-[820px]"
                data-testid="price-history"
            >
                <div class="grid min-w-0 gap-4">
                    <div>
                        <DialogTitle class="text-[20px] font-bold"
                            >Price history</DialogTitle
                        >
                        <DialogDescription class="text-[14px]"
                            >{{ prices.name }} · RM per
                            {{ prices.unit }}</DialogDescription
                        >
                    </div>
                    <label
                        v-if="people.length > 1"
                        class="grid gap-1 text-[13px] font-medium sm:max-w-[280px]"
                        ><span>Show</span>
                        <select v-model="which" :class="box">
                            <option value="">All prices</option>
                            <option v-for="who in people" :key="who">
                                {{ who }}
                            </option>
                        </select></label
                    >
                    <ul class="min-w-0">
                        <li
                            v-for="line in lines"
                            :key="line.id"
                            class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-0.5 border-t border-black/[0.07] py-2.5 text-[13.5px] sm:grid-cols-[minmax(0,1.2fr)_90px_minmax(0,1.6fr)_96px] dark:border-white/10"
                        >
                            <span class="font-medium">{{ line.who }}</span>
                            <span class="text-right font-bold tabular-nums">{{
                                rm(line.sen)
                            }}</span>
                            <span class="text-xs text-muted-foreground"
                                >From {{ line.starts }} · {{ line.by }}</span
                            >
                            <span class="text-right"
                                ><span
                                    class="rounded-full px-2 py-0.5 text-xs font-semibold whitespace-nowrap"
                                    :class="STATUS[line.status][1]"
                                    >{{ STATUS[line.status][0] }}</span
                                ></span
                            >
                        </li>
                    </ul>
                </div>
            </DialogContent>
        </Dialog>
    </section>
</template>

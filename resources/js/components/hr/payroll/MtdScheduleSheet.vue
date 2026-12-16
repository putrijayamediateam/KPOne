<script setup lang="ts">
// HR-7d yearly MTD schedule (HR-PLAN 18.2): the year, rounding, the smallest MTD deducted, the yearly reliefs and the
// EPF relief limit, and chargeable-income bands with a rate and the tax on M for categories 1 and 3 and for category 2.
// Someone else checks it before KPJaya uses it. KPJaya ships no tax number: every field starts empty.
import { Plus, X } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { ErrorState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import { useMtdScheduleSheet } from '@/composables/hr/useMtdScheduleSheet';
import type { MtdScheduleSheetProps } from '@/composables/hr/useMtdScheduleSheet';

const props = defineProps<MtdScheduleSheetProps>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();
const { errors, failure, form, addBand, removeBand, send, rowError } =
    useMtdScheduleSheet(props, () => emit('update:open', false));

// MTD schedule band (owner picked B, 9 Dec): repeats what is typed; KPJaya ships no tax number.
const bandCells = [
    { key: 'from', id: 'from', label: 'From, M (RM)' },
    { key: 'to', id: 'to', label: 'To (RM)' },
    { key: 'rate', id: 'rate', label: 'Rate, R (%)' },
    { key: 'base_cat13', id: 'b13', label: 'Tax on M, cat. 1 & 3 (RM)' },
    { key: 'base_cat2', id: 'b2', label: 'Tax on M, cat. 2 (RM)' },
] as const;
const mtdTitle = computed(
    () =>
        `${String(form.year).trim() || 'Choose a year'} · ${form.rows.length} ${form.rows.length === 1 ? 'band' : 'bands'}`,
);
const mtdChips = computed(() => {
    const n = Number(String(form.minimum).replace(/,/g, ''));

    return [
        ...(form.rounding
            ? [
                  props.rounding.find((r) => String(r.value) === form.rounding)
                      ?.label ?? '',
              ]
            : []),
        ...(String(form.minimum).trim() !== '' && Number.isFinite(n)
            ? [`Smallest MTD RM ${n.toFixed(2)}`]
            : []),
        'Someone else checks it',
        'A checked schedule never changes',
    ];
});
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
</script>

<template>
    <Sheet :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <SheetContent
            class="w-full gap-0 overflow-y-auto sm:max-w-3xl"
            data-test="mtd-schedule-sheet"
        >
            <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                <SheetTitle>Enter an MTD schedule</SheetTitle>
                <SheetDescription class="sr-only">
                    Copy the year's schedule and reliefs from LHDN's published
                    schedule. Someone else checks it before KPJaya works out MTD
                    with it, and a checked schedule never changes; a correction
                    is a new schedule.
                </SheetDescription>
            </SheetHeader>
            <form
                id="mtd-form"
                class="flex flex-1 flex-col gap-3 px-4 pb-4"
                @submit.prevent="send"
            >
                <ErrorState v-if="failure" :message="failure" />
                <!-- Owner picked B (9 Dec): like the statutory table panel, with the reliefs as a list. -->
                <div
                    class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    data-test="mtd-band-summary"
                >
                    <p class="text-[12.5px] text-white/85">MTD schedule</p>
                    <p class="text-xl font-extrabold">{{ mtdTitle }}</p>
                    <p class="mt-1 flex flex-wrap gap-1.5">
                        <span
                            v-for="c in mtdChips"
                            :key="c"
                            class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                            >{{ c }}</span
                        >
                    </p>
                </div>

                <section
                    class="grid gap-3 rounded-[18px] bg-muted/50 px-4 py-3 sm:grid-cols-2"
                >
                    <div class="grid content-start gap-1.5">
                        <Label for="mtd-year">Year *</Label>
                        <Input
                            id="mtd-year"
                            v-model="form.year"
                            inputmode="numeric"
                            maxlength="4"
                            class="w-28 tabular-nums max-lg:h-11"
                            :aria-invalid="!!errors.year"
                        />
                        <InputError :message="errors.year" />
                    </div>
                    <div
                        class="grid content-start gap-1.5 sm:order-last sm:col-span-2"
                    >
                        <Label for="mtd-rounding"
                            ><span id="mtd-rounding-label"
                                >Rounding *</span
                            ></Label
                        >
                        <div
                            id="mtd-rounding"
                            class="relative grid grid-cols-1 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="mtd-rounding-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="r in rounding"
                                :key="r.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                :class="pill(form.rounding === String(r.value))"
                                :aria-pressed="
                                    form.rounding === String(r.value)
                                "
                                @click="form.rounding = String(r.value)"
                                >{{ r.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.rounding" />
                    </div>
                    <div class="grid content-start gap-1.5">
                        <Label for="mtd-minimum"
                            >Smallest MTD deducted (RM) *</Label
                        >
                        <Input
                            id="mtd-minimum"
                            v-model="form.minimum"
                            inputmode="decimal"
                            class="text-right tabular-nums max-lg:h-11"
                            aria-describedby="mtd-minimum-help"
                            :aria-invalid="!!errors.minimum"
                        />
                        <p
                            id="mtd-minimum-help"
                            class="text-xs text-muted-foreground"
                        >
                            A smaller result deducts nothing.
                        </p>
                        <InputError :message="errors.minimum" />
                    </div>
                </section>

                <section
                    class="flex flex-col gap-2 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <fieldset class="flex flex-col">
                        <legend class="mb-1 text-sm font-medium">
                            Yearly reliefs (RM) *
                        </legend>
                        <div
                            v-for="r in reliefs"
                            :key="r.value"
                            class="flex flex-col gap-1 border-b border-border/60 py-1.5 last:border-b-0"
                        >
                            <div
                                class="flex min-h-11 items-center justify-between gap-3"
                            >
                                <Label :for="`mtd-${r.value}`">{{
                                    r.label
                                }}</Label>
                                <Input
                                    :id="`mtd-${r.value}`"
                                    v-model="form.reliefs[r.value]"
                                    inputmode="decimal"
                                    class="w-32 shrink-0 text-right tabular-nums max-lg:h-11 sm:w-40"
                                    :aria-invalid="!!errors[r.value]"
                                />
                            </div>
                            <InputError :message="errors[r.value]" />
                        </div>
                    </fieldset>
                    <div class="grid gap-1.5">
                        <Label for="mtd-source"
                            >Where the figures came from *</Label
                        >
                        <Textarea
                            id="mtd-source"
                            v-model="form.sourceNote"
                            maxlength="200"
                            rows="2"
                            :aria-invalid="!!errors.source_note"
                        />
                        <InputError :message="errors.source_note" />
                    </div>
                </section>

                <fieldset
                    class="flex flex-col gap-2 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <legend class="sr-only">Chargeable income bands *</legend>
                    <p class="text-sm font-medium" aria-hidden="true">
                        Chargeable income bands *
                    </p>
                    <p class="text-xs text-muted-foreground">
                        "From" is M, the start of the band. Each band starts one
                        sen after the one above ends; leave "To" empty on the
                        last band for "and above". The tax on M may be below
                        zero, for example -400.00.
                    </p>
                    <div
                        class="hidden gap-2 px-3 text-xs text-muted-foreground sm:grid sm:grid-cols-[3.5rem_1fr_1fr_0.8fr_1.15fr_1.15fr_2.75rem]"
                        aria-hidden="true"
                    >
                        <span></span><span>From, M (RM)</span
                        ><span>To (RM)</span><span>Rate, R (%)</span
                        ><span>Tax on M, cat. 1 &amp; 3 (RM)</span
                        ><span>Tax on M, cat. 2 (RM)</span><span></span>
                    </div>
                    <div
                        v-for="(row, i) in form.rows"
                        :key="i"
                        class="grid grid-cols-2 items-start gap-2 rounded-[14px] bg-muted px-3 py-2 sm:grid-cols-[3.5rem_1fr_1fr_0.8fr_1.15fr_1.15fr_2.75rem]"
                        data-test="mtd-band"
                    >
                        <span
                            class="text-sm font-medium sm:flex sm:min-h-9 sm:items-center"
                            >Band {{ i + 1 }}</span
                        >
                        <div class="flex justify-end sm:order-last">
                            <Button
                                v-if="form.rows.length > 1"
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-11 rounded-full lg:size-9"
                                :aria-label="`Remove band ${i + 1}`"
                                @click="removeBand(i)"
                                ><X class="size-4" aria-hidden="true"
                            /></Button>
                        </div>
                        <div
                            v-for="c in bandCells"
                            :key="c.key"
                            class="grid gap-1"
                            :class="
                                c.key === 'rate'
                                    ? 'col-span-2 sm:col-span-1'
                                    : ''
                            "
                        >
                            <Label
                                :for="`mtd-band-${i}-${c.id}`"
                                class="sm:sr-only"
                                >{{ c.label }}</Label
                            >
                            <Input
                                :id="`mtd-band-${i}-${c.id}`"
                                v-model="row[c.key]"
                                inputmode="decimal"
                                class="text-right tabular-nums max-lg:h-11"
                                :placeholder="
                                    c.key === 'to' && i === form.rows.length - 1
                                        ? 'and above'
                                        : ''
                                "
                                :aria-invalid="!!rowError(i, c.key)"
                            />
                            <InputError :message="rowError(i, c.key)" />
                        </div>
                    </div>
                    <InputError :message="errors.rows" />
                    <Button
                        v-if="form.rows.length < maxBands"
                        type="button"
                        variant="ghost"
                        class="self-start text-primary max-lg:min-h-11"
                        data-test="mtd-add-band"
                        @click="addBand"
                        ><Plus class="size-4" aria-hidden="true" />Add a
                        band</Button
                    >
                </fieldset>
            </form>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-test="mtd-foot"
            >
                <Button
                    type="button"
                    variant="secondary"
                    class="min-h-11 flex-1"
                    @click="emit('update:open', false)"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="mtd-form"
                    class="min-h-11 flex-[2]"
                    :disabled="form.processing"
                    data-test="mtd-send"
                >
                    {{ form.processing ? 'Saving…' : 'Enter for checking' }}
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>

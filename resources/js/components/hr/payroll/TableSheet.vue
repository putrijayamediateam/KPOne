<script setup lang="ts">
// HR-7a statutory banded table (HR-PLAN 14.2): scheme, category, the date it applies from, the rounding rule, where the
// figures came from, and wage bands with an employee and an employer part. Someone else checks it before it counts.
// KPJaya ships no statutory number. Each band's error sits under its own row (Daniel).
import { Plus, X } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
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
import { useTableSheet } from '@/composables/hr/useTableSheet';
import type { TableSheetProps } from '@/composables/hr/useTableSheet';

const props = defineProps<TableSheetProps>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();
const { errors, failure, kinds, form, addBand, removeBand, send, rowError } =
    useTableSheet(props, () => emit('update:open', false));

// Statutory table band (owner picked B, 9 Dec): repeats what is typed; KPJaya ships no statutory number.
const parts = [
    { key: 'employee', kindKey: 'employee_kind', label: 'Employee' },
    { key: 'employer', kindKey: 'employer_kind', label: 'Employer' },
] as const;
const label = (
    options: { value: string | number; label: string }[],
    v: string,
) => options.find((o) => String(o.value) === v)?.label;
const tableLine = computed(() =>
    [
        label(props.schemes, form.scheme) ?? 'Choose a scheme',
        form.category.trim(),
    ]
        .filter(Boolean)
        .join(' · '),
);
const tableTitle = computed(() =>
    [
        form.effectiveFrom
            ? `From ${new Date(`${form.effectiveFrom}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}`
            : 'Choose a date',
        `${form.rows.length} ${form.rows.length === 1 ? 'band' : 'bands'}`,
    ].join(' · '),
);
const tableChips = computed(() => [
    ...(form.rounding ? [label(props.rounding, form.rounding) ?? ''] : []),
    'Someone else checks it',
    'A checked table never changes',
]);
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
</script>

<template>
    <Sheet :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <SheetContent
            class="w-full gap-0 overflow-y-auto sm:max-w-3xl"
            data-test="table-sheet"
        >
            <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                <SheetTitle>Enter a statutory table</SheetTitle>
                <SheetDescription class="sr-only">
                    Copy the figures from the official table. Someone else
                    checks it before it counts, and a checked table never
                    changes; a correction is a new table.
                </SheetDescription>
            </SheetHeader>
            <form
                id="table-form"
                class="flex flex-1 flex-col gap-3 px-4 pb-4"
                @submit.prevent="send"
            >
                <ErrorState v-if="failure" :message="failure" />
                <!-- Owner picked B (9 Dec): the table as typed in the band, pills, one row per wage band. -->
                <div
                    class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    data-test="table-band-summary"
                >
                    <p class="truncate text-[12.5px] text-white/85">
                        {{ tableLine }}
                    </p>
                    <p class="text-xl font-extrabold">{{ tableTitle }}</p>
                    <p class="mt-1 flex flex-wrap gap-1.5">
                        <span
                            v-for="c in tableChips"
                            :key="c"
                            class="rounded-full bg-white/[0.18] px-2 py-px text-[11.5px]"
                            >{{ c }}</span
                        >
                    </p>
                </div>

                <section
                    class="flex flex-col gap-3 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <div class="grid gap-1.5">
                        <Label for="table-scheme"
                            ><span id="table-scheme-label"
                                >Scheme *</span
                            ></Label
                        >
                        <div
                            id="table-scheme"
                            class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="table-scheme-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="s in schemes"
                                :key="s.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="min-h-11 rounded-full sm:min-h-8"
                                :class="pill(form.scheme === String(s.value))"
                                :aria-pressed="form.scheme === String(s.value)"
                                @click="form.scheme = String(s.value)"
                                >{{ s.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.scheme" />
                    </div>
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="grid content-start gap-1.5">
                            <Label for="table-category">Category *</Label>
                            <Input
                                id="table-category"
                                v-model="form.category"
                                maxlength="60"
                                class="max-lg:h-11"
                                aria-describedby="table-category-help"
                                :aria-invalid="!!errors.category"
                            />
                            <p
                                id="table-category-help"
                                class="text-xs text-muted-foreground"
                            >
                                For example "Malaysian below 60" or "Category
                                1".
                            </p>
                            <InputError :message="errors.category" />
                        </div>
                        <div class="grid content-start gap-1.5">
                            <Label for="table-from">Applies from *</Label>
                            <DateField
                                id="table-from"
                                v-model="form.effectiveFrom"
                                :aria-invalid="!!errors.effective_from"
                            />
                            <InputError :message="errors.effective_from" />
                        </div>
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="table-rounding"
                            ><span id="table-rounding-label"
                                >Rounding *</span
                            ></Label
                        >
                        <div
                            id="table-rounding"
                            class="relative grid grid-cols-1 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="table-rounding-label"
                            aria-describedby="table-rounding-help"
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
                        <p
                            id="table-rounding-help"
                            class="text-xs text-muted-foreground"
                        >
                            Applied once to each part, as the official table
                            says.
                        </p>
                        <InputError :message="errors.rounding" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="table-source"
                            >Where the figures came from *</Label
                        >
                        <Textarea
                            id="table-source"
                            v-model="form.sourceNote"
                            maxlength="200"
                            rows="2"
                            aria-describedby="table-source-hint"
                            :aria-invalid="!!errors.source_note"
                        />
                        <!-- prettier-ignore -->
                        <p id="table-source-hint" class="text-xs text-muted-foreground" data-test="table-source-hint">
                            Copy the figures from the official KWSP, PERKESO or HRD
                            Corp schedule, never from memory. Name the schedule and
                            its date. A second person checks the table before it
                            counts.
                        </p>
                        <InputError :message="errors.source_note" />
                    </div>
                </section>

                <fieldset
                    class="flex flex-col gap-2 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <legend class="sr-only">Wage bands *</legend>
                    <p class="text-sm font-medium" aria-hidden="true">
                        Wage bands *
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Each band starts one sen after the one above ends. Leave
                        "To" empty on the last band for "and above".
                    </p>
                    <div
                        class="hidden gap-2 px-3 text-xs text-muted-foreground sm:grid sm:grid-cols-[3.5rem_1fr_1fr_1.4fr_1.4fr_2.75rem]"
                        aria-hidden="true"
                    >
                        <span></span><span>From (RM)</span><span>To (RM)</span
                        ><span>Employee</span><span>Employer</span><span></span>
                    </div>
                    <div
                        v-for="(row, i) in form.rows"
                        :key="i"
                        class="grid grid-cols-2 items-start gap-2 rounded-[14px] bg-muted px-3 py-2 sm:grid-cols-[3.5rem_1fr_1fr_1.4fr_1.4fr_2.75rem]"
                        data-test="table-band"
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
                        <div class="grid gap-1">
                            <Label :for="`band-${i}-from`" class="sm:sr-only"
                                >From (RM)</Label
                            >
                            <Input
                                :id="`band-${i}-from`"
                                v-model="row.from"
                                inputmode="decimal"
                                class="text-right tabular-nums max-lg:h-11"
                                :aria-invalid="!!rowError(i, 'from')"
                            />
                            <InputError :message="rowError(i, 'from')" />
                        </div>
                        <div class="grid gap-1">
                            <Label :for="`band-${i}-to`" class="sm:sr-only"
                                >To (RM)</Label
                            >
                            <Input
                                :id="`band-${i}-to`"
                                v-model="row.to"
                                inputmode="decimal"
                                class="text-right tabular-nums max-lg:h-11"
                                :placeholder="
                                    i === form.rows.length - 1
                                        ? 'and above'
                                        : ''
                                "
                                :aria-invalid="!!rowError(i, 'to')"
                            />
                            <InputError :message="rowError(i, 'to')" />
                        </div>
                        <div
                            v-for="part in parts"
                            :key="part.key"
                            class="col-span-2 grid gap-1 sm:col-span-1"
                        >
                            <Label
                                :for="`band-${i}-${part.key}`"
                                class="sm:sr-only"
                                >{{ part.label }}</Label
                            >
                            <div class="flex items-center gap-1">
                                <div
                                    class="flex shrink-0 rounded-full bg-background p-0.5"
                                    role="group"
                                    :aria-label="`Band ${i + 1} ${part.key} part kind`"
                                >
                                    <button
                                        v-for="k in kinds"
                                        :key="k.value"
                                        type="button"
                                        class="min-h-9 min-w-9 rounded-full px-2 text-xs font-medium transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-7 lg:min-w-8"
                                        :class="
                                            row[part.kindKey] === k.value
                                                ? 'bg-primary/15 text-primary'
                                                : 'text-muted-foreground hover:text-foreground'
                                        "
                                        :aria-pressed="
                                            row[part.kindKey] === k.value
                                        "
                                        :aria-label="k.label"
                                        @click="
                                            row[part.kindKey] = String(k.value)
                                        "
                                    >
                                        {{ k.value === 'rate' ? '%' : 'RM' }}
                                    </button>
                                </div>
                                <Input
                                    :id="`band-${i}-${part.key}`"
                                    v-model="row[part.key]"
                                    inputmode="decimal"
                                    class="min-w-0 flex-1 text-right tabular-nums max-lg:h-11"
                                    :aria-invalid="!!rowError(i, part.key)"
                                />
                            </div>
                            <InputError
                                v-if="part.key === 'employee'"
                                :message="rowError(i, 'employee')"
                            />
                            <InputError
                                v-else
                                :message="rowError(i, 'employer')"
                            />
                        </div>
                    </div>
                    <InputError :message="errors.rows" />
                    <Button
                        v-if="form.rows.length < maxRows"
                        type="button"
                        variant="ghost"
                        class="self-start text-primary max-lg:min-h-11"
                        data-test="table-add-band"
                        @click="addBand"
                        ><Plus class="size-4" aria-hidden="true" />Add a
                        band</Button
                    >
                </fieldset>
            </form>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-test="table-foot"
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
                    form="table-form"
                    class="min-h-11 flex-[2]"
                    :disabled="form.processing"
                    data-test="table-send"
                >
                    {{ form.processing ? 'Saving…' : 'Enter for checking' }}
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>

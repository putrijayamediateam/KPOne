<script setup lang="ts">
// HR-7a pay profile (HR-PLAN 14.2): pay group, pay type, basic salary or hourly rate, fixed allowances, the schemes
// that apply and the date it applies from. Someone else confirms it. Errors show under each field, all in one submit.
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { ErrorState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { useProfileSheet } from '@/composables/hr/useProfileSheet';
import type { ProfileSheetProps } from '@/composables/hr/useProfileSheet';
import RmInput from './RmInput.vue';

const props = defineProps<ProfileSheetProps>();
const emit = defineEmits<{ 'update:open': [value: boolean] }>();
const {
    errors,
    failure,
    schemes,
    form,
    worksOutMtd,
    payTypes,
    addItem,
    removeItem,
    send,
} = useProfileSheet(props, () => emit('update:open', false));

// Pay profile band: the pay as typed, its group and type, and the schemes that are on.
const profileRate = computed(() => {
    const n = Number(String(form.rate).replace(/,/g, ''));
    const amount =
        form.rate !== '' && Number.isFinite(n)
            ? `RM ${n.toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
            : 'RM 0.00';

    return `${amount} ${form.payType === 'hourly' ? 'an hour' : 'a month'}`;
});
const profileLine = computed(() =>
    [
        props.groups.find((g) => String(g.value) === form.payGroup)?.label ??
            'Choose a pay group',
        payTypes.find((t) => t.value === form.payType)?.label,
    ]
        .filter(Boolean)
        .join(' · '),
);
const profileChips = computed(() => [
    ...schemes.filter((s) => form.schemes[s.key]).map((s) => s.label),
    ...(form.effectiveFrom
        ? [
              `From ${new Date(`${form.effectiveFrom}T00:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' })}`,
          ]
        : []),
    'Someone else confirms it',
]);
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
</script>

<template>
    <Sheet :open="open" @update:open="(v: boolean) => emit('update:open', v)">
        <SheetContent
            class="w-full gap-0 overflow-y-auto sm:max-w-lg"
            data-test="profile-sheet"
        >
            <SheetHeader class="px-4 pt-5 pr-12 pb-3">
                <SheetTitle>{{
                    person ? `Pay profile for ${person.name}` : 'Pay profile'
                }}</SheetTitle>
                <SheetDescription class="sr-only">
                    Someone else confirms it before it counts. The profile in
                    force now stays until then. Bank details come from the staff
                    file.
                </SheetDescription>
            </SheetHeader>
            <form
                id="profile-form"
                class="flex flex-1 flex-col gap-3 px-4 pb-4"
                @submit.prevent="send"
            >
                <ErrorState v-if="failure" :message="failure" />
                <!-- Owner picked A (9 Dec): the pay as typed in the band, pills, scheme switch rows. -->
                <div
                    class="flex flex-col gap-0.5 rounded-[20px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] px-4 py-3.5 text-white dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]"
                    data-test="profile-band"
                >
                    <p class="truncate text-[12.5px] text-white/85">
                        {{ profileLine }}
                    </p>
                    <p class="text-2xl font-extrabold tabular-nums">
                        {{ profileRate }}
                    </p>
                    <p class="mt-1 flex flex-wrap gap-1.5">
                        <span
                            v-for="c in profileChips"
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
                        <Label for="profile-group"
                            ><span id="profile-group-label"
                                >Pay group *</span
                            ></Label
                        >
                        <div
                            v-if="groups.length <= 5"
                            id="profile-group"
                            class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="profile-group-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="g in groups"
                                :key="g.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                :class="pill(form.payGroup === String(g.value))"
                                :aria-pressed="
                                    form.payGroup === String(g.value)
                                "
                                @click="form.payGroup = String(g.value)"
                                >{{ g.label }}</Button
                            >
                        </div>
                        <OperationalSelect
                            v-else
                            id="profile-group"
                            v-model="form.payGroup"
                            labelledby="profile-group-label"
                            label="Pay group"
                            placeholder="Choose a pay group"
                            trigger-class="max-lg:h-11"
                            :options="groups"
                            :invalid="!!errors.pay_group_id"
                        />
                        <InputError :message="errors.pay_group_id" />
                    </div>
                    <div class="grid gap-1.5">
                        <Label for="profile-type"
                            ><span id="profile-type-label"
                                >Pay type *</span
                            ></Label
                        >
                        <div
                            id="profile-type"
                            class="relative grid grid-cols-1 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                            role="group"
                            aria-labelledby="profile-type-label"
                        >
                            <SlidingPill />
                            <Button
                                v-for="t in payTypes"
                                :key="t.value"
                                type="button"
                                variant="ghost"
                                size="sm"
                                class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                                :class="pill(form.payType === t.value)"
                                :aria-pressed="form.payType === t.value"
                                @click="form.payType = String(t.value)"
                                >{{ t.label }}</Button
                            >
                        </div>
                        <InputError :message="errors.pay_type" />
                    </div>
                    <div class="grid items-start gap-3 sm:grid-cols-2">
                        <div class="grid gap-1.5">
                            <Label for="profile-rate">{{
                                form.payType === 'hourly'
                                    ? 'Hourly rate *'
                                    : 'Basic monthly salary *'
                            }}</Label>
                            <RmInput
                                id="profile-rate"
                                v-model="form.rate"
                                describedby="profile-rate-help"
                                :invalid="!!errors.rate"
                            />
                            <p
                                id="profile-rate-help"
                                class="text-xs text-muted-foreground"
                            >
                                In RM. For example 2,500.00
                            </p>
                            <InputError :message="errors.rate" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="profile-from">Applies from *</Label>
                            <DateField
                                id="profile-from"
                                v-model="form.effectiveFrom"
                                :aria-invalid="!!errors.effective_from"
                            />
                            <InputError :message="errors.effective_from" />
                        </div>
                    </div>
                </section>

                <fieldset
                    class="flex flex-col rounded-[18px] bg-muted/50 px-4 py-1.5"
                >
                    <legend class="sr-only">Schemes that apply</legend>
                    <template v-for="s in schemes" :key="s.key">
                        <div
                            class="flex min-h-11 items-center justify-between gap-3 py-1"
                        >
                            <Label :for="`profile-scheme-${s.key}`">{{
                                s.label
                            }}</Label>
                            <Switch
                                :id="`profile-scheme-${s.key}`"
                                :model-value="!!form.schemes[s.key]"
                                hide-word
                                :data-test="`profile-scheme-${s.key}`"
                                @update:model-value="
                                    (v) => (form.schemes[s.key] = v)
                                "
                            />
                        </div>
                        <div
                            v-if="
                                (s.key === 'epf' || s.key === 'socso') &&
                                form.schemes[s.key]
                            "
                            class="mb-2 grid gap-1.5 rounded-[14px] bg-muted px-3 py-2.5"
                        >
                            <Label :for="`profile-${s.key}-category`"
                                >{{ s.label }} category *</Label
                            >
                            <Input
                                v-if="s.key === 'epf'"
                                id="profile-epf-category"
                                v-model="form.epfCategory"
                                maxlength="60"
                                list="profile-epf-categories"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors.epf_category"
                            />
                            <Input
                                v-else
                                id="profile-socso-category"
                                v-model="form.socsoCategory"
                                maxlength="60"
                                list="profile-socso-categories"
                                class="max-lg:h-11"
                                :aria-invalid="!!errors.socso_category"
                            />
                            <p class="text-xs text-muted-foreground">
                                As named on its statutory table.
                            </p>
                            <InputError
                                :message="
                                    s.key === 'epf'
                                        ? errors.epf_category
                                        : errors.socso_category
                                "
                            />
                        </div>
                        <div
                            v-if="s.key === 'mtd' && form.schemes.mtd"
                            class="mb-2 grid gap-3 rounded-[14px] bg-muted px-3 py-2.5"
                            data-test="profile-mtd-details"
                        >
                            <div class="grid gap-1.5">
                                <Label for="profile-mtd-category"
                                    ><span id="profile-mtd-category-label"
                                        >Tax category</span
                                    ></Label
                                >
                                <OperationalSelect
                                    id="profile-mtd-category"
                                    v-model="form.mtdCategory"
                                    labelledby="profile-mtd-category-label"
                                    label="Tax category"
                                    placeholder="None: type MTD each run"
                                    trigger-class="max-lg:h-11"
                                    :options="[
                                        {
                                            value: 'none',
                                            label: 'None: type MTD each run',
                                        },
                                        ...mtdCategories,
                                    ]"
                                    :invalid="!!errors.mtd_category"
                                />
                                <p class="text-xs text-muted-foreground">
                                    With a category, KPJaya works MTD out on
                                    monthly runs once the year's MTD schedule is
                                    checked.
                                </p>
                                <InputError :message="errors.mtd_category" />
                            </div>
                            <template v-if="worksOutMtd">
                                <div class="grid gap-1.5">
                                    <Label for="profile-mtd-children"
                                        >Children for relief</Label
                                    >
                                    <Input
                                        id="profile-mtd-children"
                                        v-model="form.mtdChildren"
                                        inputmode="numeric"
                                        maxlength="2"
                                        class="w-24 text-right tabular-nums max-lg:h-11"
                                        :aria-invalid="!!errors.mtd_children"
                                    />
                                    <InputError
                                        :message="errors.mtd_children"
                                    />
                                </div>
                                <div
                                    class="flex min-h-11 items-center justify-between gap-3"
                                >
                                    <Label for="profile-mtd-disabled-switch"
                                        >Disabled individual</Label
                                    >
                                    <Switch
                                        id="profile-mtd-disabled-switch"
                                        :model-value="form.mtdDisabledSelf"
                                        hide-word
                                        data-test="profile-mtd-disabled"
                                        @update:model-value="
                                            (v) => (form.mtdDisabledSelf = v)
                                        "
                                    />
                                </div>
                                <div
                                    v-if="form.mtdCategory === '2'"
                                    class="flex min-h-11 items-center justify-between gap-3"
                                >
                                    <Label
                                        for="profile-mtd-disabled-spouse-switch"
                                        >Disabled spouse</Label
                                    >
                                    <Switch
                                        id="profile-mtd-disabled-spouse-switch"
                                        :model-value="form.mtdDisabledSpouse"
                                        hide-word
                                        data-test="profile-mtd-disabled-spouse"
                                        @update:model-value="
                                            (v) => (form.mtdDisabledSpouse = v)
                                        "
                                    />
                                </div>
                            </template>
                        </div>
                    </template>
                    <datalist id="profile-epf-categories">
                        <option
                            v-for="c in categories.epf"
                            :key="c"
                            :value="c"
                        />
                    </datalist>
                    <datalist id="profile-socso-categories">
                        <option
                            v-for="c in categories.socso"
                            :key="c"
                            :value="c"
                        />
                    </datalist>
                </fieldset>

                <fieldset
                    class="flex flex-col gap-2 rounded-[18px] bg-muted/50 px-4 py-3"
                >
                    <legend class="sr-only">Fixed allowances</legend>
                    <p class="text-sm font-medium" aria-hidden="true">
                        Fixed allowances
                    </p>
                    <p
                        v-if="!allowanceTypes.length"
                        class="text-xs text-muted-foreground"
                    >
                        Add an earnings pay item type in Settings to add
                        allowances.
                    </p>
                    <div
                        v-for="(item, i) in form.items"
                        :key="i"
                        class="flex flex-wrap items-start gap-2 rounded-[14px] bg-muted px-3 py-2"
                        data-test="profile-item"
                    >
                        <div class="grid min-w-40 flex-1 gap-1">
                            <OperationalSelect
                                :id="`profile-item-${i}`"
                                v-model="item.type"
                                :label="`Allowance ${i + 1} type`"
                                placeholder="Choose a type"
                                trigger-class="max-lg:h-11"
                                :options="allowanceTypes"
                                :invalid="!!errors[`items.${i}.item_type_id`]"
                            />
                            <InputError
                                :message="errors[`items.${i}.item_type_id`]"
                            />
                        </div>
                        <div class="grid gap-1">
                            <RmInput
                                :id="`profile-item-${i}-amount`"
                                v-model="item.amount"
                                :label="`Allowance ${i + 1} amount in RM`"
                                :invalid="!!errors[`items.${i}.amount`]"
                            />
                            <InputError
                                :message="errors[`items.${i}.amount`]"
                            />
                        </div>
                        <Button
                            type="button"
                            variant="ghost"
                            class="min-h-11 lg:min-h-9"
                            :aria-label="`Remove allowance ${i + 1}`"
                            @click="removeItem(i)"
                            >Remove</Button
                        >
                    </div>
                    <InputError :message="errors.items" />
                    <Button
                        v-if="
                            allowanceTypes.length &&
                            form.items.length < maxItems
                        "
                        type="button"
                        variant="ghost"
                        class="self-start text-primary max-lg:min-h-11"
                        data-test="profile-add-item"
                        @click="addItem"
                        ><Plus class="size-4" aria-hidden="true" />Add an
                        allowance</Button
                    >
                </fieldset>
            </form>
            <div
                class="sticky bottom-0 z-10 mt-auto flex gap-2 border-t bg-background px-4 py-3"
                data-test="profile-foot"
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
                    form="profile-form"
                    class="min-h-11 flex-[2]"
                    :disabled="form.processing"
                    data-test="profile-send"
                >
                    {{ form.processing ? 'Saving…' : 'Enter for confirmation' }}
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>

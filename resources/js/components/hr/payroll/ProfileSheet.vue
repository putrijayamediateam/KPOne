<script setup lang="ts">
// HR-7a pay profile (HR-PLAN 14.2): pay group, pay type, basic salary or hourly rate, fixed allowances, the schemes
// that apply and the date it applies from. It counts once it is confirmed. Errors show under each field, all
// in one submit. Owner, 28 Dec 2026: it starts from the pay in force, and what is changed turns blue.
import { Plus } from '@lucide/vue';
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { ErrorState } from '@/components/ui/state';
import { Switch } from '@/components/ui/switch';
import { useProfileSheet } from '@/composables/hr/useProfileSheet';
import type { ProfileSheetProps } from '@/composables/hr/useProfileSheet';
import { HR_NOTE } from '@/lib/hr-ui';
import { myr } from '@/types/billing';
import RmInput from './RmInput.vue';
import { day } from './types';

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

// Amounts are compared in sen, as the person types them.
const sen = (text: string | number) => {
    const n = Number(String(text).replace(/,/g, ''));

    return text !== '' && Number.isFinite(n) ? Math.round(n * 100) : 0;
};
const current = computed(() => props.person?.current ?? null);
const unit = computed(() =>
    form.payType === 'hourly' ? 'an hour' : 'a month',
);
const hero = computed(() => ({
    label: props.person?.name ?? '',
    value: `${myr(sen(form.rate))} ${unit.value}`,
    detail: [
        props.groups.find((g) => String(g.value) === form.payGroup)?.label ??
            'Choose a pay group',
        form.effectiveFrom && `from ${day(form.effectiveFrom)}`,
    ]
        .filter(Boolean)
        .join(' · '),
}));
const schemeWas = (label: string) =>
    current.value?.schemes
        .find((s) => s === label || s.startsWith(`${label} (`))
        ?.match(/\((.*)\)$/)?.[1] ?? '';
const changed = computed(() => {
    const now = current.value;

    return {
        rate: !!now && sen(form.rate) !== (now.rateSen ?? 0),
        from: form.effectiveFrom !== '',
        epf: !!now && form.epfCategory !== schemeWas('EPF'),
        socso: !!now && form.socsoCategory !== schemeWas('SOCSO'),
    };
});
const BLUE =
    '[--kp-field-bg:color-mix(in_srgb,var(--primary)_9%,var(--card))] [--kp-field-edge:var(--primary)]';
// Basic pay and fixed allowances, before and after; only when both are paid the same way.
const difference = computed(() => {
    const now = current.value;

    if (!now || now.payType !== form.payType || form.rate === '') {
        return null;
    }

    const before = now.items.reduce(
        (sum, i) => sum + (i.amountSen ?? 0),
        now.rateSen ?? 0,
    );
    const after = form.items.reduce(
        (sum, i) => sum + sen(i.amount),
        sen(form.rate),
    );

    // An hourly rate and a monthly allowance do not add up.
    if (form.payType === 'hourly' && (now.items.length || form.items.length)) {
        return null;
    }

    const by = after - before;

    return `${form.payType === 'hourly' ? 'Each hour' : 'Each month'}: ${myr(before)} to ${myr(after)}. ${
        by === 0
            ? 'No difference'
            : `${myr(Math.abs(by))} ${by > 0 ? 'more' : 'less'}`
    }, before deductions.`;
});
const pill = (on: boolean) =>
    on
        ? 'bg-card text-foreground shadow-card hover:bg-card hover:text-foreground'
        : 'text-muted-foreground';
</script>

<template>
    <HrFormDialog
        :open="open"
        :title="
            person?.current
                ? 'Change pay profile'
                : `Pay profile for ${person?.name ?? ''}`
        "
        :description="
            person?.current
                ? 'Starts from the pay in force. Blue boxes are what you changed. Bank details come from the staff file.'
                : 'It counts once it is confirmed. Bank details come from the staff file.'
        "
        :hero="hero"
        width="sm:max-w-[720px]"
        data-test="profile-sheet"
        @update:open="(v: boolean) => emit('update:open', v)"
    >
        <form
            id="profile-form"
            class="flex flex-col gap-3.5"
            @submit.prevent="send"
        >
            <ErrorState v-if="failure" :message="failure" />
            <div class="grid gap-1.5" :class="changed.from && BLUE">
                <Label for="profile-from">Applies from *</Label>
                <div class="sm:w-56">
                    <DateField
                        id="profile-from"
                        v-model="form.effectiveFrom"
                        :aria-invalid="!!errors.effective_from"
                    />
                </div>
                <InputError :message="errors.effective_from" />
            </div>
            <div v-if="current" class="grid gap-1.5">
                <Label for="profile-why"
                    ><span id="profile-why-label">Why</span></Label
                >
                <div
                    id="profile-why"
                    class="relative grid grid-cols-2 gap-0.5 rounded-[18px] bg-muted p-[3px] sm:inline-flex sm:w-fit sm:max-w-full sm:flex-wrap sm:rounded-full"
                    role="group"
                    aria-labelledby="profile-why-label"
                >
                    <SlidingPill />
                    <Button
                        v-for="r in changeReasons"
                        :key="r.value"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="h-auto min-h-11 rounded-full whitespace-normal sm:min-h-8"
                        :class="pill(form.why === String(r.value))"
                        :aria-pressed="form.why === String(r.value)"
                        @click="form.why = String(r.value)"
                        >{{ r.label }}</Button
                    >
                </div>
                <InputError :message="errors.change_reason" />
            </div>
            <div class="grid gap-1.5">
                <Label for="profile-group"
                    ><span id="profile-group-label">Pay group *</span></Label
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
                        :aria-pressed="form.payGroup === String(g.value)"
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
                    ><span id="profile-type-label">Pay type *</span></Label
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
            <div
                class="grid items-start gap-x-4 gap-y-3.5 sm:grid-cols-[11rem_minmax(0,1fr)]"
            >
                <div class="grid gap-1.5" :class="changed.rate && BLUE">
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
                        class="text-xs text-muted-foreground tabular-nums"
                    >
                        <template v-if="changed.rate"
                            >Was {{ myr(current?.rateSen ?? 0) }}</template
                        ><template v-else>In RM. For example 2,500.00</template>
                    </p>
                    <InputError :message="errors.rate" />
                </div>
                <fieldset class="flex min-w-0 flex-col gap-2">
                    <legend class="mb-1.5 text-[13px] font-semibold">
                        Fixed allowances
                    </legend>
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
                        class="flex flex-wrap items-start gap-2"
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
            </div>
            <fieldset>
                <legend class="mb-1.5 text-[13px] font-semibold">
                    Schemes that apply
                </legend>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="s in schemes"
                        :id="`profile-scheme-${s.key}`"
                        :key="s.key"
                        type="button"
                        class="kp-multi"
                        :aria-pressed="!!form.schemes[s.key]"
                        :data-test="`profile-scheme-${s.key}`"
                        @click="form.schemes[s.key] = !form.schemes[s.key]"
                    >
                        {{ s.label }}
                    </button>
                </div>
            </fieldset>
            <div
                v-if="
                    form.schemes.epf || form.schemes.socso || form.schemes.mtd
                "
                class="grid items-start gap-3 sm:grid-cols-3"
                data-test="profile-categories"
            >
                <div
                    v-if="form.schemes.epf"
                    class="grid gap-1.5"
                    :class="changed.epf && BLUE"
                >
                    <Label for="profile-epf-category">EPF category *</Label>
                    <Input
                        id="profile-epf-category"
                        v-model="form.epfCategory"
                        maxlength="60"
                        list="profile-epf-categories"
                        :aria-invalid="!!errors.epf_category"
                    />
                    <p class="text-xs text-muted-foreground">
                        As named on its statutory table.
                    </p>
                    <InputError :message="errors.epf_category" />
                </div>
                <div
                    v-if="form.schemes.socso"
                    class="grid gap-1.5"
                    :class="changed.socso && BLUE"
                >
                    <Label for="profile-socso-category">SOCSO category *</Label>
                    <Input
                        id="profile-socso-category"
                        v-model="form.socsoCategory"
                        maxlength="60"
                        list="profile-socso-categories"
                        :aria-invalid="!!errors.socso_category"
                    />
                    <p class="text-xs text-muted-foreground">
                        As named on its statutory table.
                    </p>
                    <InputError :message="errors.socso_category" />
                </div>
                <div
                    v-if="form.schemes.mtd"
                    class="grid gap-1.5"
                    data-test="profile-mtd-details"
                >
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
                        KPJaya works MTD out once the year's schedule is
                        checked.
                    </p>
                    <InputError :message="errors.mtd_category" />
                </div>
                <datalist id="profile-epf-categories">
                    <option v-for="c in categories.epf" :key="c" :value="c" />
                </datalist>
                <datalist id="profile-socso-categories">
                    <option v-for="c in categories.socso" :key="c" :value="c" />
                </datalist>
            </div>
            <div v-if="worksOutMtd" class="grid gap-3">
                <div class="grid items-start gap-3 sm:grid-cols-3">
                    <div class="grid gap-1.5">
                        <Label for="profile-mtd-children"
                            >Children for relief</Label
                        >
                        <Input
                            id="profile-mtd-children"
                            v-model="form.mtdChildren"
                            inputmode="numeric"
                            maxlength="2"
                            :aria-invalid="!!errors.mtd_children"
                        />
                        <InputError :message="errors.mtd_children" />
                    </div>
                </div>
                <div class="flex min-h-11 items-center justify-between gap-3">
                    <Label for="profile-mtd-disabled-switch"
                        >Disabled individual</Label
                    >
                    <Switch
                        id="profile-mtd-disabled-switch"
                        :model-value="form.mtdDisabledSelf"
                        hide-word
                        data-test="profile-mtd-disabled"
                        @update:model-value="(v) => (form.mtdDisabledSelf = v)"
                    />
                </div>
                <div
                    v-if="form.mtdCategory === '2'"
                    class="flex min-h-11 items-center justify-between gap-3"
                >
                    <Label for="profile-mtd-disabled-spouse-switch"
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
            </div>
            <p
                v-if="difference"
                :class="HR_NOTE"
                class="tabular-nums"
                role="status"
                data-test="profile-difference"
            >
                {{ difference }}
            </p>
        </form>
        <template #foot>
            <Button
                type="button"
                variant="outline"
                @click="emit('update:open', false)"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="profile-form"
                :disabled="form.processing"
                data-test="profile-send"
            >
                {{ form.processing ? 'Saving…' : 'Enter for confirmation' }}
            </Button>
        </template>
    </HrFormDialog>
</template>

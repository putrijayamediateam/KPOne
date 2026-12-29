<script setup lang="ts">
// Amounts of the year that are not in a KPJaya payroll run: the months paid before KPJaya, and rare extras.
import { ChevronDown } from '@lucide/vue';
import { computed, reactive, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { ErrorState } from '@/components/ui/state';
import type { EaKey, EaPerson } from '@/lib/ea-form';
import { dots } from '@/lib/hr-ui';
import RmInput from './RmInput.vue';
import { rmText } from './types';

const props = defineProps<{
    person: EaPerson;
    year: number;
    busy: boolean;
    errors: Record<string, string | undefined>;
    failure?: string;
}>();
const emit = defineEmits<{ save: [amounts: Record<EaKey, string>] }>();
const open = defineModel<boolean>('open', { required: true });

const MAIN: { key: EaKey; label: string }[] = [
    { key: 'salary', label: 'Gross salary and overtime' },
    { key: 'allowance', label: 'Allowances' },
    { key: 'epf', label: 'EPF, employee share' },
    { key: 'socso', label: 'SOCSO and EIS, employee share' },
    { key: 'mtd', label: 'MTD (PCB)' },
];
const MORE: { key: EaKey; label: string }[] = [
    { key: 'bonus', label: 'Fees, commission or bonus' },
    { key: 'benefits', label: 'Benefits in kind' },
    { key: 'cp38', label: 'CP38' },
    { key: 'zakat', label: 'Zakat from salary' },
    { key: 'exempt', label: 'Tax-exempt allowances' },
];
// With no month missing the main amounts are normally zero, so they start there.
const start = (key: EaKey, main: boolean) =>
    props.person.typed
        ? !main && props.person.typed[key] === 0
            ? ''
            : rmText(props.person.typed[key])
        : main && !props.person.missing
          ? '0.00'
          : '';
const form = reactive(
    Object.fromEntries([
        ...MAIN.map((f) => [f.key, start(f.key, true)]),
        ...MORE.map((f) => [f.key, start(f.key, false)]),
    ]) as Record<EaKey, string>,
);
const opened = ref(
    !props.person.missing || MORE.some((f) => form[f.key] !== ''),
);
const showMore = computed(
    () => opened.value || MORE.some((f) => props.errors[f.key]),
);
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="person.missing ? `Earlier months of ${year}` : 'Amounts to add'"
        :hero="{
            label: dots(person.name, person.role),
            value: person.missing ?? `Not in payroll ${year}`,
            detail: person.missing
                ? 'Totals paid before KPJaya, from the old payslips'
                : 'Added to the payroll figures',
        }"
        data-test="ea-amounts"
    >
        <form
            id="ea-amounts-form"
            class="flex flex-col gap-3"
            @submit.prevent="emit('save', { ...form })"
        >
            <ErrorState v-if="failure" :message="failure" />
            <div
                class="divide-y divide-border/60 rounded-[18px] bg-muted/50 px-4 py-1"
            >
                <div
                    v-for="f in MAIN"
                    :key="f.key"
                    class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5"
                >
                    <Label :for="`ea-${f.key}`">{{ f.label }}</Label>
                    <RmInput
                        :id="`ea-${f.key}`"
                        v-model="form[f.key]"
                        :invalid="!!errors[f.key]"
                        :describedby="
                            errors[f.key] ? `ea-${f.key}-error` : undefined
                        "
                    />
                    <InputError
                        :id="`ea-${f.key}-error`"
                        class="w-full text-right"
                        :message="errors[f.key]"
                    />
                </div>
            </div>
            <button
                type="button"
                class="inline-flex min-h-11 cursor-pointer items-center gap-1 self-start text-[13px] font-semibold text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none sm:min-h-7"
                :aria-expanded="showMore"
                aria-controls="ea-more"
                data-test="ea-more-toggle"
                @click="opened = !opened"
            >
                Bonus, zakat and others<ChevronDown
                    class="size-4 transition-transform"
                    :class="showMore && 'rotate-180'"
                    aria-hidden="true"
                />
            </button>
            <div
                v-show="showMore"
                id="ea-more"
                class="divide-y divide-border/60 rounded-[18px] bg-muted/50 px-4 py-1"
            >
                <div
                    v-for="f in MORE"
                    :key="f.key"
                    class="flex flex-wrap items-center justify-between gap-x-3 gap-y-1 py-2.5"
                >
                    <Label :for="`ea-${f.key}`"
                        >{{ f.label }}
                        <span class="font-normal text-muted-foreground"
                            >(optional)</span
                        ></Label
                    >
                    <RmInput
                        :id="`ea-${f.key}`"
                        v-model="form[f.key]"
                        :invalid="!!errors[f.key]"
                        :describedby="
                            errors[f.key] ? `ea-${f.key}-error` : undefined
                        "
                    />
                    <InputError
                        :id="`ea-${f.key}-error`"
                        class="w-full text-right"
                        :message="errors[f.key]"
                    />
                </div>
            </div>
        </form>
        <template #foot>
            <Button type="button" variant="outline" @click="open = false"
                >Cancel</Button
            >
            <Button
                type="submit"
                form="ea-amounts-form"
                :disabled="busy"
                data-test="ea-save"
                >{{ busy ? 'Saving…' : 'Save' }}</Button
            >
        </template>
    </HrFormDialog>
</template>

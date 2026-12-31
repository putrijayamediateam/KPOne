<script setup lang="ts">
// HR-3b overtime settings card. The rates are KPJaya's defaults (1.5x, 2x, 3x), set at the owner's instruction
// (HR-DEFAULTS, 2026-11-15); no role is ticked until HR ticks one, and nothing counts until Save.
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyCard from '@/components/hr/policies/PolicyCard.vue';
import PolicyFacts from '@/components/hr/policies/PolicyFacts.vue';
import PolicyVersions from '@/components/hr/policies/PolicyVersions.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateField } from '@/components/ui/date-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useOvertimeSettings } from '@/composables/hr/useOvertimeSettings';
import { formatRoleLabel } from '@/lib/displayLabels';
import { hrDate, HR_NOTE } from '@/lib/hr-ui';
import type { OvertimeSettingsCard } from './types';

const props = defineProps<{ card: OvertimeSettingsCard; today: string }>();

const { errors, form, toggle, save } = useOvertimeSettings(props);

const open = ref(false);
const facts = computed(() => {
    const now = props.card.current ?? props.card.suggested;

    return [
        {
            label: 'Roles that may claim overtime',
            value:
                (props.card.current?.roles ?? [])
                    .map((role) => formatRoleLabel(role))
                    .join(', ') || 'None',
        },
        { label: 'Normal day (×)', value: now.normalMultiplier },
        { label: 'Rest day (×)', value: now.restDayMultiplier },
        { label: 'Public holiday (×)', value: now.publicHolidayMultiplier },
        { label: 'Warn from (hours a week)', value: now.nearingHours },
        { label: 'Weekly limit (hours)', value: now.limitHours },
    ];
});
</script>

<template>
    <PolicyCard
        title="Overtime"
        :sub="
            card.current
                ? `In force since ${card.current.effectiveFrom}.`
                : undefined
        "
        data-test="overtime-settings"
    >
        <template #actions
            ><Button class="min-h-11 sm:min-h-9" @click="open = true"
                >Change overtime settings</Button
            ></template
        >
        <p v-if="!card.current" class="text-sm text-muted-foreground">
            Overtime is not set up yet. The rates below are KPJaya defaults and
            no role is ticked; nothing counts until you save.
        </p>
        <PolicyFacts :facts="facts" />
        <p
            v-if="!card.current"
            :class="HR_NOTE"
            data-test="overtime-defaults-label"
        >
            Rates 1.5x, 2x and 3x: set by KPJaya defaults at the owner's
            instruction; not professional advice. Check against current law
            before real pay.
        </p>
        <PolicyVersions
            title="Saved overtime versions"
            :rows="
                card.history.map((v) => ({
                    id: v.id,
                    text: `From ${v.effectiveFrom}: ${v.summary}`,
                    by: v.by,
                }))
            "
        />
        <HrFormDialog
            v-model:open="open"
            title="Change overtime settings"
            :hero="{
                label: 'Applies from',
                value: hrDate(form.effective_from) || 'Choose a date',
                detail: 'Decisions already made keep the settings they used.',
            }"
        >
            <form
                id="overtime-settings-form"
                class="grid gap-4"
                @submit.prevent="save(() => (open = false))"
            >
                <fieldset class="grid gap-2">
                    <legend class="mb-1 text-sm font-medium">
                        Roles that may claim overtime
                    </legend>
                    <div class="grid gap-x-4 sm:grid-cols-2">
                        <div
                            v-for="r in card.roleOptions"
                            :key="r.value"
                            class="flex min-h-11 items-center gap-2 sm:min-h-9"
                        >
                            <Checkbox
                                :id="`overtime-role-${r.value}`"
                                :model-value="form.roles.includes(r.value)"
                                @update:model-value="
                                    (v) => toggle(r.value, v === true)
                                "
                            />
                            <Label :for="`overtime-role-${r.value}`">{{
                                formatRoleLabel(r.value)
                            }}</Label>
                        </div>
                    </div>
                    <InputError :message="errors.roles" />
                </fieldset>
                <fieldset class="grid gap-3">
                    <legend class="mb-1 text-sm font-medium">
                        Multipliers (kept for payroll later; no money is worked
                        out here)
                    </legend>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div class="grid content-start gap-1">
                            <Label for="overtime-normal"
                                >Normal day (×) *</Label
                            >
                            <Input
                                id="overtime-normal"
                                v-model="form.normal_multiplier"
                                inputmode="decimal"
                                class="min-h-11 sm:min-h-9"
                            />
                            <InputError :message="errors.normal_multiplier" />
                        </div>
                        <div class="grid content-start gap-1">
                            <Label for="overtime-rest">Rest day (×) *</Label>
                            <Input
                                id="overtime-rest"
                                v-model="form.rest_day_multiplier"
                                inputmode="decimal"
                                class="min-h-11 sm:min-h-9"
                            />
                            <InputError :message="errors.rest_day_multiplier" />
                        </div>
                        <div class="grid content-start gap-1">
                            <Label for="overtime-holiday"
                                >Public holiday (×) *</Label
                            >
                            <Input
                                id="overtime-holiday"
                                v-model="form.public_holiday_multiplier"
                                inputmode="decimal"
                                class="min-h-11 sm:min-h-9"
                            />
                            <InputError
                                :message="errors.public_holiday_multiplier"
                            />
                        </div>
                    </div>
                </fieldset>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="grid content-start gap-1">
                        <Label for="overtime-nearing"
                            >Warn from (hours a week) *</Label
                        >
                        <Input
                            id="overtime-nearing"
                            v-model="form.nearing_hours"
                            inputmode="numeric"
                            class="min-h-11 sm:min-h-9"
                        />
                        <InputError :message="errors.nearing_hours" />
                    </div>
                    <div class="grid content-start gap-1">
                        <Label for="overtime-limit"
                            >Weekly limit (hours) *</Label
                        >
                        <Input
                            id="overtime-limit"
                            v-model="form.limit_hours"
                            inputmode="numeric"
                            class="min-h-11 sm:min-h-9"
                            aria-describedby="overtime-limit-help"
                        />
                        <p
                            id="overtime-limit-help"
                            class="text-xs text-muted-foreground"
                        >
                            A warning only. It never stops a clock-in or a
                            request.
                        </p>
                        <InputError :message="errors.limit_hours" />
                    </div>
                </div>
                <div class="grid content-start gap-1">
                    <Label for="overtime-effective-from">Applies from *</Label>
                    <DateField
                        id="overtime-effective-from"
                        v-model="form.effective_from"
                        aria-describedby="overtime-effective-help"
                    />
                    <p
                        id="overtime-effective-help"
                        class="text-xs text-muted-foreground"
                    >
                        Decisions already made keep the settings they used.
                    </p>
                    <InputError :message="errors.overtime_effective_from" />
                </div>
            </form>
            <template #foot>
                <Button type="button" variant="outline" @click="open = false"
                    >Cancel</Button
                >
                <Button
                    type="submit"
                    form="overtime-settings-form"
                    :disabled="form.processing"
                    >{{
                        form.processing ? 'Saving…' : 'Save overtime settings'
                    }}</Button
                >
            </template>
        </HrFormDialog>
    </PolicyCard>
</template>

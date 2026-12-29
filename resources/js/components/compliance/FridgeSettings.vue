<script setup lang="ts">
// HR-11b fridges (Settings tab, Director and Administrator). KPJaya ships no fridge and no temperature range: the clinic
// enters its own. 2 to 8 °C is only a hint, to confirm with the clinic's pharmacist or the vaccine supplier.
import { router, usePage } from '@inertiajs/vue3';
import { computed, reactive } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState, ErrorState } from '@/components/ui/state';
import type { FridgeSetting } from './fridgeTypes';
import { panelGroup, panelContent, panelLabel } from './panel';
import PanelPills from './PanelPills.vue';

const props = defineProps<{
    fridges: FridgeSetting[];
    branches: { id: number; name: string }[];
}>();
const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const base = '/clinic-compliance';
const branchOptions = computed(() =>
    props.branches.map((b) => ({ value: String(b.id), label: b.name })),
);
const sheet = reactive({
    open: false,
    fridge: null as FridgeSetting | null,
    branch: '',
    name: '',
    min: '',
    max: '',
    perDay: '1',
    expectBy: '',
    key: '',
    processing: false,
});
// The blue band in the panel: the fridge as it will be saved, from what is typed so far.
const preview = computed(() => {
    const branch = sheet.fridge
        ? sheet.fridge.branchName
        : (branchOptions.value.find((b) => b.value === sheet.branch)?.label ??
          '');
    const min = sheet.min.trim();
    const max = sheet.max.trim();
    const perDay = sheet.perDay.trim();
    const by = sheet.expectBy.trim();

    return {
        title: [sheet.name.trim() || 'New fridge', branch]
            .filter(Boolean)
            .join(' · '),
        line: [
            min && max ? `${min} to ${max} °C` : 'Range not typed yet',
            perDay
                ? `${perDay} reading${perDay === '1' ? '' : 's'} a day${by ? ` by ${by}` : ''}`
                : null,
        ]
            .filter(Boolean)
            .join(' · '),
    };
});
const openSheet = (f: FridgeSetting | null) =>
    Object.assign(sheet, {
        open: true,
        fridge: f,
        branch: f ? String(f.branchId) : '',
        name: f?.name ?? '',
        min: f?.min ?? '',
        max: f?.max ?? '',
        perDay: String(f?.readingsPerDay ?? 1),
        expectBy: f?.expectBy ?? '',
        key: crypto.randomUUID(),
        processing: false,
    });
const send = () => {
    sheet.processing = true;
    router.post(
        `${base}/fridges`,
        {
            ...(sheet.fridge
                ? {
                      fridge_id: sheet.fridge.id,
                      expected_lock_version: sheet.fridge.lockVersion,
                  }
                : { branch_id: sheet.branch }),
            name: sheet.name,
            min: sheet.min,
            max: sheet.max,
            readings_per_day: sheet.perDay,
            expect_by: sheet.expectBy,
            idempotency_key: sheet.key,
        },
        {
            preserveScroll: true,
            onSuccess: () => (sheet.open = false),
            onFinish: () => (sheet.processing = false),
        },
    );
};
const archive = (f: FridgeSetting) =>
    router.post(
        `${base}/fridges/${f.id}/archive`,
        {
            expected_lock_version: f.lockVersion,
            idempotency_key: crypto.randomUUID(),
        },
        { preserveScroll: true },
    );
</script>

<template>
    <section
        id="vaccine-fridges"
        class="flex scroll-mt-20 flex-col gap-3"
        aria-label="Fridges"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold">Vaccine fridges</h2>
                <p class="text-sm text-muted-foreground">
                    KPJaya ships no fridge and no temperature range. Type the
                    range your pharmacist or vaccine supplier gives you.
                </p>
            </div>
            <Button
                type="button"
                class="min-h-11 lg:min-h-9"
                data-test="add-fridge"
                @click="openSheet(null)"
                >Add a fridge</Button
            >
        </div>
        <EmptyState
            v-if="!fridges.length"
            title="No fridges yet."
            description="Add each vaccine fridge with its branch and allowed range."
        />
        <ul v-else class="flex flex-col gap-3">
            <li
                v-for="f in fridges"
                :key="f.id"
                class="flex flex-wrap items-center justify-between gap-3 rounded-[14px] bg-card p-4 shadow-card"
            >
                <div class="min-w-0">
                    <p class="text-sm font-semibold break-words">
                        {{ f.name }}
                        <span
                            v-if="!f.isActive"
                            class="text-xs font-normal text-muted-foreground"
                            >· archived</span
                        >
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ f.branchName }} · Allowed {{ f.min }} to
                        {{ f.max }} °C · {{ f.readingsPerDay }}
                        {{ f.readingsPerDay === 1 ? 'reading' : 'readings' }} a
                        day<template v-if="f.expectBy">
                            · expect by {{ f.expectBy }}</template
                        >
                    </p>
                </div>
                <div v-if="f.isActive" class="flex gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 lg:min-h-9"
                        @click="openSheet(f)"
                        >Edit<span class="sr-only"> {{ f.name }}</span></Button
                    >
                    <Button
                        type="button"
                        variant="outline"
                        class="min-h-11 lg:min-h-9"
                        @click="archive(f)"
                        >Archive<span class="sr-only">
                            {{ f.name }}</span
                        ></Button
                    >
                </div>
            </li>
        </ul>

        <Dialog
            :open="sheet.open"
            @update:open="(v: boolean) => (sheet.open = v)"
        >
            <DialogContent
                class="confirm-card form-card sm:max-w-[640px]"
                :class="panelContent"
                data-test="fridge-sheet"
            >
                <DialogTitle>{{
                    sheet.fridge ? 'Edit fridge' : 'Add a fridge'
                }}</DialogTitle>
                <ConfirmHero
                    label="Fridge"
                    :value="preview.title"
                    :detail="preview.line"
                />
                <div class="form-panel">
                    <DialogDescription
                        >Hint: many vaccines are kept at 2 to 8 °C. Confirm the
                        range with your pharmacist or vaccine supplier. A change
                        of range applies to new readings
                        only.</DialogDescription
                    >
                    <form
                        id="fridge-form"
                        class="grid gap-4"
                        @submit.prevent="send"
                    >
                        <ErrorState
                            v-if="errors.compliance"
                            :message="errors.compliance"
                        />

                        <section :class="panelGroup">
                            <h3 class="text-sm font-semibold">Fridge</h3>
                            <div v-if="!sheet.fridge" class="grid gap-1.5">
                                <p id="fridge-branch-label" :class="panelLabel">
                                    Branch *
                                </p>
                                <PanelPills
                                    v-if="branchOptions.length <= 4"
                                    v-model="sheet.branch"
                                    :options="branchOptions"
                                    labelledby="fridge-branch-label"
                                />
                                <OperationalSelect
                                    v-else
                                    id="fridge-branch"
                                    v-model="sheet.branch"
                                    labelledby="fridge-branch-label"
                                    trigger-class="max-lg:h-11"
                                    label="Branch"
                                    placeholder="Choose"
                                    :options="branchOptions"
                                    :invalid="!!errors.branch_id"
                                />
                                <InputError :message="errors.branch_id" />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="fridge-name">Name *</Label>
                                <Input
                                    id="fridge-name"
                                    v-model="sheet.name"
                                    maxlength="80"
                                    class="max-lg:h-11"
                                    :aria-invalid="!!errors.name"
                                />
                                <InputError :message="errors.name" />
                            </div>
                        </section>
                        <section :class="panelGroup">
                            <h3 class="text-sm font-semibold">Allowed range</h3>
                            <div class="grid grid-cols-2 gap-3">
                                <div class="grid gap-1.5">
                                    <Label for="fridge-min"
                                        >Lowest allowed (°C) *</Label
                                    >
                                    <Input
                                        id="fridge-min"
                                        v-model="sheet.min"
                                        inputmode="decimal"
                                        class="max-lg:h-11"
                                        :aria-invalid="!!errors.min"
                                    />
                                    <InputError :message="errors.min" />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="fridge-max"
                                        >Highest allowed (°C) *</Label
                                    >
                                    <Input
                                        id="fridge-max"
                                        v-model="sheet.max"
                                        inputmode="decimal"
                                        class="max-lg:h-11"
                                        :aria-invalid="!!errors.max"
                                    />
                                    <InputError :message="errors.max" />
                                </div>
                            </div>
                        </section>
                        <section :class="panelGroup">
                            <h3 class="text-sm font-semibold">Readings</h3>
                            <div class="grid gap-3 sm:grid-cols-2">
                                <div class="grid gap-1.5">
                                    <Label for="fridge-per-day"
                                        >Readings expected a day *</Label
                                    >
                                    <Input
                                        id="fridge-per-day"
                                        v-model="sheet.perDay"
                                        inputmode="numeric"
                                        class="max-lg:h-11"
                                        :aria-invalid="
                                            !!errors.readings_per_day
                                        "
                                    />
                                    <InputError
                                        :message="errors.readings_per_day"
                                    />
                                </div>
                                <div class="grid gap-1.5">
                                    <Label for="fridge-expect-by"
                                        >Expect the readings by (optional,
                                        hh:mm)</Label
                                    >
                                    <Input
                                        id="fridge-expect-by"
                                        v-model="sheet.expectBy"
                                        placeholder="10:00"
                                        class="max-lg:h-11"
                                        :aria-invalid="!!errors.expect_by"
                                    />
                                    <InputError :message="errors.expect_by" />
                                </div>
                            </div>
                        </section>
                    </form>
                </div>
                <div class="confirm-actions">
                    <Button
                        type="button"
                        variant="secondary"
                        @click="sheet.open = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="fridge-form"
                        :disabled="sheet.processing"
                        >Save fridge</Button
                    >
                </div></DialogContent
            >
        </Dialog>
    </section>
</template>

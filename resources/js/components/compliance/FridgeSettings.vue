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
import { ErrorState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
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
        <Teleport defer to="#settings-actions"
            ><Button data-test="add-fridge" @click="openSheet(null)"
                >Add fridge</Button
            ></Teleport
        >
        <section
            class="rounded-2xl bg-card p-3 shadow-card sm:p-4 dark:ring-1 dark:ring-white/5"
        >
            <p
                v-if="!fridges.length"
                class="py-8 text-center text-[14px] text-muted-foreground"
            >
                No fridges yet.
            </p>
            <table v-else class="w-full text-left text-[14px]">
                <thead>
                    <tr
                        class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                    >
                        <th>Fridge</th>
                        <th class="max-sm:hidden">Location</th>
                        <th>Allowed range</th>
                        <th class="max-md:hidden">Readings per day</th>
                        <th class="max-sm:hidden">Status</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="f in fridges"
                        :key="f.id"
                        class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                    >
                        <td class="font-semibold">
                            {{ f.name
                            }}<span
                                class="block text-[13px] font-normal text-muted-foreground sm:hidden"
                                >{{ f.branchName }}</span
                            >
                        </td>
                        <td class="max-sm:hidden">{{ f.branchName }}</td>
                        <td class="tabular-nums">
                            {{ f.min }} – {{ f.max }} °C
                        </td>
                        <td class="tabular-nums max-md:hidden">
                            {{ f.readingsPerDay
                            }}<template v-if="f.expectBy">
                                (by {{ f.expectBy }})</template
                            >
                        </td>
                        <td class="max-sm:hidden">
                            <StatusBadge
                                :status="f.isActive ? 'active' : 'archived'"
                                :label="f.isActive ? 'Active' : 'Archived'"
                                :tone="f.isActive ? 'success' : 'neutral'"
                            />
                        </td>
                        <td class="text-right">
                            <Button
                                v-if="f.isActive"
                                variant="outline"
                                size="sm"
                                class="rounded-full"
                                @click="openSheet(f)"
                                >Edit<span class="sr-only">
                                    {{ f.name }}, {{ f.branchName }}</span
                                ></Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
        </section>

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
                                        >Readings per day *</Label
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
                                        >Due time (hh:mm)</Label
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
                    <div v-if="sheet.fridge" class="form-more !justify-start">
                        <button
                            type="button"
                            class="text-destructive"
                            @click="
                                archive(sheet.fridge);
                                sheet.open = false;
                            "
                        >
                            Archive fridge
                        </button>
                    </div>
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

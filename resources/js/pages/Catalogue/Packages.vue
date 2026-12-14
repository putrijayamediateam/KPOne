<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import InventoryHubLinks from '@/components/inventory/InventoryHubLinks.vue';
import InventoryHubTabs from '@/components/inventory/InventoryHubTabs.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';

// PKG-1 (owner, 14 Dec 2026; docs/teams/catalogue-settings/PACKAGE-DESIGN.md): packages, their contents and the rules
// that decide when the doctor is shown one. The package price comes in PKG-2; suggestions on Consultation in PKG-3.
type ItemType = 'service' | 'medicine';
type Option = {
    type: ItemType;
    publicId: string;
    code: string;
    name: string;
    unit: string;
};
type PackageItem = Option & { quantity: string };
type PackageRow = {
    publicId: string;
    code: string;
    name: string;
    doctorNote: string | null;
    isActive: boolean;
    lockVersion: number;
    rules: {
        minAge: number | null;
        maxAge: number | null;
        sex: 'female' | 'male' | null;
        minBmi: number | null;
        maxBmi: number | null;
        diagnoses: Array<{ id: number; name: string }>;
    };
    items: PackageItem[];
};

const props = defineProps<{
    packages: PackageRow[];
    options: {
        services: Option[];
        medicines: Option[];
        diagnoses: Array<{ id: number; name: string }>;
    };
}>();

const selectedId = ref<string | null>(props.packages[0]?.publicId ?? null);
const selected = computed(
    () =>
        props.packages.find((row) => row.publicId === selectedId.value) ??
        props.packages[0] ??
        null,
);
const activeCount = computed(
    () => props.packages.filter((row) => row.isActive).length,
);

const ruleText = (row: PackageRow): string => {
    const parts: string[] = [];

    if (row.rules.diagnoses.length) {
        parts.push(
            `Diagnosis: ${row.rules.diagnoses.map((d) => d.name).join(' or ')}`,
        );
    }

    if (row.rules.sex) {
        parts.push(row.rules.sex === 'female' ? 'Female' : 'Male');
    }

    if (row.rules.minAge !== null && row.rules.maxAge !== null) {
        parts.push(`Age ${row.rules.minAge} to ${row.rules.maxAge}`);
    } else if (row.rules.minAge !== null) {
        parts.push(`Age ${row.rules.minAge}+`);
    } else if (row.rules.maxAge !== null) {
        parts.push(`Age up to ${row.rules.maxAge}`);
    }

    if (row.rules.minBmi !== null && row.rules.maxBmi !== null) {
        parts.push(`BMI ${row.rules.minBmi} to ${row.rules.maxBmi}`);
    } else if (row.rules.minBmi !== null) {
        parts.push(`BMI ${row.rules.minBmi}+`);
    } else if (row.rules.maxBmi !== null) {
        parts.push(`BMI up to ${row.rules.maxBmi}`);
    }

    return parts.length
        ? parts.join(' · ')
        : 'No rules: never suggested automatically';
};
const contentsText = (row: PackageRow): string =>
    row.items
        .map((item) =>
            item.quantity === '1'
                ? item.name
                : `${item.name} × ${item.quantity}`,
        )
        .join(' · ');

// Create and edit share one dialog.
const editing = ref<PackageRow | null>(null);
const dialogOpen = ref(false);
const form = useForm({
    idempotency_key: '',
    lock_version: 0,
    code: '',
    display_name: '',
    doctor_note: '',
    rule_min_age: '' as string | number,
    rule_max_age: '' as string | number,
    rule_sex: '',
    rule_min_bmi: '' as string | number,
    rule_max_bmi: '' as string | number,
    items: [] as Array<{ type: ItemType; public_id: string; quantity: string }>,
    diagnosis_ids: [] as number[],
});
const openForm = (row: PackageRow | null) => {
    editing.value = row;
    form.clearErrors();
    form.idempotency_key = crypto.randomUUID();
    form.lock_version = row?.lockVersion ?? 0;
    form.code = row?.code ?? '';
    form.display_name = row?.name ?? '';
    form.doctor_note = row?.doctorNote ?? '';
    form.rule_min_age = row?.rules.minAge ?? '';
    form.rule_max_age = row?.rules.maxAge ?? '';
    form.rule_sex = row?.rules.sex ?? '';
    form.rule_min_bmi = row?.rules.minBmi ?? '';
    form.rule_max_bmi = row?.rules.maxBmi ?? '';
    form.items = (row?.items ?? []).map((item) => ({
        type: item.type,
        public_id: item.publicId,
        quantity: item.quantity,
    }));
    form.diagnosis_ids = row?.rules.diagnoses.map((d) => d.id) ?? [];
    dialogOpen.value = true;
};

const allOptions = computed(() => [
    ...props.options.services,
    ...props.options.medicines,
]);
const optionFor = (type: ItemType, publicId: string) =>
    allOptions.value.find(
        (option) => option.type === type && option.publicId === publicId,
    );
const addChoice = ref('');
const addChoices = computed(() => [
    { value: '', label: 'Choose a service or medicine' },
    ...allOptions.value
        .filter(
            (option) =>
                !form.items.some(
                    (item) =>
                        item.type === option.type &&
                        item.public_id === option.publicId,
                ),
        )
        .map((option) => ({
            value: `${option.type}:${option.publicId}`,
            label: `${option.type === 'service' ? 'Service' : 'Medicine'} · ${option.name} (${option.code})`,
        })),
]);
const addItem = (value: string | number) => {
    const [type, publicId] = String(value).split(':') as [ItemType, string];

    if (publicId) {
        form.items.push({ type, public_id: publicId, quantity: '1' });
    }

    addChoice.value = '';
};
const sexOptions = [
    { value: '', label: 'Any' },
    { value: 'female', label: 'Female' },
    { value: 'male', label: 'Male' },
];
const toggleDiagnosis = (id: number, checked: boolean) => {
    form.diagnosis_ids = checked
        ? [...form.diagnosis_ids, id]
        : form.diagnosis_ids.filter((value) => value !== id);
};
const itemError = (index: number): string | undefined => {
    const errors = form.errors as Record<string, string>;

    return (
        errors[`items.${index}.public_id`] ?? errors[`items.${index}.quantity`]
    );
};

const submit = () => {
    const blankToNull = (value: string | number) =>
        value === '' ? null : value;
    form.transform((data) => ({
        ...data,
        lock_version: editing.value ? data.lock_version : undefined,
        rule_min_age: blankToNull(data.rule_min_age),
        rule_max_age: blankToNull(data.rule_max_age),
        rule_sex: data.rule_sex || null,
        rule_min_bmi: blankToNull(data.rule_min_bmi),
        rule_max_bmi: blankToNull(data.rule_max_bmi),
    }));
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            dialogOpen.value = false;
        },
    };

    if (editing.value) {
        form.patch(`/catalogue/packages/${editing.value.publicId}`, options);
    } else {
        form.post('/catalogue/packages', options);
    }
};

// Archive and make active again, each confirmed.
const pendingToggle = ref<PackageRow | null>(null);
const toggleBusy = ref(false);
const toggleError = ref('');
const confirmToggle = () => {
    const row = pendingToggle.value;

    if (!row) {
        return;
    }

    toggleBusy.value = true;
    toggleError.value = '';
    router.post(
        `/catalogue/packages/${row.publicId}/${row.isActive ? 'archive' : 'activate'}`,
        { lock_version: row.lockVersion, idempotency_key: crypto.randomUUID() },
        {
            preserveScroll: true,
            onSuccess: () => {
                pendingToggle.value = null;
            },
            onError: (errors) => {
                toggleError.value =
                    Object.values(errors)[0] ?? 'The package was not changed.';
            },
            onFinish: () => {
                toggleBusy.value = false;
            },
        },
    );
};
</script>

<template>
    <PageFrame width="wide">
        <PageHeader
            class="text-base"
            title="Catalogue"
            description="Packages: a set of services and medicines with one price, suggested to doctors."
        >
            <template #actions>
                <InventoryHubLinks current="catalogue" />
                <Button data-testid="package-new" @click="openForm(null)"
                    >+ New package</Button
                >
            </template>
        </PageHeader>
        <InventoryHubTabs hub="catalogue" current="packages" />

        <div
            class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,1fr)_340px] xl:items-start"
        >
            <section
                class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card"
                aria-label="Packages"
            >
                <div class="flex flex-wrap items-baseline gap-2 px-4 pt-4 pb-2">
                    <h2 class="text-[15px] font-semibold">Packages</h2>
                    <span class="text-sm text-muted-foreground"
                        >{{ activeCount }} active · Self-pay only · no extra
                        discount</span
                    >
                </div>
                <EmptyState
                    v-if="packages.length === 0"
                    class="m-4"
                    title="Set up the first package"
                    description="Bundle services and medicines, and choose when doctors are shown it. The package price comes next."
                />
                <table v-else class="w-full table-fixed text-sm">
                    <thead>
                        <tr class="text-left text-xs text-muted-foreground">
                            <th class="w-28 px-4 py-2 font-medium">Code</th>
                            <th class="px-2 py-2 font-medium">
                                Package and contents
                            </th>
                            <th
                                class="hidden px-2 py-2 font-medium lg:table-cell"
                            >
                                Suggest to doctors when
                            </th>
                            <th class="w-24 px-4 py-2 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="row in packages"
                            :key="row.publicId"
                            class="cursor-pointer border-t"
                            :class="
                                row.publicId === selected?.publicId
                                    ? 'bg-primary/5 shadow-[inset_3px_0_0_var(--primary)]'
                                    : 'hover:bg-muted/40'
                            "
                            :data-testid="`package-row-${row.code}`"
                            @click="selectedId = row.publicId"
                        >
                            <td class="px-4 py-3 align-top text-xs">
                                {{ row.code }}
                            </td>
                            <td class="min-w-0 px-2 py-3 align-top">
                                <div class="font-semibold">{{ row.name }}</div>
                                <div
                                    class="truncate text-xs text-muted-foreground"
                                    :title="contentsText(row)"
                                >
                                    {{ contentsText(row) }}
                                </div>
                                <div
                                    class="mt-1 text-xs text-muted-foreground lg:hidden"
                                >
                                    {{ ruleText(row) }}
                                </div>
                            </td>
                            <td
                                class="hidden px-2 py-3 align-top text-xs lg:table-cell"
                            >
                                {{ ruleText(row) }}
                            </td>
                            <td class="px-4 py-3 align-top">
                                <StatusBadge
                                    :status="
                                        row.isActive ? 'active' : 'archived'
                                    "
                                    :tone="row.isActive ? 'success' : 'neutral'"
                                />
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>

            <aside
                v-if="selected"
                class="overflow-hidden rounded-2xl bg-card shadow-card"
                aria-label="Selected package"
                data-testid="package-detail"
            >
                <div class="bg-primary px-4 py-3 text-primary-foreground">
                    <div class="text-[11px] opacity-85">
                        Selected · {{ selected.code }}
                    </div>
                    <div class="text-base font-semibold">
                        {{ selected.name }}
                    </div>
                    <div class="text-xs opacity-85">
                        Package · {{ selected.items.length }}
                        {{ selected.items.length === 1 ? 'item' : 'items' }} ·
                        Self-pay
                    </div>
                </div>
                <div class="grid gap-3 px-4 py-3 text-sm">
                    <div>
                        <div class="font-semibold">Contents</div>
                        <div
                            v-for="item in selected.items"
                            :key="`${item.type}:${item.publicId}`"
                            class="flex justify-between gap-2"
                        >
                            <span>{{ item.name }} × {{ item.quantity }}</span>
                            <span class="text-xs text-muted-foreground">{{
                                item.type === 'service' ? 'Service' : 'Medicine'
                            }}</span>
                        </div>
                        <p class="mt-1 text-xs text-muted-foreground">
                            The package price is set in the next step (PKG-2).
                        </p>
                    </div>
                    <div>
                        <div class="font-semibold">Suggest to doctors when</div>
                        <div>{{ ruleText(selected) }}</div>
                    </div>
                    <div v-if="selected.doctorNote">
                        <div class="font-semibold">Note for the doctor</div>
                        <div>{{ selected.doctorNote }}</div>
                    </div>
                    <div class="flex gap-2">
                        <Button
                            class="flex-1"
                            variant="outline"
                            data-testid="package-edit"
                            @click="openForm(selected)"
                            >Edit package</Button
                        >
                        <Button
                            variant="ghost"
                            :class="selected.isActive ? 'text-destructive' : ''"
                            @click="pendingToggle = selected"
                            >{{
                                selected.isActive ? 'Archive' : 'Make active'
                            }}</Button
                        >
                    </div>
                </div>
            </aside>
        </div>

        <Dialog v-model:open="dialogOpen">
            <DialogContent
                class="max-h-[calc(100dvh-1rem)] overflow-y-auto p-4 sm:max-w-3xl sm:p-6"
            >
                <DialogHeader>
                    <DialogTitle>{{
                        editing ? `Edit ${editing.code}` : 'New package'
                    }}</DialogTitle>
                    <DialogDescription
                        >What is inside, and when doctors are shown it. Only
                        doctors see suggestions.</DialogDescription
                    >
                </DialogHeader>
                <form
                    id="package-form"
                    class="grid gap-5"
                    @submit.prevent="submit"
                >
                    <div class="grid gap-3 sm:grid-cols-[160px_1fr]">
                        <div class="grid gap-1.5">
                            <Label for="package-code">Code</Label>
                            <Input
                                id="package-code"
                                v-model="form.code"
                                placeholder="PKG-HTN"
                                maxlength="32"
                            />
                            <InputError :message="form.errors.code" />
                        </div>
                        <div class="grid gap-1.5">
                            <Label for="package-name">Package name</Label>
                            <Input
                                id="package-name"
                                v-model="form.display_name"
                                placeholder="Hypertension check package"
                                maxlength="120"
                            />
                            <InputError :message="form.errors.display_name" />
                        </div>
                    </div>

                    <fieldset class="grid gap-2">
                        <legend class="mb-1 text-sm font-semibold">
                            Contents
                        </legend>
                        <div
                            v-for="(item, index) in form.items"
                            :key="`${item.type}:${item.public_id}`"
                            class="grid gap-1"
                        >
                            <div class="flex items-center gap-2">
                                <span class="min-w-0 flex-1 truncate text-sm"
                                    >{{
                                        optionFor(item.type, item.public_id)
                                            ?.name ?? 'No longer active'
                                    }}
                                    <span class="text-xs text-muted-foreground"
                                        >·
                                        {{
                                            item.type === 'service'
                                                ? 'Service'
                                                : 'Medicine'
                                        }}</span
                                    ></span
                                >
                                <Label
                                    :for="`package-qty-${index}`"
                                    class="sr-only"
                                    >Quantity</Label
                                >
                                <Input
                                    :id="`package-qty-${index}`"
                                    v-model="item.quantity"
                                    class="w-20"
                                    inputmode="decimal"
                                />
                                <Button
                                    type="button"
                                    variant="ghost"
                                    size="sm"
                                    :aria-label="`Remove ${optionFor(item.type, item.public_id)?.name ?? 'item'}`"
                                    @click="form.items.splice(index, 1)"
                                    >Remove</Button
                                >
                            </div>
                            <InputError :message="itemError(index)" />
                        </div>
                        <OperationalSelect
                            id="package-add-item"
                            v-model="addChoice"
                            label="Add a service or medicine"
                            :options="addChoices"
                            @update:model-value="addItem"
                        />
                        <InputError :message="form.errors.items" />
                    </fieldset>

                    <fieldset class="grid gap-3">
                        <legend class="mb-1 text-sm font-semibold">
                            Suggest to doctors when
                        </legend>
                        <p class="-mt-2 text-xs text-muted-foreground">
                            Every rule you fill in must match. With no rules the
                            package is never suggested automatically.
                        </p>
                        <div class="grid gap-3 sm:grid-cols-5">
                            <div class="grid gap-1.5">
                                <Label for="package-min-age">Age from</Label>
                                <Input
                                    id="package-min-age"
                                    v-model="form.rule_min_age"
                                    inputmode="numeric"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="package-max-age">Age to</Label>
                                <Input
                                    id="package-max-age"
                                    v-model="form.rule_max_age"
                                    inputmode="numeric"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label id="package-sex-label">Sex</Label>
                                <OperationalSelect
                                    id="package-sex"
                                    v-model="form.rule_sex"
                                    label="Sex"
                                    labelledby="package-sex-label"
                                    :options="sexOptions"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="package-min-bmi">BMI from</Label>
                                <Input
                                    id="package-min-bmi"
                                    v-model="form.rule_min_bmi"
                                    inputmode="decimal"
                                />
                            </div>
                            <div class="grid gap-1.5">
                                <Label for="package-max-bmi">BMI to</Label>
                                <Input
                                    id="package-max-bmi"
                                    v-model="form.rule_max_bmi"
                                    inputmode="decimal"
                                />
                            </div>
                        </div>
                        <InputError
                            :message="
                                form.errors.rule_min_age ??
                                form.errors.rule_max_age ??
                                form.errors.rule_sex ??
                                form.errors.rule_min_bmi ??
                                form.errors.rule_max_bmi
                            "
                        />
                        <div class="grid gap-1.5">
                            <span class="text-sm font-medium"
                                >Diagnoses (any one of them)</span
                            >
                            <p
                                v-if="options.diagnoses.length === 0"
                                class="text-xs text-muted-foreground"
                            >
                                No approved diagnoses yet. They come from
                                Consultation settings.
                            </p>
                            <div
                                v-else
                                class="flex max-h-40 flex-wrap gap-2 overflow-y-auto"
                            >
                                <label
                                    v-for="diagnosis in options.diagnoses"
                                    :key="diagnosis.id"
                                    class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="
                                            form.diagnosis_ids.includes(
                                                diagnosis.id,
                                            )
                                        "
                                        @change="
                                            toggleDiagnosis(
                                                diagnosis.id,
                                                (
                                                    $event.target as HTMLInputElement
                                                ).checked,
                                            )
                                        "
                                    />
                                    {{ diagnosis.name }}
                                </label>
                            </div>
                            <InputError :message="form.errors.diagnosis_ids" />
                        </div>
                    </fieldset>

                    <div class="grid gap-1.5">
                        <Label for="package-note"
                            >Note for the doctor (optional)</Label
                        >
                        <Input
                            id="package-note"
                            v-model="form.doctor_note"
                            maxlength="500"
                            placeholder="Fasting 8 hours before the blood test"
                        />
                        <InputError :message="form.errors.doctor_note" />
                    </div>
                    <InputError
                        :message="
                            (form.errors as Record<string, string>)
                                .lock_version ??
                            (form.errors as Record<string, string>).package
                        "
                    />
                </form>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        @click="dialogOpen = false"
                        >Cancel</Button
                    >
                    <Button
                        type="submit"
                        form="package-form"
                        :disabled="form.processing"
                        data-testid="package-save"
                        >{{
                            form.processing ? 'Saving…' : 'Save package'
                        }}</Button
                    >
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <OperationalConfirmDialog
            :open="pendingToggle !== null"
            :title="
                pendingToggle?.isActive
                    ? 'Archive package'
                    : 'Make package active'
            "
            :description="
                pendingToggle?.isActive
                    ? `${pendingToggle?.name} will no longer be suggested to doctors. You can make it active again later.`
                    : `${pendingToggle?.name} will be suggested to doctors again when its rules match.`
            "
            :confirm-label="pendingToggle?.isActive ? 'Archive' : 'Make active'"
            :destructive="pendingToggle?.isActive ?? false"
            :processing="toggleBusy"
            :error="toggleError"
            @update:open="
                (open) => {
                    if (!open) pendingToggle = null;
                }
            "
            @confirm="confirmToggle"
        />
    </PageFrame>
</template>

<script setup lang="ts">
import { Check, X } from '@lucide/vue';
import IrisSparkle from '@/components/agents/IrisSparkle.vue';
import { Button } from '@/components/ui/button';
import type { IrisConsultationSuggestions } from '@/types/clinical';

// Iris slice 2 (docs/agents/AI-CONSULTATION-DESIGN.md section 1): proposals only. "Add" fills the doctor's own draft; nothing is
// saved until the doctor saves, and a medicine matching a recorded allergy has no Add button.
defineProps<{
    suggestions: IrisConsultationSuggestions;
    addedDiagnoses: string[];
    addedMedicines: string[];
}>();

defineEmits<{
    addDiagnosis: [name: string];
    addMedicine: [
        item: IrisConsultationSuggestions['medicines'][number]['item'],
    ];
    dismiss: [];
}>();
</script>

<template>
    <section
        class="space-y-3 rounded-2xl bg-primary/5 p-4 dark:bg-white/5 dark:ring-1 dark:ring-white/10"
        aria-labelledby="iris-suggestions-heading"
        data-testid="iris-suggestions"
    >
        <div class="flex items-start gap-3">
            <IrisSparkle :size="20" class="mt-0.5 shrink-0" />
            <div class="min-w-0 flex-1">
                <h2 id="iris-suggestions-heading" class="font-semibold">
                    Suggestions from Iris
                </h2>
                <p class="text-[12.5px] text-muted-foreground">
                    Check each one; nothing is saved until you save.
                </p>
            </div>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="min-h-11 rounded-full lg:min-h-9"
                data-testid="iris-dismiss"
                @click="$emit('dismiss')"
            >
                <X class="size-4" />
                Dismiss
            </Button>
        </div>

        <p
            v-if="
                !suggestions.diagnoses.length &&
                !suggestions.medicines.length &&
                !suggestions.missing.length &&
                !suggestions.packages?.length
            "
            class="text-sm text-muted-foreground"
        >
            Iris found nothing to suggest for this note.
        </p>

        <div v-if="suggestions.diagnoses.length" class="space-y-1.5">
            <h3 class="text-sm font-medium">Diagnoses</h3>
            <ul class="divide-y overflow-hidden rounded-2xl bg-card">
                <li
                    v-for="name in suggestions.diagnoses"
                    :key="name"
                    class="flex items-center gap-3 px-3.5 py-2"
                    data-testid="iris-diagnosis"
                >
                    <span class="min-w-0 flex-1 text-sm">{{ name }}</span>
                    <span
                        v-if="addedDiagnoses.includes(name)"
                        class="inline-flex items-center gap-1 text-xs font-medium text-success"
                        ><Check class="size-3.5" />Added</span
                    >
                    <Button
                        v-else
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 rounded-full lg:min-h-8"
                        @click="$emit('addDiagnosis', name)"
                    >
                        Add<span class="sr-only"> {{ name }}</span>
                    </Button>
                </li>
            </ul>
        </div>

        <div v-if="suggestions.medicines.length" class="space-y-1.5">
            <h3 class="text-sm font-medium">Medicines from the catalogue</h3>
            <ul class="divide-y overflow-hidden rounded-2xl bg-card">
                <li
                    v-for="row in suggestions.medicines"
                    :key="row.item.publicId"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 px-3.5 py-2"
                    data-testid="iris-medicine"
                >
                    <span
                        class="min-w-0 flex-1 text-sm"
                        :class="
                            row.allergen
                                ? 'text-muted-foreground line-through'
                                : ''
                        "
                        >{{ row.item.displayName }}</span
                    >
                    <span
                        v-if="row.allergen"
                        class="rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-medium text-warning-strong"
                        data-testid="iris-medicine-allergy"
                        >Allergy recorded: {{ row.allergen }}</span
                    >
                    <span
                        v-else-if="addedMedicines.includes(row.item.publicId)"
                        class="inline-flex items-center gap-1 text-xs font-medium text-success"
                        ><Check class="size-3.5" />Added to the plan</span
                    >
                    <Button
                        v-else
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 rounded-full lg:min-h-8"
                        @click="$emit('addMedicine', row.item)"
                    >
                        Add<span class="sr-only">
                            {{ row.item.displayName }}</span
                        >
                    </Button>
                </li>
            </ul>
            <p class="text-xs text-muted-foreground">
                Added with the catalogue's usual directions. Check the quantity,
                dosage and directions before you save the plan.
            </p>
        </div>

        <p
            v-if="suggestions.packages?.length"
            class="text-sm"
            data-testid="iris-packages-note"
        >
            {{
                suggestions.packages.length === 1
                    ? `Iris suggests a package: ${suggestions.packages[0].name}. It is with the package suggestions above the treatment plan.`
                    : `Iris suggests ${suggestions.packages.length} packages. They are with the package suggestions above the treatment plan.`
            }}
        </p>

        <div v-if="suggestions.missing.length" class="space-y-1.5">
            <h3 class="text-sm font-medium">Missing from the note</h3>
            <ul class="flex flex-wrap gap-2">
                <li
                    v-for="line in suggestions.missing"
                    :key="line"
                    class="rounded-full bg-card px-3 py-1 text-xs"
                    data-testid="iris-missing"
                >
                    {{ line }}
                </li>
            </ul>
        </div>
    </section>
</template>

<script setup lang="ts">
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import type { ClinicalPackageSuggestion } from '@/types/clinical';

// PKG-3 (owner, 14 Dec 2026; PACKAGE-DESIGN.md section 1): soft package suggestions above the treatment section, for
// the attending doctor only. Rules only. "Not now" hides a card for this visit only; it is kept in this browser and
// changes no clinic record. PKG-4a: "Add package" puts the contents into the treatment plan draft; the doctor saves it.
const props = defineProps<{
    suggestions: ClinicalPackageSuggestion[];
    visitNumber: string;
    // Packages already in the saved plan are not suggested again.
    inPlan: string[];
    // Returns why the package could not be added, or null when it was.
    add: (card: ClinicalPackageSuggestion) => string | null;
}>();
const added = ref<string[]>([]);
const message = ref<{ text: string; ok: boolean } | null>(null);
const addPackage = (card: ClinicalPackageSuggestion) => {
    const refused = props.add(card);
    message.value = refused
        ? { text: refused, ok: false }
        : {
              text: `${card.name} added. Check the directions, then save the treatment plan.`,
              ok: true,
          };

    if (!refused) {
        added.value = [...added.value, card.publicId];
    }
};

const storageKey = computed(
    () => `kpjaya.package-not-now.${props.visitNumber}`,
);
const readHidden = (): string[] => {
    try {
        const value = JSON.parse(
            window.localStorage.getItem(storageKey.value) ?? '[]',
        );

        return Array.isArray(value) ? value.map(String) : [];
    } catch {
        return [];
    }
};
const hidden = ref<string[]>(readHidden());
const shown = computed(() =>
    props.suggestions.filter(
        (card) =>
            !hidden.value.includes(card.publicId) &&
            !props.inPlan.includes(card.publicId),
    ),
);
const notNow = (publicId: string) => {
    hidden.value = [...hidden.value, publicId];

    try {
        window.localStorage.setItem(
            storageKey.value,
            JSON.stringify(hidden.value),
        );
    } catch {
        // Private browsing may refuse storage; the card stays hidden until the page reloads.
    }
};
const rm = (sen: number) => `RM ${(sen / 100).toFixed(2)}`;
</script>

<template>
    <section
        v-if="shown.length"
        class="mb-4 rounded-2xl border border-dashed border-primary/30 bg-primary/5 p-3"
        aria-label="Suggested packages"
        data-testid="package-suggestions"
    >
        <div class="mb-2 flex flex-wrap items-baseline gap-2">
            <h3 class="text-sm font-semibold">Suggested packages</h3>
            <span class="text-xs text-muted-foreground"
                >{{ shown.length }}
                {{ shown.length === 1 ? 'match' : 'matches' }} for this visit ·
                doctor only</span
            >
        </div>
        <div class="grid gap-2 lg:grid-cols-2">
            <article
                v-for="card in shown"
                :key="card.publicId"
                class="flex flex-col gap-1 rounded-xl bg-card p-3 shadow-card"
                :data-testid="`package-suggestion-${card.code}`"
            >
                <div class="flex items-baseline justify-between gap-2">
                    <span class="font-semibold">{{ card.name }}</span>
                    <span class="shrink-0 font-semibold tabular-nums">{{
                        rm(card.priceSen)
                    }}</span>
                </div>
                <div
                    class="truncate text-xs text-muted-foreground"
                    :title="card.contents.join(' · ')"
                >
                    {{ card.contents.join(' · ') }}
                </div>
                <div class="flex items-end justify-between gap-2">
                    <div class="min-w-0 text-xs text-muted-foreground">
                        Why: {{ card.reasons.join(' · ') }}
                        <span
                            v-if="card.savingSen"
                            class="font-medium text-success"
                        >
                            · save {{ rm(card.savingSen) }}</span
                        >
                        <div v-if="card.doctorNote" class="mt-0.5">
                            {{ card.doctorNote }}
                        </div>
                    </div>
                    <div class="flex shrink-0 gap-1.5">
                        <Button
                            variant="outline"
                            size="sm"
                            :aria-label="`Not now: ${card.name}`"
                            @click="notNow(card.publicId)"
                            >Not now</Button
                        >
                        <Button
                            size="sm"
                            :disabled="added.includes(card.publicId)"
                            :data-testid="`add-package-${card.code}`"
                            @click="addPackage(card)"
                            >{{
                                added.includes(card.publicId)
                                    ? 'Added'
                                    : '+ Add package'
                            }}</Button
                        >
                    </div>
                </div>
            </article>
        </div>
        <p
            v-if="message"
            class="mt-2 text-xs"
            :class="message.ok ? 'text-success' : 'text-destructive'"
            role="status"
            data-testid="package-add-message"
        >
            {{ message.text }}
        </p>
    </section>
</template>

<script setup lang="ts">
import { ref, watch } from 'vue';
import { Input } from '@/components/ui/input';

// Owner, 28 Dec 2026: a new medicine or service gets its cost price and a price for every Panel when it is added.
const prices = defineModel<{
    cost_rm: string;
    panels: Record<string, string>;
}>({ required: true });
const props = defineProps<{
    panels: { id: number; name: string }[];
    error?: string;
}>();
const same = ref('');
watch(same, (typed) => {
    if (String(typed).trim()) {
        props.panels.forEach(
            (panel) => (prices.value.panels[panel.id] = typed),
        );
    }
});
</script>

<template>
    <label class="grid gap-1 text-xs"
        ><span>Cost price (RM)</span
        ><Input v-model="prices.cost_rm" inputmode="decimal" placeholder="0.00"
    /></label>
    <fieldset
        v-if="panels.length"
        class="col-span-full min-w-0 rounded-[14px] bg-muted/60 p-4"
        data-testid="new-panel-prices"
    >
        <legend class="sr-only">Panel prices</legend>
        <div
            class="grid grid-cols-2 items-center gap-x-3 gap-y-3 sm:grid-cols-4"
        >
            <div class="text-[14px] font-bold max-sm:col-span-2">
                Panel prices (RM) *
            </div>
            <div
                class="text-[13px] text-muted-foreground sm:col-span-2 sm:text-right"
            >
                Same price for every Panel
            </div>
            <Input
                v-model="same"
                inputmode="decimal"
                autocomplete="off"
                placeholder="Fill all"
                class="h-12 px-4"
                aria-label="Same price for every Panel in RM"
            />
            <label
                v-for="panel in panels"
                :key="panel.id"
                class="grid min-w-0 gap-1 self-end text-xs"
                ><span>{{ panel.name }}</span
                ><Input
                    v-model="prices.panels[panel.id]"
                    inputmode="decimal"
                    autocomplete="off"
                    placeholder="0.00"
                    :aria-label="`${panel.name} in RM`"
            /></label>
        </div>
        <div v-if="error" class="pt-2 text-xs text-destructive" role="alert">
            {{ error }}
        </div>
    </fieldset>
</template>

<script setup lang="ts">
// Diagnosis design A (owner, 21 Dec 2026): one search box. Typing finds the clinic's preset list by name or ICD-10
// code; a pick (or "Use … as typed") adds an editable diagnosis row. Read-only lookup; nothing is saved here.
import { Search } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { JsonRequestError, requestJson } from '@/lib/json-client';

type Preset = { id: number; name: string; code: string | null };

const props = defineProps<{
    visitNumber: string;
    branchId: number;
    disabled: boolean;
    // Presets are searched only while the doctor may choose one; typed text still works.
    searchable: boolean;
}>();
const emit = defineEmits<{ select: [name: string, code: string | null] }>();

const query = ref('');
const focused = ref(false);
const results = ref<Preset[]>([]);
const loading = ref(false);
const error = ref('');
const active = ref(0);
let controller: AbortController | null = null;
let generation = 0;
let timer: ReturnType<typeof setTimeout> | undefined;

const cancel = () => {
    generation++;
    controller?.abort();
    clearTimeout(timer);
    loading.value = false;
};

const load = async () => {
    cancel();
    const term = query.value.trim();

    if (!term || !props.searchable || props.disabled) {
        results.value = [];

        return;
    }

    const current = generation;
    controller = new AbortController();
    loading.value = true;
    error.value = '';

    try {
        const params = new URLSearchParams({
            expected_branch_id: String(props.branchId),
            q: term,
        });
        const response = await requestJson<{ data: Preset[] }>(
            `/visits/${encodeURIComponent(props.visitNumber)}/encounter/diagnosis-presets?${params}`,
            { signal: controller.signal },
        );

        if (current === generation) {
            results.value = response.data.slice(0, 8);
        }
    } catch (failure) {
        if (current !== generation) {
            return;
        }

        results.value = [];
        error.value =
            failure instanceof JsonRequestError &&
            [403, 404, 422].includes(failure.status)
                ? 'The clinic list is not available for this consultation. You can still use the text as typed.'
                : 'The clinic list could not be loaded. You can still use the text as typed.';
    } finally {
        if (current === generation) {
            loading.value = false;
        }
    }
};

watch(query, () => {
    cancel();
    active.value = 0;
    timer = setTimeout(() => void load(), 250);
});
watch(
    () => [props.visitNumber, props.branchId, props.disabled],
    () => {
        cancel();
        query.value = '';
        results.value = [];
    },
);
onBeforeUnmount(cancel);

const typed = computed(() => query.value.trim());
const open = computed(() => focused.value && typed.value !== '');
// The options in order: the clinic list, then the typed text.
const optionCount = computed(() => results.value.length + 1);

const pick = (name: string, code: string | null) => {
    if (props.disabled || !name.trim()) {
        return;
    }

    emit('select', name.trim(), code);
    cancel();
    query.value = '';
    results.value = [];
};
const choose = (index: number) => {
    const preset = results.value[index];

    if (preset) {
        pick(preset.name, preset.code);
    } else {
        pick(typed.value, null);
    }
};
const move = (step: number) => {
    active.value =
        (active.value + step + optionCount.value) % optionCount.value;
};
const onBlur = () => {
    // Let a click on an option land before the list closes.
    setTimeout(() => (focused.value = false), 150);
};
</script>

<template>
    <div class="relative" data-testid="diagnosis-search">
        <label class="sr-only" for="diagnosis-search-input"
            >Search or type a diagnosis</label
        >
        <div
            class="flex h-10 items-center gap-2 rounded-[10px] border border-input bg-card px-3 focus-within:border-primary focus-within:ring-3 focus-within:ring-ring/40"
            :class="disabled ? 'opacity-50' : ''"
        >
            <Search class="size-4 shrink-0 text-muted-foreground" />
            <input
                id="diagnosis-search-input"
                v-model="query"
                type="text"
                role="combobox"
                autocomplete="off"
                maxlength="500"
                placeholder="Search or type a diagnosis"
                class="h-full min-w-0 flex-1 bg-transparent text-[13px] outline-none"
                :disabled="disabled"
                :aria-expanded="open"
                aria-controls="diagnosis-search-list"
                :aria-activedescendant="
                    open ? `diagnosis-option-${active}` : undefined
                "
                @focus="focused = true"
                @blur="onBlur"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="choose(active)"
                @keydown.esc="query = ''"
            />
        </div>
        <ul
            v-if="open"
            id="diagnosis-search-list"
            role="listbox"
            aria-label="Diagnosis suggestions"
            class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-[10px] border border-border bg-popover text-[13px] shadow-lg"
        >
            <li
                v-if="searchable"
                class="px-3 pt-2 pb-1 text-xs font-medium tracking-wide text-muted-foreground uppercase"
                role="presentation"
            >
                {{ loading ? 'Searching the clinic list…' : 'Clinic list' }}
            </li>
            <li
                v-for="(preset, index) in results"
                :id="`diagnosis-option-${index}`"
                :key="preset.id"
                role="option"
                :aria-selected="active === index"
                class="flex cursor-pointer items-center justify-between gap-3 px-3 py-2"
                :class="active === index ? 'bg-primary/10' : 'hover:bg-muted'"
                data-testid="diagnosis-option"
                @mousedown.prevent="choose(index)"
                @mouseenter="active = index"
            >
                <span class="min-w-0 truncate">{{ preset.name }}</span>
                <span
                    v-if="preset.code"
                    class="shrink-0 text-muted-foreground"
                    >{{ preset.code }}</span
                >
            </li>
            <li
                v-if="searchable && !loading && !results.length && !error"
                class="px-3 py-2 text-muted-foreground"
                role="presentation"
            >
                No match in the clinic list.
            </li>
            <li v-if="error" class="px-3 py-2 text-destructive" role="alert">
                {{ error }}
            </li>
            <li
                :id="`diagnosis-option-${results.length}`"
                role="option"
                :aria-selected="active === results.length"
                class="cursor-pointer border-t border-border/60 px-3 py-2 font-medium text-primary"
                :class="
                    active === results.length
                        ? 'bg-primary/10'
                        : 'hover:bg-muted'
                "
                data-testid="diagnosis-use-typed"
                @mousedown.prevent="choose(results.length)"
                @mouseenter="active = results.length"
            >
                + Use "{{ typed }}" as typed
            </li>
        </ul>
    </div>
</template>

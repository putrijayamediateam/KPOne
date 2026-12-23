<script setup lang="ts">
// One search-as-you-type combobox (owner, 30 Nov 2026): type, pick from at most 25 server results, and the chosen item
// stays shown in the box. The picker URL, the 25 limit, the branch scope and the stale-request guard are unchanged.
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { Input } from '@/components/ui/input';
import type { OperationalSelectOption } from '@/components/ui/select/OperationalSelect.vue';
import {
    inventoryPickerUrl,
    inventoryPickerOptions,
    mergeInventoryPickerOptions,
} from '@/lib/inventory-picker';
import type { InventoryPickerRow } from '@/lib/inventory-picker';
import { requestJson } from '@/lib/json-client';

const props = withDefaults(
    defineProps<{
        modelValue: string | number;
        options: OperationalSelectOption[];
        label: string;
        kind: string;
        expectedBranchId: number;
        context?: string;
        sku?: string;
        id?: string;
        disabled?: boolean;
        // A page that already prints its own visible label for this box turns this off.
        showLabel?: boolean;
    }>(),
    { context: 'references', sku: '', disabled: false, showLabel: true },
);
const emit = defineEmits<{
    'update:modelValue': [value: string | number];
    // The whole chosen row, for a page that needs more than its id (for example its stock unit).
    picked: [option: OperationalSelectOption & { stockUnit?: string }];
}>();
const PICKER_LIMIT = 25;
const DEBOUNCE_MS = 300;
const uid = Math.random().toString(36).slice(2, 9);
const inputId = computed(() => props.id ?? `picker-${uid}`);
const listId = `${inputId.value}-list`;
const query = ref('');
const open = ref(false);
const editing = ref(false);
const active = ref(-1);
const matches = ref<OperationalSelectOption[] | null>(null);
const selected = ref<OperationalSelectOption>();
const loading = ref(false);
const error = ref('');
let sequence = 0;
let timer: ReturnType<typeof setTimeout> | undefined;
const choices = computed(() => {
    const rows = matches.value ?? props.options;
    const empty = props.options.find((option) => option.value === '');
    const pinned =
        selected.value?.value === props.modelValue ? selected.value : undefined;

    return mergeInventoryPickerOptions(rows, empty, pinned);
});
const current = computed(() =>
    choices.value.find(
        (option) => String(option.value) === String(props.modelValue),
    ),
);
// The chosen item stays shown in the box; while typing, the box shows what was typed.
const shown = computed(() =>
    editing.value ? query.value : (current.value?.label ?? ''),
);
const hasValue = computed(
    () => props.modelValue !== '' && current.value !== undefined,
);
const list = computed(() =>
    choices.value.filter(
        (option) =>
            option.value !== '' || (matches.value === null && !editing.value),
    ),
);
const tooMany = computed(
    () => matches.value !== null && matches.value.length >= PICKER_LIMIT,
);
const optionId = (index: number) => `${listId}-${index}`;
// A row that cannot be picked says why in a word: a held batch already starts "Held", an inactive supplier gets "Inactive".
const disabledWord = (option: OperationalSelectOption) => {
    if (!option.disabled) {
        return null;
    }

    if (props.kind === 'suppliers') {
        return 'Inactive';
    }

    return option.label.startsWith('Held') ? null : 'Not available';
};
watch(
    () => props.modelValue,
    (value) => {
        selected.value = choices.value.find(
            (option) => String(option.value) === String(value),
        );
    },
);
const search = async () => {
    const request = ++sequence;
    loading.value = true;
    error.value = '';
    const url = inventoryPickerUrl({
        kind: props.kind,
        context: props.context,
        expectedBranchId: props.expectedBranchId,
        query: query.value,
        sku: props.sku,
    });

    try {
        const response = await requestJson<{
            data: InventoryPickerRow[];
        }>(url);

        if (request !== sequence) {
            return;
        }

        matches.value = inventoryPickerOptions(response.data, props.kind);
        active.value = matches.value.length > 0 ? 0 : -1;
    } catch {
        if (request === sequence) {
            error.value = 'Choices could not be loaded. Try again.';
        }
    } finally {
        if (request === sequence) {
            loading.value = false;
        }
    }
};
const onInput = (value: string | number) => {
    query.value = String(value);
    editing.value = true;
    open.value = true;
    clearTimeout(timer);
    timer = setTimeout(() => void search(), DEBOUNCE_MS);
};
const openList = () => {
    if (props.disabled) {
        return;
    }

    open.value = true;

    if (active.value < 0 && list.value.length > 0) {
        active.value = 0;
    }
};
const close = (revert = true) => {
    clearTimeout(timer);
    open.value = false;
    active.value = -1;

    if (revert) {
        editing.value = false;
        query.value = '';
    }
};
const pick = (option: OperationalSelectOption | undefined) => {
    if (!option || option.disabled) {
        return;
    }

    selected.value = option;
    emit('update:modelValue', option.value);
    emit('picked', option);
    close();
};
const move = (step: number) => {
    openList();
    const size = list.value.length;

    if (size === 0) {
        return;
    }

    let next = active.value;

    for (let i = 0; i < size; i++) {
        next = (next + step + size) % size;

        if (!list.value[next]?.disabled) {
            active.value = next;

            return;
        }
    }
};
const onEnter = () => {
    if (open.value && active.value >= 0) {
        pick(list.value[active.value]);
    } else {
        openList();
    }
};
const clear = () => {
    selected.value = undefined;
    emit('update:modelValue', '');
    close();
};
// Esc closes an open list only; it must not also close the pop-up the picker sits in.
const onEsc = (event: KeyboardEvent) => {
    if (open.value) {
        event.stopPropagation();
    }

    close();
};
const onBlur = () => {
    // A pick by mouse finishes before the box loses focus (pointerdown is prevented on the list).
    close();
};
watch(
    () => props.sku,
    () => {
        sequence++;
        clearTimeout(timer);
        matches.value = null;
        selected.value = undefined;
        query.value = '';
        editing.value = false;
        loading.value = false;

        if (props.kind === 'batches' && props.sku) {
            void search();
        }
    },
);
watch(
    () => props.expectedBranchId,
    () => {
        sequence++;
        clearTimeout(timer);
        query.value = '';
        editing.value = false;
        matches.value = null;
        selected.value = undefined;
        error.value = '';
        loading.value = false;
    },
);
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <div class="relative min-w-0 space-y-1" data-test="picker">
        <label
            v-if="showLabel"
            :for="inputId"
            class="block text-[13px] font-medium text-muted-foreground"
            >{{ label }}</label
        >
        <div class="relative">
            <Input
                :id="inputId"
                :model-value="shown"
                role="combobox"
                aria-autocomplete="list"
                :aria-expanded="open"
                :aria-controls="listId"
                :aria-activedescendant="
                    open && active >= 0 ? optionId(active) : undefined
                "
                :aria-label="showLabel ? undefined : label"
                :placeholder="`Search ${label}`"
                maxlength="100"
                autocomplete="off"
                class="min-w-0"
                :class="hasValue ? 'pe-11 lg:pe-9' : ''"
                :disabled="disabled"
                @update:model-value="onInput"
                @focus="openList"
                @click="openList"
                @blur="onBlur"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="onEnter"
                @keydown.esc="onEsc"
            />
            <button
                v-if="hasValue && !disabled && !editing"
                type="button"
                class="absolute inset-y-0 end-0 inline-flex w-11 items-center justify-center text-muted-foreground hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:w-9"
                :aria-label="`Clear ${label}`"
                @pointerdown.prevent
                @click="clear"
            >
                <span aria-hidden="true">×</span>
            </button>
        </div>
        <ul
            v-show="open"
            :id="listId"
            role="listbox"
            :aria-label="`${label} choices`"
            class="absolute z-50 mt-1 max-h-64 w-full overflow-auto rounded-[14px] bg-card p-1 shadow-lg ring-1 ring-foreground/10"
            @pointerdown.prevent
        >
            <li
                v-for="(option, index) in list"
                :id="optionId(index)"
                :key="String(option.value)"
                role="option"
                :aria-selected="String(option.value) === String(modelValue)"
                :aria-disabled="option.disabled ? 'true' : undefined"
                class="flex min-h-11 cursor-pointer items-center justify-between rounded-[10px] px-3 py-2 text-sm lg:min-h-9"
                :class="[
                    index === active ? 'bg-accent' : '',
                    option.disabled
                        ? 'cursor-not-allowed text-muted-foreground'
                        : '',
                    String(option.value) === String(modelValue)
                        ? 'font-semibold'
                        : '',
                ]"
                @mousemove="active = index"
                @click="pick(option)"
            >
                <span class="min-w-0 flex-1 wrap-anywhere">{{
                    option.label
                }}</span>
                <span
                    v-if="disabledWord(option)"
                    class="ms-3 shrink-0 rounded-full bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground"
                    >{{ disabledWord(option) }}</span
                >
                <span
                    v-else-if="String(option.value) === String(modelValue)"
                    aria-hidden="true"
                    class="ms-3 shrink-0 text-brand"
                    >✓</span
                >
            </li>
            <li
                v-if="error"
                role="alert"
                class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-xs text-destructive"
            >
                <span>{{ error }}</span>
                <button
                    type="button"
                    class="inline-flex min-h-11 items-center rounded-full border border-input bg-card px-4 text-xs font-medium text-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                    data-test="picker-retry"
                    :disabled="loading"
                    @click="search"
                >
                    Try again
                </button>
            </li>
            <li
                v-if="loading"
                role="presentation"
                class="px-3 py-2 text-xs text-muted-foreground"
            >
                Searching…
            </li>
            <li
                v-else-if="list.length === 0 && !error"
                role="presentation"
                class="px-3 py-2 text-xs text-muted-foreground"
            >
                No matches. Try another name or code.
            </li>
            <li
                v-if="tooMany"
                role="presentation"
                class="px-3 py-2 text-xs text-muted-foreground"
            >
                Showing 25 of many: keep typing to narrow
            </li>
        </ul>
        <p v-if="error && !open" role="alert" class="text-xs text-destructive">
            {{ error }}
        </p>
    </div>
</template>

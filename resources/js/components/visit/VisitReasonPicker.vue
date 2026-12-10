<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { JsonRequestError, requestJson } from '@/lib/json-client';

export type VisitReasonOption = {
    publicId: string;
    name: string;
    isActive?: boolean;
};

const props = withDefaults(
    defineProps<{
        modelValue: string[];
        selected: VisitReasonOption[];
        error?: string;
        disabled?: boolean;
        /** Clean Look Register visit: the catalogue's first reasons as toggle chips, with the search for any other. */
        chips?: boolean;
        /** Redesign round 2 (owner, 9 Dec 2026): show only this many quick chips, the rest behind "More"; unset shows all. */
        chipLimit?: number;
    }>(),
    { error: '', disabled: false, chips: false, chipLimit: undefined },
);
const emit = defineEmits<{
    'update:modelValue': [value: string[]];
    'update:selected': [value: VisitReasonOption[]];
}>();

const query = ref('');
const results = ref<VisitReasonOption[]>([]);
const searching = ref(false);
const adding = ref(false);
const requestError = ref('');
const activeIndex = ref(-1);
const exactMatch = ref<VisitReasonOption | null>(null);
const open = ref(false);
const listboxId = `visit-reason-results-${useId()}`;
let timer: ReturnType<typeof setTimeout> | undefined;
let controller: AbortController | undefined;
const csrf = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
const normalizedQuery = computed(() =>
    query.value.trim().replace(/\s+/g, ' ').toLocaleLowerCase(),
);
const normalizeLabel = (value: string) =>
    value.trim().replace(/\s+/g, ' ').toLocaleLowerCase();
const exactExists = computed(() => exactMatch.value !== null);
const inactiveExactMatch = computed(() =>
    exactMatch.value?.isActive === false ? exactMatch.value : null,
);
const activeOption = computed(() =>
    open.value && activeIndex.value >= 0
        ? results.value[activeIndex.value]
        : undefined,
);
const activeDescendant = computed(() =>
    activeOption.value ? `${listboxId}-option-${activeIndex.value}` : undefined,
);
const canAdd = computed(
    () =>
        normalizedQuery.value.length > 0 &&
        !exactExists.value &&
        props.selected.length < 5,
);
// The results list exists only while this is true; aria-controls must not point at it otherwise.
const listboxVisible = computed(
    () =>
        open.value &&
        query.value.trim() !== '' &&
        (results.value.length > 0 ||
            canAdd.value ||
            searching.value ||
            inactiveExactMatch.value),
);

const search = async () => {
    controller?.abort();
    const searchTerm = query.value.trim();

    if (searchTerm === '') {
        results.value = [];
        exactMatch.value = null;
        activeIndex.value = -1;
        open.value = false;
        searching.value = false;

        return;
    }

    const current = new AbortController();
    controller = current;
    searching.value = true;
    requestError.value = '';

    try {
        const parameters = new URLSearchParams({ query: searchTerm });
        const payload = await requestJson<{ data: VisitReasonOption[] }>(
            `/visit-reasons?${parameters.toString()}`,
            { signal: current.signal },
        );

        const available = payload.data;
        exactMatch.value =
            available.find(
                (item) => normalizeLabel(item.name) === normalizedQuery.value,
            ) ?? null;
        results.value = available.filter(
            (item) =>
                item.isActive !== false &&
                !props.modelValue.includes(item.publicId),
        );
        open.value = query.value.trim().length > 0;
        activeIndex.value = open.value && results.value.length ? 0 : -1;
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        requestError.value = 'Visit Reasons could not be loaded.';
    } finally {
        if (controller === current) {
            searching.value = false;
        }
    }
};
watch(query, () => {
    controller?.abort();

    if (timer) {
        clearTimeout(timer);
    }

    open.value = false;
    activeIndex.value = -1;

    timer = setTimeout(search, 150);
});
// shortcut: the first 10 active reasons by name (the existing empty search), not the most used; rank by use if staff ask.
const quickReasons = ref<VisitReasonOption[]>([]);
onMounted(async () => {
    if (!props.chips) {
        return;
    }

    try {
        const payload = await requestJson<{ data: VisitReasonOption[] }>(
            '/visit-reasons',
        );
        quickReasons.value = payload.data
            .filter((item) => item.isActive !== false)
            .slice(0, 10);
    } catch {
        requestError.value = 'Visit Reasons could not be loaded.';
    }
});
// The quick chips plus any chosen reason that is not one of them, so every choice stays visible and removable.
const chipReasons = computed(() => [
    ...quickReasons.value,
    ...props.selected.filter(
        (reason) =>
            !quickReasons.value.some(
                (quick) => quick.publicId === reason.publicId,
            ),
    ),
]);
const showAllChips = ref(false);
// A chosen reason always stays visible, even when it is one of the folded quick chips.
const visibleChips = computed(() => {
    if (!props.chipLimit || showAllChips.value) {
        return chipReasons.value;
    }

    const quick = quickReasons.value.slice(0, props.chipLimit);

    return [
        ...quick,
        ...props.selected.filter(
            (reason) =>
                !quick.some((item) => item.publicId === reason.publicId),
        ),
    ];
});
const foldedChipCount = computed(
    () => chipReasons.value.length - visibleChips.value.length,
);
const toggleChip = (reason: VisitReasonOption) =>
    props.modelValue.includes(reason.publicId)
        ? remove(reason.publicId)
        : select(reason);
onBeforeUnmount(() => {
    if (timer) {
        clearTimeout(timer);
    }

    controller?.abort();
});
const select = (item: VisitReasonOption) => {
    if (
        props.selected.length >= 5 ||
        props.modelValue.includes(item.publicId)
    ) {
        return;
    }

    const selected = [...props.selected, item];
    emit(
        'update:modelValue',
        selected.map((reason) => reason.publicId),
    );
    emit('update:selected', selected);
    query.value = '';
    results.value = [];
    exactMatch.value = null;
    open.value = false;
};
const remove = (publicId: string) => {
    const selected = props.selected.filter(
        (reason) => reason.publicId !== publicId,
    );
    emit(
        'update:modelValue',
        selected.map((reason) => reason.publicId),
    );
    emit('update:selected', selected);
};
const makePrimary = (publicId: string) => {
    const item = props.selected.find((reason) => reason.publicId === publicId);

    if (!item) {
        return;
    }

    const selected = [
        item,
        ...props.selected.filter((reason) => reason.publicId !== publicId),
    ];
    emit(
        'update:modelValue',
        selected.map((reason) => reason.publicId),
    );
    emit('update:selected', selected);
};
const add = async () => {
    if (!canAdd.value || adding.value) {
        return;
    }

    adding.value = true;
    requestError.value = '';

    try {
        const payload = await requestJson<{ data: VisitReasonOption }>(
            '/visit-reasons',
            {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf(),
                },
                body: JSON.stringify({ name: query.value }),
            },
        );

        const created = payload.data;

        if (created.isActive === false) {
            exactMatch.value = created;
            results.value = [];
            activeIndex.value = -1;
            open.value = true;

            return;
        }

        select(created);
    } catch (error) {
        const validationError =
            error instanceof JsonRequestError &&
            typeof error.payload === 'object' &&
            error.payload !== null &&
            'errors' in error.payload
                ? (error.payload as { errors?: { name?: string[] } }).errors
                      ?.name?.[0]
                : undefined;
        requestError.value =
            validationError ?? 'Visit Reason could not be added.';
    } finally {
        adding.value = false;
    }
};
const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Enter') {
        event.preventDefault();

        if (activeOption.value) {
            select(activeOption.value);
        }
    } else if (event.key === 'ArrowDown' && results.value.length) {
        event.preventDefault();
        open.value = true;
        activeIndex.value = (activeIndex.value + 1) % results.value.length;
    } else if (event.key === 'ArrowUp' && results.value.length) {
        event.preventDefault();
        open.value = true;
        activeIndex.value =
            (activeIndex.value - 1 + results.value.length) %
            results.value.length;
    } else if (event.key === 'Home' && results.value.length) {
        event.preventDefault();
        activeIndex.value = 0;
    } else if (event.key === 'End' && results.value.length) {
        event.preventDefault();
        activeIndex.value = results.value.length - 1;
    } else if (event.key === 'Escape') {
        event.preventDefault();

        if (timer) {
            clearTimeout(timer);
        }

        controller?.abort();
        searching.value = false;
        open.value = false;
        activeIndex.value = -1;
    }
};
</script>

<template>
    <div class="grid gap-2">
        <div
            v-if="chips && chipReasons.length"
            role="group"
            aria-label="Visit Reasons"
            class="flex flex-wrap gap-2"
        >
            <button
                v-for="reason in visibleChips"
                :key="reason.publicId"
                type="button"
                :aria-pressed="modelValue.includes(reason.publicId)"
                :disabled="
                    disabled ||
                    (!modelValue.includes(reason.publicId) &&
                        selected.length >= 5)
                "
                :class="
                    modelValue.includes(reason.publicId)
                        ? 'border-primary bg-primary/8 font-semibold text-primary'
                        : 'border-border bg-card text-foreground hover:bg-muted/50'
                "
                class="min-h-10 rounded-[9px] border px-4 text-[13.5px] transition-colors focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 max-lg:min-h-11"
                @click="toggleChip(reason)"
            >
                {{
                    modelValue[0] === reason.publicId
                        ? `Main: ${reason.name}`
                        : modelValue.includes(reason.publicId)
                          ? reason.name
                          : `+ ${reason.name}`
                }}
            </button>
            <button
                v-if="chipLimit && (foldedChipCount > 0 || showAllChips)"
                type="button"
                :aria-expanded="showAllChips"
                class="min-h-10 rounded-[9px] px-3 text-[13.5px] font-medium text-primary hover:bg-primary/8 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:min-h-11"
                @click="showAllChips = !showAllChips"
            >
                {{ showAllChips ? 'Fewer' : `More (${foldedChipCount})` }}
            </button>
        </div>
        <div v-if="!chips && selected.length" class="grid gap-2">
            <div
                v-for="(reason, index) in selected"
                :key="reason.publicId"
                class="flex min-h-10 items-center gap-2 rounded-md border bg-background px-3 py-1.5 text-sm max-lg:min-h-11"
            >
                <span
                    v-if="index === 0"
                    class="rounded bg-foreground px-1.5 py-0.5 text-[10px] font-semibold text-background uppercase"
                    >Primary</span
                >
                <span v-else class="text-xs text-muted-foreground"
                    >Additional</span
                >
                <span class="min-w-0 flex-1 truncate">{{ reason.name }}</span>
                <button
                    v-if="index > 0"
                    type="button"
                    class="text-xs font-medium underline-offset-2 hover:underline"
                    @click="makePrimary(reason.publicId)"
                >
                    Make Primary
                </button>
                <button
                    type="button"
                    class="text-xs text-muted-foreground hover:text-foreground"
                    :aria-label="`Remove ${reason.name}`"
                    @click="remove(reason.publicId)"
                >
                    Remove
                </button>
            </div>
        </div>
        <div class="relative">
            <!-- Page review (owner, 7 Dec 2026): a magnifier so the box reads as a search. Inline, as the picker imports no icon set. -->
            <svg
                v-if="chips"
                aria-hidden="true"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
            >
                <circle cx="11" cy="11" r="7" />
                <path d="m20 20-3.5-3.5" />
            </svg>
            <input
                v-model="query"
                type="search"
                autocomplete="off"
                role="combobox"
                aria-label="Search Visit Reasons"
                :aria-controls="listboxVisible ? listboxId : undefined"
                :aria-expanded="open"
                aria-autocomplete="list"
                :aria-activedescendant="activeDescendant"
                :aria-invalid="!!error"
                :disabled="disabled || selected.length >= 5"
                maxlength="120"
                :class="
                    chips
                        ? 'rounded-[10px] border-foreground/30 pl-9 text-[13.5px]'
                        : 'rounded-md text-sm'
                "
                class="h-10 w-full border border-input bg-card px-3 outline-none hover:border-foreground/25 focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/40 max-lg:h-11"
                :placeholder="
                    selected.length >= 5
                        ? 'Maximum 5 reasons selected'
                        : chips
                          ? 'More reasons · type to search'
                          : 'Search Visit Reasons'
                "
                @focus="search"
                @keydown="onKeydown"
            />
            <div
                v-if="listboxVisible"
                class="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded-md border bg-popover p-1 shadow-md"
            >
                <div :id="listboxId" role="listbox">
                    <button
                        v-for="(item, index) in results"
                        :key="item.publicId"
                        :id="`${listboxId}-option-${index}`"
                        type="button"
                        role="option"
                        :aria-selected="index === activeIndex"
                        class="block w-full rounded px-3 py-2 text-left text-sm hover:bg-muted"
                        :class="index === activeIndex ? 'bg-muted' : ''"
                        @click="select(item)"
                        @mousedown.prevent
                        @mouseenter="activeIndex = index"
                    >
                        {{ item.name }}
                    </button>
                </div>
                <Button
                    v-if="canAdd"
                    type="button"
                    variant="ghost"
                    class="w-full justify-start"
                    :disabled="adding"
                    @click="add"
                >
                    Add &quot;{{ query.trim().replace(/\s+/g, ' ') }}&quot;
                </Button>
                <p
                    v-if="inactiveExactMatch"
                    class="px-3 py-2 text-xs text-amber-800 dark:text-amber-300"
                >
                    This Visit Reason is inactive. Choose another or ask a
                    Supervisor.
                </p>
                <p
                    v-if="searching"
                    class="px-3 py-2 text-xs text-muted-foreground"
                >
                    Searching…
                </p>
            </div>
        </div>
        <p v-if="!chips" class="text-xs text-muted-foreground">
            Select up to 5. The first reason is Primary.
        </p>
        <p class="sr-only" role="status" aria-live="polite">
            {{
                searching
                    ? 'Searching Visit Reasons.'
                    : `${results.length} Visit Reason results available.`
            }}
        </p>
        <InputError :message="error || requestError" />
    </div>
</template>

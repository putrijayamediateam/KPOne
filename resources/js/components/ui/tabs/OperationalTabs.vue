<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

type OperationalTab = {
    value: string;
    label: string;
    count?: number;
    /** A small warning pill after the count (Q-15): the text is visible, the sentence is for screen readers. */
    badge?: { text: string; srLabel: string };
    disabled?: boolean;
};

const props = defineProps<{
    modelValue: string;
    tabs: OperationalTab[];
    label: string;
    /** Clean Look demo looks: 'pill' (white active pill, solid blue count), 'segmented' (grey track, white active segment, solid blue count)
     *  and 'underline' (demo MyQueue: plain tab words, the chosen one underlined in the accent, grey counts). Default is unchanged. */
    variant?: 'default' | 'pill' | 'segmented' | 'underline';
    /** Let the tabs wrap onto a second line instead of scrolling sideways (for a few tabs with long names on a phone). */
    wrap?: boolean;
}>();

const emit = defineEmits<{
    'update:modelValue': [value: string];
}>();

const tabElements = ref<(HTMLButtonElement | null)[]>([]);
const nav = ref<HTMLElement | null>(null);

/** DD-40: fade the right edge while more tabs are hidden there, so every tab strip hints at them once. */
const moreTabsRight = ref(false);
const updateFade = () => {
    const element = nav.value;

    moreTabsRight.value =
        element !== null &&
        element.scrollWidth > element.clientWidth + 1 &&
        element.scrollLeft + element.clientWidth < element.scrollWidth - 1;
};
let resizeObserver: ResizeObserver | undefined;
onMounted(() => {
    updateFade();
    nav.value?.addEventListener?.('scroll', updateFade, { passive: true });

    if (typeof ResizeObserver !== 'undefined' && nav.value) {
        resizeObserver = new ResizeObserver(updateFade);
        resizeObserver.observe(nav.value);
    }
});
onBeforeUnmount(() => {
    nav.value?.removeEventListener?.('scroll', updateFade);
    resizeObserver?.disconnect();
});
watch(
    () => props.tabs,
    () => void nextTick(updateFade),
    { deep: true },
);

const enabledIndexes = computed(() =>
    props.tabs.flatMap((tab, index) => (tab.disabled ? [] : [index])),
);

const selectedIndex = computed(() => {
    const index = props.tabs.findIndex(
        (tab) => tab.value === props.modelValue && !tab.disabled,
    );

    return index >= 0 ? index : (enabledIndexes.value[0] ?? -1);
});

/** A focused tab must sit clear of the fade at the right edge, not just inside the strip. */
const FADE_CLEARANCE = 40;
const revealFocused = (event: FocusEvent) => {
    const element = nav.value;
    const tab = event.currentTarget as HTMLElement | null;

    if (!element || !tab || typeof element.getBoundingClientRect !== 'function') {
        return;
    }

    const box = element.getBoundingClientRect();
    const tabBox = tab.getBoundingClientRect();

    if (tabBox.left < box.left) {
        element.scrollLeft += tabBox.left - box.left;
    } else if (tabBox.right > box.right - FADE_CLEARANCE) {
        element.scrollLeft += tabBox.right - (box.right - FADE_CLEARANCE);
    }
};

const setTabElement = (element: unknown, index: number) => {
    tabElements.value[index] =
        element !== null &&
        typeof element === 'object' &&
        'focus' in element &&
        typeof element.focus === 'function'
            ? (element as HTMLButtonElement)
            : null;
};

const activate = (index: number) => {
    const tab = props.tabs[index];

    if (!tab || tab.disabled) {
        return;
    }

    emit('update:modelValue', tab.value);
    void nextTick(() => tabElements.value[index]?.focus());
};

const move = (
    currentIndex: number,
    destination: 'next' | 'previous' | 'first' | 'last',
) => {
    const indexes = enabledIndexes.value;

    if (indexes.length === 0) {
        return;
    }

    if (destination === 'first') {
        activate(indexes[0]);
        return;
    }

    if (destination === 'last') {
        activate(indexes[indexes.length - 1]);
        return;
    }

    const position = indexes.indexOf(currentIndex);
    const offset = destination === 'next' ? 1 : -1;
    const nextPosition =
        position < 0
            ? 0
            : (position + offset + indexes.length) % indexes.length;

    activate(indexes[nextPosition]);
};

const handleKeydown = (event: KeyboardEvent, index: number) => {
    const destination = {
        ArrowRight: 'next',
        ArrowLeft: 'previous',
        Home: 'first',
        End: 'last',
    }[event.key] as 'next' | 'previous' | 'first' | 'last' | undefined;

    if (!destination) {
        return;
    }

    event.preventDefault();
    move(index, destination);
};
</script>

<template>
    <nav
        ref="nav"
        class="flex min-w-0 gap-1 overflow-x-auto pb-1"
        :class="[
            variant === 'segmented'
                ? 'w-fit max-w-full gap-0.5 rounded-full bg-muted p-0.5 pb-0.5'
                : '',
            variant === 'pill' ? 'gap-1.5' : '',
            variant === 'underline' ? 'gap-[22px] border-b pb-0' : '',
            wrap ? 'flex-wrap overflow-x-visible!' : '',
            moreTabsRight
                ? '[mask-image:linear-gradient(to_right,#000_calc(100%-2.5rem),transparent)]'
                : '',
        ]"
        :aria-label="label"
        role="tablist"
    >
        <!-- Owner, 7 Dec 2026: the chosen tab's white pill slides, as every pill choice does. -->
        <SlidingPill v-if="variant === 'segmented' || variant === 'pill'" />
        <button
            v-for="(tab, index) in tabs"
            :key="tab.value"
            :ref="(element) => setTabElement(element, index)"
            type="button"
            role="tab"
            class="relative flex h-9 shrink-0 max-lg:h-11 max-sm:px-3 cursor-pointer items-center gap-1.5 rounded-full px-4 text-sm outline-none transition-colors hover:bg-muted hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-inset disabled:cursor-not-allowed disabled:opacity-50"
            :class="[
                variant === 'segmented'
                    ? 'h-[26px]! max-lg:h-11! gap-1! px-3! text-[12.5px]! font-medium hover:bg-transparent'
                    : '',
                variant === 'pill'
                    ? 'h-[34px]! max-lg:h-11! px-3.5! text-[13.5px]! font-medium hover:bg-transparent'
                    : '',
                variant === 'underline'
                    ? 'h-[38px]! max-lg:h-11! rounded-none! border-b-2 px-0! text-[13.5px]! hover:bg-transparent focus-visible:ring-offset-0'
                    : '',
                variant === 'underline'
                    ? modelValue === tab.value
                        ? 'border-primary font-semibold text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                    : variant !== 'default' && variant !== undefined
                    ? modelValue === tab.value
                        ? 'bg-card! text-foreground shadow-[0_1px_2px_rgba(0,0,0,0.04),0_2px_8px_rgba(0,0,0,0.03)]'
                        : 'text-muted-foreground hover:text-foreground'
                    : modelValue === tab.value
                      ? 'bg-primary/10 font-semibold text-foreground hover:bg-primary/10 hover:text-foreground dark:bg-primary/20'
                      : 'text-muted-foreground',
            ]"
            :aria-selected="modelValue === tab.value"
            :tabindex="selectedIndex === index ? 0 : -1"
            :disabled="tab.disabled"
            @click="emit('update:modelValue', tab.value)"
            @focus="revealFocused"
            @keydown="handleKeydown($event, index)"
        >
            {{ tab.label }}
            <span
                v-if="tab.count !== undefined"
                class="rounded-full bg-info-wash px-1.5 py-0.5 text-xs tabular-nums text-info"
                :class="
                    variant === 'underline'
                          ? 'bg-transparent! px-0! text-[12px]! font-medium text-muted-foreground!'
                          : variant === 'pill' || variant === 'segmented'
                          ? 'bg-primary! py-px! text-[11px]! font-semibold text-primary-foreground!'
                          : ''
                "
            >
                {{ tab.count }}
            </span>
            <span
                v-if="tab.badge"
                class="inline-flex items-center gap-1 rounded-full bg-warning-wash px-1.5 py-0.5 text-xs font-medium text-warning"
                data-testid="tab-badge"
            >
                <span aria-hidden="true">{{ tab.badge.text }}</span>
                <span class="sr-only">{{ tab.badge.srLabel }}</span>
            </span>
        </button>
    </nav>
</template>

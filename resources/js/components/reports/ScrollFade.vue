<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, onUpdated, ref } from 'vue';

// A soft fade on the right edge of a wide table while more columns wait off screen; it goes once the last column is
// reached. The scroll box lives inside the table markup, so it is found from this wrapper and read on scroll.
const root = ref<HTMLElement | null>(null);
const more = ref(false);

function measure() {
    const box = root.value?.querySelector<HTMLElement>('.overflow-x-auto');
    more.value =
        !!box && box.scrollLeft + box.clientWidth < box.scrollWidth - 2;
}

onMounted(() => {
    window.addEventListener('resize', measure);
    void nextTick(measure);
});
onUpdated(() => void nextTick(measure));
onBeforeUnmount(() => window.removeEventListener('resize', measure));
</script>

<template>
    <div ref="root" class="relative" @scroll.capture="measure">
        <slot />
        <div
            v-if="more"
            aria-hidden="true"
            class="pointer-events-none absolute inset-y-px right-px w-14 rounded-r-[14px] bg-gradient-to-l from-card to-transparent"
        />
    </div>
</template>

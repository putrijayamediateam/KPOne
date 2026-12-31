<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { Clock, X } from '@lucide/vue';
import { computed, ref } from 'vue';
import { clockPhotoState } from '@/composables/useClockPhoto';
import { useClockShortcut } from '@/composables/useClockShortcut';

// The reminder on screen from 5 minutes before the shift until the person clocks in or closes it (owner, 29 Dec 2026).
const props = defineProps<{
    shift: { id: string; title: string; detail: string } | null;
}>();

const KEY = 'kpone.shift-reminder.closed';
const stored = () => {
    try {
        return window.sessionStorage.getItem(KEY);
    } catch {
        return null;
    }
};
const closed = ref(stored());
const page = usePage();
// My day already has the Clock in button at the top, so the reminder would only cover it there.
const visible = computed(
    () =>
        page.component !== 'MyDay/Index' &&
        props.shift !== null &&
        props.shift.id !== closed.value &&
        clockPhotoState.step === 'idle',
);
const close = () => {
    closed.value = props.shift?.id ?? null;

    try {
        window.sessionStorage.setItem(KEY, closed.value ?? '');
    } catch {
        // it just comes back on the next page load
    }
};
const { press } = useClockShortcut();
</script>

<template>
    <div
        v-if="visible && shift"
        role="status"
        data-test="shift-reminder"
        class="fixed inset-x-3 top-[62px] z-[65] flex items-center gap-3.5 rounded-[20px] bg-[linear-gradient(135deg,#0a5bd0,#1a72ee)] py-3.5 pr-2 pl-[18px] text-white shadow-[0_20px_50px_-12px_rgb(10_70_170/0.55)] lg:inset-x-auto lg:top-[22px] lg:left-[calc(50%+var(--shell-offset,0px)/2)] lg:w-[490px] lg:-translate-x-1/2"
    >
        <Clock class="size-[26px] shrink-0" :stroke-width="1.7" />
        <div class="min-w-0 flex-1">
            <p class="text-[15px] leading-snug font-semibold">
                {{ shift.title }}
            </p>
            <p class="text-[12.5px] opacity-90">{{ shift.detail }}</p>
        </div>
        <button
            type="button"
            class="min-h-9 shrink-0 rounded-full bg-white px-[17px] text-[13px] font-semibold whitespace-nowrap text-[#0b4ea2] focus-visible:ring-2 focus-visible:ring-white focus-visible:ring-offset-2 focus-visible:ring-offset-[#0a5bd0] focus-visible:outline-none"
            @click="press()"
        >
            Clock in
        </button>
        <button
            type="button"
            class="-ml-2 grid size-9 shrink-0 place-items-center rounded-full text-white/85 hover:bg-white/15 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none"
            aria-label="Close the reminder"
            @click="close"
        >
            <X class="size-4" />
        </button>
    </div>
</template>

<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { CLINIC_TIME_ZONE, formatClinicHourMinute } from '@/lib/clinic-time';

// Sign-in design C (owner, 31 Dec 2026): the clinic's clock above one card, for the sign-in and the password pages.
defineProps<{
    title?: string;
    description?: string;
}>();

const name = usePage().props.name;
const now = ref(new Date());
const time = computed(() => formatClinicHourMinute(now.value));
const date = computed(() =>
    new Intl.DateTimeFormat('en-GB', {
        timeZone: CLINIC_TIME_ZONE,
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(now.value),
);
let timer: ReturnType<typeof setInterval> | undefined;

onMounted(() => {
    timer = setInterval(() => (now.value = new Date()), 1000);
});
onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div
        class="relative flex min-h-svh flex-col items-center bg-background px-4 pt-20 pb-8 text-foreground sm:justify-center lg:py-5"
    >
        <div
            class="absolute top-5 left-5 flex items-center gap-3 text-lg font-semibold tracking-tight lg:top-7 lg:left-9"
        >
            <img
                src="/kp-mark-56.png"
                alt=""
                class="size-9 rounded-full"
                width="36"
                height="36"
            />
            {{ name }}
        </div>

        <div class="mb-5 text-center">
            <p
                class="text-[72px] leading-none font-bold tracking-[-0.05em] tabular-nums lg:[@media(min-height:820px)]:text-[104px]"
                data-test="auth-clock"
            >
                {{ time }}
            </p>
            <p class="mt-1 text-base font-medium text-muted-foreground">
                {{ date }}
            </p>
        </div>

        <main
            class="w-full max-w-[430px] rounded-3xl bg-card p-5 text-card-foreground shadow-[0_12px_36px_rgba(16,30,60,0.09)] sm:px-7 dark:shadow-none"
        >
            <h1 v-if="title" class="text-2xl font-bold tracking-[-0.025em]">
                {{ title }}
            </h1>
            <p
                v-if="description"
                class="mt-1 text-[15px] text-muted-foreground"
            >
                {{ description }}
            </p>
            <div class="mt-4 space-y-4"><slot /></div>
        </main>
    </div>
</template>

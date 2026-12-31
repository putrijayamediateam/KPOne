<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import PillClock from '@/components/PillClock.vue';
import { CLINIC_TIME_ZONE, formatClinicHourMinute } from '@/lib/clinic-time';

// Sign-in design C with the tablet clock (owner, 31 Dec 2026), for the sign-in and the password pages.
defineProps<{
    title?: string;
    description?: string;
}>();

const page = usePage();
const name = page.props.name;
const signedInBefore = Boolean(page.props.auth?.user);
const root = ref<HTMLElement | null>(null);
const card = ref<HTMLElement | null>(null);
const clockSlot = ref<HTMLElement | null>(null);
const clock = ref<InstanceType<typeof PillClock> | null>(null);
const shaking = ref(false);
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

watch(
    () => page.props.errors,
    (errors) => {
        if (errors && Object.keys(errors).length > 0) {
            shaking.value = true;
            clock.value?.refuse();
        }
    },
);

/** Signed in: a copy of the page stays on top for a second while My day opens under it, so nobody waits for it. */
const greet = () => {
    if (
        signedInBefore ||
        !page.props.auth?.user ||
        !root.value ||
        matchMedia('(prefers-reduced-motion: reduce)').matches
    ) {
        return;
    }

    const copy = root.value.cloneNode(true) as HTMLElement;
    const typed = root.value.querySelectorAll('input');
    copy.querySelectorAll('input').forEach((input, i) => {
        input.removeAttribute('id');
        input.setAttribute('aria-invalid', 'false');
        // Only the length of the password is copied.
        input.value =
            typed[i].type === 'email'
                ? typed[i].value
                : '*'.repeat(typed[i].value.length);

        if (typed[i].type !== 'email') {
            input.type = 'password';
        }
    });
    copy.querySelectorAll('[role="alert"]').forEach((alert) => alert.remove());
    const button = copy.querySelector('button[type="submit"]');

    if (button) {
        button.removeAttribute('disabled');
        button.innerHTML =
            '<svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 13l4.5 4.5L19 7"/></svg>';
    }

    copy.inert = true;
    copy.setAttribute('aria-hidden', 'true');
    copy.style.cssText =
        'position:fixed;inset:0;z-index:9999;transition:opacity .25s';
    document.body.append(copy);
    const drawing = copy.querySelector<HTMLElement>('[data-pill-clock]');

    if (drawing) {
        clock.value?.greet(drawing);
    }

    setTimeout(() => (copy.style.opacity = '0'), 950);
    setTimeout(() => copy.remove(), 1250);
};

onBeforeUnmount(() => {
    clearInterval(timer);
    greet();
});
</script>

<template>
    <div
        ref="root"
        class="relative flex min-h-svh flex-col items-center bg-background px-4 pt-20 pb-8 text-foreground sm:justify-center lg:py-5"
    >
        <PillClock ref="clock" :time="time" :card="card" :slot-el="clockSlot" />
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

        <div class="relative mb-5 text-center">
            <!-- The tablets draw the time here below 1024 px, and beside the card above it. -->
            <div ref="clockSlot" class="h-[96px] lg:hidden" />
            <time class="sr-only" data-test="auth-clock">{{ time }}</time>
            <p class="text-lg font-medium">{{ date }}</p>
        </div>

        <main
            ref="card"
            :class="{ 'auth-shake': shaking }"
            @animationend="shaking = false"
            @input="clock?.key()"
            class="relative w-full max-w-[430px] rounded-3xl bg-card p-5 text-card-foreground shadow-[0_12px_36px_rgba(16,30,60,0.09)] sm:px-7 dark:shadow-none"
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

<style scoped>
.auth-shake {
    animation: auth-shake 0.38s;
}

@keyframes auth-shake {
    20%,
    60% {
        translate: -9px;
    }

    40%,
    80% {
        translate: 9px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .auth-shake {
        animation-duration: 1ms;
    }
}
</style>

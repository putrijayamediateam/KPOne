<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const name = page.props.name;

defineProps<{
    title?: string;
    description?: string;
}>();

const branches = ['Cheras', 'Sungai Besi', 'Puchong'];
</script>

<template>
    <!-- Page review (owner, 9 Dec 2026), sign-in design F "Night": one fixed dark look in light and dark mode. The `dark` class
         scopes the dark theme tokens to this page, so the shared fields and buttons draw their dark variants. Pink stays on the
         logo only. -->
    <div
        class="dark relative grid min-h-svh overflow-hidden bg-[#07142b] bg-[radial-gradient(circle_at_18%_14%,rgba(0,122,255,0.45),transparent_42%),radial-gradient(circle_at_86%_92%,rgba(90,200,250,0.28),transparent_42%)] text-foreground lg:grid-cols-[minmax(0,1fr)_minmax(440px,480px)] lg:gap-16 lg:px-16 xl:px-24"
    >
        <svg
            class="pointer-events-none absolute inset-0 size-full"
            viewBox="0 0 1366 760"
            preserveAspectRatio="xMidYMid slice"
            aria-hidden="true"
        >
            <g fill="#ffffff" opacity="0.07">
                <rect x="140" y="560" width="60" height="18" rx="4" />
                <rect x="161" y="539" width="18" height="60" rx="4" />
                <rect x="1150" y="120" width="44" height="14" rx="3" />
                <rect x="1165" y="105" width="14" height="44" rx="3" />
                <rect x="640" y="660" width="36" height="11" rx="3" />
                <rect x="652" y="648" width="11" height="36" rx="3" />
            </g>
        </svg>

        <!-- The brand side: logo, headline, what KPJaya covers and the branches. Wide screens only. -->
        <div
            class="relative hidden max-w-lg flex-col justify-center self-center justify-self-end text-white lg:flex"
        >
            <Link
                href="/"
                class="inline-flex w-fit items-center gap-3 rounded-full text-lg font-semibold tracking-tight focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-4 focus-visible:ring-offset-[#07142b] focus-visible:outline-none"
            >
                <img
                    src="/kp-mark.png"
                    alt=""
                    class="size-20 rounded-full"
                    width="80"
                    height="80"
                />
                <span class="sr-only">{{ name }}</span>
            </Link>
            <h2
                class="mt-7 text-4xl leading-[1.08] font-semibold tracking-[-0.03em] xl:text-5xl"
            >
                Klinik Putrijaya's workspace
            </h2>
            <p class="mt-4 max-w-md text-base leading-7 text-white/75">
                Front desk, consultation, dispensary, billing, stock and HR in
                one place.
            </p>
            <ul class="mt-6 flex flex-wrap gap-2" aria-label="Branches">
                <li
                    v-for="branch in branches"
                    :key="branch"
                    class="rounded-full bg-white/12 px-3.5 py-1 text-[13px]"
                >
                    {{ branch }}
                </li>
            </ul>
        </div>

        <!-- Lighter error and hint text on the glass card, for 4.5:1 contrast (the .dark tokens fall short there). -->
        <main
            class="relative flex min-h-svh items-center justify-center px-4 py-8 [--destructive:#ffa19c] [--muted-foreground:#b8b8be] sm:px-8 lg:min-h-0 lg:justify-start lg:px-0"
        >
            <div class="w-full max-w-md">
                <Link
                    href="/"
                    class="mb-6 inline-flex min-h-11 items-center gap-3 rounded-full font-semibold tracking-tight text-white focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:hidden"
                >
                    <img
                        src="/kp-mark-56.png"
                        alt=""
                        class="size-10 rounded-full"
                        width="40"
                        height="40"
                    />
                    {{ name }}
                </Link>
                <div
                    class="rounded-3xl bg-white/[0.07] p-6 ring-1 ring-white/15 backdrop-blur-md sm:p-8"
                >
                    <div class="space-y-1">
                        <h1
                            v-if="title"
                            class="text-[26px] font-semibold tracking-[-0.02em] text-white"
                        >
                            {{ title }}
                        </h1>
                        <p
                            v-if="description"
                            class="text-sm leading-6 text-white/70"
                        >
                            {{ description }}
                        </p>
                    </div>
                    <div class="mt-6 space-y-5"><slot /></div>
                </div>
            </div>
        </main>
    </div>
</template>

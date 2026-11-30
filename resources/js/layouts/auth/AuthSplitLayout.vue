<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const name = page.props.name;

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="grid min-h-svh bg-background lg:grid-cols-[minmax(0,1.45fr)_minmax(440px,1fr)] lg:gap-5 lg:p-5"
    >
        <!-- Decorative brand panel (Clean Look sign-in): the one gradient element; text uses --primary-foreground (5.07:1 on --primary). -->
        <div
            class="relative hidden min-h-[calc(100svh-2.5rem)] overflow-hidden rounded-[32px] bg-linear-to-br from-[#5ac8fa] via-[#007aff] to-[#0060d6] p-10 text-primary-foreground lg:flex lg:flex-col xl:p-14 dark:border dark:bg-card dark:bg-none dark:text-foreground"
        >
            <div
                class="pointer-events-none absolute -top-32 -right-28 size-96 rounded-full bg-primary-foreground/10"
                aria-hidden="true"
            />
            <Link
                href="/"
                class="relative z-20 inline-flex w-fit items-center gap-3 rounded-lg text-lg font-semibold tracking-tight focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-4 focus-visible:outline-none"
            >
                <span
                    class="flex size-12 items-center justify-center rounded-[14px] bg-white text-[17px] font-bold text-primary"
                    aria-hidden="true"
                    >KP</span
                >
                {{ name }}
            </Link>
            <div class="relative z-20 mt-auto max-w-lg pb-6">
                <h2
                    class="text-4xl leading-[1.1] font-semibold tracking-[-0.03em] xl:text-5xl"
                >
                    Klinik Putrijaya's workspace
                </h2>
                <p class="mt-4 max-w-md text-base leading-7 opacity-95">
                    Front desk, consultation, dispensary, billing, stock and HR
                    in one place. For clinic staff only.
                </p>
            </div>
            <ul
                class="relative z-20 mt-6 flex flex-wrap gap-2"
                aria-label="Branches"
            >
                <li
                    v-for="branch in ['Cheras', 'Sg Besi', 'Puchong']"
                    :key="branch"
                    class="rounded-full bg-white/20 px-3 py-1 text-[12.5px]"
                >
                    {{ branch }}
                </li>
            </ul>
        </div>

        <main
            class="flex min-h-svh items-center justify-center px-4 py-8 sm:px-8 lg:min-h-0 lg:px-12"
        >
            <div
                class="w-full max-w-md rounded-[14px] border bg-card p-6 shadow-card sm:p-8"
            >
                <Link
                    href="/"
                    class="mb-8 inline-flex min-h-11 items-center gap-3 rounded-lg font-semibold tracking-tight text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-4 focus-visible:outline-none lg:hidden"
                >
                    <span
                        class="flex size-10 items-center justify-center rounded-[12px] bg-gradient-to-br from-[#5ac8fa] to-[#007aff] text-[13px] font-bold text-white"
                        aria-hidden="true"
                        >KP</span
                    >
                    {{ name }}
                </Link>
                <div class="space-y-1">
                    <h1
                        v-if="title"
                        class="text-[26px] font-semibold tracking-[-0.02em] text-foreground"
                    >
                        {{ title }}
                    </h1>
                    <p
                        v-if="description"
                        class="text-sm leading-6 text-muted-foreground"
                    >
                        {{ description }}
                    </p>
                </div>
                <div class="mt-8 space-y-6"><slot /></div>
            </div>
        </main>
    </div>
</template>

<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();

const name = usePage().props.name;
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center bg-background p-6 md:p-10"
    >
        <div class="w-full max-w-sm rounded-[14px] bg-card p-6 shadow-card">
            <Link
                :href="home()"
                class="mb-5 inline-flex min-h-11 items-center gap-2.5 text-sm font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
            >
                <span
                    class="flex size-8 items-center justify-center rounded-[10px] bg-gradient-to-br from-[#5ac8fa] to-[#007aff] text-[11px] font-bold text-white"
                    aria-hidden="true"
                    >KP</span
                >
                {{ name }}
            </Link>
            <div class="space-y-1">
                <h1 class="text-[22px] font-semibold tracking-[-0.02em]">
                    {{ title }}
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{ description }}
                </p>
            </div>
            <div class="mt-5 flex flex-col gap-5"><slot /></div>
        </div>
    </div>
</template>

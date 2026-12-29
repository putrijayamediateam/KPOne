<script setup lang="ts">
// The big card at the top of every confirmation pop-up (owner pick E, 28 Dec 2026): what the question is about, in one
// look. Blue for an ordinary step, red for reject, cancel, remove and the like.
export type ConfirmHeroFacts = {
    label: string;
    value: string | null | undefined;
    detail?: string | null;
};

defineProps<ConfirmHeroFacts & { destructive?: boolean }>();
</script>

<template>
    <div
        class="min-w-0 rounded-[20px] px-[18px] py-[15px] [overflow-wrap:anywhere] text-white"
        :class="
            destructive
                ? 'bg-[linear-gradient(150deg,#b8101b,#cf2d37)]'
                : 'bg-[linear-gradient(150deg,#0a5fd6,#1a6fe6)]'
        "
        data-testid="confirm-hero"
    >
        <p class="text-[13px] leading-5">{{ label }}</p>
        <p
            class="leading-tight font-bold tracking-tight tabular-nums"
            :class="
                (value?.length ?? 0) > 15 ? 'text-[23px]' : 'text-[29px]'
            "
        >
            {{ value }}
        </p>
        <p v-if="detail" class="mt-0.5 text-[13px] leading-5">{{ detail }}</p>
        <slot />
    </div>
</template>

<script setup lang="ts">
import { Toaster } from '@/components/ui/sonner';
</script>

<template>
    <!-- Owner, 7 Dec 2026: on the patient QR pages (<html class="kp-patient">) the wrapper steps aside so the
         pink band shows; the careers pages keep their own look. -->
    <div
        class="min-h-svh bg-zinc-50 text-zinc-950 in-[.kp-patient]:bg-transparent! in-[.kp-patient]:text-foreground! dark:bg-zinc-950 dark:text-zinc-50"
    >
        <slot />
        <Toaster />
    </div>
</template>

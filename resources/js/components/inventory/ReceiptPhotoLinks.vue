<script setup lang="ts">
// STK-62b: each link opens one delivery-order photo; every opening is audited.
defineProps<{ photos?: string[] }>();
</script>
<template>
    <p v-if="photos && photos.length > 0" class="flex flex-wrap gap-2 text-sm">
        <span class="text-muted-foreground">Photos ({{ photos.length }}):</span>
        <a
            v-for="(url, index) in photos"
            :key="url"
            :href="url"
            target="_blank"
            rel="noopener"
            class="font-medium text-primary underline-offset-2 hover:underline"
            >Photo {{ index + 1 }}</a
        >
    </p>
</template>

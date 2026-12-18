<script setup lang="ts">
/**
 * Menu 2 step 1 (owner, 15 Dec 2026): a page opened from Update stock (?from=update-stock) shows the way back, so
 * staff never get lost after saving. Remembered for the visit, because the page's own search drops the address part.
 */
import { onMounted, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { FROM_UPDATE_STOCK_KEY } from '@/lib/inventory-hubs';

// shortcut: kept per tab until Update stock is opened again, so a later direct visit to the same page in that tab
// still shows the link; harmless (it only goes back), upgrade to a server flag if it confuses anyone.
const KEY = FROM_UPDATE_STOCK_KEY;
const show = ref(false);

onMounted(() => {
    const from = new URLSearchParams(window.location.search).get('from');

    if (from === 'update-stock') {
        sessionStorage.setItem(KEY, window.location.pathname);
    }

    show.value = sessionStorage.getItem(KEY) === window.location.pathname;
});
</script>

<template>
    <BackLink
        v-if="show"
        href="/inventory/update-stock"
        label="Stock adjustment"
        plain
        data-testid="back-to-update-stock"
    />
</template>

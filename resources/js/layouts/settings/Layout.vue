<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed, provide } from 'vue';
import SettingsTop from '@/components/settings/SettingsTop.vue';
import { settingsTopFor } from '@/lib/settingsTop';

// Inside AdminLayout: a page of the Settings menus gets their shared top; every other page is drawn as it is.
defineOptions({ inheritAttrs: false });

const page = usePage();
const top = computed(() =>
    settingsTopFor(page.url, page.props.workspace?.shellMenu ?? []),
);
// The shared headers and page tabs read this and step aside, because the top already shows them.
provide('settings-top', top);
</script>

<template>
    <SettingsTop v-if="top" v-bind="top" />
    <slot />
</template>

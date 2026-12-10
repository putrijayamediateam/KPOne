<script setup lang="ts">
import AuthSplitLayout from '@/layouts/auth/AuthSplitLayout.vue';

// Page review (owner, 9 Dec 2026), sign-in design F: the password pages (forgot, reset, confirm, verify email) take the same
// night look as the sign-in page.
defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <AuthSplitLayout :title="title" :description="description">
        <slot />
    </AuthSplitLayout>
</template>

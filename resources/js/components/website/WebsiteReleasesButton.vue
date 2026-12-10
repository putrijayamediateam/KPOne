<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';

// Page review (owner, 8 Dec 2026): releases leave the content tabs and open from this header button, shown only to an
// account that may prepare releases (the route checks the same permission).
const page = usePage();
</script>

<template>
    <Link
        v-if="
            page.props.auth.permissions.includes(
                'website.releases.prepare.organisation',
            )
        "
        href="/website/releases"
        prefetch
        class="inline-flex min-h-11 items-center rounded-full border border-input bg-card px-5 text-sm font-medium text-foreground hover:bg-muted lg:min-h-9"
        data-test="website-releases-button"
        >Releases</Link
    >
</template>

<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { ActionLink } from '@/components/ui/action-link';

// Owner, 19 Dec 2026 (card, recommended): the prototype's Product & service has no page pills beyond Medicine and
// Service, so Package, Masterlist and Prescribing options open from these buttons, for the same permissions as before.
const page = usePage();
const links = computed(() => {
    const held =
        (page.props.auth as { permissions?: string[] } | undefined)
            ?.permissions ?? [];
    const any = (names: string[]) => names.some((name) => held.includes(name));

    return [
        {
            label: 'Package',
            href: '/catalogue/packages',
            show: any([
                'catalogue.packages.manage.organisation',
                'prices.publish.organisation',
            ]),
        },
        {
            label: 'Masterlist',
            href: '/inventory/skus',
            show: any(['inventory.view.branch']),
        },
        {
            label: 'Prescribing options',
            href: '/inventory-services-settings/medicine-details',
            show: any(['catalogue.settings.manage.organisation']),
        },
    ].filter((link) => link.show);
});
</script>

<template>
    <ActionLink
        v-for="link in links"
        :key="link.href"
        :href="link.href"
        variant="outline"
        class="min-h-11 rounded-full lg:min-h-9"
        data-testid="product-service-link"
        >{{ link.label }}</ActionLink
    >
</template>

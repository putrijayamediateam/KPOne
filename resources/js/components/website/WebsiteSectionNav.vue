<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref } from 'vue';

// Clean Look (Stage 3): the demo's "Website sections" strip. Links are only shown when the account may open the page,
// using the same permissions the routes enforce; the server stays the authority.
defineProps<{ current: string }>();

const page = usePage();
const strip = ref<HTMLElement | null>(null);
// On a phone the strip scrolls sideways: bring the current section into view on load.
onMounted(async () => {
    await nextTick();

    const element = strip.value?.querySelector<HTMLElement>(
        '[aria-current="page"]',
    );

    if (strip.value && element) {
        const box = strip.value.getBoundingClientRect();
        const target = element.getBoundingClientRect();

        strip.value.scrollLeft +=
            target.left - box.left - (box.width - target.width) / 2;
    }
});
const can = (permission: string) =>
    page.props.auth.permissions.includes(permission);
const view = 'website.content.view.organisation';
const sections = computed(() =>
    [
        {
            key: 'profiles',
            label: 'Branch profiles',
            href: '/website/branch-profiles',
            permission: view,
        },
        {
            key: 'doctors',
            label: 'Doctors',
            href: '/website/doctor-profiles',
            permission: view,
        },
        {
            key: 'careers',
            label: 'Careers',
            href: '/website/careers',
            permission: view,
        },
        {
            key: 'categories',
            label: 'Service categories',
            href: '/website/service-categories',
            permission: view,
        },
        {
            key: 'services',
            label: 'Website Services',
            href: '/website/services',
            permission: view,
        },
        {
            key: 'promotions',
            label: 'Promotions',
            href: '/website/promotions',
            permission: view,
        },
        {
            key: 'activities',
            label: 'Activities',
            href: '/website/activities',
            permission: view,
        },
        { key: 'faqs', label: 'FAQs', href: '/website/faqs', permission: view },
        {
            key: 'shield',
            label: 'Little Shield Programme',
            href: '/website/little-shield',
            permission: view,
        },
        {
            key: 'media',
            label: 'Media',
            href: '/website/media',
            permission: 'website.assets.manage.organisation',
        },
        {
            key: 'releases',
            label: 'Releases',
            href: '/website/releases',
            permission: 'website.releases.prepare.organisation',
        },
    ].filter((section) => can(section.permission)),
);
</script>

<template>
    <nav
        ref="strip"
        aria-label="Website sections"
        class="-mx-1 flex gap-1 overflow-x-auto [mask-image:linear-gradient(to_right,transparent,black_16px,black_calc(100%-28px),transparent)] px-1 pb-1 xl:[mask-image:none]"
        data-test="website-section-nav"
    >
        <Link
            v-for="section in sections"
            :key="section.key"
            :href="section.href"
            :aria-current="section.key === current ? 'page' : undefined"
            class="inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap lg:min-h-9"
            :class="
                section.key === current
                    ? 'bg-primary/10 text-link'
                    : 'text-foreground hover:bg-muted'
            "
            >{{ section.label }}</Link
        >
    </nav>
</template>

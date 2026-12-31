<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed, inject, onMounted, useTemplateRef } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';

/**
 * Page review (owner, 8 Dec 2026): the Website hub. Seven page tabs in the shared sliding-pill style
 * (components/billing/CollectCloseTabs.vue); Services and "Promotions & FAQs" add a small second pill row for the pages
 * inside them. Every page keeps its own address, forms and permissions; a link shows only when the account may open the
 * page (the same permissions the routes enforce). Releases are not a tab: they open from the header button.
 */
const props = defineProps<{ current: string }>();

const page = usePage();
const can = (permission: string) =>
    page.props.auth.permissions.includes(permission);
const view = 'website.content.view.organisation';

const groups = [
    {
        key: 'branches',
        label: 'Branches',
        pages: [
            {
                key: 'profiles',
                label: 'Branches',
                href: '/website/branch-profiles',
            },
        ],
        permission: view,
    },
    {
        key: 'doctors',
        label: 'Doctors',
        pages: [
            {
                key: 'doctors',
                label: 'Doctors',
                href: '/website/doctor-profiles',
            },
        ],
        permission: view,
    },
    {
        key: 'careers',
        label: 'Careers',
        pages: [{ key: 'careers', label: 'Careers', href: '/website/careers' }],
        permission: view,
    },
    {
        key: 'services',
        label: 'Services',
        pages: [
            { key: 'services', label: 'Services', href: '/website/services' },
            {
                key: 'categories',
                label: 'Categories',
                href: '/website/service-categories',
            },
        ],
        permission: view,
    },
    {
        key: 'news',
        label: 'Promotions & FAQs',
        pages: [
            {
                key: 'promotions',
                label: 'Promotions',
                href: '/website/promotions',
            },
            {
                key: 'activities',
                label: 'Activities',
                href: '/website/activities',
            },
            { key: 'faqs', label: 'FAQs', href: '/website/faqs' },
        ],
        permission: view,
    },
    {
        key: 'shield',
        label: 'Little Shield',
        pages: [
            {
                key: 'shield',
                label: 'Little Shield',
                href: '/website/little-shield',
            },
        ],
        permission: view,
    },
    {
        key: 'media',
        label: 'Media',
        pages: [{ key: 'media', label: 'Media', href: '/website/media' }],
        permission: 'website.assets.manage.organisation',
    },
];

const tabs = computed(() => groups.filter((group) => can(group.permission)));
const currentGroup = computed(() =>
    groups.find((group) =>
        group.pages.some((item) => item.key === props.current),
    ),
);
const track =
    'flex w-fit max-w-full min-w-0 [scrollbar-width:none] flex-nowrap gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]';
const item =
    'inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
// Phone sweep (9 Dec 2026): on a narrow screen the chosen tab may sit past the edge of its strip, so bring it into view.
const sectionNav = useTemplateRef<HTMLElement>('sectionNav');
const subsectionNav = useTemplateRef<HTMLElement>('subsectionNav');
onMounted(() => {
    for (const nav of [sectionNav.value, subsectionNav.value]) {
        nav?.querySelector('[aria-current="page"]')?.scrollIntoView({
            inline: 'nearest',
            block: 'nearest',
        });
    }
});
const tone = (active: boolean) =>
    active
        ? 'bg-card text-foreground shadow-card'
        : 'text-muted-foreground hover:text-foreground';
// The Settings top already shows the title and the tabs.
const top = inject('settings-top', null);
</script>

<template>
    <div v-if="!top" class="flex min-w-0 flex-col gap-2">
        <nav
            ref="sectionNav"
            aria-label="Website sections"
            :class="track"
            data-test="website-section-nav"
        >
            <SlidingPill remember="website" />
            <Link
                v-for="tab in tabs"
                :key="tab.key"
                :href="tab.pages[0].href"
                prefetch
                :aria-current="
                    tab.key === currentGroup?.key ? 'page' : undefined
                "
                :class="[item, tone(tab.key === currentGroup?.key)]"
                >{{ tab.label }}</Link
            >
        </nav>
        <nav
            v-if="currentGroup && currentGroup.pages.length > 1"
            ref="subsectionNav"
            :aria-label="`${currentGroup.label} pages`"
            :class="track"
            data-test="website-subsection-nav"
        >
            <SlidingPill :remember="`website-${currentGroup.key}`" />
            <Link
                v-for="sub in currentGroup.pages"
                :key="sub.key"
                :href="sub.href"
                prefetch
                :aria-current="sub.key === current ? 'page' : undefined"
                :class="[item, tone(sub.key === current)]"
                >{{ sub.label }}</Link
            >
        </nav>
    </div>
</template>

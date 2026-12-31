<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { nextTick, ref, watch } from 'vue';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import type { ShellHub, ShellPill } from '@/lib/shellMenu';

/**
 * One top for every Settings page (owner, 29 Dec 2026, from the prototype): the menu's title with the page's own buttons on
 * the right, the menu's pages as pills, and small tabs only where a pill holds several pages.
 */
const props = defineProps<{ menu: ShellHub; pill: ShellPill; at: string }>();

// On a phone the chosen pill or tab may sit past the edge of its row, so it is brought to the middle.
const rows = ref<HTMLElement | null>(null);
watch(
    () => props.at,
    async () => {
        await nextTick();
        rows.value
            ?.querySelectorAll<HTMLElement>('[aria-current="page"]')
            .forEach((link) => {
                const nav = link.closest('nav')!;
                nav.scrollLeft =
                    link.offsetLeft - (nav.clientWidth - link.offsetWidth) / 2;
            });
    },
    { immediate: true, flush: 'post' },
);
</script>

<template>
    <div
        ref="rows"
        class="flex min-w-0 flex-col gap-4 px-4 pt-6 pb-4 lg:px-8"
        data-test="settings-top"
    >
        <div class="flex min-h-11 flex-wrap items-center justify-between gap-3">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] lg:text-[30px]"
            >
                {{ menu.title }}
            </h1>
            <div
                id="settings-actions"
                class="flex flex-wrap items-center gap-2"
            />
        </div>
        <nav
            v-if="(menu.pills?.length ?? 0) > 1"
            :aria-label="menu.title"
            class="relative flex w-fit max-w-full min-w-0 [scrollbar-width:none] gap-0.5 overflow-x-auto rounded-full bg-muted p-[3px]"
            data-test="settings-pills"
        >
            <SlidingPill :key="menu.title" />
            <Link
                v-for="item in menu.pills"
                :key="item.title"
                :href="item.href"
                :aria-current="item.title === pill.title ? 'page' : undefined"
                class="relative inline-flex min-h-11 shrink-0 items-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                :class="
                    item.title === pill.title
                        ? 'bg-card text-foreground shadow-card'
                        : 'text-muted-foreground hover:text-foreground'
                "
                >{{ item.title }}</Link
            >
        </nav>
        <nav
            v-if="pill.tabs.length > 1 && !pill.stacked"
            :aria-label="`${pill.title} pages`"
            class="relative flex max-w-full min-w-0 [scrollbar-width:none] gap-x-[22px] overflow-x-auto border-b"
            data-test="settings-tabs"
        >
            <Link
                v-for="tab in pill.tabs"
                :key="tab.href"
                :href="tab.href"
                :aria-current="tab.href === at ? 'page' : undefined"
                class="-mb-px inline-flex min-h-11 shrink-0 items-center border-b-2 text-[13.5px] whitespace-nowrap focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-[38px]"
                :class="
                    tab.href === at
                        ? 'border-primary font-semibold text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'
                "
                >{{ tab.title }}</Link
            >
        </nav>
    </div>
</template>

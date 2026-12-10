<script setup lang="ts">
// Port of the demo MyQueue "Helpful information" aside: collapsible cards (About this tab,
// Today at a glance, Related pages, Good to know). Static guidance only; no server calls. The page shows or hides
// the whole aside with its own "Hide helpful info" button, which sits on the search row as in the demo.
import { Link } from '@inertiajs/vue3';
import { ChevronDown } from '@lucide/vue';
import { reactive } from 'vue';
import SlideToggle from '@/components/ui/slide/SlideToggle.vue';

// The Consultation page reuses the panel (demo Consultation): "About this page", and no "Today at a glance" when
// there is nothing to count.
withDefaults(
    defineProps<{
        aboutTitle?: string;
        tabLabel: string;
        note: string;
        glance: Array<{ label: string; count: number }>;
        related: Array<{ href: string; label: string }>;
        tip: string;
    }>(),
    { aboutTitle: 'About this tab' },
);

const open = reactive<Record<string, boolean>>({
    about: true,
    today: true,
    rel: false,
    tips: false,
});
</script>

<template>
    <div class="min-w-0 flex-col gap-2.5" data-testid="helpful-info">
        <aside
            aria-label="Helpful information"
            class="flex min-w-0 flex-col gap-2.5"
        >
            <section
                class="overflow-hidden rounded-[14px] border bg-card shadow-card"
            >
                <button
                    type="button"
                    class="flex min-h-11 w-full items-center gap-2 px-4 text-[13.5px] font-semibold"
                    :aria-expanded="open.about"
                    @click="open.about = !open.about"
                >
                    <span class="flex-1 text-left">{{ aboutTitle }}</span>
                    <span class="text-xs font-medium text-muted-foreground">{{
                        tabLabel
                    }}</span>
                    <ChevronDown
                        class="size-4 text-muted-foreground transition-transform"
                        :class="open.about ? 'rotate-180' : ''"
                    />
                </button>
                <SlideToggle>
                    <div v-if="open.about" class="px-4 pb-3">
                        <p class="text-[12.5px] text-foreground/80">
                            {{ note }}
                        </p>
                    </div>
                </SlideToggle>
            </section>
            <section
                v-if="glance.length"
                class="overflow-hidden rounded-[14px] border bg-card shadow-card"
            >
                <button
                    type="button"
                    class="flex min-h-11 w-full items-center gap-2 px-4 text-[13.5px] font-semibold"
                    :aria-expanded="open.today"
                    @click="open.today = !open.today"
                >
                    <span class="flex-1 text-left">Today at a glance</span>
                    <ChevronDown
                        class="size-4 text-muted-foreground transition-transform"
                        :class="open.today ? 'rotate-180' : ''"
                    />
                </button>
                <SlideToggle>
                    <div v-if="open.today" class="flex flex-col px-4 pb-3">
                        <div
                            v-for="item in glance"
                            :key="item.label"
                            class="flex min-h-9 items-center gap-2.5 border-t text-[13px]"
                        >
                            <span class="min-w-0 flex-1">{{ item.label }}</span>
                            <span class="text-muted-foreground tabular-nums">{{
                                item.count
                            }}</span>
                        </div>
                    </div>
                </SlideToggle>
            </section>
            <section
                class="overflow-hidden rounded-[14px] border bg-card shadow-card"
            >
                <button
                    type="button"
                    class="flex min-h-11 w-full items-center gap-2 px-4 text-[13.5px] font-semibold"
                    :aria-expanded="open.rel"
                    @click="open.rel = !open.rel"
                >
                    <span class="flex-1 text-left">Related pages</span>
                    <ChevronDown
                        class="size-4 text-muted-foreground transition-transform"
                        :class="open.rel ? 'rotate-180' : ''"
                    />
                </button>
                <SlideToggle>
                    <div v-if="open.rel" class="flex flex-col px-4 pb-3">
                        <p
                            v-if="related.length === 0"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            —
                        </p>
                        <Link
                            v-for="item in related"
                            :key="item.href"
                            :href="item.href"
                            class="flex min-h-9 items-center gap-2.5 border-t text-[13px] text-primary"
                            >{{ item.label }}</Link
                        >
                    </div>
                </SlideToggle>
            </section>
            <section
                class="overflow-hidden rounded-[14px] border bg-card shadow-card"
            >
                <button
                    type="button"
                    class="flex min-h-11 w-full items-center gap-2 px-4 text-[13.5px] font-semibold"
                    :aria-expanded="open.tips"
                    @click="open.tips = !open.tips"
                >
                    <span class="flex-1 text-left">Good to know</span>
                    <ChevronDown
                        class="size-4 text-muted-foreground transition-transform"
                        :class="open.tips ? 'rotate-180' : ''"
                    />
                </button>
                <SlideToggle>
                    <div v-if="open.tips" class="px-4 pb-3">
                        <p class="text-[12.5px] text-foreground/80">
                            {{ tip }}
                        </p>
                    </div>
                </SlideToggle>
            </section>
        </aside>
    </div>
</template>

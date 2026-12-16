<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed } from 'vue';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { markGoingBack, previousPage } from '@/lib/back-trail';

// The one back button for the whole app (owner, 29 Nov 2026).
// Owner, 7 Dec 2026: it returns to the KPJaya page this tab came from; design C is a round brand-blue arrow on the page's title
// line, and the place it goes ("Back to Registration") shows on hover and is its accessible name. The page's own href and label
// are the fallback when there is no previous page (a new tab, a bookmark or a refresh).
// `plain` renders a normal link (a full page load) for the few places that must leave the single-page app; it keeps its own href.
defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{ href: string; label: string; plain?: boolean }>(),
    { plain: false },
);
const previous = computed(() => (props.plain ? null : previousPage.value));
const text = computed(() => {
    // A few pages already pass a full "Back to …" or "Back" label; the rest pass just the parent's name.
    if (!previous.value) {
        return /^back\b/i.test(props.label)
            ? props.label
            : `Back to ${props.label}`;
    }

    return previous.value.title ? `Back to ${previous.value.title}` : 'Back';
});
</script>

<template>
    <TooltipProvider :delay-duration="200">
        <Tooltip>
            <TooltipTrigger as-child>
                <component
                    :is="plain ? 'a' : Link"
                    v-bind="$attrs"
                    :href="previous?.url ?? href"
                    :aria-label="text"
                    class="inline-flex size-9 shrink-0 items-center justify-center self-start justify-self-start rounded-full border border-primary/35 bg-background text-primary transition-colors hover:bg-primary/10 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none max-lg:size-11"
                    data-slot="back-link"
                    @click="previous && markGoingBack()"
                >
                    <ArrowLeft class="size-[18px]" aria-hidden="true" />
                </component>
            </TooltipTrigger>
            <TooltipContent side="bottom">{{ text }}</TooltipContent>
        </Tooltip>
    </TooltipProvider>
</template>

<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ChevronDown, Plus } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

// One Add button for the whole Catalogue (owner request 2026-11-29). Choosing the tab you are on opens that tab's existing
// add dialog; choosing the other one opens its page with the same dialog already open (`?add=1`, read once and removed).
const props = defineProps<{ current: 'medicine' | 'service' }>();
const emit = defineEmits<{ add: [] }>();

const page = usePage();
const navigation = computed(
    () =>
        (page.props.workspace?.navigation ?? {}) as {
            medicineCatalogue?: boolean;
            clinicalServiceCatalogue?: boolean;
        },
);
const items = computed(() =>
    [
        {
            key: 'medicine' as const,
            label: 'Medicine',
            href: '/medicines',
            allowed: navigation.value.medicineCatalogue === true,
        },
        {
            key: 'service' as const,
            label: 'Service',
            href: '/clinical-services',
            allowed: navigation.value.clinicalServiceCatalogue === true,
        },
    ].filter((item) => item.allowed),
);
const choose = (key: 'medicine' | 'service', href: string) => {
    if (key === props.current) {
        emit('add');

        return;
    }

    router.visit(`${href}?add=1`);
};
</script>

<template>
    <DropdownMenu>
        <DropdownMenuTrigger as-child>
            <!-- Owner, 21 Dec 2026 (prototype): "+ New" sits above the list, as a plain blue text button. -->
            <button
                type="button"
                class="inline-flex min-h-9 items-center gap-1 rounded-md px-1 text-[13px] font-semibold text-primary hover:text-primary/80 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                data-testid="catalogue-add"
            >
                <Plus class="size-3.5" aria-hidden="true" />New
                <ChevronDown class="size-3.5" aria-hidden="true" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent align="end" class="w-44">
            <DropdownMenuItem
                v-for="item in items"
                :key="item.key"
                class="min-h-11"
                @select="choose(item.key, item.href)"
                >{{ item.label }}</DropdownMenuItem
            >
        </DropdownMenuContent>
    </DropdownMenu>
</template>

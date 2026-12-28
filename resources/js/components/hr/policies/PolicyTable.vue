<script setup lang="ts">
/** The plain table of HR Policies: grey headings, thin lines, row buttons at the right. On a phone a short
 * table, or one with `stack`, puts each row in lines; `data-label` on a cell names it there. `widths` are Tailwind classes. */
defineProps<{
    caption: string;
    heads: string[];
    widths?: string[];
    stack?: boolean;
}>();
</script>

<template>
    <table
        class="w-full table-fixed text-left text-[13.5px] [&_tbody_th]:px-2 [&_tbody_th]:py-2.5 [&_tbody_th]:font-semibold [&_tbody_th]:[overflow-wrap:anywhere] [&_tbody_tr]:border-t [&_tbody_tr]:border-border/60 [&_td]:px-2 [&_td]:py-2.5 [&_td]:align-middle [&_td]:[overflow-wrap:anywhere] [&_td:last-child]:text-right"
        :class="
            (stack || heads.length <= 3) &&
            'max-sm:block max-sm:[&_tbody]:block max-sm:[&_tbody_th]:block max-sm:[&_tbody_th]:pb-0 max-sm:[&_td]:block max-sm:[&_td]:py-1 max-sm:[&_td:last-child]:text-left max-sm:[&_td[data-label]]:before:mr-2 max-sm:[&_td[data-label]]:before:text-muted-foreground max-sm:[&_td[data-label]]:before:content-[attr(data-label)] max-sm:[&_thead]:sr-only max-sm:[&_tr]:block'
        "
    >
        <caption class="sr-only">
            {{
                caption
            }}
        </caption>
        <thead>
            <tr class="text-[12px] text-muted-foreground">
                <th
                    v-for="(head, i) in heads"
                    :key="i"
                    scope="col"
                    class="px-2 pb-1.5 font-medium"
                    :class="widths?.[i]"
                >
                    <span v-if="head">{{ head }}</span>
                    <span v-else class="sr-only">Actions</span>
                </th>
            </tr>
        </thead>
        <tbody>
            <slot />
        </tbody>
    </table>
</template>

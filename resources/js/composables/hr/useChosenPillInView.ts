import { onMounted, ref } from 'vue';

/**
 * On a phone the Conduct section pills scroll sideways; when a page opens on a later pill (Closed, say), scroll the
 * row so the chosen pill is in view. Only the pill row moves, never the page.
 */
export function useChosenPillInView() {
    const pillRow = ref<HTMLElement | null>(null);

    onMounted(() => {
        const row = pillRow.value;
        const chosen = row?.querySelector<HTMLElement>(
            '[role="tab"][aria-selected="true"]',
        );

        if (row && chosen && row.scrollWidth > row.clientWidth) {
            row.scrollLeft =
                chosen.offsetLeft - (row.clientWidth - chosen.offsetWidth) / 2;
        }
    });

    return { pillRow };
}

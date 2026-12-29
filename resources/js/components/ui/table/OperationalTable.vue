<script setup lang="ts">
import { onBeforeUnmount, onMounted, useTemplateRef } from 'vue';

const props = withDefaults(
    defineProps<{
        label: string;
        columns: number;
        variant?: 'default' | 'catalogue';
        empty?: boolean;
        emptyMessage?: string;
        loading?: boolean;
        // With fit: the width the table needs to show every column side by side. When the wrapper is narrower than
        // this, columns marked data-priority="low" fold into labelled lines of the row's first cell, and below 640 px
        // each row becomes a label/value card (table rule, 30 Nov 2026). Without fit: a forced minimum width.
        minWidth?: string;
        // Opt in to the table rule: no forced minimum width, folding of low-priority columns and cards below 640 px.
        // Without it the table behaves as before (it keeps its minimum width and scrolls sideways when narrower).
        fit?: boolean;
    }>(),
    {
        variant: 'default',
        empty: false,
        emptyMessage: 'No records are available.',
        loading: false,
        minWidth: '720px',
        fit: false,
    },
);

const CARD_WIDTH = 640;
const root = useTemplateRef<HTMLElement>('root');
let resizeObserver: ResizeObserver | null = null;
let mutationObserver: MutationObserver | null = null;
let frame = 0;

// Header text and the "low" mark of each header cell, matched to the row's cells by column position. Cells that span
// more than one column (group rows, empty rows) are left alone. Attributes set here are not bound by any page, so a
// page re-render does not remove them; the observer sets them again when rows are replaced.
const syncCells = () => {
    const element = root.value;
    const table = element?.querySelector('table');

    if (!props.fit || !element || !table) {
        return;
    }

    const heads = Array.from(
        table.querySelectorAll<HTMLElement>('thead tr:last-child > *'),
    );
    const labels = heads.map((head) => head.textContent?.trim() ?? '');
    const low = heads.map(
        (head) => head.getAttribute('data-priority') === 'low',
    );

    table.querySelectorAll('tbody > tr').forEach((row) => {
        if (row.hasAttribute('data-empty-row')) {
            return;
        }

        const cells = Array.from(row.children) as HTMLElement[];
        let column = 0;

        cells.forEach((cell) => {
            const span = Number(cell.getAttribute('colspan') ?? 1);
            const index = column;
            column += span;

            if (span > 1) {
                return;
            }

            if (labels[index]) {
                cell.setAttribute('data-label', labels[index]);
            }

            // A cell with several lines (a name and its number) stacks under its label in card mode.
            if (cell.childElementCount > 1) {
                cell.setAttribute('data-stack', '');
            }

            if (low[index]) {
                cell.setAttribute('data-priority', 'low');
            } else {
                cell.removeAttribute('data-priority');
            }
        });

        const folded = cells
            .filter((cell) => cell.getAttribute('data-priority') === 'low')
            .map((cell) => {
                const text = (cell.textContent ?? '').replace(/\s+/g, ' ').trim();

                return text
                    ? `${cell.getAttribute('data-label') ?? ''}: ${text}`
                    : '';
            })
            .filter(Boolean)
            .join('\n');
        const host = cells.find(
            (cell) => cell.getAttribute('data-priority') !== 'low',
        );

        cells.forEach((cell) => cell.removeAttribute('data-fold'));

        if (host && folded) {
            host.setAttribute('data-fold', folded);
        }
    });
};

const measure = () => {
    const element = root.value;

    if (!props.fit || !element) {
        return;
    }

    const width = element.clientWidth;
    const natural = Number.parseInt(props.minWidth, 10) || 0;

    element.toggleAttribute('data-cards', width > 0 && width < CARD_WIDTH);
    element.toggleAttribute(
        'data-folded',
        width >= CARD_WIDTH && natural > width,
    );
};

const refresh = () => {
    cancelAnimationFrame(frame);
    frame = requestAnimationFrame(() => {
        syncCells();
        measure();
    });
};

onMounted(() => {
    syncCells();
    measure();

    if (typeof ResizeObserver !== 'undefined' && root.value) {
        resizeObserver = new ResizeObserver(refresh);
        resizeObserver.observe(root.value);
    }

    if (typeof MutationObserver !== 'undefined' && root.value) {
        mutationObserver = new MutationObserver(refresh);
        mutationObserver.observe(root.value, {
            childList: true,
            subtree: true,
            characterData: true,
        });
    }
});

onBeforeUnmount(() => {
    cancelAnimationFrame(frame);
    resizeObserver?.disconnect();
    mutationObserver?.disconnect();
});
</script>

<template>
    <div
        ref="root"
        class="operational-table max-w-full overflow-x-auto border bg-card"
        :class="
            variant === 'catalogue'
                ? 'rounded-lg shadow-card'
                : 'rounded-lg shadow-card'
        "
        role="region"
        :aria-label="label"
        tabindex="0"
    >
        <table
            class="w-full text-left"
            :class="variant === 'catalogue' ? 'text-xs' : 'text-sm'"
            :style="fit ? undefined : { minWidth }"
            :aria-busy="loading"
        >
            <caption class="sr-only">
                {{ label }}
            </caption>
            <thead
                class="border-b text-[13px] font-semibold text-muted-foreground"
                :class="
                    variant === 'catalogue'
                        ? 'bg-card-quiet [&_th]:px-3 [&_th]:py-2 [&_th]:whitespace-nowrap'
                        : 'bg-card-quiet [&_th]:px-3 [&_th]:py-2.5'
                "
            >
                <slot name="head" />
            </thead>
            <tbody
                class="[&_tr]:min-h-[52px] [&_tr]:border-b [&_tr]:border-border/70 [&_tr:last-child]:border-0 [&_tr:not([data-empty-row])]:transition-colors [&_tr:not([data-empty-row])]:hover:bg-muted [&_th]:px-3 [&_th]:py-2.5 [&_td]:px-3 [&_td]:py-2.5"
                :class="
                    variant === 'catalogue'
                        ? '[&_tr]:border-border/60 [&_tr:not([data-empty-row])]:hover:bg-muted/30 [&_td]:py-2'
                        : ''
                "
            >
                <tr v-if="loading" data-empty-row>
                    <td
                        :colspan="columns"
                        class="h-20 text-center text-sm text-muted-foreground"
                        role="status"
                    >
                        Loading records…
                    </td>
                </tr>
                <tr v-else-if="empty" data-empty-row>
                    <td
                        :colspan="columns"
                        class="h-24 text-center text-sm text-muted-foreground"
                    >
                        {{ emptyMessage }}
                    </td>
                </tr>
                <slot v-else name="body" />
            </tbody>
        </table>
    </div>
</template>

<style>
/* Table rule: folded columns. Below the table's natural width the low-priority cells hide and their text shows as
   labelled lines under the row's first cell. */
.operational-table[data-folded] [data-priority='low'] {
    display: none;
}
.operational-table[data-folded] tbody [data-fold]::after {
    content: attr(data-fold);
    display: block;
    margin-top: 0.125rem;
    font-size: 0.75rem;
    line-height: 1rem;
    font-weight: 400;
    white-space: pre-line;
    color: var(--foreground);
    opacity: 0.8;
}

/* Table rule: below 640 px every row is a card of label/value pairs. */
.operational-table[data-cards] table,
.operational-table[data-cards] tbody,
.operational-table[data-cards] tbody > tr,
.operational-table[data-cards] tbody > tr > * {
    display: block;
}
.operational-table[data-cards] thead {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
}
.operational-table[data-cards] tbody > tr {
    padding: 0.5rem 0.25rem;
}
.operational-table[data-cards] tbody > tr[data-empty-row] {
    padding: 0;
}
.operational-table[data-cards] tbody > tr > [data-label] {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    gap: 0.125rem 0.75rem;
    text-align: right;
    padding: 0.25rem 0.75rem;
}
/* A row without a button has nothing to name. */
.operational-table[data-cards] tbody > tr > [data-label]:empty {
    display: none;
}
.operational-table[data-cards] tbody > tr > [data-stack] {
    flex-direction: column;
    align-items: flex-start;
    text-align: left;
}
.operational-table[data-cards] tbody > tr > [data-label]::before {
    content: attr(data-label);
    flex: none;
    max-width: 50%;
    text-align: left;
    font-family: var(--font-sans);
    font-size: 0.75rem;
    font-weight: 500;
    color: var(--muted-foreground);
}
</style>

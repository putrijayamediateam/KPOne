<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { computed, nextTick, ref, watch } from 'vue';
import HelpfulInfo from '@/components/billing/HelpfulInfo.vue';
import { Button } from '@/components/ui/button';

const props = defineProps<{
    labels: {
        clinic: string;
        branch: string;
        patient: { name: string };
        date: string;
        items: Array<{
            name: string;
            lines: string[];
            emphasis: number[];
            // DSP-10: the thick rule follows this many header rows; the controlled line prints below the border.
            ruleAfter: number;
            controlled: string | null;
            previewUrl: string;
        }>;
        blocked: Array<{ name: string; errors: string[] }>;
        token: string | null;
        branchId: number;
        excludedCount: number;
        pageSize: { width: number; height: number };
    };
    // DSP-2: lines whose batch and expiry are not printed, with the reason (screen only).
    labelBatchNotes?: Array<{ name: string; previewUrl: string; note: string }>;
    // DSP-6: labels (by preview URL) printed before; they print with the REPRINT mark.
    labelReprints?: string[];
    // DSP-26: false for the Resident Doctor's view-only preview (no Print button, no printer checklist).
    labelCanPrint?: boolean;
    // CL3: screen-only panels under the labels; the print log only for people who may print.
    labelLimitsSummary?: Array<{ label: string; value: string }>;
    labelPrintLog?: Array<{
        name: string;
        printNumber: number;
        by: string | null;
        at: string;
    }>;
}>();
const canPrint = computed(() => props.labelCanPrint !== false);
// CL3 (Daniel): the latest 10 prints first; the server sends at most 30.
const PRINT_LOG_SHOWN = 10;
const allPrints = ref(false);
const shownPrintLog = computed(() =>
    allPrints.value
        ? (props.labelPrintLog ?? [])
        : (props.labelPrintLog ?? []).slice(0, PRINT_LOG_SHOWN),
);
const page = usePage();
// Layout B (owner, 9 Dec 2026): back to the case this preview came from.
const dispensingUrl = computed(
    () => page.url.match(/^\/dispensary\/[^/?#]+/)?.[0] ?? '/dispensary',
);
// Q2 (9 Dec 2026): the branch address is too long; the label keeps blocking and says where the shorter one is set.
const addressBlocked = computed(() =>
    props.labels.blocked.some((item) =>
        item.errors.some((message) => message.startsWith('Address:')),
    ),
);
const helpAbout =
    'A preview of the medicine labels from the saved dispensing record, at true size when printed.';
const helpTips = [
    'Saved fulfilment data only. Unsaved workspace edits are not included.',
    'Printing does not confirm dispensing or change stock.',
    'This is the live record, so a reprint may differ from an earlier label. Discard superseded paper labels after an edit.',
    'Printing from the browser menu is not logged.',
];
const batchNotes = computed(() => props.labelBatchNotes ?? []);
const reprinted = ref<string[]>([...(props.labelReprints ?? [])]);
watch(
    () => props.labelReprints,
    (urls) => {
        reprinted.value = [...new Set([...reprinted.value, ...(urls ?? [])])];
    },
);
const reprintCount = computed(
    () =>
        props.labels.items.filter((item) =>
            reprinted.value.includes(item.previewUrl),
        ).length,
);
const busy = ref(false);
const error = ref('');
const retired = ref(false);
const changed = computed(
    () => props.labels.branchId !== page.props.branchContext?.active?.id,
);
watch(changed, (value) => {
    if (value) {
        retired.value = true;
    }
});
const printLabels = async () => {
    if (
        busy.value ||
        changed.value ||
        retired.value ||
        props.labels.blocked.length
    ) {
        return;
    }

    busy.value = true;
    error.value = '';

    try {
        // DSP-6b: the check logs the print, so it is a POST to this page's own address plus /print.
        const url = new URL(window.location.href);
        url.pathname = `${url.pathname.replace(/\/$/, '')}/print`;
        url.search = '';
        const csrf =
            window.document
                ?.querySelector('meta[name="csrf-token"]')
                ?.getAttribute('content') ?? '';
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf,
            },
            body: JSON.stringify({
                token: props.labels.token,
                branch: props.labels.branchId,
            }),
        });

        if (!response.ok) {
            throw new Error('stale');
        }

        // DSP-6: the check also logged this print; lines printed before carry the REPRINT mark.
        const result = await response.json();

        if (!result.current || changed.value || retired.value) {
            throw new Error('stale');
        }

        reprinted.value = [
            ...new Set([...reprinted.value, ...(result.reprints ?? [])]),
        ];
        await nextTick();
        window.print();
    } catch {
        error.value =
            'The saved dispensing record or access changed. Reload and review before printing.';
        retired.value = true;
    } finally {
        busy.value = false;
    }
};
</script>

<template>
    <Head title="Medicine label preview">
        <component :is="'style'">{{
            `@page { size: ${labels.pageSize.width}mm ${labels.pageSize.height}mm; margin: 0; }`
        }}</component>
    </Head>
    <main
        class="label-preview"
        :style="{
            '--label-width': labels.pageSize.width + 'mm',
            '--label-height': labels.pageSize.height + 'mm',
        }"
    >
        <!-- Layout B (owner, 9 Dec 2026): the label on the left, Print and the cards beside it. Screen only. -->
        <div class="label-layout" data-testid="label-layout">
            <Link
                :href="dispensingUrl"
                class="print-toolbar back-link inline-flex items-center gap-1.5 text-sm font-medium text-primary"
                data-testid="label-back"
            >
                <ArrowLeft class="size-4" aria-hidden="true" />
                Back to dispensing
            </Link>
            <div class="label-pane" data-testid="label-pane">
                <header class="print-toolbar pane-head">
                    <h1>
                        Medicine label preview
                        <span class="meta"
                            >· {{ labels.patient.name
                            }}<template v-if="labels.items.length">
                                · {{ labels.items.length }}
                                {{
                                    labels.items.length === 1
                                        ? 'label'
                                        : 'labels'
                                }}</template
                            ></span
                        >
                    </h1>
                    <p v-if="!changed && !retired" class="meta">
                        Generated {{ labels.date }}.
                        <template v-if="labels.excludedCount">
                            {{ labels.excludedCount }} pending, removed or
                            zero-quantity lines left out.
                        </template>
                    </p>
                    <p v-if="changed || retired" role="alert">
                        Reload this visit to review the current authorised
                        record.
                    </p>
                    <p v-if="error" role="alert">{{ error }}</p>
                </header>
                <template v-if="!changed && !retired">
                    <section
                        v-if="labels.blocked.length"
                        class="print-toolbar grid gap-2 rounded-xl bg-destructive/5 p-4 dark:bg-destructive/15"
                        aria-label="Blocked labels"
                        role="alert"
                    >
                        <h2 class="font-semibold text-destructive">
                            Printing blocked — no labels in this selection will
                            print
                        </h2>
                        <article v-for="(item, i) in labels.blocked" :key="i">
                            <strong>{{ item.name }}</strong>
                            <ul>
                                <li
                                    v-for="message in item.errors"
                                    :key="message"
                                >
                                    {{ message }}
                                </li>
                            </ul>
                        </article>
                        <p
                            v-if="addressBlocked"
                            data-testid="label-address-hint"
                        >
                            The clinic address is too long for the label. Set a
                            shorter "Address on drug labels" in Business
                            details.
                        </p>
                        <p>
                            Review the saved fields in Dispensary. Do not
                            shorten clinical directions merely to fit a label.
                            Nothing is truncated or split into continuation
                            pages.
                        </p>
                    </section>
                    <section
                        v-if="batchNotes.length"
                        class="print-toolbar"
                        aria-label="Expiry"
                        data-testid="label-batch-notes"
                    >
                        <p>
                            The expiry is printed only when exactly one batch
                            was used for a medicine; otherwise the label shows
                            "EXP: -".
                        </p>
                        <ul>
                            <li
                                v-for="note in batchNotes"
                                :key="note.previewUrl"
                            >
                                <strong>{{ note.name }}</strong
                                >: {{ note.note }}
                            </li>
                        </ul>
                    </section>
                    <section
                        v-if="labels.blocked.length && labels.items.length"
                        class="print-toolbar"
                        aria-label="Individually printable labels"
                    >
                        <h2>Other medicines can print individually</h2>
                        <p>
                            The blocked medicines above will not be included.
                            Open and review each eligible label separately.
                        </p>
                        <ul>
                            <li
                                v-for="item in labels.items"
                                :key="item.previewUrl"
                            >
                                <a :href="item.previewUrl" class="underline"
                                    >Preview and print: {{ item.name }}</a
                                >
                            </li>
                        </ul>
                    </section>
                    <section
                        v-if="!labels.blocked.length"
                        aria-label="Medicine labels"
                    >
                        <article
                            v-for="(item, i) in labels.items"
                            :key="i"
                            class="medicine-label"
                        >
                            <div class="label-box">
                                <span
                                    v-if="reprinted.includes(item.previewUrl)"
                                    class="reprint-mark"
                                    data-testid="label-reprint-mark"
                                    >REPRINT</span
                                >
                                <p
                                    v-for="(line, n) in item.lines"
                                    :key="n"
                                    class="label-line"
                                    :class="{
                                        'safety-emphasis':
                                            item.emphasis.includes(n),
                                        'label-rule': n === item.ruleAfter - 1,
                                        'label-bottom':
                                            n === item.lines.length - 1,
                                    }"
                                >
                                    {{ line }}
                                </p>
                            </div>
                            <p
                                v-if="item.controlled"
                                class="controlled-line"
                                data-testid="label-controlled"
                            >
                                {{ item.controlled }}
                            </p>
                        </article>
                    </section>
                </template>
            </div>
            <aside class="print-toolbar label-side" aria-label="Print">
                <section
                    class="side-card ready-card bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    aria-labelledby="label-ready-title"
                    data-testid="label-ready"
                >
                    <h2 id="label-ready-title">
                        {{
                            !canPrint
                                ? 'Labels'
                                : labels.blocked.length
                                  ? 'Cannot print yet'
                                  : 'Ready to print'
                        }}
                    </h2>
                    <p v-if="!canPrint" data-testid="label-view-only">
                        View only. Printing is done by the CA.
                    </p>
                    <p v-if="canPrint">
                        Label size {{ labels.pageSize.width }} ×
                        {{ labels.pageSize.height }} mm. Print at 100%, browser
                        headers/footers off.
                    </p>
                    <p
                        v-if="canPrint && !changed && !retired && reprintCount"
                        aria-live="polite"
                        data-testid="label-reprint-note"
                    >
                        {{
                            labels.items.length === 1
                                ? 'This label was printed before. It will print marked REPRINT.'
                                : reprintCount === 1
                                  ? '1 of these labels was printed before. It will print marked REPRINT.'
                                  : `${reprintCount} of these labels were printed before. They will print marked REPRINT.`
                        }}
                    </p>
                    <Button
                        v-if="canPrint"
                        :disabled="
                            busy ||
                            changed ||
                            retired ||
                            labels.blocked.length > 0 ||
                            !labels.items.length
                        "
                        class="w-full"
                        @click="printLabels"
                        >{{
                            busy
                                ? 'Checking saved record…'
                                : 'Print current labels'
                        }}</Button
                    >
                </section>
                <template v-if="!changed && !retired">
                    <!-- CL3 (demo DrugLabel): the print log and label limits, on screen only (print-toolbar hides in print). -->
                    <section
                        v-if="canPrint"
                        class="side-card info-card"
                        aria-labelledby="label-log-title"
                        data-testid="label-print-log"
                    >
                        <h2 id="label-log-title">Print log</h2>
                        <ul v-if="labelPrintLog?.length">
                            <li v-for="(row, n) in shownPrintLog" :key="n">
                                <span class="font-medium">{{ row.name }}</span>
                                <span
                                    v-if="row.printNumber > 1"
                                    class="reprint-chip"
                                    >REPRINT {{ row.printNumber - 1 }}</span
                                >
                                <span class="muted block"
                                    >{{ row.by ?? 'Someone' }} ·
                                    {{ row.at }}</span
                                >
                            </li>
                        </ul>
                        <button
                            v-if="
                                (labelPrintLog?.length ?? 0) > PRINT_LOG_SHOWN
                            "
                            type="button"
                            class="show-all"
                            :aria-expanded="allPrints"
                            data-testid="label-print-log-toggle"
                            @click="allPrints = !allPrints"
                        >
                            {{
                                allPrints
                                    ? 'Show fewer'
                                    : `Show all (${labelPrintLog?.length})`
                            }}
                        </button>
                        <p v-if="!labelPrintLog?.length" class="muted">
                            Not printed yet.
                        </p>
                    </section>
                    <section
                        v-if="labelLimitsSummary?.length"
                        class="side-card info-card"
                        aria-labelledby="label-limits-title"
                        data-testid="label-limits"
                    >
                        <h2 id="label-limits-title">Label limits</h2>
                        <dl>
                            <div
                                v-for="limit in labelLimitsSummary"
                                :key="limit.label"
                            >
                                <dt>{{ limit.label }}</dt>
                                <dd>{{ limit.value }}</dd>
                            </div>
                        </dl>
                        <p class="muted">
                            A label over a limit is blocked, never cut or
                            shrunk.
                        </p>
                    </section>
                </template>
                <HelpfulInfo :about="helpAbout" :tips="helpTips" />
            </aside>
        </div>
    </main>
</template>

<style scoped>
/* CL3: the screen-only info cards beside the labels. */
.info-card h2,
.ready-card h2 {
    margin: 0 0 6px;
    font-size: 15px;
    font-weight: 600;
}
.info-card dl {
    display: grid;
    gap: 2px;
    margin: 0 0 6px;
}
.info-card dl div {
    display: flex;
    justify-content: space-between;
    gap: 12px;
}
.info-card ul {
    display: grid;
    gap: 8px;
    margin: 8px 0 0;
    padding: 0;
    list-style: none;
}
.info-card .muted {
    color: var(--muted-foreground);
    font-size: 12.5px;
}
.info-card .show-all {
    margin-top: 8px;
    min-height: 32px;
    padding: 0;
    border: 0;
    background: none;
    color: var(--primary);
    font: inherit;
    font-size: 13px;
    font-weight: 500;
    cursor: pointer;
}
.info-card .show-all:focus-visible {
    outline: 2px solid var(--ring);
    outline-offset: 2px;
}
@media screen and (max-width: 1023.98px) {
    .info-card .show-all {
        min-height: 44px;
    }
}
.info-card .reprint-chip {
    margin-left: 6px;
    padding: 1px 6px;
    border-radius: 999px;
    background: var(--muted);
    font-size: 11px;
    font-weight: 600;
}
.label-preview {
    min-height: 100vh;
    padding: 16px;
}
.print-toolbar {
    font-size: 14px;
}
/* DSP-8, DD-24: phone and tablet tap target of at least 44 px (design guide, section 12); screen only. */
@media screen and (max-width: 1023.98px) {
    .print-toolbar :deep(button),
    .print-toolbar :deep(a) {
        display: inline-flex;
        align-items: center;
        min-height: 44px;
    }
}
.print-toolbar h1,
.print-toolbar h2 {
    font-weight: 600;
    margin-bottom: 8px;
}
.print-toolbar p,
.print-toolbar article {
    margin: 8px 0;
}
/* DSP-10: the clinic's landscape label (owner decisions 2026-11-06). Monospace 9 pt rows of 48 cells, at most 13 rows
   inside a rounded border; a strip below the border is always kept for the controlled-medicine line. */
.medicine-label {
    box-sizing: border-box;
    width: var(--label-width);
    height: var(--label-height);
    padding: 1.5mm 1.5mm 0;
    margin: 0 auto 16px;
    color: #171717;
    background: #fff;
    outline: 1px dashed #bbb;
}
.label-box {
    position: relative;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    height: 55mm;
    padding: 1.5mm 2mm;
    border: 0.4mm solid #000;
    border-radius: 3mm;
}
.label-line {
    font:
        9pt/3.8mm 'Courier New',
        Courier,
        'Liberation Mono',
        monospace;
    white-space: pre;
    margin: 0;
}
.label-rule {
    padding-bottom: 0.4mm;
    border-bottom: 0.6mm solid #000;
    margin-bottom: 0.4mm;
}
.label-bottom {
    margin-top: auto;
}
.safety-emphasis {
    font-weight: 700;
}
/* DSP-6, DSP-10: reserved cells at the top right of the first row (the clinic name stays clear of them). */
.reprint-mark {
    position: absolute;
    top: 1.7mm;
    right: 2.5mm;
    box-sizing: border-box;
    height: 3.4mm;
    padding: 0 1mm;
    font:
        700 7pt/3mm 'Courier New',
        Courier,
        'Liberation Mono',
        monospace;
    border: 0.25mm solid #000;
    color: #000;
    background: #fff;
    print-color-adjust: exact;
    white-space: nowrap;
}
.controlled-line {
    height: 4.5mm;
    margin: 0;
    font:
        700 9pt/4.5mm 'Courier New',
        Courier,
        'Liberation Mono',
        monospace;
    text-align: center;
    white-space: nowrap;
}
/* Layout B (owner, 9 Dec 2026): on screen only, a soft card holds the labels and the Print card, print log, limits and
   helpful info sit beside it from 1024 px. Print hides everything but the labels, and the label itself is unchanged. */
@media screen {
    .label-preview {
        background: var(--background);
    }
    .label-layout {
        display: grid;
        gap: 16px;
        max-width: 1240px;
        margin: 0 auto;
    }
    .label-pane,
    .side-card {
        box-sizing: border-box;
        padding: 16px 20px;
        border-radius: 16px;
        box-shadow: var(--shadow-card);
    }
    .label-pane {
        display: grid;
        align-content: start;
        gap: 16px;
        background: var(--card);
    }
    .info-card {
        background-color: var(--card);
    }
    :global(.dark) .label-pane,
    :global(.dark) .side-card {
        box-shadow:
            var(--shadow-card),
            0 0 0 1px rgb(255 255 255 / 0.05);
    }
    .label-side {
        display: grid;
        align-content: start;
        gap: 16px;
    }
    .pane-head h1 {
        margin: 0;
        font-size: 20px;
        letter-spacing: -0.01em;
    }
    .pane-head .meta {
        color: var(--muted-foreground);
        font-size: 14px;
        font-weight: 400;
        letter-spacing: 0;
    }
    .pane-head p {
        margin: 4px 0 0;
    }
    .ready-card p {
        margin: 0 0 10px;
    }
}
@media screen and (min-width: 1024px) {
    .label-layout {
        grid-template-columns: minmax(0, 1fr) 22rem;
        align-items: start;
    }
    .back-link {
        grid-column: 1 / -1;
        justify-self: start;
    }
}
/* The screen preview scales the true-size label to fit a phone inside its card; printing is always 100%. */
@media screen and (max-width: 420px) {
    .label-preview {
        padding: 8px;
    }
    .label-pane {
        padding: 12px;
    }
    .medicine-label {
        zoom: 0.85;
    }
}
/* On a wide screen the preview shows the label at 150% so staff can read it; printing is always 100%. */
@media screen and (min-width: 1280px) {
    .medicine-label {
        zoom: 1.5;
    }
}
@media print {
    .print-toolbar {
        display: none;
    }
    .label-layout,
    .label-pane {
        display: block;
    }
    .label-preview {
        min-height: 0;
        padding: 0;
        background: #fff !important;
        color: #171717 !important;
    }
    .medicine-label {
        outline: 0;
        margin: 0;
        break-inside: avoid;
        break-after: page;
        print-color-adjust: exact;
    }
    .medicine-label:last-child {
        break-after: auto;
    }
}
</style>

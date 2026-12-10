<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import PackIssuedLabel from '@/components/panel/PackIssuedLabel.vue';
import type { PackIssued } from '@/components/panel/PackIssuedLabel.vue';
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { myr } from '@/types/billing';
import type { PrintLetterhead } from '@/types/letterhead';

// PNL-8 (owner decisions 2026-11-05): a printable pack of one claim or up to 50 claims of one Panel. Saved claim
// evidence only, with the branch letterhead and the IC or passport number; photos are listed, never printed.
type PackClaim = {
    publicId: string;
    claimNo: string;
    status: string;
    patientName: string;
    identifierType: string | null;
    identifier: string | null;
    identityHidden: boolean;
    memberReference: string | null;
    visitNumber: string;
    visitDate: string;
    invoiceNumber: string;
    submittedOn: string | null;
    remarks: string | null;
    lines: {
        number: number;
        name: string;
        code: string | null;
        quantity: string;
        unitPriceSen: number;
        totalSen: number;
    }[];
    invoiceSubtotalSen: number;
    invoiceAdjustmentSen: number;
    invoiceTotalSen: number;
    claimOnlyAdjustmentSen: number;
    claimAmountSen: number;
    /** PCA-2: confirmed Panel claim adjustments in the version shown, and that version. */
    panelAdjustmentSen?: number;
    version?: null | {
        number: number;
        count: number;
        earlier: boolean;
        panelShareSen: number;
        recordedAt: string;
    };
    supplementary?: null | {
        parentNumber: string;
        parentAmountSen: number;
        parentAcceptedSen: number | null;
        parentStatus: string;
        reason: string | null;
        confirmedOn: string | null;
    };
    photos: string[];
};

const props = defineProps<{
    letterhead: PrintLetterhead;
    pack: {
        panelName: string;
        branchName: string;
        /** Absent on a frozen copy: the print time is not part of what is frozen (see `issued.printedAt`). */
        printedAt?: string;
        claimCount: number;
        totalClaimSen: number;
        claims: PackClaim[];
    };
    backUrl: string;
    backLabel: string;
    /** PNL-25: present on a frozen copy (label, version, notes); absent on the live preview. */
    issued?: PackIssued;
}>();

const addressLines = computed(() =>
    [
        props.letterhead.details.address_line_1,
        props.letterhead.details.address_line_2,
        [props.letterhead.details.postcode, props.letterhead.details.city]
            .filter(Boolean)
            .join(' '),
        [props.letterhead.details.state, props.letterhead.details.country]
            .filter(Boolean)
            .join(', '),
    ].filter((line): line is string => !!line),
);
// PNL-19: the branch's optional second phone (CAT-9) prints on the same line as "Tel: A / B", as on referral and
// attendance letters; each number stays whole when the line wraps, and a lone second phone never leaves "Tel:  / B".
const phones = computed(() =>
    [
        props.letterhead.details.phone,
        props.letterhead.details.phone_secondary,
    ].filter((number): number is string => !!number),
);
const letterheadIncomplete = computed(
    () =>
        !props.letterhead.details.clinic_name ||
        !props.letterhead.details.address_line_1 ||
        (!props.letterhead.details.phone && !props.letterhead.details.email),
);
const single = computed(() => props.pack.claims.length === 1);
const signed = (sen: number) => (sen < 0 ? '−' : '+') + myr(Math.abs(sen));
// PNL-16: never negative; a claim above the invoice total (claim-only adjustment) shows no balance row.
const unclaimedSen = (claim: {
    invoiceTotalSen: number;
    claimAmountSen: number;
}) => Math.max(0, claim.invoiceTotalSen - claim.claimAmountSen);
const quantity = (value: string) => value.replace(/\.?0+$/, '') || '0';
const print = () => window.print();
// Page review 110: the page list names each sheet in print order and highlights the one being read.
const sheets = computed(() => [
    ...(single.value
        ? []
        : [{ id: 'pack-cover', title: 'Cover', note: 'always printed' }]),
    ...props.pack.claims.map((claim) => ({
        id: `pack-claim-${claim.publicId}`,
        title: `Claim ${claim.claimNo}`,
        note: claim.patientName,
    })),
]);
// shortcut: one sheet per claim; a claim with many items can run onto a second sheet, which this count does not see.
const sheetCount = computed(() => sheets.value.length);
const activeSheet = ref(sheets.value[0]?.id ?? '');
let observer: IntersectionObserver | null = null;
onMounted(() => {
    observer = new IntersectionObserver(
        (entries) => {
            const seen = entries.find((entry) => entry.isIntersecting);

            if (seen) {
                activeSheet.value = seen.target.id;
            }
        },
        { rootMargin: '-30% 0px -60% 0px' },
    );
    sheets.value.forEach((sheet) => {
        const element = document.getElementById(sheet.id);

        if (element) {
            observer?.observe(element);
        }
    });
});
onBeforeUnmount(() => observer?.disconnect());
</script>

<template>
    <Head title="Panel claim pack" />
    <div
        class="mx-auto flex w-full max-w-6xl min-w-0 flex-col gap-4 px-4 py-6 lg:grid lg:grid-cols-[14rem_minmax(0,1fr)] lg:items-start print:block print:max-w-none print:p-0"
    >
        <header class="flex items-start gap-3 lg:col-span-2 print:hidden">
            <BackLink :href="backUrl" :label="backLabel" />
            <div class="min-w-0">
                <h1
                    id="pack-toolbar-heading"
                    class="text-[19px] font-semibold tracking-[-0.01em]"
                >
                    Claim pack
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    {{ pack.branchName }}
                </p>
            </div>
        </header>

        <!-- Page review 110, layout C (owner, 8 Dec 2026): a blue top card with the Panel, the pack's figures and Print;
             the numbered page list follows the sheet being read. Only the screen changes; the A4 sheets are untouched. -->
        <section
            class="grid items-center gap-4 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 lg:col-span-2 lg:grid-cols-[minmax(0,1fr)_auto_auto] dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.24),rgba(0,98,204,0.08))] print:hidden"
            aria-labelledby="pack-toolbar-heading"
            data-testid="pack-toolbar"
        >
            <div class="min-w-0 space-y-1">
                <h2
                    class="text-lg font-semibold tracking-[-0.01em] wrap-anywhere"
                >
                    {{ pack.panelName }}
                </h2>
                <p
                    v-if="issued"
                    class="text-sm text-muted-foreground"
                    data-testid="pack-issued-line"
                >
                    Frozen copy:
                    {{ issued.recordedLabel.toUpperCase() }} (version
                    {{ issued.version }}){{
                        issued.printedByYou ? ' by you' : ''
                    }}
                    at {{ issued.printedAt }} (branch time). Photos are not
                    printed. Use A4 paper.
                </p>
                <p v-else class="text-sm text-muted-foreground">
                    Photos are not printed. Use A4 paper. Opening this pack is
                    recorded. This page is a preview, not an issued copy.
                </p>
                <p
                    v-if="letterheadIncomplete"
                    role="alert"
                    class="rounded-xl bg-destructive/10 px-3 py-2 text-sm text-destructive"
                    data-testid="pack-letterhead-incomplete"
                >
                    Clinic letterhead is incomplete. Set it in Business details.
                </p>
            </div>
            <dl
                aria-label="Pack figures"
                class="grid grid-cols-3 gap-2"
                data-testid="pack-figures"
            >
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">Claims</dt>
                    <dd class="text-base font-semibold tabular-nums">
                        {{ pack.claimCount }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">Sheets</dt>
                    <dd class="text-base font-semibold tabular-nums">
                        {{ sheetCount }}
                    </dd>
                </div>
                <div
                    class="flex min-w-0 flex-col-reverse justify-end rounded-xl bg-card/70 px-3 py-2"
                >
                    <dt class="text-xs text-muted-foreground">Total claimed</dt>
                    <dd
                        class="text-base font-semibold whitespace-nowrap tabular-nums"
                    >
                        {{ myr(pack.totalClaimSen) }}
                    </dd>
                </div>
            </dl>
            <Button
                type="button"
                class="min-h-11 w-full rounded-full lg:w-auto"
                data-testid="pack-print"
                @click="print"
            >
                Print or save as PDF
            </Button>
        </section>

        <nav
            aria-labelledby="pack-pages-heading"
            class="hidden flex-col gap-1 rounded-2xl bg-card p-3 shadow-card lg:sticky lg:top-4 lg:flex dark:ring-1 dark:ring-white/5 print:hidden"
            data-testid="pack-pages"
        >
            <h2
                id="pack-pages-heading"
                class="px-2 pb-1 text-[15px] font-semibold"
            >
                Pages
            </h2>
            <div class="flex flex-col gap-0.5">
                <SlidingPill pill-class="bg-accent" />
                <a
                    v-for="(sheet, index) in sheets"
                    :key="sheet.id"
                    :href="`#${sheet.id}`"
                    :aria-current="
                        activeSheet === sheet.id ? 'true' : undefined
                    "
                    class="flex min-h-11 items-center gap-2.5 rounded-xl px-2 text-sm"
                    @click="activeSheet = sheet.id"
                    ><span
                        class="rounded-full bg-primary px-1.5 py-px text-[11px] font-semibold text-primary-foreground tabular-nums"
                        >{{ index + 1 }}</span
                    ><span class="flex min-w-0 flex-col"
                        ><span class="font-semibold">{{ sheet.title }}</span
                        ><span class="truncate text-xs text-muted-foreground">{{
                            sheet.note
                        }}</span></span
                    ></a
                >
            </div>
        </nav>
        <main
            class="flex min-w-0 flex-col gap-4 rounded-2xl bg-muted/60 p-3 sm:p-5 print:bg-transparent print:p-0"
        >
            <article
                v-if="!single"
                id="pack-cover"
                class="pack-sheet document-print"
                aria-label="Cover page"
                data-testid="pack-cover"
            >
                <header class="pack-letterhead" aria-label="Clinic letterhead">
                    <img
                        v-if="letterhead.logo"
                        :src="letterhead.logo.url"
                        alt="Clinic logo"
                        class="max-h-20 w-24 shrink-0 object-contain"
                    />
                    <div class="min-w-0 break-words">
                        <h1 class="text-lg font-bold">
                            {{ letterhead.details.clinic_name }}
                        </h1>
                        <p v-for="line in addressLines" :key="line">
                            {{ line }}
                        </p>
                        <p v-if="letterhead.details.email">
                            {{ letterhead.details.email }}
                        </p>
                        <p
                            v-if="phones.length > 0"
                            data-testid="pack-letterhead-phones"
                        >
                            Tel:
                            <template
                                v-for="(number, index) in phones"
                                :key="index"
                                ><template v-if="index > 0">&nbsp;/ </template
                                ><span class="whitespace-nowrap">{{
                                    number
                                }}</span></template
                            >
                        </p>
                    </div>
                </header>
                <h2 class="my-5 text-center text-lg font-bold underline">
                    PANEL CLAIM PACK
                </h2>
                <PackIssuedLabel :issued="issued ?? null" />
                <dl class="pack-facts">
                    <div>
                        <dt>Panel</dt>
                        <dd>{{ pack.panelName }}</dd>
                    </div>
                    <div>
                        <dt>Branch</dt>
                        <dd>{{ pack.branchName }}</dd>
                    </div>
                    <div>
                        <dt>Printed</dt>
                        <dd>{{ pack.printedAt ?? issued?.printedAt }}</dd>
                    </div>
                    <div>
                        <dt>Claims</dt>
                        <dd class="tabular-nums">{{ pack.claimCount }}</dd>
                    </div>
                </dl>
                <div class="pack-table-frame">
                    <table class="pack-table" aria-label="Claims in this pack">
                        <thead>
                            <tr>
                                <th scope="col" class="pack-optional">#</th>
                                <th scope="col" class="sm:whitespace-nowrap">
                                    Claim no
                                </th>
                                <th scope="col">Patient</th>
                                <th scope="col" class="pack-optional">
                                    Visit date
                                </th>
                                <th scope="col">Invoice</th>
                                <th scope="col" class="pack-optional">
                                    Status
                                </th>
                                <th
                                    scope="col"
                                    class="text-right whitespace-nowrap"
                                >
                                    Claim (RM)
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="(claim, index) in pack.claims"
                                :key="claim.publicId"
                            >
                                <td class="pack-optional tabular-nums">
                                    {{ index + 1 }}
                                </td>
                                <td class="tabular-nums sm:whitespace-nowrap">
                                    {{ claim.claimNo }}
                                </td>
                                <td>{{ claim.patientName }}</td>
                                <td class="pack-optional whitespace-nowrap">
                                    {{ claim.visitDate }}
                                </td>
                                <td class="sm:whitespace-nowrap">
                                    {{ claim.invoiceNumber }}
                                </td>
                                <td class="pack-optional">
                                    {{ claim.status }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{
                                        myr(claim.claimAmountSen).replace(
                                            'RM ',
                                            '',
                                        )
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p
                    class="pack-avoid mt-3 text-right font-bold tabular-nums"
                    data-testid="pack-total"
                >
                    Total claimed: {{ myr(pack.totalClaimSen) }}
                </p>
                <p v-if="letterhead.footerText" class="pack-footer">
                    {{ letterhead.footerText }}
                </p>
            </article>

            <article
                v-for="claim in pack.claims"
                :key="claim.publicId"
                :id="`pack-claim-${claim.publicId}`"
                class="pack-sheet pack-claim document-print"
                :aria-label="`Panel claim ${claim.claimNo}`"
                data-testid="pack-claim"
            >
                <header class="pack-letterhead" aria-label="Clinic letterhead">
                    <img
                        v-if="letterhead.logo"
                        :src="letterhead.logo.url"
                        alt="Clinic logo"
                        class="max-h-20 w-24 shrink-0 object-contain"
                    />
                    <div class="min-w-0 break-words">
                        <component
                            :is="single ? 'h1' : 'p'"
                            class="text-lg font-bold"
                        >
                            {{ letterhead.details.clinic_name }}
                        </component>
                        <p v-for="line in addressLines" :key="line">
                            {{ line }}
                        </p>
                        <p v-if="letterhead.details.email">
                            {{ letterhead.details.email }}
                        </p>
                        <p
                            v-if="phones.length > 0"
                            data-testid="pack-letterhead-phones"
                        >
                            Tel:
                            <template
                                v-for="(number, index) in phones"
                                :key="index"
                                ><template v-if="index > 0">&nbsp;/ </template
                                ><span class="whitespace-nowrap">{{
                                    number
                                }}</span></template
                            >
                        </p>
                    </div>
                </header>
                <PackIssuedLabel :issued="issued ?? null" class="mt-4" />
                <div
                    class="my-5 flex flex-wrap items-start justify-between gap-3"
                >
                    <div>
                        <h2 class="text-lg font-bold">
                            PANEL CLAIM {{ claim.claimNo }}
                        </h2>
                        <p
                            v-if="claim.supplementary"
                            class="font-semibold"
                            data-testid="pack-supplementary-heading"
                        >
                            Supplementary claim to
                            {{ claim.supplementary.parentNumber }}
                        </p>
                        <p
                            v-if="claim.version && claim.version.count > 1"
                            data-testid="pack-version"
                        >
                            Claim pack Version {{ claim.version.number }} of
                            {{ claim.version.count
                            }}<template v-if="claim.version.earlier"
                                >, an earlier version recorded
                                {{ claim.version.recordedAt }}. It is never
                                rewritten.</template
                            >
                        </p>
                    </div>
                    <div class="sm:text-right">
                        <p>Status: {{ claim.status }}</p>
                        <p v-if="claim.submittedOn">
                            Submitted: {{ claim.submittedOn }}
                        </p>
                        <p>Panel: {{ pack.panelName }}</p>
                    </div>
                </div>
                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                    <section class="min-w-0 break-words">
                        <h3 class="mb-1 font-semibold">Patient</h3>
                        <p>Name: {{ claim.patientName }}</p>
                        <p data-testid="pack-identity">
                            IC / Passport:
                            <template v-if="claim.identifier">
                                {{ claim.identifierType }}
                                {{ claim.identifier }}
                            </template>
                            <template v-else-if="claim.identityHidden">
                                Not shown for your role
                            </template>
                            <template v-else>Not recorded</template>
                        </p>
                        <p>
                            Member reference:
                            {{ claim.memberReference || 'Not recorded' }}
                        </p>
                    </section>
                    <section class="min-w-0 break-words">
                        <h3 class="mb-1 font-semibold">Visit</h3>
                        <p>Branch: {{ pack.branchName }}</p>
                        <p>
                            Visit: {{ claim.visitNumber }} ·
                            {{ claim.visitDate }}
                        </p>
                        <p>Invoice: {{ claim.invoiceNumber }}</p>
                    </section>
                </div>
                <dl
                    v-if="claim.supplementary"
                    class="pack-totals mt-5"
                    data-testid="pack-supplementary"
                >
                    <div>
                        <dt>
                            Original claim
                            {{ claim.supplementary.parentNumber }} ({{
                                claim.supplementary.parentStatus
                            }})
                        </dt>
                        <dd>
                            {{ myr(claim.supplementary.parentAmountSen) }}
                        </dd>
                    </div>
                    <div v-if="claim.supplementary.parentAcceptedSen !== null">
                        <dt>Accepted by the Panel</dt>
                        <dd>
                            {{ myr(claim.supplementary.parentAcceptedSen) }}
                        </dd>
                    </div>
                    <div>
                        <dt>
                            Panel claim adjustment<template
                                v-if="claim.supplementary.reason"
                            >
                                · {{ claim.supplementary.reason }}</template
                            ><template v-if="claim.supplementary.confirmedOn">
                                ·
                                {{ claim.supplementary.confirmedOn }}</template
                            >
                        </dt>
                        <dd>{{ signed(claim.claimAmountSen) }}</dd>
                    </div>
                </dl>
                <h3 v-if="claim.lines.length" class="mt-5 mb-2 font-semibold">
                    Invoice items
                </h3>
                <div v-if="claim.lines.length" class="pack-table-frame">
                    <table class="pack-table" aria-label="Invoice items">
                        <thead>
                            <!-- PNL-12: printed only; repeats on every page of a long claim so a loose page can be matched. -->
                            <tr class="pack-ref" data-testid="pack-ref">
                                <th colspan="5" scope="colgroup">
                                    Panel claim {{ claim.claimNo }} ·
                                    {{ claim.invoiceNumber }}
                                </th>
                            </tr>
                            <tr>
                                <th scope="col">Item</th>
                                <th scope="col" class="pack-optional">Code</th>
                                <th scope="col" class="text-right">Qty</th>
                                <th scope="col" class="text-right">
                                    Unit (RM)
                                </th>
                                <th scope="col" class="text-right">
                                    Total (RM)
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="line in claim.lines" :key="line.number">
                                <td>{{ line.name }}</td>
                                <td class="pack-optional">
                                    {{ line.code ?? '' }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ quantity(line.quantity) }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{
                                        myr(line.unitPriceSen).replace(
                                            'RM ',
                                            '',
                                        )
                                    }}
                                </td>
                                <td class="text-right tabular-nums">
                                    {{ myr(line.totalSen).replace('RM ', '') }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <!-- PNL-12: the totals, remarks and photos stay together; if they move to a new page the reference line goes with them. -->
                <div class="pack-avoid" data-testid="pack-closing">
                    <p class="pack-ref-line" data-testid="pack-ref-totals">
                        Panel claim {{ claim.claimNo }} ·
                        {{ claim.invoiceNumber }}
                    </p>
                    <dl class="pack-totals">
                        <div v-if="!claim.supplementary">
                            <dt>Invoice subtotal</dt>
                            <dd>{{ myr(claim.invoiceSubtotalSen) }}</dd>
                        </div>
                        <div
                            v-if="
                                claim.invoiceAdjustmentSen !== 0 &&
                                !claim.supplementary
                            "
                        >
                            <dt>Invoice adjustment</dt>
                            <dd>
                                {{ signed(claim.invoiceAdjustmentSen) }}
                            </dd>
                        </div>
                        <div
                            v-if="
                                (claim.panelAdjustmentSen ?? 0) !== 0 &&
                                !claim.supplementary
                            "
                            data-testid="pack-panel-adjustment"
                        >
                            <dt>Panel claim adjustment (confirmed)</dt>
                            <dd>
                                {{ signed(claim.panelAdjustmentSen ?? 0) }}
                            </dd>
                        </div>
                        <div v-if="!claim.supplementary">
                            <dt>Invoice total</dt>
                            <dd>{{ myr(claim.invoiceTotalSen) }}</dd>
                        </div>
                        <div v-if="claim.claimOnlyAdjustmentSen !== 0">
                            <dt>Claim adjustment</dt>
                            <dd>
                                {{ signed(claim.claimOnlyAdjustmentSen) }}
                            </dd>
                        </div>
                        <div class="pack-totals-final">
                            <dt>Amount claimed (Panel share)</dt>
                            <dd>{{ myr(claim.claimAmountSen) }}</dd>
                        </div>
                        <!-- PNL-16: what the Panel is not asked for; who pays it is not stated (patient, pay later or already paid). -->
                        <div
                            v-if="unclaimedSen(claim) > 0"
                            data-testid="pack-unclaimed-balance"
                        >
                            <dt>Balance not claimed from the Panel</dt>
                            <dd>{{ myr(unclaimedSen(claim)) }}</dd>
                        </div>
                    </dl>
                    <p
                        v-if="claim.remarks"
                        class="pack-avoid mt-4 break-words whitespace-pre-wrap"
                    >
                        <span class="font-semibold">Remarks: </span>
                        {{ claim.remarks }}
                    </p>
                    <p
                        class="pack-avoid mt-2 [overflow-wrap:anywhere]"
                        data-testid="pack-photos"
                    >
                        <span class="font-semibold">Photos attached: </span>
                        <template v-if="claim.photos.length">
                            {{ claim.photos.length }} ({{
                                claim.photos.join(', ')
                            }})
                        </template>
                        <template v-else>none</template>
                    </p>
                </div>
                <p v-if="letterhead.footerText" class="pack-footer">
                    {{ letterhead.footerText }}
                </p>
            </article>
        </main>
    </div>
</template>

<style>
@page {
    size: A4;
    margin: 15mm;
}
/* The sheets stay white with black text on screen and on paper, in every theme (PRINT-1). */
.pack-sheet {
    width: 100%;
    max-width: 794px;
    margin-inline: auto;
    min-width: 0;
    border-radius: 0.5rem;
    background: #fff;
    color: #000;
    padding: 2rem;
    font-size: 0.875rem;
    line-height: 1.45;
    overflow-wrap: anywhere;
    box-shadow: 0 1px 3px rgb(0 0 0 / 0.25);
}
/* On a phone screen the row number and item code give way so the money columns stay in view. */
@media screen and (max-width: 640px) {
    .pack-sheet {
        padding: 1rem;
    }
    .pack-optional {
        display: none;
    }
    .pack-table th,
    .pack-table td {
        padding: 0.35rem 0.25rem;
    }
}
.pack-letterhead {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
    border-bottom: 1px solid #555;
    padding-bottom: 1rem;
}
.pack-facts {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(12rem, 1fr));
    gap: 0.25rem 1.5rem;
    margin-bottom: 1rem;
}
.pack-facts div {
    display: flex;
    gap: 0.5rem;
}
/* Owner, 9 Dec 2026: the label ("Panel:") stays on one line; only a long value wraps. */
.pack-facts dt {
    flex-shrink: 0;
    font-weight: 600;
    white-space: nowrap;
}
.pack-facts dd {
    min-width: 0;
    overflow-wrap: anywhere;
}
.pack-facts dt::after {
    content: ':';
}
.pack-table-frame {
    overflow-x: auto;
}
.pack-table {
    width: 100%;
    border-collapse: collapse;
}
.pack-table th,
.pack-table td {
    overflow-wrap: normal;
    word-break: normal;
    border-bottom: 1px solid #555;
    padding: 0.35rem 0.5rem;
    text-align: left;
    vertical-align: top;
}
.pack-table th.text-right,
.pack-table td.text-right {
    text-align: right;
}
.pack-table thead {
    display: table-header-group;
}
.pack-table .pack-ref {
    display: none;
}
.pack-table .pack-ref th {
    border: 0;
    padding: 0 0 0.25rem;
    font-size: 0.75rem;
    font-weight: 400;
    text-align: left;
}
.pack-ref-line {
    display: none;
    margin: 0.75rem 0 0;
    font-size: 0.75rem;
    font-weight: 400;
}
@media print {
    .pack-table .pack-ref {
        display: table-row;
    }
    .pack-ref-line {
        display: block;
    }
}
.pack-table tr {
    break-inside: avoid;
}
.pack-totals {
    margin: 0.75rem 0 0 auto;
    display: grid;
    max-width: 20rem;
    gap: 0.25rem;
}
.pack-totals div {
    display: flex;
    justify-content: space-between;
    gap: 1rem;
}
.pack-totals dd {
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.pack-totals-final {
    border-top: 1px solid #000;
    padding-top: 0.35rem;
    font-weight: 700;
}
.pack-avoid {
    break-inside: avoid;
}
.pack-footer {
    margin-top: 2rem;
    border-top: 1px solid #555;
    padding-top: 0.75rem;
    text-align: center;
    font-size: 0.75rem;
    font-style: italic;
    white-space: pre-wrap;
    break-inside: avoid;
}
@media print {
    .pack-table-frame {
        overflow: visible;
    }
    .pack-sheet {
        border-radius: 0;
        box-shadow: none;
        padding: 0;
    }
    .pack-sheet + .pack-sheet {
        break-before: page;
    }
}
</style>

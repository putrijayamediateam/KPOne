<script setup lang="ts">
// One issued EA form to read or print, in the order of LHDN's Form EA (C.P.8A, Pin. 2023): a frozen snapshot, A4, white in
// every theme. What KPJaya does not keep (the employer's numbers, or a number missing from the staff file) prints as a line to fill in by hand.
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';
import type { EaFigures } from '@/lib/ea-form';
import { dots } from '@/lib/hr-ui';
import { myr } from '@/types/billing';

const props = defineProps<{
    form: {
        id: string;
        own: boolean;
        year: number;
        version: number;
        name: string;
        job: string;
        ic: string | null;
        passport: string | null;
        // From the staff file and the pay profile; missing on forms issued before 29 Dec 2026.
        tax?: string | null;
        epf?: string | null;
        socso?: string | null;
        children?: number | null;
        from: string | null;
        to: string | null;
        figures: EaFigures;
        income: number;
        letterhead: {
            clinicName: string;
            legalName: string;
            registration: string | null;
            address: string[];
            contact: string[];
        };
        officer: { name: string; designation: string };
        issuedOn: string;
    };
}>();

type Line = { no: string; text: string; sen?: number; value?: string | null };
const f = computed(() => props.form.figures);
const person = computed<Line[]>(() => [
    { no: '1', text: 'Full name of employee', value: props.form.name },
    { no: '2', text: 'Job designation', value: props.form.job },
    { no: '3', text: 'Staff or payroll no.' },
    { no: '4', text: 'New I.C. no.', value: props.form.ic },
    { no: '5', text: 'Passport no.', value: props.form.passport },
    { no: '6', text: 'EPF no.', value: props.form.epf },
    { no: '7', text: 'SOCSO no.', value: props.form.socso },
    {
        no: '8',
        text: 'Number of children qualified for tax relief',
        value: props.form.children?.toString(),
    },
    {
        no: '9',
        text: 'If the working period is less than a year',
        value:
            dots(
                props.form.from && `started ${props.form.from}`,
                props.form.to && `ended ${props.form.to}`,
            ) || 'Full year',
    },
]);
const sections = computed<
    { letter: string; title: string; lines: Line[]; total?: Line }[]
>(() => [
    {
        letter: 'B',
        title: 'Employment income, benefits and living accommodation',
        lines: [
            {
                no: '1(a)',
                text: 'Gross salary, wages or leave pay (including overtime)',
                sen: f.value.salary,
            },
            {
                no: '1(b)',
                text: 'Fees (including director fees), commission or bonus',
                sen: f.value.bonus,
            },
            {
                no: '1(c)',
                text: 'Gross tips, perquisites, awards or other allowances',
                sen: f.value.allowance,
            },
            {
                no: '1(d)',
                text: 'Income tax borne by the employer for the employee',
                sen: 0,
            },
            {
                no: '1(e)',
                text: 'Employee Share Option Scheme (ESOS) benefit',
                sen: 0,
            },
            { no: '1(f)', text: 'Gratuity', sen: 0 },
            {
                no: '2',
                text: 'Arrears and others for earlier years paid this year',
                sen: 0,
            },
            { no: '3', text: 'Benefits in kind', sen: f.value.benefits },
            { no: '4', text: 'Value of living accommodation', sen: 0 },
            {
                no: '5',
                text: 'Refund from an unapproved provident or pension fund',
                sen: 0,
            },
            { no: '6', text: 'Compensation for loss of employment', sen: 0 },
        ],
    },
    {
        letter: 'C',
        title: 'Pension and others',
        lines: [
            { no: '1', text: 'Pension', sen: 0 },
            { no: '2', text: 'Annuities or other periodical payments', sen: 0 },
        ],
        total: { no: '', text: 'Total (B and C)', sen: props.form.income },
    },
    {
        letter: 'D',
        title: 'Total deduction',
        lines: [
            {
                no: '1',
                text: 'Monthly tax deductions (MTD) remitted to LHDNM',
                sen: f.value.mtd,
            },
            { no: '2', text: 'CP38 deductions', sen: f.value.cp38 },
            {
                no: '3',
                text: 'Zakat paid through salary deduction',
                sen: f.value.zakat,
            },
            {
                no: '4',
                text: 'Approved donations through salary deduction',
                sen: 0,
            },
            {
                no: '5',
                text: 'Claimed by the employee on Form TP1: (a) relief, (b) zakat not paid through salary',
            },
            { no: '6', text: 'Total qualifying child relief' },
        ],
    },
    {
        letter: 'E',
        title: "Employee's contribution to approved provident fund and SOCSO",
        lines: [
            {
                no: '1',
                text: "EPF (KWSP), employee's share only",
                sen: f.value.epf,
            },
            {
                no: '2',
                text: "SOCSO and EIS, employee's share only",
                sen: f.value.socso,
            },
        ],
    },
    {
        letter: 'F',
        title: 'Total tax-exempt allowances, perquisites, gifts and benefits',
        lines: [{ no: '', text: 'Total', sen: f.value.exempt }],
    },
]);
const title = computed(() => `EA form ${props.form.year}`);
const print = () => window.print();
const HERO =
    'relative flex flex-col gap-4 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:flex-row lg:items-center lg:gap-5 lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
</script>

<template>
    <Head :title="title" />
    <div
        class="ea-frame min-h-screen bg-background px-4 py-6 text-sm text-foreground sm:px-6 print:min-h-0 print:p-0"
    >
        <div
            class="mx-auto flex w-full max-w-[920px] min-w-0 flex-col gap-4 rounded-[20px] bg-card/95 p-4 shadow-card ring-1 ring-foreground/[0.06] sm:p-6 print:max-w-none print:rounded-none print:bg-transparent print:p-0 print:shadow-none print:ring-0"
        >
            <section
                class="print:hidden"
                :class="HERO"
                aria-label="EA form at a glance"
            >
                <div class="relative flex min-w-0 flex-1 items-start gap-3">
                    <BackLink
                        :href="
                            form.own
                                ? '/hr/records?tab=payslips'
                                : `/hr/ea-forms?year=${form.year}`
                        "
                        :label="form.own ? 'My payslips' : 'EA forms'"
                    />
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <p class="text-[13px] break-words text-white/85">
                            {{ title }} · {{ form.name }}
                        </p>
                        <p
                            class="text-[30px] leading-tight font-bold tracking-[-0.02em] whitespace-nowrap tabular-nums"
                        >
                            {{ myr(form.income) }}
                        </p>
                        <p class="text-[13px] text-white/85">
                            Income for {{ form.year }}, issued
                            {{ form.issuedOn }}
                        </p>
                    </div>
                </div>
                <button
                    type="button"
                    class="relative inline-flex min-h-11 items-center justify-center self-start rounded-full bg-white px-[22px] font-semibold whitespace-nowrap text-[#0062cc] hover:bg-white/90 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none lg:self-center"
                    data-testid="print-toolbar"
                    @click="print"
                >
                    Print EA form
                </button>
            </section>

            <main
                class="document-print ea-paper mx-auto flex w-full max-w-[760px] min-w-0 flex-col gap-2.5 rounded-[14px] bg-white p-5 text-[12px] leading-[1.35] text-black shadow-card ring-1 ring-foreground/[0.06] sm:px-9 sm:py-8"
                data-test="ea-form"
            >
                <header class="flex items-start justify-between gap-4">
                    <div class="min-w-0">
                        <p class="text-[14px] font-bold">
                            {{ form.letterhead.clinicName }}
                        </p>
                        <p v-for="l in form.letterhead.address" :key="l">
                            {{ l }}
                        </p>
                        <p v-if="form.letterhead.contact.length">
                            {{ form.letterhead.contact.join(' · ') }}
                        </p>
                    </div>
                    <div class="shrink-0 text-right">
                        <p class="text-[24px] leading-none font-bold">EA</p>
                        <p>C.P.8A - Pin. 2023</p>
                        <p v-if="form.version > 1">
                            Version {{ form.version }}
                        </p>
                    </div>
                </header>
                <div class="border-y border-black py-1.5 text-center">
                    <h1 class="text-[13.5px] font-bold">
                        STATEMENT OF REMUNERATION FROM EMPLOYMENT
                    </h1>
                    <p class="font-semibold">
                        FOR THE YEAR ENDED 31 DECEMBER {{ form.year }} · PRIVATE
                        SECTOR
                    </p>
                </div>
                <dl
                    class="grid gap-x-6 gap-y-1 sm:grid-cols-3 print:grid-cols-3"
                >
                    <div
                        v-for="[label, value] in [
                            [`Employer's no. E`],
                            [`Employee's TIN`, form.tax],
                            ['LHDNM branch'],
                        ]"
                        :key="label ?? ''"
                        class="flex items-end gap-1.5"
                    >
                        <dt class="shrink-0">{{ label }}</dt>
                        <dd v-if="value" class="font-semibold break-words">
                            {{ value }}
                        </dd>
                        <dd v-else class="ea-blank"></dd>
                    </div>
                </dl>

                <section>
                    <h2 class="ea-head">A · Particulars of employee</h2>
                    <dl>
                        <div
                            v-for="l in person"
                            :key="l.no"
                            class="flex items-end gap-2 py-[3px]"
                        >
                            <dt class="flex w-[46%] shrink-0 gap-2">
                                <span class="w-7 shrink-0">{{ l.no }}</span
                                ><span>{{ l.text }}</span>
                            </dt>
                            <dd
                                v-if="l.value"
                                class="min-w-0 font-semibold break-words"
                            >
                                {{ l.value }}
                            </dd>
                            <dd v-else class="ea-blank"></dd>
                        </div>
                    </dl>
                </section>

                <section v-for="s in sections" :key="s.letter">
                    <h2 class="ea-head">{{ s.letter }} · {{ s.title }}</h2>
                    <table class="w-full">
                        <thead class="sr-only">
                            <tr>
                                <th scope="col">No.</th>
                                <th scope="col">Item</th>
                                <th scope="col">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="l in [
                                    ...s.lines,
                                    ...(s.total ? [s.total] : []),
                                ]"
                                :key="l.no + l.text"
                                :class="
                                    l === s.total &&
                                    'border-t border-black font-bold'
                                "
                            >
                                <td class="w-9 py-[2.5px] align-top">
                                    {{ l.no }}
                                </td>
                                <td class="py-[2.5px] pr-3">{{ l.text }}</td>
                                <td
                                    class="w-32 py-[2.5px] text-right align-bottom whitespace-nowrap tabular-nums"
                                >
                                    <template v-if="l.sen !== undefined">{{
                                        myr(l.sen)
                                    }}</template>
                                    <span v-else class="ea-blank block"
                                        ><span class="sr-only"
                                            >To fill in</span
                                        ></span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </section>

                <footer
                    class="grid gap-x-8 gap-y-1 border-t border-black pt-2 sm:grid-cols-2 print:grid-cols-2"
                >
                    <p>
                        Name of officer: <b>{{ form.officer.name }}</b>
                    </p>
                    <p>
                        Designation: <b>{{ form.officer.designation }}</b>
                    </p>
                    <p>
                        Employer: <b>{{ form.letterhead.legalName }}</b>
                        <template v-if="form.letterhead.registration">
                            ({{ form.letterhead.registration }})</template
                        >
                    </p>
                    <p>
                        Date: <b>{{ form.issuedOn }}</b>
                    </p>
                    <p class="col-span-full pt-1">
                        This form EA must be prepared and provided to the
                        employee for income tax purpose.
                    </p>
                </footer>
            </main>
        </div>
    </div>
</template>

<style>
.ea-head {
    margin-bottom: 2px;
    padding: 2px 6px;
    background: #e8eef7;
    font-weight: 700;
    print-color-adjust: exact;
    -webkit-print-color-adjust: exact;
}
.ea-blank {
    min-width: 60px;
    min-height: 1.1em;
    flex: 1;
    border-bottom: 1px solid #999;
}
@page {
    size: A4;
    margin: 10mm 12mm;
}
@media print {
    .ea-frame {
        background: white;
    }
    .ea-paper {
        max-width: none;
        padding: 0;
        gap: 5px;
        line-height: 1.2;
        box-shadow: none;
        border-radius: 0;
    }
    .ea-paper td,
    .ea-paper dl > div {
        padding-top: 1px;
        padding-bottom: 1px;
    }
    .ea-paper section,
    .ea-paper tr {
        break-inside: avoid;
    }
}
</style>

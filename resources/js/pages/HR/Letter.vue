<script setup lang="ts">
// HR-10a letter (HR-PLAN 20.3): the frozen snapshot of an issued letter, A4, white in every theme (PRINT-1). Opening it is
// recorded. Printed and signed by hand; the clinic's adviser approves the wording before real use.
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';
import BackLink from '@/components/BackLink.vue';

const props = defineProps<{
    letter: {
        id: string;
        own: boolean;
        reference: string;
        type: string;
        language: 'en' | 'bm';
        title: string;
        recipient: string;
        date: string;
        body: string;
        replaces: string | null;
        status: 'current' | 'replaced' | 'void';
        letterhead: {
            clinicName: string;
            address: string;
            contact: string;
            logo: {
                src: string;
                width: number | null;
                height: number | null;
            } | null;
        };
    };
}>();

const bm = computed(() => props.letter.language === 'bm');
const words = computed(() =>
    bm.value
        ? {
              reference: 'Rujukan',
              date: 'Tarikh',
              replaces: 'Menggantikan',
              signature: 'Tandatangan dan cop klinik',
              closing: 'Yang benar,',
              received: 'Diterima oleh',
              accepted: 'Dipersetujui oleh',
              receivedDate: 'Tarikh',
          }
        : {
              reference: 'Reference',
              date: 'Date',
              replaces: 'Replaces',
              signature: 'Signature and clinic stamp',
              closing: 'Yours sincerely,',
              received: 'Received by',
              accepted: 'Accepted by',
              receivedDate: 'Date',
          },
);
// An offer is issued from the candidate's application (owner, 28 Dec 2026), which signs to accept it.
const offer = computed(() => props.letter.type === 'offer');
const paragraphs = computed(() =>
    props.letter.body
        .split(/\n\s*\n/)
        .map((p) => p.trim())
        .filter((p) => p !== ''),
);
// A closing line before the signature, unless the template already ends with one (Daniel).
const hasClosing = computed(() =>
    /(sincerely|faithfully|regards|yang benar|sekian|terima kasih)[,.]?\s*$/i.test(
        paragraphs.value[paragraphs.value.length - 1] ?? '',
    ),
);
const banner = computed(() =>
    props.letter.status === 'replaced'
        ? 'REPLACED: this letter was replaced by a newer letter. Do not use.'
        : props.letter.status === 'void'
          ? 'VOID: this letter was voided. Do not use.'
          : null,
);
const print = () => window.print();
// Page 92 B (owner, 9 Dec 2026): a screen-only blue band above the paper, as on the Payslip; the paper stays white in every
// theme and the printed letter is unchanged.
const statusText = computed(
    () =>
        ({ current: 'Current', replaced: 'Replaced', void: 'Void' })[
            props.letter.status
        ],
);
const HERO =
    'relative flex flex-col gap-4 overflow-clip rounded-[26px] bg-[linear-gradient(135deg,#0a84ff_0%,#0062cc_55%,#004a9e_100%)] p-5 text-white shadow-card lg:p-6 dark:bg-[linear-gradient(135deg,#0b4f9c_0%,#073a78_55%,#052a57_100%)]';
const HERO_TILE =
    'relative flex min-w-0 flex-col rounded-[18px] bg-white/[0.14] px-4 py-3';
</script>

<template>
    <Head :title="`${letter.title} · ${letter.reference}`" />
    <!-- On screen the letter is a white sheet under a blue band, on the theme background (Daniel; owner page 92 B). -->
    <div
        class="hr-letter-page min-h-screen bg-background px-4 py-6 sm:px-6 print:min-h-0 print:bg-white print:p-0"
    >
        <div class="mx-auto flex w-full max-w-[210mm] min-w-0 flex-col gap-4">
            <section
                class="print:hidden"
                :class="HERO"
                aria-label="Letter at a glance"
                data-testid="print-toolbar"
            >
                <span
                    aria-hidden="true"
                    class="pointer-events-none absolute -top-20 -right-16 size-72 rounded-full bg-white/[0.08]"
                ></span>
                <div class="relative flex min-w-0 flex-wrap items-start gap-3">
                    <BackLink
                        v-if="offer"
                        href="/hr/applications?status=passed"
                        label="Job applications"
                    />
                    <template v-else>
                        <BackLink
                            :href="
                                letter.own
                                    ? '/hr/letters?tab=mine'
                                    : '/hr/letters?tab=issued'
                            "
                            label="Letters"
                        />
                    </template>
                    <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                        <p class="text-[13px] break-words text-white/85">
                            Letter · {{ letter.recipient }}
                        </p>
                        <h1
                            class="text-[22px] leading-tight font-bold tracking-[-0.02em] break-words"
                        >
                            {{ letter.title }}
                        </h1>
                        <p class="text-[13px] text-white/85">
                            Each open is recorded
                        </p>
                    </div>
                    <button
                        type="button"
                        class="relative inline-flex min-h-11 shrink-0 items-center justify-center self-start rounded-full bg-white px-[22px] font-semibold whitespace-nowrap text-[#0062cc] hover:bg-white/90 focus-visible:ring-2 focus-visible:ring-white focus-visible:outline-none max-sm:w-full"
                        @click="print"
                    >
                        Print letter
                    </button>
                </div>
                <dl class="relative grid grid-cols-2 gap-2.5 sm:grid-cols-3">
                    <div :class="[HERO_TILE, 'max-sm:col-span-2']">
                        <dt class="text-xs text-white/85">Reference</dt>
                        <dd
                            class="text-[15px] font-semibold break-words tabular-nums"
                        >
                            {{ letter.reference }}
                        </dd>
                    </div>
                    <div :class="HERO_TILE">
                        <dt class="text-xs text-white/85">Date</dt>
                        <dd class="text-[15px] font-semibold">
                            {{ letter.date }}
                        </dd>
                    </div>
                    <div
                        :class="[
                            HERO_TILE,
                            letter.status === 'current'
                                ? ''
                                : 'bg-[#ff453a]/80 dark:bg-[#ff453a]/55',
                        ]"
                        data-test="letter-status-tile"
                    >
                        <dt class="text-xs text-white/85">Status</dt>
                        <dd class="text-[15px] font-semibold">
                            {{ statusText }}
                        </dd>
                    </div>
                </dl>
            </section>

            <main
                class="document-print hr-letter w-full max-w-[210mm] min-w-0 rounded-[14px] bg-white p-5 text-sm text-[#1b1b1f] shadow-card ring-1 ring-foreground/[0.06] sm:p-10 print:rounded-none print:bg-white print:text-black print:shadow-none print:ring-0"
                data-test="hr-letter"
            >
                <p
                    v-if="banner"
                    class="mb-4 rounded-md border-2 border-current p-2 text-center font-semibold"
                    data-test="letter-status-banner"
                >
                    {{ banner }}
                </p>

                <!-- The same letterhead as the other letters: logo if set, the clinic name in bold, the address on one line, then
             "Tel: …" printed through PrintedPhone on the server, all frozen when the letter was issued. -->
                <header
                    class="mb-6 flex items-start gap-4 border-b border-[#e5e5ea] pb-4"
                    data-test="letter-letterhead"
                >
                    <img
                        v-if="letter.letterhead.logo"
                        :src="letter.letterhead.logo.src"
                        alt=""
                        class="h-14 w-auto max-w-32 object-contain"
                    />
                    <div class="min-w-0">
                        <p class="text-base font-bold">
                            {{ letter.letterhead.clinicName }}
                        </p>
                        <p v-if="letter.letterhead.address" class="text-xs">
                            {{ letter.letterhead.address }}
                        </p>
                        <p v-if="letter.letterhead.contact" class="text-xs">
                            {{ letter.letterhead.contact }}
                        </p>
                    </div>
                </header>

                <section class="mb-6 flex flex-wrap justify-between gap-3">
                    <p class="font-semibold break-words">
                        {{ letter.recipient }}
                    </p>
                    <div class="text-right text-xs">
                        <p>
                            {{ words.reference }}:
                            <span class="font-semibold tabular-nums">{{
                                letter.reference
                            }}</span>
                        </p>
                        <p>{{ words.date }}: {{ letter.date }}</p>
                        <p v-if="letter.replaces">
                            {{ words.replaces }}: {{ letter.replaces }}
                        </p>
                    </div>
                </section>

                <p class="mb-4 text-base font-bold text-balance underline">
                    {{ letter.title }}
                </p>
                <div
                    class="flex flex-col gap-3 leading-relaxed"
                    data-test="letter-body"
                >
                    <p
                        v-for="(paragraph, i) in paragraphs"
                        :key="i"
                        class="break-words whitespace-pre-line"
                    >
                        {{ paragraph }}
                    </p>
                </div>

                <p v-if="!hasClosing" class="mt-6" data-test="letter-closing">
                    {{ words.closing }}
                </p>

                <!-- At least 30 mm above each line for a signature and the clinic stamp (Daniel). -->
                <section
                    class="mt-2 grid gap-10 sm:grid-cols-2 print:grid-cols-2"
                >
                    <div>
                        <div class="h-[30mm] border-b border-current"></div>
                        <p class="mt-1 text-xs">{{ words.signature }}</p>
                    </div>
                    <div>
                        <div class="h-[30mm] border-b border-current"></div>
                        <p class="mt-1 text-xs">
                            {{
                                offer || letter.type === 'appointment'
                                    ? words.accepted
                                    : words.received
                            }}: {{ letter.recipient }} ·
                            {{ words.receivedDate }}:
                        </p>
                    </div>
                </section>
            </main>
        </div>
    </div>
</template>

<style>
/* A real A4 page margin of 15 mm on every printed page (Daniel). */
@page {
    size: A4;
    margin: 15mm;
}
@media print {
    .hr-letter {
        max-width: none;
        padding: 0;
        background: white;
        color: black;
    }
    .hr-letter p {
        overflow-wrap: anywhere;
    }
}
</style>

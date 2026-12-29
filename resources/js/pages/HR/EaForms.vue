<script setup lang="ts">
// /hr/ea-forms (owner, 28 Dec 2026): everyone's yearly pay statement in one list, made from the locked payroll runs.
// Enter what KPJaya did not pay, check, then issue. KPJaya sends nothing to LHDN.
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import { ChevronLeft, ChevronRight, Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import HrHubTabs from '@/components/hr/HrHubTabs.vue';
import EaAmounts from '@/components/hr/payroll/EaAmounts.vue';
import EaCheck from '@/components/hr/payroll/EaCheck.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { EmptyState, ErrorState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';
import { EA_TONE, EA_WORDS } from '@/lib/ea-form';
import type { EaPerson, EaStatus } from '@/lib/ea-form';
import { HR_CARD, HR_CHIP, HR_ROW, HR_TABLE } from '@/lib/hr-ui';
import { myr } from '@/types/billing';

const props = defineProps<{
    ea: {
        year: number;
        years: number[];
        people: EaPerson[];
        counts: Record<EaStatus, number>;
        canDecide: boolean;
        dueBy: string;
    };
}>();

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const failure = computed(
    () =>
        errors.value.ea ?? errors.value.records ?? errors.value.idempotency_key,
);
const busy = ref(false);
const send = (
    path: string,
    data: Record<string, string | number>,
    done?: () => void,
) => {
    busy.value = true;
    router.post(
        `/hr/ea-forms/${props.ea.year}/${path}`,
        { ...data, idempotency_key: crypto.randomUUID() },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: done,
            onFinish: () => (busy.value = false),
        },
    );
};

// ---- the list ----
const TO_FINISH: EaStatus[] = ['earlier', 'check', 'checked', 'changed'];
const count = (...keys: EaStatus[]) =>
    keys.reduce((n, k) => n + props.ea.counts[k], 0);
const toFinish = computed(() => count(...TO_FINISH));
const show = ref('all');
const search = ref('');
const pills = computed(() => [
    { value: 'all', label: 'Everyone', count: props.ea.people.length },
    {
        value: 'todo',
        label: 'To finish',
        count: count('earlier', 'check', 'changed', 'december'),
        due: true,
    },
    { value: 'checked', label: 'Checked', count: count('checked') },
    { value: 'issued', label: 'Issued', count: count('issued') },
]);
const shown = computed(() => {
    const text = search.value.trim().toLowerCase();

    return props.ea.people.filter(
        (p) =>
            (!text || p.name.toLowerCase().includes(text)) &&
            (show.value === 'all' ||
                (show.value === 'todo'
                    ? !['checked', 'issued'].includes(p.status)
                    : p.status === show.value)),
    );
});
const at = computed(() => props.ea.years.indexOf(props.ea.year));
const earlierYear = computed(() => props.ea.years[at.value + 1]);
const laterYear = computed(() =>
    at.value > 0 ? props.ea.years[at.value - 1] : undefined,
);
const go = (year?: number) => year && router.get('/hr/ea-forms', { year });

// ---- the blue card says what is next ----
const next = computed(() =>
    props.ea.people.find(
        (p) =>
            !p.selfRefusal &&
            ((p.status === 'check' && !p.checkRefusal && props.ea.canDecide) ||
                p.status === 'earlier' ||
                p.status === 'changed'),
    ),
);
const ready = computed(() =>
    props.ea.canDecide
        ? props.ea.people.filter(
              (p) => p.status === 'checked' && !p.selfRefusal,
          ).length
        : 0,
);
const forms = (n: number) => `${n} ${n === 1 ? 'form' : 'forms'}`;
const card = computed(() =>
    toFinish.value
        ? {
              big: `${forms(toFinish.value)} to issue`,
              sub: `Give them to staff by the ${props.ea.dueBy}.`,
          }
        : count('december')
          ? {
                big: `December ${props.ea.year} payroll comes first`,
                sub: 'Forms are made once it is locked.',
            }
          : {
                big: 'All forms issued',
                sub: 'Staff open theirs in My Employment.',
            },
);

// ---- one person ----
const chosen = ref<string | null>(null);
const mode = ref<'see' | 'type'>('see');
const person = computed(
    () => props.ea.people.find((p) => p.id === chosen.value) ?? null,
);
const open = computed({
    get: () => person.value !== null,
    set: (on: boolean) => {
        if (!on) {
            chosen.value = null;
        }
    },
});
const see = (p: EaPerson) => {
    mode.value = p.status === 'earlier' && !p.selfRefusal ? 'type' : 'see';
    chosen.value = p.id;
};
const act = (path: string, data: Record<string, string>, done?: () => void) =>
    person.value &&
    send(
        path.replace('{worker}', person.value.id),
        { ...data, expected_lock_version: person.value.lockVersion },
        done,
    );
const saveAmounts = (amounts: Record<string, string>) =>
    act('{worker}/amounts', amounts, () => (mode.value = 'see'));
// After a check the next person to check opens, so nobody goes back to the list in between.
const check = () =>
    person.value &&
    act('{worker}/decide/check', { figures_hash: person.value.hash }, () => {
        const waiting = props.ea.people.find(
            (p) => p.status === 'check' && !p.checkRefusal,
        );
        chosen.value = waiting?.id ?? null;
    });
const issue = () =>
    act('{worker}/decide/issue', {}, () => (chosen.value = null));
const version = () => act('{worker}/version', {});
const button = (p: EaPerson) =>
    p.selfRefusal
        ? 'View'
        : p.status === 'earlier'
          ? 'Enter earlier months'
          : p.status === 'check' && props.ea.canDecide && !p.checkRefusal
            ? 'Check'
            : p.status === 'checked' && props.ea.canDecide
              ? 'Issue'
              : 'View';

const asking = ref(false);
const issueAll = () =>
    send(
        'issue',
        { expected_count: ready.value },
        () => (asking.value = false),
    );

const WHITE =
    'h-11 rounded-full border-white bg-white px-6 text-[15px] font-semibold text-[#0a4fb4] hover:bg-white/90 hover:text-[#0a4fb4]';
const CLEAR =
    'h-11 rounded-full border border-white/45 bg-white/10 px-5 text-[14px] font-semibold text-white hover:bg-white/20 hover:text-white';
const ARROW =
    'inline-flex min-h-11 cursor-pointer items-center px-3 hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-35 lg:min-h-9';
</script>

<template>
    <Head title="EA forms" />
    <header class="flex min-w-0 flex-col gap-2 px-4 pt-5 md:px-5 lg:px-7">
        <h1 class="text-[26px] leading-tight font-bold tracking-[-0.02em]">
            EA forms
        </h1>
        <p class="text-[13px] text-muted-foreground">
            Yearly income statement for each staff member.
        </p>
        <HrHubTabs hub="pay" current="ea-forms" />
    </header>
    <div
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 text-[14px] leading-[1.45] md:px-5 lg:px-7"
        data-test="hr-ea-forms"
    >
        <ErrorState v-if="failure && !open && !asking" :message="failure" />
        <div
            class="flex w-fit overflow-hidden rounded-full border border-border bg-card"
        >
            <button
                type="button"
                :class="ARROW"
                :disabled="!earlierYear"
                :aria-label="
                    earlierYear ? String(earlierYear) : 'No earlier year'
                "
                @click="go(earlierYear)"
            >
                <ChevronLeft class="size-4" aria-hidden="true" />
            </button>
            <span
                class="inline-flex items-center px-1 text-[13.5px] font-semibold tabular-nums"
                data-test="ea-year"
                >Year {{ ea.year }}</span
            >
            <button
                type="button"
                :class="ARROW"
                :disabled="!laterYear"
                :aria-label="laterYear ? String(laterYear) : 'No later year'"
                @click="go(laterYear)"
            >
                <ChevronRight class="size-4" aria-hidden="true" />
            </button>
        </div>

        <EmptyState
            v-if="!ea.people.length"
            :title="`No locked payroll in ${ea.year}.`"
            description="Each person gets a form once a month of theirs is locked."
        />
        <template v-else>
            <section
                aria-labelledby="ea-next"
                class="rounded-[24px] bg-[linear-gradient(135deg,#072a66,#0b4fb8_60%,#1b72ec)] px-5 py-5 text-white sm:px-6"
                data-test="ea-hero"
            >
                <div class="flex flex-wrap items-center gap-x-6 gap-y-4">
                    <div class="min-w-0 flex-1 basis-64">
                        <p class="text-[13px] text-white/80">
                            EA forms {{ ea.year }}
                        </p>
                        <h2
                            id="ea-next"
                            class="my-0.5 text-[25px] leading-tight font-bold tracking-tight tabular-nums sm:text-[29px]"
                        >
                            {{ card.big }}
                        </h2>
                        <p class="text-[13px] text-white/80">{{ card.sub }}</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <Button
                            v-if="next"
                            :class="ready ? CLEAR : WHITE"
                            data-test="ea-start"
                            @click="see(next)"
                            >Continue with {{ next.name }}</Button
                        >
                        <Button
                            v-if="ready"
                            :class="WHITE"
                            data-test="ea-issue-all"
                            @click="asking = true"
                            >Issue all checked · {{ ready }}</Button
                        >
                        <Button
                            v-if="!toFinish && count('december')"
                            :class="WHITE"
                            as-child
                        >
                            <Link href="/hr/payroll?tab=runs"
                                >Open Payroll</Link
                            >
                        </Button>
                    </div>
                </div>
            </section>

            <section
                :class="HR_CARD"
                class="flex min-w-0 flex-col gap-3 p-[18px]"
                aria-label="Staff"
            >
                <div class="flex flex-wrap items-center gap-3">
                    <PolicyTabs
                        v-model="show"
                        :options="pills"
                        label="Show"
                        remember="hr-ea-forms"
                    />
                    <div class="relative ml-auto max-sm:w-full sm:w-56">
                        <Search
                            class="pointer-events-none absolute top-1/2 left-3.5 z-10 size-4 -translate-y-1/2 text-muted-foreground"
                            aria-hidden="true"
                        />
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search a name"
                            aria-label="Search a name"
                            class="pl-10"
                        />
                    </div>
                </div>
                <OperationalTable
                    v-if="shown.length"
                    label="EA forms"
                    :columns="6"
                    fit
                    min-width="820px"
                    :class="HR_TABLE"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Staff</th>
                            <th scope="col" class="text-right">Income</th>
                            <th scope="col" class="text-right">EPF</th>
                            <th scope="col" class="text-right">MTD (PCB)</th>
                            <th scope="col">Status</th>
                            <th scope="col">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="p in shown"
                            :key="p.id"
                            class="cursor-pointer"
                            data-test="ea-person"
                            @click="see(p)"
                        >
                            <td>
                                <span class="font-semibold">{{ p.name }}</span>
                                <span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >{{ p.role }}</span
                                >
                            </td>
                            <td
                                class="text-right whitespace-nowrap tabular-nums"
                            >
                                {{ myr(p.income) }}
                            </td>
                            <td
                                class="text-right whitespace-nowrap tabular-nums"
                            >
                                {{ myr(p.figures.epf) }}
                            </td>
                            <td
                                class="text-right whitespace-nowrap tabular-nums"
                            >
                                {{ myr(p.figures.mtd) }}
                            </td>
                            <td>
                                <span :class="HR_CHIP[EA_TONE[p.status]]">{{
                                    EA_WORDS[p.status]
                                }}</span>
                            </td>
                            <td class="text-right">
                                <Button
                                    variant="outline"
                                    :class="HR_ROW"
                                    :aria-label="`${button(p)}: ${p.name}`"
                                    data-test="ea-open"
                                    @click.stop="see(p)"
                                    >{{ button(p) }}</Button
                                >
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
                <EmptyState
                    v-else
                    title="Nobody here."
                    description="Choose another group or name."
                />
            </section>
        </template>

        <template v-if="person">
            <EaAmounts
                v-if="mode === 'type'"
                :key="`type-${person.id}`"
                v-model:open="open"
                :person="person"
                :year="ea.year"
                :busy="busy"
                :errors="errors"
                :failure="failure"
                @save="saveAmounts"
            />
            <EaCheck
                v-else
                :key="`see-${person.id}`"
                v-model:open="open"
                :person="person"
                :year="ea.year"
                :can-decide="ea.canDecide"
                :busy="busy"
                :failure="failure"
                @check="check"
                @issue="issue"
                @type="mode = 'type'"
                @version="version"
            />
        </template>
        <OperationalConfirmDialog
            :open="asking"
            title="Issue the checked forms?"
            description="Each person sees theirs at once. An issued form never changes."
            :hero="{
                label: `EA forms ${ea.year}`,
                value: forms(ready),
                detail: 'All checked',
            }"
            confirm-label="Issue all"
            :processing="busy"
            :error="failure"
            @update:open="asking = $event"
            @confirm="issueAll"
        />
    </div>
</template>

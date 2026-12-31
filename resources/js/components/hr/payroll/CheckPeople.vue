<script setup lang="ts">
// Step 3, Check people (owner pick B, 29 Dec 2026): a card per person, those who need a look first, with filters.
import { Search } from '@lucide/vue';
import { computed, ref } from 'vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { OperationalSelect } from '@/components/ui/select';
import { EmptyState } from '@/components/ui/state';
import type {
    PayrollRunPage,
    PayrollRunPageProps,
    RunPerson,
} from '@/composables/hr/usePayrollRunPage';
import { dots, HR_CARD, HR_CHIP, initials } from '@/lib/hr-ui';
import { personState } from '@/lib/payroll-people';
import { myr } from '@/types/billing';
import CheckPay from './CheckPay.vue';

const props = defineProps<{
    run: PayrollRunPageProps['run'];
    page: PayrollRunPage;
}>();

type Show = 'look' | 'changed' | 'same' | 'all' | 'bank';
const people = computed(() =>
    props.run.people.map((p) => ({ ...p, state: personState(p) })),
);
type Row = (typeof people.value)[number];
const show = ref<Show | string>(
    people.value.some((p) => p.state.look) ? 'look' : 'all',
);
const search = ref('');
const branch = ref('');
const role = ref('');
const on: Record<Show, (p: Row) => boolean> = {
    look: (p) => p.state.look,
    changed: (p) => p.state.changed,
    same: (p) => !p.state.look,
    all: () => true,
    bank: (p) => p.bankMissing,
};
const count = (key: Show) => people.value.filter(on[key]).length;
const pills = computed(() => [
    { value: 'look', label: 'To look at', count: count('look'), due: true },
    ...(props.run.previous
        ? [
              { value: 'changed', label: 'Changed', count: count('changed') },
              { value: 'same', label: 'Same', count: count('same') },
          ]
        : []),
    { value: 'all', label: 'Everyone', count: count('all') },
    // Reached from its own card, so it is a pill only while it is chosen.
    ...(show.value === 'bank'
        ? [{ value: 'bank', label: 'No bank details', count: count('bank') }]
        : []),
]);
const choices = (all: string, values: string[]) => [
    { value: '', label: all },
    ...[...new Set(values)]
        .filter(Boolean)
        .sort()
        .map((v) => ({ value: v, label: v })),
];
const branches = computed(() =>
    choices(
        'All branches',
        props.run.people.map((p) => p.branch),
    ),
);
const roles = computed(() =>
    choices(
        'All roles',
        props.run.people.map((p) => p.role),
    ),
);
const shown = computed(() => {
    const text = search.value.trim().toLowerCase();

    return people.value.filter(
        (p) =>
            on[show.value as Show](p) &&
            (!text || p.name.toLowerCase().includes(text)) &&
            (!branch.value || p.branch === branch.value) &&
            (!role.value || p.role === role.value),
    );
});
const missing = computed(() => count('bank'));
// Next person keeps the order the list had when the pop-up opened, even when a change moves someone out of it.
const order = ref<string[]>([]);
const open = (p: RunPerson) => {
    order.value = shown.value.map((x) => x.id);
    props.page.openPerson(p);
};
const gap = (sen: number) => `${sen < 0 ? '−' : '+'} ${myr(Math.abs(sen))}`;
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4" data-test="run-people">
        <EmptyState
            v-if="!run.people.length"
            title="Nobody is in this run."
            :description="
                run.kind === 'adjustment'
                    ? 'Add a difference line for someone in the locked run.'
                    : 'Only staff with a confirmed pay profile in this pay group are in a run.'
            "
        />
        <template v-else>
            <div class="flex flex-wrap items-center gap-3">
                <PolicyTabs
                    v-model="show"
                    :options="pills"
                    label="Show"
                    remember="hr-payroll-check"
                    data-test="run-people-filter"
                />
                <div
                    class="ml-auto grid min-w-0 grid-cols-2 gap-2 max-lg:w-full lg:flex"
                >
                    <div class="relative max-lg:col-span-2 lg:w-52">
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
                    <div class="min-w-0 lg:w-40">
                        <OperationalSelect
                            v-model="branch"
                            label="Branch"
                            :options="branches"
                        />
                    </div>
                    <div class="min-w-0 lg:w-40">
                        <OperationalSelect
                            v-model="role"
                            label="Role"
                            :options="roles"
                        />
                    </div>
                </div>
            </div>
            <ul class="grid gap-3.5 sm:grid-cols-2 xl:grid-cols-3">
                <li
                    v-for="p in shown"
                    :key="p.id"
                    :class="HR_CARD"
                    class="relative flex cursor-pointer flex-col p-5 transition-shadow hover:shadow-md"
                    data-test="run-person"
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <span
                            aria-hidden="true"
                            class="grid size-10 shrink-0 place-items-center rounded-full bg-info-wash text-[13px] font-bold text-info"
                            >{{ initials(p.name) }}</span
                        >
                        <div class="min-w-0">
                            <h3 class="truncate font-semibold" :title="p.name">
                                <!-- The button covers the card, so the whole card opens and the keyboard has one stop. -->
                                <button
                                    type="button"
                                    class="max-w-full cursor-pointer truncate text-left after:absolute after:inset-0 after:rounded-[18px] focus-visible:outline-none focus-visible:after:ring-2 focus-visible:after:ring-ring"
                                    :aria-label="`Check pay of ${p.name}`"
                                    @click="open(p)"
                                >
                                    {{ p.name }}
                                </button>
                            </h3>
                            <p
                                class="truncate text-[13px] text-muted-foreground"
                            >
                                {{ dots(p.role, p.branch) }}
                            </p>
                        </div>
                    </div>
                    <div
                        class="mt-3.5 flex flex-wrap items-center justify-between gap-2"
                    >
                        <span
                            class="text-[20px] font-bold whitespace-nowrap tabular-nums"
                            >{{ myr(p.totals.net) }}</span
                        >
                        <span
                            v-if="p.state.tone === 'money'"
                            :class="HR_CHIP.blue"
                            class="tabular-nums"
                            >{{
                                p.compare?.differenceSen
                                    ? gap(p.compare.differenceSen)
                                    : 'Changed'
                            }}</span
                        >
                        <span
                            v-else-if="p.state.tone"
                            :class="HR_CHIP[p.state.tone]"
                            >{{ p.state.chip }}</span
                        >
                    </div>
                    <p
                        class="mt-1.5 line-clamp-2 text-[13px] text-muted-foreground"
                        :title="p.state.why"
                    >
                        {{
                            p.state.why ||
                            (run.previous
                                ? `Same as ${run.previous.label}`
                                : 'Nothing to look at')
                        }}
                    </p>
                </li>
                <li
                    v-if="missing && ['look', 'all'].includes(show)"
                    class="flex flex-col rounded-[18px] bg-foreground/[0.07] p-5"
                    data-test="run-no-bank"
                >
                    <h3 class="font-semibold">
                        {{ missing }} with no bank details
                    </h3>
                    <p class="mt-1 text-[13px] text-muted-foreground">
                        Left out of the bank file, so paid outside it.
                    </p>
                    <Button
                        variant="outline"
                        class="mt-3.5 w-fit max-lg:min-h-11"
                        @click="show = 'bank'"
                        >See who</Button
                    >
                </li>
            </ul>
            <EmptyState
                v-if="!shown.length && (search || branch || role)"
                title="Nobody here."
                description="Change the name, branch or role."
            />
        </template>
        <CheckPay :run="run" :page="page" :order="order" />
    </div>
</template>

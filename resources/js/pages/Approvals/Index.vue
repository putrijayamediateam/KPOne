<script setup lang="ts">
// Approvals, design A (owner, 31 Dec 2026): one table, and the request with its details in a blue-card pop-up. Every decision goes
// to the module's own route, which checks permission, branch, version and self-approval; this page only collects what it asks for.
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { DateField } from '@/components/ui/date-field';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';
import { EmptyState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import { useApprovalCount } from '@/composables/useApprovalCount';
import { HR_CARD, HR_CHIP, HR_LINK, HR_ROW } from '@/lib/hr-ui';

type Field = {
    name: string;
    label: string;
    type: 'select' | 'text' | 'date' | 'check';
    required: boolean;
    options?: { value: string; label: string }[];
    max?: number;
    only?: { name: string; value: string };
};
type Act = {
    word: string;
    href?: string;
    url?: string;
    method?: 'post' | 'patch';
    body?: Record<string, string | number | boolean | null>;
    key?: string | null;
    fields?: Field[];
};
type Ask = {
    id: string;
    type: string;
    area: string;
    name: string;
    detail: string;
    branch: string | null;
    waiting: string;
    hero: string;
    facts: [string, string, string?][];
    page: { label: string; href: string } | null;
    approve: Act | null;
    reject: Act | null;
    checks: string[];
    quick: boolean;
};
type Side = 'approve' | 'reject';

const props = defineProps<{
    requests: Ask[];
    otherBranches: {
        area: string;
        branches: { name: string; count: number }[];
    }[];
}>();
const { reload } = useApprovalCount();

const AREAS: Record<string, { label: string; tone: string }> = {
    HR: { label: 'HR', tone: HR_CHIP.blue },
    Money: { label: 'Billing', tone: HR_CHIP.green },
    Stock: { label: 'Inventory', tone: HR_CHIP.purple },
    'Patients and clinical': { label: 'Patients', tone: HR_CHIP.grey },
};
const DONE: Record<string, string> = {
    Approve: 'approved',
    Accept: 'accepted',
    Confirm: 'confirmed',
    Keep: 'kept',
    Reject: 'rejected',
    Return: 'returned',
    'Send back': 'sent back',
};

const area = ref('all');
const tabs = computed(() => [
    { value: 'all', label: 'All', count: props.requests.length },
    ...Object.entries(AREAS)
        .map(([value, { label }]) => ({
            value,
            label,
            count: props.requests.filter((x) => x.area === value).length,
        }))
        .filter((t) => t.count),
]);
watch(tabs, (all) => {
    if (!all.some((t) => t.value === area.value)) {
        area.value = 'all';
    }
});
const shown = computed(() =>
    props.requests.filter((x) => area.value === 'all' || x.area === area.value),
);
const elsewhere = computed(() => {
    const total = new Map<string, number>();
    props.otherBranches
        .flatMap((line) => line.branches)
        .forEach((b) => total.set(b.name, (total.get(b.name) ?? 0) + b.count));

    return [...total].map(([name, count]) => `${name} ${count}`).join(', ');
});

const chosen = ref<Ask | null>(null);
const open = ref(false);
const side = ref<Side | null>(null);
const answers = ref<Record<string, string | boolean>>({});
const error = ref('');
const busy = ref(false);
// One key for each try at one decision, so a repeated press cannot decide twice.
const keys = new Map<string, string>();

const act = computed(() =>
    side.value && chosen.value ? chosen.value[side.value] : null,
);
const asked = computed(() =>
    (act.value?.fields ?? []).filter(
        (f) => !f.only || answers.value[f.only.name] === f.only.value,
    ),
);
// The request can carry a reason of its own, so the decision's is named in full.
const labelOf = (f: Field) =>
    side.value === 'reject' && f.label === 'Reason'
        ? `Reason for ${{ Return: 'returning', 'Send back': 'sending back' }[act.value!.word] ?? 'rejecting'}`
        : f.label;
const pick = (x: Ask) => {
    chosen.value = x;
    side.value = null;
    error.value = '';
    open.value = true;
};
const press = (x: Ask, how: Side) => {
    const fields = x[how]?.fields ?? [];

    if (!fields.length) {
        send(x, how, {});

        return;
    }

    answers.value = Object.fromEntries(
        fields.map((f) => [f.name, f.type === 'check' ? false : '']),
    );
    error.value = '';
    side.value = how;
};
const confirm = () => {
    const missing = asked.value.find((f) => {
        const value = answers.value[f.name];

        return (
            f.required &&
            (typeof value === 'string' ? !value.trim() : value !== true)
        );
    });

    if (missing) {
        error.value = {
            select: `Choose the ${missing.label.toLowerCase()}.`,
            text: `Type the ${missing.label.toLowerCase()}.`,
            date: `Enter the ${missing.label.toLowerCase()}.`,
            check: `Tick "${missing.label}".`,
        }[missing.type];

        return;
    }

    send(
        chosen.value!,
        side.value!,
        Object.fromEntries(
            asked.value.map((f) => [f.name, answers.value[f.name]]),
        ),
    );
};
const send = (x: Ask, how: Side, typed: Record<string, string | boolean>) => {
    const to = x[how];

    if (!to?.url || busy.value) {
        return;
    }

    const slot = `${x.id}:${how}`;

    if (!keys.has(slot)) {
        keys.set(slot, crypto.randomUUID());
    }

    const refused = (message: string) => {
        chosen.value = x;
        error.value = message;
        open.value = true;
    };
    busy.value = true;
    router.visit(to.url, {
        method: to.method ?? 'post',
        data: {
            ...to.body,
            ...typed,
            ...(to.key ? { [to.key]: keys.get(slot)! } : {}),
        },
        headers: { 'X-Return-To': 'approvals' },
        preserveScroll: true,
        preserveState: true,
        onSuccess: (page) => {
            open.value = false;
            side.value = null;
            keys.delete(slot);

            if (!(page.flash as { toast?: unknown } | undefined)?.toast) {
                toast.success(
                    `${x.type}, ${x.name}: ${DONE[to.word] ?? 'done'}.`,
                );
            }

            void reload();
        },
        onError: (errors) => {
            keys.delete(slot);
            refused(Object.values(errors)[0]);
        },
        onHttpException: (response) => {
            refused(
                response.status === 403
                    ? 'You cannot decide this request.'
                    : 'This was not saved. Refresh the page and try again.',
            );

            return false;
        },
        onNetworkError: () => {
            refused('No connection. Try again.');

            return false;
        },
        onFinish: () => {
            busy.value = false;
        },
    });
};
</script>

<template>
    <Head title="Approvals" />
    <div class="flex w-full min-w-0 flex-1 flex-col gap-4 p-4 lg:p-6">
        <h1 class="text-[26px] font-semibold tracking-tight">Approvals</h1>
        <PolicyTabs
            v-if="tabs.length > 2"
            v-model="area"
            :options="tabs"
            label="Show"
            remember="approvals"
        />
        <EmptyState
            v-if="!requests.length"
            title="Nothing is waiting for you."
        />

        <section
            v-else
            :class="HR_CARD"
            class="px-[18px] py-2"
            aria-label="Waiting for you"
        >
            <table class="w-full text-[14px] max-md:hidden">
                <thead>
                    <tr class="text-left text-xs text-muted-foreground">
                        <th
                            scope="col"
                            class="w-[150px] py-2.5 pl-2 font-semibold"
                        >
                            Type
                        </th>
                        <th scope="col" class="py-2.5 font-semibold">
                            Request
                        </th>
                        <th scope="col" class="w-[110px] py-2.5 font-semibold">
                            Branch
                        </th>
                        <th scope="col" class="w-[84px] py-2.5 font-semibold">
                            Waiting
                        </th>
                        <th scope="col" class="w-[190px] py-2.5 font-semibold">
                            Check
                        </th>
                        <th scope="col" class="w-[104px]">
                            <span class="sr-only">Action</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="x in shown"
                        :key="x.id"
                        class="cursor-pointer border-t border-border/60 hover:bg-muted/50"
                        data-row
                        @click="pick(x)"
                    >
                        <td class="py-2.5 pr-2 pl-2">
                            <span
                                class="!whitespace-normal"
                                :class="AREAS[x.area]?.tone"
                                >{{ x.type }}</span
                            >
                        </td>
                        <td class="py-2.5 pr-3 [overflow-wrap:anywhere]">
                            <button
                                type="button"
                                class="block cursor-pointer text-left font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                @click.stop="pick(x)"
                            >
                                {{ x.name }}</button
                            ><span
                                class="block text-[13px] text-muted-foreground"
                                >{{ x.detail }}</span
                            >
                        </td>
                        <td class="py-2.5 pr-2">{{ x.branch ?? 'All' }}</td>
                        <td class="py-2.5 tabular-nums">{{ x.waiting }}</td>
                        <td class="py-2.5 pr-2">
                            <span
                                v-if="x.checks.length"
                                class="!whitespace-normal"
                                :class="HR_CHIP.amber"
                                >{{ x.checks[0] }}</span
                            >
                        </td>
                        <td class="py-2.5 pr-1 text-right">
                            <Button
                                v-if="x.quick"
                                :class="HR_ROW"
                                :disabled="busy"
                                @click.stop="press(x, 'approve')"
                                >Approve<span class="sr-only">
                                    {{ x.name }}</span
                                ></Button
                            ><Button
                                v-else
                                variant="outline"
                                :class="HR_ROW"
                                @click.stop="pick(x)"
                                >Review<span class="sr-only">
                                    {{ x.name }}</span
                                ></Button
                            >
                        </td>
                    </tr>
                </tbody>
            </table>
            <ul class="md:hidden">
                <li
                    v-for="x in shown"
                    :key="x.id"
                    class="border-t border-border/60 py-3 first:border-t-0"
                    data-row
                    @click="pick(x)"
                >
                    <div class="flex items-center justify-between gap-2">
                        <span :class="AREAS[x.area]?.tone">{{ x.type }}</span
                        ><span class="text-[12.5px] text-muted-foreground">{{
                            x.waiting
                        }}</span>
                    </div>
                    <div class="mt-1.5 flex items-end justify-between gap-3">
                        <div class="min-w-0 [overflow-wrap:anywhere]">
                            <button
                                type="button"
                                class="block text-left text-[15px] font-semibold"
                                @click.stop="pick(x)"
                            >
                                {{ x.name }}</button
                            ><span
                                class="block text-[13px] text-muted-foreground"
                                >{{ x.detail
                                }}<template v-if="x.branch"
                                    >, {{ x.branch }}</template
                                ></span
                            ><span
                                v-if="x.checks.length"
                                class="mt-1 block text-[13px] font-semibold text-warning"
                                >{{ x.checks[0] }}</span
                            >
                        </div>
                        <Button
                            v-if="x.quick"
                            :class="HR_ROW"
                            :disabled="busy"
                            @click.stop="press(x, 'approve')"
                            >Approve<span class="sr-only">
                                {{ x.name }}</span
                            ></Button
                        ><Button
                            v-else
                            variant="outline"
                            :class="HR_ROW"
                            @click.stop="pick(x)"
                            >Review<span class="sr-only">
                                {{ x.name }}</span
                            ></Button
                        >
                    </div>
                </li>
            </ul>
        </section>
        <p v-if="elsewhere" class="text-[13px] text-muted-foreground">
            Waiting at your other branches: {{ elsewhere }}
        </p>

        <HrFormDialog
            v-if="chosen"
            v-model:open="open"
            :title="chosen.type"
            :hero="{
                label: chosen.branch ?? 'All branches',
                value: chosen.name,
                detail:
                    chosen.hero === chosen.name ? chosen.detail : chosen.hero,
            }"
            width="sm:max-w-[520px]"
        >
            <p
                v-for="check in chosen.checks"
                :key="check"
                class="rounded-xl bg-warning-wash px-3.5 py-2.5 text-[13.5px] font-semibold text-warning"
            >
                {{ check }}
            </p>
            <dl>
                <div
                    v-for="[label, value, href] in chosen.facts"
                    :key="label"
                    class="flex justify-between gap-4 border-t border-border/60 py-2.5 text-[14px] first:border-t-0"
                >
                    <dt class="flex-none text-muted-foreground">{{ label }}</dt>
                    <dd
                        class="text-right font-semibold [overflow-wrap:anywhere]"
                    >
                        <a
                            v-if="href"
                            :href="href"
                            target="_blank"
                            rel="noopener"
                            class="text-primary hover:underline"
                            >{{ value }}</a
                        ><template v-else>{{ value }}</template>
                    </dd>
                </div>
            </dl>
            <template v-for="f in asked" :key="f.name">
                <label
                    v-if="f.type === 'check'"
                    class="flex items-center gap-2.5 text-[13.5px] font-medium"
                    ><Checkbox
                        :model-value="answers[f.name] === true"
                        @update:model-value="answers[f.name] = $event === true"
                    /><span class="!font-medium">{{ f.label }}</span></label
                >
                <div v-else class="grid gap-1.5 text-[13.5px] font-medium">
                    <label :id="`ask-${f.name}-label`" :for="`ask-${f.name}`">{{
                        labelOf(f)
                    }}</label>
                    <OperationalSelect
                        v-if="f.type === 'select'"
                        :id="`ask-${f.name}`"
                        :model-value="String(answers[f.name] ?? '')"
                        :options="f.options ?? []"
                        :label="labelOf(f)"
                        :labelledby="`ask-${f.name}-label`"
                        placeholder="Choose"
                        trigger-class="max-sm:h-11"
                        @update:model-value="answers[f.name] = String($event)"
                    />
                    <DateField
                        v-else-if="f.type === 'date'"
                        :id="`ask-${f.name}`"
                        :model-value="String(answers[f.name] ?? '')"
                        @update:model-value="answers[f.name] = $event"
                    />
                    <Textarea
                        v-else
                        :id="`ask-${f.name}`"
                        :model-value="String(answers[f.name] ?? '')"
                        rows="2"
                        :maxlength="f.max"
                        @update:model-value="answers[f.name] = String($event)"
                    />
                </div>
            </template>
            <p
                v-if="error"
                role="alert"
                class="text-[13.5px] font-medium text-destructive"
            >
                {{ error }}
            </p>
            <template v-if="chosen.page" #more
                ><Link :href="chosen.page.href" :class="HR_LINK.blue"
                    >Open in {{ chosen.page.label }}</Link
                ></template
            >
            <template #foot
                ><template v-if="act"
                    ><Button
                        variant="outline"
                        :disabled="busy"
                        @click="
                            side = null;
                            error = '';
                        "
                        >Back</Button
                    ><Button
                        :variant="side === 'reject' ? 'destructive' : 'default'"
                        :class="
                            side === 'reject' &&
                            '!bg-destructive !text-destructive-foreground'
                        "
                        :disabled="busy"
                        @click="confirm"
                        >{{ act.word }}</Button
                    ></template
                ><template v-else
                    ><Button
                        v-if="chosen.reject"
                        variant="outline"
                        class="text-destructive hover:text-destructive"
                        :disabled="busy"
                        @click="press(chosen, 'reject')"
                        >{{ chosen.reject.word }}</Button
                    ><Button v-if="chosen.approve?.href" as-child
                        ><Link :href="chosen.approve.href">{{
                            chosen.approve.word
                        }}</Link></Button
                    ><Button
                        v-else-if="chosen.approve"
                        :disabled="busy"
                        @click="press(chosen, 'approve')"
                        >{{ chosen.approve.word }}</Button
                    ></template
                ></template
            >
        </HrFormDialog>
    </div>
</template>

<script setup lang="ts">
// One person's EA form before it is issued: the yearly figures, what they were made from, and the one next step.
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { ErrorState } from '@/components/ui/state';
import { EA_PARTS } from '@/lib/ea-form';
import type { EaPerson } from '@/lib/ea-form';
import { dots, HR_LINK, HR_NOTE } from '@/lib/hr-ui';
import { myr } from '@/types/billing';

const props = defineProps<{
    person: EaPerson;
    year: number;
    canDecide: boolean;
    busy: boolean;
    failure?: string;
}>();
const emit = defineEmits<{ check: []; issue: []; type: []; version: [] }>();
const open = defineModel<boolean>('open', { required: true });

const parts = computed(() =>
    EA_PARTS.map((part) => ({
        ...part,
        lines: part.lines.filter(
            (l) => !l.more || props.person.figures[l.key] !== 0,
        ),
    })).filter((part) => part.lines.length > 0),
);
const issued = computed(() => props.person.formId !== null);
const madeFrom = computed(() => {
    const p = props.person;

    return dots(
        p.runMonths && `${p.runMonths} from payroll`,
        p.typed !== null &&
            `earlier amounts typed${p.typedBy ? ` by ${p.typedBy}` : ''}`,
        p.checkedBy && `checked by ${p.checkedBy}`,
        p.issuedOn && `issued ${p.issuedOn}`,
    );
});
/** Why nobody can go on from here yet, in the server's own words where it has them. */
const waits = computed(() => {
    const p = props.person;

    if (p.status === 'earlier') {
        return `Not in payroll: ${p.missing}. Enter those months first.`;
    }

    if (p.status === 'december') {
        return `${p.waitsFor} payroll is not locked yet.`;
    }

    if (p.status === 'changed') {
        return 'These figures moved after the form was issued. Make a new version.';
    }

    return p.status === 'check'
        ? p.checkRefusal
        : p.status === 'checked'
          ? p.selfRefusal
          : null;
});
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="`EA form ${year}`"
        :hero="{
            label: dots(person.name, person.role),
            value: myr(person.income),
            detail: `Income for ${year}`,
        }"
        data-test="ea-check"
    >
        <ErrorState v-if="failure" :message="failure" />
        <section
            v-for="part in parts"
            :key="part.title"
            class="rounded-[18px] bg-muted/50 px-4 py-3"
        >
            <h3 class="text-[13px] font-semibold text-muted-foreground">
                {{ part.title }}
            </h3>
            <dl class="mt-1 divide-y divide-border/60">
                <div
                    v-for="line in part.lines"
                    :key="line.key"
                    class="flex items-baseline justify-between gap-3 py-2"
                >
                    <dt>{{ line.label }}</dt>
                    <dd class="font-semibold whitespace-nowrap tabular-nums">
                        {{ myr(person.figures[line.key]) }}
                    </dd>
                </div>
            </dl>
        </section>
        <p class="text-[13px] text-muted-foreground" data-test="ea-made-from">
            {{ madeFrom }}
        </p>
        <p v-if="waits" :class="HR_NOTE" data-test="ea-waits">{{ waits }}</p>
        <p v-if="person.noIdentity && !issued" :class="HR_NOTE">
            No IC or passport number in the staff file, so that line prints
            blank.
        </p>
        <p v-if="person.otherDeductions > 0" :class="HR_NOTE">
            {{ myr(person.otherDeductions) }} of other deductions does not lower
            the income.
        </p>
        <template
            v-if="
                !person.selfRefusal &&
                (person.status === 'issued' ||
                    (!issued && person.status !== 'earlier'))
            "
            #more
        >
            <button
                v-if="issued"
                type="button"
                :class="HR_LINK.blue"
                :disabled="busy"
                data-test="ea-version"
                @click="emit('version')"
            >
                Make a new version
            </button>
            <button
                v-else
                type="button"
                :class="HR_LINK.blue"
                data-test="ea-type"
                @click="emit('type')"
            >
                {{
                    person.typed ? 'Change typed amounts' : 'Add other amounts'
                }}
            </button>
        </template>
        <template #foot>
            <Button type="button" variant="outline" @click="open = false"
                >Close</Button
            >
            <Button v-if="person.status === 'issued'" as-child>
                <Link :href="`/hr/ea-forms/${person.formId}`">Open form</Link>
            </Button>
            <Button
                v-else-if="person.status === 'changed' && !person.selfRefusal"
                type="button"
                :disabled="busy"
                data-test="ea-version"
                @click="emit('version')"
                >Make a new version</Button
            >
            <Button
                v-else-if="person.status === 'earlier' && !person.selfRefusal"
                type="button"
                @click="emit('type')"
                >Enter earlier months</Button
            >
            <Button
                v-else-if="
                    person.status === 'check' &&
                    canDecide &&
                    !person.checkRefusal
                "
                type="button"
                :disabled="busy"
                data-test="ea-confirm-check"
                @click="emit('check')"
                >Figures are right</Button
            >
            <Button
                v-else-if="
                    person.status === 'checked' &&
                    canDecide &&
                    !person.selfRefusal
                "
                type="button"
                :disabled="busy"
                data-test="ea-confirm-issue"
                @click="emit('issue')"
                >Issue</Button
            >
        </template>
    </HrFormDialog>
</template>

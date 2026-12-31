<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { ErrorState } from '@/components/ui/state';
import type { CoverChoice, CoverDay } from '@/composables/hr/useRosterPage';
import { HR_CHIP } from '@/lib/hr-ui';

/**
 * "Who covers this shift?" (owner, 28 Dec 2026): the free people for one short day, best first. Adding one runs every
 * normal shift check on the server; the roster still needs approval.
 */
const props = defineProps<{
    day: CoverDay;
    branch: string;
    /** The filled-in open shift form, for a person who may post one. */
    postHref: string | null;
    processing?: boolean;
    errors?: string[];
    /** The week is already approved: the change starts on the roster, so nobody is added from here. */
    rosterHref?: string;
}>();
defineEmits<{ add: [staffUserId: number] }>();
const open = defineModel<boolean>('open', { required: true });

const chosen = ref<number | null>(null);
watch(
    () => [open.value, props.day],
    () => (chosen.value = props.day.choices[0]?.id ?? null),
    { immediate: true },
);
const person = computed(() =>
    props.day.choices.find((c) => c.id === chosen.value),
);
const line = (c: CoverChoice) =>
    [
        c.role,
        c.branch,
        `${c.hours} h planned this week`,
        c.warning && c.credentials === c.warning ? null : c.credentials,
    ]
        .filter(Boolean)
        .join(' · ');
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        title="Who covers this shift?"
        :hero="{
            label: `${branch} · needs ${day.roleLabel}`,
            value: day.day,
            detail: day.timeLabel,
        }"
        data-test="cover-dialog"
    >
        <slot />
        <ErrorState v-for="error in errors" :key="error" :message="error" />
        <p
            v-if="day.choices.length === 0"
            class="rounded-[14px] bg-muted/60 px-4 py-3 text-[13.5px]"
        >
            Nobody is free that day.{{
                postHref ? ' Post it as an open shift.' : ''
            }}
        </p>
        <fieldset v-else class="flex flex-col gap-2">
            <legend class="sr-only">Who covers this shift?</legend>
            <component
                :is="rosterHref ? 'div' : 'label'"
                v-for="(c, i) in day.choices"
                :key="c.id"
                class="flex min-h-[60px] items-center gap-3 rounded-[14px] border px-4 py-2.5 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                :class="
                    rosterHref
                        ? 'border-border'
                        : chosen === c.id
                          ? 'cursor-pointer border-primary bg-info-wash'
                          : 'cursor-pointer border-border hover:bg-muted/50'
                "
            >
                <input
                    v-if="!rosterHref"
                    v-model="chosen"
                    type="radio"
                    name="cover"
                    class="size-4 shrink-0 accent-primary"
                    :value="c.id"
                />
                <span class="min-w-0 flex-1">
                    <span class="block font-semibold">{{ c.name }}</span>
                    <span class="block text-[12.5px] text-muted-foreground">{{
                        line(c)
                    }}</span>
                </span>
                <span v-if="c.warning" :class="HR_CHIP.amber">{{
                    c.warning
                }}</span>
                <span v-else-if="i === 0" :class="HR_CHIP.green"
                    >Recommended</span
                >
                <span v-else-if="c.otherBranch" :class="HR_CHIP.grey"
                    >Other branch</span
                >
            </component>
        </fieldset>
        <p class="text-[12.5px] text-muted-foreground">
            People on leave or already working that day are not shown. The
            roster still needs approval.
        </p>
        <template #foot>
            <Button
                v-if="postHref"
                as-child
                variant="outline"
                class="h-auto min-h-11 flex-1 border-border bg-card font-semibold"
            >
                <Link :href="postHref">Post as open shift</Link>
            </Button>
            <Button
                v-if="rosterHref"
                as-child
                class="h-auto min-h-11 flex-1 font-semibold"
            >
                <Link :href="rosterHref">Open the roster</Link>
            </Button>
            <Button
                v-else-if="person"
                :disabled="processing"
                @click="$emit('add', person.id)"
                >{{
                    processing ? 'Adding…' : `Add ${person.name} to the draft`
                }}</Button
            >
        </template>
    </HrFormDialog>
</template>

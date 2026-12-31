<script setup lang="ts">
/**
 * Choose several staff (owner's pick A, 31 Dec 2026): the staff in one list by branch, with a search. The tick on a branch
 * takes everyone listed under it; while a search is on, that is only the people found. Roles use the same list (`roleRows`).
 */
import { Check, Minus } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { initials } from '@/lib/hr-ui';

type Person = {
    id: string;
    name: string;
    branch: string;
    position: string | null;
};
const props = withDefaults(
    defineProps<{ staff: Person[]; labelledby: string; noun?: string }>(),
    { noun: 'staff' },
);
const chosen = defineModel<string[]>({ required: true });
const search = ref('');

const groups = computed(() => {
    const words = search.value.trim().toLowerCase();
    const byBranch = new Map<string, Person[]>();

    for (const p of props.staff) {
        if (`${p.name} ${p.position ?? ''}`.toLowerCase().includes(words)) {
            byBranch.set(p.branch, [...(byBranch.get(p.branch) ?? []), p]);
        }
    }

    return [...byBranch]
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([branch, people]) => ({
            branch,
            people,
            on: people.filter((p) => chosen.value.includes(p.id)).length,
        }));
});
const set = (ids: string[], on: boolean) => {
    const rest = chosen.value.filter((id) => !ids.includes(id));

    chosen.value = on ? [...rest, ...ids] : rest;
};
</script>

<template>
    <div class="flex flex-col gap-2.5">
        <Input
            v-model="search"
            type="search"
            :placeholder="`Search ${noun}`"
            :aria-label="`Search ${noun}`"
            @keydown.enter.prevent
        />
        <div
            class="max-h-[320px] overflow-y-auto rounded-[14px] border border-border/70"
            role="group"
            :aria-labelledby="labelledby"
            tabindex="0"
            data-test="staff-picker"
        >
            <section v-for="g in groups" :key="g.branch" :aria-label="g.branch">
                <label
                    class="sticky top-0 z-10 flex min-h-11 cursor-pointer items-center gap-3 bg-muted px-3.5 text-[13px] font-semibold sm:min-h-9"
                >
                    <Checkbox
                        class="data-[state=indeterminate]:border-primary data-[state=indeterminate]:bg-primary data-[state=indeterminate]:text-primary-foreground"
                        :model-value="
                            g.on === 0
                                ? false
                                : g.on === g.people.length || 'indeterminate'
                        "
                        :aria-label="`Everyone in ${g.branch}`"
                        @update:model-value="
                            set(
                                g.people.map((p) => p.id),
                                g.on < g.people.length,
                            )
                        "
                        ><component
                            :is="g.on < g.people.length ? Minus : Check"
                            class="size-3.5"
                    /></Checkbox>
                    {{ g.branch }}
                    <span
                        class="ml-auto text-[12.5px] font-normal text-muted-foreground"
                        >{{ g.on }} of {{ g.people.length }}</span
                    >
                </label>
                <label
                    v-for="p in g.people"
                    :key="p.id"
                    class="flex min-h-12 cursor-pointer items-center gap-3 border-t border-border/50 px-3.5 py-1.5 hover:bg-muted/40"
                >
                    <Checkbox
                        :model-value="chosen.includes(p.id)"
                        :aria-label="p.name"
                        @update:model-value="(v) => set([p.id], v === true)"
                    />
                    <span
                        class="grid size-8 shrink-0 place-items-center rounded-full bg-primary/10 text-[12px] font-semibold text-primary"
                        aria-hidden="true"
                        >{{ initials(p.name) }}</span
                    >
                    <span class="min-w-0"
                        ><b class="block text-[13.5px] font-semibold">{{
                            p.name
                        }}</b
                        ><span
                            v-if="p.position"
                            class="block text-[12px] font-normal text-muted-foreground"
                            >{{ p.position }}</span
                        ></span
                    >
                </label>
            </section>
            <p
                v-if="!groups.length"
                class="px-3.5 py-6 text-center text-[13px] text-muted-foreground"
            >
                No {{ noun }} found.
            </p>
        </div>
    </div>
</template>

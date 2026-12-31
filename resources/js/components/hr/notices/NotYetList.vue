<script setup lang="ts">
// Who has not read a memo or acknowledged an SOP yet: a plain list, no ranking, with branch pills when there is more
// than one branch.
import { computed, ref } from 'vue';
import PolicyTabs from '@/components/hr/policies/PolicyTabs.vue';
import { dots } from '@/lib/hr-ui';

type Person = { name: string; role: string; branch: string | null };
const props = defineProps<{ people: Person[]; label: string; empty: string }>();

const branch = ref('all');
const branchOf = (p: Person) => p.branch ?? 'No branch';
const branches = computed(() => {
    const names = [...new Set(props.people.map(branchOf))].sort();

    return names.length < 2
        ? []
        : [
              { value: 'all', label: 'All', count: props.people.length },
              ...names.map((name) => ({
                  value: name,
                  label: name,
                  count: props.people.filter((p) => branchOf(p) === name)
                      .length,
              })),
          ];
});
const shown = computed(() =>
    branch.value === 'all'
        ? props.people
        : props.people.filter((p) => branchOf(p) === branch.value),
);
</script>

<template>
    <div class="flex flex-col gap-3">
        <p v-if="!people.length" class="text-[13px] text-muted-foreground">
            {{ empty }}
        </p>
        <template v-else>
            <PolicyTabs
                v-if="branches.length"
                v-model="branch"
                :options="branches"
                :label="`${label}, by branch`"
                remember="hr-not-yet"
            />
            <ul class="grid gap-x-6 sm:grid-cols-2" :aria-label="label">
                <li
                    v-for="(p, i) in shown"
                    :key="i"
                    class="flex min-h-11 min-w-0 flex-col justify-center border-b border-border/60 py-1.5"
                >
                    <span class="text-[14px] font-semibold break-words">{{
                        p.name
                    }}</span>
                    <span class="text-[12.5px] text-muted-foreground">{{
                        dots(p.role, p.branch)
                    }}</span>
                </li>
            </ul>
        </template>
    </div>
</template>

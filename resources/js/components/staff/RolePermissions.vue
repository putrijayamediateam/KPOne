<script setup lang="ts">
// One role's permissions: a row per menu, opened one at a time.
import { ChevronDown } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import { MODULE_ORDER, moduleOf, plain, scopeOf } from '@/lib/permission-words';
const props = defineProps<{
    role: { id: number; permissions: string[] };
    authority: string[];
    query?: string;
}>();
const open = ref<string | null>(null);
watch(
    () => props.role.id,
    () => (open.value = null),
);
const q = computed(() => (props.query ?? '').trim().toLowerCase());
const groups = computed(() =>
    MODULE_ORDER.map((title) => ({
        title,
        rows: [...new Set(props.role.permissions)]
            .filter(
                (p) =>
                    moduleOf(p) === title &&
                    (!q.value ||
                        `${plain(p)} ${p}`.toLowerCase().includes(q.value)),
            )
            .sort((a, b) => plain(a).localeCompare(plain(b))),
    })).filter((g) => g.rows.length),
);
</script>
<template>
    <div>
        <p
            v-if="!groups.length"
            class="py-6 text-center text-[14px] text-muted-foreground"
        >
            No permissions found.
        </p>
        <section
            v-for="g in groups"
            :key="g.title"
            class="border-b last:border-b-0"
        >
            <button
                type="button"
                class="flex min-h-12 w-full items-center gap-3 text-left text-[15px] font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                :aria-expanded="Boolean(q) || open === g.title"
                @click="open = open === g.title ? null : g.title"
            >
                <span class="flex-1">{{ g.title }}</span
                ><span
                    class="text-[13px] font-medium text-muted-foreground tabular-nums"
                    >{{ g.rows.length }}</span
                >
                <ChevronDown
                    class="size-4 text-muted-foreground transition-transform"
                    :class="(q || open === g.title) && 'rotate-180'"
                    aria-hidden="true"
                />
            </button>
            <ul v-if="q || open === g.title" class="pb-3">
                <li
                    v-for="p in g.rows"
                    :key="p"
                    :title="p"
                    class="flex min-h-9 items-center justify-between gap-3 text-[14px]"
                >
                    <span
                        >{{ plain(p)
                        }}<span
                            v-if="authority.includes(p)"
                            class="ml-2 rounded-full bg-info-wash px-2 py-0.5 text-[12px] font-semibold text-info"
                            >Authority over staff</span
                        ></span
                    ><span class="shrink-0 text-[13px] text-muted-foreground">{{
                        scopeOf(p)
                    }}</span>
                </li>
            </ul>
        </section>
    </div>
</template>

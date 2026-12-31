<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import RolePermissions from '@/components/staff/RolePermissions.vue';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { OperationalSelect } from '@/components/ui/select';
import { OperationalTabs } from '@/components/ui/tabs';
import { formatRoleLabel } from '@/lib/displayLabels';
import { MODULE_ORDER, moduleOf, plain, scopeOf } from '@/lib/permission-words';

// Settings > User access (owner pick A, 29 Dec 2026): roles on the left, the chosen role on the right, and the full
// comparison on its own tab. Read only.
type Role = { id: number; name: string; permissions: string[] };
const props = defineProps<{
    roles: Role[];
    permissions: string[];
    authorityPermissions?: string[];
    peopleByRole?: Record<string, number>;
}>();
const authority = computed(() => props.authorityPermissions ?? []);
const sorted = computed(() =>
    [...props.roles].sort((a, b) =>
        formatRoleLabel(a.name).localeCompare(formatRoleLabel(b.name)),
    ),
);
const id = ref<number>(
    props.roles.find((r) => r.name === 'director')?.id ?? props.roles[0]?.id,
);
const role = computed(
    () => props.roles.find((r) => r.id === id.value) ?? props.roles[0],
);
const people = (r: Role) => {
    const n = props.peopleByRole?.[r.id];

    return n === undefined ? '' : `${n} ${n === 1 ? 'person' : 'people'}`;
};
const total = (r: Role) => new Set(r.permissions).size;
const hero = computed(() => ({
    label: 'Role',
    value: formatRoleLabel(role.value.name),
    detail: [
        people(role.value),
        `${total(role.value)} permissions`,
        role.value.name === 'director' ? 'assigns every role' : '',
    ]
        .filter(Boolean)
        .join(' · '),
}));
const tab = ref('roles'),
    query = ref(''),
    onlyAuthority = ref(false);
const options = computed(() =>
    sorted.value.map((r) => ({
        value: String(r.id),
        label: formatRoleLabel(r.name),
    })),
);
const picked = computed({
    get: () => String(id.value),
    set: (v: string) => (id.value = Number(v)),
});
const q = computed(() => query.value.trim().toLowerCase());
const rows = computed(() =>
    MODULE_ORDER.map((title) => ({
        title,
        list: [
            ...new Set([
                ...props.permissions,
                ...props.roles.flatMap((r) => r.permissions),
            ]),
        ]
            .filter(
                (p) =>
                    moduleOf(p) === title &&
                    (!onlyAuthority.value || authority.value.includes(p)) &&
                    (!q.value ||
                        `${plain(p)} ${p}`.toLowerCase().includes(q.value)),
            )
            .sort((a, b) => plain(a).localeCompare(plain(b))),
    })).filter((g) => g.list.length),
);
const card = 'rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5';
</script>
<template>
    <Head title="User access" />
    <PageFrame>
        <PageHeader title="User access" />
        <div class="flex flex-wrap items-center gap-3">
            <OperationalTabs
                v-model="tab"
                :tabs="[
                    { value: 'roles', label: 'Roles' },
                    { value: 'compare', label: 'Compare roles' },
                ]"
                label="View"
                variant="pill"
            />
            <button
                v-if="tab === 'compare' && authority.length"
                type="button"
                :aria-pressed="onlyAuthority"
                class="min-h-11 rounded-full px-4 text-[13.5px] font-medium focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9"
                :class="
                    onlyAuthority
                        ? 'bg-info-wash text-info'
                        : 'bg-muted text-muted-foreground'
                "
                @click="onlyAuthority = !onlyAuthority"
            >
                Authority over staff ({{ authority.length }})
            </button>
            <input
                v-model="query"
                type="search"
                aria-label="Search permissions"
                placeholder="Search permissions"
                class="h-11 w-full rounded-[10px] border border-input bg-card px-3 text-[14px] outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 sm:ml-auto sm:w-64 lg:h-9"
            />
        </div>

        <template v-if="tab === 'roles'">
            <div
                class="grid items-start gap-5 lg:grid-cols-[280px_minmax(0,1fr)]"
                data-test="role-access"
            >
                <div class="lg:hidden">
                    <OperationalSelect
                        v-model="picked"
                        label="Role"
                        :options="options"
                    />
                </div>
                <ul :class="card" class="p-2 max-lg:hidden" aria-label="Roles">
                    <li v-for="r in sorted" :key="r.id">
                        <button
                            type="button"
                            :aria-pressed="r.id === id"
                            class="flex min-h-10 w-full items-center justify-between gap-3 rounded-[12px] pr-3 pl-4 text-left text-[14px] hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            :class="r.id === id && 'row-chosen font-semibold'"
                            @click="id = r.id"
                        >
                            <span>{{ formatRoleLabel(r.name) }}</span
                            ><span
                                class="text-[13px] font-normal text-muted-foreground tabular-nums"
                                >{{ people(r) }}</span
                            >
                        </button>
                    </li>
                </ul>
                <section :class="card" class="p-5" :aria-label="hero.value">
                    <ConfirmHero v-bind="hero" class="mb-3" /><RolePermissions
                        :role="role"
                        :authority="authority"
                        :query="query"
                    />
                </section>
            </div>
        </template>
        <section
            v-else
            :class="card"
            class="p-2 sm:p-4"
            data-test="role-compare"
        >
            <div class="p-2 sm:hidden">
                <OperationalSelect
                    v-model="picked"
                    label="Role"
                    :options="options"
                />
            </div>
            <div
                class="max-h-[640px] overflow-auto"
                tabindex="0"
                role="region"
                aria-label="Compare roles"
            >
                <table class="w-full border-collapse text-left">
                    <thead class="sticky top-0 z-10 bg-card">
                        <tr class="border-b">
                            <th
                                scope="col"
                                class="px-2 pb-3 align-bottom text-[13px] font-medium text-muted-foreground"
                            >
                                Permission
                            </th>
                            <th
                                v-for="r in sorted"
                                :key="r.id"
                                scope="col"
                                class="h-40 w-9 px-0 pb-3 align-bottom text-[12.5px]"
                                :class="
                                    r.id === id
                                        ? 'font-semibold text-link'
                                        : 'font-medium text-muted-foreground max-sm:hidden'
                                "
                            >
                                <button
                                    type="button"
                                    class="mx-auto block rotate-180 whitespace-nowrap [writing-mode:vertical-rl]"
                                    @click="id = r.id"
                                >
                                    {{ formatRoleLabel(r.name) }}
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody v-for="g in rows" :key="g.title">
                        <tr>
                            <th
                                :colspan="sorted.length + 1"
                                scope="colgroup"
                                class="px-2 pt-5 pb-1.5 text-[15px] font-semibold"
                            >
                                {{ g.title }}
                            </th>
                        </tr>
                        <tr v-for="p in g.list" :key="p" class="border-b">
                            <th scope="row" class="px-2 py-2 font-normal">
                                <span class="block text-[14px]"
                                    >{{ plain(p) }}
                                    <span class="text-muted-foreground"
                                        >· {{ scopeOf(p) }}</span
                                    ></span
                                ><span
                                    class="block font-mono text-[12px] [overflow-wrap:anywhere] text-muted-foreground"
                                    >{{ p }}</span
                                >
                            </th>
                            <td
                                v-for="r in sorted"
                                :key="r.id"
                                class="text-center"
                                :class="
                                    r.id === id
                                        ? 'bg-info-wash/50'
                                        : 'max-sm:hidden'
                                "
                            >
                                <span
                                    v-if="r.permissions.includes(p)"
                                    class="inline-block size-2.5 rounded-full bg-[#006ae0]"
                                    role="img"
                                    aria-label="Yes"
                                /><span v-else class="sr-only">No</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p
                    v-if="!rows.length"
                    class="py-8 text-center text-[14px] text-muted-foreground"
                >
                    No permissions found.
                </p>
            </div>
        </section>
    </PageFrame>
</template>

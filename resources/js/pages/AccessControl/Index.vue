<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { ChevronDown, KeyRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import StaffAccessTabs from '@/components/staff/StaffAccessTabs.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { formatRoleLabel } from '@/lib/displayLabels';

defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'User Access Management', href: '/access-control' },
        ],
    },
});
const props = defineProps<{
    roles: Array<{ id: number; name: string; permissions: string[] }>;
    permissions: string[];
    authorityPermissions?: string[];
    peopleByRole?: Record<string, number>;
}>();

// Stage 3: the demo's role list plus a role-by-permission matrix. Everything is computed in the browser from the
// roles the page already receives; nothing here edits access.
const selectedId = ref<number | null>(null);
const query = ref('');
const activeId = computed(() => selectedId.value ?? props.roles[0]?.id ?? null);

const initials = (name: string) => {
    const words = formatRoleLabel(name).match(/[A-Za-z0-9]+/g) ?? [];

    if (words.length === 1 && words[0].length <= 3) {
        return words[0].toUpperCase();
    }

    return words
        .map((word) => word.charAt(0).toUpperCase())
        .join('')
        .slice(0, 3);
};

const heldBy = computed(() =>
    props.roles.map((role) => new Set(role.permissions)),
);
// A permission listed twice inside one role stays listed twice (the catalogue snapshot has one such entry), so the
// matrix shows exactly what the roles hold and never hides a data quirk.
const matrixPermissions = computed(() => {
    const copies = new Map<string, number>();

    for (const role of props.roles) {
        const own = new Map<string, number>();

        for (const permission of role.permissions) {
            own.set(permission, (own.get(permission) ?? 0) + 1);
        }

        for (const [permission, count] of own) {
            copies.set(
                permission,
                Math.max(copies.get(permission) ?? 0, count),
            );
        }
    }

    const needle = query.value.trim().toLowerCase();

    return [...copies.entries()]
        .filter(([name]) => !needle || name.toLowerCase().includes(needle))
        .sort(([a], [b]) => a.localeCompare(b))
        .flatMap(([name, count]) => Array.from({ length: count }, () => name));
});
const peopleOf = (roleId: number) => props.peopleByRole?.[roleId];
const authority = computed(() => props.authorityPermissions ?? []);
const showAuthority = ref(false);
const heldByRoles = (permission: string) =>
    props.roles
        .filter((role) => role.permissions.includes(permission))
        .map((role) => formatRoleLabel(role.name));
const activeRole = computed(
    () => props.roles.find((role) => role.id === activeId.value) ?? null,
);
// The selected role in numbers only: how many permissions it holds in each area (names stay in the matrix).
const activeAreas = computed(() => {
    const counts = new Map<string, number>();

    for (const name of new Set(activeRole.value?.permissions ?? [])) {
        const key = name.split('.')[0] ?? name;
        counts.set(key, (counts.get(key) ?? 0) + 1);
    }

    return [...counts.entries()]
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([key, count]) => ({
            title: groupTitle(key),
            count,
        }));
});
// Sentence case with the short names kept in capitals ("AI agents", "HR"), since the headings are no longer uppercased.
const ACRONYMS = new Set(['hr', 'qr', 'tv', 'mc', 'sop', 'ai', 'otc', 'rfq']);
const groupTitle = (key: string) =>
    key
        .split('_')
        .map((word) => (ACRONYMS.has(word) ? word.toUpperCase() : word))
        .join(' ')
        .replace(/^./, (c) => c.toUpperCase());

const groups = computed(() => {
    const byGroup = new Map<string, string[]>();

    for (const name of matrixPermissions.value) {
        const key = name.split('.')[0] ?? name;
        byGroup.set(key, [...(byGroup.get(key) ?? []), name]);
    }

    return [...byGroup.entries()].map(([key, rows]) => ({
        title: groupTitle(key),
        rows,
    }));
});
</script>

<template>
    <Head title="Staff & access" />
    <PageFrame>
        <!-- Page review 144 (owner, 9 Dec 2026, layout B): the Staff & access hub. The counts and the role chips share one
             blue panel; the chosen role and the matrix sit below. Look only: nothing here edits access. -->
        <!-- No description in the header, so the tabs sit at the same height on all four Staff & access pages. -->
        <PageHeader title="Staff & access" />
        <StaffAccessTabs current="access" />
        <div class="flex flex-col gap-4">
            <section
                class="grid min-w-0 gap-3 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.24),rgba(10,132,255,0.08))]"
                aria-label="Configured roles"
                data-test="access-roles"
            >
                <p class="text-[13px] text-muted-foreground">
                    Roles group permissions; permission scope remains explicit.
                </p>
                <div class="grid grid-cols-2 gap-2 lg:grid-cols-4 lg:gap-3">
                    <div
                        class="flex items-baseline gap-2 rounded-xl bg-card/70 px-4 py-3"
                    >
                        <span class="text-[13px] text-muted-foreground"
                            >Configured roles</span
                        >
                        <span
                            class="order-first text-xl font-semibold tabular-nums"
                            >{{ roles.length }}</span
                        >
                    </div>
                    <div
                        class="flex items-baseline gap-2 rounded-xl bg-card/70 px-4 py-3"
                    >
                        <span class="text-[13px] text-muted-foreground"
                            >Explicit permissions</span
                        >
                        <span
                            class="order-first text-xl font-semibold tabular-nums"
                            >{{ permissions.length }}</span
                        >
                    </div>
                    <div
                        class="col-span-2 flex items-baseline gap-2 rounded-xl bg-card/70 px-4 py-3 lg:col-span-1"
                    >
                        <span class="text-xl font-semibold">Director</span>
                        <span class="text-[13px] text-muted-foreground"
                            >only one who assigns every role</span
                        >
                    </div>
                    <button
                        v-if="authority.length"
                        type="button"
                        class="col-span-2 flex items-center gap-2 rounded-xl bg-card/70 px-4 py-3 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:col-span-1"
                        :aria-expanded="showAuthority"
                        aria-controls="access-authority-panel"
                        @click="showAuthority = !showAuthority"
                    >
                        <span class="text-xl font-semibold tabular-nums">{{
                            authority.length
                        }}</span>
                        <span class="flex-1 text-[13px] text-muted-foreground"
                            >grant authority over people</span
                        >
                        <ChevronDown
                            class="size-4 flex-none text-muted-foreground transition-transform"
                            :class="showAuthority ? 'rotate-180' : ''"
                            aria-hidden="true"
                        />
                    </button>
                </div>
                <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                    <button
                        v-for="role in roles"
                        :key="role.id"
                        type="button"
                        :aria-pressed="role.id === activeId"
                        class="flex min-h-11 w-full items-center gap-2.5 rounded-[14px] py-1.5 pr-2.5 pl-4 text-left transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                        :class="
                            role.id === activeId ? 'row-chosen' : 'bg-card/70'
                        "
                        @click="selectedId = role.id"
                    >
                        <span
                            class="flex size-7 flex-none items-center justify-center rounded-[9px] bg-info-wash text-[12px] font-bold text-info"
                            aria-hidden="true"
                            >{{ initials(role.name) }}</span
                        >
                        <span class="min-w-0 flex-1">
                            <span
                                class="flex items-center gap-1.5 text-[14px]"
                                :class="
                                    role.id === activeId
                                        ? 'font-semibold'
                                        : 'font-medium'
                                "
                            >
                                <KeyRound
                                    class="size-3.5 flex-none text-accent-blue"
                                    aria-hidden="true"
                                />{{ formatRoleLabel(role.name) }}
                            </span>
                            <span
                                class="block text-[12.5px] text-muted-foreground tabular-nums"
                            >
                                {{ role.permissions.length }}
                                {{
                                    role.permissions.length === 1
                                        ? 'permission'
                                        : 'permissions'
                                }}<template
                                    v-if="peopleOf(role.id) !== undefined"
                                >
                                    · {{ peopleOf(role.id) }}
                                    {{
                                        peopleOf(role.id) === 1
                                            ? 'person'
                                            : 'people'
                                    }}</template
                                >
                            </span>
                        </span>
                    </button>
                </div>
            </section>

            <div class="flex min-w-0 flex-col gap-4">
                <Card
                    v-if="authority.length && showAuthority"
                    class="min-w-0 gap-0 p-0"
                    data-test="access-authority"
                >
                    <div class="px-5 py-3">
                        <span class="block text-[15px] font-semibold"
                            >Permissions that grant authority over people</span
                        >
                        <span class="block text-[12.5px] text-muted-foreground"
                            >The declared set used to decide who may manage
                            whom</span
                        >
                    </div>
                    <ul id="access-authority-panel" class="border-t">
                        <li
                            v-for="permission in authority"
                            :key="permission"
                            class="flex flex-col gap-1 border-b px-5 py-3 last:border-b-0 sm:flex-row sm:items-center sm:gap-4"
                        >
                            <span
                                class="min-w-0 flex-1 font-mono text-[13px] [overflow-wrap:anywhere]"
                                >{{ permission }}</span
                            >
                            <span
                                class="text-[12.5px] text-muted-foreground sm:max-w-[45%] sm:text-right"
                                >{{
                                    heldByRoles(permission).join(', ') ||
                                    'No role holds it'
                                }}</span
                            >
                            <span
                                class="inline-flex w-fit items-center rounded-lg bg-info-wash px-2 py-0.5 text-[12.5px] font-semibold text-info"
                                ><span
                                    class="mr-1.5 size-1.5 rounded-full bg-current"
                                    aria-hidden="true"
                                ></span
                                >Authority</span
                            >
                        </li>
                    </ul>
                </Card>

                <Card
                    v-if="activeRole"
                    class="min-w-0 gap-2 px-5 py-4"
                    data-test="access-role-detail"
                >
                    <div class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <h2 class="text-[17px] font-semibold">
                            {{ formatRoleLabel(activeRole.name) }}
                        </h2>
                        <span
                            class="text-[12.5px] text-muted-foreground tabular-nums"
                            >{{
                                activeRole.permissions.length
                            }}
                            permissions<template
                                v-if="peopleOf(activeRole.id) !== undefined"
                            >
                                · {{ peopleOf(activeRole.id) }}
                                {{
                                    peopleOf(activeRole.id) === 1
                                        ? 'person'
                                        : 'people'
                                }}</template
                            ></span
                        >
                    </div>
                    <ul class="flex flex-wrap gap-2">
                        <li
                            v-for="area in activeAreas"
                            :key="area.title"
                            class="inline-flex items-center gap-2 rounded-[12px] bg-card-quiet px-3 py-1.5 text-[13px]"
                        >
                            {{ area.title }}
                            <span
                                class="font-semibold text-foreground tabular-nums"
                                >{{ area.count }}</span
                            >
                        </li>
                    </ul>
                </Card>

                <Card class="min-w-0" data-test="access-matrix">
                    <CardHeader
                        ><CardTitle class="text-[17px]"
                            >Role permission matrix</CardTitle
                        ><CardDescription
                            >Technical administration is intentionally separate
                            from future clinical-content
                            access.</CardDescription
                        ></CardHeader
                    >
                    <CardContent class="flex min-w-0 flex-col gap-3 p-0">
                        <div class="px-4 sm:px-5">
                            <label class="block">
                                <span class="sr-only">Search permissions</span>
                                <input
                                    v-model="query"
                                    type="search"
                                    placeholder="Search permissions"
                                    class="h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 text-sm outline-none focus:border-ring focus:ring-2 focus:ring-ring/20 sm:max-w-xs lg:h-9"
                                />
                            </label>
                            <p
                                v-if="activeRole"
                                class="mt-2 text-right text-[12.5px] text-muted-foreground"
                            >
                                Highlighted column:
                                {{ formatRoleLabel(activeRole.name) }} ·
                                {{ activeRole.permissions.length }} permissions
                            </p>
                            <!-- Page review 144 (coordinator, 9 Dec 2026): on a phone the matrix shows the chosen role's
                                 column only, so it fits; choose another role above to see its column. -->
                            <p
                                class="mt-1 text-right text-[12.5px] text-muted-foreground sm:hidden"
                            >
                                Choose another role above to see its column.
                            </p>
                        </div>
                        <div class="relative border-t">
                            <div
                                class="max-h-[620px] overflow-auto"
                                tabindex="0"
                                role="region"
                                aria-label="Role permission matrix"
                            >
                                <table class="w-full border-collapse text-left">
                                    <thead class="sticky top-0 z-10 bg-card">
                                        <tr>
                                            <th
                                                scope="col"
                                                class="bg-card px-4 py-2 text-[12.5px] font-semibold text-muted-foreground sm:px-5"
                                            >
                                                Permission
                                            </th>
                                            <th
                                                v-for="role in roles"
                                                :key="role.id"
                                                scope="col"
                                                :title="
                                                    formatRoleLabel(role.name)
                                                "
                                                class="w-11 px-0 py-2 text-center text-[12.5px] font-semibold"
                                                :class="
                                                    role.id === activeId
                                                        ? 'bg-card-quiet text-foreground'
                                                        : 'text-muted-foreground max-sm:hidden'
                                                "
                                            >
                                                {{ initials(role.name) }}
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <template
                                            v-for="group in groups"
                                            :key="group.title"
                                        >
                                            <tr>
                                                <th
                                                    :colspan="roles.length + 1"
                                                    scope="colgroup"
                                                    class="bg-card px-4 pt-4 pb-1.5 text-left text-[14px] font-semibold text-foreground sm:px-5"
                                                >
                                                    {{ group.title }}
                                                </th>
                                            </tr>
                                            <tr
                                                v-for="(
                                                    name, rowIndex
                                                ) in group.rows"
                                                :key="`${name}-${rowIndex}`"
                                                class="border-b"
                                            >
                                                <th
                                                    scope="row"
                                                    class="px-4 py-2 font-mono text-[13px] font-normal text-foreground sm:px-5"
                                                >
                                                    <span
                                                        class="block [overflow-wrap:anywhere] sm:min-w-60"
                                                        >{{ name }}</span
                                                    >
                                                </th>
                                                <td
                                                    v-for="(
                                                        role, index
                                                    ) in roles"
                                                    :key="role.id"
                                                    class="h-10 text-center"
                                                    :class="
                                                        role.id === activeId
                                                            ? 'bg-card-quiet'
                                                            : 'max-sm:hidden'
                                                    "
                                                >
                                                    <span
                                                        v-if="
                                                            heldBy[index]?.has(
                                                                name,
                                                            )
                                                        "
                                                        class="inline-block size-2.5 rounded-full"
                                                        :class="
                                                            role.id === activeId
                                                                ? 'bg-primary'
                                                                : 'bg-foreground'
                                                        "
                                                        role="img"
                                                        aria-label="Holds this permission"
                                                    ></span>
                                                    <span
                                                        v-else
                                                        class="inline-block size-2.5 rounded-full border border-input"
                                                        role="img"
                                                        aria-label="Does not hold this permission"
                                                    ></span>
                                                </td>
                                            </tr>
                                        </template>
                                    </tbody>
                                </table>
                                <p
                                    v-if="groups.length === 0"
                                    class="px-5 py-8 text-center text-[13px] text-muted-foreground"
                                >
                                    No permissions match.
                                </p>
                            </div>
                        </div>
                        <p
                            class="px-4 pb-4 text-[12.5px] text-muted-foreground sm:px-5"
                        >
                            A filled dot means the role holds the permission.
                        </p>
                    </CardContent>
                </Card>
            </div>
        </div>
    </PageFrame>
</template>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { KeyRound } from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { PageFrame } from '@/components/ui/page-frame';
import { formatRoleLabel } from '@/lib/displayLabels';

defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Access Control', href: '/access-control' }],
    },
});
const props = defineProps<{
    roles: Array<{ id: number; name: string; permissions: string[] }>;
    permissions: string[];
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
const groups = computed(() => {
    const byGroup = new Map<string, string[]>();

    for (const name of matrixPermissions.value) {
        const key = name.split('.')[0] ?? name;
        byGroup.set(key, [...(byGroup.get(key) ?? []), name]);
    }

    return [...byGroup.entries()].map(([key, rows]) => ({
        title: key.replace(/_/g, ' ').replace(/^./, (c) => c.toUpperCase()),
        rows,
    }));
});
</script>

<template>
    <Head title="Access Control" />
    <PageFrame>
        <header class="min-w-0 space-y-1">
            <h1
                class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
            >
                Access Control
            </h1>
            <p class="text-[13px] text-muted-foreground">
                Roles group permissions; permission scope remains explicit.
            </p>
        </header>

        <div class="grid items-start gap-4 lg:grid-cols-[300px_minmax(0,1fr)]">
            <Card class="min-w-0 gap-1 px-3 py-4" data-test="access-roles">
                <div
                    class="flex items-center justify-between px-2 pb-2.5"
                    data-test="access-roles-heading"
                >
                    <h2 class="text-[17px] font-semibold tracking-[-0.01em]">
                        Configured roles
                    </h2>
                    <span
                        class="text-[12.5px] text-muted-foreground tabular-nums"
                        >{{ roles.length }}</span
                    >
                </div>
                <button
                    v-for="role in roles"
                    :key="role.id"
                    type="button"
                    :aria-pressed="role.id === activeId"
                    class="flex min-h-11 w-full items-center gap-2.5 rounded-[14px] px-2.5 py-1.5 text-left transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    :class="role.id === activeId ? 'bg-primary/8' : ''"
                    @click="selectedId = role.id"
                >
                    <span
                        class="flex size-7 flex-none items-center justify-center rounded-[9px] bg-info-wash text-[12px] font-bold text-info"
                        aria-hidden="true"
                        >{{ initials(role.name) }}</span
                    >
                    <span class="min-w-0 flex-1">
                        <span
                            class="flex items-center gap-1.5 text-[14px] font-medium"
                        >
                            <KeyRound
                                class="size-3.5 flex-none text-accent-blue"
                                aria-hidden="true"
                            />{{ formatRoleLabel(role.name) }}
                        </span>
                        <span
                            class="block text-[12.5px] text-muted-foreground tabular-nums"
                        >
                            {{ role.permissions.length }} permissions
                        </span>
                    </span>
                </button>
            </Card>

            <div class="flex min-w-0 flex-col gap-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <Card class="gap-1 px-5 py-4"
                        ><CardHeader class="gap-1 px-0"
                            ><CardDescription>Configured roles</CardDescription
                            ><CardTitle
                                class="text-[28px] font-bold tabular-nums"
                                >{{ roles.length }}</CardTitle
                            ></CardHeader
                        ></Card
                    ><Card class="gap-1 px-5 py-4"
                        ><CardHeader class="gap-1 px-0"
                            ><CardDescription
                                >Explicit permissions</CardDescription
                            ><CardTitle
                                class="text-[28px] font-bold tabular-nums"
                                >{{ permissions.length }}</CardTitle
                            ></CardHeader
                        ></Card
                    >
                </div>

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
                        </div>
                        <div
                            class="max-h-[620px] overflow-auto border-t"
                            tabindex="0"
                            role="region"
                            aria-label="Role permission matrix"
                        >
                            <table
                                class="w-full min-w-max border-collapse text-left"
                            >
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
                                            :title="formatRoleLabel(role.name)"
                                            class="w-11 px-0 py-2 text-center text-[12.5px] font-semibold"
                                            :class="
                                                role.id === activeId
                                                    ? 'bg-card-quiet text-foreground'
                                                    : 'text-muted-foreground'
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
                                                class="bg-card-quiet px-4 pt-3 pb-1.5 text-left text-[12.5px] font-semibold text-muted-foreground sm:px-5"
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
                                                class="min-w-60 px-4 py-2 font-mono text-[13px] font-normal text-foreground sm:px-5"
                                            >
                                                {{ name }}
                                            </th>
                                            <td
                                                v-for="(role, index) in roles"
                                                :key="role.id"
                                                class="h-10 text-center"
                                                :class="
                                                    role.id === activeId
                                                        ? 'bg-card-quiet'
                                                        : ''
                                                "
                                            >
                                                <span
                                                    v-if="
                                                        heldBy[index]?.has(name)
                                                    "
                                                    class="inline-block size-3 rounded-full bg-primary"
                                                    role="img"
                                                    aria-label="Holds this permission"
                                                ></span>
                                                <span
                                                    v-else
                                                    class="inline-block size-3 rounded-full border border-input"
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

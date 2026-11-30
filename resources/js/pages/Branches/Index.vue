<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { Clock3, MapPin } from '@lucide/vue';
import { computed, ref } from 'vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { StatusBadge } from '@/components/ui/status';
import { formatRoleLabel } from '@/lib/displayLabels';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Branches', href: '/branches' }] },
});

const props = defineProps<{
    branches: Array<{
        id: number;
        code: string;
        name: string;
        timezone: string;
        isActive: boolean;
    }>;
    selectedBranchId: number | null;
    // Stage 3: read-only detail per branch. A block is null when the person lacks the permission that guards it.
    details?: Record<
        number,
        {
            rooms: Array<{ id: number; name: string; kind: string }> | null;
            staffCounts: Array<{ role: string; count: number }> | null;
            contact: {
                address: string | null;
                phone: string | null;
                email: string | null;
            } | null;
            readiness: {
                status: 'ready' | 'needs_footer' | 'letters_blocked';
                missing: string[];
                blockedLetters: string[];
                hasFooter: boolean;
            } | null;
        }
    >;
    links?: { businessDetails: boolean; report: boolean };
}>();

// Stage 3: a list on the left, the chosen branch's details in the middle. Choosing only changes what is shown.
const pickedId = ref<number | null>(
    props.selectedBranchId ?? props.branches[0]?.id ?? null,
);
const current = computed(
    () =>
        props.branches.find((branch) => branch.id === pickedId.value) ??
        props.branches[0] ??
        null,
);
// The demo's "Where each thing is changed": only the pages this person may open (the shared navigation flags).
const nav = computed(
    () =>
        (usePage().props.workspace?.navigation ?? {}) as Record<
            string,
            boolean | undefined
        >,
);
const changeLinks = computed(() =>
    [
        {
            show: nav.value.businessDetails,
            title: 'Name, address, phones, footer',
            note: 'Business details',
            href: '/business-details',
        },
        {
            show: nav.value.queueDisplay,
            title: 'Rooms, posters, call mode',
            note: 'Waiting-room TV',
            href: '/queue-display-settings',
        },
        {
            show: nav.value.staff,
            title: 'Who works here',
            note: 'Staff page · branch assignments',
            href: '/staff',
        },
        {
            show: nav.value.publicCheckInLinks,
            title: 'QR check-in link',
            note: 'QR check-in · rotate or revoke',
            href: '/public-checkin-links',
        },
    ].filter((row) => row.show),
);
const initial = (name: string) => name.trim().charAt(0).toUpperCase();
const detail = computed(() =>
    current.value ? (props.details?.[current.value.id] ?? null) : null,
);
const kindLabel: Record<string, string> = {
    consultation: 'Consultation',
    dispensary: 'Dispensary',
    treatment: 'Treatment',
};
const readinessText = computed(() => {
    const row = detail.value?.readiness;

    if (!row) {
        return '';
    }

    if (row.status === 'letters_blocked') {
        return `Letters blocked: ${row.blockedLetters.join(', ')}`;
    }

    return row.status === 'needs_footer'
        ? 'Needs footer'
        : 'Letterhead and footer are set';
});
const branchName = computed(
    () => usePage().props.branchContext?.active?.name ?? null,
);
</script>

<template>
    <Head title="Branches" />
    <PageFrame>
        <header class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0 space-y-1">
                <h1
                    class="text-[26px] font-semibold tracking-[-0.02em] text-foreground lg:text-[30px]"
                >
                    Branches
                </h1>
                <p class="text-[13px] text-muted-foreground">
                    Locations available within your current permission scope.
                </p>
                <p
                    v-if="branchName"
                    class="text-[12.5px] text-muted-foreground"
                    data-test="page-branch"
                >
                    {{ branchName }}
                </p>
            </div>
            <Button v-if="links?.businessDetails" as-child>
                <Link href="/business-details">Edit in Business details</Link>
            </Button>
        </header>
        <div
            class="grid items-start gap-4 lg:grid-cols-[280px_minmax(0,1fr)] xl:grid-cols-[280px_minmax(0,1fr)_300px]"
            data-test="branches-workspace"
        >
            <aside
                class="flex min-w-0 flex-col gap-0.5 rounded-[14px] bg-card p-3 shadow-card"
                aria-label="Branches"
            >
                <h2
                    class="px-2 pb-2.5 text-[17px] font-semibold tracking-[-0.01em]"
                >
                    Branches
                </h2>
                <button
                    v-for="branch in branches"
                    :key="branch.id"
                    type="button"
                    :aria-pressed="current?.id === branch.id"
                    class="flex min-h-11 w-full items-center gap-3 rounded-[12px] px-2 py-2 text-left transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-pressed:bg-muted"
                    @click="pickedId = branch.id"
                >
                    <span
                        class="flex size-9 flex-none items-center justify-center rounded-[10px] bg-muted text-[13px] font-semibold"
                        aria-hidden="true"
                        >{{ initial(branch.name) }}</span
                    >
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">{{
                            branch.name
                        }}</span>
                        <span
                            class="block truncate text-[12.5px] text-muted-foreground"
                            >{{ branch.code }} · {{ branch.timezone }}</span
                        >
                    </span>
                    <StatusBadge
                        :status="branch.isActive ? 'active' : 'inactive'"
                        :tone="branch.isActive ? 'success' : 'danger'"
                        :label="branch.isActive ? 'Active' : 'Inactive'"
                    />
                </button>
                <p class="px-2 pt-2 text-[12.5px] text-muted-foreground">
                    One organisation, {{ branches.length }}
                    {{ branches.length === 1 ? 'branch' : 'branches' }}. A
                    branch is never deleted.
                </p>
            </aside>

            <main v-if="current" class="flex min-w-0 flex-col gap-3.5">
                <section
                    class="flex flex-col gap-4 rounded-[14px] bg-card p-4 shadow-card sm:p-5"
                    :aria-label="current.name"
                >
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2
                            class="text-[22px] font-semibold tracking-[-0.02em]"
                        >
                            {{ current.name }}
                        </h2>
                        <StatusBadge
                            :status="current.isActive ? 'active' : 'inactive'"
                            :tone="current.isActive ? 'success' : 'danger'"
                            :label="current.isActive ? 'Active' : 'Inactive'"
                        />
                    </div>
                    <div
                        class="grid gap-2.5 sm:grid-cols-[repeat(auto-fit,minmax(180px,1fr))]"
                    >
                        <div class="min-w-0 rounded-[12px] bg-card-quiet p-3.5">
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >Code</span
                            >
                            <span
                                class="font-medium [overflow-wrap:anywhere]"
                                >{{ current.code }}</span
                            >
                        </div>
                        <div class="min-w-0 rounded-[12px] bg-card-quiet p-3.5">
                            <span
                                class="flex items-center gap-1.5 text-[12.5px] text-muted-foreground"
                                ><Clock3 class="size-3.5" aria-hidden="true" />
                                Time zone</span
                            >
                            <span
                                class="font-medium [overflow-wrap:anywhere]"
                                >{{ current.timezone }}</span
                            >
                        </div>
                        <div class="min-w-0 rounded-[12px] bg-card-quiet p-3.5">
                            <span
                                class="flex items-center gap-1.5 text-[12.5px] text-muted-foreground"
                                ><MapPin class="size-3.5" aria-hidden="true" />
                                Location</span
                            >
                            <span class="font-medium"
                                >Klinik Putrijaya branch</span
                            >
                        </div>
                        <div
                            v-if="detail?.contact?.address"
                            class="min-w-0 rounded-[12px] bg-card-quiet p-3.5"
                        >
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >Address</span
                            >
                            <span
                                class="font-medium [overflow-wrap:anywhere]"
                                >{{ detail.contact.address }}</span
                            >
                        </div>
                        <div
                            v-if="detail?.contact?.phone"
                            class="min-w-0 rounded-[12px] bg-card-quiet p-3.5"
                        >
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >Phone</span
                            >
                            <span
                                class="font-medium [overflow-wrap:anywhere] tabular-nums"
                                >{{ detail.contact.phone }}</span
                            >
                        </div>
                        <div
                            v-if="detail?.contact?.email"
                            class="min-w-0 rounded-[12px] bg-card-quiet p-3.5"
                        >
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >Email</span
                            >
                            <span
                                class="font-medium [overflow-wrap:break-word]"
                                :title="detail.contact.email"
                                >{{ detail.contact.email.split('@')[0]
                                }}<wbr />@{{
                                    detail.contact.email.split('@')[1] ?? ''
                                }}</span
                            >
                        </div>
                    </div>
                    <Link
                        :href="`/branches/${current.id}`"
                        class="inline-flex min-h-11 items-center self-start font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9"
                        >View authorised branch →</Link
                    >
                </section>
                <section
                    v-if="detail?.rooms"
                    class="flex flex-col gap-0.5 rounded-[14px] bg-card p-4 shadow-card"
                    aria-label="Rooms"
                    data-test="branch-rooms"
                >
                    <div
                        class="mb-2 flex flex-wrap items-center gap-2.5 px-1.5"
                    >
                        <h2 class="text-[15px] font-semibold">Rooms</h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >Used by the waiting-room TV and Call In</span
                        >
                    </div>
                    <p
                        v-if="detail.rooms.length === 0"
                        class="px-1.5 py-3 text-sm text-muted-foreground"
                    >
                        No rooms are set up for this branch.
                    </p>
                    <ul v-else class="flex flex-col">
                        <li
                            v-for="room in detail.rooms"
                            :key="room.id"
                            class="flex min-h-11 items-center gap-3 border-b px-1.5 py-1 last:border-b-0"
                        >
                            <span class="min-w-0 flex-1 font-medium">{{
                                room.name
                            }}</span>
                            <span class="text-[12.5px] text-muted-foreground">{{
                                kindLabel[room.kind] ?? room.kind
                            }}</span>
                        </li>
                    </ul>
                </section>
                <section
                    v-if="detail?.staffCounts"
                    class="flex flex-col gap-2 rounded-[14px] bg-card p-4 shadow-card"
                    aria-label="Staff assigned today"
                    data-test="branch-staff-counts"
                >
                    <h2 class="px-1.5 text-[15px] font-semibold">
                        Staff assigned today
                    </h2>
                    <p
                        v-if="detail.staffCounts.length === 0"
                        class="px-1.5 text-sm text-muted-foreground"
                    >
                        No staff are assigned to this branch today.
                    </p>
                    <div v-else class="flex flex-wrap gap-2.5 px-1.5">
                        <div
                            v-for="row in detail.staffCounts"
                            :key="row.role"
                            class="min-w-[120px] flex-1 rounded-[12px] bg-card-quiet p-3.5"
                        >
                            <span
                                class="block text-lg font-semibold tabular-nums"
                                >{{ row.count }}</span
                            >
                            <span class="text-[12.5px] text-muted-foreground">{{
                                formatRoleLabel(row.role)
                            }}</span>
                        </div>
                    </div>
                    <span class="px-1.5 text-[12.5px] text-muted-foreground"
                        >Counts of effective branch assignments by role.</span
                    >
                </section>
            </main>
            <aside
                v-if="current"
                class="flex min-w-0 flex-col gap-3.5 lg:col-span-2 xl:col-span-1"
            >
                <section
                    v-if="changeLinks.length"
                    class="flex flex-col gap-1 rounded-[14px] bg-card p-4 shadow-card"
                    aria-label="Where each thing is changed"
                    data-test="branch-where-changed"
                >
                    <h2 class="mb-1 text-[17px] font-semibold">
                        Where each thing is changed
                    </h2>
                    <Link
                        v-for="row in changeLinks"
                        :key="row.href"
                        :href="row.href"
                        class="flex min-h-12 items-center gap-2 border-b py-2 last:border-b-0 focus-visible:outline-2 focus-visible:outline-ring"
                    >
                        <span class="min-w-0 flex-1">
                            <span class="block text-sm font-medium">{{
                                row.title
                            }}</span>
                            <span class="text-[12.5px] text-muted-foreground">{{
                                row.note
                            }}</span>
                        </span>
                        <span class="text-muted-foreground" aria-hidden="true"
                            >›</span
                        >
                    </Link>
                </section>
                <section
                    class="flex flex-col gap-2 rounded-[14px] bg-card p-4 shadow-card"
                    aria-label="Document readiness"
                    data-test="branch-readiness"
                >
                    <h2 class="text-[15px] font-semibold">
                        Document readiness
                    </h2>
                    <StatusBadge
                        v-if="detail?.readiness"
                        :status="detail.readiness.status"
                        :tone="
                            detail.readiness.status === 'ready'
                                ? 'success'
                                : detail.readiness.status === 'needs_footer'
                                  ? 'warning'
                                  : 'danger'
                        "
                        :label="readinessText"
                        class="self-start"
                    />
                    <p
                        v-if="detail?.readiness?.missing.length"
                        class="text-[13px] text-muted-foreground"
                    >
                        Missing: {{ detail.readiness.missing.join(', ') }}
                    </p>
                    <Button
                        v-if="links?.report"
                        variant="outline"
                        class="self-start"
                        as-child
                    >
                        <Link href="/insights/today">Open branch report</Link>
                    </Button>
                </section>
            </aside>
        </div>
    </PageFrame>
</template>

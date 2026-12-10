<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ChevronRight, Mail, MapPin, Phone } from '@lucide/vue';
import { computed, ref } from 'vue';
import StaffAccessTabs from '@/components/staff/StaffAccessTabs.vue';
import { Button } from '@/components/ui/button';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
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
const hasContact = computed(() => {
    const contact = detail.value?.contact;

    return !!(contact?.address || contact?.phone || contact?.email);
});

// Page review 143 (owner, 9 Dec 2026, layout A): Rooms and Staff today are pill tabs with solid blue counts.
const staffTotal = computed(() =>
    (detail.value?.staffCounts ?? []).reduce((sum, row) => sum + row.count, 0),
);
const sectionTabs = computed(() => [
    ...(detail.value?.rooms
        ? [
              {
                  value: 'rooms',
                  label: 'Rooms',
                  count: detail.value.rooms.length,
              },
          ]
        : []),
    ...(detail.value?.staffCounts
        ? [{ value: 'staff', label: 'Staff today', count: staffTotal.value }]
        : []),
]);
const pickedSection = ref('rooms');
const section = computed({
    get: () =>
        sectionTabs.value.some((tab) => tab.value === pickedSection.value)
            ? pickedSection.value
            : (sectionTabs.value[0]?.value ?? ''),
    set: (value: string) => (pickedSection.value = value),
});
const showPanel = ref(true);
const hasHelpfulInfo = computed(
    () =>
        current.value !== null &&
        (changeLinks.value.length > 0 ||
            !!detail.value?.readiness ||
            !!props.links?.report),
);
</script>

<template>
    <Head title="Staff & access" />
    <PageFrame>
        <!-- Page review 143 (owner, 9 Dec 2026, layout A): Branches is a tab of the Staff & access hub, laid out like
             Staff. The branch shows under the title (PageHeader); the helpful info column can be hidden. -->
        <!-- No header description: the Staff & access tab bar sits at the same height on all four tab pages. -->
        <PageHeader title="Staff & access">
            <template v-if="links?.businessDetails" #actions>
                <Button as-child>
                    <Link href="/business-details"
                        >Edit in Business details</Link
                    >
                </Button>
            </template>
        </PageHeader>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <StaffAccessTabs current="branches" />
            <Button
                v-if="hasHelpfulInfo"
                type="button"
                variant="ghost"
                class="rounded-full bg-muted px-4 text-[13px] max-xl:hidden"
                :aria-expanded="showPanel ? 'true' : 'false'"
                aria-controls="branch-helpful-info"
                data-test="branch-helpful-toggle"
                @click="showPanel = !showPanel"
                >{{
                    showPanel ? 'Hide helpful info' : 'Show helpful info'
                }}</Button
            >
        </div>
        <div
            class="grid min-w-0 items-start gap-5 lg:grid-cols-[minmax(240px,300px)_minmax(0,1fr)]"
            :class="
                hasHelpfulInfo && showPanel
                    ? 'xl:grid-cols-[minmax(240px,280px)_minmax(0,1fr)_minmax(250px,290px)] 2xl:grid-cols-[minmax(260px,320px)_minmax(0,1fr)_minmax(270px,320px)]'
                    : ''
            "
            data-test="branches-workspace"
        >
            <section
                class="flex min-w-0 flex-col gap-1 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
                aria-labelledby="branch-list-title"
            >
                <div class="flex items-baseline justify-between gap-3 pb-2">
                    <h2
                        id="branch-list-title"
                        class="text-[17px] font-semibold tracking-[-0.01em]"
                    >
                        Branches
                    </h2>
                    <span class="text-[13px] text-muted-foreground tabular-nums"
                        >{{ branches.length }} in all</span
                    >
                </div>
                <p class="-mt-1 pb-2 text-[12.5px] text-muted-foreground">
                    Locations available within your current permission scope.
                </p>
                <ul class="flex flex-col gap-1">
                    <li v-for="branch in branches" :key="branch.id">
                        <button
                            type="button"
                            :aria-pressed="current?.id === branch.id"
                            class="flex min-h-14 w-full items-center gap-3 rounded-2xl px-3 py-2 text-left transition-colors hover:bg-muted focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :class="
                                current?.id === branch.id &&
                                'bg-[rgba(0,122,255,0.10)] hover:bg-[rgba(0,122,255,0.14)] dark:bg-[rgba(10,132,255,0.18)]'
                            "
                            @click="pickedId = branch.id"
                        >
                            <span
                                class="flex size-10 flex-none items-center justify-center rounded-full bg-muted text-[13px] font-semibold"
                                :class="
                                    current?.id === branch.id &&
                                    'bg-primary text-primary-foreground'
                                "
                                aria-hidden="true"
                                >{{ initial(branch.name) }}</span
                            >
                            <span class="min-w-0 flex-1">
                                <span
                                    class="block truncate text-[14.5px] font-medium"
                                    >{{ branch.name }}</span
                                >
                                <span
                                    class="block truncate text-[13px] text-muted-foreground"
                                    >{{ branch.code }}</span
                                >
                            </span>
                            <StatusBadge
                                v-if="!branch.isActive"
                                status="inactive"
                                tone="danger"
                                label="Inactive"
                            />
                        </button>
                    </li>
                </ul>
                <p class="px-3 pt-2 text-[13px] text-muted-foreground">
                    One organisation, {{ branches.length }}
                    {{ branches.length === 1 ? 'branch' : 'branches' }}. A
                    branch is never deleted.
                </p>
            </section>

            <div v-if="current" class="flex min-w-0 flex-col gap-5">
                <!-- The blue top card: the branch and its key figures. -->
                <section
                    class="flex flex-col gap-5 rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-5 shadow-card sm:p-6 dark:bg-[linear-gradient(160deg,rgba(10,132,255,0.28),rgba(10,132,255,0.08))] dark:ring-1 dark:ring-white/5"
                    :aria-label="current.name"
                    data-test="branch-record-card"
                >
                    <div class="flex flex-wrap items-center gap-4">
                        <span
                            class="flex size-14 flex-none items-center justify-center rounded-full bg-primary text-lg font-semibold text-primary-foreground"
                            aria-hidden="true"
                            >{{ initial(current.name) }}</span
                        >
                        <div class="min-w-[180px] flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2
                                    class="text-[22px] font-semibold tracking-[-0.02em] [overflow-wrap:anywhere]"
                                >
                                    {{ current.name }}
                                </h2>
                                <StatusBadge
                                    :status="
                                        current.isActive ? 'active' : 'inactive'
                                    "
                                    :tone="
                                        current.isActive ? 'success' : 'danger'
                                    "
                                    :label="
                                        current.isActive ? 'Active' : 'Inactive'
                                    "
                                />
                            </div>
                            <p
                                class="mt-0.5 text-[13.5px] text-muted-foreground"
                            >
                                Klinik Putrijaya branch
                            </p>
                        </div>
                        <Link
                            :href="`/branches/${current.id}`"
                            class="inline-flex min-h-11 items-center font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring lg:min-h-9"
                            >View authorised branch →</Link
                        >
                    </div>
                    <dl
                        class="grid grid-cols-2 gap-3 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.7fr)_minmax(0,0.8fr)]"
                        data-test="branch-record-tiles"
                    >
                        <div class="min-w-0 rounded-2xl bg-card/70 px-4 py-3">
                            <dd
                                class="text-[17px] font-semibold [overflow-wrap:anywhere]"
                            >
                                {{ current.code }}
                            </dd>
                            <dt class="text-[13px] text-muted-foreground">
                                Code
                            </dt>
                        </div>
                        <div
                            class="min-w-0 rounded-2xl bg-card/70 px-4 py-3 max-sm:order-last max-sm:col-span-2"
                        >
                            <dd
                                class="text-[17px] font-semibold [overflow-wrap:break-word]"
                            >
                                {{ current.timezone }}
                            </dd>
                            <dt class="text-[13px] text-muted-foreground">
                                Time zone
                            </dt>
                        </div>
                        <div
                            v-if="detail?.rooms"
                            class="min-w-0 rounded-2xl bg-card/70 px-4 py-3"
                        >
                            <dd class="text-[17px] font-semibold tabular-nums">
                                {{ detail.rooms.length }}
                            </dd>
                            <dt class="text-[13px] text-muted-foreground">
                                {{
                                    detail.rooms.length === 1 ? 'Room' : 'Rooms'
                                }}
                            </dt>
                        </div>
                    </dl>
                </section>

                <section
                    v-if="detail?.contact"
                    class="flex flex-col gap-3 rounded-2xl bg-card p-5 shadow-card sm:p-6 dark:ring-1 dark:ring-white/5"
                    aria-labelledby="branch-contact-title"
                    data-test="branch-contact"
                >
                    <h3
                        id="branch-contact-title"
                        class="text-[15px] font-semibold"
                    >
                        Contact
                    </h3>
                    <ul
                        v-if="hasContact"
                        class="flex flex-col gap-2.5 text-[14px]"
                    >
                        <li
                            v-if="detail.contact.address"
                            class="flex items-start gap-2.5"
                        >
                            <MapPin
                                class="mt-0.5 size-4 flex-none text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span class="sr-only">Address: </span>
                            <span class="[overflow-wrap:anywhere]">{{
                                detail.contact.address
                            }}</span>
                        </li>
                        <li
                            v-if="detail.contact.phone"
                            class="flex items-start gap-2.5"
                        >
                            <Phone
                                class="mt-0.5 size-4 flex-none text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span class="sr-only">Phone: </span>
                            <span class="tabular-nums">{{
                                detail.contact.phone
                            }}</span>
                        </li>
                        <li
                            v-if="detail.contact.email"
                            class="flex items-start gap-2.5"
                        >
                            <Mail
                                class="mt-0.5 size-4 flex-none text-muted-foreground"
                                aria-hidden="true"
                            />
                            <span class="sr-only">Email: </span>
                            <span class="[overflow-wrap:anywhere]">{{
                                detail.contact.email
                            }}</span>
                        </li>
                    </ul>
                    <p v-else class="text-[14px] text-muted-foreground">
                        No address, phone or email is set for this branch yet.
                    </p>
                </section>

                <section
                    v-if="sectionTabs.length"
                    class="flex flex-col gap-4 rounded-2xl bg-card p-5 shadow-card sm:p-6 dark:ring-1 dark:ring-white/5"
                    data-test="branch-sections"
                >
                    <OperationalTabs
                        v-model="section"
                        :tabs="sectionTabs"
                        label="Branch details"
                        variant="pill"
                    />
                    <div
                        v-if="detail?.rooms"
                        v-show="section === 'rooms'"
                        role="tabpanel"
                        aria-label="Rooms"
                        data-test="branch-rooms"
                        class="flex flex-col gap-2"
                    >
                        <p class="text-[13px] text-muted-foreground">
                            Used by the waiting-room TV and Call In
                        </p>
                        <p
                            v-if="detail.rooms.length === 0"
                            class="py-2 text-[14px] text-muted-foreground"
                        >
                            No rooms are set up for this branch.
                        </p>
                        <ul v-else class="flex flex-col">
                            <li
                                v-for="room in detail.rooms"
                                :key="room.id"
                                class="flex min-h-12 items-center gap-3 border-b py-1 last:border-b-0"
                            >
                                <span
                                    class="min-w-0 flex-1 text-[14px] font-medium"
                                    >{{ room.name }}</span
                                >
                                <span
                                    class="text-[13px] text-muted-foreground"
                                    >{{
                                        kindLabel[room.kind] ?? room.kind
                                    }}</span
                                >
                            </li>
                        </ul>
                    </div>
                    <div
                        v-if="detail?.staffCounts"
                        v-show="section === 'staff'"
                        role="tabpanel"
                        aria-label="Staff assigned today"
                        data-test="branch-staff-counts"
                        class="flex flex-col gap-3"
                    >
                        <p class="text-[13px] text-muted-foreground">
                            Counts of effective branch assignments by role.
                        </p>
                        <p
                            v-if="detail.staffCounts.length === 0"
                            class="text-[14px] text-muted-foreground"
                        >
                            No staff are assigned to this branch today.
                        </p>
                        <dl
                            v-else
                            class="grid grid-cols-2 gap-3 sm:grid-cols-3 2xl:grid-cols-4"
                        >
                            <div
                                v-for="row in detail.staffCounts"
                                :key="row.role"
                                class="min-w-0 rounded-2xl bg-muted/60 px-4 py-3"
                            >
                                <dd
                                    class="text-[20px] font-semibold tabular-nums"
                                >
                                    {{ row.count }}
                                </dd>
                                <dt class="text-[13px] text-muted-foreground">
                                    {{ formatRoleLabel(row.role) }}
                                </dt>
                            </div>
                        </dl>
                    </div>
                </section>
            </div>

            <Transition name="helpful-panel">
                <aside
                    v-if="hasHelpfulInfo && showPanel"
                    id="branch-helpful-info"
                    aria-label="Helpful information"
                    class="flex min-w-0 flex-col gap-5 lg:col-span-2 xl:col-span-1"
                >
                    <section
                        v-if="changeLinks.length"
                        class="flex flex-col gap-1 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
                        aria-labelledby="branch-where-changed-title"
                        data-test="branch-where-changed"
                    >
                        <h3
                            id="branch-where-changed-title"
                            class="mb-1 text-[15px] font-semibold"
                        >
                            Where each thing is changed
                        </h3>
                        <Link
                            v-for="row in changeLinks"
                            :key="row.href"
                            :href="row.href"
                            class="flex min-h-12 items-center gap-2 rounded-lg border-b py-2 last:border-b-0 focus-visible:outline-2 focus-visible:outline-ring"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block text-[14px] font-medium">{{
                                    row.title
                                }}</span>
                                <span
                                    class="text-[13px] text-muted-foreground"
                                    >{{ row.note }}</span
                                >
                            </span>
                            <ChevronRight
                                class="size-4 flex-none text-muted-foreground"
                                aria-hidden="true"
                            />
                        </Link>
                    </section>
                    <section
                        v-if="detail?.readiness || links?.report"
                        class="flex flex-col gap-2.5 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
                        aria-labelledby="branch-readiness-title"
                        data-test="branch-readiness"
                    >
                        <h3
                            id="branch-readiness-title"
                            class="text-[15px] font-semibold"
                        >
                            Document readiness
                        </h3>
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
                            class="self-start rounded-full"
                            as-child
                        >
                            <Link href="/insights/today"
                                >Open branch report</Link
                            >
                        </Button>
                    </section>
                </aside>
            </Transition>
        </div>
    </PageFrame>
</template>

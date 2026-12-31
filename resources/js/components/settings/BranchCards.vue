<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { MapPin, Phone } from '@lucide/vue';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { EmptyState } from '@/components/ui/state';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { formatRoleLabel } from '@/lib/displayLabels';
import type { ShellArea } from '@/lib/shellMenu';
import type { BranchDirectory } from '@/types/branches';

/**
 * Settings > Business and branches (owner, 29 Dec 2026, from the prototype): the company, then one card per branch. View
 * holds the details, the letterhead, the rooms and today's staff, and the page's only Edit details.
 */
const props = defineProps<BranchDirectory & { openBranchId?: number | null }>();
const emit = defineEmits<{ edit: [branchId: number] }>();

const page = usePage();
const staffOf = (id: number) =>
    (props.details[id]?.staffCounts ?? []).reduce(
        (sum, row) => sum + row.count,
        0,
    );
const zone = (name: string) =>
    name === 'Asia/Kuala_Lumpur' ? 'Kuala Lumpur (GMT+8)' : name;
const kindLabel: Record<string, string> = {
    consultation: 'Consultation',
    dispensary: 'Dispensary',
    treatment: 'Treatment',
};
const documents = {
    ready: {
        label: 'Ready',
        short: 'Ready',
        tone: 'success',
        text: 'text-success',
    },
    needs_footer: {
        label: 'Footer not set',
        tone: 'warning',
        short: 'No footer',
        text: 'text-[#8a5a00] dark:text-amber-300',
    },
    letters_blocked: {
        label: 'Letters blocked',
        tone: 'danger',
        short: 'Blocked',
        text: 'text-destructive',
    },
} as const;

const pickedId = ref(props.openBranchId ?? props.branches[0]?.id ?? 0);
const show = ref(props.openBranchId != null);
const tab = ref('details');
const branch = computed(
    () =>
        props.branches.find((item) => item.id === pickedId.value) ??
        props.branches[0],
);
const detail = computed(() => props.details[pickedId.value]);
const readinessNote = computed(() => {
    const row = detail.value?.readiness;

    return [
        row?.blockedLetters.length
            ? `Blocked: ${row.blockedLetters.join(', ')}`
            : '',
        row?.missing.length ? `Missing: ${row.missing.join(', ')}` : '',
    ]
        .filter(Boolean)
        .join(' · ');
});
const phones = computed(() =>
    [detail.value?.contact?.phone, detail.value?.contact?.phoneSecondary]
        .filter(Boolean)
        .join(' / '),
);
const facts = computed(() => {
    const contact = detail.value?.contact;

    return [
        ...(contact
            ? [
                  { label: 'Clinic name', value: contact.clinicName },
                  { label: 'Address', value: contact.address },
                  { label: 'Phone', value: phones.value },
                  { label: 'Email', value: contact.email },
              ]
            : []),
        { label: 'Branch code', value: branch.value?.code },
        { label: 'Time zone', value: zone(branch.value?.timezone ?? '') },
    ];
});
const tabs = computed(() => [
    { value: 'details', label: 'Details' },
    ...(props.company ? [{ value: 'letterhead', label: 'Letterhead' }] : []),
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
        ? [
              {
                  value: 'staff',
                  label: 'Staff today',
                  count: staffOf(pickedId.value),
              },
          ]
        : []),
]);
// Only the pages this person's own side menu holds.
const links = computed(() => {
    const menu =
        (page.props.workspace as { shellMenu?: ShellArea[] } | undefined)
            ?.shellMenu ?? [];
    const has = (href: string) =>
        menu.some((area) =>
            area.sections.some((section) =>
                section.links.some((link) => link.href === href),
            ),
        );

    return [
        ...[
            { title: 'Edit rooms', href: '/queue-display-settings' },
            { title: 'View staff', href: '/staff' },
            { title: 'Check-in QR link', href: '/public-checkin-links' },
        ].filter((link) => has(link.href)),
        ...(props.links.report
            ? [{ title: 'Branch report', href: '/insights/today' }]
            : []),
    ];
});
const open = (id: number) => {
    pickedId.value = id;
    tab.value = 'details';
    show.value = true;
};
const edit = () => {
    show.value = false;
    emit('edit', pickedId.value);
};
const card =
    'rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
const row =
    'grid min-h-10 grid-cols-[110px_1fr] items-center gap-3 border-b py-1.5 text-[14px] last:border-b-0';
</script>

<template>
    <section
        v-if="company"
        :class="card"
        class="flex items-center gap-4"
        aria-label="Company"
        data-test="company"
    >
        <img
            v-if="company.logoUrl"
            :src="company.logoUrl"
            alt="Company logo"
            class="size-14 flex-none object-contain"
        />
        <div class="min-w-0">
            <h2
                class="text-[20px] font-semibold tracking-[-0.01em] break-words"
            >
                {{ company.name }}
            </h2>
            <p
                v-if="company.registration"
                class="text-[13px] text-muted-foreground"
            >
                {{ company.registration }}
            </p>
        </div>
        <slot name="company" />
    </section>
    <h2
        :class="
            company ? 'text-[20px] font-semibold tracking-[-0.01em]' : 'sr-only'
        "
    >
        Branches
    </h2>
    <EmptyState v-if="branches.length === 0" title="No active branches." />
    <ul v-else class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <li
            v-for="item in branches"
            :key="item.id"
            :class="card"
            class="flex min-w-0 flex-col gap-4"
            data-test="branch-card"
        >
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3
                        class="truncate text-[20px] font-semibold tracking-[-0.01em]"
                    >
                        {{ item.name }}
                    </h3>
                    <p class="text-[13px] text-muted-foreground">
                        {{ item.code }}
                    </p>
                </div>
                <StatusBadge
                    :status="item.isActive ? 'active' : 'inactive'"
                    :tone="item.isActive ? 'success' : 'danger'"
                    :label="item.isActive ? 'Active' : 'Inactive'"
                />
            </div>
            <ul
                v-if="details[item.id]?.contact"
                class="flex flex-1 flex-col gap-2 text-[14px]"
            >
                <li class="flex items-start gap-2.5">
                    <MapPin
                        class="mt-0.5 size-4 flex-none text-muted-foreground"
                        aria-hidden="true"
                    /><span class="sr-only">Address: </span
                    >{{ details[item.id].contact?.address || 'Not set' }}
                </li>
                <li class="flex items-center gap-2.5">
                    <Phone
                        class="size-4 flex-none text-muted-foreground"
                        aria-hidden="true"
                    /><span class="sr-only">Phone: </span
                    >{{ details[item.id].contact?.phone || 'Not set' }}
                </li>
            </ul>
            <dl class="grid grid-cols-[repeat(auto-fit,minmax(0,1fr))] gap-2">
                <div
                    v-if="details[item.id]?.rooms"
                    class="flex flex-col-reverse justify-end rounded-xl bg-muted/60 px-2 py-2.5 sm:px-2.5"
                >
                    <dt
                        class="text-[12px] whitespace-nowrap text-muted-foreground"
                    >
                        Rooms
                    </dt>
                    <dd
                        class="text-[20px] leading-6 font-semibold tabular-nums"
                    >
                        {{ details[item.id].rooms?.length }}
                    </dd>
                </div>
                <div
                    v-if="details[item.id]?.staffCounts"
                    class="flex flex-col-reverse justify-end rounded-xl bg-muted/60 px-2 py-2.5 sm:px-2.5"
                >
                    <dt
                        class="text-[12px] whitespace-nowrap text-muted-foreground"
                    >
                        Staff today
                    </dt>
                    <dd
                        class="text-[20px] leading-6 font-semibold tabular-nums"
                    >
                        {{ staffOf(item.id) }}
                    </dd>
                </div>
                <div
                    v-if="details[item.id]?.readiness"
                    class="flex flex-col-reverse justify-end rounded-xl bg-muted/60 px-2 py-2.5 sm:px-2.5"
                >
                    <dt
                        class="text-[12px] whitespace-nowrap text-muted-foreground"
                    >
                        Documents
                    </dt>
                    <dd
                        class="text-[15px] leading-6 font-semibold"
                        :class="
                            documents[details[item.id].readiness!.status].text
                        "
                    >
                        {{
                            documents[details[item.id].readiness!.status].short
                        }}
                    </dd>
                </div>
            </dl>
            <Button
                variant="outline"
                class="w-full rounded-full"
                :aria-label="`View ${item.name}`"
                @click="open(item.id)"
                >View</Button
            >
        </li>
    </ul>

    <HrFormDialog
        v-if="branch"
        v-model:open="show"
        title="Branch details"
        :hero="{
            label: 'Branch',
            value: branch.name,
            detail: branch.isActive ? 'Active' : 'Inactive',
        }"
        width="sm:max-w-[560px]"
        data-test="branch-details"
    >
        <OperationalTabs
            v-if="tabs.length > 1"
            v-model="tab"
            :tabs="tabs"
            label="Branch details"
            variant="pill"
        />
        <div class="mt-3" :class="company && 'min-h-[312px]'">
            <dl v-if="tab === 'details'">
                <div
                    v-for="{ label, value } in facts"
                    :key="label"
                    :class="row"
                >
                    <dt class="text-muted-foreground">{{ label }}</dt>
                    <dd class="font-medium [overflow-wrap:anywhere]">
                        {{ value || 'Not set' }}
                    </dd>
                </div>
                <div v-if="detail?.readiness" :class="row">
                    <dt class="text-muted-foreground">Documents</dt>
                    <dd>
                        <StatusBadge
                            :status="detail.readiness.status"
                            :tone="documents[detail.readiness.status].tone"
                            :label="documents[detail.readiness.status].label"
                        /><span
                            v-if="readinessNote"
                            class="mt-1 block text-[13px] text-muted-foreground"
                            >{{ readinessNote }}</span
                        >
                    </dd>
                </div>
            </dl>
            <div
                v-else-if="tab === 'letterhead' && company"
                class="rounded-[10px] border bg-white px-5 py-4 text-[12px] leading-snug text-neutral-700"
                data-test="letterhead"
            >
                <div
                    class="flex items-center gap-3.5 border-b-2 border-neutral-900 pb-3"
                >
                    <img
                        v-if="company.logoUrl"
                        :src="company.logoUrl"
                        alt=""
                        class="size-12 flex-none object-contain"
                    />
                    <div class="min-w-0 break-words">
                        <p class="text-[16px] font-bold text-neutral-900">
                            {{ detail?.contact?.clinicName || 'Clinic name' }}
                        </p>
                        <p>{{ detail?.contact?.address || 'Address' }}</p>
                        <p>
                            {{
                                [
                                    phones && `Tel: ${phones}`,
                                    detail?.contact?.email,
                                ]
                                    .filter(Boolean)
                                    .join(' · ')
                            }}
                        </p>
                    </div>
                </div>
                <p
                    class="mt-3 mb-2 text-center font-bold tracking-wider text-neutral-900"
                >
                    OFFICIAL RECEIPT
                </p>
                <div
                    class="h-[46px] bg-[repeating-linear-gradient(#f3f3f3_0_12px,#fff_12px_22px)]"
                />
                <p
                    class="mt-2.5 border-t border-dashed border-neutral-300 pt-2 break-words text-neutral-500"
                >
                    {{
                        [company.name, company.registration]
                            .filter(Boolean)
                            .join(' · ')
                    }}<br />{{ detail?.contact?.footer || 'No footer' }}
                </p>
            </div>
            <template v-else-if="tab === 'rooms'">
                <p
                    v-if="!detail?.rooms?.length"
                    class="py-2 text-[14px] text-muted-foreground"
                >
                    No rooms yet.
                </p>
                <ul v-else>
                    <li
                        v-for="room in detail.rooms"
                        :key="room.id"
                        class="flex min-h-11 items-center justify-between gap-3 border-b text-[14px] last:border-b-0"
                    >
                        <span class="font-medium">{{ room.name }}</span
                        ><span class="text-[13px] text-muted-foreground">{{
                            kindLabel[room.kind] ?? room.kind
                        }}</span>
                    </li>
                </ul>
            </template>
            <template v-else>
                <p
                    v-if="!detail?.staffCounts?.length"
                    class="py-2 text-[14px] text-muted-foreground"
                >
                    No staff today.
                </p>
                <dl v-else class="grid gap-x-8 sm:grid-cols-2">
                    <div
                        v-for="count in detail.staffCounts"
                        :key="count.role"
                        class="flex min-h-9 items-center justify-between gap-3 border-b text-[14px]"
                    >
                        <dt>{{ formatRoleLabel(count.role) }}</dt>
                        <dd class="font-semibold tabular-nums">
                            {{ count.count }}
                        </dd>
                    </div>
                </dl>
            </template>
        </div>
        <template v-if="links.length" #more>
            <Link
                v-for="link in links"
                :key="link.href"
                :href="link.href"
                class="text-[13px] font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                >{{ link.title }}</Link
            >
        </template>
        <template #foot>
            <Button variant="outline" @click="show = false">Close</Button>
            <Button
                v-if="props.links.businessDetails"
                data-testid="edit-details"
                @click="edit"
                >Edit details</Button
            >
        </template>
    </HrFormDialog>
</template>

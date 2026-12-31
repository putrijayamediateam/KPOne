<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { plainEvent } from '@/lib/audit-words';
import { formatRoleLabel } from '@/lib/displayLabels';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type { StaffAssignment, StaffDetail } from '@/types';

/** One person's account: details, branches and history. Beside the list on a laptop, in the pop-up on a phone. */
const props = defineProps<{ person: StaffDetail }>();
defineEmits<{ branch: [assignment: StaffAssignment | null] }>();
const tab = ref('details');
watch(
    () => props.person.id,
    () => (tab.value = 'details'),
);
const history = computed(() => props.person.recentAudit ?? []);
const tabs = computed(() => [
    { value: 'details', label: 'Details' },
    {
        value: 'branches',
        label: 'Branch access',
        count: props.person.assignments.length,
    },
    ...(history.value.length ? [{ value: 'history', label: 'History' }] : []),
]);
const SIGN_IN = {
    password: 'Password',
    google_awaiting_first_sign_in: 'Google, not signed in yet',
    google_linked: 'Google',
};
const facts = computed(() => {
    const p = props.person;

    return [
        ['Work email', p.email],
        ['Staff number', p.staffNumber ?? 'Not assigned'],
        ['Job title', p.jobTitle ?? 'Not assigned'],
        ['Department', p.department ?? 'Not assigned'],
        ['Role', p.roles.map(formatRoleLabel).join(', ') || 'No role'],
        ['Primary branch', p.primaryBranch?.name ?? 'Not assigned'],
        ['Sign-in', SIGN_IN[p.signInConfiguration]],
        ['Created', p.createdAt ? formatDate(p.createdAt) : '—'],
        // Sent only to people who manage staff.
        ...(p.deactivatedAt
            ? [['Deactivated', formatDate(p.deactivatedAt)]]
            : []),
    ];
});
const period = (a: StaffAssignment) =>
    `${a.assignmentType === 'permanent' ? 'Permanent' : 'Temporary'} · ${a.validUntil ? `${formatDate(a.validFrom)} to ${formatDate(a.validUntil)}` : `From ${formatDate(a.validFrom)}`}`;
</script>

<template>
    <OperationalTabs
        v-model="tab"
        :tabs="tabs"
        label="Staff details"
        variant="pill"
        class="w-fit max-w-full"
    />
    <dl v-if="tab === 'details'" class="mt-2">
        <div
            v-for="[name, value] in facts"
            :key="name"
            class="grid min-h-11 grid-cols-[120px_1fr] items-center gap-3 border-b py-2 text-[14px] last:border-b-0"
        >
            <dt class="text-muted-foreground">{{ name }}</dt>
            <dd class="font-medium [overflow-wrap:anywhere]">{{ value }}</dd>
        </div>
    </dl>
    <div v-else-if="tab === 'branches'" class="mt-2">
        <p
            v-if="!person.assignments.length"
            class="py-6 text-center text-[14px] text-muted-foreground"
        >
            No branch access.
        </p>
        <div
            v-for="a in person.assignments"
            :key="a.id"
            class="flex min-h-14 items-center gap-3 border-b py-2.5"
        >
            <span class="min-w-0 flex-1"
                ><span
                    class="flex flex-wrap items-center gap-2 text-[14px] font-semibold"
                    >{{ a.branch.name
                    }}<StatusBadge
                        v-if="a.isPrimary"
                        status="primary"
                        tone="success"
                        label="Primary" /><StatusBadge
                        v-if="a.state !== 'current'"
                        :status="a.state"
                        tone="neutral"
                        :label="
                            a.state === 'future' ? 'Upcoming' : 'Ended'
                        " /></span
                ><span class="block text-[13px] text-muted-foreground">{{
                    period(a)
                }}</span></span
            >
            <Button
                v-if="person.can.manageAccess"
                variant="outline"
                :aria-label="`Edit ${a.branch.name}`"
                @click="$emit('branch', a)"
                >Edit</Button
            >
        </div>
        <button
            v-if="person.can.manageAccess"
            type="button"
            class="mt-2 min-h-10 text-[14px] font-medium text-link hover:underline"
            @click="$emit('branch', null)"
        >
            Add branch
        </button>
    </div>
    <div v-else class="mt-2">
        <div
            v-for="entry in history"
            :key="entry.id"
            class="flex min-h-12 items-center gap-3 border-b py-2 text-[14px]"
        >
            <span class="min-w-0 flex-1"
                ><span class="block font-medium">{{
                    [
                        plainEvent(entry.event),
                        ...entry.roleNames.map(formatRoleLabel),
                    ].join(' · ')
                }}</span
                ><span class="block text-[13px] text-muted-foreground">{{
                    entry.actor ?? 'System'
                }}</span></span
            ><span
                class="text-right text-[13px] whitespace-nowrap text-muted-foreground tabular-nums"
                >{{ formatDateTime(entry.occurredAt) }}</span
            >
        </div>
        <Link
            href="/audit-logs"
            class="mt-2 inline-flex min-h-10 items-center text-[14px] font-medium text-link hover:underline"
            >Open audit logs</Link
        >
    </div>
</template>

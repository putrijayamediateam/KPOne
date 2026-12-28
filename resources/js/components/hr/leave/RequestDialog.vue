<script setup lang="ts">
import { Check } from '@lucide/vue';
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { leaveAhead, leaveClash } from '@/composables/hr/useLeavePage';
import type {
    ApprovedRow,
    LeaveCover,
    TeamRow,
} from '@/composables/hr/useLeavePage';
import { dots, HR_CHIP, HR_LINK, HR_NOTE } from '@/lib/hr-ui';

/**
 * One leave request (owner, 28 Dec 2026, prototype Ideas 6 and 23): the balance, who of the same role is left on each
 * day, who can cover, who else is away and where the request is. The reason shows only while the request waits.
 */
const props = defineProps<{
    row: TeamRow;
    approved: ApprovedRow[];
    today: string;
    /** Null while it loads; the text says why when it could not load. */
    cover: LeaveCover | null;
    coverError: string;
    canCover: boolean;
}>();
const emit = defineEmits<{
    approve: [];
    reject: [];
    cancel: [];
    cover: [];
    evidence: [];
}>();
const open = defineModel<boolean>('open', { required: true });

const waiting = computed(() => ('warnings' in props.row ? props.row : null));
const taken = computed(() =>
    props.row.status === 'approved' ? props.row : null,
);
const evidence = computed(() =>
    'evidence' in props.row ? props.row.evidence : null,
);
const ahead = computed(() => leaveAhead(props.row, props.today));
const dayText = (n: string) => `${n} ${n === '1' ? 'day' : 'days'}`;
const whoCovers = computed(() => {
    if (!props.cover) {
        return props.coverError ? '—' : 'Checking…';
    }

    if (props.cover.cover.length === 0) {
        return 'No shift to cover';
    }

    return props.cover.cover[0].choices[0]?.name ?? 'Nobody is free';
});
const facts = computed(() => [
    ['Dates', props.row.dates],
    ['Days', dayText(props.row.days)],
    ...(waiting.value
        ? [
              [
                  'Left now',
                  waiting.value.balanceNow === null
                      ? 'Not counted'
                      : dayText(waiting.value.balanceNow),
              ],
              [
                  'Left after this',
                  waiting.value.leftAfter === null
                      ? 'Not counted'
                      : dayText(waiting.value.leftAfter),
              ],
              ['Reason', waiting.value.reason || 'None given'],
          ]
        : []),
    ...(props.canCover && ahead.value
        ? [['Who can cover', whoCovers.value]]
        : []),
]);
const everyone = (date: string) =>
    waiting.value?.rosterOn.find((d) => d.date === date);
const warnings = computed(() => [
    ...[leaveClash(props.row, props.approved)].filter(Boolean),
    ...(waiting.value?.warnings ?? []),
]);
const alsoAway = computed(() =>
    props.approved
        .filter(
            (r) =>
                r.publicId !== props.row.publicId &&
                r.role === props.row.role &&
                r.endDate >= props.today,
        )
        .slice(0, 5),
);
const steps = computed(() => {
    const sent = waiting.value?.sentAt;

    return [
        {
            text: `Asked by ${props.row.person}`,
            when: sent
                ? new Date(sent).toLocaleDateString('en-GB', {
                      day: 'numeric',
                      month: 'short',
                      year: 'numeric',
                  })
                : '',
            done: true,
        },
        {
            text: waiting.value
                ? props.row.role === 'HR Manager'
                    ? 'Waiting for the Director'
                    : 'Waiting for the HR Manager or Director'
                : props.row.status === 'approved'
                  ? 'Approved'
                  : 'Rejected',
            when:
                'decidedOn' in props.row ? (props.row.decidedOn ?? '') : 'Now',
            done: !waiting.value,
        },
    ];
});
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="row.person"
        :hero="{
            label: dots(row.role, row.type),
            value: row.dates,
            detail: dots(
                dayText(row.days),
                'rosterBranch' in row && row.rosterBranch,
            ),
        }"
        data-test="leave-request-dialog"
    >
        <dl class="grid grid-cols-2 gap-2 sm:grid-cols-3">
            <div
                v-for="[label, value] in facts"
                :key="label"
                class="min-w-0 rounded-[14px] bg-muted/60 px-3 py-2.5"
            >
                <dt class="text-xs text-muted-foreground">{{ label }}</dt>
                <dd
                    class="text-[14px] font-semibold [overflow-wrap:anywhere] tabular-nums"
                    :class="
                        label === 'Who can cover' &&
                        cover?.cover[0]?.choices[0] &&
                        'text-success'
                    "
                >
                    {{ value }}
                </dd>
            </div>
        </dl>

        <p v-if="coverError" class="text-[13px] text-destructive" role="status">
            {{ coverError }}
        </p>
        <table
            v-else-if="cover"
            class="w-full text-[13.5px]"
            aria-label="Same role on each day"
            data-test="roster-on"
        >
            <thead>
                <tr
                    class="border-b border-border/60 text-left text-xs text-muted-foreground"
                >
                    <th scope="col" class="py-2 pr-2 font-semibold">Day</th>
                    <th scope="col" class="px-2 py-2 font-semibold">
                        Same role on the roster
                    </th>
                    <th scope="col" class="px-2 py-2 font-semibold">
                        Away already
                    </th>
                    <th scope="col" class="py-2 pl-2 font-semibold">
                        {{ waiting ? 'Left if approved' : 'Left' }}
                    </th>
                </tr>
            </thead>
            <tbody>
                <tr
                    v-for="d in cover.days"
                    :key="d.date"
                    class="border-b border-border/60 last:border-0"
                >
                    <th scope="row" class="py-2 pr-2 text-left font-semibold">
                        {{ d.label }}
                        <span
                            v-if="everyone(d.date)"
                            class="block text-xs font-normal text-muted-foreground"
                            >All roles: {{ everyone(d.date)?.rostered }}
                            {{
                                everyone(d.date)?.rostered === 1
                                    ? 'other'
                                    : 'others'
                            }}
                            rostered, {{ everyone(d.date)?.onLeave }} on
                            leave</span
                        >
                    </th>
                    <td class="px-2 py-2 tabular-nums">{{ d.sameRole }}</td>
                    <td class="px-2 py-2 tabular-nums">{{ d.sameRoleAway }}</td>
                    <td class="py-2 pl-2">
                        <span v-if="!d.hasRoster" :class="HR_CHIP.grey"
                            >No roster yet</span
                        >
                        <span v-else-if="d.left === 0" :class="HR_CHIP.red"
                            >Nobody</span
                        >
                        <span v-else :class="HR_CHIP.green"
                            >{{ d.left }}
                            {{ d.left === 1 ? 'person' : 'people' }}</span
                        >
                    </td>
                </tr>
            </tbody>
        </table>

        <ul
            v-if="warnings.length > 0"
            class="flex flex-col gap-1 rounded-[12px] bg-warning-wash px-3.5 py-2.5 text-[13px] text-warning"
        >
            <li v-for="w in warnings" :key="String(w)">{{ w }}</li>
        </ul>

        <p v-if="waiting?.evidenceReference" :class="HR_NOTE">
            Evidence reference: {{ waiting.evidenceReference }}
        </p>
        <p
            v-if="evidence"
            class="flex flex-wrap items-center gap-x-4 text-[13px]"
            data-test="evidence-line"
        >
            <span class="text-muted-foreground"
                >Evidence:
                {{
                    evidence.files.length === 0
                        ? 'No file yet'
                        : `${evidence.files.length} ${evidence.files.length === 1 ? 'file' : 'files'}`
                }}</span
            >
            <button
                v-if="evidence.files.length > 0 || evidence.canAdd"
                type="button"
                :class="HR_LINK.blue"
                @click="emit('evidence')"
            >
                {{ evidence.files.length > 0 ? 'View files' : 'Add file' }}
            </button>
        </p>

        <Button
            v-if="waiting && canCover && ahead && cover?.cover.length"
            variant="outline"
            class="w-fit"
            @click="emit('cover')"
            >Find cover</Button
        >

        <section v-if="alsoAway.length > 0" aria-labelledby="also-away">
            <h3 id="also-away" class="text-[14.5px] font-semibold">
                Also away
            </h3>
            <p class="text-xs text-muted-foreground">
                Same role, approved leave ahead
            </p>
            <ul class="mt-1.5">
                <li
                    v-for="r in alsoAway"
                    :key="r.publicId"
                    class="flex justify-between gap-3 border-t border-border/60 py-2 text-[13.5px]"
                >
                    <span>{{ dots(r.person, r.dates, r.rosterBranch) }}</span>
                    <span class="shrink-0 tabular-nums">{{
                        dayText(r.days)
                    }}</span>
                </li>
            </ul>
        </section>

        <section aria-labelledby="leave-progress">
            <h3 id="leave-progress" class="text-[14.5px] font-semibold">
                Progress
            </h3>
            <ol class="mt-1.5">
                <li
                    v-for="(s, i) in steps"
                    :key="s.text"
                    class="flex items-center gap-3 border-t border-border/60 py-2 text-[13.5px]"
                >
                    <span
                        aria-hidden="true"
                        class="flex size-7 shrink-0 items-center justify-center rounded-full text-[12.5px] font-semibold"
                        :class="
                            s.done
                                ? row.status === 'rejected' && i === 1
                                    ? 'bg-destructive/10 text-destructive'
                                    : 'bg-success-wash text-success'
                                : 'bg-muted'
                        "
                        ><Check v-if="s.done" class="size-3.5" /><template
                            v-else
                            >{{ i + 1 }}</template
                        ></span
                    >
                    <span class="min-w-0 flex-1 font-semibold">{{
                        s.text
                    }}</span>
                    <span v-if="s.when === 'Now'" :class="HR_CHIP.amber"
                        >Now</span
                    >
                    <span
                        v-else
                        class="shrink-0 text-[12.5px] text-muted-foreground"
                        >{{ s.when }}</span
                    >
                </li>
            </ol>
        </section>

        <template v-if="taken" #more>
            <button type="button" :class="HR_LINK.red" @click="emit('cancel')">
                Cancel approved leave
            </button>
        </template>

        <template #foot>
            <template v-if="waiting">
                <Button
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    @click="emit('reject')"
                    >Reject…</Button
                >
                <Button @click="emit('approve')">Approve</Button>
            </template>
            <template v-else>
                <Button variant="outline" @click="open = false">Close</Button>
                <Button
                    v-if="taken && canCover && ahead && cover?.cover.length"
                    @click="emit('cover')"
                    >Find cover</Button
                >
            </template>
        </template>
    </HrFormDialog>
</template>

<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { ActionLink } from '@/components/ui/action-link';
import { PageHeader } from '@/components/ui/page-header';
import { EmptyState } from '@/components/ui/state';
import { OperationalTable } from '@/components/ui/table';

/**
 * DSP-23 (owner answer 13 = B): the branch list of cases waiting for the doctor's check, oldest first, for a CA
 * Supervisor who may check instead when the doctor is unavailable. Read only: each row opens its case, where the
 * check happens with a recorded reason. A case the supervisor prepared says someone else must check it.
 */
type Row = {
    publicId: string;
    url: string;
    patient: string | null;
    patientNumber: string | null;
    visitNumber: string;
    doctor: string | null;
    sentBy: string | null;
    sentAt: string | null;
    sentAtIso: string | null;
    preparedByYou: boolean;
};

const props = defineProps<{
    waiting: { rows: Row[]; total: number };
    branch: { id: number; name: string };
}>();

const ownNote = 'You prepared this case, so someone else must check it.';
// CL3: a round initials badge beside each patient, as on the Dispensary case page (name particles are skipped).
const NAME_PARTICLES = new Set([
    'bin',
    'binti',
    'bt',
    'bte',
    'a/l',
    'a/p',
    's/o',
    'd/o',
    '@',
]);
const initials = (name: string | null) =>
    (name ?? '')
        .split(/\s+/)
        .filter((word) => word && !NAME_PARTICLES.has(word.toLowerCase()))
        .slice(0, 2)
        .map((word) => (word.match(/\p{L}/u)?.[0] ?? '').toUpperCase())
        .join('');
const help = `${props.branch.name} · Cases waiting for the doctor's check, oldest first`;
</script>

<template>
    <Head title="Waiting for doctor's check" />
    <main
        class="mx-auto flex w-full max-w-7xl min-w-0 flex-col gap-4 px-4 py-6 md:px-6"
    >
        <Link
            href="/dispensary"
            class="-mb-3 inline-flex min-h-7 items-center gap-1 self-start text-[13px] font-medium text-primary hover:underline max-lg:min-h-11"
            data-testid="doctor-checks-back"
            ><ArrowLeft class="size-3.5" aria-hidden="true" />Dispensary</Link
        >
        <PageHeader title="Waiting for doctor's check" :description="help" />
        <p class="text-xs text-muted-foreground">
            Check a case only when the doctor can't. Open the case to verify or
            send it back; you give a reason and it is recorded.
        </p>

        <EmptyState
            v-if="waiting.rows.length === 0"
            title="No cases waiting"
            :description="`No case in ${branch.name} is waiting for the doctor's check.`"
        />

        <template v-else>
            <p
                v-if="waiting.total > waiting.rows.length"
                class="text-xs text-muted-foreground"
                data-testid="doctor-checks-more"
            >
                Showing the oldest {{ waiting.rows.length }} of
                {{ waiting.total }}.
            </p>
            <div class="hidden md:block">
                <OperationalTable
                    label="Waiting for doctor's check"
                    :columns="4"
                    min-width="760px"
                >
                    <template #head>
                        <tr>
                            <th scope="col">Patient / Visit</th>
                            <th scope="col">Doctor</th>
                            <th scope="col">Sent by</th>
                            <th scope="col" class="text-right">Case</th>
                        </tr>
                    </template>
                    <template #body>
                        <tr
                            v-for="row in waiting.rows"
                            :key="row.publicId"
                            data-testid="doctor-check-row"
                        >
                            <td>
                                <div class="flex items-center gap-3">
                                    <span
                                        v-if="initials(row.patient)"
                                        class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-foreground"
                                        aria-hidden="true"
                                        >{{ initials(row.patient) }}</span
                                    >
                                    <div class="min-w-0">
                                        <span
                                            class="block font-medium text-foreground"
                                        >
                                            {{ row.patient }}
                                        </span>
                                        <span
                                            class="block font-mono text-xs text-muted-foreground"
                                            >{{ row.visitNumber }}</span
                                        >
                                    </div>
                                </div>
                            </td>
                            <td>{{ row.doctor ?? 'No doctor' }}</td>
                            <td>
                                <span class="block">{{
                                    row.preparedByYou ? 'You' : row.sentBy
                                }}</span>
                                <span
                                    v-if="row.sentAt"
                                    class="block text-xs whitespace-nowrap text-muted-foreground"
                                    ><span class="sr-only">Sent </span
                                    ><time
                                        :datetime="row.sentAtIso ?? undefined"
                                        >{{ row.sentAt }}</time
                                    ></span
                                >
                            </td>
                            <td class="text-right">
                                <div class="flex flex-col items-end gap-1">
                                    <span
                                        v-if="row.preparedByYou"
                                        class="text-xs text-muted-foreground"
                                        >{{ ownNote }}</span
                                    >
                                    <ActionLink
                                        :href="row.url"
                                        variant="outline"
                                        size="sm"
                                        :aria-label="`Open case for ${row.visitNumber}`"
                                    >
                                        Open case
                                    </ActionLink>
                                </div>
                            </td>
                        </tr>
                    </template>
                </OperationalTable>
            </div>

            <ul
                class="space-y-3 md:hidden"
                aria-label="Waiting for doctor's check"
            >
                <li
                    v-for="row in waiting.rows"
                    :key="row.publicId"
                    class="space-y-2 rounded-xl border bg-card p-4 text-sm"
                    data-testid="doctor-check-card"
                >
                    <div class="flex items-center gap-3">
                        <span
                            v-if="initials(row.patient)"
                            class="flex size-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-semibold text-foreground"
                            aria-hidden="true"
                            >{{ initials(row.patient) }}</span
                        >
                        <h2 class="min-w-0 text-sm font-medium">
                            {{ row.patient }}
                        </h2>
                    </div>
                    <p>
                        <span class="font-mono text-xs text-muted-foreground">{{
                            row.visitNumber
                        }}</span>
                        · {{ row.doctor ?? 'No doctor' }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Sent {{ row.sentAt }} · by
                        {{ row.preparedByYou ? 'you' : row.sentBy }}
                    </p>
                    <p
                        v-if="row.preparedByYou"
                        class="text-xs text-muted-foreground"
                    >
                        {{ ownNote }}
                    </p>
                    <ActionLink
                        :href="row.url"
                        variant="outline"
                        class="min-h-11 w-full justify-center"
                        :aria-label="`Open case for ${row.visitNumber}`"
                    >
                        Open case
                    </ActionLink>
                </li>
            </ul>
        </template>
    </main>
</template>

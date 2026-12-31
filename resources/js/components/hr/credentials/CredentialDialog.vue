<script setup lang="ts">
import { computed } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import HrSteps from '@/components/hr/HrSteps.vue';
import MaskedValue from '@/components/hr/records/MaskedValue.vue';
import { dateLabel } from '@/components/hr/records/types';
import { Button } from '@/components/ui/button';
import { dots, HR_LINK, HR_NOTE } from '@/lib/hr-ui';
import type { CredentialTypeHead, RecordView } from './types';

/**
 * One credential (owner, 28 Dec 2026, prototype Idea 24): what was sent beside what is in force, who entered it and the
 * check. A person sees their own here with the audited Show; a manager sees the reference as its last four.
 */
export type CredentialItem = CredentialTypeHead & {
    /** The person, or null for your own. */
    person: string | null;
    workerId: string;
    inForce: RecordView | null;
    waiting: (RecordView & { enteredBy: string; enteredAt: string }) | null;
    rejected?: { reason: string; at: string | null } | null;
    decideRefusal?: string | null;
};
const props = defineProps<{ item: CredentialItem }>();
const emit = defineEmits<{ accept: []; reject: []; renew: [] }>();
const open = defineModel<boolean>('open', { required: true });

const own = computed(() => props.item.person === null);
const span = (r: RecordView) =>
    props.item.healthItem
        ? r.healthDone
            ? dots('Done', dateLabel(r.issuedOn))
            : 'Not done'
        : r.expiresOn
          ? `${dateLabel(r.issuedOn)} to ${dateLabel(r.expiresOn)}`
          : `From ${dateLabel(r.issuedOn)}, no expiry`;
const versions = computed(() =>
    [
        { title: 'Pending review', record: props.item.waiting },
        { title: 'Current record', record: props.item.inForce },
    ].flatMap(({ title, record }) => (record ? [{ title, record }] : [])),
);
const steps = computed(() => {
    const w = props.item.waiting;

    return w
        ? [
              {
                  text: `Entered by ${w.enteredBy}`,
                  when: dateLabel(w.enteredAt),
                  done: true,
              },
              {
                  text: 'Review',
                  sub: props.item.inForce
                      ? 'The current record stays valid until then.'
                      : undefined,
                  chip: { text: 'Now', tone: 'amber' as const },
                  done: false,
              },
          ]
        : [];
});
</script>

<template>
    <HrFormDialog
        v-model:open="open"
        :title="own ? item.name : (item.person ?? '')"
        :hero="{
            label: own ? 'My credentials' : 'Credential',
            value: item.name,
            detail: versions.length
                ? span(versions[0].record)
                : 'Nothing recorded yet',
        }"
        data-test="credential-dialog"
    >
        <section
            v-for="v in versions"
            :key="v.title"
            class="rounded-[14px] bg-muted/60 px-3.5 py-3"
            :data-test="
                v.record === item.waiting
                    ? 'credential-waiting'
                    : 'credential-in-force'
            "
        >
            <h3 class="text-[14.5px] font-semibold">{{ v.title }}</h3>
            <dl
                class="mt-1.5 grid grid-cols-2 gap-x-3 gap-y-2 text-[13.5px] [&_dd]:font-semibold [&_dd]:[overflow-wrap:anywhere] [&_dt]:text-xs [&_dt]:text-muted-foreground"
            >
                <template v-if="item.healthItem">
                    <div class="col-span-full">
                        <dt>Result</dt>
                        <dd>{{ span(v.record) }}</dd>
                    </div>
                </template>
                <template v-else>
                    <div>
                        <dt>Issued</dt>
                        <dd>{{ dateLabel(v.record.issuedOn) }}</dd>
                    </div>
                    <div>
                        <dt>Expires</dt>
                        <dd>
                            {{
                                v.record.expiresOn
                                    ? dateLabel(v.record.expiresOn)
                                    : 'No expiry'
                            }}
                        </dd>
                    </div>
                    <div v-if="v.record.issuingBody">
                        <dt>Issuing body</dt>
                        <dd>{{ v.record.issuingBody }}</dd>
                    </div>
                    <div v-if="v.record.referenceLast4">
                        <dt>Reference</dt>
                        <dd>
                            <MaskedValue
                                v-if="own"
                                label="Reference"
                                field="reference"
                                :mask="`•••• ${v.record.referenceLast4}`"
                                :last4="v.record.referenceLast4"
                                worker-id=""
                                show-field="reference"
                                :url="`/hr/credentials/records/${v.record.id}/show-reference`"
                            />
                            <template v-else
                                >•••• {{ v.record.referenceLast4 }}</template
                            >
                        </dd>
                    </div>
                </template>
            </dl>
            <a
                v-if="v.record.documentId && item.workerId"
                :href="`/hr/records/${item.workerId}/documents/${v.record.documentId}`"
                :class="HR_LINK.blue"
                title="Opening a document is recorded."
                >Open certificate</a
            >
        </section>
        <p
            v-if="item.rejected && !item.waiting"
            class="rounded-[12px] bg-warning-wash px-3.5 py-2.5 text-[13px] text-warning"
            data-test="credential-rejected"
        >
            The last one was not accepted: {{ item.rejected.reason }}.
        </p>
        <p v-if="item.waiting && item.decideRefusal" :class="HR_NOTE">
            {{ item.decideRefusal }}
        </p>
        <HrSteps v-if="steps.length" title="Progress" :steps="steps" />
        <template #foot>
            <template v-if="!own && item.waiting && !item.decideRefusal">
                <Button
                    variant="outline"
                    class="text-destructive hover:text-destructive"
                    data-test="reject"
                    @click="emit('reject')"
                    >Reject…</Button
                >
                <Button data-test="accept" @click="emit('accept')"
                    >Accept</Button
                >
            </template>
            <template v-else>
                <Button variant="outline" @click="open = false">Close</Button>
                <!-- One at a time: another can be sent once this one is checked. -->
                <Button
                    v-if="own && !item.waiting"
                    data-test="credential-renew"
                    @click="emit('renew')"
                    >{{
                        item.inForce
                            ? item.healthItem
                                ? 'Update'
                                : 'Renew'
                            : 'Add'
                    }}</Button
                >
            </template>
        </template>
    </HrFormDialog>
</template>

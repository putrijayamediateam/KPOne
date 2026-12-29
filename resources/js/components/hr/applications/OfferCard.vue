<script setup lang="ts">
// The offer letter of a candidate who passed (owner, 28 Dec 2026, prototype idea 19). Issue and the reply are the
// pop-up's own buttons at the bottom; what is rare stays a text link here.
import { computed } from 'vue';
import InputError from '@/components/InputError.vue';
import type { Application } from '@/composables/hr/useApplicationsPage';
import { HR_CHIP, HR_LINK } from '@/lib/hr-ui';
import { OFFER_REPLY } from './offer';

const props = defineProps<{
    application: Application;
    processing?: boolean;
    error?: string;
}>();
const emit = defineEmits<{ issue: []; clear: [] }>();

const offer = computed(() => props.application.offer ?? null);
// Once their account was asked for, the reply stays.
const settled = computed(
    () =>
        Boolean(props.application.locumHire) ||
        ['open', 'done'].includes(
            props.application.accountRequest?.status ?? '',
        ),
);
</script>

<template>
    <section
        class="flex flex-col gap-3"
        aria-labelledby="offer-title"
        data-test="application-offer"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h3 id="offer-title" class="text-[15px] font-semibold">
                Offer letter
            </h3>
            <span
                v-if="offer"
                :class="HR_CHIP[OFFER_REPLY[offer.reply ?? 'waiting'].tone]"
                >{{ OFFER_REPLY[offer.reply ?? 'waiting'].label }}</span
            >
        </div>
        <template v-if="offer">
            <dl class="grid grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-muted-foreground">Letter no.</dt>
                    <dd>{{ offer.reference }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">Issued</dt>
                    <dd>{{ offer.issuedOn }}</dd>
                </div>
                <div>
                    <dt class="text-muted-foreground">
                        {{ offer.reply ? 'Replied' : 'Reply by' }}
                    </dt>
                    <dd>{{ offer.reply ? offer.repliedOn : offer.replyBy }}</dd>
                </div>
            </dl>
            <div class="flex flex-wrap items-center gap-x-5">
                <a
                    :href="`/hr/applications/${application.id}/offers/${offer.id}`"
                    :class="HR_LINK.blue"
                    class="inline-flex items-center max-lg:min-h-11"
                    data-test="offer-print"
                    >Open to print</a
                >
                <button
                    v-if="!settled && offer.reply !== 'accepted'"
                    type="button"
                    :class="HR_LINK.blue"
                    class="max-lg:min-h-11"
                    data-test="offer-replace"
                    @click="emit('issue')"
                >
                    {{
                        offer.reply
                            ? 'Issue a new offer'
                            : 'Issue a corrected letter'
                    }}
                </button>
                <button
                    v-if="!settled && offer.reply"
                    type="button"
                    :class="HR_LINK.blue"
                    class="max-lg:min-h-11"
                    :disabled="processing"
                    data-test="offer-clear"
                    @click="emit('clear')"
                >
                    Change the reply
                </button>
            </div>
        </template>
        <p v-else-if="!settled" class="text-sm text-muted-foreground">
            Not issued yet.
        </p>
        <p v-else class="text-sm text-muted-foreground">
            No offer letter was issued in KPJaya.
        </p>
        <InputError :message="error" />
    </section>
</template>

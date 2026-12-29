<script setup lang="ts">
// The offer letter of a candidate who passed (owner, 28 Dec 2026, prototype idea 19): issue it, print it, record the reply.
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import type { Application } from '@/composables/hr/useApplicationsPage';
import { dots, HR_CHIP, HR_LINK } from '@/lib/hr-ui';
import { OFFER_REPLY } from './offer';

const props = defineProps<{
    application: Application;
    filters?: Record<string, string>;
    error?: string;
}>();
const emit = defineEmits<{ issue: []; saved: [] }>();

const offer = computed(() => props.application.offer ?? null);
const url = computed(
    () => `/hr/applications/${props.application.id}/offers/${offer.value?.id}`,
);
// Once their account was asked for, the reply stays.
const settled = computed(
    () =>
        Boolean(props.application.locumHire) ||
        ['open', 'done'].includes(
            props.application.accountRequest?.status ?? '',
        ),
);
const busy = ref(false);
const record = (reply: 'accepted' | 'declined' | '') => {
    busy.value = true;
    router.post(
        `${url.value}/reply`,
        {
            reply,
            expected_lock_version: offer.value?.lockVersion,
            idempotency_key: crypto.randomUUID(),
            ...props.filters,
        },
        {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => emit('saved'),
            onFinish: () => (busy.value = false),
        },
    );
};
</script>

<template>
    <section
        class="flex flex-col gap-2 rounded-[18px] bg-muted/50 px-4 py-3"
        aria-labelledby="offer-title"
        data-test="application-offer"
    >
        <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
            <h3 id="offer-title" class="text-sm font-semibold">Offer letter</h3>
            <span
                v-if="offer"
                :class="HR_CHIP[OFFER_REPLY[offer.reply ?? 'waiting'].tone]"
                >{{ OFFER_REPLY[offer.reply ?? 'waiting'].label }}</span
            >
            <a
                v-if="offer"
                :href="url"
                :class="HR_LINK.blue"
                class="ml-auto"
                data-test="offer-print"
                >Open to print</a
            >
        </div>
        <p class="text-[13px] text-muted-foreground">
            {{
                offer
                    ? dots(
                          offer.reference,
                          `issued ${offer.issuedOn}`,
                          offer.reply
                              ? `replied ${offer.repliedOn}`
                              : `reply by ${offer.replyBy}`,
                      )
                    : 'Issue the offer, then record the reply.'
            }}
        </p>
        <InputError :message="error" />
        <div v-if="!offer" class="flex">
            <Button data-test="offer-issue" @click="emit('issue')"
                >Issue offer letter</Button
            >
        </div>
        <div v-else-if="!offer.reply" class="flex flex-wrap items-center gap-2">
            <Button
                :disabled="busy"
                data-test="offer-accepted"
                @click="record('accepted')"
                >Accepted</Button
            >
            <Button
                variant="outline"
                class="text-destructive"
                :disabled="busy"
                data-test="offer-declined"
                @click="record('declined')"
                >Declined</Button
            >
            <button
                type="button"
                :class="HR_LINK.blue"
                class="ml-auto"
                data-test="offer-replace"
                @click="emit('issue')"
            >
                Issue a corrected letter
            </button>
        </div>
        <div v-else-if="!settled" class="flex flex-wrap items-center gap-x-5">
            <button
                v-if="offer.reply === 'declined'"
                type="button"
                :class="HR_LINK.blue"
                data-test="offer-again"
                @click="emit('issue')"
            >
                Issue a new offer
            </button>
            <button
                type="button"
                :class="HR_LINK.blue"
                :disabled="busy"
                data-test="offer-clear"
                @click="record('')"
            >
                Change the reply
            </button>
        </div>
    </section>
</template>

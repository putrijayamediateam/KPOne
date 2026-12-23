<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { PageFrame } from '@/components/ui/page-frame';

/**
 * The branch's allergy question switch; each change is recorded. The doctor's check (DSP-23) was removed by the
 * owner on 23 Dec 2026.
 */
const props = defineProps<{
    branch: { id: number; name: string };
    settings: {
        // Clinic operation (owner, 20 Dec 2026): ask every patient about allergy before Complete, not only OTC.
        allergyQuestionRequired?: boolean;
        lockVersion: number;
        // CL3: who last turned the switch and when; null until someone has.
        lastChanged?: { by: string | null; at: string } | null;
    };
    labels: { size: string; controlledMarker: string };
}>();

const busy = ref(false);
const errors = ref<Record<string, string>>({});
const askOn = computed(() => props.settings.allergyQuestionRequired ?? false);
const toggleAsk = () => {
    busy.value = true;
    errors.value = {};
    router.put(
        '/dispensary-settings',
        {
            expected_branch_id: props.branch.id,
            allergy_question_required: !askOn.value,
            lock_version: props.settings.lockVersion,
            retry_key: crypto.randomUUID(),
        },
        {
            preserveScroll: true,
            onError: (failed) => (errors.value = failed),
            onFinish: () => (busy.value = false),
        },
    );
};
// Rebuild page 12 (owner, 23 Dec 2026): the prototype's two cards, Labels and "Dispense, then pay". The allergy
// switch is a tile in the second card and saves exactly as before.
const CARD =
    'min-w-0 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
const TILE = 'rounded-[12px] bg-black/[0.035] px-3 py-2.5 dark:bg-white/5';
const TILE_LABEL = 'block text-[12px] text-muted-foreground';
const TILE_VALUE = 'block text-[15px] font-semibold';
</script>

<template>
    <Head title="Dispensary settings" />
    <PageFrame width="default">
        <SettingsFrame current="dispensary" />
        <div
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[minmax(0,5fr)_minmax(0,7fr)]"
        >
            <section
                :class="CARD"
                aria-labelledby="labels-title"
                data-testid="labels-card"
            >
                <h2 id="labels-title" class="text-[15px] font-bold">Labels</h2>
                <p class="text-[12px] text-muted-foreground">
                    Drug label print
                </p>
                <dl class="mt-3 grid gap-2">
                    <div :class="TILE">
                        <dt :class="TILE_LABEL">Size</dt>
                        <dd :class="TILE_VALUE">{{ labels.size }}</dd>
                    </div>
                    <div :class="TILE">
                        <dt :class="TILE_LABEL">Printer</dt>
                        <dd :class="TILE_VALUE">
                            The computer's default printer
                        </dd>
                    </div>
                    <div :class="TILE">
                        <dt :class="TILE_LABEL">Prints</dt>
                        <dd :class="TILE_VALUE">
                            Clinic, patient, medicine, directions, date
                        </dd>
                    </div>
                    <div :class="TILE">
                        <dt :class="TILE_LABEL">Controlled marker</dt>
                        <dd :class="TILE_VALUE">
                            {{ labels.controlledMarker }}
                        </dd>
                    </div>
                </dl>
            </section>
            <section :class="CARD" aria-labelledby="dispense-pay-title">
                <h2 id="dispense-pay-title" class="text-[15px] font-bold">
                    Dispense, then pay
                </h2>
                <p class="text-[12px] text-muted-foreground">
                    {{ branch.name }}
                </p>
                <div class="mt-3 grid gap-2 sm:grid-cols-3">
                    <div :class="TILE">
                        <span :class="TILE_LABEL">One page</span>
                        <span :class="TILE_VALUE"
                            >Dispense, then "Confirm bill and take RM X"</span
                        >
                    </div>
                    <div :class="TILE">
                        <span :class="TILE_LABEL">Batch picked</span>
                        <span :class="TILE_VALUE">Earliest expiry first</span>
                    </div>
                    <div
                        :class="TILE"
                        class="flex items-start justify-between gap-3"
                        data-testid="allergy-question-setting"
                    >
                        <div class="min-w-0">
                            <span :class="TILE_LABEL">Allergy check</span>
                            <span :class="TILE_VALUE">{{
                                askOn ? 'Every case' : 'OTC cases only'
                            }}</span>
                            <span id="allergy-question-label" class="sr-only"
                                >Ask the patient about allergy on every case
                                before Complete</span
                            >
                            <InputError
                                :message="errors.allergy_question_required"
                            />
                        </div>
                        <div class="flex shrink-0 items-center gap-2">
                            <button
                                type="button"
                                role="switch"
                                :aria-checked="askOn"
                                aria-labelledby="allergy-question-label"
                                :disabled="busy"
                                class="relative inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60 lg:h-[26px]"
                                data-testid="allergy-question-switch"
                                @click="toggleAsk"
                            >
                                <span
                                    class="flex h-[26px] w-11 items-center rounded-full p-0.5 transition-colors"
                                    :class="
                                        askOn
                                            ? 'bg-success'
                                            : 'bg-muted-foreground/40'
                                    "
                                    aria-hidden="true"
                                >
                                    <span
                                        class="block size-[22px] rounded-full bg-background shadow transition-transform"
                                        :class="
                                            askOn
                                                ? 'translate-x-[18px]'
                                                : 'translate-x-0'
                                        "
                                    />
                                </span>
                            </button>
                            <span class="w-7 font-medium" aria-hidden="true">{{
                                askOn ? 'On' : 'Off'
                            }}</span>
                        </div>
                    </div>
                </div>
                <!-- CL3: who last changed a switch, the person first, then the time. -->
                <p
                    class="mt-3 text-[12px] text-muted-foreground"
                    data-testid="dispensary-settings-last-changed"
                >
                    Last changed:
                    <template v-if="settings.lastChanged"
                        ><template v-if="settings.lastChanged.by"
                            >{{ settings.lastChanged.by }} · </template
                        >{{ settings.lastChanged.at }}</template
                    >
                    <template v-else>Not changed yet</template>
                </p>
            </section>
        </div>
    </PageFrame>
</template>

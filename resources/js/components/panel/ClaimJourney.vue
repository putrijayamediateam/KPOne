<script setup lang="ts">
import { computed } from 'vue';

// The claim's stages: Prepared, Submitted, the Panel's decision, then paid (page review 106 and 109, owner, 8 Dec 2026).
// inverse: white marks on the blue Amount due card of the claim pop-up (Billing and Panel page 7, design C).
const props = defineProps<{ status: string; inverse?: boolean }>();

// Rejected and Cancelled stop at the decision; part paid stays at the decision.
const journeyStages = ['Prepared', 'Submitted', 'Decision', 'Paid'] as const;
const journeyStep = (status: string): number =>
    ({
        Prepared: 0,
        Submitted: 1,
        'Panel query': 1,
        Accepted: 2,
        'Partially accepted': 2,
        Rejected: 2,
        Cancelled: 2,
        'Partially paid': 2,
        Paid: 3,
    })[status] ?? 0;
const step = computed(() => journeyStep(props.status));
</script>

<template>
    <ol
        class="flex items-center gap-1.5 text-[12px]"
        aria-label="Claim stages"
        data-testid="claim-journey"
    >
        <template v-for="(stage, index) in journeyStages" :key="stage">
            <li
                v-if="index > 0"
                aria-hidden="true"
                class="h-0.5 min-w-3 flex-1 rounded-full"
                :class="
                    index <= step
                        ? inverse
                            ? 'bg-white'
                            : 'bg-primary'
                        : inverse
                          ? 'bg-white/35'
                          : 'bg-muted'
                "
            />
            <li
                class="flex items-center gap-1 whitespace-nowrap"
                :class="
                    inverse
                        ? 'text-white'
                        : index <= step
                          ? 'text-foreground'
                          : 'text-muted-foreground'
                "
                :aria-current="index === step ? 'step' : undefined"
            >
                <span
                    aria-hidden="true"
                    class="size-2.5 rounded-full"
                    :class="
                        index <= step
                            ? inverse
                                ? 'bg-white'
                                : 'bg-primary'
                            : inverse
                              ? 'ring-[1.5px] ring-white'
                              : 'ring-[1.5px] ring-muted-foreground/50'
                    "
                />
                {{ stage }}
            </li>
        </template>
    </ol>
</template>

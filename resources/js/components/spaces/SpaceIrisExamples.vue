<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import IrisSparkle from '@/components/agents/IrisSparkle.vue';
import { Badge } from '@/components/ui/badge';
import { useIris } from '@/composables/useIris';

// CHAT-IRIS-2 (docs/agents/AI-CHATBOX-DESIGN.md section 0.8): in place of the old preset-question panel, a few example
// questions that open Iris with the question typed. Nothing is sent until the person presses Send in Iris. Shown only when
// the server turns Iris on for this person; the server already left out examples they may not ask.
const props = defineProps<{ examples: string[] }>();

const page = usePage();
const shown = computed(
    () => page.props.iris?.enabled === true && props.examples.length > 0,
);
const { openIris } = useIris();
</script>

<template>
    <section
        v-if="shown"
        class="space-card shadow-card"
        aria-labelledby="space-iris"
        data-test="space-iris"
    >
        <h2 id="space-iris" class="flex items-center gap-2">
            <IrisSparkle :size="18" />
            Ask Iris
            <Badge variant="outline">AI</Badge>
        </h2>
        <p class="space-muted">
            Opens Iris with the question typed. Nothing is sent until you press
            Send.
        </p>
        <div class="space-ask-list" role="group" aria-label="Example questions">
            <button
                v-for="example in examples.slice(0, 3)"
                :key="example"
                type="button"
                class="space-ask-btn"
                aria-haspopup="dialog"
                data-iris-trigger="space"
                @click="openIris(example)"
            >
                {{ example }}
            </button>
        </div>
    </section>
</template>

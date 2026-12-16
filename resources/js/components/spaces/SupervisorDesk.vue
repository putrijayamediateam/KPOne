<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { openRow } from '@/composables/useRowLink';

// Clean Look CA Supervisor home: the "Approvals on your desk" card, drawn beside the hero like the demo. It only links to each source's
// own desk; nothing is decided here.
defineProps<{
    desk: {
        total: number;
        sources: Array<{
            label: string;
            area: string;
            count: number;
            oldest: string | null;
            href: string;
        }>;
    };
}>();

const RC = 2 * Math.PI * 34;
</script>

<template>
    <section
        class="space-card sdesk shadow-card"
        aria-labelledby="sup-desk"
        data-test="supervisor-desk"
    >
        <div class="scards-ringrow">
            <svg
                role="img"
                :aria-label="`${desk.total} approvals waiting for you`"
                viewBox="0 0 84 84"
                class="scards-ring"
            >
                <circle
                    cx="42"
                    cy="42"
                    r="34"
                    fill="none"
                    class="scards-track"
                    stroke-width="9"
                />
                <circle
                    v-if="desk.total > 0"
                    cx="42"
                    cy="42"
                    r="34"
                    fill="none"
                    stroke="#e08a00"
                    stroke-width="9"
                    stroke-linecap="round"
                    :stroke-dasharray="`${RC} ${RC}`"
                    transform="rotate(-90 42 42)"
                />
                <text
                    x="42"
                    y="47"
                    text-anchor="middle"
                    font-size="16"
                    font-weight="700"
                    class="scards-svgtext"
                >
                    {{ desk.total }}
                </text>
            </svg>
            <div class="scards-col">
                <h2 id="sup-desk">Approvals on your desk</h2>
                <p class="space-muted">
                    {{
                        desk.total
                            ? `${desk.total} waiting for your decision`
                            : 'Nothing waiting for your decision'
                    }}
                </p>
            </div>
        </div>
        <ul v-if="desk.sources.length" class="scards-list">
            <li v-for="s in desk.sources" :key="s.label + s.area">
                <div
                    class="scards-row cursor-pointer hover:bg-muted/40"
                    @click="openRow($event, s.href)"
                >
                    <span class="scards-col2">
                        <strong>{{ s.label }}</strong>
                        <span class="space-muted"
                            >{{ s.area
                            }}<template v-if="s.oldest">
                                · oldest {{ s.oldest }}</template
                            ></span
                        >
                    </span>
                    <span class="scards-count">{{ s.count }}</span>
                    <Link :href="s.href" class="scards-btn">Open</Link>
                </div>
            </li>
        </ul>
        <p class="space-muted scards-note">
            You never decide something you recorded yourself; KPJaya sends it to
            another supervisor.
        </p>
    </section>
</template>

<style>
/* On a phone the approvals are the supervisor's job: they come directly under the hero, ahead of the shared "order: 2" cards. */
@media (max-width: 899px) {
    .space-shell[data-classic-frame]
        .space-main.is-day
        > .space-card.sdesk.sdesk.sdesk {
        order: 0;
    }
}
</style>

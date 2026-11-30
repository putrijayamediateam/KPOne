<script setup lang="ts">
import { computed } from 'vue';

export type DoctorHome = {
    branchName: string;
    target: {
        month: string;
        doneText: string;
        goalText: string;
        percent: number;
    } | null;
    waiting: Array<{
        number: string;
        name: string;
        reason: string;
        minutes: number;
        zone: string | null;
    }>;
};

const props = defineProps<{ home: DoctorHome }>();

const RC = 2 * Math.PI * 50;
const targetTitle = computed(() =>
    props.home.target ? `My target, ${props.home.target.month}` : 'My target',
);
const percent = computed(() => props.home.target?.percent ?? 0);
const longest = computed(() =>
    props.home.waiting.reduce((m, w) => Math.max(m, w.minutes), 0),
);
const waitTone = (m: number) =>
    m >= 60 ? 'is-red' : m >= 30 ? 'is-amber' : '';
</script>

<template>
    <div class="dcards" data-test="doctor-cards">
        <section
            class="space-card dcards-target shadow-card"
            aria-labelledby="doc-target"
            data-test="doctor-target"
        >
            <div class="dcards-head">
                <h2 id="doc-target">{{ targetTitle }}</h2>
                <span class="dcards-chip">Only you and your managers</span>
            </div>
            <div class="dcards-ringrow">
                <svg
                    role="img"
                    :aria-label="
                        home.target
                            ? `My target: ${home.target.doneText} of ${home.target.goalText}, ${percent} percent`
                            : 'No target set for you'
                    "
                    viewBox="0 0 120 120"
                    class="dcards-ring"
                >
                    <defs>
                        <linearGradient id="doc-rg" x1="0" y1="0" x2="1" y2="1">
                            <stop offset="0" stop-color="#5ac8fa" />
                            <stop offset="1" stop-color="#0062cc" />
                        </linearGradient>
                    </defs>
                    <circle
                        cx="60"
                        cy="60"
                        r="50"
                        fill="none"
                        class="dcards-track"
                        stroke-width="12"
                    />
                    <circle
                        v-if="home.target"
                        cx="60"
                        cy="60"
                        r="50"
                        fill="none"
                        stroke="url(#doc-rg)"
                        stroke-width="12"
                        stroke-linecap="round"
                        :stroke-dasharray="`${(Math.min(100, percent) / 100) * RC} ${RC}`"
                        transform="rotate(-90 60 60)"
                    />
                    <text
                        x="60"
                        y="60"
                        text-anchor="middle"
                        font-size="24"
                        font-weight="700"
                        class="dcards-svgtext"
                    >
                        {{ home.target ? `${percent}%` : '—' }}
                    </text>
                    <text
                        v-if="home.target"
                        x="60"
                        y="78"
                        text-anchor="middle"
                        font-size="11"
                        class="dcards-svgsub"
                    >
                        of target
                    </text>
                </svg>
                <div class="dcards-col">
                    <span class="space-muted">My sales this month</span>
                    <strong class="dcards-big">{{
                        home.target?.doneText ?? '—'
                    }}</strong>
                    <span class="space-muted">{{
                        home.target
                            ? `of ${home.target.goalText} · net, after discounts`
                            : 'No target set for you yet'
                    }}</span>
                </div>
            </div>
            <p class="space-muted dcards-note">
                Only you and your managers see your target.
            </p>
        </section>

        <section
            class="space-card dcards-now shadow-card"
            aria-labelledby="doc-now"
            data-test="doctor-waiting"
        >
            <div class="dcards-head">
                <h2 id="doc-now">My patients right now</h2>
                <span class="space-muted"
                    ><span class="dcards-live" aria-hidden="true"></span>Live ·
                    your own queue at {{ home.branchName }}</span
                >
            </div>
            <ul class="dcards-tiles">
                <li class="dcards-tile" :class="{ 'is-warn': longest >= 30 }">
                    <span class="space-muted">Waiting for me now</span>
                    <strong>{{ home.waiting.length }}</strong>
                    <span class="space-muted">{{
                        home.waiting.length
                            ? `longest ${longest} min`
                            : 'nobody waiting'
                    }}</span>
                </li>
                <li class="dcards-tile">
                    <span class="space-muted">Patients seen today</span>
                    <strong>—</strong>
                    <span class="space-muted"
                        >with you at {{ home.branchName }}</span
                    >
                </li>
                <li class="dcards-tile">
                    <span class="space-muted">Patients seen this month</span>
                    <strong>—</strong>
                    <span class="space-muted">so far this month</span>
                </li>
                <li class="dcards-tile">
                    <span class="space-muted">Average per patient</span>
                    <strong>—</strong>
                    <span class="space-muted">net sales per patient</span>
                </li>
            </ul>
            <h3 class="dcards-sub">Waiting for me, longest first</h3>
            <ul v-if="home.waiting.length" class="dcards-rows">
                <li
                    v-for="w in home.waiting"
                    :key="w.number"
                    class="dcards-row"
                >
                    <strong class="dcards-no">{{ w.number }}</strong>
                    <span class="dcards-name"
                        >{{ w.name }}
                        <span class="space-muted">· {{ w.reason }}</span></span
                    >
                    <span v-if="w.zone" class="dcards-chip">{{ w.zone }}</span>
                    <span class="dcards-chip" :class="waitTone(w.minutes)"
                        >Waiting {{ w.minutes }} min</span
                    >
                </li>
            </ul>
            <p v-else class="space-muted dcards-empty">
                Nobody is waiting for you right now. Your queue is on My queue.
            </p>
        </section>
    </div>
</template>

<style>
.space-shell[data-classic-frame] .space-main.is-day > .dcards {
    grid-column: 1 / -1;
}
.dcards {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 16px;
    align-items: start;
}
@media (min-width: 1100px) {
    .dcards {
        grid-template-columns: minmax(0, 1fr) minmax(0, 2fr);
    }
}
.dcards-head {
    display: flex;
    align-items: baseline;
    gap: 10px;
    flex-wrap: wrap;
}
.dcards-head h2 {
    margin: 0;
    font-size: 16px;
    font-weight: 600;
}
.dcards-chip {
    display: inline-flex;
    align-items: center;
    font-size: 11.5px;
    font-weight: 600;
    border-radius: 980px;
    padding: 2px 9px;
    background: var(--muted);
    color: var(--foreground);
    white-space: nowrap;
}
.dcards-chip.is-amber {
    background: var(--warning-wash);
    color: var(--warning);
}
.dcards-chip.is-red {
    color: var(--destructive);
}
.dcards-ringrow {
    display: flex;
    align-items: center;
    gap: 16px;
}
.dcards-ring {
    flex: none;
    width: 120px;
    height: 120px;
}
.dcards-track {
    stroke: var(--muted);
}
.dcards-svgtext {
    fill: var(--foreground);
}
.dcards-svgsub {
    fill: var(--muted-foreground);
}
.dcards-col {
    min-width: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.dcards-big {
    font-size: clamp(20px, 6.5vw, 26px);
    font-weight: 700;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
    white-space: nowrap;
}
.dcards-note {
    margin: 0;
    font-size: 12px;
}
.dcards-live {
    display: inline-block;
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--success);
    margin-right: 6px;
    vertical-align: 1px;
}
.dcards-tiles {
    list-style: none;
    margin: 0;
    padding: 0;
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 10px;
}
@media (max-width: 900px) {
    .dcards-tiles {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
.dcards-tile {
    display: flex;
    flex-direction: column;
    gap: 4px;
    min-width: 0;
    padding: 14px 16px;
    border-radius: 14px;
    background: var(--card-quiet, var(--muted));
}
.dcards-tile strong {
    font-size: 30px;
    font-weight: 700;
    letter-spacing: -0.03em;
    line-height: 1.1;
    font-variant-numeric: tabular-nums;
}
.dcards-tile.is-warn {
    background: var(--warning-wash);
}
.dcards-sub {
    margin: 8px 0 0;
    font-size: 13px;
    font-weight: 600;
}
.dcards-rows {
    list-style: none;
    margin: 0;
    padding: 0;
}
.dcards-row {
    display: flex;
    align-items: center;
    gap: 12px;
    min-height: 46px;
    border-top: 1px solid var(--border);
}
.dcards-no {
    flex: none;
    width: 52px;
    font-variant-numeric: tabular-nums;
}
.dcards-name {
    flex: 1;
    min-width: 0;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
}
.dcards-empty-spacer {
    display: none;
}
@media (max-width: 640px) {
    .dcards-row {
        flex-wrap: wrap;
        row-gap: 4px;
        padding: 8px 0;
    }
    .dcards-name {
        flex: 1 1 calc(100% - 64px);
    }
    .dcards-row .dcards-chip:first-of-type {
        margin-left: 64px;
    }
}
.dcards-empty {
    margin: 0;
    padding: 14px 0;
    text-align: center;
}
</style>

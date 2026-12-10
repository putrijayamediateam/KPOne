<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { openRow } from '@/composables/useRowLink';

// MYDAY-PORT: one card of the demo's role homes (HomeDoctor, HomeSup, HomeMA, HomeBM, ...), drawn with the CA home's own `kpca-`
// classes so every role home has the same look. Layout only: each figure, row and link is passed in from a prop the page
// already has; nothing here fetches or decides anything.
export type HomeTile = {
    k: string;
    v: string | number;
    sub: string;
    dot: string;
    warn?: boolean;
    pulse?: boolean;
    href?: string | null;
};
export type HomeRow = {
    key: string;
    title: string;
    sub?: string | null;
    tag?: string;
    tagCls?: string;
    tone?: 'amber' | 'green' | 'red' | 'blue' | 'grey';
    chip?: string | null;
    chipCls?: string;
    btn?: string;
    href?: string | null;
};
export type HomeCard = {
    key: string;
    title: string;
    note?: string | null;
    count?: number | null;
    live?: boolean;
    href?: string | null;
    hrefLabel?: string;
    tiles?: HomeTile[];
    rows?: HomeRow[];
    listTitle?: string;
    listHint?: string;
    empty?: string;
    foot?: string | null;
    ring?: { pct: number; text: string; sub?: string };
    badge?: string;
    stat?: { k: string; v: string; sub: string };
};

const props = defineProps<{
    card: HomeCard;
    variant: 'wide' | 'main' | 'side' | 'aside';
}>();

const id = computed(() => `kph-${props.card.key}`);
const tiles = computed(() => props.card.tiles ?? []);
const rows = computed(() => props.card.rows ?? []);
// The wide card's tiles share the row evenly, up to five a row (the demo's 4- and 5-tile strips).
const tileCols = computed(() => {
    const n = Math.max(tiles.value.length, 1);

    return n <= 5 ? n : n % 3 === 0 ? 3 : 4;
});
const C = 2 * Math.PI * 34;
const ringDash = computed(() => {
    const pct = Math.min(Math.max(props.card.ring?.pct ?? 0, 0), 100);

    return `${((C * pct) / 100).toFixed(1)} ${C.toFixed(1)}`;
});
// Ringgit figures ("RM 172,300.00") never break: "RM" and the figure stay together and the tile sizes the figure to fit.
const isMoney = (v: string | number) => /^RM\s/.test(String(v));
const money = (v: string | number) => String(v).replace(/^RM\s+/, 'RM\u00a0');
const dotColour: Record<NonNullable<HomeRow['tone']>, string> = {
    amber: '#ff9f0a',
    green: '#34c759',
    red: '#ff3b30',
    blue: '#007aff',
    grey: '#c7c7cc',
};
</script>

<template>
    <section
        class="kpca-card kpca-plain"
        :class="{
            'kpca-small': variant === 'side',
            'kpca-full': variant === 'wide',
        }"
        :aria-labelledby="id"
        :data-test="`home-card-${card.key}`"
    >
        <!-- The doctor's target: title and chip on top, then the ring beside the figure (HomeDoctor). -->
        <template v-if="variant === 'aside' && card.stat">
            <div class="kpca-head">
                <h2 :id="id">{{ card.title }}</h2>
                <span v-if="card.badge" class="kpca-badge">{{
                    card.badge
                }}</span>
            </div>
            <div class="kpca-rt-head">
                <svg
                    v-if="card.ring"
                    role="img"
                    :aria-label="`${card.title}: ${card.ring.text} ${card.ring.sub ?? ''}`"
                    viewBox="0 0 84 84"
                    class="kpca-ring is-big"
                >
                    <circle
                        cx="42"
                        cy="42"
                        r="34"
                        fill="none"
                        class="kpca-ring-track"
                        stroke-width="9"
                    />
                    <circle
                        v-if="card.ring.pct > 0"
                        cx="42"
                        cy="42"
                        r="34"
                        fill="none"
                        stroke="#007aff"
                        stroke-width="9"
                        stroke-linecap="round"
                        :stroke-dasharray="ringDash"
                        transform="rotate(-90 42 42)"
                    />
                    <text
                        x="42"
                        :y="card.ring.sub ? 44 : 47"
                        text-anchor="middle"
                        font-size="16"
                        font-weight="700"
                        class="kpca-ring-text"
                    >
                        {{ card.ring.text }}
                    </text>
                    <text
                        v-if="card.ring.sub"
                        x="42"
                        y="58"
                        text-anchor="middle"
                        font-size="9"
                        class="kpca-ring-sub"
                    >
                        {{ card.ring.sub }}
                    </text>
                </svg>
                <div class="kpca-stat">
                    <span class="kpca-fact-k">{{ card.stat.k }}</span>
                    <strong>{{ card.stat.v }}</strong>
                    <span class="kpca-hint">{{ card.stat.sub }}</span>
                </div>
            </div>
        </template>
        <div v-else-if="variant === 'aside' && card.ring" class="kpca-rt-head">
            <svg
                role="img"
                :aria-label="`${card.title}: ${card.ring.text} ${card.ring.sub ?? ''}`"
                viewBox="0 0 84 84"
                class="kpca-ring"
            >
                <circle
                    cx="42"
                    cy="42"
                    r="34"
                    fill="none"
                    class="kpca-ring-track"
                    stroke-width="9"
                />
                <circle
                    v-if="card.ring.pct > 0"
                    cx="42"
                    cy="42"
                    r="34"
                    fill="none"
                    stroke="#007aff"
                    stroke-width="9"
                    stroke-linecap="round"
                    :stroke-dasharray="ringDash"
                    transform="rotate(-90 42 42)"
                />
                <text
                    x="42"
                    :y="card.ring.sub ? 44 : 47"
                    text-anchor="middle"
                    font-size="16"
                    font-weight="700"
                    class="kpca-ring-text"
                >
                    {{ card.ring.text }}
                </text>
                <text
                    v-if="card.ring.sub"
                    x="42"
                    y="58"
                    text-anchor="middle"
                    font-size="9"
                    class="kpca-ring-sub"
                >
                    {{ card.ring.sub }}
                </text>
            </svg>
            <div class="min-w-0">
                <h2 :id="id">{{ card.title }}</h2>
                <p v-if="card.note" class="kpca-sub">{{ card.note }}</p>
            </div>
        </div>
        <div v-else class="kpca-head">
            <h2 :id="id">{{ card.title }}</h2>
            <span v-if="card.count != null" class="kpca-count">{{
                card.count
            }}</span>
            <span v-if="card.note" class="kpca-sub"
                ><span
                    v-if="card.live"
                    class="kpca-live"
                    aria-hidden="true"
                />{{ card.note }}</span
            >
            <Link v-if="card.href" :href="card.href" class="kpca-head-link"
                >{{ card.hrefLabel ?? 'Open' }} →</Link
            >
        </div>

        <div
            v-if="tiles.length"
            :class="variant === 'wide' ? 'kpca-tiles' : 'kpca-mini'"
            :style="
                variant === 'wide'
                    ? { '--kph-cols': String(tileCols) }
                    : undefined
            "
        >
            <component
                :is="t.href ? Link : 'div'"
                v-for="t in tiles"
                :key="t.k"
                :href="t.href ?? undefined"
                class="kpca-tile"
                :class="{ 'is-warn': t.warn, 'is-money': isMoney(t.v) }"
                :aria-label="`${t.k}: ${t.v}, ${t.sub}`"
            >
                <span class="kpca-tile-k"
                    ><span
                        class="kpca-dot"
                        :class="{ 'is-pulse': t.pulse }"
                        :style="{ background: t.dot, '--dot': t.dot }"
                        aria-hidden="true"
                    /><span>{{ t.k }}</span></span
                >
                <span
                    class="kpca-tile-v"
                    :class="{
                        'is-long': !isMoney(t.v) && String(t.v).length > 6,
                    }"
                    >{{ money(t.v) }}</span
                >
                <span class="kpca-tile-sub" :class="{ 'is-warn': t.warn }">{{
                    t.sub
                }}</span>
            </component>
        </div>

        <!-- Wide card: a list under the tiles, like "Waiting, longest first". -->
        <div
            v-if="variant === 'wide' && (rows.length || card.listTitle)"
            class="kpca-wait"
        >
            <div v-if="card.listTitle" class="kpca-wait-head">
                <h3>{{ card.listTitle }}</h3>
                <span v-if="card.listHint" class="kpca-hint">{{
                    card.listHint
                }}</span>
            </div>
            <div class="kpca-wait-list">
                <component
                    :is="r.href ? Link : 'div'"
                    v-for="r in rows"
                    :key="r.key"
                    :href="r.href ?? undefined"
                    class="kpca-wait-row"
                >
                    <span v-if="r.tag" class="kpca-wait-no">{{ r.tag }}</span>
                    <span class="kpca-wait-name"
                        >{{ r.title }}
                        <span v-if="r.sub" class="kpca-wait-doc"
                            >· {{ r.sub }}</span
                        ></span
                    >
                    <span v-if="r.chip" class="kpca-chip" :class="r.chipCls">{{
                        r.chip
                    }}</span>
                </component>
                <p v-if="!rows.length && card.empty" class="kpca-empty">
                    {{ card.empty }}
                </p>
            </div>
        </div>

        <!-- Main card: the demo's tagged rows, each with its button. -->
        <div v-else-if="variant === 'main' && rows.length" class="kpca-next">
            <div
                v-for="r in rows"
                :key="r.key"
                class="kpca-row"
                :class="r.href && 'cursor-pointer hover:bg-muted/40'"
                @click="openRow($event, r.href)"
            >
                <span
                    v-if="r.tag"
                    class="kpca-tag"
                    :class="r.tagCls"
                    aria-hidden="true"
                    >{{ r.tag }}</span
                >
                <span
                    v-else-if="r.tone"
                    class="kpca-me-dot"
                    :style="{ background: dotColour[r.tone] }"
                    aria-hidden="true"
                />
                <span class="kpca-row-text">
                    <span class="kpca-row-title"
                        ><span>{{ r.title }}</span
                        ><span
                            v-if="r.chip"
                            class="kpca-row-chip"
                            :class="r.chipCls"
                            >{{ r.chip }}</span
                        ></span
                    >
                    <span v-if="r.sub" class="kpca-row-sub">{{ r.sub }}</span>
                </span>
                <Link
                    v-if="r.href"
                    :href="r.href"
                    class="kpca-soft-btn kpca-row-btn"
                    >{{ r.btn ?? 'Open' }}</Link
                >
            </div>
        </div>

        <!-- Side and aside cards: compact rows. -->
        <div
            v-else-if="
                (variant === 'side' || variant === 'aside') && rows.length
            "
            class="kpca-side-list"
        >
            <component
                :is="r.href ? Link : 'div'"
                v-for="r in rows"
                :key="r.key"
                :href="r.href ?? undefined"
                class="kpca-me-row"
            >
                <span
                    v-if="r.tag"
                    class="kpca-tag is-small"
                    :class="r.tagCls"
                    aria-hidden="true"
                    >{{ r.tag }}</span
                >
                <span
                    v-else
                    class="kpca-me-dot"
                    :style="
                        r.tone ? { background: dotColour[r.tone] } : undefined
                    "
                    aria-hidden="true"
                />
                <span class="kpca-row-text"
                    ><span class="kpca-me-k">{{ r.title }}</span
                    ><span v-if="r.sub" class="kpca-row-sub">{{
                        r.sub
                    }}</span></span
                >
                <span v-if="r.chip" class="kpca-chip" :class="r.chipCls">{{
                    r.chip
                }}</span>
                <span
                    v-if="r.btn && r.href"
                    class="kpca-soft-btn kpca-row-btn"
                    >{{ r.btn }}</span
                >
                <span
                    v-else-if="r.href"
                    class="kpca-me-arrow"
                    aria-hidden="true"
                    >›</span
                >
            </component>
        </div>

        <p
            v-if="
                variant !== 'wide' &&
                !rows.length &&
                !tiles.length &&
                card.empty
            "
            class="kpca-empty"
        >
            {{ card.empty }}
        </p>
        <span v-if="card.foot" class="kpca-foot">{{ card.foot }}</span>
    </section>
</template>

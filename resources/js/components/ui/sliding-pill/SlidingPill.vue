<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';

// Owner, 7 Dec 2026 (page review 15): every pill choice slides one highlight to the chosen option, the same smooth
// 0.3 s ease as the triage zone. Put <SlidingPill /> first inside a pill group; it finds the chosen child by its
// aria state (pressed, checked, selected, current) or a checked radio, and follows it as the choice changes. Until
// it is placed the group keeps its own highlight, so nothing is lost before the page is interactive.
// Only a new choice slides; when the chosen option only changes size (a count refreshing) the pill snaps with it.
// `remember` names a group that is drawn again on the next page (tabs that are links): the pill then slides in from
// where it was in the row when the link was pressed. The place is noted inside the row, not on the screen, so a row
// that sits higher or lower on the next page (a longer header) still slides straight along, never at a slant.
const props = withDefaults(
    defineProps<{ pillClass?: string; remember?: string }>(),
    {
        pillClass:
            'bg-card shadow-[0_1px_2px_rgba(0,0,0,0.06),0_2px_8px_rgba(0,0,0,0.05)] dark:bg-white/12',
        remember: undefined,
    },
);

const CHOSEN =
    ':scope > [aria-pressed="true"], :scope > [aria-checked="true"], :scope > [aria-selected="true"], :scope > [aria-current="page"], :scope > [aria-current="true"], :scope > :has(input:checked)';
const SLIDE_MS = 300;
// A link's next page normally draws within this time; an older note is from an earlier visit and is ignored.
const REMEMBER_MS = 3000;

type Box = { x: number; y: number; w: number; h: number; r: string };
const pill = ref<HTMLElement | null>(null);
const box = ref<Box | null>(null);
const animate = ref(false);
const empty = ref(false);
let group: HTMLElement | null = null;
let resize: ResizeObserver | undefined;
let mutate: MutationObserver | undefined;
let anchor: MutationObserver | undefined;
let watched: HTMLElement | null = null;
let slidUntil = 0;

const storageKey = () => `kp-pill:${props.remember}`;

// Moves the pill with no animation, then turns the animation back on for the next choice.
const snap = async (next: Box) => {
    animate.value = false;
    box.value = next;
    await nextTick();
    void pill.value?.offsetWidth;
    animate.value = true;
};

const remembered = (next: Box): Box | null => {
    if (!props.remember || !group) {
        return null;
    }

    try {
        const note = JSON.parse(
            sessionStorage.getItem(storageKey()) ?? 'null',
        ) as (Omit<Box, 'r'> & { at: number }) | null;
        sessionStorage.removeItem(storageKey());

        if (!note || Date.now() - note.at > REMEMBER_MS) {
            return null;
        }

        return { ...next, x: note.x, y: note.y, w: note.w, h: note.h };
    } catch {
        return null;
    }
};

// Pressing an option of a remembered group notes where the pill is, for the next page.
const note = () => {
    if (!props.remember || !watched || !box.value) {
        return;
    }

    try {
        sessionStorage.setItem(
            storageKey(),
            JSON.stringify({
                x: box.value.x,
                y: box.value.y,
                w: box.value.w,
                h: box.value.h,
                at: Date.now(),
            }),
        );
    } catch {
        // Storage full or blocked: the next page simply shows the pill in place.
    }
};

const lcm = (a: number, b: number) => {
    let x = a;

    while (x % b) x += a;

    return x;
};

// Owner, 29 Dec 2026: options that need more than one row share full rows (7 days = 4 and 3), so no empty hole is left.
// A row that scrolls sideways (tabs on a phone) is left alone.
const arrange = () => {
    if (!group || typeof getComputedStyle !== 'function') return;
    delete group.dataset.rows;
    const options = Array.from(group.children).filter(
        (e): e is HTMLElement =>
            e instanceof HTMLElement &&
            !e.matches('.kp-pill, .absolute, .sr-only') &&
            e.offsetWidth > 0,
    );
    const style = getComputedStyle(group);

    if (
        options.length < 3 ||
        style.display.includes('grid') ||
        style.flexWrap !== 'wrap' ||
        options.every((e) => e.offsetTop === options[0].offsetTop)
    ) {
        return;
    }

    // An option keeps 28 px of side padding on one row and 8 px in full rows (app.css).
    const widths = options.map((e) => e.scrollWidth - 20);
    const count = options.length;
    group.style.setProperty('--kp-cols', '1');
    group.dataset.rows = '1';
    const space = group.clientWidth - 6;
    let perRow = 1;

    for (let rows = 2; rows <= count; rows++) {
        const size = Math.ceil(count / rows);
        const fits = widths.every((_, i) => {
            const start = i - (i % size);
            const row = widths.slice(start, start + size);

            return Math.max(...row) * row.length + 2 * (row.length - 1) <= space;
        });

        if (fits) {
            perRow = size;
            break;
        }
    }

    const last = count % perRow || perRow;
    const cols = lcm(perRow, last);
    group.style.setProperty('--kp-cols', String(cols));
    group.dataset.rows = String(Math.ceil(count / perRow));
    options.forEach((e, i) =>
        e.style.setProperty(
            '--kp-span',
            String(cols / (i >= count - last ? last : perRow)),
        ),
    );
};

const place = async () => {
    arrange();
    const chosen = group?.querySelector<HTMLElement>(CHOSEN) ?? null;

    if (!chosen) {
        // Nothing chosen, or a moment between two choices while the page updates: hide the pill but keep its place, so
        // the next choice still slides from here.
        empty.value = true;

        return;
    }

    if (chosen.offsetWidth === 0) {
        // Hidden (a phone-only or desktop-only group): no pill, and the next showing does not slide in.
        box.value = null;
        animate.value = false;
        group?.classList.remove('kp-sliding');

        return;
    }

    const newChoice = chosen !== watched;

    if (newChoice) {
        if (watched) resize?.unobserve(watched);
        resize?.observe(chosen);
        watched = chosen;
    }

    empty.value = false;
    // kp-sliding makes the group the offset parent, so add it before reading the chosen option's offsets; read first,
    // a group without its own `relative` counted its left offset twice until the next resize.
    group?.classList.add('kp-sliding');
    const next = {
        x: chosen.offsetLeft,
        y: chosen.offsetTop,
        w: chosen.offsetWidth,
        h: chosen.offsetHeight,
        r: getComputedStyle(chosen).borderRadius,
    };

    if (box.value === null) {
        const from = remembered(next);

        if (from) {
            // Arriving from a link in the same group on the page before: start where the pill was, then slide.
            await snap(from);
            slidUntil = Date.now() + SLIDE_MS;
            box.value = next;

            return;
        }

        await snap(next);

        return;
    }

    if (newChoice) {
        slidUntil = Date.now() + SLIDE_MS;
        box.value = next;
    } else if (Date.now() < slidUntil) {
        // Still sliding: aim the running slide at the new size instead of cutting it short.
        box.value = next;
    } else {
        // The same choice only changed size or place (a count refreshed): follow it at once, with no wobble.
        await snap(next);
    }
};

onMounted(() => {
    group = pill.value?.parentElement ?? null;

    if (!group) {
        return;
    }

    resize =
        typeof ResizeObserver !== 'undefined'
            ? new ResizeObserver(() => void place())
            : undefined;
    resize?.observe(group);
    mutate = new MutationObserver(() => void place());
    mutate.observe(group, {
        subtree: true,
        childList: true,
        attributes: true,
        attributeFilter: [
            'aria-pressed',
            'aria-checked',
            'aria-selected',
            'aria-current',
        ],
    });
    // Vue rewrites the class list of a group with its own :class (a hub row's fade), which drops kp-sliding and leaves
    // the pill anchored to the page; put it back while the pill is showing.
    anchor = new MutationObserver(() => {
        if (box.value && group && !group.classList.contains('kp-sliding')) {
            group.classList.add('kp-sliding');
        }
    });
    anchor.observe(group, { attributes: true, attributeFilter: ['class'] });
    group.addEventListener('change', place);
    group.addEventListener('click', note, true);
    void nextTick(place);
    // The web font changes the option widths, so a row that wrapped is arranged again.
    void document.fonts?.ready?.then(() => place());
});

onBeforeUnmount(() => {
    resize?.disconnect();
    mutate?.disconnect();
    anchor?.disconnect();
    group?.removeEventListener('change', place);
    group?.removeEventListener('click', note, true);
    group?.classList.remove('kp-sliding');
});

defineExpose({ place });
</script>

<template>
    <span
        ref="pill"
        aria-hidden="true"
        class="kp-pill pointer-events-none absolute top-0 left-0 ease-out motion-reduce:transition-none"
        :class="[
            props.pillClass,
            animate
                ? 'transition-[translate,width,height,background-color] duration-300'
                : '',
            box && !empty ? '' : 'invisible',
        ]"
        :style="
            box
                ? {
                      translate: `${box.x}px ${box.y}px`,
                      width: `${box.w}px`,
                      height: `${box.h}px`,
                      borderRadius: box.r,
                  }
                : undefined
        "
    />
</template>

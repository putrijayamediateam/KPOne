<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

// The clinic time spelled by tablets (owner, 31 Dec 2026). They scatter from the pointer and gather again.
// From 1024 px the hour stands left of `card` and the minutes right; on a smaller screen the time fills `slotEl`.
const props = defineProps<{
    time: string;
    card: HTMLElement | null;
    slotEl: HTMLElement | null;
}>();

type Dot = {
    x: number;
    y: number;
    vx: number;
    vy: number;
    tx: number;
    ty: number;
    colour: string;
};

const canvas = ref<HTMLCanvasElement | null>(null);
const still = () => matchMedia('(prefers-reduced-motion: reduce)').matches;
let pen: CanvasRenderingContext2D | null = null;
const dots: Dot[] = [];
let width = 0;
let height = 0;
let radius = 4;
let wide = false;
let frame = 0;
let red = 0;
let leaving = false;
let mounted = true;
let observer: ResizeObserver | undefined;
let cardObserver: ResizeObserver | undefined;
const pointer = { x: -999, y: -999 };

const colours = () =>
    document.documentElement.classList.contains('dark')
        ? ['#4d94ff', '#f5f5f7', '#7fb2ff', '#4d94ff', '#ffcb45']
        : ['#006ae0', '#0f4fa8', '#5ba0f2', '#006ae0', '#ffb51f'];

/** The points that spell the two texts, read from a hidden drawing of them. */
const spell = (left: string, right: string): [number, number][] => {
    const sheet = document.createElement('canvas');
    sheet.width = width;
    sheet.height = height;
    const ink = sheet.getContext('2d', { willReadFrequently: true });

    if (!ink || !canvas.value || !props.card) {
        return [];
    }

    const origin = canvas.value.getBoundingClientRect();
    const side = props.card.getBoundingClientRect().left - origin.left;
    const slot = props.slotEl?.getBoundingClientRect();
    const size = wide ? Math.min(side * 0.72, height * 0.62) : 104;
    const gap = wide ? Math.max(7, size / 28) : 6.2;
    radius = gap * 0.42;
    ink.textAlign = 'center';
    ink.textBaseline = 'middle';
    ink.font = `800 ${size}px ${getComputedStyle(document.body).fontFamily}`;

    if (wide) {
        ink.fillText(left, side / 2 + 6, height * 0.52);
        ink.fillText(right, width - side / 2 - 6, height * 0.52);
    } else {
        ink.letterSpacing = '2px';
        ink.fillText(
            left === 'Hi' ? 'Hi' : `${left}:${right}`,
            width / 2,
            (slot ? slot.top + slot.height / 2 : 0) - origin.top + 6,
        );
    }

    const { data } = ink.getImageData(0, 0, width, height);
    const points: [number, number][] = [];

    for (let y = gap / 2; y < height; y += gap) {
        for (let x = gap / 2; x < width; x += gap) {
            if (data[(Math.floor(y) * width + Math.floor(x)) * 4 + 3] > 130) {
                points.push([x, y]);
            }
        }
    }

    return points;
};

const aim = (left: string, right: string) => {
    const points = spell(left, right);
    const palette = colours();
    const first = dots.length === 0;

    while (dots.length < points.length) {
        const i = dots.length;
        dots.push({
            x: Math.random() * width,
            y: first ? -Math.random() * height * 0.6 : Math.random() * height,
            vx: 0,
            vy: 0,
            tx: 0,
            ty: 0,
            colour: palette[(i * 7 + (i >> 3)) % 23 === 0 ? 4 : (i * 5) % 4],
        });
    }

    dots.sort(() => Math.random() - 0.5);
    // A dot the text does not need waits outside the screen.
    dots.forEach((dot, i) => {
        [dot.tx, dot.ty] = points[i] ?? [
            dot.x < width / 2 ? -30 : width + 30,
            dot.y,
        ];

        if (still()) {
            dot.x = dot.tx;
            dot.y = dot.ty;
        }
    });
    wake();
};

const draw = () => {
    frame = 0;

    if (!pen) {
        return;
    }

    pen.clearRect(0, 0, width, height);
    red = Math.max(0, red - 1);
    const reach = wide ? 95 : 46;
    let moving = red > 0;

    for (const dot of dots) {
        const dx = dot.x - pointer.x;
        const dy = dot.y - pointer.y;
        const distance = Math.hypot(dx, dy) || 1;

        if (distance < reach) {
            dot.vx += (dx / distance) * (reach - distance) * 0.09;
            dot.vy += (dy / distance) * (reach - distance) * 0.09;
        }

        dot.vx = (dot.vx + (dot.tx - dot.x) * 0.035) * 0.84;
        dot.vy = (dot.vy + (dot.ty - dot.y) * 0.035) * 0.84;
        dot.x += dot.vx;
        dot.y += dot.vy;
        moving ||= Math.abs(dot.vx) + Math.abs(dot.vy) > 0.03;
        pen.fillStyle = red > 0 ? '#d92d20' : dot.colour;
        pen.beginPath();
        pen.arc(dot.x, dot.y, radius, 0, 7);
        pen.fill();
    }

    // Once every tablet is at rest nothing is drawn until the next wake.
    if (moving) {
        wake();
    }
};

const wake = () => {
    if (!frame && (mounted || leaving)) {
        frame = requestAnimationFrame(draw);
    }
};

const showTime = () => aim(props.time.slice(0, 2), props.time.slice(3, 5));

const fit = () => {
    if (!canvas.value || leaving) {
        return;
    }

    width = Math.round(canvas.value.clientWidth);
    height = Math.round(canvas.value.clientHeight);
    wide = width >= 1024;

    if (!width || !height) {
        return;
    }

    const scale = devicePixelRatio || 1;
    canvas.value.width = width * scale;
    canvas.value.height = height * scale;
    pen = canvas.value.getContext('2d');
    pen?.scale(scale, scale);
    showTime();
};

const jolt = (force: number) => {
    if (still()) {
        return;
    }

    for (const dot of dots) {
        dot.vx += (Math.random() - 0.5) * force;
        dot.vy += (Math.random() - 0.5) * force;
    }

    wake();
};

const move = (event: PointerEvent) => {
    const box = canvas.value?.getBoundingClientRect();

    if (!box || still()) {
        return;
    }

    pointer.x = event.clientX - box.left;
    pointer.y = event.clientY - box.top;
    wake();
};

const away = () => {
    pointer.x = pointer.y = -999;
    wake();
};

/** A finger leaves no hover behind, so the tablets gather again. */
const lift = (event: PointerEvent) => {
    if (event.pointerType !== 'mouse') {
        away();
    }
};

defineExpose({
    /** One key typed. */
    key: () => jolt(7),
    /** The sign-in was refused. */
    refuse: () => {
        red = still() ? 0 : 60;
        jolt(34);
    },
    /** Signed in: moves the drawing into `host`, which outlives this page, and greets for a moment. */
    greet: (host: HTMLElement) => {
        if (!canvas.value) {
            return;
        }

        leaving = true;
        host.replaceWith(canvas.value);
        aim('Hi', ':)');
        setTimeout(() => (leaving = false), 1500);
    },
});

watch(() => props.time, showTime);

onMounted(async () => {
    window.addEventListener('pointermove', move);
    window.addEventListener('pointerup', lift);
    document.documentElement.addEventListener('pointerleave', away);
    await document.fonts?.ready;

    if (canvas.value && mounted) {
        observer = new ResizeObserver(fit);
        observer.observe(canvas.value);
    }

    // On a small screen the card is centred, so a taller card (an error line) moves the time too.
    if (observer && props.card) {
        cardObserver = new ResizeObserver(() => !wide && fit());
        cardObserver.observe(props.card);
    }
});

onBeforeUnmount(() => {
    mounted = false;
    observer?.disconnect();
    cardObserver?.disconnect();
    window.removeEventListener('pointermove', move);
    window.removeEventListener('pointerup', lift);
    document.documentElement.removeEventListener('pointerleave', away);

    if (!leaving) {
        cancelAnimationFrame(frame);
    }
});
</script>

<template>
    <canvas
        ref="canvas"
        aria-hidden="true"
        data-pill-clock
        class="pointer-events-none absolute inset-0 size-full"
    />
</template>

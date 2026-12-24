<script setup lang="ts">
import type { TvTheme } from '@/lib/tv-themes';

// TV themes (owner, 23 Dec 2026, drawing v2): the festival background behind the waiting-room TV and its preview.
// Faint patterns and slow light only; it never covers the queue number. Motion stops for reduced-motion screens.
defineProps<{ theme: TvTheme }>();
</script>

<template>
    <svg
        class="pointer-events-none absolute inset-0 size-full"
        viewBox="0 0 1600 900"
        preserveAspectRatio="xMidYMid slice"
        aria-hidden="true"
        data-testid="tv-theme-backdrop"
    >
        <defs>
            <filter id="tv-blur-wide">
                <feGaussianBlur stdDeviation="90" />
            </filter>
            <filter id="tv-blur-soft">
                <feGaussianBlur stdDeviation="6" />
            </filter>
            <pattern
                id="tv-islamic"
                width="80"
                height="80"
                patternUnits="userSpaceOnUse"
            >
                <g fill="none" stroke="#d8b65a" stroke-width="1">
                    <polygon
                        points="70.0,40.0 57.2,47.1 61.2,61.2 47.1,57.2 40.0,70.0 32.9,57.2 18.8,61.2 22.8,47.1 10.0,40.0 22.8,32.9 18.8,18.8 32.9,22.8 40.0,10.0 47.1,22.8 61.2,18.8 57.2,32.9"
                    />
                    <polygon
                        points="30.0,0.0 17.2,7.1 21.2,21.2 7.1,17.2 0.0,30.0 -7.1,17.2 -21.2,21.2 -17.2,7.1 -30.0,0.0 -17.2,-7.1 -21.2,-21.2 -7.1,-17.2 -0.0,-30.0 7.1,-17.2 21.2,-21.2 17.2,-7.1"
                    />
                    <polygon
                        points="110.0,0.0 97.2,7.1 101.2,21.2 87.1,17.2 80.0,30.0 72.9,17.2 58.8,21.2 62.8,7.1 50.0,0.0 62.8,-7.1 58.8,-21.2 72.9,-17.2 80.0,-30.0 87.1,-17.2 101.2,-21.2 97.2,-7.1"
                    />
                    <polygon
                        points="30.0,80.0 17.2,87.1 21.2,101.2 7.1,97.2 0.0,110.0 -7.1,97.2 -21.2,101.2 -17.2,87.1 -30.0,80.0 -17.2,72.9 -21.2,58.8 -7.1,62.8 -0.0,50.0 7.1,62.8 21.2,58.8 17.2,72.9"
                    />
                    <polygon
                        points="110.0,80.0 97.2,87.1 101.2,101.2 87.1,97.2 80.0,110.0 72.9,97.2 58.8,101.2 62.8,87.1 50.0,80.0 62.8,72.9 58.8,58.8 72.9,62.8 80.0,50.0 87.1,62.8 101.2,58.8 97.2,72.9"
                    />
                    <circle cx="40" cy="40" r="10" />
                </g>
            </pattern>
            <pattern
                id="tv-cloud"
                width="120"
                height="70"
                patternUnits="userSpaceOnUse"
            >
                <g fill="none" stroke="#e9c46a" stroke-width="1.2">
                    <path
                        d="M10 50 q10 -20 30 -10 q5 -18 25 -8 q15 -10 25 5 q10 0 10 13"
                    />
                    <path d="M70 22 q8 -12 20 -5 q10 -6 15 5" />
                </g>
            </pattern>
        </defs>
        <template v-if="theme === 'normal'">
            <circle
                class="tv-drift"
                cx="300"
                cy="150"
                r="340"
                fill="#1e6bd6"
                opacity="0.35"
                filter="url(#tv-blur-wide)"
            />
            <circle
                class="tv-drift tv-drift-slow"
                cx="1400"
                cy="800"
                r="380"
                fill="#5b3fd1"
                opacity="0.25"
                filter="url(#tv-blur-wide)"
            />
        </template>
        <template v-else-if="theme === 'raya'">
            <rect
                class="tv-pan"
                width="1760"
                height="1060"
                x="-80"
                y="-80"
                fill="url(#tv-islamic)"
                opacity="0.16"
            />
            <circle
                class="tv-glow"
                cx="1400"
                cy="150"
                r="380"
                fill="#d8b65a"
                opacity="0.18"
                filter="url(#tv-blur-wide)"
            />
        </template>
        <template v-else-if="theme === 'cny'">
            <rect
                class="tv-pan"
                width="1760"
                height="1060"
                x="-80"
                y="-80"
                fill="url(#tv-cloud)"
                opacity="0.18"
            />
            <circle
                class="tv-glow"
                cx="220"
                cy="760"
                r="380"
                fill="#ff8a3d"
                opacity="0.18"
                filter="url(#tv-blur-wide)"
            />
        </template>
        <template v-else-if="theme === 'deepavali'">
            <g transform="translate(1400 760)" opacity="0.22">
                <g
                    class="tv-spin"
                    fill="none"
                    stroke="#f4b860"
                    stroke-width="1.2"
                >
                    <circle cx="0" cy="0" r="40" />
                    <ellipse
                        cx="40.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(0 40.0 0.0)"
                    />
                    <ellipse
                        cx="34.6"
                        cy="20.0"
                        rx="7"
                        ry="3"
                        transform="rotate(30 34.6 20.0)"
                    />
                    <ellipse
                        cx="20.0"
                        cy="34.6"
                        rx="7"
                        ry="3"
                        transform="rotate(60 20.0 34.6)"
                    />
                    <ellipse
                        cx="0.0"
                        cy="40.0"
                        rx="7"
                        ry="3"
                        transform="rotate(90 0.0 40.0)"
                    />
                    <ellipse
                        cx="-20.0"
                        cy="34.6"
                        rx="7"
                        ry="3"
                        transform="rotate(120 -20.0 34.6)"
                    />
                    <ellipse
                        cx="-34.6"
                        cy="20.0"
                        rx="7"
                        ry="3"
                        transform="rotate(150 -34.6 20.0)"
                    />
                    <ellipse
                        cx="-40.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(180 -40.0 0.0)"
                    />
                    <ellipse
                        cx="-34.6"
                        cy="-20.0"
                        rx="7"
                        ry="3"
                        transform="rotate(210 -34.6 -20.0)"
                    />
                    <ellipse
                        cx="-20.0"
                        cy="-34.6"
                        rx="7"
                        ry="3"
                        transform="rotate(240 -20.0 -34.6)"
                    />
                    <ellipse
                        cx="-0.0"
                        cy="-40.0"
                        rx="7"
                        ry="3"
                        transform="rotate(270 -0.0 -40.0)"
                    />
                    <ellipse
                        cx="20.0"
                        cy="-34.6"
                        rx="7"
                        ry="3"
                        transform="rotate(300 20.0 -34.6)"
                    />
                    <ellipse
                        cx="34.6"
                        cy="-20.0"
                        rx="7"
                        ry="3"
                        transform="rotate(330 34.6 -20.0)"
                    />
                    <circle cx="0" cy="0" r="70" />
                    <ellipse
                        cx="70.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(0 70.0 0.0)"
                    />
                    <ellipse
                        cx="64.7"
                        cy="26.8"
                        rx="7"
                        ry="3"
                        transform="rotate(22 64.7 26.8)"
                    />
                    <ellipse
                        cx="49.5"
                        cy="49.5"
                        rx="7"
                        ry="3"
                        transform="rotate(45 49.5 49.5)"
                    />
                    <ellipse
                        cx="26.8"
                        cy="64.7"
                        rx="7"
                        ry="3"
                        transform="rotate(68 26.8 64.7)"
                    />
                    <ellipse
                        cx="0.0"
                        cy="70.0"
                        rx="7"
                        ry="3"
                        transform="rotate(90 0.0 70.0)"
                    />
                    <ellipse
                        cx="-26.8"
                        cy="64.7"
                        rx="7"
                        ry="3"
                        transform="rotate(112 -26.8 64.7)"
                    />
                    <ellipse
                        cx="-49.5"
                        cy="49.5"
                        rx="7"
                        ry="3"
                        transform="rotate(135 -49.5 49.5)"
                    />
                    <ellipse
                        cx="-64.7"
                        cy="26.8"
                        rx="7"
                        ry="3"
                        transform="rotate(158 -64.7 26.8)"
                    />
                    <ellipse
                        cx="-70.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(180 -70.0 0.0)"
                    />
                    <ellipse
                        cx="-64.7"
                        cy="-26.8"
                        rx="7"
                        ry="3"
                        transform="rotate(202 -64.7 -26.8)"
                    />
                    <ellipse
                        cx="-49.5"
                        cy="-49.5"
                        rx="7"
                        ry="3"
                        transform="rotate(225 -49.5 -49.5)"
                    />
                    <ellipse
                        cx="-26.8"
                        cy="-64.7"
                        rx="7"
                        ry="3"
                        transform="rotate(247 -26.8 -64.7)"
                    />
                    <ellipse
                        cx="-0.0"
                        cy="-70.0"
                        rx="7"
                        ry="3"
                        transform="rotate(270 -0.0 -70.0)"
                    />
                    <ellipse
                        cx="26.8"
                        cy="-64.7"
                        rx="7"
                        ry="3"
                        transform="rotate(292 26.8 -64.7)"
                    />
                    <ellipse
                        cx="49.5"
                        cy="-49.5"
                        rx="7"
                        ry="3"
                        transform="rotate(315 49.5 -49.5)"
                    />
                    <ellipse
                        cx="64.7"
                        cy="-26.8"
                        rx="7"
                        ry="3"
                        transform="rotate(338 64.7 -26.8)"
                    />
                    <circle cx="0" cy="0" r="100" />
                    <ellipse
                        cx="100.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(0 100.0 0.0)"
                    />
                    <ellipse
                        cx="96.6"
                        cy="25.9"
                        rx="7"
                        ry="3"
                        transform="rotate(15 96.6 25.9)"
                    />
                    <ellipse
                        cx="86.6"
                        cy="50.0"
                        rx="7"
                        ry="3"
                        transform="rotate(30 86.6 50.0)"
                    />
                    <ellipse
                        cx="70.7"
                        cy="70.7"
                        rx="7"
                        ry="3"
                        transform="rotate(45 70.7 70.7)"
                    />
                    <ellipse
                        cx="50.0"
                        cy="86.6"
                        rx="7"
                        ry="3"
                        transform="rotate(60 50.0 86.6)"
                    />
                    <ellipse
                        cx="25.9"
                        cy="96.6"
                        rx="7"
                        ry="3"
                        transform="rotate(75 25.9 96.6)"
                    />
                    <ellipse
                        cx="0.0"
                        cy="100.0"
                        rx="7"
                        ry="3"
                        transform="rotate(90 0.0 100.0)"
                    />
                    <ellipse
                        cx="-25.9"
                        cy="96.6"
                        rx="7"
                        ry="3"
                        transform="rotate(105 -25.9 96.6)"
                    />
                    <ellipse
                        cx="-50.0"
                        cy="86.6"
                        rx="7"
                        ry="3"
                        transform="rotate(120 -50.0 86.6)"
                    />
                    <ellipse
                        cx="-70.7"
                        cy="70.7"
                        rx="7"
                        ry="3"
                        transform="rotate(135 -70.7 70.7)"
                    />
                    <ellipse
                        cx="-86.6"
                        cy="50.0"
                        rx="7"
                        ry="3"
                        transform="rotate(150 -86.6 50.0)"
                    />
                    <ellipse
                        cx="-96.6"
                        cy="25.9"
                        rx="7"
                        ry="3"
                        transform="rotate(165 -96.6 25.9)"
                    />
                    <ellipse
                        cx="-100.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(180 -100.0 0.0)"
                    />
                    <ellipse
                        cx="-96.6"
                        cy="-25.9"
                        rx="7"
                        ry="3"
                        transform="rotate(195 -96.6 -25.9)"
                    />
                    <ellipse
                        cx="-86.6"
                        cy="-50.0"
                        rx="7"
                        ry="3"
                        transform="rotate(210 -86.6 -50.0)"
                    />
                    <ellipse
                        cx="-70.7"
                        cy="-70.7"
                        rx="7"
                        ry="3"
                        transform="rotate(225 -70.7 -70.7)"
                    />
                    <ellipse
                        cx="-50.0"
                        cy="-86.6"
                        rx="7"
                        ry="3"
                        transform="rotate(240 -50.0 -86.6)"
                    />
                    <ellipse
                        cx="-25.9"
                        cy="-96.6"
                        rx="7"
                        ry="3"
                        transform="rotate(255 -25.9 -96.6)"
                    />
                    <ellipse
                        cx="-0.0"
                        cy="-100.0"
                        rx="7"
                        ry="3"
                        transform="rotate(270 -0.0 -100.0)"
                    />
                    <ellipse
                        cx="25.9"
                        cy="-96.6"
                        rx="7"
                        ry="3"
                        transform="rotate(285 25.9 -96.6)"
                    />
                    <ellipse
                        cx="50.0"
                        cy="-86.6"
                        rx="7"
                        ry="3"
                        transform="rotate(300 50.0 -86.6)"
                    />
                    <ellipse
                        cx="70.7"
                        cy="-70.7"
                        rx="7"
                        ry="3"
                        transform="rotate(315 70.7 -70.7)"
                    />
                    <ellipse
                        cx="86.6"
                        cy="-50.0"
                        rx="7"
                        ry="3"
                        transform="rotate(330 86.6 -50.0)"
                    />
                    <ellipse
                        cx="96.6"
                        cy="-25.9"
                        rx="7"
                        ry="3"
                        transform="rotate(345 96.6 -25.9)"
                    />
                    <circle cx="0" cy="0" r="130" />
                    <ellipse
                        cx="130.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(0 130.0 0.0)"
                    />
                    <ellipse
                        cx="127.5"
                        cy="25.4"
                        rx="7"
                        ry="3"
                        transform="rotate(11 127.5 25.4)"
                    />
                    <ellipse
                        cx="120.1"
                        cy="49.7"
                        rx="7"
                        ry="3"
                        transform="rotate(22 120.1 49.7)"
                    />
                    <ellipse
                        cx="108.1"
                        cy="72.2"
                        rx="7"
                        ry="3"
                        transform="rotate(34 108.1 72.2)"
                    />
                    <ellipse
                        cx="91.9"
                        cy="91.9"
                        rx="7"
                        ry="3"
                        transform="rotate(45 91.9 91.9)"
                    />
                    <ellipse
                        cx="72.2"
                        cy="108.1"
                        rx="7"
                        ry="3"
                        transform="rotate(56 72.2 108.1)"
                    />
                    <ellipse
                        cx="49.7"
                        cy="120.1"
                        rx="7"
                        ry="3"
                        transform="rotate(68 49.7 120.1)"
                    />
                    <ellipse
                        cx="25.4"
                        cy="127.5"
                        rx="7"
                        ry="3"
                        transform="rotate(79 25.4 127.5)"
                    />
                    <ellipse
                        cx="0.0"
                        cy="130.0"
                        rx="7"
                        ry="3"
                        transform="rotate(90 0.0 130.0)"
                    />
                    <ellipse
                        cx="-25.4"
                        cy="127.5"
                        rx="7"
                        ry="3"
                        transform="rotate(101 -25.4 127.5)"
                    />
                    <ellipse
                        cx="-49.7"
                        cy="120.1"
                        rx="7"
                        ry="3"
                        transform="rotate(112 -49.7 120.1)"
                    />
                    <ellipse
                        cx="-72.2"
                        cy="108.1"
                        rx="7"
                        ry="3"
                        transform="rotate(124 -72.2 108.1)"
                    />
                    <ellipse
                        cx="-91.9"
                        cy="91.9"
                        rx="7"
                        ry="3"
                        transform="rotate(135 -91.9 91.9)"
                    />
                    <ellipse
                        cx="-108.1"
                        cy="72.2"
                        rx="7"
                        ry="3"
                        transform="rotate(146 -108.1 72.2)"
                    />
                    <ellipse
                        cx="-120.1"
                        cy="49.7"
                        rx="7"
                        ry="3"
                        transform="rotate(158 -120.1 49.7)"
                    />
                    <ellipse
                        cx="-127.5"
                        cy="25.4"
                        rx="7"
                        ry="3"
                        transform="rotate(169 -127.5 25.4)"
                    />
                    <ellipse
                        cx="-130.0"
                        cy="0.0"
                        rx="7"
                        ry="3"
                        transform="rotate(180 -130.0 0.0)"
                    />
                    <ellipse
                        cx="-127.5"
                        cy="-25.4"
                        rx="7"
                        ry="3"
                        transform="rotate(191 -127.5 -25.4)"
                    />
                    <ellipse
                        cx="-120.1"
                        cy="-49.7"
                        rx="7"
                        ry="3"
                        transform="rotate(202 -120.1 -49.7)"
                    />
                    <ellipse
                        cx="-108.1"
                        cy="-72.2"
                        rx="7"
                        ry="3"
                        transform="rotate(214 -108.1 -72.2)"
                    />
                    <ellipse
                        cx="-91.9"
                        cy="-91.9"
                        rx="7"
                        ry="3"
                        transform="rotate(225 -91.9 -91.9)"
                    />
                    <ellipse
                        cx="-72.2"
                        cy="-108.1"
                        rx="7"
                        ry="3"
                        transform="rotate(236 -72.2 -108.1)"
                    />
                    <ellipse
                        cx="-49.7"
                        cy="-120.1"
                        rx="7"
                        ry="3"
                        transform="rotate(247 -49.7 -120.1)"
                    />
                    <ellipse
                        cx="-25.4"
                        cy="-127.5"
                        rx="7"
                        ry="3"
                        transform="rotate(259 -25.4 -127.5)"
                    />
                    <ellipse
                        cx="-0.0"
                        cy="-130.0"
                        rx="7"
                        ry="3"
                        transform="rotate(270 -0.0 -130.0)"
                    />
                    <ellipse
                        cx="25.4"
                        cy="-127.5"
                        rx="7"
                        ry="3"
                        transform="rotate(281 25.4 -127.5)"
                    />
                    <ellipse
                        cx="49.7"
                        cy="-120.1"
                        rx="7"
                        ry="3"
                        transform="rotate(292 49.7 -120.1)"
                    />
                    <ellipse
                        cx="72.2"
                        cy="-108.1"
                        rx="7"
                        ry="3"
                        transform="rotate(304 72.2 -108.1)"
                    />
                    <ellipse
                        cx="91.9"
                        cy="-91.9"
                        rx="7"
                        ry="3"
                        transform="rotate(315 91.9 -91.9)"
                    />
                    <ellipse
                        cx="108.1"
                        cy="-72.2"
                        rx="7"
                        ry="3"
                        transform="rotate(326 108.1 -72.2)"
                    />
                    <ellipse
                        cx="120.1"
                        cy="-49.7"
                        rx="7"
                        ry="3"
                        transform="rotate(338 120.1 -49.7)"
                    />
                    <ellipse
                        cx="127.5"
                        cy="-25.4"
                        rx="7"
                        ry="3"
                        transform="rotate(349 127.5 -25.4)"
                    />
                </g>
            </g>
            <g filter="url(#tv-blur-soft)">
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 1.4s"
                    cx="871"
                    cy="318"
                    r="24"
                    fill="#ff6b9a"
                    opacity="0.32"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.6s"
                    cx="1454"
                    cy="404"
                    r="23"
                    fill="#ff9f1c"
                    opacity="0.45"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.8s"
                    cx="1338"
                    cy="410"
                    r="25"
                    fill="#ff9f1c"
                    opacity="0.22"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0.9s"
                    cx="1481"
                    cy="335"
                    r="10"
                    fill="#ff9f1c"
                    opacity="0.20"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 5.7s"
                    cx="68"
                    cy="671"
                    r="30"
                    fill="#ffd166"
                    opacity="0.29"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 4.3s"
                    cx="1406"
                    cy="614"
                    r="32"
                    fill="#ffd166"
                    opacity="0.37"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.5s"
                    cx="1543"
                    cy="115"
                    r="19"
                    fill="#ff9f1c"
                    opacity="0.19"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 1.3s"
                    cx="1545"
                    cy="375"
                    r="25"
                    fill="#ffd166"
                    opacity="0.28"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 5s"
                    cx="918"
                    cy="459"
                    r="20"
                    fill="#ff9f1c"
                    opacity="0.42"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 4.1s"
                    cx="1486"
                    cy="737"
                    r="34"
                    fill="#ff6b9a"
                    opacity="0.36"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 4.2s"
                    cx="522"
                    cy="466"
                    r="24"
                    fill="#ff9f1c"
                    opacity="0.36"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 1.3s"
                    cx="1331"
                    cy="493"
                    r="17"
                    fill="#ff9f1c"
                    opacity="0.29"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.8s"
                    cx="774"
                    cy="296"
                    r="12"
                    fill="#ff9f1c"
                    opacity="0.16"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.6s"
                    cx="664"
                    cy="102"
                    r="25"
                    fill="#ff9f1c"
                    opacity="0.26"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.5s"
                    cx="881"
                    cy="793"
                    r="17"
                    fill="#ff9f1c"
                    opacity="0.45"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 1.9s"
                    cx="123"
                    cy="516"
                    r="11"
                    fill="#ff9f1c"
                    opacity="0.44"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 1.7s"
                    cx="421"
                    cy="593"
                    r="34"
                    fill="#ffd166"
                    opacity="0.24"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 5.8s"
                    cx="1435"
                    cy="325"
                    r="21"
                    fill="#ff6b9a"
                    opacity="0.27"
                />
            </g>
        </template>
        <template v-else-if="theme === 'christmas'">
            <g filter="url(#tv-blur-soft)">
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 1.9s"
                    cx="241"
                    cy="560"
                    r="14"
                    fill="#ff9e9e"
                    opacity="0.18"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.5s"
                    cx="1456"
                    cy="185"
                    r="14"
                    fill="#ffd98a"
                    opacity="0.17"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0.5s"
                    cx="679"
                    cy="711"
                    r="16"
                    fill="#ffffff"
                    opacity="0.34"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.5s"
                    cx="99"
                    cy="504"
                    r="12"
                    fill="#ffffff"
                    opacity="0.16"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 5.2s"
                    cx="463"
                    cy="124"
                    r="16"
                    fill="#ffd98a"
                    opacity="0.32"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 4.1s"
                    cx="165"
                    cy="491"
                    r="19"
                    fill="#ffffff"
                    opacity="0.31"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0.4s"
                    cx="95"
                    cy="177"
                    r="44"
                    fill="#ffd98a"
                    opacity="0.38"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.8s"
                    cx="1478"
                    cy="311"
                    r="22"
                    fill="#ffffff"
                    opacity="0.36"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 1.5s"
                    cx="919"
                    cy="452"
                    r="54"
                    fill="#ff9e9e"
                    opacity="0.28"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.7s"
                    cx="117"
                    cy="440"
                    r="18"
                    fill="#ffd98a"
                    opacity="0.20"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.9s"
                    cx="63"
                    cy="575"
                    r="48"
                    fill="#ff9e9e"
                    opacity="0.39"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 4.9s"
                    cx="544"
                    cy="301"
                    r="35"
                    fill="#ffd98a"
                    opacity="0.17"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0.6s"
                    cx="432"
                    cy="599"
                    r="13"
                    fill="#ff9e9e"
                    opacity="0.36"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.9s"
                    cx="1589"
                    cy="707"
                    r="24"
                    fill="#ffd98a"
                    opacity="0.42"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.1s"
                    cx="1505"
                    cy="306"
                    r="41"
                    fill="#ffd98a"
                    opacity="0.17"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 4.6s"
                    cx="207"
                    cy="213"
                    r="30"
                    fill="#ffd98a"
                    opacity="0.17"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.7s"
                    cx="879"
                    cy="760"
                    r="51"
                    fill="#ff9e9e"
                    opacity="0.23"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.5s"
                    cx="574"
                    cy="760"
                    r="58"
                    fill="#ffffff"
                    opacity="0.17"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0.9s"
                    cx="1054"
                    cy="10"
                    r="52"
                    fill="#ffffff"
                    opacity="0.23"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0s"
                    cx="670"
                    cy="318"
                    r="38"
                    fill="#ffffff"
                    opacity="0.36"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 3.1s"
                    cx="988"
                    cy="582"
                    r="13"
                    fill="#ff9e9e"
                    opacity="0.39"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.4s"
                    cx="638"
                    cy="89"
                    r="42"
                    fill="#ffffff"
                    opacity="0.21"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 5.9s"
                    cx="705"
                    cy="95"
                    r="40"
                    fill="#ffffff"
                    opacity="0.15"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0.9s"
                    cx="162"
                    cy="313"
                    r="11"
                    fill="#ffffff"
                    opacity="0.33"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 0.9s"
                    cx="404"
                    cy="299"
                    r="28"
                    fill="#ffffff"
                    opacity="0.18"
                />
                <circle
                    class="tv-twinkle"
                    style="animation-delay: 2.9s"
                    cx="1565"
                    cy="413"
                    r="26"
                    fill="#ffffff"
                    opacity="0.18"
                />
            </g>
        </template>
        <template v-else-if="theme === 'merdeka'">
            <polygon
                class="tv-glow"
                points="1400.0,50.0 1418.9,137.1 1473.8,66.8 1453.0,153.5 1532.9,114.0 1476.6,183.1 1565.7,182.2 1485.0,220.0 1565.7,257.8 1476.6,256.9 1532.9,326.0 1453.0,286.5 1473.8,373.2 1418.9,302.9 1400.0,390.0 1381.1,302.9 1326.2,373.2 1347.0,286.5 1267.1,326.0 1323.4,256.9 1234.3,257.8 1315.0,220.0 1234.3,182.2 1323.4,183.1 1267.1,114.0 1347.0,153.5 1326.2,66.8 1381.1,137.1"
                fill="none"
                stroke="#ffcc4d"
                stroke-width="2"
                opacity="0.35"
            />
            <g class="tv-wave" fill="none" stroke-width="14" opacity="0.5">
                <path d="M-50 640 C400 490 900 760 1650 540" stroke="#cc0001" />
                <path d="M-50 662 C400 512 900 782 1650 562" stroke="#ffffff" />
                <path d="M-50 684 C400 534 900 804 1650 584" stroke="#cc0001" />
                <path d="M-50 706 C400 556 900 826 1650 606" stroke="#ffffff" />
                <path d="M-50 728 C400 578 900 848 1650 628" stroke="#cc0001" />
            </g>
        </template>
    </svg>
</template>

<style scoped>
.tv-drift {
    animation: tv-drift 24s ease-in-out infinite alternate;
}
.tv-drift-slow {
    animation-duration: 34s;
}
.tv-glow {
    animation: tv-glow 7s ease-in-out infinite alternate;
}
.tv-pan {
    animation: tv-pan 60s linear infinite;
}
.tv-spin {
    transform-box: fill-box;
    transform-origin: center;
    animation: tv-spin 120s linear infinite;
}
.tv-wave {
    animation: tv-wave 9s ease-in-out infinite alternate;
}
.tv-twinkle {
    animation: tv-twinkle 6s ease-in-out infinite alternate;
}
@keyframes tv-drift {
    to {
        transform: translate(120px, 60px);
    }
}
@keyframes tv-glow {
    from {
        opacity: 0.12;
    }
    to {
        opacity: 0.4;
    }
}
@keyframes tv-pan {
    to {
        transform: translate(80px, 80px);
    }
}
@keyframes tv-spin {
    to {
        transform: rotate(360deg);
    }
}
@keyframes tv-wave {
    to {
        transform: translateY(-30px);
    }
}
@keyframes tv-twinkle {
    from {
        opacity: 0.1;
    }
    to {
        opacity: 0.5;
    }
}
@media (prefers-reduced-motion: reduce) {
    .tv-drift,
    .tv-glow,
    .tv-pan,
    .tv-spin,
    .tv-wave,
    .tv-twinkle {
        animation: none;
    }
}
</style>

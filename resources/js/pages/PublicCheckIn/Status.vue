<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    BellRing,
    CheckCircle2,
    Clock3,
    Navigation,
    RefreshCw,
    ShieldAlert,
    Volume2,
} from '@lucide/vue';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { formatClinicHourMinute } from '@/lib/clinic-time';
import { statusAnnouncement } from '@/lib/public-intake-announcement';

const props = defineProps<{
    status: {
        state: string;
        message: string;
        note?: string | null;
        branch: string;
        visitKind?: string;
        called?: boolean;
        queueNumber: string | null;
        queueState: string | null;
        firstName: string | null;
        ahead: number | null;
        waitRange: { minMinutes: number; maxMinutes: number } | null;
        branches: {
            name: string;
            address: string | null;
            mapUrl: string | null;
            latitude: number | null;
            longitude: number | null;
            waiting: number;
            current: boolean;
        }[];
    };
}>();
type Coordinates = { latitude: number; longitude: number };
type Branch = (typeof props.status.branches)[number];
const refreshing = ref(false);
// CL3-QUEUE (demo status header): when this page last heard from the server, shown in the clinic's own time zone (not the
// device's). Nothing is stored or sent.
const updatedAt = ref(new Date());
const updatedLabel = computed(() => formatClinicHourMinute(updatedAt.value));
const patientLocation = ref<Coordinates | null>(null);
const locationMessage = ref('');
const locating = ref(false);
let timer: number | undefined;
const medicineOnly = computed(() => props.status.visitKind === 'otc');
const called = computed(
    () => props.status.called ?? props.status.queueState === 'serving',
);
const terminal = computed(
    () =>
        ['rejected', 'expired'].includes(props.status.state) ||
        (props.status.state === 'accepted' &&
            ['serving', 'removed'].includes(props.status.queueState ?? '')),
);
const steps = ['Dihantar', 'Disemak', 'Disahkan', 'Dipanggil'];
// The ticket's pill names the current step; a rejected or expired request gets the warning icon instead.
const stepPill = computed(() =>
    ['pending', 'under_review', 'accepted'].includes(props.status.state)
        ? steps[currentStep.value]
        : null,
);
const currentBranch = computed(() =>
    props.status.branches.find((branch) => branch.current),
);
const currentStep = computed(() => {
    if (called.value) {
        return 3;
    }

    if (props.status.state === 'accepted') {
        return 2;
    }

    return props.status.state === 'under_review' ? 1 : 0;
});
// A screen reader hears only the key facts when they change (see statusAnnouncement). A call to the room is
// announced by its own alert, so nothing is announced here then. The text stays empty until the first change, so
// the page is not read twice when it opens.
const announcement = computed(() =>
    statusAnnouncement(props.status, called.value),
);
const announced = ref('');
watch(announcement, (text) => {
    if (text !== null) {
        announced.value = text;
    }
});
const soundOn = ref(false);
let audio: AudioContext | undefined;
const distanceKm = (from: Coordinates, to: Coordinates): number => {
    const radians = (degrees: number) => (degrees * Math.PI) / 180;
    const latitudeDelta = radians(to.latitude - from.latitude);
    const longitudeDelta = radians(to.longitude - from.longitude);
    const a =
        Math.sin(latitudeDelta / 2) ** 2 +
        Math.cos(radians(from.latitude)) *
            Math.cos(radians(to.latitude)) *
            Math.sin(longitudeDelta / 2) ** 2;

    return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
};
const branchDistance = (branch: Branch): number | null => {
    if (
        !patientLocation.value ||
        branch.latitude === null ||
        branch.longitude === null
    ) {
        return null;
    }

    return distanceKm(patientLocation.value, {
        latitude: branch.latitude,
        longitude: branch.longitude,
    });
};
const sortedBranches = computed(() => {
    const branches = props.status.branches.map((branch) => ({
        ...branch,
        distance: branchDistance(branch),
    }));

    if (!patientLocation.value) {
        return branches;
    }

    return branches.sort(
        (left, right) =>
            (left.distance ?? Number.POSITIVE_INFINITY) -
            (right.distance ?? Number.POSITIVE_INFINITY),
    );
});
const nearestBranch = computed(() => {
    const nearest = sortedBranches.value.find(
        (branch) => branch.distance !== null,
    );

    return nearest?.name ?? null;
});
const findNearbyBranches = () => {
    locationMessage.value = '';

    if (!navigator.geolocation) {
        locationMessage.value =
            'Pelayar ini tidak menyokong perkongsian lokasi.';

        return;
    }

    locating.value = true;
    navigator.geolocation.getCurrentPosition(
        ({ coords }) => {
            patientLocation.value = {
                latitude: coords.latitude,
                longitude: coords.longitude,
            };
            locationMessage.value =
                'Jarak ialah anggaran garis lurus, bukan jarak perjalanan.';
            locating.value = false;
        },
        (error) => {
            locationMessage.value =
                error.code === error.PERMISSION_DENIED
                    ? 'Kebenaran lokasi tidak diberikan. Anda masih boleh melihat cawangan dan peta.'
                    : 'Lokasi tidak dapat diperoleh. Sila cuba lagi atau buka peta.';
            locating.value = false;
        },
        { enableHighAccuracy: false, maximumAge: 300_000, timeout: 10_000 },
    );
};
const formatDistance = (distance: number | null) =>
    distance === null ? null : `${distance.toFixed(1)} km`;
const chime = () => {
    if (!audio) {
        return;
    }

    [660, 880, 1100].forEach((freq, i) => {
        const osc = audio!.createOscillator();
        const gain = audio!.createGain();
        const t = audio!.currentTime + i * 0.35;
        osc.frequency.value = freq;
        gain.gain.setValueAtTime(0.0001, t);
        gain.gain.exponentialRampToValueAtTime(0.4, t + 0.05);
        gain.gain.exponentialRampToValueAtTime(0.0001, t + 0.3);
        osc.connect(gain).connect(audio!.destination);
        osc.start(t);
        osc.stop(t + 0.32);
    });
};
const enableSound = () => {
    audio ??= new AudioContext();
    void audio.resume();
    soundOn.value = true;
    chime();
};
watch(called, (value) => {
    if (value) {
        chime();
        navigator.vibrate?.([300, 150, 300, 150, 300]);
    }
});
const refresh = () => {
    if (refreshing.value) {
        return;
    }

    refreshing.value = true;
    router.reload({
        only: ['status'],
        onSuccess: () => (updatedAt.value = new Date()),
        onFinish: () => (refreshing.value = false),
    });
};
onMounted(() => {
    document.documentElement.classList.add('kp-patient');

    if (!terminal.value) {
        timer = window.setInterval(refresh, 10_000);
    }
});
onBeforeUnmount(() => {
    document.documentElement.classList.remove('kp-patient');

    if (timer) {
        window.clearInterval(timer);
    }
});
</script>

<template>
    <Head title="Status pendaftaran"
        ><meta name="referrer" content="no-referrer"
    /></Head>
    <!-- Page review (owner, 7 Dec 2026, option C): the status page is the patient's home after sending the form, in
         the same light look as the form: a pink band behind the header, a ticket card and big action tiles. It shows
         only what this page already receives. -->
    <main
        class="kp-patient mx-auto grid min-h-svh w-full max-w-[440px] grid-cols-1 content-start px-4 pt-5 pb-8"
        lang="ms"
    >
        <section class="flex w-full min-w-0 flex-col gap-4">
            <p
                class="sr-only"
                role="status"
                aria-live="polite"
                aria-atomic="true"
                data-test="status-announcer"
            >
                {{ announced }}
            </p>
            <header class="flex items-center gap-3 px-1 text-white">
                <img
                    src="/kp-mark.png"
                    alt="Klinik Putrijaya"
                    class="size-12 rounded-2xl bg-white object-contain p-1.5 shadow-[var(--shadow-tile)]"
                />
                <div>
                    <p class="text-base font-bold">Klinik Putrijaya</p>
                    <p class="text-sm font-medium">
                        {{ status.branch }}
                    </p>
                    <p
                        class="text-xs tabular-nums"
                        data-testid="status-updated"
                    >
                        Dikemas kini {{ updatedLabel }}
                    </p>
                </div>
            </header>
            <div
                v-if="called"
                class="flex items-center gap-3 rounded-3xl bg-success p-5 text-white shadow-card"
                role="alert"
            >
                <BellRing class="size-8 shrink-0 animate-pulse" />
                <p class="text-lg font-bold">
                    {{
                        medicineOnly
                            ? 'Giliran anda! Sila ke kaunter farmasi.'
                            : 'Giliran anda! Sila masuk ke bilik doktor.'
                    }}
                </p>
            </div>
            <div
                class="overflow-hidden rounded-3xl border border-border/60 bg-card text-center shadow-card"
            >
                <div class="space-y-3 px-5 pt-5 pb-6">
                    <span
                        v-if="stepPill"
                        class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-xs font-bold"
                        :class="
                            status.state === 'accepted'
                                ? 'bg-success-wash text-success'
                                : 'bg-card-quiet text-foreground'
                        "
                        ><CheckCircle2
                            v-if="status.state === 'accepted'"
                            class="size-3.5"
                            aria-hidden="true"
                        /><Clock3
                            v-else
                            class="size-3.5"
                            aria-hidden="true"
                        />{{ stepPill }}</span
                    >
                    <div
                        v-else
                        class="mx-auto grid size-16 place-items-center rounded-full bg-warning-wash text-warning"
                    >
                        <ShieldAlert class="size-8" />
                    </div>
                    <div v-if="status.queueNumber" class="space-y-1">
                        <p
                            v-if="status.firstName"
                            class="text-xl font-bold text-foreground"
                        >
                            Hai, {{ status.firstName }}
                        </p>
                        <p class="text-sm font-medium text-muted-foreground">
                            Nombor giliran anda
                        </p>
                        <p
                            class="text-7xl font-extrabold tracking-tight text-primary tabular-nums"
                        >
                            {{ status.queueNumber }}
                        </p>
                    </div>
                    <h1 v-else class="text-2xl font-bold tracking-tight">
                        Status pendaftaran
                    </h1>
                    <p class="mx-auto max-w-sm leading-7 text-muted-foreground">
                        {{ status.message }}
                    </p>
                    <p
                        v-if="status.note"
                        class="mx-auto max-w-sm rounded-xl bg-[#fff4dc] px-3 py-2 text-left text-sm leading-6 text-[#7a4f00] dark:bg-warning/15 dark:text-warning"
                        data-testid="intake-correction-note"
                    >
                        <b>Perlu dibetulkan:</b> {{ status.note }}
                    </p>
                </div>
                <div
                    v-if="status.ahead !== null"
                    class="border-t-2 border-dashed border-border bg-card-quiet px-5 py-4"
                >
                    <p class="text-sm text-muted-foreground">
                        <template v-if="status.ahead > 0"
                            >Pesakit di hadapan anda:
                            <strong class="text-lg text-foreground">{{
                                status.ahead
                            }}</strong></template
                        ><template v-else
                            ><strong class="text-foreground"
                                >Anda seterusnya dalam giliran.</strong
                            ></template
                        >
                    </p>
                    <p
                        v-if="status.waitRange"
                        class="mt-1 text-sm text-muted-foreground"
                    >
                        Anggaran masa menunggu: kira-kira
                        <strong class="text-foreground"
                            >{{ status.waitRange.minMinutes }}–{{
                                status.waitRange.maxMinutes
                            }}
                            minit</strong
                        >
                        <span class="block text-xs text-muted-foreground"
                            >Anggaran berdasarkan purata terkini, bukan
                            jaminan.</span
                        >
                    </p>
                </div>
            </div>
            <ol
                v-if="
                    ['pending', 'under_review', 'accepted'].includes(
                        status.state,
                    )
                "
                class="grid grid-cols-4 gap-2 text-center text-xs"
                aria-label="Kemajuan pendaftaran"
            >
                <li
                    v-for="(label, i) in steps"
                    :key="label"
                    class="space-y-1.5"
                    :aria-current="i === currentStep ? 'step' : undefined"
                >
                    <span
                        class="mx-auto block h-2 rounded-full"
                        :class="i <= currentStep ? 'bg-primary' : 'bg-muted'"
                    ></span>
                    <span
                        :class="
                            i === currentStep
                                ? 'font-bold text-foreground'
                                : 'text-muted-foreground'
                        "
                        >{{ label
                        }}<span v-if="i < currentStep" class="sr-only">
                            (selesai)</span
                        ></span
                    >
                </li>
            </ol>
            <div class="grid auto-cols-fr grid-flow-col gap-3">
                <button
                    v-if="status.state === 'accepted' && !terminal && !soundOn"
                    type="button"
                    class="kp-tile kp-tile-primary"
                    @click="enableSound"
                >
                    <Volume2 class="size-6" />Aktifkan bunyi pemberitahuan
                </button>
                <button
                    v-if="!terminal"
                    type="button"
                    class="kp-tile"
                    :disabled="refreshing"
                    @click="refresh"
                >
                    <RefreshCw
                        class="size-6"
                        :class="{ 'animate-spin': refreshing }"
                    />Semak status
                </button>
                <a
                    v-if="currentBranch?.mapUrl"
                    :href="currentBranch.mapUrl"
                    :aria-label="`Arah ke ${currentBranch.name} (tab baharu)`"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="kp-tile"
                    ><Navigation class="size-6" />Arah ke klinik</a
                >
            </div>
            <section
                v-if="status.branches.length > 1"
                class="space-y-3 rounded-3xl border border-border/60 bg-card p-4 shadow-card"
                aria-label="Cawangan lain"
            >
                <h2 class="text-base font-bold">Cawangan Klinik Putrijaya</h2>
                <button
                    v-if="!patientLocation"
                    type="button"
                    class="flex min-h-12 w-full items-center justify-center rounded-2xl border border-input font-bold text-foreground"
                    :disabled="locating"
                    @click="findNearbyBranches"
                >
                    {{
                        locating
                            ? 'Mendapatkan lokasi…'
                            : 'Cari cawangan terdekat'
                    }}
                </button>
                <p
                    v-if="locationMessage"
                    class="text-xs text-muted-foreground"
                    role="status"
                >
                    {{ locationMessage }}
                </p>
                <p
                    v-if="patientLocation && nearestBranch"
                    class="text-sm font-medium text-success"
                >
                    Cawangan paling dekat: {{ nearestBranch }}
                </p>
                <ul class="space-y-2">
                    <li
                        v-for="branch in sortedBranches"
                        :key="branch.name"
                        class="flex items-center justify-between gap-3 rounded-2xl border p-3 text-sm"
                        :class="
                            branch.current
                                ? 'border-2 border-primary bg-card'
                                : 'bg-card-quiet'
                        "
                    >
                        <div class="min-w-0">
                            <p class="font-medium">
                                {{ branch.name
                                }}<span
                                    v-if="branch.current"
                                    class="ml-2 text-xs text-muted-foreground"
                                    >Cawangan anda</span
                                >
                            </p>
                            <p
                                v-if="branch.distance !== null"
                                class="text-xs font-medium text-success"
                            >
                                Kira-kira
                                {{ formatDistance(branch.distance) }}
                                (garis lurus)
                            </p>
                            <p
                                v-if="branch.address"
                                class="truncate text-xs text-zinc-500"
                            >
                                {{ branch.address }}
                            </p>
                            <a
                                v-if="branch.mapUrl"
                                :href="branch.mapUrl"
                                :aria-label="`Buka peta ${branch.name} (tab baharu)`"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="text-xs font-medium text-foreground underline underline-offset-4"
                                >Buka peta</a
                            >
                        </div>
                        <p class="shrink-0 text-right">
                            <strong>{{ branch.waiting }}</strong>
                            <span class="block text-xs text-muted-foreground"
                                >menunggu</span
                            >
                        </p>
                    </li>
                </ul>
            </section>
            <p
                v-if="patientLocation"
                class="text-center text-xs text-muted-foreground"
            >
                Lokasi anda hanya digunakan pada peranti ini untuk mengira jarak
                dan tidak dihantar atau disimpan.
            </p>
            <p class="text-center text-xs text-muted-foreground">
                Halaman ini tidak menyimpan maklumat anda dalam storan pelayar.
            </p>
        </section>
    </main>
</template>

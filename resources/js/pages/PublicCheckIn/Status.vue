<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import {
    BellRing,
    CheckCircle2,
    Clock3,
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
    if (!terminal.value) {
        timer = window.setInterval(refresh, 10_000);
    }
});
onBeforeUnmount(() => {
    if (timer) {
        window.clearInterval(timer);
    }
});
</script>

<template>
    <Head title="Status pendaftaran"
        ><meta name="referrer" content="no-referrer"
    /></Head>
    <main
        class="mx-auto grid min-h-svh w-full max-w-[420px] grid-cols-1 content-center px-4 py-6"
        lang="ms"
    >
        <section class="flex w-full min-w-0 flex-col gap-3">
            <p
                class="sr-only"
                role="status"
                aria-live="polite"
                aria-atomic="true"
                data-test="status-announcer"
            >
                {{ announced }}
            </p>
            <header class="flex items-center gap-2.5 px-1 py-1">
                <img
                    src="/kp-mark.png"
                    alt="Klinik Putrijaya"
                    class="size-11 object-contain"
                />
                <div>
                    <p class="text-sm font-semibold text-foreground">
                        KPOne · Klinik Putrijaya
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ status.branch }}
                    </p>
                    <p
                        class="text-xs text-muted-foreground tabular-nums"
                        data-testid="status-updated"
                    >
                        Dikemas kini {{ updatedLabel }}
                    </p>
                </div>
            </header>
            <div
                v-if="called"
                class="flex items-center gap-3 rounded-[14px] border border-success/25 bg-success-wash p-4 text-success"
                role="alert"
            >
                <BellRing class="size-7 shrink-0 animate-pulse" />
                <p class="font-semibold">
                    {{
                        medicineOnly
                            ? 'Giliran anda! Sila ke kaunter farmasi.'
                            : 'Giliran anda! Sila masuk ke bilik doktor.'
                    }}
                </p>
            </div>
            <div
                class="space-y-3 rounded-[14px] border bg-card px-[18px] py-[22px] text-center shadow-card"
            >
                <div
                    class="mx-auto grid size-16 place-items-center rounded-full"
                    :class="
                        status.state === 'accepted'
                            ? 'bg-emerald-100 text-emerald-700'
                            : status.state === 'rejected' ||
                                status.state === 'expired'
                              ? 'bg-amber-100 text-amber-700'
                              : 'bg-primary/10 text-primary'
                    "
                >
                    <CheckCircle2
                        v-if="status.state === 'accepted'"
                        class="size-8"
                    />
                    <ShieldAlert
                        v-else-if="
                            status.state === 'rejected' ||
                            status.state === 'expired'
                        "
                        class="size-8"
                    />
                    <Clock3 v-else class="size-8" />
                </div>
                <div v-if="status.queueNumber" class="space-y-1">
                    <p
                        v-if="status.firstName"
                        class="text-lg font-semibold text-zinc-800 dark:text-zinc-100"
                    >
                        {{ status.firstName }}
                    </p>
                    <p class="text-sm font-medium text-muted-foreground">
                        Nombor queue anda
                    </p>
                    <p
                        class="text-6xl font-bold tracking-tight text-emerald-700"
                    >
                        {{ status.queueNumber }}
                    </p>
                </div>
                <h1 v-else class="text-2xl font-semibold">
                    Status pendaftaran
                </h1>
                <p class="mx-auto max-w-sm leading-7 text-muted-foreground">
                    {{ status.message }}
                </p>
            </div>
            <div
                v-if="status.ahead !== null"
                class="rounded-[14px] border bg-card px-4 py-3.5 text-center shadow-card"
            >
                <p class="text-sm text-muted-foreground">
                    <template v-if="status.ahead > 0"
                        >Pesakit di hadapan anda:
                        <strong>{{ status.ahead }}</strong></template
                    ><template v-else>Anda seterusnya dalam giliran.</template>
                </p>
                <p
                    v-if="status.waitRange"
                    class="mt-1 text-sm text-muted-foreground"
                >
                    Anggaran masa menunggu: kira-kira
                    <strong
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
                    class="space-y-1"
                    :aria-current="i === currentStep ? 'step' : undefined"
                >
                    <span
                        class="mx-auto block h-1.5 rounded-full"
                        :class="
                            i <= currentStep
                                ? 'bg-emerald-500'
                                : 'bg-zinc-200 dark:bg-zinc-700'
                        "
                    ></span>
                    <span
                        :class="
                            i === currentStep
                                ? 'font-semibold text-zinc-900 dark:text-zinc-100'
                                : 'text-muted-foreground'
                        "
                        >{{ label
                        }}<span v-if="i < currentStep" class="sr-only">
                            (selesai)</span
                        ></span
                    >
                </li>
            </ol>
            <button
                v-if="status.state === 'accepted' && !terminal && !soundOn"
                type="button"
                class="flex min-h-12 w-full items-center justify-center gap-2 rounded-full bg-primary font-semibold text-primary-foreground"
                @click="enableSound"
            >
                <Volume2 class="size-5" />Aktifkan bunyi pemberitahuan
            </button>
            <button
                v-if="!terminal"
                type="button"
                class="flex min-h-12 w-full items-center justify-center gap-2 rounded-full bg-muted font-semibold"
                :disabled="refreshing"
                @click="refresh"
            >
                <RefreshCw
                    class="size-5"
                    :class="{ 'animate-spin': refreshing }"
                />Semak status
            </button>
            <section
                v-if="status.branches.length > 1"
                class="space-y-2 rounded-[14px] border bg-card px-3.5 pt-3.5 pb-2 shadow-card"
                aria-label="Cawangan lain"
            >
                <h2 class="text-sm font-semibold">Cawangan Klinik Putrijaya</h2>
                <button
                    v-if="!patientLocation"
                    type="button"
                    class="flex min-h-11 w-full items-center justify-center rounded-xl border border-input font-semibold text-foreground"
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
                    class="text-sm font-medium text-emerald-700"
                >
                    Cawangan paling dekat: {{ nearestBranch }}
                </p>
                <ul class="space-y-2">
                    <li
                        v-for="branch in sortedBranches"
                        :key="branch.name"
                        class="flex items-center justify-between gap-3 rounded-xl border p-3 text-sm"
                        :class="
                            branch.current ? 'border-primary bg-primary/10' : ''
                        "
                    >
                        <div class="min-w-0">
                            <p class="font-medium">
                                {{ branch.name
                                }}<span
                                    v-if="branch.current"
                                    class="ml-2 text-xs text-primary"
                                    >Cawangan anda</span
                                >
                            </p>
                            <p
                                v-if="branch.distance !== null"
                                class="text-xs font-medium text-emerald-700"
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
                                class="text-xs font-medium text-primary underline"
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

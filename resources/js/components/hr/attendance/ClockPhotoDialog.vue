<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    Camera,
    Check,
    MapPinOff,
    RefreshCcw,
    X,
} from '@lucide/vue';
import {
    DialogContent,
    DialogDescription,
    DialogOverlay,
    DialogPortal,
    DialogRoot,
    DialogTitle,
} from 'reka-ui';
import { computed, nextTick, onBeforeUnmount, reactive, ref, watch } from 'vue';
import ClockLocationConsent from '@/components/hr/attendance/ClockLocationConsent.vue';
import ClockPanel from '@/components/hr/attendance/ClockPanel.vue';
import ClockPhotoNotice, {
    CLOCK_PHOTO_NOTICE_VERSION,
} from '@/components/hr/attendance/ClockPhotoNotice.vue';
import WorkspaceBranchSwitcher from '@/components/workspace/WorkspaceBranchSwitcher.vue';
import {
    CAMERA_REFUSED,
    clockPhotoState as state,
    csrfToken,
    markNoticeSeen,
    NoticeNeeded,
    PASS_REFUSALS,
    passRefusalNote,
    readLocation,
    resetClockPhoto,
    sendPress,
    takeToken,
    WITHOUT_LOCATION,
} from '@/composables/useClockPhoto';
import { useClockShortcut } from '@/composables/useClockShortcut';

/**
 * HR-PHOTO camera flow (owner, 2026-11-12: option 2 "Camera app"; Daniel's board V2 and GUIDE section 18). Mounted
 * once per layout. Full screen on a phone, a pop-up from 640 px (owner, 31 Dec 2026): the round camera in the shift ring (owner's pick "Cincin", 31 Dec 2026); it opens only when
 * someone presses Clock in or Clock out.
 * Live camera only: there is no gallery or file picker, and nothing is kept in the browser after the press.
 */
const video = ref<HTMLVideoElement | null>(null);
const shutter = ref<HTMLButtonElement | null>(null);
const usePhotoButton = ref<HTMLButtonElement | null>(null);
const doneButton = ref<HTMLButtonElement | null>(null);
const facing = ref<'user' | 'environment'>('user');
const canSwitch = ref(false);
const preview = ref('');
// A line on the camera step after a photo was thrown away (the pass ran out).
const cameraNote = ref('');
// After any other refusal, "Use photo" turns off and Retake is the one filled action.
const refused = ref(false);
const shooting = ref(false);
let photo: Blob | null = null;
let stream: MediaStream | null = null;

const open = computed(() => state.step !== 'idle');
const title = computed(() => (state.kind === 'in' ? 'Clock in' : 'Clock out'));
const capturing = computed(() =>
    ['blocked', 'starting', 'camera', 'review', 'sending', 'failed'].includes(
        state.step,
    ),
);
const notice = computed(() => state.step === 'notice');
// HR-16a on the Me press: the consent step and the one location read come before the camera, on a light sheet.
const consent = computed(
    () => state.step === 'consent' && state.location !== null,
);
const locating = computed(() => state.step === 'locating');
const page = usePage();
const { clock, load, press } = useClockShortcut();
const canPickBranch = computed(
    () =>
        state.kind === 'in' &&
        ['blocked', 'camera', 'failed'].includes(state.step) &&
        page.props.branchContext?.canSwitch === true,
);
// The location read for this press, as a chip; a branch that checks nothing shows none.
const locationChip = computed(() =>
    state.location === null
        ? null
        : state.extra.clock_position
          ? { text: 'Location ready', ok: true }
          : { text: 'Location not shared', ok: false },
);
const choice =
    'flex min-h-12 w-full items-center justify-center gap-2.5 rounded-full px-5 text-base font-semibold focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 focus-visible:outline-none disabled:opacity-60';
const filled = 'bg-primary text-primary-foreground';
const outline = 'border border-input bg-card hover:bg-muted';
const link =
    'min-h-11 text-[15px] font-medium text-link hover:underline focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';

const stopStream = () => {
    stream?.getTracks().forEach((track) => track.stop());
    stream = null;
};

const clearPreview = () => {
    if (preview.value) {
        URL.revokeObjectURL(preview.value);
    }

    preview.value = '';
    photo = null;
};

const startCamera = async () => {
    stopStream();
    state.error = '';

    if (!navigator.mediaDevices?.getUserMedia) {
        state.step = 'failed';
        state.error = CAMERA_REFUSED;

        return;
    }

    try {
        stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: facing.value },
            audio: false,
        });
        const devices = await navigator.mediaDevices
            .enumerateDevices()
            .catch(() => []);
        canSwitch.value =
            devices.filter((d) => d.kind === 'videoinput').length > 1;
        state.step = 'camera';
        await nextTick();

        if (video.value) {
            video.value.srcObject = stream;
            await video.value.play().catch(() => undefined);
        }

        shutter.value?.focus();
    } catch {
        state.step = 'failed';
        state.error = CAMERA_REFUSED;
    }
};

// The token is taken when the camera opens; a retake after it ran out takes a fresh one.
const begin = async () => {
    try {
        state.token = await takeToken(state.kind);
    } catch (e) {
        if (e instanceof NoticeNeeded) {
            // The one-time "About clock-in photos" notice comes before the first camera use.
            state.step = 'notice';

            return;
        }

        state.step = 'failed';
        state.error = 'KPJaya could not start the camera. Try again.';

        return;
    }

    await startCamera();
};

// The location is read once, at the press; the result rides along with the photo. A flow closed meanwhile ignores it.
const checkLocation = async (agreed: boolean) => {
    const key = state.key;
    state.step = 'locating';
    const extra = await readLocation(agreed);

    if (state.key !== key || state.step !== 'locating') {
        return;
    }

    state.extra = { ...state.extra, ...extra };

    // Clock in needs location turned on (owner, 31 Dec 2026); clock out is never stopped.
    if (state.kind === 'in' && extra.location_unavailable) {
        state.error =
            extra.location_unavailable === 'denied'
                ? 'Turn on location to clock in. Allow it for KPJaya in the browser settings, then check again.'
                : 'Your location could not be found. Turn on location and Wi-Fi, then check again.';
        state.step = 'blocked';

        return;
    }

    // Daniel: a read that fails or is refused says so in words on the camera screen; the press still goes ahead.
    cameraNote.value =
        extra.location_unavailable === 'denied'
            ? 'Location is not allowed for KPJaya on this device, so this is recorded without it.'
            : extra.location_unavailable === 'failed'
              ? 'Your location could not be read in time, so this is recorded without it.'
              : '';
    state.step = 'starting';
    await begin();
};

// The new read replaces the first, so an earlier refusal never rides along.
const checkAgain = () => {
    const agreed = state.extra.location_consent === true;
    state.extra = {};
    void checkLocation(agreed);
};

// "How to turn on location": a web page cannot open the device's settings, so these are the steps for this device.
const showLocationSteps = ref(false);
const locationSteps = /iPhone|iPad/.test(navigator.userAgent)
    ? [
          'Open Settings > Privacy & Security > Location Services and turn it on.',
          'In the same list, tap your browser, such as Safari or Chrome, and choose While Using the App.',
          'Come back here and tap Check again.',
      ]
    : /Android/.test(navigator.userAgent)
      ? [
            'Swipe down from the top of the screen and turn on Location.',
            'In Chrome, tap More (three dots) > Site controls and allow Location.',
            'Come back here and tap Check again.',
        ]
      : [
            'Select the icon on the left of the web address, then Site settings, and allow Location.',
            "Turn on location in this computer's privacy settings.",
            'Come back here and select Check again.',
        ];

const withoutLocation = async () => {
    state.extra = { ...state.extra, ...WITHOUT_LOCATION };
    facing.value = 'user';
    state.step = 'starting';
    await begin();
};

watch(
    () => state.step,
    (step, before) => {
        if (before !== 'idle') {
            return;
        }

        if (step === 'starting' || step === 'locating') {
            facing.value = 'user';
        }

        if (step === 'starting') {
            void begin();
        } else if (step === 'locating') {
            void checkLocation(false);
        }
    },
);

const noticeRead = async () => {
    try {
        await markNoticeSeen(CLOCK_PHOTO_NOTICE_VERSION);
    } catch {
        state.step = 'failed';
        state.error = 'This did not go through. Try again.';

        return;
    }

    state.step = 'starting';
    await begin();
};

const switchCamera = async () => {
    facing.value = facing.value === 'user' ? 'environment' : 'user';
    await startCamera();
};

const take = async () => {
    const el = video.value;

    if (!el || !el.videoWidth || shooting.value) {
        return;
    }

    shooting.value = true;

    const canvas = document.createElement('canvas');
    const scale = Math.min(1, 1280 / Math.max(el.videoWidth, el.videoHeight));
    canvas.width = Math.round(el.videoWidth * scale);
    canvas.height = Math.round(el.videoHeight * scale);
    canvas.getContext('2d')?.drawImage(el, 0, 0, canvas.width, canvas.height);
    const blob = await new Promise<Blob | null>((resolve) =>
        canvas.toBlob(resolve, 'image/jpeg', 0.88),
    );

    if (!blob) {
        shooting.value = false;

        return;
    }

    // The pass is taken at the shutter, so time on the camera screen never counts against the person.
    try {
        state.token = await takeToken(state.kind);
    } catch (e) {
        shooting.value = false;

        if (e instanceof NoticeNeeded) {
            stopStream();
            state.step = 'notice';

            return;
        }

        cameraNote.value = 'KPJaya could not take the photo. Try again.';

        return;
    }

    shooting.value = false;
    cameraNote.value = '';
    refused.value = false;
    state.error = '';
    clearPreview();
    photo = blob;
    preview.value = URL.createObjectURL(blob);
    stopStream();
    state.step = 'review';
    await nextTick();
    usePhotoButton.value?.focus();
};

const retake = async () => {
    clearPreview();
    state.error = '';
    refused.value = false;
    cameraNote.value = '';
    state.step = 'starting';
    await begin();
};

// "8:12 AM" from the server, as the 24-hour clock this screen shows.
const hourMinute = (time: string) => {
    const parts = time.match(/^(\d{1,2}):(\d{2}) (AM|PM)$/);

    return parts
        ? `${String((Number(parts[1]) % 12) + (parts[3] === 'PM' ? 12 : 0)).padStart(2, '0')}:${parts[2]}`
        : time;
};

// "Use photo": the server records the time now.
const usePhoto = async () => {
    if (!photo || state.step !== 'review' || refused.value) {
        return;
    }

    state.step = 'sending';
    state.error = '';

    try {
        const result = await sendPress(photo);
        state.result = { ...result, time: hourMinute(result.time) };
        // The photo stays in the ring until Done.
        photo = null;
        state.step = 'done';
        await nextTick();
        doneButton.value?.focus();
        await offerUndo();
    } catch (e) {
        const message = e instanceof Error ? e.message : 'Try again.';

        if (PASS_REFUSALS.includes(message)) {
            // The photo is thrown away and the camera opens again, with one line saying why: no dead "Use photo".
            clearPreview();
            state.error = '';
            state.step = 'starting';
            await startCamera();
            cameraNote.value = passRefusalNote(message);

            return;
        }

        state.step = 'review';
        state.error = message;
        refused.value = true;
    }
};

// Undo clock-out, for the 15 minutes the server allows (owner, 16 Nov 2026). The server checks everything again.
const undo = reactive({ seconds: 0, processing: false, error: '', key: '' });
let undoTimer: ReturnType<typeof setInterval> | undefined;
const stopUndo = () => {
    clearInterval(undoTimer);
    Object.assign(undo, { seconds: 0, processing: false, error: '' });
};
const offerUndo = async () => {
    if (state.kind !== 'out') {
        return;
    }

    await load();

    if (state.step !== 'done' || !clock.undo) {
        return;
    }

    const ends = Date.now() + 15 * 60_000;
    undo.key = crypto.randomUUID();
    undo.seconds = 15 * 60;
    undoTimer = setInterval(() => {
        undo.seconds = Math.max(0, Math.ceil((ends - Date.now()) / 1000));
    }, 1000);
};
const undoLeft = computed(
    () =>
        `${String(Math.floor(undo.seconds / 60)).padStart(2, '0')}:${String(undo.seconds % 60).padStart(2, '0')}`,
);
const undoClockOut = async () => {
    if (!clock.undo || undo.processing) {
        return;
    }

    undo.processing = true;
    undo.error = '';
    const response = await fetch('/hr/attendance/clock-out/undo', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': csrfToken(),
        },
        body: JSON.stringify({
            session_id: clock.undo.sessionId,
            expected_lock_version: clock.undo.lockVersion,
            idempotency_key: undo.key,
        }),
    }).catch(() => null);

    if (response?.ok) {
        close();

        return;
    }

    const json = await response?.json().catch(() => null);
    undo.processing = false;
    undo.error =
        (Object.values(json?.errors ?? {})[0] as string[] | undefined)?.[0] ??
        'This did not go through. Try again.';
};

const openAttendance = () => {
    close();
    router.visit('/hr/attendance');
};

const close = () => {
    if (state.step === 'sending') {
        return;
    }

    const wasDone = state.step === 'done';
    const after = state.onDone;
    stopUndo();
    stopStream();
    clearPreview();
    refused.value = false;
    cameraNote.value = '';
    showLocationSteps.value = false;
    resetClockPhoto();

    if (wasDone) {
        if (after) {
            after();
        } else {
            router.reload();
        }
    }
};

const chipTone = computed(() => {
    switch (state.result?.chip.code) {
        case 'on_time':
            return 'bg-success-wash text-success';
        case 'late':
        case 'left_early':
            return 'bg-warning-wash text-warning-strong';
        default:
            return 'bg-muted text-foreground';
    }
});

// Another branch may check location, so the press starts again there.
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        if (canPickBranch.value) {
            close();
            press();
        }
    },
);

// Safety net (Rashid and Sofia, #670 review): a layout change unmounts the dialog, so the shared flow is reset too and
// can never leave the dialog reopening or a press refused.
onBeforeUnmount(() => {
    stopUndo();
    stopStream();
    clearPreview();
    refused.value = false;
    cameraNote.value = '';
    resetClockPhoto();
});
</script>

<template>
    <DialogRoot
        :open="open"
        @update:open="(value: boolean) => !value && close()"
    >
        <DialogPortal>
            <DialogOverlay
                class="fixed inset-0 z-50 bg-black/[0.28] backdrop-blur-[4px] dark:bg-black/50"
            />
            <DialogContent
                data-test="clock-photo-dialog"
                class="fixed inset-0 z-50 overflow-y-auto bg-card text-card-foreground outline-none motion-safe:data-[state=open]:animate-in motion-safe:data-[state=open]:fade-in-0 sm:inset-auto sm:top-1/2 sm:left-1/2 sm:max-h-[calc(100dvh-2rem)] sm:w-[440px] sm:-translate-x-1/2 sm:-translate-y-1/2 sm:rounded-[26px] sm:shadow-2xl"
                @escape-key-down="
                    (e: Event) => state.step === 'sending' && e.preventDefault()
                "
                @pointer-down-outside="(e: Event) => e.preventDefault()"
                @open-auto-focus="
                    (e: Event) => state.step === 'consent' && e.preventDefault()
                "
            >
                <div
                    class="flex min-h-full flex-col px-4 pt-[max(1.25rem,env(safe-area-inset-top))] pb-[max(1.25rem,env(safe-area-inset-bottom))] sm:min-h-0 sm:px-7 sm:py-5"
                >
                    <div
                        class="flex h-11 items-center justify-between"
                        :class="
                            canPickBranch || locating
                                ? 'sm:justify-end'
                                : 'sm:hidden'
                        "
                    >
                        <div
                            class="flex items-center gap-2.5 text-[17px] font-semibold tracking-tight sm:hidden"
                        >
                            <img
                                src="/kp-mark-56.png"
                                alt=""
                                class="size-[34px] rounded-full"
                                width="34"
                                height="34"
                            />
                            {{ page.props.name }}
                        </div>
                        <div
                            v-if="canPickBranch"
                            class="[&_button]:h-11 [&_button]:rounded-full [&_button]:border [&_button]:border-border [&_button]:bg-card [&_button]:px-4 [&_button]:text-[15px] [&_button]:font-medium"
                            data-test="clock-photo-branch"
                        >
                            <WorkspaceBranchSwitcher />
                        </div>
                        <!-- The first screen when consent is already given: a phone has no Escape, so it needs its own way out
                         (Suresh, m2). Closing records nothing. -->
                        <button
                            v-else-if="locating"
                            type="button"
                            class="flex size-11 items-center justify-center rounded-full border focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            aria-label="Close"
                            data-test="clock-location-checking-close"
                            @click="close"
                        >
                            <X class="size-5" aria-hidden="true" />
                        </button>
                    </div>

                    <!-- The one-time "About clock-in photos" notice -->
                    <div v-if="notice" class="m-auto w-full max-w-[430px] py-2">
                        <ClockPhotoNotice
                            @continue="noticeRead"
                            @cancel="close"
                        />
                    </div>

                    <!-- HR-16a: consent, once per version, then one location read -->
                    <div
                        v-else-if="consent && state.location"
                        class="m-auto w-full max-w-[430px] py-2"
                    >
                        <ClockLocationConsent
                            :kind="state.kind"
                            :location="state.location"
                            @agree="checkLocation(true)"
                            @without="withoutLocation"
                            @cancel="close"
                        />
                    </div>

                    <div v-else class="m-auto w-full max-w-[360px] py-2">
                        <!-- The steps take the ring's place, so they fit without scrolling. -->
                        <ClockPanel
                            v-show="
                                !(showLocationSteps && state.step === 'blocked')
                            "
                            :kind="state.kind"
                            :panel="clock.panel"
                            :offset="clock.offset"
                            :result="state.result"
                        >
                            <div
                                v-if="locating"
                                class="px-8"
                                data-test="clock-location-checking"
                            >
                                <DialogTitle class="sr-only">{{
                                    title
                                }}</DialogTitle>
                                <DialogDescription
                                    class="flex flex-col gap-1 text-base text-foreground"
                                    role="status"
                                >
                                    <span>Checking your location…</span>
                                    <!-- Daniel: no animation, but a line so it never looks frozen. -->
                                    <span class="text-sm"
                                        >This can take up to 10 seconds.</span
                                    >
                                </DialogDescription>
                            </div>
                            <template v-else>
                                <video
                                    v-show="state.step === 'camera'"
                                    ref="video"
                                    class="absolute inset-0 size-full object-cover"
                                    :class="
                                        facing === 'user' ? '-scale-x-100' : ''
                                    "
                                    playsinline
                                    muted
                                    aria-hidden="true"
                                />
                                <img
                                    v-if="preview"
                                    :src="preview"
                                    alt="Your photo"
                                    class="absolute inset-0 size-full object-cover"
                                    data-test="clock-photo-preview"
                                />
                                <template v-if="state.step === 'camera'">
                                    <div
                                        class="pointer-events-none relative -mt-6 h-[62%] w-[45%] rounded-[50%] border-[3px] border-dashed border-white/90"
                                        aria-hidden="true"
                                    />
                                    <p
                                        class="pointer-events-none absolute bottom-5 rounded-full bg-card px-3.5 py-1 text-[13.5px]"
                                    >
                                        Look at the camera
                                    </p>
                                </template>
                                <p
                                    v-else-if="state.step === 'starting'"
                                    class="text-sm"
                                    role="status"
                                >
                                    Starting the camera…
                                </p>
                                <p
                                    v-else-if="state.step === 'failed'"
                                    class="text-sm"
                                    aria-hidden="true"
                                >
                                    Camera not available
                                </p>
                                <MapPinOff
                                    v-else-if="state.step === 'blocked'"
                                    class="size-14 text-destructive"
                                    aria-hidden="true"
                                />
                            </template>
                            <template #corner>
                                <button
                                    v-if="canSwitch && state.step === 'camera'"
                                    type="button"
                                    class="absolute right-1 bottom-3 flex size-11 items-center justify-center rounded-full border bg-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                    aria-label="Switch camera"
                                    data-test="clock-photo-switch"
                                    @click="switchCamera"
                                >
                                    <RefreshCcw
                                        class="size-5"
                                        aria-hidden="true"
                                    />
                                </button>
                            </template>
                        </ClockPanel>

                        <!-- Camera and review -->
                        <template v-if="capturing">
                            <DialogTitle class="sr-only">
                                {{
                                    state.step === 'review' ||
                                    state.step === 'sending'
                                        ? `${title} · Check your photo`
                                        : title
                                }}
                            </DialogTitle>
                            <DialogDescription class="sr-only">
                                Take a photo of your face to
                                {{ title.toLowerCase() }}. HR can see it. It is
                                kept for 7 years.
                            </DialogDescription>
                            <p
                                v-if="locationChip && state.step === 'camera'"
                                class="mx-auto mt-3 flex w-fit items-center gap-1.5 rounded-full px-3 py-1 text-[13.5px] font-medium"
                                :class="
                                    locationChip.ok
                                        ? 'bg-success-wash text-success'
                                        : 'bg-warning-wash text-warning-strong'
                                "
                                data-test="clock-photo-location"
                            >
                                <Check
                                    v-if="locationChip.ok"
                                    class="size-3.5"
                                    aria-hidden="true"
                                />
                                {{ locationChip.text }}
                            </p>
                            <p
                                v-if="state.error && state.step === 'review'"
                                id="clock-photo-error"
                                class="mt-4 flex items-start gap-2 text-sm text-destructive"
                                role="alert"
                                data-test="clock-photo-error"
                            >
                                <AlertCircle
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{ state.error }}</span>
                            </p>
                            <p
                                v-if="cameraNote && state.step === 'camera'"
                                class="mt-3 flex items-start gap-2 text-sm text-warning-strong"
                                role="alert"
                                data-test="clock-photo-camera-note"
                            >
                                <AlertCircle
                                    class="mt-0.5 size-4 shrink-0"
                                    aria-hidden="true"
                                />
                                <span>{{ cameraNote }}</span>
                            </p>

                            <!-- Camera refused or unavailable: no clock-in without a photo -->
                            <div
                                v-if="state.step === 'failed'"
                                class="mt-4 flex flex-col gap-4"
                                role="alert"
                                data-test="clock-photo-failed"
                            >
                                <p
                                    class="text-center text-[15px] text-destructive"
                                >
                                    {{ state.error }}
                                </p>
                                <button
                                    type="button"
                                    :class="[choice, filled]"
                                    @click="retake"
                                >
                                    Try again
                                </button>
                            </div>
                            <!-- Location is off: no clock-in -->
                            <div
                                v-else-if="state.step === 'blocked'"
                                class="mt-4 flex flex-col gap-4"
                                role="alert"
                                data-test="clock-location-blocked"
                            >
                                <p
                                    class="text-center text-[15px] text-destructive"
                                >
                                    {{ state.error }}
                                </p>
                                <button
                                    type="button"
                                    :class="[choice, filled]"
                                    data-test="clock-location-again"
                                    @click="checkAgain"
                                >
                                    Check again
                                </button>
                                <button
                                    type="button"
                                    class="-mt-2"
                                    :class="link"
                                    :aria-expanded="showLocationSteps"
                                    data-test="clock-location-how"
                                    @click="
                                        showLocationSteps = !showLocationSteps
                                    "
                                >
                                    How to turn on location
                                </button>
                                <ol
                                    v-if="showLocationSteps"
                                    class="-mt-2 flex list-decimal flex-col gap-1.5 rounded-2xl bg-muted py-3 pr-4 pl-8 text-sm text-foreground"
                                    data-test="clock-location-steps"
                                >
                                    <li v-for="s in locationSteps" :key="s">
                                        {{ s }}
                                    </li>
                                </ol>
                            </div>
                            <button
                                v-else-if="state.step === 'camera'"
                                ref="shutter"
                                type="button"
                                class="mt-4.5"
                                :class="[choice, filled]"
                                data-test="clock-photo-shutter"
                                :disabled="shooting"
                                @click="take"
                            >
                                <Camera class="size-5" aria-hidden="true" />
                                {{ title }}
                            </button>
                            <div
                                v-else-if="
                                    state.step === 'review' ||
                                    state.step === 'sending'
                                "
                                class="mt-4.5 flex gap-2.5"
                            >
                                <button
                                    type="button"
                                    :class="[
                                        choice,
                                        refused ? filled : outline,
                                    ]"
                                    data-test="clock-photo-retake"
                                    :disabled="state.step === 'sending'"
                                    @click="retake"
                                >
                                    Retake
                                </button>
                                <button
                                    ref="usePhotoButton"
                                    type="button"
                                    :class="[
                                        choice,
                                        refused
                                            ? `${outline} text-muted-foreground`
                                            : filled,
                                    ]"
                                    data-test="clock-photo-use"
                                    :disabled="state.step === 'sending'"
                                    :aria-disabled="
                                        refused ? 'true' : undefined
                                    "
                                    :aria-describedby="
                                        refused
                                            ? 'clock-photo-error'
                                            : undefined
                                    "
                                    @click="usePhoto"
                                >
                                    {{
                                        state.step === 'sending'
                                            ? state.kind === 'in'
                                                ? 'Clocking in…'
                                                : 'Clocking out…'
                                            : 'Use photo'
                                    }}
                                </button>
                            </div>
                            <div
                                v-if="state.step !== 'sending'"
                                class="mt-2.5 -mb-3 flex justify-between"
                            >
                                <button
                                    type="button"
                                    :class="link"
                                    data-test="clock-photo-close"
                                    @click="close"
                                >
                                    Back
                                </button>
                                <button
                                    v-if="state.step !== 'review'"
                                    type="button"
                                    :class="link"
                                    @click="openAttendance"
                                >
                                    My attendance
                                </button>
                            </div>
                        </template>

                        <!-- Confirmation -->
                        <template
                            v-else-if="state.step === 'done' && state.result"
                        >
                            <div role="status" data-test="clock-photo-done">
                                <p
                                    class="mx-auto mt-3 flex w-fit items-center gap-1.5 rounded-full px-3 py-1 text-[13.5px] font-medium"
                                    :class="chipTone"
                                    data-test="clock-photo-chip"
                                >
                                    <span
                                        class="size-[7px] rounded-full bg-current"
                                        aria-hidden="true"
                                    />
                                    {{ state.result.chip.label }}
                                </p>
                                <div
                                    class="mt-3 flex min-h-12 items-center justify-center gap-2 rounded-2xl bg-success-wash px-4 text-lg font-bold text-success"
                                >
                                    <Check class="size-5" aria-hidden="true" />
                                    <DialogTitle>{{
                                        state.result.title
                                    }}</DialogTitle>
                                </div>
                                <DialogDescription class="sr-only">
                                    {{ state.result.time }} at
                                    {{ state.result.branch }}
                                </DialogDescription>
                            </div>
                            <button
                                ref="doneButton"
                                type="button"
                                class="mt-2.5"
                                :class="[choice, filled]"
                                data-test="clock-photo-done-button"
                                @click="close"
                            >
                                Done
                            </button>
                            <button
                                v-if="undo.seconds > 0"
                                type="button"
                                class="mt-2.5"
                                :class="[choice, outline]"
                                data-test="clock-photo-undo"
                                :disabled="undo.processing"
                                @click="undoClockOut"
                            >
                                <span
                                    >Undo clock out (<span
                                        class="tabular-nums"
                                        aria-hidden="true"
                                        >{{ undoLeft }}</span
                                    >)</span
                                >
                            </button>
                            <p
                                v-if="undo.error"
                                class="mt-3 text-center text-sm text-destructive"
                                role="alert"
                            >
                                {{ undo.error }}
                            </p>
                        </template>
                    </div>
                </div>
            </DialogContent>
        </DialogPortal>
    </DialogRoot>
</template>

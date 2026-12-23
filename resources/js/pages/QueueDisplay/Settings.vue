<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import TvLivePreview from '@/components/queue-display/TvLivePreview.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageFrame } from '@/components/ui/page-frame';
import { OperationalSelect } from '@/components/ui/select';
import { formatClinicDayTime } from '@/lib/clinic-time';
import type { DisplaySettings } from '@/lib/queue-display';

type RoomKind = 'consultation' | 'dispensary' | 'treatment';
type RoomRow = {
    id: number;
    kind: RoomKind;
    name: string;
    sortOrder: number;
    isActive: boolean;
    lockVersion: number;
};

const props = defineProps<{
    branches: Array<{ id: number; name: string }>;
    branch: { id: number; name: string };
    rooms: RoomRow[];
    settings: DisplaySettings;
    youtubeUrl: string | null;
    maxPosters: number;
    screenUrl: string;
    // Q-16f: today's call counts for this branch, counts only.
    callsToday?: {
        total: number;
        recalls: number;
        byService: Record<string, { calls: number; recalls: number }>;
    } | null;
    // Who last saved this branch's screen settings and when (staff-visibility rule); null before the first save.
    settingsSaved?: { savedAt: string | null; savedBy: string | null } | null;
}>();

const kindLabels: Record<RoomKind, string> = {
    consultation: 'Consultation room',
    dispensary: 'Dispensary',
    treatment: 'Treatment room',
};

const kindOptions = (Object.keys(kindLabels) as RoomKind[]).map((kind) => ({
    value: kind,
    label: kindLabels[kind],
}));

const selectBranch = (branchId: number | string) => {
    router.get(
        '/queue-display-settings',
        { branch: String(branchId) },
        { preserveScroll: true },
    );
};

const roomForm = useForm({
    kind: 'consultation' as RoomKind,
    name: '',
    sort_order: 10,
});
const addRoom = () => {
    roomForm.post(`/queue-display-settings/branches/${props.branch.id}/rooms`, {
        preserveScroll: true,
        onSuccess: () => {
            roomForm.reset('name');
            addingRoom.value = false;
        },
    });
};
const addingRoom = ref(false);

const editingId = ref<number | null>(null);
const editForm = useForm({ name: '', sort_order: 0, lock_version: 1 });
const beginEdit = (room: RoomRow) => {
    editingId.value = room.id;
    editForm.name = room.name;
    editForm.sort_order = room.sortOrder;
    editForm.lock_version = room.lockVersion;
    editForm.clearErrors();
};
const saveEdit = () => {
    if (editingId.value === null) {
        return;
    }

    editForm.patch(`/queue-display-settings/rooms/${editingId.value}`, {
        preserveScroll: true,
        onSuccess: () => (editingId.value = null),
    });
};
const toggleRoom = (room: RoomRow) => {
    router.post(
        `/queue-display-settings/rooms/${room.id}/${room.isActive ? 'deactivate' : 'activate'}`,
        { lock_version: room.lockVersion },
        { preserveScroll: true },
    );
};

const settingsForm = useForm({
    ticker_text: props.settings.tickerText ?? '',
    youtube_url: props.youtubeUrl ?? '',
    poster_seconds: props.settings.posterSeconds,
    call_display_mode: props.settings.callDisplayMode ?? 'number',
    lock_version: props.settings.lockVersion,
});
// Q-3 (Yasmin's wording): the help text names the privacy level of the chosen mode.
const callModeHelp = computed(
    () =>
        ({
            number: 'The TV and the spoken call use the queue number only. No patient name is shown or spoken.',
            short_name:
                "The TV shows and speaks the queue number and the first two words of the patient's name (only the first word if both are long), without bin, binti, a/l or a/p. For example A-012 · Ahmad Ismail. Everyone in the waiting room sees and hears part of the name.",
            name: "The TV shows and speaks each patient's full registered name to everyone in the waiting room. This is the least private choice.",
        })[
            settingsForm.call_display_mode as 'number' | 'short_name' | 'name'
        ] ?? '',
);
watch(
    () => [props.settings, props.youtubeUrl] as const,
    ([settings, youtubeUrl]) => {
        if (!settingsForm.isDirty) {
            settingsForm.defaults({
                ticker_text: settings.tickerText ?? '',
                youtube_url: youtubeUrl ?? '',
                poster_seconds: settings.posterSeconds,
                call_display_mode: settings.callDisplayMode ?? 'number',
                lock_version: settings.lockVersion,
            });
            settingsForm.reset();
        } else {
            settingsForm.lock_version = settings.lockVersion;
        }
    },
);
const saveSettings = () => {
    settingsForm
        .transform((data) => ({
            ...data,
            ticker_text: data.ticker_text.trim() || null,
            youtube_url: data.youtube_url.trim() || null,
        }))
        .patch(`/queue-display-settings/branches/${props.branch.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                settingsForm.defaults();
                editingCall.value = false;
            },
        });
};
// Rebuild page 12 (owner, 23 Dec 2026): the call mode is chosen in the Calling card's Edit pop-up.
const editingCall = ref(false);
const callModeLabels = {
    number: 'Queue number only',
    short_name: 'Number and short name',
    name: 'Full registered name',
} as const;
const cancelCallMode = () => {
    settingsForm.call_display_mode = props.settings.callDisplayMode ?? 'number';
    settingsForm.clearErrors('call_display_mode');
    editingCall.value = false;
};

const posterForm = useForm<{ poster: File | null; lock_version: number }>({
    poster: null,
    lock_version: props.settings.lockVersion,
});
const posterInput = ref<HTMLInputElement | null>(null);
// Page review 19 (owner, 8 Dec 2026): the poster picker is a tile beside the posters. Choose or drop an image, see
// it, then upload. The server still checks the type and size; this only catches the obvious mistakes early.
const posterTypes = ['image/jpeg', 'image/png', 'image/webp'];
const posterPreview = ref<string | null>(null);
const posterProblem = ref('');
const dragging = ref(false);
const setPoster = (file: File | null) => {
    if (posterPreview.value) {
        URL.revokeObjectURL(posterPreview.value);
    }

    posterProblem.value = '';
    posterForm.clearErrors();

    if (file && !posterTypes.includes(file.type)) {
        posterProblem.value = 'Choose a JPG, PNG or WebP image.';
        file = null;
    } else if (file && file.size > 5 * 1024 * 1024) {
        posterProblem.value = 'This image is over 5 MB. Choose a smaller one.';
        file = null;
    }

    posterForm.poster = file;
    posterPreview.value = file ? URL.createObjectURL(file) : null;

    if (!file && posterInput.value) {
        posterInput.value.value = '';
    }
};
const dropPoster = (event: DragEvent) => {
    dragging.value = false;
    setPoster(event.dataTransfer?.files?.[0] ?? null);
};
onBeforeUnmount(() => setPoster(null));
const uploadPoster = () => {
    posterForm.lock_version = props.settings.lockVersion;
    posterForm.post(
        `/queue-display-settings/branches/${props.branch.id}/posters`,
        {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => setPoster(null),
        },
    );
};
// Page review 19 (owner, 7 Dec 2026, layout C): the live TV preview can be hidden.
const showSide = ref(true);
const previewRooms = computed(() =>
    props.rooms
        .filter((room) => room.isActive)
        .sort((a, b) => a.sortOrder - b.sortOrder)
        .map((room) => ({ kind: room.kind, name: room.name })),
);
// Rebuild page 12 (owner, 23 Dec 2026): the prototype's card, tile, chip and pop-up look.
const card =
    'min-w-0 rounded-[18px] bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
const tile =
    'flex flex-col rounded-[12px] bg-black/[0.035] px-3 py-2.5 dark:bg-white/5';
const tileLabel = 'block text-[12px] text-muted-foreground';
const tileValue = 'block text-[15px] font-semibold';
const chipBase =
    'inline-flex w-fit rounded-full px-2.5 py-0.5 text-[12px] font-semibold';
const chipOn = `${chipBase} bg-[#e9f8ee] text-[#1d7a3a] dark:bg-emerald-500/15 dark:text-emerald-300`;
const chipOff = `${chipBase} bg-black/[0.06] text-muted-foreground dark:bg-white/10`;
const chipWarn = `${chipBase} bg-[#fff4dc] text-[#8a5a00] dark:bg-amber-500/15 dark:text-amber-300`;
const chipRed = `${chipBase} bg-[#fdeaea] text-[#c7141f] dark:bg-red-500/15 dark:text-red-300`;
const modeOption =
    'flex cursor-pointer flex-col gap-1 rounded-[12px] bg-black/[0.035] p-3.5 transition-colors has-[:checked]:bg-primary/10 has-[:checked]:ring-[1.5px] has-[:checked]:ring-primary/35 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring dark:bg-white/5';
const boxInput =
    'border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] !bg-white text-[14px] text-foreground shadow-none dark:!border-white/20 dark:!bg-card';
const closeClass =
    'grid size-[34px] shrink-0 cursor-pointer place-items-center rounded-full bg-black/[0.06] text-[18px] dark:bg-white/10';
const removePoster = (posterId: string) => {
    router.post(
        `/queue-display-settings/branches/${props.branch.id}/posters/${posterId}/remove`,
        { lock_version: props.settings.lockVersion },
        { preserveScroll: true },
    );
};
</script>

<template>
    <PageFrame width="default">
        <SettingsFrame
            current="display"
            :branches="branches"
            :branch-id="branch.id"
            @branch="selectBranch"
        />

        <div
            class="flex flex-wrap items-center gap-3 text-[13px] text-muted-foreground"
            data-testid="tv-settings-bar"
        >
            <p class="m-0">
                Preview of the waiting-room TV at {{ branch.name }}. The TV
                signs in with its own display account and opens this screen by
                itself.
            </p>
            <Button
                type="button"
                variant="ghost"
                size="sm"
                class="ml-auto rounded-full"
                :aria-expanded="showSide"
                aria-controls="tv-side-panel"
                data-testid="tv-side-toggle"
                @click="showSide = !showSide"
                >{{ showSide ? 'Hide preview' : 'Show preview' }}</Button
            >
        </div>

        <aside
            v-if="showSide"
            id="tv-side-panel"
            aria-label="The TV at this branch"
            data-testid="tv-panel"
        >
            <TvLivePreview
                :branch-name="branch.name"
                :mode="settingsForm.call_display_mode"
                :rooms="previewRooms"
                :ticker-text="settingsForm.ticker_text"
                :poster-url="settings.posters[0]?.url ?? null"
            />
        </aside>

        <div class="grid items-start gap-4 lg:grid-cols-2">
            <section :class="card" data-testid="tv-calling-card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="m-0 text-[15px] font-bold">Calling</h2>
                        <p class="m-0 text-[12px] text-muted-foreground">
                            How the TV calls a patient
                        </p>
                    </div>
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        @click="editingCall = true"
                        >Edit</Button
                    >
                </div>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <div :class="tile">
                        <span :class="tileLabel">Call mode</span>
                        <span :class="tileValue">{{
                            callModeLabels[settings.callDisplayMode ?? 'number']
                        }}</span>
                    </div>
                    <div :class="tile">
                        <span :class="tileLabel">Sound</span>
                        <span :class="tileValue">Chime then voice</span>
                    </div>
                    <div :class="tile">
                        <span :class="tileLabel">Short name</span>
                        <span :class="tileValue"
                            >First two words, at most 24 letters</span
                        >
                    </div>
                    <div :class="tile">
                        <span :class="tileLabel">"Last called"</span>
                        <span :class="tileValue">After 15 minutes</span>
                    </div>
                </div>
            </section>

            <section
                :class="[
                    card,
                    dragging
                        ? 'ring-[1.5px] ring-primary/35 dark:ring-primary/35'
                        : '',
                ]"
                data-testid="poster-add-tile"
                @dragover.prevent="dragging = true"
                @dragleave.self="dragging = false"
                @drop.prevent="dropPoster"
            >
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="m-0 text-[15px] font-bold">Posters</h2>
                        <p class="m-0 text-[12px] text-muted-foreground">
                            Shown between calls ·
                            {{ settings.posters.length }} of {{ maxPosters }}
                        </p>
                    </div>
                    <label
                        v-if="settings.posters.length < maxPosters"
                        class="inline-flex h-9 cursor-pointer items-center rounded-full bg-primary px-4 text-[14px] font-semibold text-primary-foreground has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                    >
                        Upload poster
                        <input
                            ref="posterInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            @change="
                                setPoster(
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null,
                                )
                            "
                        />
                    </label>
                </div>
                <p
                    v-if="settings.posters.length === 0"
                    class="m-0 mt-3 rounded-[12px] bg-black/[0.035] px-3 py-3 text-[13px] text-muted-foreground dark:bg-white/5"
                >
                    No posters yet. Choose an image, or drop one on this card.
                </p>
                <table v-else class="mt-3 w-full text-left text-[14px]">
                    <thead>
                        <tr class="text-[12px] text-muted-foreground">
                            <th class="px-2.5 py-2 font-medium">Poster</th>
                            <th class="px-2.5 py-2 font-medium">Shown</th>
                            <th class="px-2.5 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="(poster, index) in settings.posters"
                            :key="poster.id"
                            class="border-t border-black/[0.06] dark:border-white/10"
                        >
                            <td class="px-2.5 py-2">
                                <span class="flex items-center gap-3">
                                    <img
                                        :src="poster.url"
                                        alt=""
                                        class="h-10 w-16 shrink-0 rounded-[6px] bg-muted object-cover"
                                    />
                                    <span class="font-semibold"
                                        >Poster {{ index + 1 }}</span
                                    >
                                </span>
                            </td>
                            <td class="px-2.5 py-2">
                                <span :class="chipOn">On</span>
                            </td>
                            <td class="px-2.5 py-2 text-right">
                                <button
                                    type="button"
                                    class="cursor-pointer text-[14px] font-semibold text-[#c7141f] hover:underline max-lg:min-h-11 dark:text-red-400"
                                    @click="removePoster(poster.id)"
                                >
                                    Remove
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p class="m-0 mt-3 text-[12px] text-muted-foreground">
                    JPG, PNG or WebP, up to 5 MB each. Posters rotate on the TV.
                    Do not upload anything that identifies a patient.
                </p>
                <p
                    v-if="posterProblem"
                    class="m-0 mt-2 text-[13px] text-destructive"
                    role="alert"
                >
                    {{ posterProblem }}
                </p>
                <InputError :message="posterForm.errors.poster" />
                <InputError :message="posterForm.errors.lock_version" />
                <InputError :message="$page.props.errors?.poster" />
                <InputError :message="$page.props.errors?.lock_version" />
            </section>
        </div>

        <section :class="card" data-testid="rooms-table">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="m-0 text-[15px] font-bold">Rooms</h2>
                    <p class="m-0 text-[12px] text-muted-foreground">
                        Names the TV shows when a patient is called. Doctors
                        pick their room for the day in the Consultation queue.
                        Rooms are deactivated, never deleted.
                    </p>
                </div>
                <Button
                    type="button"
                    class="rounded-full"
                    @click="addingRoom = true"
                    >Add room</Button
                >
            </div>
            <p
                v-if="rooms.length === 0"
                class="m-0 mt-3 rounded-[12px] bg-black/[0.035] px-3 py-3 text-[13px] text-muted-foreground dark:bg-white/5"
            >
                No rooms yet. Add the consultation rooms first, for example
                Consultation Room 1 to 4.
            </p>
            <div v-else class="room-table mt-3">
                <table class="w-full text-left text-[14px]">
                    <thead>
                        <tr class="text-[12px] text-muted-foreground">
                            <th class="px-2.5 py-2 font-medium">Room name</th>
                            <th class="px-2.5 py-2 font-medium">Type</th>
                            <th class="px-2.5 py-2 font-medium">Order</th>
                            <th class="px-2.5 py-2 font-medium">Status</th>
                            <th class="px-2.5 py-2">
                                <span class="sr-only">Actions</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="room in rooms"
                            :key="room.id"
                            class="border-t border-black/[0.06] dark:border-white/10"
                        >
                            <td
                                class="px-2.5 py-3 font-semibold"
                                data-label="Room name"
                            >
                                {{ room.name }}
                            </td>
                            <td class="px-2.5 py-3" data-label="Type">
                                {{ kindLabels[room.kind] }}
                            </td>
                            <td
                                class="px-2.5 py-3 tabular-nums"
                                data-label="Order"
                            >
                                {{ room.sortOrder }}
                            </td>
                            <td class="px-2.5 py-3" data-label="Status">
                                <span
                                    :class="room.isActive ? chipOn : chipOff"
                                    >{{
                                        room.isActive ? 'Active' : 'Inactive'
                                    }}</span
                                >
                            </td>
                            <td class="px-2.5 py-2" data-label="Actions">
                                <div class="flex justify-end gap-2">
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="beginEdit(room)"
                                        >Edit</Button
                                    >
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        @click="toggleRoom(room)"
                                    >
                                        {{
                                            room.isActive
                                                ? 'Deactivate'
                                                : 'Activate'
                                        }}
                                    </Button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section :class="card" data-testid="tv-screen-content">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="m-0 text-[15px] font-bold">Screen content</h2>
                    <p class="m-0 text-[12px] text-muted-foreground">
                        Scrolling text, video and poster time on the TV
                    </p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <Button
                        type="submit"
                        form="screen-content-form"
                        class="rounded-full"
                        :disabled="settingsForm.processing"
                        >Save screen content</Button
                    >
                    <Button as-child class="rounded-full">
                        <a :href="screenUrl" target="_blank" rel="noopener"
                            >Preview screen<span class="sr-only"
                                >(opens in a new tab)</span
                            ></a
                        >
                    </Button>
                </div>
            </div>
            <form
                id="screen-content-form"
                class="mt-3 grid gap-3 md:grid-cols-[2fr_2fr_1fr]"
                @submit.prevent="saveSettings"
            >
                <label class="grid gap-1.5 text-[12px] text-muted-foreground">
                    <span>Scrolling text (shown at the bottom of the TV)</span>
                    <Input
                        v-model="settingsForm.ticker_text"
                        maxlength="500"
                        :class="boxInput"
                        placeholder="e.g. Open every day, 8 am to 10 pm."
                    />
                    <InputError :message="settingsForm.errors.ticker_text" />
                </label>
                <label class="grid gap-1.5 text-[12px] text-muted-foreground">
                    <span>YouTube video link (plays muted on a loop)</span>
                    <Input
                        v-model="settingsForm.youtube_url"
                        maxlength="300"
                        inputmode="url"
                        :class="boxInput"
                        placeholder="https://www.youtube.com/watch?v=…"
                    />
                    <InputError :message="settingsForm.errors.youtube_url" />
                </label>
                <label class="grid gap-1.5 text-[12px] text-muted-foreground">
                    <span>Seconds per poster</span>
                    <Input
                        v-model.number="settingsForm.poster_seconds"
                        type="number"
                        min="5"
                        max="120"
                        :class="boxInput"
                    />
                    <InputError :message="settingsForm.errors.poster_seconds" />
                </label>
                <InputError
                    class="md:col-span-3"
                    :message="settingsForm.errors.lock_version"
                />
            </form>
            <div class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                <div :class="tile">
                    <span :class="tileLabel">Calls today</span>
                    <span :class="tileValue">{{ callsToday?.total ?? 0 }}</span>
                </div>
                <div :class="tile">
                    <span :class="tileLabel">Called again today</span>
                    <span :class="tileValue">{{
                        callsToday?.recalls ?? 0
                    }}</span>
                </div>
                <div :class="tile">
                    <span :class="tileLabel">Settings version</span>
                    <span :class="tileValue">{{ settings.lockVersion }}</span>
                </div>
                <div :class="tile">
                    <span :class="tileLabel">Last saved</span>
                    <span :class="tileValue" data-testid="settings-saved"
                        ><template v-if="settingsSaved?.savedAt"
                            >{{ formatClinicDayTime(settingsSaved.savedAt)
                            }}<template v-if="settingsSaved.savedBy">
                                · by {{ settingsSaved.savedBy }}</template
                            ></template
                        ><template v-else>Not saved yet</template></span
                    >
                </div>
            </div>
        </section>

        <Dialog
            :open="editingCall"
            @update:open="(open) => !open && cancelCallMode()"
        >
            <DialogContent
                class="max-h-[92dvh] overflow-y-auto p-5 sm:max-w-[640px]"
                :show-close-button="false"
                data-testid="tv-call-dialog"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <DialogTitle
                            id="call-mode-title"
                            as="h2"
                            class="text-[19px] font-bold"
                            >Edit display settings</DialogTitle
                        >
                        <DialogDescription
                            class="text-[12px] text-muted-foreground"
                            >{{ branch.name }} TV</DialogDescription
                        >
                    </div>
                    <button
                        type="button"
                        :class="closeClass"
                        aria-label="Close"
                        @click="cancelCallMode"
                    >
                        ×
                    </button>
                </div>
                <div
                    role="radiogroup"
                    aria-labelledby="call-mode-title"
                    aria-describedby="call-display-mode-help"
                    class="grid gap-2"
                    data-testid="call-display-mode"
                >
                    <label :class="modeOption">
                        <input
                            v-model="settingsForm.call_display_mode"
                            type="radio"
                            name="call_display_mode"
                            class="sr-only"
                            value="number"
                        />
                        <span class="text-[15px] font-semibold"
                            >Queue number (A-001, B-001)</span
                        >
                        <span class="text-[13px] text-muted-foreground"
                            >A-013 · No patient data on the TV. Default.</span
                        >
                        <span :class="chipOn">Most private</span>
                    </label>
                    <label :class="modeOption">
                        <input
                            v-model="settingsForm.call_display_mode"
                            type="radio"
                            name="call_display_mode"
                            class="sr-only"
                            value="short_name"
                        />
                        <span class="text-[15px] font-semibold"
                            >Number and short name</span
                        >
                        <span class="text-[13px] text-muted-foreground"
                            >A-013 · Nur Aisyah</span
                        >
                        <span :class="chipWarn"
                            >Privacy review before go-live</span
                        >
                    </label>
                    <label :class="modeOption">
                        <input
                            v-model="settingsForm.call_display_mode"
                            type="radio"
                            name="call_display_mode"
                            class="sr-only"
                            value="name"
                        />
                        <span class="text-[15px] font-semibold"
                            >Patient full name (as registered)</span
                        >
                        <span class="text-[13px] text-muted-foreground"
                            >Nur Aisyah binti Razak · no queue number</span
                        >
                        <span :class="chipRed"
                            >Privacy review before go-live</span
                        >
                    </label>
                </div>
                <p
                    id="call-display-mode-help"
                    class="m-0 text-[12px] text-muted-foreground"
                    data-testid="call-display-mode-help"
                >
                    {{ callModeHelp }}
                </p>
                <InputError :message="settingsForm.errors.call_display_mode" />
                <InputError :message="settingsForm.errors.lock_version" />
                <div class="flex justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        @click="cancelCallMode"
                        >Cancel</Button
                    >
                    <Button
                        type="button"
                        class="rounded-full"
                        :disabled="settingsForm.processing"
                        @click="saveSettings"
                        >Save</Button
                    >
                </div>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="addingRoom || editingId !== null"
            @update:open="
                (open) => {
                    if (!open) {
                        addingRoom = false;
                        editingId = null;
                    }
                }
            "
        >
            <DialogContent
                class="p-5 sm:max-w-[480px]"
                :show-close-button="false"
                data-testid="tv-room-dialog"
            >
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <DialogTitle as="h2" class="text-[19px] font-bold">{{
                            editingId !== null ? 'Edit room' : 'Add room'
                        }}</DialogTitle>
                        <DialogDescription
                            class="text-[12px] text-muted-foreground"
                            >{{ branch.name }} · the TV shows and reads this
                            name aloud</DialogDescription
                        >
                    </div>
                    <button
                        type="button"
                        :class="closeClass"
                        aria-label="Close"
                        @click="
                            addingRoom = false;
                            editingId = null;
                        "
                    >
                        ×
                    </button>
                </div>
                <form
                    v-if="editingId !== null"
                    class="grid gap-3"
                    @submit.prevent="saveEdit"
                >
                    <label
                        class="grid gap-1.5 text-[12px] text-muted-foreground"
                    >
                        <span>Name shown on the TV</span>
                        <Input
                            v-model="editForm.name"
                            maxlength="60"
                            :class="boxInput"
                        />
                        <InputError :message="editForm.errors.name" />
                    </label>
                    <label
                        class="grid gap-1.5 text-[12px] text-muted-foreground"
                    >
                        <span>Order</span>
                        <Input
                            v-model.number="editForm.sort_order"
                            type="number"
                            min="0"
                            max="999"
                            :class="boxInput"
                        />
                    </label>
                    <InputError :message="editForm.errors.lock_version" />
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="rounded-full"
                            @click="editingId = null"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="rounded-full"
                            :disabled="editForm.processing"
                            >Save</Button
                        >
                    </div>
                </form>
                <form v-else class="grid gap-3" @submit.prevent="addRoom">
                    <!-- Page review 19 (owner, 8 Dec 2026): the app's own dropdown; the native arrow clipped the round edge. -->
                    <div class="grid gap-1.5 text-[12px] text-muted-foreground">
                        <span id="room-kind-label">Type</span>
                        <OperationalSelect
                            :model-value="roomForm.kind"
                            label="Type"
                            labelledby="room-kind-label"
                            :options="kindOptions"
                            trigger-class="border-0 !h-10 !rounded-[10px] !border-[1px] border-solid !border-[#c7c7cc] !bg-white text-[14px] text-foreground shadow-none dark:!border-white/20 dark:!bg-card"
                            @update:model-value="
                                roomForm.kind = $event as RoomKind
                            "
                        />
                        <InputError :message="roomForm.errors.kind" />
                    </div>
                    <label
                        class="grid gap-1.5 text-[12px] text-muted-foreground"
                    >
                        <span>Name shown on the TV</span>
                        <Input
                            v-model="roomForm.name"
                            maxlength="60"
                            autocomplete="off"
                            :class="boxInput"
                            placeholder="e.g. Consultation Room 1"
                        />
                        <InputError :message="roomForm.errors.name" />
                    </label>
                    <label
                        class="grid gap-1.5 text-[12px] text-muted-foreground"
                    >
                        <span>Order</span>
                        <Input
                            v-model.number="roomForm.sort_order"
                            type="number"
                            min="0"
                            max="999"
                            :class="boxInput"
                        />
                        <InputError :message="roomForm.errors.sort_order" />
                    </label>
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="rounded-full"
                            @click="addingRoom = false"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="rounded-full"
                            :disabled="roomForm.processing"
                            >Add room</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <Dialog
            :open="posterPreview !== null"
            @update:open="(open) => !open && setPoster(null)"
        >
            <DialogContent
                class="p-5 sm:max-w-[480px]"
                :show-close-button="false"
                data-testid="tv-poster-dialog"
            >
                <form class="grid gap-3" @submit.prevent="uploadPoster">
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <DialogTitle as="h2" class="text-[19px] font-bold"
                                >Upload poster</DialogTitle
                            >
                            <DialogDescription
                                class="truncate text-[12px] text-muted-foreground"
                                >{{
                                    posterForm.poster?.name
                                }}</DialogDescription
                            >
                        </div>
                        <button
                            type="button"
                            :class="closeClass"
                            aria-label="Close"
                            @click="setPoster(null)"
                        >
                            ×
                        </button>
                    </div>
                    <img
                        v-if="posterPreview"
                        :src="posterPreview"
                        alt="The chosen poster, not uploaded yet"
                        class="max-h-[50dvh] w-full rounded-[12px] bg-muted object-contain"
                    />
                    <InputError :message="posterForm.errors.poster" />
                    <div class="flex justify-end gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            class="rounded-full"
                            :disabled="posterForm.processing"
                            @click="setPoster(null)"
                            >Cancel</Button
                        >
                        <Button
                            type="submit"
                            class="rounded-full"
                            :disabled="posterForm.processing"
                            >Upload poster</Button
                        >
                    </div>
                </form>
            </DialogContent>
        </Dialog>
    </PageFrame>
</template>

<style scoped>
/* Table rule: in a card narrower than 560 px the rooms table is one card of label/value lines per room. */
.room-table {
    container-type: inline-size;
}
@container (max-width: 560px) {
    .room-table table,
    .room-table tbody,
    .room-table tr,
    .room-table td {
        display: block;
    }
    .room-table thead {
        position: absolute;
        width: 1px;
        height: 1px;
        overflow: hidden;
        clip-path: inset(50%);
    }
    .room-table tbody > tr {
        padding: 0.5rem 0;
    }
    .room-table td {
        padding: 0.125rem 0;
    }
    .room-table td[data-label] {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 0.25rem 0.75rem;
        text-align: right;
    }
    .room-table td[data-label]::before {
        content: attr(data-label);
        flex: none;
        font-size: 0.75rem;
        font-weight: 500;
        color: var(--muted-foreground);
    }
}
</style>

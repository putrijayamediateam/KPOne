<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { ImagePlus } from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import TvLivePreview from '@/components/queue-display/TvLivePreview.vue';
import ClinicSettingsTabs from '@/components/settings/ClinicSettingsTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { OperationalSelect } from '@/components/ui/select';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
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
        onSuccess: () => roomForm.reset('name'),
    });
};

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
            onSuccess: () => settingsForm.defaults(),
        });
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
// Page review 19 (owner, 7 Dec 2026, layout C): the right panel (live TV preview and TV facts) can be hidden.
const showSide = ref(true);
const previewRooms = computed(() =>
    props.rooms
        .filter((room) => room.isActive)
        .sort((a, b) => a.sortOrder - b.sortOrder)
        .map((room) => ({ kind: room.kind, name: room.name })),
);
// Page review 19 (owner, 8 Dec 2026): Rooms, Screen content and Posters are sliding pill tabs, so the page needs no
// scrolling. The panels use v-show: the screen content form stays on the page for the call-mode choices and the
// Save screen content button at the top.
const tab = ref('rooms');
const tabs = computed(() => [
    { value: 'rooms', label: 'Rooms', count: props.rooms.length },
    { value: 'content', label: 'Screen content' },
    {
        value: 'posters',
        label: 'Posters',
        count: props.settings.posters.length,
    },
]);
// A refused save opens the tab that shows the error.
watch(
    () => settingsForm.errors,
    (errors) => {
        if (Object.keys(errors).some((key) => key !== 'call_display_mode')) {
            tab.value = 'content';
        }
    },
    { deep: true },
);
watch(
    () => posterForm.errors,
    (errors) => {
        if (Object.keys(errors).length) {
            tab.value = 'posters';
        }
    },
    { deep: true },
);
const removePoster = (posterId: string) => {
    router.post(
        `/queue-display-settings/branches/${props.branch.id}/posters/${posterId}/remove`,
        { lock_version: props.settings.lockVersion },
        { preserveScroll: true },
    );
};
</script>

<template>
    <main
        class="flex w-full flex-1 flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8 xl:grid xl:items-start xl:[&>*:not(aside)]:col-start-1"
        :class="
            showSide ? 'xl:grid-cols-[minmax(0,1fr)_340px]' : 'xl:grid-cols-1'
        "
    >
        <!-- Port of the demo top bar: title, branch tabs, version line, Preview screen and Save screen content. -->
        <header
            class="flex flex-wrap items-center gap-3 xl:col-span-2"
            data-testid="tv-settings-bar"
        >
            <div class="basis-full">
                <ClinicSettingsTabs current="display" />
            </div>
            <h1 class="text-[17px] font-semibold tracking-[-0.01em]">
                Waiting-room Display
            </h1>
            <div class="flex items-center gap-2">
                <span id="tv-branch-label" class="sr-only">Branch</span>
                <div
                    role="group"
                    aria-labelledby="tv-branch-label"
                    class="relative inline-flex max-w-full flex-wrap items-center gap-0.5 rounded-full bg-muted p-1"
                >
                    <SlidingPill />
                    <button
                        v-for="item in branches"
                        :key="item.id"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            item.id === branch.id
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="item.id === branch.id"
                        @click="selectBranch(item.id)"
                    >
                        {{ item.name }}
                    </button>
                </div>
            </div>
            <span
                class="text-[12.5px] text-muted-foreground sm:ml-auto"
                data-testid="tv-version-line"
                >Version {{ settings.lockVersion
                }}<template v-if="settingsSaved?.savedAt">
                    · saved {{ formatClinicDayTime(settingsSaved.savedAt)
                    }}<template v-if="settingsSaved.savedBy">
                        by {{ settingsSaved.savedBy }}</template
                    ></template
                ><template v-else> · not saved yet</template></span
            >
            <Button
                type="button"
                variant="ghost"
                class="rounded-full"
                :aria-expanded="showSide"
                aria-controls="tv-side-panel"
                data-testid="tv-side-toggle"
                @click="showSide = !showSide"
                >{{ showSide ? 'Hide preview' : 'Show preview' }}</Button
            >
            <Button as-child variant="outline">
                <a :href="screenUrl" target="_blank" rel="noopener"
                    >Preview screen<span class="sr-only"
                        >(opens in a new tab)</span
                    ></a
                >
            </Button>
            <Button
                type="submit"
                form="screen-content-form"
                :disabled="settingsForm.processing"
                >Save screen content</Button
            >
        </header>

        <section
            class="rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
        >
            <h2
                id="call-mode-title"
                class="text-[17px] font-semibold tracking-[-0.01em]"
            >
                Call patients by
            </h2>
            <div
                role="radiogroup"
                aria-labelledby="call-mode-title"
                aria-describedby="call-display-mode-help"
                class="mt-4 grid gap-3 md:grid-cols-3"
                data-testid="call-display-mode"
            >
                <label
                    class="flex cursor-pointer flex-col gap-1 rounded-2xl bg-muted/60 p-4 text-sm transition-colors has-[:checked]:bg-primary/10 has-[:checked]:ring-[1.5px] has-[:checked]:ring-primary/35 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                >
                    <input
                        v-model="settingsForm.call_display_mode"
                        type="radio"
                        name="call_display_mode"
                        form="screen-content-form"
                        class="sr-only"
                        value="number"
                    />
                    <span class="text-[17px] font-semibold tracking-[-0.01em]"
                        >Queue number (A-001, B-001)</span
                    >
                    <span class="text-[22px] font-bold tracking-[-0.02em]"
                        >A-013</span
                    >
                    <span class="text-[12.5px] text-muted-foreground"
                        >No patient data on the TV. Default.</span
                    >
                    <span
                        class="w-fit rounded-full bg-success-wash px-2.5 py-0.5 text-xs font-semibold text-success"
                        >Most private</span
                    >
                </label>
                <label
                    class="flex cursor-pointer flex-col gap-1 rounded-2xl bg-muted/60 p-4 text-sm transition-colors has-[:checked]:bg-primary/10 has-[:checked]:ring-[1.5px] has-[:checked]:ring-primary/35 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                >
                    <input
                        v-model="settingsForm.call_display_mode"
                        type="radio"
                        name="call_display_mode"
                        form="screen-content-form"
                        class="sr-only"
                        value="short_name"
                    />
                    <span class="text-[17px] font-semibold tracking-[-0.01em]"
                        >Number and short name</span
                    >
                    <span class="text-[22px] font-bold tracking-[-0.02em]"
                        >A-013 · Nur Aisyah</span
                    >
                    <span class="text-[12.5px] text-muted-foreground"
                        >First two name words, at most 24 characters; bin,
                        binti, a/l and similar skipped.</span
                    >
                    <span
                        class="w-fit rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold text-warning-strong"
                        >Privacy review before go-live</span
                    >
                </label>
                <label
                    class="flex cursor-pointer flex-col gap-1 rounded-2xl bg-muted/60 p-4 text-sm transition-colors has-[:checked]:bg-primary/10 has-[:checked]:ring-[1.5px] has-[:checked]:ring-primary/35 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                >
                    <input
                        v-model="settingsForm.call_display_mode"
                        type="radio"
                        name="call_display_mode"
                        form="screen-content-form"
                        class="sr-only"
                        value="name"
                    />
                    <span class="text-[17px] font-semibold tracking-[-0.01em]"
                        >Patient full name (as registered)</span
                    >
                    <span class="text-[22px] font-bold tracking-[-0.02em]"
                        >Nur Aisyah binti Razak</span
                    >
                    <span class="text-[12.5px] text-muted-foreground"
                        >Shows the full registered name to the whole waiting
                        room. No queue number.</span
                    >
                    <span
                        class="w-fit rounded-full bg-destructive/10 px-2.5 py-0.5 text-xs font-semibold text-destructive"
                        >Privacy review before go-live</span
                    >
                </label>
            </div>
            <p
                id="call-display-mode-help"
                class="mt-3 text-[12.5px] text-muted-foreground"
                data-testid="call-display-mode-help"
            >
                {{ callModeHelp }}
            </p>
            <InputError :message="settingsForm.errors.call_display_mode" />
        </section>

        <section
            class="rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
            data-testid="tv-settings-tabs"
        >
            <OperationalTabs
                v-model="tab"
                :tabs="tabs"
                label="TV settings"
                variant="pill"
            />

            <div
                v-show="tab === 'rooms'"
                id="tv-panel-rooms"
                role="tabpanel"
                aria-label="Rooms"
                class="mt-4"
            >
                <p class="text-[12.5px] text-muted-foreground">
                    Doctors pick their consultation room for the day in the
                    Consultation queue, and Call In waits until they do. The TV
                    shows and reads the room aloud. Rooms are deactivated, never
                    deleted.
                </p>
                <form
                    class="mt-4 grid gap-3 md:grid-cols-[1fr_2fr_120px_auto] md:items-end"
                    @submit.prevent="addRoom"
                >
                    <!-- Page review 19 (owner, 8 Dec 2026): the app's own dropdown; the native arrow clipped the round edge. -->
                    <div class="grid gap-2 text-[13px] font-medium">
                        <span id="room-kind-label">Type</span>
                        <OperationalSelect
                            :model-value="roomForm.kind"
                            label="Type"
                            labelledby="room-kind-label"
                            :options="kindOptions"
                            @update:model-value="
                                roomForm.kind = $event as RoomKind
                            "
                        />
                        <InputError :message="roomForm.errors.kind" />
                    </div>
                    <label class="grid gap-2 text-[13px] font-medium">
                        <span>Name shown on the TV</span>
                        <Input
                            v-model="roomForm.name"
                            maxlength="60"
                            autocomplete="off"
                            placeholder="e.g. Consultation Room 1"
                        />
                        <InputError :message="roomForm.errors.name" />
                    </label>
                    <label class="grid gap-2 text-[13px] font-medium">
                        <span>Order</span>
                        <Input
                            v-model.number="roomForm.sort_order"
                            type="number"
                            min="0"
                            max="999"
                        />
                        <InputError :message="roomForm.errors.sort_order" />
                    </label>
                    <Button
                        type="submit"
                        variant="outline"
                        :disabled="roomForm.processing"
                    >
                        Add room
                    </Button>
                </form>

                <div
                    v-if="rooms.length === 0"
                    class="mt-4 rounded-2xl bg-muted/60 p-5 text-sm text-muted-foreground"
                >
                    No rooms yet. Add the consultation rooms first, for example
                    Consultation Room 1 to 4.
                </div>
                <div v-else class="room-table mt-4" data-testid="rooms-table">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr
                                class="border-b bg-card-quiet text-[13px] text-muted-foreground"
                            >
                                <th class="py-2 pr-3 font-medium">Name</th>
                                <th class="py-2 pr-3 font-medium">Type</th>
                                <th class="py-2 pr-3 font-medium">Order</th>
                                <th class="py-2 pr-3 font-medium">Status</th>
                                <th class="py-2 font-medium">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="room in rooms"
                                :key="room.id"
                                class="border-b last:border-0"
                            >
                                <template v-if="editingId === room.id">
                                    <td class="py-2 pr-3" data-label="Name">
                                        <Input
                                            v-model="editForm.name"
                                            maxlength="60"
                                            aria-label="Room name"
                                        />
                                        <InputError
                                            :message="editForm.errors.name"
                                        />
                                        <InputError
                                            :message="
                                                editForm.errors.lock_version
                                            "
                                        />
                                    </td>
                                    <td class="py-2 pr-3" data-label="Type">
                                        {{ kindLabels[room.kind] }}
                                    </td>
                                    <td class="py-2 pr-3" data-label="Order">
                                        <Input
                                            v-model.number="editForm.sort_order"
                                            type="number"
                                            min="0"
                                            max="999"
                                            class="w-24"
                                            aria-label="Order"
                                        />
                                    </td>
                                    <td class="py-2 pr-3" data-label="Status" />
                                    <td class="py-2" data-label="Actions">
                                        <div class="flex gap-2">
                                            <Button
                                                size="sm"
                                                :disabled="editForm.processing"
                                                @click="saveEdit"
                                                >Save</Button
                                            >
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                @click="editingId = null"
                                                >Cancel</Button
                                            >
                                        </div>
                                    </td>
                                </template>
                                <template v-else>
                                    <td
                                        class="py-3 pr-3 font-medium"
                                        data-label="Name"
                                    >
                                        {{ room.name }}
                                    </td>
                                    <td class="py-3 pr-3" data-label="Type">
                                        {{ kindLabels[room.kind] }}
                                    </td>
                                    <td class="py-3 pr-3" data-label="Order">
                                        {{ room.sortOrder }}
                                    </td>
                                    <td class="py-3 pr-3" data-label="Status">
                                        <StatusBadge
                                            :status="
                                                room.isActive
                                                    ? 'Active'
                                                    : 'Inactive'
                                            "
                                        />
                                    </td>
                                    <td class="py-3" data-label="Actions">
                                        <div class="flex flex-wrap gap-2">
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
                                </template>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div
                v-show="tab === 'content'"
                id="tv-panel-content"
                role="tabpanel"
                aria-label="Screen content"
                class="mt-4"
            >
                <form
                    id="screen-content-form"
                    class="grid gap-3"
                    @submit.prevent="saveSettings"
                >
                    <label class="grid gap-2 text-[13px] font-medium">
                        <span
                            >Scrolling text (shown at the bottom of the
                            TV)</span
                        >
                        <Input
                            v-model="settingsForm.ticker_text"
                            maxlength="500"
                            placeholder="e.g. Open every day, 8 am to 10 pm."
                        />
                        <InputError
                            :message="settingsForm.errors.ticker_text"
                        />
                    </label>
                    <label class="grid gap-2 text-[13px] font-medium">
                        <span>YouTube video link (plays muted on a loop)</span>
                        <Input
                            v-model="settingsForm.youtube_url"
                            maxlength="300"
                            inputmode="url"
                            placeholder="https://www.youtube.com/watch?v=…"
                        />
                        <InputError
                            :message="settingsForm.errors.youtube_url"
                        />
                    </label>
                    <label class="grid max-w-xs gap-2 text-[13px] font-medium">
                        <span>Seconds per poster</span>
                        <Input
                            v-model.number="settingsForm.poster_seconds"
                            type="number"
                            min="5"
                            max="120"
                        />
                        <InputError
                            :message="settingsForm.errors.poster_seconds"
                        />
                    </label>
                    <InputError :message="settingsForm.errors.lock_version" />
                </form>
            </div>

            <div
                v-show="tab === 'posters'"
                id="tv-panel-posters"
                role="tabpanel"
                aria-label="Posters"
                class="mt-4"
            >
                <p class="text-[12.5px] text-muted-foreground">
                    {{ settings.posters.length }} of {{ maxPosters }} posters.
                    JPG, PNG or WebP, up to 5 MB each. Posters rotate on the TV.
                    Do not upload anything that identifies a patient.
                </p>
                <InputError :message="$page.props.errors?.poster" />
                <InputError :message="$page.props.errors?.lock_version" />
                <div class="mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
                    <figure
                        v-for="poster in settings.posters"
                        :key="poster.id"
                        class="overflow-hidden rounded-2xl bg-muted"
                    >
                        <img
                            :src="poster.url"
                            alt="Poster"
                            class="aspect-[3/4] w-full object-contain"
                        />
                        <figcaption class="p-2">
                            <Button
                                size="sm"
                                variant="outline"
                                class="w-full text-destructive max-lg:min-h-11"
                                @click="removePoster(poster.id)"
                                >Remove</Button
                            >
                        </figcaption>
                    </figure>
                    <form
                        v-if="settings.posters.length < maxPosters"
                        class="flex flex-col overflow-hidden rounded-2xl bg-muted/60 transition-colors"
                        :class="
                            dragging
                                ? 'bg-primary/10 ring-[1.5px] ring-primary/35'
                                : ''
                        "
                        data-testid="poster-add-tile"
                        @submit.prevent="uploadPoster"
                        @dragover.prevent="dragging = true"
                        @dragleave.self="dragging = false"
                        @drop.prevent="dropPoster"
                    >
                        <template v-if="posterPreview">
                            <img
                                :src="posterPreview"
                                alt="The chosen poster, not uploaded yet"
                                class="aspect-[3/4] w-full object-contain"
                            />
                            <div class="flex flex-col gap-2 p-2">
                                <span
                                    class="truncate text-xs text-muted-foreground"
                                    >{{ posterForm.poster?.name }}</span
                                >
                                <Button
                                    type="submit"
                                    size="sm"
                                    class="w-full max-lg:min-h-11"
                                    :disabled="posterForm.processing"
                                    >Upload poster</Button
                                >
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="ghost"
                                    class="w-full max-lg:min-h-11"
                                    :disabled="posterForm.processing"
                                    @click="setPoster(null)"
                                    >Cancel</Button
                                >
                            </div>
                        </template>
                        <label
                            v-else
                            class="flex aspect-[3/4] cursor-pointer flex-col items-center justify-center gap-2 rounded-2xl p-4 text-center transition-colors hover:bg-muted has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                        >
                            <span
                                class="flex size-12 items-center justify-center rounded-full bg-card text-primary shadow-card dark:bg-white/10"
                                aria-hidden="true"
                                ><ImagePlus class="size-5"
                            /></span>
                            <span class="text-[13.5px] font-semibold"
                                >Add a poster</span
                            >
                            <span class="text-xs text-muted-foreground"
                                >Choose an image or drop it here</span
                            >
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
                    </form>
                </div>
                <p
                    v-if="posterProblem"
                    class="mt-2 text-sm text-destructive"
                    role="alert"
                >
                    {{ posterProblem }}
                </p>
                <InputError :message="posterForm.errors.poster" />
                <InputError :message="posterForm.errors.lock_version" />
            </div>
        </section>
        <aside
            v-if="showSide"
            id="tv-side-panel"
            class="flex flex-col gap-4 xl:sticky xl:top-4 xl:col-start-2 xl:row-span-6 xl:row-start-2"
            aria-label="The TV at this branch"
            data-testid="tv-panel"
        >
            <section
                class="flex flex-col gap-2 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-base font-semibold">Live preview</h2>
                <TvLivePreview
                    :branch-name="branch.name"
                    :mode="settingsForm.call_display_mode"
                    :rooms="previewRooms"
                    :ticker-text="settingsForm.ticker_text"
                    :poster-url="settings.posters[0]?.url ?? null"
                />
                <p class="text-xs text-muted-foreground">
                    Sample calls, no patient data. Changes show here before you
                    save.
                </p>
            </section>
            <section
                class="flex flex-col gap-3 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
            >
                <h2 class="text-base font-semibold">
                    The TV at {{ branch.name }}
                </h2>
                <dl class="flex flex-col text-[13.5px]">
                    <div class="flex justify-between gap-3 border-b py-2.5">
                        <dt class="text-muted-foreground">Calls today</dt>
                        <dd class="font-medium tabular-nums">
                            {{ callsToday?.total ?? 0 }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 border-b py-2.5">
                        <dt class="text-muted-foreground">
                            Called again today
                        </dt>
                        <dd class="font-medium tabular-nums">
                            {{ callsToday?.recalls ?? 0 }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 border-b py-2.5">
                        <dt class="text-muted-foreground">Posters</dt>
                        <dd class="font-medium tabular-nums">
                            {{ settings.posters.length }} of {{ maxPosters }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 border-b py-2.5">
                        <dt class="text-muted-foreground">Settings version</dt>
                        <dd class="font-medium tabular-nums">
                            {{ settings.lockVersion }}
                        </dd>
                    </div>
                    <div class="flex justify-between gap-3 py-2.5">
                        <dt class="text-muted-foreground">Last saved</dt>
                        <dd
                            class="text-right font-medium"
                            data-testid="settings-saved"
                        >
                            <template v-if="settingsSaved?.savedAt"
                                >{{ formatClinicDayTime(settingsSaved.savedAt)
                                }}<span
                                    v-if="settingsSaved.savedBy"
                                    class="block text-[12.5px] font-normal text-muted-foreground"
                                    >by {{ settingsSaved.savedBy }}</span
                                ></template
                            >
                            <template v-else>Not saved yet</template>
                        </dd>
                    </div>
                </dl>
                <p class="text-xs text-muted-foreground">
                    The TV signs in with a Waiting-room Display staff account
                    assigned to this branch and opens the screen automatically.
                    It sees only called numbers, rooms and times for its own
                    branch.
                </p>
            </section>
        </aside>
    </main>
</template>

<style scoped>
/* Table rule: in a panel narrower than 560 px the rooms table is one card of label/value lines per room. */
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
        padding-right: 0;
    }
    /* The room name is the card's title: its own bold line under the label. */
    .room-table td[data-label='Name'] {
        flex-direction: column;
        align-items: flex-start;
        text-align: left;
        font-weight: 600;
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

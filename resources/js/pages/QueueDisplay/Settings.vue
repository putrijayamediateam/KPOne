<script setup lang="ts">
import { router, useForm } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import TvLivePreview from '@/components/queue-display/TvLivePreview.vue';
import SettingsFrame from '@/components/settings/SettingsFrame.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { PageFrame } from '@/components/ui/page-frame';
import { OperationalSelect } from '@/components/ui/select';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { formatClinicDayTime } from '@/lib/clinic-time';
import type { DisplaySettings } from '@/lib/queue-display';
import type { TvTheme, TvThemeChoice } from '@/lib/tv-themes';
import { TV_THEME_OPTIONS } from '@/lib/tv-themes';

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
    tv_theme: (props.settings.theme ?? 'auto') as TvThemeChoice,
    lock_version: props.settings.lockVersion,
});
// TV themes (owner, 23 Dec 2026): the preview shows the chosen theme, or today's festival theme on Automatic.
const previewTheme = computed<TvTheme>(() =>
    settingsForm.tv_theme === 'auto'
        ? (props.settings.autoTheme ?? 'normal')
        : settingsForm.tv_theme,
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
                tv_theme: settings.theme ?? 'auto',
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
// Page review 19 (owner, 7 Dec 2026, layout C): the live TV preview can be hidden.
const editingRoom = computed(() =>
    props.rooms.find((r) => r.id === editingId.value),
);
const previewRooms = computed(() =>
    props.rooms
        .filter((room) => room.isActive)
        .sort((a, b) => a.sortOrder - b.sortOrder)
        .map((room) => ({ kind: room.kind, name: room.name })),
);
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

        <Teleport defer to="#settings-actions"
            ><Button
                type="submit"
                form="screen-content-form"
                :disabled="settingsForm.processing"
                >Save</Button
            ></Teleport
        >

        <div
            class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]"
        >
            <form
                id="screen-content-form"
                class="grid min-w-0 gap-4 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="tv-what-card"
                @submit.prevent="saveSettings"
            >
                <div class="grid gap-1.5">
                    <div id="call-mode-title" class="text-[13px] font-medium">
                        Call patients by
                    </div>
                    <OperationalTabs
                        :model-value="settingsForm.call_display_mode"
                        :tabs="[
                            { value: 'number', label: 'Queue number' },
                            {
                                value: 'short_name',
                                label: 'Number and short name',
                            },
                            { value: 'name', label: 'Full name' },
                        ]"
                        label="Call patients by"
                        variant="pill"
                        wrap
                        class="w-fit max-w-full max-sm:rounded-2xl!"
                        data-testid="call-display-mode"
                        @update:model-value="
                            (v) => (settingsForm.call_display_mode = v as any)
                        "
                    />
                    <p
                        v-if="settingsForm.call_display_mode !== 'number'"
                        class="text-[13px] text-warning-strong"
                    >
                        Everyone in the waiting room sees and hears the name.
                    </p>
                    <InputError
                        :message="settingsForm.errors.call_display_mode"
                    />
                </div>
                <div class="grid gap-1.5">
                    <div id="tv-theme-label" class="text-[13px] font-medium">
                        Theme
                    </div>
                    <OperationalSelect
                        :model-value="settingsForm.tv_theme"
                        label="Theme"
                        labelledby="tv-theme-label"
                        :options="TV_THEME_OPTIONS"
                        @update:model-value="
                            settingsForm.tv_theme = $event as TvThemeChoice
                        "
                    /><InputError :message="settingsForm.errors.tv_theme" />
                </div>
                <label class="grid gap-1.5 text-[13px] font-medium"
                    ><span>Scrolling text</span
                    ><Input
                        v-model="settingsForm.ticker_text"
                        maxlength="500"
                        placeholder="Open every day, 8 am to 10 pm." /><InputError
                        :message="settingsForm.errors.ticker_text"
                /></label>
                <label class="grid gap-1.5 text-[13px] font-medium"
                    ><span>YouTube video link</span
                    ><Input
                        v-model="settingsForm.youtube_url"
                        maxlength="300"
                        inputmode="url"
                        placeholder="https://www.youtube.com/watch?v=…" /><InputError
                        :message="settingsForm.errors.youtube_url"
                /></label>
                <label class="grid gap-1.5 text-[13px] font-medium"
                    ><span>Seconds per poster</span
                    ><Input
                        v-model.number="settingsForm.poster_seconds"
                        type="number"
                        min="5"
                        max="120"
                        class="sm:w-32" /><InputError
                        :message="settingsForm.errors.poster_seconds"
                /></label>
                <InputError :message="settingsForm.errors.lock_version" />
            </form>
            <aside
                class="grid min-w-0 gap-3"
                aria-label="The TV at this branch"
                data-testid="tv-panel"
            >
                <TvLivePreview
                    :branch-name="branch.name"
                    :mode="settingsForm.call_display_mode"
                    :rooms="previewRooms"
                    :ticker-text="settingsForm.ticker_text"
                    :poster-url="settings.posters[0]?.url ?? null"
                    :theme="previewTheme"
                />
                <div
                    class="flex flex-wrap items-center justify-between gap-x-5 gap-y-1 px-1 text-[13px] text-muted-foreground"
                >
                    <span data-testid="settings-saved"
                        >Last saved:
                        {{
                            settingsSaved?.savedAt
                                ? formatClinicDayTime(settingsSaved.savedAt)
                                : 'Not saved yet'
                        }}<template v-if="settingsSaved?.savedBy"
                            >, {{ settingsSaved.savedBy }}</template
                        ></span
                    ><span data-testid="tv-today-line"
                        >Calls today: {{ callsToday?.total ?? 0 }}, repeated:
                        {{ callsToday?.recalls ?? 0 }}</span
                    ><a
                        :href="screenUrl"
                        target="_blank"
                        rel="noopener"
                        class="font-semibold text-link hover:underline"
                        >Open TV display</a
                    >
                </div>
            </aside>
        </div>

        <div class="grid gap-5 xl:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
            <section
                class="min-w-0 rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5"
                :class="dragging && 'ring-2 ring-primary/40'"
                aria-label="Posters"
                data-testid="poster-add-tile"
                @dragover.prevent="dragging = true"
                @dragleave.self="dragging = false"
                @drop.prevent="dropPoster"
            >
                <div
                    class="mb-3 flex min-h-9 items-center justify-between gap-3"
                >
                    <h2 class="text-[17px] font-semibold">Posters</h2>
                    <Button
                        v-if="settings.posters.length < maxPosters"
                        as="label"
                        variant="outline"
                        class="cursor-pointer rounded-full has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring"
                        >Upload poster<input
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
                    /></Button>
                </div>
                <p
                    v-if="!settings.posters.length"
                    class="py-10 text-center text-[14px] text-muted-foreground"
                >
                    No posters yet. JPG, PNG or WebP, up to 5 MB.
                </p>
                <div v-else class="grid gap-4 sm:grid-cols-2">
                    <figure
                        v-for="(poster, index) in settings.posters"
                        :key="poster.id"
                    >
                        <img
                            :src="poster.url"
                            :alt="`Poster ${index + 1}`"
                            class="aspect-video w-full rounded-xl bg-muted object-cover"
                        />
                        <figcaption
                            class="flex min-h-11 items-center justify-between text-[14px]"
                        >
                            <span class="font-medium"
                                >Poster {{ index + 1 }}</span
                            ><button
                                type="button"
                                class="text-[13px] font-medium text-destructive hover:underline"
                                @click="removePoster(poster.id)"
                            >
                                Remove
                            </button>
                        </figcaption>
                    </figure>
                </div>
                <p
                    v-if="posterProblem"
                    class="mt-2 text-[13px] text-destructive"
                    role="alert"
                >
                    {{ posterProblem }}
                </p>
                <InputError
                    :message="
                        posterForm.errors.poster ||
                        posterForm.errors.lock_version ||
                        $page.props.errors?.poster ||
                        $page.props.errors?.lock_version
                    "
                />
            </section>

            <section
                class="min-w-0 rounded-2xl bg-card p-5 shadow-card xl:order-first dark:ring-1 dark:ring-white/5"
                aria-label="Rooms"
                data-testid="rooms-table"
            >
                <div
                    class="mb-3 flex min-h-9 items-center justify-between gap-3"
                >
                    <h2 class="text-[17px] font-semibold">Rooms</h2>
                    <Button
                        type="button"
                        variant="outline"
                        class="rounded-full"
                        @click="addingRoom = true"
                        >Add room</Button
                    >
                </div>
                <p
                    v-if="!rooms.length"
                    class="py-8 text-center text-[14px] text-muted-foreground"
                >
                    No rooms yet.
                </p>
                <table v-else class="w-full text-left text-[14px]">
                    <thead>
                        <tr
                            class="border-b text-[13px] text-muted-foreground [&_th]:px-2 [&_th]:py-2.5 [&_th]:font-medium"
                        >
                            <th>Room</th>
                            <th class="max-sm:hidden">Order</th>
                            <th>Status</th>
                            <th><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="room in rooms"
                            :key="room.id"
                            class="border-b last:border-b-0 [&_td]:px-2 [&_td]:py-3"
                        >
                            <td>
                                <span class="block font-semibold">{{
                                    room.name
                                }}</span
                                ><span
                                    class="block text-[13px] text-muted-foreground"
                                    >{{ kindLabels[room.kind] }}</span
                                >
                            </td>
                            <td class="tabular-nums max-sm:hidden">
                                {{ room.sortOrder }}
                            </td>
                            <td>
                                <StatusBadge
                                    :status="
                                        room.isActive ? 'active' : 'inactive'
                                    "
                                    :label="
                                        room.isActive ? 'Active' : 'Inactive'
                                    "
                                    :tone="
                                        room.isActive ? 'success' : 'neutral'
                                    "
                                />
                            </td>
                            <td class="text-right">
                                <Button
                                    size="sm"
                                    variant="outline"
                                    class="rounded-full"
                                    @click="beginEdit(room)"
                                    >Edit<span class="sr-only">
                                        {{ room.name }}</span
                                    ></Button
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </div>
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
                class="confirm-card form-card sm:max-w-[480px]"
                data-testid="tv-room-dialog"
            >
                <DialogTitle>{{
                    editingId !== null ? 'Edit room' : 'Add room'
                }}</DialogTitle>
                <ConfirmHero
                    label="Room"
                    :value="
                        (editingId !== null ? editForm.name : roomForm.name) ||
                        'New room'
                    "
                    :detail="branch.name"
                />
                <form v-if="editingId !== null" @submit.prevent="saveEdit">
                    <div class="form-panel">
                        <DialogDescription
                            >{{ branch.name }} · the TV shows and reads this
                            name aloud</DialogDescription
                        >
                        <label class="grid gap-1.5 text-[13px]">
                            <span>Name shown on the TV</span>
                            <Input
                                v-model="editForm.name"
                                maxlength="60"
                                :class="boxInput"
                            />
                            <InputError :message="editForm.errors.name" />
                        </label>
                        <label class="grid gap-1.5 text-[13px]">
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
                        <div v-if="editingRoom" class="form-more">
                            <button
                                type="button"
                                :class="
                                    editingRoom.isActive && 'text-destructive'
                                "
                                @click="
                                    toggleRoom(editingRoom);
                                    editingId = null;
                                "
                            >
                                {{
                                    editingRoom.isActive
                                        ? 'Deactivate'
                                        : 'Activate'
                                }}
                            </button>
                        </div>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="editingId = null"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="editForm.processing"
                            >Save</Button
                        >
                    </div>
                </form>
                <form v-else @submit.prevent="addRoom">
                    <div class="form-panel">
                        <DialogDescription
                            >{{ branch.name }} · the TV shows and reads this
                            name aloud</DialogDescription
                        >
                        <!-- Page review 19 (owner, 8 Dec 2026): the app's own dropdown; the native arrow clipped the round edge. -->
                        <div class="grid gap-1.5 text-[13px]">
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
                        <label class="grid gap-1.5 text-[13px]">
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
                        <label class="grid gap-1.5 text-[13px]">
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
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="addingRoom = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="roomForm.processing"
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

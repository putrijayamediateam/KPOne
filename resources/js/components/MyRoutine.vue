<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { ChevronDown, ChevronUp } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

// DAY-1b: a person's own daily routine. Private to them: no manager, report or agent reads it. Ticks belong to one date
// (the branch's local date, chosen by the server), so tomorrow every item shows unticked.
type Routine = {
    date: string;
    lockVersion: number;
    items: Array<{
        id: string;
        title: string;
        done: boolean;
        doneAt?: string | null;
    }>;
    done: number;
    total: number;
    removed: Array<{ id: string; title: string }>;
    max: number;
    // Starter items for this person's role; each is added only when they tap it.
    suggestions?: string[];
};

// CL3 CA home: `ca` draws the demo's round ticks inside the CA routine card (that card owns the heading and ring); the
// edit, add, suggestions and restore controls are the same, folded under "Add to my routine or Edit list".
const props = withDefaults(
    defineProps<{ routine: Routine; variant?: 'default' | 'ca' }>(),
    { variant: 'default' },
);

const page = usePage();
const errors = computed(
    () => (page.props.errors ?? {}) as Record<string, string | undefined>,
);
const editing = ref(false);
const newTitle = ref('');
const renameDraft = ref<Record<string, string>>({});
const busy = ref(false);
// One key per add attempt: a retry of the same press never adds a second item. It is replaced after a success.
const addKey = ref<string>(crypto.randomUUID());

const send = (
    method: 'post' | 'put' | 'patch',
    url: string,
    data: Record<string, unknown>,
    after?: () => void,
) => {
    busy.value = true;
    router[method](url, data as never, {
        preserveScroll: true,
        preserveState: true,
        only: ['routine', 'errors'],
        onSuccess: () => after?.(),
        onFinish: () => {
            busy.value = false;
        },
    });
};

const base = '/my-day/routine';
const full = computed(() => props.routine.total >= props.routine.max);
const progress = computed(() =>
    props.routine.total === 0
        ? ''
        : `${props.routine.done} of ${props.routine.total} done`,
);

const tick = (id: string, done: boolean) =>
    send('put', `${base}/${id}/tick`, { done });
const add = () => {
    const title = newTitle.value.trim();

    if (title === '' || busy.value) {
        return;
    }

    send(
        'post',
        base,
        {
            title,
            lock_version: props.routine.lockVersion,
            idempotency_key: addKey.value,
        },
        () => {
            newTitle.value = '';
            addKey.value = crypto.randomUUID();
        },
    );
};
// A starter suggestion is added exactly like a typed item (same lock version and idempotency key), only when the person taps it.
const addSuggestion = (title: string) => {
    if (busy.value || full.value) {
        return;
    }

    send(
        'post',
        base,
        {
            title,
            lock_version: props.routine.lockVersion,
            idempotency_key: addKey.value,
        },
        () => {
            addKey.value = crypto.randomUUID();
        },
    );
};
const rename = (id: string, current: string) => {
    const title = (renameDraft.value[id] ?? current).trim();

    if (title === '' || title === current) {
        return;
    }

    send(
        'patch',
        `${base}/${id}`,
        { title, lock_version: props.routine.lockVersion },
        () => {
            delete renameDraft.value[id];
        },
    );
};
const move = (index: number, by: -1 | 1) => {
    const ids = props.routine.items.map((i) => i.id);
    const target = index + by;

    if (target < 0 || target >= ids.length) {
        return;
    }

    [ids[index], ids[target]] = [ids[target], ids[index]];
    send('post', `${base}/reorder`, {
        order: ids,
        lock_version: props.routine.lockVersion,
    });
};
const hide = (id: string) =>
    send('post', `${base}/${id}/hide`, {
        lock_version: props.routine.lockVersion,
    });
const restore = (id: string) =>
    send('post', `${base}/${id}/restore`, {
        lock_version: props.routine.lockVersion,
        idempotency_key: crypto.randomUUID(),
    });
</script>

<template>
    <div v-if="variant === 'ca'" class="ca-routine" data-test="my-routine">
        <ul
            v-if="!editing && routine.total > 0"
            class="ca-list"
            data-test="routine-list"
        >
            <li v-for="item in routine.items" :key="item.id" class="ca-item">
                <button
                    type="button"
                    role="checkbox"
                    class="ca-check"
                    :class="{ 'is-done': item.done }"
                    :aria-checked="item.done"
                    :aria-label="`${item.title}${item.done ? ', done' : ', not done'}`"
                    :disabled="busy"
                    @click="tick(item.id, !item.done)"
                >
                    <svg
                        v-if="item.done"
                        viewBox="0 0 16 16"
                        width="12"
                        height="12"
                        aria-hidden="true"
                    >
                        <path
                            d="M3.5 8.5l3 3 6-7"
                            fill="none"
                            stroke="#ffffff"
                            stroke-width="2.2"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />
                    </svg>
                </button>
                <span class="ca-text">
                    <span class="ca-k" :class="{ 'is-done': item.done }">{{
                        item.title
                    }}</span>
                    <span v-if="item.done" class="ca-v is-done"
                        >done{{ item.doneAt ? ` ${item.doneAt}` : '' }}</span
                    >
                </span>
            </li>
        </ul>
        <details class="ca-edit" :open="editing">
            <summary class="ca-edit-summary">
                Add to my routine or Edit list
            </summary>
            <div class="ca-edit-body">
                <Button
                    v-if="routine.total > 0"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="max-lg:min-h-11"
                    :aria-pressed="editing"
                    data-test="routine-edit-toggle"
                    @click="editing = !editing"
                    >{{ editing ? 'Done editing' : 'Edit list' }}</Button
                >
                <ul v-if="editing" class="mt-2 space-y-1">
                    <li
                        v-for="(item, index) in routine.items"
                        :key="item.id"
                        class="flex min-h-11 flex-wrap items-center gap-2 rounded-lg border bg-card px-3 py-1"
                    >
                        <label class="sr-only" :for="`routine-ca-${item.id}`"
                            >Item {{ index + 1 }}</label
                        >
                        <Input
                            :id="`routine-ca-${item.id}`"
                            :model-value="renameDraft[item.id] ?? item.title"
                            maxlength="120"
                            class="min-w-0 flex-1 basis-full max-lg:min-h-11 sm:basis-0"
                            @update:model-value="
                                renameDraft[item.id] = String($event)
                            "
                            @keydown.enter.prevent="rename(item.id, item.title)"
                            @blur="rename(item.id, item.title)"
                        />
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            class="max-lg:size-11"
                            :disabled="index === 0 || busy"
                            :aria-label="`Move ${item.title} up`"
                            @click="move(index, -1)"
                            ><ChevronUp class="size-4"
                        /></Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="icon"
                            class="max-lg:size-11"
                            :disabled="
                                index === routine.items.length - 1 || busy
                            "
                            :aria-label="`Move ${item.title} down`"
                            @click="move(index, 1)"
                            ><ChevronDown class="size-4"
                        /></Button>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="max-lg:min-h-11"
                            :disabled="busy"
                            :aria-label="`Remove ${item.title}`"
                            @click="hide(item.id)"
                            >Remove</Button
                        >
                    </li>
                </ul>
                <InputError :message="errors.lock_version ?? errors.order" />
                <form class="mt-3 space-y-1" @submit.prevent="add">
                    <label for="routine-ca-new" class="text-sm font-medium"
                        >Add to my routine</label
                    >
                    <div class="flex gap-2">
                        <Input
                            id="routine-ca-new"
                            v-model="newTitle"
                            maxlength="120"
                            placeholder="For example: Check the fridge log"
                            :disabled="full"
                            class="min-w-0 flex-1 max-lg:min-h-11"
                        />
                        <Button
                            type="submit"
                            variant="outline"
                            class="rounded-full max-lg:min-h-11"
                            :disabled="busy || full || newTitle.trim() === ''"
                            >Add</Button
                        >
                    </div>
                    <InputError :message="errors.title" />
                    <p class="text-xs text-muted-foreground">
                        Do not write patient names, IC numbers or passwords
                        here.
                    </p>
                </form>
                <ul
                    v-if="routine.suggestions?.length && !full"
                    class="mt-3 grid grid-cols-2 gap-2"
                >
                    <li
                        v-for="s in routine.suggestions"
                        :key="s"
                        class="min-w-0"
                    >
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="h-auto min-h-9 w-full justify-start rounded-2xl px-3 py-1.5 text-left text-xs leading-snug whitespace-normal max-lg:min-h-11"
                            :disabled="busy"
                            @click="addSuggestion(s)"
                            >+ {{ s }}</Button
                        >
                    </li>
                </ul>
                <ul v-if="routine.removed.length" class="mt-3 space-y-1">
                    <li
                        v-for="r in routine.removed"
                        :key="r.id"
                        class="flex min-h-11 items-center justify-between gap-2 rounded-lg border px-3 py-1 text-sm"
                    >
                        <span class="text-muted-foreground">{{ r.title }}</span>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            class="max-lg:min-h-11"
                            :disabled="busy || full"
                            :aria-label="`Restore ${r.title}`"
                            @click="restore(r.id)"
                            >Restore</Button
                        >
                    </li>
                </ul>
            </div>
        </details>
    </div>
    <section
        v-else
        class="space-card shadow-card"
        aria-labelledby="my-routine-title"
        data-test="my-routine"
    >
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="my-routine-title">My routine</h2>
            <div class="flex items-center gap-3">
                <span
                    v-if="progress"
                    class="text-sm text-muted-foreground"
                    data-test="routine-progress"
                    >{{ progress }}</span
                >
                <Button
                    v-if="routine.total > 0"
                    type="button"
                    variant="outline"
                    size="sm"
                    class="max-lg:min-h-11"
                    :aria-pressed="editing"
                    data-test="routine-edit-toggle"
                    @click="editing = !editing"
                    >{{ editing ? 'Done editing' : 'Edit list' }}</Button
                >
            </div>
        </div>

        <p
            v-if="routine.total === 0"
            class="mt-2 text-sm text-muted-foreground"
        >
            Add the things you do every day. Only you can see this list, and it
            starts fresh each day.
        </p>

        <ul v-else class="mt-2 space-y-1" data-test="routine-list">
            <li
                v-for="(item, index) in routine.items"
                :key="item.id"
                class="flex min-h-11 flex-wrap items-center gap-2 rounded-lg border bg-card px-3 py-1"
            >
                <template v-if="!editing">
                    <label
                        class="flex min-h-11 flex-1 cursor-pointer items-center gap-3 text-sm"
                    >
                        <input
                            type="checkbox"
                            class="routine-check"
                            :checked="item.done"
                            :disabled="busy"
                            @change="
                                tick(
                                    item.id,
                                    ($event.target as HTMLInputElement).checked,
                                )
                            "
                        />
                        <span
                            :class="
                                item.done
                                    ? 'text-muted-foreground line-through'
                                    : 'text-foreground'
                            "
                            >{{ item.title }}</span
                        >
                    </label>
                </template>
                <template v-else>
                    <label class="sr-only" :for="`routine-${item.id}`"
                        >Item {{ index + 1 }}</label
                    >
                    <Input
                        :id="`routine-${item.id}`"
                        :model-value="renameDraft[item.id] ?? item.title"
                        maxlength="120"
                        class="min-w-0 flex-1 basis-full max-lg:min-h-11 sm:basis-0"
                        @update:model-value="
                            renameDraft[item.id] = String($event)
                        "
                        @keydown.enter.prevent="rename(item.id, item.title)"
                        @blur="rename(item.id, item.title)"
                    />
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="max-lg:size-11"
                        :disabled="index === 0 || busy"
                        :aria-label="`Move ${item.title} up`"
                        @click="move(index, -1)"
                        ><ChevronUp class="size-4"
                    /></Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="max-lg:size-11"
                        :disabled="index === routine.items.length - 1 || busy"
                        :aria-label="`Move ${item.title} down`"
                        @click="move(index, 1)"
                        ><ChevronDown class="size-4"
                    /></Button>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="max-lg:min-h-11"
                        :disabled="busy"
                        :aria-label="`Remove ${item.title}`"
                        @click="hide(item.id)"
                        >Remove</Button
                    >
                </template>
            </li>
        </ul>
        <InputError :message="errors.lock_version ?? errors.order" />

        <form class="mt-3 space-y-1" @submit.prevent="add">
            <label for="routine-new" class="text-sm font-medium"
                >Add to my routine</label
            >
            <div class="flex gap-2">
                <Input
                    id="routine-new"
                    v-model="newTitle"
                    maxlength="120"
                    placeholder="For example: Check the fridge log"
                    :disabled="full"
                    aria-describedby="routine-warning"
                    class="min-w-0 flex-1 max-lg:min-h-11"
                />
                <Button
                    type="submit"
                    variant="outline"
                    class="rounded-full max-lg:min-h-11"
                    :disabled="busy || full || newTitle.trim() === ''"
                    >Add</Button
                >
            </div>
            <InputError :message="errors.title" />
            <p id="routine-warning" class="text-xs text-muted-foreground">
                Do not write patient names, IC numbers or passwords here.<span
                    v-if="full"
                >
                    Your routine is full ({{ routine.max }} items).</span
                >
            </p>
        </form>

        <div
            v-if="routine.suggestions?.length && !full"
            class="mt-3 space-y-1"
            data-test="routine-suggestions"
        >
            <p class="text-sm font-medium">Suggestions</p>
            <!-- Two columns, so six suggestions take three short rows instead of a tall stack in the narrow routine card. -->
            <ul class="grid grid-cols-2 gap-2">
                <li v-for="s in routine.suggestions" :key="s" class="min-w-0">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="h-auto min-h-9 w-full justify-start rounded-2xl px-3 py-1.5 text-left text-xs leading-snug whitespace-normal max-lg:min-h-11"
                        :disabled="busy"
                        @click="addSuggestion(s)"
                        >+ {{ s }}</Button
                    >
                </li>
            </ul>
        </div>

        <details v-if="routine.removed.length" class="mt-3 text-sm">
            <summary class="min-h-11 cursor-pointer py-2">
                Recently removed ({{ routine.removed.length }})
            </summary>
            <ul class="space-y-1">
                <li
                    v-for="r in routine.removed"
                    :key="r.id"
                    class="flex min-h-11 items-center justify-between gap-2 rounded-lg border px-3 py-1"
                >
                    <span class="text-muted-foreground">{{ r.title }}</span>
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="max-lg:min-h-11"
                        :disabled="busy || full"
                        :aria-label="`Restore ${r.title}`"
                        @click="restore(r.id)"
                        >Restore</Button
                    >
                </li>
            </ul>
            <InputError :message="errors.item" />
            <p class="text-xs text-muted-foreground">
                Removed items can be restored for 7 days.
            </p>
        </details>
    </section>
</template>

<style scoped>
.ca-list {
    list-style: none;
    margin: 0;
    padding: 0;
    display: flex;
    flex-direction: column;
    gap: 2px;
}
.ca-item {
    display: flex;
    align-items: center;
    gap: 10px;
    min-height: 44px;
    border-top: 1px solid #f2f2f5;
}
.ca-item:first-child {
    border-top: 0;
}
.dark .ca-item {
    border-top-color: #2c2c2e;
}
.ca-check {
    flex: none;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 26px;
    height: 26px;
    border-radius: 50%;
    padding: 0;
    border: 0;
    cursor: pointer;
    background: #ffffff;
    box-shadow: inset 0 0 0 1.5px #c7c7cc;
    transition:
        background-color 220ms ease,
        transform 160ms ease;
}
.dark .ca-check:not(.is-done) {
    background: transparent;
    box-shadow: inset 0 0 0 1.5px #636366;
}
.ca-check:hover {
    transform: scale(1.06);
}
.ca-check.is-done {
    background: #34c759;
    box-shadow: none;
}
.ca-text {
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
}
.ca-k {
    font-size: 13.5px;
    font-weight: 500;
}
.ca-k.is-done {
    font-weight: 400;
    color: var(--muted-foreground);
    text-decoration: line-through;
    text-decoration-color: rgba(0, 0, 0, 0.25);
}
.ca-v {
    font-size: 12px;
    color: #6e6e73;
}
.ca-v.is-done {
    color: #1d7a3a;
}
.dark .ca-v.is-done {
    color: #4cd471;
}
.ca-edit {
    font-size: 13px;
}
.ca-edit-summary {
    min-height: 32px;
    padding: 6px 0;
    cursor: pointer;
    font-size: 12.5px;
    font-weight: 600;
    color: #3a3a3c;
}
.dark .ca-edit-summary {
    color: #d1d1d6;
}
.ca-edit-body {
    padding-top: 4px;
}
</style>

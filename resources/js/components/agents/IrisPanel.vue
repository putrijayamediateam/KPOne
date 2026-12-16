<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import {
    Archive,
    ArrowLeft,
    ArrowUp,
    ChartColumn,
    Clock,
    Ellipsis,
    History,
    Plus,
    TrendingUp,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    watch,
} from 'vue';
import AiAurora from '@/components/agents/AiAurora.vue';
import AskKponeMessage from '@/components/agents/AskKponeMessage.vue';
import IrisSparkle from '@/components/agents/IrisSparkle.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { Spinner } from '@/components/ui/spinner';
import { ErrorState } from '@/components/ui/state';
import { Textarea } from '@/components/ui/textarea';
import { useIris } from '@/composables/useIris';
import {
    archiveThread,
    classifyError,
    getChat,
    getOtherThread,
    getOthers,
    getThread,
    IRIS_INTRO,
    newRequestKey,
    sendMessage,
} from '@/lib/ask-kpone';
import type {
    AskChatState,
    AskError,
    AskHistoryMode,
    AskMessage,
    AskOtherThread,
    AskThreadSummary,
} from '@/lib/ask-kpone';
import { formatDateTime } from '@/lib/presentation';

// Iris (docs/agents/AI-CHATBOX-DESIGN.md sections 0.5 and 0.8): the one question panel for the whole app. It renders only when the
// server says Iris is switched on and the person may ask (page prop `iris.enabled`); the state is fetched on first open, not on
// every page. ⌘J / Ctrl+J opens and closes it from anywhere.
type View = 'chat' | 'history' | 'others';

const page = usePage();
const enabled = computed(() => page.props.iris?.enabled === true);
const { open, draft, toggleIris } = useIris();

const state = ref<AskChatState | null>(null);
const view = ref<View>('chat');
const scroller = ref<HTMLElement | null>(null);
const messages = ref<AskMessage[]>([]);
const threadId = ref<number | null>(null);
const readOnly = ref(false);
const viewingOther = ref(false);
const metadataOnly = ref(false);
const text = ref('');
const sending = ref(false);
const loading = ref(false);
const loadError = ref('');
const error = ref<AskError | null>(null);
const lastSent = ref('');
const lastKey = ref('');
const threads = ref<AskThreadSummary[]>([]);
const others = ref<AskOtherThread[]>([]);
const othersMode = ref<AskHistoryMode | null>(null);
const refusedOnly = ref(false);
const switchedOff = ref(false);
let localId = 0;

const maxChars = computed(() => state.value?.maxChars ?? 1000);
// Layout F (aurora, owner 9 Dec 2026): a greeting with the first name, example cards with a small icon, history grouped by day.
const firstName = computed(
    () => page.props.auth?.user?.name?.trim().split(/\s+/)[0] ?? '',
);
const exampleIcons = [Clock, ChartColumn, TrendingUp];
const isToday = (iso: string) =>
    new Date(iso).toDateString() === new Date().toDateString();
const threadGroups = computed(() =>
    [
        { label: 'Today', items: threads.value.filter((t) => isToday(t.date)) },
        {
            label: 'Earlier',
            items: threads.value.filter((t) => !isToday(t.date)),
        },
    ].filter((g) => g.items.length > 0),
);
const emptyChat = computed(
    () =>
        view.value === 'chat' &&
        messages.value.length === 0 &&
        !loading.value &&
        hasInput.value,
);
const examples = computed(() => state.value?.examples ?? []);
const limited = computed(
    () =>
        state.value?.limitReached === true ||
        error.value?.kind === 'limit_reached',
);
const limitText = computed(() =>
    error.value?.kind === 'limit_reached'
        ? error.value.message
        : `The monthly AI limit is reached. It resets on ${state.value?.resetsOn ?? ''}.`,
);
const retryable = computed(
    () => error.value?.kind === 'retry' || error.value?.kind === 'unavailable',
);
const showError = computed(
    () => error.value !== null && error.value.kind !== 'limit_reached',
);
// While a refusal for this very text is showing (for example identity numbers), Send stays off until the text is changed.
const canSend = computed(
    () =>
        !sending.value &&
        text.value.trim() !== '' &&
        text.value.length <= maxChars.value &&
        !(
            showError.value &&
            !retryable.value &&
            text.value.trim() === lastSent.value
        ),
);
const hasInput = computed(
    () =>
        state.value !== null &&
        !readOnly.value &&
        !limited.value &&
        !switchedOff.value,
);

const loadState = async () => {
    loading.value = true;
    loadError.value = '';

    try {
        state.value = await getChat();
        threads.value = state.value.threads;
    } catch (caught) {
        const failure = classifyError(caught);

        if (failure.kind === 'off') {
            switchedOff.value = true;
        } else {
            loadError.value = "Couldn't open Iris. Try again.";
        }
    } finally {
        loading.value = false;
    }
};

// A page may hand over a question while the panel is closed or already open (an "Ask Iris" chip): it is typed, never sent.
watch([open, draft], ([now]) => {
    if (now && state.value === null && !loading.value) {
        void loadState();
    }

    if (now && draft.value) {
        text.value = draft.value;
        draft.value = null;
        view.value = 'chat';
    }
});

const onShortcut = (event: KeyboardEvent) => {
    if (
        enabled.value &&
        (event.metaKey || event.ctrlKey) &&
        !event.altKey &&
        event.key.toLowerCase() === 'j'
    ) {
        event.preventDefault();
        toggleIris();
    }
};
onMounted(() => window.addEventListener('keydown', onShortcut));
onBeforeUnmount(() => window.removeEventListener('keydown', onShortcut));

const scrollDown = async () => {
    await nextTick();
    scroller.value?.scrollTo({ top: scroller.value.scrollHeight });
};

// After an answer, show it from the question down (not from its tail), so the lead sentence stays in view.
const scrollToMessage = async (id: string | number) => {
    await nextTick();
    const box = scroller.value;
    const target = box?.querySelector<HTMLElement>(`[data-ask-id="${id}"]`);

    if (!box) {
        return;
    }

    if (!target) {
        box.scrollTo({ top: box.scrollHeight });

        return;
    }

    box.scrollTo({
        top:
            target.getBoundingClientRect().top -
            box.getBoundingClientRect().top +
            box.scrollTop -
            8,
    });
};

const focusInput = async () => {
    await nextTick();
    document.getElementById('iris-input')?.focus();
};

const onOpenAutoFocus = (event: Event) => {
    event.preventDefault();
    void focusInput();
};

// The panel is not modal, so focus is returned by hand to the button that opened it.
const onCloseAutoFocus = (event: Event) => {
    event.preventDefault();
    document
        .querySelector<HTMLElement>(
            window.matchMedia('(min-width: 1024px)').matches
                ? '[data-iris-trigger="rail"]'
                : '[data-iris-trigger="bar"]',
        )
        ?.focus();
};

const resetChat = () => {
    messages.value = [];
    threadId.value = null;
    readOnly.value = false;
    viewingOther.value = false;
    metadataOnly.value = false;
    error.value = null;
    loadError.value = '';
    text.value = '';
    view.value = 'chat';
    void focusInput();
};

const refreshThreads = async () => {
    try {
        const fresh = await getChat();
        state.value = fresh;
        threads.value = fresh.threads;
    } catch {
        // The list is a convenience; keep what is shown.
    }
};

const fill = (example: string) => {
    text.value = example;
    void focusInput();
};

const send = async (retry = false) => {
    if (sending.value) {
        return;
    }

    const body = retry ? lastSent.value : text.value.trim();

    if (body === '' || body.length > maxChars.value) {
        return;
    }

    sending.value = true;
    error.value = null;
    lastSent.value = body;

    if (!retry || lastKey.value === '') {
        lastKey.value = newRequestKey();
    }

    const pending: AskMessage = {
        id: `local-${++localId}`,
        role: 'user',
        text: body,
        purged: false,
        figures: [],
        report: null,
    };

    if (!retry) {
        messages.value.push(pending);
        text.value = '';
    }

    void scrollDown();

    let answered = false;

    try {
        const answer = await sendMessage(body, threadId.value, lastKey.value);
        threadId.value = answer.thread.id;
        messages.value.push(answer.message);
        void refreshThreads();
        answered = true;
    } catch (caught) {
        const failure = classifyError(caught);
        error.value = failure;

        if (failure.kind === 'off') {
            switchedOff.value = true;
        }

        // A refused question was never accepted: take the bubble back and keep the typed text in the box.
        const keepBubble =
            failure.kind === 'retry' || failure.kind === 'unavailable';

        if (!keepBubble && !retry) {
            messages.value = messages.value.filter((m) => m.id !== pending.id);
            text.value = body;
        } else if (!keepBubble) {
            text.value = body;
        }
    } finally {
        sending.value = false;
        void (answered ? scrollToMessage(pending.id) : scrollDown());
    }
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
        event.preventDefault();

        if (canSend.value) {
            void send();
        }
    }
};

const showHistory = () => {
    view.value = 'history';
    error.value = null;
};

const loadInto = async (
    fetcher: () => ReturnType<typeof getThread>,
    other: boolean,
) => {
    loading.value = true;
    loadError.value = '';

    try {
        const result = await fetcher();
        messages.value = result.messages;
        threadId.value = result.thread.id;
        readOnly.value = true;
        viewingOther.value = other;
        metadataOnly.value = result.metadataOnly === true;
        error.value = null;
        view.value = 'chat';
        void scrollDown();
    } catch {
        loadError.value = "Couldn't open that conversation. Try again.";
    } finally {
        loading.value = false;
    }
};

const openThread = (id: number) => loadInto(() => getThread(id), false);
const openOther = (id: number) => loadInto(() => getOtherThread(id), true);

const showOthers = async (onlyRefused = refusedOnly.value) => {
    view.value = 'others';
    refusedOnly.value = onlyRefused;
    loading.value = true;
    loadError.value = '';

    try {
        const list = await getOthers(onlyRefused);
        others.value = list.threads;
        othersMode.value = list.mode;
    } catch {
        loadError.value = "Couldn't load the list. Try again.";
    } finally {
        loading.value = false;
    }
};

const archive = async (id: number) => {
    try {
        await archiveThread(id);
        threads.value = threads.value.filter((t) => t.id !== id);
    } catch {
        loadError.value = "Couldn't archive that conversation. Try again.";
    }
};
</script>

<template>
    <Sheet v-if="enabled" v-model:open="open" :modal="false">
        <SheetContent
            side="right"
            class="w-full gap-0 overflow-hidden sm:max-w-md lg:inset-y-3 lg:right-3 lg:h-auto lg:max-w-[440px] lg:rounded-[22px] lg:border lg:shadow-2xl"
            data-iris-panel
            @open-auto-focus="onOpenAutoFocus"
            @close-auto-focus="onCloseAutoFocus"
            @interact-outside.prevent
        >
            <!-- Aurora glow (layout F): tall behind the greeting, a thin glow once the chat has started. -->
            <AiAurora :tall="emptyChat" />
            <SheetHeader class="relative gap-1 pr-14">
                <div class="flex items-center gap-2">
                    <Button
                        v-if="view !== 'chat'"
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full lg:size-9"
                        aria-label="Back to the chat"
                        @click="view = 'chat'"
                    >
                        <ArrowLeft aria-hidden="true" />
                    </Button>
                    <IrisSparkle v-else :size="22" />
                    <SheetTitle class="flex items-center gap-2">
                        {{ view === 'chat' ? 'Iris' : 'History' }}
                        <Badge v-if="view === 'chat'" variant="outline"
                            >AI</Badge
                        >
                    </SheetTitle>
                    <span class="flex-1" />
                    <Button
                        v-if="
                            view === 'chat' && messages.length > 0 && !readOnly
                        "
                        type="button"
                        variant="ghost"
                        size="icon"
                        class="size-11 rounded-full lg:size-9"
                        aria-label="New question"
                        @click="resetChat"
                    >
                        <Plus aria-hidden="true" />
                    </Button>
                    <Button
                        v-if="view === 'chat' && state"
                        type="button"
                        variant="ghost"
                        size="sm"
                        class="min-h-11 rounded-full bg-card/70 backdrop-blur lg:min-h-8"
                        @click="showHistory"
                    >
                        <History aria-hidden="true" />
                        History
                    </Button>
                    <DropdownMenu
                        v-else-if="view !== 'chat' && state?.canViewOthers"
                    >
                        <DropdownMenuTrigger as-child>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-11 rounded-full bg-card/70 lg:size-9"
                                aria-label="More history options"
                            >
                                <Ellipsis aria-hidden="true" />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                class="min-h-11 lg:min-h-8"
                                @select="showOthers(false)"
                            >
                                View other people's history
                            </DropdownMenuItem>
                            <DropdownMenuItem
                                class="min-h-11 lg:min-h-8"
                                @select="showOthers(true)"
                            >
                                View refused questions
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </div>
                <SheetDescription class="text-foreground/75">{{
                    IRIS_INTRO
                }}</SheetDescription>
            </SheetHeader>

            <!-- Own history, grouped into Today and Earlier -->
            <div
                v-if="view === 'history'"
                class="relative min-h-0 flex-1 space-y-3 overflow-y-auto px-4 pb-4"
            >
                <ErrorState v-if="loadError" :message="loadError" />
                <p
                    v-if="threads.length === 0"
                    class="rounded-[18px] bg-muted/50 px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    No earlier questions yet.
                </p>
                <section
                    v-for="g in threadGroups"
                    :key="g.label"
                    class="rounded-[18px] bg-muted/50 px-3 py-2"
                    :aria-label="g.label"
                >
                    <h3
                        class="px-1 pt-1 text-xs font-medium text-foreground/75"
                    >
                        {{ g.label }}
                    </h3>
                    <ul class="divide-y divide-border">
                        <li
                            v-for="t in g.items"
                            :key="t.id"
                            class="flex items-center gap-1"
                        >
                            <button
                                type="button"
                                class="flex min-h-11 min-w-0 flex-1 items-center gap-3 rounded-xl px-1 py-2 text-left hover:bg-card focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                @click="openThread(t.id)"
                            >
                                <span class="min-w-0 flex-1 truncate text-sm">{{
                                    t.title ?? 'Removed after 90 days.'
                                }}</span>
                                <span
                                    class="shrink-0 text-xs text-muted-foreground tabular-nums"
                                    >{{ formatDateTime(t.date) }}</span
                                >
                            </button>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-11 shrink-0 rounded-full text-muted-foreground lg:size-8"
                                :aria-label="`Archive: ${t.title ?? 'removed question'}`"
                                @click="archive(t.id)"
                            >
                                <Archive aria-hidden="true" />
                            </Button>
                        </li>
                    </ul>
                </section>
            </div>

            <!-- Other people's history (names, dates and the refused mark; never text in the list) -->
            <div
                v-else-if="view === 'others'"
                class="relative min-h-0 flex-1 overflow-y-auto px-4 pb-4"
            >
                <div
                    class="relative mb-3 grid grid-cols-2 gap-0.5 rounded-full bg-muted p-1"
                    role="group"
                    aria-label="Which questions"
                >
                    <SlidingPill />
                    <button
                        v-for="choice in [false, true]"
                        :key="String(choice)"
                        type="button"
                        class="inline-flex min-h-11 cursor-pointer items-center justify-center gap-1.5 rounded-full px-3.5 text-[13px] font-medium whitespace-nowrap text-muted-foreground transition-colors hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                        :class="
                            refusedOnly === choice
                                ? 'font-semibold text-foreground'
                                : ''
                        "
                        :aria-pressed="refusedOnly === choice"
                        @click="showOthers(choice)"
                    >
                        {{ choice ? 'Refused' : 'All' }}
                    </button>
                </div>
                <p
                    class="mb-3 rounded-[14px] bg-warning-wash px-3 py-2 text-xs text-foreground"
                    role="note"
                >
                    You are viewing someone else's questions. Every view is
                    recorded.<template v-if="othersMode === 'metadata'">
                        You see who asked and when, never the text.</template
                    ><template v-else-if="othersMode === 'branch'">
                        Staff of your branches only.</template
                    >
                </p>
                <ErrorState v-if="loadError" :message="loadError" />
                <div
                    v-if="loading"
                    class="flex items-center gap-2 text-sm text-muted-foreground"
                    role="status"
                >
                    <Spinner /> Loading...
                </div>
                <p
                    v-else-if="others.length === 0 && !loadError"
                    class="rounded-[18px] bg-muted/50 px-4 py-6 text-center text-sm text-muted-foreground"
                >
                    Nothing to show.
                </p>
                <ul
                    v-if="others.length"
                    class="divide-y divide-border rounded-[18px] bg-muted/50 px-3 py-1"
                >
                    <li v-for="o in others" :key="o.id">
                        <button
                            type="button"
                            class="flex min-h-11 w-full items-center gap-2 py-2 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                            @click="openOther(o.id)"
                        >
                            <span class="min-w-0 flex-1">
                                <span class="block truncate text-sm">{{
                                    o.person
                                }}</span>
                                <span
                                    class="block text-xs text-muted-foreground"
                                    >{{ formatDateTime(o.date) }}</span
                                >
                            </span>
                            <Badge v-if="o.refused" variant="outline"
                                >Refused</Badge
                            >
                        </button>
                    </li>
                </ul>
            </div>

            <!-- Chat -->
            <template v-else>
                <div
                    v-if="viewingOther"
                    class="relative mx-4 mb-2 rounded-[14px] bg-warning-wash px-3 py-2 text-xs text-foreground"
                    role="note"
                >
                    You are viewing someone else's questions. Every view is
                    recorded.
                </div>
                <div v-if="readOnly" class="relative px-4 pb-2">
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        class="min-h-11 rounded-full lg:min-h-8"
                        @click="resetChat"
                        >Ask a new question</Button
                    >
                </div>

                <div
                    ref="scroller"
                    class="relative min-h-0 flex-1 space-y-3 overflow-y-auto px-4 py-3"
                    aria-live="polite"
                >
                    <div
                        v-if="limited && !readOnly"
                        class="rounded-[18px] bg-muted/60 px-4 py-3 text-sm text-foreground"
                        role="status"
                    >
                        {{ limitText }}
                    </div>
                    <p
                        v-if="switchedOff"
                        class="rounded-[18px] bg-muted/60 px-4 py-3 text-sm text-foreground/75"
                    >
                        Iris is switched off.
                    </p>
                    <ErrorState v-if="loadError" :message="loadError" />
                    <div
                        v-if="loading"
                        class="flex items-center gap-2 text-sm text-muted-foreground"
                        role="status"
                    >
                        <Spinner /> Loading...
                    </div>

                    <div
                        v-if="messages.length === 0 && !loading && hasInput"
                        class="space-y-4 pt-6"
                        data-iris-welcome
                    >
                        <div class="space-y-1">
                            <p
                                class="text-[22px] leading-tight font-semibold tracking-tight text-foreground"
                            >
                                <template v-if="firstName"
                                    >Hi {{ firstName }}, what</template
                                ><template v-else>What</template> would you like
                                to know?
                            </p>
                            <p class="text-sm text-foreground/75">
                                Iris answers from KPJaya's reports, within what
                                you are allowed to see.
                            </p>
                        </div>
                        <div
                            v-if="examples.length"
                            class="flex flex-col gap-2"
                            data-iris-examples
                        >
                            <button
                                v-for="(example, i) in examples"
                                :key="example"
                                type="button"
                                class="flex min-h-12 items-center gap-3 rounded-2xl bg-card px-3 py-2 text-left text-sm text-foreground shadow-[0_6px_18px_-10px_rgba(30,60,140,0.45)] transition hover:-translate-y-px hover:shadow-[0_10px_24px_-10px_rgba(30,60,140,0.5)] focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none motion-reduce:transition-none motion-reduce:hover:translate-y-0 dark:shadow-none dark:ring-1 dark:ring-white/10"
                                @click="fill(example)"
                            >
                                <span
                                    class="flex size-8 shrink-0 items-center justify-center rounded-[10px] bg-gradient-to-br from-[#006ae0] to-[#0891b2] text-white"
                                    aria-hidden="true"
                                >
                                    <component
                                        :is="
                                            exampleIcons[
                                                i % exampleIcons.length
                                            ]
                                        "
                                        class="size-4"
                                    />
                                </span>
                                <span class="min-w-0 flex-1">{{
                                    example
                                }}</span>
                            </button>
                        </div>
                    </div>

                    <AskKponeMessage
                        v-for="m in messages"
                        :key="m.id"
                        :message="m"
                        :metadata-only="metadataOnly"
                    />

                    <p
                        v-if="sending"
                        class="flex items-center gap-2 text-xs text-foreground/75"
                        role="status"
                    >
                        <Spinner /> Iris is reading KPJaya's reports...
                    </p>

                    <ErrorState
                        v-if="showError && retryable && error"
                        :title="
                            error.kind === 'unavailable'
                                ? 'Iris is not available'
                                : 'Not answered'
                        "
                        :message="error.message"
                    >
                        <template #action>
                            <Button
                                type="button"
                                variant="outline"
                                size="sm"
                                class="min-h-11 rounded-full lg:min-h-8"
                                :disabled="sending"
                                @click="send(true)"
                                >Try again</Button
                            >
                        </template>
                    </ErrorState>
                </div>

                <form
                    v-if="hasInput"
                    class="relative z-10 space-y-2 px-4 pt-1 pb-4"
                    @submit.prevent="send()"
                >
                    <label for="iris-input" class="sr-only"
                        >Type a question for Iris</label
                    >
                    <p
                        v-if="showError && error && !retryable"
                        id="iris-error"
                        class="text-sm text-destructive"
                        role="alert"
                    >
                        {{ error.message }}
                    </p>
                    <!-- Gradient outline (layout F) -->
                    <div
                        class="rounded-[20px] bg-gradient-to-r from-[#006ae0] via-[#0891b2] to-[#4f46e5] p-[1.5px] shadow-[0_8px_24px_-12px_rgba(0,106,224,0.55)]"
                        data-iris-composer
                    >
                        <div
                            class="rounded-[18.5px] bg-card px-1 pb-1.5 focus-within:ring-2 focus-within:ring-ring/40"
                        >
                            <Textarea
                                id="iris-input"
                                v-model="text"
                                class="min-h-14 resize-none rounded-[18px] border-0 bg-transparent shadow-none focus-visible:ring-0 dark:bg-transparent"
                                :placeholder="
                                    messages.length
                                        ? 'Ask a follow-up...'
                                        : 'Ask Iris anything...'
                                "
                                :aria-describedby="
                                    showError && !retryable
                                        ? 'iris-error iris-count'
                                        : 'iris-count'
                                "
                                :aria-invalid="
                                    text.length > maxChars ||
                                    error?.kind === 'personal_data'
                                "
                                @keydown="onKeydown"
                            />
                            <div
                                class="flex items-center justify-between gap-2 pl-2"
                            >
                                <span
                                    id="iris-count"
                                    class="text-xs tabular-nums"
                                    :class="
                                        text.length > maxChars
                                            ? 'text-destructive'
                                            : 'text-muted-foreground'
                                    "
                                    >{{ text.length }} / {{ maxChars }}</span
                                >
                                <Button
                                    type="submit"
                                    size="icon"
                                    class="size-11 rounded-[12px] bg-gradient-to-br from-[#006ae0] to-[#4f46e5] text-white hover:opacity-90 disabled:from-muted disabled:to-muted disabled:text-muted-foreground disabled:opacity-100 lg:size-9"
                                    aria-label="Send"
                                    :disabled="!canSend"
                                >
                                    <ArrowUp aria-hidden="true" />
                                </Button>
                            </div>
                        </div>
                    </div>
                </form>
            </template>
        </SheetContent>
    </Sheet>
</template>

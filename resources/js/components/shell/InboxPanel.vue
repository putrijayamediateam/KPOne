<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    ArrowLeft,
    BadgeCheck,
    Banknote,
    CalendarCheck,
    CalendarDays,
    Clock,
    FileText,
    Mail,
    Megaphone,
    Stamp,
    UsersRound,
} from '@lucide/vue';
import {
    computed,
    nextTick,
    onBeforeUnmount,
    onMounted,
    ref,
    useTemplateRef,
} from 'vue';
import type { Component } from 'vue';
import { Button } from '@/components/ui/button';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { csrfToken } from '@/composables/useClockPhoto';
import { useClockShortcut } from '@/composables/useClockShortcut';
import type { InboxLine } from '@/composables/useInbox';
import { JsonRequestError, requestJson } from '@/lib/json-client';

// Inbox, her pick A (29 Dec 2026): the list opens beside the side panel, over the page. A memo or SOP is read in here.
const props = defineProps<{
    needs: InboxLine[];
    earlier: InboxLine[];
    loaded: boolean;
    failed: boolean;
    collapsed: boolean;
    /** Pages with everything already read, for this person: [label, href]. */
    pages: [string, string][];
}>();
const emit = defineEmits<{ close: []; changed: [] }>();

const ICONS: Record<string, Component> = {
    clock: Clock,
    memo: Megaphone,
    sop: FileText,
    letter: Mail,
    leave: CalendarCheck,
    roster: CalendarDays,
    pay: Banknote,
    credential: BadgeCheck,
    expired: BadgeCheck,
    people: UsersRound,
    approve: Stamp,
};

const show = ref<'all' | 'needs'>('all');
const sections = computed(() =>
    [
        { label: 'Needs you', lines: props.needs, needs: true },
        {
            label: 'Earlier',
            lines: show.value === 'all' ? props.earlier : [],
            needs: false,
        },
    ].filter((section) => section.lines.length > 0),
);

const { press } = useClockShortcut();
const act = (line: InboxLine) => {
    if (line.action?.kind === 'clock') {
        emit('close');
        press();
    } else {
        void read(line);
    }
};

// ---- reading a memo or SOP ----
const open = ref<InboxLine | null>(null);
const body = ref('');
const opened = ref(false);
const busy = ref(false);
const error = ref('');
let key = '';
const base = computed(() =>
    open.value?.action?.kind === 'memo'
        ? `/hr/memos/${open.value.action.id}`
        : `/hr/sops/versions/${open.value?.action?.id}`,
);
const file = computed(() =>
    open.value?.action?.kind === 'memo'
        ? open.value.action.hasPdf
            ? { href: `${base.value}/pdf`, label: 'Open the PDF' }
            : null
        : { href: `${base.value}/open`, label: 'Open the SOP' },
);
const post = async <T,>(url: string, data: Record<string, string> = {}) => {
    busy.value = true;
    error.value = '';

    try {
        return await requestJson<T>(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': csrfToken(),
            },
            body: JSON.stringify(data),
        });
    } catch (reason) {
        const errors =
            reason instanceof JsonRequestError
                ? (reason.payload as { errors?: Record<string, string[]> })
                      ?.errors
                : undefined;
        error.value =
            Object.values(errors ?? {})[0]?.[0] ??
            'This did not work. Try again.';

        return null;
    } finally {
        busy.value = false;
    }
};
const read = async (line: InboxLine) => {
    open.value = line;
    body.value = '';
    key = crypto.randomUUID();
    opened.value = line.action?.kind === 'memo' && !line.action.hasPdf;

    if (line.action?.kind === 'memo') {
        const memo = await post<{ body: string }>(`${base.value}/open`);

        // Another line may have been opened meanwhile.
        if (open.value === line) {
            body.value = memo?.body ?? '';
            opened.value = opened.value && memo !== null;
        }
    }

    await nextTick();
    panel.value?.focus();
};
const acknowledge = async () => {
    if (
        await post(`${base.value}/acknowledge`, {
            idempotency_key: key,
        })
    ) {
        open.value = null;
        emit('changed');
        panel.value?.focus();
    }
};

// ---- open and close ----
const panel = useTemplateRef<HTMLElement>('panel');
const onPointer = (event: PointerEvent) => {
    if (
        !(event.target as Element).closest?.(
            '[data-test="inbox-panel"], [data-inbox-trigger]',
        )
    ) {
        emit('close');
    }
};
const onKey = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        emit('close');
    }
};
onMounted(() => {
    panel.value?.focus();
    document.addEventListener('pointerdown', onPointer);
    document.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', onPointer);
    document.removeEventListener('keydown', onKey);
});
</script>

<template>
    <section
        ref="panel"
        role="dialog"
        aria-label="Inbox"
        tabindex="-1"
        data-test="inbox-panel"
        class="fixed inset-x-3 top-[60px] z-50 flex max-h-[calc(100dvh-72px)] flex-col rounded-[22px] bg-card px-2.5 pt-4 pb-3 shadow-[0_24px_70px_-12px_rgb(16_24_40/0.38)] ring-1 ring-black/[0.06] outline-none lg:right-auto lg:bottom-auto lg:max-h-[calc(100dvh-112px)] lg:w-[430px] dark:ring-white/15"
        :class="
            collapsed
                ? 'lg:top-[136px] lg:left-[88px] lg:max-h-[calc(100dvh-148px)]'
                : 'lg:top-[100px] lg:left-[248px]'
        "
    >
        <template v-if="open">
            <div class="flex items-center gap-2 px-1.5 pb-2">
                <Button
                    variant="ghost"
                    size="icon"
                    class="rounded-full"
                    aria-label="Back to the Inbox"
                    @click="open = null"
                >
                    <ArrowLeft class="size-5" />
                </Button>
                <p class="text-[12.5px] text-muted-foreground">
                    {{ [open.detail, open.at].filter(Boolean).join(' · ') }}
                </p>
            </div>
            <div class="min-h-0 overflow-y-auto px-3.5 pb-2">
                <h2 class="text-[17px] leading-snug font-semibold">
                    {{ open.title }}
                </h2>
                <p
                    v-if="body"
                    class="pt-3 text-[14px] leading-relaxed break-words whitespace-pre-line"
                    data-test="inbox-memo-body"
                >
                    {{ body }}
                </p>
                <p
                    v-if="error"
                    role="alert"
                    class="pt-3 text-[13px] text-destructive"
                >
                    {{ error }}
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 px-3.5 pt-3 pb-1">
                <Button v-if="file" as-child variant="outline">
                    <a
                        :href="file.href"
                        target="_blank"
                        rel="noopener"
                        @click="opened = true"
                        >{{ file.label }}</a
                    >
                </Button>
                <Button
                    :disabled="!opened || busy"
                    data-test="inbox-acknowledge"
                    @click="acknowledge"
                >
                    I have read this
                </Button>
            </div>
        </template>

        <template v-else>
            <div class="flex items-center justify-between px-3 pb-1.5">
                <h2 class="text-[17px] font-semibold">Inbox</h2>
                <div
                    role="group"
                    aria-label="Show"
                    class="kp-sliding inline-flex rounded-full bg-muted p-[3px]"
                >
                    <SlidingPill />
                    <button
                        v-for="option in [
                            { value: 'needs' as const, label: 'Needs you' },
                            { value: 'all' as const, label: 'All' },
                        ]"
                        :key="option.value"
                        type="button"
                        class="flex min-h-8 items-center gap-1.5 rounded-full px-3.5 text-[12.5px] font-medium text-muted-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-pressed:text-foreground"
                        :aria-pressed="show === option.value"
                        @click="show = option.value"
                    >
                        {{ option.label }}
                        <span
                            v-if="option.value === 'needs' && needs.length"
                            class="rounded-full bg-primary px-1.5 text-xs font-semibold text-primary-foreground"
                            >{{ needs.length }}</span
                        >
                    </button>
                </div>
            </div>
            <div class="min-h-0 overflow-y-auto">
                <template v-for="section in sections" :key="section.label">
                    <h3
                        class="px-3.5 pt-2.5 pb-0.5 text-[12px] font-semibold text-muted-foreground"
                    >
                        {{ section.label }}
                    </h3>
                    <ul>
                        <li
                            v-for="line in section.lines"
                            :key="line.key"
                            class="relative flex items-center gap-3 rounded-[14px] px-3.5 py-3"
                            :class="
                                line.action?.label
                                    ? ''
                                    : 'focus-within:bg-foreground/[0.04] hover:bg-foreground/[0.04]'
                            "
                        >
                            <span
                                class="grid size-[38px] shrink-0 place-items-center rounded-xl"
                                :class="
                                    section.needs
                                        ? 'bg-[#153e7e] text-white dark:bg-[#1f4f9c]'
                                        : 'bg-muted text-muted-foreground'
                                "
                                aria-hidden="true"
                            >
                                <component
                                    :is="ICONS[line.icon]"
                                    class="size-[18px]"
                                    :stroke-width="1.7"
                                />
                            </span>
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-[13.5px] break-words"
                                    :class="
                                        section.needs
                                            ? 'font-semibold'
                                            : 'font-medium'
                                    "
                                >
                                    <Link
                                        v-if="
                                            line.action?.kind === 'link' &&
                                            !line.action.label &&
                                            line.icon !== 'letter'
                                        "
                                        :href="line.action.href!"
                                        class="after:absolute after:inset-0 focus-visible:outline-none"
                                        @click="emit('close')"
                                        >{{ line.title }}</Link
                                    >
                                    <a
                                        v-else-if="
                                            line.icon === 'letter' &&
                                            !line.action?.label
                                        "
                                        :href="line.action?.href"
                                        target="_blank"
                                        rel="noopener"
                                        class="after:absolute after:inset-0 focus-visible:outline-none"
                                        >{{ line.title }}</a
                                    >
                                    <template v-else>{{ line.title }}</template>
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    {{
                                        [line.detail, line.at]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </p>
                            </div>
                            <template v-if="line.action?.label">
                                <Button
                                    v-if="line.action.kind === 'link'"
                                    as-child
                                    size="sm"
                                    variant="outline"
                                    class="shrink-0 rounded-full"
                                >
                                    <a
                                        v-if="line.icon === 'letter'"
                                        :href="line.action.href"
                                        target="_blank"
                                        rel="noopener"
                                        :aria-label="`${line.action.label}: ${line.title}`"
                                        >{{ line.action.label }}</a
                                    >
                                    <Link
                                        v-else
                                        :href="line.action.href!"
                                        :aria-label="`${line.action.label}: ${line.title}`"
                                        @click="emit('close')"
                                        >{{ line.action.label }}</Link
                                    >
                                </Button>
                                <Button
                                    v-else
                                    size="sm"
                                    :variant="
                                        line.action.kind === 'clock'
                                            ? 'default'
                                            : 'outline'
                                    "
                                    class="shrink-0 rounded-full"
                                    :aria-label="
                                        line.action.kind === 'clock'
                                            ? undefined
                                            : `${line.action.label}: ${line.title}`
                                    "
                                    @click="act(line)"
                                    >{{ line.action.label }}</Button
                                >
                            </template>
                        </li>
                    </ul>
                </template>
                <p
                    v-if="!sections.length"
                    class="px-3.5 py-8 text-center text-[13.5px] text-muted-foreground"
                >
                    {{
                        loaded
                            ? 'Nothing needs you right now.'
                            : failed
                              ? 'The Inbox did not load. It tries again in a minute.'
                              : 'Loading'
                    }}
                </p>
            </div>
            <p
                v-if="pages.length"
                class="flex gap-4 border-t px-3.5 pt-2.5 text-[12.5px]"
            >
                <Link
                    v-for="[label, href] in pages"
                    :key="href"
                    :href="href"
                    class="font-medium text-primary hover:underline"
                    @click="emit('close')"
                    >{{ label }}</Link
                >
            </p>
        </template>
    </section>
</template>

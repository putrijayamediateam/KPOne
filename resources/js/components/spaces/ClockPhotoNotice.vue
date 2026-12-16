<script setup lang="ts">
import { Camera, Clock, Eye, UserRound } from '@lucide/vue';
import AiAurora from '@/components/agents/AiAurora.vue';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

/**
 * The one-time "About clock-in photos" notice (DS-13). This component only draws the sheet and its wording.
 * HR-PHOTO decides when to show it (before the first camera opens) and records that it was seen, on the server.
 * `first-use` ends with "OK, open the camera" and tells its parent to open the camera; `info` is the same text
 * opened from the link on the Me home, with a plain Close. Layout C (owner, 9 Dec 2026): the aurora look, three rows, and the
 * same facts as the clock-in screen's notice (the Director and the HR Manager can see a photo; owner OK to the wording).
 */
withDefaults(
    defineProps<{
        open: boolean;
        mode?: 'first-use' | 'info';
    }>(),
    { mode: 'info' },
);

const emit = defineEmits<{
    'update:open': [value: boolean];
    confirm: [];
}>();

const facts = [
    {
        icon: Eye,
        title: 'Who can see it',
        text: 'The Director and the HR Manager. Each time they open it is recorded.',
    },
    {
        icon: Clock,
        title: 'How long it is kept',
        text: '7 years with your attendance record, then deleted.',
    },
    {
        icon: UserRound,
        title: 'Your own photos',
        text: 'You can always see your own.',
    },
];

const confirm = () => {
    emit('update:open', false);
    emit('confirm');
};
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent
            side="right"
            class="w-full gap-0 overflow-hidden sm:max-w-md"
            data-test="clock-photo-notice-sheet"
        >
            <AiAurora />
            <div class="relative min-h-0 flex-1 overflow-y-auto">
                <SheetHeader class="pr-14">
                    <SheetTitle>About clock-in photos</SheetTitle>
                </SheetHeader>
                <div class="flex flex-col gap-4 px-4 pb-4">
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-12 flex-none items-center justify-center rounded-full bg-gradient-to-br from-[#006ae0] to-[#0891b2] text-white shadow-[0_0_0_4px_rgb(59_130_246/0.2),0_0_16px_rgb(59_130_246/0.45)]"
                            aria-hidden="true"
                        >
                            <Camera class="size-6" />
                        </span>
                        <SheetDescription class="grid gap-0.5">
                            <span
                                class="text-[15px] font-semibold text-foreground"
                                >One live photo when you clock in and when you
                                clock out</span
                            >
                            <span class="text-foreground/75"
                                >Only to check that it was you. KPJaya does not
                                identify faces or compare photos.</span
                            >
                        </SheetDescription>
                    </div>
                    <ul
                        class="divide-y divide-border rounded-[18px] bg-muted/50 px-4"
                        data-test="clock-photo-facts"
                    >
                        <li
                            v-for="fact in facts"
                            :key="fact.title"
                            class="flex items-start gap-3 py-3"
                        >
                            <span
                                class="flex size-8 flex-none items-center justify-center rounded-[10px] bg-gradient-to-br from-[#006ae0] to-[#0891b2] text-white"
                                aria-hidden="true"
                            >
                                <component :is="fact.icon" class="size-4" />
                            </span>
                            <span class="grid gap-0.5 text-sm">
                                <span class="font-semibold">{{
                                    fact.title
                                }}</span>
                                <span class="text-foreground/75">{{
                                    fact.text
                                }}</span>
                            </span>
                        </li>
                    </ul>
                    <p class="text-sm text-foreground/75">
                        Only a live photo counts. If you can't use the camera,
                        ask HR to add your time as a correction.
                    </p>
                </div>
            </div>
            <div
                class="sticky bottom-0 z-10 border-t border-border bg-background px-4 py-3"
            >
                <Button
                    v-if="mode === 'first-use'"
                    type="button"
                    class="min-h-11 w-full rounded-[14px] bg-gradient-to-br from-[#006ae0] to-[#4f46e5] text-white hover:opacity-90"
                    data-test="clock-photo-notice-confirm"
                    @click="confirm"
                >
                    OK, open the camera
                </Button>
                <Button
                    v-else
                    type="button"
                    class="min-h-11 w-full rounded-[14px] bg-gradient-to-br from-[#006ae0] to-[#4f46e5] text-white hover:opacity-90"
                    data-test="clock-photo-notice-close"
                    @click="emit('update:open', false)"
                >
                    Close
                </Button>
            </div>
        </SheetContent>
    </Sheet>
</template>

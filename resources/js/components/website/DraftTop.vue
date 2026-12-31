<script setup lang="ts">
// The top of every website draft: the way back, the name, what is still missing, and one button for preview and history.
import { Link } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/ui/status';
defineProps<{
    title: string;
    drafts: Record<'en' | 'bm', { missing: string[] }>;
    summary: string;
    language: 'en' | 'bm';
    formId: string;
    canSave: boolean;
    busy: boolean;
    back?: string;
    backLabel?: string;
}>();
defineEmits<{ preview: [] }>();
const names = { en: 'English', bm: 'Bahasa Melayu' };
</script>
<template>
    <Teleport v-if="canSave" defer to="#settings-actions"
        ><Button
            type="submit"
            :form="formId"
            class="rounded-full"
            :disabled="busy"
            >Save {{ language.toUpperCase() }} draft</Button
        ></Teleport
    >
    <div class="flex min-w-0 flex-wrap items-end justify-between gap-3">
        <div class="min-w-0">
            <Link
                v-if="back"
                :href="back"
                class="mb-1.5 inline-flex min-h-9 items-center gap-1.5 text-[13.5px] font-medium text-link hover:underline"
                ><ArrowLeft class="size-4" aria-hidden="true" />{{
                    backLabel
                }}</Link
            >
            <h2 class="text-[20px] font-semibold tracking-[-0.01em]">
                {{ title }}
            </h2>
            <div class="mt-2 flex flex-wrap gap-2">
                <StatusBadge
                    v-for="l in ['en', 'bm'] as const"
                    :key="l"
                    :status="l"
                    :label="`${names[l]}: ${drafts[l].missing.length ? `${drafts[l].missing.length} missing` : 'Ready'}`"
                    :tone="drafts[l].missing.length ? 'warning' : 'success'"
                />
            </div>
        </div>
        <Button
            type="button"
            variant="outline"
            class="rounded-full"
            @click="$emit('preview')"
            >Preview and history</Button
        >
    </div>
    <p
        v-if="drafts[language].missing.length"
        role="status"
        class="text-[13px] text-muted-foreground"
    >
        {{ summary }}
    </p>
</template>

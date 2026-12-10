<script setup lang="ts">
import type { LittleRevision } from '@/types/website-little-shield';
const props = defineProps<{
    revision: LittleRevision;
    branches?: { id: number; name: string }[];
}>();
// Names, never internal ids; a branch the page does not list is named neutrally.
const branchNames = () =>
    props.revision.branchIds
        .map(
            (id) =>
                props.branches?.find((branch) => branch.id === id)?.name ??
                'Another branch',
        )
        .join(', ') || 'None';
const cardHeadings = {
    programme_pillars: 'Programme pillars',
    programme_flow_steps: 'Programme steps',
} as const;
</script>
<template>
    <section
        aria-label="Saved draft preview"
        class="min-w-0 space-y-3 rounded-2xl bg-card p-4 text-sm [overflow-wrap:anywhere] shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2 class="text-[15px] font-semibold">
            Saved draft preview · {{ revision.language.toUpperCase() }} ·
            revision {{ revision.number }}
        </h2>
        <p class="text-[12.5px] text-muted-foreground">
            Nothing is public yet. Exact saved revision; unsaved edits are not
            shown.
        </p>
        <img
            v-if="revision.content.cover_public_id"
            :src="`/website/media/${revision.content.cover_public_id}/image`"
            alt="Saved cover"
            class="max-h-48 w-full rounded-xl object-cover"
        />
        <div>
            <h3 v-if="revision.content.title" class="text-[17px] font-semibold">
                {{ revision.content.title }}
            </h3>
            <p v-if="revision.content.tagline" class="text-muted-foreground">
                {{ revision.content.tagline }}
            </p>
        </div>
        <p v-if="revision.content.introduction">
            {{ revision.content.introduction }}
        </p>
        <p
            v-for="(paragraph, index) in revision.content.overview_paragraphs"
            :key="index"
        >
            {{ paragraph }}
        </p>
        <template v-for="(heading, key) in cardHeadings" :key="key">
            <div v-if="revision.content[key]?.length" class="space-y-2">
                <h4 class="text-xs font-semibold text-muted-foreground">
                    {{ heading }}
                </h4>
                <ol class="space-y-2">
                    <li
                        v-for="(card, index) in revision.content[key]"
                        :key="index"
                        class="rounded-xl bg-muted/50 p-3"
                    >
                        <strong class="font-medium"
                            ><span
                                v-if="key === 'programme_flow_steps'"
                                class="text-muted-foreground"
                                >{{ index + 1 }}. </span
                            >{{ card.title }}</strong
                        >
                        <p class="text-muted-foreground">
                            {{ card.description }}
                        </p>
                    </li>
                </ol>
            </div>
        </template>
        <div v-if="revision.content.medical_safeguards?.length">
            <h4 class="text-xs font-semibold text-muted-foreground">
                Medical safeguards
            </h4>
            <ul class="mt-1 list-disc space-y-1 pl-5">
                <li
                    v-for="(bullet, index) in revision.content
                        .medical_safeguards"
                    :key="index"
                >
                    {{ bullet }}
                </li>
            </ul>
        </div>
        <div
            v-if="
                revision.content.partnership_introduction ||
                revision.content.partner_types?.length
            "
            class="space-y-2"
        >
            <h4 class="text-xs font-semibold text-muted-foreground">
                Partnerships
            </h4>
            <p v-if="revision.content.partnership_introduction">
                {{ revision.content.partnership_introduction }}
            </p>
            <div
                v-for="(card, index) in revision.content.partner_types"
                :key="index"
                class="rounded-xl bg-muted/50 p-3"
            >
                <strong class="font-medium">{{ card.title }}</strong>
                <p class="text-muted-foreground">{{ card.description }}</p>
            </div>
        </div>
        <p
            v-if="revision.content.how_to_take_part"
            class="rounded-xl bg-primary/10 p-3"
        >
            {{ revision.content.how_to_take_part }}
        </p>
        <div
            v-if="revision.content.gallery_public_ids?.length"
            class="grid grid-cols-4 gap-1.5"
        >
            <img
                v-for="(id, index) in revision.content.gallery_public_ids"
                :key="id"
                :src="`/website/media/${id}/image`"
                :alt="`Saved poster ${index + 1}`"
                class="aspect-square w-full rounded-lg bg-muted object-cover"
            />
        </div>
        <p class="text-[12.5px] text-muted-foreground">
            Saved coverage branches: {{ branchNames() }}
        </p>
        <p class="text-[12.5px] text-muted-foreground">
            In the next release:
            {{
                revision.content.include_on_website
                    ? 'Yes · draft intent only'
                    : 'No'
            }}
        </p>
    </section>
</template>

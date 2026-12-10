<script setup lang="ts">
import type { EditorialRevision } from '@/types/website-editorial';
const props = defineProps<{
    revision: EditorialRevision;
    type: 'promotion' | 'activity' | 'faq';
    branches?: { id: number; name: string }[];
    services?: { publicId: string; title: string }[];
}>();
// Show branch names (never internal ids); an id the page does not list stays as a neutral word.
const branchNames = () =>
    props.revision.branchIds
        .map(
            (id) =>
                props.branches?.find((branch) => branch.id === id)?.name ??
                'Another branch',
        )
        .join(', ') || 'None';
// A linked FAQ service shows its name; one the page does not list is named neutrally, never by id.
const linkedService = () => {
    const id = props.revision.content.linked_service_public_id;

    if (!id) {
        return 'None';
    }

    return (
        props.services?.find((service) => service.publicId === id)?.title ??
        'A service that is no longer listed'
    );
};
// A typed calendar date (yyyy-mm-dd) reads "8 Dec 2026", as lib/presentation's formatDate does. A local copy, because
// the preview test renders this file on its own; any other value is shown as saved.
const months = 'Jan Feb Mar Apr May Jun Jul Aug Sep Oct Nov Dec'.split(' ');
const formatDate = (value: string) => {
    const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);

    return match
        ? `${Number(match[3])} ${months[Number(match[2]) - 1] ?? match[2]} ${match[1]}`
        : value;
};
const label = (key: string) =>
    key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());
</script>
<template>
    <section
        aria-label="Saved draft preview"
        class="min-w-0 space-y-4 rounded-2xl bg-card p-4 [overflow-wrap:anywhere] shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
    >
        <h2 class="font-semibold">
            Saved draft preview · {{ revision.language.toUpperCase() }} ·
            revision {{ revision.number }}
        </h2>
        <p class="text-sm text-muted-foreground">
            Nothing is public yet. Exact saved revision; unsaved edits are not
            shown. Dates and offers trigger nothing.
        </p>
        <img
            v-if="revision.content.cover_public_id"
            :src="`/website/media/${revision.content.cover_public_id}/image`"
            alt="Saved cover"
            class="max-h-64 max-w-full rounded object-contain"
        />
        <h3
            v-if="revision.content.title ?? revision.content.question"
            class="text-lg font-semibold"
        >
            {{ revision.content.title ?? revision.content.question }}
        </h3>
        <p>{{ revision.content.short_summary ?? revision.content.answer }}</p>
        <div
            v-for="(section, index) in revision.content.description_sections"
            :key="index"
            class="space-y-2"
        >
            <h4 class="font-semibold">{{ section.heading }}</h4>
            <p>{{ section.body }}</p>
        </div>
        <ul
            v-if="revision.content.terms?.length"
            class="list-disc space-y-2 pl-5"
        >
            <li v-for="(term, index) in revision.content.terms" :key="index">
                {{ term }}
            </li>
        </ul>
        <figure
            v-for="(id, index) in revision.content.gallery_public_ids"
            :key="id"
        >
            <img
                :src="`/website/media/${id}/image`"
                :alt="`Saved gallery image ${index + 1}`"
                class="max-h-48 max-w-full rounded object-contain"
            />
            <figcaption class="text-xs">Gallery {{ index + 1 }}</figcaption>
        </figure>
        <dl class="space-y-3">
            <div v-if="revision.content.offer_text">
                <dt class="text-xs font-medium text-muted-foreground">
                    Offer text
                </dt>
                <dd>{{ revision.content.offer_text }}</dd>
                <dd class="text-xs text-muted-foreground">
                    Manual offer · display-approval reference:
                    {{ revision.content.offer_display_reference }}
                </dd>
            </div>
            <template
                v-for="key in [
                    'valid_from',
                    'valid_until',
                    'starts_on',
                    'ends_on',
                    'location_note',
                ]"
                :key="key"
            >
                <div v-if="revision.content[key]">
                    <dt class="text-xs font-medium text-muted-foreground">
                        {{ label(key) }}
                    </dt>
                    <dd>
                        {{
                            key === 'location_note'
                                ? revision.content[key]
                                : formatDate(String(revision.content[key]))
                        }}
                    </dd>
                </div>
            </template>
            <div v-if="type === 'faq'">
                <dt class="text-xs font-medium text-muted-foreground">
                    Linked service
                </dt>
                <dd>
                    {{ linkedService() }}
                </dd>
            </div>
            <div v-else>
                <dt class="text-xs font-medium text-muted-foreground">
                    Branches
                </dt>
                <dd>{{ branchNames() }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-muted-foreground">
                    Sort order
                </dt>
                <dd>{{ revision.content.sort_order }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium text-muted-foreground">
                    Include on website
                </dt>
                <dd>
                    {{
                        revision.content.include_on_website
                            ? 'Yes · draft intent only'
                            : 'No'
                    }}
                </dd>
            </div>
        </dl>
    </section>
</template>

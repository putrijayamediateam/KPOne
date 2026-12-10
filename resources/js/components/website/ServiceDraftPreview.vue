<script setup lang="ts">
import type { ServiceRevision } from '@/types/website-services';
const props = defineProps<{
    revision: ServiceRevision;
    category: boolean;
    branches?: { id: number; name: string }[];
    categories?: { publicId: string; title: string }[];
}>();
// Names, never internal ids; something the page does not list is named neutrally.
const branchNames = () =>
    props.revision.branchIds
        .map(
            (id) =>
                props.branches?.find((branch) => branch.id === id)?.name ??
                'Another branch',
        )
        .join(', ') || 'None';
const parentName = () => {
    const id = props.revision.content.parent_public_id;

    return id
        ? (props.categories?.find((item) => item.publicId === id)?.title ??
              'A category that is no longer listed')
        : 'None';
};
const label = (key: string) =>
    key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());
</script>
<template>
    <section
        class="min-w-0 space-y-4 rounded-2xl bg-card p-4 [overflow-wrap:anywhere] shadow-card sm:p-5 dark:ring-1 dark:ring-white/5"
        aria-label="Saved draft preview"
    >
        <h2 class="font-semibold">
            Saved draft preview · {{ revision.language.toUpperCase() }} ·
            revision {{ revision.number }}
        </h2>
        <p class="text-sm text-muted-foreground">
            Nothing is public yet. Exact saved draft; unsaved edits are not
            shown.
        </p>
        <img
            v-if="revision.content.cover_public_id"
            :src="`/website/media/${revision.content.cover_public_id}/image`"
            alt="Saved cover"
            class="max-h-64 max-w-full rounded object-contain"
        />
        <h3 class="text-xl font-semibold">
            {{ revision.content.name || 'Incomplete draft' }}
        </h3>
        <p>
            {{
                category
                    ? revision.content.short_description
                    : revision.content.short_summary
            }}
        </p>
        <template v-if="!category">
            <section
                v-for="(section, index) in revision.content
                    .description_sections"
                :key="index"
                class="space-y-2"
            >
                <h4 class="font-semibold">{{ section.heading }}</h4>
                <p>{{ section.body }}</p>
            </section>
            <template
                v-for="field in ['what_to_expect', 'suitable_for']"
                :key="field"
            >
                <div
                    v-if="
                        (
                            (revision.content[field] as string[] | undefined) ??
                            []
                        ).length
                    "
                >
                    <h4 class="font-semibold">{{ label(field) }}</h4>
                    <ul class="list-inside list-disc">
                        <li
                            v-for="(entry, index) in revision.content[
                                field
                            ] as string[]"
                            :key="index"
                        >
                            {{ entry }}
                        </li>
                    </ul>
                </div>
            </template>
            <p
                v-if="revision.content.price_text"
                class="rounded-xl bg-muted/50 p-3"
            >
                {{ revision.content.price_text
                }}<span class="mt-1 block text-xs"
                    >Manual price text · approval reference:
                    {{ revision.content.price_display_reference }}</span
                >
            </p>
            <div class="grid min-w-0 grid-cols-2 gap-2">
                <figure
                    v-for="(id, index) in revision.content.gallery_public_ids"
                    :key="id"
                >
                    <img
                        :src="`/website/media/${id}/image`"
                        :alt="`Saved gallery image ${index + 1}`"
                        class="h-28 w-full rounded object-contain"
                    />
                    <figcaption class="text-xs">
                        Gallery {{ index + 1 }}
                    </figcaption>
                </figure>
            </div>
            <!-- How a search result could read (title and description only; there is no public address). -->
            <div
                v-if="
                    revision.content.seo_title ||
                    revision.content.seo_description
                "
                class="rounded-xl bg-muted/50 p-3"
                aria-label="On search engines"
            >
                <p class="text-[12px] text-muted-foreground">
                    On search engines
                </p>
                <p class="text-[15px] text-link">
                    {{ revision.content.seo_title || revision.content.name }}
                </p>
                <p class="text-[13px] text-muted-foreground">
                    {{ revision.content.seo_description }}
                </p>
            </div>
        </template>
        <dl class="space-y-3">
            <div>
                <dt class="text-xs font-medium text-muted-foreground">
                    {{ category ? 'Parent category' : 'Category' }}
                </dt>
                <dd>{{ parentName() }}</dd>
            </div>
            <div v-if="!category">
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

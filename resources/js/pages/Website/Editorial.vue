<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { Switch } from '@/components/ui/switch';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import DraftList from '@/components/website/DraftList.vue';
import DraftTop from '@/components/website/DraftTop.vue';
import EditorialDraftPreview from '@/components/website/EditorialDraftPreview.vue';
import WebsiteReleasesButton from '@/components/website/WebsiteReleasesButton.vue';
import WebsiteSectionNav from '@/components/website/WebsiteSectionNav.vue';
import { formatDateTime } from '@/lib/presentation';
import type {
    EditorialContent,
    EditorialRevision,
    EditorialPage,
} from '@/types/website-editorial';
const props = defineProps<{ editorial: EditorialPage }>();
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Website drafts', href: '/clinic-management' }],
    },
});
const page = ref(props.editorial);
const faq = computed(() => page.value.type === 'faq');
const activity = computed(() => page.value.type === 'activity');
const title = computed(
    () =>
        ({ promotion: 'Promotions', activity: 'Activities', faq: 'FAQs' })[
            page.value.type
        ],
);
const singular = computed(
    () =>
        ({ promotion: 'promotion', activity: 'activity', faq: 'FAQ' })[
            page.value.type
        ],
);
const base = computed(
    () =>
        '/website/' +
        { promotion: 'promotions', activity: 'activities', faq: 'faqs' }[
            page.value.type
        ],
);
const language = ref<'en' | 'bm'>('en');
const blocked = ref(false);
const selected = ref<EditorialRevision | null>(null);
const values = () => ({
    expected_branch_id: page.value.branchId,
    lock_version: page.value.item?.lockVersion ?? 0,
    idempotency_key: crypto.randomUUID(),
    language: language.value,
    content: JSON.parse(
        JSON.stringify(page.value.drafts[language.value].content),
    ) as EditorialContent,
    branch_ids: [...page.value.drafts[language.value].branchIds],
});
const form = useForm(values());
const filters = useForm({
    search: page.value.filters.search ?? '',
    branch_id: page.value.filters.branch_id ?? '',
    archived: !!page.value.filters.archived,
});
const adopt = () => {
    form.defaults(values());
    form.reset();
    form.clearErrors();
    selected.value = null;
    blocked.value = false;
};
watch(
    () => props.editorial,
    (value) => {
        page.value = value;
        adopt();
    },
);
const changeLanguage = (value: 'en' | 'bm') => {
    if (!form.isDirty && !form.processing) {
        language.value = value;
        adopt();
    }
};
const save = () => {
    if (!blocked.value && page.value.canManage && !page.value.item?.archived) {
        form.post(
            page.value.item
                ? `${base.value}/${page.value.item.publicId}`
                : base.value,
            {
                preserveScroll: true,
                onSuccess: async () => {
                    await nextTick();
                    adopt();
                },
            },
        );
    }
};
const archive = () => {
    if (!blocked.value && page.value.canManage && page.value.item) {
        form.post(
            `${base.value}/${page.value.item.publicId}/${page.value.item.archived ? 'unarchive' : 'archive'}`,
            {
                onSuccess: async () => {
                    await nextTick();
                    adopt();
                },
            },
        );
    }
};
const preview = computed(
    () => selected.value ?? page.value.drafts[language.value],
);
const label = (key: string) =>
    key === 'branch_ids'
        ? 'Branches'
        : key === 'seo_title'
          ? 'SEO title'
          : key === 'seo_description'
            ? 'SEO description'
            : key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());
const sections = computed(() => form.content.description_sections ?? []);
const galleryCandidate = ref('');
const addGallery = () => {
    if (
        galleryCandidate.value &&
        (form.content.gallery_public_ids ?? []).length < 12 &&
        !(form.content.gallery_public_ids ?? []).includes(
            galleryCandidate.value,
        )
    ) {
        form.content.gallery_public_ids?.push(galleryCandidate.value);
        galleryCandidate.value = '';
    }
};
const moveGallery = (index: number, delta: number) => {
    const target = index + delta;

    if (
        target >= 0 &&
        target < (form.content.gallery_public_ids ?? []).length
    ) {
        const gallery = [...(form.content.gallery_public_ids ?? [])];
        [gallery[index], gallery[target]] = [gallery[target], gallery[index]];
        form.content.gallery_public_ids = gallery;
    }
};
const assetName = (id: string) => {
    const asset = page.value.assets.find((a) => a.public_id === id);

    return asset
        ? language.value === 'en'
            ? asset.alt_en
            : asset.alt_bm
        : 'Previously selected asset (unavailable for a new attachment)';
};
const stop = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        selected.value = null;
        form.content = {} as EditorialContent;
        form.branch_ids = [];
        galleryCandidate.value = '';
        form.idempotency_key = crypto.randomUUID();
        filters.reset();
        filters.branch_id = '';
        page.value = {
            ...page.value,
            item: null,
            items: [],
            history: [],
            linkedServices: [],
            branches: [],
            assets: [],
            drafts: {} as EditorialPage['drafts'],
        };
    }
});
onUnmounted(stop);
// Page review (owner pick C, 8 Dec 2026): filters apply as they change; the search waits for a pause in typing.
const applyFilters = () => {
    if (!blocked.value) {
        filters.get(base.value, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }
};
let searchTimer: ReturnType<typeof setTimeout> | undefined;
watch(() => [filters.branch_id, filters.archived], applyFilters);
watch(
    () => filters.search,
    () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(applyFilters, 350);
    },
);
onUnmounted(() => clearTimeout(searchTimer));
const languageName = { en: 'English', bm: 'Bahasa Melayu' } as const;
// The title follows the language being edited, not the item's first language.
const draftTitle = computed(() => {
    const content = page.value.drafts?.[language.value]?.content;

    return (
        String(content?.title ?? content?.question ?? '') ||
        page.value.item?.title ||
        `New ${singular.value} draft`
    );
});
const summary = computed(() => {
    const missing = page.value.drafts?.[language.value]?.missing ?? [];

    return missing.length
        ? `${languageName[language.value]} needs: ${missing.map(label).join(', ')}`
        : `${languageName[language.value]} is complete`;
});
const section = ref('words');
const sectionTabs = computed(() => [
    { value: 'words', label: 'Words' },
    ...(page.value.dateFields.length || page.value.type === 'promotion'
        ? [
              {
                  value: 'dates',
                  label:
                      page.value.type === 'promotion'
                          ? 'Dates and terms'
                          : 'Dates',
              },
          ]
        : []),
    { value: 'where', label: 'Where it shows' },
]);
const showHelp = ref(false);
const helpTab = ref('preview');
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-full border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
const areaClass =
    'mt-1 w-full min-w-0 rounded-2xl border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
</script>
<template>
    <Head :title="page.editing ? draftTitle : title" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <!-- Website hub (owner, 8 Dec 2026): one header for every content page; the pills name the page. -->
        <PageHeader title="Website drafts">
            <template #back>
                <BackLink
                    :href="page.editing ? base : '/clinic-management'"
                    :label="page.editing ? title : 'Clinic Management'"
                />
            </template>
            <template v-if="!blocked" #actions>
                <WebsiteReleasesButton />
            </template>
        </PageHeader>
        <WebsiteSectionNav
            :current="
                {
                    promotion: 'promotions',
                    activity: 'activities',
                    faq: 'faqs',
                }[page.type]
            "
        />
        <p
            v-if="page.sharedReferencesDiverge"
            role="alert"
            class="rounded-2xl bg-warning-wash p-4 text-sm text-warning"
        >
            Legacy language references differ. The next save will append
            revisions that converge both languages onto the saved language’s
            shared choices, keeping the other language’s text unchanged.
        </p>
        <p
            v-if="page.danglingServiceLink"
            role="alert"
            class="rounded-2xl bg-warning-wash p-4 text-sm text-warning"
        >
            This FAQ links to an inactive or unavailable service. Clear or
            change its link and save; both languages will be updated together.
        </p>
        <p v-if="blocked" role="status" :class="cardClass">
            Branch changed. Loaded drafts, service link, branch and gallery
            selections and history cleared. Reload to continue.
        </p>
        <template v-else>
            <div
                class="flex min-w-0 flex-col gap-4"
                data-test="editorial-columns"
            >
                <DraftList
                    v-if="!page.editing"
                    :data="page"
                    :base="base"
                    :title="title"
                    :singular="singular"
                    verb="Add"
                    :filters="filters"
                />
                <!-- Editing: the blue card and the form in the middle. -->
                <div
                    v-if="page.editing"
                    class="min-w-0 space-y-4 max-lg:order-1"
                >
                    <DraftTop
                        :title="draftTitle"
                        :drafts="page.drafts"
                        :summary="summary"
                        :language="language"
                        form-id="website-editorial-form"
                        :can-save="page.canManage && !page.item?.archived"
                        :busy="form.processing"
                        :back="base"
                        :back-label="title"
                        @preview="
                            helpTab = 'preview';
                            showHelp = true;
                        "
                    />
                    <p
                        v-if="!page.canManage"
                        class="rounded-2xl bg-muted/60 p-3 text-sm"
                    >
                        View only. No save or archive controls.
                    </p>
                    <p
                        v-if="page.item?.archived"
                        class="rounded-2xl bg-muted/60 p-3 text-sm"
                    >
                        Archived. Revisions are retained. Unarchive before
                        editing.
                    </p>
                    <div
                        v-if="Object.keys(form.errors).length"
                        role="alert"
                        class="rounded-2xl bg-destructive/10 p-3 text-sm text-destructive"
                    >
                        <p v-for="(error, key) in form.errors" :key="key">
                            {{ error }}
                        </p>
                    </div>
                    <form
                        id="website-editorial-form"
                        :class="[cardClass, 'space-y-4']"
                        @submit.prevent="save"
                    >
                        <div
                            class="flex min-w-0 flex-wrap items-center justify-between gap-3"
                        >
                            <div
                                class="relative flex w-full min-w-0 gap-0.5 rounded-full bg-muted p-[3px] sm:inline-flex sm:w-auto"
                                role="group"
                                aria-label="Draft language"
                            >
                                <SlidingPill />
                                <button
                                    v-for="lang in ['en', 'bm'] as const"
                                    :key="lang"
                                    type="button"
                                    class="inline-flex min-h-11 min-w-0 flex-1 items-center justify-center rounded-full px-4 text-[13.5px] font-medium whitespace-nowrap disabled:opacity-60 sm:flex-none lg:min-h-9"
                                    :class="
                                        language === lang
                                            ? 'bg-card text-foreground shadow-card'
                                            : 'text-muted-foreground hover:text-foreground'
                                    "
                                    :aria-pressed="language === lang"
                                    :disabled="form.isDirty || form.processing"
                                    @click="changeLanguage(lang)"
                                >
                                    {{
                                        lang === 'en'
                                            ? 'English (EN)'
                                            : 'Bahasa Melayu (BM)'
                                    }}
                                </button>
                            </div>
                            <OperationalTabs
                                v-model="section"
                                :tabs="sectionTabs"
                                label="Draft sections"
                                variant="pill"
                            />
                        </div>
                        <p
                            v-if="form.isDirty"
                            class="text-sm text-muted-foreground"
                        >
                            Save or reload before changing language. Preview
                            shows the saved revision.
                        </p>
                        <fieldset
                            :disabled="
                                !page.canManage ||
                                form.processing ||
                                page.item?.archived
                            "
                            class="min-w-0"
                        >
                            <legend class="sr-only">
                                {{ language.toUpperCase() }} draft fields
                            </legend>
                            <div v-show="section === 'words'" class="space-y-4">
                                <label
                                    v-for="(limit, key) in page.textLimits"
                                    :key="key"
                                    class="block text-sm"
                                >
                                    <span
                                        >{{ label(key)
                                        }}<span
                                            class="ml-2 text-xs font-normal text-muted-foreground tabular-nums"
                                            >{{
                                                String(form.content[key] ?? '')
                                                    .length
                                            }}/{{ limit }}</span
                                        ></span
                                    ><textarea
                                        v-if="
                                            key === 'short_summary' ||
                                            key === 'answer'
                                        "
                                        :name="key"
                                        :value="String(form.content[key] ?? '')"
                                        :maxlength="limit"
                                        rows="3"
                                        :class="areaClass"
                                        @input="
                                            form.content[key] = (
                                                $event.target as HTMLTextAreaElement
                                            ).value
                                        " /><input
                                        v-else
                                        :name="key"
                                        :value="String(form.content[key] ?? '')"
                                        :maxlength="limit"
                                        :class="inputClass"
                                        @input="
                                            form.content[key] = (
                                                $event.target as HTMLInputElement
                                            ).value
                                        "
                                /></label>
                                <label v-if="faq" class="block text-sm"
                                    ><span
                                        >Linked service (optional,
                                        item-wide)</span
                                    >
                                    <select
                                        v-model="
                                            form.content
                                                .linked_service_public_id
                                        "
                                        :class="inputClass"
                                    >
                                        <option :value="null">
                                            No linked service
                                        </option>
                                        <option
                                            v-if="
                                                form.content
                                                    .linked_service_public_id &&
                                                !page.linkedServices.some(
                                                    (s) =>
                                                        s.publicId ===
                                                        form.content
                                                            .linked_service_public_id,
                                                )
                                            "
                                            :value="
                                                form.content
                                                    .linked_service_public_id
                                            "
                                        >
                                            Previously linked service (inactive;
                                            clear before saving)
                                        </option>
                                        <option
                                            v-for="item in page.linkedServices"
                                            :key="item.publicId"
                                            :value="item.publicId"
                                        >
                                            {{ item.title }}
                                        </option>
                                    </select>
                                </label>
                                <fieldset v-if="!faq" class="min-w-0 space-y-3">
                                    <legend class="mb-2 text-sm font-medium">
                                        {{
                                            activity ? 'Description' : 'Details'
                                        }}
                                        sections (up to 6)
                                    </legend>
                                    <div
                                        v-for="(item, index) in sections"
                                        :key="index"
                                        class="min-w-0 space-y-3 rounded-2xl bg-muted/50 p-3"
                                    >
                                        <label class="block text-sm"
                                            ><span>Heading {{ index + 1 }}</span
                                            ><input
                                                v-model="item.heading"
                                                maxlength="100"
                                                :class="inputClass" /></label
                                        ><label class="block text-sm"
                                            ><span>Body {{ index + 1 }}</span
                                            ><textarea
                                                v-model="item.body"
                                                maxlength="1500"
                                                rows="5"
                                                :class="areaClass"
                                            />
                                        </label>
                                        <Button
                                            type="button"
                                            variant="outline"
                                            class="rounded-full"
                                            @click="
                                                form.content.description_sections?.splice(
                                                    index,
                                                    1,
                                                )
                                            "
                                            >Remove section</Button
                                        >
                                    </div>
                                    <button
                                        type="button"
                                        class="flex min-h-12 w-full items-center justify-center gap-2 rounded-2xl border border-dashed border-input text-sm text-muted-foreground hover:bg-muted disabled:opacity-60"
                                        :disabled="sections.length >= 6"
                                        @click="
                                            form.content.description_sections?.push(
                                                {
                                                    heading: '',
                                                    body: '',
                                                },
                                            )
                                        "
                                    >
                                        <Plus
                                            class="size-4"
                                            aria-hidden="true"
                                        />Add description section
                                    </button>
                                </fieldset>
                            </div>
                            <div v-show="section === 'dates'" class="space-y-4">
                                <p
                                    v-if="page.dateFields.length"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    Dates are typed local calendar dates ({{
                                        page.timezone
                                    }}). They are not attendance times and
                                    trigger nothing.
                                </p>
                                <div class="grid min-w-0 gap-4 sm:grid-cols-2">
                                    <label
                                        v-for="key in page.dateFields"
                                        :key="key"
                                        class="block text-sm"
                                    >
                                        <span>{{ label(key) }}</span
                                        ><DateField
                                            :model-value="
                                                String(form.content[key] ?? '')
                                            "
                                            @update:model-value="
                                                form.content[key] = $event
                                            "
                                    /></label>
                                </div>
                                <fieldset
                                    v-if="page.type === 'promotion'"
                                    class="min-w-0 space-y-2"
                                >
                                    <legend class="mb-2 text-sm font-medium">
                                        Terms (up to 8, max 200 each)
                                    </legend>
                                    <div
                                        v-for="(_, index) in form.content.terms"
                                        :key="index"
                                        class="flex min-w-0 flex-wrap gap-2 sm:flex-nowrap"
                                    >
                                        <input
                                            v-model="form.content.terms![index]"
                                            :aria-label="`Term ${index + 1}`"
                                            maxlength="200"
                                            :class="[inputClass, 'mt-0']"
                                        />
                                        <Button
                                            type="button"
                                            variant="outline"
                                            class="rounded-full"
                                            @click="
                                                form.content.terms?.splice(
                                                    index,
                                                    1,
                                                )
                                            "
                                            >Remove term</Button
                                        >
                                    </div>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        class="rounded-full"
                                        :disabled="
                                            (form.content.terms ?? []).length >=
                                            8
                                        "
                                        @click="form.content.terms?.push('')"
                                        >Add term</Button
                                    >
                                </fieldset>
                            </div>
                            <div v-show="section === 'where'" class="space-y-4">
                                <fieldset v-if="!faq" class="space-y-2">
                                    <legend class="mb-2 text-sm font-medium">
                                        Branch availability (one or more for
                                        completeness)
                                    </legend>
                                    <div class="flex flex-wrap gap-2">
                                        <label
                                            v-for="branch in page.branches"
                                            :key="branch.id"
                                            class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full px-4 text-sm lg:min-h-9"
                                            :class="
                                                form.branch_ids.includes(
                                                    branch.id,
                                                )
                                                    ? 'bg-primary/10 text-link'
                                                    : 'bg-muted text-foreground'
                                            "
                                            ><input
                                                v-model="form.branch_ids"
                                                type="checkbox"
                                                :value="branch.id"
                                                class="accent-primary"
                                            />{{ branch.name }}</label
                                        >
                                    </div>
                                </fieldset>
                                <label
                                    v-if="!faq && page.canSelectMedia"
                                    class="block text-sm"
                                    ><span>Cover image (optional)</span
                                    ><select
                                        v-model="form.content.cover_public_id"
                                        :class="inputClass"
                                    >
                                        <option :value="null">No cover</option>
                                        <option
                                            v-if="
                                                form.content.cover_public_id &&
                                                !page.assets.some(
                                                    (a) =>
                                                        a.public_id ===
                                                        form.content
                                                            .cover_public_id,
                                                )
                                            "
                                            :value="
                                                form.content.cover_public_id
                                            "
                                        >
                                            Previously selected asset
                                            (unavailable; select No cover to
                                            remove)
                                        </option>
                                        <option
                                            v-for="asset in page.assets"
                                            :key="asset.public_id"
                                            :value="asset.public_id"
                                        >
                                            {{
                                                language === 'en'
                                                    ? asset.alt_en
                                                    : asset.alt_bm
                                            }}
                                        </option>
                                    </select></label
                                >
                                <fieldset
                                    v-if="activity && page.canSelectMedia"
                                    class="min-w-0 space-y-2"
                                >
                                    <legend class="mb-2 text-sm font-medium">
                                        Gallery (up to 12, saved in this order)
                                    </legend>
                                    <div
                                        class="flex min-w-0 flex-wrap items-end gap-2"
                                    >
                                        <label
                                            class="min-w-0 flex-1 basis-56 text-sm"
                                            ><span>Choose gallery image</span
                                            ><select
                                                v-model="galleryCandidate"
                                                :class="inputClass"
                                            >
                                                <option value="">
                                                    Select active media
                                                </option>
                                                <option
                                                    v-for="asset in page.assets"
                                                    :key="asset.public_id"
                                                    :value="asset.public_id"
                                                >
                                                    {{
                                                        language === 'en'
                                                            ? asset.alt_en
                                                            : asset.alt_bm
                                                    }}
                                                </option>
                                            </select></label
                                        ><Button
                                            type="button"
                                            variant="outline"
                                            class="rounded-full"
                                            :disabled="
                                                !galleryCandidate ||
                                                (
                                                    form.content
                                                        .gallery_public_ids ??
                                                    []
                                                ).length >= 12
                                            "
                                            @click="addGallery"
                                            >Add gallery image</Button
                                        >
                                    </div>
                                    <div
                                        v-for="(id, index) in form.content
                                            .gallery_public_ids"
                                        :key="id"
                                        class="flex min-w-0 flex-wrap items-center justify-between gap-2 rounded-2xl bg-muted/50 p-3"
                                    >
                                        <p class="text-sm">
                                            {{ index + 1 }}. {{ assetName(id) }}
                                        </p>
                                        <div class="flex flex-wrap gap-2">
                                            <Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                class="rounded-full"
                                                :disabled="index === 0"
                                                @click="moveGallery(index, -1)"
                                                >Move up</Button
                                            ><Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                class="rounded-full"
                                                :disabled="
                                                    index ===
                                                    (
                                                        form.content
                                                            .gallery_public_ids ??
                                                        []
                                                    ).length -
                                                        1
                                                "
                                                @click="moveGallery(index, 1)"
                                                >Move down</Button
                                            ><Button
                                                type="button"
                                                variant="outline"
                                                size="sm"
                                                class="rounded-full"
                                                @click="
                                                    form.content.gallery_public_ids?.splice(
                                                        index,
                                                        1,
                                                    )
                                                "
                                                >Remove image</Button
                                            >
                                        </div>
                                    </div>
                                </fieldset>
                                <Link
                                    v-if="!faq && page.canSelectMedia"
                                    href="/website/media"
                                    class="inline-block text-sm text-link underline-offset-4 hover:underline"
                                    >Open media library · uploads stay
                                    there</Link
                                >
                                <label class="block max-w-xs text-sm"
                                    ><span
                                        >Order on the website (lower shows
                                        first)</span
                                    ><input
                                        v-model.number="form.content.sort_order"
                                        type="number"
                                        min="-100000"
                                        max="100000"
                                        :class="inputClass"
                                /></label>
                                <div
                                    class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-2xl bg-muted/50 p-3"
                                >
                                    <span class="text-sm"
                                        >Include in the next release
                                        <span
                                            class="block text-[12.5px] text-muted-foreground"
                                            >Draft intent only. Nothing is
                                            published from here.</span
                                        ></span
                                    >
                                    <Switch
                                        :model-value="
                                            !!form.content.include_on_website
                                        "
                                        label="Include in the next release"
                                        @update:model-value="
                                            form.content.include_on_website =
                                                $event
                                        "
                                    />
                                </div>
                            </div>
                        </fieldset>
                    </form>
                </div>

                <HrFormDialog
                    v-if="page.editing"
                    v-model:open="showHelp"
                    title="Preview and history"
                    :hero="{
                        label: 'Draft',
                        value: draftTitle,
                        detail: `${languageName[preview.language as 'en' | 'bm']} · Revision ${preview.number}`,
                    }"
                >
                    <OperationalTabs
                        v-model="helpTab"
                        class="w-fit max-w-full"
                        :tabs="[
                            { value: 'preview', label: 'Preview' },
                            { value: 'history', label: 'History' },
                            { value: 'rules', label: 'Content rules' },
                        ]"
                        label="Preview and history"
                        variant="pill"
                    />
                    <div v-show="helpTab === 'preview'" class="draft-preview">
                        <EditorialDraftPreview
                            :revision="preview"
                            :type="page.type"
                            :branches="page.branches"
                            :services="page.linkedServices"
                        />
                    </div>
                    <div v-show="helpTab === 'history'">
                        <section :class="['space-y-3']">
                            <ol
                                class="space-y-1 border-l-2 border-primary/60 pl-3"
                            >
                                <li
                                    v-for="revision in page.history"
                                    :key="revision.id ?? 0"
                                >
                                    <button
                                        type="button"
                                        class="block w-full rounded-xl px-2 py-1.5 text-left text-sm"
                                        :class="
                                            selected?.id === revision.id
                                                ? 'row-chosen pl-4 font-semibold'
                                                : 'hover:bg-muted'
                                        "
                                        @click="
                                            selected = revision;
                                            helpTab = 'preview';
                                        "
                                    >
                                        {{ languageName[revision.language] }}
                                        revision
                                        {{ revision.number }}
                                        <span
                                            class="block text-[12.5px] text-muted-foreground"
                                            >{{
                                                formatDateTime(
                                                    revision.createdAt,
                                                )
                                            }}</span
                                        >
                                    </button>
                                </li>
                            </ol>
                            <Button
                                v-if="selected"
                                variant="outline"
                                class="rounded-full"
                                @click="selected = null"
                                >Show current saved draft</Button
                            >
                            <nav
                                v-if="page.historyPages > 1"
                                class="flex flex-wrap gap-3 text-sm"
                            >
                                <Link
                                    v-if="page.historyPage > 1"
                                    :href="`${base}/${page.item?.publicId}`"
                                    :data="{
                                        history_page: page.historyPage - 1,
                                    }"
                                    class="text-link"
                                    >Previous revisions</Link
                                ><span
                                    >{{ page.historyPage }} /
                                    {{ page.historyPages }}</span
                                ><Link
                                    v-if="page.historyPage < page.historyPages"
                                    :href="`${base}/${page.item?.publicId}`"
                                    :data="{
                                        history_page: page.historyPage + 1,
                                    }"
                                    class="text-link"
                                    >Next revisions</Link
                                >
                            </nav>
                        </section>
                    </div>
                    <p v-if="helpTab === 'rules'" class="text-[13.5px]">
                        Dates and offer text are typed by hand and start
                        nothing. Do not include patient data, testimonials that
                        name patients, guaranteed results or discount codes.
                        Plain text only. Nothing is public from here.
                    </p>
                    <template v-if="page.item && page.canManage" #more
                        ><button
                            type="button"
                            class="text-[13px] font-semibold disabled:opacity-50"
                            :class="
                                page.item.archived
                                    ? 'text-link'
                                    : 'text-destructive'
                            "
                            :disabled="form.processing || form.isDirty"
                            @click="
                                archive();
                                showHelp = false;
                            "
                        >
                            {{
                                page.item.archived
                                    ? 'Restore'
                                    : `Archive this ${singular}`
                            }}
                        </button></template
                    >
                    <template #foot
                        ><Button
                            type="button"
                            variant="outline"
                            class="rounded-full"
                            @click="showHelp = false"
                            >Close</Button
                        ></template
                    >
                </HrFormDialog>
            </div>
        </template>
    </main>
</template>

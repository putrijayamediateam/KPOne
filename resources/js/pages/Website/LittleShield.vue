<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Plus, X } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { Switch } from '@/components/ui/switch';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import DraftTop from '@/components/website/DraftTop.vue';
import LittleShieldDraftPreview from '@/components/website/LittleShieldDraftPreview.vue';
import WebsiteReleasesButton from '@/components/website/WebsiteReleasesButton.vue';
import WebsiteSectionNav from '@/components/website/WebsiteSectionNav.vue';
import { formatDateTime } from '@/lib/presentation';
import type {
    LittlePage,
    LittleContent,
    LittleRevision,
} from '@/types/website-little-shield';
const props = defineProps<{ littleShield: LittlePage }>();
defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Little Shield Programme',
                href: '/website/little-shield',
            },
        ],
    },
});
const page = ref(props.littleShield);
const language = ref<'en' | 'bm'>('en');
const blocked = ref(false);
const selected = ref<LittleRevision | null>(null);
const galleryCandidate = ref('');
const values = () => ({
    expected_branch_id: page.value.branchId,
    item_public_id: page.value.item?.publicId ?? null,
    lock_version: page.value.item?.lockVersion ?? 0,
    idempotency_key: crypto.randomUUID(),
    language: language.value,
    content: JSON.parse(
        JSON.stringify(page.value.drafts[language.value].content),
    ) as LittleContent,
    branch_ids: [...page.value.drafts[language.value].branchIds],
});
const form = useForm(values());
const adopt = () => {
    form.defaults(values());
    form.reset();
    form.clearErrors();
    selected.value = null;
    galleryCandidate.value = '';
    blocked.value = false;
};
watch(
    () => props.littleShield,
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
    if (!blocked.value && page.value.canManage) {
        form.post('/website/little-shield', {
            preserveScroll: true,
            onSuccess: async () => {
                await nextTick();
                adopt();
            },
        });
    }
};
const preview = computed(
    () => selected.value ?? page.value.drafts[language.value],
);
// Page 134 layout C (owner, 8 Dec 2026): plain names, one section at a time.
const names: Record<string, string> = {
    branch_ids: 'Coverage branches',
    title: 'Title',
    tagline: 'Tagline',
    introduction: 'Introduction',
    partnership_introduction: 'Partnership introduction',
    how_to_take_part: 'How to take part (text only)',
    overview_paragraphs: 'Overview paragraphs',
    medical_safeguards: 'Medical safeguards',
    programme_pillars: 'Programme pillars',
    programme_flow_steps: 'Programme steps',
    partner_types: 'Partner types',
};
const label = (key: string) =>
    names[key] ??
    key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());
const entryName: Record<string, string> = {
    overview_paragraphs: 'paragraph',
    medical_safeguards: 'safeguard',
    programme_pillars: 'pillar',
    programme_flow_steps: 'step',
    partner_types: 'partner type',
};
const sectionOf: Record<string, string> = {
    title: 'intro',
    tagline: 'intro',
    introduction: 'intro',
    overview_paragraphs: 'intro',
    programme_pillars: 'programme',
    programme_flow_steps: 'programme',
    medical_safeguards: 'programme',
    partnership_introduction: 'partners',
    partner_types: 'partners',
    how_to_take_part: 'partners',
};
const sectionTabs = [
    { value: 'intro', label: 'Introduction' },
    { value: 'programme', label: 'Programme' },
    { value: 'partners', label: 'Partners' },
    { value: 'photos', label: 'Photos' },
    { value: 'where', label: 'Where it shows' },
];
const section = ref('intro');
const showHelp = ref(false);
const helpTab = ref('preview');
const languageName = { en: 'English', bm: 'Bahasa Melayu' } as const;
const summary = computed(() => {
    const missing = page.value.drafts[language.value]?.missing ?? [];

    return missing.length
        ? `${languageName[language.value]} needs: ${missing.map(label).join(', ')}`
        : `${languageName[language.value]} is complete`;
});
const move = <T,>(entries: T[], index: number, delta: number) => {
    const target = index + delta;

    if (target >= 0 && target < entries.length) {
        [entries[index], entries[target]] = [entries[target], entries[index]];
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
const addPoster = () => {
    if (
        galleryCandidate.value &&
        form.content.gallery_public_ids.length < 8 &&
        !form.content.gallery_public_ids.includes(galleryCandidate.value)
    ) {
        form.content.gallery_public_ids.push(galleryCandidate.value);
        galleryCandidate.value = '';
    }
};
const stop = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        selected.value = null;
        galleryCandidate.value = '';
        form.content = {} as LittleContent;
        form.branch_ids = [];
        form.item_public_id = null;
        form.idempotency_key = crypto.randomUUID();
        page.value = {
            ...page.value,
            item: null,
            history: [],
            branches: [],
            assets: [],
            drafts: {} as LittlePage['drafts'],
        };
    }
});
onUnmounted(stop);
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-full border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
const areaClass =
    'mt-1 w-full min-w-0 rounded-2xl border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const iconClass =
    'inline-flex size-11 items-center justify-center rounded-full border border-input text-muted-foreground hover:bg-muted hover:text-foreground disabled:opacity-40 lg:size-8';
</script>
<template>
    <Head title="Little Shield Programme" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <PageHeader title="Website drafts">
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <template v-if="!blocked" #actions>
                <WebsiteReleasesButton />
            </template>
        </PageHeader>
        <WebsiteSectionNav current="shield" />
        <section
            v-if="blocked"
            role="status"
            :class="[cardClass, 'space-y-3 text-sm']"
        >
            <p>
                Branch changed. Loaded drafts, coverage and poster selections
                and history cleared. Reload to continue.
            </p>
            <Button
                type="button"
                variant="outline"
                class="rounded-full"
                @click="
                    router.get(
                        '/website/little-shield',
                        {},
                        { preserveState: false },
                    )
                "
                >Reload saved drafts</Button
            >
        </section>
        <div class="flex min-w-0 flex-col gap-4" data-test="shield-columns">
            <div class="min-w-0 space-y-4">
                <DraftTop
                    :title="form.content.title || 'Little Shield Programme'"
                    :drafts="page.drafts"
                    :summary="summary"
                    :language="language"
                    form-id="website-shield-form"
                    :can-save="page.canManage"
                    :busy="form.processing"
                    @preview="
                        helpTab = 'preview';
                        showHelp = true;
                    "
                />
                <p
                    v-if="!page.item"
                    class="rounded-2xl bg-muted/60 p-3 text-sm"
                >
                    No saved Little Shield page yet. The organisation's single
                    page is created on its first save. Incomplete private drafts
                    may be saved.
                </p>
                <p
                    v-if="!page.canManage"
                    class="rounded-2xl bg-muted/60 p-3 text-sm"
                >
                    Read-only · you can review saved drafts and history.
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
                    id="website-shield-form"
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
                            <!-- prettier-ignore-attribute :variant -->
                            <Button
                                v-for="lang in ['en', 'bm'] as const"
                                :key="lang"
                                type="button"
                                class="min-h-11 min-w-0 flex-1 rounded-full px-4 text-[13.5px] sm:flex-none lg:min-h-9"
                                :variant="language === lang ? 'outline' : 'ghost'"
                                :class="
                                    language === lang
                                        ? 'border-transparent bg-card shadow-card'
                                        : 'text-muted-foreground'
                                "
                                :disabled="form.isDirty || form.processing"
                                :aria-pressed="language === lang"
                                @click="changeLanguage(lang)"
                                >{{
                                    lang === 'en'
                                        ? 'English (EN)'
                                        : 'Bahasa Melayu (BM)'
                                }}</Button
                            >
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
                        Save or reload before changing language. Preview shows
                        the saved revision.
                    </p>
                    <fieldset
                        :disabled="!page.canManage || form.processing"
                        class="min-w-0 space-y-5"
                    >
                        <legend class="sr-only">
                            {{ language.toUpperCase() }} draft fields
                        </legend>
                        <label
                            v-for="(limit, key) in page.textLimits"
                            v-show="sectionOf[key] === section"
                            :key="key"
                            class="block text-sm"
                            ><span class="kp-count"
                                >{{ label(key)
                                }}<span
                                    class="ml-2 text-xs font-normal text-muted-foreground tabular-nums"
                                    >{{ (form.content[key] ?? '').length }}/{{
                                        limit
                                    }}</span
                                ></span
                            ><input
                                v-if="key === 'title'"
                                v-model="form.content[key]"
                                type="text"
                                :maxlength="limit"
                                :class="inputClass"
                            /><textarea
                                v-else
                                v-model="form.content[key]"
                                :maxlength="limit"
                                :class="areaClass"
                                :rows="key === 'tagline' ? 2 : 3"
                            />
                        </label>
                        <fieldset
                            v-for="(limits, key) in page.cardLimits"
                            v-show="sectionOf[key] === section"
                            :key="key"
                            class="min-w-0 space-y-2"
                        >
                            <legend class="mb-1 text-sm font-medium">
                                {{ label(key) }}
                                <span class="font-normal text-muted-foreground"
                                    >· {{ form.content[key].length }} of
                                    {{ limits[0] }}</span
                                >
                            </legend>
                            <div
                                v-for="(card, index) in form.content[key]"
                                :key="index"
                                class="min-w-0 space-y-2 rounded-2xl bg-muted/50 p-3"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <span
                                        class="text-[12.5px] font-medium text-muted-foreground first-letter:uppercase"
                                        >{{ entryName[key] }}
                                        {{ index + 1 }}</span
                                    >
                                    <span class="flex gap-1.5">
                                        <button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Move ${entryName[key]} ${index + 1} up`"
                                            :disabled="index === 0"
                                            @click="
                                                move(
                                                    form.content[key],
                                                    index,
                                                    -1,
                                                )
                                            "
                                        >
                                            <ArrowUp
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Move up</span
                                            ></button
                                        ><button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Move ${entryName[key]} ${index + 1} down`"
                                            :disabled="
                                                index ===
                                                form.content[key].length - 1
                                            "
                                            @click="
                                                move(
                                                    form.content[key],
                                                    index,
                                                    1,
                                                )
                                            "
                                        >
                                            <ArrowDown
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Move down</span
                                            ></button
                                        ><button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Remove ${entryName[key]} ${index + 1}`"
                                            @click="
                                                form.content[key].splice(
                                                    index,
                                                    1,
                                                )
                                            "
                                        >
                                            <X
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Remove</span
                                            >
                                        </button>
                                    </span>
                                </div>
                                <label class="block text-sm"
                                    ><span class="kp-count"
                                        >Title<span
                                            class="ml-2 text-xs font-normal text-muted-foreground tabular-nums"
                                            >{{ card.title.length }}/{{
                                                limits[1]
                                            }}</span
                                        ></span
                                    ><input
                                        v-model="card.title"
                                        :maxlength="limits[1]"
                                        :class="inputClass"
                                /></label>
                                <label class="block text-sm"
                                    ><span class="kp-count"
                                        >Description<span
                                            class="ml-2 text-xs font-normal text-muted-foreground tabular-nums"
                                            >{{ card.description.length }}/{{
                                                limits[2]
                                            }}</span
                                        ></span
                                    ><textarea
                                        v-model="card.description"
                                        :maxlength="limits[2]"
                                        :class="areaClass"
                                        rows="3"
                                    />
                                </label>
                            </div>
                            <button
                                v-if="form.content[key].length < limits[0]"
                                type="button"
                                class="flex min-h-11 w-full items-center justify-center gap-1.5 rounded-2xl border border-dashed border-input text-sm text-muted-foreground hover:text-foreground lg:min-h-9"
                                @click="
                                    form.content[key].push({
                                        title: '',
                                        description: '',
                                    })
                                "
                            >
                                <Plus class="size-4" aria-hidden="true" />Add
                                {{ entryName[key] }}
                            </button>
                        </fieldset>
                        <fieldset
                            v-for="(limits, key) in page.listLimits"
                            v-show="sectionOf[key] === section"
                            :key="key"
                            class="min-w-0 space-y-2"
                        >
                            <legend class="mb-1 text-sm font-medium">
                                {{ label(key) }}
                                <span class="font-normal text-muted-foreground"
                                    >· {{ form.content[key].length }} of
                                    {{ limits[0] }}</span
                                >
                            </legend>
                            <div
                                v-for="(_, index) in form.content[key]"
                                :key="index"
                                class="min-w-0 space-y-2 rounded-2xl bg-muted/50 p-3"
                            >
                                <div
                                    class="flex flex-wrap items-center justify-between gap-2"
                                >
                                    <span
                                        class="text-[12.5px] font-medium text-muted-foreground first-letter:uppercase"
                                        >{{ entryName[key] }} {{ index + 1 }}
                                        <span class="font-normal tabular-nums"
                                            >·
                                            {{
                                                form.content[key][index].length
                                            }}/{{ limits[1] }}</span
                                        ></span
                                    >
                                    <span class="flex gap-1.5">
                                        <button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Move ${entryName[key]} ${index + 1} up`"
                                            :disabled="index === 0"
                                            @click="
                                                move(
                                                    form.content[key],
                                                    index,
                                                    -1,
                                                )
                                            "
                                        >
                                            <ArrowUp
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Move up</span
                                            ></button
                                        ><button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Move ${entryName[key]} ${index + 1} down`"
                                            :disabled="
                                                index ===
                                                form.content[key].length - 1
                                            "
                                            @click="
                                                move(
                                                    form.content[key],
                                                    index,
                                                    1,
                                                )
                                            "
                                        >
                                            <ArrowDown
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Move down</span
                                            ></button
                                        ><button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Remove ${entryName[key]} ${index + 1}`"
                                            @click="
                                                form.content[key].splice(
                                                    index,
                                                    1,
                                                )
                                            "
                                        >
                                            <X
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Remove</span
                                            >
                                        </button>
                                    </span>
                                </div>
                                <textarea
                                    v-model="form.content[key][index]"
                                    :aria-label="`${label(key)} ${index + 1}`"
                                    :maxlength="limits[1]"
                                    :class="[areaClass, 'mt-0']"
                                    rows="3"
                                />
                            </div>
                            <button
                                v-if="form.content[key].length < limits[0]"
                                type="button"
                                class="flex min-h-11 w-full items-center justify-center gap-1.5 rounded-2xl border border-dashed border-input text-sm text-muted-foreground hover:text-foreground lg:min-h-9"
                                @click="form.content[key].push('')"
                            >
                                <Plus class="size-4" aria-hidden="true" />Add
                                {{ entryName[key] }}
                            </button>
                        </fieldset>
                        <p
                            v-show="section === 'partners'"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            How to take part is text only, never a link or form.
                        </p>
                        <div v-show="section === 'photos'" class="space-y-4">
                            <label class="block text-sm"
                                ><span>Cover image (optional)</span
                                ><select
                                    v-model="form.content.cover_public_id"
                                    :disabled="!page.canSelectMedia"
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
                                        :value="form.content.cover_public_id"
                                    >
                                        Previously selected asset (remove before
                                        saving)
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
                            <fieldset class="min-w-0 space-y-2">
                                <legend class="mb-1 text-sm font-medium">
                                    Poster gallery (up to 8, saved in this
                                    order)
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >·
                                        {{
                                            form.content.gallery_public_ids
                                                .length
                                        }}
                                        of 8</span
                                    >
                                </legend>
                                <div
                                    v-for="(id, index) in form.content
                                        .gallery_public_ids"
                                    :key="id"
                                    class="flex min-w-0 flex-wrap items-center gap-3 rounded-2xl bg-muted/50 p-2"
                                >
                                    <img
                                        :src="`/website/media/${id}/image`"
                                        :alt="`Poster ${index + 1}`"
                                        class="size-14 shrink-0 rounded-xl bg-muted object-cover"
                                    />
                                    <span class="min-w-0 flex-1 text-sm"
                                        >{{ index + 1 }}.
                                        {{ assetName(id) }}</span
                                    >
                                    <span class="flex gap-1.5">
                                        <button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Move poster ${index + 1} up`"
                                            :disabled="index === 0"
                                            @click="
                                                move(
                                                    form.content
                                                        .gallery_public_ids,
                                                    index,
                                                    -1,
                                                )
                                            "
                                        >
                                            <ArrowUp
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Move up</span
                                            ></button
                                        ><button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Move poster ${index + 1} down`"
                                            :disabled="
                                                index ===
                                                form.content.gallery_public_ids
                                                    .length -
                                                    1
                                            "
                                            @click="
                                                move(
                                                    form.content
                                                        .gallery_public_ids,
                                                    index,
                                                    1,
                                                )
                                            "
                                        >
                                            <ArrowDown
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Move down</span
                                            ></button
                                        ><button
                                            type="button"
                                            :class="iconClass"
                                            :aria-label="`Remove poster ${index + 1}`"
                                            @click="
                                                form.content.gallery_public_ids.splice(
                                                    index,
                                                    1,
                                                )
                                            "
                                        >
                                            <X
                                                class="size-4"
                                                aria-hidden="true"
                                            /><span class="sr-only"
                                                >Remove</span
                                            >
                                        </button>
                                    </span>
                                </div>
                                <div
                                    v-if="
                                        form.content.gallery_public_ids.length <
                                        8
                                    "
                                    class="flex min-w-0 flex-wrap items-end gap-2"
                                >
                                    <label
                                        class="min-w-0 flex-1 basis-60 text-sm"
                                        ><span>Choose poster image</span
                                        ><select
                                            v-model="galleryCandidate"
                                            :disabled="!page.canSelectMedia"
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
                                        :disabled="!galleryCandidate"
                                        @click="addPoster"
                                        ><Plus
                                            class="size-4"
                                            aria-hidden="true"
                                        />Add poster</Button
                                    >
                                </div>
                            </fieldset>
                            <Link
                                v-if="page.canSelectMedia"
                                href="/website/media"
                                class="inline-block text-sm text-link underline-offset-4 hover:underline"
                                >Open media library · uploads stay there</Link
                            >
                        </div>
                        <div v-show="section === 'where'" class="space-y-4">
                            <fieldset class="min-w-0">
                                <legend class="mb-2 text-sm font-medium">
                                    Coverage branches (one or more for
                                    completeness)
                                </legend>
                                <div class="flex flex-wrap gap-2">
                                    <label
                                        v-for="branch in page.branches"
                                        :key="branch.id"
                                        class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full px-4 text-sm lg:min-h-9"
                                        :class="
                                            form.branch_ids.includes(branch.id)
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
                            <div
                                class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-2xl bg-muted/50 p-3"
                            >
                                <span class="text-sm"
                                    >Include in the next release
                                    <span
                                        class="block text-[12.5px] text-muted-foreground"
                                        >Draft intent only. Nothing is published
                                        from here.</span
                                    ></span
                                >
                                <Switch
                                    :model-value="
                                        !!form.content.include_on_website
                                    "
                                    label="Include in the next release"
                                    @update:model-value="
                                        form.content.include_on_website = $event
                                    "
                                />
                            </div>
                        </div>
                    </fieldset>
                </form>
            </div>
            <HrFormDialog
                v-model:open="showHelp"
                title="Preview and history"
                :hero="{
                    label: 'Draft',
                    value: 'Little Shield',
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
                    <LittleShieldDraftPreview
                        :revision="preview"
                        :branches="page.branches"
                    />
                </div>
                <div v-show="helpTab === 'history'">
                    <section
                        aria-label="Revision history"
                        :class="['space-y-3']"
                    >
                        <p
                            v-if="!page.history.length"
                            class="text-sm text-muted-foreground"
                        >
                            No saved revisions yet.
                        </p>
                        <ol
                            v-else
                            class="space-y-1 border-l-2 border-primary/60 pl-3"
                        >
                            <li
                                v-for="revision in page.history"
                                :key="revision.id!"
                            >
                                <button
                                    type="button"
                                    class="block w-full rounded-xl px-2 py-1.5 text-left text-sm hover:bg-muted"
                                    :class="
                                        selected?.id === revision.id
                                            ? 'row-chosen pl-4 font-semibold'
                                            : ''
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
                                            formatDateTime(revision.createdAt)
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
                                :href="`/website/little-shield?history_page=${page.historyPage - 1}`"
                                class="text-link"
                                >Previous revisions</Link
                            ><span
                                >{{ page.historyPage }} /
                                {{ page.historyPages }}</span
                            ><Link
                                v-if="page.historyPage < page.historyPages"
                                :href="`/website/little-shield?history_page=${page.historyPage + 1}`"
                                class="text-link"
                                >Next revisions</Link
                            >
                        </nav>
                    </section>
                </div>
                <p v-if="helpTab === 'rules'" class="text-[13.5px]">
                    Do not include child, parent or school personal data, photos
                    of children without recorded consent, or guaranteed results.
                    Plain text only. Nothing is public from here.
                </p>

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
    </main>
</template>

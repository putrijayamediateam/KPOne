<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ArrowDown, ArrowUp, Lock, Plus, X } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { Switch } from '@/components/ui/switch';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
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
const showHelp = ref(true);
const languageName = { en: 'English', bm: 'Bahasa Melayu' } as const;
const missingWord = (lang: 'en' | 'bm') => {
    const count = page.value.drafts[lang]?.missing.length ?? 0;

    return count ? `${count} missing` : 'Complete';
};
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
        <div
            v-if="!blocked"
            class="grid min-w-0 items-start gap-4"
            :class="showHelp ? 'xl:grid-cols-[minmax(0,1fr)_340px]' : ''"
            data-test="shield-columns"
        >
            <div class="min-w-0 space-y-4">
                <section
                    class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    data-test="shield-top-card"
                >
                    <div
                        class="flex min-w-0 flex-wrap items-start justify-between gap-3"
                    >
                        <div class="min-w-0">
                            <p
                                class="text-[12.5px] font-medium text-muted-foreground"
                            >
                                Little Shield programme page
                            </p>
                            <h2
                                class="text-[21px] font-semibold tracking-[-0.01em]"
                            >
                                {{
                                    form.content.title ||
                                    'Little Shield Programme'
                                }}
                            </h2>
                            <details class="mt-1 text-sm text-muted-foreground">
                                <summary
                                    class="flex min-h-11 cursor-pointer list-none items-center gap-1.5 lg:min-h-0"
                                >
                                    <Lock
                                        class="size-3.5"
                                        aria-hidden="true"
                                    />Private draft. Nothing is public yet.
                                    <span
                                        class="text-link underline-offset-4 hover:underline"
                                        >Rules</span
                                    >
                                </summary>
                                <p class="mt-2 max-w-prose">
                                    Private manual drafts only. Do not include
                                    child, parent or school personal data,
                                    photos of children without recorded consent,
                                    or any claim that guarantees outcomes. No
                                    form, sign-up, data collection, publishing
                                    or public URL. Include on website is draft
                                    intent only.
                                </p>
                            </details>
                        </div>
                        <Button
                            v-if="page.canManage"
                            type="submit"
                            form="website-shield-form"
                            size="lg"
                            class="rounded-full max-sm:w-full"
                            :disabled="form.processing"
                            >Save {{ language.toUpperCase() }} draft</Button
                        >
                    </div>
                    <div class="mt-4 grid grid-cols-2 gap-2.5 md:grid-cols-4">
                        <div
                            v-for="lang in ['en', 'bm'] as const"
                            :key="lang"
                            class="rounded-xl bg-card/70 p-3"
                        >
                            <p
                                class="text-[17px] font-semibold"
                                :class="
                                    page.drafts[lang].missing.length
                                        ? 'text-amber-700 dark:text-amber-300'
                                        : 'text-emerald-700 dark:text-emerald-300'
                                "
                            >
                                {{ missingWord(lang) }}
                            </p>
                            <p class="text-[12.5px] text-muted-foreground">
                                {{ languageName[lang] }}
                            </p>
                        </div>
                        <div class="rounded-xl bg-card/70 p-3">
                            <p class="text-[17px] font-semibold">
                                {{ form.content.gallery_public_ids.length }} of
                                8
                            </p>
                            <p class="text-[12.5px] text-muted-foreground">
                                Posters
                            </p>
                        </div>
                        <div class="rounded-xl bg-card/70 p-3">
                            <p class="text-[17px] font-semibold">
                                {{
                                    form.content.include_on_website
                                        ? 'On'
                                        : 'Off'
                                }}
                            </p>
                            <p class="text-[12.5px] text-muted-foreground">
                                In the next release
                            </p>
                        </div>
                    </div>
                    <p role="status" class="mt-3 text-sm">
                        {{
                            page.drafts[language].missing.length
                                ? `Incomplete · ${summary}`
                                : summary
                        }}
                        · revision {{ page.drafts[language].number }}
                    </p>
                </section>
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
                        <button
                            type="button"
                            class="hidden text-[12.5px] text-muted-foreground hover:text-foreground xl:inline"
                            :aria-pressed="showHelp"
                            @click="showHelp = !showHelp"
                        >
                            {{
                                showHelp
                                    ? 'Hide helpful info'
                                    : 'Show helpful info'
                            }}
                        </button>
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
                            ><span class="flex justify-between gap-2"
                                >{{ label(key)
                                }}<span
                                    class="text-xs text-muted-foreground tabular-nums"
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
                                    ><span class="flex justify-between gap-2"
                                        >Title<span
                                            class="text-xs text-muted-foreground tabular-nums"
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
                                    ><span class="flex justify-between gap-2"
                                        >Description<span
                                            class="text-xs text-muted-foreground tabular-nums"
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
                    <details class="text-[12.5px] text-muted-foreground">
                        <summary class="cursor-pointer">Show details</summary>
                        <p class="mt-2">
                            Plain text only; no markup or hidden characters.
                            Saving coverage branches coordinates the other
                            language's saved references and preserves its text.
                            Each language is saved as its own revision. No
                            automatic translation.
                        </p>
                    </details>
                </form>
            </div>
            <!-- Helpful info: the saved preview and the history. -->
            <aside
                v-show="showHelp"
                class="min-w-0 space-y-4"
                aria-label="Helpful info"
            >
                <LittleShieldDraftPreview
                    :revision="preview"
                    :branches="page.branches"
                />
                <section
                    aria-label="Revision history"
                    :class="[cardClass, 'space-y-3']"
                >
                    <h2 class="text-[15px] font-semibold">
                        Revision history · read only
                    </h2>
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
                                        ? 'bg-primary/10 text-link'
                                        : ''
                                "
                                @click="selected = revision"
                            >
                                {{ languageName[revision.language] }} revision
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
            </aside>
        </div>
    </main>
</template>

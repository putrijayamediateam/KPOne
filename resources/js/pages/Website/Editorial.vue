<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ChevronRight, Lock, Plus, Search } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import EditorialDraftPreview from '@/components/website/EditorialDraftPreview.vue';
import WebsiteReleasesButton from '@/components/website/WebsiteReleasesButton.vue';
import WebsiteSectionNav from '@/components/website/WebsiteSectionNav.vue';
import { formatDate, formatDateTime } from '@/lib/presentation';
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
    key === 'seo_title'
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
const missingWord = (lang: 'en' | 'bm') => {
    const count = page.value.drafts?.[lang]?.missing.length ?? 0;

    return count ? `${count} missing` : 'Complete';
};
const summary = computed(() => {
    const missing = page.value.drafts?.[language.value]?.missing ?? [];

    return missing.length
        ? `${languageName[language.value]} needs: ${missing.map(label).join(', ')}`
        : `${languageName[language.value]} is complete`;
});
const dateRange = computed(() => {
    const [from, until] = page.value.dateFields;

    if (!from) {
        return null;
    }

    const day = (key?: string) =>
        key && form.content[key]
            ? formatDate(String(form.content[key]))
            : 'Not set';

    return until ? `${day(from)} – ${day(until)}` : day(from);
});
const linkedServiceName = computed(() => {
    const id = form.content.linked_service_public_id;

    return id
        ? (page.value.linkedServices.find((s) => s.publicId === id)?.title ??
              'No longer listed')
        : 'None';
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
const showHelp = ref(true);
const readyBoth = computed(
    () =>
        page.value.items.filter(
            (item) =>
                item.languages?.en.complete && item.languages?.bm.complete,
        ).length,
);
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
                class="grid min-w-0 items-start gap-4"
                :class="
                    page.editing
                        ? showHelp
                            ? 'lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]'
                            : 'lg:grid-cols-[240px_minmax(0,1fr)]'
                        : 'lg:grid-cols-[minmax(0,1fr)_320px]'
                "
                data-test="editorial-columns"
            >
                <!-- The list: a rail beside the item being edited, the main column otherwise. -->
                <section
                    :aria-label="`${title} list`"
                    :class="[
                        cardClass,
                        page.editing
                            ? 'space-y-3 p-3 max-lg:order-3 sm:p-3'
                            : 'space-y-4',
                    ]"
                >
                    <div
                        class="flex min-w-0 flex-wrap items-center gap-2"
                        role="search"
                    >
                        <label class="relative min-w-0 flex-1 basis-48">
                            <span class="sr-only">Search {{ title }}</span>
                            <Search
                                class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <input
                                v-model="filters.search"
                                type="search"
                                maxlength="150"
                                :placeholder="`Search ${title.toLowerCase()}`"
                                :class="[inputClass, 'mt-0 pl-10']"
                            />
                        </label>
                        <template v-if="!page.editing">
                            <label v-if="!faq" class="min-w-0 basis-60">
                                <span class="sr-only">Branch</span>
                                <select
                                    v-model="filters.branch_id"
                                    :class="[inputClass, 'mt-0']"
                                >
                                    <option value="">
                                        All organisation branches
                                    </option>
                                    <option
                                        v-for="branch in page.branches"
                                        :key="branch.id"
                                        :value="branch.id"
                                    >
                                        {{ branch.name }}
                                    </option>
                                </select>
                            </label>
                            <label
                                class="inline-flex min-h-11 items-center gap-2 rounded-full bg-muted px-4 text-sm lg:min-h-9"
                                ><input
                                    v-model="filters.archived"
                                    type="checkbox"
                                />Show archived</label
                            >
                        </template>
                    </div>
                    <Link
                        v-if="page.canManage && page.editing"
                        :href="`${base}/create`"
                        class="flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-medium text-link hover:bg-muted lg:min-h-9"
                        ><Plus class="size-4" aria-hidden="true" />Create
                        {{ singular }}</Link
                    >
                    <p
                        v-if="!page.items.length"
                        class="rounded-xl bg-muted/60 p-4 text-sm text-muted-foreground"
                    >
                        No drafts yet. Content is entered manually; no catalogue
                        or old website import.
                    </p>
                    <ul
                        v-else
                        class="divide-y divide-border/70"
                        :class="page.editing ? '-mx-1' : ''"
                    >
                        <li v-for="item in page.items" :key="item.publicId">
                            <Link
                                :href="`${base}/${item.publicId}`"
                                :aria-current="
                                    item.publicId === page.item?.publicId
                                        ? 'page'
                                        : undefined
                                "
                                class="flex min-h-14 min-w-0 items-center justify-between gap-3 rounded-xl px-3 py-2.5"
                                :class="
                                    item.publicId === page.item?.publicId
                                        ? 'row-chosen'
                                        : 'hover:bg-muted'
                                "
                            >
                                <span class="min-w-0">
                                    <span
                                        class="line-clamp-2 block"
                                        :class="
                                            item.publicId ===
                                            page.item?.publicId
                                                ? 'font-semibold'
                                                : 'font-medium'
                                        "
                                        :title="item.title"
                                        >{{
                                            item.title || 'Incomplete draft'
                                        }}</span
                                    >
                                    <span
                                        class="mt-1 flex flex-wrap items-center gap-1.5"
                                    >
                                        <span
                                            v-for="lang in [
                                                'en',
                                                'bm',
                                            ] as const"
                                            :key="lang"
                                            class="rounded-full px-2 py-0.5 text-xs font-medium"
                                            :class="
                                                item.languages?.[lang].complete
                                                    ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'
                                                    : 'bg-amber-500/12 text-amber-800 dark:text-amber-300'
                                            "
                                            >{{ lang.toUpperCase() }}
                                            {{
                                                item.languages?.[lang].complete
                                                    ? 'ready'
                                                    : 'incomplete'
                                            }}</span
                                        >
                                        <StatusBadge
                                            v-if="item.archived"
                                            status="archived"
                                            tone="neutral"
                                            label="Archived"
                                        />
                                    </span>
                                </span>
                                <ChevronRight
                                    v-if="!page.editing"
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ul>
                    <nav
                        v-if="page.pages > 1"
                        class="flex flex-wrap items-center gap-3 px-3 text-sm"
                    >
                        <Link
                            v-if="page.page > 1"
                            :href="base"
                            :data="{ ...filters.data(), page: page.page - 1 }"
                            class="text-link"
                            >Previous</Link
                        ><span class="text-muted-foreground"
                            >{{ page.page }} / {{ page.pages }}</span
                        ><Link
                            v-if="page.page < page.pages"
                            :href="base"
                            :data="{ ...filters.data(), page: page.page + 1 }"
                            class="text-link"
                            >Next</Link
                        >
                    </nav>
                </section>

                <!-- List view: the overview card with the rules and the Create button. -->
                <aside
                    v-if="!page.editing"
                    class="min-w-0 space-y-4 max-lg:order-first"
                >
                    <section
                        class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                    >
                        <h2
                            class="text-[19px] font-semibold tracking-[-0.01em]"
                        >
                            {{ title }}
                        </h2>
                        <p
                            class="mt-1 flex items-center gap-1.5 text-sm text-muted-foreground"
                        >
                            <Lock class="size-3.5" aria-hidden="true" />Private
                            drafts. Nothing is public yet.
                        </p>
                        <div class="mt-4 grid grid-cols-2 gap-2.5">
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-xl font-semibold">
                                    {{ page.items.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    On this page
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-xl font-semibold">
                                    {{ readyBoth }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Ready in both languages
                                </p>
                            </div>
                        </div>
                        <Link
                            v-if="page.canManage"
                            :href="`${base}/create`"
                            class="mt-4 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground lg:min-h-10"
                            ><Plus class="size-4" aria-hidden="true" />Create
                            {{ singular }}</Link
                        >
                    </section>
                    <details :class="[cardClass, 'text-sm']">
                        <summary
                            class="-my-3 cursor-pointer py-3 font-medium lg:my-0 lg:py-0"
                        >
                            Rules for these drafts
                        </summary>
                        <p class="mt-2 text-muted-foreground">
                            Nothing is public yet. Private drafts only. Dates
                            and offer text are manual and trigger nothing: no
                            automatic hiding, expiry, reminders, booking or
                            payment. Do not include patient data, testimonials
                            naming patients, guaranteed-outcome claims or
                            discount codes. No publishing or public URL.
                        </p>
                    </details>
                </aside>

                <!-- Editing: the blue card and the form in the middle. -->
                <div
                    v-if="page.editing"
                    class="min-w-0 space-y-4 max-lg:order-1"
                >
                    <section
                        class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                        data-test="editorial-top-card"
                    >
                        <div
                            class="flex min-w-0 flex-wrap items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-[12.5px] font-medium text-muted-foreground"
                                >
                                    {{ title }}
                                </p>
                                <h2
                                    class="text-[21px] font-semibold tracking-[-0.01em]"
                                >
                                    {{ draftTitle }}
                                </h2>
                                <details
                                    class="mt-1 text-sm text-muted-foreground"
                                >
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
                                        Nothing is public yet. Private drafts
                                        only. Dates and offer text are manual
                                        and trigger nothing: no automatic
                                        hiding, expiry, reminders, booking or
                                        payment. Do not include patient data,
                                        testimonials naming patients,
                                        guaranteed-outcome claims or discount
                                        codes. No publishing or public URL.
                                    </p>
                                </details>
                            </div>
                            <Button
                                v-if="page.canManage"
                                type="submit"
                                form="website-editorial-form"
                                size="lg"
                                class="rounded-full max-sm:w-full"
                                :disabled="
                                    form.processing || page.item?.archived
                                "
                                >Save {{ language.toUpperCase() }} draft</Button
                            >
                        </div>
                        <div
                            class="mt-4 grid grid-cols-2 gap-2.5 md:grid-cols-4"
                        >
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
                                <p
                                    class="text-[15px] leading-snug font-semibold"
                                    :title="dateRange ?? linkedServiceName"
                                >
                                    {{ dateRange ?? linkedServiceName }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    {{ dateRange ? 'Dates' : 'Linked service' }}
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
                                    ><span>{{ label(key) }}</span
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
                                        "
                                    /><input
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
                                    /><span
                                        class="mt-1 block text-right text-xs text-muted-foreground"
                                        >{{
                                            String(form.content[key] ?? '')
                                                .length
                                        }}/{{ limit }}</span
                                    ></label
                                >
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
                                        ><span>{{ label(key) }}</span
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
                        <details class="text-[12.5px] text-muted-foreground">
                            <summary class="cursor-pointer">
                                Show details
                            </summary>
                            <p class="mt-2">
                                Plain text only; no markup or hidden characters.
                                Offer text requires its display-approval
                                reference. Incomplete private drafts may be
                                saved. Changing shared branch or service
                                references appends a coordinated revision for
                                the other language, preserving its text. Each
                                language is saved as its own revision. No
                                automatic translation.
                            </p>
                        </details>
                    </form>
                </div>

                <!-- Helpful info: the saved preview and the history, with Archive at the end. -->
                <aside
                    v-if="page.editing"
                    v-show="showHelp"
                    class="min-w-0 space-y-4 max-lg:order-2 lg:col-start-2 xl:col-start-auto"
                    aria-label="Helpful info"
                >
                    <EditorialDraftPreview
                        :revision="preview"
                        :type="page.type"
                        :branches="page.branches"
                        :services="page.linkedServices"
                    />
                    <section :class="[cardClass, 'space-y-3']">
                        <h2 class="text-[15px] font-semibold">History</h2>
                        <ol class="space-y-1 border-l-2 border-primary/60 pl-3">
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
                                    @click="selected = revision"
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
                                :href="`${base}/${page.item?.publicId}`"
                                :data="{ history_page: page.historyPage - 1 }"
                                class="text-link"
                                >Previous revisions</Link
                            ><span
                                >{{ page.historyPage }} /
                                {{ page.historyPages }}</span
                            ><Link
                                v-if="page.historyPage < page.historyPages"
                                :href="`${base}/${page.item?.publicId}`"
                                :data="{ history_page: page.historyPage + 1 }"
                                class="text-link"
                                >Next revisions</Link
                            >
                        </nav>
                        <div
                            v-if="page.item && page.canManage"
                            class="border-t border-border/70 pt-3"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                class="rounded-full"
                                :disabled="form.processing || form.isDirty"
                                @click="archive"
                                >{{
                                    page.item.archived
                                        ? `Unarchive this ${singular}`
                                        : `Archive this ${singular}`
                                }}</Button
                            >
                        </div>
                    </section>
                </aside>
            </div>
        </template>
    </main>
</template>

<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ChevronRight, Lock, Plus, Search, User } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { DateField } from '@/components/ui/date-field';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import WebsiteReleasesButton from '@/components/website/WebsiteReleasesButton.vue';
import WebsiteSectionNav from '@/components/website/WebsiteSectionNav.vue';
import { formatDate, formatDateTime } from '@/lib/presentation';
import type {
    PeopleContent,
    PeoplePage,
    PeopleRevision,
} from '@/types/website-people';
const props = defineProps<{ people: PeoplePage }>();
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Website drafts', href: '/clinic-management' }],
    },
});
const doctor = computed(() => props.people.type === 'doctor_profile');
const title = computed(() => (doctor.value ? 'Doctor profiles' : 'Careers'));
const base = computed(() =>
    doctor.value ? '/website/doctor-profiles' : '/website/careers',
);
const language = ref<'en' | 'bm'>('en');
const blocked = ref(false);
const selected = ref<PeopleRevision | null>(null);
const values = () => ({
    expected_branch_id: props.people.branchId,
    lock_version: props.people.item?.lockVersion ?? 0,
    idempotency_key: crypto.randomUUID(),
    language: language.value,
    content: JSON.parse(
        JSON.stringify(props.people.drafts[language.value].content),
    ) as PeopleContent,
    branch_ids: [...(props.people.item?.branchIds ?? [props.people.branchId])],
    portrait_public_id: props.people.drafts[language.value].portraitPublicId,
});
const form = useForm(values());
const filters = useForm({
    search: props.people.filters.search ?? '',
    branch_id: props.people.filters.branch_id ?? '',
    archived: !!props.people.filters.archived,
});
const adopt = () => {
    form.defaults(values());
    form.reset();
    form.clearErrors();
    selected.value = null;
    blocked.value = false;
};
const changeLanguage = (value: 'en' | 'bm') => {
    if (!form.isDirty && !form.processing) {
        language.value = value;
        adopt();
    }
};
const save = () => {
    if (
        !blocked.value &&
        props.people.canManage &&
        !props.people.item?.archived
    ) {
        form.post(
            props.people.item
                ? `${base.value}/${props.people.item.publicId}`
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
    if (props.people.item && props.people.canManage && !blocked.value) {
        form.post(
            `${base.value}/${props.people.item.publicId}/${props.people.item.archived ? 'unarchive' : 'archive'}`,
            {
                onSuccess: async () => {
                    await nextTick();
                    adopt();
                },
            },
        );
    }
};
// Page 133 layout C (owner, 8 Dec 2026): filters apply as they change; the search waits for a pause in typing.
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
const preview = computed(
    () => selected.value ?? props.people.drafts[language.value],
);
const list = (key: string) => form.content[key] as string[];
const names: Record<string, string> = {
    display_name: 'Display name',
    professional_title: 'Professional title',
    biography: 'Biography',
    public_registration_text: 'Registration shown on the website (optional)',
    registration_display_reference: 'Approval reference for showing it',
    profile_consent_reference: "Doctor's consent reference",
    qualifications: 'Qualifications',
    areas_of_practice: 'Areas of practice',
    languages_spoken: 'Languages spoken',
    title: 'Job title',
    summary: 'Summary',
    location_note: 'Location note',
    apply_url: 'Application link (HTTPS)',
    apply_email: 'Application email',
    responsibilities: 'Responsibilities',
    requirements: 'Requirements',
    seo_title: 'SEO title',
    seo_description: 'SEO description',
};
const label = (key: string) =>
    names[key] ??
    key.replaceAll('_', ' ').replace(/^./, (c) => c.toUpperCase());
const entryName: Record<string, string> = {
    qualifications: 'qualification',
    areas_of_practice: 'area',
    languages_spoken: 'language',
    responsibilities: 'responsibility',
    requirements: 'requirement',
};
const sectionOf: Record<string, string> = {
    display_name: 'about',
    professional_title: 'about',
    biography: 'about',
    public_registration_text: 'registration',
    registration_display_reference: 'registration',
    profile_consent_reference: 'registration',
    title: 'about',
    summary: 'about',
    location_note: 'about',
    apply_url: 'apply',
    apply_email: 'apply',
};
const section = ref('about');
const sectionTabs = computed(() =>
    doctor.value
        ? [
              { value: 'about', label: 'About' },
              { value: 'lists', label: 'Qualifications' },
              { value: 'registration', label: 'Registration and consent' },
              { value: 'where', label: 'Where it shows' },
          ]
        : [
              { value: 'about', label: 'About the job' },
              { value: 'lists', label: 'Duties and requirements' },
              { value: 'apply', label: 'How to apply' },
              { value: 'where', label: 'Where it shows' },
          ],
);
const showHelp = ref(true);
const languageName = { en: 'English', bm: 'Bahasa Melayu' } as const;
const singular = computed(() => (doctor.value ? 'doctor' : 'job'));
const draftTitle = computed(
    () =>
        String(form.content[doctor.value ? 'display_name' : 'title'] ?? '') ||
        props.people.item?.title ||
        `New ${singular.value}`,
);
const missingWord = (lang: 'en' | 'bm') => {
    const count = props.people.drafts[lang].missing.length;

    return count ? `${count} missing` : 'Complete';
};
const summary = computed(() => {
    const missing = props.people.drafts[language.value].missing;

    return missing.length
        ? `${languageName[language.value]} needs: ${missing.map(label).join(', ')}`
        : `${languageName[language.value]} is complete`;
});
const readyBoth = computed(
    () =>
        props.people.items.filter(
            (item) =>
                item.languages?.en.complete && item.languages?.bm.complete,
        ).length,
);
const branchNames = (ids: number[] = []) =>
    ids
        .map(
            (id) =>
                props.people.branches.find((b) => b.id === id)?.name ??
                'Unavailable branch',
        )
        .join(', ');
const text = (key: string) => String(preview.value.content[key] ?? '');
const entries = (key: string) =>
    ((preview.value.content[key] as string[] | undefined) ?? []).filter(
        (entry) => entry !== '',
    );
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-full border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
const areaClass =
    'mt-1 w-full min-w-0 rounded-2xl border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const stop = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        selected.value = null;
        form.content = {};
        form.branch_ids = [];
        form.portrait_public_id = null;
        form.idempotency_key = crypto.randomUUID();
        filters.reset();
    }
});
watch(
    () => [
        props.people.branchId,
        props.people.item?.publicId,
        props.people.item?.lockVersion,
    ],
    adopt,
);
onUnmounted(stop);
</script>
<template>
    <Head :title="people.editing ? draftTitle : title" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <PageHeader title="Website drafts">
            <template #back>
                <BackLink
                    :href="people.editing ? base : '/clinic-management'"
                    :label="people.editing ? title : 'Clinic Management'"
                />
            </template>
            <template v-if="!blocked" #actions>
                <WebsiteReleasesButton />
            </template>
        </PageHeader>
        <WebsiteSectionNav :current="doctor ? 'doctors' : 'careers'" />
        <p
            v-if="people.sharedReferencesDiverge"
            role="alert"
            class="rounded-2xl bg-warning-wash p-4 text-sm text-warning"
        >
            Legacy language references differ. The next save will append
            revisions that converge both languages onto the saved language’s
            shared choices, keeping the other language’s text unchanged.
        </p>
        <!-- Kept for the shared editor contract; the server only raises it for FAQs, so it never shows here. -->
        <p
            v-if="people.danglingServiceLink"
            role="alert"
            class="rounded-2xl bg-warning-wash p-4 text-sm text-warning"
        >
            This draft links to an inactive or unavailable service. Clear or
            change its link and save; both languages will be updated together.
        </p>
        <p v-if="blocked" role="status" :class="cardClass">
            Branch changed. Loaded content and drafts cleared. Reload to
            continue.
        </p>
        <template v-else>
            <div
                class="grid min-w-0 items-start gap-4"
                :class="
                    people.editing
                        ? showHelp
                            ? 'lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]'
                            : 'lg:grid-cols-[240px_minmax(0,1fr)]'
                        : 'lg:grid-cols-[minmax(0,1fr)_320px]'
                "
                data-test="people-columns"
            >
                <!-- The list: a rail beside the item being edited, the main column otherwise. -->
                <section
                    :aria-label="`${title} list`"
                    :class="[
                        cardClass,
                        people.editing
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
                        <template v-if="!people.editing">
                            <label class="min-w-0 basis-60">
                                <span class="sr-only">Branch</span>
                                <select
                                    v-model="filters.branch_id"
                                    :class="[inputClass, 'mt-0']"
                                >
                                    <option value="">
                                        All organisation branches
                                    </option>
                                    <option
                                        v-for="branch in people.branches"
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
                        v-if="people.canManage && people.editing"
                        :href="`${base}/create`"
                        class="flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-medium text-link hover:bg-muted lg:min-h-9"
                        ><Plus class="size-4" aria-hidden="true" />Add
                        {{ singular }}</Link
                    >
                    <p
                        v-if="!people.items.length"
                        class="rounded-xl bg-muted/60 p-4 text-sm text-muted-foreground"
                    >
                        No drafts yet.
                        {{
                            doctor
                                ? 'Profiles are entered manually; staff and credentials are never imported.'
                                : 'Create a private content draft to begin.'
                        }}
                    </p>
                    <ul
                        v-else
                        class="divide-y divide-border/70"
                        :class="people.editing ? '-mx-1' : ''"
                    >
                        <li v-for="item in people.items" :key="item.publicId">
                            <Link
                                :href="`${base}/${item.publicId}`"
                                :aria-current="
                                    item.publicId === people.item?.publicId
                                        ? 'page'
                                        : undefined
                                "
                                class="flex min-h-14 min-w-0 items-center justify-between gap-3 rounded-xl px-3 py-2.5 hover:bg-muted"
                                :class="
                                    item.publicId === people.item?.publicId
                                        ? 'bg-primary/10 text-link hover:bg-primary/10'
                                        : ''
                                "
                            >
                                <span class="min-w-0">
                                    <span
                                        class="line-clamp-2 block font-medium"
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
                                        <span
                                            v-if="item.branchIds.length"
                                            class="text-[12px] text-muted-foreground"
                                            >{{
                                                branchNames(item.branchIds)
                                            }}</span
                                        >
                                    </span>
                                </span>
                                <ChevronRight
                                    v-if="!people.editing"
                                    class="size-4 shrink-0 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </Link>
                        </li>
                    </ul>
                    <nav
                        v-if="people.pages > 1"
                        class="flex flex-wrap items-center gap-3 px-3 text-sm"
                    >
                        <Link
                            v-if="people.page > 1"
                            :href="base"
                            :data="{ ...filters.data(), page: people.page - 1 }"
                            class="text-link"
                            >Previous</Link
                        ><span class="text-muted-foreground"
                            >{{ people.page }} / {{ people.pages }}</span
                        ><Link
                            v-if="people.page < people.pages"
                            :href="base"
                            :data="{ ...filters.data(), page: people.page + 1 }"
                            class="text-link"
                            >Next</Link
                        >
                    </nav>
                </section>

                <!-- List view: the overview card with the rules and the Add button. -->
                <aside
                    v-if="!people.editing"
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
                                    {{ people.items.length }}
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
                            v-if="people.canManage"
                            :href="`${base}/create`"
                            class="mt-4 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground lg:min-h-10"
                            ><Plus class="size-4" aria-hidden="true" />Add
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
                            Nothing is public yet. Private draft intent only;
                            this screen cannot publish. Do not include patient
                            data or private staff contact details.
                            {{
                                doctor
                                    ? 'Manual entries only. Registration text and consent references are entered by a human and are not verified or filled by KPJaya.'
                                    : 'Content only. No applicant records or application form.'
                            }}
                        </p>
                    </details>
                </aside>

                <!-- Editing: the blue card and the form in the middle. -->
                <div
                    v-if="people.editing"
                    class="min-w-0 space-y-4 max-lg:order-1"
                >
                    <section
                        class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                        data-test="people-top-card"
                    >
                        <div
                            class="flex min-w-0 flex-wrap items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-[12.5px] font-medium text-muted-foreground"
                                >
                                    {{ doctor ? 'Doctor profile' : 'Job post' }}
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
                                        This screen cannot publish. Do not
                                        include patient data or private staff
                                        contact details.
                                        {{
                                            doctor
                                                ? 'Manual entries only. Registration text and consent references are entered by a human and are not verified or filled by KPJaya. A profile consent reference is required for completeness; showing registration text needs its approval reference.'
                                                : 'Content only. No applicant records or application form. Give exactly one HTTPS application link or public HR email.'
                                        }}
                                    </p>
                                </details>
                            </div>
                            <Button
                                v-if="people.canManage"
                                type="submit"
                                form="website-people-form"
                                size="lg"
                                class="rounded-full max-sm:w-full"
                                :disabled="
                                    form.processing || people.item?.archived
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
                                        people.drafts[lang].missing.length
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
                                    {{
                                        doctor
                                            ? form.content
                                                  .profile_consent_reference
                                                ? 'Entered'
                                                : 'Not entered'
                                            : form.content.closing_date
                                              ? formatDate(
                                                    String(
                                                        form.content
                                                            .closing_date,
                                                    ),
                                                )
                                              : 'Not set'
                                    }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    {{
                                        doctor
                                            ? 'Consent reference'
                                            : 'Closing date'
                                    }}
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{
                                        (
                                            doctor
                                                ? form.content
                                                      .include_on_website
                                                : form.content.open
                                        )
                                            ? 'On'
                                            : 'Off'
                                    }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    {{
                                        doctor
                                            ? 'In the next release'
                                            : 'Accepting applications'
                                    }}
                                </p>
                            </div>
                        </div>
                        <p role="status" class="mt-3 text-sm">
                            {{
                                people.drafts[language].missing.length
                                    ? `Incomplete · ${summary}`
                                    : summary
                            }}
                            · revision {{ people.drafts[language].number }}
                        </p>
                    </section>
                    <p
                        v-if="!people.canManage"
                        class="rounded-2xl bg-muted/60 p-3 text-sm"
                    >
                        View only. No save or archive controls.
                    </p>
                    <p
                        v-if="people.item?.archived"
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
                        id="website-people-form"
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
                                !people.canManage ||
                                form.processing ||
                                people.item?.archived
                            "
                            class="min-w-0 space-y-4"
                        >
                            <legend class="sr-only">
                                {{ language.toUpperCase() }} draft fields
                            </legend>
                            <label
                                v-for="(limit, key) in people.textLimits"
                                v-show="sectionOf[key] === section"
                                :key="key"
                                class="block text-sm"
                                ><span class="flex justify-between gap-2"
                                    >{{ label(key)
                                    }}<span
                                        class="text-xs text-muted-foreground tabular-nums"
                                        >{{
                                            String(form.content[key] ?? '')
                                                .length
                                        }}/{{ limit }}</span
                                    ></span
                                ><textarea
                                    v-if="
                                        key === 'biography' || key === 'summary'
                                    "
                                    :name="key"
                                    :value="String(form.content[key] ?? '')"
                                    :maxlength="limit"
                                    rows="5"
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
                            <template v-if="!doctor">
                                <label
                                    v-show="section === 'about'"
                                    class="block text-sm"
                                    ><span>Employment type</span
                                    ><select
                                        v-model="form.content.employment_type"
                                        :class="inputClass"
                                    >
                                        <option
                                            v-for="type in people.employmentTypes"
                                            :key="type"
                                            :value="type"
                                        >
                                            {{ label(type) }}
                                        </option>
                                    </select></label
                                >
                                <label
                                    v-show="section === 'apply'"
                                    class="block max-w-xs text-sm"
                                    ><span>Closing date (optional)</span
                                    ><DateField
                                        :model-value="
                                            String(
                                                form.content.closing_date ?? '',
                                            )
                                        "
                                        @update:model-value="
                                            form.content.closing_date = $event
                                        "
                                /></label>
                                <p
                                    v-show="section === 'apply'"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    Give exactly one: an HTTPS application link
                                    or a public HR email. The closing date is a
                                    date only, with no time.
                                </p>
                            </template>
                            <p
                                v-if="doctor"
                                v-show="section === 'registration'"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                Registration text is optional; showing it needs
                                its approval reference. The doctor's consent
                                reference is needed for the profile to be
                                complete.
                            </p>
                            <fieldset
                                v-for="(
                                    [count, limit], key
                                ) in people.listLimits"
                                v-show="section === 'lists'"
                                :key="key"
                                class="min-w-0 space-y-2"
                            >
                                <legend class="mb-1 text-sm font-medium">
                                    {{ label(key) }}
                                    <span
                                        class="font-normal text-muted-foreground"
                                        >· {{ list(key).length }} of
                                        {{ count }}</span
                                    >
                                </legend>
                                <div
                                    v-for="(_, index) in list(key)"
                                    :key="index"
                                    class="flex min-w-0 gap-2"
                                >
                                    <input
                                        v-model="list(key)[index]"
                                        :aria-label="`${label(key)} ${index + 1}`"
                                        :maxlength="limit"
                                        :class="[inputClass, 'mt-0']"
                                    /><Button
                                        type="button"
                                        variant="outline"
                                        class="rounded-full"
                                        @click="list(key).splice(index, 1)"
                                        >Remove</Button
                                    >
                                </div>
                                <button
                                    v-if="list(key).length < count"
                                    type="button"
                                    class="flex min-h-11 w-full items-center justify-center gap-1.5 rounded-2xl border border-dashed border-input text-sm text-muted-foreground hover:text-foreground lg:min-h-9"
                                    @click="list(key).push('')"
                                >
                                    <Plus
                                        class="size-4"
                                        aria-hidden="true"
                                    />Add
                                    {{ entryName[key] ?? 'entry' }}
                                </button>
                            </fieldset>
                            <div v-show="section === 'where'" class="space-y-4">
                                <fieldset class="min-w-0">
                                    <legend class="mb-2 text-sm font-medium">
                                        Branches (one or more)
                                    </legend>
                                    <div class="flex flex-wrap gap-2">
                                        <label
                                            v-for="branch in people.branches"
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
                                <label v-if="doctor" class="block text-sm"
                                    ><span
                                        >Portrait (optional; the photo needs the
                                        doctor's consent)</span
                                    ><select
                                        v-model="form.portrait_public_id"
                                        :class="inputClass"
                                    >
                                        <option :value="null">
                                            No portrait
                                        </option>
                                        <option
                                            v-for="asset in people.assets"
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
                                <Link
                                    v-if="doctor"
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
                                        >{{
                                            doctor
                                                ? 'Include in the next release'
                                                : 'Accepting applications'
                                        }}
                                        <span
                                            class="block text-[12.5px] text-muted-foreground"
                                            >Draft intent only. Nothing is
                                            published from here.</span
                                        ></span
                                    >
                                    <Switch
                                        v-if="doctor"
                                        :model-value="
                                            !!form.content.include_on_website
                                        "
                                        label="Include in the next release"
                                        @update:model-value="
                                            form.content.include_on_website =
                                                $event
                                        "
                                    />
                                    <Switch
                                        v-else
                                        :model-value="!!form.content.open"
                                        label="Accepting applications"
                                        @update:model-value="
                                            form.content.open = $event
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
                                Plain text only; no markup, line breaks or
                                hidden characters. Incomplete private drafts may
                                be saved. Changing the branches appends a
                                matching revision for the other language,
                                keeping its text. Each language is saved as its
                                own revision. No automatic translation.
                            </p>
                        </details>
                    </form>
                </div>

                <!-- Helpful info: the saved preview and the history, with Archive at the end. -->
                <aside
                    v-if="people.editing"
                    v-show="showHelp"
                    class="min-w-0 space-y-4 max-lg:order-2 lg:col-start-2 xl:col-start-auto"
                    aria-label="Helpful info"
                >
                    <section
                        :class="[cardClass, 'space-y-3']"
                        aria-label="Saved draft preview"
                    >
                        <h2 class="text-[15px] font-semibold">
                            Saved draft preview ·
                            {{ preview.language.toUpperCase() }} · revision
                            {{ preview.number }}
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            Nothing is public yet. This saved draft is visible
                            only inside KPJaya.
                        </p>
                        <template v-if="doctor">
                            <div class="flex min-w-0 items-center gap-3">
                                <img
                                    v-if="preview.portraitPublicId"
                                    :src="`/website/media/${preview.portraitPublicId}/image`"
                                    alt="Saved portrait"
                                    class="size-14 shrink-0 rounded-full object-cover"
                                />
                                <span
                                    v-else
                                    class="flex size-14 shrink-0 items-center justify-center rounded-full bg-muted text-muted-foreground"
                                    ><User class="size-6" aria-hidden="true"
                                /></span>
                                <div class="min-w-0">
                                    <p class="font-semibold">
                                        {{ text('display_name') || '—' }}
                                    </p>
                                    <p class="text-sm text-muted-foreground">
                                        {{ text('professional_title') }}
                                    </p>
                                </div>
                            </div>
                            <div
                                v-if="
                                    preview.branchIds?.length ||
                                    entries('languages_spoken').length
                                "
                                class="flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-for="name in branchNames(
                                        preview.branchIds,
                                    )
                                        .split(', ')
                                        .filter(Boolean)"
                                    :key="name"
                                    class="rounded-full bg-muted px-2.5 py-0.5 text-[12px]"
                                    >{{ name }}</span
                                ><span
                                    v-for="name in entries('languages_spoken')"
                                    :key="`l-${name}`"
                                    class="rounded-full bg-primary/10 px-2.5 py-0.5 text-[12px] text-link"
                                    >{{ name }}</span
                                >
                            </div>
                            <p
                                v-if="text('biography')"
                                class="text-sm whitespace-pre-wrap"
                            >
                                {{ text('biography') }}
                            </p>
                            <div
                                v-for="key in [
                                    'qualifications',
                                    'areas_of_practice',
                                ]"
                                v-show="entries(key).length"
                                :key="key"
                            >
                                <h3 class="text-xs font-semibold">
                                    {{ label(key) }}
                                </h3>
                                <ul class="mt-1 list-inside list-disc text-sm">
                                    <li
                                        v-for="(entry, index) in entries(key)"
                                        :key="index"
                                    >
                                        {{ entry }}
                                    </li>
                                </ul>
                            </div>
                            <p
                                v-if="text('public_registration_text')"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                {{ text('public_registration_text') }}
                            </p>
                        </template>
                        <template v-else>
                            <div>
                                <p class="font-semibold">
                                    {{ text('title') || '—' }}
                                </p>
                                <p class="text-sm text-muted-foreground">
                                    {{
                                        [
                                            label(text('employment_type')),
                                            text('location_note'),
                                            branchNames(preview.branchIds),
                                        ]
                                            .filter(Boolean)
                                            .join(' · ')
                                    }}
                                </p>
                                <p
                                    v-if="text('closing_date')"
                                    class="mt-1 text-sm"
                                >
                                    Closes
                                    {{ formatDate(text('closing_date')) }}
                                </p>
                            </div>
                            <p
                                v-if="text('summary')"
                                class="text-sm whitespace-pre-wrap"
                            >
                                {{ text('summary') }}
                            </p>
                            <div
                                v-for="key in [
                                    'responsibilities',
                                    'requirements',
                                ]"
                                v-show="entries(key).length"
                                :key="key"
                            >
                                <h3 class="text-xs font-semibold">
                                    {{ label(key) }}
                                </h3>
                                <ul class="mt-1 list-inside list-disc text-sm">
                                    <li
                                        v-for="(entry, index) in entries(key)"
                                        :key="index"
                                    >
                                        {{ entry }}
                                    </li>
                                </ul>
                            </div>
                            <p
                                v-if="text('apply_url') || text('apply_email')"
                                class="rounded-xl bg-muted/50 p-3 text-sm break-all"
                            >
                                How to apply:
                                {{ text('apply_url') || text('apply_email') }}
                            </p>
                        </template>
                    </section>
                    <section :class="[cardClass, 'space-y-3']">
                        <h2 class="text-[15px] font-semibold">
                            Revision history · read only
                        </h2>
                        <ol class="space-y-1 border-l-2 border-primary/60 pl-3">
                            <li
                                v-for="revision in people.history"
                                :key="revision.id ?? 0"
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
                                    {{ languageName[revision.language] }}
                                    revision {{ revision.number }}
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
                            v-if="people.historyPages > 1"
                            class="flex flex-wrap gap-3 text-sm"
                        >
                            <Link
                                v-if="people.historyPage > 1"
                                :href="`${base}/${people.item?.publicId}`"
                                :data="{
                                    history_page: people.historyPage - 1,
                                }"
                                class="text-link"
                                >Previous revisions</Link
                            ><span
                                >{{ people.historyPage }} /
                                {{ people.historyPages }}</span
                            ><Link
                                v-if="people.historyPage < people.historyPages"
                                :href="`${base}/${people.item?.publicId}`"
                                :data="{
                                    history_page: people.historyPage + 1,
                                }"
                                class="text-link"
                                >Next revisions</Link
                            >
                        </nav>
                        <div
                            v-if="people.item && people.canManage"
                            class="border-t border-border/70 pt-3"
                        >
                            <Button
                                type="button"
                                variant="outline"
                                class="rounded-full"
                                :disabled="form.processing || form.isDirty"
                                @click="archive"
                                >{{
                                    people.item.archived
                                        ? 'Unarchive'
                                        : `Archive this ${doctor ? 'profile' : 'job post'}`
                                }}</Button
                            >
                            <p class="mt-2 text-[12.5px] text-muted-foreground">
                                Archive never deletes revisions. Save or reload
                                changes before archiving.
                            </p>
                        </div>
                    </section>
                </aside>
            </div>
        </template>
    </main>
</template>

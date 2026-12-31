<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Plus } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import SlidingPill from '@/components/ui/sliding-pill/SlidingPill.vue';
import { Switch } from '@/components/ui/switch';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import DraftTop from '@/components/website/DraftTop.vue';
import WebsiteReleasesButton from '@/components/website/WebsiteReleasesButton.vue';
import WebsiteSectionNav from '@/components/website/WebsiteSectionNav.vue';
import { formatDateTime } from '@/lib/presentation';
import { profileFields, weekdays } from '@/types/website';
import type {
    Day,
    Language,
    Profile,
    Revision,
    TextField,
} from '@/types/website';
import DraftPreview from './DraftPreview.vue';
const props = defineProps<{ profile: Profile }>();
defineOptions({
    layout: {
        breadcrumbs: [
            { title: 'Website drafts', href: '/website/branch-profiles' },
        ],
    },
});
const language = ref<Language>('en');
const blocked = ref(false);
const selected = ref<Revision | null>(null);
const values = () => {
    const draft = props.profile.drafts[language.value];
    const content = JSON.parse(
        JSON.stringify(draft.content),
    ) as typeof draft.content;

    // Stored international digits are displayed with + so editing uses the same strict input rules.
    if (content.whatsapp_number && !content.whatsapp_number.startsWith('60')) {
        content.whatsapp_number = `+${content.whatsapp_number}`;
    }

    return {
        expected_branch_id: props.profile.branch.id,
        lock_version: props.profile.lockVersion,
        idempotency_key: crypto.randomUUID(),
        language: language.value,
        content,
        hero_asset_public_id: draft.heroAssetPublicId,
    };
};
const form = useForm(values());
const adopt = () => {
    form.defaults(values());
    form.reset();
    form.clearErrors();
    selected.value = null;
    blocked.value = false;
};
const changeLanguage = (value: Language) => {
    if (form.isDirty || form.processing) {
        return;
    }

    language.value = value;
    adopt();
};
const preview = computed(
    () => selected.value ?? props.profile.drafts[language.value],
);
const save = () => {
    if (!blocked.value && props.profile.canManage) {
        form.post('/website/branch-profiles', {
            preserveScroll: true,
            onSuccess: async () => {
                await nextTick();
                adopt();
            },
        });
    }
};
const errors = computed(() => Object.values(form.errors));
const stop = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        selected.value = null;
        form.reset();

        for (const [key] of profileFields) {
            form.content[key] = '';
        }

        form.content.contact_blocks = [];

        for (const day of weekdays) {
            form.content.opening_hours[day] = {
                closed: false,
                open: '',
                close: '',
            };
        }

        form.hero_asset_public_id = null;
        form.idempotency_key = crypto.randomUUID();
    }
});
watch(() => props.profile.branch.id, adopt);
onUnmounted(stop);
// Page 132 layout C (owner, 8 Dec 2026): the page 130 and 131 frame, the fields grouped into sections.
const languageName = { en: 'English', bm: 'Bahasa Melayu' } as const;
const dayName: Record<Day, string> = {
    mon: 'Monday',
    tue: 'Tuesday',
    wed: 'Wednesday',
    thu: 'Thursday',
    fri: 'Friday',
    sat: 'Saturday',
    sun: 'Sunday',
};
const fieldLabel = Object.fromEntries(profileFields) as Record<
    TextField,
    string
>;
const sections: {
    value: string;
    label: string;
    fields: TextField[];
}[] = [
    {
        value: 'address',
        label: 'Name and address',
        fields: [
            'display_name',
            'address_line_1',
            'address_line_2',
            'postcode',
            'city',
            'state',
        ],
    },
    {
        value: 'contact',
        label: 'Contact',
        fields: ['public_phone', 'whatsapp_number', 'public_email'],
    },
    { value: 'hours', label: 'Opening hours', fields: ['hours_note'] },
    {
        value: 'getting',
        label: 'Getting there',
        fields: ['map_url', 'parking_notes', 'accessibility_notes'],
    },
    { value: 'photo', label: 'Photo', fields: [] },
];
const section = ref('address');
const showHelp = ref(false);
const helpTab = ref('preview');
const missingName = (key: string) =>
    key.startsWith('opening_hours.')
        ? `${dayName[key.slice(14) as Day]} hours`
        : (fieldLabel[key as TextField] ?? key);
const summary = computed(() => {
    const missing = props.profile.drafts[language.value].missing;

    return missing.length
        ? `${languageName[language.value]} needs: ${missing.map(missingName).join(', ')}`
        : `${languageName[language.value]} is complete`;
});
const setOpen = (day: Day, open: boolean) => {
    form.content.opening_hours[day].closed = !open;

    if (!open) {
        form.content.opening_hours[day].open = '';
        form.content.opening_hours[day].close = '';
    }
};
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-full border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
</script>
<template>
    <Head title="Branch public profiles" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <PageHeader title="Website drafts">
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <template #actions>
                <WebsiteReleasesButton />
            </template>
        </PageHeader>
        <WebsiteSectionNav current="profiles" />
        <p v-if="blocked" role="status" :class="cardClass">
            Branch changed. Content and drafts cleared. Reload this page to
            continue.
        </p>
        <template v-else>
            <div
                class="flex min-w-0 flex-col gap-4"
                data-test="profile-columns"
            >
                <div class="min-w-0 space-y-4">
                    <DraftTop
                        :title="
                            form.content.display_name || profile.branch.name
                        "
                        :drafts="profile.drafts"
                        :summary="summary"
                        :language="language"
                        form-id="branch-profile-form"
                        :can-save="profile.canManage"
                        :busy="form.processing"
                        @preview="
                            helpTab = 'preview';
                            showHelp = true;
                        "
                    />
                    <p
                        v-if="!profile.canManage"
                        class="rounded-2xl bg-muted/60 p-3 text-sm"
                    >
                        View only. You can read drafts and revision history.
                    </p>
                    <div
                        v-if="errors.length"
                        role="alert"
                        class="rounded-2xl bg-destructive/10 p-3 text-sm text-destructive"
                    >
                        <p v-for="error in errors" :key="error">{{ error }}</p>
                    </div>
                    <form
                        id="branch-profile-form"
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
                                :tabs="sections"
                                label="Profile sections"
                                variant="pill"
                            />
                        </div>
                        <p
                            v-if="form.isDirty"
                            class="text-sm text-muted-foreground"
                        >
                            Save or reload before changing language. The preview
                            shows the saved revision.
                        </p>
                        <fieldset
                            :disabled="!profile.canManage || form.processing"
                            class="min-w-0"
                        >
                            <legend class="sr-only">
                                {{ language.toUpperCase() }} draft fields
                            </legend>
                            <div
                                v-for="part in sections"
                                v-show="section === part.value"
                                :key="part.value"
                                class="space-y-4"
                            >
                                <div v-if="part.value === 'hours'">
                                    <div
                                        v-for="day in weekdays"
                                        :key="day"
                                        class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 border-b border-border/70 py-2 last:border-b-0"
                                    >
                                        <span
                                            class="min-w-24 text-sm font-medium"
                                            >{{ dayName[day] }}</span
                                        >
                                        <div
                                            class="order-3 grid min-w-0 flex-1 basis-full grid-cols-2 gap-2 sm:order-none sm:basis-auto"
                                        >
                                            <label
                                                class="flex min-w-0 flex-col gap-1 text-xs whitespace-nowrap text-muted-foreground sm:flex-row sm:items-center sm:gap-2"
                                                ><span>Opens</span
                                                ><input
                                                    v-model="
                                                        form.content
                                                            .opening_hours[day]
                                                            .open
                                                    "
                                                    type="time"
                                                    :disabled="
                                                        form.content
                                                            .opening_hours[day]
                                                            .closed
                                                    "
                                                    :aria-label="`${dayName[day]} opens`"
                                                    :class="[
                                                        inputClass,
                                                        'text-foreground disabled:opacity-40 sm:mt-0!',
                                                    ]" /></label
                                            ><label
                                                class="flex min-w-0 flex-col gap-1 text-xs whitespace-nowrap text-muted-foreground sm:flex-row sm:items-center sm:gap-2"
                                                ><span>Closes</span
                                                ><input
                                                    v-model="
                                                        form.content
                                                            .opening_hours[day]
                                                            .close
                                                    "
                                                    type="time"
                                                    :disabled="
                                                        form.content
                                                            .opening_hours[day]
                                                            .closed
                                                    "
                                                    :aria-label="`${dayName[day]} closes`"
                                                    :class="[
                                                        inputClass,
                                                        'text-foreground disabled:opacity-40 sm:mt-0!',
                                                    ]"
                                            /></label>
                                        </div>
                                        <Switch
                                            class="ml-auto"
                                            :model-value="
                                                !form.content.opening_hours[day]
                                                    .closed
                                            "
                                            :label="`${dayName[day]} open`"
                                            on-word="Open"
                                            off-word="Closed"
                                            @update:model-value="
                                                setOpen(day, $event)
                                            "
                                        />
                                    </div>
                                    <p
                                        class="mt-2 text-[12.5px] text-muted-foreground"
                                    >
                                        Same-day hours only. Times may stay
                                        empty while the draft is incomplete.
                                    </p>
                                </div>
                                <div
                                    v-if="part.fields.length"
                                    class="grid min-w-0 gap-4 sm:grid-cols-2"
                                >
                                    <label
                                        v-for="key in part.fields"
                                        :key="key"
                                        class="block min-w-0 text-sm"
                                        :class="
                                            key === 'display_name' ||
                                            key === 'map_url' ||
                                            key.endsWith('_notes') ||
                                            key === 'hours_note'
                                                ? 'sm:col-span-2'
                                                : ''
                                        "
                                        ><span class="kp-count"
                                            >{{ fieldLabel[key]
                                            }}<span
                                                class="ml-2 text-xs font-normal text-muted-foreground tabular-nums"
                                                >{{
                                                    (form.content[key] ?? '')
                                                        .length
                                                }}/{{
                                                    profile.limits[key]
                                                }}</span
                                            ></span
                                        ><input
                                            v-model="form.content[key]"
                                            :name="key"
                                            :maxlength="profile.limits[key]"
                                            :class="inputClass"
                                    /></label>
                                </div>
                                <p
                                    v-if="part.value === 'contact'"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    Phone: public clinic contact only. WhatsApp:
                                    a Malaysian 01… number or a full
                                    +international number.
                                </p>
                                <p
                                    v-if="part.value === 'getting'"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    Map links must start with HTTPS.
                                </p>
                                <fieldset
                                    v-if="part.value === 'contact'"
                                    class="min-w-0 space-y-3 border-t border-border/70 pt-4"
                                >
                                    <legend class="sr-only">
                                        Extra contact details (up to 3)
                                    </legend>
                                    <p
                                        aria-hidden="true"
                                        class="text-[15px] font-semibold"
                                    >
                                        Extra contact details
                                        <span
                                            class="font-normal text-muted-foreground"
                                            >{{
                                                form.content.contact_blocks
                                                    .length
                                            }}
                                            of 3</span
                                        >
                                    </p>
                                    <div
                                        v-for="(block, index) in form.content
                                            .contact_blocks"
                                        :key="index"
                                        class="space-y-2 rounded-2xl bg-muted/50 p-3"
                                    >
                                        <label class="block text-sm"
                                            ><span class="kp-count"
                                                >Label<span
                                                    class="ml-2 text-xs font-normal text-muted-foreground tabular-nums"
                                                    >{{
                                                        block.label.length
                                                    }}/60</span
                                                ></span
                                            ><input
                                                v-model="block.label"
                                                maxlength="60"
                                                :class="inputClass" /></label
                                        ><label class="block text-sm"
                                            ><span class="kp-count"
                                                >Text<span
                                                    class="ml-2 text-xs font-normal text-muted-foreground tabular-nums"
                                                    >{{
                                                        block.text.length
                                                    }}/300</span
                                                ></span
                                            ><input
                                                v-model="block.text"
                                                maxlength="300"
                                                :class="inputClass" /></label
                                        ><Button
                                            type="button"
                                            variant="outline"
                                            class="rounded-full"
                                            @click="
                                                form.content.contact_blocks.splice(
                                                    index,
                                                    1,
                                                )
                                            "
                                            >Remove</Button
                                        >
                                    </div>
                                    <button
                                        v-if="
                                            form.content.contact_blocks.length <
                                            3
                                        "
                                        type="button"
                                        class="flex min-h-11 w-full items-center justify-center gap-1.5 rounded-2xl border border-dashed border-input text-sm text-muted-foreground hover:text-foreground lg:min-h-9"
                                        @click="
                                            form.content.contact_blocks.push({
                                                label: '',
                                                text: '',
                                            })
                                        "
                                    >
                                        <Plus
                                            class="size-4"
                                            aria-hidden="true"
                                        />Add contact
                                    </button>
                                </fieldset>
                                <label
                                    v-if="part.value === 'photo'"
                                    class="block text-sm"
                                    ><span>Main photo (optional)</span
                                    ><select
                                        v-model="form.hero_asset_public_id"
                                        :class="inputClass"
                                    >
                                        <option :value="null">No photo</option>
                                        <option
                                            v-for="asset in profile.assets"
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
                                <p
                                    v-if="part.value === 'photo'"
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    Photos come from the Media tab.
                                </p>
                            </div>
                        </fieldset>
                    </form>
                </div>
                <HrFormDialog
                    v-model:open="showHelp"
                    title="Preview and history"
                    :hero="{
                        label: 'Draft',
                        value: profile.branch.name,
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
                        <DraftPreview :revision="preview" />
                    </div>
                    <div v-show="helpTab === 'history'">
                        <section :class="['space-y-3']">
                            <ol
                                class="space-y-1 border-l-2 border-primary/60 pl-3"
                            >
                                <li
                                    v-for="revision in profile.history.data"
                                    :key="revision.id ?? 0"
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
                                        revision {{ revision.number }}
                                        <span
                                            class="block text-[12.5px] text-muted-foreground"
                                            >{{
                                                revision.isSeedCopy
                                                    ? 'First copy from branch details, not checked yet · '
                                                    : ''
                                            }}{{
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
                                v-if="profile.history.pages > 1"
                                class="flex flex-wrap gap-3 text-sm"
                            >
                                <Link
                                    v-if="profile.history.page > 1"
                                    :href="`/website/branch-profiles?page=${profile.history.page - 1}`"
                                    class="text-link"
                                    >Previous revisions</Link
                                ><span
                                    >{{ profile.history.page }} /
                                    {{ profile.history.pages }}</span
                                ><Link
                                    v-if="
                                        profile.history.page <
                                        profile.history.pages
                                    "
                                    :href="`/website/branch-profiles?page=${profile.history.page + 1}`"
                                    class="text-link"
                                    >Next revisions</Link
                                >
                            </nav>
                        </section>
                    </div>
                    <p v-if="helpTab === 'rules'" class="text-[13.5px]">
                        Each save keeps a new revision. English and Bahasa
                        Melayu are saved separately. Plain text only. Nothing is
                        public from here.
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
        </template>
    </main>
</template>

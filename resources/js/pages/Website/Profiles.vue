<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { formatDateTime } from '@/lib/presentation';
import { profileFields, weekdays } from '@/types/website';
import type { Language, Profile, Revision } from '@/types/website';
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
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
</script>
<template>
    <Head title="Branch public profiles" />
    <main
        class="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-6 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <Link
            href="/clinic-management"
            class="text-sm text-link underline-offset-4 hover:underline"
            >Clinic Management</Link
        >
        <PageHeader
            title="Branch public profiles"
            description="Private website drafts"
        >
            <template v-if="profile.canManage && !blocked" #actions>
                <Button
                    type="submit"
                    form="branch-profile-form"
                    :disabled="form.processing"
                    >Save {{ language.toUpperCase() }} draft</Button
                >
            </template>
        </PageHeader>
        <p class="rounded-[14px] bg-warning-wash p-4 text-sm text-warning">
            Nothing is public yet. Saving creates an immutable draft revision.
            This screen cannot publish.
        </p>
        <p v-if="blocked" role="status">
            Branch changed. Content and drafts cleared. Reload this page to
            continue.
        </p>
        <template v-else>
            <p
                v-if="!profile.canManage"
                class="rounded-[10px] border bg-card-quiet p-3 text-sm"
            >
                View only. You can read drafts and revision history.
            </p>
            <div
                v-if="errors.length"
                role="alert"
                class="rounded-[14px] border border-destructive bg-card p-3 text-destructive"
            >
                <p v-for="error in errors" :key="error">{{ error }}</p>
            </div>
            <div
                class="grid min-w-0 items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]"
            >
                <form
                    id="branch-profile-form"
                    class="min-w-0 space-y-4"
                    @submit.prevent="save"
                >
                    <fieldset
                        :disabled="!profile.canManage || form.processing"
                        class="min-w-0 space-y-4"
                    >
                        <section
                            class="grid min-w-0 gap-4 rounded-[14px] border bg-card p-5 sm:grid-cols-2"
                        >
                            <div
                                class="flex flex-wrap items-center justify-between gap-3 sm:col-span-2"
                            >
                                <h2
                                    class="text-[19px] font-semibold tracking-[-0.02em]"
                                >
                                    {{ language.toUpperCase() }} draft fields
                                </h2>
                                <div
                                    class="inline-flex gap-1 rounded-full bg-muted p-1"
                                    role="group"
                                    aria-label="Draft language"
                                >
                                    <Button
                                        v-for="lang in ['en', 'bm'] as const"
                                        :key="lang"
                                        type="button"
                                        size="sm"
                                        :variant="
                                            language === lang
                                                ? 'outline'
                                                : 'ghost'
                                        "
                                        :class="
                                            language === lang
                                                ? 'border-transparent bg-card shadow-card'
                                                : ''
                                        "
                                        :aria-pressed="language === lang"
                                        :disabled="
                                            form.isDirty || form.processing
                                        "
                                        @click="changeLanguage(lang)"
                                        >{{
                                            lang === 'en'
                                                ? 'English (EN)'
                                                : 'Bahasa Melayu (BM)'
                                        }}</Button
                                    >
                                </div>
                            </div>
                            <p
                                v-if="form.isDirty"
                                class="text-sm text-muted-foreground sm:col-span-2"
                            >
                                Save or reload before changing language. The
                                preview shows the saved revision.
                            </p>
                            <label
                                v-for="[key, label] in profileFields.filter(
                                    ([name]) => name !== 'hours_note',
                                )"
                                :key="key"
                                class="block text-sm font-medium"
                                >{{ label }}
                                <span class="font-normal text-muted-foreground"
                                    >(max {{ profile.limits[key] }})</span
                                ><input
                                    v-model="form.content[key]"
                                    :name="key"
                                    :maxlength="profile.limits[key]"
                                    :class="inputClass"
                            /></label>
                            <p
                                class="text-[12.5px] text-muted-foreground sm:col-span-2"
                            >
                                Phone: public contact only. WhatsApp: Malaysian
                                01… or an explicit +international number. Map
                                links must use HTTPS. No HTML or hidden control
                                characters.
                            </p>
                        </section>
                        <fieldset
                            class="min-w-0 space-y-2 rounded-[14px] border bg-card p-5"
                        >
                            <legend class="sr-only">Opening hours</legend>
                            <p
                                aria-hidden="true"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Opening hours
                            </p>
                            <div
                                v-for="day in weekdays"
                                :key="day"
                                class="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1 border-b py-2 last:border-b-0"
                            >
                                <span
                                    class="min-w-24 text-sm font-medium capitalize"
                                    >{{ day }}</span
                                >
                                <div
                                    v-if="
                                        !form.content.opening_hours[day].closed
                                    "
                                    class="order-3 grid min-w-0 flex-1 basis-full grid-cols-2 gap-2 sm:order-none sm:basis-auto"
                                >
                                    <label
                                        class="flex min-w-0 flex-col gap-1 text-xs whitespace-nowrap sm:flex-row sm:items-center sm:gap-2"
                                        >Open<input
                                            v-model="
                                                form.content.opening_hours[day]
                                                    .open
                                            "
                                            type="time"
                                            :aria-label="`${day} open`"
                                            :class="[
                                                inputClass,
                                                'sm:mt-0!',
                                            ]" /></label
                                    ><label
                                        class="flex min-w-0 flex-col gap-1 text-xs whitespace-nowrap sm:flex-row sm:items-center sm:gap-2"
                                        >Close<input
                                            v-model="
                                                form.content.opening_hours[day]
                                                    .close
                                            "
                                            type="time"
                                            :aria-label="`${day} close`"
                                            :class="[inputClass, 'sm:mt-0!']"
                                    /></label>
                                </div>
                                <label
                                    class="ml-auto flex min-h-11 items-center gap-2 text-sm lg:min-h-9"
                                    ><input
                                        v-model="
                                            form.content.opening_hours[day]
                                                .closed
                                        "
                                        type="checkbox"
                                        @change="
                                            () => {
                                                if (
                                                    form.content.opening_hours[
                                                        day
                                                    ].closed
                                                ) {
                                                    form.content.opening_hours[
                                                        day
                                                    ].open = '';
                                                    form.content.opening_hours[
                                                        day
                                                    ].close = '';
                                                }
                                            }
                                        "
                                    />Closed</label
                                >
                            </div>
                            <p class="text-xs text-muted-foreground">
                                Same-day hours only. Both times may be empty in
                                an incomplete draft.
                            </p>
                            <label class="block text-sm font-medium"
                                >Opening hours note
                                <span class="font-normal text-muted-foreground"
                                    >(max {{ profile.limits.hours_note }})</span
                                ><input
                                    v-model="form.content.hours_note"
                                    name="hours_note"
                                    :maxlength="profile.limits.hours_note"
                                    :class="inputClass"
                            /></label>
                        </fieldset>
                        <label
                            class="block rounded-[14px] border bg-card p-5 text-sm font-medium"
                            >Hero image (optional)<select
                                v-model="form.hero_asset_public_id"
                                :class="inputClass"
                            >
                                <option :value="null">No image</option>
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
                        <fieldset
                            class="space-y-3 rounded-[14px] border bg-card p-5"
                        >
                            <legend class="sr-only">
                                Contact blocks (up to 3)
                            </legend>
                            <p
                                aria-hidden="true"
                                class="text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Contact blocks (up to 3)
                            </p>
                            <div
                                v-for="(block, index) in form.content
                                    .contact_blocks"
                                :key="index"
                                class="space-y-2 rounded-[10px] border bg-card-quiet p-3"
                            >
                                <label class="block text-sm"
                                    >Label (max 60)<input
                                        v-model="block.label"
                                        maxlength="60"
                                        :class="inputClass" /></label
                                ><label class="block text-sm"
                                    >Text (max 300)<input
                                        v-model="block.text"
                                        maxlength="300"
                                        :class="inputClass" /></label
                                ><Button
                                    type="button"
                                    variant="outline"
                                    @click="
                                        form.content.contact_blocks.splice(
                                            index,
                                            1,
                                        )
                                    "
                                    >Remove block</Button
                                >
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                :disabled="
                                    form.content.contact_blocks.length >= 3
                                "
                                @click="
                                    form.content.contact_blocks.push({
                                        label: '',
                                        text: '',
                                    })
                                "
                                >Add contact block</Button
                            >
                        </fieldset>
                    </fieldset>
                </form>
                <div class="min-w-0 space-y-5">
                    <section class="rounded-[14px] border bg-card p-5">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Completeness
                        </h2>
                        <ul class="mt-3 space-y-2 text-sm">
                            <li
                                v-for="lang in ['en', 'bm'] as const"
                                :key="lang"
                                class="flex min-h-9 items-center justify-between gap-3"
                            >
                                <span>{{
                                    lang === 'en'
                                        ? 'English complete'
                                        : 'Bahasa Melayu complete'
                                }}</span>
                                <StatusBadge
                                    :status="lang"
                                    :tone="
                                        profile.drafts[lang].missing.length
                                            ? 'warning'
                                            : 'success'
                                    "
                                    :label="
                                        profile.drafts[lang].missing.length
                                            ? `${profile.drafts[lang].missing.length} missing`
                                            : 'Complete'
                                    "
                                />
                            </li>
                        </ul>
                        <p class="mt-3 text-[12.5px] text-muted-foreground">
                            Revision {{ profile.drafts[language].number }} ·
                            {{ language.toUpperCase() }} draft
                        </p>
                    </section>
                    <DraftPreview :revision="preview" />
                    <section class="rounded-[14px] border bg-card p-5">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Revision history · read only
                        </h2>
                        <ul class="mt-3 space-y-2">
                            <li
                                v-for="revision in profile.history.data"
                                :key="revision.id ?? 0"
                            >
                                <button
                                    class="w-full rounded-[10px] border bg-card-quiet px-3 py-2 text-left text-sm hover:bg-muted"
                                    @click="selected = revision"
                                >
                                    {{ revision.language.toUpperCase() }} ·
                                    revision {{ revision.number
                                    }}{{
                                        revision.isSeedCopy
                                            ? ' · unreviewed seed'
                                            : ''
                                    }}
                                    · {{ formatDateTime(revision.createdAt) }}
                                </button>
                            </li>
                        </ul>
                        <Button
                            v-if="selected"
                            class="mt-3"
                            variant="outline"
                            @click="selected = null"
                            >Show current saved draft</Button
                        >
                        <nav
                            v-if="profile.history.pages > 1"
                            class="mt-3 flex flex-wrap gap-3 text-sm"
                        >
                            <Link
                                v-if="profile.history.page > 1"
                                :href="`/website/branch-profiles?page=${profile.history.page - 1}`"
                                >Previous</Link
                            ><span
                                >{{ profile.history.page }} /
                                {{ profile.history.pages }}</span
                            ><Link
                                v-if="
                                    profile.history.page < profile.history.pages
                                "
                                :href="`/website/branch-profiles?page=${profile.history.page + 1}`"
                                >Next</Link
                            >
                        </nav>
                    </section>
                </div>
            </div>
        </template>
    </main>
</template>

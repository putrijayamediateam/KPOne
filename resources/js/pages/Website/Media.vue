<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ImageUp, Lock } from '@lucide/vue';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import { Switch } from '@/components/ui/switch';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import WebsiteReleasesButton from '@/components/website/WebsiteReleasesButton.vue';
import WebsiteSectionNav from '@/components/website/WebsiteSectionNav.vue';
import type { Asset } from '@/types/website';
const props = defineProps<{
    library: {
        branchId: number;
        limits: { bytes: number; dimension: number; pixels: number };
        assets: Asset[];
        page: number;
        pages: number;
    };
}>();
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Website media', href: '/website/media' }],
    },
});
const blocked = ref(false);
const filter = ref('all');
const shown = computed(() =>
    props.library.assets.filter(
        (asset) =>
            filter.value === 'all' ||
            (filter.value === 'retired') === asset.retired,
    ),
);
const count = (kind: 'all' | 'active' | 'retired') =>
    props.library.assets.filter(
        (asset) => kind === 'all' || (kind === 'retired') === asset.retired,
    ).length;
const fileInput = ref<HTMLInputElement | null>(null);
// A local preview of the chosen file; nothing leaves the browser until Upload.
const chosenUrl = ref<string | null>(null);
const choose = (file: File | null) => {
    if (chosenUrl.value) {
        URL.revokeObjectURL(chosenUrl.value);
    }

    chosenUrl.value = file ? URL.createObjectURL(file) : null;
};
const values = () => ({
    expected_branch_id: props.library.branchId,
    lock_version: 0,
    idempotency_key: crypto.randomUUID(),
    image: null as File | null,
    alt_en: '',
    alt_bm: '',
    rights_reference: '',
    identifiable_person: false,
    consent_reference: '',
});
const form = useForm(values());
const retirement = useForm({
    expected_branch_id: props.library.branchId,
    lock_version: 1,
    idempotency_key: crypto.randomUUID(),
});
const errors = computed(() => [
    ...Object.values(form.errors),
    ...Object.values(retirement.errors),
]);
const clear = () => {
    form.defaults(values());
    form.reset();
    form.clearErrors();
    retirement.reset();
    retirement.clearErrors();

    if (fileInput.value) {
        fileInput.value.value = '';
    }

    choose(null);
};
const upload = () => {
    if (!blocked.value) {
        form.post('/website/media', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: async () => {
                await nextTick();
                clear();
            },
        });
    }
};
// Page 135 (owner pick C, 8 Dec 2026): retiring cannot be undone here, so it asks first.
const retireTarget = ref<Asset | null>(null);
const retire = (asset: Asset) => {
    if (blocked.value || asset.retired) {
        return;
    }

    retirement.expected_branch_id = props.library.branchId;
    retirement.lock_version = asset.lockVersion;
    retirement.idempotency_key = crypto.randomUUID();
    retirement.post(`/website/media/${asset.publicId}/retire`, {
        preserveScroll: true,
        onSuccess: () => {
            retireTarget.value = null;
        },
    });
};
const stop = router.on('start', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        clear();
    }
});
watch(
    () => props.library.branchId,
    () => {
        clear();
        blocked.value = false;
    },
);
onUnmounted(stop);
onUnmounted(() => choose(null));
const filterTabs = computed(() => [
    { value: 'all', label: 'All', count: count('all') },
    { value: 'active', label: 'Active', count: count('active') },
    { value: 'retired', label: 'Retired', count: count('retired') },
]);
const withPerson = computed(
    () =>
        props.library.assets.filter((asset) => asset.identifiablePerson).length,
);
const fileType = (mime: string) =>
    ({ 'image/jpeg': 'JPG', 'image/png': 'PNG', 'image/webp': 'WebP' })[mime] ??
    mime;
const size = (bytes: number) =>
    bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-full border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
</script>
<template>
    <Head title="Website media library" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <PageHeader title="Website drafts">
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <template v-if="!blocked" #actions>
                <WebsiteReleasesButton />
                <Button
                    as="a"
                    href="#website-media-form"
                    variant="outline"
                    class="rounded-full xl:hidden"
                    >Upload image</Button
                >
            </template>
        </PageHeader>
        <WebsiteSectionNav current="media" />
        <p v-if="blocked" role="status" :class="cardClass">
            Branch changed. Loaded assets and upload drafts cleared. Reload to
            continue.
        </p>
        <template v-else>
            <div
                v-if="errors.length"
                role="alert"
                class="rounded-2xl bg-destructive/10 p-3 text-sm text-destructive"
            >
                <p v-for="error in errors" :key="error">{{ error }}</p>
            </div>
            <div
                class="grid min-w-0 items-start gap-4 xl:grid-cols-[minmax(0,1fr)_340px]"
                data-test="media-columns"
            >
                <div class="min-w-0 space-y-4">
                    <section
                        class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                        data-test="media-top-card"
                    >
                        <div
                            class="flex min-w-0 flex-wrap items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <h2
                                    class="text-[19px] font-semibold tracking-[-0.01em]"
                                >
                                    Media library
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
                                        />Nothing is public yet.
                                        <span
                                            class="text-link underline-offset-4 hover:underline"
                                            >Rules</span
                                        >
                                    </summary>
                                    <p class="mt-2 max-w-prose">
                                        Private website media only. Nothing is
                                        public yet. Retiring an asset prevents
                                        new attachments. Existing draft
                                        revisions keep their image. There is no
                                        hard-delete action.
                                    </p>
                                </details>
                            </div>
                            <OperationalTabs
                                v-if="library.assets.length"
                                v-model="filter"
                                :tabs="filterTabs"
                                label="Show images"
                                variant="pill"
                            />
                        </div>
                        <div
                            class="mt-4 grid grid-cols-2 gap-2.5 md:grid-cols-4"
                        >
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ count('all') }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    On this page
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ count('active') }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Can be attached
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ withPerson }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Show a person
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ count('retired') }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Retired
                                </p>
                            </div>
                        </div>
                    </section>
                    <p
                        v-if="!library.assets.length"
                        :class="[cardClass, 'text-sm text-muted-foreground']"
                    >
                        No images yet. Upload one; it stays private.
                    </p>
                    <p
                        v-else-if="!shown.length"
                        :class="[cardClass, 'text-sm text-muted-foreground']"
                    >
                        No {{ filter }} images on this page.
                    </p>
                    <div
                        class="grid min-w-0 gap-4 md:grid-cols-2 xl:grid-cols-3"
                    >
                        <article
                            v-for="asset in shown"
                            :key="asset.publicId"
                            class="min-w-0 overflow-hidden rounded-2xl bg-card shadow-card dark:ring-1 dark:ring-white/5"
                            :class="asset.retired ? 'opacity-70' : ''"
                        >
                            <img
                                :src="`/website/media/${asset.publicId}/image`"
                                :alt="asset.altEn"
                                class="aspect-[4/3] w-full bg-muted object-contain"
                            />
                            <div class="space-y-2 p-4 text-sm">
                                <div>
                                    <p class="font-medium">
                                        {{ asset.altEn }}
                                    </p>
                                    <p
                                        class="text-[12.5px] text-muted-foreground"
                                    >
                                        BM: {{ asset.altBm }}
                                    </p>
                                </div>
                                <p class="text-[12.5px] text-muted-foreground">
                                    {{ fileType(asset.mime) }} ·
                                    {{ asset.width }} × {{ asset.height }} ·
                                    {{ size(asset.bytes) }}
                                </p>
                                <div class="flex flex-wrap gap-1.5">
                                    <span
                                        class="rounded-xl bg-muted px-2.5 py-0.5 text-[12px]"
                                        :title="`Rights: ${asset.rightsReference}`"
                                        >Rights:
                                        {{ asset.rightsReference }}</span
                                    >
                                    <span
                                        v-if="asset.identifiablePerson"
                                        class="rounded-xl bg-amber-500/12 px-2.5 py-0.5 text-[12px] text-amber-800 dark:text-amber-300"
                                        >Person · consent
                                        {{ asset.consentReference }}</span
                                    >
                                    <StatusBadge
                                        v-if="asset.retired"
                                        status="retired"
                                        tone="neutral"
                                        label="Retired · cannot be attached"
                                    />
                                </div>
                                <details
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    <summary class="cursor-pointer">
                                        Show details
                                    </summary>
                                    <p class="mt-1">
                                        Sanitised file: {{ asset.mime }} ·
                                        {{ asset.bytes }} bytes
                                    </p>
                                    <p class="mt-1 font-mono text-xs break-all">
                                        SHA-256 {{ asset.sha256 }}
                                    </p>
                                </details>
                                <Button
                                    v-if="!asset.retired"
                                    variant="outline"
                                    class="rounded-full"
                                    :disabled="retirement.processing"
                                    @click="retireTarget = asset"
                                    >Retire…</Button
                                >
                            </div>
                        </article>
                    </div>
                    <nav
                        v-if="library.pages > 1"
                        class="flex flex-wrap items-center gap-3 text-sm"
                    >
                        <Link
                            v-if="library.page > 1"
                            :href="`/website/media?page=${library.page - 1}`"
                            class="text-link"
                            >Previous</Link
                        ><span class="text-muted-foreground"
                            >{{ library.page }} / {{ library.pages }}</span
                        ><Link
                            v-if="library.page < library.pages"
                            :href="`/website/media?page=${library.page + 1}`"
                            class="text-link"
                            >Next</Link
                        >
                    </nav>
                </div>
                <form
                    id="website-media-form"
                    :class="[cardClass, 'space-y-3 xl:sticky xl:top-4']"
                    @submit.prevent="upload"
                >
                    <div>
                        <h2 class="text-[15px] font-semibold">
                            Upload an image
                        </h2>
                        <p class="text-[12.5px] text-muted-foreground">
                            It stays private. The image is re-encoded without
                            hidden data; the original is not kept.
                        </p>
                    </div>
                    <label
                        class="flex min-h-32 cursor-pointer flex-col items-center justify-center gap-1.5 rounded-2xl border-[1.5px] border-dashed border-input p-3 text-center text-sm text-muted-foreground focus-within:ring-2 focus-within:ring-ring hover:bg-muted/50"
                    >
                        <img
                            v-if="chosenUrl"
                            :src="chosenUrl"
                            alt="Chosen image"
                            class="max-h-40 rounded-xl object-contain"
                        />
                        <ImageUp v-else class="size-6" aria-hidden="true" />
                        <span class="font-medium text-foreground">{{
                            form.image ? form.image.name : 'Choose an image'
                        }}</span>
                        <span class="text-[12px]"
                            >JPG, PNG or still WebP · up to 5 MB,
                            {{ library.limits.dimension }} pixels per side and
                            12 million pixels</span
                        >
                        <input
                            ref="fileInput"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="sr-only"
                            @change="
                                form.image =
                                    ($event.target as HTMLInputElement)
                                        .files?.[0] ?? null;
                                choose(form.image);
                            "
                        />
                    </label>
                    <label class="block min-w-0 text-sm"
                        ><span class="flex justify-between gap-2"
                            >Alt text (English)<span
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ form.alt_en.length }}/200</span
                            ></span
                        ><input
                            v-model="form.alt_en"
                            maxlength="200"
                            required
                            :class="inputClass"
                    /></label>
                    <label class="block min-w-0 text-sm"
                        ><span class="flex justify-between gap-2"
                            >Alt text (Bahasa Melayu)<span
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ form.alt_bm.length }}/200</span
                            ></span
                        ><input
                            v-model="form.alt_bm"
                            maxlength="200"
                            required
                            :class="inputClass"
                    /></label>
                    <label class="block min-w-0 text-sm"
                        ><span class="flex justify-between gap-2"
                            >Rights reference<span
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ form.rights_reference.length }}/200</span
                            ></span
                        ><input
                            v-model="form.rights_reference"
                            maxlength="200"
                            required
                            :class="inputClass"
                    /></label>
                    <div
                        class="flex min-w-0 flex-wrap items-center justify-between gap-3 rounded-2xl bg-muted/50 p-3"
                    >
                        <span class="text-sm"
                            >Shows an identifiable person</span
                        >
                        <Switch
                            :model-value="form.identifiable_person"
                            label="This image includes an identifiable person"
                            on-word="Yes"
                            off-word="No"
                            @update:model-value="
                                form.identifiable_person = $event
                            "
                        />
                    </div>
                    <label
                        v-if="form.identifiable_person"
                        class="block min-w-0 text-sm"
                        ><span class="flex justify-between gap-2"
                            >Consent reference (required for an identifiable
                            person)<span
                                class="text-xs text-muted-foreground tabular-nums"
                                >{{ form.consent_reference.length }}/200</span
                            ></span
                        ><input
                            v-model="form.consent_reference"
                            maxlength="200"
                            required
                            :class="inputClass"
                    /></label>
                    <Button
                        type="submit"
                        size="lg"
                        class="w-full rounded-full"
                        :disabled="form.processing || !form.image"
                        >Upload private image</Button
                    >
                    <p
                        v-if="!form.image"
                        class="text-center text-[12.5px] text-muted-foreground"
                    >
                        Choose an image and fill the required fields.
                    </p>
                </form>
            </div>
            <OperationalConfirmDialog
                :open="retireTarget !== null"
                title="Retire this image?"
                description="It can no longer be attached to drafts. Drafts that already use it keep it. This cannot be undone here."
                :hero="{
                    label: 'Image',
                    value: retireTarget?.altEn,
                    detail: 'Website',
                }"
                confirm-label="Retire image"
                processing-label="Retiring…"
                :processing="retirement.processing"
                destructive
                @update:open="!$event && (retireTarget = null)"
                @confirm="retireTarget && retire(retireTarget)"
            />
        </template>
    </main>
</template>

<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { computed, nextTick, onUnmounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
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
const filter = ref<'all' | 'active' | 'retired'>('all');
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
const retire = (asset: Asset) => {
    if (blocked.value || asset.retired) {
        return;
    }

    retirement.expected_branch_id = props.library.branchId;
    retirement.lock_version = asset.lockVersion;
    retirement.idempotency_key = crypto.randomUUID();
    retirement.post(`/website/media/${asset.publicId}/retire`, {
        preserveScroll: true,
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
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
</script>
<template>
    <Head title="Website media library" />
    <main
        class="mx-auto flex w-full max-w-7xl min-w-0 flex-1 flex-col gap-6 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <Link
            href="/clinic-management"
            class="text-sm text-link underline-offset-4 hover:underline"
            >Clinic Management</Link
        >
        <PageHeader
            title="Media library"
            description="Private website media only. Nothing is public yet."
        >
            <template v-if="!blocked" #actions>
                <Button as="a" href="#website-media-form" variant="outline"
                    >Go to upload</Button
                >
            </template>
        </PageHeader>
        <WebsiteSectionNav current="media" />
        <p v-if="blocked" role="status">
            Branch changed. Loaded assets and upload drafts cleared. Reload to
            continue.
        </p>
        <template v-else>
            <div
                v-if="errors.length"
                role="alert"
                class="rounded-[14px] border border-destructive bg-card p-3 text-destructive"
            >
                <p v-for="error in errors" :key="error">{{ error }}</p>
            </div>
            <p class="text-sm text-muted-foreground">
                Retiring an asset prevents new attachments. Existing draft
                revisions keep their image. There is no hard-delete action.
            </p>
            <p
                v-if="!library.assets.length"
                class="rounded-[14px] border bg-card p-6 text-sm text-muted-foreground"
            >
                No images yet. Upload one below; it stays private.
            </p>
            <div
                v-if="library.assets.length"
                class="inline-flex w-fit max-w-full gap-1 overflow-x-auto rounded-full bg-muted p-1"
                role="group"
                aria-label="Show images"
            >
                <Button
                    v-for="[kind, text] in [
                        ['all', 'All'],
                        ['active', 'Active'],
                        ['retired', 'Retired'],
                    ] as const"
                    :key="kind"
                    type="button"
                    size="sm"
                    :variant="filter === kind ? 'outline' : 'ghost'"
                    :class="
                        filter === kind
                            ? 'border-transparent bg-card shadow-card'
                            : ''
                    "
                    :aria-pressed="filter === kind"
                    @click="filter = kind"
                    >{{ text }} {{ count(kind) }}</Button
                >
            </div>
            <div class="grid min-w-0 gap-5 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="asset in shown"
                    :key="asset.publicId"
                    class="min-w-0 space-y-3 rounded-[14px] border bg-card p-4"
                >
                    <img
                        :src="`/website/media/${asset.publicId}/image`"
                        :alt="asset.altEn"
                        class="aspect-[4/3] w-full rounded-[10px] bg-card-quiet object-contain"
                    />
                    <p v-if="asset.retired" class="font-semibold">
                        <StatusBadge
                            status="retired"
                            tone="neutral"
                            label="Retired · cannot be attached"
                        />
                    </p>
                    <dl
                        class="space-y-2 text-sm [overflow-wrap:anywhere] break-words"
                    >
                        <div>
                            <dt class="text-muted-foreground">Alt · EN</dt>
                            <dd>{{ asset.altEn }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Alt · BM</dt>
                            <dd>{{ asset.altBm }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">Rights</dt>
                            <dd>{{ asset.rightsReference }}</dd>
                        </div>
                        <div v-if="asset.identifiablePerson">
                            <dt class="text-muted-foreground">
                                Identifiable person · consent reference
                            </dt>
                            <dd>{{ asset.consentReference }}</dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">
                                Sanitised file
                            </dt>
                            <dd>
                                {{ asset.mime }} · {{ asset.width }} ×
                                {{ asset.height }} · {{ asset.bytes }} bytes
                            </dd>
                        </div>
                        <div>
                            <dt class="text-muted-foreground">SHA-256</dt>
                            <dd class="font-mono text-xs">
                                {{ asset.sha256 }}
                            </dd>
                        </div>
                    </dl>
                    <Button
                        variant="outline"
                        :disabled="asset.retired || retirement.processing"
                        @click="retire(asset)"
                        >Retire asset</Button
                    >
                </article>
            </div>
            <form
                id="website-media-form"
                class="grid min-w-0 gap-4 rounded-[14px] border bg-card p-5 md:grid-cols-2"
                @submit.prevent="upload"
            >
                <h2 class="font-semibold md:col-span-2">
                    Upload a sanitised image
                </h2>
                <p class="text-sm text-muted-foreground md:col-span-2">
                    JPG, PNG or still WebP only. Maximum 5 MB,
                    {{ library.limits.dimension }} pixels per side and 12
                    million pixels. The image is decoded and re-encoded without
                    metadata; the original is not kept.
                </p>
                <label class="min-w-0 text-sm md:col-span-2"
                    >Image<input
                        ref="fileInput"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                        :class="[
                            inputClass,
                            'file:mr-3 file:rounded-full file:border-0 file:bg-muted file:px-3 file:py-1 file:text-sm file:font-medium file:text-foreground',
                        ]"
                        @change="
                            form.image =
                                ($event.target as HTMLInputElement)
                                    .files?.[0] ?? null
                        "
                /></label>
                <label class="min-w-0 text-sm"
                    >Alt text · EN (required, max 200)<input
                        v-model="form.alt_en"
                        maxlength="200"
                        required
                        :class="inputClass"
                /></label>
                <label class="min-w-0 text-sm"
                    >Alt text · BM (required, max 200)<input
                        v-model="form.alt_bm"
                        maxlength="200"
                        required
                        :class="inputClass"
                /></label>
                <label class="min-w-0 text-sm md:col-span-2"
                    >Rights reference (required, max 200)<input
                        v-model="form.rights_reference"
                        maxlength="200"
                        required
                        :class="inputClass"
                /></label>
                <label class="flex items-center gap-2 text-sm md:col-span-2"
                    ><input
                        v-model="form.identifiable_person"
                        type="checkbox"
                    />This image includes an identifiable person</label
                >
                <label class="min-w-0 text-sm md:col-span-2"
                    >Consent reference (max 200; required for an identifiable
                    person)<input
                        v-model="form.consent_reference"
                        maxlength="200"
                        :required="form.identifiable_person"
                        :class="inputClass"
                /></label>
                <div class="flex flex-wrap items-center gap-3 md:col-span-2">
                    <Button
                        type="submit"
                        :disabled="form.processing || !form.image"
                        >Upload private image</Button
                    >
                    <p
                        v-if="!form.image"
                        class="text-[12.5px] text-muted-foreground"
                    >
                        Choose an image and fill the required fields.
                    </p>
                </div>
            </form>
            <nav v-if="library.pages > 1" class="flex flex-wrap gap-3 text-sm">
                <Link
                    v-if="library.page > 1"
                    :href="`/website/media?page=${library.page - 1}`"
                    >Previous</Link
                ><span>{{ library.page }} / {{ library.pages }}</span
                ><Link
                    v-if="library.page < library.pages"
                    :href="`/website/media?page=${library.page + 1}`"
                    >Next</Link
                >
            </nav>
        </template>
    </main>
</template>

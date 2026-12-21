<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Lock } from '@lucide/vue';
import { computed, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import ReleaseStructuredValue from '@/components/website/ReleaseStructuredValue.vue';
import WebsiteBuilds from '@/components/website/WebsiteBuilds.vue';
import WebsiteReleaseTabs from '@/components/website/WebsiteReleaseTabs.vue';
import type { WebsiteBuildPage } from '@/types/website-builds';
import type { ReleaseItem, ReleasePage } from '@/types/website-releases';
const props = defineProps<{
    releases: ReleasePage;
    builds?: WebsiteBuildPage | null;
    outputPlans?: {
        id: number;
        number: string;
        release_number: string;
        state: string;
    }[];
}>();
defineOptions({
    layout: {
        breadcrumbs: [{ title: 'Website releases', href: '/website/releases' }],
    },
});
const page = ref<ReleasePage | null>(props.releases);
const blocked = ref(false);
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const fieldClass =
    'mt-1 block w-full min-w-0 rounded-2xl border border-input bg-background px-4 py-2.5 text-sm';
const stateTone = (state: string) =>
    state === 'approved'
        ? 'success'
        : state === 'prepared'
          ? 'warning'
          : 'neutral';
const typeNames: Record<string, string> = {
    branch_public_profile: 'Branch profile',
    doctor_profile: 'Doctor',
    career_posting: 'Job post',
    service_category: 'Service group',
    public_service: 'Service',
    promotion: 'Promotion',
    activity: 'Activity',
    faq: 'FAQ',
    little_shield: 'Little Shield',
};
const typeName = (type: string) => typeNames[type] ?? type.replaceAll('_', ' ');
// "08 Dec 2026 01:25:25 Asia/Kuala_Lumpur" -> "08 Dec 2026 01:25"
const shortTime = (at: string) => at.replace(/:\d\d \S+$/, '');
const itemName = (item: ReleaseItem) => {
    const field = ['display_name', 'title', 'name', 'question']
        .map((key) => item.projection[key])
        .find((value) => typeof value === 'string' && value.trim());

    return typeof field === 'string' ? field : typeName(item.type);
};
// One entry per content item, both saved languages side by side.
const groups = computed(() => {
    const byKey = new Map<string, ReleaseItem[]>();

    for (const item of page.value?.detail?.items ?? []) {
        byKey.set(item.key, [...(byKey.get(item.key) ?? []), item]);
    }

    return [...byKey.entries()].map(([key, items]) => ({
        key,
        type: items[0].type,
        name: itemName(
            items.find((item) => item.language === 'en') ?? items[0],
        ),
        items: [...items].sort((a, b) => b.language.localeCompare(a.language)),
    }));
});
const nameOf = (entry: string) =>
    groups.value.find((group) => group.key === entry.replace(/:(en|bm)$/, ''))
        ?.name ?? entry;
const changeLabel: Record<string, string> = {
    added: 'Added',
    changed: 'Changed',
    removed: 'Removed',
    branches: 'Branches changed',
    mediaAdded: 'Pictures added',
    mediaRemoved: 'Pictures removed',
};
const changes = computed(() =>
    Object.entries(page.value?.detail?.changes ?? {}).map(
        ([category, entries]) => ({
            category,
            label: changeLabel[category] ?? category,
            names: category.startsWith('media')
                ? entries.map((hash) => `Picture ${hash.slice(0, 8)}`)
                : [...new Set(entries.map(nameOf))],
        }),
    ),
);
const plansForRelease = computed(() =>
    (props.outputPlans ?? []).filter(
        (plan) => plan.release_number === page.value?.detail?.number,
    ),
);
const actionName = (action: string) =>
    action.charAt(0).toUpperCase() + action.slice(1);
const data = () => ({
    expected_branch_id: page.value?.branchId ?? 0,
    lock_version: page.value?.detail?.lockVersion ?? 0,
    idempotency_key: crypto.randomUUID(),
    manifest_hash: page.value?.detail?.hash ?? null,
    confirmation: '',
    reason: '',
});
const form = useForm(data());
watch(
    () => props.releases,
    (value) => {
        page.value = value;
        blocked.value = false;
        form.defaults(data());
        form.reset();
    },
);
const prepare = () => {
    if (!blocked.value) {
        form.transform((value) => ({
            ...value,
            lock_version: 0,
            manifest_hash: null,
        })).post('/website/releases', { preserveScroll: true });
    }
};
const decide = (operation: 'approve' | 'refuse' | 'withdraw') => {
    if (!blocked.value && page.value?.canApprove && page.value.detail) {
        form.transform((value) => value).post(
            `/website/releases/${page.value.detail.id}/${operation}`,
            { preserveScroll: true },
        );
    }
};
const remove = router.on('before', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        page.value = null;
        form.defaults({
            expected_branch_id: 0,
            lock_version: 0,
            idempotency_key: crypto.randomUUID(),
            manifest_hash: null,
            confirmation: '',
            reason: '',
        });
        form.reset();
        form.clearErrors();
    }
});
onUnmounted(remove);
</script>
<template>
    <Head title="Website releases"
        ><meta name="robots" content="noindex,nofollow"
    /></Head>
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-6 [overflow-wrap:anywhere] lg:px-8"
    >
        <PageHeader title="Website releases">
            <template #back>
                <BackLink
                    href="/website/branch-profiles"
                    label="Website drafts"
                />
            </template>
            <template #actions>
                <Button
                    v-if="page"
                    class="rounded-full"
                    :disabled="blocked || form.processing"
                    @click="prepare"
                    >Prepare release</Button
                >
            </template>
        </PageHeader>
        <WebsiteReleaseTabs current="releases" />
        <p v-if="blocked" role="status" :class="cardClass">
            Branch changed. Loaded content and confirmations were cleared.
            <Link
                href="/website/releases"
                class="text-link underline-offset-4 hover:underline"
                >Reload releases</Link
            >
        </p>
        <section
            v-if="Object.keys(form.errors).length"
            aria-live="polite"
            class="rounded-2xl bg-destructive/10 p-4 text-sm text-destructive"
        >
            <h2 class="font-semibold">This could not be done</h2>
            <ul class="mt-1 list-inside list-disc">
                <li
                    v-for="(message, key) in form.errors"
                    :key="key"
                    class="break-words"
                >
                    {{ message }}
                </li>
            </ul>
        </section>
        <div
            v-if="page"
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]"
            data-test="releases-columns"
        >
            <!-- The list of saved releases, as a rail. -->
            <section
                aria-label="Saved releases"
                :class="[cardClass, 'space-y-2 p-3 max-lg:order-3 sm:p-3']"
            >
                <h2 class="px-3 pt-1 text-[15px] font-semibold">
                    Saved releases
                </h2>
                <p
                    v-if="!page.releases.length"
                    class="rounded-xl bg-muted/60 p-4 text-sm text-muted-foreground"
                >
                    No release has been prepared. Only saved, complete EN and BM
                    content can be frozen.
                </p>
                <ul v-else class="-mx-1 divide-y divide-border/70">
                    <li v-for="release in page.releases" :key="release.id">
                        <Link
                            :href="`/website/releases/${release.id}`"
                            :aria-current="
                                release.id === page.detail?.id
                                    ? 'page'
                                    : undefined
                            "
                            class="block min-w-0 rounded-xl px-3 py-2.5 hover:bg-muted"
                            :class="
                                release.id === page.detail?.id
                                    ? 'bg-primary/10 text-link hover:bg-primary/10'
                                    : ''
                            "
                        >
                            <span
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <strong>{{ release.number }}</strong>
                                <StatusBadge
                                    :status="release.state"
                                    :tone="stateTone(release.state)"
                                />
                            </span>
                            <span
                                class="mt-1 block text-[12.5px] text-muted-foreground"
                                >{{ release.creator }} ·
                                {{ shortTime(release.createdAt) }}</span
                            >
                            <span
                                v-if="release.approver"
                                class="block text-[12.5px] text-muted-foreground"
                                >Approved by {{ release.approver }}</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>

            <!-- The chosen release. -->
            <div class="min-w-0 space-y-4">
                <section
                    v-if="!page.detail"
                    class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                >
                    <h2 class="text-[19px] font-semibold tracking-[-0.01em]">
                        Choose a release
                    </h2>
                    <p class="mt-1 text-sm text-muted-foreground">
                        Pick one from the list, or prepare a new release to
                        freeze the saved, complete drafts. Nothing is public;
                        approval covers the frozen contents, not future edits.
                    </p>
                </section>
                <template v-else>
                    <section
                        class="rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]"
                        data-test="releases-top-card"
                    >
                        <div
                            class="flex min-w-0 flex-wrap items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-[12.5px] font-medium text-muted-foreground"
                                >
                                    Release
                                </p>
                                <h2
                                    class="flex flex-wrap items-center gap-2 text-[21px] font-semibold tracking-[-0.01em]"
                                >
                                    {{ page.detail.number }}
                                    <StatusBadge
                                        :status="page.detail.state"
                                        :tone="stateTone(page.detail.state)"
                                    />
                                </h2>
                                <details
                                    class="mt-1 text-sm text-muted-foreground"
                                >
                                    <summary
                                        class="flex cursor-pointer list-none items-center gap-1.5"
                                    >
                                        <Lock
                                            class="size-3.5"
                                            aria-hidden="true"
                                        />Private evidence. Nothing is public.
                                        <span
                                            class="text-link underline-offset-4 hover:underline"
                                            >Rules</span
                                        >
                                    </summary>
                                    <p class="mt-2 max-w-prose">
                                        A structured preview only. Approval
                                        covers these exact frozen contents, not
                                        future edits. KPJaya does not verify
                                        medical wording, consent, rights or
                                        display-approval references.
                                    </p>
                                </details>
                            </div>
                            <Link
                                v-if="page.detail.state === 'approved'"
                                :href="`/website/releases/${page.detail.id}/output-plans`"
                                class="inline-flex min-h-11 items-center rounded-full bg-primary px-5 text-sm font-medium text-primary-foreground hover:bg-primary/90 max-sm:w-full max-sm:justify-center"
                                >Prepare output plan</Link
                            >
                        </div>
                        <div
                            class="mt-4 grid grid-cols-2 gap-2.5 md:grid-cols-4"
                        >
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ groups.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Items in EN and BM
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ page.detail.media.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Pictures
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p
                                    class="text-[17px] font-semibold"
                                    :class="
                                        page.detail.omissions.length
                                            ? 'text-amber-700 dark:text-amber-300'
                                            : ''
                                    "
                                >
                                    {{ page.detail.omissions.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Left out
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ page.detail.comparedTo }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Compared to
                                </p>
                            </div>
                        </div>
                        <details class="mt-3 text-sm text-muted-foreground">
                            <summary
                                class="cursor-pointer text-link underline-offset-4 hover:underline"
                            >
                                Show details
                            </summary>
                            <p class="mt-2 font-mono text-xs break-all">
                                Manifest SHA-256: {{ page.detail.hash }}
                            </p>
                            <p class="mt-1">
                                Times use the effective branch timezone. Stored
                                evidence uses UTC.
                            </p>
                        </details>
                    </section>

                    <section :class="[cardClass, 'space-y-3']">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            What changed
                            <span
                                class="text-sm font-normal text-muted-foreground"
                                >{{
                                    page.detail.comparedTo === 'First release'
                                        ? 'first release, so everything is new'
                                        : `since ${page.detail.comparedTo}`
                                }}</span
                            >
                        </h2>
                        <dl class="grid gap-2 sm:grid-cols-2">
                            <div
                                v-for="change in changes"
                                :key="change.category"
                                class="min-w-0 rounded-xl bg-muted/50 p-3 text-sm"
                            >
                                <dt class="font-medium">
                                    {{ change.label }}
                                    <span
                                        class="text-muted-foreground tabular-nums"
                                        >· {{ change.names.length }}</span
                                    >
                                </dt>
                                <dd
                                    class="mt-0.5 break-words text-muted-foreground"
                                >
                                    {{
                                        change.names.length
                                            ? change.names.join(', ')
                                            : 'None'
                                    }}
                                </dd>
                            </div>
                        </dl>
                    </section>

                    <section :class="[cardClass, 'space-y-3']">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Frozen content · EN and BM
                        </h2>
                        <details
                            v-for="group in groups"
                            :key="group.key"
                            class="rounded-xl border border-border/70"
                        >
                            <summary
                                class="flex min-h-11 cursor-pointer items-center justify-between gap-2 px-3 py-2"
                            >
                                <span class="min-w-0 font-medium">{{
                                    group.name
                                }}</span>
                                <span
                                    class="shrink-0 rounded-full bg-muted px-2 py-0.5 text-xs text-muted-foreground"
                                    >{{ typeName(group.type) }}</span
                                >
                            </summary>
                            <div
                                class="min-w-0 gap-4 p-3 pt-0 sm:grid lg:grid-cols-2"
                            >
                                <article
                                    v-for="item in group.items"
                                    :key="`${item.key}-${item.language}`"
                                    class="min-w-0 space-y-2 rounded-xl bg-muted/40 p-3 wrap-anywhere max-sm:mt-3"
                                >
                                    <h3
                                        class="text-[12.5px] font-semibold text-muted-foreground"
                                    >
                                        {{
                                            item.language === 'en'
                                                ? 'English'
                                                : 'Bahasa Melayu'
                                        }}
                                    </h3>
                                    <ReleaseStructuredValue
                                        :value="item.projection"
                                    />
                                </article>
                            </div>
                        </details>
                    </section>

                    <section :class="[cardClass, 'space-y-3']">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Pictures kept in this release
                        </h2>
                        <p
                            v-if="!page.detail.media.length"
                            class="text-sm text-muted-foreground"
                        >
                            No pictures in this release.
                        </p>
                        <div
                            v-else
                            class="grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-3"
                        >
                            <figure
                                v-for="asset in page.detail.media"
                                :key="asset.filename"
                                class="min-w-0 rounded-xl bg-muted/40 p-3"
                            >
                                <img
                                    :src="`/website/releases/${page.detail.id}/media/${asset.filename}`"
                                    :alt="asset.alt_en"
                                    class="max-h-48 w-full rounded-lg object-contain"
                                />
                                <figcaption class="mt-2 text-sm break-words">
                                    {{ asset.alt_en }}
                                    <span class="block text-muted-foreground"
                                        >{{ asset.alt_bm }} ·
                                        {{ asset.width }} ×
                                        {{ asset.height }}</span
                                    >
                                </figcaption>
                            </figure>
                        </div>
                    </section>

                    <section
                        v-if="page.detail.omissions.length"
                        :class="[cardClass, 'space-y-2']"
                    >
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Left out of this release
                        </h2>
                        <ul class="space-y-1 text-sm">
                            <li
                                v-for="item in page.detail.omissions"
                                :key="item.key"
                                class="break-words"
                            >
                                {{ typeName(item.type) }}
                                <span class="text-muted-foreground"
                                    >· {{ item.reason }}</span
                                >
                            </li>
                        </ul>
                    </section>
                </template>
            </div>

            <!-- The decision, output plans and history for the chosen release. -->
            <aside
                v-if="page.detail"
                class="min-w-0 space-y-4 lg:col-start-2 xl:col-start-3 xl:row-start-1"
            >
                <section
                    v-if="page.canApprove"
                    :class="[cardClass, 'space-y-3']"
                >
                    <h2 class="text-[15px] font-semibold">Director decision</h2>
                    <p
                        v-if="
                            page.detail.samePreparerApprover &&
                            (page.detail.state === 'prepared' ||
                                page.detail.actions.some(
                                    (action) => action.action === 'approved',
                                ))
                        "
                        class="rounded-xl bg-amber-500/12 p-3 text-sm text-amber-800 dark:text-amber-300"
                    >
                        {{
                            page.detail.state === 'prepared'
                                ? 'You prepared this release. If you approve it, the preparer and approver are the same person.'
                                : 'The same person prepared and approved this release.'
                        }}
                    </p>
                    <template v-if="page.detail.state === 'prepared'"
                        ><label class="block text-sm"
                            ><span
                                >Type {{ page.detail.number }} to approve</span
                            ><input
                                v-model="form.confirmation"
                                maxlength="30"
                                :class="[fieldClass, 'rounded-full']" /></label
                        ><Button
                            class="w-full rounded-full"
                            :disabled="
                                form.processing ||
                                form.confirmation !== page.detail.number
                            "
                            @click="decide('approve')"
                            >Approve exact contents</Button
                        >
                        <p
                            v-if="form.confirmation !== page.detail.number"
                            class="text-[12.5px] text-muted-foreground"
                        >
                            Type the release number to enable.
                        </p></template
                    ><template
                        v-if="
                            ['prepared', 'approved'].includes(page.detail.state)
                        "
                        ><label class="block text-sm"
                            ><span
                                >Reason for refusal or withdrawal
                                (required)</span
                            ><textarea
                                v-model="form.reason"
                                maxlength="300"
                                rows="3"
                                :class="fieldClass"
                            /><span
                                class="mt-1 block text-right text-xs text-muted-foreground tabular-nums"
                                >{{ form.reason.length }}/300</span
                            ></label
                        ><Button
                            variant="outline"
                            class="w-full rounded-full"
                            :disabled="form.processing || !form.reason.trim()"
                            @click="
                                decide(
                                    page!.detail!.state === 'prepared'
                                        ? 'refuse'
                                        : 'withdraw',
                                )
                            "
                            >{{
                                page.detail.state === 'prepared'
                                    ? 'Refuse release'
                                    : 'Withdraw approval'
                            }}</Button
                        ></template
                    >
                    <p v-else class="text-sm text-muted-foreground">
                        This release is closed. Prepare a new release to
                        continue.
                    </p>
                </section>
                <section
                    v-if="plansForRelease.length"
                    :class="[cardClass, 'space-y-2']"
                >
                    <h2 class="text-[15px] font-semibold">
                        Output plans for this release
                    </h2>
                    <ul class="space-y-1 text-sm">
                        <li v-for="plan in plansForRelease" :key="plan.id">
                            <Link
                                :href="`/website/releases/output-plans/${plan.id}`"
                                class="flex items-center justify-between gap-2 rounded-xl px-2 py-1.5 hover:bg-muted"
                                ><span class="text-link">{{ plan.number }}</span
                                ><StatusBadge
                                    :status="plan.state"
                                    :tone="stateTone(plan.state)"
                            /></Link>
                        </li>
                    </ul>
                </section>
                <section :class="[cardClass, 'space-y-3']">
                    <h2 class="text-[15px] font-semibold">Decision history</h2>
                    <ol class="space-y-2 border-l-2 border-primary/60 pl-3">
                        <li
                            v-for="(action, index) in page.detail.actions"
                            :key="index"
                            class="text-sm break-words"
                        >
                            <span class="font-medium">{{
                                actionName(action.action)
                            }}</span>
                            · {{ action.actor }}
                            <span
                                class="block text-[12.5px] text-muted-foreground"
                                >{{ shortTime(action.at) }}</span
                            >
                            <span
                                v-if="action.reason"
                                class="mt-1 block rounded-lg bg-muted/60 px-2 py-1"
                                >{{ action.reason }}</span
                            >
                        </li>
                    </ol>
                </section>
                <WebsiteBuilds v-if="props.builds" :builds="props.builds" />
            </aside>
        </div>
    </main>
</template>

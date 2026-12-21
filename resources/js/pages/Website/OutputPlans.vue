<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { Check, Circle, Lock } from '@lucide/vue';
import { computed, onUnmounted, ref, watch } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import { PageHeader } from '@/components/ui/page-header';
import { StatusBadge } from '@/components/ui/status';
import OperationalTabs from '@/components/ui/tabs/OperationalTabs.vue';
import ReleaseStructuredValue from '@/components/website/ReleaseStructuredValue.vue';
import WebsiteReleaseTabs from '@/components/website/WebsiteReleaseTabs.vue';
import type { OutputPlanPage } from '@/types/website-output-plans';
import type { ReleaseValue } from '@/types/website-releases';
const props = defineProps<{ outputPlans: OutputPlanPage }>();
defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Website output plans',
                href: '/website/releases/output-plans',
            },
        ],
    },
});
const page = ref<OutputPlanPage | null>(props.outputPlans);
const blocked = ref(false);
const section = ref('address');
const sectionTabs = [
    { value: 'address', label: 'Web address' },
    { value: 'aliases', label: 'Short addresses' },
    { value: 'pages', label: 'Pages' },
    { value: 'footer', label: 'Footer and logo' },
];
const kindGroups = [
    { kind: 'branch', label: 'Branches' },
    { kind: 'category', label: 'Service groups' },
    { kind: 'service', label: 'Services' },
];
const aliasPattern = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const aliasOk = (alias: string) =>
    alias.length >= 3 && aliasPattern.test(alias);
// "Klinik Putrijaya Cheras" -> "klinik-putrijaya-cheras"
const slugOf = (name: string) =>
    name
        .toLowerCase()
        .normalize('NFKD')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 60)
        .replace(/-+$/, '');
const detailContent = computed(() =>
    Object.fromEntries(
        Object.entries(page.value?.detail?.content ?? {}).filter(
            ([key]) => key !== 'aliases',
        ),
    ),
);
const text = (value: ReleaseValue | undefined) =>
    typeof value === 'string' ? value : '';
const field = (value: ReleaseValue | undefined, key: string) =>
    value && typeof value === 'object' && !Array.isArray(value)
        ? text(value[key])
        : '';
const frozenPages = computed(() => {
    const pages = page.value?.detail?.content.pages;

    return Array.isArray(pages)
        ? pages.map((key) => page.value?.labels[String(key)]?.en ?? key)
        : [];
});
const stateTone = (state: string) =>
    state === 'approved'
        ? 'success'
        : state === 'prepared'
          ? 'warning'
          : 'neutral';
const actionName = (action: string) =>
    action.charAt(0).toUpperCase() + action.slice(1);
// "08 Dec 2026 01:25:25 Asia/Kuala_Lumpur" -> "08 Dec 2026 01:25"
const shortTime = (at: string) => at.replace(/:\d\d \S+$/, '');
const values = () => ({
    expected_branch_id: page.value?.branchId ?? 0,
    release_id: page.value?.release?.id ?? 0,
    lock_version: page.value?.detail?.lockVersion ?? 0,
    plan_hash: page.value?.detail?.hash ?? null,
    idempotency_key: crypto.randomUUID(),
    confirmation: '',
    reason: '',
    content: {
        public_origin: '',
        aliases: Object.fromEntries(
            (page.value?.targets ?? []).map((t) => [t.key, '']),
        ) as Record<string, string>,
        pages: [] as string[],
        footer: { en: '', bm: '' },
        logo_public_id: null as string | null,
    },
});
const form = useForm(values());
const errorOf = (key: string) =>
    (form.errors as Record<string, string | undefined>)[key];
const filled = computed(
    () =>
        (page.value?.targets ?? []).filter((t) =>
            aliasOk(form.content.aliases[t.key] ?? ''),
        ).length,
);
const originOk = computed(() =>
    /^https:\/\/[a-z0-9-]+(\.[a-z0-9-]+)+$/i.test(form.content.public_origin),
);
const checklist = computed(() => [
    {
        label: 'Release approved',
        done: page.value?.release?.state === 'approved',
    },
    { label: 'Web address entered', done: originOk.value },
    {
        label: `Short addresses (${filled.value} of ${page.value?.targets.length ?? 0})`,
        done: filled.value === (page.value?.targets.length ?? 0),
    },
    { label: 'At least one page', done: form.content.pages.length > 0 },
]);
const fillFromNames = () => {
    for (const target of page.value?.targets ?? []) {
        if (!form.content.aliases[target.key]) {
            form.content.aliases[target.key] = slugOf(target.name);
        }
    }
};
watch(
    () => props.outputPlans,
    (value) => {
        page.value = value;
        blocked.value = false;
        form.defaults(values());
        form.reset();
        form.clearErrors();
    },
);
// Open the section that holds the first refused field.
watch(
    () => Object.keys(form.errors),
    (keys) => {
        const first = keys.find((key) => key.startsWith('content.'));

        if (first?.startsWith('content.aliases')) {
            section.value = 'aliases';
        } else if (first?.startsWith('content.pages')) {
            section.value = 'pages';
        } else if (first?.startsWith('content.public_origin')) {
            section.value = 'address';
        } else if (first) {
            section.value = 'footer';
        }
    },
);
const prepare = () => {
    if (!blocked.value && page.value?.release) {
        form.post(`/website/releases/${page.value.release.id}/output-plans`, {
            preserveScroll: true,
        });
    }
};
const decide = (operation: 'approve' | 'refuse' | 'withdraw') => {
    if (!blocked.value && page.value?.canApprove && page.value.detail) {
        form.post(
            `/website/releases/output-plans/${page.value.detail.id}/${operation}`,
            { preserveScroll: true },
        );
    }
};
const remove = router.on('before', (event) => {
    if (event.detail.visit.url.pathname === '/branch-context') {
        blocked.value = true;
        page.value = null;
        form.defaults(values());
        form.reset();
        form.clearErrors();
    }
});
onUnmounted(remove);
const cardClass =
    'min-w-0 rounded-2xl bg-card p-4 shadow-card sm:p-5 dark:ring-1 dark:ring-white/5';
const topClass =
    'rounded-2xl bg-[linear-gradient(160deg,rgba(0,122,255,0.16),rgba(0,98,204,0.05))] p-4 shadow-card sm:p-5 dark:bg-[linear-gradient(160deg,rgba(0,122,255,0.30),rgba(0,98,204,0.10))]';
const inputClass =
    'mt-1 min-h-11 w-full min-w-0 rounded-full border border-input bg-field-fill px-4 py-2 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-9';
const areaClass =
    'mt-1 w-full min-w-0 rounded-2xl border border-input bg-field-fill px-4 py-2.5 text-sm focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const counterClass =
    'mt-1 block text-right text-xs text-muted-foreground tabular-nums';
</script>
<template>
    <Head title="Website output plans"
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
        </PageHeader>
        <WebsiteReleaseTabs current="plans" />
        <p v-if="blocked" role="status" :class="cardClass">
            Branch changed. Loaded content and drafts were cleared.
            <Link
                href="/website/releases/output-plans"
                class="text-link underline-offset-4 hover:underline"
                >Reload plans</Link
            >
        </p>
        <section
            v-if="Object.keys(form.errors).length"
            role="alert"
            class="rounded-2xl bg-destructive/10 p-4 text-sm text-destructive"
        >
            <h2 class="font-semibold">This plan could not be saved</h2>
            <ul class="mt-1 list-inside list-disc">
                <li v-for="(error, key) in form.errors" :key="key">
                    {{ error }}
                </li>
            </ul>
        </section>
        <div
            v-if="page"
            class="grid min-w-0 items-start gap-4 lg:grid-cols-[240px_minmax(0,1fr)] xl:grid-cols-[240px_minmax(0,1fr)_320px]"
            data-test="output-plan-columns"
        >
            <!-- Saved plans, as a rail. -->
            <section
                aria-label="Saved output plans"
                :class="[cardClass, 'space-y-2 p-3 max-lg:order-3 sm:p-3']"
            >
                <h2 class="px-3 pt-1 text-[15px] font-semibold">
                    Saved output plans
                </h2>
                <p
                    v-if="page.release && !page.detail"
                    class="rounded-xl bg-primary/10 px-3 py-2.5 text-sm text-link"
                    aria-current="page"
                >
                    New plan for {{ page.release.number }}
                </p>
                <p
                    v-if="!page.plans.length"
                    class="rounded-xl bg-muted/60 p-4 text-sm text-muted-foreground"
                >
                    No output plan has been prepared. Prepare a plan from an
                    approved release.
                </p>
                <ul v-else class="-mx-1 divide-y divide-border/70">
                    <li v-for="plan in page.plans" :key="plan.id">
                        <Link
                            :href="`/website/releases/output-plans/${plan.id}`"
                            :aria-current="
                                plan.id === page.detail?.id ? 'page' : undefined
                            "
                            class="block min-w-0 rounded-xl px-3 py-2.5 wrap-anywhere hover:bg-muted"
                            :class="
                                plan.id === page.detail?.id
                                    ? 'bg-primary/10 text-link hover:bg-primary/10'
                                    : ''
                            "
                        >
                            <span
                                class="flex flex-wrap items-center justify-between gap-2"
                            >
                                <strong class="whitespace-nowrap">{{
                                    plan.number
                                }}</strong>
                                <StatusBadge
                                    :status="plan.state"
                                    :tone="stateTone(plan.state)"
                                />
                            </span>
                            <span
                                class="mt-1 block text-[12.5px] text-muted-foreground"
                                >For {{ plan.releaseNumber }} ·
                                {{ plan.creator }}</span
                            >
                            <span
                                v-if="plan.approver"
                                class="block text-[12.5px] text-muted-foreground"
                                >Approved by {{ plan.approver }}</span
                            >
                        </Link>
                    </li>
                </ul>
            </section>

            <!-- Nothing chosen yet. -->
            <section v-if="!page.release && !page.detail" :class="topClass">
                <h2 class="text-[19px] font-semibold tracking-[-0.01em]">
                    Choose a plan
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Nothing is public. This does not build a website. Pick a
                    plan from the list, or open an approved release and choose
                    Prepare output plan.
                </p>
                <Link
                    href="/website/releases"
                    class="mt-3 inline-flex min-h-11 items-center rounded-full bg-card px-5 text-sm font-medium text-link shadow-card hover:bg-muted lg:min-h-9"
                    >Open releases</Link
                >
            </section>

            <!-- Prepare a new plan. -->
            <template v-if="page.release && !page.detail">
                <form
                    id="website-output-plan-form"
                    class="min-w-0 space-y-4"
                    @submit.prevent="prepare"
                >
                    <section :class="topClass" data-test="output-plan-top-card">
                        <div
                            class="flex min-w-0 flex-wrap items-start justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <p
                                    class="text-[12.5px] font-medium text-muted-foreground"
                                >
                                    New output plan
                                </p>
                                <h2
                                    class="text-[21px] font-semibold tracking-[-0.01em]"
                                >
                                    For {{ page.release.number }}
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
                                        />Nothing is public.
                                        <span
                                            class="text-link underline-offset-4 hover:underline"
                                            >Rules</span
                                        >
                                    </summary>
                                    <p class="mt-2 max-w-prose">
                                        This does not build a website. A plan
                                        freezes site-level inputs only; no HTML
                                        output, artifact or deployment is
                                        created.
                                    </p>
                                </details>
                            </div>
                            <Button
                                type="submit"
                                size="lg"
                                class="rounded-full max-sm:w-full"
                                :disabled="form.processing"
                                >Prepare plan</Button
                            >
                        </div>
                        <div
                            class="mt-4 grid grid-cols-2 gap-2.5 md:grid-cols-4"
                        >
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ originOk ? 'Entered' : 'Not yet' }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Web address
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ filled }} of {{ page.targets.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Short addresses
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ form.content.pages.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Pages chosen
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{
                                        form.content.logo_public_id
                                            ? 'Chosen'
                                            : 'None'
                                    }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Logo
                                </p>
                            </div>
                        </div>
                        <div class="mt-4">
                            <OperationalTabs
                                v-model="section"
                                :tabs="sectionTabs"
                                label="Plan sections"
                                variant="pill"
                            />
                        </div>
                    </section>

                    <section
                        v-show="section === 'address'"
                        :class="[cardClass, 'space-y-2']"
                    >
                        <h3 class="text-[15px] font-semibold">Web address</h3>
                        <label class="block text-sm"
                            ><span>The address the site would use</span
                            ><input
                                v-model="form.content.public_origin"
                                type="text"
                                maxlength="100"
                                :class="inputClass"
                                placeholder="https://clinic.test"
                            /><span :class="counterClass"
                                >{{
                                    form.content.public_origin.length
                                }}/100</span
                            ></label
                        >
                        <p class="text-[12.5px] text-muted-foreground">
                            Start with https:// and give the host only: no page,
                            port or anything after it.
                        </p>
                        <p
                            v-if="errorOf('content.public_origin')"
                            class="text-sm text-destructive"
                        >
                            {{ errorOf('content.public_origin') }}
                        </p>
                    </section>

                    <section
                        v-show="section === 'aliases'"
                        :class="[cardClass, 'space-y-4']"
                    >
                        <div
                            class="flex flex-wrap items-start justify-between gap-2"
                        >
                            <div class="min-w-0">
                                <h3 class="text-[15px] font-semibold">
                                    Short addresses
                                </h3>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Every branch, service group and service
                                    needs one: 3 to 60 lowercase letters, digits
                                    and single hyphens.
                                </p>
                            </div>
                            <Button
                                type="button"
                                variant="outline"
                                class="rounded-full"
                                @click="fillFromNames"
                                >Fill empty ones from names</Button
                            >
                        </div>
                        <template v-for="group in kindGroups" :key="group.kind">
                            <fieldset
                                v-if="
                                    page.targets.some(
                                        (t) => t.kind === group.kind,
                                    )
                                "
                                class="min-w-0 space-y-3"
                            >
                                <legend
                                    class="mb-1 text-[12.5px] font-semibold text-muted-foreground"
                                >
                                    {{ group.label }}
                                </legend>
                                <label
                                    v-for="target in page.targets.filter(
                                        (t) => t.kind === group.kind,
                                    )"
                                    :key="target.key"
                                    class="block text-sm wrap-anywhere"
                                    >{{ target.name
                                    }}<input
                                        v-model="
                                            form.content.aliases[target.key]
                                        "
                                        type="text"
                                        maxlength="60"
                                        :class="inputClass"
                                        :aria-invalid="
                                            !!errorOf(
                                                `content.aliases.${target.key}`,
                                            )
                                        "
                                    /><span
                                        class="mt-1 flex justify-between gap-2 text-xs"
                                        ><span
                                            :class="
                                                errorOf(
                                                    `content.aliases.${target.key}`,
                                                )
                                                    ? 'text-destructive'
                                                    : form.content.aliases[
                                                            target.key
                                                        ] &&
                                                        !aliasOk(
                                                            form.content
                                                                .aliases[
                                                                target.key
                                                            ],
                                                        )
                                                      ? 'text-amber-700 dark:text-amber-300'
                                                      : 'text-muted-foreground'
                                            "
                                            >{{
                                                errorOf(
                                                    `content.aliases.${target.key}`,
                                                ) ??
                                                (form.content.aliases[
                                                    target.key
                                                ] &&
                                                !aliasOk(
                                                    form.content.aliases[
                                                        target.key
                                                    ],
                                                )
                                                    ? 'Use lowercase letters, digits and single hyphens.'
                                                    : '')
                                            }}</span
                                        ><span
                                            class="text-muted-foreground tabular-nums"
                                            >{{
                                                (
                                                    form.content.aliases[
                                                        target.key
                                                    ] ?? ''
                                                ).length
                                            }}/60</span
                                        ></span
                                    ></label
                                >
                            </fieldset>
                        </template>
                    </section>

                    <section
                        v-show="section === 'pages'"
                        :class="[cardClass, 'space-y-3']"
                    >
                        <div>
                            <h3 class="text-[15px] font-semibold">
                                Fixed pages
                            </h3>
                            <p class="text-[12.5px] text-muted-foreground">
                                Choose at least one. Greyed-out pages have no
                                content in this release.
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <label
                                v-for="(labels, key) in page.labels"
                                :key="key"
                                class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-full border border-input px-4 text-sm has-[:checked]:border-transparent has-[:checked]:bg-primary/10 has-[:checked]:text-link has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-50 lg:min-h-9"
                                ><input
                                    v-model="form.content.pages"
                                    type="checkbox"
                                    :value="key"
                                    :disabled="
                                        !page.availablePages.includes(key)
                                    "
                                />{{ labels.en }}
                                <span class="text-muted-foreground">{{
                                    labels.bm
                                }}</span
                                ><span
                                    v-if="!page.availablePages.includes(key)"
                                    class="text-xs text-muted-foreground"
                                    >· no content yet</span
                                ></label
                            >
                        </div>
                    </section>

                    <section
                        v-show="section === 'footer'"
                        :class="[cardClass, 'space-y-4']"
                    >
                        <h3 class="text-[15px] font-semibold">
                            Footer and logo
                        </h3>
                        <div class="grid min-w-0 gap-3 md:grid-cols-2">
                            <label class="block text-sm"
                                ><span>Footer line · English (optional)</span
                                ><textarea
                                    v-model="form.content.footer.en"
                                    maxlength="200"
                                    rows="2"
                                    :class="areaClass"
                                /><span :class="counterClass"
                                    >{{
                                        form.content.footer.en.length
                                    }}/200</span
                                ></label
                            >
                            <label class="block text-sm"
                                ><span
                                    >Footer line · Bahasa Melayu
                                    (optional)</span
                                ><textarea
                                    v-model="form.content.footer.bm"
                                    maxlength="200"
                                    rows="2"
                                    :class="areaClass"
                                /><span :class="counterClass"
                                    >{{
                                        form.content.footer.bm.length
                                    }}/200</span
                                ></label
                            >
                        </div>
                        <label class="block text-sm"
                            ><span>Logo (from the media library, optional)</span
                            ><select
                                v-model="form.content.logo_public_id"
                                :class="inputClass"
                            >
                                <option :value="null">No logo</option>
                                <option
                                    v-for="asset in page.assets"
                                    :key="asset.public_id"
                                    :value="asset.public_id"
                                >
                                    {{ asset.alt_en }} / {{ asset.alt_bm }}
                                </option>
                            </select></label
                        >
                        <details class="text-sm">
                            <summary
                                class="cursor-pointer text-link underline-offset-4 hover:underline"
                            >
                                Fixed design · kp-soft-v1
                            </summary>
                            <div class="mt-2 rounded-xl bg-muted/40 p-3">
                                <ReleaseStructuredValue
                                    :value="page.designProfile"
                                />
                            </div>
                        </details>
                    </section>
                </form>

                <aside
                    class="min-w-0 space-y-4 lg:col-start-2 xl:col-start-3 xl:row-start-1"
                >
                    <section :class="[cardClass, 'space-y-2']">
                        <h2 class="text-[15px] font-semibold">
                            Ready to prepare?
                        </h2>
                        <ul class="space-y-1.5 text-sm">
                            <li
                                v-for="item in checklist"
                                :key="item.label"
                                class="flex items-center gap-2"
                                :class="
                                    item.done ? '' : 'text-muted-foreground'
                                "
                            >
                                <Check
                                    v-if="item.done"
                                    class="size-4 text-emerald-600 dark:text-emerald-400"
                                    aria-hidden="true"
                                /><Circle
                                    v-else
                                    class="size-4"
                                    aria-hidden="true"
                                />{{ item.label }}
                                <span class="sr-only">{{
                                    item.done ? 'done' : 'not done'
                                }}</span>
                            </li>
                        </ul>
                        <Button
                            type="submit"
                            form="website-output-plan-form"
                            class="w-full rounded-full"
                            :disabled="form.processing"
                            >Prepare plan</Button
                        >
                    </section>
                    <section :class="[cardClass, 'space-y-2 text-sm']">
                        <h2 class="text-[15px] font-semibold">Bound release</h2>
                        <p class="flex flex-wrap items-center gap-2">
                            {{ page.release.number }}
                            <StatusBadge
                                :status="page.release.state"
                                :tone="stateTone(page.release.state)"
                            />
                        </p>
                        <p class="text-muted-foreground">
                            The About page is not part of this job. A logo is
                            optional. English sits at the main address and
                            Bahasa Melayu under /bm/.
                        </p>
                        <details class="text-muted-foreground">
                            <summary
                                class="cursor-pointer text-link underline-offset-4 hover:underline"
                            >
                                Show details
                            </summary>
                            <p class="mt-2 font-mono text-xs break-all">
                                Manifest SHA-256: {{ page.release.hash }}
                            </p>
                        </details>
                    </section>
                </aside>
            </template>

            <!-- A saved plan. -->
            <template v-if="page.detail">
                <div class="min-w-0 space-y-4">
                    <section :class="topClass" data-test="output-plan-top-card">
                        <p
                            class="text-[12.5px] font-medium text-muted-foreground"
                        >
                            Output plan
                            {{
                                page.release ? `for ${page.release.number}` : ''
                            }}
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
                        <details class="mt-1 text-sm text-muted-foreground">
                            <summary
                                class="flex cursor-pointer list-none items-center gap-1.5"
                            >
                                <Lock
                                    class="size-3.5"
                                    aria-hidden="true"
                                />Nothing is public.
                                <span
                                    class="text-link underline-offset-4 hover:underline"
                                    >Rules</span
                                >
                            </summary>
                            <p class="mt-2 max-w-prose">
                                This does not build a website. A plan freezes
                                site-level inputs only; no HTML output, artifact
                                or deployment is created.
                            </p>
                        </details>
                        <div
                            class="mt-4 grid grid-cols-2 gap-2.5 md:grid-cols-4"
                        >
                            <div class="rounded-xl bg-card/70 p-3">
                                <p
                                    class="text-[17px] font-semibold"
                                    :class="
                                        page.usable
                                            ? 'text-emerald-700 dark:text-emerald-300'
                                            : ''
                                    "
                                >
                                    {{ page.usable ? 'Yes' : 'No' }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Usable for a future build
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ page.detail.aliasRows.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Short addresses
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{ frozenPages.length }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Pages
                                </p>
                            </div>
                            <div class="rounded-xl bg-card/70 p-3">
                                <p class="text-[17px] font-semibold">
                                    {{
                                        page.detail.content.logo
                                            ? 'Yes'
                                            : 'None'
                                    }}
                                </p>
                                <p class="text-[12.5px] text-muted-foreground">
                                    Logo
                                </p>
                            </div>
                        </div>
                        <p class="mt-3 text-sm text-muted-foreground">
                            {{
                                page.usable
                                    ? 'Usable · a separately authorised build is still needed.'
                                    : 'Not usable yet · the plan and its release must both be approved.'
                            }}
                        </p>
                        <details class="mt-2 text-sm text-muted-foreground">
                            <summary
                                class="cursor-pointer text-link underline-offset-4 hover:underline"
                            >
                                Show details
                            </summary>
                            <p class="mt-2 font-mono text-xs break-all">
                                Plan SHA-256: {{ page.detail.hash }}
                            </p>
                        </details>
                    </section>

                    <section :class="[cardClass, 'space-y-3']">
                        <h2
                            class="text-[17px] font-semibold tracking-[-0.01em]"
                        >
                            Frozen settings
                        </h2>
                        <dl
                            class="grid gap-x-4 gap-y-2 text-sm sm:grid-cols-[160px_minmax(0,1fr)]"
                        >
                            <dt class="text-muted-foreground">Web address</dt>
                            <dd class="break-all">
                                {{ text(page.detail.content.public_origin) }}
                            </dd>
                            <dt class="text-muted-foreground">Pages</dt>
                            <dd>{{ frozenPages.join(', ') || 'None' }}</dd>
                            <dt class="text-muted-foreground">Footer · EN</dt>
                            <dd>
                                {{
                                    field(page.detail.content.footer, 'en') ||
                                    'None'
                                }}
                            </dd>
                            <dt class="text-muted-foreground">Footer · BM</dt>
                            <dd>
                                {{
                                    field(page.detail.content.footer, 'bm') ||
                                    'None'
                                }}
                            </dd>
                            <dt class="text-muted-foreground">Logo</dt>
                            <dd>
                                {{
                                    field(page.detail.content.logo, 'alt_en') ||
                                    'No logo'
                                }}
                            </dd>
                            <dt class="text-muted-foreground">Languages</dt>
                            <dd>
                                English at the main address, Bahasa Melayu under
                                /bm/
                            </dd>
                        </dl>
                        <details class="text-sm">
                            <summary
                                class="cursor-pointer text-link underline-offset-4 hover:underline"
                            >
                                Show all frozen settings
                            </summary>
                            <div
                                class="mt-2 rounded-xl bg-muted/40 p-3 wrap-anywhere"
                            >
                                <ReleaseStructuredValue
                                    :value="detailContent"
                                />
                            </div>
                        </details>
                    </section>

                    <section :class="[cardClass, 'space-y-2']">
                        <table class="w-full table-fixed text-left text-sm">
                            <caption
                                class="mb-2 text-left text-[17px] font-semibold tracking-[-0.01em]"
                            >
                                Short addresses
                            </caption>
                            <thead>
                                <tr class="border-b text-muted-foreground">
                                    <th scope="col" class="w-5/12 p-2">Name</th>
                                    <th scope="col" class="w-1/4 p-2">Kind</th>
                                    <th scope="col" class="p-2">
                                        Short address
                                    </th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in page.detail.aliasRows"
                                    :key="row.key"
                                    class="border-b border-border/70 last:border-0"
                                >
                                    <td class="p-2 align-top wrap-anywhere">
                                        <span>{{ row.name }}</span>
                                        <small
                                            class="mt-1 block text-xs text-muted-foreground"
                                            >{{ row.key }}</small
                                        >
                                    </td>
                                    <td
                                        class="p-2 align-top wrap-anywhere capitalize"
                                    >
                                        {{ row.kind }}
                                    </td>
                                    <td
                                        class="p-2 align-top font-mono text-[13px] wrap-anywhere"
                                    >
                                        {{ row.alias }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </section>
                </div>

                <aside
                    class="min-w-0 space-y-4 lg:col-start-2 xl:col-start-3 xl:row-start-1"
                >
                    <section
                        v-if="page.canApprove"
                        :class="[cardClass, 'space-y-3']"
                    >
                        <h2 class="text-[15px] font-semibold">
                            Director decision
                        </h2>
                        <template
                            v-if="
                                page.detail.state === 'prepared' &&
                                page.release?.state === 'approved'
                            "
                            ><label class="block text-sm"
                                ><span
                                    >Type {{ page.detail.number }} to
                                    approve</span
                                ><input
                                    v-model="form.confirmation"
                                    maxlength="30"
                                    :class="inputClass" /></label
                            ><Button
                                class="w-full rounded-full"
                                :disabled="
                                    form.processing ||
                                    form.confirmation !== page.detail.number
                                "
                                @click="decide('approve')"
                                >Approve exact plan</Button
                            >
                            <p
                                v-if="form.confirmation !== page.detail.number"
                                class="text-[12.5px] text-muted-foreground"
                            >
                                Type the plan number to enable.
                            </p></template
                        >
                        <template
                            v-if="
                                ['prepared', 'approved'].includes(
                                    page.detail.state,
                                )
                            "
                            ><label class="block text-sm"
                                ><span
                                    >Reason for refusal or withdrawal
                                    (required)</span
                                ><textarea
                                    v-model="form.reason"
                                    maxlength="300"
                                    rows="3"
                                    :class="areaClass"
                                /><span :class="counterClass"
                                    >{{ form.reason.length }}/300</span
                                ></label
                            ><Button
                                v-if="page.detail.state === 'prepared'"
                                variant="outline"
                                class="w-full rounded-full"
                                :disabled="
                                    form.processing || !form.reason.trim()
                                "
                                @click="decide('refuse')"
                                >Refuse plan</Button
                            ><Button
                                v-else
                                variant="outline"
                                class="w-full rounded-full"
                                :disabled="
                                    form.processing || !form.reason.trim()
                                "
                                @click="decide('withdraw')"
                                >Withdraw plan</Button
                            ></template
                        >
                        <p v-else class="text-sm text-muted-foreground">
                            This plan is closed. Prepare a new plan to continue.
                        </p>
                    </section>
                    <section :class="[cardClass, 'space-y-3']">
                        <h2 class="text-[15px] font-semibold">Plan history</h2>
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
                </aside>
            </template>
        </div>
    </main>
</template>

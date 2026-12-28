<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Clipboard,
    Download,
    ExternalLink,
    Link2,
    QrCode,
    Printer,
    RotateCw,
    ShieldOff,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import BackLink from '@/components/BackLink.vue';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import OperationalSelect from '@/components/ui/select/OperationalSelect.vue';
import { StatusBadge } from '@/components/ui/status';
import { formatDate, formatDateTime } from '@/lib/presentation';

type LinkRow = {
    publicId: string;
    branch: { code: string; name: string };
    label: string;
    status: 'active' | 'revoked' | 'expired';
    createdAt: string | null;
    revokedAt: string | null;
    expiresAt: string | null;
    activeQr: IssuedLink | null;
    requiresRotation: boolean;
};
type IssuedLink = {
    publicId: string;
    url: string;
    qrDataUri: string;
    expiresAt: string | null;
};
const props = defineProps<{
    links: LinkRow[];
    branches: Array<{ id: number; name: string }>;
}>();
const form = useForm({
    branch_id: '' as string | number,
    label: 'Public check-in',
});
const pending = ref<{ type: 'rotate' | 'revoke'; link: LinkRow } | null>(null);
const creating = ref(false);
const actionProcessing = ref(false);
const actionError = ref('');
const issuedLink = ref<IssuedLink | null>(null);
const branchOptions = computed(() =>
    branchesWithoutLink.value.map((branch) => ({
        value: branch.id,
        label: branch.name,
    })),
);
const copiedPublicId = ref<string | null>(null);
const rowClass =
    'flex min-h-11 w-full items-center gap-3 py-2.5 text-left text-sm font-medium hover:text-primary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none';
const rowIconClass = 'size-4 shrink-0 text-muted-foreground';
const rowNoteClass = 'shrink-0 text-xs font-normal text-muted-foreground';
// Clean Look: one branch at a time. The current link is the active one, otherwise the newest; the list keeps every link
// of that branch for audit.
const byBranch = computed(() => {
    const groups = new Map<
        string,
        { code: string; name: string; links: LinkRow[] }
    >();

    for (const link of props.links) {
        const group = groups.get(link.branch.code) ?? {
            code: link.branch.code,
            name: link.branch.name,
            links: [],
        };
        group.links.push(link);
        groups.set(link.branch.code, group);
    }

    return [...groups.values()];
});
const chosenCode = ref<string | null>(null);
const selectedGroup = computed(
    () =>
        byBranch.value.find((group) => group.code === chosenCode.value) ??
        byBranch.value[0] ??
        null,
);
const current = computed(
    () =>
        selectedGroup.value?.links.find((link) => link.status === 'active') ??
        selectedGroup.value?.links[0] ??
        null,
);
// Page review (owner, 7 Dec 2026, layout B with C's bar): days left and how much of the 90 days remain, worked out on
// the page from the dates the link already has.
const DAY = 86_400_000;
const daysLeft = (link: LinkRow) =>
    link.expiresAt
        ? Math.max(
              0,
              Math.ceil(
                  (new Date(link.expiresAt).getTime() - Date.now()) / DAY,
              ),
          )
        : null;
const expiresSoon = (link: LinkRow) =>
    link.status === 'active' && (daysLeft(link) ?? Infinity) <= 14;
const remainingPercent = (link: LinkRow) => {
    if (!link.createdAt || !link.expiresAt) {
        return 0;
    }

    const start = new Date(link.createdAt).getTime();
    const end = new Date(link.expiresAt).getTime();

    return end > start
        ? Math.min(100, Math.max(0, ((end - Date.now()) / (end - start)) * 100))
        : 0;
};
const daysLeftLabel = (link: LinkRow) => {
    const days = daysLeft(link);

    return days === null ? '' : days === 1 ? '1 day left' : `${days} days left`;
};
// The link with most of its code hidden: enough to tell two posters apart, not enough to use it.
const maskedUrl = (url: string) => {
    const [base, code = ''] = url.split('#');

    return `${base}#••••••••${code.slice(-4)}`;
};
const groupCurrent = (group: { links: LinkRow[] }) =>
    group.links.find((link) => link.status === 'active') ?? group.links[0];
// "Create branch link" only when a branch this person manages has no active link; one active link per branch.
const branchesWithoutLink = computed(() =>
    props.branches.filter(
        (branch) =>
            !props.links.some(
                (link) =>
                    link.status === 'active' &&
                    link.branch.name === branch.name,
            ),
    ),
);
const strip = computed(() => ({
    active: props.links.filter((link) => link.status === 'active').length,
    soon: props.links.filter(expiresSoon).length,
    rotate: props.links.filter(
        (link) => link.status === 'active' && link.requiresRotation,
    ).length,
    ended: props.links.filter((link) => link.status !== 'active').length,
}));
const statusLabel = (status: LinkRow['status']) =>
    status === 'active'
        ? 'Active'
        : status === 'expired'
          ? 'Expired'
          : 'Revoked';
const statusTone = (status: LinkRow['status']) =>
    status === 'active'
        ? 'success'
        : status === 'expired'
          ? 'warning'
          : 'neutral';

const csrfToken = () =>
    document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')
        ?.content ?? '';
const request = async (
    url: string,
    method: 'POST' | 'DELETE',
    body?: object,
) => {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
        },
        body: body ? JSON.stringify(body) : undefined,
    });
    const data = response.status === 204 ? null : await response.json();

    if (!response.ok) {
        throw data;
    }

    return data as {
        issuedLink?: {
            publicId: string;
            url: string;
            qrDataUri: string;
            expiresAt: string | null;
        };
        errors?: Record<string, string[]>;
    } | null;
};
const create = async () => {
    if (creating.value) {
        return;
    }

    creating.value = true;
    form.clearErrors();

    try {
        const data = await request(
            '/public-checkin-links',
            'POST',
            form.data(),
        );
        issuedLink.value = data?.issuedLink ?? null;
        router.reload({
            only: ['links', 'branches'],
        });
    } catch (error) {
        const errors =
            (error as { errors?: Record<string, string[]> }).errors ?? {};

        for (const [field, messages] of Object.entries(errors)) {
            form.setError(
                field as 'branch_id' | 'label',
                messages[0] ?? 'Please check this field.',
            );
        }
    } finally {
        creating.value = false;
    }
};
const confirmAction = async () => {
    if (!pending.value || actionProcessing.value) {
        return;
    }

    const target = `/public-checkin-links/${pending.value.link.publicId}`;
    const type = pending.value.type;

    actionProcessing.value = true;
    actionError.value = '';

    try {
        const data = await request(
            type === 'rotate' ? `${target}/rotate` : target,
            type === 'rotate' ? 'POST' : 'DELETE',
        );
        issuedLink.value = data?.issuedLink ?? null;
        pending.value = null;
        router.reload({
            only: ['links', 'branches'],
        });
    } catch {
        actionError.value = 'The link could not be updated. Please try again.';
    } finally {
        actionProcessing.value = false;
    }
};
// The QR of a link that was just created is already shown large above; show it once, not twice (DD-89).
const shownAbove = (link: LinkRow) =>
    issuedLink.value !== null && issuedLink.value.publicId === link.publicId;
// The big QR names its branch for screen readers, like the row's QR does.
const issuedAlt = computed(() => {
    const branch = props.links.find(
        (link) => link.publicId === issuedLink.value?.publicId,
    )?.branch.name;

    return branch
        ? `Public intake QR for ${branch}`
        : 'Branch public patient intake QR code';
});
const copyLink = async (activeQr: IssuedLink) => {
    await navigator.clipboard.writeText(activeQr.url);
    copiedPublicId.value = activeQr.publicId;
};
const downloadQr = (link: LinkRow) => {
    if (!link.activeQr) {
        return;
    }

    const anchor = document.createElement('a');
    anchor.href = link.activeQr.qrDataUri;
    anchor.download = `kpjaya-check-in-${link.branch.code}.svg`;
    anchor.click();
};
const printQr = (link: LinkRow) => {
    if (!link.activeQr) {
        return;
    }

    const printWindow = window.open('', '_blank');

    if (!printWindow) {
        return;
    }

    printWindow.opener = null;
    printWindow.document.title = 'KPJaya Check-in QR';
    const main = printWindow.document.createElement('main');
    main.style.cssText =
        'font-family:sans-serif;text-align:center;padding:2rem';
    const heading = printWindow.document.createElement('h1');
    heading.textContent = link.branch.name;
    const image = printWindow.document.createElement('img');
    image.alt = 'Branch check-in QR';
    image.src = link.activeQr.qrDataUri;
    image.style.cssText = 'width:22rem;max-width:90vw';
    image.addEventListener('load', () => printWindow.print(), { once: true });
    const label = printWindow.document.createElement('p');
    label.textContent = link.label;
    const expiry = printWindow.document.createElement('p');
    expiry.textContent = `Expires ${formatDateTime(link.expiresAt)}`;
    main.append(heading, image, label, expiry);
    printWindow.document.body.append(main);
};
</script>

<template>
    <Head title="Check-in QR Links" />
    <PageFrame width="wide">
        <PageHeader
            title="Check-in QR Links"
            description="One QR per branch. Patients scan it to send their details; nothing becomes a patient or visit until a CA accepts it."
        >
            <template #back>
                <BackLink href="/clinic-management" label="Clinic Management" />
            </template>
            <!-- Page review (owner, 7 Dec 2026, counts option B): one quiet line beside the title, not a row of cards. -->
            <template #actions>
                <p
                    class="flex flex-wrap items-center gap-x-1.5 text-[13px] text-muted-foreground lg:pt-2"
                    aria-label="Summary"
                    data-testid="qr-strip"
                >
                    <span
                        aria-hidden="true"
                        class="size-2 rounded-full bg-success"
                    ></span
                    >{{ strip.active }} active ·
                    <span
                        :class="{
                            'font-medium text-warning-strong': strip.soon,
                        }"
                        >{{ strip.soon }} expiring soon</span
                    >
                    · {{ strip.rotate }} to rotate · {{ strip.ended }} ended
                </p>
            </template>
        </PageHeader>

        <Card v-if="issuedLink" class="border-transparent bg-info-wash">
            <CardHeader
                ><CardTitle class="text-base">Active QR ready</CardTitle
                ><CardDescription
                    >The link is encrypted at rest and remains available to
                    authorised staff after refresh.</CardDescription
                ></CardHeader
            >
            <CardContent class="grid gap-5 md:grid-cols-[12rem_1fr]">
                <img
                    :src="issuedLink.qrDataUri"
                    :alt="issuedAlt"
                    class="aspect-square w-48 rounded-xl border bg-white p-2"
                />
                <div class="space-y-3">
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <Input
                            readonly
                            :model-value="issuedLink.url"
                            aria-label="New public check-in URL"
                        /><Button
                            type="button"
                            variant="outline"
                            class="cursor-pointer"
                            @click="copyLink(issuedLink)"
                            ><Clipboard class="size-4" />{{
                                copiedPublicId === issuedLink.publicId
                                    ? 'Copied'
                                    : 'Copy link'
                            }}</Button
                        ><Button as-child
                            ><a
                                :href="issuedLink.url"
                                target="_blank"
                                rel="noreferrer"
                                ><ExternalLink class="size-4" />Open</a
                            ></Button
                        >
                    </div>
                    <p
                        class="flex items-center gap-2 text-xs text-muted-foreground"
                    >
                        <QrCode class="size-4" />Generated locally. No URL or
                        token is sent to an external QR service.
                    </p>
                    <p class="text-xs text-muted-foreground">
                        Expires {{ formatDateTime(issuedLink.expiresAt) }}.
                    </p>
                </div>
            </CardContent>
        </Card>

        <!-- Clean Look demo layout (page review, owner 7 Dec 2026, layout B): branches on the left, the chosen branch's QR
             with the time left and its history in the middle, what to do with it on the right. -->
        <div
            class="grid min-w-0 gap-4 lg:grid-cols-[220px_minmax(0,1fr)] lg:items-start xl:grid-cols-[220px_minmax(0,1fr)_300px]"
        >
            <nav
                v-if="byBranch.length"
                aria-label="Branches"
                :class="{ 'max-lg:hidden': byBranch.length < 2 }"
                class="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-1 rounded-[14px] bg-card p-3 shadow-card"
            >
                <h2 class="px-2 pb-1 text-[15px] font-semibold">Branches</h2>
                <button
                    v-for="group in byBranch"
                    :key="group.code"
                    type="button"
                    :aria-pressed="selectedGroup?.code === group.code"
                    :class="
                        selectedGroup?.code === group.code
                            ? 'row-chosen'
                            : 'hover:bg-muted/50'
                    "
                    class="flex min-h-[52px] min-w-0 items-center gap-2 rounded-[10px] px-2.5 py-1.5 text-left focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                    @click="chosenCode = group.code"
                >
                    <span class="min-w-0 flex-1">
                        <span
                            class="block"
                            :class="
                                selectedGroup?.code === group.code
                                    ? 'font-semibold'
                                    : 'font-medium'
                            "
                            >{{ group.name }}</span
                        >
                        <span
                            class="block truncate text-xs text-muted-foreground"
                            :title="groupCurrent(group)?.label"
                            ><template
                                v-if="groupCurrent(group)?.status === 'active'"
                                >{{
                                    daysLeftLabel(groupCurrent(group)!)
                                }}
                                · </template
                            >{{ groupCurrent(group)?.label }}</span
                        >
                    </span>
                    <!-- A status dot keeps the narrow branch list on one line; the word is read out and shown on the QR card. -->
                    <span
                        aria-hidden="true"
                        :class="
                            expiresSoon(groupCurrent(group)!)
                                ? 'bg-warning'
                                : groupCurrent(group)!.status === 'active'
                                  ? 'bg-success'
                                  : 'bg-muted-foreground/50'
                        "
                        class="size-2 shrink-0 rounded-full"
                    ></span
                    ><span class="sr-only">{{
                        expiresSoon(groupCurrent(group)!)
                            ? 'Expires soon'
                            : statusLabel(groupCurrent(group)!.status)
                    }}</span>
                </button>
            </nav>

            <div class="grid min-w-0 gap-4">
                <Card v-if="current" :key="current.publicId">
                    <CardContent
                        class="grid gap-5 pt-6 text-sm sm:grid-cols-[13rem_1fr]"
                    >
                        <img
                            v-if="current.activeQr && !shownAbove(current)"
                            :src="current.activeQr.qrDataUri"
                            :alt="`Public intake QR for ${current.branch.name}`"
                            class="aspect-square w-52 rounded-xl border bg-white p-3"
                        />
                        <div
                            v-else
                            class="hidden sm:block"
                            aria-hidden="true"
                        />
                        <div class="min-w-0 space-y-3">
                            <StatusBadge
                                status="qr_link"
                                :label="
                                    expiresSoon(current)
                                        ? 'Expires soon'
                                        : statusLabel(current.status)
                                "
                                :tone="
                                    expiresSoon(current)
                                        ? 'warning'
                                        : statusTone(current.status)
                                "
                            />
                            <h2 class="text-xl font-semibold">
                                {{ current.branch.name }} · {{ current.label }}
                            </h2>
                            <div
                                v-if="current.status === 'active'"
                                data-testid="qr-time-left"
                            >
                                <div
                                    role="progressbar"
                                    :aria-valuenow="
                                        Math.round(remainingPercent(current))
                                    "
                                    aria-valuemin="0"
                                    aria-valuemax="100"
                                    :aria-label="`${daysLeftLabel(current)} of this link`"
                                    class="h-1.5 overflow-hidden rounded-full bg-muted"
                                >
                                    <div
                                        :class="
                                            expiresSoon(current)
                                                ? 'bg-warning'
                                                : 'bg-success'
                                        "
                                        class="h-full rounded-full"
                                        :style="{
                                            width: `${remainingPercent(current)}%`,
                                        }"
                                    ></div>
                                </div>
                                <p class="mt-1.5 text-muted-foreground">
                                    <span class="font-medium text-foreground">{{
                                        daysLeftLabel(current)
                                    }}</span>
                                    · created
                                    {{ formatDate(current.createdAt) }} ·
                                    expires
                                    {{ formatDate(current.expiresAt) }}
                                </p>
                            </div>
                            <p v-else class="text-muted-foreground">
                                Created
                                {{ formatDateTime(current.createdAt) }} ·
                                expires {{ formatDateTime(current.expiresAt) }}
                            </p>
                            <template v-if="current.activeQr">
                                <p class="text-sm font-medium">
                                    Current active QR
                                </p>
                                <p
                                    class="truncate rounded-[10px] bg-muted px-3 py-2 font-mono text-[12.5px]"
                                    data-testid="qr-masked-link"
                                >
                                    {{ maskedUrl(current.activeQr.url) }}
                                </p>
                                <p class="text-xs text-muted-foreground">
                                    Viewing, copying, downloading, or printing
                                    does not rotate this link. Patients see the
                                    form in Bahasa Melayu.
                                </p>
                            </template>
                            <p
                                v-else-if="current.requiresRotation"
                                class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200"
                            >
                                This older QR cannot be shown again because it
                                was created before secure storage was added.
                                Rotate it to make a new QR. The old QR stops
                                working, so print the new one.
                            </p>
                            <p v-else class="text-xs text-muted-foreground">
                                Historical link retained for audit. It cannot be
                                used.
                            </p>
                        </div>
                    </CardContent>
                </Card>
                <Card v-else
                    ><CardContent
                        class="py-10 text-center text-sm text-muted-foreground"
                        >No public check-in links have been issued.</CardContent
                    ></Card
                >

                <section
                    v-if="selectedGroup"
                    class="grid gap-1 rounded-[14px] bg-card p-4 shadow-card"
                    aria-label="Link history"
                >
                    <div class="flex flex-wrap items-baseline gap-2 pb-1">
                        <h2 class="text-base font-semibold">
                            Link history · {{ selectedGroup.name }}
                        </h2>
                        <span class="text-[12.5px] text-muted-foreground"
                            >newest first · kept for audit</span
                        >
                    </div>
                    <div
                        v-for="link in selectedGroup.links"
                        :key="link.publicId"
                        class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-t py-2 text-sm first:border-t-0"
                        data-testid="link-history-row"
                    >
                        <div class="min-w-0">
                            <p class="font-medium">{{ link.label }}</p>
                            <p class="text-xs text-muted-foreground">
                                Created {{ formatDateTime(link.createdAt) }} ·
                                expires {{ formatDateTime(link.expiresAt) }}
                                <template v-if="link.revokedAt">
                                    · revoked
                                    {{
                                        formatDateTime(link.revokedAt)
                                    }}</template
                                >
                            </p>
                        </div>
                        <StatusBadge
                            status="qr_link"
                            :label="statusLabel(link.status)"
                            :tone="statusTone(link.status)"
                        />
                    </div>
                </section>
            </div>

            <aside
                class="grid min-w-0 gap-4 lg:col-start-2 xl:col-start-auto"
                aria-label="Use and change"
            >
                <!-- Page review (owner, 7 Dec 2026, right side option C): settings-style rows with dividers. -->
                <section
                    v-if="current?.activeQr"
                    class="rounded-[14px] bg-card px-4 pt-3.5 pb-2 shadow-card"
                    data-testid="qr-use-list"
                >
                    <h2 class="pb-1 text-base font-semibold">Use this QR</h2>
                    <div class="divide-y divide-border/70">
                        <button
                            type="button"
                            :class="rowClass"
                            @click="printQr(current)"
                        >
                            <Printer :class="rowIconClass" /><span
                                class="flex-1"
                                >Print</span
                            ><span :class="rowNoteClass">A4 poster ›</span>
                        </button>
                        <button
                            type="button"
                            :class="rowClass"
                            @click="downloadQr(current)"
                        >
                            <Download :class="rowIconClass" /><span
                                class="flex-1"
                                >Download</span
                            ><span :class="rowNoteClass">SVG ›</span>
                        </button>
                        <button
                            type="button"
                            :class="rowClass"
                            @click="copyLink(current.activeQr)"
                        >
                            <Clipboard :class="rowIconClass" /><span
                                class="flex-1"
                                >{{
                                    copiedPublicId === current.publicId
                                        ? 'Copied'
                                        : 'Copy link'
                                }}</span
                            ><span :class="rowNoteClass">for testing ›</span>
                        </button>
                        <a
                            :href="current.activeQr.url"
                            target="_blank"
                            rel="noreferrer"
                            :class="rowClass"
                            ><ExternalLink :class="rowIconClass" /><span
                                class="flex-1"
                                >Open the patient form</span
                            ><span :class="rowNoteClass">new tab ›</span></a
                        >
                    </div>
                    <p class="pt-1 pb-1.5 text-xs text-muted-foreground">
                        Print gives a poster titled "Branch check-in QR" with
                        the branch name.
                    </p>
                </section>
                <section
                    v-if="current?.status === 'active'"
                    class="rounded-[14px] bg-card px-4 pt-3.5 pb-2 shadow-card"
                    data-testid="qr-change-list"
                >
                    <h2 class="pb-1 text-[15px] font-semibold">
                        Change the link
                    </h2>
                    <div class="divide-y divide-border/70">
                        <button
                            type="button"
                            :class="rowClass"
                            @click="pending = { type: 'rotate', link: current }"
                        >
                            <RotateCw :class="rowIconClass" /><span
                                class="min-w-0 flex-1"
                                >Rotate link<span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >Makes a new code at once. Posters with the
                                    old QR stop working, so reprint them.</span
                                ></span
                            ><span :class="rowNoteClass">›</span>
                        </button>
                        <button
                            type="button"
                            :class="[rowClass, 'text-destructive']"
                            @click="pending = { type: 'revoke', link: current }"
                        >
                            <ShieldOff class="size-4 shrink-0" /><span
                                class="min-w-0 flex-1"
                                >Revoke link<span
                                    class="block text-[12.5px] text-muted-foreground"
                                    >Stops QR check-in at this branch until a
                                    new link is created. Both ask to
                                    confirm.</span
                                ></span
                            ><span :class="rowNoteClass">›</span>
                        </button>
                    </div>
                </section>
                <Card v-if="branchesWithoutLink.length">
                    <CardHeader
                        ><CardTitle class="text-base"
                            >Create branch link</CardTitle
                        ><CardDescription
                            >Each branch can have one active link. Use Rotate to
                            replace an existing link.</CardDescription
                        ></CardHeader
                    >
                    <CardContent
                        ><form class="grid gap-4" @submit.prevent="create">
                            <div class="space-y-2">
                                <Label
                                    id="checkin-branch-label"
                                    for="checkin-branch"
                                    >Branch</Label
                                ><OperationalSelect
                                    id="checkin-branch"
                                    v-model="form.branch_id"
                                    :options="branchOptions"
                                    label="Branch"
                                    labelledby="checkin-branch-label"
                                    placeholder="Select branch"
                                    :invalid="Boolean(form.errors.branch_id)"
                                />
                                <p
                                    v-if="form.errors.branch_id"
                                    role="alert"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.branch_id }}
                                </p>
                            </div>
                            <div class="space-y-2">
                                <Label for="checkin-label">Label</Label
                                ><Input
                                    id="checkin-label"
                                    v-model="form.label"
                                    maxlength="120"
                                    required
                                />
                                <p
                                    v-if="form.errors.label"
                                    role="alert"
                                    class="text-sm text-destructive"
                                >
                                    {{ form.errors.label }}
                                </p>
                            </div>
                            <Button :disabled="creating" class="cursor-pointer"
                                ><Link2 class="size-4" />Create link</Button
                            >
                        </form></CardContent
                    >
                </Card>
            </aside>
        </div>

        <OperationalConfirmDialog
            :open="Boolean(pending)"
            :title="
                pending?.type === 'rotate'
                    ? 'Rotate this check-in link?'
                    : 'Revoke this check-in link?'
            "
            :description="
                pending?.type === 'rotate'
                    ? 'The current public URL will stop working immediately. The replacement QR will remain securely available after refresh.'
                    : 'The public URL will stop working immediately. This action does not delete its audit history.'
            "
            :hero="{
                label: 'Check-in link',
                value: pending?.link.branch.name,
                detail: 'Public QR link',
            }"
            :confirm-label="
                pending?.type === 'rotate' ? 'Rotate link' : 'Revoke link'
            "
            :processing-label="
                pending?.type === 'rotate' ? 'Rotating…' : 'Revoking…'
            "
            :processing="actionProcessing"
            :error="actionError"
            :destructive="true"
            @update:open="
                (open) => {
                    if (!open) pending = null;
                }
            "
            @confirm="confirmAction"
        />
    </PageFrame>
</template>

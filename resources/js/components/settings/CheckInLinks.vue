<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { StatusBadge } from '@/components/ui/status';
import { OperationalTabs } from '@/components/ui/tabs';
import { posterHtml } from '@/lib/check-in-poster';
import { formatDate } from '@/lib/presentation';

// Check-in QR links (owner, 31 Dec 2026): one card per branch; View holds the QR, its actions and its history.
type IssuedLink = {
    publicId: string;
    url: string;
    qrDataUri: string;
    expiresAt: string | null;
};
export type CheckInLink = {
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

const props = defineProps<{
    links: CheckInLink[];
    branches: { id: number; name: string }[];
    heading?: string;
}>();
const DAY = 86_400_000;
const left = (l: CheckInLink) =>
    l.expiresAt
        ? Math.max(
              0,
              Math.ceil((new Date(l.expiresAt).getTime() - Date.now()) / DAY),
          )
        : 0;
const soon = (l: CheckInLink) => l.status === 'active' && left(l) <= 14;
const share = (l: CheckInLink) => {
    const start = new Date(l.createdAt ?? 0).getTime();
    const end = new Date(l.expiresAt ?? 0).getTime();

    return end > start
        ? Math.min(100, Math.max(0, ((end - Date.now()) / (end - start)) * 100))
        : 0;
};
const badge = (
    l: CheckInLink | null | undefined,
): { label: string; tone: 'success' | 'warning' | 'neutral' } =>
    !l
        ? { label: 'No link', tone: 'neutral' }
        : soon(l)
          ? { label: 'Expiring soon', tone: 'warning' }
          : l.status === 'active'
            ? { label: 'Active', tone: 'success' }
            : l.status === 'expired'
              ? { label: 'Expired', tone: 'warning' }
              : { label: 'Revoked', tone: 'neutral' };
// Every branch this person manages, plus any branch that still has a link.
const groups = computed(() =>
    [
        ...new Set([
            ...props.branches.map((b) => b.name),
            ...props.links.map((l) => l.branch.name),
        ]),
    ].map((name) => {
        const list = props.links.filter((l) => l.branch.name === name);

        return {
            name,
            id: props.branches.find((b) => b.name === name)?.id ?? null,
            list,
            now: list.find((l) => l.status === 'active') ?? null,
        };
    }),
);

const picked = ref(''),
    show = ref(false),
    tab = ref('qr'),
    copied = ref(false);
const g = computed(() => groups.value.find((x) => x.name === picked.value));
const view = (name: string, at = 'qr') => {
    picked.value = name;
    tab.value = at;
    copied.value = false;
    show.value = true;
};
const tabs = computed(() => [
    ...(g.value?.now ? [{ value: 'qr', label: 'QR code' }] : []),
    { value: 'history', label: 'History', count: g.value?.list.length ?? 0 },
]);
const facts = computed(() => {
    const l = g.value?.now;

    return l
        ? [
              ['Days remaining', String(left(l))],
              ['Expiry date', formatDate(l.expiresAt)],
              ['Created on', formatDate(l.createdAt)],
              ['Label', l.label],
              ...(l.activeQr
                  ? [['Link code', `••••••••${l.activeQr.url.slice(-4)}`]]
                  : []),
          ]
        : [];
});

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

    // The view opens on the new code, so it waits for the fresh list.
    await new Promise<void>((done) =>
        router.reload({
            only: ['links', 'branches', 'checkIn'],
            onFinish: () => done(),
        }),
    );
};
const creating = ref<{ id: number; name: string } | null>(null),
    label = ref('Public check-in'),
    busy = ref(false),
    error = ref('');
const startCreate = (x: { id: number | null; name: string }) => {
    if (x.id === null) {
        return;
    }

    creating.value = { id: x.id, name: x.name };
    label.value = 'Public check-in';
    error.value = '';
};
const create = async () => {
    if (!creating.value || busy.value) {
        return;
    }

    if (!label.value.trim()) {
        error.value = 'The label field is required.';

        return;
    }

    busy.value = true;

    try {
        await request('/public-checkin-links', 'POST', {
            branch_id: creating.value.id,
            label: label.value.trim(),
        });
        const n = creating.value.name;
        creating.value = null;
        view(n);
    } catch (e) {
        error.value =
            Object.values(
                (e as { errors?: Record<string, string[]> })?.errors ?? {},
            ).flat()[0] ?? 'The link could not be created. Please try again.';
    } finally {
        busy.value = false;
    }
};
const pending = ref<{ type: 'rotate' | 'revoke'; link: CheckInLink } | null>(
    null,
);
const ask = (type: 'rotate' | 'revoke') => {
    if (!g.value?.now) {
        return;
    }

    pending.value = { type, link: g.value.now };
    error.value = '';
    show.value = false;
};
const confirm = async () => {
    if (!pending.value || busy.value) {
        return;
    }

    busy.value = true;
    const { type, link } = pending.value;

    try {
        await request(
            `/public-checkin-links/${link.publicId}${type === 'rotate' ? '/rotate' : ''}`,
            type === 'rotate' ? 'POST' : 'DELETE',
        );
        pending.value = null;

        if (type === 'rotate') {
            view(link.branch.name);
        }
    } catch {
        error.value = 'The link could not be updated. Please try again.';
    } finally {
        busy.value = false;
    }
};
const copy = async () => {
    if (!g.value?.now?.activeQr) {
        return;
    }

    await navigator.clipboard.writeText(g.value.now.activeQr.url);
    copied.value = true;
};
const download = () => {
    const l = g.value?.now;

    if (!l?.activeQr) {
        return;
    }

    const a = document.createElement('a');
    a.href = l.activeQr.qrDataUri;
    a.download = `kpjaya-check-in-${l.branch.code}.svg`;
    a.click();
};
const print = () => {
    const l = g.value?.now;

    if (!l?.activeQr) {
        return;
    }

    const w = window.open('', '_blank');

    if (!w) {
        return;
    }

    w.opener = null;
    w.document.write(posterHtml(l.branch.name, l.activeQr.qrDataUri));
    w.document.close();
    // Print only once the code and the pen font are there.
    void Promise.all([
        w.document.fonts.ready,
        ...[...w.document.images].map((i) => i.decode()),
    ]).then(() => w.print());
};
const card =
    'rounded-2xl bg-card p-5 shadow-card dark:ring-1 dark:ring-white/5';
const small =
    'text-[13px] font-medium text-link hover:underline focus-visible:outline-2 focus-visible:outline-ring';
</script>

<template>
    <div class="flex min-w-0 flex-col gap-4">
        <h2 v-if="heading" class="text-[20px] font-semibold tracking-[-0.01em]">
            {{ heading }}
        </h2>
        <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            <section
                v-for="x in groups"
                :key="x.name"
                :class="card"
                class="flex flex-col gap-4"
                :aria-label="x.name"
                data-test="check-in-link"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2
                            class="truncate text-[20px] font-semibold tracking-[-0.01em]"
                        >
                            {{ x.name }}
                        </h2>
                        <p class="truncate text-[13px] text-muted-foreground">
                            {{ x.now?.label ?? 'No active link' }}
                        </p>
                    </div>
                    <StatusBadge
                        status="qr_link"
                        v-bind="badge(x.now ?? x.list[0])"
                    />
                </div>
                <div v-if="x.now" class="flex flex-1 items-center gap-4">
                    <img
                        v-if="x.now.activeQr"
                        :src="x.now.activeQr.qrDataUri"
                        :alt="`Check-in QR for ${x.name}`"
                        class="size-24 flex-none rounded-[10px] border bg-white p-1.5"
                    />
                    <div class="min-w-0 flex-1">
                        <p
                            class="text-[28px] leading-8 font-semibold tabular-nums"
                            :class="soon(x.now) && 'text-warning-strong'"
                        >
                            {{ left(x.now) }}
                        </p>
                        <p class="text-[13px] text-muted-foreground">
                            Days remaining
                        </p>
                        <div
                            role="progressbar"
                            :aria-valuenow="Math.round(share(x.now))"
                            aria-valuemin="0"
                            aria-valuemax="100"
                            aria-label="Time remaining"
                            class="mt-2 h-1.5 overflow-hidden rounded-full bg-muted"
                        >
                            <div
                                class="h-full rounded-full"
                                :class="
                                    soon(x.now) ? 'bg-warning' : 'bg-success'
                                "
                                :style="{ width: `${share(x.now)}%` }"
                            />
                        </div>
                        <p class="mt-2 text-[13px] text-muted-foreground">
                            Expiry date: {{ formatDate(x.now.expiresAt) }}
                        </p>
                    </div>
                </div>
                <div
                    v-else
                    class="flex min-h-24 flex-1 items-center justify-between gap-3 text-[14px] text-muted-foreground"
                >
                    Patients cannot check in by QR at this branch.
                </div>
                <Button
                    v-if="x.now"
                    variant="outline"
                    class="w-full rounded-full"
                    @click="view(x.name)"
                    >View</Button
                >
                <div v-else class="flex items-center gap-4">
                    <Button
                        v-if="x.id"
                        class="flex-1 rounded-full"
                        @click="startCreate(x)"
                        >Create link</Button
                    ><button
                        v-if="x.list.length"
                        type="button"
                        :class="small"
                        @click="view(x.name, 'history')"
                    >
                        History
                    </button>
                </div>
            </section>
        </div>

        <HrFormDialog
            v-if="g"
            v-model:open="show"
            title="Check-in QR link"
            :hero="{
                label: 'Branch',
                value: g.name,
                detail: badge(g.now ?? g.list[0]).label,
            }"
            width="sm:max-w-[560px]"
        >
            <OperationalTabs
                v-model="tab"
                :tabs="tabs"
                label="Check-in QR link"
                variant="pill"
            />
            <div class="mt-3 min-h-[232px]">
                <div
                    v-if="tab === 'qr' && g.now"
                    class="grid items-center gap-5 sm:grid-cols-[208px_1fr]"
                >
                    <img
                        v-if="g.now.activeQr"
                        :src="g.now.activeQr.qrDataUri"
                        :alt="`Check-in QR for ${g.name}`"
                        class="mx-auto aspect-square w-52 rounded-xl border bg-white p-3"
                    />
                    <p v-else class="text-[14px]">
                        This older QR cannot be shown again. Rotate the link to
                        get a new QR.
                    </p>
                    <dl class="min-w-0">
                        <div
                            v-for="[k, v] in facts"
                            :key="k"
                            class="grid min-h-10 grid-cols-[110px_1fr] items-center gap-2 border-b py-1.5 text-[14px] last:border-b-0"
                        >
                            <dt class="text-muted-foreground">{{ k }}</dt>
                            <dd class="font-medium [overflow-wrap:anywhere]">
                                {{ v }}
                            </dd>
                        </div>
                    </dl>
                </div>
                <div v-else>
                    <div
                        v-for="l in g.list"
                        :key="l.publicId"
                        class="flex min-h-14 items-center justify-between gap-3 border-b py-2 text-[14px] last:border-b-0"
                    >
                        <div>
                            <p class="font-medium">{{ l.label }}</p>
                            <p class="text-[13px] text-muted-foreground">
                                {{ formatDate(l.createdAt) }} –
                                {{ formatDate(l.revokedAt ?? l.expiresAt) }}
                            </p>
                        </div>
                        <StatusBadge status="qr_link" v-bind="badge(l)" />
                    </div>
                </div>
            </div>
            <template v-if="g.now" #more>
                <template v-if="g.now.activeQr"
                    ><button type="button" :class="small" @click="download">
                        Download</button
                    ><button type="button" :class="small" @click="copy">
                        {{ copied ? 'Copied' : 'Copy link' }}</button
                    ><a
                        :href="g.now.activeQr.url"
                        target="_blank"
                        rel="noreferrer"
                        :class="small"
                        >Open patient form</a
                    ></template
                >
                <button type="button" :class="small" @click="ask('rotate')">
                    Rotate link
                </button>
                <button
                    type="button"
                    class="text-[13px] font-medium text-destructive hover:underline focus-visible:outline-2 focus-visible:outline-ring"
                    @click="ask('revoke')"
                >
                    Revoke link
                </button>
            </template>
            <template #foot
                ><Button variant="outline" @click="show = false">Close</Button
                ><Button v-if="g.now?.activeQr" @click="print"
                    >Print poster</Button
                ></template
            >
        </HrFormDialog>

        <HrFormDialog
            v-if="creating"
            :open="true"
            title="Create link"
            :hero="{
                label: 'Branch',
                value: creating.name,
                detail: 'Check-in QR link',
            }"
            width="sm:max-w-[460px]"
            @update:open="(o: boolean) => !o && (creating = null)"
        >
            <form id="qr-create" @submit.prevent="create">
                <label
                    for="qr-label"
                    class="mb-1.5 block text-[13px] font-medium"
                    >Label</label
                ><Input id="qr-label" v-model="label" maxlength="120" />
                <p
                    v-if="error"
                    role="alert"
                    class="mt-1.5 text-[13px] text-destructive"
                >
                    {{ error }}
                </p>
            </form>
            <template #foot
                ><Button variant="outline" @click="creating = null"
                    >Cancel</Button
                ><Button type="submit" form="qr-create" :disabled="busy"
                    >Create link</Button
                ></template
            >
        </HrFormDialog>

        <OperationalConfirmDialog
            :open="Boolean(pending)"
            :title="
                pending?.type === 'rotate'
                    ? 'Rotate this check-in link?'
                    : 'Revoke this check-in link?'
            "
            :description="
                pending?.type === 'rotate'
                    ? 'The QR in use stops working immediately. Print the new QR to replace it.'
                    : 'The QR in use stops working immediately. The history is kept.'
            "
            :hero="{
                label: 'Check-in link',
                value: pending?.link.branch.name,
                detail: pending?.link.label,
            }"
            :confirm-label="
                pending?.type === 'rotate' ? 'Rotate link' : 'Revoke link'
            "
            :processing-label="
                pending?.type === 'rotate' ? 'Rotating…' : 'Revoking…'
            "
            :processing="busy"
            :error="error"
            destructive
            @update:open="(o: boolean) => !o && (pending = null)"
            @confirm="confirm"
        />
    </div>
</template>

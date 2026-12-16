<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { EmptyState } from '@/components/ui/state';
import { OperationalTabs } from '@/components/ui/tabs';
import { Textarea } from '@/components/ui/textarea';

type PanelRow = {
    id: number;
    code: string;
    name: string;
    verificationMode: 'url' | 'remark';
    verificationUrl: string | null;
    verificationRemark: string | null;
    priceTiers: string[];
    isActive: boolean;
    lockVersion: number;
    editUrl: string;
};

const props = defineProps<{
    tab: 'all' | 'active' | 'archived';
    q: string;
    counts: { all: number; active: number; archived: number };
    panels: PanelRow[];
    pagination: { currentPage: number; lastPage: number; total: number };
    selfPayMethods: string[];
    claimMessage: {
        body: string;
        lockVersion: number;
        fields: { key: string; label: string }[];
        maxLength: number;
    };
    can: { managePaymentMethods: boolean };
}>();

const page = usePage();
// Clean Look: the active branch always shows under the page title.
const branchName = computed(() => page.props.branchContext?.active?.name ?? '');
const search = ref(props.q);

const go = (params: { tab?: string; q?: string; page?: number }) => {
    router.get(
        '/checkout-settings',
        {
            tab: params.tab ?? props.tab,
            q: (params.q ?? search.value) || undefined,
            page: params.page && params.page > 1 ? params.page : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
};

const toggle = (panel: PanelRow) => {
    router.post(
        `/checkout-settings/panels/${panel.id}/active`,
        { active: !panel.isActive, lock_version: panel.lockVersion },
        { preserveScroll: true },
    );
};

const messageForm = useForm({
    body: props.claimMessage.body,
    lock_version: props.claimMessage.lockVersion,
});
const messageBox = ref<InstanceType<typeof Textarea> | null>(null);
const insertField = (key: string) => {
    const token = `{${key}}`;
    const box = messageBox.value?.$el as HTMLTextAreaElement | undefined;
    const start = box?.selectionStart ?? messageForm.body.length;
    const end = box?.selectionEnd ?? start;
    messageForm.body =
        messageForm.body.slice(0, start) + token + messageForm.body.slice(end);
    requestAnimationFrame(() => {
        box?.focus();
        box?.setSelectionRange(start + token.length, start + token.length);
    });
};
const saveMessage = () =>
    messageForm.patch('/checkout-settings/claim-message', {
        preserveScroll: true,
        onSuccess: () => {
            messageForm.lock_version = props.claimMessage.lockVersion;
        },
    });

const tabs: { key: 'all' | 'active' | 'archived'; label: string }[] = [
    { key: 'all', label: 'All' },
    { key: 'active', label: 'Active' },
    { key: 'archived', label: 'Archived' },
];
</script>

<template>
    <Head title="Panel setup" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <!-- Page review 115, layout B (owner, 9 Dec 2026): the Panel setup hub header, the Panels list full width,
             then the claim message and the self-pay methods side by side. -->
        <header>
            <h1
                class="text-[19px] font-semibold tracking-[-0.01em] text-foreground"
            >
                Panel setup
            </h1>
            <p
                v-if="branchName"
                class="mt-0.5 text-[13px] text-muted-foreground"
            >
                {{ branchName }}
            </p>
        </header>
        <PanelHubTabs hub="setup" current="panels" />

        <section
            class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
            data-testid="panel-list"
        >
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 class="text-base font-semibold">
                        Panel payment method
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Add, edit, archive or restore your Panels. A Panel that
                        has visits or claims is archived, never deleted.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <form
                        class="flex items-center"
                        @submit.prevent="go({ page: 1 })"
                    >
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search Panel"
                            maxlength="100"
                            aria-label="Search Panel"
                            class="h-9 w-56 max-w-full rounded-full"
                        />
                    </form>
                    <Button
                        as-child
                        class="rounded-full px-[22px] font-semibold"
                    >
                        <Link href="/checkout-settings/panels/create">
                            Add panel
                        </Link>
                    </Button>
                </div>
            </div>

            <!-- Owner rule: a count on a pill is a solid blue badge (the pill variant draws it and carries its own
                 SlidingPill); the grey track around it is set here. -->
            <OperationalTabs
                variant="pill"
                class="mt-3 w-fit max-w-full rounded-full bg-muted p-0.75"
                :model-value="tab"
                label="Panels"
                :tabs="
                    tabs.map((item) => ({
                        value: item.key,
                        label: item.label,
                        count: counts[item.key] || undefined,
                    }))
                "
                @update:model-value="(value) => go({ tab: value, page: 1 })"
            />

            <EmptyState
                v-if="panels.length === 0"
                class="mt-3"
                title="No Panels found."
                description="Try another search, or add a Panel."
            />
            <ul v-else class="mt-2 flex flex-col" aria-label="Panels">
                <li
                    v-for="panel in panels"
                    :key="panel.id"
                    class="flex min-h-14 flex-wrap items-center gap-x-3.5 gap-y-1 border-t border-border/60 py-2 first:border-t-0"
                >
                    <span
                        aria-hidden="true"
                        class="flex size-8 shrink-0 items-center justify-center rounded-full bg-info-wash text-[11px] font-semibold text-info"
                        >{{ panel.code.slice(0, 3).toUpperCase() }}</span
                    >
                    <div class="min-w-0 flex-[1_1_220px]">
                        <div class="truncate font-medium" :title="panel.name">
                            {{ panel.name }}
                        </div>
                        <div
                            class="truncate text-xs text-muted-foreground"
                            :title="
                                panel.verificationUrl ||
                                panel.verificationRemark ||
                                ''
                            "
                        >
                            <span class="font-mono">{{ panel.code }}</span>
                            <template v-if="panel.verificationUrl">
                                ·
                                <a
                                    :href="panel.verificationUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="underline"
                                >
                                    {{ panel.verificationUrl }}
                                </a>
                            </template>
                            <template v-else-if="panel.verificationRemark">
                                · {{ panel.verificationRemark }}
                            </template>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-1">
                        <span
                            v-for="tier in panel.priceTiers"
                            :key="tier"
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs text-muted-foreground"
                        >
                            {{ tier }}
                        </span>
                    </div>
                    <span
                        class="w-16 text-right text-xs font-semibold"
                        :class="
                            panel.isActive
                                ? 'text-success'
                                : 'text-muted-foreground'
                        "
                        >{{ panel.isActive ? 'Active' : 'Archived' }}</span
                    >
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="panel.isActive"
                        :aria-label="
                            panel.isActive
                                ? `Archive ${panel.name}`
                                : `Restore ${panel.name}`
                        "
                        class="relative inline-flex h-11 w-14 items-center justify-center"
                        @click="toggle(panel)"
                    >
                        <span
                            class="relative inline-flex h-6 w-11 items-center rounded-full transition-colors"
                            :class="
                                panel.isActive
                                    ? 'bg-success'
                                    : 'bg-muted-foreground/40'
                            "
                        >
                            <span
                                class="inline-block size-5 rounded-full bg-white transition-transform"
                                :class="
                                    panel.isActive
                                        ? 'translate-x-5'
                                        : 'translate-x-0.5'
                                "
                            />
                        </span>
                    </button>
                    <Button
                        as-child
                        variant="outline"
                        size="sm"
                        class="rounded-full px-4"
                    >
                        <Link
                            :href="panel.editUrl"
                            :aria-label="`Edit ${panel.name}`"
                        >
                            Edit
                        </Link>
                    </Button>
                </li>
            </ul>

            <div
                v-if="pagination.lastPage > 1"
                class="mt-3 flex items-center justify-end gap-2 text-sm"
            >
                <Button
                    variant="outline"
                    size="sm"
                    class="rounded-full"
                    :disabled="pagination.currentPage <= 1"
                    @click="go({ page: pagination.currentPage - 1 })"
                >
                    Previous
                </Button>
                <span class="tabular-nums">
                    {{ pagination.currentPage }} / {{ pagination.lastPage }}
                </span>
                <Button
                    variant="outline"
                    size="sm"
                    class="rounded-full"
                    :disabled="pagination.currentPage >= pagination.lastPage"
                    @click="go({ page: pagination.currentPage + 1 })"
                >
                    Next
                </Button>
            </div>
        </section>

        <div
            class="grid items-start gap-4 lg:grid-cols-[minmax(0,1.7fr)_minmax(0,1fr)]"
        >
            <section
                class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="claim-message"
            >
                <h2 class="text-base font-semibold">Claim message template</h2>
                <p class="text-sm text-muted-foreground">
                    A pre-filled message for a single claim. Panel Officers copy
                    it from the claim page and send it to the Panel themselves;
                    nothing is sent from KPJaya. Plain text only.
                </p>
                <form class="mt-3 grid gap-3" @submit.prevent="saveMessage">
                    <Textarea
                        ref="messageBox"
                        v-model="messageForm.body"
                        rows="7"
                        :maxlength="claimMessage.maxLength"
                        placeholder="Type the message, then insert smart fields below"
                        aria-label="Claim message"
                    />
                    <div
                        class="flex flex-wrap justify-between gap-2 text-xs text-muted-foreground"
                    >
                        <span>These fields are filled in from the claim:</span>
                        <span class="tabular-nums">
                            Characters: {{ messageForm.body.length }} /
                            {{ claimMessage.maxLength }}
                        </span>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        <button
                            v-for="field in claimMessage.fields"
                            :key="field.key"
                            type="button"
                            class="min-h-11 rounded-full bg-muted px-3.5 text-[13px] transition-colors hover:bg-muted/70 focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none lg:min-h-8"
                            @click="insertField(field.key)"
                        >
                            {{ field.label }}
                        </button>
                    </div>
                    <InputError :message="messageForm.errors.body" />
                    <InputError :message="messageForm.errors.lock_version" />
                    <div>
                        <Button
                            type="submit"
                            class="rounded-full px-[22px] font-semibold"
                            :disabled="messageForm.processing"
                        >
                            Save message
                        </Button>
                    </div>
                </form>
            </section>

            <section
                class="rounded-2xl bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
                data-testid="self-pay-methods"
            >
                <h2 class="text-base font-semibold">Self-pay payment method</h2>
                <p class="text-sm text-muted-foreground">
                    Payment methods available for self-pay checkout.
                </p>
                <ul class="mt-3 text-sm">
                    <li
                        v-for="method in selfPayMethods"
                        :key="method"
                        class="flex items-center justify-between gap-2 border-t border-border/60 py-2 first:border-t-0"
                    >
                        <span class="min-w-0 truncate">{{ method }}</span>
                        <span
                            class="shrink-0 rounded-full bg-muted px-2.5 py-0.5 text-xs text-muted-foreground"
                        >
                            Self-pay
                        </span>
                    </li>
                    <li
                        v-if="selfPayMethods.length === 0"
                        class="py-2 text-muted-foreground"
                    >
                        No active payment methods.
                    </li>
                </ul>
                <Button
                    v-if="can.managePaymentMethods"
                    variant="outline"
                    class="mt-3 rounded-full"
                    as-child
                >
                    <Link href="/payment-methods">Manage payment methods</Link>
                </Button>
            </section>
        </div>
    </main>
</template>

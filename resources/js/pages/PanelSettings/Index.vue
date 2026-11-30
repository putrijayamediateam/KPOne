<script setup lang="ts">
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PageHeader } from '@/components/ui/page-header';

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

const search = ref(props.q);
const menuFor = ref<number | null>(null);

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
const messageBox = ref<HTMLTextAreaElement | null>(null);
const insertField = (key: string) => {
    const token = `{${key}}`;
    const box = messageBox.value;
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
    <Head title="Checkout settings" />
    <main
        class="mx-auto flex w-full max-w-6xl flex-1 flex-col gap-6 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <PageHeader
            title="Checkout settings"
            description="Panels and the payment methods used at checkout."
        />

        <section
            class="rounded-[26px] bg-card p-5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            data-testid="panel-list"
        >
            <h2 class="text-base font-semibold">Panel payment method</h2>
            <p class="text-sm text-muted-foreground">
                Add, edit, archive or restore your Panels. A Panel that has
                visits or claims is archived, never deleted.
            </p>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap gap-1.5" role="tablist">
                    <button
                        v-for="item in tabs"
                        :key="item.key"
                        type="button"
                        role="tab"
                        :aria-selected="tab === item.key"
                        class="min-h-11 rounded-full px-4 text-sm"
                        :class="
                            tab === item.key
                                ? 'bg-muted font-semibold shadow-[inset_0_0_0_1.5px_var(--foreground)]'
                                : 'bg-muted/50 text-muted-foreground'
                        "
                        @click="go({ tab: item.key, page: 1 })"
                    >
                        {{ item.label }} ({{ counts[item.key] }})
                    </button>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <form
                        class="flex items-center gap-2"
                        @submit.prevent="go({ page: 1 })"
                    >
                        <Input
                            v-model="search"
                            type="search"
                            placeholder="Search Panel"
                            maxlength="100"
                            aria-label="Search Panel"
                            class="h-11 w-56 rounded-full"
                        />
                    </form>
                    <Button
                        as-child
                        :variant="messageForm.isDirty ? 'secondary' : 'default'"
                    >
                        <Link href="/checkout-settings/panels/create">
                            Add panel
                        </Link>
                    </Button>
                </div>
            </div>

            <div
                v-if="panels.length === 0"
                class="mt-4 rounded-lg border border-dashed p-5 text-sm text-muted-foreground"
            >
                No Panels found.
            </div>
            <ul v-else class="mt-3 flex flex-col" aria-label="Panels">
                <li
                    v-for="panel in panels"
                    :key="panel.id"
                    class="relative flex min-h-14 flex-wrap items-center gap-x-3.5 gap-y-1 rounded-[14px] px-3 py-2 hover:bg-muted/50"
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
                            class="rounded-full bg-muted px-2.5 py-0.5 text-xs"
                        >
                            {{ tier }}
                        </span>
                    </div>
                    <span
                        class="text-xs font-semibold"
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
                    <div class="relative">
                        <button
                            type="button"
                            class="min-h-11 min-w-11 rounded-full hover:bg-muted"
                            :aria-label="`Actions for ${panel.name}`"
                            @click="
                                menuFor = menuFor === panel.id ? null : panel.id
                            "
                        >
                            •••
                        </button>
                        <div
                            v-if="menuFor === panel.id"
                            class="absolute top-12 right-0 z-10 w-36 rounded-lg border bg-card p-1 shadow-md"
                        >
                            <Link
                                :href="panel.editUrl"
                                class="block rounded px-3 py-2.5 text-sm hover:bg-muted"
                            >
                                Edit
                            </Link>
                            <button
                                type="button"
                                class="block min-h-11 w-full rounded px-3 py-2 text-left text-sm hover:bg-muted"
                                @click="
                                    menuFor = null;
                                    toggle(panel);
                                "
                            >
                                {{ panel.isActive ? 'Archive' : 'Restore' }}
                            </button>
                        </div>
                    </div>
                </li>
            </ul>

            <div
                v-if="pagination.lastPage > 1"
                class="mt-3 flex items-center justify-end gap-2 text-sm"
            >
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="pagination.currentPage <= 1"
                    @click="go({ page: pagination.currentPage - 1 })"
                >
                    Previous
                </Button>
                <span>
                    {{ pagination.currentPage }} / {{ pagination.lastPage }}
                </span>
                <Button
                    variant="outline"
                    size="sm"
                    :disabled="pagination.currentPage >= pagination.lastPage"
                    @click="go({ page: pagination.currentPage + 1 })"
                >
                    Next
                </Button>
            </div>
        </section>

        <section
            class="rounded-[26px] bg-card p-5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
            data-testid="claim-message"
        >
            <h2 class="text-base font-semibold">Claim message template</h2>
            <p class="text-sm text-muted-foreground">
                A pre-filled message for a single claim. Panel Officers copy it
                from the claim page and send it to the Panel themselves; nothing
                is sent from KPOne. Plain text only.
            </p>
            <form class="mt-3 grid gap-3" @submit.prevent="saveMessage">
                <textarea
                    ref="messageBox"
                    v-model="messageForm.body"
                    rows="8"
                    :maxlength="claimMessage.maxLength"
                    class="w-full rounded-[14px] border-0 bg-muted/60 p-3.5 text-sm"
                    placeholder="Type the message, then insert smart fields below"
                    aria-label="Claim message"
                />
                <div
                    class="flex flex-wrap justify-between gap-2 text-xs text-muted-foreground"
                >
                    <span>These fields are filled in from the claim:</span>
                    <span>
                        Characters: {{ messageForm.body.length }} /
                        {{ claimMessage.maxLength }}
                    </span>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button
                        v-for="field in claimMessage.fields"
                        :key="field.key"
                        type="button"
                        class="min-h-11 rounded-full border px-4 text-sm hover:bg-muted"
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
                        :variant="messageForm.isDirty ? 'default' : 'outline'"
                        :disabled="messageForm.processing"
                    >
                        Save message
                    </Button>
                </div>
            </form>
        </section>

        <section
            class="rounded-[26px] bg-card p-5 shadow-[0_1px_2px_rgba(17,17,26,0.05),0_0_0_1px_rgba(17,17,26,0.04)]"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold">
                        Self-pay payment method
                    </h2>
                    <p class="text-sm text-muted-foreground">
                        Payment methods available for self-pay checkout.
                    </p>
                </div>
                <Button
                    v-if="can.managePaymentMethods"
                    variant="outline"
                    as-child
                >
                    <Link href="/payment-methods">Manage payment methods</Link>
                </Button>
            </div>
            <ul class="mt-3 divide-y text-sm">
                <li
                    v-for="method in selfPayMethods"
                    :key="method"
                    class="flex items-center justify-between py-2"
                >
                    <span>{{ method }}</span>
                    <span class="rounded bg-muted px-2 py-0.5 text-xs">
                        SELF PAY
                    </span>
                </li>
                <li
                    v-if="selfPayMethods.length === 0"
                    class="py-2 text-muted-foreground"
                >
                    No active payment methods.
                </li>
            </ul>
        </section>
    </main>
</template>

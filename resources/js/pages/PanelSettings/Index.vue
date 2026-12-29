<script setup lang="ts">
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import PanelHubTabs from '@/components/panel/PanelHubTabs.vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import { CompactPagination } from '@/components/ui/pagination';
import { Textarea } from '@/components/ui/textarea';
import { myr } from '@/types/billing';

type PanelRow = {
    id: number;
    code: string;
    name: string;
    type: string | null;
    dueRule: string;
    followUpDays: number;
    visitLimitSen: number | null;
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
    claimMessage: {
        body: string;
        lockVersion: number;
        fields: { key: string; label: string }[];
        maxLength: number;
    };
    /** Drawn behind the Add or Edit panel pop-up. */
    backdrop?: boolean;
}>();

const page = usePage();
// Clean Look: the active branch always shows under the page title.
const branchName = computed(() => page.props.branchContext?.active?.name ?? '');

const go = (params: { tab?: string; q?: string; page?: number }) => {
    router.get(
        '/checkout-settings',
        {
            tab: params.tab ?? props.tab,
            q: (params.q ?? props.q) || undefined,
            page: params.page && params.page > 1 ? params.page : undefined,
        },
        { preserveScroll: true, preserveState: true },
    );
};
// Owner, 28 Dec 2026: nothing the page had before is lost, so All, the counts, the status and the price books stay.
const tabs = [
    { key: 'all', label: 'All' },
    { key: 'active', label: 'Active' },
    { key: 'archived', label: 'Archived' },
] as const;

const searchOpen = ref(false);
const search = ref('');
const openSearch = () => {
    search.value = props.q;
    searchOpen.value = true;
};
const applySearch = () => {
    searchOpen.value = false;
    go({ q: search.value.trim(), page: 1 });
};

// Archive asks first; Restore saves at once, as in the prototype.
const archiving = ref<PanelRow | null>(null);
const busy = ref(false);
const activeError = ref('');
const toggle = (panel: PanelRow) => {
    if (busy.value) {
        return;
    }

    busy.value = true;
    activeError.value = '';
    router.post(
        `/checkout-settings/panels/${panel.id}/active`,
        { active: !panel.isActive, lock_version: panel.lockVersion },
        {
            preserveScroll: true,
            onSuccess: () => {
                archiving.value = null;
            },
            onError: (errors) => {
                archiving.value = null;
                activeError.value =
                    errors.panel ?? errors.lock_version ?? 'Not saved.';
            },
            onFinish: () => {
                busy.value = false;
            },
        },
    );
};

const fieldTokens = computed(() =>
    props.claimMessage.fields.map((field) => `{${field.key}}`).join(' '),
);
const messageOpen = ref(false);
const messageForm = useForm({
    body: props.claimMessage.body,
    lock_version: props.claimMessage.lockVersion,
});
const openMessage = () => {
    messageForm.clearErrors();
    messageForm.body = props.claimMessage.body;
    messageForm.lock_version = props.claimMessage.lockVersion;
    messageOpen.value = true;
};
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
            messageOpen.value = false;
        },
    });
</script>

<template>
    <Head v-if="!backdrop" title="Panel setup" />
    <main
        class="flex w-full min-w-0 flex-1 flex-col gap-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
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

        <!-- Billing and Panel page 9 (owner, 28 Dec 2026): laid out like the prototype. -->
        <section
            class="space-y-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
            data-testid="panel-list"
        >
            <div>
                <h2 class="text-[16px] font-semibold">Panels</h2>
                <p class="text-[13px] text-muted-foreground">
                    Add, edit, archive or restore your Panels. A Panel that has
                    visits or claims is archived, never deleted.
                </p>
            </div>
            <div class="flex flex-wrap gap-2">
                <Button
                    v-for="item in tabs"
                    :key="item.key"
                    type="button"
                    variant="outline"
                    class="h-10 rounded-full px-4 font-semibold"
                    :class="
                        tab === item.key &&
                        'border-foreground! bg-foreground! text-background! hover:bg-foreground/90!'
                    "
                    :aria-pressed="tab === item.key"
                    @click="go({ tab: item.key, page: 1 })"
                >
                    {{ item.label }}
                    <span
                        v-if="counts[item.key]"
                        class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-primary px-1.5 text-[12px] font-semibold text-primary-foreground tabular-nums"
                        >{{ counts[item.key] }}</span
                    >
                </Button>
                <Button
                    type="button"
                    variant="outline"
                    class="h-10 max-w-60 rounded-full px-4 font-semibold"
                    @click="openSearch"
                >
                    <span class="truncate">{{
                        q ? `Search: ${q}` : 'Search Panel'
                    }}</span>
                </Button>
                <Button as-child class="h-10 rounded-full px-5 font-semibold">
                    <Link href="/checkout-settings/panels/create"
                        >Add panel</Link
                    >
                </Button>
            </div>
            <InputError :message="activeError" />
            <p
                v-if="panels.length === 0"
                class="rounded-[14px] bg-[#f5f6f8] p-6 text-center text-[13px] text-muted-foreground dark:bg-white/5"
            >
                No Panels found. Try another search, or add a Panel.
            </p>
            <!-- Phones: one block per Panel, two facts a line, so nothing scrolls sideways. -->
            <table v-else class="w-full text-[13.5px] max-md:block">
                <thead class="max-md:hidden">
                    <tr
                        class="border-b text-left text-[12.5px] text-muted-foreground [&_th]:py-2.5 [&_th]:pr-3 [&_th]:font-medium"
                    >
                        <th class="pl-2">Panel</th>
                        <th>Type</th>
                        <th>Verification</th>
                        <th>Claim submission due date</th>
                        <th>Follow up after</th>
                        <th>Limit per visit</th>
                        <th><span class="sr-only">Actions</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y max-md:block">
                    <tr
                        v-for="panel in panels"
                        :key="panel.id"
                        class="align-middle max-md:grid max-md:grid-cols-2 max-md:gap-x-3 max-md:gap-y-2 max-md:py-3 [&_td]:py-3 [&_td]:pr-3 max-md:[&_td]:px-0 max-md:[&_td]:py-0"
                    >
                        <td class="pl-2">
                            <div class="font-semibold">{{ panel.name }}</div>
                            <div class="text-[12.5px] text-muted-foreground">
                                {{ panel.code }}
                            </div>
                            <div class="mt-1 flex flex-wrap gap-1">
                                <span
                                    class="rounded-full px-2 py-0.5 text-[12px] font-semibold"
                                    :class="
                                        panel.isActive
                                            ? 'bg-success-wash text-success'
                                            : 'bg-muted text-muted-foreground'
                                    "
                                    >{{
                                        panel.isActive ? 'Active' : 'Archived'
                                    }}</span
                                >
                                <span
                                    v-for="tier in panel.priceTiers"
                                    :key="tier"
                                    class="rounded-full bg-muted px-2 py-0.5 text-[12px] text-muted-foreground"
                                    :title="`Price book: ${tier}`"
                                    >{{ tier }}</span
                                >
                            </div>
                        </td>
                        <td>{{ panel.type ?? '—' }}</td>
                        <td class="max-w-64">
                            <template v-if="panel.verificationMode === 'url'">
                                <div>URL to panel platform</div>
                                <a
                                    v-if="panel.verificationUrl"
                                    :href="panel.verificationUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="block truncate text-[12.5px] text-muted-foreground hover:text-primary hover:underline"
                                    :title="panel.verificationUrl"
                                    >{{ panel.verificationUrl }}</a
                                >
                                <div
                                    v-else
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    No link yet
                                </div>
                            </template>
                            <template v-else>
                                <div>Manual remark</div>
                                <div
                                    class="text-[12.5px] text-muted-foreground"
                                >
                                    {{ panel.verificationRemark ?? '—' }}
                                </div>
                            </template>
                        </td>
                        <td>
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Claim submission due date
                            </div>
                            {{ panel.dueRule }}
                        </td>
                        <td>
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Follow up after
                            </div>
                            {{ panel.followUpDays }}
                            {{ panel.followUpDays === 1 ? 'day' : 'days' }}
                        </td>
                        <td class="whitespace-nowrap tabular-nums">
                            <div
                                class="text-[12px] text-muted-foreground md:hidden"
                            >
                                Limit per visit
                            </div>
                            {{
                                panel.visitLimitSen === null
                                    ? '—'
                                    : myr(panel.visitLimitSen)
                            }}
                        </td>
                        <td class="max-md:col-span-2">
                            <div class="flex gap-2 md:justify-end">
                                <Button
                                    as-child
                                    variant="outline"
                                    class="h-9 rounded-full px-4 font-semibold max-lg:h-11"
                                >
                                    <Link
                                        :href="panel.editUrl"
                                        :aria-label="`Edit ${panel.name}`"
                                        >Edit</Link
                                    >
                                </Button>
                                <Button
                                    type="button"
                                    variant="outline"
                                    class="h-9 rounded-full px-4 font-semibold max-lg:h-11"
                                    :disabled="busy"
                                    :aria-label="
                                        panel.isActive
                                            ? `Archive ${panel.name}`
                                            : `Restore ${panel.name}`
                                    "
                                    @click="
                                        panel.isActive
                                            ? (archiving = panel)
                                            : toggle(panel)
                                    "
                                >
                                    {{ panel.isActive ? 'Archive' : 'Restore' }}
                                </Button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
            <CompactPagination
                v-if="pagination.lastPage > 1"
                :current-page="pagination.currentPage"
                :last-page="pagination.lastPage"
                :total="pagination.total"
                @change="(value: number) => go({ page: value })"
            />
        </section>

        <section
            class="rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(16,24,40,0.05)] dark:ring-1 dark:ring-white/5"
            data-testid="claim-message"
        >
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-[16px] font-semibold">
                        Claim message template
                    </h2>
                    <p class="text-[13px] text-muted-foreground">
                        A pre-filled message for a single claim. Panel Officers
                        copy it from the claim page and send it to the Panel
                        themselves; nothing is sent from KPJaya. Plain text
                        only.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    class="h-10 rounded-full px-5 font-semibold"
                    aria-label="Edit the claim message"
                    @click="openMessage"
                >
                    Edit
                </Button>
            </div>
            <p
                class="mt-3 border-t pt-3 text-[14px] break-words whitespace-pre-line"
            >
                {{ claimMessage.body || 'No message yet.' }}
            </p>
            <p
                class="mt-3 rounded-[12px] bg-[#f5f6f8] px-3.5 py-2.5 text-[13px] break-words dark:bg-white/5"
            >
                These fields are filled in from the claim: {{ fieldTokens }}
            </p>
        </section>

        <Dialog v-if="!backdrop" v-model:open="searchOpen">
            <DialogContent class="confirm-card form-card sm:max-w-[480px]">
                <DialogTitle>Search Panel</DialogTitle>
                <ConfirmHero
                    label="Panels"
                    value="Search"
                    detail="By Panel name or code"
                />
                <form @submit.prevent="applySearch">
                    <div class="form-panel">
                        <DialogDescription class="sr-only"
                            >Type a Panel name or code.</DialogDescription
                        >
                        <label class="grid gap-1 text-[13px] font-semibold">
                            <span>Search</span>
                            <input
                                v-model="search"
                                type="search"
                                maxlength="100"
                                class="h-11 w-full rounded-[10px] !border-[1px] border-0 border-[#d2d2d7] bg-card px-3 text-[15px] outline-none focus-visible:border-primary dark:border-white/15"
                            />
                        </label>
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            @click="searchOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit">Search</Button>
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <Dialog
            v-if="!backdrop"
            :open="messageOpen"
            @update:open="!messageForm.processing && (messageOpen = $event)"
        >
            <DialogContent class="confirm-card form-card sm:max-w-[640px]">
                <DialogTitle>Claim message</DialogTitle>
                <ConfirmHero
                    label="Claim message"
                    :value="branchName"
                    detail="Type the message, then insert smart fields"
                />
                <form @submit.prevent="saveMessage">
                    <div class="form-panel">
                        <DialogDescription
                            >Type the message, then insert smart fields
                            below</DialogDescription
                        >
                        <Textarea
                            ref="messageBox"
                            v-model="messageForm.body"
                            rows="7"
                            :maxlength="claimMessage.maxLength"
                            placeholder="Type the message, then insert smart fields below"
                            aria-label="Claim message"
                            class="rounded-[10px]! text-[15px]"
                        />
                        <div
                            class="flex flex-wrap justify-between gap-2 text-xs text-muted-foreground"
                        >
                            <span
                                >These fields are filled in from the
                                claim:</span
                            >
                            <span class="tabular-nums"
                                >Characters: {{ messageForm.body.length }} /
                                {{ claimMessage.maxLength }}</span
                            >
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
                        <InputError
                            :message="messageForm.errors.lock_version"
                        />
                    </div>
                    <div class="confirm-actions">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="messageForm.processing"
                            @click="messageOpen = false"
                            >Cancel</Button
                        >
                        <Button type="submit" :disabled="messageForm.processing"
                            >Save message</Button
                        >
                    </div>
                </form></DialogContent
            >
        </Dialog>

        <OperationalConfirmDialog
            v-if="!backdrop"
            :open="archiving !== null"
            title="Archive this Panel?"
            description="It stays on old visits and claims. It can be restored."
            :hero="{
                label: 'Panel',
                value: archiving?.name,
                detail: archiving?.code,
            }"
            destructive
            confirm-label="Archive"
            processing-label="Archiving…"
            :processing="busy"
            @update:open="!$event && (archiving = null)"
            @confirm="archiving && toggle(archiving)"
        />
    </main>
</template>

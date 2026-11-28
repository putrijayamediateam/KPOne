<script setup lang="ts">
import { Head, router, useForm, usePage } from '@inertiajs/vue3';
import { ArrowLeft } from '@lucide/vue';
import { ref, watch } from 'vue';
import InputError from '@/components/InputError.vue';
import { ActionLink } from '@/components/ui/action-link';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PageHeader } from '@/components/ui/page-header';
import { formatInventoryReason } from '@/lib/inventory-picker';
import { formatDate } from '@/lib/presentation';
type Row = {
    public_id: string;
    batch_number: string;
    expiry_date: string;
    sku_code: string;
    status: string;
    reason: string | null;
    lock_version: number;
    canPlace: boolean;
    canRelease: boolean;
};
const props = defineProps<{
    holds: {
        branchId: number;
        branchName: string;
        q: string;
        rows: Row[];
        page: number;
        lastPage: number;
        total: number;
    };
}>();
const query = ref(props.holds.q);
const open = ref(false);
const selected = ref<Row | null>(null);
const action = ref<'place' | 'release'>('place');
const page = usePage();
const form = useForm({
    expected_branch_id: props.holds.branchId,
    lock_version: 0,
    retry_key: '',
    reason: '',
});
const placeReasons = [
    'suspected_quality_issue',
    'recall',
    'damaged',
    'other_safety',
];
const releaseReasons = [
    'cleared_by_supplier',
    'inspection_passed',
    'other_approved',
];
const label = (value: string) => value.replaceAll('_', ' ');
const show = (row: Row, next: 'place' | 'release') => {
    selected.value = row;
    action.value = next;
    form.clearErrors();
    form.expected_branch_id = props.holds.branchId;
    form.lock_version = row.lock_version;
    form.retry_key = crypto.randomUUID();
    form.reason = '';
    open.value = true;
};
const search = (number = 1) =>
    router.get('/inventory/batch-holds', { q: query.value, page: number });
const submit = () => {
    if (!selected.value) {
        return;
    }

    form.post(
        `/inventory/batch-holds/${selected.value.public_id}/${action.value}`,
        {
            preserveScroll: true,
            onSuccess: () => {
                open.value = false;
                selected.value = null;
            },
        },
    );
};
watch(
    () => page.props.branchContext?.active?.id,
    () => {
        open.value = false;
        selected.value = null;
        query.value = '';
        form.reset();
    },
);
</script>

<template>
    <Head title="Batch safety holds" />
    <main
        class="mx-auto w-full max-w-[1600px] space-y-4 px-4 py-4 sm:px-6 lg:px-8 lg:py-6"
    >
        <ActionLink
            href="/inventory"
            variant="ghost"
            class="-ml-3 min-h-11 self-start"
            ><ArrowLeft class="size-4" aria-hidden="true" />
            Inventory</ActionLink
        >
        <PageHeader
            title="Batch safety holds"
            :description="`${holds.branchName} · A hold applies to this batch at this branch only. Multi-branch recalls need one hold per branch.`"
        />
        <!-- CL3 (demo Batch safety holds): one list card with search and paging, the rules in a side panel. -->
        <div class="flex flex-wrap items-start gap-4">
            <section
                class="flex min-w-0 flex-[999_1_640px] flex-col gap-3 rounded-xl bg-card px-4 pt-4 pb-3 shadow-card sm:px-5"
                aria-label="Batches"
            >
                <form
                    class="flex flex-wrap items-end gap-2"
                    @submit.prevent="search()"
                >
                    <label class="min-w-0 flex-1 text-[13px]"
                        >Search SKU or batch<input
                            v-model="query"
                            maxlength="100"
                            class="mt-1 h-11 w-full rounded-[10px] border border-input bg-field-fill px-3 lg:h-9"
                    /></label>
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                    >
                        Search
                    </button>
                </form>
                <p class="text-[12.5px] text-muted-foreground">
                    {{ holds.total }} batches · 25 per page. Search includes
                    batches beyond this page.
                </p>
                <ul aria-label="Batch holds">
                    <li
                        v-for="row in holds.rows"
                        :key="row.public_id"
                        class="flex min-w-0 flex-col gap-2 border-t border-border/60 py-3 sm:flex-row sm:items-center sm:gap-3"
                    >
                        <div class="min-w-0 flex-1">
                            <h2 class="font-medium wrap-anywhere">
                                {{ row.sku_code }} · {{ row.batch_number }}
                            </h2>
                            <p class="text-[12.5px] text-muted-foreground">
                                Expiry:
                                <span class="whitespace-nowrap">{{
                                    formatDate(row.expiry_date)
                                }}</span>
                                · Status:
                                {{ label(row.status) }}
                            </p>
                        </div>
                        <p
                            v-if="row.reason"
                            class="self-start rounded-full bg-warning-wash px-2.5 py-0.5 text-xs font-semibold text-amber-800 sm:self-center dark:text-amber-300"
                        >
                            Held: {{ formatInventoryReason(row.reason) }}
                        </p>
                        <p
                            v-else
                            class="text-[12.5px] whitespace-nowrap text-muted-foreground"
                        >
                            No active branch hold
                        </p>
                        <div
                            class="flex shrink-0 flex-wrap items-center gap-2 sm:w-44 sm:justify-end"
                        >
                            <button
                                v-if="row.canPlace"
                                class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                                @click="show(row, 'place')"
                            >
                                Place safety hold
                            </button>
                            <button
                                v-if="row.canRelease"
                                class="inline-flex min-h-11 items-center justify-center rounded-full bg-primary px-4 text-sm font-medium whitespace-nowrap text-primary-foreground hover:bg-primary/85 lg:min-h-9"
                                @click="show(row, 'release')"
                            >
                                Release hold
                            </button>
                            <p
                                v-else-if="row.reason"
                                class="text-xs text-muted-foreground sm:text-right"
                            >
                                A different authorised checker is required for
                                release.
                            </p>
                        </div>
                    </li>
                </ul>
                <nav
                    aria-label="Batch hold pages"
                    class="flex items-center gap-3 border-t border-border/60 pt-3"
                >
                    <button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent lg:min-h-9"
                        :disabled="holds.lastPage <= 1 || holds.page <= 1"
                        @click="search(holds.page - 1)"
                    >
                        Previous</button
                    ><span class="text-[13px] text-muted-foreground"
                        >{{ holds.page }} / {{ holds.lastPage }}</span
                    ><button
                        class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:bg-transparent lg:min-h-9"
                        :disabled="
                            holds.lastPage <= 1 || holds.page >= holds.lastPage
                        "
                        @click="search(holds.page + 1)"
                    >
                        Next
                    </button>
                </nav>
            </section>
            <aside class="w-full min-w-0 flex-[1_1_280px] lg:max-w-[300px]">
                <section class="rounded-xl bg-card px-4 py-[18px] shadow-card">
                    <p class="text-[12.5px] text-muted-foreground">
                        Held stock cannot be allocated or dispensed. Placing or
                        releasing a hold changes no quantity and creates no
                        movement. A different authorised person must release the
                        hold. No disposal, patient tracing or notifications.
                    </p>
                </section>
            </aside>
        </div>
        <Dialog v-model:open="open"
            ><DialogContent class="max-h-[90dvh] overflow-y-auto"
                ><DialogHeader
                    ><DialogTitle>{{
                        action === 'place'
                            ? 'Place safety hold'
                            : 'Release hold'
                    }}</DialogTitle
                    ><DialogDescription
                        >{{ selected?.sku_code }} ·
                        {{ selected?.batch_number }} · {{ holds.branchName }}.
                        No stock quantity will change.</DialogDescription
                    ></DialogHeader
                >
                <form class="space-y-4" @submit.prevent="submit">
                    <label class="grid gap-2"
                        >Controlled reason<select
                            v-model="form.reason"
                            required
                            class="h-11 w-full rounded-[10px] border border-input bg-field-fill px-3"
                        >
                            <option value="" disabled>Choose a reason</option>
                            <option
                                v-for="reason in action === 'place'
                                    ? placeReasons
                                    : releaseReasons"
                                :key="reason"
                                :value="reason"
                            >
                                {{ formatInventoryReason(reason) }}
                            </option>
                        </select></label
                    ><InputError
                        v-for="(error, key) in form.errors"
                        :key="key"
                        :message="error"
                    />
                    <div class="flex flex-wrap justify-end gap-2">
                        <button
                            type="button"
                            class="inline-flex min-h-11 items-center justify-center rounded-full border border-input px-4 text-sm font-medium whitespace-nowrap hover:bg-accent lg:min-h-9"
                            @click="open = false"
                        >
                            Cancel</button
                        ><button
                            class="min-h-11 rounded-md bg-primary px-4 text-primary-foreground"
                            :disabled="form.processing"
                        >
                            {{
                                action === 'place'
                                    ? 'Place hold'
                                    : 'Release hold'
                            }}
                        </button>
                    </div>
                </form></DialogContent
            ></Dialog
        >
    </main>
</template>

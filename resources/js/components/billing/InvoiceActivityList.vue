<script setup lang="ts">
/**
 * CL3 (demo ManagePayments "Activity"): the invoice activity log shown inline on Manage payments. It reads the same
 * read-only endpoint as InvoiceActivityDrawer (same permission and branch check), newest first, a page at a time.
 */
import { usePage } from '@inertiajs/vue3';
import { computed, onUnmounted, ref, watch } from 'vue';
import { requestJson } from '@/lib/json-client';
import { myr } from '@/types/billing';
import type {
    InvoiceActivityEntry,
    InvoiceActivityLink,
    InvoiceActivityPage,
} from '@/types/invoiceActivity';

const props = defineProps<{
    context: InvoiceActivityLink | null | undefined;
}>();
const page = usePage();
const entries = ref<InvoiceActivityEntry[]>([]);
const nextCursor = ref<string | null>(null);
const loading = ref(false);
const error = ref('');
// Another active branch than the visit's: show nothing, as the drawer does.
const blocked = computed(
    () =>
        !props.context ||
        props.context.branchId !== page.props.branchContext?.active?.id,
);
let controller: AbortController | null = null;

const load = async (more = false) => {
    if (blocked.value || !props.context || loading.value) {
        return;
    }

    controller?.abort();
    controller = new AbortController();
    loading.value = true;
    error.value = '';
    const query = new URLSearchParams({
        expected_branch_id: String(props.context.branchId),
    });

    if (more && nextCursor.value) {
        query.set('cursor', nextCursor.value);
    }

    try {
        const result = await requestJson<InvoiceActivityPage>(
            `${props.context.url}?${query}`,
            { signal: controller.signal },
        );
        entries.value = more
            ? [
                  ...entries.value,
                  ...result.data.filter(
                      (row) =>
                          !entries.value.some(
                              (existing) => existing.id === row.id,
                          ),
                  ),
              ]
            : result.data;
        nextCursor.value = result.nextCursor;
    } catch (caught) {
        if ((caught as { name?: string })?.name !== 'AbortError') {
            error.value = 'The activity could not be loaded.';
        }
    } finally {
        loading.value = false;
    }
};

watch(
    () => [props.context?.url, page.props.branchContext?.active?.id],
    () => {
        entries.value = [];
        nextCursor.value = null;
        void load();
    },
    { immediate: true },
);
onUnmounted(() => controller?.abort());
</script>

<template>
    <section
        v-if="!blocked"
        class="space-y-2"
        aria-labelledby="manage-activity-heading"
        data-testid="manage-activity"
    >
        <h3
            id="manage-activity-heading"
            class="text-xs font-semibold tracking-[0.03em] text-muted-foreground"
        >
            Activity
        </h3>
        <p v-if="error" role="alert" class="text-xs text-destructive">
            {{ error }}
        </p>
        <p
            v-else-if="!loading && entries.length === 0"
            class="text-xs text-muted-foreground"
        >
            No activity recorded yet.
        </p>
        <ol class="divide-y rounded-lg border" :aria-busy="loading">
            <li
                v-for="entry in entries"
                :key="entry.id"
                class="grid gap-0.5 px-3 py-2 text-xs sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-3"
            >
                <span class="min-w-0 break-words text-foreground"
                    >{{ entry.message
                    }}<span
                        v-if="entry.amountSen !== null"
                        class="tabular-nums"
                    >
                        · {{ myr(entry.amountSen) }}</span
                    ><span v-if="entry.method">
                        · {{ entry.method }}</span
                    ></span
                >
                <span class="text-muted-foreground sm:text-right"
                    >{{ entry.actor }} · {{ entry.occurredAt }}</span
                >
            </li>
        </ol>
        <button
            v-if="nextCursor"
            type="button"
            class="text-xs font-medium text-link underline-offset-2 hover:underline disabled:opacity-60"
            :disabled="loading"
            @click="load(true)"
        >
            Show more
        </button>
    </section>
</template>

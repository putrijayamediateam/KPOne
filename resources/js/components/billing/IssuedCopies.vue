<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { Printer } from '@lucide/vue';
import { computed, ref } from 'vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';
import EmptyState from '@/components/ui/state/EmptyState.vue';
import StatusBadge from '@/components/ui/status/StatusBadge.vue';
import { openRow } from '@/composables/useRowLink';
import type { IssuedCopy } from '@/types/billing';

/** BIL-5: every issued version of this visit's invoices and receipts, with a COPY reprint. */
const props = defineProps<{
    copies: IssuedCopy[];
    base: string;
    returnTo?: 'billing' | 'payments' | 'invoice';
}>();

const page = usePage();
// PCA-1: a Panel patient's invoice copy is view only (no reprint); open its last print instead.
const viewHref = (copy: IssuedCopy) =>
    `${copy.viewUrl}?from=${props.returnTo ?? 'billing'}`;
// Daniel (PCA-1): when no copy can be reprinted, say so instead of describing printing.
const viewOnlyAll = computed(
    () =>
        props.copies.length > 0 &&
        props.copies.every((copy) => copy.reprintable === false),
);
const busy = ref<string | null>(null);
const sent = ref(false);
const error = computed(() => {
    const errors = (page.props.errors ?? {}) as Record<
        string,
        string | undefined
    >;

    return sent.value
        ? (errors.document ??
              errors.expected_branch_id ??
              errors.idempotency_key)
        : undefined;
});
const confirming = ref<IssuedCopy | null>(null);
// UI-P0-10 (S-08): one key per copy and attempt, kept for a retry, so a slow network cannot print a copy twice.
const reprintKeys: Record<string, string> = {};

const reprint = (copy: IssuedCopy) => {
    busy.value = copy.publicId;
    sent.value = true;
    router.post(
        `${props.base}/issued/${copy.publicId}/reprint`,
        {
            expected_branch_id: page.props.branchContext?.active?.id ?? 0,
            idempotency_key: (reprintKeys[copy.publicId] ??=
                crypto.randomUUID()),
            return_to: props.returnTo ?? 'billing',
        },
        {
            preserveScroll: true,
            onSuccess: () => {
                sent.value = false;
                delete reprintKeys[copy.publicId];
            },
            onFinish: () => {
                busy.value = null;
                confirming.value = null;
            },
        },
    );
};
const ask = (copy: IssuedCopy) =>
    copy.latest ? reprint(copy) : (confirming.value = copy);
const name = (copy: IssuedCopy) =>
    `${copy.type === 'invoice' ? 'Invoice' : 'Receipt'} ${copy.number}`;
</script>

<template>
    <section
        class="@container space-y-2 border-t pt-3"
        id="issued-copies"
        data-testid="issued-copies"
    >
        <div>
            <h3 class="font-medium">Issued copies</h3>
            <p
                v-if="viewOnlyAll"
                class="text-xs text-muted-foreground"
                data-testid="issued-view-only-all"
            >
                Earlier copies can be viewed. They cannot be reprinted.
            </p>
            <p v-else class="text-xs text-muted-foreground">
                Each print is recorded. "Prints" counts presses of Print here,
                not sheets of paper.
            </p>
        </div>
        <InputError
            v-if="error"
            :message="`Could not reprint. Nothing was printed or recorded. ${error}`"
        />
        <EmptyState
            v-if="copies.length === 0"
            title="No copies issued yet."
            description="A copy appears here after the first print."
        />
        <template v-else>
            <!-- The table needs about 33rem; a narrower column (1024 px screens, phones) shows cards. -->
            <div class="hidden overflow-x-auto @[33rem]:block">
                <table class="w-full text-left text-xs">
                    <thead class="text-muted-foreground">
                        <tr>
                            <th class="px-2 py-1 font-medium whitespace-nowrap">
                                Document
                            </th>
                            <th class="px-2 py-1 font-medium whitespace-nowrap">
                                Version
                            </th>
                            <th class="px-2 py-1 font-medium whitespace-nowrap">
                                Issued
                            </th>
                            <th
                                class="px-2 py-1 text-right font-medium whitespace-nowrap"
                            >
                                Prints
                            </th>
                            <th class="py-1">
                                <span class="sr-only">Action</span>
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="copy in copies"
                            :key="copy.publicId"
                            class="border-t"
                            :class="
                                copy.viewUrl
                                    ? 'cursor-pointer hover:bg-muted/40'
                                    : ''
                            "
                            data-testid="issued-copy"
                            @click="
                                openRow(
                                    $event,
                                    copy.viewUrl ? viewHref(copy) : null,
                                )
                            "
                        >
                            <td
                                class="max-w-48 truncate px-2 py-2 whitespace-nowrap"
                                :title="name(copy)"
                            >
                                {{ name(copy) }}
                            </td>
                            <td class="px-2 whitespace-nowrap tabular-nums">
                                {{ copy.version }}
                                <StatusBadge
                                    class="ml-1"
                                    :status="copy.firstPrintedAs"
                                />
                            </td>
                            <td class="px-2 py-1">
                                <span class="block whitespace-nowrap">{{
                                    copy.issuedAt
                                }}</span>
                                <span class="block text-muted-foreground"
                                    >by {{ copy.issuedBy }}</span
                                >
                            </td>
                            <td
                                class="px-2 text-right whitespace-nowrap tabular-nums"
                            >
                                {{ copy.prints }}
                            </td>
                            <td class="px-2 text-right">
                                <Button
                                    v-if="copy.reprintable !== false"
                                    size="sm"
                                    variant="outline"
                                    :disabled="busy !== null"
                                    :aria-label="`Reprint ${name(copy)} version ${copy.version} as COPY`"
                                    @click="ask(copy)"
                                    >Reprint</Button
                                >
                                <Button
                                    v-else-if="copy.viewUrl"
                                    size="sm"
                                    variant="outline"
                                    as-child
                                    ><Link
                                        :href="viewHref(copy)"
                                        :aria-label="`View ${name(copy)} version ${copy.version}`"
                                        >View</Link
                                    ></Button
                                >
                                <span
                                    v-else
                                    class="text-muted-foreground"
                                    data-testid="issued-view-only"
                                    >View only</span
                                >
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <ul class="space-y-2 @[33rem]:hidden">
                <li
                    v-for="copy in copies"
                    :key="copy.publicId"
                    class="rounded-md border p-3 text-xs"
                    :class="
                        copy.viewUrl ? 'cursor-pointer hover:bg-muted/40' : ''
                    "
                    @click="
                        openRow($event, copy.viewUrl ? viewHref(copy) : null)
                    "
                >
                    <p class="flex flex-wrap items-center gap-2 font-medium">
                        {{ name(copy) }} · version {{ copy.version }}
                        <StatusBadge :status="copy.firstPrintedAs" />
                    </p>
                    <p class="mt-1 text-muted-foreground">
                        {{ copy.issuedAt }} · by {{ copy.issuedBy }} ·
                        {{ copy.prints }}
                        {{ copy.prints === 1 ? 'print' : 'prints' }}
                    </p>
                    <Button
                        v-if="copy.reprintable !== false"
                        class="mt-2 h-11 w-full"
                        data-touch-target
                        variant="outline"
                        :disabled="busy !== null"
                        :aria-label="`Reprint ${name(copy)} version ${copy.version} as COPY`"
                        @click="ask(copy)"
                        >Reprint</Button
                    >
                    <Button
                        v-else-if="copy.viewUrl"
                        class="mt-2 h-11 w-full"
                        data-touch-target
                        variant="outline"
                        as-child
                        ><Link
                            :href="viewHref(copy)"
                            :aria-label="`View ${name(copy)} version ${copy.version}`"
                            >View</Link
                        ></Button
                    >
                    <p v-else class="mt-2 text-muted-foreground">View only</p>
                </li>
            </ul>
        </template>
        <OperationalConfirmDialog
            :open="confirming !== null"
            :title="`Reprint this ${confirming?.type ?? 'copy'}?`"
            description="This is not the current version. The paper will say COPY and that a later version exists."
            :hero="{
                label: 'Copy to reprint',
                value: confirming?.number,
                detail: `Version ${confirming?.version ?? ''}`,
            }"
            confirm-label="Reprint as COPY"
            processing-label="Issuing…"
            :processing="busy !== null"
            @update:open="(open) => (confirming = open ? confirming : null)"
            @confirm="confirming && reprint(confirming)"
        >
            <template #icon>
                <Printer class="size-5" aria-hidden="true" />
            </template>
        </OperationalConfirmDialog>
    </section>
</template>

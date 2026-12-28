<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

// Prototype parity (owner, 22 Dec 2026): the agent's pending restock suggestions on Suggested order. Branches never buy
// (owner, 17 Dec 2026), so the button makes a store request from the Central store through the inbox's own routes.
defineProps<{
    runs: {
        key: string;
        date: string | null;
        items: string[];
        proposals: { id: number; lockVersion: number }[];
        cannotReason: string | null;
    }[];
    branchName: string;
}>();

// One store request per suggestion, one after another, through the inbox's own approve and reject routes.
const deciding = ref(false);
const decideRun = (
    proposals: { id: number; lockVersion: number }[],
    action: 'approve' | 'reject',
) => {
    const left = [...proposals];
    deciding.value = true;
    const next = () => {
        const proposal = left.shift();

        if (!proposal) {
            deciding.value = false;

            return;
        }

        router.post(
            `/agents/inbox/${proposal.id}/${action}?from=reorder`,
            action === 'approve'
                ? { lock_version: proposal.lockVersion, mode: 'prepare' }
                : {
                      lock_version: proposal.lockVersion,
                      reason: 'Dismissed from Suggested order.',
                  },
            {
                preserveScroll: true,
                onSuccess: next,
                onError: () => (deciding.value = false),
            },
        );
    };
    next();
};
</script>

<template>
    <section
        class="flex min-w-0 flex-col gap-2.5 rounded-[18px] bg-card p-4 shadow-card dark:ring-1 dark:ring-white/5"
        aria-label="Agent proposal: restock"
        data-testid="reorder-agent-card"
    >
        <div>
            <h2 class="text-base font-bold">Agent proposal: restock</h2>
            <p class="text-xs text-[#6e6e73]">
                The Inventory agent (rule-based, Agents office) looked at stock
                and use at {{ branchName }}. Branches never buy, so it asks the
                Central store. Nothing is sent until a person makes the store
                request.
            </p>
        </div>
        <div class="overflow-x-auto">
            <table
                class="w-full min-w-[640px] border-collapse text-[13px]"
                aria-label="Agent restock proposals"
            >
                <thead>
                    <tr class="text-left text-[13px] text-[#6e6e73]">
                        <th class="px-2 py-2 font-medium">Proposal</th>
                        <th class="px-2 py-2 font-medium">Items</th>
                        <th class="px-2 py-2 font-medium">Status</th>
                        <th class="px-2 py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="run in runs"
                        :key="run.key"
                        class="align-top [&>td]:border-t [&>td]:border-black/[0.07] dark:[&>td]:border-white/10"
                    >
                        <td class="px-2 py-[9px] font-semibold">
                            Restock {{ run.date }}
                        </td>
                        <td class="px-2 py-[9px]">
                            {{ run.items.join(', ') }}
                        </td>
                        <td class="px-2 py-[9px]">
                            <span
                                class="inline-flex rounded-full bg-[#e8f0fe] px-[9px] py-[2px] text-xs font-semibold whitespace-nowrap text-[#1a4fa0] dark:bg-sky-500/15 dark:text-sky-300"
                                >New</span
                            >
                        </td>
                        <td
                            class="px-2 py-[9px] text-right whitespace-nowrap"
                            :title="run.cannotReason ?? undefined"
                        >
                            <button
                                type="button"
                                class="ml-1.5 inline-flex min-h-11 items-center rounded-full border border-[#006ae0] bg-[#006ae0] px-3 py-[5px] text-xs font-semibold text-white disabled:opacity-50 lg:min-h-0"
                                :disabled="deciding || !!run.cannotReason"
                                data-testid="agent-make-store-request"
                                @click="decideRun(run.proposals, 'approve')"
                            >
                                Make store request
                            </button>
                            <button
                                type="button"
                                class="ml-1.5 inline-flex min-h-11 items-center rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3 py-[5px] text-xs font-semibold text-[#006ae0] disabled:opacity-50 lg:min-h-0"
                                :disabled="deciding || !!run.cannotReason"
                                data-testid="agent-dismiss"
                                @click="decideRun(run.proposals, 'reject')"
                            >
                                Dismiss
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </section>
</template>

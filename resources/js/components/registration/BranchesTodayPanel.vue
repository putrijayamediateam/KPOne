<script setup lang="ts">
import { formatElapsedMinutes } from '@/lib/presentation';
import { WAITING_RED_MINUTES } from '@/lib/waiting-time';

// REG-STAGE4: "Today by branch". Counts only, for an account that sees every branch. The server decides who gets
// this payload; this component only draws it.
export type BranchesToday = {
    branches: Array<{
        code: string;
        name: string;
        registered: number;
        waiting: number;
        serving: number;
        completed: number;
        longestWaitMinutes: number | null;
    }>;
    totals: {
        registered: number;
        waiting: number;
        serving: number;
        completed: number;
    };
    qr: {
        branches: Array<{ code: string; name: string; pending: number }>;
        total: number;
    } | null;
};

defineProps<{ today: BranchesToday }>();

const isLong = (minutes: number | null) =>
    minutes !== null && minutes >= WAITING_RED_MINUTES;
</script>

<template>
    <div class="flex flex-col gap-4" data-testid="branches-today">
        <section
            class="overflow-hidden rounded-lg border bg-card shadow-card"
            aria-labelledby="branches-today-heading"
        >
            <h2
                id="branches-today-heading"
                class="px-5 pt-4 pb-1.5 text-[15px] font-semibold"
            >
                Today by branch
            </h2>
            <div
                class="hidden overflow-x-auto sm:block"
                role="region"
                tabindex="0"
                aria-label="Today by branch, scrolls sideways on a narrow screen"
            >
                <table class="w-full min-w-[640px] text-left text-[13px]">
                    <caption class="sr-only">
                        Visits registered today in each branch
                    </caption>
                    <thead class="border-y bg-card-quiet text-muted-foreground">
                        <tr>
                            <th
                                scope="col"
                                class="sticky left-0 bg-card-quiet px-5 py-2 font-semibold"
                            >
                                Branch
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-semibold"
                            >
                                Registered
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-semibold"
                            >
                                Waiting
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-semibold"
                            >
                                With doctor
                            </th>
                            <th
                                scope="col"
                                class="px-3 py-2 text-right font-semibold"
                            >
                                Done
                            </th>
                            <th
                                scope="col"
                                class="px-5 py-2 text-right font-semibold"
                            >
                                Longest wait
                            </th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="branch in today.branches"
                            :key="branch.code"
                            class="border-b border-border/60"
                            :data-branch="branch.code"
                        >
                            <th
                                scope="row"
                                class="sticky left-0 bg-card px-5 py-3 font-semibold"
                            >
                                {{ branch.name }}
                            </th>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ branch.registered }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ branch.waiting }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ branch.serving }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ branch.completed }}
                            </td>
                            <td
                                class="px-5 py-3 text-right tabular-nums"
                                :class="
                                    isLong(branch.longestWaitMinutes)
                                        ? 'font-semibold text-red-700 dark:text-red-300'
                                        : ''
                                "
                            >
                                <div
                                    class="flex items-center justify-end gap-2.5"
                                >
                                    <span>{{
                                        branch.longestWaitMinutes === null
                                            ? '—'
                                            : formatElapsedMinutes(
                                                  branch.longestWaitMinutes,
                                              )
                                    }}</span>
                                    <span
                                        v-if="isLong(branch.longestWaitMinutes)"
                                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full bg-red-100 px-2 py-0.5 text-[11.5px] font-semibold text-red-800 dark:bg-red-950/70 dark:text-red-200"
                                        ><span
                                            class="size-1.5 rounded-full bg-current"
                                            aria-hidden="true"
                                        ></span
                                        >Long wait</span
                                    >
                                </div>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr class="bg-card-quiet font-semibold">
                            <th
                                scope="row"
                                class="sticky left-0 bg-card-quiet px-5 py-3"
                            >
                                Total
                            </th>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ today.totals.registered }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ today.totals.waiting }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ today.totals.serving }}
                            </td>
                            <td class="px-3 py-3 text-right tabular-nums">
                                {{ today.totals.completed }}
                            </td>
                            <td class="px-5 py-3 text-right">—</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <!-- Phone: one card per branch with labelled numbers, so Branch, Waiting and Longest wait are always visible. -->
            <ul class="divide-y divide-border/60 border-t sm:hidden">
                <li
                    v-for="branch in today.branches"
                    :key="branch.code"
                    class="px-5 py-3"
                    :data-branch-card="branch.code"
                >
                    <div class="flex items-center justify-between gap-3">
                        <span class="font-semibold">{{ branch.name }}</span>
                        <span
                            v-if="isLong(branch.longestWaitMinutes)"
                            class="flex items-center gap-1.5 rounded-full bg-red-100 px-2 py-0.5 text-[11.5px] font-semibold text-red-800 dark:bg-red-950/70 dark:text-red-200"
                            ><span
                                class="size-1.5 rounded-full bg-current"
                                aria-hidden="true"
                            ></span
                            >Long wait</span
                        >
                    </div>
                    <dl
                        class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1.5 text-[13px]"
                    >
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Waiting</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ branch.waiting }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Registered</dt>
                            <dd class="tabular-nums">
                                {{ branch.registered }}
                            </dd>
                        </div>
                        <div class="col-span-2 flex justify-between">
                            <dt class="text-muted-foreground">Longest wait</dt>
                            <dd
                                class="font-semibold tabular-nums"
                                :class="
                                    isLong(branch.longestWaitMinutes)
                                        ? 'text-red-700 dark:text-red-300'
                                        : ''
                                "
                            >
                                {{
                                    branch.longestWaitMinutes === null
                                        ? '—'
                                        : formatElapsedMinutes(
                                              branch.longestWaitMinutes,
                                          )
                                }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">With doctor</dt>
                            <dd class="tabular-nums">{{ branch.serving }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Done</dt>
                            <dd class="tabular-nums">{{ branch.completed }}</dd>
                        </div>
                    </dl>
                </li>
                <li class="bg-card-quiet px-5 py-3">
                    <div class="font-semibold">Total</div>
                    <dl
                        class="mt-2 grid grid-cols-2 gap-x-4 gap-y-1.5 text-[13px]"
                    >
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Waiting</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ today.totals.waiting }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Registered</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ today.totals.registered }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">With doctor</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ today.totals.serving }}
                            </dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-muted-foreground">Done</dt>
                            <dd class="font-semibold tabular-nums">
                                {{ today.totals.completed }}
                            </dd>
                        </div>
                    </dl>
                </li>
            </ul>
            <p class="border-t px-5 py-2 text-[12px] text-muted-foreground">
                Long wait: a patient has been waiting
                {{ WAITING_RED_MINUTES }} minutes or more.
            </p>
        </section>

        <section
            v-if="today.qr"
            class="overflow-hidden rounded-lg border bg-card shadow-card"
            aria-labelledby="branches-qr-heading"
        >
            <h2
                id="branches-qr-heading"
                class="px-5 pt-4 pb-1.5 text-[15px] font-semibold"
            >
                QR check-ins waiting for review
            </h2>
            <table class="w-full text-left text-[13px]">
                <caption class="sr-only">
                    QR check-ins waiting for review in each branch
                </caption>
                <thead class="sr-only">
                    <tr>
                        <th scope="col">Branch</th>
                        <th scope="col">Waiting for review</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="branch in today.qr.branches"
                        :key="branch.code"
                        class="border-t border-border/60"
                    >
                        <th scope="row" class="px-5 py-3 font-normal">
                            {{ branch.name }}
                        </th>
                        <td
                            class="px-5 py-3 text-right font-semibold tabular-nums"
                        >
                            {{ branch.pending }}
                        </td>
                    </tr>
                </tbody>
                <tfoot>
                    <tr class="border-t bg-card-quiet font-semibold">
                        <th scope="row" class="px-5 py-3">Total</th>
                        <td class="px-5 py-3 text-right tabular-nums">
                            {{ today.qr.total }}
                        </td>
                    </tr>
                </tfoot>
            </table>
        </section>

        <p class="text-[12.5px] text-muted-foreground">
            Counts only. Registering, calling and QR review still happen at each
            branch.
        </p>
    </div>
</template>

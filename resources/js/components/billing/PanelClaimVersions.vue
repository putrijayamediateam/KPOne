<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Button } from '@/components/ui/button';
import { openRow } from '@/composables/useRowLink';
import type { PanelAdjustmentClaim } from '@/types/billing';
import { myr } from '@/types/billing';

/**
 * PCA-2 (Daniel's board v10, section 2): a supplementary claim names its original, and the claim pack's recorded
 * versions are listed newest first, each viewable. Versions are never rewritten. A supplementary claim's page shows only
 * that claim (Daniel): its amount, whether it was cancelled, and a link to the original claim, where the invoice-level
 * Panel share and any waiting request live.
 */
const props = defineProps<{ claim: PanelAdjustmentClaim; publicId: string }>();
const viewUrl = (version: number) =>
    `/panel-claims/pack?${new URLSearchParams([
        ['claims[]', props.publicId],
        ['version', String(version)],
        ['from', props.publicId],
    ]).toString()}`;
</script>

<template>
    <!-- Nothing to show (one version, no original to link to): no empty card. -->
    <section
        v-if="claim.parent || claim.versions.length > 1"
        class="grid gap-2 text-sm"
        data-testid="panel-claim-versions"
    >
        <p
            v-if="claim.parent"
            class="font-medium"
            data-testid="panel-claim-supplementary-label"
        >
            {{ claim.number }} · Supplementary to
            <Link :href="claim.parent.url" class="underline">{{
                claim.parent.number
            }}</Link
            ><template v-if="claim.reason"> · {{ claim.reason }}</template>
        </p>
        <template v-if="claim.parent">
            <p
                class="tabular-nums"
                data-testid="panel-claim-supplementary-amount"
            >
                Amount claimed
                <span class="font-medium whitespace-nowrap">{{
                    myr(claim.amountSen)
                }}</span
                ><template v-if="claim.cancelled">
                    · Cancelled · counted in no total</template
                >
            </p>
            <div>
                <Button
                    variant="outline"
                    class="h-9 max-sm:h-auto max-sm:min-h-11"
                    data-touch-target
                    as-child
                    ><Link data-touch-target :href="claim.parent.url"
                        >Open the original claim {{ claim.parent.number }}</Link
                    ></Button
                >
            </div>
        </template>
        <div v-if="claim.versions.length > 1" class="grid gap-2">
            <h3
                class="text-base font-semibold"
                data-testid="panel-claim-version-count"
            >
                Claim pack Version {{ claim.versions[0].version }} of
                {{ claim.versions.length }}
            </h3>
            <ul class="grid gap-1 tabular-nums">
                <li
                    v-for="(version, index) in claim.versions"
                    :key="version.version"
                    class="flex flex-wrap items-center justify-between gap-2"
                    :class="index > 0 && 'cursor-pointer hover:bg-muted/40'"
                    @click="
                        openRow(
                            $event,
                            index > 0 ? viewUrl(version.version) : null,
                        )
                    "
                >
                    <span
                        >Version {{ version.version }} ·
                        {{
                            version.version === 1
                                ? 'when created'
                                : 'after the adjustment'
                        }}, Panel share
                        <span class="whitespace-nowrap">{{
                            myr(version.panelShareSen)
                        }}</span>
                        · {{ version.recordedAt }}</span
                    >
                    <Button
                        v-if="index > 0"
                        variant="outline"
                        class="h-9 max-sm:h-auto max-sm:min-h-11"
                        data-touch-target
                        as-child
                        ><Link
                            data-touch-target
                            :href="viewUrl(version.version)"
                            >View version {{ version.version }}</Link
                        ></Button
                    >
                </li>
            </ul>
            <p class="text-muted-foreground">
                Earlier versions are kept and can be viewed. They are never
                rewritten.
            </p>
        </div>
    </section>
</template>

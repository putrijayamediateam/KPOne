<script setup lang="ts">
import HrFormDialog from '@/components/hr/HrFormDialog.vue';
import { Button } from '@/components/ui/button';

/** Every saved version of one entry on HR Policies, in the usual pop-up; it only shows them. */
export type VersionsView = {
    label: string;
    name: string;
    rows: { id: string | number; text: string }[];
};
const view = defineModel<VersionsView | null>({ required: true });
</script>

<template>
    <HrFormDialog
        :open="view !== null"
        title="Saved versions"
        :hero="{
            label: view?.label ?? '',
            value: view?.name,
            detail: `${view?.rows.length ?? 0} saved`,
        }"
        width="sm:max-w-[560px]"
        @update:open="(open) => !open && (view = null)"
    >
        <ul class="text-[13px]">
            <li
                v-for="row in view?.rows"
                :key="row.id"
                class="border-t border-border/60 py-2 first:border-t-0"
            >
                {{ row.text }}
            </li>
        </ul>
        <template #foot>
            <Button type="button" variant="outline" @click="view = null"
                >Close</Button
            >
        </template>
    </HrFormDialog>
</template>

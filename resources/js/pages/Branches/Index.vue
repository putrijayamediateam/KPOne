<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import BranchCards from '@/components/settings/BranchCards.vue';
import { PageFrame } from '@/components/ui/page-frame';
import { PageHeader } from '@/components/ui/page-header';
import type { BranchDirectory } from '@/types/branches';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Branches', href: '/branches' }] },
});

defineProps<
    BranchDirectory & {
        selectedBranchId: number | null;
    }
>();

// Business details holds the form of the branch in use, so another branch is switched to on the way.
const page = usePage();
const edit = (branchId: number) => {
    const form = '/business-details?edit=1';

    if (page.props.branchContext?.active?.id === branchId) {
        router.visit(form);
    } else {
        router.post('/branch-context', {
            branch_id: branchId,
            return_to: form,
        });
    }
};
</script>

<template>
    <Head title="Branches" />
    <PageFrame>
        <PageHeader title="Branches" />
        <BranchCards
            :branches="branches"
            :details="details"
            :company="company"
            :links="links"
            :open-branch-id="selectedBranchId"
            @edit="edit"
        />
    </PageFrame>
</template>

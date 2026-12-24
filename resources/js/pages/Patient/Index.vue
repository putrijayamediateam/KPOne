<script setup lang="ts">
// Rebuilt 22 Dec 2026 (owner: "same as the prototype, from font to button"): the prototype's Patients page. The
// header and tabs, the patient list on the left and the chosen patient's record on the right; with no patient chosen
// yet, the right side says so. A row opens that patient's record in the same two panes (Patient/Show).
import { Head } from '@inertiajs/vue3';
import PatientDirectoryPane from '@/components/patient/PatientDirectoryPane.vue';
import type { DirectoryPatient } from '@/components/patient/PatientDirectoryPane.vue';
import PatientsFrame from '@/components/patient/PatientsFrame.vue';

defineOptions({
    layout: { breadcrumbs: [{ title: 'Patients', href: '/patients' }] },
});
defineProps<{
    canCreate: boolean;
    canSeeMergeRequests?: boolean;
    /** CL3: today's patients at the active branch (kept for the backdrop callers; the prototype page does not show it). */
    today?: Array<{
        patientNumber: string;
        patientName: string;
        queueNumber: string;
        status: 'waiting' | 'serving' | 'done';
    }> | null;
    /** The patients last seen at this branch, listed before anything is typed. */
    recent?: DirectoryPatient[] | null;
    frameCounts?: {
        today: number | null;
        onlineCheckIn: number | null;
        followUps?: number | null;
    };
    /** Drawn blurred behind the Create patient and Merge requests popups. */
    backdrop?: boolean;
}>();
</script>

<template>
    <Head v-if="!backdrop" title="Patient directory" />
    <main
        class="flex w-full flex-1 flex-col gap-4 px-4 pt-[22px] pb-10 text-[14px] leading-[1.45] text-[#1d1d1f] sm:px-[26px] dark:text-foreground"
    >
        <PatientsFrame
            active="dir"
            :frame-counts="frameCounts"
            :can-see-merge-requests="canSeeMergeRequests"
        />
        <div class="flex flex-wrap items-start gap-4">
            <PatientDirectoryPane :recent="recent" :can-create="canCreate" />
            <section
                class="flex min-w-0 flex-[999_1_480px] flex-col items-center justify-center gap-1 rounded-[18px] bg-white p-10 text-center dark:bg-card dark:ring-1 dark:ring-white/10"
                data-testid="patient-pick-hint"
            >
                <div class="text-[15px] font-bold">Choose a patient</div>
                <div class="text-[13px] text-[#6e6e73] dark:text-zinc-400">
                    Pick a name on the left, or search by name, IC or phone.
                </div>
            </section>
        </div>
    </main>
</template>

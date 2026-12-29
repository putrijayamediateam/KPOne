<script setup lang="ts">
import { ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import ConfirmHero from '@/components/ui/ConfirmHero.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import { OperationalSelect } from '@/components/ui/select';

// Clinic operation (owner, 20 Dec 2026, from the prototype): changing who pays one medicine away from KPJaya's answer
// asks for the reason (the real app's word), with an optional note. Back returns to the dispensing pop-up unchanged.
const props = defineProps<{
    open: boolean;
    medicine: string;
    panelName: string;
    to: 'panel' | 'patient';
    systemOnList: boolean;
    busy: boolean;
}>();
const emit = defineEmits<{
    close: [];
    save: [reason: string];
}>();

const REASONS = {
    panel: [
        'Panel list not updated yet',
        'Panel confirmed by phone or portal',
        'Panel Officer said yes',
        'Other',
    ],
    patient: [
        'Over the Panel limit for this medicine',
        'Panel said no',
        'Patient asked for a brand the Panel does not cover',
        'Other',
    ],
} as const;

const reason = ref('');
const note = ref('');
watch(
    () => props.open,
    (open) => {
        if (open) {
            reason.value = '';
            note.value = '';
        }
    },
);
const save = () =>
    emit(
        'save',
        note.value.trim()
            ? `${reason.value} · ${note.value.trim()}`
            : reason.value,
    );
</script>

<template>
    <Dialog :open="open" @update:open="(value) => !value && emit('close')">
        <DialogContent
            class="confirm-card form-card sm:max-w-[480px]"
            data-testid="payer-dialog"
        >
            <DialogTitle
                >{{ to === 'panel' ? `${panelName} pays` : 'Patient pays' }} ·
                {{ medicine }}</DialogTitle
            >
            <ConfirmHero
                label="Who pays"
                :value="to === 'panel' ? panelName : 'Patient'"
                :detail="`${medicine} · ${systemOnList ? 'on' : 'not on'} the ${panelName} list`"
            />
            <div class="form-panel">
                <DialogDescription
                    >KPJaya says
                    {{
                        systemOnList
                            ? `it is on the ${panelName} list`
                            : `it is not on the ${panelName} list`
                    }}. You are changing it.</DialogDescription
                >
                <div class="flex flex-col gap-1 text-sm">
                    <span id="payer-reason-label" class="font-semibold"
                        >Reason</span
                    >
                    <OperationalSelect
                        :model-value="reason"
                        label="Reason"
                        labelledby="payer-reason-label"
                        placeholder="Choose a reason"
                        :options="
                            REASONS[to].map((r) => ({ value: r, label: r }))
                        "
                        data-field="payer-reason"
                        @update:model-value="
                            (value) => (reason = String(value))
                        "
                    />
                </div>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-semibold">Note (optional)</span>
                    <input
                        v-model="note"
                        maxlength="200"
                        class="h-10 rounded-lg border border-input bg-background px-3"
                    />
                </label>
            </div>
            <div class="confirm-actions">
                <Button variant="outline" @click="emit('close')">Cancel</Button>
                <Button
                    :disabled="busy || !reason"
                    data-action="payer-save"
                    @click="save"
                    >Change who pays</Button
                >
            </div></DialogContent
        >
    </Dialog>
</template>

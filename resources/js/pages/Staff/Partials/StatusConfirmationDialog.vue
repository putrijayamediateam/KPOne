<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { Power } from '@lucide/vue';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import OperationalConfirmDialog from '@/components/ui/OperationalConfirmDialog.vue';

const props = defineProps<{
    staffId: number;
    staffName: string;
    isActive: boolean;
}>();
const open = ref(false);
const form = useForm({ is_active: !props.isActive });
// The form is made once, but the account's state changes after each save: always send the opposite of what the page
// shows now (otherwise Activate straight after Deactivate would send "false" again and change nothing).
const submit = () => {
    form.is_active = !props.isActive;

    return form.patch(`/staff/${props.staffId}/status`, {
        preserveScroll: true,
        onSuccess: () => (open.value = false),
    });
};
</script>

<template>
    <Button :variant="isActive ? 'destructive' : 'default'" @click="open = true"
        ><Power class="size-4" />
        {{ isActive ? 'Deactivate' : 'Activate' }}</Button
    >
    <OperationalConfirmDialog
        v-model:open="open"
        :title="
            isActive ? 'Deactivate staff account?' : 'Activate staff account?'
        "
        :description="
            isActive
                ? 'They will be unable to sign in, and any existing session will be rejected on its next request. Historical records remain intact.'
                : 'They will regain access according to their current roles and effective branch assignments.'
        "
        :hero="{
            label: 'Staff',
            value: staffName,
            detail: isActive ? 'Now active' : 'Now inactive',
        }"
        :confirm-label="
            isActive ? 'Confirm deactivation' : 'Confirm activation'
        "
        :destructive="isActive"
        :processing="form.processing"
        @confirm="submit"
    />
</template>

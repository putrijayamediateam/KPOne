<script setup lang="ts">
// STK-62b: required photos of the supplier's delivery order or invoice, sent with the receipt.
const photos = defineModel<File[]>({ required: true });
defineProps<{ label: string }>();
const choose = (event: Event) => {
    const input = event.target as HTMLInputElement;
    photos.value = Array.from(input.files ?? []).slice(0, 10);
};
</script>
<template>
    <label class="grid gap-1 text-sm"
        ><span>Delivery order photos (required, 1 to 10)</span>
        <input
            type="file"
            accept="image/jpeg,image/png"
            multiple
            required
            class="min-h-11 rounded-[10px] border border-input bg-field-fill px-3 py-2 text-sm file:mr-3 file:rounded-full file:border-0 file:bg-card-quiet file:px-3 file:py-1"
            :aria-label="label"
            @change="choose"
        />
        <span class="text-xs text-muted-foreground"
            >{{ photos.length }}
            {{ photos.length === 1 ? 'photo' : 'photos' }} · JPG or PNG, up to 5
            MB each</span
        >
    </label>
</template>

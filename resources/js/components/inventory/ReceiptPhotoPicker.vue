<script setup lang="ts">
import { Camera, Check, X } from '@lucide/vue';
import { onBeforeUnmount, ref, watch } from 'vue';
// STK-62b: required photos of the supplier's delivery order or invoice, sent with the receipt.
const photos = defineModel<File[]>({ required: true });
// Page 5, owner pick A (22 Dec 2026): the Receive pop-up shows the prototype's "Add DO photo" button with thumbnails.
const props = defineProps<{ label: string; button?: boolean }>();
const choose = (event: Event) => {
    const input = event.target as HTMLInputElement;
    const picked = Array.from(input.files ?? []);
    photos.value = (props.button ? [...photos.value, ...picked] : picked).slice(
        0,
        10,
    );

    // Let the same file be picked again after it is removed.
    if (props.button) {
        input.value = '';
    }
};
const previews = ref<string[]>([]);
const revoke = () => previews.value.forEach((url) => URL.revokeObjectURL(url));
watch(
    photos,
    (files) => {
        if (!props.button) {
            return;
        }

        revoke();
        previews.value = files.map((file) => URL.createObjectURL(file));
    },
    { immediate: true },
);
onBeforeUnmount(revoke);
const remove = (index: number) => {
    photos.value = photos.value.filter((_, at) => at !== index);
};
</script>
<template>
    <div v-if="button" class="flex flex-col gap-2">
        <label
            class="inline-flex min-h-11 cursor-pointer items-center gap-1.5 self-start rounded-full border border-[rgba(0,122,255,0.35)] bg-card px-3.5 py-2 text-[13px] font-semibold text-[#006ae0] focus-within:ring-2 focus-within:ring-ring lg:min-h-0"
            ><Camera class="size-4" aria-hidden="true" /><template
                v-if="photos.length"
                >{{ photos.length }} DO
                {{ photos.length === 1 ? 'photo' : 'photos'
                }}<Check class="size-4" aria-hidden="true"
            /></template>
            <template v-else>Add DO photo</template>
            <input
                type="file"
                accept="image/jpeg,image/png"
                multiple
                :required="!photos.length"
                class="sr-only"
                :aria-label="`${label} (required, 1 to 10, JPG or PNG up to 5 MB each)`"
                :disabled="photos.length >= 10"
                @change="choose"
        /></label>
        <ul
            v-if="photos.length"
            class="flex flex-wrap gap-2"
            :aria-label="label"
        >
            <li
                v-for="(url, index) in previews"
                :key="url"
                class="relative size-11"
            >
                <img
                    :src="url"
                    :alt="`Delivery order photo ${index + 1}`"
                    class="size-11 rounded-[10px] object-cover"
                />
                <button
                    type="button"
                    class="absolute -top-1.5 -right-1.5 flex size-5 items-center justify-center rounded-full bg-[#1d1d1f] text-white"
                    :aria-label="`Remove delivery order photo ${index + 1}`"
                    @click="remove(index)"
                >
                    <X class="size-3" aria-hidden="true" />
                </button>
            </li>
        </ul>
    </div>
    <label v-else class="grid gap-1 text-sm"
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

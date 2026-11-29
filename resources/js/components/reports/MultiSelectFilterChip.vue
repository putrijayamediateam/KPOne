<script setup lang="ts">
import { X } from '@lucide/vue';
import {
    PopoverRoot,
    PopoverTrigger,
    PopoverPortal,
    PopoverContent,
} from 'reka-ui';
import { computed, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';

const props = defineProps<{
    label: string;
    modelValue: string[];
    options: { value: string; label: string }[];
    disabled?: boolean;
}>();
const emit = defineEmits<{
    'update:modelValue': [value: string[]];
    pending: [value: boolean];
}>();
const open = ref(false);
const search = ref('');
const draft = ref<string[]>([]);
// Clean Look Stage 3: each chosen value also shows as its own removable pill beside the chip. Removing one applies at once,
// the same way Apply does; the chip itself still adds or changes values.
const selected = computed(() =>
    props.modelValue.map((value) => ({
        value,
        label:
            props.options.find((option) => option.value === value)?.label ??
            value,
    })),
);
function remove(value: string) {
    emit(
        'update:modelValue',
        props.modelValue.filter((item) => item !== value),
    );
}
const visible = computed(() =>
    props.options.filter((option) =>
        option.label
            .toLocaleLowerCase()
            .includes(search.value.toLocaleLowerCase()),
    ),
);
watch(open, (value) => {
    if (value) {
        draft.value = [...props.modelValue];
        search.value = '';
    } else {
        emit('pending', false);
    }
});
function toggle(value: string) {
    draft.value = draft.value.includes(value)
        ? draft.value.filter((item) => item !== value)
        : [...draft.value, value];
    emit(
        'pending',
        JSON.stringify([...draft.value].sort()) !==
            JSON.stringify([...props.modelValue].sort()),
    );
}
function apply() {
    emit('update:modelValue', [...draft.value].sort());
    open.value = false;
}
</script>
<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child
            ><Button
                variant="outline"
                size="sm"
                :disabled="disabled"
                class="rounded-full"
                >{{ label }} · {{ modelValue.length || 'All' }}</Button
            ></PopoverTrigger
        >
        <PopoverPortal
            ><PopoverContent
                align="start"
                :side-offset="8"
                class="z-50 w-72 max-w-[calc(100vw-2rem)] rounded-lg border bg-popover p-3 text-popover-foreground shadow-lg"
            >
                <p class="mb-2 font-medium">{{ label }}</p>
                <Input
                    v-model="search"
                    :aria-label="`Search ${label}`"
                    placeholder="Search options"
                />
                <div class="my-3 max-h-60 space-y-2 overflow-y-auto">
                    <label
                        v-for="option in visible"
                        :key="option.value"
                        class="flex cursor-pointer items-start gap-2 text-sm"
                        ><Checkbox
                            :model-value="draft.includes(option.value)"
                            @update:model-value="toggle(option.value)"
                        /><span class="min-w-0 break-words">{{
                            option.label
                        }}</span></label
                    >
                    <p
                        v-if="!visible.length"
                        class="text-sm text-muted-foreground"
                    >
                        No options.
                    </p>
                </div>
                <div class="flex justify-between gap-2">
                    <Button variant="ghost" size="sm" @click="open = false"
                        >Cancel</Button
                    ><Button size="sm" @click="apply">Apply</Button>
                </div>
            </PopoverContent></PopoverPortal
        >
    </PopoverRoot>
    <span
        v-for="item in selected"
        :key="item.value"
        class="inline-flex min-h-11 items-center gap-1 rounded-full bg-muted pl-3 text-sm lg:min-h-9"
        data-testid="filter-pill"
    >
        <span class="min-w-0 break-words">{{ item.label }}</span>
        <button
            type="button"
            class="inline-flex size-11 shrink-0 items-center justify-center rounded-full text-muted-foreground hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none disabled:opacity-50 lg:size-9"
            :disabled="disabled"
            :aria-label="`Remove filter ${item.label}`"
            @click="remove(item.value)"
        >
            <X class="size-3.5" aria-hidden="true" />
        </button>
    </span>
</template>

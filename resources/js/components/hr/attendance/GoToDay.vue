<script setup lang="ts">
import {
    PopoverContent,
    PopoverPortal,
    PopoverRoot,
    PopoverTrigger,
} from 'reka-ui';
import { ref } from 'vue';
import { Button } from '@/components/ui/button';
import DateCalendar from '@/components/ui/date-field/DateCalendar.vue';
import { SOFT_BUTTON } from '@/lib/hr-ui';

/** The "Go to a day" button of the attendance card, with the month calendar under it. No date means today. */
defineProps<{ date: string }>();
const emit = defineEmits<{ go: [date: string | undefined] }>();
const open = ref(false);
const go = (date?: string) => {
    open.value = false;
    emit('go', date);
};
</script>

<template>
    <PopoverRoot v-model:open="open">
        <PopoverTrigger as-child>
            <Button
                variant="outline"
                :class="SOFT_BUTTON"
                data-test="review-date"
                >Go to a day</Button
            >
        </PopoverTrigger>
        <PopoverPortal>
            <PopoverContent
                align="end"
                :side-offset="6"
                class="z-50 rounded-[14px] border bg-popover p-3 text-popover-foreground shadow-pop"
                aria-label="Go to a day"
            >
                <DateCalendar
                    :model-value="date"
                    @select="(d: string) => go(d)"
                    @clear="go()"
                />
            </PopoverContent>
        </PopoverPortal>
    </PopoverRoot>
</template>

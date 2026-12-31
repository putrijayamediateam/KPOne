<script setup lang="ts">
// SUG-2 (owner, 31 Dec 2026): the clinic's approved prescribing phrases for one medicine field, beside its quick
// choices. Picking one only hands the text to the row; the doctor can still change it and nothing is saved here.
import { ChevronDown, Trash2 } from '@lucide/vue';
import { computed } from 'vue';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { ClinicPhrase, PhraseLanguage } from '@/types/clinical';

const props = defineProps<{
    label: string;
    phrases: ClinicPhrase[];
    value: string;
}>();
const language = defineModel<PhraseLanguage>('language', { required: true });
const emit = defineEmits<{
    pick: [text: string];
    delete: [phrase: ClinicPhrase];
}>();

const languages: { value: PhraseLanguage; label: string }[] = [
    { value: 'ms', label: 'Bahasa Melayu' },
    { value: 'en', label: 'English' },
];
// Wording a doctor typed has one language only, so the switch shows when it would change something.
const bilingual = computed(() => props.phrases.some((p) => p.ms !== p.en));
const chosen = computed(() =>
    props.phrases.some((p) => [p.ms, p.en].includes(props.value.trim())),
);
</script>

<template>
    <DropdownMenu v-if="phrases.length">
        <DropdownMenuTrigger as-child>
            <button
                type="button"
                class="inline-flex h-9 max-w-full cursor-pointer items-center gap-1 rounded-full border px-3 text-[13px] font-semibold outline-none focus-visible:ring-3 focus-visible:ring-ring/40 max-lg:h-11"
                :class="
                    chosen
                        ? 'border-primary bg-primary/10 text-primary'
                        : 'border-border bg-card text-foreground hover:bg-muted'
                "
                :aria-label="`Prescribing phrases for ${label}`"
                data-testid="clinic-phrases"
            >
                <span class="truncate">{{
                    chosen ? value : 'Prescribing phrases'
                }}</span>
                <ChevronDown class="size-3.5 shrink-0" />
            </button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
            align="start"
            class="max-h-72 w-72 max-w-[calc(100vw-2rem)]"
        >
            <div
                v-if="bilingual"
                class="flex gap-1 p-1"
                role="group"
                aria-label="Language"
            >
                <DropdownMenuItem
                    v-for="option in languages"
                    :key="option.value"
                    role="menuitemradio"
                    :aria-checked="language === option.value"
                    class="flex-1 justify-center rounded-full text-xs font-semibold max-lg:min-h-11"
                    :class="
                        language === option.value
                            ? 'bg-primary/10 text-primary focus:bg-primary/15 focus:text-primary'
                            : 'text-muted-foreground'
                    "
                    @select.prevent="language = option.value"
                    >{{ option.label }}</DropdownMenuItem
                >
            </div>
            <div
                v-for="phrase in phrases"
                :key="phrase.id"
                class="flex items-center"
            >
                <DropdownMenuItem
                    class="min-w-0 flex-1 flex-col items-start justify-center gap-0 rounded-lg max-lg:min-h-11"
                    data-testid="clinic-phrase"
                    @select="emit('pick', phrase[language])"
                >
                    <span class="max-w-full break-words">{{
                        phrase[language]
                    }}</span>
                    <span
                        v-if="phrase.ms !== phrase.en"
                        class="max-w-full text-xs break-words text-muted-foreground"
                        >{{ phrase[language === 'ms' ? 'en' : 'ms'] }}</span
                    >
                </DropdownMenuItem>
                <DropdownMenuItem
                    v-if="phrase.typed"
                    class="size-9 shrink-0 justify-center rounded-lg text-muted-foreground focus:bg-destructive/10 focus:text-destructive max-lg:size-11"
                    :aria-label="`Delete ${phrase.en}`"
                    data-testid="delete-phrase"
                    @select="emit('delete', phrase)"
                    ><Trash2 class="size-4"
                /></DropdownMenuItem>
            </div>
        </DropdownMenuContent>
    </DropdownMenu>
</template>
